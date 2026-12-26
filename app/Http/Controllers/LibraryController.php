<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameDownload;
use App\Models\GameOwnership;
use App\Models\User;
use App\Services\Basket;
use App\Services\Fulfillment;
use App\Services\GoogleDrive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class LibraryController extends Controller
{
    public function start(Request $request, Game $game, Fulfillment $fulfillment)
    {
        $buyer = $request->user();
        if (! $buyer || (! $buyer->hasVerifiedEmail() && ! $game->canClaimFree())) {
            $request->session()->forget('buy_now');
            $request->session()->put('url.intended', route('games.show', $game->slug));

            if ($request->expectsJson() && ! $buyer) {
                return response()->json(['message' => 'Please sign in to continue.'], 401);
            }

            return redirect($buyer ? '/email/verify' : '/login');
        }
        if ($buyer->ownsGame($game->id)) {
            return $this->generateUrl($request, $game);
        }
        Basket::check(! $game->is_coming_soon, 'Coming Soon');
        if ($game->canClaimFree()) {
            $this->claimFreeGame($buyer, $game);

            return $this->generateUrl($request, $game->refresh());
        }
        $input = $request->validate([
            'variant' => 'required|integer', 'expected' => 'required|integer|min:1',
        ]);
        $variant = $game->variants()->findOrFail($input['variant']);
        Basket::check($game->hasDownload(true) && ! $request->boolean('demo_zip'), 'File temporarily unavailable');
        $order = $fulfillment->buyNow($buyer, $variant->id, (int) $input['expected']);

        return redirect('/orders/'.$order->id);
    }

    private function claimFreeGame(User $buyer, Game $game): void
    {
        DB::transaction(function () use ($buyer, $game) {
            User::lockForUpdate()->findOrFail($buyer->id);
            $current = Game::lockForUpdate()->findOrFail($game->id);
            Basket::check($current->canClaimFree(true), 'This free download is no longer available.');
            $ownership = $buyer->ownerships()->where('game_id', $current->id)->lockForUpdate()->first();
            if ($ownership && $ownership->status === 'active' && ! $ownership->is_demo_zip) {
                return;
            }

            Basket::check(! $buyer->hasOpenPurchase($current->id), 'An order for this game is already pending.');
            Basket::check(! $ownership || $ownership->is_demo_zip || $ownership->status === 'refunded',
                'Please contact support about access to this game.');
            $claim = $ownership ?? $buyer->ownerships()->make(['game_id' => $current->id]);
            $claim->fill([
                'order_id' => null, 'is_free' => true, 'is_demo_zip' => false,
                'purchased_at' => now(), 'status' => 'active', 'update_available' => false,
            ])->save();
        }, 3);
    }

    public static function queryLibrary(User $user, Request $r): array
    {
        $r->validate([
            'q' => 'nullable|string|max:120',
            'game' => 'nullable|integer|min:1',
            'filter' => 'nullable|in:updates,downloaded,not_downloaded,archived',
            'sort' => 'nullable|in:recent,title,downloaded,most_downloaded',
        ]);
        $baseQuery = GameOwnership::query()
            ->select('game_ownerships.*')
            ->join('games', 'games.id', '=', 'game_ownerships.game_id')
            ->where('game_ownerships.user_id', $user->id)
            ->active();

        $totalOwned = (clone $baseQuery)->count();
        $totalDownloads = (int) (clone $baseQuery)->sum('game_ownerships.download_count');
        $updatesAvailable = (clone $baseQuery)
            ->where(fn ($q) => $q->whereNotNull('games.file_path')->orWhereNotNull('games.download_url'))
            ->where('game_ownerships.update_available', true)
            ->count();

        $q = trim((string) $r->string('q'));
        $filter = (string) $r->string('filter');
        $sort = (string) $r->string('sort', 'recent');

        $filtered = (clone $baseQuery)
            ->when($r->integer('game'), fn ($query, $id) => $query->where('games.id', $id))
            ->with(['game.categories', 'order.items.keys', 'order.items.variant'])
            ->when($q !== '', fn ($query) => $query->where('games.title', 'like', '%'.$q.'%'))
            ->when($filter === 'updates', fn ($query) => $query
                ->where(fn ($q) => $q->whereNotNull('games.file_path')->orWhereNotNull('games.download_url'))
                ->where('game_ownerships.update_available', true))
            ->when($filter === 'downloaded', fn ($query) => $query->where('game_ownerships.download_count', '>', 0))
            ->when($filter === 'not_downloaded', fn ($query) => $query->where('game_ownerships.download_count', 0))
            ->when($filter === 'archived', fn ($query) => $query->where('games.active', false));

        match ($sort) {
            'title' => $filtered->orderBy('games.title'),
            'downloaded' => $filtered->orderByDesc('game_ownerships.last_downloaded_at')->orderByDesc('game_ownerships.purchased_at'),
            'most_downloaded' => $filtered->orderByDesc('game_ownerships.download_count')->orderByDesc('game_ownerships.purchased_at'),
            default => $filtered->orderByDesc('game_ownerships.purchased_at'),
        };

        $ownerships = $filtered->orderByDesc('game_ownerships.id')->paginate(12)->withQueryString();

        return [
            'ownerships' => $ownerships,
            'libraryStats' => [
                'total_owned' => $totalOwned,
                'updates_available' => $updatesAvailable,
                'total_downloads' => $totalDownloads,
            ],
        ];
    }

    public function generateUrl(Request $r, Game $game)
    {
        $user = $r->user();
        $ownership = GameOwnership::downloadableBy($user, $game)->first();

        abort_unless($ownership, 403, 'You do not own this game.');

        if (! $game->hasDownload(true)) {
            $message = __('File temporarily unavailable');

            return $r->expectsJson()
                ? response()->json(['message' => $message], 404)
                : back()->withErrors(['download' => $message]);
        }

        $expiresAt = now()->addMinutes(15);
        $hosted = $game->usesDownloadLink() && $game->driveFileId() === null;
        // Give clients that infer a filename from the URL a ZIP fallback.
        // The signed path is only a label. Storage is resolved from the authorized game.
        $filename = (Str::slug($game->title) ?: 'game-'.$game->id).'.zip';
        $signedUrl = URL::temporarySignedRoute('downloads.file', $expiresAt, [
            'game' => $game->id,
            'user' => $user->id,
            ...($hosted ? [] : ['filename' => $filename]),
            'order' => $ownership->order_id ?? 'free',
            'nonce' => Str::random(24),
        ]);

        if ($r->expectsJson()) {
            return response()->json([
                'url' => $signedUrl,
                'expires_at' => $expiresAt->toIso8601String(),
                'expires_in_minutes' => 15,
                'version' => $game->version ?: '1.0.0',
                'file_size' => $game->formatted_file_size,
                'hosted' => $hosted,
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->to($signedUrl)->header('Cache-Control', 'private, no-store');
    }

    public function stats(Request $request, Game $game)
    {
        $query = $request->user()->activeOwnerships();
        $ownership = (clone $query)->where('game_id', $game->id)->firstOrFail();
        $totals = $query->selectRaw('sum(download_count) as downloads, sum(update_available) as updates')->first();

        return response()->json([
            'count' => $ownership->download_count,
            'last' => $ownership->last_downloaded_at?->format('d M Y, H:i'),
            'updated' => $ownership->update_available,
            'total' => (int) $totals->downloads,
            'updates' => (int) $totals->updates,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function testDownload(Request $request, Game $game, GoogleDrive $drive)
    {
        abort_unless($game->usesDownloadLink() && $game->hasDownload(true), 404);

        $id = $game->driveFileId();

        return $id === null ? $this->redirectToFile($game) : $drive->download($id, $request);
    }

    private function redirectToFile(Game $game)
    {
        abort_if($game->driveFileId() !== null, 404);

        return redirect()->away($game->download_url, 302, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function download(Request $r, Game $game, User $user, GoogleDrive $drive)
    {
        if (! $r->hasValidSignature()) {
            abort(403, 'This temporary link is invalid or expired. Click Download for a fresh link.');
        }

        abort_unless($r->user() && (int) $r->user()->id === (int) $user->id, 403, 'Unauthorized download link.');

        $access = fn () => GameOwnership::downloadableBy($user, $game)
            ->when($r->query('order') === 'free',
                fn ($q) => $q->where('is_free', true)->whereNull('order_id'),
                fn ($q) => $q->where('order_id', $r->integer('order')));

        // Authorize before contacting Google. Recheck the order and file after the network request
        // so a concurrent refund, disabled download or replacement takes effect before sending bytes.
        $driveId = $game->driveFileId();
        $stream = null;
        if ($driveId !== null) {
            abort_unless($access()->exists(), 403);
            abort_unless($game->hasDownload(), 404, 'File temporarily unavailable');
            $stream = $drive->download($driveId, $r);
        }

        $game = DB::transaction(function () use ($r, $game, $user, $access, $driveId) {
            $game = Game::withTrashed()->sharedLock()->findOrFail($game->id);
            $ownership = $access()->lockForUpdate()->first();

            abort_unless($ownership, 403, 'Active lifetime ownership is required to download this game.');
            abort_unless($game->driveFileId() === $driveId && $game->hasDownload(true), 404, 'File temporarily unavailable');

            if ($r->isMethod('HEAD')) {
                return $game;
            }

            $now = now();
            $ownership->increment('download_count', 1, ['last_downloaded_at' => $now, 'update_available' => false]);

            GameDownload::create([
                'game_ownership_id' => $ownership->id,
                'user_id' => $user->id,
                'game_id' => $game->id,
                'version' => $game->version ?: '1.0.0',
                'ip_address' => $r->ip(),
                'user_agent' => Str::limit((string) $r->userAgent(), 500, ''),
                'downloaded_at' => $now,
            ]);

            return $game;
        }, 3);

        if ($stream) {
            return $stream;
        }

        if ($game->usesDownloadLink()) {
            return $this->redirectToFile($game);
        }

        return Storage::disk($game->archiveDisk())->download($game->archivePath(), $game->archiveName(), [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

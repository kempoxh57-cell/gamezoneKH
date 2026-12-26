<?php

namespace App\Http\Controllers;

use App\Http\Requests\GameRequest;
use App\Models\Banner;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\Game;
use App\Models\GameImage;
use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Platform;
use App\Models\Review;
use App\Models\Wishlist;
use App\Services\Basket;
use App\Services\GameReleases;
use App\Services\Media;
use App\Support\YouTube;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GameController extends Controller
{
    public function index(Request $request)
    {
        $trash = $request->boolean('trash');
        $games = Game::with(['categories', 'variants.platform'])->where('is_checkout_demo', false)
            ->when($trash, fn ($q) => $q->onlyTrashed())
            ->withCount(['activeOwnerships as owners_count', 'downloads as downloads_count'])
            ->when($request->filled('q'), fn ($q) => $q->where('title', 'like', '%'.$request->string('q').'%'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.games', compact('games', 'trash'));
    }

    public function create()
    {
        return $this->edit(new Game);
    }

    public function edit(Game $game)
    {
        if ($game->exists) {
            $game->load('versions.uploader');
        }

        return view('admin.game', ['game' => $game, 'categories' => Category::all(), 'platforms' => Platform::all()]);
    }

    public function preview(Request $request)
    {
        $data = $request->validate(['trailer' => 'required|string|max:500']);

        return response()->json(YouTube::preview($data['trailer']));
    }

    public function store(GameRequest $request)
    {
        return $this->update($request, new Game);
    }

    public function update(GameRequest $request, Game $game)
    {
        $input = $request->validated();
        $trailer = $input['trailer'] ?? null;
        if ($trailer && $trailer !== $game->trailer_url && ! preg_match('~^https://[^\s?#]+\.mp4(?:\?[^\s]*)?$~iD', $trailer)) {
            YouTube::preview($trailer);
        }
        app(GameReleases::class)->save($request, $game, function (Game $game) use ($input, $request) {
            $wasExisting = $game->exists;
            $data = $request->only('title', 'release_date', 'discount', 'trailer');
            $data['is_coming_soon'] = $request->boolean('is_coming_soon');
            $data['description'] = $input['description'] ?? $input['summary'];
            $data['summary'] = $input['summary'] ?? Str::limit(Str::squish($data['description']), 237);
            foreach (['developer', 'publisher', 'region'] as $field) {
                $data[$field] = $input[$field] ?? $game->$field ?? 'Not specified';
            }
            $data['price'] = (int) round($input['price'] * 100);
            $data['downloads_enabled'] = $request->boolean('downloads_enabled', $game->downloads_enabled);
            if (array_key_exists('download_filename', $input)) {
                $data['download_filename'] = $input['download_filename'];
            }
            $data['edition'] = $input['edition'] ?? $game->edition;
            $data['delivery_type'] = $input['delivery_type'] ?? $game->delivery_type;
            $data['download_url'] = ($data['delivery_type'] === 'link' || $request->driveId() !== null) ? $input['download_url'] : null;
            if ($request->driveId() !== null) {
                $data['cloud_file_id'] = $request->driveId();
            } elseif ($game->driveFileId() !== null) {
                // Switching delivery must never reinterpret a Drive ID as an S3 object.
                $data['cloud_file_id'] = str_starts_with((string) $game->file_path, 'game-zips/')
                    ? substr($game->file_path, strlen('game-zips/')) : null;
                $game->fill(['cloud_file_id' => $data['cloud_file_id'], 'download_url' => null]);
            }
            $data['is_available'] = $request->boolean('is_available');
            $data['is_free'] = $request->boolean('is_free');
            if ($data['is_free']) {
                Basket::check($data['price'] === 0 && ! $data['is_available'], 'Free games require a $0 price with paid sales off.');
                Basket::check(in_array($data['delivery_type'], ['link', 'zip'], true), 'Free games need a download link or private ZIP.');
                if ($data['delivery_type'] === 'zip') {
                    Basket::check($game->archiveExists(true) || $request->hasFile('game_zip') || $request->filled('cloud_file_id'), 'Provide a ZIP before publishing a free game.');
                }
            }
            if ($data['is_available']) {
                Basket::check($data['delivery_type'] !== 'external', 'Turn off Enable sales to save a catalog listing, or select a delivery method.');
                $discountedCost = $data['price'] - (int) round($data['price'] * ((int) ($data['discount'] ?? 0)) / 100);
                Basket::check($data['price'] >= 1 && $discountedCost >= 1, 'Set a price greater than $0 to enable sales.');
                if (in_array($data['delivery_type'], ['key', 'bundle'])) {
                    Basket::check($game->variants()->whereIn('platform_id', $input['platforms'])->whereHas('available')->exists(), 'Import authorized keys before enabling sales.');
                }
                if (in_array($data['delivery_type'], ['zip', 'bundle'])) {
                    $hasPackage = $game->archivePath() && (! $data['downloads_enabled'] || $game->archiveExists(true));
                    Basket::check($hasPackage || $request->hasFile('game_zip') || $request->filled('cloud_file_id'), 'Upload an authorized ZIP before enabling sales.');
                }
            }
            $data['featured'] = $request->boolean('featured');
            if (! $wasExisting) {
                $data['slug'] = (Str::slug($input['title']) ?: 'game').'-'.strtolower(Str::random(6));
                $data['version'] = trim((string) ($input['version'] ?? '')) ?: '1.0.0';
            }
            foreach (['cover', 'banner'] as $field) {
                if ($request->hasFile($field)) {
                    $data[$field] = Media::store($request->file($field));
                }
            }
            if (! $wasExisting) {
                $data['banner'] ??= $data['cover'];
            }
            $game->fill($data)->save();
            $game->categories()->sync($input['categories']);
            foreach ($game->variants()->whereNotIn('platform_id', $input['platforms'])->get() as $v) {
                Basket::check(! $v->keys()->exists() && ! $v->sales()->exists() && ! $v->items()->exists(), 'A platform in use cannot be detached.');
            }
            $game->platforms()->sync($input['platforms']);
            if (isset($input['minimum']) || isset($input['recommended'])) {
                $game->setSpecs(
                    array_filter($input['minimum'] ?? $game->requirements?->minimum ?? [], 'filled'),
                    array_filter($input['recommended'] ?? $game->requirements?->recommended ?? [], 'filled')
                );
            }
            if ($request->boolean('replace')) {
                $game->images()->delete();
            }
            foreach ($request->file('screenshots', []) as $screenshot) {
                $game->images()->create(['path' => Media::store($screenshot)]);
            }
        });

        $message = 'Game saved.';
        if ($request->boolean('is_coming_soon')) {
            $message = 'Game saved as Coming Soon.';
        } elseif ($request->boolean('is_free')) {
            $message = $request->boolean('downloads_enabled', true)
                ? 'Game saved as free for signed-in customers.' : 'Game saved. Downloads are paused.';
        } elseif ($request->input('delivery_type') === 'link') {
            if (! $request->boolean('is_available')) {
                $message = 'Link saved. Sales are off for new customers.';
            } elseif (! $request->boolean('downloads_enabled', true)) {
                $message = 'Link saved. Downloads are disabled.';
            }
        }
        $request->session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['saved' => true])
            : redirect('/admin/games');
    }

    public function uploadVersion(GameRequest $request, Game $game, GameReleases $releases)
    {
        $input = $request->validated();

        $releases->save($request, $game);

        return back()->with('success', 'Version v'.$input['version'].' published and owners notified.');
    }

    public function archive(Game $game)
    {
        Game::whereKey($game->id)->update(['active' => ! $game->active]);

        return back()->with('success', 'Catalog updated.');
    }

    public function destroy(Game $game)
    {
        DB::transaction(function () use ($game) {
            $current = Game::where('is_checkout_demo', false)->lockForUpdate()->findOrFail($game->id);
            // Keep every purchase, release and file. Historical relationships still
            // load this row, so it must also be unavailable for new purchases.
            $current->update(['active' => false]);
            $current->delete();
        }, 3);

        return back()->with('success', 'Game moved to Trash. Existing owners keep access.');
    }

    public function restore(int $game)
    {
        $listing = Game::onlyTrashed()->where('is_checkout_demo', false)->findOrFail($game);
        $listing->restore();

        return redirect('/admin/games')->with('success', 'Game restored as archived. Use Restore to list it in the store.');
    }

    public function forceDestroy(int $game)
    {
        $listing = Game::onlyTrashed()->where('is_checkout_demo', false)->findOrFail($game);
        $this->permanentlyDeleteGame($listing);

        return redirect('/admin/games?trash=1')->with('success', 'Game permanently removed from the website.');
    }

    public function emptyTrash()
    {
        $trashed = Game::onlyTrashed()->where('is_checkout_demo', false)->get();
        if ($trashed->isEmpty()) {
            return redirect('/admin/games?trash=1');
        }

        $count = 0;
        DB::transaction(function () use ($trashed, &$count) {
            foreach ($trashed as $listing) {
                $this->permanentlyDeleteGame($listing);
                $count++;
            }
        }, 3);

        return redirect('/admin/games?trash=1')->with('success', "Permanently removed {$count} game(s) from Trash.");
    }

    private function permanentlyDeleteGame(Game $listing): void
    {
        DB::transaction(function () use ($listing) {
            $current = Game::onlyTrashed()->where('is_checkout_demo', false)->lockForUpdate()->findOrFail($listing->id);
            $variantIds = GamePlatform::where('game_id', $current->id)->pluck('id');

            $hasPending = $variantIds->isNotEmpty() && Order::where('status', 'pending')
                ->whereHas('items', fn ($q) => $q->whereIn('game_platform_id', $variantIds))
                ->lockForUpdate()
                ->exists();
            Basket::check(! $hasPending, "“{$current->title}” has a pending payment. Wait for it to settle or expire before removing it.");

            $publicPaths = collect([$current->cover, $current->banner])
                ->merge($current->images()->pluck('path'))
                ->filter(fn ($path) => is_string($path) && str_starts_with($path, '/storage/games/'))
                ->unique()
                ->values();

            $privatePaths = collect([$current->file_path])
                ->merge($current->versions()->pluck('file_path'))
                ->filter(fn ($path) => is_string($path) && $path !== '' && ! str_starts_with($path, 'https://'))
                ->unique()
                ->values();

            if ($variantIds->isNotEmpty()) {
                CartItem::whereIn('game_platform_id', $variantIds)->delete();
                GameKey::whereIn('game_platform_id', $variantIds)->whereNull('order_item_id')->whereNull('sold_at')->delete();
                GameKey::whereIn('game_platform_id', $variantIds)->update(['game_platform_id' => null]);
                OrderItem::whereIn('game_platform_id', $variantIds)->update(['game_platform_id' => null]);
            }

            Wishlist::where('game_id', $current->id)->delete();
            Review::where('game_id', $current->id)->delete();
            Banner::where('game_id', $current->id)->delete();
            FlashSale::where('game_id', $current->id)->delete();
            $current->images()->delete();
            $current->requirements()->delete();
            $current->downloads()->delete();
            $current->ownerships()->delete();
            $current->versions()->delete();
            $current->categories()->detach();
            GamePlatform::where('game_id', $current->id)->delete();
            $current->forceDelete();

            DB::afterCommit(function () use ($publicPaths, $privatePaths) {
                foreach ($publicPaths as $urlPath) {
                    $stillUsed = Game::withTrashed()->where('cover', $urlPath)->orWhere('banner', $urlPath)->exists()
                        || GameImage::where('path', $urlPath)->exists()
                        || Banner::where('image_path', $urlPath)->exists();
                    if (! $stillUsed) {
                        Storage::disk('public')->delete(substr($urlPath, strlen('/storage/')));
                    }
                }
                foreach ($privatePaths as $path) {
                    if (! Game::withTrashed()->where('file_path', $path)->exists() && Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->delete($path);
                    }
                }
            });
        }, 3);
    }
}

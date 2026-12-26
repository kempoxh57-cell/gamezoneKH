<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\Game;
use App\Models\GameDownload;
use App\Models\GameKey;
use App\Models\GameOwnership;
use App\Models\GamePlatform;
use App\Models\GameVersion;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Basket;
use App\Services\Fulfillment;
use App\Services\GoogleSignIn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public const FORMS = [
        'categories' => [Category::class, ['name' => 'text']],
        'platforms' => [Platform::class, ['name' => 'text']],
        'coupons' => [Coupon::class, ['code' => 'text', 'percent' => 'number', 'max_uses' => 'number', 'expires_at' => 'datetime-local', 'active' => 'checkbox']],
        'flash-sales' => [FlashSale::class, ['game_id' => 'game', 'percent' => 'number', 'starts_at' => 'datetime-local', 'ends_at' => 'datetime-local', 'active' => 'checkbox']],
    ];

    public function index(Request $r, string $section)
    {
        Fulfillment::expire();
        $fields = [];
        $edit = null;
        $games = [];
        if (isset(self::FORMS[$section])) {
            [$class,$fields] = self::FORMS[$section];
            $rows = $class::query();
            if (isset($fields['game_id'])) {
                $games = Game::orderBy('title')->get();
                $rows->with('game')->whereHas('game', fn ($q) => $q->withoutTrashed());
            }
            if ($r->filled('edit')) {
                $edit = (clone $rows)->findOrFail($r->integer('edit'));
            }
        } else {
            $rows = match ($section) {
                'users' => User::query(),
                'keys' => GamePlatform::with('platform', 'game')->whereHas('game', fn ($q) => $q->withoutTrashed())
                    ->with(['available' => fn ($q) => $q->select('id', 'game_platform_id')]),
                'reviews' => Review::with('user', 'game'),
                'orders','payments' => Order::with('payment')->when($r->filled('status'), fn ($q) => $q->where('status', $r->string('status')))->when($r->filled('q'), fn ($q) => $q->where('reference', 'like', '%'.$r->string('q').'%')),
                'ownerships' => GameOwnership::with(['user', 'game', 'order.payment'])
                    ->when($r->filled('game_id'), fn ($q) => $q->where('game_id', $r->integer('game_id')))
                    ->when($r->filled('status'), fn ($q) => $q->where('status', $r->string('status')))
                    ->when($r->filled('q'), fn ($q) => $q->where(function ($sub) use ($r) {
                        $term = '%'.$r->string('q').'%';
                        $sub->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term))
                            ->orWhereHas('game', fn ($g) => $g->where('title', 'like', $term))
                            ->orWhereHas('order', fn ($o) => $o->where('reference', 'like', $term));
                    })),
                'downloads' => GameDownload::with(['user', 'game', 'ownership'])
                    ->when($r->filled('game_id'), fn ($q) => $q->where('game_id', $r->integer('game_id')))
                    ->when($r->filled('q'), fn ($q) => $q->where(function ($sub) use ($r) {
                        $term = '%'.$r->string('q').'%';
                        $sub->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term))
                            ->orWhereHas('game', fn ($g) => $g->where('title', 'like', $term));
                    })),
                'versions' => GameVersion::with(['game', 'uploader'])
                    ->when($r->filled('game_id'), fn ($q) => $q->where('game_id', $r->integer('game_id'))),
                'settings' => Setting::query(),'activity' => ActivityLog::with('user'),'subscribers' => Subscriber::query(),
                default => abort(404),
            };
            if (in_array($section, ['ownerships', 'downloads', 'versions'], true)) {
                $games = Game::withTrashed()->orderBy('title')->get();
            }
        }
        $rows = $rows->latest('id')->paginate(25)->withQueryString();
        $totalDownloads = in_array($section, ['ownerships', 'downloads'], true)
            ? max(GameDownload::count(), (int) GameOwnership::sum('download_count'))
            : 0;

        return view('admin.manage', compact('rows', 'fields', 'edit', 'section', 'games', 'totalDownloads'));
    }

    public function save(Request $r, string $section, ?int $id = null)
    {
        abort_unless(isset(self::FORMS[$section]), 404);
        [$class,$fields] = self::FORMS[$section];
        $row = $id ? $class::findOrFail($id) : new $class;
        $rules = [
            'name' => ['required', 'string', 'max:60', Rule::unique($class)->ignore($row)],
            'code' => ['required', 'alpha_dash:ascii', 'max:40', Rule::unique($class)->ignore($row)],
            'game_id' => ['required', 'integer', Rule::exists('games', 'id')->withoutTrashed(), Rule::unique($class)->ignore($row)],
            'percent' => 'required|integer|between:1,95',
            'max_uses' => 'required|integer|between:1,1000000', 'expires_at' => 'required|date', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
        ];
        if (isset($fields['code'])) {
            $r->merge(['code' => strtoupper($r->string('code'))]);
        }
        $data = $r->validate(array_intersect_key($rules, $fields));
        if (isset($fields['active'])) {
            $data['active'] = $r->boolean('active');
        }
        $row->fill($data)->save();

        return redirect('/admin/'.$section)->with('success', 'Saved.');
    }

    public function delete(string $section, int $id)
    {
        abort_unless(isset(self::FORMS[$section]), 404);
        $row = self::FORMS[$section][0]::findOrFail($id);
        if ($row instanceof Category || $row instanceof Platform) {
            Basket::check(! $row->games()->withTrashed()->exists(), 'This entry is assigned to a game.');
        }
        if ($row instanceof Coupon) {
            Basket::check(! $row->usages()->exists(), 'Disable redeemed coupons to retain history.');
        }
        $row->delete();

        return redirect('/admin/'.$section)->with('success', 'Deleted.');
    }

    public function settings(Request $r)
    {
        if ($r->has('google_client_id') && is_string($r->input('google_client_id'))) {
            $r->merge(['google_client_id' => trim($r->input('google_client_id'))]);
        }
        $values = $r->validate([
            'name' => 'required|string|max:70', 'support' => 'nullable|email|max:160',
            'threshold' => 'required|integer|between:0,500',
            'google_client_id' => ['nullable', 'string', 'max:255', 'regex:'.GoogleSignIn::CLIENT_PATTERN],
        ], ['google_client_id.regex' => 'Enter the public Web client ID ending in .apps.googleusercontent.com.']);
        foreach ($values as $name => $value) {
            Setting::updateOrCreate(compact('name'), compact('value'));
        }

        return back()->with('success', 'Settings updated.');
    }

    public function user(Request $r, User $user)
    {
        abort_if(auth()->id() === $user->id, 403);
        $r->validate(['role' => 'required|in:admin,customer']);
        $user->role = $r->role;
        $user->active = $r->boolean('active');
        $user->save();

        return back()->with('success', 'User updated.');
    }

    public function review(Request $r, Review $review)
    {
        $review->update(['approved' => $r->boolean('approved')]);

        return back()->with('success', 'Review updated.');
    }

    public function import(Request $r)
    {
        $r->validate(['variant' => 'required|integer|exists:game_platforms,id', 'codes' => 'required|string|max:64000']);
        $codes = collect(preg_split('/\R/', $r->codes))->map(fn ($v) => trim($v))->filter()->values();
        $game = GamePlatform::findOrFail($r->variant)->game;
        abort_if($game->trashed(), 404);
        if ($game->catalog_key) {
            $r->validate(['authorized' => 'accepted', 'codes' => ['not_regex:/^\s*(?:DEMO|TEST|DUMMY)[_-]/im']]);
        }
        validator(['codes' => $codes->all()], ['codes' => 'required|array|min:1|max:500', 'codes.*' => ['required', 'distinct', 'regex:/^[A-Za-z0-9_-]{5,128}$/']])->validate();
        try {
            DB::transaction(function () use ($r, $codes) {
                foreach ($codes as $code) {
                    GameKey::create(['game_platform_id' => $r->variant, 'code' => $code]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['keys' => 'Duplicate key found. No keys imported.']);
        }

        return back()->with('success', $codes->count().' keys imported.');
    }

    public function removeKey(GameKey $key)
    {
        Basket::check(GameKey::whereKey($key->id)->whereNull('order_item_id')->whereNull('sold_at')->delete() === 1, 'Reserved and sold keys cannot be deleted.');

        return back()->with('success', 'Key deleted.');
    }

    public function order(Order $order)
    {
        return view('admin.order', compact('order'));
    }

    public function refund(Request $r, Order $order, Fulfillment $delivery)
    {
        $data = $r->validate(['verified' => 'accepted', 'note' => 'required|string|max:240']);
        $delivery->refund($order, $r->user(), $data['note']);

        return back()->with('success', 'Refund recorded.');
    }
}

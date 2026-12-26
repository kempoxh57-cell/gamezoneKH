<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Game;
use App\Models\Platform;
use App\Models\Review;
use App\Models\Subscriber;
use App\Services\Fulfillment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreController extends Controller
{
    public function home()
    {
        Fulfillment::expire();
        $banners = Banner::where('active', true)->inDisplayOrder()->get();
        $games = Game::catalog()->whereIn('id', $banners->pluck('game_id'))->get()->keyBy('id');
        $slides = $banners->map(fn ($banner) => $games->get($banner->game_id))->filter()->values();
        $bannerImages = $banners->pluck('image_path', 'game_id');
        $sections = [];
        foreach (['Featured Games' => 'featured', 'Flash Sale' => 'flash', 'Trending Games' => 'popular', 'Best Selling Games' => 'best', 'New Releases' => 'new'] as $label => $filter) {
            $sections[$label] = $this->products(new Request(['show' => $filter]))->limit(10)->get();
        }
        $categories = Category::withCount(['games' => fn ($q) => $q->where('active', true)->where('is_checkout_demo', false)])->get();
        $reviews = Review::with('user', 'game')->where('approved', true)->whereHas('game', fn ($q) => $q->where('active', true)->where('is_checkout_demo', false))->latest('id')->limit(3)->get();

        $hasOffers = $this->products(new Request(['show' => 'offers']))->exists();

        return view('home', compact('slides', 'bannerImages', 'sections', 'reviews', 'categories', 'hasOffers'));
    }

    private function searchTerm(string $text): string
    {
        $term = trim(str_replace('’', "'", $text));

        return match (strtolower($term)) {
            'gta' => 'Grand Theft Auto',
            'gta5', 'gta 5', 'gta v', 'grand theft auto 5' => 'Grand Theft Auto V',
            'gta4', 'gta 4', 'gta iv', 'grand theft auto 4' => 'Grand Theft Auto IV',
            'gta sa', 'gta san andreas' => 'San Andreas',
            'gta vc', 'gta vice city' => 'Vice City',
            'rdr2', 'rdr 2' => 'Red Dead Redemption 2',
            're4', 're4 remake', 'resident evil 4 remake' => 'Resident Evil 4',
            'mw3', 'mwiii', 'mw iii' => 'Modern Warfare III',
            default => $term,
        };
    }

    private function products(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer', 'platform' => 'nullable|integer', 'min' => 'nullable|numeric|min:0|max:100000', 'max' => 'nullable|numeric|min:0|max:100000', 'rating' => 'nullable|integer|between:1,5', 'discount' => 'nullable|integer|between:0,99', 'show' => 'nullable|string', 'sort' => 'nullable|string', 'view' => 'nullable|in:grid,list']);
        $active = DB::table('flash_sales')->select('game_id', 'percent')->where('active', true)->where('starts_at', '<=', now())->where('ends_at', '>=', now());
        $cut = '(case when promo.percent > games.discount then promo.percent else games.discount end)';
        $cost = "(games.price - round(games.price * $cut / 100.0))";
        $q = Game::select('games.*')->catalog()->leftJoinSub($active, 'promo', 'promo.game_id', '=', 'games.id')
            ->selectRaw("$cost as final_price")
            ->when($r->filled('q'), fn ($q) => $q->where('games.title', 'like', '%'.$this->searchTerm($r->q).'%'))
            ->when($r->category, fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereKey($r->category)))
            ->when($r->platform, fn ($q) => $q
                ->whereHas('platforms', fn ($p) => $p->whereKey($r->platform))
                ->with(['variants' => fn ($variants) => $variants->where('platform_id', $r->platform)]))
            ->when($r->rating, fn ($q) => $q->whereRaw('(select avg(rating) from reviews where game_id=games.id and approved=1) >= ?', [(int) $r->rating]))
            ->when($r->filled('min'), fn ($q) => $q->whereRaw("$cost >= ?", [(int) round(100 * $r->min)]))
            ->when($r->filled('max'), fn ($q) => $q->whereRaw("$cost <= ?", [(int) round(100 * $r->max)]))
            ->when($r->discount, fn ($q) => $q->whereRaw("$cut >= ?", [(int) $r->discount]));
        if ($r->filled('min') || $r->filled('max') || $r->discount || in_array($r->show, ['flash', 'offers'])) {
            $q->where('games.is_coming_soon', false)->where(function ($offers) {
                $offers->where(fn ($paid) => $paid->where('games.is_available', true)->where('games.price', '>', 0)
                    ->where('games.delivery_type', '!=', 'external'))
                    ->orWhere(fn ($free) => $free->where('games.is_free', true)->where('games.price', 0)
                        ->where('games.downloads_enabled', true));
            });
        }
        match ($r->show) {
            'featured' => $q->where('featured', true),
            'flash' => $q->whereNotNull('promo.percent'),
            'offers' => $q->whereRaw("$cut > 0"),
            'best' => $q->whereHas('variants.sales.order', fn ($order) => $order->where('status', 'paid')),
            'new' => $q->where('games.is_coming_soon', false)->whereDate('release_date', '<=', today()),
            default => null,
        };
        match ($r->sort ?: $r->show) {
            'low' => $q->orderBy('final_price'),'high' => $q->orderByDesc('final_price'),
            'best' => $q->orderByRaw("(select coalesce(sum(oi.quantity),0) from order_items oi join orders o on o.id=oi.order_id join game_platforms gp on gp.id=oi.game_platform_id where o.status='paid' and gp.game_id=games.id) desc"),
            'new' => $q->orderByDesc('release_date'),
            'featured' => $q->orderBy('games.id'),
            default => $q->orderByDesc('views')
        };

        return $q->orderBy('games.id');
    }

    public function index(Request $r)
    {
        Fulfillment::expire();
        $games = $this->products($r)->paginate(15)->withQueryString();
        if ($r->ajax()) {
            return view('catalog', compact('games'));
        }

        return view('store', ['games' => $games, 'platforms' => Platform::all(), 'categories' => Category::all()]);
    }

    public function search(Request $r)
    {
        $games = $this->products($r)->limit(5)->get();
        if ($r->ajax()) {
            return response()->view('partials.suggestions', ['games' => $games, 'ownedGameIds' => $r->user()?->ownedGameIds() ?? []])
                ->header('Cache-Control', 'private, no-store');
        }

        return $games->map(fn ($g) => ['title' => $g->title, 'url' => '/games/'.$g->slug, 'cover' => Game::thumbnail($g->cover),
            'price' => $g->canPurchase() || $g->canClaimFree() ? number_format($g->cost / 100, 2) : null,
            'is_free' => $g->canClaimFree(), 'is_coming_soon' => $g->is_coming_soon]);
    }

    public function detail(string $slug)
    {
        Fulfillment::expire();
        $game = Game::withTrashed()->with(['categories', 'variants.platform', 'sale', 'images', 'requirements', 'publishedReviews.user'])
            ->withAvg('publishedReviews as rating', 'rating')
            ->withCount('publishedReviews as review_count')
            ->whereSlug($slug)
            ->firstOrFail();

        $ownership = auth()->check()
            ? auth()->user()->activeOwnerships()->where('game_id', $game->id)->first()
            : null;

        abort_unless(($game->active && ! $game->trashed()) || $ownership, 404);
        abort_if($game->is_checkout_demo, 404);

        Game::whereKey($game->id)->increment('views');
        $related = Game::catalog()->whereKeyNot($game->id)->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $game->categories->modelKeys()))->limit(5)->get();

        $selected = $game->variants->firstWhere('platform_id', request()->integer('platform')) ?? $game->primary();

        return view('detail', compact('game', 'related', 'selected', 'ownership'));
    }

    public function subscribe(Request $r)
    {
        Subscriber::firstOrCreate($r->validate(['email' => 'required|email|max:160']));

        return back()->with('success', 'You’re subscribed.');
    }
}

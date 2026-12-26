<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameDownload;
use App\Models\GameOwnership;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\Fulfillment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function overview()
    {
        Fulfillment::expire();
        $paid = Order::whereStatus('paid');
        $customers = User::whereRole('customer');
        $stock = GamePlatform::with('game', 'platform')->get();
        $threshold = (int) Setting::read('threshold', '3');
        $low = $stock->filter(fn ($v) => $v->game->active && ! $v->game->is_coming_soon && $v->game->is_available
            && ! $v->isDigitalUnlimited() && $v->available_count <= $threshold);
        $sales = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.status', 'paid');
        $stats = [
            'Total revenue' => usd((clone $paid)->sum('total')),
            'Customers' => $customers->count(),
            'Games' => Game::whereActive(true)->count(),
            'Orders' => Order::count(),
            'Pending payments' => Order::where('status', 'pending')->count(),
            'Games sold' => (clone $sales)->sum('quantity'),
            'Available keys' => $stock->filter(fn ($v) => $v->game->active)->sum('available_count'),
            'Low stock games' => $low->unique('game_id')->count(),
            'Today’s revenue' => usd((clone $paid)->where('paid_at', '>=', today())->sum('total')),
            'Monthly revenue' => usd((clone $paid)->where('paid_at', '>=', today()->startOfMonth())->sum('total')),
            'Lifetime owners' => GameOwnership::where('status', 'active')->count(),
            'Total downloads' => max(GameDownload::count(), (int) GameOwnership::sum('download_count')),
        ];
        $days = collect(range(13, 0))->mapWithKeys(fn ($i) => [today()->subDays($i)->format('Y-m-d') => 0]);
        $months = collect(range(5, 0))->mapWithKeys(fn ($i) => [today()->startOfMonth()->subMonths($i)->format('Y-m') => 0]);
        $daily = $days->replace((clone $paid)->where('paid_at', '>=', $days->keys()->first())->selectRaw('DATE(paid_at) as day, sum(total) as amount')->groupBy('day')->pluck('amount', 'day')->map(fn ($n) => $n / 100));
        $monthly = $months->replace((clone $paid)->where('paid_at', '>=', $months->keys()->first().'-01')->selectRaw('substr(paid_at,1,7) as period, sum(total) as amount')->groupBy('period')->pluck('amount', 'period')->map(fn ($n) => $n / 100));
        $growth = $months->replace($customers->where('created_at', '>=', $months->keys()->first().'-01')->selectRaw('substr(created_at,1,7) as period,count(*) as n')->groupBy('period')->pluck('n', 'period'));
        $best = (clone $sales)->selectRaw('title,sum(quantity) as units')->groupBy('title')->orderByDesc('units')->limit(6)->pluck('units', 'title');
        $category = $sales->join('game_platforms as gp', 'gp.id', '=', 'order_items.game_platform_id')->join('category_game as cg', 'cg.game_id', '=', 'gp.game_id')->join('categories as c', 'c.id', '=', 'cg.category_id')->selectRaw('c.name as category,sum(quantity) as units')->groupBy('category')->orderByDesc('units')->pluck('units', 'category');
        $charts = ['Daily sales · USD' => ['line', $daily], 'Monthly revenue · USD' => ['bar', $monthly], 'Best sellers · units' => ['bar', $best], 'Sales by category · units' => ['bar', $category], 'New customers' => ['line', $growth]];

        return view('admin.overview', compact('stats', 'charts', 'low'));
    }

    private function sales(Request $r)
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);

        return Order::whereStatus('paid')->when($r->from, fn ($q) => $q->where('paid_at', '>=', $r->date('from')->startOfDay()))->when($r->to, fn ($q) => $q->where('paid_at', '<=', $r->date('to')->endOfDay()))->latest('paid_at');
    }

    public function reports(Request $r)
    {
        $q = $this->sales($r);

        return view('admin.reports', ['total' => $q->sum('total'), 'orders' => $q->paginate(30)->withQueryString()]);
    }

    public function download(Request $r, string $format)
    {
        $q = $this->sales($r);
        if ($format === 'pdf') {
            return Pdf::loadView('pdf', ['orders' => $q->get(), 'total' => $q->sum('total')])->download('sales.pdf');
        }

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Reference', 'Paid at', 'Invoice', 'Subtotal USD', 'Discount USD', 'Total USD'], ',', '"', '');
            foreach ($q->cursor() as $o) {
                fputcsv($out, [$o->reference, $o->paid_at, $o->invoice, $o->subtotal / 100, $o->discount / 100, $o->total / 100], ',', '"', '');
            }
            fclose($out);
        }, 'sales.csv', ['Content-Type' => 'text/csv']);
    }
}

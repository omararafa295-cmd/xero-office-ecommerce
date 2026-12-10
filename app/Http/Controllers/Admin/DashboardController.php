<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    // Moved unchanged from AdminController::index().
    public function index(Request $request)
    {
        $filter = $request->filter ?? 'all';

        $startDate = match ($filter) {
            'today' => Carbon::today(),
            'week' => Carbon::now()->startOfWeek(),
            'month' => Carbon::now()->startOfMonth(),
            'year' => Carbon::now()->startOfYear(),
            default => null,
        };

        // الإحصائيات العلوية
        $total_products = Product::count();
        $total_orders = Order::where('status', '!=', 'cancelled')
            ->when($startDate, fn ($q) => $q->where('created_at', '>=', $startDate))
            ->count();
        $total_customers = User::where('is_admin', false)->when($startDate, fn ($q) => $q->where('created_at', '>=', $startDate))->count();
        $total_sales = Order::whereIn('status', ['shipped', 'delivered'])
            ->when($startDate, fn ($q) => $q->where('created_at', '>=', $startDate))
            ->sum('total_amount');

        $recent_orders = Order::where('status', '!=', 'cancelled')->latest()->take(5)->get();
        $best_sellers = Product::whereHas('orderItems')
            ->withCount(['orderItems as total_sold' => function ($query) {
                $query->select(DB::raw('sum(quantity)'));
            }])
            ->orderByDesc('total_sold')
            ->take(4)
            ->get();

        // الشارت الديناميكي
        $chartDates = [];
        $chartTotals = [];

        if ($filter == 'year' || $filter == 'all') {
            for ($i = 11; $i >= 0; $i--) {
                $date = Carbon::now()->startOfMonth()->subMonths($i);
                $chartDates[] = $date->format('M Y');
                $chartTotals[] = Order::whereMonth('created_at', $date->month)
                    ->whereYear('created_at', $date->year)
                    ->whereIn('status', ['shipped', 'delivered'])->sum('total_amount');
            }
        } elseif ($filter == 'month') {
            for ($i = 29; $i >= 0; $i--) {
                $date = Carbon::now()->subDays($i);
                $chartDates[] = $date->format('d M');
                $chartTotals[] = Order::whereDate('created_at', $date->format('Y-m-d'))
                    ->whereIn('status', ['shipped', 'delivered'])->sum('total_amount');
            }
        } elseif ($filter == 'today') {
            // لو اختار "اليوم": هنعرض المبيعات كل ساعتين
            for ($i = 11; $i >= 0; $i--) {
                $date = Carbon::now()->subHours($i * 2);
                $chartDates[] = $date->format('h A'); // مثلا 02 PM
                $start = $date->copy()->startOfHour();
                $end = $date->copy()->addHour()->endOfHour();
                $chartTotals[] = Order::whereBetween('created_at', [$start, $end])
                    ->whereIn('status', ['shipped', 'delivered'])->sum('total_amount');
            }
        } else {
            // الأسبوع
            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::now()->subDays($i);
                $chartDates[] = $date->format('d M');
                $chartTotals[] = Order::whereDate('created_at', $date->format('Y-m-d'))
                    ->whereIn('status', ['shipped', 'delivered'])->sum('total_amount');
            }
        }

        return view('admin.dashboard', compact(
            'total_products', 'total_orders', 'total_customers', 'total_sales',
            'filter', 'recent_orders', 'best_sellers', 'chartDates', 'chartTotals'
        ));
    }
}

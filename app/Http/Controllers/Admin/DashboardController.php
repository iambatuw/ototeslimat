<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ProductKey;
use App\Models\User;
use App\Support\StoreInsights;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $days = 14;
        $start = now()->subDays($days - 1)->startOfDay();

        $issued = ActivityLog::where('event', 'code.issued')->where('created_at', '>=', $start)
            ->pluck('created_at')
            ->countBy(fn (Carbon $at) => $at->format('Y-m-d'));

        $series = collect(range($days - 1, 0))->map(function ($ago) use ($issued) {
            $day = now()->subDays($ago);

            return ['label' => $day->format('d.m'), 'value' => $issued->get($day->format('Y-m-d'), 0)];
        });

        // Kaç kişi kod aldı: kayıtlı müşteriler kişi başına, hızlı onaydakiler anahtar başına sayılır.
        $people = fn ($since) => ActivityLog::where('event', 'code.issued')->where('created_at', '>=', $since)
            ->get(['user_id', 'product_key_id'])
            ->map(fn ($log) => $log->user_id ? 'u'.$log->user_id : 'k'.$log->product_key_id)
            ->unique()->count();

        $shared = \App\Support\Alerts::sharedKeys()->take(5);
        $sharedKeys = \App\Models\ProductKey::with(['account', 'package', 'customer'])->whereIn('id', $shared->keys())->get()->keyBy('id');

        return view('admin.dashboard', [
            'requests' => \App\Models\RightRequest::with(['user', 'account', 'key'])->where('status', 'pending')->oldest()->limit(8)->get(),
            'shared' => $shared->map(fn ($ips, $id) => (object) ['key' => $sharedKeys[$id] ?? null, 'ips' => $ips])->filter(fn ($row) => $row->key)->values(),
            'people' => ['period' => (int) $people($start), 'today' => (int) $people(now()->startOfDay())],
            'stats' => [
                'unused' => ProductKey::inStatus('unused')->count(),
                'active' => ProductKey::inStatus('active')->count(),
                'codes_month' => ActivityLog::where('event', 'code.issued')->where('created_at', '>=', now()->startOfMonth())->count(),
                'accounts' => Account::where('is_active', true)->count(),
                'customers' => User::where('role', User::ROLE_CUSTOMER)->count(),
            ],
            'series' => $series,
            'troubled' => StoreInsights::troubledAccounts(),
            'lowStock' => StoreInsights::lowStock(),
            'platforms' => StoreInsights::platforms(),
            'topCustomers' => StoreInsights::topCustomers(),
            // İlk kurulumda gösterilen adımlar
            'setup' => [
                'account' => Account::exists(),
                'key' => ProductKey::exists(),
                'sold' => ProductKey::whereNotNull('redeemed_at')->exists(),
            ],
            'codeRequests' => ActivityLog::with(['user:id,name,username,email,role', 'account:id,title,platform,deleted_at'])
                ->whereIn('event', ['code.issued', 'code.failed'])
                ->where(fn ($q) => $q->where('event', 'code.issued')
                    ->orWhereNull('meta')
                    ->orWhere('meta', 'not like', '%"reason":"no_mail"%'))
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }
}

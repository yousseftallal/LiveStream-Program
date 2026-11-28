<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['days' => ['nullable', 'integer', 'in:7,30,90']]);
        $days = (int) ($data['days'] ?? 30);
        $reports = $this->reports($days);

        return view('admin.analytics.index', ['days' => $days] + $reports);
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        $data = $request->validate(['days' => ['nullable', 'integer', 'in:7,30,90']]);
        $days = (int) ($data['days'] ?? 30);
        $start = now('UTC')->subDays($days - 1)->startOfDay();
        $auditLogger->record($request->user('admin'), 'admin_analytics.exported', 'analytics', null, null, [
            'days' => $days, 'from_utc' => $start->toDateString(), 'to_utc' => now('UTC')->toDateString(),
        ]);
        $rows = $this->csvRows($this->reports($days));

        return response()->streamDownload(static function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, [
                'report', 'period_utc', 'label', 'currency', 'count', 'amount', 'gross_coins', 'host_coins',
                'agency_coins', 'platform_coins', 'coin_amount', 'fiat_amount', 'messages', 'viewer_buckets',
                'gift_coins', 'watch_seconds',
            ]);
            foreach ($rows as $row) {
                fputcsv($output, array_map(self::csvSafe(...), $row));
            }
            fclose($output);
        }, 'admin-analytics.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, Collection<int, object>> */
    private function reports(int $days): array
    {
        $start = now('UTC')->subDays($days - 1)->startOfDay();

        $registrations = DB::table('users')->where('registered_at', '>=', $start)
            ->selectRaw('DATE(registered_at) AS day, COUNT(*) AS total')->groupByRaw('DATE(registered_at)')->orderBy('day')->get();
        $payments = DB::table('payment_transactions')->where('status', 'captured')->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) AS day, currency_code, COUNT(*) AS transactions, SUM(amount) AS total')
            ->groupByRaw('DATE(created_at), currency_code')->orderBy('day')->get();
        $paymentStatuses = DB::table('payment_transactions')->where('created_at', '>=', $start)
            ->select('status', 'currency_code')->selectRaw('COUNT(*) AS transactions, SUM(amount) AS total')
            ->groupBy('status', 'currency_code')->orderBy('status')->get();
        $gifts = DB::table('gift_transactions')->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS transactions, SUM(total_price_coins) AS gross_coins, SUM(host_earning_coins) AS host_coins, SUM(agency_commission_coins) AS agency_coins, SUM(platform_revenue_coins) AS platform_coins')
            ->groupByRaw('DATE(created_at)')->orderBy('day')->get();
        $topHosts = DB::table('host_earnings')->join('users', 'users.id', '=', 'host_earnings.host_user_id')
            ->where('host_earnings.earned_at', '>=', $start)->groupBy('host_earnings.host_user_id', 'users.username')
            ->orderByRaw('SUM(host_earnings.host_coins) DESC')->limit(10)
            ->select('host_earnings.host_user_id', 'users.username')
            ->selectRaw('SUM(host_earnings.gross_coins) AS gross_coins, SUM(host_earnings.host_coins) AS host_coins')->get();
        $agencyCommissions = DB::table('agency_commissions')->join('agencies', 'agencies.id', '=', 'agency_commissions.agency_id')
            ->where('agency_commissions.created_at', '>=', $start)
            ->select('agencies.id', 'agencies.name')->selectRaw('COUNT(*) AS commission_count, SUM(agency_commissions.amount_coins) AS commission_coins')
            ->groupBy('agencies.id', 'agencies.name')->orderByRaw('SUM(agency_commissions.amount_coins) DESC')->limit(10)->get();
        $withdrawals = DB::table('withdrawal_requests')->where('created_at', '>=', $start)
            ->select('status', 'unit_code')->selectRaw('COUNT(*) AS requests, SUM(coin_amount) AS coin_amount, SUM(fiat_amount) AS fiat_amount')
            ->groupBy('status', 'unit_code')->orderBy('status')->get();
        $liveStatistics = DB::table('live_room_statistics')->where('bucket_start', '>=', $start)
            ->selectRaw('DATE(bucket_start) AS day, SUM(unique_viewers) AS unique_viewer_buckets, SUM(messages_count) AS messages, SUM(gifts_coin_value) AS gift_coins, SUM(watch_seconds) AS watch_seconds')
            ->groupByRaw('DATE(bucket_start)')->orderBy('day')->get();

        return compact('registrations', 'payments', 'paymentStatuses', 'gifts', 'topHosts', 'agencyCommissions', 'withdrawals', 'liveStatistics');
    }

    /** @param array<string, Collection<int, object>> $reports
     * @return list<list<string|null|int|float>>
     */
    private function csvRows(array $reports): array
    {
        $rows = [];
        foreach ($reports['registrations'] as $row) {
            $rows[] = ['registrations', $row->day, 'New registrations', null, $row->total, null, null, null, null, null, null, null, null, null, null, null];
        }
        foreach ($reports['payments'] as $row) {
            $rows[] = ['captured_payments', $row->day, 'Captured', $row->currency_code, $row->transactions, $row->total, null, null, null, null, null, null, null, null, null, null];
        }
        foreach ($reports['paymentStatuses'] as $row) {
            $rows[] = ['payment_statuses', null, $row->status, $row->currency_code, $row->transactions, $row->total, null, null, null, null, null, null, null, null, null, null];
        }
        foreach ($reports['gifts'] as $row) {
            $rows[] = ['gift_economy', $row->day, 'Gift settlements', 'COIN', $row->transactions, null, $row->gross_coins, $row->host_coins, $row->agency_coins, $row->platform_coins, null, null, null, null, null, null];
        }
        foreach ($reports['topHosts'] as $row) {
            $rows[] = ['host_earnings', null, $row->username.' · #'.$row->host_user_id, 'COIN', null, null, $row->gross_coins, $row->host_coins, null, null, null, null, null, null, null, null];
        }
        foreach ($reports['agencyCommissions'] as $row) {
            $rows[] = ['agency_commissions', null, $row->name.' · #'.$row->id, 'COIN', $row->commission_count, null, null, null, $row->commission_coins, null, null, null, null, null, null, null];
        }
        foreach ($reports['withdrawals'] as $row) {
            $rows[] = ['withdrawals', null, $row->status, $row->unit_code, $row->requests, null, null, null, null, null, $row->coin_amount, $row->fiat_amount, null, null, null, null];
        }
        foreach ($reports['liveStatistics'] as $row) {
            $rows[] = ['live_statistics', $row->day, 'Room statistics buckets', null, null, null, null, null, null, null, null, null, $row->messages, $row->unique_viewer_buckets, $row->gift_coins, $row->watch_seconds];
        }

        return $rows;
    }

    private static function csvSafe(string|int|float|null $value): string
    {
        $value = (string) ($value ?? '');
        $first = ltrim($value)[0] ?? '';

        return in_array($first, ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}

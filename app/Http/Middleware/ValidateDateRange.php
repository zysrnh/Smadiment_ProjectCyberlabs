<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforce a 1-3 month (maximum 93 inclusive days) date range on /mk routes.
 * Rejects API requests beyond the limit quickly (HTTP 422) and clamps HTML page URLs with a warning.
 */
class ValidateDateRange
{
    public const MAX_DAYS = 93;

    public function handle(Request $request, Closure $next): Response
    {
        $rawStart = $request->query('start_date') ?? $request->input('start_date');
        $rawEnd   = $request->query('end_date') ?? $request->input('end_date');

        if (!is_string($rawStart) || !is_string($rawEnd) || trim($rawStart) === '' || trim($rawEnd) === '') {
            return $next($request);
        }

        try {
            $start = Carbon::parse($rawStart)->startOfDay();
            $end   = Carbon::parse($rawEnd)->startOfDay();
        } catch (\Throwable) {
            return $next($request);
        }

        $isInverted    = $start->gt($end);
        $inclusiveDays = $isInverted ? 0 : ($start->diffInDays($end) + 1);

        if (!$isInverted && $inclusiveDays <= self::MAX_DAYS) {
            return $next($request);
        }

        $isApi = $request->expectsJson()
            || $request->ajax()
            || $request->is('mk/api/*')
            || $request->is('mk/dashboard/chart-data');

        if ($isApi) {
            $msg = $isInverted
                ? 'Out of range: tanggal mulai tidak boleh lebih besar dari tanggal akhir.'
                : "Out of range: maksimal rentang tanggal 3 bulan (" . self::MAX_DAYS . " hari), diminta {$inclusiveDays} hari.";

            return response()->json([
                'success'        => false,
                'code'           => 'DATE_OUT_OF_RANGE',
                'error'          => $msg,
                'message'        => $msg,
                'max_days'       => self::MAX_DAYS,
                'requested_days' => $inclusiveDays,
            ], 422);
        }

        if ($request->isMethod('get')) {
            if ($isInverted) {
                [$start, $end] = [$end->copy(), $start->copy()];
            }

            if ($end->isSameDay($end->copy()->endOfMonth())) {
                $clampedStart = $end->copy()->subMonthsNoOverflow(2)->startOfMonth();
            } else {
                $clampedStart = $end->copy()->subDays(self::MAX_DAYS - 1);
            }

            if ($clampedStart->diffInDays($end) + 1 > self::MAX_DAYS) {
                $clampedStart = $end->copy()->subDays(self::MAX_DAYS - 1);
            }

            $clampedS = $clampedStart->format('Y-m-d');
            $clampedE = $end->format('Y-m-d');

            if ($request->hasSession()) {
                $warn = $isInverted
                    ? "Rentang tanggal tidak valid ({$rawStart} – {$rawEnd}) — disesuaikan ke {$clampedS} – {$clampedE}."
                    : "Out of range: rentang {$rawStart} – {$rawEnd} ({$inclusiveDays} hari) melebihi batas maksimal 3 bulan (" . self::MAX_DAYS . " hari). Otomatis dibatasi ke {$clampedS} – {$clampedE}.";
                $request->session()->flash('date_out_of_range_warning', $warn);
            }

            return redirect()->to($request->fullUrlWithQuery([
                'start_date' => $clampedS,
                'end_date'   => $clampedE,
            ]));
        }

        return response()->json([
            'success' => false,
            'code'    => 'DATE_OUT_OF_RANGE',
            'error'   => 'Out of range: maksimal rentang tanggal 3 bulan (' . self::MAX_DAYS . ' hari).',
        ], 422);
    }
}

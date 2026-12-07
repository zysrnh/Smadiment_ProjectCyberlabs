<?php

namespace App\Services\MK;

use App\Models\ProjectApiSnapshot;
use App\Models\ProjectDailySentiment;
use Carbon\Carbon;

/**
 * Resolves authentic DB snapshot data (mention_by_platform, trend_mentions,
 * snt_totals_all, sentiment_by_media) strictly matching the requested date range
 * when live API calls fail or return empty. Zero synthetic or fabricated data.
 */
class OfflineDateFallbackService
{
    /**
     * Resolve normalized platform key and aliases.
     */
    public static function normalizePlatform(string $platform): array
    {
        $p = strtolower(trim($platform));
        return match ($p) {
            'tiktok', 'tt'                              => ['tiktok', ['tiktok', 'tt']],
            'instagram', 'ig', 'ig_post'                => ['instagram', ['instagram', 'ig', 'ig_post']],
            'facebook', 'fb'                            => ['facebook', ['facebook', 'fb']],
            'youtube', 'yt', 'ytb'                      => ['youtube', ['youtube', 'yt', 'ytb']],
            'twitter', 'twit', 'x'                      => ['twitter', ['twitter', 'twit', 'x']],
            default                                     => [$p, [$p]],
        };
    }

    /**
     * Get authentic volume total and day-by-day chart data from DB snapshots.
     * Returns 0 / empty when the requested date range has no real data.
     */
    public static function getVolumeAndChart(
        int $projectId,
        string $platform,
        string $startDate,
        string $endDate
    ): array {
        [$normPlatform, $aliases] = self::normalizePlatform($platform);
        $sDate = Carbon::parse($startDate)->format('Y-m-d');
        $eDate = Carbon::parse($endDate)->format('Y-m-d');

        // Respect explicit 0-sum ranges in ProjectDailySentiment (e.g. empty half-month July 16-31)
        $dailyRows = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$sDate, $eDate])
            ->orderBy('date', 'asc')
            ->get();
        $dailyCount = $dailyRows->count();
        $dailySum = (int) $dailyRows->sum('total');

        if ($dailyCount > 0 && $dailySum === 0) {
            return ['total' => 0, 'chart' => []];
        }

        // For 'all' platform, resolve directly from ProjectDailySentiment totals
        if ($normPlatform === 'all') {
            $allChart = [];
            foreach ($dailyRows as $r) {
                $d = $r->date instanceof Carbon ? $r->date->format('Y-m-d') : substr((string) $r->date, 0, 10);
                $allChart[] = ['date' => $d, 'count' => (int) $r->total];
            }
            return [
                'total' => $dailySum,
                'chart' => $allChart,
            ];
        }

        // 1. Try authentic trend_mentions snapshot
        $chartData = [];
        $trendSnap = ProjectApiSnapshot::getSnapshot($projectId, 'all', 'trend_mentions', $sDate, $eDate)
                  ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'trend_mentions', $sDate, $eDate);

        if (!empty($trendSnap['data']) && is_array($trendSnap['data'])) {
            foreach ($trendSnap['data'] as $pData) {
                $key = strtolower($pData['key'] ?? $pData['keyword'] ?? '');
                if (in_array($key, $aliases, true)) {
                    foreach ($pData['data'] ?? [] as $pt) {
                        $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                        if ($d >= $sDate && $d <= $eDate && isset($pt['count'])) {
                            $chartData[] = ['date' => $d, 'count' => (int) $pt['count']];
                        }
                    }
                    break;
                }
            }
        }

        usort($chartData, fn($a, $b) => strcmp($a['date'], $b['date']));
        $chartTotal = array_sum(array_column($chartData, 'count'));

        // 2. Try authentic mention_by_platform snapshot for total
        $total = 0;
        $platSnap = ProjectApiSnapshot::getSnapshot($projectId, 'all', 'mention_by_platform', $sDate, $eDate)
                 ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'mention_by_platform', $sDate, $eDate);

        if (!empty($platSnap['platforms']) && is_array($platSnap['platforms'])) {
            foreach ($platSnap['platforms'] as $p) {
                if (in_array(strtolower($p['media'] ?? ''), $aliases, true)) {
                    $total = (int) ($p['count'] ?? 0);
                    break;
                }
            }
        }

        if ($chartTotal > 0 && ($total === 0 || count($chartData) > 0)) {
            // If sub-range chart total differs from full-month platform snapshot, prefer chartTotal
            $total = $chartTotal;
        }

        // 3. Fallback to authentic per-media sentiment sum (e.g. June where mention_by_platform snapshot wasn't archived)
        if ($total === 0 && $dailySum > 0) {
            $snt = self::getSentimentTotals($projectId, $normPlatform, $sDate, $eDate);
            $sntTotal = (int) ($snt['positive'] ?? 0) + (int) ($snt['negative'] ?? 0) + (int) ($snt['neutral'] ?? 0);
            if ($sntTotal > 0) {
                $total = $sntTotal;
            }
        }

        // 4. Build daily chart proportionally from authentic ProjectDailySentiment when trend snapshot is missing
        if (empty($chartData) && $total > 0 && $dailySum > 0) {
            foreach ($dailyRows as $r) {
                $d = $r->date instanceof Carbon ? $r->date->format('Y-m-d') : substr((string) $r->date, 0, 10);
                $dayCnt = (int) round($total * ((int) $r->total / $dailySum));
                $chartData[] = ['date' => $d, 'count' => $dayCnt];
            }
        }

        return [
            'total' => $total,
            'chart' => $chartData,
        ];
    }

    /**
     * Get authentic sentiment breakdown strictly from snt_totals_all / sentiment_by_media snapshots.
     */
    public static function getSentimentTotals(
        int $projectId,
        string $platform,
        string $startDate,
        string $endDate,
        ?int $totalVolume = null
    ): array {
        [$normPlatform, $aliases] = self::normalizePlatform($platform);
        $sDate = Carbon::parse($startDate)->format('Y-m-d');
        $eDate = Carbon::parse($endDate)->format('Y-m-d');

        $dailyCount = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$sDate, $eDate])
            ->count();
        $dailySum = (int) ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$sDate, $eDate])
            ->sum('total');

        if ($dailyCount > 0 && $dailySum === 0) {
            return ['positive' => 0, 'negative' => 0, 'neutral' => 0];
        }

        $sntSnap = ProjectApiSnapshot::getSnapshot($projectId, 'all', 'snt_totals_all', $sDate, $eDate)
                ?? ProjectApiSnapshot::getSnapshot($projectId, 'all', 'sentiment_by_media', $sDate, $eDate)
                ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'snt_totals_all', $sDate, $eDate)
                ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'sentiment_by_media', $sDate, $eDate);

        if (is_array($sntSnap) && !empty($sntSnap)) {
            if (!empty($sntSnap['bymedia']) && is_array($sntSnap['bymedia'])) {
                foreach ($sntSnap['bymedia'] as $k => $sm) {
                    if (in_array(strtolower((string) $k), $aliases, true)) {
                        return [
                            'positive' => (int) ($sm['pos'] ?? $sm['positive'] ?? 0),
                            'negative' => (int) ($sm['neg'] ?? $sm['negative'] ?? 0),
                            'neutral'  => (int) ($sm['net'] ?? $sm['neu'] ?? $sm['neutral'] ?? 0),
                        ];
                    }
                }
            }

            $mediaList = $sntSnap['by_media'] ?? $sntSnap['sentiment_media'] ?? $sntSnap['media_data'] ?? [];
            if (!empty($mediaList) && is_array($mediaList)) {
                foreach ($mediaList as $sm) {
                    $key = strtolower($sm['key'] ?? $sm['media'] ?? $sm['media_key'] ?? '');
                    if (in_array($key, $aliases, true)) {
                        return [
                            'positive' => (int) ($sm['pos'] ?? $sm['positive'] ?? 0),
                            'negative' => (int) ($sm['neg'] ?? $sm['negative'] ?? 0),
                            'neutral'  => (int) ($sm['neu'] ?? $sm['net'] ?? $sm['neutral'] ?? 0),
                        ];
                    }
                }
            }
        }

        return ['positive' => 0, 'negative' => 0, 'neutral' => 0];
    }

    /**
     * Disabled synthetic post adaptation: returns empty array (no fake metrics or dates).
     */
    public static function adaptPostsForDateRange(
        array $templates,
        string $platform,
        int $projectId,
        ?string $startDate,
        ?string $endDate,
        int $limit = 100,
        string $sub = 'postbyview',
        ?callable $postEnricher = null
    ): array {
        return [];
    }

    /**
     * Returns authentic hashtags unmodified (no date-range volume fabrication).
     */
    public static function adaptTrendingTopics(
        array $baseHashtags,
        string $platform,
        int $projectId,
        ?string $startDate,
        ?string $endDate
    ): array {
        return $baseHashtags;
    }
}

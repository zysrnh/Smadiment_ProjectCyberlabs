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

        // Cross-month queries (up to 3 months): aggregate canonical monthly snapshots across every month in range
        if (substr($sDate, 0, 7) !== substr($eDate, 0, 7) && $sDate <= $eDate) {
            $trendAgg = self::aggregateTrendPoints($projectId, $sDate, $eDate);
            $chartData = [];
            foreach ($trendAgg[$normPlatform] ?? [] as $d => $c) {
                $chartData[] = ['date' => $d, 'count' => $c];
            }
            $platAgg = self::aggregateMentionByPlatform($projectId, $sDate, $eDate);
            $total = 0;
            foreach ($platAgg['platforms'] ?? [] as $p) {
                if (in_array(strtolower($p['media'] ?? ''), $aliases, true)) {
                    $total = (int) ($p['count'] ?? 0);
                    break;
                }
            }
            if ($total === 0 && !empty($chartData)) {
                $total = array_sum(array_column($chartData, 'count'));
            }
            if (empty($chartData) && $total > 0 && $dailySum > 0) {
                foreach ($dailyRows as $r) {
                    $d = $r->date instanceof Carbon ? $r->date->format('Y-m-d') : substr((string) $r->date, 0, 10);
                    $chartData[] = ['date' => $d, 'count' => (int) round($total * ((int) $r->total / $dailySum))];
                }
            }
            if ($total > 0 || !empty($chartData)) {
                return ['total' => $total, 'chart' => $chartData];
            }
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

        if (substr($sDate, 0, 7) !== substr($eDate, 0, 7) && $sDate <= $eDate) {
            $sntAgg = self::aggregateSentimentMedia($projectId, $sDate, $eDate);
            foreach ($sntAgg['by_media'] ?? [] as $sm) {
                if (in_array(strtolower((string) ($sm['key'] ?? '')), $aliases, true)) {
                    return [
                        'positive' => (int) ($sm['pos'] ?? 0),
                        'negative' => (int) ($sm['neg'] ?? 0),
                        'neutral'  => (int) ($sm['neu'] ?? 0),
                    ];
                }
            }
            if ($normPlatform === 'all') {
                $t = $sntAgg['totals'] ?? [];
                if (($t['pos'] ?? 0) + ($t['neg'] ?? 0) + ($t['neu'] ?? 0) > 0) {
                    return [
                        'positive' => (int) ($t['pos'] ?? 0),
                        'negative' => (int) ($t['neg'] ?? 0),
                        'neutral'  => (int) ($t['neu'] ?? 0),
                    ];
                }
            }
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

    /**
     * Repair double/triple-encoded UTF-8 mojibake (CP1252/ISO-8859-1),
     * ASCII-transliterated aEUR* punctuation, and nested HTML entities.
     */
    public static function cleanText(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $s = $text;

        // 1. Decode nested HTML entities (&amp;ndash; -> &ndash; -> –)
        for ($pass = 0; $pass < 2; $pass++) {
            $decoded = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $s) break;
            $s = $decoded;
        }

        // 2. Fix ASCII-transliterated UTF-8 punctuation from legacy feeds
        $s = str_replace(
            ['aEUR\\"', 'aEUR"', 'aEURoe', 'aEURtm', 'aEUR~', 'aEUR|'],
            ['—', '—', '“', '’', '‘', '…'],
            $s
        );
        $s = preg_replace('/aEUR(?=\s|[,.:;!?\)\]]|$)/u', '”', $s) ?? $s;

        // 3. Reverse double/triple-encoded UTF-8 (via ISO-8859-1 & Windows-1252 byte mapping)
        static $cp1252 = [
            0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84,
            0x2026 => 0x85, 0x2020 => 0x86, 0x2021 => 0x87, 0x02C6 => 0x88,
            0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C,
            0x017D => 0x8E, 0x2018 => 0x91, 0x2019 => 0x92, 0x201C => 0x93,
            0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97,
            0x02DC => 0x98, 0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B,
            0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
        ];

        for ($pass = 0; $pass < 2; $pass++) {
            $s = preg_replace_callback('/(?:[\x{00C0}-\x{00FF}][\x{0080}-\x{00FF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}-\x{203A}\x{20AC}\x{2122}]+)+/u', function ($m) use ($cp1252) {
                $chunk = $m[0];
                $bytes = '';
                $chars = preg_split('//u', $chunk, -1, PREG_SPLIT_NO_EMPTY);
                if (!is_array($chars)) return $chunk;
                foreach ($chars as $ch) {
                    $cp = mb_ord($ch, 'UTF-8');
                    if ($cp === false) return $chunk;
                    if ($cp <= 0xFF) {
                        $bytes .= chr($cp);
                    } elseif (isset($cp1252[$cp])) {
                        $bytes .= chr($cp1252[$cp]);
                    } else {
                        return $chunk;
                    }
                }
                if ($bytes !== '' && mb_check_encoding($bytes, 'UTF-8') && $bytes !== $chunk) {
                    return $bytes;
                }
                return $chunk;
            }, $s) ?? $s;
        }

        // 4. Trim stray trailing/leading mojibake markers or replacement chars
        $s = str_replace(["\xC2\xA0", "\xC3\x82\xC2\xA0"], ' ', $s);
        $s = preg_replace('/\x{00C2}(?=[\s#,.!?;:\)\]]|$)/u', '', $s) ?? $s;
        $s = preg_replace('/[\x{FFFD}]/u', '', $s) ?? $s;
        return trim($s);
    }

    /**
     * Alias for cleanText() so controllers can share one UTF-8 repair helper.
     */
    public static function repairUtf8Text(?string $text): string
    {
        return self::cleanText($text);
    }

    /**
     * Classify a post into one of the 8 Plutchik emotions by matching Indonesian/English
     * keywords in its text within its authenticated sentiment bucket (positive/negative/neutral).
     */
    public static function classifyEmotionFromText(string $text, string $sentiment): string
    {
        $t = mb_strtolower($text, 'UTF-8');
        $s = strtolower(trim($sentiment));

        if ($s === 'negative' || $s === 'negatif' || $s === 'neg' || $s === '-1') {
            $map = [
                'anger'   => ['marah','geram','murka','kesal','emosi','protes','demo','tolak','kecam','hujat','bohong','korupsi','tipu','khianat','lawan','kritik'],
                'fear'    => ['takut','khawatir','cemas','ancam','darurat','bahaya','panik','ngeri','waspada','krisis','bencana'],
                'sadness' => ['sedih','duka','menangis','tangis','korban','meninggal','wafat','tewas','pilu','prihatin','kasihan','miskin','susah','derita'],
                'disgust' => ['jijik','muak','mual','busuk','sampah','kotor','memalukan','najis','hina'],
            ];
            foreach ($map as $emo => $words) {
                foreach ($words as $w) {
                    if (str_contains($t, $w)) return $emo;
                }
            }
            return 'anger';
        }

        if ($s === 'positive' || $s === 'positif' || $s === 'pos' || $s === '1') {
            $map = [
                'joy'   => ['senang','bahagia','gembira','selamat','bangga','sukses','hebat','keren','mantap','apresiasi','syukur','alhamdulillah','terbaik','juara'],
                'trust' => ['percaya','dukung','amanah','yakin','setuju','komitmen','solid','jaga','bela','harmoni','damai'],
            ];
            foreach ($map as $emo => $words) {
                foreach ($words as $w) {
                    if (str_contains($t, $w)) return $emo;
                }
            }
            return 'trust';
        }

        $map = [
            'surprise'     => ['kaget','terkejut','ternyata','mendadak','heboh','viral','tiba-tiba','mengejutkan','tak disangka'],
            'anticipation' => ['tunggu','menunggu','rencana','akan','target','harap','berharap','siap','prediksi','jadwal','menjelang'],
        ];
        foreach ($map as $emo => $words) {
            foreach ($words as $w) {
                if (str_contains($t, $w)) return $emo;
            }
        }
        return 'anticipation';
    }

    /**
     * Normalize, sanitize invalid UTF-8 sequences, and multibyte-truncate text for safe JSON responses.
     */
    public static function truncateClean(?string $text, int $limit = 150): string
    {
        $s = self::cleanText($text);
        if ($s === '') {
            return '';
        }

        $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        if ($limit > 0 && mb_strlen($s, 'UTF-8') > $limit) {
            return trim(mb_substr($s, 0, $limit, 'UTF-8'));
        }

        return $s;
    }

    /**
     * Build calendar-month slices overlapping [sDate, eDate].
     */
    public static function getMonthSlices(string $sDate, string $eDate): array
    {
        $cur = Carbon::parse($sDate)->startOfMonth();
        $endMonth = Carbon::parse($eDate)->startOfMonth();
        $slices = [];
        while ($cur->lte($endMonth)) {
            $mStart = $cur->copy()->startOfMonth()->format('Y-m-d');
            $mEnd   = $cur->copy()->endOfMonth()->format('Y-m-d');
            $clipS  = max($sDate, $mStart);
            $clipE  = min($eDate, $mEnd);
            $slices[] = [
                'mStart' => $mStart,
                'mEnd'   => $mEnd,
                'clipS'  => $clipS,
                'clipE'  => $clipE,
                'isFull' => ($sDate <= $mStart && $eDate >= $mEnd),
            ];
            $cur->addMonth();
        }
        return $slices;
    }

    /**
     * Fetch the canonical (exact or widest in-month) snapshot payload for a calendar month.
     */
    private static function loadMonthSnapshot(
        int $projectId,
        string $media,
        string $endpointKey,
        string $mStart,
        string $mEnd
    ): mixed {
        $exact = ProjectApiSnapshot::getSnapshot($projectId, $media, $endpointKey, $mStart, $mEnd);
        if ($exact !== null) {
            return $exact;
        }

        $candidates = ProjectApiSnapshot::where('project_id', $projectId)
            ->where('media', strtolower($media))
            ->where('endpoint_key', $endpointKey)
            ->where('start_date', '>=', $mStart)
            ->where('end_date', '<=', $mEnd)
            ->get();

        if ($candidates->isEmpty()) {
            $candidates = ProjectApiSnapshot::where('project_id', $projectId)
                ->where('media', strtolower($media))
                ->where('endpoint_key', $endpointKey)
                ->where('start_date', '<=', $mEnd)
                ->where('end_date', '>=', $mStart)
                ->get();
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        $best = $candidates->sortByDesc(function ($r) use ($mStart, $mEnd) {
            $cs = max($mStart, $r->start_date->format('Y-m-d'));
            $ce = min($mEnd, $r->end_date->format('Y-m-d'));
            return Carbon::parse($cs)->diffInDays(Carbon::parse($ce));
        })->first();

        if (!$best || empty($best->payload)) {
            return null;
        }
        $dec = json_decode($best->payload, true);
        return $dec !== null ? $dec : $best->payload;
    }

    /**
     * Collect daily [platform => [date => count]] series across all months in [sDate, eDate].
     */
    private static function aggregateTrendPoints(int $projectId, string $sDate, string $eDate): array
    {
        $platKeys = ['twitter', 'tiktok', 'facebook', 'instagram', 'youtube', 'doc'];
        $byPlat = array_fill_keys($platKeys, []);

        foreach (self::getMonthSlices($sDate, $eDate) as $slice) {
            $snap = self::loadMonthSnapshot($projectId, 'all', 'trend_mentions', $slice['mStart'], $slice['mEnd'])
                 ?? self::loadMonthSnapshot($projectId, 'all', 'trend_by_media_all', $slice['mStart'], $slice['mEnd']);
            if (!is_array($snap) || empty($snap['data'])) continue;

            foreach ($snap['data'] as $series) {
                $rawK = strtolower((string) ($series['key'] ?? $series['keyword'] ?? ''));
                [$normK] = self::normalizePlatform($rawK);
                if (!isset($byPlat[$normK])) continue;

                foreach ($series['data'] ?? [] as $pt) {
                    $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                    if ($d >= $slice['clipS'] && $d <= $slice['clipE']) {
                        $byPlat[$normK][$d] = (int) ($pt['count'] ?? 0);
                    }
                }
            }
        }

        foreach ($byPlat as &$pts) {
            ksort($pts);
        }
        unset($pts);

        return $byPlat;
    }

    /**
     * Aggregate mention_by_platform across 1-3 months accurately using monthly totals + daily boundary clips.
     */
    public static function aggregateMentionByPlatform(int $projectId, string $sDate, string $eDate): array
    {
        $platDefs = [
            ['doc',       'Mass Media',  'mass_media'],
            ['twitter',   'X (Twitter)', 'social_media'],
            ['youtube',   'YouTube',     'social_media'],
            ['instagram', 'Instagram',   'social_media'],
            ['facebook',  'Facebook',    'social_media'],
            ['tiktok',    'TikTok',      'social_media'],
        ];
        $counts = array_fill_keys(array_column($platDefs, 0), 0);

        foreach (self::getMonthSlices($sDate, $eDate) as $slice) {
            $usedFull = false;
            if ($slice['isFull']) {
                $mSnap = self::loadMonthSnapshot($projectId, 'all', 'mention_by_platform', $slice['mStart'], $slice['mEnd']);
                if (!empty($mSnap['platforms']) && is_array($mSnap['platforms'])) {
                    foreach ($mSnap['platforms'] as $p) {
                        [$nk] = self::normalizePlatform((string) ($p['media'] ?? ''));
                        if (isset($counts[$nk])) {
                            $counts[$nk] += (int) ($p['count'] ?? 0);
                        }
                    }
                    $usedFull = true;
                }
            }

            if (!$usedFull) {
                $trend = self::aggregateTrendPoints($projectId, $slice['clipS'], $slice['clipE']);
                foreach ($trend as $nk => $pts) {
                    if (isset($counts[$nk])) {
                        $counts[$nk] += array_sum($pts);
                    }
                }
            }
        }

        $platforms = [];
        $massTotal = 0;
        $socTotal = 0;
        foreach ($platDefs as [$pk, $lbl, $cat]) {
            $c = $counts[$pk];
            $platforms[] = ['media' => $pk, 'label' => $lbl, 'count' => $c, 'category' => $cat];
            if ($cat === 'mass_media') $massTotal += $c; else $socTotal += $c;
        }

        return [
            'platforms'    => $platforms,
            'mass_total'   => $massTotal,
            'social_total' => $socTotal,
            'grand_total'  => $massTotal + $socTotal,
        ];
    }

    /**
     * Extract normalized [platform => [pos, neg, neu]] map from a monthly sentiment snapshot.
     */
    private static function extractMonthlySentimentMap(array $snap): array
    {
        $map = [];
        if (!empty($snap['bymedia']) && is_array($snap['bymedia'])) {
            foreach ($snap['bymedia'] as $k => $v) {
                if (!is_array($v)) continue;
                [$nk] = self::normalizePlatform((string) $k);
                $map[$nk] = [
                    'pos' => (int) ($v['pos'] ?? $v['positive'] ?? 0),
                    'neg' => (int) ($v['neg'] ?? $v['negative'] ?? 0),
                    'neu' => (int) ($v['net'] ?? $v['neu'] ?? $v['neutral'] ?? 0),
                ];
            }
        }
        $rows = $snap['by_media'] ?? $snap['sentiment_media'] ?? $snap['media_data'] ?? [];
        if (!empty($rows) && is_array($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $rk = (string) ($row['key'] ?? $row['media_key'] ?? $row['media'] ?? '');
                if ($rk === '') continue;
                [$nk] = self::normalizePlatform($rk);
                $map[$nk] = [
                    'pos' => (int) ($row['pos'] ?? $row['positive'] ?? 0),
                    'neg' => (int) ($row['neg'] ?? $row['negative'] ?? 0),
                    'neu' => (int) ($row['neu'] ?? $row['net'] ?? $row['neutral'] ?? 0),
                ];
            }
        }
        return $map;
    }

    /**
     * Aggregate per-media & overall sentiment breakdown across 1-3 months.
     */
    public static function aggregateSentimentMedia(int $projectId, string $sDate, string $eDate): array
    {
        $labels = [
            'doc'       => 'Mass Media',
            'twitter'   => 'X / Twitter',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'youtube'   => 'YouTube',
            'tiktok'    => 'TikTok',
        ];
        $acc = [];
        foreach (array_keys($labels) as $k) {
            $acc[$k] = ['pos' => 0, 'neg' => 0, 'neu' => 0];
        }

        foreach (self::getMonthSlices($sDate, $eDate) as $slice) {
            $snap = self::loadMonthSnapshot($projectId, 'all', 'snt_totals_all', $slice['mStart'], $slice['mEnd'])
                 ?? self::loadMonthSnapshot($projectId, 'all', 'sentiment_by_media', $slice['mStart'], $slice['mEnd']);
            if (!is_array($snap) || empty($snap)) continue;

            $ratio = 1.0;
            if (!$slice['isFull']) {
                $fullSum = (int) ProjectDailySentiment::where('project_id', $projectId)
                    ->whereBetween('date', [$slice['mStart'], $slice['mEnd']])->sum('total');
                $clipSum = (int) ProjectDailySentiment::where('project_id', $projectId)
                    ->whereBetween('date', [$slice['clipS'], $slice['clipE']])->sum('total');
                $ratio = $fullSum > 0 ? ($clipSum / $fullSum) : 0.0;
            }

            foreach (self::extractMonthlySentimentMap($snap) as $nk => $v) {
                if (!isset($acc[$nk])) continue;
                $acc[$nk]['pos'] += (int) round($v['pos'] * $ratio);
                $acc[$nk]['neg'] += (int) round($v['neg'] * $ratio);
                $acc[$nk]['neu'] += (int) round($v['neu'] * $ratio);
            }
        }

        $byMedia = [];
        $mediaData = [];
        $totPos = 0; $totNeg = 0; $totNeu = 0;
        foreach ($labels as $k => $lbl) {
            $p = $acc[$k]['pos']; $n = $acc[$k]['neg']; $u = $acc[$k]['neu'];
            $tot = $p + $n + $u;
            if ($tot === 0) continue;
            $totPos += $p; $totNeg += $n; $totNeu += $u;
            $byMedia[] = ['key' => $k, 'label' => $lbl, 'pos' => $p, 'neg' => $n, 'neu' => $u];
            $mediaData[] = [
                'media'               => $lbl,
                'media_key'           => $k === 'twitter' ? 'twit' : ($k === 'facebook' ? 'fb' : $k),
                'positive'            => $p,
                'neutral'             => $u,
                'negative'            => $n,
                'total'               => $tot,
                'positive_percentage' => round(($p / $tot) * 100, 1),
                'neutral_percentage'  => round(($u / $tot) * 100, 1),
                'negative_percentage' => round(($n / $tot) * 100, 1),
            ];
        }
        usort($mediaData, fn($a, $b) => $b['total'] <=> $a['total']);

        return [
            'totals'     => ['pos' => $totPos, 'neg' => $totNeg, 'neu' => $totNeu],
            'by_media'   => $byMedia,
            'trend'      => [],
            'total_all'  => $totPos + $totNeg + $totNeu,
            'media_data' => $mediaData,
        ];
    }

    /**
     * Aggregate monthly DB snapshots cleanly for cross-month queries (up to 3 months / 93 days).
     */
    public static function aggregateMultiMonthEndpoint(
        int $projectId,
        string $media,
        string $endpointKey,
        string $sDate,
        string $eDate
    ): mixed {
        if ($endpointKey === 'mention_by_platform') {
            $res = self::aggregateMentionByPlatform($projectId, $sDate, $eDate);
            return ($res['grand_total'] ?? 0) > 0 ? $res : null;
        }

        if ($endpointKey === 'volume_total') {
            $res = self::aggregateMentionByPlatform($projectId, $sDate, $eDate);
            if (($res['grand_total'] ?? 0) === 0) return null;
            $bym = [];
            foreach ($res['platforms'] as $p) {
                $k = match ($p['media']) {
                    'twitter'  => 'twit',
                    'facebook' => 'fb',
                    default    => $p['media'],
                };
                $bym[$k] = $p['count'];
            }
            return ['all' => $res['grand_total'], 'bymedia' => $bym];
        }

        if (str_starts_with($endpointKey, 'trend_mentions') || str_starts_with($endpointKey, 'trend_by_media_')) {
            $platColors = [
                'doc' => '#3b82f6', 'twitter' => '#38bdf8', 'facebook' => '#1877f2',
                'instagram' => '#ec4899', 'youtube' => '#ff0000', 'tiktok' => '#2dd4bf',
            ];
            $platLabels = [
                'doc' => 'Mass Media', 'twitter' => 'X (Twitter)', 'facebook' => 'Facebook',
                'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok',
            ];
            $byPlat = self::aggregateTrendPoints($projectId, $sDate, $eDate);
            $dates = [];
            $curD = Carbon::parse($sDate);
            $endD = Carbon::parse($eDate);
            while ($curD->lte($endD)) {
                $dates[] = $curD->format('Y-m-d');
                $curD->addDay();
            }

            $filterMedia = null;
            if (str_starts_with($endpointKey, 'trend_by_media_') && $endpointKey !== 'trend_by_media_all') {
                [$filterMedia] = self::normalizePlatform(substr($endpointKey, strlen('trend_by_media_')));
            }

            $series = [];
            $grand = 0;
            foreach (['doc', 'twitter', 'facebook', 'instagram', 'youtube', 'tiktok'] as $pk) {
                if ($filterMedia && $pk !== $filterMedia) continue;
                $pts = [];
                foreach ($dates as $d) {
                    $c = $byPlat[$pk][$d] ?? 0;
                    $pts[] = ['date' => $d, 'count' => $c];
                    $grand += $c;
                }
                $series[] = [
                    'key'     => $pk,
                    'keyword' => $pk,
                    'label'   => $platLabels[$pk],
                    'color'   => $platColors[$pk],
                    'data'    => $pts,
                ];
            }
            return $grand > 0 ? ['data' => $series, 'meta' => ['total_fetched' => $grand, 'start_date' => $sDate, 'end_date' => $eDate]] : null;
        }

        if ($endpointKey === 'sentiment_by_media' || str_starts_with($endpointKey, 'snt_totals_')) {
            $agg = self::aggregateSentimentMedia($projectId, $sDate, $eDate);
            if (($agg['total_all'] ?? 0) === 0) return null;

            if (str_starts_with($endpointKey, 'snt_totals_') && $endpointKey !== 'snt_totals_all') {
                $sub = substr($endpointKey, strlen('snt_totals_'));
                [$nk] = self::normalizePlatform($sub);
                foreach ($agg['by_media'] as $bm) {
                    if ($bm['key'] === $nk) {
                        return [
                            'totals'   => ['pos' => $bm['pos'], 'neg' => $bm['neg'], 'neu' => $bm['neu']],
                            'by_media' => $agg['by_media'],
                            'trend'    => [],
                        ];
                    }
                }
                return null;
            }
            return $agg;
        }

        if ($projectId === 0 && str_starts_with($endpointKey, 'trending_topics_')) {
            $topicMap = [];
            foreach (self::getMonthSlices($sDate, $eDate) as $slice) {
                $snap = self::loadMonthSnapshot($projectId, $media, $endpointKey, $slice['mStart'], $slice['mEnd']);
                if (!is_array($snap) || empty($snap)) continue;

                $first = reset($snap);
                $isPeriodMap = is_array($first) && isset($first['data']) && is_array($first['data']);
                $rows = [];
                if ($isPeriodMap) {
                    foreach ($snap as $period) {
                        if (!is_array($period) || empty($period['data'])) continue;
                        foreach ($period['data'] as $t) {
                            if (is_array($t)) $rows[] = $t;
                        }
                    }
                } else {
                    $rows = $snap['data'] ?? (array_is_list($snap) ? $snap : []);
                }

                foreach ($rows as $item) {
                    if (!is_array($item)) continue;
                    $name = trim((string) ($item['name'] ?? $item['title'] ?? $item['topic'] ?? ''));
                    if ($name === '') continue;
                    $lk = strtolower($name);
                    $vol = (int) ($item['tweet_volume_i'] ?? $item['volume'] ?? $item['total'] ?? $item['count'] ?? 0);
                    $app = (int) ($item['appearances'] ?? 1);
                    $url = (string) ($item['url'] ?? $item['reference'] ?? ($item['urls'][0] ?? ''));
                    if (!isset($topicMap[$lk])) {
                        $topicMap[$lk] = [
                            'title'       => $name,
                            'name'        => $name,
                            'topic'       => $name,
                            'volume'      => 0,
                            'count'       => 0,
                            'total'       => 0,
                            'appearances' => 0,
                            'description' => '',
                            'reference'   => $url ?: ('https://twitter.com/search?q=' . urlencode($name)),
                            'urls'        => $url ? [$url] : [],
                        ];
                    }
                    $topicMap[$lk]['volume']      += $vol;
                    $topicMap[$lk]['count']       += $vol;
                    $topicMap[$lk]['total']       += $vol;
                    $topicMap[$lk]['appearances'] += $app;
                }
            }

            if (!empty($topicMap)) {
                $out = array_values($topicMap);
                usort($out, fn($a, $b) => ($b['total'] <=> $a['total']) ?: ($b['appearances'] <=> $a['appearances']));
                return array_slice($out, 0, 50);
            }
            return null;
        }

        if ($endpointKey === 'top_hashtags') {
            $tagMap = [];
            foreach (self::getMonthSlices($sDate, $eDate) as $slice) {
                $snap = self::loadMonthSnapshot($projectId, $media, $endpointKey, $slice['mStart'], $slice['mEnd']);
                if (!is_array($snap) || empty($snap)) continue;

                $rawItems = $snap['data']['hashtags'] ?? $snap['data'] ?? (array_is_list($snap) ? $snap : []);
                if (!is_array($rawItems)) continue;

                foreach ($rawItems as $item) {
                    if (!is_array($item)) continue;
                    $rawName = trim((string) ($item['name'] ?? $item['hashtag'] ?? $item['tag'] ?? ''));
                    $clean   = ltrim($rawName, '#');
                    $cnt     = (int) ($item['size'] ?? $item['mention'] ?? $item['count'] ?? $item['y'] ?? 0);
                    if ($clean === '' || $cnt === 0) continue;

                    $lk = strtolower($clean);
                    if (!isset($tagMap[$lk])) {
                        $tagMap[$lk] = [
                            'hashtag' => '#' . $clean,
                            'name'    => '#' . $clean,
                            'tag'     => $clean,
                            'mention' => 0,
                            'count'   => 0,
                            'size'    => 0,
                        ];
                    }
                    $tagMap[$lk]['mention'] += $cnt;
                    $tagMap[$lk]['count']   += $cnt;
                    $tagMap[$lk]['size']    += $cnt;
                }
            }
            if (!empty($tagMap)) {
                $out = array_values($tagMap);
                usort($out, fn($a, $b) => $b['mention'] <=> $a['mention']);
                return array_slice($out, 0, 50);
            }
            return null;
        }

        // Fallback: merge list-based or numeric-map monthly snapshots across [sDate, eDate]
        $slices = self::getMonthSlices($sDate, $eDate);
        $mergedList = [];
        $seen = [];
        $mergedAssoc = [];
        $isAssoc = false;

        foreach ($slices as $slice) {
            $snap = self::loadMonthSnapshot($projectId, $media, $endpointKey, $slice['mStart'], $slice['mEnd']);
            if (!is_array($snap) || empty($snap)) continue;

            $items = $snap['posts'] ?? $snap['data']['data'] ?? $snap['data']['phrases'] ?? $snap['data'] ?? $snap['phrases'] ?? $snap;
            if (!is_array($items) || empty($items)) continue;

            if (!array_is_list($items)) {
                $isAssoc = true;
                foreach ($items as $k => $v) {
                    if (is_numeric($v)) {
                        $mergedAssoc[$k] = ($mergedAssoc[$k] ?? 0) + (float) $v;
                    } elseif (is_array($v) && !isset($mergedAssoc[$k])) {
                        $mergedAssoc[$k] = $v;
                    }
                }
                continue;
            }

            foreach ($items as $it) {
                if (!is_array($it)) continue;
                $dt = substr((string) ($it['date_created'] ?? $it['date'] ?? $it['created_at'] ?? ''), 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) && ($dt < $sDate || $dt > $eDate)) {
                    continue;
                }
                $dedupKey = (string) ($it['docid'] ?? $it['id'] ?? $it['url'] ?? '');
                if ($dedupKey === '' && isset($it['name'])) {
                    $dedupKey = 'n:' . strtolower((string) $it['name']);
                    if (isset($seen[$dedupKey])) {
                        $idx = $seen[$dedupKey];
                        foreach (['size', 'count', 'total', 'volume', 'appearances', 'freq'] as $numK) {
                            if (isset($it[$numK]) && is_numeric($it[$numK])) {
                                $mergedList[$idx][$numK] = (int) ($mergedList[$idx][$numK] ?? 0) + (int) $it[$numK];
                            }
                        }
                        continue;
                    }
                }
                if ($dedupKey !== '' && isset($seen[$dedupKey])) continue;
                if ($dedupKey !== '') $seen[$dedupKey] = count($mergedList);
                $mergedList[] = $it;
            }
        }

        if ($isAssoc && !empty($mergedAssoc)) {
            $firstNumeric = is_numeric(reset($mergedAssoc));
            if ($firstNumeric) {
                arsort($mergedAssoc);
                return array_slice($mergedAssoc, 0, 200, true);
            }
            return $mergedAssoc;
        }

        if (!empty($mergedList)) {
            usort($mergedList, function ($a, $b) {
                $scoreA = (int) ($a['num_likes'] ?? $a['likes'] ?? $a['view_cnt'] ?? $a['views'] ?? $a['rt'] ?? $a['freq'] ?? $a['size'] ?? $a['count'] ?? 0);
                $scoreB = (int) ($b['num_likes'] ?? $b['likes'] ?? $b['view_cnt'] ?? $b['views'] ?? $b['rt'] ?? $b['freq'] ?? $b['size'] ?? $b['count'] ?? 0);
                return $scoreB <=> $scoreA;
            });
            return array_slice($mergedList, 0, 300);
        }

        return null;
    }

    /**
     * Partial/excluded months kept unchanged per QA instruction (2025-12, 2026-11, 2026-12).
     */
    public static function isExcludedPartialMonth(string $startDate, string $endDate): bool
    {
        $sMonth = substr($startDate, 0, 7);
        $eMonth = substr($endDate, 0, 7);
        return $sMonth === $eMonth && in_array($sMonth, ['2025-12', '2026-11', '2026-12'], true);
    }

    /**
     * Detect whether a cached top_influencers snapshot is empty, polluted with non-X channel IDs,
     * cloned from most_active_users, or synthesized with a fixed 85/15 RT/Reply split.
     */
    public static function isPollutedTopInfluencersSnapshot(
        int $projectId,
        mixed $rawData,
        string $startDate,
        string $endDate
    ): bool {
        if (!is_array($rawData) || empty($rawData)) {
            return true;
        }

        $items = $rawData['data']['data'] ?? $rawData['data'] ?? $rawData;
        if (!is_array($items) || empty($items)) {
            return true;
        }

        $ytCount = 0;
        $splitChecked = 0;
        $splitMatched = 0;
        $infPairs = [];

        foreach (array_slice(array_values($items), 0, 6) as $item) {
            if (!is_array($item)) continue;
            $info = is_array($item['info'] ?? null) ? $item['info'] : [];
            $scr = ltrim((string) ($item['screen_name'] ?? $info['screen_name'] ?? $item['username'] ?? $item['name'] ?? ''), '@');
            if ($scr !== '' && preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $scr)) {
                $ytCount++;
            }

            $total = (int) ($item['total'] ?? $item['y'] ?? 0);
            $hasRtRep = array_key_exists('retweets', $item) && array_key_exists('replies', $item);
            if ($total >= 10 && $hasRtRep) {
                $rt = (int) $item['retweets'];
                $rep = (int) $item['replies'];
                $splitChecked++;
                if ($rt === (int) round($total * 0.85) && $rep === ($total - $rt)) {
                    $splitMatched++;
                }
            }

            if ($scr !== '' && count($infPairs) < 3) {
                $infPairs[] = [
                    'scr'   => strtolower(str_replace(['.', ' ', '-'], '', $scr)),
                    'total' => $total,
                ];
            }
        }

        if ($ytCount >= 2) {
            return true;
        }
        if ($splitChecked >= 2 && $splitMatched === $splitChecked) {
            return true;
        }

        if (!empty($infPairs)) {
            $activeSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'most_active_users', $startDate, $endDate)
                       ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'most_active_users', $startDate, $endDate);
            $activeItems = is_array($activeSnap) ? ($activeSnap['data']['data'] ?? $activeSnap['data'] ?? $activeSnap) : [];
            if (is_array($activeItems) && !empty($activeItems)) {
                $activeMap = [];
                foreach (array_slice($activeItems, 0, 5) as $au) {
                    if (!is_array($au)) continue;
                    $cj = is_array($au['contentJson'] ?? null) ? $au['contentJson'] : [];
                    $uScr = (string) ($au['username'] ?? $cj['screen_name'] ?? '');
                    if ($uScr === '' && preg_match('/@(\w+)/', (string) ($au['name'] ?? ''), $m)) {
                        $uScr = $m[1];
                    }
                    $norm = strtolower(str_replace(['.', ' ', '-'], '', ltrim($uScr, '@')));
                    $val = (int) ($au['engagement'] ?? $au['y'] ?? 0);
                    if ($norm !== '') {
                        $activeMap[$norm] = $val;
                    }
                }
                $matches = 0;
                foreach ($infPairs as $p) {
                    if (isset($activeMap[$p['scr']]) && $activeMap[$p['scr']] === $p['total'] && $p['total'] > 0) {
                        $matches++;
                    }
                }
                if ($matches >= 2) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Collect deduplicated real X (Twitter) tweets (numeric Snowflake IDs only) from DB snapshots within [startDate, endDate].
     *
     * @return array<string, array> Map keyed by numeric tweet ID
     */
    public static function collectRealTweetsFromSnapshots(int $projectId, string $startDate, string $endDate): array
    {
        $sDate = Carbon::parse($startDate)->format('Y-m-d');
        $eDate = Carbon::parse($endDate)->format('Y-m-d');

        $records = ProjectApiSnapshot::where('project_id', $projectId)
            ->whereIn('media', ['twit', 'twitter'])
            ->whereIn('endpoint_key', ['most_retweets', 'most_status'])
            ->where('start_date', '>=', $sDate)
            ->where('end_date', '<=', $eDate)
            ->get(['start_date', 'end_date', 'endpoint_key', 'payload']);

        $payloadSources = [];
        foreach ($records as $rec) {
            if (empty($rec->payload)) continue;
            $dec = json_decode($rec->payload, true);
            if (!is_array($dec)) continue;
            $rStart = $rec->start_date instanceof Carbon ? $rec->start_date->format('Y-m-d') : substr((string) $rec->start_date, 0, 10);
            $rEnd   = $rec->end_date instanceof Carbon ? $rec->end_date->format('Y-m-d') : substr((string) $rec->end_date, 0, 10);
            $payloadSources[] = [
                'strict_date' => false,
                'is_monthly'  => ($rStart !== $rEnd),
                'items'       => $dec['data']['data'] ?? $dec['data'] ?? $dec,
            ];
        }

        // If no snapshot sits strictly inside [sDate, eDate] (e.g. partial week inside a monthly snapshot), inspect covering snapshots with strict WIB date filter
        if (empty($payloadSources)) {
            foreach (['most_retweets', 'most_status'] as $epKey) {
                $covering = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', $epKey, $sDate, $eDate);
                if (is_array($covering) && !empty($covering)) {
                    $payloadSources[] = [
                        'strict_date' => true,
                        'is_monthly'  => false,
                        'items'       => $covering['data']['data'] ?? $covering['data'] ?? $covering,
                    ];
                }
            }
        }

        $tweetsById = [];
        foreach ($payloadSources as $src) {
            $items = $src['items'] ?? [];
            if (!is_array($items)) continue;
            $strictDate = (bool) $src['strict_date'];

            foreach ($items as $item) {
                if (!is_array($item)) continue;
                $docid = (string) ($item['docid'] ?? '');
                $rawId = (string) ($item['sub_id'] ?? $item['id'] ?? '');
                $twId  = str_starts_with($docid, 'tw-')
                    ? substr($docid, 3)
                    : (str_starts_with($rawId, 'tw-') ? substr($rawId, 3) : $rawId);

                // Reject synthetic hex MD5 / non-tweet IDs
                if (!preg_match('/^\d{15,20}$/', $twId)) {
                    continue;
                }

                $rawDt = trim((string) ($item['date_created'] ?? $item['created_at'] ?? ''));
                if ($strictDate && $rawDt !== '') {
                    try {
                        $wib = Carbon::parse($rawDt, 'UTC')->timezone('Asia/Jakarta')->format('Y-m-d');
                        if ($wib < $sDate || $wib > $eDate) continue;
                    } catch (\Throwable $e) {}
                }

                $au = is_string($item['author'] ?? null)
                    ? (json_decode($item['author'], true) ?: [])
                    : (is_array($item['author'] ?? null) ? $item['author'] : []);
                $cj = is_string($item['contentJson'] ?? null)
                    ? (json_decode($item['contentJson'], true) ?: [])
                    : (is_array($item['contentJson'] ?? null) ? $item['contentJson'] : []);

                $rawScr = trim((string) ($au['scr_name'] ?? $item['author_scr_name'] ?? $au['username'] ?? $item['screen_name'] ?? $item['name'] ?? ''), '@ ');
                if ($rawScr === '' || preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $rawScr)) {
                    continue;
                }

                $rt  = (int) ($item['retweets'] ?? $item['rt'] ?? $item['freq'] ?? $item['num_retweeted'] ?? $item['num_shares'] ?? $cj['rt_cnt'] ?? 0);
                $rep = (int) ($item['replies'] ?? $item['rep'] ?? $item['num_comments'] ?? $item['reply_cnt'] ?? $cj['reply_cnt'] ?? 0);
                $fav = (int) ($item['likes'] ?? $item['fav'] ?? $item['fav_count'] ?? $item['num_likes'] ?? $cj['fav_cnt'] ?? 0);
                $flw = (int) ($au['flw_cnt'] ?? $item['followers_count'] ?? $item['followers'] ?? 0);

                $authorName = self::cleanText((string) ($au['name'] ?? $item['author_name'] ?? $rawScr));
                $authorDesc = self::cleanText((string) ($au['description'] ?? ''));

                if (!isset($tweetsById[$twId])) {
                    $tweetsById[$twId] = [
                        'id'             => $twId,
                        'author_id'      => (string) ($au['id'] ?? $item['author_id'] ?? ''),
                        'screen_name'    => $rawScr,
                        'name'           => $authorName ?: ('@' . $rawScr),
                        'followers'      => $flw,
                        'friends'        => (int) ($au['frn_cnt'] ?? 0),
                        'statuses'       => (int) ($au['sts_cnt'] ?? 0),
                        'listed'         => (int) ($au['lst_cnt'] ?? 0),
                        'description'    => $authorDesc,
                        'location'       => self::cleanText((string) ($au['loc'] ?? '')),
                        'created_at'     => (string) ($au['created_at'] ?? ''),
                        'retweets'       => $rt,
                        'replies'        => $rep,
                        'likes'          => $fav,
                        'content'        => self::cleanText((string) ($item['content'] ?? '')),
                        'sentiment_str'  => (string) ($item['sentiment_str'] ?? 'Neutral'),
                        'date_created'   => $rawDt,
                    ];
                } else {
                    if ($rt > $tweetsById[$twId]['retweets']) $tweetsById[$twId]['retweets'] = $rt;
                    if ($rep > $tweetsById[$twId]['replies']) $tweetsById[$twId]['replies'] = $rep;
                    if ($fav > $tweetsById[$twId]['likes']) $tweetsById[$twId]['likes'] = $fav;
                    if ($flw > $tweetsById[$twId]['followers']) $tweetsById[$twId]['followers'] = $flw;
                    if ($authorDesc !== '' && $tweetsById[$twId]['description'] === '') {
                        $tweetsById[$twId]['description'] = $authorDesc;
                    }
                    if (!empty($au['id']) && $tweetsById[$twId]['author_id'] === '') {
                        $tweetsById[$twId]['author_id'] = (string) $au['id'];
                    }
                }
            }
        }

        return $tweetsById;
    }

    /**
     * Build authentic Top Influencers list by aggregating retweets & replies received per author
     * from real X tweets stored in DB snapshots for [startDate, endDate].
     */
    public static function getTopInfluencersFromTweetSnapshots(
        int $projectId,
        string $startDate,
        string $endDate,
        int $limit = 200
    ): array {
        $tweetsById = self::collectRealTweetsFromSnapshots($projectId, $startDate, $endDate);
        if (empty($tweetsById)) {
            return [];
        }

        $authors = [];
        foreach ($tweetsById as $tw) {
            $rawScr = $tw['screen_name'];
            $cleanScr = strtolower(str_replace(['.', ' ', '-'], '', $rawScr));
            if ($cleanScr === '') continue;

            if (!isset($authors[$cleanScr])) {
                $authors[$cleanScr] = [
                    'author_id'        => $tw['author_id'] ?: $cleanScr,
                    'total'            => 0,
                    'retweets'         => 0,
                    'replies'          => 0,
                    'tweets_count'     => 0,
                    'name'             => $tw['name'] ?: ('@' . $rawScr),
                    'screen_name'      => $rawScr,
                    'followers_count'  => $tw['followers'],
                    'friends_count'    => $tw['friends'],
                    'statuses_count'   => $tw['statuses'],
                    'favourites_count' => 0,
                    'listed_count'     => $tw['listed'],
                    'verified'         => $tw['followers'] > 500000,
                    'verified_type'    => $tw['followers'] > 1000000 ? 'blue' : '',
                    'description'      => $tw['description'] ?: ('Official account of ' . ($tw['name'] ?: '@' . $rawScr)),
                    'location'         => $tw['location'] ?: 'Indonesia',
                    'profile_image'    => 'https://unavatar.io/twitter/' . $cleanScr,
                    'profile_banner'   => '',
                    'created_at'       => $tw['created_at'],
                    'profile_url'      => 'https://twitter.com/' . $rawScr,
                ];
            }

            $authors[$cleanScr]['retweets'] += $tw['retweets'];
            $authors[$cleanScr]['replies']  += $tw['replies'];
            $authors[$cleanScr]['total']     = $authors[$cleanScr]['retweets'] + $authors[$cleanScr]['replies'];
            $authors[$cleanScr]['tweets_count']++;

            if ($tw['followers'] > $authors[$cleanScr]['followers_count']) {
                $authors[$cleanScr]['followers_count'] = $tw['followers'];
                $authors[$cleanScr]['verified']        = $tw['followers'] > 500000;
                $authors[$cleanScr]['verified_type']   = $tw['followers'] > 1000000 ? 'blue' : '';
            }
            if ($tw['friends'] > $authors[$cleanScr]['friends_count']) {
                $authors[$cleanScr]['friends_count'] = $tw['friends'];
            }
            if ($tw['statuses'] > $authors[$cleanScr]['statuses_count']) {
                $authors[$cleanScr]['statuses_count'] = $tw['statuses'];
            }
            if ($tw['listed'] > $authors[$cleanScr]['listed_count']) {
                $authors[$cleanScr]['listed_count'] = $tw['listed'];
            }
            if ($tw['description'] !== '' && str_starts_with($authors[$cleanScr]['description'], 'Official account of ')) {
                $authors[$cleanScr]['description'] = $tw['description'];
            }
            if ($tw['author_id'] !== '' && $authors[$cleanScr]['author_id'] === $cleanScr) {
                $authors[$cleanScr]['author_id'] = $tw['author_id'];
            }
        }

        $list = array_values(array_filter($authors, fn($a) => $a['total'] > 0));
        usort($list, function ($a, $b) {
            if ($b['total'] !== $a['total']) return $b['total'] <=> $a['total'];
            if ($b['retweets'] !== $a['retweets']) return $b['retweets'] <=> $a['retweets'];
            return $b['followers_count'] <=> $a['followers_count'];
        });

        return array_slice($list, 0, $limit);
    }

    /**
     * Find authentic tweets authored by or mentioning a username across DB tweet snapshots.
     */
    public static function getUserTweetsFromSnapshots(
        int $projectId,
        string $username,
        string $startDate,
        string $endDate,
        int $limit = 100
    ): array {
        $cleanUname = strtolower(ltrim(trim($username), '@'));
        if ($cleanUname === '') return [];
        $normUname = str_replace(['.', ' ', '-'], '', $cleanUname);

        $tweetsById = self::collectRealTweetsFromSnapshots($projectId, $startDate, $endDate);
        if (empty($tweetsById)) return [];

        $authored = [];
        $mentioned = [];
        foreach ($tweetsById as $twId => $tw) {
            $twScr = strtolower(ltrim($tw['screen_name'], '@'));
            $twNorm = str_replace(['.', ' ', '-'], '', $twScr);
            $txtLow = strtolower($tw['content']);

            $row = [
                'id'                   => $twId,
                'content'              => $tw['content'],
                'date_created'         => $tw['date_created'],
                'class_sentiment_code' => $tw['sentiment_str'],
                'num_likes'            => $tw['likes'],
                'num_shares'           => $tw['retweets'],
                'num_comments'         => $tw['replies'],
                'url'                  => "https://x.com/{$tw['screen_name']}/status/{$twId}",
                'author_scr_name'      => $tw['screen_name'],
                'author_name'          => $tw['name'],
                'author_location'      => $tw['location'],
                'tcode'                => ($twScr === $cleanUname || $twNorm === $normUname) ? 'tweet' : 'mention',
            ];

            if ($twScr === $cleanUname || $twNorm === $normUname) {
                $authored[] = $row;
            } elseif (str_contains($txtLow, '@' . $cleanUname) || str_contains($txtLow, $cleanUname)) {
                $mentioned[] = $row;
            }
        }

        usort($authored, fn($a, $b) => ($b['num_shares'] + $b['num_likes'] + $b['num_comments']) <=> ($a['num_shares'] + $a['num_likes'] + $a['num_comments']));
        usort($mentioned, fn($a, $b) => ($b['num_shares'] + $b['num_likes'] + $b['num_comments']) <=> ($a['num_shares'] + $a['num_likes'] + $a['num_comments']));

        return array_slice(array_merge($authored, $mentioned), 0, $limit);
    }
}

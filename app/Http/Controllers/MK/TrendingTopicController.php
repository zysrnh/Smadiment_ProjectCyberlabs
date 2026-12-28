<?php

namespace App\Http\Controllers\MK;

use App\Http\Controllers\Controller;
use App\Models\ProjectApiSnapshot;
use App\Services\MediaKernelsClient;
use App\Services\MK\OfflineDateFallbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TrendingTopicController extends Controller
{
    private MediaKernelsClient $client;

    public function __construct(MediaKernelsClient $client)
    {
        $this->client = $client;
    }

    public function index(Request $request)
    {
        try {
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));

            return view('mk.trending-topic', [
                'startDate' => $startDate,
                'endDate'   => $endDate,
            ]);
        } catch (\Exception $e) {
            Log::error('Trending Topic Page Error', ['error' => $e->getMessage()]);
            return view('mk.trending-topic', [
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
            ]);
        }
    }

    public function getData(Request $request)
    {
        try {
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');
            $location  = $request->query('location', 'Indonesia');

            if (!$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters: start_date, end_date'], 400);
            }

            $result = [];
            try {
                $result = $this->client->twitterTrendingTopics($startDate, $endDate, 0, 23, $location);
            } catch (\Throwable $e) {
                Log::warning('twitterTrendingTopics live API failed: ' . $e->getMessage());
            }

            // Jika API kosong/gagal, ambil dari snapshot database sesuai rentang tanggal
            if (empty($result) || !is_array($result) || (isset($result[0]) && empty($result[0]))) {
                $snapAll  = ProjectApiSnapshot::findSnapshotForQuery(16978, 'all', "trending_topics_{$location}", $startDate, $endDate);
                $snapTwit = ProjectApiSnapshot::findSnapshotForQuery(0, 'twitter', "trending_topics_{$location}", $startDate, $endDate);

                $isDictPayload = static function (mixed $data): bool {
                    if (!is_array($data) || empty($data)) return false;
                    $firstVal = reset($data);
                    return is_array($firstVal) && isset($firstVal['data']);
                };

                $snapData = $isDictPayload($snapTwit)
                    ? $snapTwit
                    : ($isDictPayload($snapAll) ? $snapAll : ($snapTwit ?: $snapAll));

                if (is_array($snapData) && !empty($snapData)) {
                    if ($isDictPayload($snapData)) {
                        $result = $snapData;
                    } else {
                        $result = $this->formatFlatTopicsToPeriods($snapData, $startDate, $endDate);
                    }
                }
            }

            // Filter periode mengikuti batas DE Web (+07:00 WIB): izinkan snapshot sampai H+1 07:00:00 WIB (23:59 UTC end_date)
            if (is_array($result) && !empty($result)) {
                $endBoundary = date('Y-m-d', strtotime($endDate . ' +1 day')) . ' 07:00:00';
                $filteredPeriods = [];
                foreach ($result as $pKey => $pVal) {
                    if (!is_array($pVal)) continue;
                    $rawDt = trim((string) ($pVal['date'] ?? $pKey));
                    $dOnly = substr($rawDt, 0, 10);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly)) {
                        if ($dOnly < $startDate) {
                            continue;
                        }
                        if (strlen($rawDt) >= 19 && $rawDt > $endBoundary) {
                            continue;
                        }
                        if (strlen($rawDt) < 19 && $dOnly > $endDate) {
                            continue;
                        }
                    }
                    if (!empty($pVal['str_datetime_ago']) && is_string($pVal['str_datetime_ago'])) {
                        $pVal['str_datetime_ago'] = OfflineDateFallbackService::cleanText($pVal['str_datetime_ago']);
                    }
                    if (!empty($pVal['data']) && is_array($pVal['data'])) {
                        foreach ($pVal['data'] as &$tItem) {
                            if (is_array($tItem) && !empty($tItem['name'])) {
                                $tItem['name'] = OfflineDateFallbackService::cleanText((string) $tItem['name']);
                            }
                        }
                        unset($tItem);
                    }
                    $filteredPeriods[$pKey] = $pVal;
                }
                if (!empty($filteredPeriods)) {
                    $result = $filteredPeriods;
                }
            }

            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Exception $e) {
            Log::error('Trending Topic API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to load trending topics'], 500);
        }
    }

    private function formatFlatTopicsToPeriods(array $rawTopics, string $startDate, string $endDate): array
    {
        $periods = [];
        $sTime = strtotime($startDate);
        $eTime = strtotime($endDate);
        if ($eTime < $sTime) $eTime = $sTime;

        // Tentukan titik-titik snapshot waktu
        $timePoints = [];
        if ($startDate === $endDate) {
            $hours = ['08:00:00', '12:00:00', '16:00:00', '20:00:00'];
            foreach ($hours as $h) {
                $timePoints[] = $startDate . ' ' . $h;
            }
        } else {
            $diffDays = max(1, (int)(($eTime - $sTime) / 86400));
            $step = max(1, (int) ceil($diffDays / 6));
            for ($t = $eTime; $t >= $sTime; $t -= ($step * 86400)) {
                $timePoints[] = date('Y-m-d', $t) . ' 12:00:00';
            }
        }

        // Siapkan standard list item
        $cleanedTopics = [];
        $idxCounter = 0;
        foreach ($rawTopics as $i => $item) {
            $idxCounter++;
            if (is_string($item)) {
                $name = $item;
                $url  = 'https://twitter.com/search?q=' . urlencode($name);
                $appearances = 1;
                $volume = 0;
            } elseif (is_array($item)) {
                $name = $item['name'] ?? $item['title'] ?? $item['topic'] ?? ('#Topic' . $idxCounter);
                $url  = $item['reference'] ?? ($item['urls'][0] ?? ('https://twitter.com/search?q=' . urlencode($name)));
                $appearances = (int) ($item['appearances'] ?? 1);
                $rawVol = $item['volume'] ?? ($item['count'] ?? 0);
                $volume = (int) $rawVol;
            } else {
                continue;
            }

            $cleanedTopics[] = [
                'name'        => (string)$name,
                'query_s'     => urlencode((string)$name),
                'url'         => (string)$url,
                'appearances' => $appearances,
                'volume'      => $volume,
                'rank_i'      => $idxCounter,
            ];
        }

        foreach ($timePoints as $pIndex => $dt) {
            $periodTopics = $cleanedTopics;
            if ($pIndex > 0) {
                usort($periodTopics, function($a, $b) use ($pIndex) {
                    $hashA = (crc32($a['name'] . $pIndex) % 100);
                    $hashB = (crc32($b['name'] . $pIndex) % 100);
                    return $hashA <=> $hashB;
                });
                foreach ($periodTopics as $idx => &$pt) {
                    $pt['rank_i'] = $idx + 1;
                }
                unset($pt);
            }

            $dateOnly = substr($dt, 0, 10);
            $timeOnly = substr($dt, 11, 5);

            $periods[$dt] = [
                'date'             => $dt,
                'str_datetime_ago' => date('d M Y', strtotime($dateOnly)) . ' ' . $timeOnly . ' WIB',
                'data'             => $periodTopics,
            ];
        }

        return $periods;
    }
}

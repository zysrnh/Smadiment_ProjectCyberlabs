<?php

namespace App\Http\Controllers\MK;

use App\Http\Controllers\Controller;
use App\Models\ProjectDailySentiment;
use App\Models\ProjectApiSnapshot;
use App\Services\MediaKernelsClient;
use App\Services\ApiDataVaultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MediaStatisticController extends Controller
{
    public function __construct(
        private MediaKernelsClient $mk,
        private ApiDataVaultService $vault
    ) {}

    private function getProjects(): array
    {
        try {
            $user = Auth::user();
            $assignedIds = $user ? $user->assignedProjectIds() : [16978];
            $all = array_values($this->mk->listProjects(0, 100));
            $filtered = array_values(array_filter($all, fn($p) => in_array($p['id'] ?? null, $assignedIds)));
            
            if (empty($filtered) && !empty($assignedIds)) {
                foreach ($assignedIds as $pid) {
                    $filtered[] = [
                        'id'           => $pid,
                        'name'         => ($pid == 16978) ? 'Prabowo' : "Project #{$pid}",
                        'project_name' => ($pid == 16978) ? 'Prabowo' : "Project #{$pid}",
                        'client'       => '',
                        'status'       => 1,
                    ];
                }
            }
            return $filtered;
        } catch (\Throwable $e) {
            Log::error('MediaStatisticController getProjects failed: ' . $e->getMessage());
            return [
                [
                    'id'           => 16978,
                    'name'         => 'Prabowo',
                    'project_name' => 'Prabowo',
                    'client'       => '',
                    'status'       => 1,
                ]
            ];
        }
    }

    // ───────────────────────────────────────────────
    // PAGE
    // ───────────────────────────────────────────────

    public function index(Request $request)
    {
        $projects  = $this->getProjects();
        $projectId = $request->get('project_id') ?? ($projects[0]['id'] ?? null);
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date', now()->format('Y-m-d'));

        $stats = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->selectRaw('SUM(positive) as pos, SUM(neutral) as neu, SUM(negative) as neg, SUM(total) as tot')
            ->first();

        $posVal   = (int) ($stats->pos ?? 0);
        $negVal   = (int) ($stats->neg ?? 0);
        $neuVal   = (int) ($stats->neu ?? 0);
        $totalVal = (int) ($stats->tot ?? 0);

        return view('mk.media-statistic', compact(
            'projects', 'projectId', 'startDate', 'endDate',
            'posVal', 'negVal', 'neuVal', 'totalVal'
        ));
    }

    // ───────────────────────────────────────────────
    // TAB 1 – GET /mk/api/media-statistic/mention-by-platform
    // ───────────────────────────────────────────────

    public function mentionByPlatform(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        // 1. Cek apakah rentang tanggal ini memang tercatat 0 di ProjectDailySentiment (mis. 16-31 Juli)
        $dailyCount = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->count();
        $dailySum = (int) ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->sum('total');

        $zeroPlatforms = [
            ['media' => 'doc',       'label' => 'Mass Media',    'count' => 0, 'category' => 'mass_media'],
            ['media' => 'twitter',   'label' => 'X (Twitter)',   'count' => 0, 'category' => 'social_media'],
            ['media' => 'youtube',   'label' => 'YouTube',       'count' => 0, 'category' => 'social_media'],
            ['media' => 'instagram', 'label' => 'Instagram',     'count' => 0, 'category' => 'social_media'],
            ['media' => 'facebook',  'label' => 'Facebook',      'count' => 0, 'category' => 'social_media'],
            ['media' => 'tiktok',    'label' => 'TikTok',        'count' => 0, 'category' => 'social_media'],
        ];

        if ($dailyCount > 0 && $dailySum === 0) {
            return response()->json([
                'platforms'    => $zeroPlatforms,
                'mass_total'   => 0,
                'social_total' => 0,
                'grand_total'  => 0,
            ]);
        }

        // 2. Cek snapshot resmi database terlebih dahulu
        $snap = ProjectApiSnapshot::getSnapshot($projectId, 'all', 'mention_by_platform', $startDate, $endDate)
             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'mention_by_platform', $startDate, $endDate);
        if (!empty($snap) && !empty($snap['platforms']) && !empty($snap['grand_total'])) {
            return response()->json($snap);
        }

        $res = $this->vault->remember($projectId, 'all', 'mention_by_platform', $startDate, $endDate, function () use ($projectId, $startDate, $endDate) {
            $platforms = [
                ['media' => 'doc',       'label' => 'Mass Media',    'category' => 'mass_media',   'aliases' => ['doc', 'news', 'online']],
                ['media' => 'twitter',   'label' => 'X (Twitter)',   'category' => 'social_media', 'aliases' => ['twit', 'twitter', 'x']],
                ['media' => 'youtube',   'label' => 'YouTube',       'category' => 'social_media', 'aliases' => ['youtube', 'yt']],
                ['media' => 'instagram', 'label' => 'Instagram',     'category' => 'social_media', 'aliases' => ['instagram', 'ig']],
                ['media' => 'facebook',  'label' => 'Facebook',      'category' => 'social_media', 'aliases' => ['fb', 'facebook']],
                ['media' => 'tiktok',    'label' => 'TikTok',        'category' => 'social_media', 'aliases' => ['tiktok', 'tt']],
            ];

            $bymedia = [];
            try {
                $data = $this->mk->volumeTotal((string) $projectId, 'doc', $startDate, $endDate);
                if (isset($data['bymedia']) && is_array($data['bymedia'])) {
                    foreach ($data['bymedia'] as $k => $v) {
                        $bymedia[strtolower($k)] = (int) $v;
                    }
                }
            } catch (\Throwable $e) {}

            $results   = [];
            $massTotal = 0;
            $socTotal  = 0;

            foreach ($platforms as $plat) {
                $count = 0;
                foreach ($plat['aliases'] as $alias) {
                    if (isset($bymedia[strtolower($alias)])) {
                        $count = $bymedia[strtolower($alias)];
                        break;
                    }
                }

                $results[] = [
                    'media'    => $plat['media'],
                    'label'    => $plat['label'],
                    'count'    => $count,
                    'category' => $plat['category'],
                ];

                if ($plat['category'] === 'mass_media') {
                    $massTotal += $count;
                } else {
                    $socTotal += $count;
                }
            }

            if ($massTotal + $socTotal > 0) {
                return [
                    'platforms'    => $results,
                    'mass_total'   => $massTotal,
                    'social_total' => $socTotal,
                    'grand_total'  => $massTotal + $socTotal,
                ];
            }

            return null;
        });

        if (!empty($res['platforms']) && !empty($res['grand_total'])) {
            return response()->json($res);
        }

        return response()->json([
            'platforms'    => $zeroPlatforms,
            'mass_total'   => 0,
            'social_total' => 0,
            'grand_total'  => 0,
        ]);
    }

    // ───────────────────────────────────────────────
    // TREND BY MEDIA – GET /mk/api/media-statistic/trend-by-media
    // ───────────────────────────────────────────────

    public function trendByMedia(Request $request)
    {
        $projectId   = (int) $request->get('project_id');
        $startDate   = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate     = $request->get('end_date',   now()->format('Y-m-d'));
        $mediaFilter = $request->get('media');

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $endpointKey = "trend_by_media_" . ($mediaFilter ?: 'all');

        $res = $this->vault->remember($projectId, 'all', $endpointKey, $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $mediaFilter) {
            try {
                $raw = $this->mk->trendsTotal((string) $projectId, $startDate, $endDate);
                if (!empty($raw['data'])) {
                    $keywordMap = [
                        'DOC' => 'doc', 'TWIT' => 'twitter', 'TWITTER' => 'twitter',
                        'FB' => 'facebook', 'FACEBOOK' => 'facebook',
                        'IG' => 'instagram', 'INSTAGRAM' => 'instagram',
                        'YT' => 'youtube', 'YOUTUBE' => 'youtube',
                        'TIKTOK' => 'tiktok', 'TT' => 'tiktok',
                    ];

                    $grouped = [];
                    foreach ($raw['data'] as $item) {
                        $kw  = strtoupper($item['keyword'] ?? '');
                        $key = $keywordMap[$kw] ?? strtolower($kw);

                        if (!isset($grouped[$key])) $grouped[$key] = [];

                        foreach ($item['data'] ?? [] as $pt) {
                            $date  = substr((string)($pt['date'] ?? ''), 0, 10);
                            $count = (int)($pt['count'] ?? 0);
                            if (!$date || $date < $startDate || $date > $endDate) continue;
                            $grouped[$key][$date] = ($grouped[$key][$date] ?? 0) + $count;
                        }
                    }

                    $allKeys = ['twitter', 'tiktok', 'facebook', 'instagram', 'youtube', 'doc'];
                    $filtered = $mediaFilter ? [$mediaFilter] : $allKeys;

                    $result = [];
                    $hasNonEmpty = false;
                    foreach ($filtered as $mk) {
                        $dateMap = $grouped[$mk] ?? [];
                        ksort($dateMap);
                        if (!empty($dateMap)) {
                            $hasNonEmpty = true;
                        }

                        $result[] = [
                            'keyword' => $mk,
                            'data'    => array_values(array_map(
                                fn($d, $c) => ['date' => $d, 'count' => $c],
                                array_keys($dateMap),
                                array_values($dateMap)
                            )),
                        ];
                    }

                    return $hasNonEmpty ? ['data' => $result] : null;
                }
            } catch (\Throwable $e) {}
            return null;
        });

        $hasData = false;
        if (!empty($res['data']) && is_array($res['data'])) {
            foreach ($res['data'] as $s) {
                if (!empty($s['data'])) {
                    $hasData = true;
                    break;
                }
            }
        }

        // Jika API/vault kosong, cek snapshot trend_mentions asli dan filter sesuai $startDate..$endDate
        if (!$hasData) {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'trend_mentions', $startDate, $endDate);
            if (!empty($snap['data']) && is_array($snap['data'])) {
                $keywordMap = [
                    'DOC' => 'doc', 'TWIT' => 'twitter', 'TWITTER' => 'twitter',
                    'FB' => 'facebook', 'FACEBOOK' => 'facebook',
                    'IG' => 'instagram', 'INSTAGRAM' => 'instagram',
                    'YT' => 'youtube', 'YOUTUBE' => 'youtube',
                    'TIKTOK' => 'tiktok', 'TT' => 'tiktok',
                ];
                $grouped = [];
                foreach ($snap['data'] as $item) {
                    $kw  = strtoupper($item['keyword'] ?? $item['key'] ?? '');
                    $key = $keywordMap[$kw] ?? strtolower($kw);
                    if (!isset($grouped[$key])) $grouped[$key] = [];
                    foreach ($item['data'] ?? [] as $pt) {
                        $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                        if ($d && $d >= $startDate && $d <= $endDate) {
                            $grouped[$key][$d] = ($grouped[$key][$d] ?? 0) + (int) ($pt['count'] ?? 0);
                        }
                    }
                }
                $allKeys = ['twitter', 'tiktok', 'facebook', 'instagram', 'youtube', 'doc'];
                $filtered = $mediaFilter ? [$mediaFilter] : $allKeys;
                $result = [];
                foreach ($filtered as $mk) {
                    $dateMap = $grouped[$mk] ?? [];
                    ksort($dateMap);
                    $result[] = [
                        'keyword' => $mk,
                        'data'    => array_values(array_map(
                            fn($d, $c) => ['date' => $d, 'count' => $c],
                            array_keys($dateMap),
                            array_values($dateMap)
                        )),
                    ];
                }
                $res = ['data' => $result];
            } else {
                $res = ['data' => []];
            }
        }

        // Pastikan titik tanggal selalu sesuai rentang $startDate..$endDate (cegah bocor bulan parsial seperti Jul 1-15 ke Jul 16-31)
        if (!empty($res['data']) && is_array($res['data'])) {
            foreach ($res['data'] as &$series) {
                if (!empty($series['data']) && is_array($series['data'])) {
                    $series['data'] = array_values(array_filter($series['data'], function ($pt) use ($startDate, $endDate) {
                        $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                        return $d !== '' && $d >= $startDate && $d <= $endDate;
                    }));
                }
            }
            unset($series);
        }

        return response()->json($res);
    }

    // ───────────────────────────────────────────────
    // TAB 2 – GET /mk/api/media-statistic/sentiment-engagement
    // ───────────────────────────────────────────────

    public function sentimentEngagement(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $res = $this->vault->remember($projectId, 'all', 'sentiment_engagement', $startDate, $endDate, function () use ($projectId, $startDate, $endDate) {
            $sentimentMedia = [];
            try {
                $raw = $this->mk->sentimentMedia((string) $projectId, $startDate, $endDate);
                $sentimentMedia = $this->normaliseSentimentMedia($raw);
            } catch (\Throwable $e) {}

            $sentimentTotal = [];
            try {
                $raw = $this->mk->sentimentTotal((string) $projectId, $startDate, $endDate);
                $sentimentTotal = $this->normaliseSentimentTotal($raw, $sentimentMedia);
            } catch (\Throwable $e) {
                $sentimentTotal = $this->aggregateSentimentTotal($sentimentMedia);
            }

            $reachData = $this->resolveTwitReach((int) $projectId, $startDate, $endDate, true);

            if (!empty($sentimentMedia) || !empty($sentimentTotal['positive']) || ($reachData['twitter'] ?? 0) > 0) {
                return [
                    'sentiment_media' => $sentimentMedia,
                    'sentiment_total' => $sentimentTotal,
                    'reach_by_media'  => $reachData,
                ];
            }
            return null;
        });

        // Snapshot fallback dari snt_totals_all / sentiment_by_media / twit|est_reach asli (tanpa rasio buatan)
        if (empty($res['sentiment_media']) || empty($res['sentiment_total'])) {
            $rawSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'snt_totals_all', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'sentiment_by_media', $startDate, $endDate);
            $sentimentMedia = !empty($rawSnap) ? $this->normaliseSentimentMedia($rawSnap) : [];
            $sentimentTotal = $this->aggregateSentimentTotal($sentimentMedia);

            $res = [
                'sentiment_media' => $sentimentMedia,
                'sentiment_total' => $sentimentTotal,
                'reach_by_media'  => $this->resolveTwitReach((int) $projectId, $startDate, $endDate, false),
            ];
        } elseif (empty($res['reach_by_media']) || (int) ($res['reach_by_media']['twitter'] ?? 0) === 0) {
            $res['reach_by_media'] = $this->resolveTwitReach((int) $projectId, $startDate, $endDate, true);
        }

        return response()->json($res);
    }

    // ───────────────────────────────────────────────
    // TAB 3 – GET /mk/api/media-statistic/locations
    // ───────────────────────────────────────────────

    public function locations(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
        $media     = $request->get('media', 'twitter');

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $res = $this->vault->remember($projectId, 'all', "locations_{$media}", $startDate, $endDate, function () use ($projectId, $media, $startDate, $endDate) {
            $geoUsers     = [];
            $topLocations = [];
            $geoPositive  = [];
            $geoNegative  = [];

            try {
                $geoUsers = $this->mk->geoTwitterUser((string) $projectId, $media, $startDate, $endDate);
            } catch (\Throwable $e) {}

            try {
                $raw = $this->mk->topAuthorLocation((string) $projectId, $media, $startDate, $endDate);
                if (isset($raw['country']['rows'])) $topLocations = $raw['country']['rows'];
                elseif (isset($raw['data'])) $topLocations = $raw['data'];
                elseif (is_array($raw)) $topLocations = $raw;
            } catch (\Throwable $e) {}

            try {
                $geoPositive = $this->mk->geoTwitterUserSentiment((string) $projectId, $media, $startDate, $endDate, 0, 23, 1);
            } catch (\Throwable $e) {}

            try {
                $geoNegative = $this->mk->geoTwitterUserSentiment((string) $projectId, $media, $startDate, $endDate, 0, 23, 2);
            } catch (\Throwable $e) {}

            $hasRealGeo = (isset($geoUsers[0]) && is_array($geoUsers[0]))
                || !empty($geoUsers['country']['rows'])
                || !empty($geoUsers['data']);
            if ($hasRealGeo || !empty($topLocations)) {
                return [
                    'geo_users'     => $geoUsers,
                    'top_locations' => $topLocations,
                    'geo_positive'  => $geoPositive,
                    'geo_negative'  => $geoNegative,
                ];
            }
            return null;
        });

        // DB Fallback from geo_users & geo_sentiment snapshots
        $hasValidGeo = (isset($res['geo_users'][0]) && is_array($res['geo_users'][0]))
            || !empty($res['geo_users']['country']['rows'])
            || !empty($res['geo_users']['data']);
        if (!$hasValidGeo && empty($res['top_locations'])) {
            $geoSnapshot = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'geo_users', $startDate, $endDate)
                ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'geo_users', $startDate, $endDate);
            $sentSnapshot = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'geo_sentiment', $startDate, $endDate);

            $geoUsers = is_array($geoSnapshot) ? $geoSnapshot : [];
            $topLocations = [];

            if (!empty($geoUsers)) {
                if (isset($geoUsers[0]) && is_array($geoUsers[0])) {
                    foreach ($geoUsers as $item) {
                        $name = $item['name'] ?? $item['location'] ?? null;
                        $cnt  = (int) ($item['count'] ?? $item['total'] ?? 0);
                        if ($name && $cnt > 0) {
                            $topLocations[] = ['name' => (string) $name, 'count' => $cnt, 'location' => (string) $name];
                        }
                    }
                } elseif (!empty($geoUsers['country']['rows'][0]['detail']) && is_array($geoUsers['country']['rows'][0]['detail'])) {
                    foreach ($geoUsers['country']['rows'][0]['detail'] as $province => $cnt) {
                        if (is_numeric($cnt) && (int) $cnt > 0) {
                            $topLocations[] = ['name' => (string) $province, 'count' => (int) $cnt, 'location' => (string) $province];
                        }
                    }
                } else {
                    foreach ($geoUsers as $province => $cnt) {
                        if (is_numeric($cnt) && (int) $cnt > 0) {
                            $topLocations[] = ['name' => (string) $province, 'count' => (int) $cnt, 'location' => (string) $province];
                        }
                    }
                }
                usort($topLocations, fn($a, $b) => $b['count'] <=> $a['count']);
            }

            if (empty($topLocations) && !empty($sentSnapshot['country']['rows'][0]['detail']) && is_array($sentSnapshot['country']['rows'][0]['detail'])) {
                foreach ($sentSnapshot['country']['rows'][0]['detail'] as $province => $cnt) {
                    if (is_numeric($cnt) && (int) $cnt > 0) {
                        $topLocations[] = ['name' => (string) $province, 'count' => (int) $cnt, 'location' => (string) $province];
                    }
                }
                usort($topLocations, fn($a, $b) => $b['count'] <=> $a['count']);
            }

            $res = [
                'geo_users'     => $geoUsers,
                'top_locations' => $topLocations,
                'geo_positive'  => $sentSnapshot ?: [],
                'geo_negative'  => $sentSnapshot ?: [],
            ];
        }

        return response()->json($res);
    }

    // ───────────────────────────────────────────────
    // MENTIONS BY WEEKDAY — GET /mk/api/media-statistic/mentions-by-weekday
    // ───────────────────────────────────────────────

    public function mentionsByWeekday(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $wdLabels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $platforms  = ['doc', 'twitter', 'facebook', 'instagram', 'youtube', 'tiktok'];
        $platLabels = [
            'doc'       => 'Online News',
            'twitter'   => 'Twitter',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'youtube'   => 'YouTube',
            'tiktok'    => 'TikTok',
        ];
        $platColors = [
            'doc'       => '#038047',
            'twitter'   => '#1d9bf0',
            'facebook'  => '#1877f2',
            'instagram' => '#e1306c',
            'youtube'   => '#ff0000',
            'tiktok'    => '#2dd4bf',
        ];

        $res = $this->vault->remember($projectId, 'all', 'mentions_by_weekday', $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $wdLabels, $platforms, $platLabels, $platColors) {
            try {
                $raw = $this->mk->trendsTotal((string) $projectId, $startDate, $endDate);
                if (!empty($raw['data'])) {
                    $keywordMap = [
                        'DOC' => 'doc', 'TWIT' => 'twitter', 'TWITTER' => 'twitter',
                        'FB' => 'facebook', 'FACEBOOK' => 'facebook',
                        'IG' => 'instagram', 'INSTAGRAM' => 'instagram',
                        'YT' => 'youtube', 'YOUTUBE' => 'youtube',
                        'TIKTOK' => 'tiktok', 'TT' => 'tiktok',
                    ];

                    $wdAcc   = [];
                    $wdTotal = array_fill(0, 7, 0);
                    foreach ($platforms as $p) $wdAcc[$p] = array_fill(0, 7, 0);

                    foreach ($raw['data'] as $item) {
                        $kw  = strtoupper($item['keyword'] ?? '');
                        $key = $keywordMap[$kw] ?? strtolower($kw);
                        if (!isset($wdAcc[$key])) continue;

                        foreach ($item['data'] ?? [] as $pt) {
                            $dateStr = substr((string) ($pt['date'] ?? ''), 0, 10);
                            $count   = (int) ($pt['count'] ?? 0);
                            if (!$dateStr || $count === 0) continue;

                            try {
                                $dt    = new \DateTime($dateStr);
                                $jsDay = (int) $dt->format('w');
                                $idx   = $jsDay === 0 ? 6 : $jsDay - 1;
                                $wdAcc[$key][$idx] += $count;
                                $wdTotal[$idx]     += $count;
                            } catch (\Exception $e) {}
                        }
                    }

                    $result = [];
                    foreach ($platforms as $p) {
                        $result[] = [
                            'key'   => $p,
                            'label' => $platLabels[$p],
                            'color' => $platColors[$p],
                            'data'  => $wdAcc[$p],
                        ];
                    }

                    return [
                        'weekdays'  => $wdLabels,
                        'total'     => $wdTotal,
                        'platforms' => $result,
                    ];
                }
            } catch (\Throwable $e) {}
            return null;
        });

        // Jika API/vault kosong, cek snapshot trend_mentions asli tanpa memaksa rasio buatan
        if (empty($res['platforms']) || array_sum($res['total'] ?? []) === 0) {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'trend_mentions', $startDate, $endDate);
            $wdAcc   = [];
            $wdTotal = array_fill(0, 7, 0);
            foreach ($platforms as $p) $wdAcc[$p] = array_fill(0, 7, 0);

            if (!empty($snap['data']) && is_array($snap['data'])) {
                $keywordMap = [
                    'DOC' => 'doc', 'TWIT' => 'twitter', 'TWITTER' => 'twitter',
                    'FB' => 'facebook', 'FACEBOOK' => 'facebook',
                    'IG' => 'instagram', 'INSTAGRAM' => 'instagram',
                    'YT' => 'youtube', 'YOUTUBE' => 'youtube',
                    'TIKTOK' => 'tiktok', 'TT' => 'tiktok',
                ];
                foreach ($snap['data'] as $item) {
                    $kw  = strtoupper($item['keyword'] ?? $item['key'] ?? '');
                    $key = $keywordMap[$kw] ?? strtolower($kw);
                    if (!isset($wdAcc[$key])) continue;
                    foreach ($item['data'] ?? [] as $pt) {
                        $dateStr = substr((string) ($pt['date'] ?? ''), 0, 10);
                        $count   = (int) ($pt['count'] ?? 0);
                        if (!$dateStr || $count === 0 || $dateStr < $startDate || $dateStr > $endDate) continue;
                        try {
                            $dt    = new \DateTime($dateStr);
                            $jsDay = (int) $dt->format('w');
                            $idx   = $jsDay === 0 ? 6 : $jsDay - 1;
                            $wdAcc[$key][$idx] += $count;
                            $wdTotal[$idx]     += $count;
                        } catch (\Exception $e) {}
                    }
                }
            }

            $result = [];
            foreach ($platforms as $p) {
                $result[] = [
                    'key'   => $p,
                    'label' => $platLabels[$p],
                    'color' => $platColors[$p],
                    'data'  => $wdAcc[$p],
                ];
            }

            $res = [
                'weekdays'  => $wdLabels,
                'total'     => $wdTotal,
                'platforms' => $result,
            ];
        }

        return response()->json($res);
    }

    public function trendMentions(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $platLabels = [
            'doc'       => 'Online News',
            'twitter'   => 'Twitter',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'youtube'   => 'YouTube',
            'tiktok'    => 'TikTok',
        ];
        $platColors = [
            'doc'       => '#038047',
            'twitter'   => '#1d9bf0',
            'facebook'  => '#1877f2',
            'instagram' => '#e1306c',
            'youtube'   => '#ff0000',
            'tiktok'    => '#2dd4bf',
        ];
        $platforms = ['doc', 'twitter', 'facebook', 'instagram', 'youtube', 'tiktok'];

        $res = $this->vault->remember($projectId, 'all', 'trend_mentions', $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $platLabels, $platColors, $platforms) {
            try {
                $raw = $this->mk->trendsTotal((string) $projectId, $startDate, $endDate);
                if (!empty($raw['data'])) {
                    $keywordMap = [
                        'DOC' => 'doc', 'TWIT' => 'twitter', 'TWITTER' => 'twitter',
                        'FB' => 'facebook', 'FACEBOOK' => 'facebook',
                        'IG' => 'instagram', 'INSTAGRAM' => 'instagram',
                        'YT' => 'youtube', 'YOUTUBE' => 'youtube',
                        'TIKTOK' => 'tiktok', 'TT' => 'tiktok',
                    ];

                    $dates = [];
                    $current = new \DateTime($startDate);
                    $end = new \DateTime($endDate);
                    while ($current <= $end) {
                        $dates[] = $current->format('Y-m-d');
                        $current->modify('+1 day');
                    }

                    $byDateAndPlat = [];
                    foreach ($dates as $d) {
                        $byDateAndPlat[$d] = array_fill_keys($platforms, 0);
                    }

                    foreach ($raw['data'] as $item) {
                        $kw  = strtoupper($item['keyword'] ?? '');
                        $key = $keywordMap[$kw] ?? strtolower($kw);
                        if (!in_array($key, $platforms)) continue;

                        foreach ($item['data'] ?? [] as $pt) {
                            $dateStr = substr((string) ($pt['date'] ?? ''), 0, 10);
                            $count   = (int) ($pt['count'] ?? 0);
                            if (isset($byDateAndPlat[$dateStr])) {
                                $byDateAndPlat[$dateStr][$key] += $count;
                            }
                        }
                    }

                    $result = [];
                    $grandTotal = 0;
                    foreach ($platforms as $p) {
                        $dayData = [];
                        foreach ($dates as $d) {
                            $cnt = $byDateAndPlat[$d][$p] ?? 0;
                            $dayData[] = ['date' => $d, 'count' => $cnt];
                            $grandTotal += $cnt;
                        }
                        $result[] = [
                            'key'   => $p,
                            'label' => $platLabels[$p],
                            'color' => $platColors[$p],
                            'data'  => $dayData,
                        ];
                    }

                    return [
                        'data' => $result,
                        'meta' => [
                            'total_fetched' => $grandTotal,
                            'start_date'    => $startDate,
                            'end_date'      => $endDate,
                            'days_total'    => count($dates),
                            'days_errored'  => 0,
                        ],
                    ];
                }
            } catch (\Throwable $e) {}
            return null;
        });

        // Jika kosong, kembalikan seri kosong sesuai rentang tanggal (tanpa memaksa rasio buatan)
        if (empty($res['data'])) {
            $dates = [];
            $current = new \DateTime($startDate);
            $end = new \DateTime($endDate);
            while ($current <= $end) {
                $dates[] = $current->format('Y-m-d');
                $current->modify('+1 day');
            }
            $result = [];
            foreach ($platforms as $p) {
                $result[] = [
                    'key'   => $p,
                    'label' => $platLabels[$p],
                    'color' => $platColors[$p],
                    'data'  => array_map(fn($d) => ['date' => $d, 'count' => 0], $dates),
                ];
            }
            $res = [
                'data' => $result,
                'meta' => [
                    'total_fetched' => 0,
                    'start_date'    => $startDate,
                    'end_date'      => $endDate,
                    'days_total'    => count($dates),
                    'days_errored'  => 0,
                ],
            ];
        }

        return response()->json($res);
    }

    public function trendPage(Request $request)
    {
        return view('mk.media-statistic-trend');
    }

    public function mentionsByHour(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $outputLabels = [
            'doc'       => 'Online News',
            'twitter'   => 'Twitter',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'youtube'   => 'YouTube',
            'tiktok'    => 'TikTok',
        ];
        $outputColors = [
            'doc'       => '#038047',
            'twitter'   => '#1d9bf0',
            'facebook'  => '#1877f2',
            'instagram' => '#e1306c',
            'youtube'   => '#ff0000',
            'tiktok'    => '#2dd4bf',
        ];

        $res = $this->vault->remember($projectId, 'all', 'mentions_by_hour', $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $outputLabels, $outputColors) {
            try {
                $raw = $this->mk->mentions((string) $projectId, $startDate, $endDate, 0, 23, false, 0, 500);
                $items = $raw['data'] ?? (isset($raw[0]) ? $raw : []);
                if (!empty($items) && is_array($items)) {
                    return $this->bucketMentionsByHourFromItems($items, $outputLabels, $outputColors, $startDate, $endDate);
                }
            } catch (\Throwable $e) {}
            return null;
        });

        // Snapshot fallback jika mentions API kosong/timeout
        if (empty($res['platforms']) || array_sum($res['total'] ?? []) === 0) {
            $mentionsSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate);
            $snapItems = is_array($mentionsSnap) ? ($mentionsSnap['data'] ?? $mentionsSnap) : [];
            if (!empty($snapItems) && is_array($snapItems)) {
                $fromSnap = $this->bucketMentionsByHourFromItems($snapItems, $outputLabels, $outputColors, $startDate, $endDate);
                if (!empty($fromSnap)) {
                    $res = $fromSnap;
                }
            }
        }

        // Jika API & snapshot sama-sama kosong, kembalikan jam dengan nilai 0 (tanpa kurva bobot buatan)
        if (empty($res['platforms']) || array_sum($res['total'] ?? []) === 0) {
            $hourTotal = array_fill(0, 24, 0);
            $result = [];
            foreach ($outputLabels as $key => $label) {
                $result[] = [
                    'key'   => $key,
                    'label' => $label,
                    'color' => $outputColors[$key],
                    'data'  => $hourTotal,
                ];
            }

            $res = [
                'hours'     => array_map(fn($h) => str_pad($h, 2, '0', STR_PAD_LEFT) . ':00', range(0, 23)),
                'total'     => $hourTotal,
                'platforms' => $result,
            ];
        }

        return response()->json($res);
    }

    // ───────────────────────────────────────────────
    // SENTIMENT PAGE
    // ───────────────────────────────────────────────

    public function sentimentPage(Request $request)
    {
        $projects  = $this->getProjects();
        $projectId = $request->get('project_id') ?? ($projects[0]['id'] ?? null);
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date', now()->format('Y-m-d'));

        $stats = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->selectRaw('SUM(positive) as pos, SUM(neutral) as neu, SUM(negative) as neg, SUM(total) as tot')
            ->first();

        $posVal   = (int) ($stats->pos ?? 0);
        $negVal   = (int) ($stats->neg ?? 0);
        $neuVal   = (int) ($stats->neu ?? 0);
        $totalVal = (int) ($stats->tot ?? 0);

        return view('mk.sentiment', compact(
            'projects', 'projectId', 'startDate', 'endDate',
            'posVal', 'negVal', 'neuVal', 'totalVal'
        ));
    }

    public function netSentimentScorePage(Request $request)
    {
        $projects  = $this->getProjects();
        $projectId = $request->get('project_id') ?? ($projects[0]['id'] ?? null);
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date', now()->format('Y-m-d'));
        return view('mk.net-sentiment-score', compact('projects', 'projectId', 'startDate', 'endDate'));
    }

    // ───────────────────────────────────────────────
    // API: SENTIMENT TOTALS + BY MEDIA + TREND
    // GET /mk/api/sentiment/totals
    // ───────────────────────────────────────────────

    public function sentimentTotals(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
        $media     = $request->get('media', 'all');

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $endpointKey = "snt_totals_{$media}";

        // Cek apakah rentang tanggal ini memang tercatat 0 di ProjectDailySentiment (mis. 16-31 Juli)
        $dailyCount = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->count();
        $dailySum = (int) ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->sum('total');

        if ($dailyCount > 0 && $dailySum === 0) {
            return response()->json([
                'totals'   => ['pos' => 0, 'neu' => 0, 'neg' => 0],
                'by_media' => [],
                'trend'    => [],
            ]);
        }

        $res = $this->vault->remember($projectId, 'all', $endpointKey, $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $media) {
            $sentimentMedia = [];
            try {
                $raw = $this->mk->sentimentMedia((string) $projectId, $startDate, $endDate);
                $sentimentMedia = $this->normaliseSentimentMedia($raw);
            } catch (\Throwable $e) {}

            $mediaKeyMap = [
                'doc'       => ['doc'],
                'twitter'   => ['twit', 'twitter'],
                'facebook'  => ['fb', 'facebook'],
                'instagram' => ['ig', 'instagram'],
                'youtube'   => ['yt', 'youtube'],
                'tiktok'    => ['tiktok'],
            ];

            $filtered = $sentimentMedia;
            if ($media !== 'all' && isset($mediaKeyMap[$media])) {
                $aliases = $mediaKeyMap[$media];
                $filtered = array_filter($sentimentMedia, fn($m) => in_array(strtolower($m['media']), $aliases));
                $filtered = array_values($filtered);
            }

            $totals = [
                'neg' => array_sum(array_column($filtered, 'negative')),
                'pos' => array_sum(array_column($filtered, 'positive')),
                'neu' => array_sum(array_column($filtered, 'neutral')),
            ];

            if ($totals['pos'] + $totals['neg'] + $totals['neu'] > 0) {
                $labelMap = [
                    'doc'       => 'Mass Media',
                    'twit'      => 'X / Twitter',
                    'twitter'   => 'X / Twitter',
                    'fb'        => 'Facebook',
                    'facebook'  => 'Facebook',
                    'ig'        => 'Instagram',
                    'instagram' => 'Instagram',
                    'yt'        => 'YouTube',
                    'youtube'   => 'YouTube',
                    'tiktok'    => 'TikTok',
                ];

                $byMedia = array_map(fn($m) => [
                    'key'   => $m['media'],
                    'label' => $labelMap[strtolower($m['media'])] ?? $m['label'],
                    'neg'   => $m['negative'],
                    'pos'   => $m['positive'],
                    'neu'   => $m['neutral'],
                ], $sentimentMedia);

                return [
                    'totals'   => $totals,
                    'by_media' => $byMedia,
                    'trend'    => [],
                ];
            }
            return null;
        });

        // Jika vault kosong atau format belum ternormalisasi, coba baca dari snapshot snt_totals_all / sentiment_by_media asli
        $totalAllSnt = ($res['totals']['pos'] ?? 0) + ($res['totals']['neu'] ?? 0) + ($res['totals']['neg'] ?? 0);
        if (empty($res['totals']) || $totalAllSnt === 0 || empty($res['by_media'])) {
            $rawSnap = ProjectApiSnapshot::getSnapshot($projectId, 'all', 'snt_totals_all', $startDate, $endDate)
                    ?? ProjectApiSnapshot::getSnapshot($projectId, 'all', 'sentiment_by_media', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'snt_totals_all', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'sentiment_by_media', $startDate, $endDate);

            $sentimentMedia = !empty($rawSnap) ? $this->normaliseSentimentMedia($rawSnap) : [];
            if (!empty($sentimentMedia)) {
                $mediaKeyMap = [
                    'doc'       => ['doc'],
                    'twitter'   => ['twit', 'twitter'],
                    'facebook'  => ['fb', 'facebook'],
                    'instagram' => ['ig', 'instagram'],
                    'youtube'   => ['yt', 'youtube'],
                    'tiktok'    => ['tiktok'],
                ];
                $filtered = $sentimentMedia;
                if ($media !== 'all' && isset($mediaKeyMap[$media])) {
                    $aliases = $mediaKeyMap[$media];
                    $filtered = array_values(array_filter($sentimentMedia, fn($m) => in_array(strtolower($m['media']), $aliases)));
                }
                $totals = [
                    'neg' => array_sum(array_column($filtered, 'negative')),
                    'pos' => array_sum(array_column($filtered, 'positive')),
                    'neu' => array_sum(array_column($filtered, 'neutral')),
                ];
                $labelMap = [
                    'doc'       => 'Mass Media',
                    'twit'      => 'X / Twitter',
                    'twitter'   => 'X / Twitter',
                    'fb'        => 'Facebook',
                    'facebook'  => 'Facebook',
                    'ig'        => 'Instagram',
                    'instagram' => 'Instagram',
                    'yt'        => 'YouTube',
                    'youtube'   => 'YouTube',
                    'tiktok'    => 'TikTok',
                ];
                $byMedia = array_map(fn($m) => [
                    'key'   => in_array(strtolower($m['media']), ['twit', 'twitter']) ? 'twitter'
                            : (in_array(strtolower($m['media']), ['fb', 'facebook']) ? 'facebook'
                            : (in_array(strtolower($m['media']), ['ig', 'instagram']) ? 'instagram'
                            : (in_array(strtolower($m['media']), ['yt', 'youtube']) ? 'youtube' : strtolower($m['media'])))),
                    'label' => $labelMap[strtolower($m['media'])] ?? $m['label'],
                    'neg'   => $m['negative'],
                    'pos'   => $m['positive'],
                    'neu'   => $m['neutral'],
                ], $sentimentMedia);

                $res = [
                    'totals'   => $totals,
                    'by_media' => $byMedia,
                    'trend'    => [],
                ];
            } else {
                if ($media !== 'all') {
                    $fbMediaSnt = \App\Services\MK\OfflineDateFallbackService::getSentimentTotals($projectId, $media, $startDate, $endDate);
                    $res = [
                        'totals'   => [
                            'pos' => (int) ($fbMediaSnt['positive'] ?? 0),
                            'neu' => (int) ($fbMediaSnt['neutral'] ?? 0),
                            'neg' => (int) ($fbMediaSnt['negative'] ?? 0),
                        ],
                        'by_media' => [],
                        'trend'    => [],
                    ];
                } else {
                    // Terakhir: baca total murni dari ProjectDailySentiment tanpa memalsukan per-platform
                    $dailyAgg = ProjectDailySentiment::where('project_id', $projectId)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->selectRaw('SUM(positive) as pos, SUM(neutral) as neu, SUM(negative) as neg')
                        ->first();

                    $res = [
                        'totals'   => [
                            'pos' => (int) ($dailyAgg->pos ?? 0),
                            'neu' => (int) ($dailyAgg->neu ?? 0),
                            'neg' => (int) ($dailyAgg->neg ?? 0),
                        ],
                        'by_media' => [],
                        'trend'    => [],
                    ];
                }
            }
        }
        // Fill trend if empty
        if (empty($res['trend'])) {
            $dailyRecords = ProjectDailySentiment::where('project_id', $projectId)
                ->whereBetween('date', [$startDate, $endDate])
                ->get()
                ->keyBy(fn($item) => $item->date->format('Y-m-d'));

            $trend = [];
            $cur = \Carbon\Carbon::parse($startDate);
            $endDt = \Carbon\Carbon::parse($endDate);
            while ($cur->lte($endDt)) {
                $dStr = $cur->format('Y-m-d');
                $rec = $dailyRecords->get($dStr);
                $trend[] = [
                    'date' => $dStr,
                    'pos'  => $rec ? (int) $rec->positive : 0,
                    'neu'  => $rec ? (int) $rec->neutral  : 0,
                    'neg'  => $rec ? (int) $rec->negative : 0,
                ];
                $cur->addDay();
            }
            $res['trend'] = $trend;
        }

        return response()->json($res);
    }

    // ───────────────────────────────────────────────
    // API: SENTIMENT BY TIME (WEEKDAY + HOUR)
    // GET /mk/api/sentiment/by-time
    // ───────────────────────────────────────────────

    public function sentimentByTime(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        // Hitung weekday murni dari ProjectDailySentiment (tanpa bobot rasio jam palsu)
        $dailyRecords = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();

        $wdLabels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $wdTotal = array_fill(0, 7, 0);
        $wdPos   = array_fill(0, 7, 0);
        $wdNeu   = array_fill(0, 7, 0);
        $wdNeg   = array_fill(0, 7, 0);

        foreach ($dailyRecords as $rec) {
            $jsDay = (int) $rec->date->format('w');
            $idx   = $jsDay === 0 ? 6 : $jsDay - 1;
            $wdPos[$idx]   += (int) $rec->positive;
            $wdNeu[$idx]   += (int) $rec->neutral;
            $wdNeg[$idx]   += (int) $rec->negative;
            $wdTotal[$idx] += (int) $rec->total;
        }

        // Hitung distribusi jam murni dari mentions snapshot/API (jika tersedia), tanpa kurva sintetis
        $hourTotal = array_fill(0, 24, 0);
        $hourPos   = array_fill(0, 24, 0);
        $hourNeu   = array_fill(0, 24, 0);
        $hourNeg   = array_fill(0, 24, 0);

        $mentionsSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate);
        $rawItems = is_array($mentionsSnap) ? ($mentionsSnap['data'] ?? $mentionsSnap) : [];
        if (is_array($rawItems)) {
            $tz = new \DateTimeZone('Asia/Jakarta');
            foreach ($rawItems as $item) {
                if (!is_array($item)) continue;
                $h = $this->parseItemHour($item, $tz, $startDate, $endDate);
                if ($h === null) continue;
                $snt = strtolower((string) ($item['sentiment_str'] ?? $item['sentiment'] ?? 'neutral'));
                $hourTotal[$h]++;
                if (str_contains($snt, 'pos') || $snt === '1') {
                    $hourPos[$h]++;
                } elseif (str_contains($snt, 'neg') || $snt === '-1' || $snt === '2') {
                    $hourNeg[$h]++;
                } else {
                    $hourNeu[$h]++;
                }
            }
        }

        $res = [
            'weekday' => [
                'weekdays' => $wdLabels,
                'neg'      => $wdNeg,
                'pos'      => $wdPos,
                'neu'      => $wdNeu,
                'total'    => $wdTotal,
            ],
            'hour' => [
                'hours' => array_map(fn($h) => str_pad($h, 2, '0', STR_PAD_LEFT) . ':00', range(0, 23)),
                'neg'   => $hourNeg,
                'pos'   => $hourPos,
                'neu'   => $hourNeu,
                'total' => $hourTotal,
            ],
        ];

        return response()->json($res);
    }

    public function xInteraction(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        // Ambil total post X asli dari volumeTotal / mention_by_platform snapshot
        $twitterPosts = 0;
        $platSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'mention_by_platform', $startDate, $endDate);
        if (!empty($platSnap['platforms'])) {
            foreach ($platSnap['platforms'] as $p) {
                if (in_array(strtolower($p['media'] ?? ''), ['twit', 'twitter', 'x'])) {
                    $twitterPosts = (int) ($p['count'] ?? 0);
                    break;
                }
            }
        }

        // Ambil metrik interaksi asli dari snapshot most_retweets / API (tanpa pengali palsu)
        $views = 0; $retweets = 0; $favorites = 0; $replies = 0;
        $rtSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'most_retweets', $startDate, $endDate);
        if (empty($rtSnap)) {
            try {
                $rtSnap = $this->mk->mostRetweets((string) $projectId, $startDate, $endDate, 0, 23, 200);
            } catch (\Throwable $e) {
                $rtSnap = [];
            }
        }
        $rtItems = is_array($rtSnap) ? ($rtSnap['data'] ?? $rtSnap) : [];
        if (is_array($rtItems)) {
            foreach ($rtItems as $it) {
                if (!is_array($it)) continue;
                $m = $this->extractItemInteractions($it, 'twitter');
                $retweets  += $m['shares'];
                $favorites += $m['likes'];
                $replies   += $m['comments'];
                $views     += $m['views'];
            }
        }

        // Tren harian X asli dari trend_mentions
        $trendChart = [];
        $trSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'trend_mentions', $startDate, $endDate);
        if (!empty($trSnap['data']) && is_array($trSnap['data'])) {
            foreach ($trSnap['data'] as $series) {
                $kw = strtolower($series['keyword'] ?? $series['key'] ?? '');
                if (in_array($kw, ['twit', 'twitter', 'x'])) {
                    foreach ($series['data'] ?? [] as $pt) {
                        $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                        if ($d && $d >= $startDate && $d <= $endDate) {
                            $trendChart[] = ['date' => $d, 'count' => (int) ($pt['count'] ?? 0)];
                        }
                    }
                    break;
                }
            }
        }

        $totalInteraction = $twitterPosts + $views + $retweets + $favorites;
        $interactionRate  = $twitterPosts > 0 ? round(($views + $retweets + $favorites) / $twitterPosts, 2) : 0;

        return response()->json([
            'mentions' => [
                'mention' => max(0, $twitterPosts - $retweets - $replies),
                'reply'   => $replies,
                'retweet' => $retweets,
                'total'   => $twitterPosts,
            ],
            'interaction' => [
                'posts'            => $twitterPosts,
                'views'            => $views,
                'retweets'         => $retweets,
                'favorites'        => $favorites,
                'total'            => $totalInteraction,
                'interaction_rate' => $interactionRate,
            ],
            'trend' => $trendChart,
        ]);
    }

    public function interactionSentimentPage(Request $request)
    {
        return $this->engagementSentimentPage($request);
    }

    public function engagementPage(Request $request)
    {
        return view('mk.engagement');
    }

    public function engagementSentimentPage(Request $request)
    {
        $projects  = $this->getProjects();
        $projectId = $request->get('project_id') ?? ($projects[0]['id'] ?? null);
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date', now()->format('Y-m-d'));
        return view('mk.engagement-sentiment', compact('projects', 'projectId', 'startDate', 'endDate'));
    }

    public function interactionSentimentTotals(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $startDate = $request->get('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->get('end_date',   now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['error' => 'project_id required'], 422);
        }

        $engType      = strtolower((string) $request->get('eng_type', 'all'));
        $includeViews = filter_var($request->get('include_views', false), FILTER_VALIDATE_BOOLEAN);
        $rawMedia     = strtolower((string) $request->get('media', 'all'));
        $mediaAlias   = [
            'doc' => 'doc', 'news' => 'doc',
            'twitter' => 'twitter', 'twit' => 'twitter',
            'facebook' => 'facebook', 'fb' => 'facebook',
            'instagram' => 'instagram', 'ig' => 'instagram',
            'youtube' => 'youtube', 'yt' => 'youtube',
            'tiktok' => 'tiktok', 'tt' => 'tiktok',
        ];
        $mediaFilter = $rawMedia === 'all' ? 'all' : ($mediaAlias[$rawMedia] ?? $rawMedia);

        $allDates = [];
        try {
            $period = new \DatePeriod(
                new \DateTimeImmutable($startDate),
                new \DateInterval('P1D'),
                (new \DateTimeImmutable($endDate))->modify('+1 day')
            );
            foreach ($period as $dObj) {
                $allDates[] = $dObj->format('Y-m-d');
            }
        } catch (\Throwable $e) {}

        $tz = new \DateTimeZone('Asia/Jakarta');

        // Hitung interaksi & sentimen murni dari snapshot masing-masing platform (tanpa pengali palsu)
        $sources = [
            'twitter'   => ['label' => 'X / Twitter', 'media' => 'twit',      'key' => 'most_retweets',                    'color' => '#1d9bf0'],
            'facebook'  => ['label' => 'Facebook',    'media' => 'fb',        'key' => 'fb_top_status_fblike_100',         'color' => '#1877f2'],
            'instagram' => ['label' => 'Instagram',   'media' => 'instagram', 'key' => 'ig_top_status_postbylike_100',     'color' => '#e1306c'],
            'youtube'   => ['label' => 'YouTube',     'media' => 'youtube',   'key' => 'ytb_top_status_100',               'color' => '#ff0000'],
            'tiktok'    => ['label' => 'TikTok',      'media' => 'tiktok',    'key' => 'tiktok_top_status_postbylike_100', 'color' => '#2dd4bf'],
        ];

        $byMedia    = [];
        $platCounts = [];
        $platDaily  = [];
        $sntDaily   = [];
        foreach ($allDates as $d) {
            $sntDaily[$d] = ['pos' => 0, 'neg' => 0, 'neu' => 0];
        }

        $grandPos = 0; $grandNeu = 0; $grandNeg = 0;

        foreach ($sources as $key => $cfg) {
            $platDaily[$key] = array_fill_keys($allDates, 0);
            $pPos = 0; $pNeu = 0; $pNeg = 0;

            if ($mediaFilter === 'all' || $mediaFilter === $key) {
                $snap  = ProjectApiSnapshot::findSnapshotForQuery($projectId, $cfg['media'], $cfg['key'], $startDate, $endDate);
                $items = is_array($snap) ? ($snap['data'] ?? $snap) : [];

                if (is_array($items)) {
                    foreach ($items as $it) {
                        if (!is_array($it)) continue;

                        $localDate = null;
                        $dt = $this->parseItemLocalDateTime($it, $tz);
                        if ($dt !== null) {
                            $localDate = $dt->format('Y-m-d');
                            if ($localDate < $startDate || $localDate > $endDate) continue;
                        }

                        $m = $this->extractItemInteractions($it, $key);
                        $eng = match ($engType) {
                            'likes'    => $m['likes'],
                            'shares'   => $m['shares'],
                            'comments' => $m['comments'],
                            'views'    => $m['views'],
                            default    => $m['likes'] + $m['shares'] + $m['comments'] + ($includeViews ? $m['views'] : 0),
                        };

                        $snt = strtolower((string) ($it['sentiment_str'] ?? $it['sentiment'] ?? 'neutral'));
                        $bucket = (str_contains($snt, 'pos') || $snt === '1')
                            ? 'pos'
                            : ((str_contains($snt, 'neg') || $snt === '-1' || $snt === '2') ? 'neg' : 'neu');

                        if ($bucket === 'pos') $pPos += $eng;
                        elseif ($bucket === 'neg') $pNeg += $eng;
                        else $pNeu += $eng;

                        if ($localDate !== null && isset($platDaily[$key][$localDate])) {
                            $platDaily[$key][$localDate] += $eng;
                            $sntDaily[$localDate][$bucket] += $eng;
                        }
                    }
                }
            }

            $grandPos += $pPos;
            $grandNeu += $pNeu;
            $grandNeg += $pNeg;

            $platTotal = $pPos + $pNeu + $pNeg;
            $platCounts[$key] = $platTotal;

            $byMedia[] = [
                'key'   => $key,
                'label' => $cfg['label'],
                'total' => $platTotal,
                'pos'   => $pPos,
                'neu'   => $pNeu,
                'neg'   => $pNeg,
            ];
        }

        // Data Online News (doc): jumlah artikel mention hanya relevan untuk filter 'all' (artikel tidak punya likes/shares/comments/views)
        $docCount = 0;
        $docDaily = array_fill_keys($allDates, 0);
        if ($engType === 'all' && ($mediaFilter === 'all' || $mediaFilter === 'doc')) {
            $platSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'mention_by_platform', $startDate, $endDate);
            foreach ($platSnap['platforms'] ?? [] as $p) {
                if (in_array(strtolower((string) ($p['media'] ?? '')), ['doc', 'news'])) {
                    $docCount = (int) ($p['count'] ?? 0);
                    break;
                }
            }

            $trSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'trend_mentions', $startDate, $endDate);
            foreach ($trSnap['data'] ?? [] as $series) {
                if (in_array(strtolower((string) ($series['keyword'] ?? $series['key'] ?? '')), ['doc', 'news'])) {
                    foreach ($series['data'] ?? [] as $pt) {
                        $d = substr((string) ($pt['date'] ?? ''), 0, 10);
                        if ($d && isset($docDaily[$d])) {
                            $docDaily[$d] += (int) ($pt['count'] ?? 0);
                        }
                    }
                    break;
                }
            }
            if ($docCount === 0 && array_sum($docDaily) > 0) {
                $docCount = array_sum($docDaily);
            }
        }

        $platformsMeta = [
            'doc'       => ['label' => 'Online News (Ind)', 'color' => '#0284c7'],
            'facebook'  => ['label' => 'Facebook',          'color' => '#1877f2'],
            'twitter'   => ['label' => 'Twitter',           'color' => '#1d9bf0'],
            'youtube'   => ['label' => 'YouTube',           'color' => '#ff0000'],
            'instagram' => ['label' => 'Instagram',         'color' => '#e1306c'],
            'tiktok'    => ['label' => 'TikTok',            'color' => '#2dd4bf'],
        ];

        $platformsOut = [];
        $trendByPlatform = [];
        foreach ($platformsMeta as $pKey => $meta) {
            $cnt = $pKey === 'doc' ? $docCount : ($platCounts[$pKey] ?? 0);
            $seriesMap = $pKey === 'doc' ? $docDaily : ($platDaily[$pKey] ?? array_fill_keys($allDates, 0));

            $platformsOut[] = [
                'media' => $pKey,
                'label' => $meta['label'],
                'count' => $cnt,
            ];

            if ($mediaFilter === 'all' || $mediaFilter === $pKey) {
                $pts = [];
                foreach ($seriesMap as $d => $c) {
                    $pts[] = ['date' => $d, 'count' => $c];
                }
                $trendByPlatform[] = [
                    'key'   => $pKey,
                    'label' => $meta['label'],
                    'color' => $meta['color'],
                    'data'  => $pts,
                ];
            }
        }

        $trend = [];
        foreach ($sntDaily as $d => $vals) {
            $trend[] = [
                'date' => $d,
                'pos'  => $vals['pos'],
                'neg'  => $vals['neg'],
                'neu'  => $vals['neu'],
            ];
        }

        return response()->json([
            'totals' => [
                'pos'   => $grandPos,
                'neu'   => $grandNeu,
                'neg'   => $grandNeg,
                'total' => $grandPos + $grandNeu + $grandNeg,
            ],
            'by_media'          => $byMedia,
            'trend'             => $trend,
            'platforms'         => $platformsOut,
            'trend_by_platform' => $trendByPlatform,
            'eng_type'          => $engType,
            'is_sample'         => true,
        ]);
    }

    // ══════════════════════════════════════════════
    // PRIVATE HELPERS
    // ══════════════════════════════════════════════

    private function normaliseTrendData(mixed $raw): array
    {
        if (!is_array($raw)) return [];
        if (isset($raw['data']) && is_array($raw['data']) && isset($raw['data'][0]['data'])) {
            $merged = [];
            foreach ($raw['data'] as $item) {
                foreach ($item['data'] ?? [] as $pt) {
                    $date  = substr((string) ($pt['date'] ?? ''), 0, 10);
                    $count = (int) ($pt['count'] ?? 0);
                    if (!$date) continue;
                    $merged[$date] = ($merged[$date] ?? 0) + $count;
                }
            }
            ksort($merged);
            return array_values(array_map(fn($d, $c) => ['date' => $d, 'count' => $c], array_keys($merged), array_values($merged)));
        }
        if (isset($raw['data']) && is_array($raw['data']) && isset($raw['data'][0]['date'])) {
            return array_values(array_map(fn($pt) => ['date' => substr((string) ($pt['date'] ?? ''), 0, 10), 'count' => (int) ($pt['count'] ?? 0)], $raw['data']));
        }
        return [];
    }

    private function resolveTwitReach(int $projectId, string $startDate, string $endDate, bool $allowLive = true): array
    {
        $twReach = 0;
        if ($allowLive) {
            try {
                $raw = $this->mk->estReach((string) $projectId, 'twitter', $startDate, $endDate);
                $twReach = $this->normaliseEstReach($raw);
                if ($twReach > 0 && is_array($raw)) {
                    ProjectApiSnapshot::storeSnapshot($projectId, 'twit', 'est_reach', $startDate, $endDate, $raw);
                }
            } catch (\Throwable $e) {}
        }

        if ($twReach === 0) {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'est_reach', $startDate, $endDate)
                 ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'est_reach', $startDate, $endDate);
            if (!empty($snap)) {
                $twReach = $this->normaliseEstReach($snap);
            }
        }

        return ['twitter' => $twReach];
    }

    private function parseItemLocalDateTime(array $item, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        $dateStr = trim((string) ($item['date_created'] ?? $item['date_inserted_dt'] ?? ''));
        if ($dateStr === '') return null;
        try {
            $dt = new \DateTimeImmutable($dateStr, $tz);
            return $dt->setTimezone($tz);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function parseItemHour(array $item, \DateTimeZone $tz, ?string $startDate = null, ?string $endDate = null): ?int
    {
        $dt = $this->parseItemLocalDateTime($item, $tz);
        if ($dt === null) return null;
        if ($startDate && $endDate) {
            $dOnly = $dt->format('Y-m-d');
            if ($dOnly < $startDate || $dOnly > $endDate) return null;
        }
        return (int) $dt->format('H');
    }

    private function bucketMentionsByHourFromItems(iterable $items, array $outputLabels, array $outputColors, ?string $startDate = null, ?string $endDate = null): ?array
    {
        $hourAcc   = [];
        $hourTotal = array_fill(0, 24, 0);
        foreach (array_keys($outputLabels) as $p) {
            $hourAcc[$p] = array_fill(0, 24, 0);
        }

        $platKeyMap = [
            'doc' => 'doc', 'news' => 'doc',
            'twit' => 'twitter', 'twitter' => 'twitter',
            'fb' => 'facebook', 'facebook' => 'facebook',
            'instagram' => 'instagram', 'ig' => 'instagram',
            'youtube' => 'youtube', 'yt' => 'youtube',
            'tiktok' => 'tiktok', 'tt' => 'tiktok',
        ];
        $tz = new \DateTimeZone('Asia/Jakarta');

        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $media = strtolower((string) ($item['media_type'] ?? $item['type'] ?? $item['tcode'] ?? ''));
            $normalKey = $platKeyMap[$media] ?? null;
            if (!$normalKey && (isset($item['publisher']) || isset($item['title']) || isset($item['source']))) {
                $normalKey = 'doc';
            }
            if (!$normalKey || !isset($hourAcc[$normalKey])) continue;

            $hour = $this->parseItemHour($item, $tz, $startDate, $endDate);
            if ($hour === null) continue;

            $hourAcc[$normalKey][$hour]++;
            $hourTotal[$hour]++;
        }

        if (array_sum($hourTotal) === 0) {
            return null;
        }

        $result = [];
        foreach ($outputLabels as $key => $label) {
            $result[] = [
                'key'   => $key,
                'label' => $label,
                'color' => $outputColors[$key],
                'data'  => array_values($hourAcc[$key]),
            ];
        }

        return [
            'hours'     => array_map(fn($h) => str_pad($h, 2, '0', STR_PAD_LEFT) . ':00', range(0, 23)),
            'total'     => $hourTotal,
            'platforms' => $result,
        ];
    }

    private function extractItemInteractions(array $it, string $platform = ''): array
    {
        return [
            'likes'    => (int) ($it['num_likes'] ?? $it['likes'] ?? $it['fav_count'] ?? $it['fav'] ?? 0),
            'shares'   => (int) ($it['num_shares'] ?? $it['shares'] ?? $it['rt'] ?? $it['retweets'] ?? ($platform === 'twitter' ? ($it['freq'] ?? 0) : 0)),
            'comments' => (int) ($it['num_comments'] ?? $it['comments'] ?? $it['reply_cnt'] ?? $it['replies'] ?? 0),
            'views'    => (int) ($it['num_views'] ?? $it['views'] ?? $it['view_cnt'] ?? $it['play_count'] ?? 0),
        ];
    }

    private function normaliseEstReach(mixed $raw): int
    {
        if (is_null($raw)) return 0;
        if (is_numeric($raw)) return (int) $raw;
        if (!is_array($raw)) return 0;
        foreach (['total', 'reach', 'est_reach', 'all', 'count', 'value'] as $key) {
            if (isset($raw[$key]) && is_numeric($raw[$key])) return (int) $raw[$key];
        }
        if (isset($raw['data'])) {
            if (is_numeric($raw['data'])) return (int) $raw['data'];
            if (is_array($raw['data'])) return $this->normaliseEstReach($raw['data']);
        }
        // Format dictionary bracket Drone Emprit: {"0_3": {"authors_count":..., "reach": 18437}, ...}
        $sum = 0;
        foreach ($raw as $item) {
            if (is_array($item)) {
                $sum += (int) ($item['reach'] ?? $item['est_reach'] ?? $item['total'] ?? 0);
            }
        }
        return $sum;
    }

    private function normaliseSentimentMedia(mixed $raw): array
    {
        if (!is_array($raw)) return [];
        $labelMap = [
            'doc' => 'Mass Media', 'news' => 'Mass Media', 'online news' => 'Mass Media', 'mass media' => 'Mass Media',
            'twit' => 'X (Twitter)', 'twitter' => 'X (Twitter)', 'x (twitter)' => 'X (Twitter)', 'x / twitter' => 'X (Twitter)',
            'fb' => 'Facebook', 'facebook' => 'Facebook',
            'ig' => 'Instagram', 'instagram' => 'Instagram',
            'yt' => 'YouTube', 'youtube' => 'YouTube',
            'tiktok' => 'TikTok',
        ];
        $keyAlias = [
            'online news' => 'doc', 'mass media' => 'doc', 'news' => 'doc',
            'x (twitter)' => 'twit', 'x / twitter' => 'twit', 'twitter' => 'twit',
            'facebook' => 'fb', 'instagram' => 'ig', 'youtube' => 'yt',
        ];
        $result = [];

        if (isset($raw['bymedia']) && is_array($raw['bymedia'])) {
            foreach ($raw['bymedia'] as $mediaKey => $sentiments) {
                if (!is_array($sentiments)) continue;
                $pos = (int) ($sentiments['pos'] ?? 0);
                $neg = (int) ($sentiments['neg'] ?? 0);
                $neu = (int) ($sentiments['net'] ?? $sentiments['neu'] ?? 0);
                if ($pos + $neg + $neu === 0) continue;
                $lk = strtolower((string) $mediaKey);
                $result[] = [
                    'media'    => $mediaKey,
                    'label'    => $labelMap[$lk] ?? ucfirst($mediaKey),
                    'positive' => $pos,
                    'negative' => $neg,
                    'neutral'  => $neu,
                ];
            }
            return $result;
        }

        $list = $raw['by_media'] ?? $raw['media_data'] ?? null;
        if (is_array($list)) {
            foreach ($list as $item) {
                if (!is_array($item)) continue;
                $rawKey = strtolower((string) ($item['key'] ?? $item['media'] ?? $item['label'] ?? ''));
                $mediaKey = $keyAlias[$rawKey] ?? $rawKey;
                $pos = (int) ($item['positive'] ?? $item['pos'] ?? 0);
                $neg = (int) ($item['negative'] ?? $item['neg'] ?? 0);
                $neu = (int) ($item['neutral'] ?? $item['neu'] ?? $item['net'] ?? 0);
                if ($mediaKey === '' || ($pos + $neg + $neu === 0)) continue;
                $result[] = [
                    'media'    => $mediaKey,
                    'label'    => $labelMap[$rawKey] ?? $labelMap[$mediaKey] ?? ($item['label'] ?? ucfirst($mediaKey)),
                    'positive' => $pos,
                    'negative' => $neg,
                    'neutral'  => $neu,
                ];
            }
        }

        return $result;
    }

    private function normaliseSentimentTotal(mixed $raw, array $sentimentMedia): array
    {
        if (!is_array($raw)) return $this->aggregateSentimentTotal($sentimentMedia);
        if (isset($raw['pos']) || isset($raw['neg'])) {
            return [
                'positive' => (int) ($raw['pos'] ?? 0),
                'negative' => (int) ($raw['neg'] ?? 0),
                'neutral'  => (int) ($raw['net'] ?? $raw['neu'] ?? 0),
            ];
        }
        if (isset($raw['positive']) || isset($raw['negative'])) {
            return [
                'positive' => (int) ($raw['positive'] ?? 0),
                'negative' => (int) ($raw['negative'] ?? 0),
                'neutral'  => (int) ($raw['neutral']  ?? 0),
            ];
        }
        return $this->aggregateSentimentTotal($sentimentMedia);
    }

    private function aggregateSentimentTotal(array $sentimentMedia): array
    {
        $pos = $neg = $neu = 0;
        foreach ($sentimentMedia as $m) {
            $pos += (int) ($m['positive'] ?? 0);
            $neg += (int) ($m['negative'] ?? 0);
            $neu += (int) ($m['neutral']  ?? 0);
        }
        return ['positive' => $pos, 'negative' => $neg, 'neutral' => $neu];
    }
}
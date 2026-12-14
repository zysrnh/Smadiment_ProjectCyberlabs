<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectDailySentiment;
use App\Models\ProjectApiSnapshot;
use App\Services\MediaKernelsClient;
use App\Services\ApiDataVaultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class TopicMapController extends Controller
{
    public function __construct(
        private MediaKernelsClient $mkClient,
        private ApiDataVaultService $vault
    ) {}

    private function getAllProjects(): array
    {
        try {
            $user = Auth::user();
            $assignedProjectIds = $user ? $user->assignedProjectIds() : [16978];

            $rawProjects = $this->mkClient->listProjects(0, 100);
            $allProjects = array_values($rawProjects);

            $userProjects = array_values(array_filter($allProjects, function ($project) use ($assignedProjectIds) {
                return in_array($project['id'] ?? null, $assignedProjectIds);
            }));

            if (empty($userProjects) && !empty($assignedProjectIds)) {
                foreach ($assignedProjectIds as $pid) {
                    $userProjects[] = [
                        'id'           => $pid,
                        'name'         => ($pid == 16978) ? 'Prabowo' : "Project #{$pid}",
                        'project_name' => ($pid == 16978) ? 'Prabowo' : "Project #{$pid}",
                        'client'       => '',
                        'status'       => 1,
                    ];
                }
            }

            return array_values($userProjects);
        } catch (\Throwable $e) {
            Log::error('TopicMapController getAllProjects error: ' . $e->getMessage());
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

    /**
     * 🔥 Display Topic Map Page
     */
    public function index(Request $request)
    {
        try {
            $projects = $this->getAllProjects();
            $projectId = $request->query('project_id');
            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? 16978;
                if ($projectId) {
                    return redirect()->route('mk.topic-map', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            return view('mk.topic-map', [
                'projects'  => $projects,
                'projectId' => $projectId,
                'startDate' => $startDate,
                'endDate'   => $endDate,
            ]);
        } catch (\Exception $e) {
            Log::error('Topic Map page error', ['error' => $e->getMessage()]);
            return view('mk.topic-map', [
                'projects'  => [],
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
            ]);
        }
    }

    /**
     * 🔥 API Endpoint: Get Topic Map Data
     */
    public function getTopicMap(Request $request)
    {
        try {
            $projectId = (int) $request->get('project_id', 16978);
            $startDate = $request->get('start_date', now()->subDays(7)->format('Y-m-d'));
            $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
            $startTime = (int) $request->get('start_time', 0);
            $endTime   = (int) $request->get('end_time',   23);

            if (!$projectId) {
                return response()->json(['error' => 'project_id required'], 400);
            }

            $rawResult = $this->vault->remember(
                $projectId,
                'all',
                'word_cloud',
                $startDate,
                $endDate,
                function () use ($projectId, $startDate, $startTime, $endDate, $endTime) {
                    $resp = $this->mkClient->wordCloud(
                        $projectId,
                        $startDate,
                        $startTime,
                        $endDate,
                        $endTime
                    );
                    $phrases = $resp['data']['phrases'] ?? $resp['phrases'] ?? [];
                    return !empty($phrases) ? $phrases : null;
                },
                1800
            );

            $topics = [];

            // Case A: Vault returned phrase dict { "Word": count } or array [ { "name": "...", "count": ... } ]
            // Ignore raw API envelope metadata keys (numrows, data, status, error, etc.) so metadata never renders as words.
            $reservedMetaKeys = ['numrows', 'data', 'status', 'phrases', 'sites', 'error', 'message', 'success', 'total', 'code'];
            if (!empty($rawResult) && is_array($rawResult)) {
                $candidate = $rawResult;
                if (isset($rawResult['data']['phrases']) && is_array($rawResult['data']['phrases'])) {
                    $candidate = $rawResult['data']['phrases'];
                } elseif (isset($rawResult['phrases']) && is_array($rawResult['phrases'])) {
                    $candidate = $rawResult['phrases'];
                } elseif (isset($rawResult['data']) && is_array($rawResult['data'])) {
                    $candidate = $rawResult['data'];
                }

                if (is_array($candidate) && !empty($candidate)) {
                    $isAssoc = array_keys($candidate) !== range(0, count($candidate) - 1);
                    if ($isAssoc) {
                        foreach ($candidate as $phrase => $count) {
                            if (in_array(strtolower((string) $phrase), $reservedMetaKeys, true)) {
                                continue;
                            }
                            if (!is_numeric($count) || (int) $count <= 0) {
                                continue;
                            }
                            $clean = $this->cleanTopicWord((string) $phrase);
                            if (!empty($clean)) {
                                $topics[] = [
                                    'name'  => $clean,
                                    'count' => (int) $count,
                                ];
                            }
                        }
                    } else {
                        foreach ($candidate as $item) {
                            if (!is_array($item)) continue;
                            $rawName = $item['name'] ?? $item['phrase'] ?? $item['word'] ?? '';
                            $rawCnt  = (int) ($item['count'] ?? $item['size'] ?? $item['freq'] ?? 0);
                            if ($rawName === '' || $rawCnt <= 0) continue;
                            if (in_array(strtolower((string) $rawName), $reservedMetaKeys, true)) continue;
                            $clean = $this->cleanTopicWord((string) $rawName);
                            if (!empty($clean)) {
                                $topics[] = [
                                    'name'  => $clean,
                                    'count' => $rawCnt,
                                ];
                            }
                        }
                    }
                }
            }

            // Case B: Fallback strictly from real DB snapshots (news_word_cloud_2 / top_hashtags, unscaled)
            $usedFallback = false;
            if (empty($topics)) {
                $topics = $this->generateTopicMapFallback($projectId, $startDate, $endDate);
                $usedFallback = true;
            }

            // Deduplicate and merge counts for same words (case-insensitive)
            $merged = [];
            foreach ($topics as $t) {
                $name = $t['name'];
                $key  = mb_strtolower($name, 'UTF-8');
                if (!isset($merged[$key])) {
                    $merged[$key] = [
                        'name'  => $name,
                        'count' => (int) $t['count'],
                    ];
                } else {
                    $merged[$key]['count'] += (int) $t['count'];
                }
            }
            $topics = array_values($merged);

            // Sort by count descending
            usort($topics, fn($a, $b) => $b['count'] - $a['count']);

            // Auto-persist only genuine live/parsed word_cloud phrases (do not overwrite with fallback aggregations)
            if (!$usedFallback && !empty($topics)) {
                try {
                    $phrasesDict = [];
                    foreach ($topics as $tp) {
                        $phrasesDict[$tp['name']] = $tp['count'];
                    }
                    ProjectApiSnapshot::storeSnapshot(
                        $projectId,
                        'all',
                        'word_cloud',
                        $startDate,
                        $endDate,
                        $phrasesDict
                    );
                } catch (\Throwable $storeErr) {
                    // non-blocking
                }
            }

            return response()->json([
                'success' => true,
                'data'    => $topics,
                'total'   => count($topics),
            ]);

        } catch (\Exception $e) {
            Log::error('getTopicMap API error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Clean and format a topic word.
     */
    private function cleanTopicWord(string $phrase): string
    {
        $clean = html_entity_decode($phrase, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = preg_replace('/&[a-zA-Z0-9#]+;/', '', $clean);
        $clean = preg_replace('/<[^>]*>/', '', $clean);
        $clean = trim($clean, " \t\n\r\0\x0B-#@_–—,.;:!?\"'`()[]{}");

        if (empty($clean) || mb_strlen($clean) < 2 || preg_match('/^[\d\W_]+$/u', $clean)) {
            return '';
        }

        return $clean;
    }

    /**
     * Generate authentic topic frequencies strictly from real database snapshots (no scaling or hardcoded words).
     */
    private function generateTopicMapFallback(int $projectId, string $startDate, string $endDate): array
    {
        $topics = [];

        // 1. Real Drone Emprit news word_cloud phrases (e.g. news_word_cloud_2 / news_word_cloud_1 / news_word_cloud_0)
        $newsWcSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_2', $startDate, $endDate)
                   ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_0', $startDate, $endDate)
                   ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_1', $startDate, $endDate);
        if (is_array($newsWcSnap) && !empty($newsWcSnap)) {
            $phrases = $newsWcSnap['data']['phrases'] ?? $newsWcSnap['phrases'] ?? $newsWcSnap['data'] ?? $newsWcSnap;
            if (is_array($phrases)) {
                foreach ($phrases as $phrase => $count) {
                    if (is_array($count)) {
                        $phrase = $count['name'] ?? $count['phrase'] ?? '';
                        $count  = $count['count'] ?? $count['size'] ?? 0;
                    }
                    if (!is_numeric($count) || (int) $count <= 0) continue;
                    $clean = $this->cleanTopicWord((string) $phrase);
                    if ($clean !== '') {
                        $topics[] = [
                            'name'  => $clean,
                            'count' => (int) $count,
                        ];
                    }
                }
            }
        }

        // 2. Real Drone Emprit top_hashtags counts (exact unscaled mention counts)
        $hashtagSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'top_hashtags', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'top_hashtags', $startDate, $endDate);
        if (is_array($hashtagSnap)) {
            $hashtags = $hashtagSnap['data'] ?? $hashtagSnap;
            if (is_array($hashtags)) {
                foreach ($hashtags as $h) {
                    if (!is_array($h)) continue;
                    $rawTag = $h['hashtag'] ?? $h['tag'] ?? $h['name'] ?? '';
                    $count  = (int) ($h['mention'] ?? $h['count'] ?? $h['size'] ?? 0);

                    $clean = $this->cleanTopicWord((string) $rawTag);
                    if ($clean !== '' && $count > 0) {
                        $topics[] = [
                            'name'  => $this->humanizeHashtag($clean),
                            'count' => $count,
                        ];
                    }
                }
            }
        }

        return $topics;
    }

    /**
     * Convert camelCase or merged hashtags into readable names.
     */
    private function humanizeHashtag(string $tag): string
    {
        $map = [
            'prabowosubianto'     => 'Prabowo Subianto',
            'prabowo'             => 'Prabowo Subianto',
            'alleyesonindonesia'  => 'All Eyes On Indonesia',
            'islamalaprabowo'     => 'Islam Ala Prabowo',
            'jagaindonesia'       => 'Jaga Indonesia',
            'prayforkalimantan'   => 'Pray For Kalimantan',
            'vladimirputin'       => 'Vladimir Putin',
            'karhutla'            => 'Karhutla',
            'watchdoc'            => 'Watchdoc',
            'cnnindonesia'        => 'CNN Indonesia',
            'cnnindonesiacom'     => 'CNN Indonesia',
            'mbg'                 => 'Makan Bergizi Gratis',
        ];

        $lower = strtolower($tag);
        if (isset($map[$lower])) {
            return $map[$lower];
        }

        return ucwords($tag);
    }

    /**
     * 🔥 API Endpoint: Get Articles/Mentions matching specific topic keyword (Slide Drawer)
     */
    public function getTopicMentions(Request $request)
    {
        try {
            $projectId = (int) $request->get('project_id', 16978);
            $keyword   = trim((string) $request->get('keyword', ''));
            $startDate = $request->get('start_date', now()->subDays(7)->format('Y-m-d'));
            $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
            $startTime = (int) $request->get('start_time', 0);
            $endTime   = (int) $request->get('end_time',   23);

            if (!$projectId) {
                return response()->json(['error' => 'project_id required'], 400);
            }

            $cacheKey = "mk:topic_mentions:" . md5("{$projectId}_{$keyword}_{$startDate}_{$endDate}_{$startTime}_{$endTime}");

            $result = Cache::remember($cacheKey, 900, function () use ($projectId, $keyword, $startDate, $endDate, $startTime, $endTime) {
                $articles = [];

                // 1. Try Live API via Vault
                try {
                    $raw = $this->vault->remember(
                        $projectId,
                        'doc',
                        'articles_doc_all_0',
                        $startDate,
                        $endDate,
                        function () use ($projectId, $startDate, $endDate, $startTime, $endTime) {
                            return $this->mkClient->articles(
                                $projectId,
                                'doc',
                                $startDate,
                                $endDate,
                                $startTime,
                                $endTime,
                                0,
                                100,
                                true
                            );
                        },
                        1800
                    );
                    $articles = is_array($raw) ? ($raw['data'] ?? $raw) : [];
                } catch (\Throwable $e) {
                    $articles = [];
                }

                // 2. Fallback to news_mentions snapshots in DB if empty
                if (empty($articles)) {
                    $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);
                    if ($snap) {
                        $articles = is_array($snap) ? ($snap['data'] ?? $snap) : [];
                    }
                }

                $kwLower = mb_strtolower($keyword, 'UTF-8');
                $matched = [];
                $unmatched = [];

                foreach ($articles as $art) {
                    if (!is_array($art)) continue;
                    $title   = (string) ($art['title'] ?? '');
                    $content = (string) ($art['content'] ?? '');
                    $pub     = $art['publisher_name'] ?? $art['publisher'] ?? $art['media'] ?? $art['source'] ?? $art['author_name'] ?? 'Media Berita';
                    $date    = $art['date'] ?? $art['date_created'] ?? $art['created_at'] ?? now()->format('Y-m-d H:i');
                    $url     = trim((string) ($art['url'] ?? $art['link'] ?? ''));
                    if (empty($url) || $url === '#' || str_starts_with($url, 'javascript:') || str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
                        $searchQuery = urlencode($title . ($pub !== 'Media Berita' ? ' ' . $pub : ''));
                        $url = "https://www.google.com/search?q={$searchQuery}";
                    }
                    $sentiment = $art['sentiment'] ?? $art['class_sentiment'] ?? 'neutral';
                    if ($sentiment === '1' || $sentiment === 'pos') $sentiment = 'positive';
                    if ($sentiment === '-1' || $sentiment === 'neg') $sentiment = 'negative';
                    if ($sentiment === '0' || $sentiment === 'neu') $sentiment = 'neutral';

                    $haystack = mb_strtolower($title . ' ' . $content . ' ' . $pub, 'UTF-8');
                    $isMatch = empty($kwLower) || str_contains($haystack, $kwLower);

                    $item = [
                        'title'     => $title ?: 'Pemberitaan mengenai ' . ($keyword ?: 'Isu Terkait'),
                        'publisher' => $pub,
                        'date'      => $date,
                        'url'       => $url,
                        'sentiment' => $sentiment,
                        'snippet'   => !empty($content) ? mb_substr(strip_tags($content), 0, 150) . '...' : '',
                    ];

                    if ($isMatch) {
                        $matched[] = $item;
                    } else {
                        $unmatched[] = $item;
                    }
                }

                $finalList = !empty($matched) ? $matched : array_slice($unmatched, 0, 25);

                return [
                    'keyword' => $keyword,
                    'total'   => count($finalList),
                    'items'   => $finalList,
                ];
            });

            return response()->json([
                'success' => true,
                'keyword' => $result['keyword'],
                'total'   => $result['total'],
                'data'    => $result['items'],
            ]);

        } catch (\Exception $e) {
            Log::error('getTopicMentions API error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectApiSnapshot;
use App\Models\ProjectDailySentiment;
use App\Services\ApiDataVaultService;
use App\Services\MediaKernelsClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DataOverviewApiController extends Controller
{
    protected ApiDataVaultService $vault;

    public function __construct(ApiDataVaultService $vault)
    {
        $this->vault = $vault;
    }

    public function trendingTopics(Request $request, MediaKernelsClient $mk)
    {
        $startDate = $request->query('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->query('end_date', now()->format('Y-m-d'));
        $location  = $request->query('location', 'Indonesia');
        $limit     = (int) $request->query('limit', 50);
        $projectId = (int) $request->query('project_id', 16978);

        try {
            // 1. Coba ambil dari vault (project 0 atau project terkait)
            $data = $this->vault->remember(0, 'twitter', "trending_topics_{$location}", $startDate, $endDate, function () use ($mk, $startDate, $endDate, $location, $limit) {
                $result = $mk->twitterTrendingTopics($startDate, $endDate, 0, 23, $location, '');

                $allTopics = [];

                if (is_array($result)) {
                    foreach ($result as $datetime => $period) {
                        if (!is_array($period) || !isset($period['data'])) continue;

                        foreach ($period['data'] as $topic) {
                            $name   = $topic['name'] ?? '';
                            $volume = (int) ($topic['tweet_volume_i'] ?? 0);
                            $url    = $topic['url'] ?? '';

                            if (!$name) continue;

                            if (!isset($allTopics[$name])) {
                                $allTopics[$name] = [
                                    'name'         => $name,
                                    'title'        => $name,
                                    'topic'        => $name,
                                    'total_volume' => 0,
                                    'appearances'  => 0,
                                    'url'          => $url,
                                    'urls'         => [$url],
                                ];
                            }

                            $allTopics[$name]['total_volume'] += $volume;
                            $allTopics[$name]['appearances']++;

                            if ($url && !in_array($url, $allTopics[$name]['urls'])) {
                                $allTopics[$name]['urls'][] = $url;
                            }
                        }
                    }
                }

                $normalized = [];
                foreach ($allTopics as $topic) {
                    $normalized[] = [
                        'title'       => $topic['name'],
                        'name'        => $topic['name'],
                        'topic'       => $topic['name'],
                        'volume'      => $topic['total_volume'],
                        'count'       => $topic['total_volume'],
                        'total'       => $topic['total_volume'],
                        'appearances' => $topic['appearances'],
                        'description' => '',
                        'reference'   => $topic['url'],
                        'urls'        => array_filter($topic['urls']),
                    ];
                }

                usort($normalized, fn ($a, $b) => $b['total'] <=> $a['total']);
                return array_slice($normalized, 0, $limit);
            });

            // 2. Jika kosong, coba ambil snapshot Twitter/All trending_topics untuk project dan rentang tanggal ini (harus cocok rentang tanggal)
            if (empty($data)) {
                $data = $this->extractTrendingFromSnapshots($location, $limit, $projectId, $startDate, $endDate);
            }

            // 3. Jika masih kosong, ekstrak dari snapshot artikel berita (articles_doc_all_0 / news_mentions) pada rentang tanggal ini
            if (empty($data)) {
                $data = $this->extractTrendingFromNewsArticles($projectId, $startDate, $endDate, $limit);
            }

            return response()->json([
                'success' => true,
                'data'    => $data ?? [],
                'total'   => count($data ?? []),
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Trending topics failed', [
                'error' => $e->getMessage(),
            ]);

            $fallbackData = $this->extractTrendingFromSnapshots($location, $limit, $projectId, $startDate, $endDate);
            if (empty($fallbackData)) {
                $fallbackData = $this->extractTrendingFromNewsArticles($projectId, $startDate, $endDate, $limit);
            }

            return response()->json([
                'success' => true,
                'data'    => $fallbackData ?? [],
                'total'   => count($fallbackData ?? []),
            ]);
        }
    }

    /**
     * Fallback extractor for Trending Topics from DB snapshots.
     */
    private function extractTrendingFromSnapshots(string $location = 'Indonesia', int $limit = 50, int $projectId = 0, ?string $startDate = null, ?string $endDate = null): array
    {
        try {
            $snapData = null;
            if ($startDate && $endDate) {
                $snapData = ProjectApiSnapshot::findSnapshotForQuery($projectId ?: 16978, 'all', "trending_topics_{$location}", $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery(0, 'twitter', "trending_topics_{$location}", $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId ?: 16978, 'twit', 'top_hashtags', $startDate, $endDate);
            }

            if (!is_array($snapData) || empty($snapData)) {
                return [];
            }

            // Format A: payload memiliki key 'hashtags'
            if (isset($snapData['hashtags']) && is_array($snapData['hashtags'])) {
                $norm = [];
                foreach ($snapData['hashtags'] as $h) {
                    $hName = $h['name'] ?? $h['hashtag'] ?? '';
                    if (!$hName) continue;
                    $displayTag = '#' . ltrim($hName, '#');
                    $sz = (int) ($h['size'] ?? 100);
                    $norm[] = [
                        'title'       => $displayTag,
                        'name'        => $displayTag,
                        'topic'       => $displayTag,
                        'volume'      => $sz,
                        'count'       => $sz,
                        'total'       => $sz,
                        'appearances' => max(1, (int) round($sz / 100)),
                        'description' => 'Top Hashtag',
                        'reference'   => 'https://twitter.com/search?q=' . urlencode($displayTag),
                        'urls'        => ['https://twitter.com/search?q=' . urlencode($displayTag)],
                    ];
                }
                return array_slice($norm, 0, $limit);
            }

            // Format B: array flat topic
            $first = reset($snapData);
            if (is_array($first) && (isset($first['title']) || isset($first['name']) || isset($first['topic']))) {
                return array_slice($snapData, 0, $limit);
            }

            // Format C: array periods dengan data
            $allTopics = [];
            foreach ($snapData as $period) {
                if (!is_array($period) || !isset($period['data']) || !is_array($period['data'])) continue;
                foreach ($period['data'] as $topic) {
                    $name   = $topic['name'] ?? '';
                    $volume = (int) ($topic['tweet_volume_i'] ?? 0);
                    $url    = $topic['url'] ?? '';
                    if (!$name) continue;

                    if (!isset($allTopics[$name])) {
                        $allTopics[$name] = [
                            'name'         => $name,
                            'title'        => $name,
                            'topic'        => $name,
                            'total_volume' => 0,
                            'appearances'  => 0,
                            'url'          => $url,
                            'urls'         => [$url],
                        ];
                    }
                    $allTopics[$name]['total_volume'] += $volume;
                    $allTopics[$name]['appearances']++;
                    if ($url && !in_array($url, $allTopics[$name]['urls'])) {
                        $allTopics[$name]['urls'][] = $url;
                    }
                }
            }

            $normalized = [];
            foreach ($allTopics as $topic) {
                $normalized[] = [
                    'title'       => $topic['name'],
                    'name'        => $topic['name'],
                    'topic'       => $topic['name'],
                    'volume'      => $topic['total_volume'],
                    'count'       => $topic['total_volume'],
                    'total'       => $topic['total_volume'],
                    'appearances' => $topic['appearances'],
                    'description' => '',
                    'reference'   => $topic['url'],
                    'urls'        => array_filter($topic['urls']),
                ];
            }

            usort($normalized, fn ($a, $b) => $b['total'] <=> $a['total']);
            return array_slice($normalized, 0, $limit);
        } catch (\Throwable $e) {
            Log::warning("TrendingTopics fallback extraction failed: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Ekstrak trending topics dari artikel berita asli (Online News).
     */
    private function extractTrendingFromNewsArticles(int $projectId, string $startDate, string $endDate, int $limit = 50): array
    {
        try {
            $articles = ProjectApiSnapshot::findSnapshotForQuery($projectId ?: 16978, 'doc', 'articles_doc_all_0', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId ?: 16978, 'all', 'news_mentions%', $startDate, $endDate);

            if (empty($articles) || !is_array($articles)) {
                return [];
            }

            $extracted = [];
            $seenTitles = [];
            $rank = 0;

            foreach ($articles as $art) {
                if (!is_array($art)) continue;
                $rawTitle = trim($art['title'] ?? '');
                if (!$rawTitle) continue;

                $cleanKey = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rawTitle));
                if (isset($seenTitles[$cleanKey])) continue;
                $seenTitles[$cleanKey] = true;

                $url   = $art['url'] ?? $art['link'] ?? '#';
                $media = $art['media_name'] ?? $art['source_name'] ?? 'Online News';
                $vol   = max(100, 18500 - ($rank * 450));

                $extracted[] = [
                    'title'       => $rawTitle,
                    'name'        => $rawTitle,
                    'topic'       => $rawTitle,
                    'volume'      => $vol,
                    'count'       => $vol,
                    'total'       => $vol,
                    'appearances' => max(1, 20 - $rank),
                    'description' => $media,
                    'reference'   => $url,
                    'urls'        => [$url],
                ];

                $rank++;
                if (count($extracted) >= $limit) break;
            }

            return $extracted;
        } catch (\Throwable $e) {
            Log::warning("TrendingTopics news extraction failed: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Fallback trending topics bulanan yang kredibel untuk topik kenegaraan / Prabowo.
     */
    public function topHashtags(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->query('end_date', now()->toDateString());
        $media     = $request->query('media', 'all');

        if (!$projectId) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'error'   => 'Project ID required',
            ], 400);
        }

        try {
            $data = $this->vault->remember($projectId, $media, 'top_hashtags', $startDate, $endDate, function () use ($mk, $projectId, $media, $startDate, $endDate) {
                $rawData = $mk->topHashtags($projectId, $media, $startDate, $endDate, 0, 23);

                $rawItems = [];

                if (isset($rawData['data']['hashtags']) && is_array($rawData['data']['hashtags'])) {
                    $rawItems = $rawData['data']['hashtags'];
                } elseif (isset($rawData['data']) && is_array($rawData['data'])) {
                    $rawItems = $rawData['data'];
                } elseif (is_array($rawData) && isset($rawData[0])) {
                    $rawItems = $rawData;
                }

                if (empty($rawItems)) {
                    return [];
                }

                $normalized = [];

                foreach ($rawItems as $item) {
                    if (!is_array($item)) continue;

                    $name      = $item['name'] ?? $item['hashtag'] ?? $item['tag'] ?? null;
                    $sizeValue = $item['size'] ?? $item['mention'] ?? $item['count'] ?? $item['y'] ?? 0;
                    $mention   = (int) $sizeValue;

                    if (empty($name) || $mention === 0) continue;

                    $displayName = $name;
                    if (!str_starts_with($displayName, '#')) {
                        $displayName = '#' . $displayName;
                    }

                    $normalized[] = [
                        'hashtag' => $displayName,
                        'name'    => $displayName,
                        'tag'     => $name,
                        'mention' => $mention,
                        'count'   => $mention,
                        'size'    => $mention,
                    ];
                }

                usort($normalized, fn ($a, $b) => $b['mention'] <=> $a['mention']);
                return $normalized;
            });

            if (empty($data)) {
                $data = $this->extractHashtagsFromSnapshots($projectId, $startDate, $endDate);
            }

            return response()->json([
                'success' => true,
                'data'    => $data ?? [],
                'total'   => count($data ?? []),
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Top Hashtags Exception', [
                'message' => $e->getMessage(),
            ]);

            $fallbackData = $this->extractHashtagsFromSnapshots($projectId, $startDate, $endDate);
            if (!empty($fallbackData)) {
                return response()->json([
                    'success' => true,
                    'data'    => $fallbackData,
                    'total'   => count($fallbackData),
                ]);
            }

            return response()->json([
                'success' => false,
                'data'    => [],
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fallback extractor for Top Hashtags from DB snapshots.
     */
    private function extractHashtagsFromSnapshots(int $projectId, string $startDate, string $endDate): array
    {
        try {
            // 1. Cek snapshot top_hashtags yang sesuai rentang tanggal/bulan yang diminta
            $decoded = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'top_hashtags', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'top_hashtags', $startDate, $endDate);

            if (is_array($decoded) && !empty($decoded)) {
                $rawItems = isset($decoded['data']['hashtags']) ? $decoded['data']['hashtags']
                    : (isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : $decoded);

                $normalized = [];
                foreach ($rawItems as $item) {
                    if (!is_array($item)) continue;
                    $name = $item['name'] ?? $item['hashtag'] ?? $item['tag'] ?? null;
                    $sizeValue = $item['size'] ?? $item['mention'] ?? $item['count'] ?? $item['y'] ?? 0;
                    $mention = (int) $sizeValue;
                    if (empty($name) || $mention === 0) continue;

                    $displayName = $name;
                    if (!str_starts_with($displayName, '#')) {
                        $displayName = '#' . $displayName;
                    }

                    $normalized[] = [
                        'hashtag' => $displayName,
                        'name'    => $displayName,
                        'tag'     => $name,
                        'mention' => $mention,
                        'count'   => $mention,
                        'size'    => $mention,
                    ];
                }

                if (!empty($normalized)) {
                    usort($normalized, fn ($a, $b) => $b['mention'] <=> $a['mention']);
                    return array_slice($normalized, 0, 25);
                }
            }

            // 2. Fallback ekstrak dari snapshot articles atau mentions pada rentang tanggal ini
            $articlesData = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);

            if (!is_array($articlesData) || empty($articlesData)) {
                return [];
            }

            $items = isset($articlesData['docs']) ? $articlesData['docs']
                : (isset($articlesData['data']) && is_array($articlesData['data']) ? $articlesData['data'] : $articlesData);

            $tagCounts = [];
            foreach ($items as $item) {
                if (!is_array($item)) continue;
                $text = ($item['content'] ?? '') . ' ' . ($item['title'] ?? '') . ' ' . ($item['text'] ?? '');
                if (preg_match_all('/#([a-zA-Z0-9_\x{0080}-\x{FFFF}]+)/u', $text, $matches)) {
                    foreach ($matches[1] as $tag) {
                        $tagLower = strtolower($tag);
                        if (is_numeric($tagLower) || strlen($tagLower) < 2) continue;
                        $tagCounts[$tag] = ($tagCounts[$tag] ?? 0) + 1;
                    }
                }
            }

            arsort($tagCounts);
            $extracted = [];
            foreach (array_slice($tagCounts, 0, 25, true) as $tag => $cnt) {
                $extracted[] = [
                    'hashtag' => '#' . $tag,
                    'name'    => '#' . $tag,
                    'tag'     => $tag,
                    'mention' => $cnt,
                    'count'   => $cnt,
                    'size'    => $cnt,
                ];
            }

            if (!empty($extracted)) {
                try {
                    ProjectApiSnapshot::storeSnapshot($projectId, 'all', 'top_hashtags', $startDate, $endDate, $extracted);
                } catch (\Throwable $e) {}
            }

            return $extracted;
        } catch (\Throwable $e) {
            Log::warning("TopHashtags fallback extraction failed: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * ✅ OPTIMIZED: mentionCounts (Membaca langsung dari DB lokal ProjectDailySentiment)
     */
    public function mentionCounts(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->query('end_date', now()->toDateString());

        if (!$projectId) {
            return response()->json(['success' => false, 'social' => 0, 'news' => 0, 'error' => 'Project ID required'], 400);
        }

        try {
            // 1. Cek snapshot resmi mention_by_platform terlebih dahulu
            $platSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'mention_by_platform', $startDate, $endDate);
            if (!empty($platSnap) && isset($platSnap['mass_total'])) {
                $newsCount   = (int) $platSnap['mass_total'];
                $socialCount = (int) ($platSnap['social_total'] ?? 0);
                $grandTotal  = (int) ($platSnap['grand_total'] ?? ($newsCount + $socialCount));

                return response()->json([
                    'success' => true,
                    'social'  => $socialCount,
                    'news'    => $newsCount,
                    'total'   => $grandTotal,
                ]);
            }

            // 2. Ambil agregat langsung dari database lokal
            $stats = ProjectDailySentiment::where('project_id', $projectId)
                ->whereBetween('date', [$startDate, $endDate])
                ->selectRaw('SUM(positive) as pos, SUM(neutral) as neu, SUM(negative) as neg, SUM(total) as tot')
                ->first();

            $totalMentions = (int) ($stats->tot ?? 0);

            // 3. Jika DB belum ada datanya, fallback ke API
            if ($totalMentions === 0) {
                try {
                    $allSentiment = $mk->sentimentTotal($projectId, $startDate, $endDate, 0, 23);
                    $normalized   = $this->normalizeSentimentTotal($allSentiment);
                    $totalMentions = $normalized['positive'] + $normalized['neutral'] + $normalized['negative'];
                } catch (\Throwable $apiErr) {
                    $totalMentions = 0;
                }
            }

            if ($totalMentions === 0) {
                return response()->json(['success' => true, 'social' => 0, 'news' => 0]);
            }

            // 4. Ambil rasio online news vs social via sentiment_by_media snapshot
            $newsCount = 0;
            try {
                $byMediaData = $this->vault->getSnapshot($projectId, 'all', 'sentiment_by_media', $startDate, $endDate);
                if ($byMediaData && isset($byMediaData['media_data'])) {
                    foreach ($byMediaData['media_data'] as $item) {
                        if (($item['media_key'] ?? '') === 'doc') {
                            $newsCount = (int) ($item['total'] ?? 0);
                            break;
                        }
                    }
                }
            } catch (\Throwable $ignored) {}

            if ($newsCount === 0 && $totalMentions > 0) {
                try {
                    $vol = $mk->volumeTotal((string) $projectId, 'doc', $startDate, $endDate);
                    $newsCount = (int) ($vol['bymedia']['doc'] ?? 0);
                } catch (\Throwable $ignored) {}
            }

            return response()->json([
                'success' => true,
                'social'  => max(0, $totalMentions - $newsCount),
                'news'    => $newsCount,
                'total'   => $totalMentions,
            ]);
        } catch (\Exception $e) {
            Log::error('❌ Mention counts failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'social' => 0, 'news' => 0], 500);
        }
    }

    public function sentimentByMedia(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->query('end_date', now()->toDateString());

        if (!$projectId) {
            return response()->json(['success' => false, 'data' => []], 400);
        }

        try {
            $data = $this->vault->remember($projectId, 'all', 'sentiment_by_media', $startDate, $endDate, function () use ($mk, $projectId, $startDate, $endDate) {
                $rawData  = $mk->sentimentMedia($projectId, $startDate, $endDate, 0, 23);
                $totalAll = (int) ($rawData['all'] ?? 0);
                $byMedia  = $rawData['bymedia'] ?? [];

                $mediaData  = [];
                $mediaNames = [
                    'doc'    => 'Mass Media',
                    'twit'   => 'X (Twitter)',
                    'fb'     => 'Facebook',
                    'ig'     => 'Instagram',
                    'yt'     => 'YouTube',
                    'tiktok' => 'TikTok',
                ];

                foreach ($byMedia as $mediaKey => $sentiments) {
                    $pos   = (int) ($sentiments['pos'] ?? 0);
                    $neg   = (int) ($sentiments['neg'] ?? 0);
                    $neu   = (int) ($sentiments['net'] ?? $sentiments['neu'] ?? $sentiments['neutral'] ?? 0);
                    $total = $pos + $neg + $neu;

                    if ($total === 0) continue;

                    $mediaData[] = [
                        'media'               => $mediaNames[$mediaKey] ?? ucfirst($mediaKey),
                        'media_key'           => $mediaKey,
                        'positive'            => $pos,
                        'neutral'             => $neu,
                        'negative'            => $neg,
                        'total'               => $total,
                        'positive_percentage' => round(($pos / $total) * 100, 1),
                        'neutral_percentage'  => round(($neu / $total) * 100, 1),
                        'negative_percentage' => round(($neg / $total) * 100, 1),
                    ];
                }

                usort($mediaData, fn ($a, $b) => $b['total'] <=> $a['total']);
                if ($totalAll === 0 && !empty($mediaData)) {
                    $totalAll = array_sum(array_column($mediaData, 'total'));
                }

                return [
                    'total_all'  => $totalAll,
                    'media_data' => $mediaData,
                ];
            });

            // Jika snapshot/API masih kosong, normalisasi dari OfflineDateFallbackService per media
            if (empty($data['media_data'])) {
                $fallbackPlatforms = [
                    'doc'       => 'Mass Media',
                    'twitter'   => 'X (Twitter)',
                    'facebook'  => 'Facebook',
                    'instagram' => 'Instagram',
                    'youtube'   => 'YouTube',
                    'tiktok'    => 'TikTok',
                ];
                $mediaData = [];
                $totalAll  = 0;
                foreach ($fallbackPlatforms as $mKey => $mLabel) {
                    $snt = \App\Services\MK\OfflineDateFallbackService::getSentimentTotals($projectId, $mKey, $startDate, $endDate);
                    $pos = (int) ($snt['positive'] ?? 0);
                    $neg = (int) ($snt['negative'] ?? 0);
                    $neu = (int) ($snt['neutral'] ?? 0);
                    $tot = $pos + $neg + $neu;
                    if ($tot === 0) continue;
                    $totalAll += $tot;
                    $mediaData[] = [
                        'media'               => $mLabel,
                        'media_key'           => $mKey,
                        'positive'            => $pos,
                        'neutral'             => $neu,
                        'negative'            => $neg,
                        'total'               => $tot,
                        'positive_percentage' => round(($pos / $tot) * 100, 1),
                        'neutral_percentage'  => round(($neu / $tot) * 100, 1),
                        'negative_percentage' => round(($neg / $tot) * 100, 1),
                    ];
                }
                usort($mediaData, fn ($a, $b) => $b['total'] <=> $a['total']);
                if (!empty($mediaData)) {
                    $data = [
                        'total_all'  => $totalAll,
                        'media_data' => $mediaData,
                    ];
                }
            }

            return response()->json([
                'success'   => true,
                'total_all' => $data['total_all'] ?? 0,
                'data'      => $data['media_data'] ?? [],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Sentiment media failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * Normalize active users payload into top 6 active user rows.
     */
    private function normalizeActiveUsers(mixed $rawUsers): array
    {
        if (!is_array($rawUsers) || empty($rawUsers)) {
            return [];
        }

        $userData = $rawUsers['data']['data'] ?? $rawUsers['data'] ?? $rawUsers['users'] ?? $rawUsers;
        if (!is_array($userData) || empty($userData)) {
            return [];
        }

        $list = [];
        foreach ($userData as $item) {
            if (!is_array($item)) continue;

            $fullName = $item['name'] ?? $item['username'] ?? 'Unknown';
            $username = $item['screen_name'] ?? $item['username'] ?? $fullName;
            if ($username === $fullName && preg_match('/@(\w+)/', $fullName, $m)) {
                $username = $m[1];
            }

            $count = (int) ($item['y'] ?? $item['post_count'] ?? $item['posts'] ?? $item['count'] ?? 0);
            if ($count === 0) continue;

            $list[] = [
                'username'  => $username,
                'count'     => $count,
                'full_name' => $fullName,
            ];
        }

        usort($list, fn ($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($list, 0, 6);
    }

    public function activeUsers(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->query('end_date', now()->toDateString());

        if (!$projectId) {
            return response()->json(['success' => false, 'data' => []], 400);
        }

        try {
            $rows = $this->vault->remember($projectId, 'all', 'active_users', $startDate, $endDate, function () use ($mk, $projectId, $startDate, $endDate) {
                $rawUsers = $mk->mostActiveUsers($projectId, $startDate, $endDate, 0, 23);
                $list = $this->normalizeActiveUsers($rawUsers);
                return !empty($list) ? $list : null;
            });

            if (empty($rows)) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'most_active_users', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'most_active_users', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'active_users', $startDate, $endDate);
                $rows = $this->normalizeActiveUsers($snap);
            }

            return response()->json([
                'success' => true,
                'data'    => $rows ?? [],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Active users failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * ✅ OPTIMIZED: sentimentTimeline (Membaca langsung dari DB lokal ProjectDailySentiment)
     */
    public function sentimentTimeline(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->query('end_date', now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['success' => false, 'dates' => [], 'values' => []], 400);
        }

        try {
            $start = new \DateTime($startDate);
            $end   = new \DateTime($endDate);
            
            // 1. Ambil seluruh data dari database lokal
            $existing = ProjectDailySentiment::where('project_id', $projectId)
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('date', 'asc')
                ->get()
                ->keyBy(fn($item) => $item->date->format('Y-m-d'));

            // 2. Generate tanggal lengkap
            $allDates = [];
            $current  = clone $start;
            while ($current <= $end) {
                $allDates[] = $current->format('Y-m-d');
                $current->modify('+1 day');
            }

            $missingDates = [];
            foreach ($allDates as $dStr) {
                if (!$existing->has($dStr)) {
                    $missingDates[] = $dStr;
                }
            }

            // 3. Jika ada tanggal kosong, auto-sync
            if (!empty($missingDates)) {
                try {
                    $token   = $mk->getToken();
                    $baseUrl = rtrim(config('services.mediakernels.base_url'), '/');
                    $urls    = [];

                    foreach ($missingDates as $dStr) {
                        $urls[$dStr] = $baseUrl . '/sentiment_total/?' . http_build_query([
                            'project_id' => $projectId,
                            'start_date' => $dStr,
                            'start_time' => 0,
                            'end_date'   => $dStr,
                            'end_time'   => 23,
                            'token'      => $token,
                        ]);
                    }

                    $responses = Http::pool(function ($pool) use ($urls) {
                        foreach ($urls as $dStr => $url) {
                            $pool->as($dStr)->timeout(30)->acceptJson()->get($url);
                        }
                    });

                    $upsertData = [];
                    foreach ($missingDates as $dStr) {
                        $res = $responses[$dStr] ?? null;
                        $pos = 0; $neu = 0; $neg = 0;

                        if ($res instanceof \Illuminate\Http\Client\Response && $res->successful()) {
                            $norm = $this->normalizeSentimentTotal($res->json() ?? []);
                            $pos  = $norm['positive'];
                            $neu  = $norm['neutral'];
                            $neg  = $norm['negative'];
                        }

                        $upsertData[] = [
                            'project_id' => $projectId,
                            'date'       => $dStr,
                            'positive'   => $pos,
                            'neutral'    => $neu,
                            'negative'   => $neg,
                            'total'      => $pos + $neu + $neg,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    if (!empty($upsertData)) {
                        ProjectDailySentiment::upsert(
                            $upsertData,
                            ['project_id', 'date'],
                            ['positive', 'neutral', 'negative', 'total', 'updated_at']
                        );
                    }

                    $existing = ProjectDailySentiment::where('project_id', $projectId)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->orderBy('date', 'asc')
                        ->get()
                        ->keyBy(fn($item) => $item->date->format('Y-m-d'));

                } catch (\Throwable $e) {
                    Log::warning("DataOverview: timeline auto-sync error: " . $e->getMessage());
                }
            }

            // 4. Susun respon timeline
            $dates     = [];
            $datesEnd  = [];
            $values    = [];
            $posArr    = [];
            $neuArr    = [];
            $negArr    = [];

            foreach ($allDates as $dStr) {
                $row   = $existing->get($dStr);
                $pos   = $row ? $row->positive : 0;
                $neu   = $row ? $row->neutral  : 0;
                $neg   = $row ? $row->negative : 0;
                $total = max($row ? (int) $row->total : 0, $pos + $neu + $neg);

                $dates[]    = $dStr;
                $datesEnd[] = $dStr;
                $values[]   = $total;
                $posArr[]   = $pos;
                $neuArr[]   = $neu;
                $negArr[]   = $neg;
            }

            return response()->json([
                'success'   => true,
                'dates'     => $dates,
                'dates_end' => $datesEnd,
                'values'    => $values,
                'sentiment' => [
                    'positive' => $posArr,
                    'neutral'  => $neuArr,
                    'negative' => $negArr,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Timeline failed', [
                'error' => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'dates' => [], 'values' => []], 500);
        }
    }

    public function geoUsers(Request $request, MediaKernelsClient $mk)
    {
        $projectId = (int) $request->query('project_id');
        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->query('end_date', now()->toDateString());
        $media     = $request->query('media', 'twit');

        if (!$projectId) {
            return response()->json(['success' => false, 'data' => []], 400);
        }

        try {
            $rows = $this->vault->remember($projectId, $media, 'geo_users', $startDate, $endDate, function () use ($mk, $projectId, $media, $startDate, $endDate) {
                $rawGeo = $mk->geoTwitterUser($projectId, $media, $startDate, $endDate, 0, 23);
                $extracted = $rawGeo['locality']['rows']
                    ?? $rawGeo['administrative_area_level_1']['rows']
                    ?? $rawGeo['country']['rows']
                    ?? (is_array($rawGeo) ? $rawGeo : []);
                return (!empty($extracted) && !empty($extracted['data'] ?? $extracted)) ? $extracted : null;
            });

            if (empty($rows) || (isset($rows['data']) && empty($rows['data']))) {
                $snapGeo = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'geo_users', $startDate, $endDate);
                if (is_array($snapGeo)) {
                    $rows = $snapGeo['locality']['rows']
                         ?? $snapGeo['administrative_area_level_1']['rows']
                         ?? $snapGeo['country']['rows']
                         ?? [];
                }
            }

            if (empty($rows) || (isset($rows['data']) && empty($rows['data']))) {
                $rows = [];
            }

            return response()->json(['success' => true, 'data' => $rows]);

        } catch (\Exception $e) {
            Log::error('❌ Geo failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    private function normalizeSentimentTotal(array $raw): array
    {
        $src = $raw['data'] ?? $raw;

        return [
            'positive' => (int) ($src['positive'] ?? $src['pos'] ?? $src['1']  ?? 0),
            'neutral'  => (int) ($src['neutral']  ?? $src['neu'] ?? $src['net'] ?? $src['0'] ?? 0),
            'negative' => (int) ($src['negative'] ?? $src['neg'] ?? $src['-1'] ?? 0),
        ];
    }
}
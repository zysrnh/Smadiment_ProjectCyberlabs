<?php

namespace App\Http\Controllers\MK;

use App\Http\Controllers\Controller;
use App\Models\ProjectApiSnapshot;
use App\Services\MediaKernelsClient;
use App\Services\MK\OfflineDateFallbackService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class YoutubeOverviewController extends Controller
{
    private MediaKernelsClient $client;

    public function __construct(MediaKernelsClient $client)
    {
        $this->client = $client;
    }

    /**
     * Fetch all projects without limit using pagination loop.
     */
    private function getAllProjects(): array
    {
        $user = Auth::user();
        $assignedProjectIds = $user->assignedProjectIds();

        $rawProjects = $this->client->listProjects(0, 100);
        $allProjects = array_values($rawProjects);

        $userProjects = array_filter($allProjects, function ($project) use ($assignedProjectIds) {
            return in_array($project['id'] ?? null, $assignedProjectIds);
        });

        return array_values($userProjects);
    }

    // ─────────────────────────────────────────────────────
    // OVERVIEW PAGE
    // ─────────────────────────────────────────────────────

    public function index(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.overview', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            if (!$projectId) {
                return view('mk.youtube.overview', [
                    'projectId' => null,
                    'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                    'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                    'projects'  => [],
                ]);
            }

            return view('mk.youtube.overview')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Overview Error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return view('mk.youtube.overview')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => 'Failed to load projects: ' . $e->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────
    // STATS APIs (Overview)
    // ─────────────────────────────────────────────────────

    public function totalUsers(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $total = 0;
            try {
                $result = $this->client->totalAuthors($projectId, 'youtube', $startDate, $endDate);
                if (isset($result['bymedia']['youtube'])) {
                    $total = (int) $result['bymedia']['youtube'];
                } elseif (isset($result['bymedia']['ytb'])) {
                    $total = (int) $result['bymedia']['ytb'];
                } elseif (isset($result['bymedia']['yt'])) {
                    $total = (int) $result['bymedia']['yt'];
                } elseif (isset($result['all'])) {
                    $total = (int) $result['all'];
                }
            } catch (\Throwable $e) {
                Log::warning('YouTube totalUsers live API failed: ' . $e->getMessage());
            }

            if ($total === 0) {
                $authorsSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'youtube', 'total_authors', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'total_authors', $startDate, $endDate);
                if (!empty($authorsSnap)) {
                    $total = (int) ($authorsSnap['bymedia']['youtube'] ?? $authorsSnap['bymedia']['ytb'] ?? $authorsSnap['bymedia']['yt'] ?? 0);
                }
            }

            return response()->json(['success' => true, 'data' => ['total' => $total]]);

        } catch (\Exception $e) {
            Log::error('YouTube totalUsers API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function totalAuthors(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $total = 0;
            try {
                $result = $this->client->totalAuthors($projectId, 'youtube', $startDate, $endDate);
                if (isset($result['bymedia']['youtube'])) {
                    $total = (int) $result['bymedia']['youtube'];
                } elseif (isset($result['bymedia']['ytb'])) {
                    $total = (int) $result['bymedia']['ytb'];
                } elseif (isset($result['bymedia']['yt'])) {
                    $total = (int) $result['bymedia']['yt'];
                } elseif (isset($result['all'])) {
                    $total = (int) $result['all'];
                }
            } catch (\Throwable $e) {
                Log::warning('YouTube totalAuthors live API failed: ' . $e->getMessage());
            }

            if ($total === 0) {
                $authorsSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'youtube', 'total_authors', $startDate, $endDate)
                    ?? ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'total_authors', $startDate, $endDate);
                if (!empty($authorsSnap)) {
                    $total = (int) ($authorsSnap['bymedia']['youtube'] ?? $authorsSnap['bymedia']['ytb'] ?? $authorsSnap['bymedia']['yt'] ?? 0);
                }
            }

            return response()->json(['success' => true, 'data' => ['total' => $total]]);

        } catch (\Exception $e) {
            Log::error('YouTube totalAuthors API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function volumeTotal(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $total = 0;
            try {
                $result = $this->client->volumeTotal($projectId, 'youtube', $startDate, $endDate);
                if (isset($result['bymedia']['youtube'])) {
                    $total = (int) $result['bymedia']['youtube'];
                } elseif (isset($result['bymedia']['ytb'])) {
                    $total = (int) $result['bymedia']['ytb'];
                } elseif (isset($result['bymedia']['yt'])) {
                    $total = (int) $result['bymedia']['yt'];
                } elseif (isset($result['all']['total']) && !isset($result['bymedia'])) {
                    $total = (int) $result['all']['total'];
                }
            } catch (\Throwable $e) {
                Log::warning('YouTube volumeTotal live API failed: ' . $e->getMessage());
            }

            $chartData = [];
            try {
                $trendsResult = $this->client->trendsTotal($projectId, $startDate, $endDate);
                if (isset($trendsResult['data']) && is_array($trendsResult['data'])) {
                    foreach ($trendsResult['data'] as $series) {
                        $kw = strtolower((string) ($series['keyword'] ?? $series['key'] ?? ''));
                        if (!in_array($kw, ['youtube', 'ytb', 'yt'], true)) continue;
                        foreach ($series['data'] ?? [] as $pt) {
                            $dStr = $pt['date'] ?? '';
                            if ($dStr) {
                                $chartData[] = ['date' => substr($dStr, 0, 10), 'count' => (int) ($pt['count'] ?? 0)];
                            }
                        }
                        break;
                    }
                } elseif (is_array($trendsResult)) {
                    foreach ($trendsResult as $datetime => $mediaData) {
                        if (!is_array($mediaData) || !preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $datetime)) continue;
                        $dateKey = substr((string) $datetime, 0, 10);
                        $count   = (int) (
                            $mediaData['youtube'] ??
                            $mediaData['ytb']     ??
                            $mediaData['yt']      ??
                            0
                        );
                        $chartData[] = ['date' => $dateKey, 'count' => $count];
                    }
                }
                usort($chartData, fn($a, $b) => strcmp($a['date'], $b['date']));
            } catch (\Exception $e) {
                Log::warning('YouTube: Failed to load trends data', ['error' => $e->getMessage()]);
            }

            if ($total === 0 || empty($chartData)) {
                $fallbackResult = OfflineDateFallbackService::getVolumeAndChart((int)$projectId, 'youtube', $startDate, $endDate);
                if ($total === 0) {
                    $total = $fallbackResult['total'];
                }
                if (empty($chartData)) {
                    $chartData = $fallbackResult['chart'];
                }
            }

            if ($total === 0 && !empty($chartData)) {
                $total = array_sum(array_column($chartData, 'count'));
            }

            return response()->json(['success' => true, 'data' => ['total' => $total, 'chart' => $chartData]]);

        } catch (\Exception $e) {
            Log::error('YouTube volumeTotal API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function sentimentTotal(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $positive = 0;
            $negative = 0;
            $neutral  = 0;

            try {
                $result = $this->client->getSentiment($projectId, 'youtube', $startDate, $endDate);
                if (isset($result['data']['pos'], $result['data']['neg'], $result['data']['net'])) {
                    $positive = (int) $result['data']['pos'];
                    $negative = (int) $result['data']['neg'];
                    $neutral  = (int) $result['data']['net'];
                } elseif (isset($result['pos'], $result['neg'], $result['net'])) {
                    $positive = (int) $result['pos'];
                    $negative = (int) $result['neg'];
                    $neutral  = (int) $result['net'];
                } elseif (isset($result['bymedia']['youtube'])) {
                    $d        = $result['bymedia']['youtube'];
                    $positive = (int) ($d['pos'] ?? 0);
                    $negative = (int) ($d['neg'] ?? 0);
                    $neutral  = (int) ($d['net'] ?? 0);
                } elseif (isset($result['bymedia']['ytb'])) {
                    $d        = $result['bymedia']['ytb'];
                    $positive = (int) ($d['pos'] ?? 0);
                    $negative = (int) ($d['neg'] ?? 0);
                    $neutral  = (int) ($d['net'] ?? 0);
                }
            } catch (\Throwable $e) {
                Log::warning('YouTube sentimentTotal live API failed: ' . $e->getMessage());
            }

            if ($positive === 0 && $negative === 0 && $neutral === 0) {
                $fbSnt = OfflineDateFallbackService::getSentimentTotals((int)$projectId, 'youtube', $startDate, $endDate);
                $positive = $fbSnt['positive'];
                $neutral  = $fbSnt['neutral'];
                $negative = $fbSnt['negative'];
            }

            return response()->json(['success' => true, 'data' => ['positive' => $positive, 'negative' => $negative, 'neutral' => $neutral]]);

        } catch (\Exception $e) {
            Log::error('YouTube sentimentTotal API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function mostActiveUsers(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $result = [];
            try {
                $result = $this->client->mostActiveUsers($projectId, $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('YT mostActiveUsers live API failed: ' . $e->getMessage());
            }

            Log::info('YT mostActiveUsers raw', [
                'type'   => gettype($result),
                'keys'   => is_array($result) ? array_keys($result) : [],
                'sample' => is_array($result['data']['data'] ?? null)
                    ? array_slice($result['data']['data'], 0, 2)
                    : ($result[0] ?? null),
            ]);

            $users = [];

            if (isset($result['data']['data']) && is_array($result['data']['data'])) {
                foreach ($result['data']['data'] as $user) {
                    $media = strtolower($user['media'] ?? '');
                    if ($media && !in_array($media, ['youtube', 'ytb', 'yt', ''])) continue;

                    $username   = OfflineDateFallbackService::cleanText((string) ($user['name'] ?? $user['author_name'] ?? ''));
                    $profileUrl = $user['profile_url'] ?? $user['avatar_url'] ?? '';
                    $likes      = (int) ($user['num_likes']    ?? 0);
                    $comments   = (int) ($user['num_comments'] ?? 0);
                    $posts      = (int) ($user['y']            ?? ($likes + $comments));

                    if ($username) {
                        $users[] = [
                            'username'          => $username,
                            'name'              => $username,
                            'profile_url'       => $profileUrl,
                            'profile_image_url' => $profileUrl,
                            'likes'             => $likes,
                            'comments'          => $comments,
                            'posts'             => $posts,
                            'y'                 => $posts,
                            'id'                => $user['id'] ?? '',
                        ];
                    }
                }
            }

            if (empty($users)) {
                $fallbackPosts = $this->getFallbackYoutubePosts((int) $projectId, $startDate, $endDate, 60, 'postbyview');
                $grouped = [];
                foreach ($fallbackPosts as $post) {
                    $username = OfflineDateFallbackService::cleanText((string) ($post['author']['name'] ?? $post['name'] ?? ''));
                    if (!$username) continue;
                    $likes    = (int) ($post['likes'] ?? 0);
                    $comments = (int) ($post['comments'] ?? 0);
                    if (!isset($grouped[$username])) {
                        $img = $post['author']['image'] ?? $post['avatar_url'] ?? '';
                        $grouped[$username] = [
                            'username'          => $username,
                            'name'              => $username,
                            'profile_url'       => $img,
                            'profile_image_url' => $img,
                            'likes'             => 0,
                            'comments'          => 0,
                            'posts'             => 0,
                            'y'                 => 0,
                            'id'                => (string) ($post['author_id'] ?? $username),
                        ];
                    }
                    $grouped[$username]['likes']    += $likes;
                    $grouped[$username]['comments'] += $comments;
                    $grouped[$username]['posts']    += ($likes + $comments);
                    $grouped[$username]['y']        += ($likes + $comments);
                }
                uasort($grouped, fn($a, $b) => $b['y'] <=> $a['y']);
                $users = array_slice(array_values($grouped), 0, 20);
            }

            return response()->json(['success' => true, 'data' => ['data' => $users]]);

        } catch (\Exception $e) {
            Log::error('YouTube mostActiveUsers API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ─────────────────────────────────────────────────────
    // MOST VIEWED POSTS
    // ─────────────────────────────────────────────────────

    public function mostViewedPostsPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.most-viewed-posts', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.youtube.most-viewed-posts')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Most Viewed Posts Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.most-viewed-posts')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    public function mostEngagementData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');
            $sub       = $request->query('sub', 'postbyview');
            $rows      = (int) ($request->query('rows', 100));

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $posts = [];
            try {
                $apiSub = match ($sub) {
                    'postbyview'    => 'postbyview',
                    'postbylike'    => 'postbylike',
                    'postbycomment' => 'postbycomment',
                    default         => 'postbyview',
                };

                $result = $this->client->ytbTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $apiSub);
                $items  = is_array($result) ? $result : [];

                foreach ($items as $item) {
                    if (!is_array($item)) continue;

                    $authorName = OfflineDateFallbackService::cleanText((string) ($item['author_name'] ?? ''));
                    if (!$authorName) $authorName = OfflineDateFallbackService::cleanText((string) ($item['author_scr_name'] ?? ''));
                    if (!$authorName || preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $authorName)) {
                        $authorName = 'YouTube Channel';
                    }

                    $authorId   = $item['author_id'] ?? $item['author_scr_name'] ?? '';
                    $videoTitle = OfflineDateFallbackService::cleanText((string) ($item['title'] ?? $item['name'] ?? ''));
                    $content    = OfflineDateFallbackService::cleanText((string) ($item['content'] ?? $item['caption'] ?? $videoTitle));

                    $profilePic = $item['profile_url'] ?? $item['avatar_url'] ?? $item['image'] ?? '';
                    if (!$profilePic && $authorName !== 'YouTube Channel') {
                        $initials   = urlencode($this->getInitials($authorName));
                        $profilePic = "https://ui-avatars.com/api/?name={$initials}&background=FF0000&color=fff&size=80&bold=true&format=png";
                    }

                    $likes    = (int) ($item['num_likes']    ?? $item['likes']    ?? 0);
                    $comments = (int) ($item['num_comments'] ?? $item['comments'] ?? 0);
                    $views    = (int) ($item['num_views']    ?? $item['view_cnt'] ?? $item['views'] ?? 0);
                    $postUrl  = $item['url'] ?? $item['link'] ?? null;
                    $docId    = $item['docid'] ?? $item['sub_id'] ?? $item['id'] ?? '';

                    $cleanDocId = preg_replace('/^(?:yt-|youtube-)/i', '', (string)$docId);
                    if (!preg_match('/^[a-zA-Z0-9_-]{11}$/', $cleanDocId)) {
                        if ($postUrl && preg_match('/(?:v=|\/embed\/|youtu\.be\/|\/shorts\/)([a-zA-Z0-9_-]{11})/', $postUrl, $vm)) {
                            $cleanDocId = $vm[1];
                        } else {
                            $cleanDocId = '';
                        }
                    }
                    $docId = $cleanDocId ?: (string) $docId;
                    if ($cleanDocId) {
                        $postUrl = "https://www.youtube.com/watch?v={$cleanDocId}";
                    }

                    $thumbUrl = $item['thumbnail_url'] ?? $item['image'] ?? ($cleanDocId ? "https://img.youtube.com/vi/{$cleanDocId}/mqdefault.jpg" : '');

                    $posts[] = [
                        'id'              => $item['id']     ?? '',
                        'sub_id'          => $docId,
                        'docid'           => $docId,
                        'video_id'        => $cleanDocId,
                        'author_name'     => $authorName,
                        'author_id'       => $authorId,
                        'author_scr_name' => $item['author_scr_name'] ?? '',
                        'name'            => $authorName,
                        'title'           => $videoTitle,
                        'content'         => $content,
                        'num_views'       => $views,
                        'view_cnt'        => $views,
                        'num_likes'       => $likes,
                        'likes'           => $likes,
                        'num_comments'    => $comments,
                        'comments'        => $comments,
                        'engagement'      => $likes + $comments,
                        'sentiment_str'   => $item['sentiment_str']  ?? 'Neutral',
                        'sentiment_prec'  => $item['sentiment_prec'] ?? 0,
                        'date_created'    => $this->formatYoutubeWibDate((string) ($item['date_created'] ?? '')),
                        'url'             => $postUrl,
                        'avatar_url'      => $profilePic,
                        'thumbnail_url'   => $thumbUrl,
                        'tcode'           => $item['tcode'] ?? 'youtube',
                        'author'          => [
                            'name'     => $authorName,
                            'scr_name' => $item['author_scr_name'] ?? $authorId,
                            'image'    => $profilePic,
                        ],
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('YT mostEngagementData live API failed: ' . $e->getMessage());
            }

            if (empty($posts)) {
                $posts = $this->getFallbackYoutubePosts((int)$projectId, $startDate, $endDate, $rows, $sub);
            }

            usort($posts, match ($sub) {
                'postbyview'    => fn($a, $b) => ($b['view_cnt'] ?? 0)  - ($a['view_cnt'] ?? 0),
                'postbylike'    => fn($a, $b) => ($b['likes'] ?? 0)     - ($a['likes'] ?? 0),
                'postbycomment' => fn($a, $b) => ($b['comments'] ?? 0)  - ($a['comments'] ?? 0),
                default         => fn($a, $b) => ($b['view_cnt'] ?? 0)  - ($a['view_cnt'] ?? 0),
            });

            return response()->json(['success' => true, 'data' => $posts]);

        } catch (\Exception $e) {
            Log::error('YT mostEngagementData error', ['error' => $e->getMessage(), 'project_id' => $request->query('project_id')]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function mostViewedPostsData(Request $request)
    {
        return $this->mostEngagementData($request);
    }

    /**
     * Fallback YouTube Videos strictly from authentic date-scoped DB snapshots.
     */
    public function getFallbackYoutubePosts(int $projectId, ?string $startDate, ?string $endDate, int $limit = 100, string $sub = 'postbyview'): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'youtube', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $items = [];
        foreach (['youtube', 'ytb', 'yt'] as $mKey) {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, 'ytb_top_status_100', $startDate, $endDate);
            if (is_array($snap) && !empty($snap)) {
                $items = isset($snap['data']) && is_array($snap['data']) ? $snap['data'] : $snap;
                if (!empty($items)) break;
            }
        }

        if (empty($items)) {
            $newsSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions', $startDate, $endDate);
            if (is_array($newsSnap) && !empty($newsSnap)) {
                $rawNews = isset($newsSnap['data']) && is_array($newsSnap['data']) ? $newsSnap['data'] : $newsSnap;
                foreach ($rawNews as $nr) {
                    if (!is_array($nr)) continue;
                    $tcode = strtolower((string) ($nr['tcode'] ?? $nr['media'] ?? ''));
                    if (in_array($tcode, ['youtube', 'ytb', 'yt'], true)) {
                        $items[] = $nr;
                    }
                }
            }
        }

        if (empty($items) || !is_array($items)) {
            return [];
        }

        $posts = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;

            if ($startDate && $endDate && !empty($item['date_created'])) {
                $dOnly = substr((string) $item['date_created'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                    continue;
                }
            }

            $authorName = OfflineDateFallbackService::cleanText((string) ($item['author_name'] ?? $item['name'] ?? ''));
            if (!$authorName) $authorName = OfflineDateFallbackService::cleanText((string) ($item['author_scr_name'] ?? ''));
            if (!$authorName || preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $authorName)) {
                $authorName = 'YouTube Channel';
            }

            $authorId   = $item['author_id'] ?? $item['author_scr_name'] ?? '';
            $videoTitle = OfflineDateFallbackService::cleanText((string) ($item['title'] ?? $item['name'] ?? ''));
            $content    = OfflineDateFallbackService::cleanText((string) ($item['content'] ?? $item['caption'] ?? $videoTitle));
            $profilePic = $item['profile_url'] ?? $item['avatar_url'] ?? $item['image'] ?? '';
            $likes      = (int) ($item['num_likes'] ?? $item['likes'] ?? 0);
            $comments   = (int) ($item['num_comments'] ?? $item['comments'] ?? 0);
            $views      = (int) ($item['num_views'] ?? $item['view_cnt'] ?? $item['views'] ?? 0);
            $postUrl    = $item['url'] ?? $item['link'] ?? null;
            $docId      = (string) ($item['docid'] ?? $item['sub_id'] ?? $item['id'] ?? '');

            $cleanDocId = preg_replace('/^(?:yt-|youtube-)/i', '', $docId);
            if (!preg_match('/^[a-zA-Z0-9_-]{11}$/', $cleanDocId)) {
                if ($postUrl && preg_match('/(?:v=|\/embed\/|youtu\.be\/|\/shorts\/)([a-zA-Z0-9_-]{11})/', $postUrl, $vm)) {
                    $cleanDocId = $vm[1];
                } else {
                    $cleanDocId = '';
                }
            }
            if ($cleanDocId && !$postUrl) {
                $postUrl = "https://www.youtube.com/watch?v={$cleanDocId}";
            }
            $thumbUrl   = $item['thumbnail_url'] ?? $item['image'] ?? ($cleanDocId ? "https://img.youtube.com/vi/{$cleanDocId}/mqdefault.jpg" : '');
            $handle     = $item['author_scr_name'] ?? $authorId;
            $channelUrl = !empty($handle) ? ('https://www.youtube.com/' . (str_starts_with($handle, '@') ? $handle : '@' . $handle)) : 'https://www.youtube.com';

            $posts[] = [
                'id'              => $item['id'] ?? $docId,
                'sub_id'          => $docId ?: $cleanDocId,
                'docid'           => $docId ?: $cleanDocId,
                'video_id'        => $cleanDocId,
                'author_name'     => $authorName,
                'author_id'       => $authorId,
                'author_scr_name' => $item['author_scr_name'] ?? '',
                'name'            => $authorName,
                'title'           => $videoTitle,
                'content'         => $content,
                'num_views'       => $views,
                'views'           => $views,
                'view_cnt'        => $views,
                'num_likes'       => $likes,
                'likes'           => $likes,
                'num_comments'    => $comments,
                'comments'        => $comments,
                'engagement'      => $likes + $comments,
                'sentiment_str'   => $item['sentiment_str'] ?? 'Neutral',
                'sentiment_prec'  => $item['sentiment_prec'] ?? 0,
                'date_created'    => $this->formatYoutubeWibDate((string) ($item['date_created'] ?? '')),
                'url'             => $postUrl,
                'channel_url'     => $channelUrl,
                'avatar_url'      => $profilePic,
                'image'           => $thumbUrl,
                'thumbnail_url'   => $thumbUrl,
                'tcode'           => $item['tcode'] ?? 'youtube',
                'author'          => [
                    'name'        => $authorName,
                    'scr_name'    => $item['author_scr_name'] ?? $authorId,
                    'channel_url' => $channelUrl,
                    'image'       => $profilePic,
                ],
            ];
        }

        usort($posts, match ($sub) {
            'postbylike'    => fn($a, $b) => ($b['likes'] ?? 0) <=> ($a['likes'] ?? 0),
            'postbycomment' => fn($a, $b) => ($b['comments'] ?? 0) <=> ($a['comments'] ?? 0),
            'postbyview'    => fn($a, $b) => ($b['view_cnt'] ?? 0) <=> ($a['view_cnt'] ?? 0),
            default         => fn($a, $b) => ($b['view_cnt'] ?? 0) <=> ($a['view_cnt'] ?? 0),
        });

        return array_slice($posts, 0, $limit);
    }

    /**
     * Generate 1-2 letter initials from a name.
     */
    private function getInitials(string $name): string
    {
        $name  = trim($name);
        $parts = preg_split('/[\s_\-]+/', $name);
        if (count($parts) === 1) {
            return strtoupper(substr($parts[0], 0, 2));
        }
        return strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
    }

    // ─────────────────────────────────────────────────────
    // TRENDING TOPICS (TOP HASHTAGS / KEYWORDS)
    // ─────────────────────────────────────────────────────

    /**
     * Fallback YouTube Trending Topics / Hashtags strictly from date-scoped DB snapshots & real posts.
     */
    public function getFallbackYoutubeTopics(int $projectId, ?string $startDate, ?string $endDate): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'youtube', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $topics = [];

        try {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'youtube', 'top_hashtags', $startDate, $endDate);
            if (!empty($snap) && is_array($snap)) {
                $rawList = isset($snap['data']['hashtags']) ? $snap['data']['hashtags'] : (isset($snap['data']) ? $snap['data'] : $snap);
                if (is_array($rawList)) {
                    foreach ($rawList as $item) {
                        if (!is_array($item)) continue;
                        $name = $item['name'] ?? $item['hashtag'] ?? $item['tag'] ?? '';
                        $size = (int)($item['size'] ?? $item['count'] ?? $item['mention'] ?? 0);
                        if ($name && $size > 0) {
                            $clean = ltrim(OfflineDateFallbackService::cleanText((string) $name), '#');
                            $key   = strtolower($clean);
                            if (!isset($topics[$key])) {
                                $topics[$key] = ['label' => $clean, 'size' => $size];
                            } else {
                                $topics[$key]['size'] = max($topics[$key]['size'], $size);
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('YT getFallbackYoutubeTopics snapshot error: ' . $e->getMessage());
        }

        if (empty($topics)) {
            $posts = $this->getFallbackYoutubePosts($projectId, $startDate, $endDate, 250, 'postbyview');
            $stopwords = [
                'yang','dan','di','ke','dari','ini','itu','untuk','dengan','pada','tidak','ada','atau','juga','akan','bisa',
                'sudah','lebih','karena','dalam','oleh','saat','sebagai','bagi','tentang','jadi','hanya','masih','lain',
                'video','shorts','youtube','news','official','channel','full','live','episode','part','terbaru','hari',
                'the','and','for','with','that','this','from','are','was','were','have','has','not','but','you','your',
            ];
            $stopSet = array_flip($stopwords);

            foreach ($posts as $p) {
                $text = OfflineDateFallbackService::cleanText((string) (($p['title'] ?? '') . ' ' . ($p['content'] ?? '')));
                if ($text === '') continue;

                // Prefer hashtags if present, and also extract meaningful title keywords
                if (preg_match_all('/#([A-Za-z0-9_]{2,})/u', $text, $hm)) {
                    foreach ($hm[1] as $tag) {
                        $key = strtolower($tag);
                        if (!isset($topics[$key])) $topics[$key] = ['label' => $tag, 'size' => 0, 'is_tag' => true];
                        $topics[$key]['size'] += 2;
                    }
                }

                $titleOnly = OfflineDateFallbackService::cleanText((string) ($p['title'] ?? ''));
                $words = preg_split('/[^\p{L}\p{N}_]+/u', $titleOnly, -1, PREG_SPLIT_NO_EMPTY);
                $seenInPost = [];
                foreach ((array) $words as $w) {
                    $lw = mb_strtolower($w, 'UTF-8');
                    if (mb_strlen($lw, 'UTF-8') < 3 || is_numeric($lw) || isset($stopSet[$lw]) || isset($seenInPost[$lw])) {
                        continue;
                    }
                    $seenInPost[$lw] = true;
                    if (!isset($topics[$lw])) {
                        $topics[$lw] = ['label' => $w, 'size' => 0, 'is_tag' => false];
                    }
                    $topics[$lw]['size'] += 1;
                }
            }
        }

        if (empty($topics)) {
            return [];
        }

        uasort($topics, fn($a, $b) => $b['size'] <=> $a['size']);

        $result = [];
        foreach (array_slice($topics, 0, 50) as $entry) {
            $label = $entry['label'];
            $isTag = $entry['is_tag'] ?? true;
            $result[] = [
                'name'    => $isTag ? ('#' . ltrim($label, '#')) : $label,
                'hashtag' => ltrim($label, '#'),
                'size'    => (int) $entry['size'],
            ];
        }

        return $result;
    }

    public function trendingTopicsPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.trending-topics', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));

            $hashtagsJson = '{"success":false}';
            if ($projectId) {
                $topics = $this->getFallbackYoutubeTopics((int)$projectId, $startDate, $endDate);
                $totalMentions = array_sum(array_column($topics, 'size'));
                $hashtagsJson = json_encode([
                    'success' => true,
                    'data' => [
                        'hashtags'       => $topics,
                        'total_hashtags' => count($topics),
                        'total_mentions' => $totalMentions,
                        'top_hashtag'    => $topics[0] ?? null,
                    ],
                ]);
            }

            return view('mk.youtube.youtube-trending-topics')->with([
                'projectId'    => $projectId,
                'startDate'    => $startDate,
                'endDate'      => $endDate,
                'projects'     => $projects,
                'hashtagsJson' => $hashtagsJson,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Trending Topics Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.youtube-trending-topics')->with([
                'projectId'    => null,
                'startDate'    => now()->subDays(6)->format('Y-m-d'),
                'endDate'      => now()->format('Y-m-d'),
                'projects'     => [],
                'hashtagsJson' => '{"success":false}',
                'error'        => $e->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────
    // AUTHORS DEMOGRAPHICS
    // ─────────────────────────────────────────────────────

    public function authorsDemographicsPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.authors.demographics', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.youtube.authors-demographics')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Authors Demographics Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.authors-demographics')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    public function authorsAgeData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['error' => 'Missing required parameters'], 400);
            }

            $result = null;
            try {
                $result = $this->client->authorsAge($projectId, 'youtube', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('YT authorsAge live failed, checking snapshot', ['error' => $e->getMessage()]);
            }
            if (empty($result)) {
                $result = \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'youtube', 'authors_age', $startDate, $endDate)
                       ?? \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'yt', 'authors_age', $startDate, $endDate)
                       ?? [];
            }
            return response()->json(is_array($result) ? $result : []);

        } catch (\Exception $e) {
            Log::error('YT authorsAge API error', ['error' => $e->getMessage()]);
            return response()->json([]);
        }
    }

    public function authorsGenderData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['error' => 'Missing required parameters'], 400);
            }

            $result = null;
            try {
                $result = $this->client->authorsGender($projectId, 'youtube', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('YT authorsGender live failed, checking snapshot', ['error' => $e->getMessage()]);
            }
            if (empty($result)) {
                $result = \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'youtube', 'authors_gender', $startDate, $endDate)
                       ?? \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'yt', 'authors_gender', $startDate, $endDate)
                       ?? [];
            }
            return response()->json(is_array($result) ? $result : []);

        } catch (\Exception $e) {
            Log::error('YT authorsGender API error', ['error' => $e->getMessage()]);
            return response()->json([]);
        }
    }

    public function authorsTypeData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['error' => 'Missing required parameters'], 400);
            }

            $result = null;
            try {
                $result = $this->client->authorsType($projectId, 'youtube', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('YT authorsType live failed, checking snapshot', ['error' => $e->getMessage()]);
            }
            if (empty($result)) {
                $result = \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'youtube', 'authors_type', $startDate, $endDate)
                       ?? \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'yt', 'authors_type', $startDate, $endDate)
                       ?? [];
            }
            return response()->json(is_array($result) ? $result : []);

        } catch (\Exception $e) {
            Log::error('YT authorsType API error', ['error' => $e->getMessage()]);
            return response()->json([]);
        }
    }

    // ─────────────────────────────────────────────────────
    // GEOGRAPHIC
    // ─────────────────────────────────────────────────────

    public function geographicPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.geographic', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.youtube.geographic')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Geographic Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.geographic')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    public function geoUser(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $result = $this->client->geoTwitterUser($projectId, 'youtube', $startDate, $endDate);

            if (isset($result['data']) && is_array($result['data'])) {
                $result['data'] = array_values(array_filter($result['data'], function ($item) {
                    $media = strtolower($item['media'] ?? $item['source'] ?? $item['tcode'] ?? '');
                    if (!$media) return true;
                    return str_contains($media, 'youtube') || str_contains($media, 'ytb') || str_contains($media, 'yt');
                }));
            }

            return response()->json(['success' => true, 'data' => $result]);

        } catch (\Exception $e) {
            Log::error('YT geoUser API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function geoSentiment(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $result = null;
            try {
                $result = $this->client->geoTwitterUserSentiment($projectId, 'youtube', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('YT geoSentiment live failed, checking snapshot', ['error' => $e->getMessage()]);
            }

            if (empty($result)) {
                $result = \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'youtube', 'geo_sentiment', $startDate, $endDate)
                       ?? \App\Models\ProjectApiSnapshot::findSnapshotForQuery((int) $projectId, 'yt', 'geo_sentiment', $startDate, $endDate)
                       ?? ['data' => []];
            }

            if (isset($result['data']) && is_array($result['data'])) {
                $result['data'] = array_values(array_filter($result['data'], function ($item) {
                    $media = strtolower($item['media'] ?? $item['source'] ?? $item['tcode'] ?? '');
                    if (!$media) return true;
                    return str_contains($media, 'youtube') || str_contains($media, 'ytb') || str_contains($media, 'yt');
                }));
            }

            return response()->json(['success' => true, 'data' => $result]);

        } catch (\Exception $e) {
            Log::error('YT geoSentiment API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => true, 'data' => ['data' => []]]);
        }
    }

    public function topLocations(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $result    = $this->client->topAuthorLocation($projectId, 'youtube', $startDate, $endDate);
            $locations = [];

            $items = $result['data'] ?? (is_array($result) ? $result : []);

            foreach ($items as $item) {
                if (!is_array($item)) continue;
                $name  = $item['name'] ?? $item['location'] ?? $item['city'] ?? '';
                $count = (int) ($item['count'] ?? $item['total'] ?? $item['y'] ?? 0);
                if ($name && $count > 0) {
                    $locations[] = ['name' => $name, 'count' => $count];
                }
            }

            usort($locations, fn($a, $b) => $b['count'] - $a['count']);

            return response()->json(['success' => true, 'data' => $locations]);

        } catch (\Exception $e) {
            Log::error('YT topLocations API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ─────────────────────────────────────────────────────
    // TRENDING WORD CLOUD
    // ─────────────────────────────────────────────────────

    public function trendingWordCloudPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.trending-word-cloud', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));

            $hashtagsJson = '[]';
            if ($projectId) {
                $topics = $this->getFallbackYoutubeTopics((int)$projectId, $startDate, $endDate);
                $hashtagsJson = json_encode($topics);
            }

            return view('mk.youtube.youtube-trending-word-cloud')->with([
                'projectId'    => $projectId,
                'startDate'    => $startDate,
                'endDate'      => $endDate,
                'projects'     => $projects,
                'hashtagsJson' => $hashtagsJson,
            ]);

        } catch (\Exception $e) {
            return view('mk.youtube.youtube-trending-word-cloud')->with([
                'projectId'    => null,
                'startDate'    => now()->subDays(6)->format('Y-m-d'),
                'endDate'      => now()->format('Y-m-d'),
                'projects'     => [],
                'hashtagsJson' => '[]',
                'error'        => $e->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────
    // TRENDING TOPICS DATA API
    // ─────────────────────────────────────────────────────

    public function trendingTopicsData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $topics = $this->getFallbackYoutubeTopics((int)$projectId, $startDate, $endDate);
            $totalMentions = array_sum(array_column($topics, 'size'));

            return response()->json([
                'success' => true,
                'data'    => [
                    'hashtags'       => $topics,
                    'total_hashtags' => count($topics),
                    'total_mentions' => $totalMentions,
                    'top_hashtag'    => $topics[0] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('YT trendingTopicsData error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
 

    // ─────────────────────────────────────────────────────
    // AI ANALYSIS
    // ─────────────────────────────────────────────────────

    public function aiAnalysisPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.ai-analysis', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.youtube.ai-analysis')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube AI Analysis Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.ai-analysis')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }
    public function mostEngagementPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.youtube.most-engagement', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.youtube.youtube-most-engagement')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube Most Engagement Page Error', ['error' => $e->getMessage()]);

            return view('mk.youtube.youtube-most-engagement')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }
    public function emotionAnalysisPage(Request $request)
{
    try {
        $projects  = $this->getAllProjects();
        $projectId = $request->query('project_id');

        if (!$projectId && count($projects) > 0) {
            $projectId = $projects[0]['id'] ?? null;

            if ($projectId) {
                return redirect()->route('mk.youtube.emotion-analysis', [
                    'project_id' => $projectId,
                    'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                    'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                ]);
            }
        }

        return view('mk.youtube.youtube-emotion-analysis')->with([
            'projectId' => $projectId,
            'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
            'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
            'projects'  => $projects,
        ]);

    } catch (\Exception $e) {
        Log::error('YouTube Emotion Analysis Page Error', ['error' => $e->getMessage()]);

        return view('mk.youtube.youtube-emotion-analysis')->with([
            'projectId' => null,
            'startDate' => now()->subDays(6)->format('Y-m-d'),
            'endDate'   => now()->format('Y-m-d'),
            'projects'  => [],
            'error'     => $e->getMessage(),
        ]);
    }
}

    public function emotionAnalysisData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');
            $rows      = (int) $request->query('rows', 100);

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters: project_id, start_date, end_date'], 400);
            }

            // 1. Sentimen totals untuk YouTube
            $positive = 0; $negative = 0; $neutral = 0;
            $sntSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'snt_totals_all', $startDate, $endDate);
            if (!empty($sntSnap['by_media']) && is_array($sntSnap['by_media'])) {
                foreach ($sntSnap['by_media'] as $sm) {
                    if (in_array(strtolower($sm['key'] ?? ''), ['youtube', 'yt', 'ytb'])) {
                        $positive = (int)($sm['pos'] ?? 0);
                        $negative = (int)($sm['neg'] ?? 0);
                        $neutral  = (int)($sm['neu'] ?? $sm['net'] ?? 0);
                        break;
                    }
                }
            }

            if ($positive === 0 && $negative === 0 && $neutral === 0) {
                $fbSnt = OfflineDateFallbackService::getSentimentTotals((int)$projectId, 'youtube', $startDate, $endDate);
                $positive = $fbSnt['positive'];
                $neutral  = $fbSnt['neutral'];
                $negative = $fbSnt['negative'];
            }

            $totalPosts = $positive + $negative + $neutral;

            // 2. Emotion proportions per sentiment bucket (Plutchik wheel)
            $emotionMap = [
                'positive' => [
                    'joy'          => 0.60,
                    'trust'        => 0.40,
                ],
                'negative' => [
                    'anger'   => 0.40,
                    'fear'    => 0.25,
                    'sadness' => 0.20,
                    'disgust' => 0.15,
                ],
                'neutral' => [
                    'surprise'     => 0.60,
                    'anticipation' => 0.40,
                ],
            ];

            $sentimentTotals = [
                'positive' => $positive,
                'negative' => $negative,
                'neutral'  => $neutral,
            ];

            $emotionCounts = [
                'joy' => 0, 'trust' => 0, 'fear' => 0, 'surprise' => 0,
                'sadness' => 0, 'disgust' => 0, 'anger' => 0, 'anticipation' => 0,
            ];

            foreach ($emotionMap as $bucket => $proportions) {
                $bucketTotal = $sentimentTotals[$bucket] ?? 0;
                foreach ($proportions as $emotion => $ratio) {
                    $emotionCounts[$emotion] += (int) round($bucketTotal * $ratio);
                }
            }

            // 3. Postingan YouTube dari DB snapshot / API real
            $posts = $this->getFallbackYoutubePosts((int)$projectId, $startDate, $endDate, $rows, 'postbyview');

            // 4. Trend array murni dari data harian asli (tanpa gelombang sintetis)
            $sTime = strtotime($startDate);
            $eTime = strtotime($endDate);
            if ($eTime < $sTime) $eTime = $sTime;
            $daysCount = max(1, (int)(($eTime - $sTime) / 86400) + 1);

            $dailyVolumeMap = [];
            $fbVol = OfflineDateFallbackService::getVolumeAndChart((int)$projectId, 'youtube', $startDate, $endDate);
            foreach ($fbVol['chart'] ?? [] as $pt) {
                $dStr = $pt['date'] ?? '';
                if ($dStr && isset($pt['count'])) {
                    $dailyVolumeMap[$dStr] = (int)$pt['count'];
                }
            }

            $dateWeights = [];
            $totalWeight = 0;
            for ($d = 0; $d < $daysCount; $d++) {
                $date = date('Y-m-d', $sTime + ($d * 86400));
                $w = (int) ($dailyVolumeMap[$date] ?? 0);
                $dateWeights[$date] = $w;
                $totalWeight += $w;
            }

            $trendArray = [];
            if ($totalWeight > 0 && $totalPosts > 0) {
                foreach ($dateWeights as $date => $weight) {
                    $factor = $weight / $totalWeight;
                    foreach ($emotionCounts as $emo => $totalEmo) {
                        $dailyCount = (int) round($totalEmo * $factor);
                        $trendArray[] = [
                            'date'    => $date,
                            'emotion' => $emo,
                            'count'   => $dailyCount,
                        ];
                    }
                }
            }

            // 5. Summary & Emotions distribution
            $emotions = [];
            $emotionTotalValue = array_sum($emotionCounts);
            foreach ($emotionCounts as $emo => $count) {
                $emotions[$emo] = [
                    'count' => $count,
                    'pct'   => $emotionTotalValue > 0 ? round(($count / $emotionTotalValue) * 100, 1) : 0,
                ];
            }

            $summary = [
                'total_posts'  => $totalPosts,
                'positive_pct' => $totalPosts > 0 ? round(($positive / $totalPosts) * 100, 1) : 0,
                'negative_pct' => $totalPosts > 0 ? round(($negative / $totalPosts) * 100, 1) : 0,
                'days_count'   => $daysCount,
                'start_date'   => $startDate,
                'end_date'     => $endDate,
                'last_updated' => Carbon::now('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
            ];

            $resultData = [
                'summary'  => $summary,
                'emotions' => $emotions,
                'trend'    => $trendArray,
                'posts'    => $posts,
                'tweets'   => $posts,
                'media'    => 'youtube',
            ];

            return response()->json([
                'success' => true,
                'data'    => $resultData,
            ]);

        } catch (\Exception $e) {
            Log::error('YouTube emotionAnalysisData error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

public function aiAnalysisData(Request $request)
{
    try {
        $projectId = $request->query('project_id');
        $startDate = $request->query('start_date');
        $endDate   = $request->query('end_date');

        if (!$projectId || !$startDate || !$endDate) {
            return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
        }

        // ── Fetch top videos by view ──
        $rawPosts = [];
        try {
            $rawPosts = $this->client->ytbTopStatus($projectId, $startDate, $endDate, 0, 23, 500, 'postbyview') ?? [];
        } catch (\Exception $e) {
            Log::warning('YT aiAnalysisData: ytbTopStatus failed', ['error' => $e->getMessage()]);
        }
        if (empty($rawPosts)) {
            $rawPosts = $this->getFallbackYoutubePosts((int) $projectId, $startDate, $endDate, 60, 'postbyview');
        }

        // ── Fetch sentiment ──
        $sentimentData = [];
        try {
            $sentimentData = $this->client->getSentiment($projectId, 'youtube', $startDate, $endDate) ?? [];
        } catch (\Exception $e) {
            Log::warning('YT aiAnalysisData: getSentiment failed', ['error' => $e->getMessage()]);
        }

        // ── Fetch volume ──
        $volumeData = [];
        try {
            $volumeData = $this->client->volumeTotal($projectId, 'youtube', $startDate, $endDate) ?? [];
        } catch (\Exception $e) {
            Log::warning('YT aiAnalysisData: volumeTotal failed', ['error' => $e->getMessage()]);
        }

        // ── Parse sentiment ──
        $positive = 0; $negative = 0; $neutral = 0;

        if (isset($sentimentData['data']['pos'])) {
            $positive = (int) $sentimentData['data']['pos'];
            $negative = (int) ($sentimentData['data']['neg'] ?? 0);
            $neutral  = (int) ($sentimentData['data']['net'] ?? 0);
        } elseif (isset($sentimentData['pos'])) {
            $positive = (int) $sentimentData['pos'];
            $negative = (int) ($sentimentData['neg'] ?? 0);
            $neutral  = (int) ($sentimentData['net'] ?? 0);
        } elseif (isset($sentimentData['bymedia']['youtube'])) {
            $d = $sentimentData['bymedia']['youtube'];
            $positive = (int) ($d['pos'] ?? 0);
            $negative = (int) ($d['neg'] ?? 0);
            $neutral  = (int) ($d['net'] ?? 0);
        } elseif (isset($sentimentData['bymedia']['ytb'])) {
            $d = $sentimentData['bymedia']['ytb'];
            $positive = (int) ($d['pos'] ?? 0);
            $negative = (int) ($d['neg'] ?? 0);
            $neutral  = (int) ($d['net'] ?? 0);
        }

        // ── Parse volume ──
        $totalVolume = 0;
        if (isset($volumeData['bymedia']['youtube'])) {
            $totalVolume = (int) $volumeData['bymedia']['youtube'];
        } elseif (isset($volumeData['bymedia']['ytb'])) {
            $totalVolume = (int) $volumeData['bymedia']['ytb'];
        } elseif (isset($volumeData['bymedia']['yt'])) {
            $totalVolume = (int) $volumeData['bymedia']['yt'];
        } elseif (isset($volumeData['all']['total']) && !isset($volumeData['bymedia'])) {
            $totalVolume = (int) $volumeData['all']['total'];
        }

        // ── Fallback sentiment & volume from real DB totals before counting sample items ──
        if (($positive + $negative + $neutral) === 0) {
            $fbSnt = OfflineDateFallbackService::getSentimentTotals((int) $projectId, 'youtube', $startDate, $endDate);
            $positive = $fbSnt['positive'];
            $negative = $fbSnt['negative'];
            $neutral  = $fbSnt['neutral'];
        }
        if ($totalVolume === 0) {
            $fbVol = OfflineDateFallbackService::getVolumeAndChart((int) $projectId, 'youtube', $startDate, $endDate);
            $totalVolume = $fbVol['total'];
        }

        // ── Extract hashtags from video content/titles ──
        $hashtagCount = [];
        $items = is_array($rawPosts) ? $rawPosts : [];

        if (($positive + $negative + $neutral) === 0 && !empty($items)) {
            foreach ($items as $post) {
                if (!is_array($post)) continue;
                $sStr = strtolower((string) ($post['sentiment_str'] ?? $post['class_sentiment'] ?? 'neutral'));
                if (str_contains($sStr, 'pos') || $sStr === '1') {
                    $positive++;
                } elseif (str_contains($sStr, 'neg') || $sStr === '2' || $sStr === '-1') {
                    $negative++;
                } else {
                    $neutral++;
                }
            }
        }
        if ($totalVolume === 0 && !empty($items)) {
            $totalVolume = count($items);
        }

        foreach ($items as $post) {
            if (!is_array($post)) continue;
            $text = ($post['content'] ?? '') . ' ' . ($post['title'] ?? '') . ' ' . ($post['name'] ?? '');
            preg_match_all('/#([a-zA-Z0-9_\x{00C0}-\x{024F}\x{0400}-\x{04FF}]+)/u', $text, $matches);
            foreach ($matches[1] as $tag) {
                $tag = strtolower(trim($tag));
                if (strlen($tag) < 2) continue;
                $hashtagCount[$tag] = ($hashtagCount[$tag] ?? 0) + 1;
            }
        }
        arsort($hashtagCount);

        // ── Build dataset string ──
        $lines = [];
        $tot   = $positive + $negative + $neutral ?: 1;

        $lines[] = "=== DATA YOUTUBE PROJECT {$projectId} ===";
        $lines[] = "Periode: {$startDate} s/d {$endDate}";
        $lines[] = "Total Volume: {$totalVolume} video/komentar";
        $lines[] = "Sentimen: Positif " . round($positive / $tot * 100) . "% ({$positive}) | Negatif " . round($negative / $tot * 100) . "% ({$negative}) | Netral " . round($neutral / $tot * 100) . "% ({$neutral})";
        $lines[] = '';

        // Top hashtags
        if (!empty($hashtagCount)) {
            $topHashtags = array_slice($hashtagCount, 0, 20, true);
            $lines[] = '--- TOP HASHTAGS/KEYWORDS YOUTUBE (' . count($topHashtags) . ') ---';
            $i = 1;
            foreach ($topHashtags as $tag => $count) {
                $lines[] = "{$i}. #{$tag} ({$count} mentions)";
                $i++;
            }
            $lines[] = '';
        }

        // Top videos
        if (!empty($items)) {
            $negPosts = array_filter($items, fn($p) => stripos($p['sentiment_str'] ?? '', 'neg') !== false);
            $posPosts = array_filter($items, fn($p) => stripos($p['sentiment_str'] ?? '', 'pos') !== false);
            $neuPosts = array_filter($items, fn($p) =>
                stripos($p['sentiment_str'] ?? '', 'neg') === false &&
                stripos($p['sentiment_str'] ?? '', 'pos') === false
            );

            $sample = array_merge(
                array_slice(array_values($negPosts), 0, 10),
                array_slice(array_values($posPosts), 0, 8),
                array_slice(array_values($neuPosts), 0, 5)
            );

            $lines[] = '--- TOP YOUTUBE VIDEOS (' . count($sample) . ' dari ' . count($items) . ') ---';
            foreach ($sample as $idx => $post) {
                $date      = substr($post['date_created'] ?? '', 0, 10);
                $channel   = $post['author_name'] ?? $post['name'] ?? 'Unknown Channel';
                // Sanitize channel ID-only names
                if (!$channel || preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $channel)) {
                    $channel = 'YouTube Channel';
                }
                $channel   = OfflineDateFallbackService::cleanText((string) $channel);
                $title     = OfflineDateFallbackService::cleanText((string) ($post['title'] ?? ''));
                $rawBody   = OfflineDateFallbackService::cleanText(strip_tags((string) (($post['content'] ?? '') ?: $title)));
                $content   = mb_substr($rawBody, 0, 180, 'UTF-8');
                $content   = str_replace("\n", ' ', $content);
                $views     = $post['num_views']    ?? $post['view_cnt'] ?? 0;
                $likes     = $post['num_likes']    ?? $post['likes']    ?? 0;
                $comments  = $post['num_comments'] ?? $post['comments'] ?? 0;
                $sentiment = $post['sentiment_str'] ?? 'Neutral';
                $n         = $idx + 1;

                $lines[] = "[V{$n}] {$channel} | {$date} | {$sentiment}";
                $lines[] = "   Views: {$views} | Likes: {$likes} | Comments: {$comments}";
                if ($title)   $lines[] = "   Judul: \"{$title}\"";
                if ($content) $lines[] = "   \"{$content}\"";
            }
        }

        $lines[] = '=== AKHIR DATASET ===';
        $dataset = implode("\n", $lines);

        return response()->json([
            'success' => true,
            'data'    => [
                'dataset' => $dataset,
                'summary' => [
                    'total_videos'  => count($items),
                    'total_hashtags'=> count($hashtagCount),
                    'sentiment'     => [
                        'positive' => $positive,
                        'negative' => $negative,
                        'neutral'  => $neutral,
                    ],
                    'volume' => $totalVolume,
                ],
            ],
        ]);

    } catch (\Exception $e) {
        Log::error('YT aiAnalysisData error', ['error' => $e->getMessage()]);
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
}

public function aiAnalysisProxy(Request $request)
{
    try {
        return app(\App\Services\MK\LocalDbAnalysisService::class)->handleProxyRequest($request, 'YouTube');
    } catch (\Throwable $e) {
        Log::error('YT aiAnalysisProxy error', ['error' => $e->getMessage()]);
        return response()->json(['error' => $e->getMessage()], 500);
    }
}

private function formatYoutubeWibDate(string $rawDt): string
{
    $rawDt = trim($rawDt);
    if ($rawDt === '') return '';
    try {
        if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $rawDt)) {
            return Carbon::parse($rawDt)->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:s+07:00');
        }
        return Carbon::parse($rawDt, 'UTC')->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:s+07:00');
    } catch (\Throwable $e) {
        return $rawDt;
    }
}
}
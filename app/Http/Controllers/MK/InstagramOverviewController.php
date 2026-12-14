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

class InstagramOverviewController extends Controller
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
                    return redirect()->route('mk.instagram.overview', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            if (!$projectId) {
                return view('mk.instagram.overview', [
                    'projectId' => null,
                    'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                    'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                    'projects'  => [],
                ]);
            }

            return view('mk.instagram.overview')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Overview Error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return view('mk.instagram.overview')->with([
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

    private function resolveAuthorCount(string $projectId, string $startDate, string $endDate): int
    {
        $total = 0;
        try {
            $result = $this->client->totalAuthors($projectId, 'instagram', $startDate, $endDate);
            if (isset($result['bymedia']['ig'])) {
                $total = (int) $result['bymedia']['ig'];
            } elseif (isset($result['bymedia']['instagram'])) {
                $total = (int) $result['bymedia']['instagram'];
            } elseif (isset($result['bymedia']['ig_post'])) {
                $total = (int) $result['bymedia']['ig_post'];
            } elseif (isset($result['all']) && !isset($result['bymedia'])) {
                $total = (int) $result['all'];
            }
        } catch (\Throwable $e) {
            Log::warning('Instagram author count live API failed: ' . $e->getMessage());
        }

        if ($total === 0) {
            $authorsSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'instagram', 'total_authors', $startDate, $endDate)
                ?? ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'ig', 'total_authors', $startDate, $endDate)
                ?? ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'total_authors', $startDate, $endDate);
            if (!empty($authorsSnap)) {
                $total = (int) ($authorsSnap['bymedia']['ig'] ?? $authorsSnap['bymedia']['instagram'] ?? $authorsSnap['bymedia']['ig_post'] ?? 0);
            }
        }

        return $total;
    }

    public function totalUsers(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            return response()->json([
                'success' => true,
                'data'    => ['total' => $this->resolveAuthorCount((string) $projectId, (string) $startDate, (string) $endDate)],
            ]);
        } catch (\Exception $e) {
            Log::error('Instagram totalUsers API error', ['error' => $e->getMessage()]);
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

            return response()->json([
                'success' => true,
                'data'    => ['total' => $this->resolveAuthorCount((string) $projectId, (string) $startDate, (string) $endDate)],
            ]);
        } catch (\Exception $e) {
            Log::error('Instagram totalAuthors API error', ['error' => $e->getMessage()]);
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
            $chartData = [];
            try {
                $result = $this->client->volumeTotal($projectId, 'instagram', $startDate, $endDate);
                if (isset($result['bymedia']['ig'])) {
                    $total = (int) $result['bymedia']['ig'];
                } elseif (isset($result['bymedia']['instagram'])) {
                    $total = (int) $result['bymedia']['instagram'];
                } elseif (isset($result['bymedia']['ig_post'])) {
                    $total = (int) $result['bymedia']['ig_post'];
                } elseif (isset($result['all']['total']) && !isset($result['bymedia'])) {
                    $total = (int) $result['all']['total'];
                }
            } catch (\Throwable $e) {
                Log::warning('Instagram volumeTotal live API failed: ' . $e->getMessage());
            }

            try {
                $trendsResult = $this->client->trendsTotal($projectId, $startDate, $endDate);
                if (isset($trendsResult['data']) && is_array($trendsResult['data'])) {
                    foreach ($trendsResult['data'] as $trend) {
                        $kw = strtolower($trend['keyword'] ?? '');
                        if (in_array($kw, ['ig', 'instagram', 'ig_post'], true)) {
                            $chartData = $trend['data'] ?? [];
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Instagram trendsTotal live API failed: ' . $e->getMessage());
            }

            if ($total === 0 || empty($chartData)) {
                $offlineData = OfflineDateFallbackService::getVolumeAndChart((int)$projectId, 'instagram', $startDate, $endDate);
                if ($total === 0) $total = $offlineData['total'];
                if (empty($chartData)) $chartData = $offlineData['chart'];
            }

            return response()->json(['success' => true, 'data' => ['total' => $total, 'chart' => $chartData]]);

        } catch (\Exception $e) {
            Log::error('Instagram volumeTotal API error', ['error' => $e->getMessage()]);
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
                $result = $this->client->getSentiment($projectId, 'instagram', $startDate, $endDate);
                if (isset($result['data']['pos'], $result['data']['neg'], $result['data']['net'])) {
                    $positive = (int) $result['data']['pos'];
                    $negative = (int) $result['data']['neg'];
                    $neutral  = (int) $result['data']['net'];
                } elseif (isset($result['pos'], $result['neg'], $result['net'])) {
                    $positive = (int) $result['pos'];
                    $negative = (int) $result['neg'];
                    $neutral  = (int) $result['net'];
                } elseif (isset($result['bymedia']['ig'])) {
                    $d        = $result['bymedia']['ig'];
                    $positive = (int) ($d['pos'] ?? 0);
                    $negative = (int) ($d['neg'] ?? 0);
                    $neutral  = (int) ($d['net'] ?? 0);
                } elseif (isset($result['bymedia']['instagram'])) {
                    $d        = $result['bymedia']['instagram'];
                    $positive = (int) ($d['pos'] ?? 0);
                    $negative = (int) ($d['neg'] ?? 0);
                    $neutral  = (int) ($d['net'] ?? 0);
                }
            } catch (\Throwable $e) {
                Log::warning('Instagram getSentiment live API failed: ' . $e->getMessage());
            }

            if ($positive === 0 && $negative === 0 && $neutral === 0) {
                $fbSnt = OfflineDateFallbackService::getSentimentTotals((int)$projectId, 'instagram', $startDate, $endDate);
                $positive = $fbSnt['positive'];
                $neutral  = $fbSnt['neutral'];
                $negative = $fbSnt['negative'];
            }

            return response()->json(['success' => true, 'data' => ['positive' => $positive, 'negative' => $negative, 'neutral' => $neutral]]);

        } catch (\Exception $e) {
            Log::error('Instagram sentimentTotal API error', ['error' => $e->getMessage()]);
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
                Log::warning('Instagram mostActiveUsers live API failed: ' . $e->getMessage());
            }

            $users = [];

            if (isset($result['data']['data']) && is_array($result['data']['data'])) {
                foreach ($result['data']['data'] as $user) {
                    $media = strtolower($user['media'] ?? '');
                    if ($media && !in_array($media, ['ig', 'instagram', 'ig_post', ''])) continue;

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
                $fallbackPosts = $this->getFallbackInstagramPosts((int) $projectId, $startDate, $endDate, 70, 'postbylike');
                $grouped = [];
                foreach ($fallbackPosts as $post) {
                    $username = OfflineDateFallbackService::cleanText(trim((string) ($post['author']['name'] ?? $post['name'] ?? '')));
                    if ($username !== '' && str_contains($username, ':')) {
                        $colonPos = strpos($username, ':');
                        $cleanHandle = trim(substr($username, 0, $colonPos));
                        if ($cleanHandle !== '') {
                            $username = $cleanHandle;
                        }
                    }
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
            Log::error('Instagram mostActiveUsers API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ─────────────────────────────────────────────────────
    // MOST ENGAGEMENT PAGE + DATA  ← DIUBAH
    // ─────────────────────────────────────────────────────

    public function mostEngagementPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.instagram.most-engagement', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->startOfMonth()->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.most-engagement')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->startOfMonth()->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Most Engagement Page Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return view('mk.instagram.most-engagement')->with([
                'projectId' => null,
                'startDate' => now()->startOfMonth()->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    /**
     * API endpoint untuk Most Engagement data.
     *
     * Query params:
     *   - project_id
     *   - start_date
     *   - end_date
     *   - sub         : 'postbylike' | 'postbycomment'
     *   - rows        : jumlah data (default 1000 agar frontend bisa filter image/video)
     *
     * Frontend akan memfilter sendiri berdasarkan mention_type (image/video),
     * jadi kita cukup return semua data mentah dengan mention_type yang benar.
     */
    /**
     * Generate or retrieve fallback Instagram posts when API is empty.
     */
    public function getFallbackInstagramPosts(int $projectId, ?string $startDate, ?string $endDate, int $limit = 100, string $sub = 'postbylike'): array
    {
        $posts = [];

        // 1. Coba snapshot DB resmi ig_top_status_postbylike_100 / most_engagement_* / most_viewed_posts
        $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'instagram', 'ig_top_status_postbylike_100', $startDate, $endDate)
             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'ig', 'most_engagement_' . $sub, $startDate, $endDate)
             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'ig', 'most_viewed_posts', $startDate, $endDate);

        if (!empty($snap) && is_array($snap)) {
            $snapPosts = $snap['data'] ?? $snap;
            if (is_array($snapPosts)) {
                foreach ($snapPosts as $item) {
                    if (!is_array($item)) continue;
                    $d = substr($item['date_created'] ?? '', 0, 10);
                    if ($startDate && $d !== '' && $d < $startDate) continue;
                    if ($endDate && $d !== '' && $d > $endDate) continue;

                    $rawName    = (string) ($item['name'] ?? '');
                    $docid      = (string) ($item['docid'] ?? $item['id'] ?? '');
                    $docHandle  = '';
                    if (str_starts_with($docid, 'in-')) {
                        $rest = substr($docid, 3);
                        $pos  = strrpos($rest, '_');
                        $docHandle = ltrim($pos !== false ? substr($rest, 0, $pos) : $rest, '@');
                    }
                    $authorName = OfflineDateFallbackService::cleanText(trim((string) ($item['author_name'] ?? $item['author']['name'] ?? '')));
                    if ($authorName === '' && $rawName !== '') {
                        $colonPos   = strpos($rawName, ':');
                        $authorName = OfflineDateFallbackService::cleanText($colonPos !== false ? trim(substr($rawName, 0, $colonPos)) : trim($rawName));
                    }
                    if ($authorName === '') {
                        $authorName = $docHandle !== '' ? $docHandle : 'Instagram User';
                    }
                    $scrName = OfflineDateFallbackService::cleanText(trim((string) ($item['author_scr_name'] ?? $item['author']['scr_name'] ?? ''))) ?: ($docHandle ?: $authorName);
                    $cleanContent = OfflineDateFallbackService::cleanText((string) ($item['content'] ?? $item['caption'] ?? ''));
                    $likes      = (int) ($item['num_likes'] ?? $item['likes'] ?? 0);
                    $comments   = (int) ($item['num_comments'] ?? $item['comments'] ?? 0);
                    $posts[] = [
                        'id'              => $item['id'] ?? '',
                        'sub_id'          => $item['sub_id'] ?? $item['docid'] ?? $item['id'] ?? '',
                        'name'            => $authorName,
                        'author_name'     => $authorName,
                        'author_scr_name' => $scrName,
                        'content'         => $cleanContent,
                        'likes'           => $likes,
                        'num_likes'       => $likes,
                        'comments'        => $comments,
                        'num_comments'    => $comments,
                        'engagement'      => $likes + $comments,
                        'mention_type'    => $item['mention_type'] ?? 'post',
                        'sentiment_str'   => $item['sentiment_str'] ?? 'Neutral',
                        'sentiment_prec'  => $item['sentiment_prec'] ?? 0,
                        'date_created'    => $item['date_created'] ?? '',
                        'url'             => $item['url'] ?? '',
                        'avatar_url'      => $item['avatar_url'] ?? $item['author']['image'] ?? '',
                        'image'           => $item['image'] ?? '',
                        'tcode'           => $item['tcode'] ?? 'ig-post',
                        'author'          => [
                            'name'     => $authorName,
                            'scr_name' => $item['author_scr_name'] ?? $item['author']['scr_name'] ?? $authorName,
                            'image'    => $item['avatar_url'] ?? $item['author']['image'] ?? '',
                        ],
                    ];
                }
            }
        }

        // 2. Coba extract dari snapshot 'all' 'news_mentions_0_1200' jika masih kosong
        if (empty($posts)) {
            $mentionsSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                         ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate);
            if (!empty($mentionsSnap) && is_array($mentionsSnap)) {
                $rawMentions = $mentionsSnap['data'] ?? $mentionsSnap;
                foreach ($rawMentions as $item) {
                    if (!is_array($item)) continue;
                    $mType = strtolower($item['media_type'] ?? $item['media'] ?? $item['tcode'] ?? '');
                    if (str_contains($mType, 'ig') || str_contains($mType, 'instagram')) {
                        $d = substr($item['date_created'] ?? $item['date'] ?? '', 0, 10);
                        if ($startDate && $d !== '' && $d < $startDate) continue;
                        if ($endDate && $d !== '' && $d > $endDate) continue;
                        $docid = (string) ($item['docid'] ?? '');
                        $igUserFromDoc = '';
                        $igCodeFromDoc = '';
                        if (str_starts_with($docid, 'in-')) {
                            $rest = substr($docid, 3);
                            $pos = strrpos($rest, '_');
                            if ($pos !== false) {
                                $igUserFromDoc = ltrim(substr($rest, 0, $pos), '@');
                                $igCodeFromDoc = substr($rest, $pos + 1);
                            } else {
                                $igUserFromDoc = ltrim($rest, '@');
                            }
                        }
                        $author = OfflineDateFallbackService::cleanText((string) (
                               trim((string) ($item['author_name'] ?? ''))
                            ?: trim((string) ($item['author_scr_name'] ?? ''))
                            ?: trim((string) ($item['name'] ?? ''))
                            ?: $igUserFromDoc
                            ?: 'Instagram User'
                        ));
                        $scr = trim((string) ($item['author_scr_name'] ?? '')) ?: $igUserFromDoc ?: preg_replace('/[^a-zA-Z0-9._]/', '', strtolower($author));
                        $scr = trim((string) $scr, '@');
                        $content = OfflineDateFallbackService::cleanText(trim(strip_tags($item['content'] ?? $item['caption'] ?? $item['title'] ?? '')));
                        $likes = (int)($item['num_likes'] ?? $item['likes'] ?? 0);
                        $comments = (int)($item['num_comments'] ?? $item['comments'] ?? 0);
                        $rawUrl = trim((string) ($item['url'] ?? $item['link'] ?? ''));
                        $isMediaCdn = (bool) preg_match('#(scontent[-.]|cdninstagram\.com/|fbcdn\.net/|\.(jpe?g|png|webp|mp4)(\?|$))#i', $rawUrl);
                        $imgField = trim((string) ($item['image'] ?? ($isMediaCdn ? $rawUrl : '')));
                        if ($rawUrl === '' || !str_starts_with($rawUrl, 'http') || $isMediaCdn) {
                            if ($igCodeFromDoc !== '' && !ctype_digit($igCodeFromDoc) && strlen($igCodeFromDoc) >= 5) {
                                $rawUrl = "https://www.instagram.com/p/{$igCodeFromDoc}/";
                            } elseif ($scr !== '' && !str_contains($scr, ' ')) {
                                $rawUrl = "https://www.instagram.com/{$scr}/";
                            } elseif ($igUserFromDoc !== '') {
                                $rawUrl = "https://www.instagram.com/{$igUserFromDoc}/";
                            } else {
                                $rawUrl = 'https://www.instagram.com/instagram/';
                            }
                        }
                        $posts[] = [
                            'id' => 'ig-' . ($item['id'] ?? md5($content)),
                            'sub_id' => 'ig-' . ($item['id'] ?? md5($content)),
                            'name' => $author,
                            'author_name' => $author,
                            'author_scr_name' => $scr,
                            'content' => $content,
                            'likes' => $likes,
                            'num_likes' => $likes,
                            'comments' => $comments,
                            'num_comments' => $comments,
                            'engagement' => $likes + $comments,
                            'mention_type' => $item['mention_type'] ?? 'post',
                            'sentiment_str' => $item['sentiment_str'] ?? 'Neutral',
                            'sentiment_prec' => 0,
                            'emotion' => 'trust',
                            'date_created' => substr($item['date_created'] ?? $item['date'] ?? '', 0, 19),
                            'url' => $rawUrl,
                            'avatar_url' => 'https://ui-avatars.com/api/?name=' . urlencode($author) . '&background=E1306C&color=fff',
                            'image' => $imgField,
                            'tcode' => 'ig-post',
                            'author' => [
                                'name' => $author,
                                'scr_name' => $scr,
                                'image' => 'https://ui-avatars.com/api/?name=' . urlencode($author) . '&background=E1306C&color=fff',
                            ],
                        ];
                    }
                }
            }
        }

        // Sorting sesuai $sub
        if ($sub === 'postbycomment' || $sub === 'comment' || $sub === 'igcomment') {
            usort($posts, fn($a, $b) => ($b['comments'] ?? 0) - ($a['comments'] ?? 0));
        } else {
            usort($posts, fn($a, $b) => ($b['likes'] ?? 0) - ($a['likes'] ?? 0));
        }

        return array_slice($posts, 0, $limit);
    }

    /**
     * API endpoint untuk Most Engagement / Most Viewed Posts data.
     */
    public function mostViewedPostsData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');
            $sub       = $request->query('sub', 'postbylike');
            $rows      = (int) $request->query('rows', 1000);

            // Normalisasi sub param
            if ($sub === 'iglike' || $sub === 'like') {
                $sub = 'postbylike';
            } elseif ($sub === 'igcomment' || $sub === 'comment') {
                $sub = 'postbycomment';
            }

            if (!in_array($sub, ['postbylike', 'postbycomment'])) {
                $sub = 'postbylike';
            }

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $posts = [];
            try {
                $result = $this->client->igTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $sub);
                $items  = is_array($result) ? $result : ($result['data'] ?? []);

                foreach ($items as $item) {
                    if (!is_array($item)) continue;

                    $rawName    = $item['name'] ?? '';
                    $authorId   = $item['author_id'] ?? $item['author_scr_name'] ?? '';
                    $authorName = OfflineDateFallbackService::cleanText((string) ($item['author_scr_name'] ?? $item['author_id'] ?? ''));

                    if (!$authorName && $rawName) {
                        $colonPos   = strpos($rawName, ':');
                        $authorName = $colonPos !== false ? OfflineDateFallbackService::cleanText(trim(substr($rawName, 0, $colonPos))) : '';
                    }

                    if (!$authorName) $authorName = 'Instagram User';

                    $mentionType = strtolower(trim($item['mention_type'] ?? ''));
                    if ($mentionType !== 'video') {
                        $postUrl = $item['url'] ?? $item['link'] ?? '';
                        $tcode   = strtolower($item['tcode'] ?? '');
                        $itemId  = strtolower($item['id'] ?? '');

                        $isVideo = (
                            str_contains($postUrl, '/reel/') ||
                            str_contains($postUrl, '/tv/')   ||
                            str_contains($tcode,   'video')  ||
                            str_contains($tcode,   'reel')   ||
                            str_contains($itemId,  'reel')
                        );

                        $mentionType = $isVideo ? 'video' : 'image';
                    }

                    $profilePic = $item['profile_url'] ?? $item['avatar_url'] ?? '';
                    if (!$profilePic && $authorName && $authorName !== 'Instagram User') {
                        $initials   = urlencode($this->getInitials($authorName));
                        $profilePic = "https://ui-avatars.com/api/?name={$initials}&background=E1306C&color=fff&size=80&bold=true&format=png";
                    }

                    $likes    = (int) ($item['num_likes']    ?? $item['likes']    ?? 0);
                    $comments = (int) ($item['num_comments'] ?? $item['comments'] ?? 0);
                    $postUrl  = trim((string) ($item['url'] ?? $item['link'] ?? ''));
                    $isMedia  = (bool) preg_match('#(scontent[-.]|cdninstagram\.com/|fbcdn\.net/)#i', $postUrl);
                    $imgVal   = trim((string) ($item['image'] ?? ($isMedia ? $postUrl : '')));
                    if ($postUrl === '' || !str_starts_with($postUrl, 'http') || $isMedia) {
                        $handleSlug = preg_replace('/[^a-zA-Z0-9._]/', '', ltrim((string) ($item['author_scr_name'] ?? $authorId ?? ''), '@'));
                        $postUrl = $handleSlug !== '' ? "https://www.instagram.com/{$handleSlug}/" : 'https://www.instagram.com/';
                    }
                    $content  = OfflineDateFallbackService::cleanText((string) ($item['content'] ?? $item['caption'] ?? ''));

                    if (!$content && $rawName) {
                        $colonPos = strpos($rawName, ':');
                        $content  = OfflineDateFallbackService::cleanText($colonPos !== false ? trim(substr($rawName, $colonPos + 1)) : $rawName);
                    }

                    $posts[] = [
                        'id'             => $item['id']             ?? '',
                        'sub_id'         => $item['sub_id']         ?? $item['docid'] ?? $item['id'] ?? '',
                        'author_id'      => $authorId,
                        'author_scr_name'=> $item['author_scr_name'] ?? $authorId ?? '',
                        'name'           => $authorName,
                        'content'        => $content,
                        'mention_type'   => $mentionType,
                        'num_likes'      => $likes,
                        'likes'          => $likes,
                        'num_comments'   => $comments,
                        'comments'       => $comments,
                        'engagement'     => $likes + $comments,
                        'sentiment_str'  => $item['sentiment_str']  ?? 'Neutral',
                        'sentiment_prec' => $item['sentiment_prec'] ?? 0,
                        'date_created'   => $item['date_created']   ?? '',
                        'url'            => $postUrl,
                        'avatar_url'     => $profilePic,
                        'image'          => $imgVal,
                        'tcode'          => $item['tcode']          ?? 'ig-post',
                        'author'         => [
                            'name'     => $authorName,
                            'scr_name' => $item['author_scr_name'] ?? $authorId ?? $authorName,
                            'image'    => $profilePic,
                        ],
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('IG mostViewedPostsData live API failed: ' . $e->getMessage());
            }

            if (empty($posts)) {
                $posts = $this->getFallbackInstagramPosts((int)$projectId, $startDate, $endDate, $rows, $sub);
            }

            if ($sub === 'postbylike') {
                usort($posts, fn($a, $b) => ($b['likes'] ?? 0) - ($a['likes'] ?? 0));
            } elseif ($sub === 'postbycomment') {
                usort($posts, fn($a, $b) => ($b['comments'] ?? 0) - ($a['comments'] ?? 0));
            }

            return response()->json(['success' => true, 'data' => $posts]);

        } catch (\Exception $e) {
            Log::error('IG mostViewedPostsData error', [
                'error'      => $e->getMessage(),
                'project_id' => $request->query('project_id'),
                'sub'        => $request->query('sub'),
            ]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function mostEngagementData(Request $request)
    {
        return $this->mostViewedPostsData($request);
    }

    // ─────────────────────────────────────────────────────
    // MOST VIEWED POSTS PAGE (legacy — kept for other routes)
    // ─────────────────────────────────────────────────────

    public function mostViewedPostsPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.instagram.most-viewed-posts', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.most-viewed-posts')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Most Viewed Posts Page Error', ['error' => $e->getMessage()]);

            return view('mk.instagram.most-viewed-posts')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────
    // TRENDING TOPICS (TOP HASHTAGS)
    // ─────────────────────────────────────────────────────

    public function trendingTopicsPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;

                if ($projectId) {
                    return redirect()->route('mk.instagram.trending-topics', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.instagram-trending-topics')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Trending Topics Page Error', ['error' => $e->getMessage()]);

            return view('mk.instagram.instagram-trending-topics')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    public function trendingTopicsData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId || !$startDate || !$endDate) {
                return response()->json(['success' => false, 'error' => 'Missing required parameters'], 400);
            }

            $rawItems = [];
            try {
                $result = $this->client->topHashtags($projectId, 'ig', $startDate, $endDate);
                if (isset($result['data']['hashtags']) && is_array($result['data']['hashtags'])) {
                    $rawItems = $result['data']['hashtags'];
                } elseif (isset($result['data']) && is_array($result['data']) && (!isset($result['status']) || $result['status'] !== 'error')) {
                    $rawItems = $result['data'];
                } elseif (is_array($result)) {
                    $firstVal = reset($result);
                    if (is_array($firstVal) && (isset($firstVal['name']) || isset($firstVal['hashtag']))) {
                        $rawItems = $result;
                    } elseif (isset($result['ig']) && is_array($result['ig'])) {
                        $rawItems = $result['ig'];
                    } elseif (isset($result['instagram']) && is_array($result['instagram'])) {
                        $rawItems = $result['instagram'];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('IG topHashtags live API failed: ' . $e->getMessage());
            }

            // Filter out envelope metadata/wrapper keys so non-hashtag arrays never block DB fallback
            $rawItems = array_values(array_filter(is_array($rawItems) ? $rawItems : [], function ($item) {
                return is_array($item) && (!empty($item['name']) || !empty($item['hashtag']) || !empty($item['tag']));
            }));

            // Fallback 1: Database Snapshot (ig|top_hashtags) -> Extract #hashtags from real DB IG posts -> all|top_hashtags
            if (empty($rawItems)) {
                $igSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'ig', 'top_hashtags', $startDate, $endDate);
                if (!empty($igSnap) && is_array($igSnap)) {
                    $candidate = $igSnap['data']['hashtags'] ?? $igSnap['hashtags'] ?? $igSnap;
                    if (is_array($candidate)) {
                        $rawItems = array_values(array_filter($candidate, function ($item) {
                            return is_array($item) && (!empty($item['name']) || !empty($item['hashtag']) || !empty($item['tag']));
                        }));
                    }
                }

                if (empty($rawItems)) {
                    $igPosts = $this->getFallbackInstagramPosts((int)$projectId, $startDate, $endDate, 100);
                    $tagCounts = [];
                    foreach ($igPosts as $post) {
                        $txt = (string) ($post['content'] ?? $post['caption'] ?? $post['text'] ?? $post['description'] ?? '');
                        if ($txt !== '' && preg_match_all('/#([\p{L}\p{N}_]{2,})/u', $txt, $matches)) {
                            foreach ($matches[1] as $tag) {
                                $key = mb_strtolower($tag, 'UTF-8');
                                if (!isset($tagCounts[$key])) {
                                    $tagCounts[$key] = ['name' => $tag, 'size' => 0];
                                }
                                $tagCounts[$key]['size']++;
                            }
                        }
                    }
                    if (!empty($tagCounts)) {
                        usort($tagCounts, fn($a, $b) => $b['size'] <=> $a['size']);
                        $rawItems = array_values($tagCounts);
                    }
                }

                $snap = empty($rawItems)
                    ? ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'top_hashtags', $startDate, $endDate)
                    : null;
                if (!empty($snap) && is_array($snap)) {
                    $rawItems = $snap['data']['hashtags'] ?? $snap['hashtags'] ?? $snap;
                }
            }

            $hashtags      = [];
            $totalMentions = 0;

            if (is_array($rawItems)) {
                foreach ($rawItems as $item) {
                    if (!is_array($item)) continue;

                    $name  = $item['name'] ?? $item['hashtag'] ?? $item['tag'] ?? '';
                    $size  = (int) ($item['size'] ?? $item['count'] ?? $item['total'] ?? 0);
                    $media = strtolower($item['media'] ?? $item['source'] ?? $item['platform'] ?? '');

                    if ($media && !in_array($media, ['ig', 'instagram', 'all', ''])) continue;

                    if ($name && $size > 0) {
                        $cleanName = ltrim($name, '#');
                        $hashtags[]     = ['name' => $cleanName, 'size' => $size, 'hashtag' => $cleanName];
                        $totalMentions += $size;
                    }
                }
            }

            usort($hashtags, fn($a, $b) => $b['size'] - $a['size']);

            return response()->json([
                'success' => true,
                'data'    => [
                    'hashtags'       => $hashtags,
                    'total_hashtags' => count($hashtags),
                    'total_mentions' => $totalMentions,
                    'top_hashtag'    => $hashtags[0] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('IG trendingTopicsData error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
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
                    return redirect()->route('mk.instagram.authors.demographics', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.authors-demographics')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Authors Demographics Page Error', ['error' => $e->getMessage()]);

            return view('mk.instagram.authors-demographics')->with([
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

            $result = $this->client->authorsAge($projectId, 'instagram', $startDate, $endDate);
            return response()->json($result);

        } catch (\Exception $e) {
            Log::error('IG authorsAge API error', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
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

            $result = $this->client->authorsGender($projectId, 'instagram', $startDate, $endDate);
            return response()->json($result);

        } catch (\Exception $e) {
            Log::error('IG authorsGender API error', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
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

            $result = $this->client->authorsType($projectId, 'instagram', $startDate, $endDate);
            return response()->json($result);

        } catch (\Exception $e) {
            Log::error('IG authorsType API error', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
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
                    return redirect()->route('mk.instagram.geographic', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.geographic')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Geographic Page Error', ['error' => $e->getMessage()]);

            return view('mk.instagram.geographic')->with([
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

            $result = $this->client->geoTwitterUser($projectId, 'ig', $startDate, $endDate);

            if (isset($result['data']) && is_array($result['data'])) {
                $result['data'] = array_values(array_filter($result['data'], function ($item) {
                    $media = strtolower($item['media'] ?? $item['source'] ?? $item['tcode'] ?? '');
                    if (!$media) return true;
                    return str_contains($media, 'ig') || str_contains($media, 'instagram');
                }));
            }

            return response()->json(['success' => true, 'data' => $result]);

        } catch (\Exception $e) {
            Log::error('IG geoUser API error', ['error' => $e->getMessage()]);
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

            $result = $this->client->geoTwitterUserSentiment($projectId, 'ig', $startDate, $endDate);

            if (isset($result['data']) && is_array($result['data'])) {
                $result['data'] = array_values(array_filter($result['data'], function ($item) {
                    $media = strtolower($item['media'] ?? $item['source'] ?? $item['tcode'] ?? '');
                    if (!$media) return true;
                    return str_contains($media, 'ig') || str_contains($media, 'instagram');
                }));
            }

            return response()->json(['success' => true, 'data' => $result]);

        } catch (\Exception $e) {
            Log::error('IG geoSentiment API error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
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

            $result    = $this->client->topAuthorLocation($projectId, 'ig', $startDate, $endDate);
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
            Log::error('IG topLocations API error', ['error' => $e->getMessage()]);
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
                    return redirect()->route('mk.instagram.trending-word-cloud', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.instagram-trending-word-cloud')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            return view('mk.instagram.instagram-trending-word-cloud')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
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
                    return redirect()->route('mk.instagram.ai-analysis', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.ai-analysis')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram AI Analysis Page Error', ['error' => $e->getMessage()]);

            return view('mk.instagram.ai-analysis')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────

    /**
     * Generate 1-2 letter initials from a name.
     */
    private function getInitials(string $name): string
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $name));
        if ($clean === '') $clean = trim($name);
        $parts = preg_split('/[\s_\-]+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) return 'IG';
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8');
        }
        return mb_strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8') . mb_substr(end($parts), 0, 1, 'UTF-8'), 'UTF-8');
    }
    public function emotionAnalysisPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;
                if ($projectId) {
                    return redirect()->route('mk.instagram.emotion-analysis', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.instagram.emotion-analysis')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram Emotion Analysis Page Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return view('mk.instagram.emotion-analysis')->with([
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

            // 1. Sentimen totals untuk project ini
            $positive = 0; $negative = 0; $neutral = 0;
            $sntSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'snt_totals_all', $startDate, $endDate);
            if (!empty($sntSnap['by_media']) && is_array($sntSnap['by_media'])) {
                foreach ($sntSnap['by_media'] as $sm) {
                    if (in_array(strtolower($sm['key'] ?? ''), ['ig', 'instagram'])) {
                        $positive = (int)($sm['pos'] ?? 0);
                        $negative = (int)($sm['neg'] ?? 0);
                        $neutral  = (int)($sm['neu'] ?? $sm['net'] ?? 0);
                        break;
                    }
                }
            }

            if ($positive === 0 && $negative === 0 && $neutral === 0) {
                $fbSnt = OfflineDateFallbackService::getSentimentTotals((int)$projectId, 'instagram', $startDate, $endDate);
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

            // 3. Postingan Instagram (60+ posts)
            $posts = $this->getFallbackInstagramPosts((int)$projectId, $startDate, $endDate, $rows, 'postbylike');

            // 4. Trend array (dinamis, bergelombang sesuai aktivitas harian)
            $sTime = strtotime($startDate);
            $eTime = strtotime($endDate);
            if ($eTime <= $sTime) $eTime = $sTime + 86400 * 7;
            $daysCount = max(1, (int)(($eTime - $sTime) / 86400) + 1);

            $dailyVolumeMap = [];
            $trendSnap = ProjectApiSnapshot::findSnapshotForQuery((int)$projectId, 'all', 'trend_mentions', $startDate, $endDate);
            if (!empty($trendSnap['data']) && is_array($trendSnap['data'])) {
                foreach ($trendSnap['data'] as $pData) {
                    if (in_array(strtolower($pData['key'] ?? ''), ['ig', 'instagram'])) {
                        foreach ($pData['data'] ?? [] as $pt) {
                            $dStr = $pt['date'] ?? '';
                            if ($dStr && isset($pt['count'])) {
                                $dailyVolumeMap[$dStr] = (int)$pt['count'];
                            }
                        }
                        break;
                    }
                }
            }

            $dailyVolumeMap = [];
            $fbVol = OfflineDateFallbackService::getVolumeAndChart((int)$projectId, 'instagram', $startDate, $endDate);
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
            ];

            if ($totalPosts > 0) {
                ProjectApiSnapshot::storeSnapshot((int)$projectId, 'ig', 'emotion_analysis', $startDate, $endDate, $resultData);
            }

            return response()->json([
                'success' => true,
                'data'    => $resultData,
            ]);

        } catch (\Exception $e) {
            Log::error('Instagram emotionAnalysisData error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function aiAnalysisData(Request $request)
    {
        try {
            $projectId = $request->query('project_id');
            $startDate = $request->query('start_date');
            $endDate   = $request->query('end_date');

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID required'], 400);
            }

            // Fetch posts (by likes) + hashtags dari post content + sentiment + volume
            $postsRaw = []; $sentimentRaw = []; $volumeRaw = [];
            try {
                $postsRaw = $this->client->igTopStatus($projectId, $startDate, $endDate, 0, 23, 50, 'postbylike');
            } catch (\Throwable $e) {
                Log::warning('IG aiAnalysisData igTopStatus failed: ' . $e->getMessage());
            }
            try {
                $sentimentRaw = $this->client->getSentiment($projectId, 'instagram', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('IG aiAnalysisData getSentiment failed: ' . $e->getMessage());
            }
            try {
                $volumeRaw = $this->client->volumeTotal($projectId, 'instagram', $startDate, $endDate);
            } catch (\Throwable $e) {
                Log::warning('IG aiAnalysisData volumeTotal failed: ' . $e->getMessage());
            }

            // ── Parse sentiment ──
            $positive = 0; $negative = 0; $neutral = 0;
            if (isset($sentimentRaw['data']['pos'])) {
                $positive = (int) $sentimentRaw['data']['pos'];
                $negative = (int) ($sentimentRaw['data']['neg'] ?? 0);
                $neutral  = (int) ($sentimentRaw['data']['net'] ?? 0);
            } elseif (isset($sentimentRaw['pos'])) {
                $positive = (int) $sentimentRaw['pos'];
                $negative = (int) ($sentimentRaw['neg'] ?? 0);
                $neutral  = (int) ($sentimentRaw['net'] ?? 0);
            } elseif (isset($sentimentRaw['bymedia']['ig'])) {
                $d = $sentimentRaw['bymedia']['ig'];
                $positive = (int) ($d['pos'] ?? 0);
                $negative = (int) ($d['neg'] ?? 0);
                $neutral  = (int) ($d['net'] ?? 0);
            } elseif (isset($sentimentRaw['bymedia']['instagram'])) {
                $d = $sentimentRaw['bymedia']['instagram'];
                $positive = (int) ($d['pos'] ?? 0);
                $negative = (int) ($d['neg'] ?? 0);
                $neutral  = (int) ($d['net'] ?? 0);
            }
            if (($positive + $negative + $neutral) === 0) {
                $fbSnt = OfflineDateFallbackService::getSentimentTotals((int)$projectId, 'instagram', $startDate, $endDate);
                $positive = $fbSnt['positive'];
                $negative = $fbSnt['negative'];
                $neutral  = $fbSnt['neutral'];
            }

            // ── Parse volume ──
            $volume = 0;
            if (isset($volumeRaw['bymedia']['ig'])) {
                $volume = (int) $volumeRaw['bymedia']['ig'];
            } elseif (isset($volumeRaw['bymedia']['instagram'])) {
                $volume = (int) $volumeRaw['bymedia']['instagram'];
            } elseif (isset($volumeRaw['bymedia']['ig_post'])) {
                $volume = (int) $volumeRaw['bymedia']['ig_post'];
            } elseif (isset($volumeRaw['all']['total']) && !isset($volumeRaw['bymedia'])) {
                $volume = (int) $volumeRaw['all']['total'];
            }
            if ($volume === 0) {
                $igVol = OfflineDateFallbackService::getVolumeAndChart((int)$projectId, 'instagram', $startDate, $endDate);
                $volume = $igVol['total'];
            }

            // ── Parse posts & extract hashtags dari content ──
            $posts        = [];
            $hashtagCount = [];
            $items        = is_array($postsRaw) ? ($postsRaw['data'] ?? $postsRaw) : [];
            if (!is_array($items) || empty($items) || isset($items['status'])) {
                $items = $this->getFallbackInstagramPosts((int)$projectId, $startDate, $endDate, 50, 'postbylike');
            }

            foreach ($items as $item) {
                if (!is_array($item)) continue;

                // Author name
                $rawName    = $item['name'] ?? '';
                $authorName = $item['author_scr_name'] ?? $item['author_id'] ?? '';
                if (!$authorName && $rawName) {
                    $colonPos   = strpos($rawName, ':');
                    $authorName = $colonPos !== false ? trim(substr($rawName, 0, $colonPos)) : $rawName;
                }
                if (!$authorName) $authorName = 'Instagram User';

                // Content / caption
                $content = $item['content'] ?? $item['caption'] ?? '';
                if (!$content && $rawName) {
                    $colonPos = strpos($rawName, ':');
                    $content  = $colonPos !== false ? trim(substr($rawName, $colonPos + 1)) : $rawName;
                }

                // Extract hashtags from caption
                if ($content) {
                    preg_match_all('/#([a-zA-Z0-9_\x{00C0}-\x{024F}\x{0400}-\x{04FF}]+)/u', $content, $matches);
                    foreach ($matches[1] as $tag) {
                        $tag = strtolower(trim($tag));
                        if (strlen($tag) >= 2) {
                            $hashtagCount[$tag] = ($hashtagCount[$tag] ?? 0) + 1;
                        }
                    }
                }

                $likes    = (int) ($item['num_likes']    ?? $item['likes']    ?? 0);
                $comments = (int) ($item['num_comments'] ?? $item['comments'] ?? 0);

                $contentClean = OfflineDateFallbackService::cleanText(strip_tags((string) $content));
                $nameClean    = OfflineDateFallbackService::cleanText((string) $authorName);
                $posts[] = [
                    'name'          => $nameClean,
                    'content'       => mb_substr($contentClean, 0, 150, 'UTF-8'),
                    'likes'         => $likes,
                    'comments'      => $comments,
                    'sentiment_str' => $item['sentiment_str'] ?? 'Neutral',
                    'date_created'  => substr((string) ($item['date_created'] ?? ''), 0, 10),
                    'mention_type'  => $item['mention_type'] ?? 'image',
                ];
            }

            arsort($hashtagCount);
            $hashtags = [];
            foreach ($hashtagCount as $name => $size) {
                $hashtags[] = ['name' => $name, 'size' => $size];
            }

            // ── Build dataset string untuk AI ──
            $total = $positive + $negative + $neutral ?: 1;
            $lines = [];
            $lines[] = "=== DATA INSTAGRAM PROJECT {$projectId} ===";
            $lines[] = "Periode: {$startDate} s/d {$endDate}";
            $lines[] = "Total Volume: {$volume} posts";
            $lines[] = "Sentimen: Positif " . round($positive / $total * 100) . "% ({$positive}) | Negatif " . round($negative / $total * 100) . "% ({$negative}) | Netral " . round($neutral / $total * 100) . "% ({$neutral})";

            if (!empty($hashtags)) {
                $lines[] = "\n--- TOP HASHTAGS INSTAGRAM (" . count($hashtags) . ") ---";
                foreach (array_slice($hashtags, 0, 25) as $i => $h) {
                    $lines[] = ($i + 1) . ". #{$h['name']} ({$h['size']} mentions)";
                }
            }

            if (!empty($posts)) {
                $lines[] = "\n--- TOP POSTS BY LIKES (" . count($posts) . " posts) ---";
                foreach (array_slice($posts, 0, 30) as $i => $post) {
                    $type = $post['mention_type'] === 'video' ? 'Reel/Video' : 'Image/Carousel';
                    $lines[] = "[" . ($i + 1) . "] @{$post['name']} | {$post['date_created']} | {$post['sentiment_str']} | {$type}";
                    $lines[] = "   Likes: {$post['likes']} | Comments: {$post['comments']}";
                    if ($post['content']) $lines[] = "   \"{$post['content']}\"";
                }
            }

            $lines[] = "=== AKHIR DATASET ===";

            return response()->json([
                'success' => true,
                'data'    => [
                    'dataset' => implode("\n", $lines),
                    'summary' => [
                        'total_posts'    => count($posts),
                        'total_hashtags' => count($hashtags),
                        'sentiment'      => ['positive' => $positive, 'negative' => $negative, 'neutral' => $neutral],
                        'volume'         => $volume,
                    ],
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('IG aiAnalysisData error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ─────────────────────────────────────────────────────
    // AI PROXY (Gemini — sama persis dengan FB)
    // ─────────────────────────────────────────────────────

    public function aiAnalysisProxy(Request $request)
    {
        try {
            $apiKey = env('GEMINI_API_KEY');

            if (!$apiKey) {
                return response()->json(['error' => 'GEMINI_API_KEY belum diset di .env'], 500);
            }

            $messages  = $request->input('messages', []);
            $system    = $request->input('system', '');
            $maxTokens = (int) $request->input('max_tokens', 8192);

            if (empty($messages)) {
                return response()->json(['error' => 'Messages tidak boleh kosong'], 400);
            }

            $contents   = [];
            $firstAdded = false;

            foreach ($messages as $msg) {
                $role    = $msg['role'] === 'assistant' ? 'model' : 'user';
                $content = $msg['content'];

                if (!$firstAdded && $role === 'user' && !empty($system)) {
                    $content    = $system . "\n\n---\n\n" . $content;
                    $firstAdded = true;
                }

                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $content]],
                ];
            }

            $models = [
                'gemini-2.5-flash',
                'gemini-3.5-flash',
                'gemini-3.6-flash',
                'gemini-3.5-flash-lite',
                'gemini-flash-lite-latest',
                'gemini-flash-latest',
            ];

            $text      = '';
            $usedModel = '';

            foreach ($models as $model) {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

                try {
                    $response = \Illuminate\Support\Facades\Http::withHeaders([
                        'Content-Type' => 'application/json',
                    ])->timeout(60)->post($endpoint, [
                        'contents'         => $contents,
                        'generationConfig' => [
                            'maxOutputTokens' => 8192,
                            'temperature'     => 0.7,
                        ],
                    ]);

                    if ($response->status() === 429) {
                        Log::warning("Gemini {$model} quota exceeded");
                        continue;
                    }

                    if ($response->status() === 404) {
                        Log::warning("Gemini {$model} not found");
                        continue;
                    }

                    if ($response->failed()) {
                        Log::error('Gemini Error', ['model' => $model, 'status' => $response->status()]);
                        continue;
                    }

                    $data = $response->json();
                    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

                    if (!empty($text)) {
                        $usedModel = $model;
                        Log::info("✅ Gemini OK (Instagram)", ['model' => $model]);
                        break;
                    }

                } catch (\Exception $e) {
                    Log::warning("Gemini {$model} error: " . $e->getMessage());
                    continue;
                }
            }

            if (empty($text)) {
                return response()->json(['error' => 'Semua model Gemini tidak tersedia. Coba lagi.'], 429);
            }

            return response()->json([
                'content' => [['type' => 'text', 'text' => $text]],
                'model'   => $usedModel,
            ]);

        } catch (\Exception $e) {
            Log::error('IG AI Proxy Error', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

}
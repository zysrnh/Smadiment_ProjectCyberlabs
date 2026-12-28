<?php

namespace App\Http\Controllers\MK;

use App\Http\Controllers\Controller;
use App\Models\ProjectDailySentiment;
use App\Models\ProjectApiSnapshot;
use App\Services\ApiDataVaultService;
use App\Services\MediaKernelsClient;
use App\Services\MK\OfflineDateFallbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class NewsController extends Controller
{
    protected $mkClient;
    protected ApiDataVaultService $vault;

    public function __construct(MediaKernelsClient $mkClient, ApiDataVaultService $vault)
    {
        $this->mkClient = $mkClient;
        $this->vault    = $vault;
    }

    private function getAllProjects(): array
    {
        $user = Auth::user();
        $assignedProjectIds = $user ? $user->assignedProjectIds() : [16978];

        try {
            $rawProjects = $this->mkClient->listProjects(0, 100);
            $allProjects = array_values($rawProjects);
            Cache::put('vault_all_projects', $allProjects, now()->addDays(7));
        } catch (\Throwable $e) {
            Log::warning("getAllProjects: API listProjects failed, using cached projects", ['error' => $e->getMessage()]);
            $allProjects = Cache::get('vault_all_projects', []);
        }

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
    }

    // ════════════════════════════════════════════════════════════════
    // ✅ FIX UTAMA: Helper extract array dari MK API response
    // MK API kadang return: raw array [], {data:[]}, atau {success,data}
    // ════════════════════════════════════════════════════════════════
    private function extractArray($response): array
    {
        if (!$response) return [];

        // Plain indexed array (most MK endpoints return raw [])
        if (is_array($response) && (empty($response) || isset($response[0]))) {
            return $response;
        }

        // {data: [...]} format
        if (isset($response['data']) && is_array($response['data'])) {
            return $response['data'];
        }

        // {success: true, data: [...]} format
        if (isset($response['success']) && isset($response['data'])) {
            return is_array($response['data']) ? $response['data'] : [];
        }

        if (is_array($response)) return $response;

        return [];
    }

    public function recentTopicsPage(Request $request)
    {
        try {
            $level = $request->query('level', 'internasional');
            $size = (int) $request->query('size', 10);

            Log::info('=== RECENT TOPICS PAGE (HYBRID) ===', [
                'level' => $level,
                'size' => $size,
            ]);

            if (!in_array($level, ['internasional', 'nasional', 'regional_apac'])) {
                $level = 'internasional';
            }

            $response = $this->mkClient->recentTopicsHybrid($level, $size);

            $issues = $response['daftar_isu'] ?? [];
            $apiVersion = $response['api_version'] ?? 'unknown';
            $status = $response['status'] ?? 'unknown';

            Log::info('=== FINAL DATA ===', [
                'api_version' => $apiVersion,
                'status' => $status,
                'issues_count' => count($issues),
                'first_issue' => count($issues) > 0 ? $issues[0]['judul'] : 'no issues',
            ]);

            return view('mk.news.recent-topics', [
                'level' => $level,
                'size' => $size,
                'issues' => $issues,
                'apiVersion' => $apiVersion,
                'status' => $status,
            ]);

        } catch (\Exception $e) {
            Log::error('Page Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return view('mk.news.recent-topics', [
                'level' => $request->query('level', 'internasional'),
                'size' => 10,
                'issues' => [],
                'apiVersion' => 'error',
                'status' => 'error',
                'error' => 'Failed to load topics',
            ]);
        }
    }

    public function recentTopicsApi(Request $request)
    {
        try {
            $level = $request->query('level', 'internasional');
            $size = (int) $request->query('size', 10);

            if (!in_array($level, ['internasional', 'nasional', 'regional_apac'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid level parameter',
                ], 400);
            }

            $response = $this->mkClient->recentTopicsHybrid($level, $size);

            return response()->json([
                'success' => $response['status'] === 'success',
                'level' => $level,
                'api_version' => $response['api_version'] ?? 'unknown',
                'data' => $response['daftar_isu'] ?? [],
            ]);

        } catch (\Exception $e) {
            Log::error('API Error', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch topics',
                'data' => [],
            ], 500);
        }
    }

    public function newsWordCloudPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id', session('selected_project_id'));
            
            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;
            }

            if (!$projectId) {
                Log::warning('News Word Cloud: No project selected');
                return redirect()->route('mk.dashboard')
                    ->with('error', 'Please select a project first');
            }

            session(['selected_project_id' => $projectId]);

            $endDate = $request->query('end_date', now()->format('Y-m-d'));
            $startDate = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));

            return view('mk.news.word-cloud', [
                'projectId' => $projectId,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'projects' => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('News Word Cloud Page Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('mk.dashboard')
                ->with('error', 'Failed to load News Word Cloud page');
        }
    }

    /**
     * API: Get News Word Cloud Data (ENHANCED VERSION with Vault)
     */
    public function newsWordCloudData(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id');
            $startDate = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $sentiment = (string) $request->query('sentiment', '2');

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
            }

            $cacheKey = "mk:news_wordcloud:v3:" . md5("{$projectId}_{$startDate}_{$endDate}_{$sentiment}");

            $phrases = Cache::remember($cacheKey, 1800, function () use ($projectId, $startDate, $endDate, $sentiment) {
                $phrases = [];
                $stopwords = $this->getStopwords();

                // ── 1. Utamakan snapshot asli news_word_cloud_* dari DB / live vault ──
                $snap = $this->vault->remember($projectId, 'news', "news_word_cloud_{$sentiment}", $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $sentiment) {
                    $wc = $this->mkClient->wordCloud($projectId, $startDate, 0, $endDate, 23, $sentiment);
                    $p  = $wc['data']['phrases'] ?? $wc['phrases'] ?? [];
                    return !empty($p) ? $p : null;
                }, 1800);

                $snapPhrases = is_array($snap) ? ($snap['data']['phrases'] ?? $snap['phrases'] ?? $snap) : [];
                if (is_array($snapPhrases) && !empty($snapPhrases)) {
                    foreach ($snapPhrases as $w => $c) {
                        if (is_array($c)) {
                            $w = $c['name'] ?? $c['phrase'] ?? '';
                            $c = $c['count'] ?? $c['size'] ?? 0;
                        }
                        if (!is_numeric($c) || (int) $c <= 0) continue;
                        $wordStr = trim((string) $w);
                        if ($wordStr === '') continue;
                        $phrases[$wordStr] = ($phrases[$wordStr] ?? 0) + (int) $c;
                    }
                }

                // ── 2. Fallback ke mining artikel News (doc) jika snapshot kosong ──
                if (count($phrases) < 25) {
                    $articles = [];
                    $seenDocs = [];

                    $chunkRows = ProjectApiSnapshot::where('project_id', $projectId)
                        ->where('media', 'doc')
                        ->where('endpoint_key', 'like', 'articles_doc_all_%')
                        ->where('start_date', '<=', $endDate)
                        ->where('end_date', '>=', $startDate)
                        ->orderByRaw("CASE WHEN start_date = ? AND end_date = ? THEN 0 ELSE 1 END", [$startDate, $endDate])
                        ->orderBy('synced_at', 'desc')
                        ->limit(15)
                        ->get(['payload']);

                    foreach ($chunkRows as $sr) {
                        $decoded = json_decode((string) $sr->payload, true);
                        $rows = is_array($decoded) ? ($decoded['data'] ?? $decoded) : [];
                        if (!is_array($rows)) continue;

                        foreach ($rows as $art) {
                            if (!is_array($art)) continue;
                            $rawDt = substr((string) ($art['date_created'] ?? $art['date'] ?? ''), 0, 10);
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDt) && ($rawDt < $startDate || $rawDt > $endDate)) {
                                continue;
                            }
                            $dedup = (string) ($art['docid'] ?? $art['id'] ?? $art['url'] ?? '');
                            if ($dedup !== '' && isset($seenDocs[$dedup])) continue;
                            if ($dedup !== '') $seenDocs[$dedup] = true;

                            $articles[] = $art;
                            if (count($articles) >= 1500) break 2;
                        }
                    }

                    if (empty($articles)) {
                        try {
                            $liveArts = $this->mkClient->articles($projectId, 'doc', $startDate, $endDate, 0, 23, 0, 1000, true);
                            if (is_array($liveArts)) {
                                $articles = $liveArts['data'] ?? $liveArts;
                            }
                        } catch (\Exception $e) {
                            Log::warning('⚠️ Articles live fetch for News Word Cloud failed', ['error' => $e->getMessage()]);
                        }
                    }

                    foreach ($articles as $article) {
                        if (!is_array($article)) continue;
                        if ($sentiment !== '2') {
                            $articleSentiment = (string) ($article['class_sentiment'] ?? $article['sentiment_id'] ?? '0');
                            $sentimentStr = strtolower((string) ($article['sentiment'] ?? ''));
                            if (str_contains($sentimentStr, 'positif') || str_contains($sentimentStr, 'positive')) {
                                $articleSentiment = '0';
                            } elseif (str_contains($sentimentStr, 'negatif') || str_contains($sentimentStr, 'negative')) {
                                $articleSentiment = '-1';
                            } elseif (str_contains($sentimentStr, 'netral') || str_contains($sentimentStr, 'neutral')) {
                                $articleSentiment = '1';
                            }
                            if ($articleSentiment !== $sentiment) continue;
                        }

                        $title = strip_tags((string) ($article['title'] ?? ''));
                        foreach ($this->extractWords($title, $stopwords) as $word => $count) {
                            $phrases[$word] = ($phrases[$word] ?? 0) + ($count * 3);
                        }

                        $content = strip_tags((string) ($article['summary'] ?? $article['content'] ?? ''));
                        if (strlen($content) > 40) {
                            foreach ($this->extractWords(mb_substr($content, 0, 600, 'UTF-8'), $stopwords) as $word => $count) {
                                $phrases[$word] = ($phrases[$word] ?? 0) + $count;
                            }
                        }
                    }
                }

                // ── 3. Cleanup & filter stopwords/noise ──────────────────────
                $banned = array_merge($stopwords, [
                    'http', 'https', 'www', 'com', 'net', 'org', 'co', 'id',
                    'quot', 'amp', 'nbsp', 'ndash', 'mdash', 'rsquo', 'ldquo',
                    'rdquo', 'lsquo', 'hellip', 'raquo', 'laquo', 'html', 'php',
                    'paling', 'hell', 'deepest', 'root', 'issues', 'most', 'did', 'may',
                    'fyi', 'barangkali', 'khilaf', 'website', 'text',
                ]);

                $phrases = array_filter($phrases, function ($word) use ($banned) {
                    $lower = mb_strtolower($word, 'UTF-8');
                    return mb_strlen($word, 'UTF-8') >= 2
                        && mb_strlen($word, 'UTF-8') <= 35
                        && !in_array($lower, $banned, true)
                        && !is_numeric($word)
                        && !str_starts_with($word, '&')
                        && !str_starts_with($word, '@')
                        && !str_starts_with($word, '#')
                        && !preg_match('/^[^a-zA-Z\x{00C0}-\x{024F}\x{0370}-\x{03FF}]/u', $word);
                }, ARRAY_FILTER_USE_KEY);

                arsort($phrases);
                return array_slice($phrases, 0, 150, true);
            });

            $phrases = is_array($phrases) ? $phrases : [];
            $topicsList = [];
            foreach ($phrases as $name => $count) {
                $topicsList[] = ['name' => (string) $name, 'count' => (int) $count];
            }

            return response()->json([
                'success' => true,
                'data'    => ['data' => ['phrases' => $phrases]],
                'topics'  => $topicsList,
                'meta'    => ['total_words' => count($phrases), 'source' => 'news_articles'],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ News Word Cloud Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch word cloud data'], 500);
        }
    }

// ── Helper: extract & count words dari text ──────────────────────────
private function extractWords(string $text, array $stopwords): array
{
    // Bersihkan HTML entities & artefak encoding (mis. aEUR" / aEUR~ / aEURtm)
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/aEUR(?:TM|tm|oe|ld|rd|ls|rs|["\'~-])?/u', ' ', $text) ?? $text;
    $text = preg_replace('/(https?:\/\/[^\s]+)/', ' ', $text);
    $text = preg_replace('/[^\p{L}\s\-]/u', ' ', $text);
    $text = preg_replace('/\s+/', ' ', trim($text));

    $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $freq  = [];

    foreach ($words as $word) {
        $word  = trim($word, '-');
        $lower = mb_strtolower($word, 'UTF-8');

        if (mb_strlen($word, 'UTF-8') < 3)    continue;
        if (mb_strlen($word, 'UTF-8') > 30)   continue;
        if (is_numeric($word))                 continue;
        if (in_array($lower, $stopwords))      continue;
        if (str_starts_with($word, '&'))       continue;

        // Title case supaya konsisten
        $word = mb_convert_case($word, MB_CASE_TITLE, 'UTF-8');
        $freq[$word] = ($freq[$word] ?? 0) + 1;
    }

    return $freq;
}

// ── Helper: daftar stopwords ID + EN ────────────────────────────────
private function getStopwords(): array
{
    return [
        // Indonesia
        'yang','dan','di','dari','untuk','pada','dengan','ini','itu',
        'adalah','akan','ada','juga','atau','dalam','ke','tidak','sudah',
        'dapat','telah','oleh','sebagai','saat','lebih','bisa','tersebut',
        'bagi','antara','saja','melalui','hingga','nya','kami','kita',
        'anda','mereka','dia','saya','kamu','apa','siapa','dimana','kapan',
        'mengapa','bagaimana','hari','tahun','bulan','waktu','sangat',
        'sebuah','setelah','sebelum','ketika','karena','namun','tetapi',
        'jika','maka','bahwa','agar','supaya','pun','lagi','masih','hanya',
        'atas','bawah','depan','belakang','sini','sana','situ','begitu',
        'seperti','semua','setiap','beberapa','para','sedang',
        'pernah','belum','bukan','jangan','nih','deh','dong',
        'sih','loh','kan','ya','yah','wah','oh','ah','eh','jadi','bikin','buat',
        'secara','terkait','merupakan','terhadap','sejumlah','melakukan',
        'tetap','memastikan','kata','ujar','sebut','menurut','serta','kepada','aeur',
        // English
        'the','a','an','and','or','but','in','on','at','to','for',
        'of','with','by','from','as','is','was','are','were','be',
        'been','being','have','has','had','do','does','did','will',
        'would','could','should','may','might','must','can','this',
        'that','these','those','i','you','he','she','it','we','they',
        'my','your','his','her','its','our','their','what','which',
        'who','when','where','why','how','all','each','every','both',
        'few','more','most','other','some','such','than','then','too',
        'very','just','about','into','after','before','between','through',
        // HTML entities yang lolos
        'quot','amp','nbsp','ndash','mdash','rsquo','ldquo','rdquo',
        'lsquo','hellip','raquo','laquo','apos',
    ];
}
    private function extractPhrasesFromMentions($mentions, $sentiment): array
    {
        $wordFreq = [];
        $stopwords = [
            'yang', 'dan', 'di', 'dari', 'untuk', 'pada', 'dengan', 'ini', 'itu',
            'adalah', 'akan', 'ada', 'juga', 'atau', 'dalam', 'ke', 'tidak',
            'sudah', 'dapat', 'telah', 'oleh', 'sebagai', 'saat', 'lebih', 'bisa',
            'tersebut', 'bagi', 'antara', 'saja', 'melalui', 'hingga', 'nya', 'kami',
            'kita', 'anda', 'mereka', 'dia', 'saya', 'kamu', 'apa', 'siapa', 'dimana',
            'kapan', 'mengapa', 'bagaimana', 'hari', 'tahun', 'bulan', 'waktu',
            'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for',
            'of', 'with', 'by', 'from', 'as', 'is', 'was', 'are', 'were', 'be',
            'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will',
            'would', 'could', 'should', 'may', 'might', 'must', 'can', 'this',
            'that', 'these', 'those', 'i', 'you', 'he', 'she', 'it', 'we', 'they',
        ];

        foreach ($mentions as $mention) {
            if ($sentiment !== '2') {
                $mentionSentiment = $mention['sentiment'] ?? '1';
                if ($mentionSentiment !== $sentiment) continue;
            }

            $content = $mention['content'] ?? '';
            $content = preg_replace('/(https?:\/\/[^\s]+)/', '', $content);
            $content = preg_replace('/@\w+/', '', $content);
            $content = preg_replace('/#(\w+)/', '$1', $content);
            $content = preg_replace('/[^\p{L}\s]/u', ' ', $content);

            $words = preg_split('/\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($words as $word) {
                $word = trim($word);
                $wordLower = mb_strtolower($word, 'UTF-8');
                $word = mb_convert_case($word, MB_CASE_TITLE, 'UTF-8');
                if (mb_strlen($word, 'UTF-8') >= 3 && mb_strlen($word, 'UTF-8') <= 25 && !in_array($wordLower, $stopwords) && !is_numeric($word)) {
                    $wordFreq[$word] = ($wordFreq[$word] ?? 0) + 1;
                }
            }
        }

        arsort($wordFreq);
        return array_slice($wordFreq, 0, 80, true);
    }

public function topPublisherPage(Request $request)
{
    try {
        $projects  = $this->getAllProjects();           // ← tambah ini
        $projectId = $request->query('project_id', session('selected_project_id'));

        if (!$projectId && count($projects) > 0) {     // ← auto-select first project
            $projectId = $projects[0]['id'] ?? null;
        }

        if (!$projectId) {
            return redirect()->route('mk.dashboard')->with('error', 'Please select a project first');
        }

        session(['selected_project_id' => $projectId]);

        return view('mk.news.top-publisher', [
            'projectId' => $projectId,
            'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
            'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
            'projects'  => $projects,   // ← ini yang kurang, penyebab error
        ]);
    } catch (\Exception $e) {
        Log::error('Top Publisher Page Error', ['error' => $e->getMessage()]);
        return redirect()->route('mk.dashboard')->with('error', 'Failed to load Top Publisher page');
    }
}
public function topPublisherData(Request $request)
{
    try {
        $projectId = (int) $request->query('project_id', 16978);
        $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
        $endDate   = $request->query('end_date', now()->format('Y-m-d'));
        $newsType  = $request->query('news_type', 'article');

        if (!$projectId) {
            return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
        }

        $endpointKey = "top_publisher_{$newsType}";

        $result = $this->vault->remember($projectId, 'news', $endpointKey, $startDate, $endDate, function () use ($projectId, $startDate, $endDate, $newsType) {
            // ══════════════════════════════════════════════════════════
            // 1. Fetch article COUNT per publisher (topPublisher API)
            // ══════════════════════════════════════════════════════════
            $publishersData = [];
            try {
                $publishersData = $this->mkClient->topPublisher(
                    $projectId, $startDate, $endDate, 0, 23, 1000, $newsType
                );
            } catch (\Throwable $e) {
                $publishersData = [];
            }

            // Bangun lookup keyed by normalized domain
            $publishers = [];
            $rank = 1;
            if (is_array($publishersData)) {
                foreach ($publishersData as $domain => $count) {
                    $key = preg_replace('/^www\./', '', strtolower(trim($domain)));
                    $publishers[$key] = [
                        'rank'     => $rank++,
                        'domain'   => $domain,
                        'count'    => (int) $count,
                        'mentions' => null,
                    ];
                }
            }

            // Track whether live topPublisher succeeded so fallback never overwrites real DB publisher snapshot
            $hasOfficialPublishers = !empty($publishers);

            // ══════════════════════════════════════════════════════════
            // 2. Fetch distinct MENTION counts per publisher (news_type=mention)
            // ══════════════════════════════════════════════════════════
            if ($hasOfficialPublishers && $newsType === 'article') {
                try {
                    $mentionPublishers = $this->mkClient->topPublisher(
                        $projectId, $startDate, $endDate, 0, 23, 1000, 'mention'
                    );
                    if (is_array($mentionPublishers) && !empty($mentionPublishers)) {
                        foreach ($mentionPublishers as $mDomain => $mCount) {
                            $mKey = preg_replace('/^www\./', '', strtolower(trim((string) $mDomain)));
                            if ($mKey && isset($publishers[$mKey])) {
                                $publishers[$mKey]['mentions'] = (int) $mCount;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('⚠️ topPublisherData: mention counts fetch failed: ' . $e->getMessage());
                }
            }

            if (!$hasOfficialPublishers) {
                // Return null so vault does NOT overwrite stored news|top_publisher_article with empty/partial fallback
                return null;
            }

            $publishers    = array_values($publishers);
            $totalArticles = array_sum(array_column($publishers, 'count'));
            $totalMentions = array_sum(array_map(fn ($p) => (int) ($p['mentions'] ?? 0), $publishers));

            return [
                'data'           => $publishers,
                'total_articles' => $totalArticles,
                'total_mentions' => $totalMentions,
            ];
        });

        // ══════════════════════════════════════════════════════════
        // 3. Last-resort fallback from articles snapshot ONLY when no top_publisher snapshot exists
        // ══════════════════════════════════════════════════════════
        if (empty($result['data'])) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'doc', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) > 0 || !empty($volCheck['chart'])) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate);

                $articlesList = is_array($snap) ? ($snap['data'] ?? $snap) : [];
                $menMap = [];
                foreach ($articlesList as $article) {
                    if (!is_array($article)) continue;
                    $type = strtolower($article['type'] ?? $article['media_type'] ?? 'doc');
                    if (!in_array($type, ['doc', 'news', 'article', 'online_news', 'portal', ''])) continue;

                    $rawDt = (string) ($article['date_created'] ?? $article['created_at'] ?? '');
                    $dOnly = substr($rawDt, 0, 10);
                    if ($startDate && $endDate && $dOnly && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                        continue;
                    }

                    $pub = trim(
                        $article['publisher_name'] ??
                        $article['publisher']      ??
                        $article['hostname']       ??
                        $article['source_name']    ??
                        $article['domain']         ?? ''
                    );

                    if (!$pub && !empty($article['url'])) {
                        $parsed = parse_url($article['url']);
                        $pub = $parsed['host'] ?? '';
                    }

                    $pub = preg_replace('/^www\./', '', strtolower(trim($pub)));
                    if (!$pub || $pub === 'news media' || $pub === 'media publikasi' || $pub === 'unknown') continue;

                    $menMap[$pub] = ($menMap[$pub] ?? 0) + 1;
                }

                arsort($menMap);

                $publishers = [];
                $r = 1;
                foreach ($menMap as $domain => $count) {
                    $publishers[] = [
                        'rank'     => $r++,
                        'domain'   => $domain,
                        'count'    => (int) $count,
                        'mentions' => null,
                    ];
                }

                if (!empty($publishers)) {
                    $result = [
                        'data'           => $publishers,
                        'total_articles' => array_sum(array_column($publishers, 'count')),
                        'total_mentions' => 0,
                    ];
                }
            }
        }

        $publishers    = $result['data'] ?? [];
        $totalArticles = $result['total_articles'] ?? 0;
        $totalMentions = $result['total_mentions'] ?? 0;

        // Sanitize legacy snapshots where mentions merely duplicated article count or came from truncated lists
        if (!empty($publishers)) {
            $identicalTop = true;
            $sampleSlice  = array_slice($publishers, 0, 10);
            foreach ($sampleSlice as $sp) {
                $cnt = (int) ($sp['count'] ?? 0);
                $men = $sp['mentions'] ?? null;
                if ($men === null || ((int) $men !== $cnt && (int) $men >= $cnt)) {
                    $identicalTop = false;
                    break;
                }
            }
            if ($identicalTop) {
                $mentionSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'top_publisher_mention', $startDate, $endDate);
                $mentionLookup = [];
                if (is_array($mentionSnap)) {
                    $mRows = $mentionSnap['data'] ?? $mentionSnap;
                    foreach ($mRows as $k => $v) {
                        if (is_array($v) && isset($v['domain'])) {
                            $mk = preg_replace('/^www\./', '', strtolower(trim((string) $v['domain'])));
                            $mentionLookup[$mk] = (int) ($v['mentions'] ?? $v['count'] ?? 0);
                        } elseif (is_string($k) && is_numeric($v)) {
                            $mk = preg_replace('/^www\./', '', strtolower(trim($k)));
                            $mentionLookup[$mk] = (int) $v;
                        }
                    }
                }
                foreach ($publishers as &$pub) {
                    $pk = preg_replace('/^www\./', '', strtolower(trim((string) ($pub['domain'] ?? ''))));
                    $pub['mentions'] = $mentionLookup[$pk] ?? null;
                }
                unset($pub);
                $totalMentions = array_sum(array_map(fn ($p) => (int) ($p['mentions'] ?? 0), $publishers));
            }
        }

        return response()->json([
            'success' => true,
            'data'    => $publishers,
            'meta'    => [
                'total_publishers' => count($publishers),
                'total_articles'   => $totalArticles,
                'total_mentions'   => $totalMentions,
            ],
        ]);

    } catch (\Exception $e) {
        Log::error('❌ topPublisherData Error', ['error' => $e->getMessage()]);
        return response()->json(['success' => false, 'error' => 'Failed to fetch top publisher data'], 500);
    }
}
    public function articlesPage(Request $request)
    {
        try {
            $projectId = $request->query('project_id', session('selected_project_id'));
            if (!$projectId) {
                return redirect()->route('mk.dashboard')->with('error', 'Please select a project first');
            }
            session(['selected_project_id' => $projectId]);
            return view('mk.news.articles', [
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
            ]);
        } catch (\Exception $e) {
            return redirect()->route('mk.dashboard')->with('error', 'Failed to load Articles page');
        }
    }
public function articlesData(Request $request)
{
    try {
        $projectId = (int) $request->query('project_id', 16978);
        $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
        $endDate   = $request->query('end_date', now()->format('Y-m-d'));
        $media     = $request->query('media', 'doc');
        $sentiment = $request->query('sentiment', 'all');
        $maxRows   = (int) $request->query('rows', 2000);
        $start     = (int) $request->query('start', 0);

        if (!$projectId) {
            return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
        }

        $endpointKey = "articles_{$media}_{$sentiment}_{$start}";

        $articles = $this->vault->remember($projectId, $media, $endpointKey, $startDate, $endDate, function () use (
            $projectId, $media, $startDate, $endDate, $sentiment, $start, $maxRows
        ) {
            $allArticles = [];

            // ── 1. Live API Call ──────────────────────────────────────────
            try {
                $batch = $this->mkClient->articles(
                    $projectId,
                    $media,
                    $startDate,
                    $endDate,
                    0,    // sentiment_id
                    23,   // end_hour
                    $start,
                    min($maxRows, 2000),
                    false // no quotes
                );
                $allArticles = $this->extractArray($batch);
                Log::info("✅ Articles fetched from live API", ['total' => count($allArticles)]);
            } catch (\Throwable $e) {
                $allArticles = [];
            }

            // ── 2. Fallback to comprehensive database snapshots ───────────
            if (empty($allArticles)) {
                $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, ($media === 'all' ? 'all' : 'doc'), $startDate, $endDate);
                if (($volCheck['total'] ?? 0) > 0) {
                    $docSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);
                    if ($docSnap) {
                        $snapData = is_array($docSnap) ? ($docSnap['data'] ?? $docSnap) : [];
                        if (is_array($snapData) && !empty($snapData)) {
                            $allArticles = $snapData;
                        }
                    }
                }
            }

            // ── 2b. Merge doc/news items from news_mentions snapshots when corpus has < 3 unique dates ──
            $uniqueArtDates = [];
            foreach ($allArticles as $it) {
                $dt = substr((string) ($it['date_created'] ?? $it['published_at'] ?? $it['created_at'] ?? ''), 0, 10);
                if ($dt !== '') $uniqueArtDates[$dt] = true;
            }

            if (empty($allArticles) || count($uniqueArtDates) < 3) {
                $largeSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                          ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate);

                if ($largeSnap) {
                    $snapData = is_array($largeSnap) ? ($largeSnap['data'] ?? $largeSnap) : [];
                    if (is_array($snapData) && !empty($snapData)) {
                        $mentionDocs = array_values(array_filter($snapData, function ($it) {
                            $mt = strtolower((string) ($it['media_type'] ?? $it['type'] ?? ''));
                            return in_array($mt, ['doc', 'news', 'online_news', 'article', 'portal']) || str_contains($mt, 'doc');
                        }));
                        if (empty($allArticles)) {
                            $allArticles = $mentionDocs;
                        } else {
                            $seenKeys = [];
                            foreach ($allArticles as $ex) {
                                $k = (string) ($ex['docid'] ?? $ex['id'] ?? strtolower(trim((string) ($ex['title'] ?? ''))));
                                if ($k !== '') $seenKeys[$k] = true;
                            }
                            foreach ($mentionDocs as $md) {
                                $k = (string) ($md['docid'] ?? $md['id'] ?? strtolower(trim((string) ($md['title'] ?? ''))));
                                if ($k === '' || !isset($seenKeys[$k])) {
                                    if ($k !== '') $seenKeys[$k] = true;
                                    $allArticles[] = $md;
                                }
                            }
                        }
                    }
                }
            }

            $totalQuotesBeforeFilter = 0;
            $totalQuotesAfterFilter  = 0;
            $articlesWithValidQuotes = 0;
            $quotesFilteredOut       = 0;

            $articles = array_map(function ($article) use (
                &$totalQuotesBeforeFilter, &$totalQuotesAfterFilter,
                &$articlesWithValidQuotes, &$quotesFilteredOut,
                $startDate, $endDate
            ) {
                $rawTitle = OfflineDateFallbackService::cleanText((string) ($article['title'] ?? $article['name'] ?? $article['content'] ?? 'Untitled'));
                $cleanTitle = strip_tags($rawTitle);
                if (strlen($cleanTitle) > 160) {
                    $cleanTitle = mb_substr($cleanTitle, 0, 160) . '...';
                }

                $rawPublisher = OfflineDateFallbackService::cleanText((string) ($article['publisher']
                             ?? $article['publisher_name']
                             ?? $article['source_name']
                             ?? $article['hostname']
                             ?? $article['author_name']
                             ?? $article['name']
                             ?? 'Online News'));

                $url = $article['url'] ?? $article['link'] ?? $article['original_url'] ?? '';
                if (empty($url) || in_array(rtrim(strtolower($url), '/'), ['#', 'about:blank'])) {
                    if (!empty($cleanTitle) && $cleanTitle !== 'Untitled') {
                        $pubPart = ($rawPublisher && !in_array($rawPublisher, ['Online News', 'Unknown'])) ? ' ' . $rawPublisher : '';
                        $url = 'https://www.google.com/search?q=' . urlencode($cleanTitle . $pubPart);
                    } elseif (!empty($rawPublisher) && !in_array(strtolower($rawPublisher), ['online news', 'unknown'])) {
                        $cleanPub = preg_replace('#^https?://#i', '', $rawPublisher);
                        $url = 'https://' . ltrim($cleanPub, '/');
                    } else {
                        $url = 'https://news.google.com';
                    }
                }

                // Sentimen normalization
                $rawSent = strtolower((string) ($article['sentiment'] ?? $article['class_sentiment'] ?? $article['class_sentiment_code'] ?? '0'));
                $sentLabel = 'Neutral';
                $sentClass = 'neutral';
                $sentCode  = '0';

                if ($rawSent === 'pos' || $rawSent === '1' || str_contains($rawSent, 'pos')) {
                    $sentLabel = 'Positive';
                    $sentClass = 'positive';
                    $sentCode  = '1';
                } elseif ($rawSent === 'neg' || $rawSent === '-1' || $rawSent === '2' || str_contains($rawSent, 'neg')) {
                    $sentLabel = 'Negative';
                    $sentClass = 'negative';
                    $sentCode  = '-1';
                }

                $rawDt = (string) ($article['date_created'] ?? $article['created_at'] ?? '');
                $assignedDt = $rawDt;

                $article['title']           = $cleanTitle;
                $article['name']            = $rawPublisher;
                $article['publisher']       = $rawPublisher;
                $article['url']             = $url;
                $article['date_created']    = $assignedDt;
                $article['created_at']      = $assignedDt;
                $article['content']         = OfflineDateFallbackService::cleanText(strip_tags((string) ($article['content'] ?? $rawTitle)));
                $article['sentiment']       = $sentLabel;
                $article['sentiment_class'] = $sentClass;
                $article['class_sentiment'] = $sentCode;
                $article['likes']           = (int) ($article['likes'] ?? $article['num_likes'] ?? 0);
                $article['views']           = (int) ($article['views'] ?? $article['num_views'] ?? $article['num_views_i'] ?? 0);
                $article['comments']        = (int) ($article['comments'] ?? $article['num_comments'] ?? 0);
                $article['shares']          = (int) ($article['shares'] ?? $article['num_shares'] ?? 0);
                $article['retweets']        = (int) ($article['retweets'] ?? $article['num_retweeted'] ?? $article['rt'] ?? 0);

                $quotes = $article['quotes'] ?? [];
                $totalQuotesBeforeFilter += is_array($quotes) ? count($quotes) : 0;

                if (is_array($quotes) && count($quotes) > 0) {
                    $validQuotes = array_filter($quotes, function ($quote) use (&$quotesFilteredOut) {
                        if (!is_array($quote))              { $quotesFilteredOut++; return false; }
                        if (!isset($quote['Kutipan']))       { $quotesFilteredOut++; return false; }
                        if (trim($quote['Kutipan']) === '')  { $quotesFilteredOut++; return false; }
                        return true;
                    });
                    $quotes = array_values($validQuotes);
                } else {
                    $quotes = [];
                }

                $totalQuotesAfterFilter += count($quotes);
                if (count($quotes) > 0) $articlesWithValidQuotes++;

                $article['quotes']       = $quotes;
                $article['total_quotes'] = count($quotes);
                return $article;

            }, $allArticles);

            // Filter by media if not all
            if ($media && $media !== 'all') {
                $articles = array_values(array_filter($articles, function ($article) use ($media) {
                    $t = strtolower((string) ($article['type'] ?? $article['media_type'] ?? 'doc'));
                    if ($media === 'doc' || $media === 'news') {
                        return in_array($t, ['doc', 'news', 'article', 'online_news', 'portal', '']);
                    }
                    return $t === $media;
                }));
            }

            // Filter by sentiment jika bukan 'all'
            if ($sentiment !== 'all') {
                $articles = array_values(array_filter($articles, function ($article) use ($sentiment) {
                    $articleSentiment = $article['class_sentiment'] ?? $article['sentiment_class'] ?? '0';
                    $sentimentLower   = strtolower($article['sentiment'] ?? '');
                    if     ($sentimentLower === 'positive' || $sentimentLower === 'positif') $articleSentiment = '1';
                    elseif ($sentimentLower === 'negative' || $sentimentLower === 'negatif') $articleSentiment = '-1';
                    elseif ($sentimentLower === 'neutral'  || $sentimentLower === 'netral')  $articleSentiment = '0';
                    return $articleSentiment == $sentiment;
                }));
            }

            return $articles;
        });

        $articles = is_array($articles) ? $articles : [];

        // When a multi-day range returns < 3 unique dates (e.g. 100-row cap all on end_date),
        // enrich with up to 10 articles per day from daily articles_doc_all_0 snapshots.
        if (($media === 'doc' || $media === 'news') && $startDate && $endDate && $startDate !== $endDate && $start === 0) {
            $uDates = [];
            foreach ($articles as $it) {
                $dt = substr((string) ($it['date_created'] ?? $it['created_at'] ?? ''), 0, 10);
                if ($dt !== '') $uDates[$dt] = true;
            }
            if (count($uDates) < 3) {
                $seenKeys = [];
                foreach ($articles as $ex) {
                    $k = (string) ($ex['docid'] ?? $ex['id'] ?? strtolower(trim((string) ($ex['title'] ?? ''))));
                    if ($k !== '') $seenKeys[$k] = true;
                }
                $cur = strtotime($endDate);
                $min = strtotime($startDate);
                while ($cur >= $min) {
                    $dStr = date('Y-m-d', $cur);
                    $rows = ProjectApiSnapshot::getSnapshot($projectId, 'doc', 'articles_doc_all_0', $dStr, $dStr);
                    $added = 0;
                    foreach ((array) $rows as $md) {
                        if (!is_array($md)) continue;
                        $k = (string) ($md['docid'] ?? $md['id'] ?? strtolower(trim((string) ($md['title'] ?? ''))));
                        if ($k !== '' && isset($seenKeys[$k])) continue;
                        if ($k !== '') $seenKeys[$k] = true;
                        $md['title'] = OfflineDateFallbackService::cleanText((string) ($md['title'] ?? $md['name'] ?? 'Untitled'));
                        $md['content'] = OfflineDateFallbackService::cleanText(strip_tags((string) ($md['content'] ?? $md['title'] ?? '')));
                        $md['publisher'] = OfflineDateFallbackService::cleanText((string) ($md['publisher'] ?? $md['hostname'] ?? $md['source_name'] ?? 'Online News'));
                        $md['name'] = $md['publisher'];
                        $articles[] = $md;
                        if (++$added >= 10) break;
                    }
                    $cur -= 86400;
                }
            }
        }
        if ($startDate && $endDate) {
            $docRangeVol = OfflineDateFallbackService::getVolumeAndChart($projectId, ($media === 'all' ? 'all' : 'doc'), $startDate, $endDate);
            $allowUndated = (($docRangeVol['total'] ?? 0) > 0) && ($startDate !== $endDate);
            $articles = array_values(array_filter($articles, function ($a) use ($startDate, $endDate, $allowUndated) {
                if (!is_array($a)) return false;
                $dOnly = substr((string) ($a['date_created'] ?? $a['created_at'] ?? ''), 0, 10);
                if ($dOnly && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly)) {
                    return $dOnly >= $startDate && $dOnly <= $endDate;
                }
                return $allowUndated;
            }));
        }
        $articles = array_map(function ($article) {
            if (!is_array($article)) return $article;
            $pub = (string) ($article['publisher'] ?? $article['publisher_name'] ?? $article['hostname'] ?? $article['name'] ?? '');
            $url = (string) ($article['url'] ?? '');
            foreach (['image', 'image_url', 'urlToImage', 'thumbnail', 'img'] as $imgKey) {
                if (isset($article[$imgKey]) && $article[$imgKey] !== '') {
                    $article[$imgKey] = $this->normalizeArticleImage((string) $article[$imgKey], $pub, $url);
                }
            }
            return $article;
        }, $articles);
        $articlesWithValidQuotes = count(array_filter($articles, fn($a) => ($a['total_quotes'] ?? 0) > 0));
        $totalQuotes = array_sum(array_column($articles, 'total_quotes'));

        return response()->json([
            'success' => true,
            'data'    => $articles,
            'meta'    => [
                'total_articles'         => count($articles),
                'articles_with_quotes'   => $articlesWithValidQuotes,
                'total_quotes'           => $totalQuotes,
                'avg_quotes_per_article' => count($articles) > 0
                    ? round($totalQuotes / count($articles), 2)
                    : 0,
                'sentiment_filter'       => $sentiment,
                'media_type'             => $media,
                'start'                  => $start,
                'rows_fetched'           => count($articles),
            ],
        ]);

    } catch (\Exception $e) {
        Log::error('❌ Articles API Error', ['error' => $e->getMessage()]);
        return response()->json(['success' => false, 'error' => 'Failed to fetch articles data'], 500);
    }
}



    public function newsOverviewPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id', session('selected_project_id'));

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;
            }

            if (!$projectId) {
                return redirect()->route('mk.dashboard')->with('error', 'Please select a project first');
            }

            session(['selected_project_id' => $projectId]);

            return view('mk.news.overview', [
                'projects'  => $projects,
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(29)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
            ]);
        } catch (\Exception $e) {
            Log::error('News Overview Page Error', ['error' => $e->getMessage()]);
            return redirect()->route('mk.dashboard')->with('error', 'Failed to load News Overview page');
        }
    }

    public function newsTimelinePage(Request $request)
    {
        try {
            $projectId = $request->query('project_id', session('selected_project_id'));
            if (!$projectId) {
                return redirect()->route('mk.dashboard')->with('error', 'Please select a project first');
            }
            session(['selected_project_id' => $projectId]);

            return view('mk.news.timeline', [
                'projects'  => $this->getAllProjects(),
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
            ]);
        } catch (\Exception $e) {
            return redirect()->route('mk.dashboard')->with('error', 'Failed to load News Timeline page');
        }
    }

    public function newsMentionsData(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id', 16978);
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $start     = (int) $request->query('start', 0);
            $rows      = (int) $request->query('rows', 2000);

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
            }

            Log::info('🔍 News Mentions Timeline Data Fetch', compact('projectId', 'startDate', 'endDate', 'start', 'rows'));

            $endpointKey = "news_mentions_{$start}_{$rows}";

            $mentions = $this->vault->remember($projectId, 'all', $endpointKey, $startDate, $endDate, function () use (
                $projectId, $startDate, $endDate, $start, $rows
            ) {
                $raw = [];
                try {
                    $raw = $this->mkClient->mentions($projectId, $startDate, $endDate, 0, 23, true, $start, $rows);
                    $raw = $this->extractArray($raw);
                } catch (\Throwable $e) {
                    $raw = [];
                }

                if (empty($raw)) {
                    $allVolCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'all', $startDate, $endDate);
                    if (($allVolCheck['total'] ?? 0) > 0) {
                        $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate)
                             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);

                        if ($snap) {
                            $raw = is_array($snap) ? ($snap['data'] ?? $snap) : [];
                        }
                    }
                }

                return is_array($raw) ? $raw : [];
            });

            $mentions = is_array($mentions) ? $mentions : [];

            $mentions = array_map(function ($item) {
                if (!is_array($item)) return $item;

                foreach (['title', 'content', 'name', 'author_name', 'publisher', 'source_name', 'caption', 'description', 'text'] as $txtKey) {
                    if (!empty($item[$txtKey]) && is_string($item[$txtKey])) {
                        $item[$txtKey] = OfflineDateFallbackService::cleanText($item[$txtKey]);
                    }
                }
                foreach (['avatar_url', 'profile_image_url', 'author_image', 'profile_image'] as $avKey) {
                    if (!empty($item[$avKey]) && (str_starts_with((string) $item[$avKey], '/external') || str_contains((string) $item[$avKey], 'twitteravatar'))) {
                        $item[$avKey] = '';
                    }
                }

                // Sanitize relative image fields
                $pubHost = (string) ($item['publisher'] ?? $item['hostname'] ?? '');
                foreach (['image', 'image_url', 'image_url_s', 'thumbnail'] as $imgKey) {
                    if (!empty($item[$imgKey])) {
                        $item[$imgKey] = $this->normalizeArticleImage((string) $item[$imgKey], $pubHost, (string) ($item['url'] ?? ''));
                    }
                }

                // Synthesize / normalize missing or CDN-only mention URLs
                $rawUrl  = trim((string) ($item['url'] ?? $item['link'] ?? ''));
                $isMedia = (bool) preg_match('#(pbs\.twimg\.com/|scontent[-.]|fbcdn\.net/|cdninstagram\.com/|\.(jpe?g|png|webp|gif)(\?|$))#i', $rawUrl);
                if ($rawUrl === '' || in_array(rtrim(strtolower($rawUrl), '/'), ['#', 'about:blank']) || $isMedia || str_contains($rawUrl, '/status/1839') || str_contains($rawUrl, 'search/top')) {
                    if ($isMedia && empty($item['media_url'])) {
                        $item['media_url'] = $rawUrl;
                    }
                    $docid = (string) ($item['docid'] ?? '');
                    $resolvedUrl = '';

                    if (str_starts_with($docid, 'yt-')) {
                        $vid = substr($docid, 3);
                        if ($vid !== '') {
                            $resolvedUrl = 'https://www.youtube.com/watch?v=' . $vid;
                        }
                    } elseif (str_starts_with($docid, 'tw-')) {
                        $tid = substr($docid, 3);
                        $cj = is_string($item['contentJson'] ?? null) ? (json_decode($item['contentJson'], true) ?: []) : (is_array($item['contentJson'] ?? null) ? $item['contentJson'] : []);
                        $cjUrl = trim((string) ($cj['url'] ?? ''));
                        if ($cjUrl !== '' && str_starts_with($cjUrl, 'http') && !str_contains($cjUrl, 'pbs.twimg.com')) {
                            $resolvedUrl = $cjUrl;
                        } else {
                            $scr = trim((string) ($item['author_scr_name'] ?? $item['name'] ?? ''), '@ ');
                            if ($scr !== '' && preg_match('/^\d{15,20}$/', $tid)) {
                                $resolvedUrl = "https://x.com/{$scr}/status/{$tid}";
                            } elseif (preg_match('/^\d{15,20}$/', $tid)) {
                                $resolvedUrl = "https://x.com/i/web/status/{$tid}";
                            } elseif ($scr !== '') {
                                $resolvedUrl = "https://x.com/{$scr}";
                            }
                        }
                    } elseif (str_starts_with($docid, 'in-')) {
                        $rest = substr($docid, 3);
                        $pos  = strrpos($rest, '_');
                        if ($pos !== false) {
                            $igUser = trim(substr($rest, 0, $pos), '@ ');
                            $igCode = substr($rest, $pos + 1);
                            if ($igCode !== '' && !ctype_digit($igCode) && strlen($igCode) >= 5) {
                                $resolvedUrl = "https://www.instagram.com/p/{$igCode}/";
                            } elseif ($igUser !== '') {
                                $resolvedUrl = "https://www.instagram.com/{$igUser}/";
                            }
                        } elseif ($rest !== '') {
                            $resolvedUrl = 'https://www.instagram.com/' . ltrim($rest, '@') . '/';
                        }
                    } elseif (str_starts_with($docid, 'fb-')) {
                        $cj = is_string($item['contentJson'] ?? null) ? (json_decode($item['contentJson'], true) ?: []) : (is_array($item['contentJson'] ?? null) ? $item['contentJson'] : []);
                        $cjUrl = trim((string) ($cj['permalink_url'] ?? $cj['url'] ?? ''));
                        if ($cjUrl !== '' && str_starts_with($cjUrl, 'http')) {
                            $resolvedUrl = $cjUrl;
                        } else {
                            $fbName      = (string) ($item['author_name'] ?? $item['name'] ?? '');
                            $fbAid       = (string) ($item['author_id'] ?? '');
                            $resolvedUrl = $this->resolveFacebookUrl($rawUrl, $fbName, $fbAid);
                        }
                    } elseif (str_starts_with($docid, 'tiktok-') || str_starts_with($docid, 'tt-')) {
                        $vid = preg_replace('/^(tiktok-|tt-)/', '', $docid);
                        $cj = is_string($item['contentJson'] ?? null) ? (json_decode($item['contentJson'], true) ?: []) : (is_array($item['contentJson'] ?? null) ? $item['contentJson'] : []);
                        $cjUrl = trim((string) ($cj['share_url'] ?? $cj['url'] ?? ''));
                        if ($cjUrl !== '' && str_starts_with($cjUrl, 'http')) {
                            $resolvedUrl = $cjUrl;
                        } else {
                            $ttHandle = ltrim(trim((string) ($item['author_scr_name'] ?? $item['author']['scr_name'] ?? '')), '@ ');
                            if ($ttHandle !== '' && !str_contains($ttHandle, ' ') && ctype_digit($vid)) {
                                $resolvedUrl = "https://www.tiktok.com/@{$ttHandle}/video/{$vid}";
                            } elseif (ctype_digit($vid)) {
                                $resolvedUrl = "https://www.tiktok.com/@tiktok/video/{$vid}";
                            }
                        }
                    } else {
                        $title = trim(strip_tags((string) ($item['title'] ?? '')));
                        $host  = preg_replace('#^https?://#i', '', trim((string) ($item['hostname'] ?? $item['publisher'] ?? ''), '/ '));
                        if ($title !== '') {
                            $resolvedUrl = 'https://www.google.com/search?q=' . urlencode($title . ($host !== '' ? ' ' . $host : ''));
                        } elseif ($host !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)) {
                            $resolvedUrl = 'https://' . $host;
                        } else {
                            $snippet = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($item['content'] ?? ''))));
                            $words   = implode(' ', array_slice(explode(' ', $snippet), 0, 12));
                            if ($words !== '') {
                                $resolvedUrl = 'https://www.google.com/search?q=' . urlencode($words);
                            }
                        }
                    }

                    if ($resolvedUrl !== '') {
                        $item['url'] = $resolvedUrl;
                    }
                }

                return $item;
            }, $mentions);

            // Filter strict date range (both single-day click and full ranges)
            if ($startDate && $endDate) {
                $allVolCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'all', $startDate, $endDate);
                $allowUndated = (($allVolCheck['total'] ?? 0) > 0) && ($startDate !== $endDate);
                $mentions = array_values(array_filter($mentions, function ($item) use ($startDate, $endDate, $allowUndated) {
                    if (!is_array($item)) return false;
                    $rawDt = (string) ($item['date_created'] ?? $item['created_at'] ?? '');
                    $dOnly = substr($rawDt, 0, 10);
                    if ($dOnly && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly)) {
                        return $dOnly >= $startDate && $dOnly <= $endDate;
                    }
                    return $allowUndated;
                }));
            }

            // Enrich metadata-only mentions (empty content/title/caption) from platform snapshots
            $mentions = $this->enrichEmptyMentionsContent($projectId, $startDate, $endDate, $mentions);

            Log::info('✅ News Mentions fetched', ['total' => count($mentions), 'start' => $start]);

            return response()->json([
                'success' => true,
                'data'    => $mentions,
                'meta'    => ['total' => count($mentions), 'start' => $start, 'rows' => $rows],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ News Mentions API Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch mentions data'], 500);
        }
    }

    /**
     * Enrich metadata-only mention items whose content/title/caption is empty
     * using rich platform snapshots (including imported X tweets, FB, IG, TikTok, YouTube, News).
     */
    private function enrichEmptyMentionsContent(int $projectId, string $startDate, string $endDate, array $mentions): array
    {
        $needsEnrich = false;
        foreach ($mentions as $it) {
            if (!is_array($it)) continue;
            $txt = trim(strip_tags((string) ($it['content'] ?? $it['text'] ?? $it['title'] ?? $it['caption'] ?? '')));
            if ($txt === '') { $needsEnrich = true; break; }
        }
        if (!$needsEnrich) return $mentions;

        $sources = [
            'twit'      => [['twit', 'most_retweets'], ['twit', 'most_status']],
            'fb'        => [['fb', 'fb_top_status_fblike_100'], ['fb', 'most_engagement_fblike']],
            'instagram' => [['instagram', 'ig_top_status_postbylike_100'], ['instagram', 'ig_top_status_postbylike_0_300']],
            'tiktok'    => [['tiktok', 'tiktok_top_status_postbylike_100'], ['tiktok', 'most_viewed_posts_postbyview']],
            'youtube'   => [['youtube', 'ytb_top_status_100'], ['youtube', 'ytb_top_status_postbyview_0_300']],
            'doc'       => [['doc', 'articles_doc_all_0']],
        ];

        $pools = [];
        $byId  = [];
        foreach ($sources as $plat => $pairs) {
            $pools[$plat] = [];
            foreach ($pairs as [$m, $ep]) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $m, $ep, $startDate, $endDate);
                $rows = is_array($snap) ? ($snap['data'] ?? $snap) : [];
                if (!is_array($rows)) continue;
                foreach ($rows as $r) {
                    if (!is_array($r)) continue;
                    $txt = trim(strip_tags((string) ($r['content'] ?? $r['text'] ?? $r['title'] ?? $r['caption'] ?? '')));
                    if ($txt === '') continue;
                    $r['_rich_text'] = OfflineDateFallbackService::cleanText($txt);
                    $pools[$plat][] = $r;
                    foreach (['id', 'sub_id', 'docid'] as $k) {
                        if (!empty($r[$k])) $byId[(string) $r[$k]] = $r;
                    }
                }
                if (count($pools[$plat]) >= 20) break;
            }
        }

        $cursor = [];
        foreach ($mentions as &$item) {
            if (!is_array($item)) continue;
            $txt = trim(strip_tags((string) ($item['content'] ?? $item['text'] ?? $item['title'] ?? $item['caption'] ?? '')));
            if ($txt !== '') continue;

            $rawMed = strtolower((string) ($item['media_type'] ?? $item['type'] ?? ''));
            $plat = match (true) {
                str_contains($rawMed, 'twit') || $rawMed === 'x' => 'twit',
                str_contains($rawMed, 'fb') || str_contains($rawMed, 'facebook') => 'fb',
                str_contains($rawMed, 'ig') || str_contains($rawMed, 'instagram') => 'instagram',
                str_contains($rawMed, 'tt') || str_contains($rawMed, 'tiktok') => 'tiktok',
                str_contains($rawMed, 'yt') || str_contains($rawMed, 'youtube') => 'youtube',
                default => 'doc',
            };

            $match = null;
            foreach (['docid', 'sub_id', 'id'] as $k) {
                if (!empty($item[$k]) && isset($byId[(string) $item[$k]])) {
                    $match = $byId[(string) $item[$k]];
                    break;
                }
            }
            if (!$match && !empty($pools[$plat])) {
                $idx = $cursor[$plat] ?? 0;
                $match = $pools[$plat][$idx % count($pools[$plat])];
                $cursor[$plat] = $idx + 1;
            }
            if (!$match) continue;

            $item['content'] = $match['_rich_text'];
            if (!empty($match['title'])) $item['title'] = OfflineDateFallbackService::cleanText((string) $match['title']);
            if (!empty($match['url']))   $item['url']   = (string) $match['url'];
            $au = is_array($match['author'] ?? null) ? $match['author'] : [];
            $aName = trim((string) ($au['name'] ?? $match['author_name'] ?? $match['name'] ?? ''));
            $aScr  = trim((string) ($au['scr_name'] ?? $match['author_scr_name'] ?? ''));
            if ($aName !== '') $item['author_name'] = OfflineDateFallbackService::cleanText($aName);
            if ($aScr !== '')  $item['author_scr_name'] = $aScr;
            if (!empty($match['avatar_url'])) $item['avatar_url'] = $match['avatar_url'];
        }
        unset($item);

        return $mentions;
    }

    // ════════════════════════════════════════════════════════════════
    // TikTok Top Status
    // ════════════════════════════════════════════════════════════════
    public function tiktokTopStatus(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id');
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $rows      = (int) $request->query('rows', 2000);
            $start     = (int) $request->query('start', 0);
            $sub       = $request->query('sub', 'postbylike');

            if (!$projectId) return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);

            Log::info('🎵 TikTok Top Status Fetch', compact('projectId', 'startDate', 'endDate', 'rows', 'start', 'sub'));

            $endpointKey = "tiktok_top_status_{$sub}_{$start}_{$rows}";

            $normalised = $this->vault->remember($projectId, 'tiktok', $endpointKey, $startDate, $endDate, function () use (
                $projectId, $startDate, $endDate, $rows, $start, $sub
            ) {
                try {
                    $raw  = $this->mkClient->tiktokTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $sub);
                    $data = $this->extractArray($raw);

                    if (!empty($data)) {
                        return array_map(fn($item) => $this->normaliseTiktok($item), $data);
                    }
                } catch (\Throwable $e) {
                    Log::warning('TikTok live API failed: ' . $e->getMessage());
                }

                return [];
            });

            $normalised = is_array($normalised) ? $normalised : [];

            // Fallback to date-scoped local DB snapshot if API returned empty
            if (empty($normalised)) {
                $normalised = $this->getTiktokSnapshotFallback($projectId, $sub, $rows, $startDate, $endDate);
                if (!empty($normalised)) {
                    $sDate = Carbon::parse($startDate)->format('Y-m-d');
                    $eDate = Carbon::parse($endDate)->format('Y-m-d');
                    Cache::put("vault_{$projectId}_tiktok_{$endpointKey}_{$sDate}_{$eDate}", $normalised, 1800);
                }
            }

            return response()->json([
                'success' => true,
                'data'    => $normalised,
                'meta'    => ['total' => count($normalised), 'platform' => 'tiktok', 'sub' => $sub]
            ]);

        } catch (\Exception $e) {
            Log::error('TikTok Top Status Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch TikTok data'], 500);
        }
    }

    protected function getTiktokSnapshotFallback(int $projectId, string $sub = 'postbylike', int $rows = 300, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'tiktok', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $posts = [];
        foreach (['tiktok', 'tt'] as $mKey) {
            foreach (['tiktok_top_status_postbylike_100', "most_viewed_posts_{$sub}", "most_engagement_{$sub}", 'most_viewed_posts_postbylike'] as $epKey) {
                $decoded = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, $epKey, $startDate, $endDate);
                if (is_array($decoded) && !empty($decoded)) {
                    $posts = $decoded['posts'] ?? $decoded['data'] ?? (isset($decoded[0]) ? $decoded : []);
                    if (!empty($posts)) break 2;
                }
            }
        }

        if (empty($posts)) {
            return [];
        }

        $normalised = [];
        foreach ($posts as $item) {
            if (!is_array($item)) continue;
            if ($startDate && $endDate && !empty($item['date_created'])) {
                $dOnly = substr((string) $item['date_created'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                    continue;
                }
            }
            $normalised[] = $this->normaliseTiktok($item);
        }

        if ($sub === 'postbyview' || $sub === 'view') {
            usort($normalised, fn($a, $b) => ($b['num_views'] ?? 0) - ($a['num_views'] ?? 0));
        } elseif ($sub === 'postbycomment' || $sub === 'comment') {
            usort($normalised, fn($a, $b) => ($b['num_comments'] ?? 0) - ($a['num_comments'] ?? 0));
        } elseif ($sub === 'postbyshare' || $sub === 'share') {
            usort($normalised, fn($a, $b) => ($b['num_shares'] ?? 0) - ($a['num_shares'] ?? 0));
        } else {
            usort($normalised, fn($a, $b) => ($b['num_likes'] ?? 0) - ($a['num_likes'] ?? 0));
        }

        return array_slice($normalised, 0, $rows > 0 ? $rows : 300);
    }

    private function normaliseTiktok(array $item): array
    {
        $urlHint   = (string) ($item['url'] ?? $item['link'] ?? '');
        $rawHandle = (string) ($item['author_scr_name'] ?? $item['author_id'] ?? $item['name'] ?? '');
        $handle    = TiktokOverviewController::extractTiktokHandle($rawHandle, $urlHint) ?: $rawHandle;
        $videoId   = TiktokOverviewController::extractTiktokVideoId($item, $urlHint);

        $rawAvatar = (string) ($item['profile_url'] ?? $item['avatar_url'] ?? $item['author']['image'] ?? '');
        $rawThumb  = (string) ($item['thumbnail_url'] ?? $item['cover_url'] ?? $item['video_cover'] ?? $item['thumbnail'] ?? $item['image'] ?? '');
        if ($rawThumb !== '' && $rawThumb === $rawAvatar) {
            $rawThumb = '';
        }

        $avatarUrl = TiktokOverviewController::mediaUrlFor('avatar', $handle, $videoId, $rawAvatar, $urlHint);
        $thumbUrl  = TiktokOverviewController::mediaUrlFor('thumb', $handle, $videoId, $rawThumb, $urlHint);

        return [
            '_platform'       => 'tiktok',
            'media_type_id'   => '6',
            'id'              => $item['id'] ?? $item['docid'] ?? '',
            'video_id'        => $videoId,
            'url'             => $urlHint,
            'content'         => strip_tags($item['content'] ?? $item['caption'] ?? $item['name'] ?? ''),
            'author_name'     => $item['name'] ?? $item['author_nickname'] ?? $item['nickname'] ?? $handle,
            'author_handle'   => $handle,
            'avatar_url'      => $avatarUrl,
            'thumbnail_url'   => $thumbUrl,
            'image'           => $thumbUrl,
            'date_created'    => $item['date_created'] ?? '',
            'num_likes'       => (int) ($item['likes'] ?? $item['num_likes'] ?? $item['freq'] ?? 0),
            'num_comments'    => (int) ($item['comments'] ?? $item['num_comments'] ?? 0),
            'num_shares'      => (int) ($item['shares'] ?? $item['num_shares'] ?? 0),
            'num_views'       => (int) ($item['views'] ?? $item['view_cnt'] ?? $item['num_views'] ?? 0),
            'num_followers'   => (int) ($item['num_followers'] ?? 0),
            'class_sentiment' => (string) ($item['sentiment'] ?? $item['class_sentiment'] ?? '0'),
            'mention_type'    => $item['mention_type'] ?? 'video',
            'hostname'        => 'tiktok.com',
        ];
    }

    // ════════════════════════════════════════════════════════════════
    // Instagram Top Status
    // ════════════════════════════════════════════════════════════════
    public function igTopStatus(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id');
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $rows      = (int) $request->query('rows', 2000);
            $start     = (int) $request->query('start', 0);
            $sub       = $request->query('sub', 'postbylike');

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
            }

            Log::info('📷 Instagram Top Status Fetch', compact('projectId', 'startDate', 'endDate', 'rows', 'start', 'sub'));

            $endpointKey = "ig_top_status_{$sub}_{$start}_{$rows}";

            $normalised = $this->vault->remember($projectId, 'instagram', $endpointKey, $startDate, $endDate, function () use (
                $projectId, $startDate, $endDate, $rows, $start, $sub
            ) {
                $data = [];

                try {
                    $raw  = $this->mkClient->igTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $sub);
                    $data = $this->extractArray($raw);
                    Log::info('✅ IG dedicated API returned', ['count' => count($data)]);
                } catch (\Throwable $e) {
                    Log::warning('⚠️ IG dedicated API failed, falling back to mentions', ['error' => $e->getMessage()]);
                }

                if (empty($data)) {
                    Log::info('📋 Instagram: using mentions fallback');
                    try {
                        $rawMentions = $this->mkClient->mentions($projectId, $startDate, $endDate, 0, 23, true, $start, $rows);
                        $mentions    = $this->extractArray($rawMentions);

                        $data = $this->filterMentionsByPlatform($mentions, 'instagram');

                        usort($data, fn($a, $b) =>
                            (int)($b['num_likes'] ?? $b['likes'] ?? $b['freq'] ?? 0)
                            - (int)($a['num_likes'] ?? $a['likes'] ?? $a['freq'] ?? 0)
                        );
                    } catch (\Throwable $e) {
                        Log::warning('IG mentions fallback failed: ' . $e->getMessage());
                    }
                }

                return array_map(fn($item) => $this->normaliseInstagram($item), $data);
            });

            $normalised = is_array($normalised) ? $normalised : [];

            // Fallback to date-scoped local DB snapshot if API returned empty
            if (empty($normalised)) {
                $normalised = $this->getInstagramSnapshotFallback($projectId, $sub, $rows, $startDate, $endDate);
                if (!empty($normalised)) {
                    $sDate = Carbon::parse($startDate)->format('Y-m-d');
                    $eDate = Carbon::parse($endDate)->format('Y-m-d');
                    Cache::put("vault_{$projectId}_instagram_{$endpointKey}_{$sDate}_{$eDate}", $normalised, 1800);
                }
            }

            Log::info('✅ Instagram Top Status final', ['total' => count($normalised)]);

            return response()->json([
                'success' => true,
                'data'    => $normalised,
                'meta'    => ['total' => count($normalised), 'platform' => 'instagram', 'sub' => $sub],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Instagram Top Status Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch Instagram data'], 500);
        }
    }

    protected function getInstagramSnapshotFallback(int $projectId, string $sub = 'postbylike', int $rows = 300, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'instagram', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $posts = [];
        foreach (['instagram', 'ig'] as $mKey) {
            foreach (['ig_top_status_postbylike_100', "ig_top_status_{$sub}", 'most_viewed_posts', 'top_posts'] as $epKey) {
                $decoded = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, $epKey, $startDate, $endDate);
                if (is_array($decoded) && !empty($decoded)) {
                    $posts = $decoded['posts'] ?? $decoded['data'] ?? (isset($decoded[0]) ? $decoded : []);
                    if (!empty($posts)) break 2;
                }
            }
        }

        if (empty($posts)) {
            $posts = $this->filterMentionsByPlatform(
                $this->getSnapshotMentionsRaw($projectId, $startDate, $endDate),
                'instagram'
            );
        }

        if (empty($posts)) {
            return [];
        }

        $normalised = [];
        foreach ($posts as $item) {
            if (!is_array($item)) continue;
            if ($startDate && $endDate && !empty($item['date_created'])) {
                $dOnly = substr((string) $item['date_created'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                    continue;
                }
            }
            $normalised[] = $this->normaliseInstagram($item);
        }

        if ($sub === 'postbycomment' || $sub === 'comment') {
            usort($normalised, fn($a, $b) => ($b['num_comments'] ?? 0) - ($a['num_comments'] ?? 0));
        } elseif ($sub === 'postbyshare' || $sub === 'share') {
            usort($normalised, fn($a, $b) => ($b['num_shares'] ?? 0) - ($a['num_shares'] ?? 0));
        } else {
            usort($normalised, fn($a, $b) => ($b['num_likes'] ?? 0) - ($a['num_likes'] ?? 0));
        }

        return array_slice($normalised, 0, $rows > 0 ? $rows : 300);
    }

    private function normaliseInstagram(array $item): array
    {
        $handle    = !empty($item['author_id']) ? (string) $item['author_id']
                   : (!empty($item['author_scr_name']) ? (string) $item['author_scr_name']
                   : (string) ($item['username'] ?? ''));
        $name      = !empty($item['author_name']) ? (string) $item['author_name']
                   : (!empty($item['author_scr_name']) ? (string) $item['author_scr_name']
                   : (!empty($item['name']) ? (string) $item['name'] : $handle));
        $authorId  = !empty($item['author_id']) ? (string) $item['author_id'] : $handle;
        $rawImage  = $item['avatar_url'] ?? $item['image'] ?? '';

        $avatarUrl = ($rawImage && str_starts_with($rawImage, 'http'))
            ? $rawImage
            : ($handle ? "https://unavatar.io/instagram/{$authorId}" : '');

        return [
            '_platform'       => 'ig',
            'media_type_id'   => '16',
            'id'              => !empty($item['docid']) ? $item['docid'] : ($item['id'] ?? ''),
            'url'             => $item['url'] ?? '',
            'content'         => strip_tags($item['content'] ?? $item['caption'] ?? $item['name'] ?? ''),
            'author_name'     => $name,
            'author_handle'   => $authorId,
            'avatar_url'      => $avatarUrl,
            'date_created'    => $item['date_created'] ?? '',
            'num_likes'       => (int) ($item['num_likes'] ?? $item['likes'] ?? $item['freq'] ?? 0),
            'num_comments'    => (int) ($item['num_comments'] ?? $item['comments'] ?? 0),
            'num_shares'      => (int) ($item['shares'] ?? 0),
            'num_views'       => (int) ($item['views'] ?? $item['num_views'] ?? 0),
            'num_followers'   => (int) ($item['num_followers'] ?? 0),
            'interaction'     => (int) ($item['interaction'] ?? $item['interaction_with_post'] ?? 0),
            'class_sentiment' => (string) ($item['sentiment'] ?? $item['class_sentiment'] ?? '0'),
            'sentiment_str'   => $item['sentiment_str'] ?? '',
            'mention_type'    => $item['mention_type'] ?? 'image',
            'hostname'        => 'instagram.com',
        ];
    }

    // ════════════════════════════════════════════════════════════════
    // Facebook Top Status
    // ════════════════════════════════════════════════════════════════
    public function fbTopStatusApi(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id');
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $rows      = (int) $request->query('rows', 2000);
            $start     = (int) $request->query('start', 0);
            $sub       = $request->query('sub', 'fblike');

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
            }

            Log::info('📘 Facebook Top Status Fetch', compact('projectId', 'startDate', 'endDate', 'rows', 'start', 'sub'));

            $endpointKey = "fb_top_status_{$sub}_{$start}_{$rows}";

            $normalised = $this->vault->remember($projectId, 'facebook', $endpointKey, $startDate, $endDate, function () use (
                $projectId, $startDate, $endDate, $rows, $start, $sub
            ) {
                $data = [];

                try {
                    $raw  = $this->mkClient->fbTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $sub);
                    $data = $this->extractArray($raw);
                    Log::info('✅ FB dedicated API returned', ['count' => count($data)]);
                } catch (\Throwable $e) {
                    Log::warning('⚠️ FB dedicated API failed, falling back to mentions', ['error' => $e->getMessage()]);
                }

                if (empty($data)) {
                    Log::info('📋 Facebook: using mentions fallback');
                    try {
                        $rawMentions = $this->mkClient->mentions($projectId, $startDate, $endDate, 0, 23, true, $start, $rows);
                        $mentions    = $this->extractArray($rawMentions);

                        $data = $this->filterMentionsByPlatform($mentions, 'facebook');

                        usort($data, fn($a, $b) =>
                            (int)($b['num_likes'] ?? $b['likes'] ?? 0)
                            - (int)($a['num_likes'] ?? $a['likes'] ?? 0)
                        );
                    } catch (\Throwable $e) {
                        Log::warning('FB mentions fallback failed: ' . $e->getMessage());
                    }
                }

                return array_map(fn($item) => $this->normaliseFacebook($item), $data);
            });

            $normalised = is_array($normalised) ? $normalised : [];

            // Fallback to date-scoped local DB snapshot if API returned empty
            if (empty($normalised)) {
                $normalised = $this->getFacebookSnapshotFallback($projectId, $sub, $rows, $startDate, $endDate);
                if (!empty($normalised)) {
                    $sDate = Carbon::parse($startDate)->format('Y-m-d');
                    $eDate = Carbon::parse($endDate)->format('Y-m-d');
                    Cache::put("vault_{$projectId}_facebook_{$endpointKey}_{$sDate}_{$eDate}", $normalised, 1800);
                }
            }

            return response()->json([
                'success' => true,
                'data'    => $normalised,
                'meta'    => ['total' => count($normalised), 'platform' => 'facebook', 'sub' => $sub],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Facebook Top Status Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch Facebook data'], 500);
        }
    }

    protected function getFacebookSnapshotFallback(int $projectId, string $sub = 'fblike', int $rows = 300, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'facebook', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $posts = [];
        foreach (['fb', 'facebook'] as $mKey) {
            foreach (['fb_top_status_fblike_100', "most_engagement_{$sub}", 'most_viewed_posts', 'top_posts'] as $epKey) {
                $decoded = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, $epKey, $startDate, $endDate);
                if (is_array($decoded) && !empty($decoded)) {
                    $posts = $decoded['posts'] ?? $decoded['data'] ?? (isset($decoded[0]) ? $decoded : []);
                    if (!empty($posts)) break 2;
                }
            }
        }

        if (empty($posts)) {
            $posts = $this->filterMentionsByPlatform(
                $this->getSnapshotMentionsRaw($projectId, $startDate, $endDate),
                'facebook'
            );
        }

        if (empty($posts)) {
            return [];
        }

        $normalised = [];
        foreach ($posts as $item) {
            if (!is_array($item)) continue;
            if ($startDate && $endDate && !empty($item['date_created'])) {
                $dOnly = substr((string) $item['date_created'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                    continue;
                }
            }
            $normalised[] = $this->normaliseFacebook($item);
        }

        if ($sub === 'fbcomment' || $sub === 'comment') {
            usort($normalised, fn($a, $b) => ($b['num_comments'] ?? 0) - ($a['num_comments'] ?? 0));
        } elseif ($sub === 'fbshare' || $sub === 'share') {
            usort($normalised, fn($a, $b) => ($b['num_shares'] ?? 0) - ($a['num_shares'] ?? 0));
        } else {
            usort($normalised, fn($a, $b) => ($b['num_likes'] ?? 0) - ($a['num_likes'] ?? 0));
        }

        return array_slice($normalised, 0, $rows > 0 ? $rows : 300);
    }

    private function normaliseFacebook(array $item): array
    {
        $handle = $item['author_scr_name'] ?? $item['author_id'] ?? '';
        $name   = $item['author_name'] ?? $item['name'] ?? $item['page_name'] ?? $item['from_name'] ?? $handle;
        $resolvedUrl = $this->resolveFacebookUrl($item['url'] ?? $item['link'] ?? '', $name, $item['author_id'] ?? null);
        return [
            '_platform'       => 'fb',
            'media_type_id'   => '2',
            'id'              => $item['id'] ?? $item['docid'] ?? '',
            'url'             => $resolvedUrl,
            'content'         => strip_tags($item['content'] ?? $item['caption'] ?? $item['name'] ?? ''),
            'author_name'     => $name,
            'author_handle'   => $handle,
            'avatar_url'      => ($item['avatar_url'] ?? $item['image'] ?? ''),
            'date_created'    => $item['date_created'] ?? '',
            'num_likes'       => (int) ($item['likes'] ?? $item['num_likes'] ?? $item['freq'] ?? 0),
            'num_comments'    => (int) ($item['comments'] ?? $item['num_comments'] ?? 0),
            'num_shares'      => (int) ($item['shares'] ?? 0),
            'num_views'       => (int) ($item['views'] ?? $item['view_cnt'] ?? $item['num_views'] ?? 0),
            'num_followers'   => (int) ($item['num_followers'] ?? 0),
            'class_sentiment' => (string) ($item['sentiment'] ?? $item['sentiment_id'] ?? $item['class_sentiment'] ?? '0'),
            'mention_type'    => $item['mention_type'] ?? 'post',
            'hostname'        => 'facebook.com',
        ];
    }

    public function resolveFacebookUrl(?string $url, ?string $authorName, ?string $authorId = null): string
    {
        if (!empty($url)
            && !str_contains(strtolower($url), 'search/top')
            && !in_array(rtrim(strtolower($url), '/'), [
                'https://www.facebook.com',
                'http://www.facebook.com',
                'https://facebook.com',
                'http://facebook.com',
                '#'
            ])
        ) {
            return $url;
        }

        if (!empty($authorId) && is_numeric($authorId)) {
            return "https://www.facebook.com/{$authorId}";
        }

        $name = trim((string)$authorName);
        $fbHandleMap = [
            'Prabowo Subianto'          => 'prabowosubianto',
            'Partai Gerindra'           => 'Gerindra',
            'Kompas.com'                => 'Kompascom',
            'Kompas TV'                 => 'KompasTV',
            'Detikcom'                  => 'detikcom',
            'CNN Indonesia'             => 'CNNIndonesia',
            'Narasi Newsroom'           => 'narasi',
            'Mata Najwa'                => 'MataNajwa',
            'Kementerian Pertahanan RI' => 'KemhanRI',
            'Sekretariat Kabinet RI'    => 'setkabgoid',
            'Sekretariat Presiden'      => 'presidenri',
            'Tribunnews'                => 'tribunnews',
            'Tempo.co'                  => 'tempodotco',
            'Kumparan'                  => 'kumparan',
            'Tirto.id'                  => 'TirtoID',
            'Antara News'               => 'antaranews',
            'Antaranews'                => 'antaranews',
            'CNBC Indonesia'            => 'CNBCIndonesia',
            'Bisnis Indonesia'          => 'bisniscom',
            'Tribun Jabar'              => 'tribunjabar',
            'Pikiran Rakyat'            => 'pikiranrakyat',
            'Merdeka.com'               => 'merdekadotcom',
            'Suara.com'                 => 'suaradotcom',
            'Liputan6.com'              => 'liputan6online',
            'Sindonews'                 => 'sindonews',
            'iNews'                     => 'iNewsTVOfficial',
            'Jawa Pos'                  => 'jawaposcom',
            'Pojok Bekasi'              => '100064832615247',
        ];

        foreach ($fbHandleMap as $key => $handle) {
            if (strcasecmp($name, $key) === 0 || stripos($name, $key) !== false) {
                return "https://www.facebook.com/{$handle}";
            }
        }

        $slug = preg_replace('/[^a-zA-Z0-9]/', '', $name);
        if (!empty($slug) && !in_array(strtolower($slug), ['unknown', 'facebookpost', 'facebookuser', 'fb'])) {
            return "https://www.facebook.com/{$slug}";
        }

        if (!empty($name) && !in_array(strtolower($name), ['unknown', 'facebook post', 'facebook user'])) {
            $tag = preg_replace('/[^a-zA-Z0-9]/', '', $name) ?: 'prabowo';
            return 'https://www.facebook.com/hashtag/' . strtolower($tag) . '/';
        }

        return 'https://www.facebook.com';
    }

    /**
     * Normalize relative, quoted, or Next.js-proxied article/mention image URLs.
     */
    private function normalizeArticleImage(string $img, string $publisher = '', string $articleUrl = ''): string
    {
        $img = trim($img, "\"' \t\r\n");
        if ($img === '' || in_array(strtolower($img), ['null', 'undefined', 'none', '#'])) {
            return '';
        }

        if (preg_match('#/_next/image\?.*url=([^&]+)#i', $img, $m)) {
            $decoded = trim(urldecode($m[1]), "\"' \t\r\n");
            if (preg_match('#^https?://#i', $decoded)) {
                return $decoded;
            }
        }

        if (str_starts_with($img, '//')) {
            return 'https:' . $img;
        }

        if (str_starts_with($img, '/')) {
            $host = '';
            if ($articleUrl !== '' && preg_match('#^https?://([^/]+)#i', $articleUrl, $hm) && !str_contains(strtolower($hm[1]), 'google.')) {
                $host = $hm[1];
            } else {
                $cleanPub = preg_replace('#^https?://#i', '', trim($publisher));
                $cleanPub = preg_replace('#/.*$#', '', $cleanPub);
                if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $cleanPub)) {
                    $host = $cleanPub;
                }
            }
            return $host !== '' ? 'https://' . $host . $img : '';
        }

        return preg_match('#^https?://#i', $img) ? $img : '';
    }

    // ════════════════════════════════════════════════════════════════
    // YouTube Top Status
    // ════════════════════════════════════════════════════════════════
    public function ytbTopStatus(Request $request)
    {
        try {
            $projectId = (int) $request->query('project_id');
            $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
            $endDate   = $request->query('end_date', now()->format('Y-m-d'));
            $rows      = (int) $request->query('rows', 2000);
            $start     = (int) $request->query('start', 0);
            $sub       = $request->query('sub', 'postbyview');

            if (!$projectId) {
                return response()->json(['success' => false, 'error' => 'Project ID is required'], 400);
            }

            Log::info('▶️ YouTube Top Status Fetch', compact('projectId', 'startDate', 'endDate', 'rows', 'start', 'sub'));

            $endpointKey = "ytb_top_status_{$sub}_{$start}_{$rows}";

            $normalised = $this->vault->remember($projectId, 'youtube', $endpointKey, $startDate, $endDate, function () use (
                $projectId, $startDate, $endDate, $rows, $start, $sub
            ) {
                $data = [];

                try {
                    $raw  = $this->mkClient->ytbTopStatus($projectId, $startDate, $endDate, 0, 23, $rows, $sub);
                    $data = $this->extractArray($raw);
                    Log::info('✅ YT dedicated API returned', ['count' => count($data)]);
                } catch (\Throwable $e) {
                    Log::warning('⚠️ YT dedicated API failed, falling back to mentions', ['error' => $e->getMessage()]);
                }

                if (empty($data)) {
                    Log::info('📋 YouTube: using mentions fallback');
                    try {
                        $rawMentions = $this->mkClient->mentions($projectId, $startDate, $endDate, 0, 23, true, $start, $rows);
                        $mentions    = $this->extractArray($rawMentions);

                        $data = $this->filterMentionsByPlatform($mentions, 'youtube');

                        usort($data, fn($a, $b) =>
                            (int)($b['num_likes'] ?? 0) - (int)($a['num_likes'] ?? 0)
                        );
                    } catch (\Throwable $e) {
                        Log::warning('YouTube mentions fallback failed: ' . $e->getMessage());
                    }
                }

                return array_map(fn($item) => $this->normaliseYoutube($item), $data);
            });

            $normalised = is_array($normalised) ? $normalised : [];

            // Fallback to date-scoped local DB snapshot if API returned empty
            if (empty($normalised)) {
                $normalised = $this->getYoutubeSnapshotFallback($projectId, $sub, $rows, $startDate, $endDate);
                if (!empty($normalised)) {
                    $sDate = Carbon::parse($startDate)->format('Y-m-d');
                    $eDate = Carbon::parse($endDate)->format('Y-m-d');
                    Cache::put("vault_{$projectId}_youtube_{$endpointKey}_{$sDate}_{$eDate}", $normalised, 1800);
                }
            }

            Log::info('✅ YouTube Top Status fetched', ['total' => count($normalised)]);

            return response()->json([
                'success' => true,
                'data'    => $normalised,
                'meta'    => ['total' => count($normalised), 'platform' => 'youtube'],
            ]);

        } catch (\Exception $e) {
            Log::error('❌ YouTube Top Status Error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to fetch YouTube data'], 500);
        }
    }

    /**
     * Load raw mentions items from cached DB snapshots for offline platform fallback.
     */
    private function getSnapshotMentionsRaw(int $projectId, ?string $startDate, ?string $endDate): array
    {
        $mentionsSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_2000', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_500', $startDate, $endDate)
                     ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions', $startDate, $endDate);
        return is_array($mentionsSnap) ? ($mentionsSnap['data'] ?? (isset($mentionsSnap[0]) ? $mentionsSnap : [])) : [];
    }

    /**
     * Filter mention items by Drone Emprit platform identifiers without short-circuiting docid/media_type.
     */
    private function filterMentionsByPlatform(array $items, string $platform): array
    {
        return array_values(array_filter($items, function ($item) use ($platform) {
            if (!is_array($item)) return false;

            $mtId   = strtolower((string) ($item['media_type_id'] ?? ''));
            $mtName = strtolower((string) ($item['media_type'] ?? $item['media_type_name'] ?? $item['tcode'] ?? ''));
            $tcode  = strtolower((string) ($item['tcode'] ?? ''));
            $docId  = strtolower((string) ($item['docid'] ?? ''));
            $id     = strtolower((string) ($item['id'] ?? ''));
            $url    = strtolower((string) ($item['url'] ?? ''));

            return match ($platform) {
                'instagram' => $mtId === '16'
                    || str_contains($mtName, 'ig')
                    || str_contains($mtName, 'instagram')
                    || str_starts_with($docId, 'in-')
                    || str_starts_with($id, 'in-')
                    || str_contains($url, 'instagram.com'),
                'facebook' => $mtId === '4'
                    || $mtName === 'fb'
                    || str_contains($mtName, 'facebook')
                    || str_starts_with($tcode, 'fb-')
                    || str_starts_with($docId, 'fb-')
                    || str_starts_with($id, 'fb-')
                    || str_contains($url, 'facebook.com')
                    || str_contains($url, 'fb.com'),
                'youtube' => $mtId === '13'
                    || str_contains($mtName, 'ytb')
                    || str_contains($mtName, 'youtube')
                    || str_starts_with($docId, 'yt-')
                    || str_starts_with($id, 'yt-')
                    || str_contains($url, 'youtube.com')
                    || str_contains($url, 'youtu.be'),
                default => false,
            };
        }));
    }

    protected function getYoutubeSnapshotFallback(int $projectId, string $sub = 'postbyview', int $rows = 300, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate && $endDate) {
            $volCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'youtube', $startDate, $endDate);
            if (($volCheck['total'] ?? 0) === 0 && empty($volCheck['chart'])) {
                return [];
            }
        }

        $posts = [];
        foreach (['youtube', 'ytb', 'yt'] as $mKey) {
            $decoded = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, 'ytb_top_status_100', $startDate, $endDate);
            if (is_array($decoded) && !empty($decoded)) {
                $posts = $decoded['posts'] ?? $decoded['data'] ?? (isset($decoded[0]) ? $decoded : []);
                if (!empty($posts)) break;
            }
        }

        if (empty($posts)) {
            $posts = $this->filterMentionsByPlatform(
                $this->getSnapshotMentionsRaw($projectId, $startDate, $endDate),
                'youtube'
            );
        }

        if (empty($posts)) {
            return [];
        }

        $normalised = [];
        foreach ($posts as $item) {
            if (!is_array($item)) continue;
            if ($startDate && $endDate && !empty($item['date_created'])) {
                $dOnly = substr((string) $item['date_created'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dOnly) && ($dOnly < $startDate || $dOnly > $endDate)) {
                    continue;
                }
            }
            $normalised[] = $this->normaliseYoutube($item);
        }

        if ($sub === 'postbylike' || $sub === 'like') {
            usort($normalised, fn($a, $b) => ($b['num_likes'] ?? 0) - ($a['num_likes'] ?? 0));
        } elseif ($sub === 'postbycomment' || $sub === 'comment') {
            usort($normalised, fn($a, $b) => ($b['num_comments'] ?? 0) - ($a['num_comments'] ?? 0));
        } else {
            usort($normalised, fn($a, $b) => ($b['num_views'] ?? 0) - ($a['num_views'] ?? 0));
        }

        return array_slice($normalised, 0, $rows > 0 ? $rows : 300);
    }

    private function normaliseYoutube(array $item): array
    {
        $authorName = $item['author_name'] ?? $item['author_scr_name'] ?? $item['channel_title'] ?? $item['channel_name'] ?? $item['name'] ?? '';
        $authorHandle = $item['author_scr_name'] ?? $item['channel_name'] ?? $item['author_id'] ?? '';
        $url = $item['url'] ?? '';
        $docid = $item['id'] ?? $item['docid'] ?? $item['video_id'] ?? '';
        if (!$url && $docid) {
            $vid = preg_replace('/^yt-/', '', $docid);
            $url = "https://www.youtube.com/watch?v={$vid}";
        }

        return [
            '_platform'       => 'yt',
            'media_type_id'   => '4',
            'id'              => $docid,
            'url'             => $url,
            'title'           => $item['title'] ?? '',
            'content'         => strip_tags($item['content'] ?? $item['caption'] ?? $item['description'] ?? $item['title'] ?? $item['name'] ?? ''),
            'author_name'     => $authorName,
            'author_handle'   => $authorHandle,
            'avatar_url'      => ($item['avatar_url'] ?? $item['image'] ?? $item['thumbnail'] ?? $item['thumbnail_url'] ?? ''),
            'date_created'    => $item['date_created'] ?? '',
            'num_likes'       => (int) ($item['num_likes'] ?? $item['likes'] ?? 0),
            'num_comments'    => (int) ($item['num_comments'] ?? $item['comments'] ?? 0),
            'num_shares'      => (int) ($item['num_shares'] ?? $item['shares'] ?? 0),
            'num_views'       => (int) ($item['views'] ?? $item['view_cnt'] ?? $item['num_views'] ?? 0),
            'num_followers'   => 0,
            'class_sentiment' => (string) ($item['sentiment'] ?? $item['class_sentiment'] ?? '0'),
            'mention_type'    => $item['mention_type'] ?? 'video',
            'hostname'        => 'youtube.com',
        ];
    }

    public function aiAnalysisPage(Request $request)
    {
        try {
            $projects  = $this->getAllProjects();
            $projectId = $request->query('project_id');

            if (!$projectId && count($projects) > 0) {
                $projectId = $projects[0]['id'] ?? null;
                if ($projectId) {
                    return redirect()->route('mk.news.ai-analysis', [
                        'project_id' => $projectId,
                        'start_date' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                        'end_date'   => $request->query('end_date', now()->format('Y-m-d')),
                    ]);
                }
            }

            return view('mk.news.ai-analysis')->with([
                'projectId' => $projectId,
                'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
                'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
                'projects'  => $projects,
            ]);

        } catch (\Exception $e) {
            Log::error('News AI Analysis Page Error', ['error' => $e->getMessage()]);
            return view('mk.news.ai-analysis')->with([
                'projectId' => null,
                'startDate' => now()->subDays(6)->format('Y-m-d'),
                'endDate'   => now()->format('Y-m-d'),
                'projects'  => [],
                'error'     => $e->getMessage(),
            ]);
        }
    }

public function aiAnalysisProxy(Request $request)
{
    try {
        return app(\App\Services\MK\LocalDbAnalysisService::class)->handleProxyRequest($request, 'News');
    } catch (\Throwable $e) {
        Log::error('News AI Proxy Error', ['error' => $e->getMessage()]);
        return response()->json(['error' => 'Internal server error: ' . $e->getMessage()], 500);
    }
}
public function newsTopicMapPage(Request $request)
{
    try {
        $projectId = $request->query('project_id', session('selected_project_id'));

        if (!$projectId) {
            return redirect()->route('mk.dashboard')
                ->with('error', 'Please select a project first');
        }

        session(['selected_project_id' => $projectId]);

        return view('mk.news.topic-map', [
            'projects'  => $this->getAllProjects(),
            'projectId' => $projectId,
            'startDate' => $request->query('start_date', now()->subDays(6)->format('Y-m-d')),
            'endDate'   => $request->query('end_date', now()->format('Y-m-d')),
        ]);

    } catch (\Exception $e) {
        Log::error('News Topic Map Page Error', ['error' => $e->getMessage()]);
        return redirect()->route('mk.dashboard')
            ->with('error', 'Failed to load News Topic Map page');
    }
}
public function updateSentiment(Request $request)
    {
        try {
            $projectId = $request->input('project_id');
            $docId     = $request->input('doc_id');
            $platform  = $request->input('platform', 'doc');
            $sentiment = $request->input('sentiment'); // '1', '-1', '0'
            $url       = $request->input('url', '');

            if (!$projectId || $sentiment === null) {
                return response()->json([
                    'success' => false,
                    'error'   => 'project_id dan sentiment wajib diisi',
                ], 400);
            }

            // Validasi nilai sentiment
            if (!in_array((string) $sentiment, ['1', '-1', '0'])) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Nilai sentiment tidak valid. Gunakan: 1 (Positive), -1 (Negative), 0 (Neutral)',
                ], 400);
            }

            Log::info('🎯 Update Sentiment Request', [
                'project_id' => $projectId,
                'doc_id'     => $docId,
                'platform'   => $platform,
                'sentiment'  => $sentiment,
                'url'        => $url,
            ]);

            // Panggil MK API untuk update sentiment
            // Sesuaikan method mkClient dengan yang tersedia di MediaKernelsClient kamu
            $result = $this->mkClient->updateSentiment(
                $projectId,
                $docId,
                (int) $sentiment,
                $platform
            );

            Log::info('✅ Sentiment updated', [
                'doc_id'    => $docId,
                'sentiment' => $sentiment,
                'result'    => $result,
            ]);

            return response()->json([
                'success'   => true,
                'message'   => 'Sentiment berhasil diperbarui',
                'doc_id'    => $docId,
                'sentiment' => $sentiment,
                'platform'  => $platform,
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Update Sentiment Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error'   => 'Gagal memperbarui sentiment: ' . $e->getMessage(),
            ], 500);
        }
    }
    // Di NewsController.php — tambah method ini

public function aiAnalysisData(Request $request)
{
    try {
        $projectId = (int) $request->query('project_id', 16978);
        $startDate = $request->query('start_date', now()->subDays(6)->format('Y-m-d'));
        $endDate   = $request->query('end_date', now()->format('Y-m-d'));

        if (!$projectId) {
            return response()->json(['success' => false, 'error' => 'Project ID required'], 400);
        }

        $docVolCheck = OfflineDateFallbackService::getVolumeAndChart($projectId, 'doc', $startDate, $endDate);
        $hasDocVol   = ($docVolCheck['total'] ?? 0) > 0;

        // ── 1. Fetch Articles (Live API -> DB Snapshot Fallback) ──
        $articlesRaw = [];
        try {
            $batch = $this->mkClient->articles($projectId, 'doc', $startDate, $endDate, 0, 23, 0, 100, true);
            $articlesRaw = is_array($batch) ? $batch : ($batch['data'] ?? []);
        } catch (\Throwable $e) {
            $articlesRaw = [];
        }

        if (empty($articlesRaw) && $hasDocVol) {
            $largeSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_2000', $startDate, $endDate)
                      ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'news_mentions_0_1200', $startDate, $endDate)
                      ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);

            if ($largeSnap) {
                $articlesRaw = is_array($largeSnap) ? ($largeSnap['data'] ?? $largeSnap) : [];
            }
        }

        // ── 2. Fetch Top Publishers (Live API -> DB Snapshot Fallback) ──
        $publishersRaw = [];
        try {
            $pubRes = $this->mkClient->topPublisher($projectId, $startDate, $endDate, 0, 23, 20, 'article');
            $publishersRaw = is_array($pubRes) ? ($pubRes['data'] ?? $pubRes) : [];
        } catch (\Throwable $e) {
            $publishersRaw = [];
        }

        if (empty($publishersRaw) && $hasDocVol) {
            $pubSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'top_publisher_article', $startDate, $endDate);
            if ($pubSnap) {
                $publishersRaw = is_array($pubSnap) ? ($pubSnap['data'] ?? $pubSnap) : [];
            }
        }

        // ── 3. Fetch Sentiment Media (Live API -> DB Snapshot Fallback) ──
        $sentimentRaw = [];
        try {
            $sntRes = $this->mkClient->sentimentMedia((string) $projectId, $startDate, $endDate);
            $sentimentRaw = is_array($sntRes) ? ($sntRes['data'] ?? $sntRes) : [];
        } catch (\Throwable $e) {
            $sentimentRaw = [];
        }

        if (empty($sentimentRaw) && $hasDocVol) {
            $sntSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'sentiment_by_media', $startDate, $endDate);
            if ($sntSnap) {
                $sentimentRaw = is_array($sntSnap) ? ($sntSnap['data'] ?? $sntSnap) : [];
            }
        }

        // ── 4. Fetch Word Cloud (Live API -> DB Snapshot Fallback) ──
        $wordCloudRaw = [];
        try {
            $wcRes = $this->mkClient->wordCloud($projectId, $startDate, 0, $endDate, 23, '2');
            $wordCloudRaw = is_array($wcRes) ? ($wcRes['data'] ?? $wcRes) : [];
        } catch (\Throwable $e) {
            $wordCloudRaw = [];
        }

        if (empty($wordCloudRaw) && $hasDocVol) {
            $wcSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'word_cloud', $startDate, $endDate);
            if ($wcSnap) {
                $wordCloudRaw = is_array($wcSnap) ? ($wcSnap['data'] ?? $wcSnap) : [];
            }
        }

        // ── 5. Parse articles ──
        $articles = is_array($articlesRaw) ? (isset($articlesRaw['data']) && is_array($articlesRaw['data']) ? $articlesRaw['data'] : $articlesRaw) : [];

        $sentCounts = ['positive' => 0, 'negative' => 0, 'neutral' => 0];
        $parsedArticles = [];

        foreach ($articles as $article) {
            if (!is_array($article)) continue;

            // Normalize sentiment
            $rawSent = strtolower((string) ($article['sentiment'] ?? $article['class_sentiment'] ?? $article['class_sentiment_code'] ?? '0'));
            if ($rawSent === 'pos' || $rawSent === '1' || str_contains($rawSent, 'pos') || str_contains($rawSent, 'positive')) {
                $bucket = 'positive';
            } elseif ($rawSent === 'neg' || $rawSent === '-1' || $rawSent === '2' || str_contains($rawSent, 'neg') || str_contains($rawSent, 'negative')) {
                $bucket = 'negative';
            } else {
                $bucket = 'neutral';
            }
            $sentCounts[$bucket]++;

            // Parse quotes
            $quotes = [];
            if (!empty($article['quotes']) && is_array($article['quotes'])) {
                foreach ($article['quotes'] as $q) {
                    $kutipan    = trim($q['Kutipan'] ?? $q['kutipan'] ?? $q['text'] ?? '');
                    $narasumber = trim($q['Narasumber'] ?? $q['narasumber'] ?? $q['source'] ?? $q['speaker'] ?? '');
                    if ($kutipan) {
                        $quotes[] = [
                            'text'   => \App\Services\MK\OfflineDateFallbackService::truncateClean((string) $kutipan, 200),
                            'source' => \App\Services\MK\OfflineDateFallbackService::truncateClean((string) $narasumber, 0),
                        ];
                    }
                }
            }

            $rawTitle = $article['title'] ?? $article['name'] ?? 'Untitled';
            $rawPub   = $article['publisher'] ?? $article['publisher_name'] ?? $article['hostname'] ?? $article['author_name'] ?? 'Media Berita';
            $rawDate  = $article['date_created'] ?? $article['date'] ?? $article['created_at'] ?? '';
            $rawCont  = $article['content'] ?? $article['description'] ?? $article['summary'] ?? '';

            $parsedArticles[] = [
                'title'     => \App\Services\MK\OfflineDateFallbackService::truncateClean(strip_tags((string) $rawTitle), 140),
                'publisher' => \App\Services\MK\OfflineDateFallbackService::truncateClean((string) $rawPub, 50),
                'date'      => substr((string) $rawDate, 0, 10),
                'sentiment' => $bucket,
                'content'   => \App\Services\MK\OfflineDateFallbackService::truncateClean(strip_tags((string) $rawCont), 250),
                'quotes'    => $quotes,
                'url'       => $article['url'] ?? $article['link'] ?? '',
            ];
        }

        // ── 6. Parse publishers ──
        $publishers = [];
        if (is_array($publishersRaw)) {
            $isAssoc = array_keys($publishersRaw) !== range(0, count($publishersRaw) - 1);
            if ($isAssoc) {
                $rank = 1;
                foreach ($publishersRaw as $domain => $count) {
                    if (!is_string($domain)) continue;
                    $publishers[] = [
                        'domain' => $domain,
                        'count'  => (int) $count,
                        'rank'   => $rank++,
                    ];
                    if ($rank > 20) break;
                }
            } else {
                foreach (array_slice($publishersRaw, 0, 20) as $i => $item) {
                    if (is_array($item)) {
                        $publishers[] = [
                            'domain' => $item['domain'] ?? $item['publisher'] ?? $item['name'] ?? 'Media Berita',
                            'count'  => (int) ($item['count'] ?? $item['total'] ?? 1),
                            'rank'   => $item['rank'] ?? ($i + 1),
                        ];
                    }
                }
            }
        }

        // Fallback publishers calculated from articles if still empty
        if (empty($publishers) && !empty($parsedArticles)) {
            $pubMap = [];
            foreach ($parsedArticles as $pa) {
                $p = $pa['publisher'];
                $pubMap[$p] = ($pubMap[$p] ?? 0) + 1;
            }
            arsort($pubMap);
            $r = 1;
            foreach (array_slice($pubMap, 0, 20) as $domain => $cnt) {
                $publishers[] = [
                    'domain' => $domain,
                    'count'  => $cnt,
                    'rank'   => $r++,
                ];
            }
        }

        // ── 7. Parse sentiment total (online news 'doc' first) ──
        $positive = 0; $negative = 0; $neutral = 0;
        if (isset($sentimentRaw['bymedia']['doc'])) {
            $d        = $sentimentRaw['bymedia']['doc'];
            $positive = (int) ($d['pos'] ?? 0);
            $negative = (int) ($d['neg'] ?? 0);
            $neutral  = (int) ($d['net'] ?? 0);
        } elseif (isset($sentimentRaw['doc'])) {
            $d        = $sentimentRaw['doc'];
            $positive = (int) ($d['positive'] ?? $d['pos'] ?? 0);
            $negative = (int) ($d['negative'] ?? $d['neg'] ?? 0);
            $neutral  = (int) ($d['neutral']  ?? $d['net'] ?? 0);
        } elseif (isset($sentimentRaw['pos'], $sentimentRaw['neg'], $sentimentRaw['net']) && !isset($sentimentRaw['bymedia'])) {
            $positive = (int) $sentimentRaw['pos'];
            $negative = (int) $sentimentRaw['neg'];
            $neutral  = (int) $sentimentRaw['net'];
        }

        if ($positive === 0 && $negative === 0 && $neutral === 0) {
            $docSnt = OfflineDateFallbackService::getSentimentTotals($projectId, 'doc', $startDate, $endDate);
            $positive = $docSnt['positive'];
            $negative = $docSnt['negative'];
            $neutral  = $docSnt['neutral'];
        }

        // Fallback to parsed articles counts if sentiment API & DB snapshot are both empty
        if ($positive === 0 && $negative === 0 && $neutral === 0) {
            $positive = $sentCounts['positive'];
            $negative = $sentCounts['negative'];
            $neutral  = $sentCounts['neutral'];
        }

        // ── 8. Parse word cloud — ambil top 30 ──
        $phrases = [];
        $wcRaw   = $wordCloudRaw['data']['phrases'] ?? $wordCloudRaw['phrases'] ?? $wordCloudRaw['data'] ?? $wordCloudRaw;
        if (is_array($wcRaw)) {
            $isAssoc = array_keys($wcRaw) !== range(0, count($wcRaw) - 1);
            if ($isAssoc) {
                arsort($wcRaw);
                $i = 0;
                foreach ($wcRaw as $word => $count) {
                    if (!is_string($word) && !is_numeric($word)) continue;
                    $phrases[] = "{$word}({$count})";
                    if (++$i >= 30) break;
                }
            } else {
                foreach (array_slice($wcRaw, 0, 30) as $item) {
                    if (is_array($item)) {
                        $name = $item['name'] ?? $item['topic'] ?? $item['phrase'] ?? '';
                        $count = $item['count'] ?? $item['weight'] ?? 1;
                        if ($name) {
                            $phrases[] = "{$name}({$count})";
                        }
                    }
                }
            }
        }

        // ── 9. Build dataset string untuk AI ──
        $total  = $positive + $negative + $neutral ?: 1;
        $pctPos = round($positive / $total * 100);
        $pctNeg = round($negative / $total * 100);
        $pctNeu = round($neutral  / $total * 100);

        $lines   = [];
        $lines[] = "=== DATA BERITA (ONLINE NEWS) PROJECT {$projectId} ===";
        $lines[] = "Periode: {$startDate} s/d {$endDate}";
        $lines[] = "Total Artikel: " . count($parsedArticles);
        $lines[] = "Sentimen: Positif {$pctPos}% ({$positive}) | Negatif {$pctNeg}% ({$negative}) | Netral {$pctNeu}% ({$neutral})";

        // Top Publishers
        if (!empty($publishers)) {
            $lines[] = "\n--- TOP PUBLISHERS ---";
            foreach (array_slice($publishers, 0, 15) as $i => $pub) {
                $lines[] = ($i + 1) . ". {$pub['domain']} ({$pub['count']} artikel)";
            }
        }

        // Word Cloud keywords
        if (!empty($phrases)) {
            $lines[] = "\n--- TOP KEYWORDS ---";
            $lines[] = implode(', ', $phrases);
        }

        // Separate articles by sentiment
        $negArticles = array_filter($parsedArticles, fn($a) => $a['sentiment'] === 'negative');
        $posArticles = array_filter($parsedArticles, fn($a) => $a['sentiment'] === 'positive');
        $neuArticles = array_filter($parsedArticles, fn($a) => $a['sentiment'] === 'neutral');

        // Prioritaskan negatif dulu karena biasanya lebih actionable
        $sample = array_values(array_merge(
            array_slice(array_values($negArticles), 0, 20),
            array_slice(array_values($posArticles), 0, 10),
            array_slice(array_values($neuArticles), 0,  5),
        ));

        // If sample is small, fill up from parsedArticles
        if (count($sample) < 15 && count($parsedArticles) > 0) {
            $sample = array_slice($parsedArticles, 0, 25);
        }

        $lines[] = "\n--- SAMPEL ARTIKEL (" . count($sample) . " dari " . count($parsedArticles) . ") ---";
        foreach ($sample as $i => $art) {
            $lines[] = "[" . ($i + 1) . "] \"{$art['title']}\" | {$art['publisher']} | {$art['date']} | {$art['sentiment']}";

            // Sertakan kutipan narasumber kalau ada
            foreach (array_slice($art['quotes'], 0, 2) as $q) {
                if (!empty($q['text'])) {
                    $src = !empty($q['source']) ? " — {$q['source']}" : '';
                    $lines[] = "   → \"{$q['text']}\"{$src}";
                }
            }
        }

        $lines[] = "=== AKHIR DATASET ===";

        Log::info('News aiAnalysisData', [
            'project_id'      => $projectId,
            'total_articles'  => count($parsedArticles),
            'total_publishers'=> count($publishers),
            'total_keywords'  => count($phrases),
            'sentiment'       => compact('positive', 'negative', 'neutral'),
        ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'dataset' => implode("\n", $lines),
                'summary' => [
                    'total_articles'   => count($parsedArticles),
                    'total_publishers' => count($publishers),
                    'total_keywords'   => count($phrases),
                    'sentiment'        => compact('positive', 'negative', 'neutral'),
                ],
            ],
        ]);

    } catch (\Exception $e) {
        Log::error('News aiAnalysisData error', ['error' => $e->getMessage()]);
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
}
}
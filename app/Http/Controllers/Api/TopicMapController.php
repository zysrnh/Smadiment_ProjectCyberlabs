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
            $media     = strtolower(trim((string) $request->get('media', 'all')));

            if (!$projectId) {
                return response()->json(['error' => 'project_id required'], 400);
            }

            $cacheKey = "mk:topic_map:v6:" . md5("{$projectId}_{$media}_{$startDate}_{$endDate}_{$startTime}_{$endTime}");

            $topics = Cache::remember($cacheKey, 1800, function () use ($projectId, $media, $startDate, $startTime, $endDate, $endTime) {
                // Mode khusus News (dipakai oleh News -> Topic Map): prioritaskan snapshot asli DE topic_map
                if ($media === 'doc' || $media === 'news') {
                    $newsTopics = $this->buildNewsTopicMapTopics($projectId, $startDate, $endDate);
                    $newsTopics = $this->mergeTopics($newsTopics);
                    usort($newsTopics, fn($a, $b) => $b['count'] <=> $a['count']);
                    return array_slice($newsTopics, 0, 150);
                }

                // Mode All Media (Main -> Word Cloud): pakai snapshot asli word_cloud (150 topik, #1 Subianto 3.003)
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

                $topics = $this->parseRawTopics($rawResult);
                $topics = $this->mergeTopics($topics);

                if (count($topics) < 120) {
                    $existingKeys = [];
                    foreach ($topics as $t) {
                        $existingKeys[mb_strtolower($t['name'], 'UTF-8')] = true;
                    }
                    foreach ($this->buildNewsTopicMapTopics($projectId, $startDate, $endDate) as $ft) {
                        $fk = mb_strtolower($ft['name'], 'UTF-8');
                        if (!isset($existingKeys[$fk])) {
                            $topics[] = $ft;
                            $existingKeys[$fk] = true;
                        }
                    }
                    $topics = $this->mergeTopics($topics);
                }

                usort($topics, fn($a, $b) => $b['count'] <=> $a['count']);
                return array_slice($topics, 0, 150);
            });

            return response()->json([
                'success' => true,
                'media'   => $media,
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
     * Parse raw word_cloud API or DB snapshot payloads into clean topic items.
     */
    private function parseRawTopics(mixed $rawResult): array
    {
        if (empty($rawResult) || !is_array($rawResult)) {
            return [];
        }

        $candidate = $rawResult['data']['phrases']
            ?? $rawResult['phrases']
            ?? $rawResult['data']
            ?? $rawResult;

        if (!is_array($candidate) || empty($candidate)) {
            return [];
        }

        $reservedMetaKeys = ['numrows', 'data', 'status', 'phrases', 'sites', 'error', 'message', 'success', 'total', 'code'];
        $topics = [];
        $isAssoc = array_keys($candidate) !== range(0, count($candidate) - 1);

        if ($isAssoc) {
            foreach ($candidate as $phrase => $count) {
                if (in_array(strtolower((string) $phrase), $reservedMetaKeys, true)) continue;
                if (!is_numeric($count) || (int) $count <= 0) continue;
                $clean = $this->cleanTopicWord((string) $phrase);
                if ($clean !== '') {
                    $topics[] = ['name' => $clean, 'count' => (int) $count];
                }
            }
            return $topics;
        }

        foreach ($candidate as $item) {
            if (!is_array($item)) continue;
            $rawName = $item['name'] ?? $item['phrase'] ?? $item['word'] ?? '';
            $rawCnt  = (int) ($item['count'] ?? $item['size'] ?? $item['freq'] ?? 0);
            if ($rawName === '' || $rawCnt <= 0) continue;
            if (in_array(strtolower((string) $rawName), $reservedMetaKeys, true)) continue;
            $clean = $this->cleanTopicWord((string) $rawName);
            if ($clean !== '') {
                $topics[] = ['name' => $clean, 'count' => $rawCnt];
            }
        }

        return $topics;
    }

    /**
     * Deduplicate and sum topic counts case-insensitively, preferring capitalized casing.
     */
    private function mergeTopics(array $topics): array
    {
        $merged = [];
        foreach ($topics as $t) {
            $name = $t['name'] ?? '';
            $cnt  = (int) ($t['count'] ?? 0);
            if ($name === '' || $cnt <= 0) continue;

            $key = mb_strtolower($name, 'UTF-8');
            if (!isset($merged[$key])) {
                $item = ['name' => $name, 'count' => $cnt];
                if (!empty($t['headline']))  $item['headline']  = $t['headline'];
                if (!empty($t['publisher'])) $item['publisher'] = $t['publisher'];
                if (!empty($t['date']))      $item['date']      = $t['date'];
                $merged[$key] = $item;
            } else {
                $merged[$key]['count'] += $cnt;
                if (empty($merged[$key]['headline']) && !empty($t['headline'])) {
                    $merged[$key]['headline'] = $t['headline'];
                }
                if (empty($merged[$key]['publisher']) && !empty($t['publisher'])) {
                    $merged[$key]['publisher'] = $t['publisher'];
                }
                if (empty($merged[$key]['date']) && !empty($t['date'])) {
                    $merged[$key]['date'] = $t['date'];
                }
                // Prefer non-all-lowercase spelling when merging duplicates
                if ($merged[$key]['name'] === $key && $name !== $key) {
                    $merged[$key]['name'] = $name;
                }
            }
        }
        return array_values($merged);
    }

    /**
     * Clean and filter out stopwords, mojibake emojis, shortlink codes, and noise tokens.
     */
    private function cleanTopicWord(string $phrase): string
    {
        $clean = html_entity_decode($phrase, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = preg_replace('/&[a-zA-Z0-9#]+;/', '', $clean);
        $clean = preg_replace('/<[^>]*>/', '', $clean);

        // Drop mojibake / double-encoded UTF-8 emoji sequences (e.g. ðŸ˜‚, ðŸ”¥, â ¤ï¸ ) and replacement chars
        if (preg_match('/ð(?:Ÿ|[\x{0080}-\x{02FF}])|â[^\p{L}\p{N}\s]|ï¸|Ã[\x{0080}-\x{00BF}]|\x{FFFD}/u', $clean)) {
            return '';
        }

        // Strip standard Unicode emojis & pictographs cleanly
        $clean = preg_replace('/[\p{So}\p{Cs}\x{FE0E}\x{FE0F}\x{200D}]+/u', ' ', $clean);
        $clean = preg_replace('/\s+/u', ' ', $clean);
        $clean = trim($clean, " \t\n\r\0\x0B-#@_–—,.;:!?\"'`()[]{}");

        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2 || mb_strlen($clean, 'UTF-8') > 45) {
            return '';
        }

        // Reject numeric-only, symbol-only, or pure ordinals (e.g. ke-35, ke-79)
        if (preg_match('/^[\d\W_]+$/u', $clean) || preg_match('/^(?:ke-)?\d+(?:st|nd|rd|th)?$/i', $clean)) {
            return '';
        }

        // Reject URLs/domains/handles
        if (preg_match('/^(?:https?:|www\.|t\.co|bit\.ly|youtu\.be)/i', $clean)) {
            return '';
        }

        // Reject random base62/alphanumeric shortlink hashes (e.g. AiawnOVtQD, mQapoBjjO1, GP80hDUD8G)
        if (!str_contains($clean, ' ')) {
            if (preg_match('/^(?=.{7,18}$)(?=.*[a-z])(?=.*[A-Z])(?:.*[A-Z].*[a-z].*[A-Z].*[a-z]*[A-Z]|.*\d.*[A-Za-z]|.*[A-Za-z].*\d)/', $clean)
                && !preg_match('/^[A-Z][a-z]+[A-Z]{2,}$/', $clean)) {
                return '';
            }
            // Reject 2-letter tokens unless uppercase meaningful acronym (RI, NU, TV, UU, IG, FB, YT, AI)
            if (mb_strlen($clean, 'UTF-8') === 2 && !preg_match('/^[A-Z]{2}$/', $clean)) {
                return '';
            }
        }

        // Reject ID/EN stopwords, conversational fillers, HTML entity fragments & generic verbs
        $lower = mb_strtolower($clean, 'UTF-8');
        if (in_array($lower, self::WORD_CLOUD_STOPWORDS, true)) {
            return '';
        }

        // Reject 2-letter uppercase noise like RE, RT, YG, KE, DI
        if (in_array($lower, ['re', 'rt', 'tv', 'id', 'co'], true)) {
            return '';
        }

        return $clean;
    }

    private const WORD_CLOUD_STOPWORDS = [
        // Indonesian functional words, pronouns, auxiliaries, conversational fillers
        'yang','dan','di','ke','dari','untuk','pada','dengan','ini','itu','adalah','akan','ada',
        'juga','atau','dalam','tidak','tak','bukan','jangan','sudah','udah','telah','sedang',
        'pernah','belum','bisa','dapat','mau','ingin','harus','perlu','oleh','sebagai','saat',
        'ketika','waktu','lebih','paling','sangat','banget','bgt','terlalu','sekali','tersebut',
        'bagi','antara','saja','aja','melalui','hingga','sampai','sejak','selama','nya','aku',
        'saya','gua','gue','gw','kamu','lu','lo','anda','kita','kami','mereka','dia','apa',
        'siapa','dimana','mana','kapan','mengapa','kenapa','bagaimana','gimana','berapa',
        'sebuah','suatu','setelah','sebelum','karena','sebab','namun','tetapi','tapi','jika',
        'kalau','kalo','bila','apabila','maka','bahwa','agar','supaya','biar','pun','lagi',
        'masih','hanya','cuma','atas','bawah','depan','belakang','sini','sana','situ','begitu',
        'gitu','gini','begini','seperti','kaya','kayak','semua','seluruh','setiap','tiap',
        'beberapa','banyak','sedikit','para','nih','deh','dong','sih','loh','lho','kan','ya',
        'yah','wah','oh','ah','eh','si','ni','tu','kok','tuh','kah','lah','tah','tentunya',
        'memang','pasti','biasanya','selalu','terus','langsung','menjadi','jadi','memberikan',
        'kasih','punya','lihat','tahu','tau','bilang','ngomong','kata','sebut','disebut',
        'minta','tolong','buat','bikin','cara','sendiri','sama','lain','hari','bulan','tahun',
        'minggu','kemarin','besok','tadi','nanti','sekarang','kini','rabu','senin','selasa',
        'kamis','jumat','sabtu','via','yg','dgn','utk','krn','sdh','blm','tdk','gak','ga',
        'gk','ngga','nggak','sm','dr','dlm','pd','kpd','spt','tsb','dll','dsb','dkk','notify',
        'secara','bersama','baru','baik','bang','mas','pak','malam','pagi','siang','sore',
        'fyi','barangkali','khilaf','website','text','serta','kepada','memastikan','terkait',
        'merupakan','tetap','terhadap','melakukan','sejumlah','ujar','sementara','mengatakan',
        'dilakukan','dinilai','salah','berbagai','mulai','maupun','satu','dua','tiga','empat',
        'lima','sesuai','bertemu','yakni','yaitu','pihak','diri','menjaga',
        'kesempatan','menyampaikan','disamping','tumben','klikwarta','situs','pembaca','kebutuhan',
        // English stopwords, modals, adverbs & generic noise
        'the','a','an','and','or','but','in','on','at','to','for','of','with','by','from','as',
        'is','was','are','were','be','been','being','have','has','had','do','does','did','will',
        'would','could','should','may','might','must','can','shall','this','that','these','those',
        'i','you','he','she','it','we','they','me','him','her','us','them','my','your','his',
        'its','our','their','what','which','who','whom','whose','when','where','why','how','all',
        'each','every','both','few','more','most','much','many','other','another','some','any',
        'no','not','only','own','same','so','than','too','very','just','also','now','then',
        'already','yet','still','ever','never','always','about','into','over','after','before',
        'between','through','under','above','up','down','out','off','here','there','because',
        'since','while','if','unless','until','hell','deepest','root','issues',
        // Technical / HTML entity noise
        'http','https','www','com','net','org','html','php','quot','amp','nbsp','ndash','mdash',
        'rsquo','ldquo','rdquo','lsquo','hellip','raquo','laquo','apos',
    ];

    /**
     * Bangun daftar topik khusus Online News (dipakai untuk mode News -> Topic Map):
     * prioritaskan snapshot asli news_word_cloud_2 yang bersih, lalu artikel doc jika snapshot belum ada.
     */
    private function buildNewsTopicMapTopics(int $projectId, string $startDate, string $endDate): array
    {
        // 1. Prioritaskan snapshot asli DroneEmprit News Topic Map (news|topic_map)
        $tmSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'topic_map', $startDate, $endDate);
        if (is_array($tmSnap) && !empty($tmSnap)) {
            $clusters = $tmSnap['data'] ?? $tmSnap;
            if (is_array($clusters)) {
                $out = [];
                foreach ($clusters as $c) {
                    if (!is_array($c)) continue;
                    $name = trim((string) ($c['cluster'] ?? $c['name'] ?? $c['topic'] ?? ''));
                    $cnt  = (int) ($c['count'] ?? $c['num_articles'] ?? $c['size'] ?? 0);
                    if ($name === '' || $cnt <= 0) continue;
                    $out[] = [
                        'name'      => $this->repairUtf8Text($name),
                        'count'     => $cnt,
                        'headline'  => !empty($c['headline']) ? $this->repairUtf8Text((string) $c['headline']) : '',
                        'publisher' => (string) ($c['publisher'] ?? ''),
                        'date'      => (string) ($c['date'] ?? ''),
                    ];
                }
                if (!empty($out)) {
                    return $out;
                }
            }
        }

        // 2. Coba live MediaKernels /topic_map/ jika tersedia (untuk bulan di luar snapshot DB)
        try {
            $liveTm = $this->mkClient->topicMap((string) $projectId, 'doc', $startDate, $endDate, 0, 23);
            $parsedLive = $this->parseRawTopics($liveTm);
            if (!empty($parsedLive)) {
                ProjectApiSnapshot::storeSnapshot($projectId, 'news', 'topic_map', $startDate, $endDate, $parsedLive);
                return $parsedLive;
            }
        } catch (\Throwable $e) {
            // Silent fallback to word_cloud snapshot if API offline
        }

        $newsWcSnap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_2', $startDate, $endDate)
                   ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_0', $startDate, $endDate)
                   ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_1', $startDate, $endDate);

        if (is_array($newsWcSnap) && !empty($newsWcSnap)) {
            $parsed = $this->parseRawTopics($newsWcSnap);
            if (!empty($parsed)) {
                return $parsed;
            }
        }

        $freq = [];
        $chunkRows = ProjectApiSnapshot::where('project_id', $projectId)
            ->where('media', 'doc')
            ->where('endpoint_key', 'like', 'articles_doc_all_%')
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->orderByRaw("CASE WHEN start_date = ? AND end_date = ? THEN 0 ELSE 1 END", [$startDate, $endDate])
            ->orderBy('synced_at', 'desc')
            ->limit(15)
            ->get(['payload']);

        $seenUrls = [];
        $parsedArticles = 0;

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
                if ($dedup !== '' && isset($seenUrls[$dedup])) continue;
                if ($dedup !== '') $seenUrls[$dedup] = true;

                $title = $this->repairUtf8Text(strip_tags((string) ($art['title'] ?? '')));
                $body  = $this->repairUtf8Text(strip_tags((string) ($art['summary'] ?? $art['content'] ?? '')));
                $this->accumulateTextWords($title, 3, $freq);
                if ($body !== '') {
                    $this->accumulateTextWords(mb_substr($body, 0, 400, 'UTF-8'), 1, $freq);
                }

                $parsedArticles++;
                if ($parsedArticles >= 1200) break 2;
            }
        }

        return array_values($freq);
    }

    /**
     * Kumpulkan topik & hashtag lintas seluruh platform (News, X, FB, IG, YouTube, TikTok) untuk Main Word Cloud.
     */
    private function collectCrossPlatformTopics(int $projectId, string $startDate, string $endDate): array
    {
        $topics = [];

        // 1. Online News (articles + news_word_cloud)
        $newsArt = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'doc', 'articles_doc_all_0', $startDate, $endDate);
        if (is_array($newsArt)) {
            $rows = $newsArt['data'] ?? $newsArt;
            if (is_array($rows)) {
                $topics = array_merge($topics, $this->extractKeywordsFromRows(array_slice($rows, 0, 200), 2));
            }
        }

        // 2. Top Hashtags lintas channel: ambil 1 snapshot utama per platform agar tidak double-count
        $hashtagChannelGroups = [
            [['twit', 'top_hashtags'], ['twitter', 'top_hashtags'], ['all', 'top_hashtags']],
            [['fb', 'top_hashtags'], ['facebook', 'top_hashtags']],
            [['ig', 'top_hashtags'], ['instagram', 'top_hashtags']],
            [['tiktok', 'trending_topics'], ['tiktok', 'top_hashtags']],
            [['youtube', 'top_hashtags']],
        ];
        foreach ($hashtagChannelGroups as $candidates) {
            $snap = null;
            foreach ($candidates as [$m, $ep]) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $m, $ep, $startDate, $endDate);
                if (is_array($snap) && !empty($snap)) break;
            }
            if (!is_array($snap)) continue;
            $items = $snap['hashtags'] ?? $snap['data']['hashtags'] ?? $snap['data'] ?? $snap;
            if (!is_array($items)) continue;
            foreach ($items as $h) {
                if (!is_array($h)) continue;
                $rawTag = $h['hashtag'] ?? $h['tag'] ?? $h['name'] ?? '';
                $count  = (int) ($h['mention'] ?? $h['count'] ?? $h['size'] ?? 0);
                $clean  = $this->cleanTopicWord((string) $rawTag);
                if ($clean === '' || $count <= 0) continue;

                $readable = $this->humanizeHashtag($clean);
                if (!str_contains($readable, ' ') && (mb_strlen($readable, 'UTF-8') > 18 || preg_match('/\d/', $readable))) {
                    continue;
                }
                $topics[] = ['name' => $readable, 'count' => $count];
            }
        }

        // 3. Extract kata & hashtag dari 1 snapshot top posts per platform sosmed (X, FB, IG, YT, TikTok)
        $postChannelGroups = [
            [2, [['twit', 'most_retweets'], ['twit', 'most_status']]],
            [2, [['fb', 'fb_top_status_fblike_100'], ['facebook', 'fb_top_status_postbylike_0_300']]],
            [2, [['instagram', 'ig_top_status_postbylike_100'], ['instagram', 'ig_top_status_postbylike_0_300']]],
            [3, [['youtube', 'ytb_top_status_100'], ['youtube', 'ytb_top_status_postbyview_0_300']]],
            [3, [['tiktok', 'tiktok_top_status_postbylike_100'], ['tiktok', 'tiktok_top_status_postbylike_0_300']]],
        ];
        foreach ($postChannelGroups as [$weight, $candidates]) {
            $snap = null;
            foreach ($candidates as [$m, $ep]) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $m, $ep, $startDate, $endDate);
                if (is_array($snap) && !empty($snap)) break;
            }
            if (!is_array($snap)) continue;
            $rows = $snap['posts'] ?? $snap['data']['data'] ?? $snap['data'] ?? $snap;
            if (is_array($rows) && !empty($rows)) {
                $topics = array_merge($topics, $this->extractKeywordsFromRows(array_slice($rows, 0, 120), $weight));
            }
        }

        return $topics;
    }

    /**
     * Ekstrak kata bersih dan hashtag dari daftar post/artikel untuk pengayaan Word Cloud.
     */
    private function extractKeywordsFromRows(array $rows, int $weight = 1): array
    {
        $freq = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $title = $this->repairUtf8Text(strip_tags((string) ($row['title'] ?? '')));
            $body  = $this->repairUtf8Text(strip_tags((string) ($row['content'] ?? $row['caption'] ?? $row['desc'] ?? '')));
            if ($title !== '') {
                $this->accumulateTextWords($title, $weight * 2, $freq);
            }
            if ($body !== '') {
                $this->accumulateTextWords(mb_substr($body, 0, 350, 'UTF-8'), $weight, $freq);
            }
        }
        return array_values($freq);
    }

    /**
     * Tokenisasi teks menjadi kata topik bersih dengan bobot frekuensi tertentu.
     *
     * @param array<string, array{name:string, count:int}> $freq
     */
    private function accumulateTextWords(string $text, int $weight, array &$freq): void
    {
        if ($text === '' || $weight <= 0) return;

        $text = preg_replace('/https?:\/\/\S+/i', ' ', $text) ?? $text;
        $text = preg_replace('/@[A-Za-z0-9_.]+/', ' ', $text) ?? $text;
        $tokens = preg_split('/[\s,.;:!?()\[\]{}"\'\/\\\\|<>+=*~`]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens)) return;

        foreach ($tokens as $tok) {
            $raw = ltrim($tok, '#');
            if ($raw === '') continue;
            $clean = $this->cleanTopicWord($raw);
            if ($clean === '') continue;

            // Normalisasi kapitalisasi ringan agar tidak pecah antara huruf kecil/kapital
            if ($clean === mb_strtolower($clean, 'UTF-8')) {
                $clean = mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
            }
            $key = mb_strtolower($clean, 'UTF-8');
            if (!isset($freq[$key])) {
                $freq[$key] = ['name' => $clean, 'count' => $weight];
            } else {
                $freq[$key]['count'] += $weight;
                if ($freq[$key]['name'] === $key && $clean !== $key) {
                    $freq[$key]['name'] = $clean;
                }
            }
        }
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
     * Repair double-encoded UTF-8 mojibake (ISO-8859-1 / Windows-1252) and strip C1 control artifacts cleanly.
     */
    private function repairUtf8Text(string $text): string
    {
        if ($text === '') return '';

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/aEUR(?:TM|tm|oe|ld|rd|ls|rs|["\'~-])?/u', ' ', $text) ?? $text;

        // Recover double-encoded UTF-8 sequences (e.g. â\x80\x94 -> —, â€” -> —, â€™ -> ’)
        if (preg_match('/(?:Ã[\x{0080}-\x{00BF}]|â[\x{0080}-\x{024F}\x{2018}-\x{2022}\x{20AC}\x{2122}]|Â[\x{0080}-\x{00BF}\s])/u', $text)) {
            $fixed = preg_replace_callback(
                '/(?:Ã[\x{0080}-\x{00BF}]|â[\x{0080}-\x{00BF}\x{2018}-\x{2022}\x{20AC}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2122}]|Â[\x{0080}-\x{00BF}])+/u',
                function (array $m): string {
                    $chunk = $m[0];
                    if (preg_match('/[\x{0080}-\x{009F}]/u', $chunk)) {
                        $decoded = @mb_convert_encoding($chunk, 'ISO-8859-1', 'UTF-8');
                    } else {
                        $decoded = @mb_convert_encoding($chunk, 'Windows-1252', 'UTF-8');
                    }
                    if (is_string($decoded) && $decoded !== '' && mb_check_encoding($decoded, 'UTF-8') && !preg_match('/[\x{0080}-\x{009F}]/u', $decoded)) {
                        return $decoded;
                    }
                    return $chunk;
                },
                $text
            );
            if (is_string($fixed)) {
                $text = $fixed;
            }
        }

        // Literal fallbacks if partial truncation left common markers
        $text = strtr($text, [
            "â\u{0080}\u{0094}" => '—',
            "â\u{0080}\u{0093}" => '–',
            "â\u{0080}\u{0099}" => "'",
            "â\u{0080}\u{0098}" => "'",
            "â\u{0080}\u{009C}" => '"',
            "â\u{0080}\u{009D}" => '"',
            "â\u{0080}\u{00A6}" => '...',
            'â€¼ï¸' => '!!',
            'â€¼'   => '!!',
            'ï¸'    => '',
            'â€”'   => '—',
            'â€“'   => '–',
            'â€™'   => "'",
            'â€˜'   => "'",
            'â€œ'   => '"',
            'â€'    => '"',
            'â€¦'   => '...',
            'Â '    => ' ',
        ]);

        // Strip lingering broken 4-byte/3-byte emoji fragments (e.g. ðµð¸, ð®ð©, ð­ð¥º, â¤, orphan ð / â) & C1 control chars
        $text = preg_replace('/ð[\x{0080}-\x{02FF}\x{2000}-\x{206F}\x{0178}]*/u', '', $text) ?? $text;
        $text = preg_replace('/â(?:[\x{0080}-\x{00BF}\x{0152}-\x{0178}\x{2018}-\x{203A}\x{20AC}]+|(?=$|\s|[^\p{L}]))/u', '', $text) ?? $text;
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}\x{FFFD}]+/u', '', $text) ?? $text;
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Detect human-readable platform label from a normalized snapshot row or media key.
     */
    private function detectRowPlatformLabel(array $row, string $fallbackMedia = ''): string
    {
        $platRaw = strtolower((string) ($row['_platform'] ?? $row['media_type'] ?? $row['tcode'] ?? ''));
        $docId   = strtolower((string) ($row['docid'] ?? $row['id'] ?? ''));
        $url     = strtolower((string) ($row['url'] ?? $row['link'] ?? ''));
        $fbMedia = strtolower($fallbackMedia);
        $mtId    = (string) ($row['media_type_id'] ?? '');

        if ($platRaw === 'tw' || $platRaw === 'twit' || $platRaw === 'twitter' || $platRaw === 'x' || str_starts_with($docId, 'tw-') || str_contains($url, 'twitter.com/') || str_contains($url, 'x.com/')) {
            return 'X (Twitter)';
        }
        if ($platRaw === 'fb' || $platRaw === 'facebook' || str_starts_with($docId, 'fb-') || str_contains($url, 'facebook.com/')) {
            return 'Facebook';
        }
        if ($platRaw === 'ig' || $platRaw === 'instagram' || str_starts_with($docId, 'in-') || str_starts_with($docId, 'ig-') || str_contains($url, 'instagram.com/')) {
            return 'Instagram';
        }
        if ($platRaw === 'yt' || $platRaw === 'ytb' || $platRaw === 'youtube' || str_starts_with($docId, 'yt-') || str_contains($url, 'youtube.com/') || str_contains($url, 'youtu.be/')) {
            return 'YouTube';
        }
        if ($platRaw === 'tt' || $platRaw === 'tiktok' || str_starts_with($docId, 'tt-') || str_starts_with($docId, 'tiktok-') || str_contains($url, 'tiktok.com/')) {
            return 'TikTok';
        }

        if (in_array($fbMedia, ['tw', 'twit', 'twitter', 'x'], true)) return 'X (Twitter)';
        if (in_array($fbMedia, ['fb', 'facebook'], true)) return 'Facebook';
        if (in_array($fbMedia, ['ig', 'instagram'], true)) return 'Instagram';
        if (in_array($fbMedia, ['yt', 'ytb', 'youtube'], true)) return 'YouTube';
        if (in_array($fbMedia, ['tt', 'tiktok'], true)) return 'TikTok';

        if ($mtId === '5') return 'X (Twitter)';
        if ($mtId === '4') return 'Facebook';
        if ($mtId === '16') return 'Instagram';
        if ($mtId === '13') return 'YouTube';
        if ($mtId === '20') return 'TikTok';

        return 'News';
    }

    /**
     * Format clean, non-duplicated title and word-boundary-safe snippet for drawer cards.
     *
     * @return array{0: string, 1: string}
     */
    private function formatTitleAndSnippet(string $title, string $body, string $keyword): array
    {
        $wordTrunc = static function (string $s, int $max): string {
            $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
            if (mb_strlen($s, 'UTF-8') <= $max) return $s;
            $cut = mb_substr($s, 0, $max, 'UTF-8');
            $clean = preg_replace('/\s+\S*$/u', '', $cut) ?? $cut;
            return ($clean !== '' ? $clean : $cut) . '…';
        };

        $body = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);

        if ($title !== '') {
            if ($body === '') return [$title, ''];
            $headNorm = mb_strtolower(mb_substr($title, 0, 45, 'UTF-8'), 'UTF-8');
            $bodyNorm = mb_strtolower(mb_substr($body, 0, 45, 'UTF-8'), 'UTF-8');
            if ($headNorm === $bodyNorm) {
                $len = mb_strlen($title, 'UTF-8');
                if (mb_strlen($body, 'UTF-8') <= $len + 15) {
                    return [$title, ''];
                }
                $rest = ltrim(mb_substr($body, $len, null, 'UTF-8'), " \t\n\r.,;:-…");
                return [$title, $wordTrunc($rest, 160)];
            }
            return [$title, $wordTrunc($body, 160)];
        }

        if ($body === '') {
            return ['Konten mengenai ' . ($keyword ?: 'Isu Terkait'), ''];
        }

        if (mb_strlen($body, 'UTF-8') <= 130) {
            return [$body, ''];
        }

        $slice = mb_substr($body, 0, 125, 'UTF-8');
        $head  = preg_replace('/\s+\S*$/u', '', $slice) ?? $slice;
        if ($head === '') $head = $slice;

        $rest = trim(mb_substr($body, mb_strlen($head, 'UTF-8'), null, 'UTF-8'));
        return [$head . '…', $wordTrunc($rest, 165)];
    }

    /**
     * API Endpoint: Get Articles/Mentions matching specific topic keyword (Slide Drawer)
     */
    public function getTopicMentions(Request $request)
    {
        try {
            $projectId = (int) $request->get('project_id', 16978);
            $keyword   = trim((string) ($request->get('keyword') ?? $request->get('topic') ?? ''));
            $headline  = trim((string) $request->get('headline', ''));
            $media     = strtolower(trim((string) $request->get('media', 'all')));
            $startDate = $request->get('start_date', now()->subDays(7)->format('Y-m-d'));
            $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
            $startTime = (int) $request->get('start_time', 0);
            $endTime   = (int) $request->get('end_time',   23);

            if (!$projectId) {
                return response()->json(['error' => 'project_id required'], 400);
            }

            $cacheKey = "mk:topic_mentions:v7:" . md5("{$projectId}_{$media}_{$keyword}_{$headline}_{$startDate}_{$endDate}_{$startTime}_{$endTime}");

            $result = Cache::remember($cacheKey, 900, function () use ($projectId, $media, $keyword, $headline, $startDate, $endDate, $startTime, $endTime) {
                $kwLower = mb_strtolower($keyword, 'UTF-8');
                $hlPrefix = mb_strtolower(trim((string) preg_replace('/\s*[-|]\s*[^-|]+$/', '', $headline)), 'UTF-8');
                $hlPrefix = mb_substr($hlPrefix, 0, 32, 'UTF-8');
                $seen    = [];
                $buckets = [
                    'News'        => [],
                    'X (Twitter)' => [],
                    'Facebook'    => [],
                    'Instagram'   => [],
                    'YouTube'     => [],
                    'TikTok'      => [],
                ];

                $newsOnly = ($media === 'doc' || $media === 'news');

                // Build exact word/phrase boundary variants (handles e.g. "Bank Indonesia (BI)" or short codes "DEN")
                $kwVariants = [];
                if ($kwLower !== '') {
                    $baseNoParen = trim((string) preg_replace('/\s*\([^)]*\)/', '', $kwLower));
                    if ($baseNoParen !== '') $kwVariants[] = $baseNoParen;
                    if (preg_match_all('/\(([^)]+)\)/', $kwLower, $pm)) {
                        foreach ($pm[1] as $alias) {
                            $alias = trim($alias);
                            if (mb_strlen($alias, 'UTF-8') >= 2) $kwVariants[] = $alias;
                        }
                    }
                    if (!in_array($kwLower, $kwVariants, true)) $kwVariants[] = $kwLower;
                }
                $matchesKeyword = static function (string $text) use ($kwVariants): bool {
                    if (empty($kwVariants)) return true;
                    foreach ($kwVariants as $v) {
                        $pat = '/(?<![\p{L}\p{N}_])' . preg_quote($v, '/') . '(?![\p{L}\p{N}_])/iu';
                        if (preg_match($pat, $text)) return true;
                    }
                    return false;
                };

                $buildRow = function (array $art, string $hintMedia = '') use ($keyword, $kwLower, $hlPrefix, $newsOnly, $matchesKeyword, &$seen): ?array {
                    $platLabel = $this->detectRowPlatformLabel($art, $hintMedia);
                    if ($newsOnly && $platLabel !== 'News') {
                        return null;
                    }

                    $au = is_string($art['author'] ?? null)
                        ? (json_decode($art['author'], true) ?: [])
                        : (is_array($art['author'] ?? null) ? $art['author'] : []);

                    $rawPub = $art['publisher_name']
                        ?? $art['publisher']
                        ?? $art['author_name']
                        ?? $art['author_scr_name']
                        ?? ($au['name'] ?? $au['scr_name'] ?? null)
                        ?? $art['contentJson']['from']['name']
                        ?? $art['channel_title']
                        ?? ($platLabel === 'News' ? 'Media Berita' : null);
                    if (is_array($rawPub)) {
                        $rawPub = $rawPub['scr_name'] ?? $rawPub['nickname'] ?? $rawPub['unique_id'] ?? $rawPub['username'] ?? $rawPub['name'] ?? null;
                    }
                    if ($rawPub === null && isset($art['name']) && mb_strlen((string) $art['name'], 'UTF-8') <= 60) {
                        $rawPub = $art['name'];
                    }
                    $pub = $this->repairUtf8Text(strip_tags((string) ($rawPub ?? '')));
                    if ($pub === '' || mb_strlen($pub, 'UTF-8') > 55 || str_starts_with(strtolower($pub), 'http')) {
                        $pub = $platLabel === 'News' ? 'Media Berita' : $platLabel;
                    }

                    $rawTitle = (string) ($art['title'] ?? '');
                    if (str_contains($rawTitle, '<b>')) {
                        $rawTitle = preg_replace('/^\s*<b>.*?<\/b>\s*/', '', $rawTitle) ?? $rawTitle;
                    }
                    $title = $this->repairUtf8Text(strip_tags($rawTitle));
                    $body  = $this->repairUtf8Text(strip_tags((string) ($art['content'] ?? $art['caption'] ?? $art['desc'] ?? '')));

                    $titleLow = mb_strtolower($title, 'UTF-8');
                    $haystack = mb_strtolower($title . ' ' . $body, 'UTF-8');
                    $headlineMatch = ($hlPrefix !== '' && mb_strlen($hlPrefix, 'UTF-8') >= 12 && str_contains($titleLow, $hlPrefix));
                    if (!$headlineMatch && $kwLower !== '' && !$matchesKeyword($haystack)) {
                        return null;
                    }
                    $titleMatch = $headlineMatch || ($kwLower !== '' && $matchesKeyword($titleLow));

                    [$displayTitle, $displaySnippet] = $this->formatTitleAndSnippet($title, $body, $keyword);

                    $dedupKey = strtolower($platLabel . '|' . mb_substr($displayTitle, 0, 70));
                    if (isset($seen[$dedupKey])) {
                        return null;
                    }
                    $seen[$dedupKey] = true;

                    $date = (string) ($art['date_created'] ?? $art['date'] ?? $art['created_at'] ?? '');
                    $url  = trim((string) ($art['url'] ?? $art['link'] ?? ''));

                    // Bangun URL asli X/YouTube jika snapshot tidak menyertakan url eksplisit
                    if ($url === '' || $url === '#') {
                        $subId = (string) ($art['sub_id'] ?? '');
                        $rawId = (string) ($art['docid'] ?? $art['id'] ?? '');
                        if ($platLabel === 'X (Twitter)') {
                            $twId = preg_match('/^\d{15,20}$/', $subId) ? $subId : (str_starts_with($rawId, 'tw-') ? substr($rawId, 3) : '');
                            $scr  = trim((string) ($art['author_scr_name'] ?? ($au['scr_name'] ?? $art['name'] ?? '')), '@ ');
                            if ($twId !== '' && $scr !== '') {
                                $url = "https://x.com/{$scr}/status/{$twId}";
                            }
                        } elseif ($platLabel === 'YouTube') {
                            $ytId = $subId !== '' ? $subId : (str_starts_with($rawId, 'yt-') ? substr($rawId, 3) : '');
                            if ($ytId !== '') {
                                $url = "https://www.youtube.com/watch?v={$ytId}";
                            }
                        }
                    }

                    if (empty($url) || $url === '#' || str_starts_with($url, 'javascript:') || str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
                        $searchQuery = urlencode($displayTitle . ($pub !== 'Media Berita' ? ' ' . $pub : ''));
                        $url = "https://www.google.com/search?q={$searchQuery}";
                    }

                    $rawSnt = strtolower((string) ($art['sentiment_str'] ?? $art['sentiment'] ?? $art['class_sentiment'] ?? 'neutral'));
                    $sentiment = 'neutral';
                    if ($rawSnt === '1' || str_contains($rawSnt, 'pos')) $sentiment = 'positive';
                    elseif ($rawSnt === '-1' || str_contains($rawSnt, 'neg')) $sentiment = 'negative';

                    return [
                        'title'          => $displayTitle,
                        'publisher'      => $pub,
                        'platform'       => $platLabel,
                        'date'           => $date,
                        'url'            => $url,
                        'sentiment'      => $sentiment,
                        'snippet'        => $displaySnippet,
                        'headline_match' => $headlineMatch ? 1 : 0,
                        'title_match'    => $titleMatch ? 1 : 0,
                    ];
                };

                $collectIntoBuckets = function (array $rows, string $hintMedia, int $bucketLimit) use (&$buckets, $buildRow): void {
                    foreach ($rows as $row) {
                        if (!is_array($row)) continue;
                        $item = $buildRow($row, $hintMedia);
                        if ($item === null) continue;
                        $plat = $item['platform'];
                        if (!isset($buckets[$plat])) {
                            $buckets[$plat] = [];
                        }
                        if (count($buckets[$plat]) < $bucketLimit) {
                            $buckets[$plat][] = $item;
                        }
                    }
                };

                // 1. News source (Live / Snapshot)
                $newsArticles = [];
                try {
                    $raw = $this->vault->remember(
                        $projectId,
                        'doc',
                        'articles_doc_all_0',
                        $startDate,
                        $endDate,
                        function () use ($projectId, $startDate, $endDate, $startTime, $endTime) {
                            return $this->mkClient->articles($projectId, 'doc', $startDate, $endDate, $startTime, $endTime, 0, 100, true);
                        },
                        1800
                    );
                    $newsArticles = is_array($raw) ? ($raw['data'] ?? $raw) : [];
                } catch (\Throwable $e) {
                    $newsArticles = [];
                }

                $newsCap = $newsOnly ? 300 : 15;
                if (is_array($newsArticles) && !empty($newsArticles)) {
                    $collectIntoBuckets($newsArticles, 'doc', $newsCap);
                }

                if ($newsOnly) {
                    $docChunks = ProjectApiSnapshot::where('project_id', $projectId)
                        ->where('media', 'doc')
                        ->where('endpoint_key', 'like', 'articles_doc_all_%')
                        ->where('start_date', '<=', $endDate)
                        ->where('end_date', '>=', $startDate)
                        ->orderByRaw('CASE WHEN start_date = ? AND end_date = ? THEN 0 ELSE 1 END', [$startDate, $endDate])
                        ->orderBy('synced_at', 'desc')
                        ->limit(65)
                        ->get(['payload']);

                    // Pass 1: selalu tangkap dulu chunk yang mengandung headline exact DE agar artikel utama tampil #1
                    if ($hlPrefix !== '' && mb_strlen($hlPrefix, 'UTF-8') >= 12) {
                        foreach ($docChunks as $dc) {
                            if (stripos((string) $dc->payload, $hlPrefix) === false) continue;
                            $p = json_decode((string) $dc->payload, true);
                            $rows = is_array($p) ? ($p['data'] ?? $p) : [];
                            if (is_array($rows)) {
                                $collectIntoBuckets($rows, 'doc', $newsCap);
                            }
                        }
                    }

                    // Pass 2: kumpulkan artikel terkait lainnya sampai batas $newsCap
                    foreach ($docChunks as $dc) {
                        if (count($buckets['News']) >= $newsCap) break;
                        $p = json_decode((string) $dc->payload, true);
                        $rows = is_array($p) ? ($p['data'] ?? $p) : [];
                        if (is_array($rows)) {
                            $collectIntoBuckets($rows, 'doc', $newsCap);
                        }
                    }
                    // Prioritize exact headline match first, then direct title match
                    usort($buckets['News'], fn($a, $b) =>
                        (($b['headline_match'] ?? 0) <=> ($a['headline_match'] ?? 0))
                        ?: (($b['title_match'] ?? 0) <=> ($a['title_match'] ?? 0))
                    );
                }

                // 2. Social media sources untuk Main Word Cloud (scan tiap platform terpisah agar tidak tertutup News)
                if (!$newsOnly) {
                    $platformQueries = [
                        'X (Twitter)' => ['media' => ['twit', 'twitter'], 'keys' => ['most_retweets', 'most_status'], 'cap' => 15],
                        'Facebook'    => ['media' => ['fb', 'facebook'], 'keys' => ['fb_top_status_fblike_100', 'fb_top_status_postbylike_0_300', 'fb_top_status_fblike_0_300'], 'cap' => 12],
                        'Instagram'   => ['media' => ['instagram', 'ig'], 'keys' => ['ig_top_status_postbylike_100', 'ig_top_status_postbylike_0_300'], 'cap' => 12],
                        'YouTube'     => ['media' => ['youtube'], 'keys' => ['ytb_top_status_100', 'ytb_top_status_postbyview_0_300', 'ytb_top_status_postbylike_0_300'], 'cap' => 10],
                        'TikTok'      => ['media' => ['tiktok'], 'keys' => ['tiktok_top_status_postbylike_100', 'tiktok_top_status_postbylike_0_300', 'most_viewed_posts_postbyview'], 'cap' => 10],
                    ];

                    foreach ($platformQueries as $platName => $cfg) {
                        $snapRows = ProjectApiSnapshot::where('project_id', $projectId)
                            ->whereIn('media', $cfg['media'])
                            ->whereIn('endpoint_key', $cfg['keys'])
                            ->where('start_date', '<=', $endDate)
                            ->where('end_date', '>=', $startDate)
                            ->orderBy('synced_at', 'desc')
                            ->limit(6)
                            ->get(['media', 'payload']);

                        foreach ($snapRows as $sr) {
                            if ($kwLower !== '' && stripos((string) $sr->payload, $keyword) === false) continue;
                            $p = json_decode((string) $sr->payload, true);
                            $rows = is_array($p) ? ($p['posts'] ?? $p['data']['data'] ?? $p['data'] ?? $p) : [];
                            if (is_array($rows)) {
                                $collectIntoBuckets($rows, (string) $sr->media, $cfg['cap']);
                            }
                            if (count($buckets[$platName]) >= $cfg['cap']) break;
                        }
                    }

                    // Tambahan dari news_mentions_0_* (berisi campuran FB/IG/TT/X/News) jika ada bucket yang masih kurang
                    $nmRows = ProjectApiSnapshot::where('project_id', $projectId)
                        ->whereIn('endpoint_key', ['news_mentions_0_1200', 'news_mentions_0_2000', 'news_mentions_0_500'])
                        ->where('start_date', '<=', $endDate)
                        ->where('end_date', '>=', $startDate)
                        ->orderBy('synced_at', 'desc')
                        ->limit(4)
                        ->get(['media', 'payload']);

                    foreach ($nmRows as $nm) {
                        if ($kwLower !== '' && stripos((string) $nm->payload, $keyword) === false) continue;
                        $p = json_decode((string) $nm->payload, true);
                        $rows = is_array($p) ? ($p['data'] ?? $p) : [];
                        if (is_array($rows)) {
                            $collectIntoBuckets($rows, '', 12);
                        }
                    }
                }

                // Gabungkan secara berimbang (interleave round-robin) hingga maks 35 konten
                $matched = [];
                if ($newsOnly) {
                    $matched = array_slice($buckets['News'], 0, 60);
                } else {
                    $quotas = [
                        'News'        => 8,
                        'X (Twitter)' => 8,
                        'Facebook'    => 6,
                        'Instagram'   => 6,
                        'YouTube'     => 4,
                        'TikTok'      => 4,
                    ];

                    // Ambil jatah seimbang dulu secara round-robin agar semua platform langsung terlihat di atas
                    $cursors = array_fill_keys(array_keys($buckets), 0);
                    while (count($matched) < 35) {
                        $addedInPass = false;
                        foreach ($quotas as $plat => $qMax) {
                            $idx = $cursors[$plat];
                            if ($idx < $qMax && isset($buckets[$plat][$idx])) {
                                $matched[] = $buckets[$plat][$idx];
                                $cursors[$plat]++;
                                $addedInPass = true;
                                if (count($matched) >= 35) break;
                            }
                        }
                        if (!$addedInPass) break;
                    }

                    // Jika masih < 35, isi sisa slot dari platform mana saja yang masih punya cadangan
                    if (count($matched) < 35) {
                        foreach ($buckets as $plat => $list) {
                            while (isset($list[$cursors[$plat]]) && count($matched) < 35) {
                                $matched[] = $list[$cursors[$plat]];
                                $cursors[$plat]++;
                            }
                        }
                    }
                }

                return [
                    'keyword' => $keyword,
                    'media'   => $media,
                    'total'   => count($matched),
                    'items'   => $matched,
                ];
            });

            return response()->json([
                'success' => true,
                'keyword' => $result['keyword'],
                'media'   => $result['media'] ?? $media,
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
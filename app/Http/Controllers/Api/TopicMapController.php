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

            $fromLiveApi = false;
            $rawResult = $this->vault->remember(
                $projectId,
                'all',
                'word_cloud',
                $startDate,
                $endDate,
                function () use ($projectId, $startDate, $startTime, $endDate, $endTime, &$fromLiveApi) {
                    $resp = $this->mkClient->wordCloud(
                        $projectId,
                        $startDate,
                        $startTime,
                        $endDate,
                        $endTime
                    );
                    $phrases = $resp['data']['phrases'] ?? $resp['phrases'] ?? [];
                    if (!empty($phrases)) {
                        $fromLiveApi = true;
                        return $phrases;
                    }
                    return null;
                },
                1800
            );

            $topics = $this->parseRawTopics($rawResult);

            // Deduplicate cleaned primary topics before checking density
            $topics = $this->mergeTopics($topics);

            // Enrich with authentic News word_cloud (and clean short hashtags only if still sparse < 40)
            if (count($topics) < 120) {
                $existingKeys = [];
                foreach ($topics as $t) {
                    $existingKeys[mb_strtolower($t['name'], 'UTF-8')] = true;
                }
                foreach ($this->generateTopicMapFallback($projectId, $startDate, $endDate, count($topics)) as $ft) {
                    $fk = mb_strtolower($ft['name'], 'UTF-8');
                    if (!isset($existingKeys[$fk])) {
                        $topics[] = $ft;
                        $existingKeys[$fk] = true;
                    }
                }
            }

            $topics = $this->mergeTopics($topics);

            // Sort by count descending and keep top 150 clean topics
            usort($topics, fn($a, $b) => $b['count'] <=> $a['count']);
            $topics = array_slice($topics, 0, 150);

            // Auto-persist ONLY when freshly fetched from live upstream API (never overwrite DB from cache/fallback/merge)
            if ($fromLiveApi && !empty($topics)) {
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
                $merged[$key] = ['name' => $name, 'count' => $cnt];
            } else {
                $merged[$key]['count'] += $cnt;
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
     * Generate authentic topic frequencies strictly from real database snapshots (no scaling or hardcoded words).
     */
    private function generateTopicMapFallback(int $projectId, string $startDate, string $endDate, int $primaryCount = 0): array
    {
        $topics = [];

        // 1. Real Drone Emprit news word_cloud phrases (e.g. news_word_cloud_2 / news_word_cloud_0 / news_word_cloud_1)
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

        // 2. Supplement readable short hashtags ONLY if combined topic count is still very sparse (< 50)
        if ($primaryCount + count($topics) < 50) {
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
                        if ($clean === '' || $count <= 0) continue;

                        $readable = $this->humanizeHashtag($clean);
                        // Skip long spaceless campaign slogans (e.g. 1150TPPdiSumutdiPHKMassal) that belong in Top Hashtags
                        if (!str_contains($readable, ' ') && (mb_strlen($readable, 'UTF-8') > 18 || preg_match('/\d/', $readable))) {
                            continue;
                        }
                        $topics[] = [
                            'name'  => $readable,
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
     * Repair double-encoded UTF-8 mojibake (ISO-8859-1 / Windows-1252) and strip C1 control artifacts cleanly.
     */
    private function repairUtf8Text(string $text): string
    {
        if ($text === '') return '';

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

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
        $raw = strtolower((string) ($row['media_type'] ?? $row['tcode'] ?? $fallbackMedia));
        $mtId = (string) ($row['media_type_id'] ?? '');
        $docId = strtolower((string) ($row['docid'] ?? $row['id'] ?? ''));

        if ($mtId === '5' || str_contains($raw, 'tw') || $raw === 'x' || str_starts_with($docId, 'tw-')) return 'X (Twitter)';
        if ($mtId === '4' || str_contains($raw, 'fb') || str_contains($raw, 'facebook') || str_starts_with($docId, 'fb-')) return 'Facebook';
        if ($mtId === '16' || str_contains($raw, 'ig') || str_contains($raw, 'instagram') || str_starts_with($docId, 'in-')) return 'Instagram';
        if ($mtId === '13' || str_contains($raw, 'yt') || str_contains($raw, 'youtube') || str_starts_with($docId, 'yt-')) return 'YouTube';
        if ($mtId === '20' || str_contains($raw, 'tt') || str_contains($raw, 'tiktok') || str_starts_with($docId, 'tt-')) return 'TikTok';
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
            $keyword   = trim((string) $request->get('keyword', ''));
            $startDate = $request->get('start_date', now()->subDays(7)->format('Y-m-d'));
            $endDate   = $request->get('end_date',   now()->format('Y-m-d'));
            $startTime = (int) $request->get('start_time', 0);
            $endTime   = (int) $request->get('end_time',   23);

            if (!$projectId) {
                return response()->json(['error' => 'project_id required'], 400);
            }

            $cacheKey = "mk:topic_mentions:v2:" . md5("{$projectId}_{$keyword}_{$startDate}_{$endDate}_{$startTime}_{$endTime}");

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

                // 2. Fallback to news_mentions snapshot in DB if primary doc empty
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
                $seen    = [];

                $scanRows = function (array $rows, string $hintMedia = '') use ($keyword, $kwLower, &$matched, &$seen): void {
                    foreach ($rows as $art) {
                        if (!is_array($art)) continue;

                        $platLabel = $this->detectRowPlatformLabel($art, $hintMedia);
                        $rawPub = $art['publisher_name']
                            ?? $art['publisher']
                            ?? $art['author_name']
                            ?? $art['author_scr_name']
                            ?? $art['contentJson']['from']['name']
                            ?? $art['author']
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

                        $haystack = mb_strtolower($title . ' ' . $body . ' ' . $pub, 'UTF-8');
                        if ($kwLower !== '' && !str_contains($haystack, $kwLower)) continue;

                        [$displayTitle, $displaySnippet] = $this->formatTitleAndSnippet($title, $body, $keyword);

                        $dedupKey = strtolower($platLabel . '|' . mb_substr($displayTitle, 0, 70));
                        if (isset($seen[$dedupKey])) continue;
                        $seen[$dedupKey] = true;

                        $date = (string) ($art['date_created'] ?? $art['date'] ?? $art['created_at'] ?? '');
                        $url  = trim((string) ($art['url'] ?? $art['link'] ?? ''));
                        if (empty($url) || $url === '#' || str_starts_with($url, 'javascript:') || str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
                            $searchQuery = urlencode($displayTitle . ($pub !== 'Media Berita' ? ' ' . $pub : ''));
                            $url = "https://www.google.com/search?q={$searchQuery}";
                        }

                        $rawSnt = strtolower((string) ($art['sentiment_str'] ?? $art['sentiment'] ?? $art['class_sentiment'] ?? 'neutral'));
                        $sentiment = 'neutral';
                        if ($rawSnt === '1' || str_contains($rawSnt, 'pos')) $sentiment = 'positive';
                        elseif ($rawSnt === '-1' || str_contains($rawSnt, 'neg')) $sentiment = 'negative';

                        $matched[] = [
                            'title'     => $displayTitle,
                            'publisher' => $pub,
                            'platform'  => $platLabel,
                            'date'      => $date,
                            'url'       => $url,
                            'sentiment' => $sentiment,
                            'snippet'   => $displaySnippet,
                        ];
                        if (count($matched) >= 35) return;
                    }
                };

                $scanRows(is_array($articles) ? $articles : [], 'doc');

                // Scan ALL overlapping DB snapshots (including daily most_retweets / fb / ig / news_mentions) if needed
                if (count($matched) < 12) {
                    $snapRows = ProjectApiSnapshot::where('project_id', $projectId)
                        ->whereIn('endpoint_key', [
                            'news_mentions_0_1200',
                            'news_mentions_0_500',
                            'articles_doc_all_0',
                            'most_retweets',
                            'fb_top_status_fblike_100',
                            'fb_top_status_postbylike_0_300',
                            'fb_top_status_fblike_0_300',
                            'ig_top_status_postbylike_100',
                            'ytb_top_status_100',
                            'tiktok_top_status_postbylike_100',
                        ])
                        ->where('start_date', '<=', $endDate)
                        ->where('end_date', '>=', $startDate)
                        ->orderBy('synced_at', 'desc')
                        ->limit(250)
                        ->get(['media', 'payload']);

                    foreach ($snapRows as $sr) {
                        if ($kwLower !== '' && stripos((string) $sr->payload, $keyword) === false) {
                            continue;
                        }
                        $p = json_decode((string) $sr->payload, true);
                        $rows = $p['posts'] ?? $p['data']['data'] ?? $p['data'] ?? $p;
                        if (is_array($rows)) {
                            $scanRows($rows, (string) $sr->media);
                        }
                        if (count($matched) >= 35) break;
                    }
                }

                return [
                    'keyword' => $keyword,
                    'total'   => count($matched),
                    'items'   => $matched,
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
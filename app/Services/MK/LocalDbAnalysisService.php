<?php

namespace App\Services\MK;

use App\Models\ProjectApiSnapshot;
use App\Models\ProjectDailySentiment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pure local database intelligence engine replacing external Gemini calls.
 * Reads authentic metrics, sentiment, trends, hashtags, word-clouds, and real post/article
 * evidence directly from SQLite snapshots and daily sentiments. Zero synthetic quotes.
 */
class LocalDbAnalysisService
{
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'ini', 'itu', 'adalah',
        'atau', 'juga', 'dalam', 'akan', 'tidak', 'ada', 'sudah', 'bisa', 'oleh', 'sebagai',
        'karena', 'agar', 'saat', 'lebih', 'masih', 'hanya', 'kita', 'kami', 'mereka', 'anda',
        'saya', 'aku', 'dia', 'apa', 'siapa', 'bagaimana', 'kenapa', 'mengapa', 'kapan', 'dimana',
        'tolong', 'jelaskan', 'analisis', 'analisa', 'buatkan', 'berikan', 'lihat', 'cari', 'tentang',
        'soal', 'data', 'bulan', 'hari', 'minggu', 'tahun', 'platform', 'semua', 'secara', 'lengkap',
        'prabowo', 'presiden', 'indonesia', 'the', 'and', 'for', 'with', 'from', 'that', 'this',
    ];

    public function handleProxyRequest(Request $request, string $defaultPlatform = 'All Platform'): JsonResponse
    {
        $messages = $request->input('messages', []);
        if (!is_array($messages) || empty($messages)) {
            return response()->json(['error' => 'Messages tidak boleh kosong'], 400);
        }

        $system    = (string) $request->input('system', '');
        $promptKey = trim((string) $request->input('prompt_key', ''));

        [$cleanPrompt, $hasImage] = $this->extractUserPrompt($messages);
        if ($cleanPrompt === '' && !$hasImage) {
            return response()->json(['error' => 'Pesan tidak boleh kosong'], 400);
        }

        $projectId = (int) ($this->reqParam($request, 'project_id') ?: $this->extractMeta($system, 'Project ID') ?: 16978);
        $platform  = trim((string) ($this->reqParam($request, 'platform') ?: $this->extractMeta($system, 'Platform') ?: $defaultPlatform));

        [$parsedStart, $parsedEnd] = $this->extractDatesFromSystem($system);
        $startDate = $this->sanitizeDate((string) ($this->reqParam($request, 'start_date') ?: $parsedStart ?: now()->startOfMonth()->format('Y-m-d')));
        $endDate   = $this->sanitizeDate((string) ($this->reqParam($request, 'end_date') ?: $parsedEnd ?: now()->format('Y-m-d')));
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $rawJsonData = $request->isJson() ? $request->json('raw_dataset') : $request->input('raw_dataset');
        $rawDataset = is_array($rawJsonData) ? $rawJsonData : [];
        $ctx = $this->loadDbContext($projectId, $platform, $startDate, $endDate, $rawDataset);

        if ($promptKey === '') {
            $promptKey = $this->inferPromptKey($cleanPrompt);
        }

        $maxTokens = min(8192, max(256, (int) $request->input('max_tokens', 4096)));
        $openAiRes = $this->tryOpenAiWithDataset($messages, $system, $ctx, $cleanPrompt, $maxTokens);
        if ($openAiRes !== null) {
            return response()->json([
                'content' => [['type' => 'text', 'text' => $openAiRes['text']]],
                'model'   => $openAiRes['model'],
                'source'  => 'openai',
            ]);
        }

        $markdown = $promptKey !== ''
            ? $this->renderPresetReport($promptKey, $ctx)
            : $this->renderFreeFormAnswer($cleanPrompt, $ctx);

        if ($hasImage) {
            $markdown .= "\n\n> *Catatan Mode DB Lokal: lampiran gambar tidak diproses dengan Vision AI eksternal; analisis di atas disusun murni dari dataset database pada periode terkait.*";
        }

        return response()->json([
            'content' => [['type' => 'text', 'text' => $markdown]],
            'model'   => 'smadiment-local-db',
            'source'  => 'local-db',
        ]);
    }

    /**
     * Attempt OpenAI Chat Completions grounded on the real DB dataset when OPENAI_API_KEY is configured.
     * Returns null immediately if no key is configured or on any upstream failure so local DB fallback runs seamlessly.
     *
     * @return array{text: string, model: string}|null
     */
    private function tryOpenAiWithDataset(
        array $messages,
        string $system,
        array $ctx,
        string $cleanPrompt,
        int $maxTokens
    ): ?array {
        $apiKey = trim((string) config('services.openai.key', ''));
        if ($apiKey === '') {
            return null;
        }

        $model   = trim((string) config('services.openai.model', 'gpt-4o-mini')) ?: 'gpt-4o-mini';
        $baseUrl = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
        $timeout = max(5, (int) config('services.openai.timeout', 45));

        $datasetContext = $this->buildDatasetContextForLlm($ctx);
        $systemContent  = trim($system . "\n\n"
            . "ATURAN GROUNDING DATASET:\n"
            . "- Gunakan HANYA fakta, angka, tren, topik, tagar, dan sampel konten dari dataset database Smadiment di bawah ini.\n"
            . "- Jika data periode bernilai 0 mentions atau kata kunci tidak ada dalam arsip, sampaikan secara jujur tanpa mengarang angka atau kutipan.\n\n"
            . $datasetContext);

        $openAiMessages = [['role' => 'system', 'content' => $systemContent]];
        foreach ($this->convertMessagesToOpenAi($messages, $cleanPrompt) as $m) {
            $openAiMessages[] = $m;
        }

        try {
            $resp = Http::withToken($apiKey)
                ->timeout($timeout)
                ->acceptJson()
                ->post("{$baseUrl}/chat/completions", [
                    'model'       => $model,
                    'messages'    => $openAiMessages,
                    'max_tokens'  => $maxTokens,
                    'temperature' => 0.3,
                ]);

            if (!$resp->successful()) {
                Log::warning('OpenAI analysis returned non-2xx, falling back to local DB', [
                    'status' => $resp->status(),
                ]);
                return null;
            }

            $data = $resp->json();
            $text = trim((string) data_get($data, 'choices.0.message.content', ''));
            if ($text === '') {
                Log::warning('OpenAI analysis returned empty message content, falling back to local DB');
                return null;
            }

            return [
                'text'  => $text,
                'model' => (string) data_get($data, 'model', $model),
            ];
        } catch (\Throwable $e) {
            Log::warning('OpenAI analysis request failed, falling back to local DB', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Format chat history (including optional base64 images) for OpenAI Chat Completions.
     */
    private function convertMessagesToOpenAi(array $messages, string $cleanPrompt): array
    {
        $slice = array_slice($messages, -16);
        $out   = [];

        foreach ($slice as $msg) {
            if (!is_array($msg)) continue;
            $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $c    = $msg['content'] ?? '';

            if (is_array($c)) {
                $parts = [];
                foreach ($c as $block) {
                    if (!is_array($block)) continue;
                    $type = $block['type'] ?? '';
                    if ($type === 'text' && !empty($block['text'])) {
                        $txt = preg_replace('/\n{1,2}===\s*[A-Z0-9 _\/-]*DATASET\s*===[\s\S]*$/u', '', (string) $block['text']) ?? (string) $block['text'];
                        $parts[] = ['type' => 'text', 'text' => trim($txt)];
                    } elseif ($type === 'image' && !empty($block['source']['data'])) {
                        $mime = $block['source']['media_type'] ?? 'image/png';
                        $b64  = $block['source']['data'];
                        $parts[] = [
                            'type'      => 'image_url',
                            'image_url' => ['url' => "data:{$mime};base64,{$b64}"],
                        ];
                    }
                }
                if (!empty($parts)) {
                    $out[] = ['role' => $role, 'content' => $parts];
                }
                continue;
            }

            $txt = preg_replace('/\n{1,2}===\s*[A-Z0-9 _\/-]*DATASET\s*===[\s\S]*$/u', '', (string) $c) ?? (string) $c;
            $txt = trim($txt);
            if ($txt !== '') {
                $out[] = ['role' => $role, 'content' => $txt];
            }
        }

        if (empty($out) && $cleanPrompt !== '') {
            $out[] = ['role' => 'user', 'content' => $cleanPrompt];
        }

        return $out;
    }

    /**
     * Build a compact, authoritative SQLite dataset summary + top evidence items for ChatGPT context.
     */
    private function buildDatasetContextForLlm(array $ctx): string
    {
        $lines = [
            '=== DATASET DATABASE SMADIMENT ===',
            "Project ID: {$ctx['project_id']} | Platform: {$ctx['platform_label']} | Periode: {$ctx['start_date']} s/d {$ctx['end_date']} ({$ctx['days_count']} hari)",
            "Total Mentions: " . $this->fmt($ctx['total_mentions'])
            . " | Positif: {$ctx['pct_pos']}% (" . $this->fmt($ctx['positive']) . ")"
            . " | Negatif: {$ctx['pct_neg']}% (" . $this->fmt($ctx['negative']) . ")"
            . " | Netral: {$ctx['pct_neu']}% (" . $this->fmt($ctx['neutral']) . ")"
            . " | Net Sentiment: {$ctx['net_sentiment']}%",
            "Puncak Volume Harian: {$ctx['peak_day']['date']} (" . $this->fmt($ctx['peak_day']['total']) . " mentions) | Puncak Negatif: {$ctx['peak_neg_day']['date']} (" . $this->fmt($ctx['peak_neg_day']['neg']) . " negatif)",
        ];

        if (!empty($ctx['platforms'])) {
            $platLines = [];
            foreach ($ctx['platforms'] as $p) {
                $platLines[] = "{$p['label']}: " . $this->fmt($p['count']) . " ({$p['share']}%, Pos {$p['pos_pct']}% / Neg {$p['neg_pct']}%)";
            }
            $lines[] = 'Breakdown Platform: ' . implode('; ', $platLines);
        }

        if (!empty($ctx['topics'])) {
            $tp = array_map(fn($t) => "{$t['name']}({$t['appearances']}x" . ($t['volume'] > 0 ? ", vol " . $this->fmt($t['volume']) : '') . ")", array_slice($ctx['topics'], 0, 10));
            $lines[] = 'Top Trending Topics: ' . implode(', ', $tp);
        }

        if (!empty($ctx['hashtags'])) {
            $ht = array_map(fn($h) => "{$h['tag']}(" . $this->fmt($h['count']) . ")", array_slice($ctx['hashtags'], 0, 10));
            $lines[] = 'Top Hashtags: ' . implode(', ', $ht);
        }

        if (!empty($ctx['keywords'])) {
            $kw = [];
            foreach (array_slice($ctx['keywords'], 0, 15, true) as $w => $c) {
                $kw[] = "{$w}(" . $this->fmt((int) $c) . ")";
            }
            $lines[] = 'Top Keywords: ' . implode(', ', $kw);
        }

        if (!empty($ctx['items'])) {
            $lines[] = 'Sampel Konten DB Asli (' . min(15, count($ctx['items'])) . ' teratas):';
            foreach (array_slice($ctx['items'], 0, 15) as $idx => $it) {
                $lines[] = '[' . ($idx + 1) . "] [{$it['platform_label']}|{$it['date']}|{$it['sentiment']}] {$it['author']} (eng {$it['eng']}): {$it['text']}";
            }
        }

        $lines[] = '=== END DATASET ===';
        return implode("\n", $lines);
    }

    private function extractUserPrompt(array $messages): array
    {
        $lastText = '';
        $hasImage = false;
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            $msg = $messages[$i] ?? null;
            if (!is_array($msg) || ($msg['role'] ?? '') !== 'user') continue;
            $c = $msg['content'] ?? '';
            if (is_array($c)) {
                $parts = [];
                foreach ($c as $block) {
                    if (!is_array($block)) continue;
                    if (($block['type'] ?? '') === 'text' && !empty($block['text'])) {
                        $parts[] = (string) $block['text'];
                    } elseif (($block['type'] ?? '') === 'image') {
                        $hasImage = true;
                    }
                }
                $lastText = implode("\n", $parts);
            } else {
                $lastText = (string) $c;
            }
            break;
        }

        // Strip injected raw dataset blocks from client prompt before intent/keyword parsing
        $clean = preg_replace('/\n{1,2}===\s*[A-Z0-9 _\/-]*DATASET\s*===[\s\S]*$/u', '', $lastText) ?? $lastText;
        $clean = preg_replace('/\n{1,2}Project ID:\s*\d+,\s*Platform:.*$/u', '', $clean) ?? $clean;

        return [trim($clean), $hasImage];
    }

    private function extractMeta(string $system, string $key): string
    {
        if ($system !== '' && preg_match('/^-\s*' . preg_quote($key, '/') . '\s*:\s*(.+)$/mi', $system, $m)) {
            $val = trim($m[1]);
            return trim(preg_replace('/\s*\([^)]*\)$/', '', $val) ?? $val);
        }
        return '';
    }

    private function extractDatesFromSystem(string $system): array
    {
        if (preg_match('/(\d{4}-\d{2}-\d{2})\s*(?:s\/d|to|[-–])\s*(\d{4}-\d{2}-\d{2})/i', $system, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', ''];
    }

    private function sanitizeDate(string $val): string
    {
        try {
            return Carbon::parse($val)->format('Y-m-d');
        } catch (\Throwable) {
            return now()->format('Y-m-d');
        }
    }

    private function normalizePlatformSlug(string $platform): string
    {
        $low = strtolower(trim($platform));
        if ($low === '' || str_contains($low, 'all')) return 'all';
        if (str_contains($low, 'news') || $low === 'doc') return 'doc';
        if (str_contains($low, 'twitter') || str_contains($low, 'twit') || $low === 'x') return 'twitter';
        if (str_contains($low, 'facebook') || $low === 'fb') return 'facebook';
        if (str_contains($low, 'instagram') || $low === 'ig') return 'instagram';
        if (str_contains($low, 'youtube') || $low === 'yt' || $low === 'ytb') return 'youtube';
        if (str_contains($low, 'tiktok') || $low === 'tt') return 'tiktok';
        return 'all';
    }

    private function platformLabel(string $slug): string
    {
        return match ($slug) {
            'doc'       => 'Online News',
            'twitter'   => 'X (Twitter)',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'youtube'   => 'YouTube',
            'tiktok'    => 'TikTok',
            default     => 'All Platform',
        };
    }

    public function loadDbContext(int $projectId, string $platformName, string $sDate, string $eDate, array $rawData = []): array
    {
        $slug = $this->normalizePlatformSlug($platformName);
        $label = $slug === 'all' ? 'All Platform' : $this->platformLabel($slug);

        // 1. Official daily volume & sentiment series
        $dailyRows = ProjectDailySentiment::where('project_id', $projectId)
            ->whereBetween('date', [$sDate, $eDate])
            ->orderBy('date', 'asc')
            ->get();

        $dailySeries = [];
        $peakDay = ['date' => '-', 'total' => 0, 'pos' => 0, 'neg' => 0, 'neu' => 0];
        $peakNegDay = ['date' => '-', 'neg' => 0, 'total' => 0];
        $activeDays = 0;

        foreach ($dailyRows as $r) {
            $d = $r->date instanceof Carbon ? $r->date->format('Y-m-d') : substr((string) $r->date, 0, 10);
            $tot = (int) $r->total;
            $pos = (int) $r->positive;
            $neg = (int) $r->negative;
            $neu = (int) $r->neutral;
            if ($tot > 0) $activeDays++;
            $dailySeries[] = compact('d', 'tot', 'pos', 'neg', 'neu');
            if ($tot > $peakDay['total']) {
                $peakDay = ['date' => $d, 'total' => $tot, 'pos' => $pos, 'neg' => $neg, 'neu' => $neu];
            }
            if ($neg > $peakNegDay['neg']) {
                $peakNegDay = ['date' => $d, 'neg' => $neg, 'total' => $tot];
            }
        }

        // Half-period trajectory (first half vs second half)
        $nDays = count($dailySeries);
        $halfGrowthPct = null;
        if ($nDays >= 4) {
            $mid = (int) floor($nDays / 2);
            $sumH1 = array_sum(array_column(array_slice($dailySeries, 0, $mid), 'tot'));
            $sumH2 = array_sum(array_column(array_slice($dailySeries, $mid), 'tot'));
            if ($sumH1 > 0) {
                $halfGrowthPct = round(($sumH2 - $sumH1) / $sumH1 * 100, 1);
            }
        }

        // 2. Per-platform breakdown + sentiment breakdown
        $platAgg = OfflineDateFallbackService::aggregateMentionByPlatform($projectId, $sDate, $eDate);
        $sntAgg  = OfflineDateFallbackService::aggregateSentimentMedia($projectId, $sDate, $eDate);

        $sntByKey = [];
        foreach ($sntAgg['by_media'] ?? [] as $bm) {
            $sntByKey[$bm['key']] = $bm;
        }

        $platforms = [];
        $grandVol  = (int) ($platAgg['grand_total'] ?? 0);
        foreach ($platAgg['platforms'] ?? [] as $p) {
            $k = $p['media'];
            $cnt = (int) $p['count'];
            $snt = $sntByKey[$k] ?? ['pos' => 0, 'neg' => 0, 'neu' => 0];
            $pTotSnt = max(1, $snt['pos'] + $snt['neg'] + $snt['neu']);
            $platforms[$k] = [
                'key'     => $k,
                'label'   => $p['label'],
                'count'   => $cnt,
                'share'   => $grandVol > 0 ? round($cnt / $grandVol * 100, 1) : 0.0,
                'pos'     => (int) $snt['pos'],
                'neg'     => (int) $snt['neg'],
                'neu'     => (int) $snt['neu'],
                'pos_pct' => round($snt['pos'] / $pTotSnt * 100, 1),
                'neg_pct' => round($snt['neg'] / $pTotSnt * 100, 1),
                'neu_pct' => round($snt['neu'] / $pTotSnt * 100, 1),
            ];
        }

        // Scope KPI numbers strictly to selected platform (or All Platform totals)
        if ($slug === 'all') {
            $totalPos = (int) $dailyRows->sum('positive');
            $totalNeg = (int) $dailyRows->sum('negative');
            $totalNeu = (int) $dailyRows->sum('neutral');
            $totalMentions = max((int) $dailyRows->sum('total'), $grandVol, $totalPos + $totalNeg + $totalNeu);
            if ($totalPos + $totalNeg + $totalNeu === 0 && !empty($sntAgg['totals'])) {
                $totalPos = (int) ($sntAgg['totals']['pos'] ?? 0);
                $totalNeg = (int) ($sntAgg['totals']['neg'] ?? 0);
                $totalNeu = (int) ($sntAgg['totals']['neu'] ?? 0);
            }
        } else {
            $pStat = $platforms[$slug] ?? null;
            $totalPos = (int) ($pStat['pos'] ?? 0);
            $totalNeg = (int) ($pStat['neg'] ?? 0);
            $totalNeu = (int) ($pStat['neu'] ?? 0);
            $totalMentions = max((int) ($pStat['count'] ?? 0), $totalPos + $totalNeg + $totalNeu);
        }

        $sntDenom = max(1, $totalPos + $totalNeg + $totalNeu);
        $pctPos = ($totalPos + $totalNeg + $totalNeu) > 0 ? round($totalPos / $sntDenom * 100, 1) : 0.0;
        $pctNeg = ($totalPos + $totalNeg + $totalNeu) > 0 ? round($totalNeg / $sntDenom * 100, 1) : 0.0;
        $pctNeu = ($totalPos + $totalNeg + $totalNeu) > 0 ? round($totalNeu / $sntDenom * 100, 1) : 0.0;
        $netSnt = ($totalPos + $totalNeg + $totalNeu) > 0 ? round(($totalPos - $totalNeg) / $sntDenom * 100, 1) : 0.0;

        // 3. Trending Topics, Hashtags & Word Cloud
        $topics   = $this->loadTopics($sDate, $eDate);
        $hashtags = $this->loadHashtags($projectId, $sDate, $eDate);
        $keywords = $this->loadWordCloud($projectId, $slug, $sDate, $eDate);

        // 4. Real items (posts / articles) strictly matching requested platform & date range
        $items = $this->collectRealItems($projectId, $slug, $sDate, $eDate, $rawData['dataset'] ?? []);
        $topEngaged = $items;
        usort($topEngaged, fn($a, $b) => $b['eng'] <=> $a['eng']);

        $negItems = array_values(array_filter($topEngaged, fn($it) => $it['sentiment'] === 'negative'));
        $posItems = array_values(array_filter($topEngaged, fn($it) => $it['sentiment'] === 'positive'));
        $neuItems = array_values(array_filter($topEngaged, fn($it) => $it['sentiment'] === 'neutral'));

        // Fallback sorting if negative/positive items also exist in full list by count
        $authorsMap = [];
        foreach ($items as $it) {
            $ak = $it['author'] . '|' . $it['platform'];
            if (!isset($authorsMap[$ak])) {
                $authorsMap[$ak] = [
                    'author'   => $it['author'],
                    'platform' => $it['platform_label'],
                    'count'    => 0,
                    'eng'      => 0,
                    'pos'      => 0,
                    'neg'      => 0,
                    'neu'      => 0,
                ];
            }
            $authorsMap[$ak]['count']++;
            $authorsMap[$ak]['eng'] += $it['eng'];
            if ($it['sentiment'] === 'positive') $authorsMap[$ak]['pos']++;
            elseif ($it['sentiment'] === 'negative') $authorsMap[$ak]['neg']++;
            else $authorsMap[$ak]['neu']++;
        }
        $topAuthors = array_values($authorsMap);
        usort($topAuthors, fn($a, $b) => ($b['eng'] <=> $a['eng']) ?: ($b['count'] <=> $a['count']));

        // Fallback keywords extracted directly from real DB text if word_cloud snapshot absent (e.g. Nov/Dec)
        if (empty($keywords) && !empty($items)) {
            $keywords = $this->extractKeywordsFromItems($items);
        }

        $issues = $this->deriveIssueClusters($topics, $hashtags, $keywords, $items);

        return [
            'project_id'      => $projectId,
            'platform_slug'   => $slug,
            'platform_label'  => $label,
            'start_date'      => $sDate,
            'end_date'        => $eDate,
            'days_count'      => max(1, Carbon::parse($sDate)->diffInDays(Carbon::parse($eDate)) + 1),
            'active_days'     => $activeDays,
            'total_mentions'  => $totalMentions,
            'positive'        => $totalPos,
            'negative'        => $totalNeg,
            'neutral'         => $totalNeu,
            'pct_pos'         => $pctPos,
            'pct_neg'         => $pctNeg,
            'pct_neu'         => $pctNeu,
            'net_sentiment'   => $netSnt,
            'peak_day'        => $peakDay,
            'peak_neg_day'    => $peakNegDay,
            'half_growth_pct' => $halfGrowthPct,
            'platforms'       => $platforms,
            'topics'          => $topics,
            'hashtags'        => $hashtags,
            'keywords'        => $keywords,
            'issues'          => $issues,
            'items'           => $topEngaged,
            'neg_items'       => $negItems,
            'pos_items'       => $posItems,
            'neu_items'       => $neuItems,
            'top_authors'     => array_slice($topAuthors, 0, 10),
        ];
    }

    private function loadTopics(string $sDate, string $eDate, int $limit = 10): array
    {
        $snap = ProjectApiSnapshot::findSnapshotForQuery(0, 'twitter', 'trending_topics_Indonesia', $sDate, $eDate);
        if (!is_array($snap) || empty($snap)) return [];

        $first = reset($snap);
        $rows = [];
        if (is_array($first) && isset($first['data']) && is_array($first['data'])) {
            foreach ($snap as $period) {
                foreach ($period['data'] ?? [] as $t) {
                    if (is_array($t)) $rows[] = $t;
                }
            }
        } else {
            $rows = $snap['data'] ?? (array_is_list($snap) ? $snap : []);
        }

        $acc = [];
        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $name = OfflineDateFallbackService::truncateClean((string) ($r['name'] ?? $r['title'] ?? $r['topic'] ?? ''), 60);
            if ($name === '') continue;
            $k = strtolower($name);
            $vol = (int) ($r['tweet_volume_i'] ?? $r['volume'] ?? $r['total'] ?? $r['count'] ?? 0);
            if (!isset($acc[$k])) $acc[$k] = ['name' => $name, 'volume' => 0, 'appearances' => 0];
            $acc[$k]['volume'] += $vol;
            $acc[$k]['appearances'] += (int) ($r['appearances'] ?? 1);
        }
        $list = array_values($acc);
        usort($list, fn($a, $b) => ($b['volume'] <=> $a['volume']) ?: ($b['appearances'] <=> $a['appearances']));
        return array_slice($list, 0, $limit);
    }

    private function loadHashtags(int $projectId, string $sDate, string $eDate, int $limit = 12): array
    {
        $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'top_hashtags', $sDate, $eDate)
             ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'twit', 'top_hashtags', $sDate, $eDate);
        if (!is_array($snap) || empty($snap)) return [];

        $raw = $snap['data']['hashtags'] ?? $snap['data'] ?? (array_is_list($snap) ? $snap : []);
        $acc = [];
        foreach (is_array($raw) ? $raw : [] as $it) {
            if (!is_array($it)) continue;
            $name = ltrim(trim((string) ($it['name'] ?? $it['hashtag'] ?? $it['tag'] ?? '')), '#');
            $cnt  = (int) ($it['size'] ?? $it['mention'] ?? $it['count'] ?? $it['y'] ?? 0);
            if ($name === '' || $cnt === 0) continue;
            $k = strtolower($name);
            if (!isset($acc[$k])) $acc[$k] = ['tag' => '#' . $name, 'count' => 0];
            $acc[$k]['count'] += $cnt;
        }
        $out = array_values($acc);
        usort($out, fn($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($out, 0, $limit);
    }

    private function loadWordCloud(int $projectId, string $slug, string $sDate, string $eDate, int $limit = 20): array
    {
        $snap = ($slug === 'doc')
            ? (ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_2', $sDate, $eDate)
               ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'word_cloud', $sDate, $eDate))
            : (ProjectApiSnapshot::findSnapshotForQuery($projectId, 'all', 'word_cloud', $sDate, $eDate)
               ?? ProjectApiSnapshot::findSnapshotForQuery($projectId, 'news', 'news_word_cloud_2', $sDate, $eDate));

        if (!is_array($snap) || empty($snap)) return [];
        $phrases = $snap['data']['phrases'] ?? $snap['phrases'] ?? $snap;
        if (!is_array($phrases)) return [];

        $clean = [];
        foreach ($phrases as $k => $v) {
            if (is_array($v)) {
                $w = OfflineDateFallbackService::truncateClean((string) ($v['name'] ?? $v['word'] ?? $v['text'] ?? ''), 40);
                $c = (int) ($v['size'] ?? $v['count'] ?? $v['weight'] ?? 0);
                if ($w !== '' && $c > 0) $clean[$w] = ($clean[$w] ?? 0) + $c;
            } elseif (is_string($k) && is_numeric($v)) {
                $w = OfflineDateFallbackService::truncateClean($k, 40);
                if ($w !== '' && (int) $v > 0) $clean[$w] = ($clean[$w] ?? 0) + (int) $v;
            }
        }
        arsort($clean);
        return array_slice($clean, 0, $limit, true);
    }

    private function sourcesForSlug(string $slug): array
    {
        return match ($slug) {
            'doc'       => [['doc', 'articles_doc_all_0'], ['all', 'news_mentions_0_1200']],
            'twitter'   => [['twit', 'most_retweets'], ['twitter', 'most_retweets'], ['all', 'news_mentions_0_1200']],
            'facebook'  => [['fb', 'fb_top_status_fblike_100'], ['facebook', 'fb_top_status_fblike_100'], ['all', 'news_mentions_0_1200']],
            'instagram' => [['instagram', 'ig_top_status_postbylike_100'], ['ig', 'ig_top_status_postbylike_100'], ['all', 'news_mentions_0_1200']],
            'youtube'   => [['youtube', 'ytb_top_status_100'], ['yt', 'ytb_top_status_100'], ['all', 'news_mentions_0_1200']],
            'tiktok'    => [['tiktok', 'tiktok_top_status_postbylike_100'], ['tiktok', 'most_viewed_posts_postbyview'], ['all', 'news_mentions_0_1200']],
            default     => [
                ['doc', 'articles_doc_all_0'],
                ['twit', 'most_retweets'],
                ['fb', 'fb_top_status_fblike_100'],
                ['instagram', 'ig_top_status_postbylike_100'],
                ['youtube', 'ytb_top_status_100'],
                ['tiktok', 'tiktok_top_status_postbylike_100'],
                ['all', 'news_mentions_0_1200'],
            ],
        };
    }

    private function normalizeSnapshotItem(array $it, string $hintPlat, string $slug, string $sDate, string $eDate, array &$seen): ?array
    {
        $plat = $this->detectItemPlatform($it, $hintPlat);
        if ($slug !== 'all' && $plat !== $slug) return null;

        $d = substr((string) ($it['date_created'] ?? $it['date'] ?? $it['created_at'] ?? ''), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && ($d < $sDate || $d > $eDate)) {
            return null;
        }

        $author = $this->pickScalar([
            $it['author'] ?? null,
            $it['publisher_name'] ?? null,
            $it['publisher'] ?? null,
            $it['contentJson']['from']['name'] ?? null,
            $it['author_scr_name'] ?? null,
            $it['author_name'] ?? null,
            $it['channel_title'] ?? null,
            $it['hostname'] ?? null,
            $it['name'] ?? null,
        ]);
        $author = OfflineDateFallbackService::truncateClean(strip_tags($author), 60);
        if ($author === '' || str_starts_with(strtolower($author), 'http')) {
            $author = $this->pickScalar([$it['author_id'] ?? null, $it['hostname'] ?? null], 'Akun');
        }

        $rawText = $this->pickScalar([
            $it['title'] ?? null,
            $it['content'] ?? null,
            $it['caption'] ?? null,
            $it['desc'] ?? null,
            $it['body'] ?? null,
            $it['name'] ?? null,
        ]);
        if (str_contains($rawText, '<b>')) {
            $rawText = trim(preg_replace('/<b>.*?<\/b>\s*/', '', $rawText) ?? $rawText);
        }
        $text = OfflineDateFallbackService::truncateClean(strip_tags($rawText), 200);
        if ($text === '' && $author === 'Akun') return null;

        $dedup = strtolower($author . '|' . mb_substr($text, 0, 80));
        if (isset($seen[$dedup])) return null;
        $seen[$dedup] = true;

        $m = is_array($it['metrics'] ?? null) ? $it['metrics'] : [];
        $likes    = (int) ($m['likes'] ?? $it['num_likes'] ?? $it['likes'] ?? $it['fav_count'] ?? $it['digg_count'] ?? 0);
        $comments = (int) ($m['comments'] ?? $it['num_comments'] ?? $it['comments'] ?? $it['reply_cnt'] ?? $it['comment_count'] ?? 0);
        $shares   = (int) ($m['shares'] ?? $it['num_shares'] ?? $it['shares'] ?? $it['rt'] ?? $it['share_count'] ?? 0);
        $views    = (int) ($m['views'] ?? $it['view_cnt'] ?? $it['num_views_i'] ?? $it['num_views'] ?? $it['views'] ?? $it['play_count'] ?? $it['freq'] ?? 0);

        $rawSnt = strtolower($this->pickScalar([
            $it['sentiment_str'] ?? null,
            $it['sentiment_name'] ?? null,
            $it['sentiment'] ?? null,
            $it['class_sentiment'] ?? null,
        ]));
        $snt = 'neutral';
        if (str_contains($rawSnt, 'pos') || $rawSnt === '1') $snt = 'positive';
        elseif (str_contains($rawSnt, 'neg') || $rawSnt === '-1' || $rawSnt === '2') $snt = 'negative';

        return [
            'platform'       => $plat,
            'platform_label' => $this->platformLabel($plat),
            'author'         => $author,
            'text'           => $text ?: "(Konten media tanpa caption oleh {$author})",
            'date'           => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : $sDate,
            'sentiment'      => $snt,
            'likes'          => $likes,
            'comments'       => $comments,
            'shares'         => $shares,
            'views'          => $views,
            'eng'            => $likes + $comments + $shares + (int) round($views / 20),
        ];
    }

    private function collectRealItems(int $projectId, string $slug, string $sDate, string $eDate, array $clientDataset = []): array
    {
        $norm = [];
        $seen = [];

        foreach (array_slice($clientDataset, 0, 120) as $it) {
            if (!is_array($it)) continue;
            $item = $this->normalizeSnapshotItem($it, '', $slug, $sDate, $eDate, $seen);
            if ($item !== null) $norm[] = $item;
        }

        foreach ($this->sourcesForSlug($slug) as [$mKey, $epKey]) {
            $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, $epKey, $sDate, $eDate);
            if (!is_array($snap) || empty($snap)) continue;
            $rows = $snap['posts'] ?? $snap['data']['data'] ?? $snap['data'] ?? (array_is_list($snap) ? $snap : []);
            $hint = $mKey === 'all' ? '' : $this->normalizePlatformSlug($mKey);
            foreach (array_slice(is_array($rows) ? $rows : [], 0, 150) as $r) {
                if (!is_array($r)) continue;
                $item = $this->normalizeSnapshotItem($r, $hint, $slug, $sDate, $eDate, $seen);
                if ($item !== null) $norm[] = $item;
                if (count($norm) >= 240) break 2;
            }
        }

        return $norm;
    }

    private function searchDbSignalsAndItems(array $ctx, array $terms): array
    {
        $projectId = $ctx['project_id'];
        $slug      = $ctx['platform_slug'];
        $sDate     = $ctx['start_date'];
        $eDate     = $ctx['end_date'];

        $matchesTerms = static function (string $haystack) use ($terms): bool {
            $low = mb_strtolower($haystack);
            foreach ($terms as $t) {
                if (str_contains($low, $t)) return true;
            }
            return false;
        };

        // 1. Scan Trending Topics, Hashtags & Word Cloud up to 60 entries each
        $signals = [];
        foreach ($this->loadTopics($sDate, $eDate, 60) as $idx => $tp) {
            if ($matchesTerms($tp['name'])) {
                $signals[] = "**Trending Topic #" . ($idx + 1) . ":** `{$tp['name']}` (kemunculan: {$tp['appearances']}x" . ($tp['volume'] > 0 ? ", volume: " . $this->fmt($tp['volume']) : '') . ")";
            }
        }
        foreach ($this->loadHashtags($projectId, $sDate, $eDate, 60) as $idx => $ht) {
            if ($matchesTerms($ht['tag'])) {
                $signals[] = "**Top Hashtag #" . ($idx + 1) . ":** `{$ht['tag']}` (" . $this->fmt($ht['count']) . " mentions)";
            }
        }
        foreach ($this->loadWordCloud($projectId, $slug, $sDate, $eDate, 60) as $word => $cnt) {
            if ($matchesTerms((string) $word)) {
                $signals[] = "**Word Cloud:** `{$word}` (bobot/frekuensi: " . $this->fmt((int) $cnt) . ")";
            }
        }

        // 2. Search already-collected normalized items
        $matched = [];
        $seen    = [];
        foreach ($ctx['items'] as $it) {
            if ($matchesTerms($it['text'] . ' ' . $it['author'])) {
                $dedup = strtolower($it['author'] . '|' . mb_substr($it['text'], 0, 80));
                $seen[$dedup] = true;
                $matched[] = $it;
            }
        }

        // 3. Deep scan full DB snapshots without 150-row slice if needed
        if (count($matched) < 15) {
            foreach ($this->sourcesForSlug($slug) as [$mKey, $epKey]) {
                $snap = ProjectApiSnapshot::findSnapshotForQuery($projectId, $mKey, $epKey, $sDate, $eDate);
                if (!is_array($snap) || empty($snap)) continue;
                $rows = $snap['posts'] ?? $snap['data']['data'] ?? $snap['data'] ?? (array_is_list($snap) ? $snap : []);
                $hint = $mKey === 'all' ? '' : $this->normalizePlatformSlug($mKey);
                foreach (is_array($rows) ? $rows : [] as $r) {
                    if (!is_array($r)) continue;
                    $rawHay = $this->pickScalar([
                        $r['title'] ?? null,
                        $r['content'] ?? null,
                        $r['caption'] ?? null,
                        $r['desc'] ?? null,
                        $r['body'] ?? null,
                    ]) . ' ' . $this->pickScalar([
                        $r['author'] ?? null,
                        $r['publisher_name'] ?? null,
                        $r['author_scr_name'] ?? null,
                        $r['name'] ?? null,
                    ]);
                    if (!$matchesTerms($rawHay)) continue;

                    $item = $this->normalizeSnapshotItem($r, $hint, $slug, $sDate, $eDate, $seen);
                    if ($item !== null) {
                        $matched[] = $item;
                        if (count($matched) >= 30) break 2;
                    }
                }
            }
        }

        usort($matched, fn($a, $b) => $b['eng'] <=> $a['eng']);

        return [
            'signals' => $signals,
            'items'   => $matched,
        ];
    }

    private function detectItemPlatform(array $it, string $hint): string
    {
        $raw = strtolower((string) ($it['platform'] ?? $it['media_type'] ?? $it['tcode'] ?? $it['_platform'] ?? ''));
        $mtId = (string) ($it['media_type_id'] ?? '');
        $docId = strtolower((string) ($it['docid'] ?? $it['id'] ?? ''));

        if ($raw !== '' && $raw !== 'all') {
            if (str_contains($raw, 'doc') || str_contains($raw, 'news')) return 'doc';
            if (str_contains($raw, 'tw') || $raw === 'x') return 'twitter';
            if (str_contains($raw, 'fb') || str_contains($raw, 'facebook')) return 'facebook';
            if (str_contains($raw, 'ig') || str_contains($raw, 'in') || str_contains($raw, 'instagram')) return 'instagram';
            if (str_contains($raw, 'yt') || str_contains($raw, 'youtube')) return 'youtube';
            if (str_contains($raw, 'tt') || str_contains($raw, 'tiktok')) return 'tiktok';
        }
        if ($mtId === '1') return 'doc';
        if ($mtId === '4') return 'facebook';
        if ($mtId === '5') return 'twitter';
        if ($mtId === '13') return 'youtube';
        if ($mtId === '16') return 'instagram';
        if ($mtId === '20') return 'tiktok';
        if (str_starts_with($docId, 'fb-')) return 'facebook';
        if (str_starts_with($docId, 'in-') || str_starts_with($docId, 'ig-')) return 'instagram';
        if (str_starts_with($docId, 'yt-')) return 'youtube';
        if (str_starts_with($docId, 'tw-')) return 'twitter';
        if (str_starts_with($docId, 'tt-')) return 'tiktok';

        return $hint !== '' ? $hint : 'doc';
    }

    private function extractKeywordsFromItems(array $items): array
    {
        $freq = [];
        foreach ($items as $it) {
            $words = preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower($it['text'])) ?: [];
            foreach ($words as $w) {
                if (mb_strlen($w) < 4 || is_numeric($w) || in_array($w, self::STOPWORDS, true)) continue;
                $freq[$w] = ($freq[$w] ?? 0) + 1;
            }
        }
        arsort($freq);
        return array_slice($freq, 0, 18, true);
    }

    private function deriveIssueClusters(array $topics, array $hashtags, array $keywords, array $items): array
    {
        $seeds = [];
        foreach (array_slice($hashtags, 0, 6) as $h) {
            $w = ltrim($h['tag'], '#');
            if (!in_array(strtolower($w), self::STOPWORDS, true)) {
                $seeds[strtolower($w)] = ['label' => $h['tag'], 'weight' => $h['count'], 'source' => 'Hashtag'];
            }
        }
        foreach (array_slice(array_keys($keywords), 0, 10) as $kw) {
            $lk = strtolower($kw);
            if (!isset($seeds[$lk]) && !in_array($lk, self::STOPWORDS, true)) {
                $seeds[$lk] = ['label' => ucfirst($kw), 'weight' => (int) $keywords[$kw], 'source' => 'Keyword'];
            }
        }
        if (empty($seeds)) {
            foreach (array_slice($topics, 0, 5) as $t) {
                $seeds[strtolower($t['name'])] = ['label' => $t['name'], 'weight' => max(1, $t['volume']), 'source' => 'Trending'];
            }
        }

        $clusters = [];
        foreach ($seeds as $kw => $meta) {
            $matched = array_values(array_filter($items, fn($it) => stripos($it['text'], ltrim($kw, '#')) !== false || stripos($it['author'], ltrim($kw, '#')) !== false));
            $pos = count(array_filter($matched, fn($it) => $it['sentiment'] === 'positive'));
            $neg = count(array_filter($matched, fn($it) => $it['sentiment'] === 'negative'));
            $neu = count($matched) - $pos - $neg;
            $tone = $neg > $pos ? 'Negatif' : ($pos > $neg ? 'Positif' : 'Netral / Campuran');

            $clusters[] = [
                'term'     => $meta['label'],
                'source'   => $meta['source'],
                'weight'   => $meta['weight'],
                'hits'     => count($matched),
                'pos'      => $pos,
                'neg'      => $neg,
                'neu'      => $neu,
                'tone'     => $tone,
                'evidence' => $matched[0] ?? null,
            ];
            if (count($clusters) >= 5) break;
        }
        return $clusters;
    }

    private function inferPromptKey(string $prompt): string
    {
        $low = mb_strtolower($prompt);
        $patterns = [
            'butterfly_effect'              => ['butterfly effect', 'cascade mapping', 'small trigger event'],
            'isu_positif_negatif'           => ['analisis isu positif & negatif', 'sentimen positif dan negatif'],
            'isu_swot'                      => ['analisis swot', 'strengths, weaknesses'],
            'analisis_percakapan'           => ['analisis percakapan', 'dinamika percakapan'],
            'analisis_agenda_setting'       => ['agenda setting', 'agenda media'],
            'narrative_analysis'            => ['narrative analysis', 'analisis narasi'],
            'krisis_scct'                   => ['situational crisis communication', 'scct'],
            'edelman_trust'                 => ['edelman trust'],
            'framing_entman_edelman'        => ['entman', 'edelman', 'framing & trust'],
            'framing_entman'                => ['robert entman', 'framing entman'],
            'cda_fairclough'                => ['fairclough', 'critical discourse'],
            'analisis_wacana_vandijk'       => ['van dijk'],
            'analisis_wacana_wodak'         => ['wodak'],
            'pestle'                        => ['pestle'],
            'uses_gratifications'           => ['uses and gratifications', 'uses & gratifications'],
            'stakeholder_mapping'           => ['stakeholder mapping', 'pemetaan pemangku kepentingan'],
            'strategi_riding_the_wave'      => ['riding the wave'],
            'strategi_counter_narrative'    => ['counter narrative', 'counter-narrative'],
            'analisis_isu_parpol'           => ['parpol', 'partai politik'],
            'analisis_intelijen_mcdowell'   => ['mcdowell'],
            'analisis_intelijen_prunckun'   => ['prunckun'],
            'analisis_intelijen_sherman_kent' => ['sherman kent'],
            'hybrid_warfare_info_ops'       => ['hybrid warfare', 'information operations'],
            'laporan_direksi'               => ['laporan direksi', 'dewan direksi'],
            'laporan_pimpinan_kapolri'      => ['kapolri', 'keamanan & kamtibmas'],
            'laporan_presiden'              => ['laporan presiden', 'presiden ri'],
            'laporan_harian_bank'           => ['laporan harian', 'sektor perbankan'],
        ];
        foreach ($patterns as $key => $needles) {
            foreach ($needles as $n) {
                if (str_contains($low, $n)) return $key;
            }
        }
        return '';
    }

    private function fmt(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    private function cite(array $it): string
    {
        if ($it['platform'] === 'doc') {
            return "**{$it['author']}** ({$it['date']}) — *\"{$it['text']}\"*";
        }
        $engStr = $it['eng'] > 0 ? " [Likes: " . $this->fmt($it['likes']) . ", Views: " . $this->fmt($it['views']) . "]" : '';
        return "**{$it['author']}** di {$it['platform_label']} ({$it['date']}){$engStr} — *\"{$it['text']}\"*";
    }

    private function renderPresetReport(string $key, array $ctx): string
    {
        $titles = [
            'butterfly_effect'                => 'BUTTERFLY EFFECT REPORT',
            'isu_positif_negatif'             => 'ANALISIS ISU POSITIF & NEGATIF',
            'isu_swot'                        => 'ANALISIS ISU & MATRIKS SWOT',
            'analisis_percakapan'             => 'ANALISIS PERCAKAPAN DIGITAL',
            'analisis_agenda_setting'         => 'ANALISIS AGENDA SETTING MEDIA',
            'narrative_analysis'              => 'ANALISIS NARASI DOMINAN',
            'krisis_scct'                     => 'EVALUASI KRISIS (SCCT)',
            'edelman_trust'                   => 'ANALISIS KEPERCAYAAN PUBLIK (TRUST)',
            'framing_entman_edelman'          => 'ANALISIS FRAMING & KEPERCAYAAN',
            'framing_entman'                  => 'ANALISIS FRAMING (MODEL ENTMAN)',
            'cda_fairclough'                  => 'ANALISIS WACANA KRITIS (FAIRCLOUGH)',
            'analisis_wacana_vandijk'         => 'ANALISIS WACANA (MODEL VAN DIJK)',
            'analisis_wacana_wodak'           => 'ANALISIS WACANA HISTORIS (WODAK)',
            'pestle'                          => 'ANALISIS LINGKUNGAN STRATEGIS (PESTLE)',
            'uses_gratifications'             => 'ANALISIS AUDIENS (USES & GRATIFICATIONS)',
            'stakeholder_mapping'             => 'PEMETAAN STAKEHOLDER & AKTOR',
            'strategi_riding_the_wave'        => 'STRATEGI RIDING THE WAVE',
            'strategi_counter_narrative'      => 'STRATEGI COUNTER NARRATIVE',
            'analisis_isu_parpol'             => 'ANALISIS DINAMIKA ISU POLITIK & PARPOL',
            'analisis_intelijen_mcdowell'     => 'LAPORAN INTELIJEN MEDIA (MCDOWELL)',
            'analisis_intelijen_prunckun'     => 'ANALISIS INTELIJEN STRATEGIS (PRUNCKUN)',
            'analisis_intelijen_sherman_kent' => 'ESTIMASI INTELIJEN (SHERMAN KENT)',
            'hybrid_warfare_info_ops'         => 'DETEKSI ANOMALI & INFORMATION OPS',
            'laporan_direksi'                 => 'BRIEFING EKSEKUTIF DIREKSI',
            'laporan_pimpinan_kapolri'        => 'LAPORAN SITUASI KOMUNIKASI PIMPINAN',
            'laporan_presiden'                => 'EXECUTIVE BRIEFING KEPRESIDENAN',
            'laporan_harian_bank'             => 'MONITORING SENTIMEN & RISIKO REPUTASI',
        ];

        $title = $titles[$key] ?? strtoupper(str_replace('_', ' ', $key));
        $out   = [];
        $out[] = "# {$title} — {$ctx['platform_label']}";
        $out[] = "**Project:** {$ctx['project_id']} | **Periode:** {$ctx['start_date']} s/d {$ctx['end_date']} | **Sumber:** Database Lokal Smadiment";
        $out[] = '';

        // 0. Check genuinely empty periods honestly
        if ($ctx['total_mentions'] === 0 && empty($ctx['items'])) {
            $out[] = "## Ringkasan Kondisi Database";
            $out[] = "Pada periode **{$ctx['start_date']} s/d {$ctx['end_date']}**, catatan database Smadiment untuk **{$ctx['platform_label']}** bernilai **0 mentions** dan tidak memiliki item konten tersimpan.";
            $out[] = '';
            $out[] = "* **Tindakan:** Verifikasi pilihan tanggal atau buka tab platform lain yang memiliki aktivitas tercatat pada periode ini (mis. Instagram/Facebook pada Desember 2026 atau Media Sosial pada November 2026).";
            return implode("\n", $out);
        }

        // Executive Summary (always grounded in real numbers)
        $out[] = "## Executive Summary";
        $toneWord = $ctx['net_sentiment'] >= 15 ? 'didominasi sentimen positif' : ($ctx['net_sentiment'] <= -10 ? 'berada di zona tekanan negatif' : 'cenderung berimbang / terpolarisasi');
        $growthTxt = $ctx['half_growth_pct'] !== null
            ? " Volume paruh kedua periode berubah **" . ($ctx['half_growth_pct'] >= 0 ? '+' : '') . "{$ctx['half_growth_pct']}%** dibanding paruh awal."
            : '';

        $out[] = "Selama periode **{$ctx['start_date']} s/d {$ctx['end_date']}**, terpantau total **" . $this->fmt($ctx['total_mentions']) . " mentions** pada kanal **{$ctx['platform_label']}** di database Smadiment. "
               . "Secara keseluruhan percakapan {$toneWord} dengan komposisi **Positif {$ctx['pct_pos']}% (" . $this->fmt($ctx['positive']) . ")**, **Negatif {$ctx['pct_neg']}% (" . $this->fmt($ctx['negative']) . ")**, dan **Netral {$ctx['pct_neu']}% (" . $this->fmt($ctx['neutral']) . ")** (Net Sentiment: **{$ctx['net_sentiment']}%**). "
               . "Puncak aktivitas harian tercatat pada **{$ctx['peak_day']['date']}** sebanyak **" . $this->fmt($ctx['peak_day']['total']) . " mentions**, sedangkan tekanan negatif tertinggi terjadi pada **{$ctx['peak_neg_day']['date']}** (**" . $this->fmt($ctx['peak_neg_day']['neg']) . " mentions negatif**).{$growthTxt}";
        $out[] = '';

        // Core Metrics & Platform Matrix
        $out[] = $this->sectionPlatformTable($ctx);

        // Tailored framework body based on preset group
        $out[] = match (true) {
            $key === 'isu_positif_negatif' || $key === 'strategi_counter_narrative' || $key === 'strategi_riding_the_wave'
                => $this->sectionPositiveVsNegative($ctx, $key),
            $key === 'isu_swot'
                => $this->sectionSwotMatrix($ctx),
            $key === 'pestle'
                => $this->sectionPestle($ctx),
            $key === 'krisis_scct' || $key === 'edelman_trust' || str_contains($key, 'intelijen') || $key === 'hybrid_warfare_info_ops'
                => $this->sectionCrisisAndRisk($ctx, $key),
            str_contains($key, 'framing') || $key === 'cda_fairclough' || str_contains($key, 'wacana') || $key === 'narrative_analysis'
                => $this->sectionFramingAndDiscourse($ctx, $key),
            $key === 'stakeholder_mapping' || $key === 'uses_gratifications'
                => $this->sectionStakeholders($ctx),
            default
                => $this->sectionIssuesAndCascade($ctx, $key),
        };

        // Top Real Evidence & Actors
        $out[] = $this->sectionEvidenceSamples($ctx);

        // Actionable Recommendations triggered strictly by DB indicators
        $out[] = $this->sectionRecommendations($ctx);

        return implode("\n", array_filter($out, fn($s) => $s !== ''));
    }

    private function sectionPlatformTable(array $ctx): string
    {
        $lines = ["## Komposisi Volume & Sentimen (Database Real)"];
        if ($ctx['platform_slug'] === 'all') {
            $lines[] = "| Platform | Total Volume | Share | Positif | Negatif | Netral | % Negatif |";
            $lines[] = "|---|---:|---:|---:|---:|---:|---:|";
            foreach ($ctx['platforms'] as $p) {
                $lines[] = "| {$p['label']} | " . $this->fmt($p['count']) . " | {$p['share']}% | " . $this->fmt($p['pos']) . " | " . $this->fmt($p['neg']) . " | " . $this->fmt($p['neu']) . " | {$p['neg_pct']}% |";
            }
        } else {
            $lines[] = "| Indikator ({$ctx['platform_label']}) | Nilai DB | Proporsi |";
            $lines[] = "|---|---:|---:|";
            $lines[] = "| Total Volume | " . $this->fmt($ctx['total_mentions']) . " | 100% |";
            $lines[] = "| Sentimen Positif | " . $this->fmt($ctx['positive']) . " | {$ctx['pct_pos']}% |";
            $lines[] = "| Sentimen Negatif | " . $this->fmt($ctx['negative']) . " | {$ctx['pct_neg']}% |";
            $lines[] = "| Sentimen Netral | " . $this->fmt($ctx['neutral']) . " | {$ctx['pct_neu']}% |";
            $lines[] = "| Puncak Volume Harian | **{$ctx['peak_day']['date']}** | " . $this->fmt($ctx['peak_day']['total']) . " mentions |";
        }
        $lines[] = '';

        if (!empty($ctx['hashtags']) || !empty($ctx['keywords']) || !empty($ctx['topics'])) {
            $lines[] = "### Sinyal Topik, Hashtag & Kata Kunci Dominan";
            if (!empty($ctx['hashtags'])) {
                $topTags = array_map(fn($h) => "**{$h['tag']}** (" . $this->fmt($h['count']) . ")", array_slice($ctx['hashtags'], 0, 8));
                $lines[] = "- **Top Hashtags:** " . implode(', ', $topTags);
            }
            if (!empty($ctx['keywords'])) {
                $topKws = [];
                foreach (array_slice($ctx['keywords'], 0, 10, true) as $w => $c) {
                    $topKws[] = "`{$w}` ({$c})";
                }
                $lines[] = "- **Kata Kunci Word Cloud / Konten:** " . implode(', ', $topKws);
            }
            if (!empty($ctx['topics'])) {
                $topT = array_map(fn($t) => "**{$t['name']}**" . ($t['volume'] > 0 ? " (" . $this->fmt($t['volume']) . ")" : ''), array_slice($ctx['topics'], 0, 6));
                $lines[] = "- **Trending Topics (Indonesia):** " . implode(', ', $topT);
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function sectionPositiveVsNegative(array $ctx, string $key): string
    {
        $lines = [];
        $lines[] = "## Isu & Sentimen Negatif";
        if (!empty($ctx['neg_items'])) {
            foreach (array_slice($ctx['neg_items'], 0, 5) as $idx => $it) {
                $n = $idx + 1;
                $lines[] = "**{$n}. Sorotan Kritis ({$it['platform_label']}):** Terjadi respons negatif dengan total keterlibatan **" . $this->fmt($it['eng']) . "** interaksi.";
                $lines[] = "- " . $this->cite($it);
            }
        } else {
            $lines[] = "Tidak terdapat sampel konten bertanda **Negatif** pada arsip konten periode ini.";
        }
        $lines[] = '';

        $lines[] = "## Isu & Sentimen Positif";
        if (!empty($ctx['pos_items'])) {
            foreach (array_slice($ctx['pos_items'], 0, 5) as $idx => $it) {
                $n = $idx + 1;
                $lines[] = "**{$n}. Narasi Dukungan / Positif ({$it['platform_label']}):** Mendapat resonansi positif dengan **" . $this->fmt($it['eng']) . "** interaksi.";
                $lines[] = "- " . $this->cite($it);
            }
        } else {
            $lines[] = "Tidak terdapat sampel konten bertanda **Positif** pada arsip konten periode ini.";
        }
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function sectionSwotMatrix(array $ctx): string
    {
        $sorted = $ctx['platforms'];
        usort($sorted, fn($a, $b) => $b['pos_pct'] <=> $a['pos_pct']);
        $bestPos = $sorted[0] ?? null;
        usort($sorted, fn($a, $b) => $b['neg_pct'] <=> $a['neg_pct']);
        $worstNeg = $sorted[0] ?? null;

        $lines = ["## Matriks SWOT Berbasis Data Database"];
        $lines[] = "| Kuadran | Temuan Terukur dari DB |";
        $lines[] = "|---|---|";
        $lines[] = "| **Strengths (Kekuatan)** | Sentimen positif mencapai **{$ctx['pct_pos']}% (" . $this->fmt($ctx['positive']) . ")**" . ($bestPos ? ", dengan penerimaan tertinggi pada **{$bestPos['label']}** ({$bestPos['pos_pct']}% Positif)." : '.') . " |";
        $lines[] = "| **Weaknesses (Kelemahan)** | Tekanan sentimen negatif sebesar **{$ctx['pct_neg']}% (" . $this->fmt($ctx['negative']) . ")**" . ($worstNeg ? ", terutama terkonsentrasi di **{$worstNeg['label']}** ({$worstNeg['neg_pct']}% Negatif)." : '.') . " |";
        $topTag = $ctx['hashtags'][0]['tag'] ?? ($ctx['issues'][0]['term'] ?? '-');
        $lines[] = "| **Opportunities (Peluang)** | Volume netral masih **" . $this->fmt($ctx['neutral']) . " mentions ({$ctx['pct_neu']}%)** yang bisa diarahkan lewat kata kunci dominan `{$topTag}`. |";
        $lines[] = "| **Threats (Ancaman)** | Lonjakan percakapan negatif memuncak pada **{$ctx['peak_neg_day']['date']}** (**" . $this->fmt($ctx['peak_neg_day']['neg']) . " mentions**), berisiko memicu amplifikasi isu bila tidak direspons. |";
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionPestle(array $ctx): string
    {
        $map = [
            'Political (Politik)'   => ['politi', 'pemerintah', 'dpr', 'partai', 'pemilu', 'menteri', 'kebijakan', 'kpk', 'korupsi'],
            'Economic (Ekonomi)'    => ['ekonomi', 'harga', 'rupiah', 'pajak', 'investasi', 'mbg', 'apbn', 'pasar', 'umkm', 'bank', 'gaji', 'phk'],
            'Social (Sosial)'       => ['masyarakat', 'rakyat', 'pendidikan', 'guru', 'sekolah', 'kesehatan', 'bencana', 'banjir', 'sosial'],
            'Technological (Tekno)' => ['ai', 'digital', 'internet', 'siber', 'grok', 'medsos', 'tiktok', 'platform', 'aplikasi'],
            'Legal (Hukum)'         => ['hukum', 'polri', 'kpk', 'sidang', 'pasal', 'uu', 'pidana', 'kasus', 'pengadilan'],
            'Environmental (Alam)'  => ['lingkungan', 'banjir', 'iklim', 'hutan', 'tambang', 'sawit', 'sampah', 'bencana'],
        ];

        $lines = ["## Pemetaan Sinyal PESTLE (Berdasarkan Konten DB)"];
        $lines[] = "| Dimensi | Jumlah Kecocokan Sampel | Contoh Sinyal / Bukti Terdeteksi |";
        $lines[] = "|---|---:|---|";
        foreach ($map as $dim => $kws) {
            $hits = [];
            foreach ($ctx['items'] as $it) {
                $txt = mb_strtolower($it['text']);
                foreach ($kws as $k) {
                    if (str_contains($txt, $k)) {
                        $hits[] = $it;
                        break;
                    }
                }
            }
            $sample = !empty($hits) ? $this->cite($hits[0]) : 'Tidak ditemukan sinyal spesifik di sampel konten';
            $lines[] = "| **{$dim}** | " . count($hits) . " | {$sample} |";
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionCrisisAndRisk(array $ctx, string $key): string
    {
        $risk = $ctx['pct_neg'] >= 35 ? 'TINGGI (Perlu Mitigasi Aktif)' : ($ctx['pct_neg'] >= 20 ? 'SEDANG (Waspada Eskalasi)' : 'RENDAH (Terkendali)');
        $conf = $ctx['total_mentions'] >= 1000 && count($ctx['items']) >= 10 ? 'High Confidence (Data DB Lengkap)' : 'Moderate Confidence (Sampel Terbatas)';

        $lines = ["## Evaluasi Risiko, Indikator & Tingkat Kepercayaan"];
        $lines[] = "- **Level Risiko Krisis / Sentimen Negatif:** **{$risk}** (`{$ctx['pct_neg']}%` Negatif vs `{$ctx['pct_pos']}%` Positif)";
        $lines[] = "- **Titik Tekanan Tertinggi:** **{$ctx['peak_neg_day']['date']}** dengan **" . $this->fmt($ctx['peak_neg_day']['neg']) . "** mentions negatif";
        $lines[] = "- **Estimasi Keandalan Data ({$key}):** **{$conf}**";
        $lines[] = '';

        if (!empty($ctx['issues'])) {
            $lines[] = "### Klaster Isu Berisiko & Indikator Pemicu";
            foreach ($ctx['issues'] as $idx => $cl) {
                $n = $idx + 1;
                $lines[] = "**{$n}. {$cl['term']}** ({$cl['source']} · Bobot: " . $this->fmt($cl['weight']) . " · Dominan: **{$cl['tone']}** — Pos:{$cl['pos']}, Neg:{$cl['neg']}, Neu:{$cl['neu']})";
                if ($cl['evidence']) {
                    $lines[] = "- " . $this->cite($cl['evidence']);
                }
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function sectionFramingAndDiscourse(array $ctx, string $key): string
    {
        $newsP = $ctx['platforms']['doc'] ?? null;
        $socPos = $ctx['positive'] - ($newsP['pos'] ?? 0);
        $socNeg = $ctx['negative'] - ($newsP['neg'] ?? 0);

        $lines = ["## Bedah Framing, Wacana & Dikotomi Narasi ({$key})"];
        if ($newsP && $ctx['platform_slug'] === 'all') {
            $lines[] = "- **Framing Mass Media (Online News):** **" . $this->fmt($newsP['count']) . " artikel** (Positif **{$newsP['pos_pct']}%**, Negatif **{$newsP['neg_pct']}%**). Media arus utama cenderung lebih " . ($newsP['pos_pct'] >= 50 ? 'konstruktif/informatif' : 'kritis') . ".";
            $lines[] = "- **Framing Sosial Media (Publik):** Positif **" . $this->fmt(max(0, $socPos)) . "** vs Negatif **" . $this->fmt(max(0, $socNeg)) . "**, memperlihatkan polarisasi langsung opini warganet.";
        }
        if (!empty($ctx['issues'])) {
            foreach ($ctx['issues'] as $idx => $cl) {
                $n = $idx + 1;
                $lines[] = "**{$n}. Frame Wacana `{$cl['term']}`:** Muncul dalam {$cl['hits']} sampel konten (Nada: **{$cl['tone']}**).";
                if ($cl['evidence']) $lines[] = "- " . $this->cite($cl['evidence']);
            }
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionStakeholders(array $ctx): string
    {
        $lines = ["## Pemetaan Aktor, Publisher & Audiens Utama (Database)"];
        if (!empty($ctx['top_authors'])) {
            $lines[] = "| Aktor / Akun / Publisher | Platform | Sampel Konten | Total Engagement | Sentimen (P/N/Net) |";
            $lines[] = "|---|---|---:|---:|---|";
            foreach ($ctx['top_authors'] as $a) {
                $lines[] = "| **{$a['author']}** | {$a['platform']} | {$a['count']} | " . $this->fmt($a['eng']) . " | +{$a['pos']} / -{$a['neg']} / {$a['neu']} |";
            }
        } else {
            $lines[] = "Belum ada rincian akun aktif tersimpan untuk periode ini.";
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionIssuesAndCascade(array $ctx, string $key): string
    {
        $lines = ["## Klaster Isu & Dinamika Percakapan Utama"];
        if (!empty($ctx['issues'])) {
            foreach ($ctx['issues'] as $idx => $cl) {
                $n = $idx + 1;
                $lines[] = "**{$n}. Klaster Isu `{$cl['term']}`:** Teridentifikasi dari {$cl['source']} (skor/frekuensi **" . $this->fmt($cl['weight']) . "**) dengan kecenderungan sentimen **{$cl['tone']}** (Pos: {$cl['pos']}, Neg: {$cl['neg']}).";
                if ($cl['evidence']) {
                    $lines[] = "- " . $this->cite($cl['evidence']);
                }
            }
        } else {
            $lines[] = "Percakapan periode ini terdistribusi tanpa klaster hashtag dominan tunggal.";
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionEvidenceSamples(array $ctx): string
    {
        $lines = ["## Bukti Konten Engagement Tertinggi (Sampel DB Asli)"];
        if (empty($ctx['items'])) {
            $lines[] = "Tidak ada konten post/berita terarsip di snapshot untuk periode ini.";
            return implode("\n", $lines) . "\n";
        }
        foreach (array_slice($ctx['items'], 0, 6) as $idx => $it) {
            $n = $idx + 1;
            $sntBadge = $it['sentiment'] === 'positive' ? 'Positif' : ($it['sentiment'] === 'negative' ? 'Negatif' : 'Netral');
            $lines[] = "**{$n}. [{$sntBadge}]** " . $this->cite($it);
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function sectionRecommendations(array $ctx): string
    {
        $sortedNeg = $ctx['platforms'];
        usort($sortedNeg, fn($a, $b) => $b['neg_pct'] <=> $a['neg_pct']);
        $topNegPlat = $sortedNeg[0] ?? null;

        $sortedPos = $ctx['platforms'];
        usort($sortedPos, fn($a, $b) => $b['pos_pct'] <=> $a['pos_pct']);
        $topPosPlat = $sortedPos[0] ?? null;

        $topIssue = $ctx['issues'][0]['term'] ?? ($ctx['hashtags'][0]['tag'] ?? 'isu utama');

        $lines = ["## Kesimpulan & Rekomendasi Strategis (Berbasis Indikator DB)"];
        $lines[] = "* **Tindakan:** Prioritaskan pemantauan & klarifikasi fakta pada tanggal/kanal dengan rasio kritik tertinggi"
                 . ($topNegPlat && $topNegPlat['count'] > 0 ? " (terutama **{$topNegPlat['label']}** dengan {$topNegPlat['neg_pct']}% sentimen negatif)" : '')
                 . " terkait topik `{$topIssue}`.";
        $lines[] = "* **Komunikasi:** Optimalkan narasi berbasis data pada kanal dengan daya terima terbaik"
                 . ($topPosPlat && $topPosPlat['count'] > 0 ? " (**{$topPosPlat['label']}** dengan {$topPosPlat['pos_pct']}% sentimen positif)" : '')
                 . " dan rangkul audiens netral (" . $this->fmt($ctx['neutral']) . " mentions).";
        $lines[] = "* **Implikasi:** Jika tren lonjakan seperti pada **{$ctx['peak_day']['date']}** (" . $this->fmt($ctx['peak_day']['total']) . " mentions) berulang tanpa respons cepat di jam awal, risiko pergeseran sentimen negatif lintas platform dapat meningkat.";
        $lines[] = '';
        return implode("\n", $lines);
    }

    private function renderFreeFormAnswer(string $query, array $ctx): string
    {
        $low = mb_strtolower($query);

        $out = [];
        $out[] = "# Hasil Analisis Database — {$ctx['platform_label']}";
        $out[] = "**Pertanyaan:** *\"{$query}\"* | **Periode:** {$ctx['start_date']} s/d {$ctx['end_date']} | **Sumber:** Database Lokal";
        $out[] = '';

        if ($ctx['total_mentions'] === 0 && empty($ctx['items'])) {
            $out[] = "## Kondisi Data Kosong";
            $out[] = "Pada periode **{$ctx['start_date']} s/d {$ctx['end_date']}**, database **{$ctx['platform_label']}** mencatat **0 mentions** dan 0 konten tersimpan.";
            return implode("\n", $out);
        }

        // 1. Deep DB keyword search when query targets a specific topic/entity (e.g. "cari soal grok")
        $searchTerms = $this->extractSearchTerms($low);
        if (!empty($searchTerms)) {
            $found = $this->searchDbSignalsAndItems($ctx, $searchTerms);
            $matchedItems   = $found['items'];
            $matchedSignals = $found['signals'];

            $out[] = "## Pencarian Kata Kunci (`" . implode(', ', $searchTerms) . "`) di Database";
            if (!empty($matchedSignals)) {
                $out[] = "**Sinyal Tren & Tagar Database:**";
                foreach ($matchedSignals as $sig) {
                    $out[] = "- {$sig}";
                }
                $out[] = '';
            }

            if (!empty($matchedItems)) {
                $pos = count(array_filter($matchedItems, fn($x) => $x['sentiment'] === 'positive'));
                $neg = count(array_filter($matchedItems, fn($x) => $x['sentiment'] === 'negative'));
                $neu = count($matchedItems) - $pos - $neg;

                $out[] = "Ditemukan **" . count($matchedItems) . " konten relevan** dalam arsip snapshot periode ini (**Positif: {$pos}**, **Negatif: {$neg}**, **Netral: {$neu}**):";
                $out[] = '';
                foreach (array_slice($matchedItems, 0, 10) as $idx => $it) {
                    $sntBadge = $it['sentiment'] === 'positive' ? 'Positif' : ($it['sentiment'] === 'negative' ? 'Negatif' : 'Netral');
                    $out[] = "**" . ($idx + 1) . ". [{$sntBadge}]** " . $this->cite($it);
                }
                $out[] = '';
                return implode("\n", $out);
            }

            if (!empty($matchedSignals)) {
                $out[] = "Terdapat kecocokan pada sinyal tren/tagar di atas, namun 0 item konten pada sampel arsip snapshot **{$ctx['platform_label']}** memuat kata kunci tersebut secara eksplisit di periode ini.";
                $out[] = '';
                return implode("\n", $out);
            }

            $out[] = "Tidak ditemukan konten, trending topic, tagar, maupun kata kunci yang memuat `" . implode(', ', $searchTerms) . "` dalam arsip database **{$ctx['platform_label']}** periode **{$ctx['start_date']} s/d {$ctx['end_date']}**.";
            $out[] = '';
            $out[] = $this->sectionIssuesAndCascade($ctx, 'summary');
            return implode("\n", $out);
        }

        // 2. Intent routing over DB stats & evidence
        $answered = false;
        if (str_contains($low, 'negatif') || str_contains($low, 'krisis') || str_contains($low, 'keluh') || str_contains($low, 'kritik') || str_contains($low, 'buruk')) {
            $out[] = "## Fokus Analisis Sentimen Negatif";
            $out[] = "Tercatat **" . $this->fmt($ctx['negative']) . " mentions negatif ({$ctx['pct_neg']}%)** dari total **" . $this->fmt($ctx['total_mentions']) . "** mentions. Puncak negatif harian jatuh pada **{$ctx['peak_neg_day']['date']}** (**" . $this->fmt($ctx['peak_neg_day']['neg']) . "** mentions).";
            if ($ctx['platform_slug'] === 'all' && !empty($ctx['platforms'])) {
                $byNeg = $ctx['platforms'];
                usort($byNeg, fn($a, $b) => $b['neg_pct'] <=> $a['neg_pct']);
                $topNegPlat = $byNeg[0];
                $out[] = "Kanal dengan proporsi tekanan negatif tertinggi adalah **{$topNegPlat['label']}** (**{$topNegPlat['neg_pct']}%** / **" . $this->fmt($topNegPlat['neg']) . "** mentions negatif).";
            }
            $out[] = '';
            $out[] = $this->sectionPositiveVsNegative($ctx, 'isu_positif_negatif');
            $answered = true;
        } elseif (str_contains($low, 'siapa') || str_contains($low, 'akun') || str_contains($low, 'influencer') || str_contains($low, 'author') || str_contains($low, 'buzzer') || str_contains($low, 'publisher') || str_contains($low, 'media paling')) {
            $out[] = $this->sectionStakeholders($ctx);
            if (!empty($ctx['items'])) {
                $out[] = $this->sectionEvidenceSamples($ctx);
            }
            $answered = true;
        } elseif (str_contains($low, 'kapan') || str_contains($low, 'tanggal') || str_contains($low, 'puncak') || str_contains($low, 'lonjak') || str_contains($low, 'tren') || str_contains($low, 'trend')) {
            $out[] = "## Pola Tren Harian & Lonjakan";
            $out[] = "- **Hari Volume Tertinggi:** **{$ctx['peak_day']['date']}** (" . $this->fmt($ctx['peak_day']['total']) . " mentions: Positif {$ctx['peak_day']['pos']}, Negatif {$ctx['peak_day']['neg']}, Netral {$ctx['peak_day']['neu']}).";
            $out[] = "- **Hari Tekanan Negatif Tertinggi:** **{$ctx['peak_neg_day']['date']}** (" . $this->fmt($ctx['peak_neg_day']['neg']) . " mentions negatif).";
            if ($ctx['half_growth_pct'] !== null) {
                $out[] = "- **Perubahan Paruh Periode:** **" . ($ctx['half_growth_pct'] >= 0 ? '+' : '') . "{$ctx['half_growth_pct']}%**.";
            }
            $out[] = '';
            $out[] = $this->sectionEvidenceSamples($ctx);
            $answered = true;
        } elseif (str_contains($low, 'hashtag') || str_contains($low, 'tagar') || str_contains($low, 'topik') || str_contains($low, 'topic') || str_contains($low, 'isu')) {
            $out[] = $this->sectionIssuesAndCascade($ctx, 'summary');
            $out[] = $this->sectionEvidenceSamples($ctx);
            $answered = true;
        }

        if (!$answered) {
            $out[] = "## Ringkasan Kondisi Data (`{$ctx['platform_label']}`)";
            $out[] = "Total **" . $this->fmt($ctx['total_mentions']) . " mentions** tercatat pada **{$ctx['start_date']} s/d {$ctx['end_date']}** dengan sentimen **Positif {$ctx['pct_pos']}%**, **Negatif {$ctx['pct_neg']}%**, dan **Netral {$ctx['pct_neu']}%**.";
            $out[] = '';
            $out[] = $this->sectionPlatformTable($ctx);
            $out[] = $this->sectionIssuesAndCascade($ctx, 'summary');
            $out[] = $this->sectionEvidenceSamples($ctx);
            $out[] = $this->sectionRecommendations($ctx);
        }

        return implode("\n", array_filter($out, fn($s) => $s !== ''));
    }

    private function extractQueryTerms(string $low): array
    {
        $words = preg_split('/[^\p{L}\p{N}#_]+/u', $low) ?: [];
        $terms = [];
        foreach ($words as $w) {
            $clean = ltrim($w, '#');
            if (mb_strlen($clean) < 3 || is_numeric($clean) || in_array($clean, self::STOPWORDS, true)) continue;
            $terms[] = $clean;
        }
        return array_values(array_unique(array_slice($terms, 0, 6)));
    }

    private function extractSearchTerms(string $low): array
    {
        $intentWords = [
            'negatif', 'positif', 'netral', 'krisis', 'akun', 'influencer', 'author', 'publisher',
            'aktor', 'tokoh', 'buzzer', 'media', 'tren', 'trend', 'tanggal', 'puncak', 'lonjak',
            'lonjakan', 'spike', 'bandingkan', 'perbandingan', 'komparasi', 'ringkas', 'ringkasan',
            'rangkum', 'rangkuman', 'summary', 'rekap', 'kesimpulan', 'kondisi', 'situasi', 'hashtag',
            'tagar', 'topik', 'topic', 'isu', 'keyword', 'kata', 'kunci', 'sentimen', 'rekomendasi',
            'saran', 'strategi', 'evaluasi', 'laporan', 'narasi', 'framing', 'opini', 'publik',
            'keluh', 'keluhan', 'kritik', 'buruk', 'bagus', 'paling', 'aktif', 'tinggi', 'rendah',
            'banyak', 'sedikit', 'dominan', 'utama', 'tertinggi', 'terbanyak', 'terpopuler', 'viral',
            'penyebab', 'alasan', 'faktor', 'pemicu', 'dampak', 'overview', 'statistik', 'angka',
            'jumlah', 'total', 'persentase', 'proporsi', 'berapa', 'seberapa', 'muncul', 'temukan',
            'sebutkan', 'tampilkan', 'cek', 'januari', 'februari', 'maret', 'april', 'mei', 'juni',
            'juli', 'agustus', 'september', 'oktober', 'november', 'desember', 'january', 'february',
            'march', 'may', 'june', 'july', 'august', 'october', 'december',
        ];
        return array_values(array_diff($this->extractQueryTerms($low), $intentWords));
    }

    /**
     * Read parameter prioritizing untouched JSON payload before session-merged input.
     */
    private function reqParam(Request $request, string $key): mixed
    {
        if ($request->isJson()) {
            $jv = $request->json($key);
            if ($jv !== null && $jv !== '') {
                return $jv;
            }
        }
        return $request->input($key);
    }

    /**
     * Safely resolve the first non-empty scalar string from candidate fields (handling nested author/meta arrays).
     */
    private function pickScalar(array $candidates, string $default = ''): string
    {
        foreach ($candidates as $val) {
            if (is_string($val) || is_numeric($val)) {
                $s = trim((string) $val);
                if ($s !== '') return $s;
            } elseif (is_array($val)) {
                $nested = $this->pickScalar([
                    $val['scr_name'] ?? null,
                    $val['username'] ?? null,
                    $val['name'] ?? null,
                    $val['title'] ?? null,
                    $val['text'] ?? null,
                ]);
                if ($nested !== '') return $nested;
            }
        }
        return $default;
    }
}

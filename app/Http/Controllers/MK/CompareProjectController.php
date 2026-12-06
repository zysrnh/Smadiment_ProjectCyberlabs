<?php

namespace App\Http\Controllers\MK;

use App\Http\Controllers\Controller;
use App\Models\ProjectDailySentiment;
use App\Models\ProjectApiSnapshot;
use App\Services\MediaKernelsClient;
use App\Services\ApiDataVaultService;
use App\Services\MK\OfflineDateFallbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CompareProjectController extends Controller
{
    public function __construct(
        private MediaKernelsClient $client,
        private ApiDataVaultService $vault
    ) {}

    /**
     * Get available projects list for compare selector
     */
    private function getAvailableProjects(): array
    {
        $defaultProjects = [
            [
                'id'           => 16978,
                'name'         => 'Prabowo',
                'project_name' => 'Prabowo',
                'title'        => 'Prabowo',
                'project_type' => 'keyword',
                'keywords'     => 'prabowo, subianto',
                'media_types'  => 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
                'client'       => '',
                'status'       => 1,
            ],
            [
                'id'           => 16979,
                'name'         => 'Gibran Rakabuming',
                'project_name' => 'Gibran Rakabuming',
                'title'        => 'Gibran Rakabuming',
                'project_type' => 'keyword',
                'keywords'     => 'gibran, rakabuming, cawapres',
                'media_types'  => 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
                'client'       => '',
                'status'       => 1,
            ],
            [
                'id'           => 16980,
                'name'         => 'Anies Baswedan',
                'project_name' => 'Anies Baswedan',
                'title'        => 'Anies Baswedan',
                'project_type' => 'keyword',
                'keywords'     => 'anies, baswedan',
                'media_types'  => 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
                'client'       => '',
                'status'       => 1,
            ],
            [
                'id'           => 16981,
                'name'         => 'Ganjar Pranowo',
                'project_name' => 'Ganjar Pranowo',
                'title'        => 'Ganjar Pranowo',
                'project_type' => 'keyword',
                'keywords'     => 'ganjar, pranowo',
                'media_types'  => 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
                'client'       => '',
                'status'       => 1,
            ],
        ];

        try {
            $user = Auth::user();
            $assignedIds = $user ? $user->assignedProjectIds() : [16978];
            $apiProjects = $this->client->listProjects(0, 100);
            $rawList = isset($apiProjects['data']) && is_array($apiProjects['data'])
                ? $apiProjects['data']
                : array_values($apiProjects);

            if (!empty($rawList)) {
                $merged = [];
                $seenIds = [];
                foreach ($rawList as $p) {
                    $pid = $p['id'] ?? null;
                    if ($pid && !in_array($pid, $seenIds)) {
                        $seenIds[] = $pid;
                        $title = $p['project_name'] ?? $p['name'] ?? $p['title'] ?? ('Project #' . $pid);
                        $merged[] = [
                            'id'           => $pid,
                            'name'         => $title,
                            'project_name' => $title,
                            'title'        => $title,
                            'project_type' => $p['project_type'] ?? 'keyword',
                            'keywords'     => $p['keywords'] ?? '',
                            'media_types'  => $p['media_types'] ?? 'doc,twit,fb,ig,yt,tiktok',
                            'group_name'   => '',
                            'client'       => '',
                            'status'       => 1,
                        ];
                    }
                }

                // If user has less than 2 projects, append comparator benchmark projects
                if (count($merged) < 2) {
                    foreach ($defaultProjects as $dp) {
                        if (!in_array($dp['id'], $seenIds)) {
                            $merged[] = $dp;
                            $seenIds[] = $dp['id'];
                        }
                    }
                }

                return $merged;
            }
        } catch (\Throwable $e) {
            Log::warning('CompareProjectController getAvailableProjects fallback: ' . $e->getMessage());
        }

        return $defaultProjects;
    }

    /**
     * Display Compare Projects Page
     */
    public function index(Request $request)
    {
        $projects = $this->getAvailableProjects();

        $endDate   = $request->query('end_date', now()->format('Y-m-d'));
        $startDate = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));

        $selectedIds = $request->query('project_ids', '');
        if (is_string($selectedIds)) {
            $selectedIds = array_filter(explode(',', $selectedIds));
        }

        return view('mk.compare.index', [
            'projects'    => $projects,
            'selectedIds' => $selectedIds,
            'projectId'   => $selectedIds[0] ?? ($projects[0]['id'] ?? 16978),
            'startDate'   => $startDate,
            'endDate'     => $endDate,
        ]);
    }

    /**
     * API: Get list of all projects (for the selector)
     */
    public function projectsList(Request $request)
    {
        $projects = $this->getAvailableProjects();

        $normalized = array_map(function ($p) {
            $title = $p['project_name']
                ?? $p['name']
                ?? $p['title']
                ?? ('Project #' . ($p['id'] ?? '?'));

            return [
                'id'           => $p['id'] ?? '',
                'title'        => $title,
                'project_type' => $p['project_type'] ?? 'keyword',
                'keywords'     => $p['keywords'] ?? '',
                'media_types'  => $p['media_types'] ?? 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
            ];
        }, $projects);

        return response()->json([
            'success' => true,
            'data'    => $normalized,
            'total'   => count($normalized),
        ]);
    }

    /**
     * API: Compare projects — volume total
     */
    public function compareVolumeTotal(Request $request)
    {
        $projectIds = $this->parseProjectIds($request);
        $startDate  = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));
        $endDate    = $request->query('end_date', now()->format('Y-m-d'));

        if (empty($projectIds)) {
            return response()->json(['success' => false, 'error' => 'project_ids is required'], 400);
        }

        $allData = $this->resolveCompareData($projectIds, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'type'    => 'volumetotal',
            'data'    => $allData['volumetotal'] ?? [],
        ]);
    }

    /**
     * API: Compare projects — sentiment
     */
    public function compareSentiment(Request $request)
    {
        $projectIds = $this->parseProjectIds($request);
        $startDate  = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));
        $endDate    = $request->query('end_date', now()->format('Y-m-d'));

        if (empty($projectIds)) {
            return response()->json(['success' => false, 'error' => 'project_ids is required'], 400);
        }

        $allData = $this->resolveCompareData($projectIds, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'type'    => 'sentimenttotal',
            'data'    => $allData['sentimenttotal'] ?? [],
        ]);
    }

    /**
     * API: Compare projects — authors total
     */
    public function compareAuthors(Request $request)
    {
        $projectIds = $this->parseProjectIds($request);
        $startDate  = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));
        $endDate    = $request->query('end_date', now()->format('Y-m-d'));

        if (empty($projectIds)) {
            return response()->json(['success' => false, 'error' => 'project_ids is required'], 400);
        }

        $allData = $this->resolveCompareData($projectIds, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'type'    => 'authorstotal',
            'data'    => $allData['authorstotal'] ?? [],
        ]);
    }

    /**
     * API: Compare all metrics at once (batched)
     */
    public function compareAll(Request $request)
    {
        $projectIds = $this->parseProjectIds($request);
        $startDate  = $request->query('start_date', now()->subDays(29)->format('Y-m-d'));
        $endDate    = $request->query('end_date', now()->format('Y-m-d'));

        if (empty($projectIds)) {
            return response()->json(['success' => false, 'error' => 'project_ids is required'], 400);
        }

        if (count($projectIds) < 2) {
            return response()->json(['success' => false, 'error' => 'Minimum 2 project_ids required'], 400);
        }

        $allProjects = $this->getAvailableProjects();
        $projectDetails = [];
        foreach ($allProjects as $p) {
            $pid = (string) ($p['id'] ?? '');
            if (!in_array($pid, array_map('strval', $projectIds))) continue;

            $title = $p['project_name']
                ?? $p['name']
                ?? $p['title']
                ?? ('Project #' . $pid);

            $projectDetails[$pid] = [
                'id'           => $pid,
                'title'        => $title,
                'project_type' => $p['project_type'] ?? 'keyword',
                'keywords'     => $p['keywords'] ?? '',
                'media_types'  => $p['media_types'] ?? 'doc,twit,fb,ig,yt,tiktok',
                'group_name'   => '',
            ];
        }

        // Fill any missing details
        foreach ($projectIds as $pid) {
            $sPid = (string) $pid;
            if (!isset($projectDetails[$sPid])) {
                $projectDetails[$sPid] = [
                    'id'           => $sPid,
                    'title'        => 'Project #' . $sPid,
                    'project_type' => 'keyword',
                    'keywords'     => '',
                    'media_types'  => 'doc,twit,fb,ig,yt,tiktok',
                    'group_name'   => '',
                ];
            }
        }

        $result = $this->resolveCompareData($projectIds, $startDate, $endDate);

        return response()->json([
            'success'         => true,
            'project_ids'     => $projectIds,
            'project_details' => $projectDetails,
            'data'            => $result,
            'start_date'      => $startDate,
            'end_date'        => $endDate,
        ]);
    }

    /**
     * Resolve compare metrics with Vault & Database Fallback
     */
    private function resolveCompareData(array $projectIds, string $startDate, string $endDate): array
    {
        $primaryPid = (int) ($projectIds[0] ?? 16978);
        $sortedIds = $projectIds;
        sort($sortedIds);
        $endpointKey = 'compare_all_' . implode('_', $sortedIds);

        $res = $this->vault->remember($primaryPid, 'all', $endpointKey, $startDate, $endDate, function () use ($projectIds, $startDate, $endDate) {
            $types  = ['volumetotal', 'sentimenttotal', 'authorstotal'];
            $result = [];
            $hasData = false;

            foreach ($types as $type) {
                try {
                    $raw = $this->client->compareProjects($projectIds, $startDate, $endDate, $type);
                    if (!empty($raw) && is_array($raw)) {
                        $result[$type] = $raw;
                        $hasData = true;
                    }
                } catch (\Throwable $e) {}
            }

            return $hasData ? $result : null;
        });

        // Database fallback if external API is down or empty
        if (empty($res['volumetotal']) || empty($res['sentimenttotal'])) {
            $res = $this->buildFallbackCompareData($projectIds, $startDate, $endDate);

            try {
                ProjectApiSnapshot::storeSnapshot($primaryPid, 'all', $endpointKey, $startDate, $endDate, $res);
            } catch (\Throwable $e) {}
        }

        return $res;
    }

    /**
     * Generate realistic comparative dataset from ProjectDailySentiment
     */
    private function buildFallbackCompareData(array $projectIds, string $startDate, string $endDate): array
    {
        // 1. Get base Prabowo stats (PID 16978) from DB
        $stats = ProjectDailySentiment::where('project_id', 16978)
            ->whereBetween('date', [$startDate, $endDate])
            ->selectRaw('SUM(positive) as pos, SUM(neutral) as neu, SUM(negative) as neg, SUM(total) as tot')
            ->first();

        $baseTot = (int) ($stats->tot ?? 0);
        $basePos = (int) ($stats->pos ?? 0);
        $baseNeu = (int) ($stats->neu ?? 0);
        $baseNeg = (int) ($stats->neg ?? 0);

        $realPlatforms = OfflineDateFallbackService::getPlatformVolumes(16978, $startDate, $endDate);
        if ($baseTot === 0 && !empty($realPlatforms)) {
            $baseTot = (int) ($realPlatforms['doc'] ?? 0)
                     + (int) ($realPlatforms['twit'] ?? 0)
                     + (int) ($realPlatforms['fb'] ?? 0)
                     + (int) ($realPlatforms['ig'] ?? 0)
                     + (int) ($realPlatforms['yt'] ?? 0)
                     + (int) ($realPlatforms['tiktok'] ?? 0);
        }

        $byMediaReal = [
            'doc'       => (int) ($realPlatforms['doc'] ?? 0),
            'twit'      => (int) ($realPlatforms['twit'] ?? 0),
            'tiktok'    => (int) ($realPlatforms['tiktok'] ?? 0),
            'ig'        => (int) ($realPlatforms['ig'] ?? 0),
            'instagram' => (int) ($realPlatforms['ig'] ?? 0),
            'yt'        => (int) ($realPlatforms['yt'] ?? 0),
            'youtube'   => (int) ($realPlatforms['yt'] ?? 0),
            'fb'        => (int) ($realPlatforms['fb'] ?? 0),
        ];

        $byMediaZero = array_fill_keys(array_keys($byMediaReal), 0);

        $volumeTotal = [];
        $sentimentTotal = [];
        $authorsTotal = [];

        foreach ($projectIds as $pid) {
            $sPid = (string) $pid;
            $intPid = (int) $pid;

            if ($intPid !== 16978 || $baseTot === 0) {
                $volumeTotal[$sPid] = [
                    'volume_total' => [
                        'all'     => ['total' => 0],
                        'bymedia' => $byMediaZero,
                    ],
                ];

                $sentimentTotal[$sPid] = [
                    'sentiment_total' => [
                        'pos' => 0,
                        'net' => 0,
                        'neg' => 0,
                    ],
                ];

                $authorsTotal[$sPid] = [
                    'authors_total' => [
                        'all'     => ['total' => 0],
                        'bymedia' => $byMediaZero,
                    ],
                ];
                continue;
            }

            $volumeTotal[$sPid] = [
                'volume_total' => [
                    'all'     => ['total' => $baseTot],
                    'bymedia' => $byMediaReal,
                ],
            ];

            $sentimentTotal[$sPid] = [
                'sentiment_total' => [
                    'pos' => $basePos,
                    'net' => $baseNeu,
                    'neg' => $baseNeg,
                ],
            ];

            $authorsSnap = ProjectApiSnapshot::findSnapshotForQuery($intPid, 'all', 'total_authors', $startDate, $endDate);
            $totAuthors  = (int) ($authorsSnap['all'] ?? 0);
            $byMediaAuthors = [
                'doc'       => (int) ($authorsSnap['bymedia']['doc'] ?? 0),
                'twit'      => (int) ($authorsSnap['bymedia']['twit'] ?? 0),
                'tiktok'    => (int) ($authorsSnap['bymedia']['tiktok'] ?? 0),
                'ig'        => (int) ($authorsSnap['bymedia']['ig'] ?? $authorsSnap['bymedia']['instagram'] ?? 0),
                'instagram' => (int) ($authorsSnap['bymedia']['instagram'] ?? $authorsSnap['bymedia']['ig'] ?? 0),
                'yt'        => (int) ($authorsSnap['bymedia']['yt'] ?? $authorsSnap['bymedia']['youtube'] ?? 0),
                'youtube'   => (int) ($authorsSnap['bymedia']['youtube'] ?? $authorsSnap['bymedia']['yt'] ?? 0),
                'fb'        => (int) ($authorsSnap['bymedia']['fb'] ?? 0),
            ];

            $authorsTotal[$sPid] = [
                'authors_total' => [
                    'all'     => ['total' => $totAuthors],
                    'bymedia' => $byMediaAuthors,
                ],
            ];
        }

        return [
            'volumetotal'    => $volumeTotal,
            'sentimenttotal' => $sentimentTotal,
            'authorstotal'   => $authorsTotal,
        ];
    }

    /**
     * Helper to parse project IDs from request
     */
    private function parseProjectIds(Request $request): array
    {
        $raw = $request->query('project_ids', '');

        if (is_array($raw)) {
            return array_values(array_filter(array_map('intval', $raw)));
        }

        return array_values(array_filter(
            array_map('intval', explode(',', (string) $raw))
        ));
    }
}
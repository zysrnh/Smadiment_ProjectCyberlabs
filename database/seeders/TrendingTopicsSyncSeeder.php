<?php

namespace Database\Seeders;

use App\Models\ProjectApiSnapshot;
use Illuminate\Database\Seeder;

class TrendingTopicsSyncSeeder extends Seeder
{
    /**
     * Sync multi-period DroneEmprit Trending Topics snapshots (8 months) into project_api_snapshots.
     */
    public function run(): void
    {
        $archivePath = database_path('seeders/data/trending_topics_de_2026.json.gz');

        if (!file_exists($archivePath)) {
            $this->command?->error("Archive file not found: {$archivePath}");
            return;
        }

        $json = gzdecode((string) file_get_contents($archivePath));
        $months = $json ? json_decode($json, true) : null;

        if (!is_array($months) || empty($months)) {
            $this->command?->error('Invalid archive JSON payload.');
            return;
        }

        foreach ($months as $monthKey => $entry) {
            $sd = $entry['start_date'] ?? null;
            $ed = $entry['end_date'] ?? null;
            $payload = $entry['payload'] ?? null;

            if (!$sd || !$ed || !is_array($payload) || empty($payload)) {
                continue;
            }

            ProjectApiSnapshot::storeSnapshot(0, 'twitter', 'trending_topics_Indonesia', $sd, $ed, $payload);

            // Also keep project 16978 'all' synced for full July so it supersedes any partial 1-15 July snapshot.
            if ($monthKey === '2026-07') {
                ProjectApiSnapshot::storeSnapshot(16978, 'all', 'trending_topics_Indonesia', $sd, $ed, $payload);
            }

            $this->command?->info("Synced {$monthKey} ({$sd}..{$ed}): " . count($payload) . ' snapshots');
        }

        // Also sync clean Jan 2026 X most_retweets / most_status snapshot (strips any 2024/2025 tweets on production MySQL)
        $xArchive = database_path('seeders/data/x_most_retweets_jan_2026.json.gz');
        if (file_exists($xArchive)) {
            $xJson = gzdecode((string) file_get_contents($xArchive));
            $xRows = $xJson ? json_decode($xJson, true) : null;
            if (is_array($xRows) && !empty($xRows)) {
                ProjectApiSnapshot::storeSnapshot(16978, 'twit', 'most_retweets', '2026-01-01', '2026-01-31', $xRows);
                ProjectApiSnapshot::storeSnapshot(16978, 'twit', 'most_status', '2026-01-01', '2026-01-31', $xRows);
                $this->command?->info('Synced clean Jan 2026 X most_retweets & most_status: ' . count($xRows) . ' tweets');
            }
        }
    }
}

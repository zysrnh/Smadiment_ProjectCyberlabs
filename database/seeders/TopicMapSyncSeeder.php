<?php

namespace Database\Seeders;

use App\Models\ProjectApiSnapshot;
use Illuminate\Database\Seeder;

class TopicMapSyncSeeder extends Seeder
{
    /**
     * Sync DroneEmprit News Topic Map clusters (Jan–Sep 2026) into project_api_snapshots.
     */
    public function run(): void
    {
        $archivePath = database_path('seeders/data/topic_map_de_2026.json.gz');

        if (!file_exists($archivePath)) {
            $this->command?->error("Archive file not found: {$archivePath}");
            return;
        }

        $json = gzdecode((string) file_get_contents($archivePath));
        $months = $json ? json_decode($json, true) : null;

        if (!is_array($months) || empty($months)) {
            $this->command?->error('Invalid Topic Map archive JSON payload.');
            return;
        }

        foreach ($months as $ym => $clusters) {
            if (!is_array($clusters) || empty($clusters)) {
                continue;
            }
            if (preg_match('/^(\d{4}-\d{2}-\d{2})\.\.(\d{4}-\d{2}-\d{2})$/', (string) $ym, $m)) {
                $sd = $m[1];
                $ed = $m[2];
            } elseif (preg_match('/^(\d{4})-(\d{2})$/', (string) $ym, $m)) {
                $sd = "{$ym}-01";
                $ed = date('Y-m-t', strtotime($sd));
            } else {
                continue;
            }

            ProjectApiSnapshot::storeSnapshot(16978, 'news', 'topic_map', $sd, $ed, $clusters);
            $this->command?->info("Synced Topic Map {$ym} ({$sd}..{$ed}): " . count($clusters) . ' clusters');
        }
    }
}

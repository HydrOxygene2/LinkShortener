<?php

namespace App\Console\Commands;

use App\Models\Url;
use Illuminate\Console\Command;

class CleanupExpiredUrls extends Command
{
    protected $signature = 'urls:cleanup {--force : Actually delete instead of listing (dry run)}';

    protected $description = 'Delete links that expired more than 30 days ago (and their clicks)';

    /**
     * Remove long-expired links. Dry run by default; pass --force to delete.
     * Schedulable (e.g. weekly).
     */
    public function handle(): int
    {
        $cutoff = now()->subDays(30);

        $query = Url::whereNotNull('expires_at')->where('expires_at', '<', $cutoff);
        $count = $query->count();

        if ($count === 0) {
            $this->info('No links expired more than 30 days ago.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn("[dry run] {$count} link(s) expired >30 days ago would be deleted. Re-run with --force to delete.");

            return self::SUCCESS;
        }

        // Deleting cascades to each link's clicks via the FK constraint.
        $deleted = $query->delete();

        $this->info("Deleted {$deleted} expired link(s) and their clicks.");

        return self::SUCCESS;
    }
}

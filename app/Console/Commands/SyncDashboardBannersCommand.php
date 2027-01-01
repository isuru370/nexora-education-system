<?php

namespace App\Console\Commands;

use App\Support\DashboardBanners;
use Illuminate\Console\Command;

/**
 * Every 10 minutes: get the dashboard banners from the Nexora monitor site.
 */
class SyncDashboardBannersCommand extends Command
{
    protected $signature = 'banners:sync';

    protected $description = 'Get the dashboard banners (festivals, new features) from the Nexora monitor site';

    public function handle(): int
    {
        if (!DashboardBanners::sync()) {
            $this->warn('Could not get the banners (no monitor key, or the monitor site did not answer). The last list is kept.');

            return self::SUCCESS;
        }

        $this->info(count((array) cache(DashboardBanners::CACHE_KEY, [])) . ' banner(s).');

        return self::SUCCESS;
    }
}

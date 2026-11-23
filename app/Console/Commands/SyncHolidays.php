<?php

namespace App\Console\Commands;

use App\Services\HolidayService;
use Illuminate\Console\Command;

class SyncHolidays extends Command
{
    protected $signature = 'holidays:sync {year? : Year to fetch (default: this year and next year)}';

    protected $description = 'Fetch Philippine public holidays from Nager.Date and save them';

    public function handle(HolidayService $holidays): int
    {
        $years = $this->argument('year')
            ? [(int) $this->argument('year')]
            : [now()->year, now()->year + 1];

        $failed = false;

        foreach ($years as $year) {
            $count = $holidays->sync($year);

            if ($count === null) {
                $this->error("Could not fetch holidays for {$year}. See storage/logs/import.log");
                $failed = true;
                continue;
            }

            $this->info("{$year}: {$count} holidays saved.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
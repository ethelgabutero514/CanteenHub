<?php

namespace App\Services;

use App\Models\Holiday;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HolidayService
{
    private const BASE_URL = 'https://date.nager.at/api/v3/PublicHolidays';

    /**
     * Fetch the PH holidays for one year and save them.
     * Returns how many were saved, or null if the API call failed.
     *
     * $quick = true is used while a student is waiting on a request:
     * shorter timeout and fewer retries so checkout never hangs.
     */
    public function sync(int $year, bool $quick = false): ?int
    {
        $log = Log::build(['driver' => 'single', 'path' => storage_path('logs/import.log')]);

        if ($year < 2000 || $year > 2100) {
            $log->warning("HOLIDAYS: year {$year} out of range");
            return null;
        }

        try {
            $response = Http::acceptJson()
                ->timeout($quick ? 3 : 5)                       // give up after 3 or 5 seconds
                ->retry($quick ? 1 : 3, 500, throw: false)      // 1 or 3 tries, 0.5 s apart
                ->get(self::BASE_URL . "/{$year}/PH");
        } catch (ConnectionException $e) {
            $log->error("HOLIDAYS {$year}: cannot reach API. " . $e->getMessage());
            return null;
        }

        if (! $response->successful()) {
            $log->error("HOLIDAYS {$year}: API returned HTTP " . $response->status());
            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            $log->error("HOLIDAYS {$year}: response is not a JSON list");
            return null;
        }

        // Never trust external data: keep only entries with a valid date and a name.
        $now  = now();
        $rows = [];
        foreach ($data as $item) {
            $date = $item['date'] ?? null;
            $name = $item['localName'] ?? ($item['name'] ?? null);

            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                && is_string($name) && $name !== '') {
                $rows[] = [
                    'holiday_date' => $date,
                    'name'         => mb_substr($name, 0, 120),
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];
            }
        }

        // If the API lists the same date twice, keep only one row per date.
        $rows = array_values(collect($rows)->keyBy('holiday_date')->all());

        if ($rows === []) {
            $log->error("HOLIDAYS {$year}: no valid holidays in response");
            return null;
        }

        Holiday::upsert($rows, ['holiday_date'], ['name', 'updated_at']);

        $log->info("HOLIDAYS {$year}: saved " . count($rows));

        return count($rows);
    }

    /**
     * Returns the holiday name if $date is a PH holiday, otherwise null.
     * Uses the saved data and fetches the year automatically if it is missing
     * (only for this year and next year).
     */
    public function holidayName(string|CarbonInterface $date): ?string
    {
        $date = Carbon::parse($date);
        $year = $date->year;

        $cached = Holiday::whereBetween('holiday_date', ["{$year}-01-01", "{$year}-12-31"])->exists();

        // Only auto-fetch this year and next year. If the API failed recently, don't hammer it.
        if (! $cached && abs($year - now()->year) <= 1 && ! Cache::has("holidays-sync-failed-{$year}")) {
            if ($this->sync($year, true) === null) {
                Cache::put("holidays-sync-failed-{$year}", true, 300);
            }
        }

        return Holiday::where('holiday_date', $date->toDateString())->value('name');
    }

    public function isHoliday(string|CarbonInterface $date): bool
    {
        return $this->holidayName($date) !== null;
    }
}
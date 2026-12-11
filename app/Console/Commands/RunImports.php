<?php

namespace App\Console\Commands;

use App\Models\ImportFile;
use App\Models\MenuItem;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class RunImports extends Command
{
    protected $signature = 'import:run';

    protected $description = 'Import every new vendor CSV and cashier XML, archive the files, then write the daily summary';

    public function handle(): int
    {
        $log = Log::build(['driver' => 'single', 'path' => storage_path('logs/import.log')]);
        $log->info('RUN START');

        $dir = storage_path('app/imports');

        // Top-ups need the users table, vendor sales do not: either order works.
        $jobs = [
            'vendor_sales_*.csv'   => 'import:vendor-sales',
            'cashier_topups_*.xml' => 'import:topups',
        ];

        $run = ['imported' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($jobs as $pattern => $command) {
            $paths = glob($dir . DIRECTORY_SEPARATOR . $pattern) ?: [];
            sort($paths);

            foreach ($paths as $path) {
                $name = basename($path);

                if (ImportFile::where('sha256', hash_file('sha256', $path))->exists()) {
                    $run['skipped']++;
                    $log->warning("RUN: {$name} was already processed (possible replay), not imported again");
                    $this->archive($path, 'archive/duplicates', $log);
                    continue;
                }

                $this->line("Importing {$name} ...");

                if ($this->call($command, ['file' => $name]) === self::SUCCESS) {
                    $run['imported']++;
                    $this->archive($path, 'archive', $log);
                } else {
                    $run['failed']++;
                    $log->error("RUN: {$name} failed or was rejected");
                    $this->archive($path, 'rejected', $log);
                }
            }
        }

        $log->info("RUN DONE: {$run['imported']} imported, {$run['skipped']} skipped, {$run['failed']} failed");

        $this->writeSummary($run);

        return $run['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Moves a processed file out of the drop folder, adding the date and time to its name. */
    private function archive(string $path, string $folder, $log): void
    {
        $target = storage_path("app/imports/{$folder}");
        File::ensureDirectoryExists($target);

        $newName = now()->format('Ymd_His') . '_' . basename($path);

        if (File::move($path, $target . DIRECTORY_SEPARATOR . $newName)) {
            $log->info("ARCHIVED " . basename($path) . " -> {$folder}/{$newName}");
        } else {
            $log->error("ARCHIVE FAILED for " . basename($path));
        }
    }

    private function writeSummary(array $run): void
    {
        $today  = now()->toDateString();
        $orders = Order::whereDate('created_at', $today);
        $files  = ImportFile::whereDate('created_at', $today);

        $total     = (clone $orders)->count();
        $paid      = (clone $orders)->where('payment_status', 'paid')->count();
        $pending   = (clone $orders)->where('status', 'pending')->count();
        $cancelled = (clone $orders)->where('status', 'cancelled')->count();
        $paidTotal = (clone $orders)->where('payment_status', 'paid')->sum('total_amount');

        $rowsOk  = (clone $files)->sum('rows_imported');
        $rowsBad = (clone $files)->sum('rows_rejected');

        $low = MenuItem::where('stock', '<=', 10)->orderBy('stock')->get(['name', 'stock']);

        $lines = [
            "DAILY SUMMARY {$today}",
            "Run: {$run['imported']} file(s) imported, {$run['skipped']} skipped, {$run['failed']} failed",
            "Orders today: {$total} (paid {$paid}, pending {$pending}, cancelled {$cancelled}), paid total PHP " . number_format((float) $paidTotal, 2),
            "Imported rows today: {$rowsOk} ok, {$rowsBad} rejected",
            'Low stock (10 or less): ' . ($low->isEmpty() ? 'none' : $low->map(fn ($i) => "{$i->name} ({$i->stock})")->implode(', ')),
        ];

        foreach ($lines as $line) {
            $this->line($line);
        }

        Log::build(['driver' => 'single', 'path' => storage_path('logs/daily_summary.log')])
            ->info("\n" . implode("\n", $lines));
    }
}
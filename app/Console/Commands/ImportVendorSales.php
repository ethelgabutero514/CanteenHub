<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ImportFile;
use App\Models\ImportReject;
use App\Models\VendorSale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ImportVendorSales extends Command
{
    protected $signature = 'import:vendor-sales {file : File name inside storage/app/imports}';

    protected $description = 'Import a vendor sales CSV, validate every row and log every reject';

    private const HEADER = ['sale_date', 'vendor_name', 'item_name', 'quantity', 'amount'];

    public function handle(): int
    {
        // basename() strips any folders, so nobody can read files outside the imports folder.
        $name = basename($this->argument('file'));
        $path = storage_path('app/imports/' . $name);
        $log  = Log::build(['driver' => 'single', 'path' => storage_path('logs/import.log')]);

        if (! is_file($path)) {
            $this->error("File not found: storage/app/imports/{$name}");
            return self::FAILURE;
        }

        // The same file (same hash) can only be imported once.
        $fileHash = hash_file('sha256', $path);
                // R13: only files listed in a correctly signed manifest are imported.
        $check = app(\App\Services\ImportVerifier::class)->verify($name, $fileHash);

        if (! $check['ok']) {
            AuditLog::create([
                'action'  => 'IMPORT_REJECTED',
                'details' => mb_substr("{$name}: {$check['reason']}", 0, 250),
            ]);
            $log->error("REJECTED FILE {$name}: {$check['reason']}");
            $this->error("File rejected: {$check['reason']}");
            return self::FAILURE;
        }
        if (ImportFile::where('sha256', $fileHash)->exists()) {
            $this->warn('This exact file was already imported. Skipped.');
            $log->warning("SKIPPED {$name}: file already imported");
            return self::FAILURE;
        }

        $handle = fopen($path, 'r');

        $header = fgetcsv($handle, 0, ',', '"', '');
        if ($header) {
            $header[0] = ltrim($header[0], "\xEF\xBB\xBF"); // remove the BOM that Excel adds
        }
        $header = array_map('trim', $header ?: []);

        if ($header !== self::HEADER) {
            fclose($handle);
            $this->error('Wrong header. Expected: ' . implode(',', self::HEADER));
            $log->error("REJECTED FILE {$name}: wrong header");
            return self::FAILURE;
        }

        $counts = ['total' => 0, 'ok' => 0, 'bad' => 0];

        try {
            $fileId = DB::transaction(function () use ($handle, $name, $fileHash, &$counts, $log) {
                $file = ImportFile::create([
                    'filename'    => $name,
                    'source_type' => 'csv',
                    'sha256'      => $fileHash,
                    'status'      => 'partial', // updated at the end
                ]);

                $line = 1; // the header is line 1, so the first data row is line 2

                while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    $line++;

                    if ($row === [null]) {
                        continue; // blank line
                    }

                    $counts['total']++;
                    [$data, $reason] = $this->parseRow($row);

                    if ($data !== null) {
                        $rowHash = hash('sha256', implode('|', [
                            $data['sale_date'],
                            $data['vendor_name'],
                            $data['item_name'],
                            (int) $data['quantity'],
                            number_format((float) $data['amount'], 2, '.', ''),
                        ]));

                        if (VendorSale::where('row_hash', $rowHash)->exists()) {
                            $data = null;
                            $reason = 'Duplicate row';
                        }
                    }

                    if ($data === null) {
                        $counts['bad']++;
                        ImportReject::create([
                            'import_file_id' => $file->id,
                            'row_number'     => $line,
                            'raw_data'       => implode(',', $row),
                            'reason'         => $reason,
                        ]);
                        $log->warning("REJECT {$name} line {$line}: {$reason}");
                        continue;
                    }

                    VendorSale::create([
                        'import_file_id' => $file->id,
                        'sale_date'      => $data['sale_date'],
                        'vendor_name'    => $data['vendor_name'],
                        'item_name'      => $data['item_name'],
                        'quantity'       => (int) $data['quantity'],
                        'amount'         => $data['amount'],
                        'row_hash'       => $rowHash,
                    ]);
                    $counts['ok']++;
                }

                $file->update([
                    'status'        => $counts['bad'] === 0 ? 'accepted' : ($counts['ok'] === 0 ? 'rejected' : 'partial'),
                    'rows_total'    => $counts['total'],
                    'rows_imported' => $counts['ok'],
                    'rows_rejected' => $counts['bad'],
                ]);

                AuditLog::create([
                    'action'      => 'IMPORT_VENDOR_SALES',
                    'entity_type' => 'import_file',
                    'entity_id'   => $file->id,
                    'details'     => "{$name}: {$counts['ok']} imported, {$counts['bad']} rejected",
                ]);

                return $file->id;
            });
        } finally {
            fclose($handle);
        }

        $log->info("DONE {$name}: {$counts['ok']} imported, {$counts['bad']} rejected of {$counts['total']}");

        $this->info("Imported {$counts['ok']} of {$counts['total']} rows. Rejected {$counts['bad']}.");

        $rejects = ImportReject::where('import_file_id', $fileId)
            ->orderBy('row_number')
            ->get(['row_number', 'reason'])
            ->toArray();

        if ($rejects) {
            $this->table(['Line', 'Reason'], $rejects);
        }

        return self::SUCCESS;
    }

    /**
     * Returns [cleaned data, null] for a good row or [null, reason] for a bad one.
     */
    private function parseRow(array $row): array
    {
        if (count($row) !== count(self::HEADER)) {
            return [null, 'Expected ' . count(self::HEADER) . ' columns, got ' . count($row)];
        }

        $data = array_combine(self::HEADER, array_map('trim', $row));

        $validator = Validator::make($data, [
            'sale_date'   => ['required', 'date_format:Y-m-d'],
            'vendor_name' => ['required', 'string', 'max:80'],
            'item_name'   => ['required', 'string', 'max:100'],
            'quantity'    => ['required', 'integer', 'min:1', 'max:1000'],
            'amount'      => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        if ($validator->fails()) {
            return [null, implode('; ', $validator->errors()->all())];
        }

        return [$data, null];
    }
}
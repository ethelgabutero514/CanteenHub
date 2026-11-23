<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ImportFile;
use App\Models\ImportReject;
use App\Models\User;
use App\Models\WalletTopup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ImportTopups extends Command
{
    protected $signature = 'import:topups {file : File name inside storage/app/imports}';

    protected $description = 'Import a cashier top-up XML, validate every entry and credit student wallets';

    private const MAX_BYTES = 2 * 1024 * 1024; // refuse files bigger than 2 MB

    public function handle(): int
    {
        $name = basename($this->argument('file'));
        $path = storage_path('app/imports/' . $name);
        $log  = Log::build(['driver' => 'single', 'path' => storage_path('logs/import.log')]);

        if (! is_file($path)) {
            $this->error("File not found: storage/app/imports/{$name}");
            return self::FAILURE;
        }

        if (filesize($path) > self::MAX_BYTES) {
            $this->error('File is too large (limit 2 MB).');
            $log->error("REJECTED FILE {$name}: too large");
            return self::FAILURE;
        }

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

        // LIBXML_NONET blocks network access. We never use LIBXML_NOENT,
        // so external entities (XXE attacks) are not expanded.
        libxml_use_internal_errors(true);
        $xml = simplexml_load_file($path, 'SimpleXMLElement', LIBXML_NONET);

        if ($xml === false || $xml->getName() !== 'topups') {
            $errors = collect(libxml_get_errors())->map(fn ($e) => trim($e->message))->implode('; ');
            libxml_clear_errors();
            $this->error('Invalid XML file. ' . $errors);
            $log->error("REJECTED FILE {$name}: invalid XML. {$errors}");
            return self::FAILURE;
        }

        $counts = ['total' => 0, 'ok' => 0, 'bad' => 0];

        $fileId = DB::transaction(function () use ($xml, $name, $fileHash, &$counts, $log) {
            $file = ImportFile::create([
                'filename'    => $name,
                'source_type' => 'xml',
                'sha256'      => $fileHash,
                'status'      => 'partial',
            ]);

            $entry = 0;

            foreach ($xml->topup as $node) {
                $entry++;
                $counts['total']++;

                $data = [
                    'ref'        => trim((string) $node->ref),
                    'student_no' => trim((string) $node->student_no),
                    'cashier'    => trim((string) $node->cashier),
                    'amount'     => trim((string) $node->amount),
                    'timestamp'  => trim((string) $node->timestamp),
                ];

                $reason = $this->validateEntry($data);
                $user   = null;

                if ($reason === null) {
                    $user = User::where('student_no', $data['student_no'])->first();

                    if (! $user) {
                        $reason = 'Unknown student number';
                    } elseif (WalletTopup::where('topup_ref', $data['ref'])->exists()) {
                        $reason = 'Duplicate reference';
                    }
                }

                if ($reason !== null) {
                    $counts['bad']++;
                    ImportReject::create([
                        'import_file_id' => $file->id,
                        'row_number'     => $entry,
                        'raw_data'       => json_encode($data),
                        'reason'         => $reason,
                    ]);
                    $log->warning("REJECT {$name} entry {$entry}: {$reason}");
                    continue;
                }

                WalletTopup::create([
                    'import_file_id' => $file->id,
                    'topup_ref'      => $data['ref'],
                    'user_id'        => $user->id,
                    'cashier_name'   => $data['cashier'],
                    'amount'         => $data['amount'],
                    'topup_at'       => str_replace('T', ' ', $data['timestamp']),
                ]);

                // increment() is one atomic UPDATE query, safe even with several imports at once.
                $user->increment('wallet_balance', $data['amount']);

                $counts['ok']++;
            }

            $file->update([
                'status'        => $counts['bad'] === 0 ? 'accepted' : ($counts['ok'] === 0 ? 'rejected' : 'partial'),
                'rows_total'    => $counts['total'],
                'rows_imported' => $counts['ok'],
                'rows_rejected' => $counts['bad'],
            ]);

            AuditLog::create([
                'action'      => 'IMPORT_TOPUPS',
                'entity_type' => 'import_file',
                'entity_id'   => $file->id,
                'details'     => "{$name}: {$counts['ok']} imported, {$counts['bad']} rejected",
            ]);

            return $file->id;
        });

        $log->info("DONE {$name}: {$counts['ok']} imported, {$counts['bad']} rejected of {$counts['total']}");

        $this->info("Imported {$counts['ok']} of {$counts['total']} top-ups. Rejected {$counts['bad']}.");

        $rejects = ImportReject::where('import_file_id', $fileId)
            ->orderBy('row_number')
            ->get(['row_number', 'reason'])
            ->toArray();

        if ($rejects) {
            $this->table(['Entry', 'Reason'], $rejects);
        }

        return self::SUCCESS;
    }

    /**
     * Returns null for a valid entry, or the reason it was rejected.
     */
    private function validateEntry(array $data): ?string
    {
        $validator = Validator::make($data, [
            'ref'        => ['required', 'string', 'max:40'],
            'student_no' => ['required', 'string', 'max:20'],
            'cashier'    => ['required', 'string', 'max:80'],
            'amount'     => ['required', 'numeric', 'gt:0', 'max:10000'],
            'timestamp'  => ['required', 'date_format:Y-m-d\TH:i:s'],
        ]);

        return $validator->fails() ? implode('; ', $validator->errors()->all()) : null;
    }
}
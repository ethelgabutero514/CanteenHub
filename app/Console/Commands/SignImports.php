<?php

namespace App\Console\Commands;

use App\Services\ImportVerifier;
use Illuminate\Console\Command;

class SignImports extends Command
{
    protected $signature = 'import:sign';

    protected $description = 'Demo tool for the office side: list the import files in manifest.json and sign it';

    public function handle(): int
    {
        $secret = (string) config('services.canteen.import_secret');

        if ($secret === '') {
            $this->error('IMPORT_SECRET is not set in .env');
            return self::FAILURE;
        }

        $dir   = storage_path('app/imports');
        $files = [];

        $paths = array_merge(glob($dir . DIRECTORY_SEPARATOR . '*.csv') ?: [], glob($dir . DIRECTORY_SEPARATOR . '*.xml') ?: []);

        foreach ($paths as $path) {
            $files[basename($path)] = hash_file('sha256', $path);
        }

        if ($files === []) {
            $this->error('No CSV or XML files found in storage/app/imports');
            return self::FAILURE;
        }

        ksort($files);

        $manifest = [
            'generated_at' => now()->toIso8601String(),
            'files'        => $files,
            'signature'    => hash_hmac('sha256', ImportVerifier::canonical($files), $secret),
        ];

        file_put_contents(
            $dir . DIRECTORY_SEPARATOR . 'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        $this->info('Signed manifest.json with ' . count($files) . ' file(s).');

        return self::SUCCESS;
    }
}
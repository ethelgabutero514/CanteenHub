<?php

namespace App\Services;

class ImportVerifier
{
    /** sha256 of a verified file => manifest signature (read by the ImportFile model). */
    private static array $verified = [];

    /**
     * Checks that the file is listed in a correctly signed manifest.
     * Returns ['ok' => bool, 'reason' => ?string].
     */
    public function verify(string $name, string $sha256): array
    {
        $secret = (string) config('services.canteen.import_secret');

        if ($secret === '') {
            return $this->fail('IMPORT_SECRET is not set in .env');
        }

        $manifestPath = storage_path('app/imports/manifest.json');

        if (! is_file($manifestPath) || filesize($manifestPath) > 1024 * 1024) {
            return $this->fail('manifest.json is missing or too large');
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)
            || ! isset($manifest['files'], $manifest['signature'])
            || ! is_array($manifest['files'])
            || ! is_string($manifest['signature'])) {
            return $this->fail('manifest.json is malformed');
        }

        $expected = hash_hmac('sha256', self::canonical($manifest['files']), $secret);

        // hash_equals compares in constant time, so timing cannot leak the signature.
        if (! hash_equals($expected, $manifest['signature'])) {
            return $this->fail('manifest signature is invalid');
        }

        $listed = $manifest['files'][$name] ?? null;

        if (! is_string($listed)) {
            return $this->fail('file is not listed in the manifest');
        }

        if (! hash_equals(strtolower($listed), $sha256)) {
            return $this->fail('file contents do not match the manifest (tampered?)');
        }

        self::$verified[$sha256] = $manifest['signature'];

        return ['ok' => true, 'reason' => null];
    }

    /** The exact text that gets signed: one "name:hash" line per file, sorted by name. */
    public static function canonical(array $files): string
    {
        ksort($files);

        $out = '';
        foreach ($files as $name => $hash) {
            $out .= $name . ':' . $hash . "\n";
        }

        return $out;
    }

    public static function signatureFor(string $sha256): ?string
    {
        return self::$verified[$sha256] ?? null;
    }

    private function fail(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason];
    }
}
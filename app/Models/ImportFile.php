<?php

namespace App\Models;

use App\Services\ImportVerifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportFile extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (ImportFile $file) {
            if ($file->signature_valid === null) {
                $sig = ImportVerifier::signatureFor($file->sha256);

                if ($sig !== null) {
                    $file->hmac_signature  = $sig;
                    $file->signature_valid = true;
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['signature_valid' => 'boolean'];
    }

    public function rejects(): HasMany
    {
        return $this->hasMany(ImportReject::class);
    }
}
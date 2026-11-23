<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTopup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'topup_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function importFile(): BelongsTo
    {
        return $this->belongsTo(ImportFile::class);
    }
}
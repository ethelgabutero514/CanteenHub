<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorSale extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sale_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function importFile(): BelongsTo
    {
        return $this->belongsTo(ImportFile::class);
    }
}
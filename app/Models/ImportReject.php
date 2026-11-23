<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportReject extends Model
{
    protected $guarded = ['id'];

    public function importFile(): BelongsTo
    {
        return $this->belongsTo(ImportFile::class);
    }
}
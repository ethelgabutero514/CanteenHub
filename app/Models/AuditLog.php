<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::created(function (AuditLog $log) {
            // The lock stops two requests from chaining to the same previous row.
            Cache::lock('audit_chain', 10)->block(5, function () use ($log) {
                $prev = DB::table('audit_log')
                    ->where('id', '<', $log->id)
                    ->orderByDesc('id')
                    ->value('hash');

                // Hash the row exactly as stored, so verifyChain() computes the same value.
                $row = (array) DB::table('audit_log')->where('id', $log->id)->first();

                DB::table('audit_log')->where('id', $log->id)->update([
                    'prev_hash' => $prev,
                    'hash'      => self::hashRow($row, $prev),
                ]);
            });
        });
    }

    public static function hashRow(array $r, ?string $prev): string
    {
        $parts = [
            $r['id'],
            $r['user_id'] ?? '',
            $r['action'] ?? '',
            $r['entity_type'] ?? '',
            $r['entity_id'] ?? '',
            $r['ip_address'] ?? '',
            $r['details'] ?? '',
            $r['created_at'] ?? '',
            $prev ?? '',
        ];

        return hash_hmac(
            'sha256',
            implode('|', array_map('strval', $parts)),
            (string) config('app.key')
        );
    }

    public static function verifyChain(): array
    {
        $prev = null;
        $checked = 0;
        $broken = null;

        DB::table('audit_log')->orderBy('id')->chunkById(500, function ($rows) use (&$prev, &$checked, &$broken) {
            foreach ($rows as $r) {
                if ($r->prev_hash !== $prev || $r->hash !== self::hashRow((array) $r, $prev)) {
                    $broken = $r->id;

                    return false; // stop at the first broken row
                }

                $prev = $r->hash;
                $checked++;
            }
        });

        return ['valid' => $broken === null, 'checked' => $checked, 'first_broken_id' => $broken];
    }
}
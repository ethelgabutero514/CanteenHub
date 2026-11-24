<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditChain extends Command
{
    protected $signature = 'audit:chain {action : verify or backfill}';

    protected $description = 'Verify the audit log hash chain, or chain existing rows once';

    public function handle(): int
    {
        $action = $this->argument('action');

        if ($action === 'backfill') {
            return $this->backfill();
        }

        if ($action === 'verify') {
            return $this->verify();
        }

        $this->error("Unknown action '{$action}'. Use: verify or backfill");

        return self::INVALID;
    }

    private function backfill(): int
    {
        $prev = null;
        $count = 0;

        DB::table('audit_log')->orderBy('id')->chunkById(500, function ($rows) use (&$prev, &$count) {
            foreach ($rows as $r) {
                $hash = AuditLog::hashRow((array) $r, $prev);

                DB::table('audit_log')->where('id', $r->id)->update([
                    'prev_hash' => $prev,
                    'hash'      => $hash,
                ]);

                $prev = $hash;
                $count++;
            }
        });

        $this->info("Chained {$count} existing rows.");

        return self::SUCCESS;
    }

    private function verify(): int
    {
        $res = AuditLog::verifyChain();

        if ($res['valid']) {
            $this->info("Audit chain OK ({$res['checked']} rows verified).");

            return self::SUCCESS;
        }

        $this->error("Audit chain BROKEN at row {$res['first_broken_id']} after {$res['checked']} good rows.");

        return self::FAILURE;
    }
}
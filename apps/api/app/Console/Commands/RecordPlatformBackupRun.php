<?php

namespace App\Console\Commands;

use App\Domains\Audit\RecordAuditEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecordPlatformBackupRun extends Command
{
    protected $signature = 'backups:record-run {run_id} {status : success or failed}';

    protected $description = 'Record the outcome of an encrypted, remotely verified platform database and media backup';

    public function handle(RecordAuditEvent $audit): int
    {
        $runId = trim((string) $this->argument('run_id'));
        $status = (string) $this->argument('status');
        if (preg_match('/^[0-9]{8}T[0-9]{6}Z$/', $runId) !== 1 || ! in_array($status, ['success', 'failed'], true)) {
            $this->error('Provide a UTC timestamp run ID and success or failed status.');

            return self::FAILURE;
        }
        $completedAt = now();
        DB::table('platform_backup_runs')->updateOrInsert(['run_id' => $runId], [
            'status' => $status, 'completed_at' => $completedAt,
            'failure_category' => $status === 'failed' ? 'backup_command_or_upload_failed' : null,
            'updated_at' => $completedAt,
            'created_at' => DB::table('platform_backup_runs')->where('run_id', $runId)->value('created_at') ?? $completedAt,
        ]);
        $audit->handle(null, null, 'platform.backup.'.$status, 'platform_backup_run', $runId,
            null, ['status' => $status, 'completed_at' => $completedAt->toIso8601String()], null);
        $this->info("Backup run recorded as {$status}.");

        return self::SUCCESS;
    }
}

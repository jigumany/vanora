<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessComplianceReminders extends Command
{
    protected $signature = 'vanora:compliance-reminders';

    protected $description = 'Queue deduplicated upcoming and expired compliance reminders';

    public function handle(): int
    {
        /** @var Collection<int, int> $thresholds */
        $thresholds = collect(config('vanora.compliance_reminder_days', [30, 7, 1]))
            ->filter(fn (mixed $days): bool => (is_int($days) || (is_string($days) && ctype_digit($days))) && (int) $days > 0)
            ->map(fn (int|string $days): int => (int) $days)
            ->unique()->sort()->values();
        $queued = 0;
        DB::table('compliance_documents')->join('organisations', 'organisations.id', '=', 'compliance_documents.organisation_id')
            ->whereNotNull('compliance_documents.expires_on')->where('compliance_documents.status', 'verified')
            ->whereNull('compliance_documents.superseded_by_id')
            ->select(['compliance_documents.id', 'compliance_documents.public_id', 'compliance_documents.organisation_id', 'compliance_documents.expires_on', 'organisations.timezone'])
            ->orderBy('compliance_documents.id')->chunkById(200, function (Collection $documents) use (&$queued, $thresholds): void {
                foreach ($documents as $document) {
                    $today = now($document->timezone)->startOfDay();
                    if ($thresholds->isNotEmpty() && $document->expires_on > $today->copy()->addDays((int) $thresholds->last())->toDateString()) {
                        continue;
                    }
                    if ($thresholds->isEmpty() && $document->expires_on >= $today->toDateString()) {
                        continue;
                    }
                    $days = (int) $today->diffInDays(CarbonImmutable::parse($document->expires_on)->startOfDay(), false);
                    $milestone = $days < 0 ? 'expired' : $thresholds->first(fn (int $threshold): bool => $days <= $threshold);
                    if ($milestone === null) {
                        continue;
                    }
                    $milestone = $days < 0 ? 'expired' : $milestone.'-day';
                    DB::transaction(function () use ($document, $milestone, $today, &$queued): void {
                        $inserted = DB::table('compliance_reminders')->insertOrIgnore(['compliance_document_id' => $document->id, 'remind_on' => $today->toDateString(), 'expires_on' => $document->expires_on, 'reminder_type' => $milestone, 'created_at' => now()]);
                        if ($inserted === 0) {
                            return;
                        }
                        DB::table('outbox_events')->insert(['id' => (string) Str::ulid(), 'event_type' => 'compliance.document.expiry-reminder.v1',
                            'aggregate_type' => 'compliance_document', 'aggregate_id' => $document->public_id, 'organisation_id' => $document->organisation_id,
                            'payload_version' => 1, 'payload' => json_encode(['document_id' => $document->public_id, 'expires_on' => (string) $document->expires_on, 'reminder_type' => $milestone], JSON_THROW_ON_ERROR),
                            'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
                        $queued++;
                    });
                }
            }, 'compliance_documents.id', 'id');
        $this->info("Queued {$queued} compliance reminders.");

        return self::SUCCESS;
    }
}

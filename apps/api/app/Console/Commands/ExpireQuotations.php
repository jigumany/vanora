<?php

namespace App\Console\Commands;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireQuotations extends Command
{
    protected $signature = 'vanora:quotations-expire';

    protected $description = 'Mark issued quotations expired when their authoritative validity time has passed.';

    public function handle(RecordAuditEvent $audit): int
    {
        $expired = 0;
        Quotation::query()->where('status', 'issued')->whereHas('revisions', fn ($query) => $query->whereColumn('quotation_id', 'quotations.id')->whereColumn('revision_number', 'quotations.latest_revision')->whereNotNull('valid_until')->where('valid_until', '<=', now()))
            ->orderBy('id')->chunkById(100, function ($quotations) use ($audit, &$expired): void {
                foreach ($quotations as $quotation) {
                    DB::transaction(function () use ($quotation, $audit, &$expired): void {
                        $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->first();
                        if (! $locked || $locked->status !== 'issued') {
                            return;
                        }
                        $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->first();
                        if (! $revision || ! $revision->valid_until || $revision->valid_until->isFuture()) {
                            return;
                        }
                        $revision->forceFill(['status' => 'expired'])->save();
                        $locked->forceFill(['status' => 'expired'])->save();
                        $audit->handle($locked->provider_organisation_id, null, 'quotation.expired', 'quotation', $locked->public_id, ['status' => 'issued'], ['status' => 'expired', 'revision' => $revision->revision_number], null, 'validity_elapsed');
                        $expired++;
                    });
                }
            });
        $this->info("Expired {$expired} quotations.");

        return self::SUCCESS;
    }
}

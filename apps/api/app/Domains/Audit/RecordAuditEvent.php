<?php

namespace App\Domains\Audit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecordAuditEvent
{
    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after @param array<string, mixed> $metadata */
    public function handle(?int $organisationId, ?int $actorId, string $action, string $subjectType, string $subjectId, ?array $before, ?array $after, ?string $correlationId, ?string $reason = null, array $metadata = []): void
    {
        DB::table('audit_events')->insert([
            'id' => (string) Str::ulid(),
            'organisation_id' => $organisationId,
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before' => $before === null ? null : json_encode($this->sanitize($before), JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($this->sanitize($after), JSON_THROW_ON_ERROR),
            'correlation_id' => $correlationId,
            'reason' => $reason,
            'metadata' => json_encode($this->sanitize($metadata), JSON_THROW_ON_ERROR),
            'recorded_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (preg_match('/password|token|secret|session|cookie|credential/i', (string) $key) === 1) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->sanitize($value);
            }
        }

        return $values;
    }
}

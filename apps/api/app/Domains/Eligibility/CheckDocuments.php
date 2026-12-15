<?php

namespace App\Domains\Eligibility;

use Illuminate\Support\Facades\DB;

final class CheckDocuments
{
    /** @return list<string> */
    public function reasons(int $organisationId, string $subjectType, int $subjectId, ?string $today = null): array
    {
        $today ??= now(DB::table('organisations')->where('id', $organisationId)->value('timezone') ?: 'Europe/London')->toDateString();
        $requirements = DB::table('compliance_requirements')->join('compliance_document_types', 'compliance_document_types.id', '=', 'compliance_requirements.document_type_id')
            ->where('compliance_requirements.organisation_id', $organisationId)->where('compliance_requirements.subject_type', $subjectType)
            ->where('compliance_requirements.is_required', true)->pluck('compliance_requirements.document_type_id');
        if ($requirements->isEmpty()) {
            return [];
        }
        $documents = DB::table('compliance_documents')->where('organisation_id', $organisationId)
            ->where('subject_type', $subjectType)->where('subject_id', $subjectId)->whereIn('document_type_id', $requirements)
            ->where('status', 'verified')->whereNull('superseded_by_id')->get(['document_type_id', 'expires_on']);
        $valid = $documents->filter(fn ($document): bool => $document->expires_on === null || $document->expires_on >= $today)->pluck('document_type_id')->unique();
        $expired = $documents->filter(fn ($document): bool => $document->expires_on !== null && $document->expires_on < $today)->pluck('document_type_id')->unique();
        $reasons = [];
        foreach ($requirements as $typeId) {
            if (! $valid->contains($typeId)) {
                $reasons[] = $expired->contains($typeId) ? 'DOCUMENT_EXPIRED' : 'DOCUMENT_REQUIRED';
            }
        }

        return array_values(array_unique($reasons));
    }
}

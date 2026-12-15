<?php

namespace App\Http\Controllers\Api\V1\Compliance;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Compliance\DocumentAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Compliance\DocumentTypeRequest;
use App\Http\Requests\Compliance\ReviewDocumentRequest;
use App\Http\Requests\Compliance\UploadDocumentRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComplianceDocumentController extends Controller
{
    public function platformTypes(Request $request, OperationalPermissions $permissions)
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, 'platform.compliance.manage'), 403);

        return response()->json(['data' => DB::table('compliance_document_types')->orderBy('code')->get(['public_id as id', 'code', 'name', 'applies_to', 'is_required', 'is_active'])]);
    }

    public function storeType(DocumentTypeRequest $request, OperationalPermissions $permissions, RecordAuditEvent $audit)
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, 'platform.compliance.manage'), 403);
        $data = $request->validated();
        $id = (string) Str::ulid();
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        DB::transaction(function () use ($data, $id, $request, $audit, $user): void {
            DB::table('compliance_document_types')->insert(['public_id' => $id, 'code' => $data['code'], 'name' => $data['name'], 'applies_to' => $data['applies_to'], 'is_required' => $data['is_required'] ?? true, 'is_active' => $data['is_active'] ?? true, 'created_at' => now(), 'updated_at' => now()]);
            $audit->handle(null, $user->getKey(), 'compliance-document-type.created', 'compliance_document_type', $id, null, $data, $request->attributes->get('request_id'));
        });

        return response()->json(['data' => DB::table('compliance_document_types')->where('public_id', $id)->first(['public_id as id', 'code', 'name', 'applies_to', 'is_required', 'is_active'])], 201);
    }

    public function updateType(DocumentTypeRequest $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $entry)
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, 'platform.compliance.manage'), 403);
        $data = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $row = DB::transaction(function () use ($data, $entry, $request, $audit, $user): object {
            $scope = DB::table('compliance_document_types')->where('public_id', $entry);
            $before = (array) ((clone $scope)->lockForUpdate()->first(['id', 'public_id', 'code', 'name', 'applies_to', 'is_required', 'is_active']) ?? abort(404));
            DB::table('compliance_requirements')->where('document_type_id', $before['id'])->lockForUpdate()->get(['id']);
            DB::table('compliance_documents')->where('document_type_id', $before['id'])->lockForUpdate()->get(['id']);
            if (isset($data['applies_to']) && $data['applies_to'] !== $before['applies_to']
                && (DB::table('compliance_requirements')->where('document_type_id', $before['id'])->exists() || DB::table('compliance_documents')->where('document_type_id', $before['id'])->exists())) {
                throw ValidationException::withMessages(['applies_to' => 'A category referenced by tenant records cannot change subject type.']);
            }
            (clone $scope)->update($data + ['updated_at' => now()]);
            $after = (array) DB::table('compliance_document_types')->where('public_id', $entry)->first(['id', 'public_id', 'code', 'name', 'applies_to', 'is_required', 'is_active']);
            $audit->handle(null, $user->getKey(), 'compliance-document-type.updated', 'compliance_document_type', $entry, $before, $after, $request->attributes->get('request_id'));

            return (object) $after;
        });

        return response()->json(['data' => ['id' => $row->public_id, 'code' => $row->code, 'name' => $row->name, 'applies_to' => $row->applies_to, 'is_required' => $row->is_required, 'is_active' => $row->is_active]]);
    }

    public function platformReview(ReviewDocumentRequest $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $document)
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, 'platform.compliance.review'), 403);
        $data = $request->validated();
        abort_if($data['decision'] === 'verified' && ! app()->environment('production') && ! Storage::disk('compliance')->exists((string) DB::table('compliance_documents')->where('public_id', $document)->value('storage_key')), 422, 'The document file is unavailable for review.');

        return DB::transaction(function () use ($request, $audit, $document, $data, $user) {
            $row = DB::table('compliance_documents')->where('public_id', $document)->lockForUpdate()->first() ?? abort(404);
            abort_unless($row->status === 'pending', 409);
            DB::table('compliance_documents')->where('id', $row->id)->update(['status' => $data['decision'], 'reviewed_by' => $user->getKey(), 'reviewed_at' => now(), 'review_reason' => $data['reason'] ?? null, 'updated_at' => now()]);
            $audit->handle((int) $row->organisation_id, $user->getKey(), 'compliance-document.platform-reviewed', 'compliance_document', $document,
                ['status' => $row->status], ['status' => $data['decision']], $request->attributes->get('request_id'), $data['reason'] ?? null);

            return response()->json(['data' => ['id' => $document, 'status' => $data['decision']]]);
        });
    }

    public function platformDownload(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $document)
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, 'platform.compliance.review'), 403);
        $row = DB::table('compliance_documents')->where('public_id', $document)->first(['storage_key', 'original_filename', 'mime_type', 'organisation_id', 'status']) ?? abort(404);
        abort_unless(Storage::disk('compliance')->exists($row->storage_key), 404);
        $audit->handle((int) $row->organisation_id, $user->getKey(), 'compliance-document.platform-downloaded', 'compliance_document', $document,
            null, ['status' => $row->status], $request->attributes->get('request_id'));

        return Storage::disk('compliance')->download($row->storage_key, $row->original_filename, ['Content-Type' => $row->mime_type]);
    }

    public function types(Request $request, DocumentAccess $access)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canView($context->user, $context), 403);
        $organisationId = $context->organisation->getKey();

        return response()->json(['data' => DB::table('compliance_document_types')->where(function ($query) use ($organisationId): void {
            $query->where('is_active', true)->orWhereExists(function ($requirements) use ($organisationId): void {
                $requirements->selectRaw('1')->from('compliance_requirements')->whereColumn('compliance_requirements.document_type_id', 'compliance_document_types.id')
                    ->where('compliance_requirements.organisation_id', $organisationId);
            });
        })->orderBy('code')->get(['public_id as id', 'code', 'name', 'applies_to', 'is_required', 'is_active'])]);
    }

    public function requirements(Request $request, DocumentAccess $access)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canView($context->user, $context), 403);

        return response()->json(['data' => DB::table('compliance_requirements')
            ->join('compliance_document_types', 'compliance_document_types.id', '=', 'compliance_requirements.document_type_id')
            ->where('compliance_requirements.organisation_id', $context->organisation->getKey())
            ->orderBy('compliance_requirements.subject_type')->orderBy('compliance_document_types.code')
            ->get(['compliance_document_types.public_id as document_type_id', 'compliance_document_types.code', 'compliance_document_types.name', 'compliance_requirements.subject_type', 'compliance_requirements.is_required'])]);
    }

    public function saveRequirements(Request $request, DocumentAccess $access, RecordAuditEvent $audit)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canManageRequirements($context->user, $context), 403);
        $data = $request->validate(['requirements' => ['present', 'array', 'max:60'], 'requirements.*.document_type_id' => ['required', 'ulid', 'distinct'],
            'requirements.*.subject_type' => ['required', 'in:organisation,vehicle,workforce'], 'requirements.*.is_required' => ['required', 'boolean'],
            'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited']]);
        DB::transaction(function () use ($context, $audit, $request, $data): void {
            $organisationId = $context->organisation->getKey();
            DB::table('organisations')->where('id', $organisationId)->lockForUpdate()->first() ?? abort(404);
            $before = DB::table('compliance_requirements')->where('organisation_id', $organisationId)->get(['document_type_id', 'subject_type', 'is_required'])->toArray();
            $requirements = [];
            foreach ($data['requirements'] as $item) {
                $type = DB::table('compliance_document_types')->where('public_id', $item['document_type_id'])->first() ?? abort(404);
                $isAlreadyConfigured = DB::table('compliance_requirements')->where('organisation_id', $organisationId)
                    ->where('document_type_id', $type->id)->where('subject_type', $item['subject_type'])->where('is_required', true)->exists();
                if (! $type->is_active && ! $isAlreadyConfigured) {
                    throw ValidationException::withMessages(['requirements' => 'An inactive document category cannot be newly required.']);
                }
                if ($type->applies_to !== $item['subject_type']) {
                    throw ValidationException::withMessages(['requirements' => 'Each document type must match its configured subject type.']);
                }
                $requirements[] = ['organisation_id' => $organisationId, 'document_type_id' => $type->id, 'subject_type' => $item['subject_type'], 'is_required' => $item['is_required'], 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('compliance_requirements')->where('organisation_id', $organisationId)->delete();
            if ($requirements !== []) {
                DB::table('compliance_requirements')->insert($requirements);
            }
            $audit->handle($organisationId, $context->user->getKey(), 'compliance-requirements.changed', 'organisation', $context->organisation->public_id,
                ['requirements' => $before], ['requirements' => $requirements], $request->attributes->get('request_id'));
        });

        return $this->requirements($request, $access);
    }

    public function index(Request $request, DocumentAccess $access)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canView($context->user, $context), 403);

        return response()->json($this->documentQuery($context)->orderByDesc('documents.id')->paginate(20, [
            'documents.public_id as id', 'document_types.public_id as document_type_id', 'document_types.name as document_type_name',
            'documents.subject_type', DB::raw("CASE documents.subject_type WHEN 'organisation' THEN subject_organisations.public_id WHEN 'vehicle' THEN subject_vehicles.public_id ELSE subject_workforce.public_id END AS subject_id"),
            'documents.status', 'documents.issued_on', 'documents.expires_on', 'documents.original_filename', 'documents.reviewed_at',
        ]));
    }

    public function show(Request $request, DocumentAccess $access, string $organisation, string $document)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canView($context->user, $context), 403);

        return response()->json(['data' => $this->documentQuery($context)->where('documents.public_id', $document)->first([
            'documents.public_id as id', 'document_types.public_id as document_type_id', 'document_types.name as document_type_name',
            'documents.subject_type', DB::raw("CASE documents.subject_type WHEN 'organisation' THEN subject_organisations.public_id WHEN 'vehicle' THEN subject_vehicles.public_id ELSE subject_workforce.public_id END AS subject_id"),
            'documents.status', 'documents.issued_on', 'documents.expires_on', 'documents.original_filename', 'documents.mime_type', 'documents.size_bytes', 'documents.reviewed_at', 'documents.review_reason',
        ]) ?? abort(404)]);
    }

    public function upload(UploadDocumentRequest $request, DocumentAccess $access, RecordAuditEvent $audit)
    {
        abort_if(app()->environment('production'), 503, 'Secure document scanning is not configured for production uploads.');
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canUpload($context->user, $context), 403);
        $data = $request->validated();
        $type = DB::table('compliance_document_types')->where('public_id', $data['document_type_id'])->where('is_active', true)->first() ?? abort(404);
        if ($type->applies_to !== $data['subject_type']) {
            throw ValidationException::withMessages(['document_type_id' => 'Document type does not match the subject.']);
        }
        $subjectId = match ($data['subject_type']) {
            'organisation' => $context->organisation->public_id === $data['subject_id'] ? $context->organisation->getKey() : abort(404),
            'vehicle' => Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['subject_id'])->firstOrFail()->getKey(),
            'workforce' => WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['subject_id'])->firstOrFail()->getKey(),
            default => throw new \LogicException('Unsupported compliance subject type.'),
        };
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile && $file->isValid(), 422, 'The uploaded document is invalid.');
        $id = (string) Str::ulid();
        $key = $context->organisation->getKey().'/'.$id;
        try {
            if (! Storage::disk('compliance')->put($key, $file->getContent())) {
                abort(500, 'The private document could not be stored.');
            }
            $sha256 = hash_file('sha256', $file->getRealPath());
            if ($sha256 === false) {
                abort(500, 'The private document could not be fingerprinted.');
            }
            DB::transaction(function () use ($context, $audit, $request, $data, $type, $subjectId, $file, $id, $key, $sha256): void {
                DB::table('compliance_documents')->insert(['public_id' => $id, 'organisation_id' => $context->organisation->getKey(), 'document_type_id' => $type->id,
                    'subject_type' => $data['subject_type'], 'subject_id' => $subjectId, 'storage_key' => $key,
                    'original_filename' => basename(str_replace('\\', '/', $file->getClientOriginalName())), 'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize(),
                    'sha256' => $sha256, 'status' => 'pending', 'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null,
                    'created_at' => now(), 'updated_at' => now()]);
                $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'compliance-document.uploaded', 'compliance_document', $id, null, ['subject_type' => $data['subject_type'], 'subject_id' => $subjectId, 'document_type_id' => $type->id], $request->attributes->get('request_id'));
            });
        } catch (\Throwable $error) {
            Storage::disk('compliance')->delete($key);
            throw $error;
        }

        return response()->json(['data' => ['id' => $id, 'status' => 'pending']], 201);
    }

    public function download(Request $request, DocumentAccess $access, RecordAuditEvent $audit, string $organisation, string $document)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canDownload($context->user, $context), 403);
        $row = DB::table('compliance_documents')->where('organisation_id', $context->organisation->getKey())->where('public_id', $document)->first() ?? abort(404);
        abort_unless(Storage::disk('compliance')->exists($row->storage_key), 404);
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'compliance-document.downloaded', 'compliance_document', $document, null, ['status' => $row->status], $request->attributes->get('request_id'));

        return Storage::disk('compliance')->download($row->storage_key, $row->original_filename, ['Content-Type' => $row->mime_type]);
    }

    public function review(ReviewDocumentRequest $request, DocumentAccess $access, RecordAuditEvent $audit, string $organisation, string $document)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($access->canReview($context->user, $context), 403);
        $data = $request->validated();
        abort_if($data['decision'] === 'verified' && ! app()->environment('production') && ! Storage::disk('compliance')->exists((string) DB::table('compliance_documents')->where('organisation_id', $context->organisation->getKey())->where('public_id', $document)->value('storage_key')), 422, 'The document file is unavailable for review.');

        return DB::transaction(function () use ($context, $request, $audit, $document, $data) {
            $row = DB::table('compliance_documents')->where('organisation_id', $context->organisation->getKey())->where('public_id', $document)->lockForUpdate()->first() ?? abort(404);
            abort_unless($row->status === 'pending', 409);
            $update = ['status' => $data['decision'], 'reviewed_by' => $context->user->getKey(), 'reviewed_at' => now(), 'review_reason' => $data['reason'] ?? null, 'updated_at' => now()];
            if (array_key_exists('expires_on', $data)) {
                $update['expires_on'] = $data['expires_on'];
            }
            DB::table('compliance_documents')->where('id', $row->id)->update($update);
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'compliance-document.reviewed', 'compliance_document', $document, ['status' => $row->status], ['status' => $data['decision']], $request->attributes->get('request_id'), $data['reason'] ?? null);

            return response()->json(['data' => ['id' => $document, 'status' => $data['decision']]]);
        });
    }

    public function replace(UploadDocumentRequest $request, DocumentAccess $access, RecordAuditEvent $audit, string $organisation, string $document)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_if(app()->environment('production'), 503, 'Secure document scanning is not configured for production uploads.');
        abort_unless($access->canUpload($context->user, $context), 403);
        $data = $request->validated();
        $newId = (string) Str::ulid();
        $newKey = $context->organisation->getKey().'/'.$newId;
        try {
            return DB::transaction(function () use ($context, $audit, $request, $document, $data, $newId, $newKey): mixed {
                $old = DB::table('compliance_documents')->where('organisation_id', $context->organisation->getKey())->where('public_id', $document)->lockForUpdate()->first() ?? abort(404);
                abort_unless($old->status !== 'superseded', 409);
                $type = DB::table('compliance_document_types')->where('public_id', $data['document_type_id'])->where('is_active', true)->first() ?? abort(404);
                $subjectId = match ($data['subject_type']) {
                    'organisation' => $context->organisation->public_id === $data['subject_id'] ? $context->organisation->getKey() : null,
                    'vehicle' => Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['subject_id'])->value('id'),
                    'workforce' => WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['subject_id'])->value('id'),
                    default => throw new \LogicException('Unsupported compliance subject type.'),
                };
                if ($type->applies_to !== $data['subject_type'] || (int) $old->document_type_id !== (int) $type->id || $old->subject_type !== $data['subject_type'] || (int) $old->subject_id !== (int) $subjectId) {
                    throw ValidationException::withMessages(['document_type_id' => 'A replacement must keep the original document type and subject.']);
                }
                $file = $request->file('file');
                abort_unless($file instanceof UploadedFile && $file->isValid(), 422, 'The uploaded replacement is invalid.');
                if (! Storage::disk('compliance')->put($newKey, $file->getContent())) {
                    abort(500, 'The private document could not be stored.');
                }
                $sha256 = hash_file('sha256', $file->getRealPath());
                if ($sha256 === false) {
                    abort(500, 'The private document could not be fingerprinted.');
                }
                DB::table('compliance_documents')->insert(['public_id' => $newId, 'organisation_id' => $context->organisation->getKey(), 'document_type_id' => $type->id,
                    'subject_type' => $data['subject_type'], 'subject_id' => $subjectId, 'storage_key' => $newKey,
                    'original_filename' => basename(str_replace('\\', '/', $file->getClientOriginalName())), 'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize(),
                    'sha256' => $sha256, 'status' => 'pending', 'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('compliance_documents')->where('id', $old->id)->update(['status' => 'superseded', 'superseded_by_id' => DB::table('compliance_documents')->where('public_id', $newId)->value('id'), 'updated_at' => now()]);
                $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'compliance-document.replaced', 'compliance_document', $old->public_id, ['status' => $old->status], ['status' => 'superseded', 'replacement_id' => $newId], $request->attributes->get('request_id'));

                return response()->json(['data' => ['id' => $newId, 'status' => 'pending']], 201);
            });
        } catch (\Throwable $error) {
            Storage::disk('compliance')->delete($newKey);
            throw $error;
        }
    }

    private function documentQuery(TenantContext $context): Builder
    {
        return DB::table('compliance_documents as documents')->join('compliance_document_types as document_types', 'document_types.id', '=', 'documents.document_type_id')
            ->leftJoin('organisations as subject_organisations', function ($join): void {
                $join->on('subject_organisations.id', '=', 'documents.subject_id')->where('documents.subject_type', '=', 'organisation')
                    ->on('subject_organisations.id', '=', 'documents.organisation_id');
            })
            ->leftJoin('vehicles as subject_vehicles', function ($join): void {
                $join->on('subject_vehicles.id', '=', 'documents.subject_id')->where('documents.subject_type', '=', 'vehicle')
                    ->on('subject_vehicles.organisation_id', '=', 'documents.organisation_id');
            })
            ->leftJoin('workforce_profiles as subject_workforce', function ($join): void {
                $join->on('subject_workforce.id', '=', 'documents.subject_id')->where('documents.subject_type', '=', 'workforce')
                    ->on('subject_workforce.organisation_id', '=', 'documents.organisation_id');
            })->where('documents.organisation_id', $context->organisation->getKey());
    }
}

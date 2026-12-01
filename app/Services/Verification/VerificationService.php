<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Models\User;
use App\Models\VerificationAudit;
use App\Models\VerificationDocument;
use App\Notifications\VerificationDocumentRejected;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Collects host documents and turns an admin's decision into the verification
 * flags the rest of the system already reads. Every decision is written to
 * verification_audits, so "who verified this and when" always has an answer.
 */
final class VerificationService
{
    private const DISK = 'local'; // private; files are streamed by an admin-only route

    public function submit(User $host, VerificationDocumentType $type, UploadedFile $file): VerificationDocument
    {
        return DB::transaction(function () use ($host, $type, $file) {
            // A fresh upload replaces any earlier attempt of the same type.
            $this->discardExisting($host, $type);

            $document = VerificationDocument::query()->create([
                'user_id' => $host->id,
                'type' => $type,
                'path' => $file->store("verification/{$host->id}", self::DISK),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                'mime' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => $file->getSize() ?: 0,
                'status' => VerificationStatus::Pending,
            ]);

            $this->audit($host->id, null, $document->id, 'document_submitted', $type->value);

            return $document;
        });
    }

    public function approve(VerificationDocument $document, User $admin, ?string $note = null): VerificationDocument
    {
        return DB::transaction(function () use ($document, $admin, $note) {
            $document->forceFill([
                'status' => VerificationStatus::Approved,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            foreach ($this->applyFlags($document, true) as $field) {
                $this->audit($document->user_id, $admin->id, $document->id, 'flag_set', $field, $note);
            }

            $this->audit($document->user_id, $admin->id, $document->id, 'document_approved', $document->type->value, $note);

            return $document;
        });
    }

    public function reject(VerificationDocument $document, User $admin, string $reason): VerificationDocument
    {
        return DB::transaction(function () use ($document, $admin, $reason) {
            $document->forceFill([
                'status' => VerificationStatus::Rejected,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            // Losing a document takes the flag with it, unless another approved
            // document of the same kind still covers it.
            foreach ($this->applyFlags($document, false) as $field) {
                $this->audit($document->user_id, $admin->id, $document->id, 'flag_cleared', $field, $reason);
            }

            $this->audit($document->user_id, $admin->id, $document->id, 'document_rejected', $document->type->value, $reason);

            // The host cannot act on a rejection they never heard about.
            $document->user->notify(new VerificationDocumentRejected($document, $reason));
            \App\Support\Audit::record('document.rejected', $document, reason: $reason);

            return $document;
        });
    }

    /**
     * What the host still owes us.
     *
     * @return list<array{type: VerificationDocumentType, status: ?VerificationStatus, document: ?VerificationDocument, required: bool, satisfied: bool}>
     */
    public function checklist(User $host): array
    {
        /** @var Collection<int, VerificationDocument> $documents */
        $documents = $host->verificationDocuments()->get()->groupBy(fn ($d) => $d->type->value);

        $items = [];

        foreach (VerificationDocumentType::cases() as $type) {
            if ($type->isGuestId()) {
                continue;   // guest ID is asked for at booking, not on the host checklist
            }
            $latest = $documents->get($type->value)?->first();

            $items[] = [
                'type' => $type,
                'status' => $latest?->status,
                'document' => $latest,
                'required' => $type->isRequired(),
                'satisfied' => $latest?->status === VerificationStatus::Approved,
            ];
        }

        return $items;
    }

    /**
     * True when every required check has passed: either through documents we
     * reviewed here, or because the flags were already set (a host verified by
     * an external KYC provider, or imported from an earlier system).
     */
    public function isComplete(User $host): bool
    {
        if ($host->is_identity_verified && $host->is_pan_verified && $host->hostProfile?->is_property_docs_verified) {
            return true;
        }

        $approved = $host->verificationDocuments()
            ->where('status', VerificationStatus::Approved)
            ->pluck('type')
            ->map(fn ($type) => $type instanceof VerificationDocumentType ? $type : VerificationDocumentType::from($type));

        $hasProperty = $approved->contains(fn ($t) => $t->isPropertyProof());

        return $approved->contains(VerificationDocumentType::GovernmentId)
            && $approved->contains(VerificationDocumentType::Pan)
            && $hasProperty;
    }

    public function fileResponse(VerificationDocument $document)
    {
        abort_unless(Storage::disk(self::DISK)->exists($document->path), 404);

        return Storage::disk(self::DISK)->response($document->path, $document->original_name);
    }

    public function deletePending(VerificationDocument $document): void
    {
        abort_unless($document->status === VerificationStatus::Pending, 403);

        Storage::disk(self::DISK)->delete($document->path);
        $document->delete();
    }

    /** @return list<string> the flag columns that changed */
    private function applyFlags(VerificationDocument $document, bool $value): array
    {
        [$target, $fields] = $document->type->flags();

        if ($fields === []) {
            return [];
        }

        $user = $document->user;
        $record = $target === 'profile' ? $user->hostProfile : $user;

        if ($record === null) {
            return [];
        }

        // Property proof can come from either document type: keep the flag if the other is approved.
        if (! $value && $document->type->isPropertyProof()) {
            $stillCovered = $user->verificationDocuments()
                ->where('status', VerificationStatus::Approved)
                ->whereIn('type', [VerificationDocumentType::PropertyOwnership, VerificationDocumentType::Noc])
                ->whereKeyNot($document->id)
                ->exists();

            if ($stillCovered) {
                return [];
            }
        }

        $changed = [];

        foreach ($fields as $field) {
            if ((bool) $record->{$field} !== $value) {
                $record->forceFill([$field => $value]);
                $changed[] = $field;
            }
        }

        if ($changed !== [] && $target === 'user' && $value && in_array('is_identity_verified', $changed, true)) {
            $record->forceFill(['identity_verified_at' => now()]);
        }

        $record->save();

        return $changed;
    }

    private function discardExisting(User $host, VerificationDocumentType $type): void
    {
        foreach ($host->verificationDocuments()->where('type', $type)->get() as $old) {
            Storage::disk(self::DISK)->delete($old->path);
            $old->delete();
        }
    }

    private function audit(int $userId, ?int $actorId, ?int $documentId, string $action, ?string $field = null, ?string $note = null): void
    {
        VerificationAudit::query()->create([
            'user_id' => $userId,
            'actor_id' => $actorId,
            'verification_document_id' => $documentId,
            'action' => $action,
            'field' => $field,
            'note' => $note ? mb_substr($note, 0, 450) : null,
        ]);
    }
}

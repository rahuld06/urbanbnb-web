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

    /**
     * The live photo must be taken just now, with the phone's GPS position.
     * Merged into the upload rules of the website and the app.
     */
    public static function liveCaptureRules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'captured_at' => ['required', 'date', 'after:-10 minutes', 'before:+2 minutes'],
        ];
    }

    public static function liveCaptureMessages(): array
    {
        return [
            'latitude.required' => 'Allow location so we can see where the live photo was taken.',
            'longitude.required' => 'Allow location so we can see where the live photo was taken.',
            'captured_at.required' => 'Take the live photo with your camera just now.',
            'captured_at.after' => 'Take the live photo with your camera just now.',
            'captured_at.before' => 'Take the live photo with your camera just now.',
        ];
    }

    /** @param  array{latitude?: mixed, longitude?: mixed, accuracy?: mixed, captured_at?: mixed}  $capture  for live photos */
    public function submit(User $host, VerificationDocumentType $type, UploadedFile $file, array $capture = [], ?string $side = null): VerificationDocument
    {
        $side = in_array($side, $type->sides(), true) ? $side : 'front';

        return DB::transaction(function () use ($host, $type, $file, $capture, $side) {
            // A fresh upload replaces any earlier attempt of the same type and side.
            $this->discardExisting($host, $type, $side);

            $document = VerificationDocument::query()->create([
                'user_id' => $host->id,
                'type' => $type,
                'side' => $side,
                'path' => $file->store("verification/{$host->id}", self::DISK),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                'mime' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => $file->getSize() ?: 0,
                'status' => VerificationStatus::Pending,
                'latitude' => $capture['latitude'] ?? null,
                'longitude' => $capture['longitude'] ?? null,
                'location_accuracy_m' => isset($capture['accuracy']) ? (int) round((float) $capture['accuracy']) : null,
                'captured_at' => $capture['captured_at'] ?? null,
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
     * One item per type, and per side for the photo ID (front and back).
     *
     * @return list<array{type: VerificationDocumentType, side: string, sides: int, status: ?VerificationStatus, document: ?VerificationDocument, required: bool, satisfied: bool}>
     */
    public function checklist(User $host): array
    {
        /** @var Collection<int, VerificationDocument> $documents */
        $documents = $host->verificationDocuments()->latest('id')->get()
            ->groupBy(fn ($d) => $d->type->value.'|'.($d->side ?? 'front'));

        $items = [];

        foreach (VerificationDocumentType::cases() as $type) {
            if ($type->isGuestId()) {
                continue;   // guest ID is asked for at booking, not on the host checklist
            }
            foreach ($type->sides() as $side) {
                $latest = $documents->get($type->value.'|'.$side)?->first();

                $items[] = [
                    'type' => $type,
                    'side' => $side,
                    'sides' => count($type->sides()),
                    'status' => $latest?->status,
                    'document' => $latest,
                    'required' => $type->isRequired(),
                    'satisfied' => $latest?->status === VerificationStatus::Approved,
                ];
            }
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
        return $this->missing($host) === [];
    }

    /**
     * What still stands between this host and approval, in plain words.
     *
     * @return list<string>
     */
    public function missing(User $host): array
    {
        $profile = $host->relationLoaded('hostProfile') ? $host->hostProfile : $host->hostProfile()->first();
        $profile?->setRelation('user', $host);
        $missing = [...$host->contactsMissing(), ...($profile?->legalDetailsMissing() ?? ['host profile'])];

        $approvedDocs = $host->verificationDocuments()->where('status', VerificationStatus::Approved)->get(['type', 'side']);
        $approved = $approvedDocs->pluck('type');

        // Flags set by an external KYC provider or an earlier system also count.
        if (! $host->is_identity_verified) {
            foreach (VerificationDocumentType::GovernmentId->sides() as $side) {
                if (! $approvedDocs->contains(fn ($d) => $d->type === VerificationDocumentType::GovernmentId && ($d->side ?? 'front') === $side)) {
                    $missing[] = 'verified photo ID ('.$side.')';
                }
            }
        }
        if (! $approved->contains(VerificationDocumentType::Selfie)) {
            $missing[] = 'verified live photo';
        }
        if (! $host->is_pan_verified && ! $approved->contains(VerificationDocumentType::Pan)) {
            $missing[] = 'verified PAN card';
        }
        if (! $profile?->is_property_docs_verified && ! $approved->contains(fn ($t) => $t->isPropertyProof())) {
            $missing[] = 'verified property proof';
        }
        if (! $approved->contains(VerificationDocumentType::BankProof)) {
            $missing[] = 'verified cancelled cheque or passbook';
        }

        return $missing;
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

        // A two-sided photo ID counts once both sides are approved. Older uploads have no side and count alone.
        if ($value && $document->side !== null && count($document->type->sides()) > 1) {
            $others = array_diff($document->type->sides(), [$document->side]);
            $approvedSides = $user->verificationDocuments()->where('type', $document->type)
                ->where('status', VerificationStatus::Approved)->whereIn('side', $others)->count();
            if ($approvedSides < count($others)) {
                return [];
            }
        }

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

    private function discardExisting(User $host, VerificationDocumentType $type, string $side): void
    {
        $sameSide = fn ($q) => $side === 'front' ? $q->where('side', 'front')->orWhereNull('side') : $q->where('side', $side);
        foreach ($host->verificationDocuments()->where('type', $type)->where($sameSide)->get() as $old) {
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

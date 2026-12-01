<?php

declare(strict_types=1);

namespace App\Services\Kyc;

use App\Enums\VerificationDocumentType;
use App\Models\User;
use App\Services\Verification\VerificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * The guest's ID before booking (website and app), and the contact details
 * every booking update goes to: a real email and a WhatsApp number.
 */
final class GuestKyc
{
    public function __construct(private readonly VerificationService $verification) {}

    public static function rules(User $user): array
    {
        return [
            'type' => ['required', Rule::in(array_map(fn ($t) => $t->value, VerificationDocumentType::guestIdTypes()))],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'email' => [$user->needsEmail() ? 'required' : 'nullable', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => [$user->phone ? 'nullable' : 'required', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'whatsapp' => ['nullable', 'boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter your WhatsApp number with country code, e.g. +919876543210.',
            'phone.required' => 'Add your WhatsApp number: booking updates are sent there.',
            'email.required' => 'Add your email: invoices and booking details are sent there.',
            'document.mimes' => 'Upload a photo (JPG, PNG, HEIC) or a PDF.',
        ];
    }

    /** @param array{type: string, email?: ?string, phone?: ?string, whatsapp?: bool|string|null} $data */
    public function submit(User $user, array $data, UploadedFile $document): void
    {
        $changes = [];
        if (! empty($data['email']) && $data['email'] !== $user->email) {
            $changes['email'] = strtolower(trim($data['email']));
            $changes['email_verified_at'] = null;
        }
        if (! empty($data['phone']) && $data['phone'] !== $user->phone) {
            $changes['phone'] = $data['phone'];
            $changes['is_phone_verified'] = false;
        }
        if (filter_var($data['whatsapp'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $changes['whatsapp_opt_in_at'] = $user->whatsapp_opt_in_at ?? now();
            $changes['channel_preferences'] = array_merge($user->channel_preferences ?? [], ['whatsapp' => true]);
        }
        if ($changes) {
            $user->forceFill($changes)->save();
        }

        $this->verification->submit($user, VerificationDocumentType::from($data['type']), $document);
        \App\Support\Audit::record('guest.kyc_submitted', $user, label: $user->name, new: ['type' => $data['type']]);
    }

    /** What the KYC screens show. */
    public static function present(User $user): array
    {
        return [
            'state' => $user->guestKycState(),
            'can_book' => $user->hasSubmittedKyc(),
            'needs_email' => $user->needsEmail(),
            'needs_phone' => ! $user->phone,
            'whatsapp' => $user->whatsapp_opt_in_at !== null || $user->is_phone_verified,
            'types' => array_map(fn ($t) => ['value' => $t->value, 'label' => $t->label(), 'help' => $t->help()],
                VerificationDocumentType::guestIdTypes()),
        ];
    }
}

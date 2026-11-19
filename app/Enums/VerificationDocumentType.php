<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a host must send us, and which verification flag each one satisfies.
 *
 * Deliberately excluded: the Aadhaar number itself. UIDAI rules bar storing it,
 * so we keep only the outcome and a provider reference. If you later plug in a
 * licensed KYC provider (Digio, Signzy, Karza), its pass/fail result should set
 * the same flags these documents do.
 */
enum VerificationDocumentType: string
{
    case GovernmentId = 'government_id';
    case Pan = 'pan';
    case AddressProof = 'address_proof';
    case PropertyOwnership = 'property_ownership';
    case Noc = 'noc';
    case GstinCertificate = 'gstin_certificate';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentId => 'Government photo ID',
            self::Pan => 'PAN card',
            self::AddressProof => 'Address proof',
            self::PropertyOwnership => 'Proof you own the property',
            self::Noc => 'No-objection certificate',
            self::GstinCertificate => 'GST registration certificate',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::GovernmentId => 'Passport, driving licence, voter ID or Aadhaar. Mask the first 8 digits of an Aadhaar number before uploading.',
            self::Pan => 'A clear photo of the card. The name must match your payout account.',
            self::AddressProof => 'A utility bill or bank statement from the last three months.',
            self::PropertyOwnership => 'Sale deed, property tax receipt or electricity bill in your name.',
            self::Noc => 'Only if you are not the owner: written permission from the owner or society.',
            self::GstinCertificate => 'Only if you gave us a GSTIN.',
        };
    }

    /** Required before a host can be approved. */
    public function isRequired(): bool
    {
        return in_array($this, [self::GovernmentId, self::Pan, self::PropertyOwnership], true);
    }

    /** Either of these satisfies the property check. */
    public function isPropertyProof(): bool
    {
        return in_array($this, [self::PropertyOwnership, self::Noc], true);
    }

    /** @return array{0: 'user'|'profile', 1: list<string>} which record and columns approval flips */
    public function flags(): array
    {
        return match ($this) {
            self::GovernmentId => ['user', ['is_identity_verified']],
            self::Pan => ['user', ['is_pan_verified']],
            self::AddressProof => ['user', []],
            self::PropertyOwnership, self::Noc => ['profile', ['is_property_docs_verified']],
            self::GstinCertificate => ['profile', ['is_gstin_verified']],
        };
    }
}

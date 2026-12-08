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
    case Selfie = 'selfie';
    case Pan = 'pan';
    case AddressProof = 'address_proof';
    case PropertyOwnership = 'property_ownership';
    case Noc = 'noc';
    case GstinCertificate = 'gstin_certificate';
    case BankProof = 'bank_proof';

    // Guest ID (KYC before booking)
    case Aadhaar = 'aadhaar';
    case DrivingLicence = 'driving_licence';
    case Passport = 'passport';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentId => 'Government photo ID',
            self::Selfie => 'Live photo of you',
            self::Pan => 'PAN card',
            self::AddressProof => 'Address proof (optional)',
            self::PropertyOwnership => 'Proof you own the property',
            self::Noc => 'No-objection certificate',
            self::GstinCertificate => 'GST registration certificate',
            self::BankProof => 'Cancelled cheque or passbook',
            self::Aadhaar => 'Aadhaar card',
            self::DrivingLicence => 'Driving licence',
            self::Passport => 'Passport',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::GovernmentId => 'The ID you chose in tax and legal details: Aadhaar, voter ID, driving licence or passport. Send the front and the back (for a passport, the photo page and the last page). Mask the first 8 digits of an Aadhaar number.',
            self::Selfie => 'Take it now with your front camera: face clearly visible, good light, no sunglasses or cap. We compare it with your photo ID.',
            self::Pan => 'A clear photo of the card. The name must match your payout account.',
            self::AddressProof => 'Not required. A utility bill or bank statement for the property address, from the last three months.',
            self::PropertyOwnership => 'Sale deed, property tax receipt or electricity bill in your name.',
            self::Noc => 'Only if you are not the owner: written permission from the owner or society.',
            self::GstinCertificate => 'Only if you gave us a GSTIN.',
            self::BankProof => 'A cancelled cheque, or the passbook page showing your name, account number and IFSC. It must match your payout account.',
            self::Aadhaar => 'Upload a masked Aadhaar (first 8 digits hidden), as UIDAI asks. Download it from myaadhaar.uidai.gov.in. Both sides in one photo or PDF.',
            self::DrivingLicence => 'Both sides in one photo or PDF. Name and photo must be readable.',
            self::Passport => 'The page with your photo and name.',
        };
    }

    /** Required before a host can be approved. */
    public function isRequired(): bool
    {
        return in_array($this, [self::GovernmentId, self::Selfie, self::Pan, self::PropertyOwnership, self::BankProof], true);
    }

    /** The ID a guest gives before booking. */
    public static function guestIdTypes(): array
    {
        return [self::Aadhaar, self::DrivingLicence, self::Passport];
    }

    public function isGuestId(): bool
    {
        return in_array($this, self::guestIdTypes(), true);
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
            self::AddressProof, self::Selfie => ['user', []],
            self::PropertyOwnership, self::Noc => ['profile', ['is_property_docs_verified']],
            self::GstinCertificate => ['profile', ['is_gstin_verified']],
            self::BankProof => ['profile', []],
            self::Aadhaar, self::DrivingLicence, self::Passport => ['user', ['is_identity_verified']],
        };
    }

    /** @return list<string> the pages a host sends: the photo ID needs both sides */
    public function sides(): array
    {
        return $this === self::GovernmentId ? ['front', 'back'] : ['front'];
    }

    /** "Front" / "Back", or the passport's pages. */
    public static function sideLabel(string $side, ?string $idType = null): string
    {
        return match (true) {
            $side === 'back' && $idType === 'passport' => 'last page',
            $side === 'back' => 'back',
            $idType === 'passport' => 'photo page',
            default => 'front',
        };
    }

    /** Must be a photo taken on the spot, not a scan or PDF. */
    public function isLivePhoto(): bool
    {
        return $this === self::Selfie;
    }
}

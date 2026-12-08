<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\VerificationDocumentType;
use App\Models\HostProfile;
use App\Support\Audit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * "Download all KYC" for one host: every document they sent, named by what it
 * is, plus a short summary. Built in a temp file, deleted once sent, and every
 * download is written to the audit log.
 */
final class KycArchive
{
    public function download(HostProfile $profile): BinaryFileResponse
    {
        $user = $profile->user;
        $tmp = tempnam(sys_get_temp_dir(), 'kyc');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $count = 0;
        foreach ($user->verificationDocuments()->oldest('id')->get() as $doc) {
            if (! Storage::disk('local')->exists($doc->path)) {
                continue;
            }
            $ext = strtolower(pathinfo($doc->path, PATHINFO_EXTENSION) ?: pathinfo($doc->original_name, PATHINFO_EXTENSION) ?: 'bin');
            $side = count($doc->type->sides()) > 1 ? '-'.($doc->side ?? 'front') : '';
            $name = sprintf('%02d-%s%s-%s.%s', ++$count, $doc->type->value, $side, $doc->status->value, $ext);
            $zip->addFromString($name, (string) Storage::disk('local')->get($doc->path));
        }

        $zip->addFromString('summary.txt', $this->summary($profile));
        $zip->close();

        Audit::record('host.kyc_downloaded', $user, new: ['files' => $count]);

        $file = 'kyc-'.Str::slug($profile->legal_name ?: $user->name).'-'.$user->id.'-'.now()->format('Ymd').'.zip';

        return response()->download($tmp, $file, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function summary(HostProfile $p): string
    {
        $u = $p->user;
        $lines = [
            'UrbanBnB host KYC — downloaded '.now()->timezone('Asia/Kolkata')->format('j M Y H:i').' IST by '.auth()->user()?->email,
            '',
            'Host account:      #'.$u->id.' '.$u->name,
            'Legal name:        '.($p->legal_name ?? '—'),
            'Role:              '.($p->host_relationship ?? '—'),
            'Date of birth:     '.($u->date_of_birth?->format('j M Y') ?? '—'),
            'Mobile:            '.($u->phone ?? '—').($u->is_phone_verified ? ' (verified)' : ' (not verified)'),
            'Email:             '.$u->email.(($u->is_email_verified || $u->email_verified_at) ? ' (verified)' : ' (not verified)'),
            'PAN:               '.($p->pan_last4 ? '••••••'.$p->pan_last4 : '—'),
            'Photo ID:          '.(HostProfile::ID_TYPES[$p->id_document_type] ?? '—').($p->id_number_last4 ? ' ending '.$p->id_number_last4 : ''),
            'Property address:  '.implode(', ', array_filter([$p->property_address_line1, $p->property_locality, $p->property_city, $p->property_state, $p->property_pincode])),
            'Landmark:          '.($p->property_landmark ?? '—'),
            'Property location: '.($p->propertyMapsUrl() ?? '—').($p->property_location_source ? ' ('.$p->property_location_source.')' : ''),
            'Bank:              '.implode(' · ', array_filter([$p->bank_name, $p->bank_account_type, $p->bank_ifsc,
                $p->bank_account_last4 ? 'ending '.$p->bank_account_last4 : null])),
            'Host status:       '.$p->status->value,
            '',
            'Full PAN, ID and account numbers are not included. They stay encrypted in the admin panel.',
        ];

        return implode("\n", $lines)."\n";
    }
}

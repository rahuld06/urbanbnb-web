<?php

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use Filament\Pages\Page;
use App\Models\HostProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HostReviewDashboard extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';
    protected static ?string $navigationLabel = 'Host review & bank checks';
    protected static ?string $navigationGroup = AdminNavigation::PEOPLE;
    protected static ?int $navigationSort = 50;
    protected static string $view = 'filament.pages.host-review-dashboard';

    public ?int $hostId     = null;
    public $host            = null;
    public $hostProfile     = null;
    public $listings        = [];
    public $allHosts        = [];
    public array $hpCols    = [];

    public function mount(): void
    {
        $this->hostId = request('host_id') ? (int) request('host_id') : null;

        // Load all host profiles joined with users for the queue list
        try {
            $this->allHosts = DB::table('host_profiles')
                ->join('users', 'host_profiles.user_id', '=', 'users.id')
                ->whereNull('users.deleted_at')
                ->select(
                    'host_profiles.id as hp_id',
                    'host_profiles.user_id',
                    'host_profiles.status',
                    'host_profiles.bank_validated_at',
                    'host_profiles.created_at as applied_at',
                    'users.name',
                    'users.email'
                )
                ->orderByRaw("FIELD(host_profiles.status, 'pending_review', 'approved', 'rejected')")
                ->orderBy('host_profiles.created_at', 'desc')
                ->get()
                ->toArray();
        } catch (\Throwable $e) {
            $this->allHosts = [];
        }

        // If no host_id given, pick first pending host or first host
        if (!$this->hostId) {
            foreach ($this->allHosts as $h) {
                if ($h->status === 'pending_review') {
                    $this->hostId = $h->user_id;
                    break;
                }
            }
            if (!$this->hostId && count($this->allHosts) > 0) {
                $this->hostId = $this->allHosts[0]->user_id;
            }
        }

        if ($this->hostId) {
            $this->host        = User::find($this->hostId);
            $this->hostProfile = HostProfile::where('user_id', $this->hostId)->first();
        }

        try {
            $this->hpCols = Schema::getColumnListing('host_profiles');
        } catch (\Throwable $e) {
            $this->hpCols = [];
        }

        // Listings belong to their host through host_id.
        $this->listings = $this->hostId
            ? DB::table('listings')->where('host_id', $this->hostId)->latest()->get()->toArray()
            : [];
    }

    public string $rejectReason = '';

    public string $note = '';

    /**
     * Each required check, from the host's documents (or flags set by an
     * external KYC provider). Documents are reviewed in the Verification Queue.
     *
     * @return list<array{name: string, state: string, date: ?string, map: ?string, where: ?string}> state: approved | pending | rejected | missing | optional
     */
    public function kycRows(): array
    {
        if (! $this->host) {
            return [];
        }
        $docs = $this->host->verificationDocuments()->latest()->get();
        $row = function (string $name, array $types, bool $flag = false, bool $optional = false, string $side = 'front') use ($docs) {
            $doc = $docs->first(fn ($d) => in_array($d->type instanceof \BackedEnum ? $d->type->value : $d->type, $types, true)
                && ($d->side ?? 'front') === $side);
            $state = match (true) {
                $flag => 'approved',
                $doc !== null => $doc->status instanceof \BackedEnum ? $doc->status->value : (string) $doc->status,
                $optional => 'optional',
                default => 'missing',
            };

            return ['name' => $name, 'state' => $state, 'date' => $doc?->updated_at?->format('d M Y H:i'),
                'map' => $doc?->mapsUrl(), 'where' => $doc?->locationLabel()];
        };

        return [
            $row('Government photo ID (front)', ['government_id'], (bool) $this->host->is_identity_verified),
            $row('Government photo ID (back)', ['government_id'], (bool) $this->host->is_identity_verified, side: 'back'),
            $row('Live photo', ['selfie'], false),
            $row('PAN card', ['pan'], (bool) $this->host->is_pan_verified),
            $row('Property ownership or NOC', ['property_ownership', 'noc'], (bool) $this->hostProfile?->is_property_docs_verified),
            $row('Cancelled cheque or passbook', ['bank_proof']),
            $row('Address proof', ['address_proof'], optional: true),
            $row('GSTIN certificate', ['gstin_certificate'], (bool) $this->hostProfile?->is_gstin_verified, optional: true),
        ];
    }

    public function canModerate(): bool
    {
        return (bool) auth()->user()?->canModerate();
    }

    /** Same rule as Host applications → Approve: photo ID, PAN and property proof verified first. */
    public function approveHost(): void
    {
        $profile = $this->hostProfile;
        abort_unless($this->canModerate() && $profile, 403);

        if (! app(\App\Services\Verification\VerificationService::class)->isComplete($this->host)) {
            \Filament\Notifications\Notification::make()->title('Not yet: some details are still needed.')
                ->body('Still needed: '.implode(', ', app(\App\Services\Verification\VerificationService::class)->missing($this->host)).'.')->danger()->send();

            return;
        }

        $profile->forceFill([
            'status' => \App\Enums\HostStatus::Approved,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ])->save();
        $this->host->notify(new \App\Notifications\HostApplicationReviewed(approved: true));
        \App\Support\Audit::record('host.approved', $this->host);

        \Filament\Notifications\Notification::make()->title('Host approved. They have been told.')->success()->send();
    }

    public function rejectHost(): void
    {
        $profile = $this->hostProfile;
        abort_unless($this->canModerate() && $profile, 403);
        $this->validate(['rejectReason' => ['required', 'string', 'min:10', 'max:500']],
            ['rejectReason.*' => 'Write at least 10 characters: the host sees this reason.']);

        $profile->forceFill([
            'status' => \App\Enums\HostStatus::Rejected,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => $this->rejectReason,
        ])->save();
        $this->host->notify(new \App\Notifications\HostApplicationReviewed(approved: false, reason: $this->rejectReason));
        \App\Support\Audit::record('host.rejected', $this->host, reason: $this->rejectReason);
        $this->rejectReason = '';

        \Filament\Notifications\Notification::make()->title('Application rejected. The host has been told why.')->warning()->send();
    }

    /** Internal notes, kept in the audit log against this host. */
    public function saveNote(): void
    {
        abort_unless(auth()->user()?->isAdmin() && $this->hostProfile, 403);
        $this->validate(['note' => ['required', 'string', 'max:500']]);

        \App\Support\Audit::record('host.admin_note', $this->hostProfile, label: $this->hostProfile->display_name, reason: $this->note);
        $this->note = '';

        \Filament\Notifications\Notification::make()->title('Note saved.')->success()->send();
    }

    public function notes(): \Illuminate\Support\Collection
    {
        return $this->hostProfile
            ? \App\Models\AuditLog::query()->where('action', 'host.admin_note')
                ->where('entity_type', HostProfile::class)->where('entity_id', $this->hostProfile->id)
                ->latest('created_at')->limit(20)->with('actor')->get()
            : collect();
    }

    /** Admins who handle money see full bank details (to check and to pay); the look is audited. */
    public function canSeeBankDetails(): bool
    {
        return (bool) auth()->user()?->canMoveMoney();
    }

    /** Full transfer details for the bank section, or null when hidden or not given. */
    public function bankDetails(): ?array
    {
        $profile = $this->hostProfile;
        if (! $profile || ! $profile->payout_method || ! $this->canSeeBankDetails()) {
            return null;
        }
        \App\Support\Audit::record('host.bank_details_viewed', $profile, label: $profile->display_name);

        return \App\Services\Payments\Payouts\ManualPayoutGateway::transferDetails($profile);
    }

    /** The details are right (name matches, account checked): the host can be paid. */
    public function verifyBank(): void
    {
        abort_unless($this->canSeeBankDetails() && $this->hostProfile?->payout_method, 403);

        $this->hostProfile->forceFill([
            'bank_validated_at' => now(),
            'is_bank_mandate_verified' => true,
            'bank_registered_name' => $this->hostProfile->bank_registered_name ?? $this->hostProfile->bank_account_holder,
        ])->save();
        \App\Support\Audit::record('host.bank_verified_manually', $this->hostProfile, label: $this->hostProfile->display_name);

        \Filament\Notifications\Notification::make()->title('Bank details verified. This host can now be paid.')->success()->send();
    }

    /** Stops payouts to this account until it is checked again. */
    public function revokeBank(): void
    {
        abort_unless($this->canSeeBankDetails() && $this->hostProfile, 403);

        $this->hostProfile->forceFill(['bank_validated_at' => null, 'is_bank_mandate_verified' => false])->save();
        \App\Support\Audit::record('host.bank_verification_revoked', $this->hostProfile, label: $this->hostProfile->display_name);

        \Filament\Notifications\Notification::make()->title('Bank verification removed. Payouts to this host are paused.')->warning()->send();
    }

    public function hp(string $col, $default = null)
    {
        if (!$this->hostProfile) return $default;
        if (!empty($this->hpCols) && !in_array($col, $this->hpCols)) return $default;
        return $this->hostProfile->{$col} ?? $default;
    }
}

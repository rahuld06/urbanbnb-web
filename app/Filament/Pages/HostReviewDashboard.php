<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use App\Models\HostProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HostReviewDashboard extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';
    protected static ?string $navigationLabel = 'Host Review';
    protected static ?string $navigationGroup = 'Moderation';
    protected static ?int $navigationSort = 1;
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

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

        try {
            $this->listings = DB::table('listings')
                ->where('user_id', $this->hostId)
                ->latest()->get()->toArray();
        } catch (\Throwable $e) {
            try {
                $this->listings = DB::table('properties')
                    ->where('user_id', $this->hostId)
                    ->latest()->get()->toArray();
            } catch (\Throwable $e2) {
                $this->listings = [];
            }
        }
    }

    public function hp(string $col, $default = null)
    {
        if (!$this->hostProfile) return $default;
        if (!empty($this->hpCols) && !in_array($col, $this->hpCols)) return $default;
        return $this->hostProfile->{$col} ?? $default;
    }
}

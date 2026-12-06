<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\BookingStatus;
use App\Enums\ListingStatus;
use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

final class AdminDeleteUserTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function booking(User $guest, User $host, BookingStatus $status): Booking
    {
        return Booking::query()->forceCreate([
            'reference' => 'UB-'.strtoupper(bin2hex(random_bytes(4))), 'customer_id' => $guest->id,
            'listing_id' => $this->makeListing($host)->id, 'host_id' => $host->id,
            'check_in_date' => '2026-11-01', 'check_out_date' => '2026-11-03', 'nights' => 2, 'guests_count' => 2,
            'currency' => 'INR', 'nightly_rate_minor' => 400_000, 'subtotal_minor' => 800_000, 'cleaning_fee_minor' => 0,
            'guest_service_fee_minor' => 0, 'total_price_minor' => 800_000, 'status' => $status,
        ]);
    }

    private function deleteFromAdmin(User $user, string $confirm = 'DELETE')
    {
        return Livewire::test(ListUsers::class)
            ->callTableAction('deleteUser', $user, ['confirm' => $confirm, 'reason' => 'Asked us to delete it']);
    }

    public function test_an_account_with_no_bookings_is_removed_with_its_files(): void
    {
        $user = $this->makeUser(['phone' => '+919876543210', 'avatar_path' => 'avatars/a.jpg']);
        Storage::disk('public')->put('avatars/a.jpg', 'x');
        Storage::disk('local')->put('verification/1/id.jpg', 'x');
        $user->verificationDocuments()->forceCreate(['type' => 'government_id', 'path' => 'verification/1/id.jpg',
            'original_name' => 'id.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 1, 'status' => 'pending']);

        $this->deleteFromAdmin($user)->assertHasNoTableActionErrors();

        $this->assertNull(User::withTrashed()->find($user->id));
        Storage::disk('public')->assertMissing('avatars/a.jpg');
        Storage::disk('local')->assertMissing('verification/1/id.jpg');
        $this->assertSame('Asked us to delete it', AuditLog::query()->where('action', 'user.deleted')->value('reason'));
    }

    public function test_a_host_with_past_bookings_is_erased_but_the_bookings_stay(): void
    {
        $host = $this->makeHost();
        $host->forceFill(['phone' => '+919812345678', 'name' => 'Asha Dkhar'])->save();
        $booking = $this->booking($this->makeUser(), $host, BookingStatus::Completed);
        $host->createToken('app');

        $this->deleteFromAdmin($host)->assertHasNoTableActionErrors();

        $gone = User::withTrashed()->findOrFail($host->id);
        $this->assertTrue($gone->trashed());
        $this->assertSame('Deleted user', $gone->name);
        $this->assertNull($gone->phone);
        $this->assertStringEndsWith('@users.urbanbnb.invalid', $gone->email);
        $this->assertSame(0, $gone->tokens()->count());
        $this->assertSame(ListingStatus::Archived, $booking->listing()->first()->status);
        $this->assertNotNull(Booking::query()->find($booking->id));
        $this->assertNull(User::query()->where('email', 'like', 'deleted-%')->first(), 'hidden from normal queries');
    }

    public function test_a_guest_with_an_unfinished_stay_cannot_be_deleted(): void
    {
        $guest = $this->makeUser();
        $this->booking($guest, $this->makeHost(), BookingStatus::Confirmed);

        $this->deleteFromAdmin($guest);

        $this->assertFalse(User::withTrashed()->findOrFail($guest->id)->trashed());
        $this->assertSame(0, AuditLog::query()->where('action', 'user.deleted')->count());
    }

    public function test_the_word_delete_must_be_typed(): void
    {
        $user = $this->makeUser();

        $this->deleteFromAdmin($user, 'delete')->assertHasTableActionErrors(['confirm']);

        $this->assertNotNull(User::query()->find($user->id));
    }

    public function test_only_super_admins_see_it_and_never_on_admins(): void
    {
        $other = $this->makeUser(['admin_role' => AdminRole::Auditor], UserRole::Admin);
        Livewire::test(ListUsers::class)->assertTableActionHidden('deleteUser', $other)
            ->assertTableActionHidden('deleteUser', $this->admin)
            ->assertTableActionVisible('deleteUser', $this->makeUser());

        $this->actingAs($other);
        Livewire::test(ListUsers::class)->assertTableActionHidden('deleteUser', $this->makeUser());
    }
}

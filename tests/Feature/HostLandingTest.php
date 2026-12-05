<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\SafeRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The public /host page, the desk at /host/dashboard, and returning there after sign-in. */
final class HostLandingTest extends TestCase
{
    use RefreshDatabase;

    private function landingHost(HostStatus $status): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Host])->save();
        $user->hostProfile()->create(['display_name' => 'Landing Host'])
            ->forceFill(['status' => $status])->save();

        return $user->fresh();
    }

    public function test_shows_the_host_landing_page_to_signed_out_visitors(): void
    {
        $this->get('/host')
            ->assertOk()
            ->assertSee('Turn your extra space into steady income on UrbanBNB')
            ->assertSee(route('login', ['redirect' => '/host/dashboard']), false);
    }

    public function test_shows_the_landing_page_to_signed_in_guests_with_get_started_pointing_at_the_desk(): void
    {
        $this->actingAs(User::factory()->create()->fresh())
            ->get('/host')
            ->assertOk()
            ->assertSee(route('host.dashboard'), false);
    }

    public function test_sends_the_android_host_app_on_to_the_dashboard(): void
    {
        $this->get('/host?source=app')
            ->assertRedirect(route('host.dashboard', ['source' => 'app']));
    }

    public function test_sends_existing_hosts_on_to_the_dashboard(): void
    {
        $this->actingAs($this->landingHost(HostStatus::Approved))
            ->get('/host')
            ->assertRedirect(route('host.dashboard'));
    }

    public function test_serves_the_dashboard_at_host_dashboard_for_approved_hosts(): void
    {
        $this->assertSame('/host/dashboard', route('host.dashboard', absolute: false));

        $this->actingAs($this->landingHost(HostStatus::Approved))
            ->get('/host/dashboard')
            ->assertOk();
    }

    public function test_sends_signed_out_visitors_of_the_dashboard_to_login_with_a_return_path(): void
    {
        $this->get('/host/dashboard')
            ->assertRedirect(route('login', ['redirect' => '/host/dashboard']));
    }

    public function test_returns_to_the_dashboard_after_a_password_sign_in(): void
    {
        $user = $this->landingHost(HostStatus::Approved);
        $user->forceFill(['password' => 'Secret-pass-123'])->save();

        $this->get('/login?redirect=/host/dashboard')->assertOk();

        $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-123'])
            ->assertRedirect(url('/host/dashboard'));
    }

    public function test_remembers_a_safe_return_path_for_google_and_phone_sign_in(): void
    {
        $this->get('/login?redirect=/host/dashboard')
            ->assertSessionHas('url.intended', url('/host/dashboard'));
    }

    public function test_ignores_return_paths_that_point_off_the_site(): void
    {
        $this->get('/login?redirect=//evil.example')
            ->assertSessionMissing('url.intended');
    }

    public function test_sends_signed_in_non_hosts_from_the_desk_to_the_application_form(): void
    {
        $this->actingAs(User::factory()->create()->fresh())
            ->get('/host/dashboard')
            ->assertRedirect(route('host.apply.form'));
    }

    #[DataProvider('returnPaths')]
    public function test_only_accepts_same_site_return_paths(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, SafeRedirect::path($input));
    }

    public static function returnPaths(): array
    {
        return [
            ['/host/dashboard', '/host/dashboard'],
            ['/host/dashboard?source=app', '/host/dashboard?source=app'],
            ['https://evil.example', null],
            ['//evil.example', null],
            ['/\\evil.example', null],
            ["/host\r\nLocation: x", null],
            ['', null],
            [null, null],
        ];
    }
}

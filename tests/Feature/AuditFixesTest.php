<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Resources\WebhookEventResource\Pages\ListWebhookEvents;
use App\Models\WebhookEvent;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Fixes from the 5 Dec 2026 audit. */
final class AuditFixesTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_a_webhook_event_opens_and_shows_its_payload_with_personal_data_hidden(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $event = WebhookEvent::query()->create(['id' => 'razorpay:evt_1', 'provider' => 'razorpay', 'type' => 'payment.authorized',
            'payload' => ['event' => 'payment.authorized', 'payload' => ['payment' => ['entity' => [
                'id' => 'pay_123', 'amount' => 380000, 'email' => 'guest@example.com', 'notes' => ['booking' => 'UB-1'],
            ]]]]]);

        Livewire::test(ListWebhookEvents::class)
            ->mountTableAction('view', $event)
            ->assertSuccessful()
            ->assertSee('pay_123')
            ->assertDontSee('guest@example.com');
    }

    public function test_pages_send_security_headers(): void
    {
        $response = $this->get('https://localhost/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('max-age=', (string) $response->headers->get('Strict-Transport-Security'));
        $this->assertSame(200, $this->getJson('/api/v1/meta')->assertHeader('X-Content-Type-Options', 'nosniff')->status());
    }
}

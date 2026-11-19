<?php

use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function hostWithStatus(HostStatus $status): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => UserRole::Host])->save();
    $user->hostProfile()->create(['display_name' => 'Test Host'])
        ->forceFill(['status' => $status])->save();

    return $user->fresh();
}

it('blocks listing creation for pending hosts', function () {
    Sanctum::actingAs(hostWithStatus(HostStatus::PendingReview), ['customer', 'host']);

    $this->postJson('/api/v1/host/listings', [])
        ->assertForbidden()
        ->assertJson(['code' => 'HOST_NOT_APPROVED']);
});

it('lets approved hosts reach listing validation', function () {
    Sanctum::actingAs(hostWithStatus(HostStatus::Approved), ['customer', 'host']);

    $this->postJson('/api/v1/host/listings', [])->assertUnprocessable();
});

it('rejects customer tokens on host routes', function () {
    Sanctum::actingAs(hostWithStatus(HostStatus::Approved), ['customer']);

    $this->getJson('/api/v1/host/listings')->assertForbidden();
});

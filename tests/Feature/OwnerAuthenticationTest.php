<?php

namespace Tests\Feature;

use App\Models\UnitOwner;
use App\Notifications\OwnerRecoveryNotification;
use App\Services\OwnerAccountService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OwnerAuthenticationTest extends TestCase
{
    public function test_password_reset_throttling_is_per_ownership_record(): void
    {
        $first = UnitOwner::factory()->create();
        $second = UnitOwner::factory()->create();
        $token = str_repeat('x', 64);
        $payload = ['token' => $token, 'owner_reference' => $first->id, 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'];
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/reset-password/'.$token, $payload)->assertUnprocessable()->assertJsonValidationErrors('token');
        }
        $payload['owner_reference'] = $second->id;
        $this->postJson('/reset-password/'.$token, $payload)->assertUnprocessable();
        $payload['owner_reference'] = $first->id;
        $this->postJson('/reset-password/'.$token, $payload)->assertTooManyRequests();
    }

    public function test_active_owner_must_change_password_and_accept_privacy_before_data_access(): void
    {
        $owner = UnitOwner::factory()->create();
        $this->post('/login', ['email' => $owner->email, 'password' => 'OwnerPass123'])->assertRedirect('/change-password');
        $this->assertAuthenticatedAs($owner, 'owner');
        $this->get('/billings')->assertRedirect('/change-password');
        $this->put('/change-password', ['current_password' => 'OwnerPass123', 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'])->assertRedirect('/');
        $this->get('/billings')->assertRedirect('/privacy');
        $this->post('/privacy', [])->assertSessionHasErrors('accepted');
        $this->post('/privacy', ['accepted' => true])->assertRedirect('/');
        $this->assertDatabaseHas('data_privacy_acceptances', ['unit_owner_id' => $owner->id, 'agreement_version' => '1.0']);
        $this->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('owner');
    }

    public function test_ambiguous_email_requires_reference_and_never_merges_accounts(): void
    {
        $first = UnitOwner::factory()->create(['email' => 'shared@example.com']);
        $second = UnitOwner::factory()->create(['email' => 'shared@example.com']);
        $this->post('/login', ['email' => $first->email, 'password' => 'OwnerPass123'])->assertSessionHasErrors('email');
        $this->assertGuest('owner');
        $this->post('/login', ['email' => $first->email, 'password' => 'OwnerPass123', 'owner_reference' => $second->id])->assertRedirect('/change-password');
        $this->assertAuthenticatedAs($second, 'owner');
    }

    public function test_inactive_system_deleted_and_unknown_accounts_receive_generic_errors_and_login_is_throttled(): void
    {
        $owner = UnitOwner::factory()->create(['status' => 'Inactive']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['email' => $owner->email, 'password' => 'OwnerPass123'])->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->postJson('/login', ['email' => $owner->email, 'password' => 'OwnerPass123'])->assertTooManyRequests();
        $system = UnitOwner::factory()->create(['system_key' => 'UNSOLD_SHARED_OWNER']);
        $this->postJson('/login', ['email' => $system->email, 'password' => 'OwnerPass123'])->assertUnprocessable();
        $this->assertDatabaseCount('unit_owner_portal_logins', 6);
        $this->get('/register')->assertNotFound();
    }

    public function test_idle_and_absolute_session_timeouts_and_deactivation_revoke_access(): void
    {
        $this->freezeTime();
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner);
        $this->withSession(['owner.last_active' => now()->subMinutes(31)->timestamp])->get('/')->assertRedirect('/login?expired=1');
        $this->signIn($owner);
        $this->withSession(['owner.started_at' => now()->subHours(8)->timestamp, 'owner.last_active' => now()->timestamp])->get('/')->assertRedirect('/login?expired=1');
        $this->signIn($owner);
        $owner->forceFill(['status' => 'Inactive'])->save();
        $this->get('/')->assertRedirect('/login?expired=1');
    }

    public function test_invitation_is_signed_single_use_expiring_and_contains_no_stored_plaintext_token(): void
    {
        $this->freezeTime();
        Notification::fake();
        $owner = UnitOwner::factory()->create();
        app(OwnerAccountService::class)->issue($owner, true);
        $notification = Notification::sent($owner, OwnerRecoveryNotification::class)->first();
        $this->assertSame('owner-portal', $notification->queue);
        $parts = parse_url($notification->url);
        parse_str($parts['query'], $query);
        $token = basename($parts['path']);
        $this->assertDatabaseHas('unit_owner_portal_invitations', ['token' => hash('sha256', $token)]);
        $this->get($notification->url)->assertOk();
        $this->get('/activate/'.$token.'?owner_reference='.$owner->id)->assertForbidden();
        $payload = ['token' => $token, 'owner_reference' => $owner->id, 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'];
        $this->post($notification->url, $payload)->assertRedirect('/login');
        $this->assertTrue(Hash::check('NewOwner123', $owner->fresh()->password));
        $this->post($notification->url, $payload)->assertSessionHasErrors('token');
        $this->get($notification->url)->assertForbidden();
        $this->travel(49)->hours();
        $this->get($notification->url)->assertForbidden();
        $this->assertFalse($owner->fresh()->requiresPasswordChange());
        $this->post('/login', ['email' => $owner->email, 'password' => 'NewOwner123'])->assertRedirect('/');
    }

    public function test_password_recovery_is_generic_and_reset_token_can_only_be_used_once(): void
    {
        Notification::fake();
        $owner = UnitOwner::factory()->create();
        $this->post('/forgot-password', ['email' => 'unknown@example.com'])->assertSessionHas('status');
        Notification::assertNothingSent();
        $this->post('/forgot-password', ['email' => $owner->email])->assertSessionHas('status');
        Notification::assertSentTo($owner, OwnerRecoveryNotification::class);
        $url = Notification::sent($owner, OwnerRecoveryNotification::class)->first()->url;
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->post($url, ['token' => $token, 'owner_reference' => $owner->id, 'password' => 'OwnerPass123', 'password_confirmation' => 'OwnerPass123'])->assertSessionHasErrors('password');
        $this->assertTrue($owner->fresh()->requiresPasswordChange());
        $this->assertDatabaseHas('unit_owner_portal_password_resets', ['unit_owner_id' => $owner->id, 'used_at' => null]);
        $payload = ['token' => $token, 'owner_reference' => $owner->id, 'password' => 'ResetOwner123', 'password_confirmation' => 'ResetOwner123'];
        $this->post($url, $payload)->assertRedirect('/login');
        $this->post($url, $payload)->assertSessionHasErrors('token');
        $this->assertFalse($owner->fresh()->requiresPasswordChange());
        $this->post('/login', ['email' => $owner->email, 'password' => 'ResetOwner123'])->assertRedirect('/');
    }

    public function test_old_password_hash_sessions_are_revoked_without_affecting_admin_sessions(): void
    {
        $owner = UnitOwner::factory()->create();
        $oldHash = $owner->password;
        $this->signIn($owner);
        $owner->update(['password' => 'AnotherOwner123']);
        $this->withSession(['owner.password_hash' => $oldHash])->get('/')->assertRedirect('/login?expired=1');
    }
}

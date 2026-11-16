<?php

namespace Tests\Feature;

use App\Models\PortalInvitation;
use App\Models\PortalPasswordChange;
use App\Models\PortalPasswordReset;
use App\Models\UnitOwner;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerPasswordChangeTest extends TestCase
{
    public function test_required_password_change_requires_authentication(): void
    {
        $this->get('/change-password')->assertRedirect('/login');
        $this->put('/change-password', [])->assertRedirect('/login');
    }

    public function test_owners_with_initial_passwords_cannot_access_portal_pages_or_submit_changes(): void
    {
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner, passwordChanged: false);

        $this->get('/change-password')->assertInertia(fn (Assert $page) => $page->component('auth', false)->where('mode', 'change-password'));
        foreach (['/', '/units', '/billings', '/payments', '/statements', '/profile', '/tickets', '/tickets/create', '/notifications', '/search', '/help', '/privacy'] as $path) {
            $this->get($path)->assertRedirect('/change-password');
        }
        $this->post('/privacy', ['accepted' => true])->assertRedirect('/change-password');
        $this->patch('/profile', ['contact_number' => '09179999999', 'address' => 'Changed'])->assertRedirect('/change-password');
        $this->put('/profile/password', ['current_password' => 'OwnerPass123', 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'])->assertRedirect('/change-password');
        $this->post('/profile/documents', [])->assertRedirect('/change-password');
        $this->post('/tickets', [])->assertRedirect('/change-password');
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-ticket.1.public'])->assertRedirect('/change-password');
        $this->assertSame('Test address', $owner->fresh()->address);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('unit_owner_portal_password_changes', 0);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('owner');
    }

    public function test_invalid_password_changes_leave_the_owner_restricted(): void
    {
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner, privacy: false, passwordChanged: false);
        $attempts = [
            ['wrong', 'NewOwner123', 'NewOwner123', 'current_password'],
            ['OwnerPass123', 'OwnerPass123', 'OwnerPass123', 'password'],
            ['OwnerPass123', 'short', 'short', 'password'],
            ['OwnerPass123', 'lowercase123', 'lowercase123', 'password'],
            ['OwnerPass123', 'NoNumbersHere', 'NoNumbersHere', 'password'],
            ['OwnerPass123', 'NewOwner123', 'Mismatch123', 'password'],
        ];

        foreach ($attempts as [$current, $password, $confirmation, $error]) {
            $this->putJson('/change-password', ['current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation])
                ->assertUnprocessable()->assertJsonValidationErrors($error);
            $this->get('/')->assertRedirect('/change-password');
        }
        $this->assertDatabaseCount('unit_owner_portal_password_changes', 0);
        $this->assertTrue(Hash::check('OwnerPass123', $owner->fresh()->password));
    }

    public function test_successful_change_persists_across_logins_and_still_requires_privacy_acceptance(): void
    {
        $owner = UnitOwner::factory()->create();
        $oldHash = $owner->password;
        $this->withSession(['url.intended' => url('/tickets')]);
        $this->post('/login', ['email' => $owner->email, 'password' => 'OwnerPass123'])->assertRedirect('/change-password');
        $this->assertSame(url('/tickets'), session('url.intended'));
        $this->put('/change-password', ['current_password' => 'OwnerPass123', 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'])->assertRedirect('/tickets');

        $owner->refresh();
        $this->assertTrue(Hash::check('NewOwner123', $owner->password));
        $this->assertFalse($owner->requiresPasswordChange());
        $this->assertDatabaseHas('unit_owner_portal_password_changes', ['unit_owner_id' => $owner->id, 'password_fingerprint' => hash('sha256', $owner->password)]);
        $this->assertSame($owner->password, session('owner.password_hash'));
        $this->assertAuthenticatedAs($owner, 'owner');
        $this->get('/tickets')->assertRedirect('/privacy');
        $this->post('/privacy', ['accepted' => true])->assertRedirect('/');
        $this->get('/tickets')->assertOk();
        $this->get('/change-password')->assertRedirect('/');

        $this->post('/logout');
        $this->post('/login', ['email' => $owner->email, 'password' => 'OwnerPass123'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $owner->email, 'password' => 'NewOwner123'])->assertRedirect('/');
        $this->get('/')->assertOk();
        $this->withSession(['owner.password_hash' => $oldHash])->get('/')->assertRedirect('/login?expired=1');
    }

    public function test_changing_password_consumes_outstanding_activation_and_recovery_tokens(): void
    {
        $owner = UnitOwner::factory()->create();
        foreach ([PortalInvitation::class, PortalPasswordReset::class] as $model) {
            $model::create(['unit_owner_id' => $owner->id, 'token' => hash('sha256', $model), 'expires_at' => now()->addHour()]);
        }
        $this->signIn($owner, passwordChanged: false);
        $this->put('/change-password', ['current_password' => 'OwnerPass123', 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'])->assertRedirect('/');

        $this->assertNotNull(PortalInvitation::firstOrFail()->used_at);
        $this->assertNotNull(PortalPasswordReset::firstOrFail()->used_at);
        $this->get('/')->assertOk();
    }

    public function test_password_change_status_is_separate_for_owners_sharing_an_email(): void
    {
        $first = UnitOwner::factory()->create(['email' => 'shared@example.com']);
        $second = UnitOwner::factory()->create(['email' => $first->email]);
        $this->signIn($first, passwordChanged: false);
        $this->put('/change-password', ['current_password' => 'OwnerPass123', 'password' => 'NewOwner123', 'password_confirmation' => 'NewOwner123'])->assertRedirect('/');
        $this->assertFalse($first->fresh()->requiresPasswordChange());
        $this->assertTrue($second->requiresPasswordChange());

        $this->post('/logout');
        $this->post('/login', ['email' => $second->email, 'owner_reference' => $second->id, 'password' => 'OwnerPass123'])->assertRedirect('/change-password');
        $this->assertAuthenticatedAs($second, 'owner');
    }

    public function test_a_password_replaced_outside_the_portal_must_be_changed_again(): void
    {
        $owner = UnitOwner::factory()->create();
        $owner->recordPasswordChange();
        $owner->update(['password' => 'Temporary123']);

        $this->post('/login', ['email' => $owner->email, 'password' => 'Temporary123'])->assertRedirect('/change-password');
        $this->assertTrue($owner->fresh()->requiresPasswordChange());
    }

    public function test_migration_preserves_known_password_changes_without_unlocking_unused_invitations(): void
    {
        $activated = UnitOwner::factory()->create();
        $recovered = UnitOwner::factory()->create();
        $pending = UnitOwner::factory()->create();
        foreach ([[$activated, PortalInvitation::class], [$activated, PortalPasswordReset::class], [$recovered, PortalPasswordReset::class], [$pending, PortalInvitation::class]] as [$owner, $model]) {
            $model::create(['unit_owner_id' => $owner->id, 'token' => hash('sha256', $model.$owner->id), 'expires_at' => now()->addHour(), 'used_at' => $owner->is($pending) ? null : now()->subMinute()]);
        }

        Schema::drop('unit_owner_portal_password_changes');
        $migration = require database_path('migrations/portal/2026_11_16_000000_create_unit_owner_portal_password_changes_table.php');
        $migration->up();

        $this->assertFalse($activated->requiresPasswordChange());
        $this->assertFalse($recovered->requiresPasswordChange());
        $this->assertTrue($pending->requiresPasswordChange());
        $this->assertSame(2, PortalPasswordChange::count());
    }
}

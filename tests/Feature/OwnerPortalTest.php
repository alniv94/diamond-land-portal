<?php

namespace Tests\Feature;

use App\Models\Unit;
use App\Models\UnitOwner;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerPortalTest extends TestCase
{
    public function test_every_account_page_requires_owner_authentication(): void
    {
        foreach (['/', '/units', '/billings', '/payments', '/statements', '/profile', '/tickets', '/notifications', '/search', '/help'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
    }

    public function test_profile_update_whitelists_fields_and_attributes_audit_to_the_owner(): void
    {
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner);
        $this->patch('/profile', ['contact_number' => '09179999999', 'address' => 'Updated address', 'email' => 'hijack@example.com', 'credit_balance' => 99999, 'status' => 'Inactive'])->assertRedirect();
        $this->assertDatabaseHas('unit_owners', ['id' => $owner->id, 'email' => $owner->email, 'contact_number' => '09179999999', 'address' => 'Updated address', 'status' => 'Active', 'credit_balance' => 50]);
        $this->assertDatabaseHas('audits', ['user_type' => UnitOwner::class, 'user_id' => $owner->id, 'auditable_type' => UnitOwner::class, 'event' => 'updated']);
        $this->patch('/profile', ['contact_number' => 'x', 'address' => ''])->assertSessionHasErrors(['contact_number', 'address']);
    }

    public function test_password_change_requires_current_password_and_keeps_current_session(): void
    {
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner);
        $this->putJson('/profile/password', ['current_password' => 'wrong', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->put('/profile/password', ['current_password' => 'OwnerPass123', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertRedirect();
        $this->assertTrue(Hash::check('NewPassword123', $owner->fresh()->password));
        $this->assertFalse($owner->fresh()->requiresPasswordChange());
        $this->get('/profile')->assertOk();
    }

    public function test_supporting_documents_are_private_and_other_owners_cannot_download(): void
    {
        Storage::fake('local');
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner);
        $file = UploadedFile::fake()->create('identification.pdf', 100, 'application/pdf');
        $this->post('/profile/documents', ['files' => [$file]])->assertRedirect();
        $upload = Upload::firstOrFail();
        Storage::disk('local')->assertExists($upload->url);
        $this->get('/uploads/'.$upload->id)->assertOk()->assertDownload('identification.pdf');
        $other = UnitOwner::factory()->create();
        $this->signIn($other);
        $this->get('/uploads/'.$upload->id)->assertForbidden();
    }

    public function test_upload_validation_rejects_executable_or_oversized_files(): void
    {
        Storage::fake('local');
        $owner = UnitOwner::factory()->create();
        $this->signIn($owner);
        $this->postJson('/profile/documents', ['files' => [UploadedFile::fake()->create('malware.exe', 10)]])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $this->postJson('/profile/documents', ['files' => [UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')]])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_notifications_are_scoped_and_only_own_rows_can_be_marked_read(): void
    {
        $owner = UnitOwner::factory()->create();
        $other = UnitOwner::factory()->create();
        $notice = $owner->notifications()->create(['id' => fake()->uuid(), 'type' => 'TicketUpdate', 'data' => ['header' => 'Your request', 'content' => 'Public update']]);
        $foreign = $other->notifications()->create(['id' => fake()->uuid(), 'type' => 'TicketUpdate', 'data' => ['header' => 'Private other owner']]);
        $this->signIn($owner);
        $this->get('/notifications')->assertInertia(fn (Assert $page) => $page->has('data.notifications.data', 1)->where('unread_count', 1));
        $this->patch('/notifications/'.$foreign->id)->assertNotFound();
        $this->patch('/notifications/'.$notice->id)->assertRedirect();
        $this->assertNotNull($notice->fresh()->read_at);
    }

    public function test_shared_schema_contract_reports_an_incompatible_column_without_writing_data(): void
    {
        $this->artisan('owner-portal:check-schema')->assertSuccessful();
        Schema::table('billings', fn ($table) => $table->dropColumn('balance_amount'));
        $this->artisan('owner-portal:check-schema')->expectsOutput('Missing: billings.balance_amount')->assertFailed();
    }

    public function test_shared_domain_models_refuse_writes(): void
    {
        $this->expectException(\LogicException::class);
        (new Unit)->forceFill(['name' => 'Unauthorized shared write'])->save();
    }
}

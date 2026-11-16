<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_owner_portal_password_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('unit_owner_id')->unique();
            $table->string('password_fingerprint', 64);
            $table->timestamp('changed_at');
            $table->timestamps();
        });

        // Preserve password changes already recorded by activation or recovery.
        foreach (['unit_owner_portal_invitations', 'unit_owner_portal_password_resets'] as $table) {
            DB::table($table.' as changes')
                ->join('unit_owners as owners', 'owners.id', '=', 'changes.unit_owner_id')
                ->whereNotNull('changes.used_at')
                ->whereNotNull('owners.password')
                ->select('changes.id', 'changes.unit_owner_id', 'changes.used_at', 'owners.password')
                ->chunkById(500, function (Collection $changes): void {
                    DB::table('unit_owner_portal_password_changes')->insertOrIgnore($changes->map(fn (object $change): array => [
                        'unit_owner_id' => $change->unit_owner_id,
                        'password_fingerprint' => hash('sha256', $change->password),
                        'changed_at' => $change->used_at,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->all());
                }, 'changes.id', 'id');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_owner_portal_password_changes');
    }
};

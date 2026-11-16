<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['unit_owner_portal_invitations', 'unit_owner_portal_password_resets'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('unit_owner_id')->unique();
                $table->string('token', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }
        Schema::create('unit_owner_portal_logins', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('unit_owner_id')->nullable()->index();
            $table->string('email', 100);
            $table->boolean('successful');
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_owner_portal_logins');
        Schema::dropIfExists('unit_owner_portal_password_resets');
        Schema::dropIfExists('unit_owner_portal_invitations');
    }
};

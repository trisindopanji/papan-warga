<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('staff_enabled')->default(true);
            $t->unsignedInteger('staff_access_version')->default(1);
        });
        Schema::create('staff_recoveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $t->string('code_hash', 64)->unique();
            $t->unsignedInteger('access_version');
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('staff_access_audit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action', 32);
            $t->string('previous_role', 32)->nullable();
            $t->string('new_role', 32);
            $t->boolean('enabled');
            $t->unsignedInteger('access_version');
            $t->string('reason', 255);
            $t->timestamp('created_at');
            $t->index(['community_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_access_audit');
        Schema::dropIfExists('staff_recoveries');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['staff_enabled', 'staff_access_version']));
    }
};

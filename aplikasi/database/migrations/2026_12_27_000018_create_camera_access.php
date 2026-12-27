<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_cameras', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->string('code', 40);
            $t->string('name', 100);
            $t->string('zone', 120);
            $t->boolean('enabled')->default(true);
            $t->unsignedInteger('access_version')->default(1);
            $t->timestamps();
            $t->unique(['community_id', 'code']);
        });
        Schema::create('camera_grants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('camera_id')->constrained('community_cameras')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $t->string('role', 32);
            $t->unsignedInteger('user_access_version');
            $t->unsignedInteger('camera_access_version');
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['camera_id', 'user_id', 'expires_at']);
        });
        Schema::create('camera_access_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('camera_id')->constrained('community_cameras')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action', 24);
            $t->string('reason', 255);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_access_events');
        Schema::dropIfExists('camera_grants');
        Schema::dropIfExists('community_cameras');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('resident_id')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->string('category', 24);
            $table->string('title', 140);
            $table->text('description');
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->unique(['resident_id', 'submission_key']);
            $table->index(['community_id', 'status', 'created_at']);
        });
        Schema::create('complaint_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 16);
            $table->uuid('submission_key');
            $table->string('action', 20);
            $table->string('status', 20);
            $table->text('message')->nullable();
            $table->timestamp('created_at');
            $table->unique(['complaint_id', 'actor_id', 'submission_key'], 'complaint_update_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_updates');
        Schema::dropIfExists('complaints');
    }
};

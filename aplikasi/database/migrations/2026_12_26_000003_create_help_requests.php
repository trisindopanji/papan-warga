<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('resident_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('active_resident_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->string('location', 200);
            $table->string('category', 32);
            $table->string('details', 500)->nullable();
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->unique(['resident_id', 'submission_key']);
            $table->index(['community_id', 'status', 'created_at']);
        });
        Schema::create('help_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 24);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_request_events');
        Schema::dropIfExists('help_requests');
    }
};

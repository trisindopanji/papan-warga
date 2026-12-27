<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resident_family_links', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('family_members')->restrictOnDelete();
            $table->string('identity_key', 40);
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['family_id', 'identity_key']);
        });
        Schema::create('resident_family_link_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->foreignId('old_family_id')->nullable()->constrained('families')->restrictOnDelete();
            $table->string('old_identity_key', 40)->nullable();
            $table->foreignId('new_family_id')->nullable()->constrained('families')->restrictOnDelete();
            $table->string('new_identity_key', 40)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resident_family_link_events');
        Schema::dropIfExists('resident_family_links');
    }
};

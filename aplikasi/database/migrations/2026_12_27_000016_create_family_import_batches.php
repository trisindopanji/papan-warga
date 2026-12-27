<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->uuid('batch_key')->unique();
            $t->string('file_sha256', 64);
            $t->unsignedInteger('families_created');
            $t->unsignedInteger('members_created');
            $t->unsignedInteger('families_skipped');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_import_batches');
    }
};

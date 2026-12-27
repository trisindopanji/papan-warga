<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('batch_key')->unique();
            $table->string('period', 7);
            $table->string('kind', 64);
            $table->unsignedBigInteger('amount');
            $table->unsignedInteger('intended_count');
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamps();
        });
        Schema::table('dues_bills', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->constrained('dues_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dues_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
        });
        Schema::dropIfExists('dues_batches');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->string('description', 255)->nullable();
            $table->uuid('submission_key')->nullable();
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('cash_entries')->restrictOnDelete();
            $table->string('correction_reason', 500)->nullable();
            $table->unique(['community_id', 'submission_key'], 'unique_manual_cash_entry');
        });
        Schema::table('dues_payments', function (Blueprint $table) {
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reverse_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('cash_entries')->whereNotNull('reverses_entry_id')->exists()) {
            throw new RuntimeException('Preserve reversal history before rollback.');
        }
        Schema::table('dues_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reverse_reason']);
        });
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->dropUnique(['reverses_entry_id']);
            $table->dropConstrainedForeignId('reverses_entry_id');
            $table->dropUnique('unique_manual_cash_entry');
            $table->dropColumn(['description', 'submission_key', 'correction_reason']);
        });
    }
};

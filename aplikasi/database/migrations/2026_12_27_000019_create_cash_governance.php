<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communities', function (Blueprint $t) {
            $t->timestamp('cash_approval_enabled_at')->nullable();
            $t->foreignId('cash_approval_enabled_by')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('cash_proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->uuid('submission_key');
            $t->string('direction', 16);
            $t->unsignedBigInteger('amount');
            $t->date('entry_date');
            $t->string('description', 255);
            $t->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $t->string('status', 16)->default('pending');
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_reason', 500)->nullable();
            $t->foreignId('cash_entry_id')->nullable()->unique()->constrained('cash_entries')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['community_id', 'submission_key']);
            $t->index(['community_id', 'status', 'entry_date']);
        });
        Schema::create('cash_periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->string('period', 7);
            $t->bigInteger('opening');
            $t->unsignedBigInteger('income');
            $t->unsignedBigInteger('expense');
            $t->bigInteger('closing');
            $t->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $t->string('reason', 500);
            $t->timestamp('closed_at');
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->unique(['community_id', 'period']);
        });
    }

    public function down(): void
    {
        if (DB::table('cash_proposals')->exists() || DB::table('cash_periods')->exists()) {
            throw new RuntimeException('Preserve approval and closure records before rollback.');
        }Schema::dropIfExists('cash_periods');
        Schema::dropIfExists('cash_proposals');
        Schema::table('communities', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cash_approval_enabled_by');
            $t->dropColumn('cash_approval_enabled_at');
        });
    }
};

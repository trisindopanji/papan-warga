<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('house_id')->constrained()->restrictOnDelete();
            $table->string('period', 7);
            $table->string('kind', 64);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['community_id', 'house_id', 'period', 'kind'], 'one_bill_per_kind_period');
        });
        Schema::create('dues_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('bill_id')->constrained('dues_bills')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->unsignedBigInteger('amount');
            $table->string('method', 16);
            $table->date('payment_date');
            $table->string('reference', 100)->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->string('verified_transfer_key', 64)->nullable();
            $table->timestamps();
            $table->unique(['bill_id', 'submitted_by', 'submission_key'], 'payment_submission_once');
            $table->unique(['community_id', 'verified_transfer_key'], 'transfer_verified_once');
        });
        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('dues_payments')->restrictOnDelete();
            $table->string('direction', 16);
            $table->string('source', 24);
            $table->unsignedBigInteger('amount');
            $table->date('entry_date');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['community_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_entries');
        Schema::dropIfExists('dues_payments');
        Schema::dropIfExists('dues_bills');
    }
};

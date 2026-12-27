<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('community_id');
            $t->string('role', 32);
            $t->unsignedInteger('access_version')->default(0);
            $t->string('session_hash', 64);
            $t->string('endpoint_hash', 64)->unique();
            $t->text('encrypted_subscription');
            $t->timestamps();
        });
        Schema::create('push_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained('push_subscriptions')->cascadeOnDelete();
            $t->unsignedBigInteger('event_id');
            $t->string('kind', 20);
            $t->string('status', 20)->default('pending');
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique(['subscription_id', 'event_id']);
            $t->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_deliveries');
        Schema::dropIfExists('push_subscriptions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('house_id')->constrained()->restrictOnDelete();
            $table->string('code', 64);
            $table->string('head_name', 120);
            $table->string('status', 16)->default('aktif');
            $table->timestamps();
            $table->unique(['community_id', 'code']);
            $table->index(['community_id', 'house_id']);
        });
        Schema::create('family_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('relationship', 24);
            $table->string('status', 16)->default('aktif');
            $table->timestamps();
            $table->index(['family_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_members');
        Schema::dropIfExists('families');
    }
};

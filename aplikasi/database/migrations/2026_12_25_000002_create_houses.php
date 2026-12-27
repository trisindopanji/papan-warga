<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('houses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->string('code', 64);
            $table->string('address', 255)->nullable();
            $table->string('status', 16)->default('aktif');
            $table->timestamps();
            $table->unique(['community_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('houses');
    }
};

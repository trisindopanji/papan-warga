<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communities', function (Blueprint $table) {
            $table->string('rt_number', 3)->nullable();
            $table->string('rw_number', 3)->nullable();
            $table->string('village', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('office_contact', 32)->nullable();
            $table->boolean('contact_visible')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('communities', function (Blueprint $table) {
            $table->dropColumn(['rt_number', 'rw_number', 'village', 'district', 'city', 'province', 'office_contact', 'contact_visible']);
        });
    }
};

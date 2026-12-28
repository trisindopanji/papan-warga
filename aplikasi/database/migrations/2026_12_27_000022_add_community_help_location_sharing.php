<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_requests', function (Blueprint $table) {
            $table->boolean('share_with_community')->default(false);
            $table->string('incident_house_code', 64)->nullable();
            $table->boolean('incident_house_verified')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('help_requests', function (Blueprint $table) {
            $table->dropColumn(['share_with_community', 'incident_house_code', 'incident_house_verified']);
        });
    }
};

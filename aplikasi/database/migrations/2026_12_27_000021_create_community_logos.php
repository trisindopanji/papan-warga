<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_logos', function (Blueprint $t) {
            $t->foreignId('community_id')->primary()->constrained()->restrictOnDelete();
            $t->string('mime', 40);
            $t->unsignedInteger('bytes');
            $t->string('sha256', 64);
            $t->longText('content_base64');
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('community_logos')->exists()) {
            throw new RuntimeException('Preserve RT logos before rollback.');
        }Schema::dropIfExists('community_logos');
    }
};

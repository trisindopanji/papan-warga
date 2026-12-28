<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('info_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->restrictOnDelete();
            $t->string('kind', 20);
            $t->unsignedBigInteger('item_id');
            $t->string('active_key', 100)->nullable()->unique();
            $t->string('label', 100);
            $t->string('mime', 40);
            $t->unsignedInteger('bytes');
            $t->string('sha256', 64);
            $t->longText('content_base64');
            $t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->index(['community_id', 'kind', 'item_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('info_attachments')->exists()) {
            throw new RuntimeException('Preserve attachments before rollback.');
        }Schema::dropIfExists('info_attachments');
    }
};

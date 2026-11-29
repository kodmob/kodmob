<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Dosya ekleri (Core\Storage\Attachments): bir kayda (görev, sipariş, içerik…) bağlı belge, çizim, ölçüm dosyası.
 * Dosya web kökünün dışında (`storage/app/attachments/YYYY/AA/<rastgele>.<uzantı>`), indirme yetkiyle. `sha256`:
 * bütünlük ve aynı dosyanın ikinci kez eklenmesini görmek için.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('name', 190);
            $table->string('path', 255);
            $table->string('mime', 120)->default('application/octet-stream');
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};

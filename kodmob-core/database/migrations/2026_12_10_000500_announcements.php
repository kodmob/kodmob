<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Duyurular (6.0, K39; Modules\Announcements): yönetimde yazılır, app'te giriş yapmış herkese açılır pencereyle çıkar.
 * Yayın zamanı (`starts_at`) geleceğe zamanlanabilir; bitiş günü (`ends_at`, dahil) geçen app'ten kalkar (yönetimde
 * kalır). Anlık bildirim gidince `announced_at` dolar. Okundu kişi başına `announcement_reads`; kişi silinince
 * okundu kayıtları gider, yazarın silinmesi duyuruyu bırakır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('body');
            $table->string('link', 500)->nullable();
            $table->boolean('pinned')->default(false);
            $table->dateTime('starts_at');
            $table->date('ends_at')->nullable();
            $table->dateTime('announced_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->index('starts_at');
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->primary(['announcement_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};

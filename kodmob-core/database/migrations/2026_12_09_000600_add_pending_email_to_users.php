<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * E-posta değişikliği (6.0 aşama 3f3, K54): yeni adres doğrulanana dek burada bekler; asıl adres (giriş, şifre
 * sıfırlama) o zamana dek değişmez. Kod `user_tokens`'ta (amaç `email`), bu adrese bağlı özetlenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'pending_email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pending_email', 190)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'pending_email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('pending_email');
            });
        }
    }
};

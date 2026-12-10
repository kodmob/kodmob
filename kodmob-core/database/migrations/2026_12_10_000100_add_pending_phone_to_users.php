<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Telefon değişikliği (6.0 aşama 3f4, K57): SMS ile doğrulanacak yeni numara burada bekler; kod girilince asıl numara
 * olur ve doğrulanmış sayılır. Kod `user_tokens`'ta (amaç `phone`), bu numaraya bağlı özetlenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'pending_phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pending_phone', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'pending_phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('pending_phone');
            });
        }
    }
};

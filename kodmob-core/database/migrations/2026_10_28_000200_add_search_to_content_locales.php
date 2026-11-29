<?php

use App\Core\Content\ContentIndex;
use App\Core\Database\Sql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sunucu araması (V9; Core\Content\ContentIndex::words, Core\Database\Sql::search): dil indeksinin her satırına
 * kaydın o dildeki aranacak metni, sadeleştirilmiş (küçük harf, aksansız: "Çiğ süt" → "cig sut"). MySQL / MariaDB
 * FULLTEXT, PostgreSQL GIN ('simple') indeksi; SQLite'ta indeks yok (LIKE). Mevcut kayıtlar burada doldurulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_locales', function (Blueprint $table) {
            $table->text('search')->nullable();
        });
        Schema::table('content_locales', function (Blueprint $table) {
            Sql::fullText($table, 'search');
        });
        ContentIndex::rebuild();
    }

    public function down(): void
    {
        Schema::table('content_locales', function (Blueprint $table) {
            if (in_array(Sql::driver(), ['mysql', 'mariadb', 'pgsql'], true)) {
                $table->dropFullText(['search']);
            }
            $table->dropColumn('search');
        });
    }
};

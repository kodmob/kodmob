<?php

use App\Core\Content\ContentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Filtre indeksi (Core\Content\ContentIndex): türün `filter: true` alanlarının değerleri, kayıt × alan (çoklu seçimde
 * değer başına) bir satır. Sayılar `num`'da (para kuruş, evet / hayır 1 / 0), metin, seçim ve tarih `str`'de. Kaynak
 * `contents.data`'dır; satırlar kayıt anında ondan türetilir (fiyat aralığı, il, sıralama JSON çözülmeden). Çöpteki
 * kaydın satırı yoktur. WordPress'in `postmeta`'sından farkı: yalnızca işaretli alanlar, tipli sütun, indeksli.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('field', 40);
            $table->bigInteger('num')->nullable();
            $table->string('str', 190)->nullable();
            $table->index(['field', 'num', 'content_id']);
            $table->index(['field', 'str', 'content_id']);
            $table->index('content_id');
        });
        ContentIndex::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_values');
    }
};

<?php

use App\Core\Content\ContentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Kayıtların kategori bağları (Core\Content\ContentIndex): `terms` alanının (ör. ilanın kategorileri) her değeri bir
 * satır. Kategori de bir içerik türünün kaydıdır (`term_id` → contents). Kaynak `contents.data`'dır; satırlar kayıt
 * anında ondan türetilir (kategoriye göre liste ve sayım JSON çözülmeden). Çöpteki kaydın satırı yoktur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_terms', function (Blueprint $table) {
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('field', 40);
            $table->foreignId('term_id')->constrained('contents')->cascadeOnDelete();
            $table->primary(['content_id', 'field', 'term_id']);
            $table->index(['term_id', 'field', 'content_id']);
        });
        ContentIndex::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_terms');
    }
};

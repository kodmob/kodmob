<?php

use App\Core\Content\ContentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * İçerik türlerinin dil indeksi (Core\Content\ContentIndex): `contents` kaydı × dil başına bir satır. Kaynak
 * `contents.data` JSON'udur; bu tablo kayıt anında ondan türetilir (adresle bulma, sayfalı liste, adres
 * benzersizliği JSON çözülmeden). Çöpteki kaydın satırı yoktur. Mevcut kayıtlar burada indekslenir (kurulum
 * adresi / migrate; ziyaretçinin ilk isteği beklemesin: 20 bin kayıt ~5 sn); kaçan tür ilk okumada kurulur
 * (ContentIndex::ensure); elle: php artisan kodmob:reindex. `contents.data`'yı doğrudan değiştiren sonraki
 * migration da ContentIndex::rebuild() çağırır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_locales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_id');
            $table->string('type', 40);
            $table->string('locale', 12);
            $table->string('slug', 190)->nullable();
            $table->string('title', 190)->default('');
            $table->boolean('visible')->default(false);
            $table->integer('position')->default(0);
            $table->dateTime('created_at');
            $table->index(['type', 'locale', 'slug']);
            $table->index(['type', 'locale', 'visible', 'position']);
            $table->index('content_id');
        });
        ContentIndex::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_locales');
    }
};

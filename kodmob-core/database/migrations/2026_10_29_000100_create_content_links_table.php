<?php

use App\Core\Content\ContentLinks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Kayıtların ilişkileri (Core\Content\ContentLinks): `post` alanı başka kayda (`kind: content`), `image` / `gallery`
 * alanı ve metindeki görseller kitaplığa (`kind: media`) bağlanır. Kaynak `contents.data`'dır; satırlar kayıt anında
 * ondan türetilir. Ters yön JSON çözmeden: "bu ilanın teklifleri", "bu görsel nerede kullanılıyor". Çöpteki kaydın
 * bağları kalır (geri alınınca görseli yerinde olsun); kalıcı silinince yabancı anahtarla gider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_links', function (Blueprint $table) {
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('field', 40);
            $table->string('kind', 10);
            $table->unsignedBigInteger('target_id');
            $table->primary(['content_id', 'field', 'kind', 'target_id']);
            $table->index(['kind', 'target_id']);
        });
        ContentLinks::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_links');
    }
};

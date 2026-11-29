<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Kayıtların görüntülenme sayıları, gün başına toplam (Core\Content\ContentStats). Ziyarette ana satıra yazılmaz:
 * render.php görüntülemeyi dosyaya ekler (önbellekten sunulan sayfada da), zamanlanmış görev toplayıp buraya yazar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_stats', function (Blueprint $table) {
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->primary(['content_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_stats');
    }
};

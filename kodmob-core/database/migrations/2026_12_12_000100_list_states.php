<?php

use App\Core\Content\ContentIndex;
use App\Modules\Blog\BlogPosts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sayfalı panel listeleri (6.2): çeviri süzgeci SQL'de, JSON ve gövde okunmadan.
 *
 * - `content_locales.state`: kaydın o dildeki durumu (`publish`, `draft`, `stale`: kaynak değişmiş, `missing`: dil
 *   eklenmemiş; Core\Content\ContentList). Dil indeksi baştan kurulur.
 * - `posts.text_hash`: yazının metin özeti (BlogPosts::textHash); çevirinin `source_hash`'i kaynağınkiyle
 *   karşılaştırılır ("Güncellenmeli"), kaynağın gövdesi okunmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('content_locales', 'state')) {
            Schema::table('content_locales', function (Blueprint $table) {
                $table->string('state', 8)->default('missing');
            });
        }
        if (! Schema::hasColumn('posts', 'text_hash')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->string('text_hash', 16)->nullable();
            });
        }
        ContentIndex::rebuild();
        DB::table('posts')->orderBy('id')->select(['id', 'title', 'excerpt', 'html'])->chunk(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('posts')->where('id', $row->id)->update(['text_hash' => BlogPosts::textHash((array) $row)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('content_locales', fn (Blueprint $table) => $table->dropColumn('state'));
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('text_hash'));
    }
};

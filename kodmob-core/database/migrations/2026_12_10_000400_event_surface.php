<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * İşlemin nerede yapıldığı (6.0 aşama 4f1, K19, K89): `manage` ya da `app` (Core\Http\UiSurface). Eski kayıtlar ve
 * başlıksız istekler boş kalır: yönetimin İşlemlerim'inde görünür.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'surface')) {
            Schema::table('events', function (Blueprint $table) {
                $table->string('surface', 10)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('events', 'surface')) {
            Schema::table('events', function (Blueprint $table) {
                $table->dropColumn('surface');
            });
        }
    }
};

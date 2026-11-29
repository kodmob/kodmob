<?php

use App\Core\Content\ContentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Üyenin içerik girmesi (V2; Core\Content\ContentType::memberEntry, Modules\Members\MemberContent):
 *
 * - `owner_type` + `owner_id`: kaydın sahibi (`member`; panelin kaydında boş). "Kayıtlarım" bu indeksten.
 * - `published_at`: ilk yayına girdiği an (sitedeki sıra ve "yeni" etiketi; yenilenen üye kaydında yenilenir).
 * - `expires_at`: süresi (üye türünün `days`'i); dolunca kayıt `expired` olur (ContentLifecycle, zamanlanmış görev).
 * - `review_note`: panelin reddetme gerekçesi (üyeye gösterilir).
 *
 * Görsel kitaplığında `member_id`: üyenin yüklediği görsel (kota, yalnızca kendi görselini kullanır).
 * Mevcut yayındaki kayıtların yayın anı oluşturulma anıdır (sitedeki sıra değişmez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $table) {
            $table->string('owner_type', 10)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->index(['owner_type', 'owner_id', 'type']);
            $table->index(['status', 'expires_at']);
        });
        DB::table('contents')->where('status', 'publish')->update(['published_at' => DB::raw('created_at')]);

        Schema::table('media', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id')->nullable();
            $table->index('member_id');
        });
        ContentIndex::forget();
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex(['member_id']);
            $table->dropColumn('member_id');
        });
        Schema::table('contents', function (Blueprint $table) {
            $table->dropIndex(['owner_type', 'owner_id', 'type']);
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['owner_type', 'owner_id', 'published_at', 'expires_at', 'review_note']);
        });
    }
};

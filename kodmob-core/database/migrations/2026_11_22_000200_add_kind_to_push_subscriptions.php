<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Anlık bildirimin kanalı (Core\Push; docs/uye-paneli-raporu.md): `webpush` tarayıcı (RFC 8291, VAPID) ya da `fcm`
 * telefon uygulaması (Firebase Cloud Messaging HTTP v1; `endpoint` cihazın jetonudur, `p256dh` / `auth` boş).
 * Var olan satırlar tarayıcı aboneliğidir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->string('kind', 10)->default('webpush');
        });
    }

    public function down(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

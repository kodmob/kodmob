<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tek kimlik (6.0 aşama 3a, K8): üye ile panel kullanıcısı aynı tabloda (`users`).
 *
 * - E-posta ve şifre boş olabilir: telefonla ya da dış hesapla (Google, Apple) gelen kişi. E-posta yine tekil.
 * - Doğrulama ve onay zamanları, dil (`locale`: e-postaların ve app'in dili, kişinin seçimi yoksa), fotoğraf (medya
 *   kimliği), profil ve gizlilik (JSON; Hesabım).
 * - Telefon iletişim içindir, tablo düzeyinde tekil değildir (aynı ofis numarası iki panel kullanıcısında olabilir);
 *   girişte yalnızca doğrulanmış telefon sayılır, doğrulanmış telefon tek kişinindir (uygulamada denetlenir).
 * - Dış hesaplar `user_identities`'de: yöntem (google, apple…) + dış kimlik tekil; giriş yöntemi paketleri yazar
 *   (Core\Hooks\ProvidesLoginMethods, aşama 3d).
 * - Var olan kullanıcıların e-postasını yönetim girdi: doğrulanmış sayılır (girişten sonraki zincir onları durdurmaz).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->string('password')->nullable()->change();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('phone_verified_at')->nullable();
            $table->dateTime('consent_at')->nullable();
            $table->string('locale', 10)->default('');
            $table->unsignedBigInteger('avatar_id')->nullable();
            $table->text('profile')->nullable();
            $table->text('privacy')->nullable();
        });
        DB::table('users')->whereNotNull('created_at')->update(['email_verified_at' => DB::raw('created_at')]);
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        Schema::create('user_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 30);
            $table->string('subject', 190);
            $table->string('email', 190)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('last_used_at')->nullable();
            $table->unique(['method', 'subject']);
            $table->index('user_id');
        });
    }

    /** Geri dönüş: e-postası ya da şifresi boş kişi varsa (üye) sütunlar zorunluya dönemez; önce o kişiler silinir. */
    public function down(): void
    {
        Schema::dropIfExists('user_identities');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'phone_verified_at', 'consent_at', 'locale', 'avatar_id', 'profile', 'privacy']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 190)->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};

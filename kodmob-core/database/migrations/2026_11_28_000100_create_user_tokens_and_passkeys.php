<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Panelde giriş kurtarma ve şifresiz giriş (docs/done-giris-kurtarma-raporu.md):
 *
 *   user_tokens    kısa ömürlü tek kullanımlık değerler: şifre sıfırlama bağlantısı (`reset`), SMS kodu (`sms`),
 *                  passkey sorgusu (`passkey`; girişte kullanıcı yok). Yalnızca özet (sha256) saklanır; `attempts`
 *                  yanlış denemeleri sayar (sınırda satır silinir).
 *   user_passkeys  kişinin geçiş anahtarları (WebAuthn): kimliği (base64url), genel anahtarı (PEM), algoritması
 *                  (-7 ES256, -257 RS256), imza sayacı.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('purpose', 16);
            $table->string('token_hash', 64)->unique();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('created_at')->nullable();
            // dateTime (timestamp değil): eski MySQL / MariaDB'de varsayılansız NOT NULL timestamp tabloyu kurdurmaz
            // (MigrationPortabilityTest). Çatının öteki süre sütunları da dateTime.
            $table->dateTime('expires_at')->index();
        });

        Schema::create('user_passkeys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('credential_id', 255)->unique();
            $table->text('public_key');
            $table->integer('alg');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('name', 80);
            $table->string('transports', 120)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_passkeys');
        Schema::dropIfExists('user_tokens');
    }
};

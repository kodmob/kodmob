<?php

use App\Modules\Users\MemberMove;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Site üyeliği paketinin üyeleri tek kimliğe (6.0 aşama 3b, K8): `member_moves` eşlemesi (üye → kişi) ve taşıma
 * (Modules\Users\MemberMove; paket kurulu değilse yapacak bir şey yok). Eski üye tabloları 6.0 boyunca salt okunur
 * kalır (K43); eşleme de onlarla birlikte 6.1'de kalkar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_moves', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id')->primary();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('how', 12);
            $table->dateTime('created_at');
        });
        MemberMove::run();
    }

    /** Geri dönüş yalnızca eşlemeyi kaldırır: taşınan kişiler ve kayıtları kalır (üye tabloları zaten yerinde, K43). */
    public function down(): void
    {
        Schema::dropIfExists('member_moves');
    }
};

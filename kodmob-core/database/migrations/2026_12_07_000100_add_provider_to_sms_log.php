<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS gönderim kaydında sağlayıcı: yedeğe geçiş (SmsSettings `fallback`) "Son gönderimler"de görünsün. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_log', function (Blueprint $table) {
            $table->string('provider', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sms_log', function (Blueprint $table) {
            $table->dropColumn('provider');
        });
    }
};

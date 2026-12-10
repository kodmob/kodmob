<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Zorunlu iki adımlı doğrulama tek kimlikte (6.0 aşama 3d, §10.4): `all` 6.0 öncesinde panelin herkesiydi; artık üyeler
 * de aynı kimlikte, `all` onları da kapsar. Bugünkü kapsam değişmesin diye kayıtlı `all` yeni `manage`'e (yönetime
 * girenler) taşınır.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('setting_key', 'security.require_2fa')->where('value', 'all')->update(['value' => 'manage']);
    }

    public function down(): void
    {
        DB::table('settings')->where('setting_key', 'security.require_2fa')->where('value', 'manage')->update(['value' => 'all']);
    }
};

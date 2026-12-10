<?php

use App\Core\Support\Clock;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Kayıt ayarı (6.0 aşama 3d, K9): `account.registration` varsayılanı kapalı. Site üyeliği paketinde kayıt hep açıktı;
 * üyesi olan sitede yükseltmeden sonra da açık kalsın.
 */
return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('settings')->where('setting_key', 'account.registration')->exists();
        if (! $exists && Schema::hasTable('members') && DB::table('members')->exists()) {
            DB::table('settings')->insert(['setting_key' => 'account.registration', 'scope' => 'global', 'value' => 'open', 'updated_at' => Clock::now()]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('setting_key', 'account.registration')->delete();
    }
};

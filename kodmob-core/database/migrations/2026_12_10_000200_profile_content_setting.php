<?php

use App\Core\Support\Clock;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Herkese açık profil çekirdekte (6.0 aşama 3g5a, K65): Site üyeliği paketinin "Profilde üyenin kayıtları" seçimi
 * (`members.profile_content`) çekirdeğin `account.profile_content` ayarına geçer.
 */
return new class extends Migration
{
    public function up(): void
    {
        $old = DB::table('settings')->where('setting_key', 'members.profile_content')->where('scope', 'global')->value('value');
        $exists = DB::table('settings')->where('setting_key', 'account.profile_content')->where('scope', 'global')->exists();
        if ($old !== null && ! $exists) {
            DB::table('settings')->insert(['setting_key' => 'account.profile_content', 'scope' => 'global', 'value' => (string) $old, 'updated_at' => Clock::now()]);
        }
    }

    public function down(): void
    {
        // Eski ayar yerinde kalır; yeni ayar varsayılanına döner.
        DB::table('settings')->where('setting_key', 'account.profile_content')->delete();
    }
};

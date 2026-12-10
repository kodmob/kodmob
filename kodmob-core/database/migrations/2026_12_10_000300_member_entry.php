<?php

use App\Core\Support\Clock;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Üyenin içerik girmesi çekirdekte (6.0 aşama 4a2, K69): Site üyeliği paketinin "Üye kayıtları onaydan geçsin"
 * (`members.review`) ve "Üye başına görsel" (`members.media_limit`) seçimleri Üyelik'in ayarlarına geçer; yetkileri
 * projede kaydedilmiş Üye rolü "Kendi kayıtlarını girme" yetkisini alır (kodun hazır rolü tanımdan alır).
 */
return new class extends Migration
{
    private const SETTINGS = ['members.review' => 'account.content_review', 'members.media_limit' => 'account.media_limit'];

    public function up(): void
    {
        foreach (self::SETTINGS as $from => $to) {
            $old = DB::table('settings')->where('setting_key', $from)->where('scope', 'global')->value('value');
            if ($old !== null && ! DB::table('settings')->where('setting_key', $to)->where('scope', 'global')->exists()) {
                DB::table('settings')->insert(['setting_key' => $to, 'scope' => 'global', 'value' => (string) $old, 'updated_at' => Clock::now()]);
            }
        }
        $caps = DB::table('roles')->where('slug', 'member')->value('caps');
        $list = is_string($caps) ? json_decode($caps, true) : null;
        if (is_array($list) && ! in_array('km_submit_content', $list, true)) {
            $list[] = 'km_submit_content';
            DB::table('roles')->where('slug', 'member')->update(['caps' => json_encode(array_values($list)), 'updated_at' => Clock::now()]);
        }
    }

    public function down(): void
    {
        // Eski ayarlar yerinde kalır; yeniler varsayılanına döner. Rolün yetkisi kalır (yetkisiz uç zaten yok).
        DB::table('settings')->whereIn('setting_key', array_values(self::SETTINGS))->delete();
    }
};

<?php

use App\Core\Database\Sql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Site üyeliği paketinin eski tabloları ve taşıma eşlemesi (6.1): üyeler 6.0'da kişilere taşındı (K8), tablolar 6.0
 * boyunca salt okunur kaldı (K43). Geri dönüşü yok: tablolar yeniden kurulmaz.
 *
 * Üyeleri hiç taşınmamış site (5.x'ten doğrudan 6.1'e) durur: paketlerin eski üye kimliğini kişi kimliğine çeviren
 * migration'ları eşlemesiz kalır, eski kimlik başka bir kişinin kimliğiyle çakışabilir. Önce 6.0.x.
 *
 * Paketlerin 2.x tabloları (Mesajlar, Sosyal) bu tablolara yabancı anahtarla bağlı ve onları silen paket
 * migration'ları sırada sonra: bağlar önce kalkar (yoksa MySQL / PostgreSQL silmeyi durdurur). Paket adı bilinmez;
 * bu tablolara giden her bağ kalkar, bağlı tablo kendi paketinin migration'ına kalır.
 */
return new class extends Migration
{
    private const TABLES = [
        'member_org_invites', 'member_org_members', 'member_orgs', 'member_reports', 'member_blocks',
        'member_notifications', 'member_usernames', 'member_tokens', 'member_sessions', 'members', 'member_moves',
    ];

    public function up(): void
    {
        if (Schema::hasTable('members') && ! Schema::hasTable('member_moves') && DB::table('members')->exists()) {
            throw new RuntimeException('Site üyeliğinin üyeleri kişilere taşınmamış: önce Kodmob 6.0.x\'e yükseltin (taşıma orada), sonra 6.1\'e.');
        }
        $this->dropReferences();
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function dropReferences(): void
    {
        foreach (Sql::foreignKeysTo(self::TABLES) as $key) {
            // SQLite bağı adıyla kaldıramaz, sütunlarıyla kaldırır (tabloyu yeniden kurar).
            Schema::table($key['table'], static fn (Blueprint $t) => $t->dropForeign(Sql::driver() === 'sqlite' ? $key['columns'] : $key['name']));
        }
    }
};

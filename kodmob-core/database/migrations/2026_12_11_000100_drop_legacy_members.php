<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Site üyeliği paketinin eski tabloları ve taşıma eşlemesi (6.1): üyeler 6.0'da kişilere taşındı (K8), tablolar 6.0
 * boyunca salt okunur kaldı (K43). Geri dönüşü yok: tablolar yeniden kurulmaz.
 *
 * Üyeleri hiç taşınmamış site (5.x'ten doğrudan 6.1'e) durur: paketlerin eski üye kimliğini kişi kimliğine çeviren
 * migration'ları eşlemesiz kalır, eski kimlik başka bir kişinin kimliğiyle çakışabilir. Önce 6.0.x.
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
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void {}
};

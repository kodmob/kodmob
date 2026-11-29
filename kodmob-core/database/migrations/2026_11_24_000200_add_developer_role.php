<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Geliştirici rolü (docs/gelistirici-rolu-raporu.md): var olan kurulumda en eski etkin Yönetici, kurulumu yapan kişi
 * sayılır ve Geliştirici olur (çekirdek ayarları onda kalır). Diğer Yöneticiler müşterinin yöneticisidir: çekirdek
 * yetkileri (Sistem Ayarları, Araç Pazarı, Sistem Sağlığı…) artık onlarda yok. Rol sütunu metin: şema değişmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->where('role', 'developer')->exists()) {
            return;
        }
        $id = DB::table('users')->where('role', 'admin')->where('status', 'active')->orderBy('id')->value('id');
        if ($id) {
            DB::table('users')->where('id', $id)->update(['role' => 'developer']);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'developer')->update(['role' => 'admin']);
    }
};

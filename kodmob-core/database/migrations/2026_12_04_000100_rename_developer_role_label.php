<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * En üst rolün görünen adı "Geliştirici" → "Sistem Yöneticisi" (anahtar `developer` aynı). Rol panelde düzenlendiyse
 * (menü, açıklama) adı `roles` tablosunda da durur ve koddakini ezer: eski ad olduğu gibi duruyorsa yenisine çevrilir.
 * Panelde elle başka ad verilmişse dokunulmaz.
 */
return new class extends Migration
{
    private const OLD = 'Geliştirici';

    private const NEW = 'Sistem Yöneticisi';

    public function up(): void
    {
        DB::table('roles')->where('slug', 'developer')->where('label', self::OLD)->update(['label' => self::NEW]);
        // Yönetici'nin varsayılan açıklaması eski adı anıyordu; aynen duruyorsa yeni adla.
        DB::table('roles')->where('slug', 'admin')
            ->where('description', "İşletmenin yöneticisi: işin bütün ekranları, kullanıcılar ve Proje Ayarları. Çekirdek ayarları Geliştirici'de. Değiştirilemez.")
            ->update(['description' => "İşletmenin yöneticisi: işin bütün ekranları, kullanıcılar ve Proje Ayarları. Çekirdek ayarları Sistem Yöneticisi'nde. Değiştirilemez."]);
    }

    public function down(): void
    {
        DB::table('roles')->where('slug', 'developer')->where('label', self::NEW)->update(['label' => self::OLD]);
    }
};

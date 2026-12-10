<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Site üyeliği paketinin (5.x) tabloları: paket 6.0'da kalktı (K65), tabloları güncellenen sitelerde 6.0 boyunca salt
 * okunur durur (K43; çekirdeğin ve paketlerin kopyalama migration'ları onlardan okur). Testler o şemayı paketin son
 * migration'larının kopyasından kurar (tests/fixtures/members-5x; 6.1'de tablolarla birlikte kalkar).
 */
final class LegacyMembers
{
    /** Tablolar yoksa kurar (paketin eski bir kopyası kuruluysa dokunmaz). */
    public static function create(): void
    {
        if (Schema::hasTable('members')) {
            return;
        }
        $files = glob(dirname(__DIR__).'/fixtures/members-5x/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            (require $file)->up();
        }
    }
}

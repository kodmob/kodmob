<?php

namespace App\Core;

/**
 * Modülün türü (tanımın `kind`'ı; docs/arac-paketi.md). Çekirdek yalnızca çatının modülü olabilir.
 */
enum ModuleKind: string
{
    /** Çekirdek: her projede açık, kapatılamaz (Sistem, Site, Kullanıcılar…). */
    case Core = 'core';

    /** Temel yapı: projede açık tutulur, profilden kapanır (Blog, Talepler…; panelde Temel grubunda). */
    case Base = 'base';

    /** Araç: Araç Pazarı'nda proje başına açılıp kapanır. */
    case Tool = 'tool';

    /** Projeye göre açılıp kapanır mı (çekirdek değil). */
    public function optional(): bool
    {
        return $this !== self::Core;
    }
}

<?php

namespace App\Core\Hooks;

/**
 * Jarvis'in site özetine (site_overview aracı) modülün bölümü: anahtar → veri. Yapay zekâ sağlayıcısına gider:
 * kişisel veri (ad, e-posta, telefon, mesaj) konmaz. Zamanlanmış işte kullanıcı yoktur, `$can` hep false döner.
 */
interface ProvidesAiOverview
{
    /**
     * @param  \Closure(string):bool  $can
     * @return array<string,mixed>
     */
    public function aiOverview(\Closure $can): array;
}

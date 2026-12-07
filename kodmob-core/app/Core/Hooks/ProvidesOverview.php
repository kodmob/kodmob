<?php

namespace App\Core\Hooks;

/**
 * Genel bakış ucuna (GET /admin/overview; Jarvis'in site özeti de okur) modülün bölümü: anahtar → veri. `$can`:
 * kişinin yetkisi (`$can('km_view_x')`); kişisel veri yalnızca yetkisi olana.
 */
interface ProvidesOverview
{
    /**
     * @param  \Closure(string):bool  $can
     * @return array<string,mixed>
     */
    public function overview(\Closure $can): array;
}

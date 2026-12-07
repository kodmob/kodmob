<?php

namespace App\Core\Hooks;

/**
 * Modülün yetkileri (rol düzenleyici, `cap:` ara katmanı, panel sayfasının `can`'ı). Anahtar `km_` ile başlar.
 * Yönetici hepsine sahiptir; diğer rollere Roller ve İzinler'den verilir. Modül kapalıysa yetkileri de yoktur. `roles`:
 * hazır rollerdeki yeri; `main`: yalnızca ana sitede (alt sitede yetki yok).
 */
interface ProvidesCapabilities
{
    /**
     * @return array<string,array{label:string,group?:string,roles?:list<string>,main?:bool}> ör. ['km_view_reports' => ['label' => 'Raporları görme', 'group' => 'Site']]
     */
    public function capabilities(): array;
}

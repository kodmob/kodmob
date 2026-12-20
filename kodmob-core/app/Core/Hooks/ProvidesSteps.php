<?php

namespace App\Core\Hooks;

/**
 * Genel bakış'taki "Sıradaki adımlar"a katkı (Core\Setup\Onboarding): siteyi yayına hazırlarken yapılacak iş.
 * `done` gerçek veriden hesaplanır (ayar dolu, sayfa yayında…); `route` / `params` / `tab` panelde açılacak ekran
 * (kodmob-frontend/src/panel/routes.js), `anchor` o ekranda gösterilecek ayar (`#ayar=`; sekmesi açılır, alan
 * vurgulanır); yönetimin dışındaki ekran (ör. paketin app sayfası: `AppUrl::to(…)`) `route` yerine `url` (1.5); `can`
 * adımı görecek yetki; `order` sıra (küçük önce).
 */
interface ProvidesSteps
{
    /**
     * @return list<array{key:string,label:string,hint?:string,done:bool,route?:string,url?:string,params?:array<string,mixed>,tab?:?string,anchor?:?string,can?:?string,order?:int}>
     */
    public function steps(): array;
}

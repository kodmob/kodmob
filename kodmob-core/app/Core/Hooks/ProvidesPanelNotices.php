<?php

namespace App\Core\Hooks;

/**
 * Panelin her sayfasında üst uyarı (oturumun `/me`'si `notices`; ör. lisans kilidi paketi: deneme bitiyor, salt
 * okunur). `tone`: neutral | warning | danger; `link`: panel sayfası (`route`, `label`, isteğe bağlı `can`). Her
 * istekte hesaplanır: ucuz tutun.
 */
interface ProvidesPanelNotices
{
    /**
     * @return list<array{key:string,tone:string,icon?:string,title:string,text:string,link?:array{route:string,label:string,can?:string}}>
     */
    public function panelNotices(): array;
}

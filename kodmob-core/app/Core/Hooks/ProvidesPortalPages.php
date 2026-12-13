<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı sayfaları.
 *
 * 6.0'dan etkisiz (K66): portal Site üyeliğiyle kalktı, sayfalar app'e (tanımın `app`'i). Arayüz uygulayan proje ya
 * da paket yüklenirken çökmesin diye 1.x boyunca durur; 2.0'da kalkar.
 */
interface ProvidesPortalPages
{
    /**
     * @return list<array<string,mixed>>
     */
    public function portalPages(): array;
}

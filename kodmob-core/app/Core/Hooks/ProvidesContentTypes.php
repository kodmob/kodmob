<?php

namespace App\Core\Hooks;

use App\Core\Content\ContentType;

/**
 * Modülün içerik türleri (ör. Mağaza'nın ürünleri). Projenin türleri gibi panelde liste, form, çeviri, yedek, arama
 * ve yetki alır; profilin `contentTypes` listesine bağlı değildir, modülle açılıp kapanır.
 */
interface ProvidesContentTypes
{
    /**
     * @return list<class-string<ContentType>>
     */
    public function contentTypes(): array;
}

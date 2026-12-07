<?php

namespace App\Core\Hooks;

/**
 * İçerik Güvenliği Politikasına (Core\Security\Csp) dış kaynak: yönerge → kaynaklar. Yalnızca `img-src`,
 * `connect-src`, `font-src`, `media-src`, `frame-src`, `worker-src`; kaynak `https://alan.adı` (ya da
 * `https://*.alan.adı`, uygun yönergede `blob:` / `data:`). Ayara bağlı kaynak burada okunabilir (ayar kaydedilince
 * politika yeniden yazılır).
 */
interface ProvidesCsp
{
    /**
     * @return array<string,list<string>> ör. ['img-src' => ['https://tile.openstreetmap.org']]
     */
    public function csp(): array;
}

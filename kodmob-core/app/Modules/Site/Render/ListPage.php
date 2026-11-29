<?php

namespace App\Modules\Site\Render;

/**
 * Sayfalı liste sayfasının (rotanın `list`'i; Router::listed, PageData) sunucuda yazılan kısımları:
 *
 * - Sayfalayıcı: şablondaki `<!--km:pager-->` düz bağlantılarla (JavaScript gerekmez; her sayfa önbellekte ayrı).
 *   Süzmeli adreste bağlantılar süzmeyi korur.
 * - <head>: kategori ve 2. sayfadan sonrası kendi adresini canonical alır, başlığa kategori adı ve sayfa eklenir,
 *   başka dillerin karşılığı bilinmediğinden hreflang kaldırılır; `rel="prev"` / `rel="next"`. Süzmeli adres
 *   (`?city=konya`) arama motoruna kapalıdır (noindex, follow), canonical süzmesiz adrestir.
 *
 * Şablon: `<nav class="pager" aria-label="…"><!--km:pager--></nav>`; `$store.km.list` sayfa bilgisini taşır.
 */
final class ListPage
{
    public const PAGER = '<!--km:pager-->';

    /** Sayfalayıcıda geçerli sayfanın iki yanında gösterilen sayfa sayısı (ilk ve son her zaman). */
    private const AROUND = 2;

    /** Listenin n. sayfasının adresi (sorgusuz). */
    public static function url(array $route, array $list, int $page): string
    {
        $base = (string) $route['path'].(! empty($list['term']['slug']) ? rawurlencode((string) $list['term']['slug']).'/' : '');

        return $page <= 1 ? $base : $base.rawurlencode((string) ($route['list']['page'] ?? 'page')).'/'.$page.'/';
    }

    public static function apply(string $html, array $route, array $list, string $site): string
    {
        $page = (int) $list['page'];
        $pages = (int) $list['pages'];
        $query = (array) ($list['query'] ?? []);
        $suffix = $query !== [] ? '?'.http_build_query($query) : '';
        $href = static fn (int $n) => self::e(self::url($route, $list, $n).$suffix);

        $links = [];
        if ($pages > 1) {
            if ($page > 1) {
                $links[] = '<a class="pager-prev" href="'.$href($page - 1).'" rel="prev" aria-label="'.($page - 1).'">‹</a>';
            }
            $last = 0;
            foreach (range(1, $pages) as $n) {
                if ($n !== 1 && $n !== $pages && abs($n - $page) > self::AROUND) {
                    continue;
                }
                if ($n - $last > 1) {
                    $links[] = '<span class="pager-gap">…</span>';
                }
                $links[] = $n === $page ? '<span class="pager-current" aria-current="page">'.$n.'</span>' : '<a href="'.$href($n).'">'.$n.'</a>';
                $last = $n;
            }
            if ($page < $pages) {
                $links[] = '<a class="pager-next" href="'.$href($page + 1).'" rel="next" aria-label="'.($page + 1).'">›</a>';
            }
        }
        $html = str_replace(self::PAGER, implode('', $links), $html);

        $term = (string) ($list['term']['title'] ?? '');
        if ($term === '' && $pages <= 1 && $query === []) {
            return $html;
        }
        $head = [];
        if ($term !== '' || $page > 1) {
            $canonical = $site.self::url($route, $list, $page);
            foreach (['#<link rel="canonical" href="[^"]*">#' => '<link rel="canonical" href="'.self::e($canonical).'">', '#<meta property="og:url" content="[^"]*">#' => '<meta property="og:url" content="'.self::e($canonical).'">'] as $pattern => $tag) {
                $html = preg_replace($pattern, $tag, $html, 1) ?? $html;
            }
            $html = preg_replace('#\s*<link rel="alternate" hreflang="[^"]*" href="[^"]*">#', '', $html) ?? $html;
            $parts = array_filter([$term, $page > 1 ? mb_strtoupper(mb_substr((string) ($route['list']['page'] ?? 'page'), 0, 1)).mb_substr((string) ($route['list']['page'] ?? 'page'), 1).' '.$page : '']);
            $prefix = self::e(implode(' – ', $parts)).' · ';
            $html = preg_replace('#<title>#', '<title>'.$prefix, $html, 1) ?? $html;
            $html = preg_replace('#<meta property="og:title" content="#', '$0'.$prefix, $html, 1) ?? $html;
        }
        if ($query !== []) {
            $html = preg_replace('#<meta name="robots" content="[^"]*">#', '<meta name="robots" content="noindex, follow">', $html, 1) ?? $html;
        } else {
            if ($page > 1) {
                $head[] = '<link rel="prev" href="'.self::e($site.self::url($route, $list, $page - 1)).'">';
            }
            if ($page < $pages) {
                $head[] = '<link rel="next" href="'.self::e($site.self::url($route, $list, $page + 1)).'">';
            }
        }

        return $head === [] ? $html : (preg_replace('#</head>#', implode('', $head).'</head>', $html, 1) ?? $html);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

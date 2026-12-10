<?php

namespace App\Modules\Site\Pages;

use App\Core\Exceptions\ValidationException;
use App\Core\Support\Options;
use App\Modules\Site\Render\Router;
use Illuminate\Database\QueryException;

/**
 * Profilin derlenmiş sayfasını (İletişim, Blog, yasal metinler…) bu sitede kapatmak (panel › Sayfalar; K28). Sayfa
 * derlemede olduğu için silinmez, pasife alınır: ziyaretçiye 404 (Renderer::routeOff), site haritasından ve llms.txt'ten
 * çıkar, ona giden bağlantılar gizlenir (hideLinks). Blok sayfası buraya girmez: onun durumu kaydında (taslak / yayında).
 * Kapalı sayfaların adları sitenin seçeneğinde (`site_pages_off`); her sitenin kendi listesi.
 */
final class PageSwitch
{
    public const OPTION = 'site_pages_off';

    /** Kapatılamayan sayfalar: ana sayfa ve bulunamadı sayfası. */
    public const LOCKED = ['home', 'notFound'];

    /** @return list<string> bu sitede kapalı sayfaların rota adları */
    public static function off(): array
    {
        try {
            return array_values(array_filter((array) Options::get(self::OPTION, []), 'is_string'));
        } catch (QueryException) {
            // Veritabanı yoksa (kurulum öncesi) bütün sayfalar açık.
            return [];
        }
    }

    public static function isOff(string $name): bool
    {
        return in_array($name, self::off(), true);
    }

    /** Sayfayı açar ya da kapatır; sayfa derlenmiş, sabit adresli ve kilitsiz olmalı. */
    public static function set(Router $router, string $name, bool $active): void
    {
        if (! self::switchable($router, $name)) {
            throw ValidationException::field('name', in_array($name, self::LOCKED, true)
                ? 'Ana sayfa ve bulunamadı sayfası kapatılamaz.'
                : 'Bu sayfa kapatılamaz: sitenin derlenmiş, sabit adresli bir sayfası değil (blok sayfası kaydından yayından kaldırılır).');
        }
        $off = array_values(array_diff(self::off(), [$name]));
        if (! $active) {
            $off[] = $name;
        }
        sort($off);
        $off === [] ? Options::forget(self::OPTION) : Options::set(self::OPTION, $off);
    }

    /** Sayfa kapatılabilir mi: rotası var, adresi sabit (kayıt şablonu ve blok sayfası değil), kilitli değil. */
    public static function switchable(Router $router, string $name): bool
    {
        if (in_array($name, self::LOCKED, true) || $name === PageType::ROUTE) {
            return false;
        }
        foreach ((array) ($router->manifest()['routes'] ?? []) as $route) {
            if (($route['name'] ?? '') === $name && ! empty($route['path']) && empty($route['dynamic']) && empty($route['pattern'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kapalı sayfalara giden bağlantılar (`<a href="/iletisim/">`; üst menü, alt bilgi, düğmeler) çizilirken gizlenir
     * (`hidden`): kabuk derlemede yazıldı, sayfa çalışma anında kapandı.
     */
    public static function hideLinks(string $html, string $locale, Router $router): string
    {
        $hrefs = [];
        foreach (self::off() as $name) {
            if (($url = $router->url($name, $locale)) !== null && $url !== '') {
                $hrefs[$url] = true;
            }
        }
        if ($hrefs === []) {
            return $html;
        }

        return preg_replace_callback('#<a\b[^>]*\bhref="([^"]*)"[^>]*>#', static function (array $m) use ($hrefs): string {
            if (! isset($hrefs[$m[1]]) || preg_match('#\shidden(\s|>|=)#', $m[0])) {
                return $m[0];
            }

            return substr($m[0], 0, 2).' hidden'.substr($m[0], 2);
        }, $html) ?? $html;
    }
}

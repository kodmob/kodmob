<?php

namespace App\Modules\Site\Blocks;

use App\Core\Content\Locales;
use App\Core\Dashboard\Widgets;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Modules\Site\Render\Router;

/**
 * Panelin bölgeleri (1.6): app'in Genel bakış'ı (`app.overview`) sayfa düzenleyicide düzenlenir, app yalnızca
 * gösterir. Bölgeye panelin blokları girer (`scope: "panel"`): panoya özgü içerik blokları (metin, sık sorulanlar,
 * bağlantı kartı; panelin stiliyle) ve **veri blokları**. Veri bloğu Genel bakış kartının (Core\Dashboard\Widgets) blok
 * kılıfıdır: modülün `widgets()`'ındaki app kartı (`surface: app | both`) kitaplıkta `widget.<anahtar>` adıyla, "Veri"
 * kategorisinde görünür; verisi ve çizimi kartınki (app'te panel/overview.js).
 *
 * - Bölge yayınlanmamışsa app'te bugünkü kartlar ve kişinin düzeni kalır; düzenleyicide ilk bloklar kartlardır.
 * - Görünürlük: blok örneğinin `roles`'u (rol anahtarları); boşsa herkes. Süzmeyi sunucu yapar, kartın kendi yetkisi de
 *   geçerli. Önizlemede (düzenleyicinin çerçevesi) bütün bloklar görünür.
 */
final class PanelZones
{
    public const APP_OVERVIEW = 'app.overview';

    public const SCOPE = 'panel';

    /** Veri bloğunun türünün öneki: `widget.<kartın anahtarı>`. */
    public const WIDGET = 'widget.';

    /** Kartın genişliği (Genel bakış ızgarası: dar bir sütun, orta iki, geniş tam satır). */
    public const SIZES = ['sm' => 'Dar', 'md' => 'Orta', 'lg' => 'Geniş'];

    /** Düzenleyicinin sayfa listesindeki adı (`?sayfa=app-overview`; sitenin `app` rotasından ayrı). */
    public const PAGE = 'app-overview';

    /** @return array<string,array> veri blokları (app kartları; yetkiden bağımsız, düzenleyicinin kitaplığı için) */
    public static function blocks(): array
    {
        $out = [];
        foreach (Widgets::catalog(static fn () => true, 'app') as $key => $widget) {
            $size = self::defaultSize($widget);
            $out[self::WIDGET.$key] = [
                'label' => (string) $widget['label'],
                'description' => (string) $widget['description'],
                'category' => 'data',
                'icon' => (string) $widget['icon'],
                'scope' => self::SCOPE,
                'library' => true,
                'source' => 'module',
                'widget' => $key,
                'template' => '',
                'fields' => [self::sizeField($size)],
                'defaults' => ['data' => ['size' => $size], 'i18n' => []],
            ];
        }

        return $out;
    }

    /** Genişlik alanı (panelin blokları; block.json'daki eşi aynı seçeneklerle). @return array<string,mixed> */
    public static function sizeField(string $default = 'md'): array
    {
        return ['name' => 'size', 'type' => 'select', 'label' => 'Genişlik', 'options' => self::SIZES, 'default' => $default];
    }

    /** @return array<string,array> bölge → tanım (BlockLibrary::zones'a eklenir) */
    public static function zones(): array
    {
        return [self::APP_OVERVIEW => ['label' => 'App › Genel bakış', 'routes' => [self::PAGE], 'panel' => 'app', 'blocks' => self::defaults()]];
    }

    /** Bölgenin ilk blokları: app kartları katalog sırasıyla. @return list<array> */
    public static function defaults(): array
    {
        $out = [];
        foreach (array_keys(Widgets::catalog(static fn () => true, 'app')) as $key) {
            $out[] = ['id' => self::id($key), 'type' => self::WIDGET.$key, 'hidden' => false, 'data' => [], 'i18n' => []];
        }

        return $out;
    }

    /** Düzenleyicinin sayfa listesi: app'in Genel bakış'ı (adres dil başına). @return list<array> */
    public static function pages(): array
    {
        $paths = [];
        foreach (Locales::all() as $locale) {
            [, $base] = SiteManifest::pageIn('app', $locale);
            $paths[$locale] = rtrim($base !== '' ? $base : '/app/', '/').'/';
        }

        return [['name' => self::PAGE, 'label' => 'App › Genel bakış', 'dynamic' => null, 'panel' => true, 'paths' => (object) $paths, 'zones' => [self::APP_OVERVIEW]]];
    }

    public static function isPanel(string $zone): bool
    {
        return ! empty(BlockLibrary::zone($zone)['panel']);
    }

    /**
     * Kişinin göreceği bloklar: `[{ id, type, widget, html }]`; bölge yayınlanmamışsa (önizleme değilse) null.
     *
     * @param  string  $role  kişinin rolü
     * @param  list<string>  $widgets  kişinin görebildiği kartlar (yetkisine göre)
     * @return array{key:string,blocks:list<array{id:string,type:string,widget:?string,html:string}>}|null
     */
    public static function forUser(string $role, array $widgets, string $locale, bool $preview = false): ?array
    {
        $blocks = Layouts::forRender([self::APP_OVERVIEW], $preview)[self::APP_OVERVIEW] ?? null;
        if ($blocks === null && ! $preview) {
            return null;
        }
        $blocks ??= self::defaults();
        $router = Router::load(Paths::siteRoot());
        if ($router === null) {
            return null;
        }
        $renderer = new BlockRenderer($router);
        $items = [];
        foreach ($blocks as $block) {
            if (! $preview && ! self::visibleTo($block, $role)) {
                continue;
            }
            $def = BlockLibrary::block((string) ($block['type'] ?? ''));
            $widget = isset($def['widget']) ? (string) $def['widget'] : null;
            if ($def === null || ($widget !== null && ! in_array($widget, $widgets, true))) {
                continue;
            }
            $html = $renderer->render($block, $locale, $preview);
            if ($html !== '') {
                $items[] = ['id' => (string) $block['id'], 'type' => (string) $block['type'], 'widget' => $widget, 'html' => $html];
            }
        }

        return ['key' => self::APP_OVERVIEW, 'blocks' => $items];
    }

    /** Blok bu role görünür mü (rol seçilmemişse herkese). */
    public static function visibleTo(array $block, string $role): bool
    {
        $roles = (array) ($block['roles'] ?? []);

        return $roles === [] || in_array($role, $roles, true);
    }

    /** Kartın varsayılan genişliği: sayı kartı dar, diğerleri tanımındaki. */
    private static function defaultSize(array $widget): string
    {
        $size = ($widget['type'] ?? '') === 'kpi' ? 'sm' : (string) ($widget['size'] ?? 'md');

        return array_key_exists($size, self::SIZES) ? $size : 'md';
    }

    /** İlk bloğun kimliği kartın anahtarından (düzenleyici ve app aynı kimliği görür). */
    private static function id(string $key): string
    {
        return 'w'.substr(md5($key), 0, 9);
    }
}

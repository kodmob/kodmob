<?php

namespace App\Modules\System;

use App\Core\Content\Types;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Http\Controller;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Modules;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Derlemesiz paketlerin panel ve site dosyaları (docs/modul-sozlesmesi-raporu.md):
 *
 *   GET /extensions                    bu projede açık paketlerin panel sayfaları (panel açılırken; giriş öncesi de:
 *                                      yalnızca ad, adres, yetki adı ve dosya adresleri; `surface: app` app'te de açılır) ve her sayfadaki parçaları
 *                                      (`shell`: `panel_shell`, girişten sonra yüklenir); app'in sayfaları (`app`;
 *                                      6.0, K63: adres, ad, koşul, betik ve dil başına şablon; app açılırken) ve
 *                                      Kılavuz'un rehberleri (`guides`; 6.0, K91: yüzeyi, adı, özeti, koşulu, dil başına
 *                                      dosyası; her yüzey kendininkileri gösterir)
 *   GET /extensions/{key}/{path}       paketin `panel/`, `app/`, `guides/` ya da `public/` klasöründeki dosyası (js, html, css, json,
 *                                      svg, png, webp, jpg, woff2) ya da bloğunun stili, betiği, önizlemesi
 *                                      (`blocks/<ad>/block.css|block.js|preview.*`), site sayfasının stili ve betiği
 *                                      (`site/<sayfa>.css|js`); adres sürümlü (`?v=`), uzun önbellek
 *
 * Paketin PHP kodu, tanımı ve testleri bu adresten verilmez; açık olmayan paketin dosyası 404.
 */
final class ExtensionAssetsController extends Controller
{
    private const TYPES = [
        'js' => 'text/javascript; charset=utf-8', 'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'webp' => 'image/webp',
        'jpg' => 'image/jpeg', 'woff2' => 'font/woff2',
    ];

    public function index(): JsonResponse
    {
        $pages = [];
        $shell = [];
        $types = [];
        $app = [];
        $guides = [];
        foreach (self::enabled() as $key => $tool) {
            // Paketin içerik türleri (tanımın `types`'ı): yalnızca modülün açtığı tür (Types; profil süzer).
            foreach ($tool->panelTypes as $name => $type) {
                if (Types::get($name) !== null) {
                    $types[$name] ??= ['tool' => $key] + $type;
                }
            }
            $url = static fn (string $file) => self::url($key, $file, $tool->data['version']);
            if ($tool->panelShell !== []) {
                $shell[] = ['tool' => $key] + array_map($url, $tool->panelShell);
            }
            foreach ($tool->panelPages as $page) {
                $pages[] = [
                    // Ad, rehber ve ipucu isteğin dilinde (paketin messages.en.json'u; 6.0, K96).
                    'key' => $page['key'], 'path' => $page['path'], 'en' => $page['en'] ?? null, 'label' => self::label($page), 'icon' => $page['icon'] ?? 'package',
                    'section' => $page['section'] ?? 'content', 'can' => $page['can'], 'guide' => MessageCatalog::text((string) ($page['guide'] ?? '')), 'hint' => MessageCatalog::text((string) ($page['hint'] ?? '')),
                    'menu' => $page['menu'] ?? true, 'tool' => $key, 'uses' => array_values((array) ($page['uses'] ?? [])),
                    'tabs' => isset($page['tabs']) ? (object) $page['tabs'] : null,
                    'script' => $url($page['script']), 'template' => $url($page['template']),
                    'style' => isset($page['style']) ? $url($page['style']) : null,
                    // App'te de açılan iş sayfası (4d, K81): app aynı sayfayı kendi adresinde ve menüsünde gösterir.
                    'surface' => $page['surface'] ?? 'manage',
                ];
            }
            foreach ($tool->appPages as $page) {
                // Düz metin ad (yalnızca Türkçesi) panel sayfasındaki gibi paketin sözlüğünden isteğin diline (K96).
                $page['label'][UiLanguage::current()] ??= MessageCatalog::text($page['label']['tr']);
                // Menüdeki başlık (sol menü; isteğe bağlı) adla aynı kuralla.
                if (isset($page['group'])) {
                    $page['group'][UiLanguage::current()] ??= MessageCatalog::text($page['group']['tr']);
                }
                $app[] = ['tool' => $key, 'script' => $url($page['script']), 'template' => self::templates($tool, $page['template']),
                    'style' => $page['style'] !== null ? $url($page['style']) : null] + $page;
            }
        }
        usort($app, static fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);
        foreach (self::enabled() as $key => $tool) {
            foreach ($tool->guides as $guide) {
                $guides[] = ['tool' => $key, 'file' => self::templates($tool, $guide['file'])] + $guide;
            }
        }

        return $this->noStore(['pages' => $pages, 'shell' => $shell, 'types' => (object) $types, 'app' => $app, 'guides' => $guides]);
    }

    public function file(string $key, string $path): BinaryFileResponse|JsonResponse
    {
        $tool = self::enabled()[$key] ?? null;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowed = preg_match('#^(panel|public|app)/[A-Za-z0-9_./-]+$#', $path) || preg_match('#^guides/[a-z0-9_.-]+\.html$#', $path) || preg_match('#^blocks/[a-z][a-z0-9-]*/(block\.(css|js)|preview\.(webp|png|jpg|svg))$#', $path)
            || preg_match('#^site/[a-z][a-z0-9-]*\.(css|js)$#', $path);
        if ($tool === null || ! $allowed || str_contains($path, '..') || ! isset(self::TYPES[$ext])) {
            return new JsonResponse(['code' => 'km_not_found', 'message' => MessageCatalog::text('Dosya bulunamadı.')], 404);
        }
        $file = realpath($tool->dir.'/'.$path);
        $root = realpath($tool->dir);
        if ($file === false || $root === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return new JsonResponse(['code' => 'km_not_found', 'message' => MessageCatalog::text('Dosya bulunamadı.')], 404);
        }

        return (new BinaryFileResponse($file, 200, [
            'Content-Type' => self::TYPES[$ext],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]))->setAutoEtag();
    }

    /** Panel sayfasının adı isteğin dilinde: tanımda dil → metin verildiyse o, yoksa paketin sözlüğü (K96). */
    private static function label(array $page): string
    {
        return $page['labels'][UiLanguage::current()] ?? MessageCatalog::text((string) $page['label']);
    }

    /** Paket dosyasının adresi (sürümlü: yeni sürümde önbellek tazelenir). */
    public static function url(string $key, string $file, string $version): string
    {
        return '/api/v1/extensions/'.$key.'/'.$file.'?v='.rawurlencode($version);
    }

    /**
     * App sayfasının şablonu dil başına (`app/x.{lang}.html`): app'in dilleri Türkçe ve İngilizce (K52), İngilizcesi yoksa
     * Türkçesi. Tek dosyaysa ikisi aynı.
     *
     * @return array{tr:string,en:string}
     */
    private static function templates(ToolManifest $tool, string $template): array
    {
        $version = $tool->data['version'];
        $tr = str_replace('{lang}', 'tr', $template);
        $en = str_replace('{lang}', 'en', $template);

        return ['tr' => self::url($tool->key(), $tr, $version), 'en' => self::url($tool->key(), is_file($tool->dir.'/'.$en) ? $en : $tr, $version)];
    }

    /** @return array<string,ToolManifest> bu projede açık paketler */
    private static function enabled(): array
    {
        return array_filter(Extensions::loaded(), static fn (ToolManifest $tool) => Modules::enabled($tool->key()));
    }
}

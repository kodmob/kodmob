<?php

namespace App\Modules\System;

use App\Core\Content\Types;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Http\Controller;
use App\Core\Modules;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Derlemesiz paketlerin panel ve site dosyaları (docs/modul-sozlesmesi-raporu.md):
 *
 *   GET /extensions                    bu projede açık paketlerin panel sayfaları (panel açılırken; giriş öncesi de:
 *                                      yalnızca ad, adres, yetki adı ve dosya adresleri) ve her sayfadaki parçaları
 *                                      (`shell`: `panel_shell`, girişten sonra yüklenir)
 *   GET /extensions/{key}/{path}       paketin `panel/` ya da `public/` klasöründeki dosyası (js, html, css, json,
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
                    'key' => $page['key'], 'path' => $page['path'], 'label' => $page['label'], 'icon' => $page['icon'] ?? 'package',
                    'section' => $page['section'] ?? 'content', 'can' => $page['can'], 'guide' => $page['guide'] ?? '', 'hint' => $page['hint'] ?? '',
                    'menu' => $page['menu'] ?? true, 'tool' => $key, 'uses' => array_values((array) ($page['uses'] ?? [])),
                    'tabs' => isset($page['tabs']) ? (object) $page['tabs'] : null,
                    'script' => $url($page['script']), 'template' => $url($page['template']),
                    'style' => isset($page['style']) ? $url($page['style']) : null,
                ];
            }
        }

        return $this->noStore(['pages' => $pages, 'shell' => $shell, 'types' => (object) $types]);
    }

    public function file(string $key, string $path): BinaryFileResponse|JsonResponse
    {
        $tool = self::enabled()[$key] ?? null;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowed = preg_match('#^(panel|public)/[A-Za-z0-9_./-]+$#', $path) || preg_match('#^blocks/[a-z][a-z0-9-]*/(block\.(css|js)|preview\.(webp|png|jpg|svg))$#', $path)
            || preg_match('#^site/[a-z][a-z0-9-]*\.(css|js)$#', $path);
        if ($tool === null || ! $allowed || str_contains($path, '..') || ! isset(self::TYPES[$ext])) {
            return new JsonResponse(['code' => 'km_not_found', 'message' => 'Dosya bulunamadı.'], 404);
        }
        $file = realpath($tool->dir.'/'.$path);
        $root = realpath($tool->dir);
        if ($file === false || $root === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return new JsonResponse(['code' => 'km_not_found', 'message' => 'Dosya bulunamadı.'], 404);
        }

        return (new BinaryFileResponse($file, 200, [
            'Content-Type' => self::TYPES[$ext],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]))->setAutoEtag();
    }

    /** Paket dosyasının adresi (sürümlü: yeni sürümde önbellek tazelenir). */
    public static function url(string $key, string $file, string $version): string
    {
        return '/api/v1/extensions/'.$key.'/'.$file.'?v='.rawurlencode($version);
    }

    /** @return array<string,ToolManifest> bu projede açık paketler */
    private static function enabled(): array
    {
        return array_filter(Extensions::loaded(), static fn (ToolManifest $tool) => Modules::enabled($tool->key()));
    }
}

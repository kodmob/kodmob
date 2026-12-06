<?php

namespace App\Core\Setup;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Marketplace;
use App\Core\Modules;

/**
 * Başlangıç tarifleri (`kodmob:install --recipe=<anahtar> --target=web|desktop|both`, `npm run new`): yeni projenin
 * hangi isteğe bağlı modüllerle ve hangi görünümle başlayacağı. Tarif yalnızca veridir
 * (`kodmob-core/resources/recipes/<anahtar>.json`); kurulum onu yeni profilin `site.config.js`'ine yazar, sonrası
 * projenin dosyasıdır (Araç Pazarı'ndan açıp kapatmak her zamanki gibi).
 *
 *   { "key", "label", "description", "order", "modules": [...], "panel": { "density": "compact" }, "desktop_note" }
 *
 * Hedef, iş türünden ayrı bir sorudur: masaüstü (çevrim dışı Windows programı, desktop/) her tarife eklenebilir;
 * profile `desktop: { name, appId, port, icon }` ve sık panel yazılır, simge üretilir. Mobil uygulama (Android + iOS,
 * mobile/; canlı siteyi açan Capacitor kabuğu) web hedefine eklenir: profile `mobile/app.config.json` ve `mobile/logo.svg`.
 */
final class Recipes
{
    public const TARGETS = ['web', 'desktop', 'both'];

    public function __construct(private readonly string $root) {}

    /** @return list<array{key:string,label:string,description:string,order:int,modules:list<string>,panel:array<string,string>,desktop_note:string}> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir().'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data) || ($data['key'] ?? '') !== basename($file, '.json')) {
                continue;
            }
            $out[] = [
                'key' => (string) $data['key'],
                'label' => (string) ($data['label'] ?? $data['key']),
                'description' => (string) ($data['description'] ?? ''),
                'order' => (int) ($data['order'] ?? 99),
                'modules' => array_values(array_map('strval', (array) ($data['modules'] ?? []))),
                'panel' => array_map('strval', (array) ($data['panel'] ?? [])),
                'desktop_note' => (string) ($data['desktop_note'] ?? ''),
            ];
        }
        usort($out, static fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return $out;
    }

    /** @return array<string,mixed> */
    public function find(string $key): array
    {
        foreach ($this->all() as $recipe) {
            if ($recipe['key'] === $key) {
                return $recipe;
            }
        }
        $known = implode(', ', array_column($this->all(), 'key'));

        throw ValidationException::field('tarif', "Tarif yok: {$key}. Tarifler: {$known}");
    }

    /**
     * Tarifin modülleri çatıda var mı ve bağımlılıkları (`requires`) tarifte mi?
     *
     * @return list<string> sorunlar (boşsa geçerli)
     */
    public function problems(array $recipe): array
    {
        $known = $this->knownModules();
        $problems = [];
        foreach ($recipe['modules'] as $module) {
            if (! array_key_exists($module, $known)) {
                $problems[] = "{$recipe['key']}: bilinmeyen modül {$module}";

                continue;
            }
            foreach ($known[$module] as $needed) {
                if (! in_array($needed, $recipe['modules'], true)) {
                    $problems[] = "{$recipe['key']}: {$module} için {$needed} de gerekli";
                }
            }
        }
        if (($recipe['panel']['density'] ?? 'comfortable') !== 'comfortable' && $recipe['panel']['density'] !== 'compact') {
            $problems[] = "{$recipe['key']}: panel.density compact ya da comfortable olmalı";
        }

        return $problems;
    }

    /**
     * Bilinen modüller ve bağımlılıkları: çatının isteğe bağlı modülleri (Modules::OPTIONAL), kurulu paketler
     * (kodmob-core/extensions/<anahtar>) ve Keşfet kataloğundakiler (kurulu değilse `kodmob:add <anahtar>` ile gelir).
     *
     * @return array<string,list<string>> anahtar → gerektirdikleri
     */
    public function knownModules(): array
    {
        $known = [];
        foreach (Modules::OPTIONAL as $key => $module) {
            $known[$key] = $module['requires'] ?? [];
        }
        foreach (Marketplace::tools() as $tool) {
            $known[$tool['key']] ??= $tool['requires'];
        }
        foreach ($this->installedPackages() as $key => $requires) {
            $known[$key] = $requires;
        }

        return $known;
    }

    /**
     * Kurulu paketler (kodmob-core/extensions/<anahtar>/kodmob-tool.json).
     *
     * @return array<string,list<string>> anahtar → gerektirdikleri
     */
    public function installedPackages(): array
    {
        $out = [];
        foreach (glob($this->root.'/kodmob-core/extensions/*/kodmob-tool.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && is_string($data['key'] ?? null)) {
                $out[$data['key']] = array_values(array_map('strval', (array) ($data['requires'] ?? [])));
            }
        }

        return $out;
    }

    /**
     * Tarifi profilin site.config.js'ine yazar: modüller, panel görünümü, masaüstü ayarı (+ simge).
     *
     * @return list<string> yapılanlar
     */
    public function apply(string $profileDir, array $recipe, string $target, string $appName, bool $mobile = false): array
    {
        if (! in_array($target, self::TARGETS, true)) {
            throw ValidationException::field('hedef', 'Hedef web, desktop ya da both olmalı.');
        }
        if ($mobile && $target === 'desktop') {
            throw ValidationException::field('mobil', 'Mobil uygulama canlı siteyi açar: hedef web ya da both olmalı.');
        }
        if ($problems = $this->problems($recipe)) {
            throw ValidationException::field('tarif', implode('; ', $problems));
        }
        $file = $profileDir.'/site.config.js';
        $source = (string) @file_get_contents($file);
        // Windows'ta git dosyayı CRLF'ye çevirmiş olabilir (core.autocrlf): eklenenler dosyanın satır sonuyla yazılır.
        $eol = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $modules = '['.implode(', ', array_map(static fn ($m) => "'{$m}'", $recipe['modules'])).']';
        $updated = preg_replace('/(profile:\s*\{\s*modules:\s*)\[[^\]]*\]/', '${1}'.$modules, $source, 1, $count);
        if (! $count || ! str_contains((string) $updated, 'export const SITE = {')) {
            throw ValidationException::field('tarif', 'site.config.js beklenen biçimde değil (export const SITE = { … profile: { modules: [ … ] } }).');
        }
        $desktop = $target !== 'web';
        $density = $desktop ? 'compact' : ($recipe['panel']['density'] ?? null);
        $insert = '';
        if ($desktop) {
            $insert .= self::desktopLine($profileDir, $appName).$eol;
        }
        if ($density) {
            $insert .= "    panel: { density: '{$density}' },".$eol;
        }
        $note = "// Tarif: {$recipe['key']} ({$recipe['label']}) · hedef: {$target} · kodmob:install ile yazıldı; sonrası bu projenin dosyası.".$eol;
        $updated = str_replace('export const SITE = {'.$eol, $note.'export const SITE = {'.$eol.$insert, (string) $updated);
        file_put_contents($file, $updated);

        $done = ["tarif: {$recipe['label']} → modüller: ".($recipe['modules'] ? implode(', ', $recipe['modules']) : 'yok')];
        $missing = array_values(array_filter($recipe['modules'], fn ($key) => ! isset(Modules::OPTIONAL[$key]) && ! isset($this->installedPackages()[$key])));
        if ($missing) {
            $done[] = 'Keşfet paketleri (kurulu değil): '.implode(' ', array_map(static fn ($key) => "php artisan kodmob:add {$key}", $missing));
        }
        if ($density) {
            $done[] = "panel görünümü: {$density}";
        }
        if ($desktop) {
            $done[] = self::desktopIcon($profileDir, $appName);
            if ($recipe['desktop_note'] !== '') {
                $done[] = 'not: '.$recipe['desktop_note'];
            }
        }
        if ($mobile) {
            $done[] = $this->mobile($profileDir, $appName, (string) $updated);
        }

        return $done;
    }

    /**
     * Profilde hangi hedefler var: masaüstü (site.config.js `desktop`), mobil (mobile/app.config.json).
     *
     * @return array{desktop:bool,mobile:bool}
     */
    public function targets(string $profileDir): array
    {
        return [
            'desktop' => (bool) preg_match('/^\s*desktop:\s*\{/m', (string) @file_get_contents($profileDir.'/site.config.js')),
            'mobile' => is_file($profileDir.'/mobile/app.config.json'),
        ];
    }

    /**
     * Var olan profile masaüstü programı (proje ortasında; `kodmob:target desktop`): site.config.js'e `desktop` ve
     * panelde görünüm yazılı değilse sık panel, simge. Var olan ayar ezilmez.
     *
     * @return list<string> yapılanlar
     */
    public function addDesktop(string $profileDir, string $appName): array
    {
        if ($this->targets($profileDir)['desktop']) {
            throw ValidationException::field('hedef', 'Masaüstü programı zaten ekli (site.config.js desktop).');
        }
        $file = $profileDir.'/site.config.js';
        $source = (string) @file_get_contents($file);
        $eol = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $insert = self::desktopLine($profileDir, $appName).$eol;
        $compact = ! preg_match('/^\s*panel:\s*\{/m', $source);
        if ($compact) {
            $insert .= "    panel: { density: 'compact' },".$eol;
        }
        $updated = str_replace('export const SITE = {'.$eol, 'export const SITE = {'.$eol.$insert, $source, $count);
        if ($count !== 1) {
            throw ValidationException::field('hedef', 'site.config.js beklenen biçimde değil (export const SITE = { …).');
        }
        file_put_contents($file, $updated);

        return array_values(array_filter([self::desktopIcon($profileDir, $appName), $compact ? 'panel görünümü: compact' : null]));
    }

    /**
     * Var olan profile mobil uygulama (proje ortasında; `kodmob:target mobile`): mobile/app.config.json ve logo.
     * Var olan ayar ezilmez.
     */
    public function addMobile(string $profileDir, string $appName): string
    {
        if ($this->targets($profileDir)['mobile']) {
            throw ValidationException::field('mobil', 'Mobil uygulama zaten ekli (mobile/app.config.json).');
        }

        return $this->mobile($profileDir, $appName, (string) @file_get_contents($profileDir.'/site.config.js'));
    }

    private static function desktopLine(string $profileDir, string $appName): string
    {
        $slug = preg_replace('/[^a-z0-9]/', '', strtolower(basename($profileDir))) ?: 'uygulama';

        return "    desktop: { name: '".addcslashes($appName, "'\\")."', appId: 'com.kodmob.{$slug}', port: 8765, icon: 'desktop/icon.svg' },";
    }

    private static function desktopIcon(string $profileDir, string $appName): string
    {
        @mkdir($profileDir.'/desktop', 0755, true);
        if (! is_file($profileDir.'/desktop/icon.svg')) {
            file_put_contents($profileDir.'/desktop/icon.svg', self::icon($appName));
        }

        return "masaüstü: {$appName} (site.config.js desktop, desktop/icon.svg); dene: npm run desktop · kurulum dosyası: npm run desktop:pack";
    }

    /**
     * Mobil uygulamanın profildeki ayarı: mobile/app.config.example.json'dan uygulamanın adı, kimliği, adresi.
     */
    private function mobile(string $profileDir, string $appName, string $siteConfig): string
    {
        $example = $this->root.'/mobile/app.config.example.json';
        $config = is_file($example) ? json_decode((string) file_get_contents($example), true) : null;
        if (! is_array($config)) {
            throw ValidationException::field('mobil', 'Çatıda mobil kabuk yok: mobile/app.config.example.json');
        }
        $slug = preg_replace('/[^a-z0-9]/', '', strtolower(basename($profileDir))) ?: 'uygulama';
        $url = preg_match("/url:\s*'(https?:\/\/[^']+)'/", $siteConfig, $m) ? rtrim($m[1], '/') : 'https://ornek.com';
        $host = (string) parse_url($url, PHP_URL_HOST);
        $config['appId'] = 'com.kodmob.'.$slug;
        $config['appName'] = $appName;
        $config['url'] = $url;
        $config['description'] = $appName;
        $config['author'] = $appName;
        $config['navigation']['allowedDomains'] = array_values(array_unique([$host, str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host]));
        $config['advanced']['appendUserAgent'] = 'KodmobApp/1.0';
        @mkdir($profileDir.'/mobile', 0755, true);
        file_put_contents($profileDir.'/mobile/app.config.json', json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        if (! is_file($profileDir.'/mobile/logo.svg')) {
            file_put_contents($profileDir.'/mobile/logo.svg', self::icon($appName));
        }

        return "mobil: {$appName} ({$config['appId']}, {$url}; mobile/app.config.json, mobile/logo.svg); kurulum: npm run mobile"
            .($url === 'https://ornek.com' ? " · canlı adresi site.config.js url'sine ve mobile/app.config.json'a yazın" : '');
    }

    /** Basit simge: adın ilk harfi, yuvarlak köşeli kare (proje sonra kendi simgesini koyar). */
    public static function icon(string $name): string
    {
        $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim($name) ?: 'K', 0, 1, 'UTF-8'), 'UTF-8'), ENT_XML1);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect x="16" y="16" width="480" height="480" rx="112" fill="#2563eb"/><text x="256" y="338" text-anchor="middle" font-family="Segoe UI, Arial, sans-serif" font-size="260" font-weight="700" fill="#fff">{$letter}</text></svg>

SVG;
    }

    private function dir(): string
    {
        return $this->root.'/kodmob-core/resources/recipes';
    }
}

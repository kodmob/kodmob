<?php

namespace App\Core\Support;

use App\Core\Extensions\Extensions;

/**
 * Yönetim adresleri (`/yonetim/talepler/12`). Rota tablosunun kaynağı ön yüzdür
 * (kodmob-frontend/src/panel/routes.js); build tabloyu km-manifest.json'a (`panel`) yazar, burada
 * okunur. Bildirim, e-posta, işlem kaydı ve Jarvis bağlantıları buradan üretilir;
 * adres elle yazılmaz. Kök ve adres dili sitenin varsayılan dilinden (6.0, K35; manifest `base`, `locale`):
 * Türkçe sitede `/yonetim/…` Türkçe adlarla, diğerlerinde `/manage/…` İngilizce adlarla; kişinin arayüz dili
 * adresi değiştirmez.
 *
 *   PanelUrl::to('briefs', ['id' => 12])                      → /yonetim/talepler/12      (/manage/briefs/12)
 *   PanelUrl::to('editor', ['type' => 'projects', 'id' => 3]) → /yonetim/projeler/3       (/manage/projects/3)
 *   PanelUrl::to('settings', ['tab' => 'backup'])              → /yonetim/sistem-ayarlari/yedekleme
 *   PanelUrl::absolute('briefs', ['id' => 12])                 → https://kodmob.com/yonetim/talepler/12
 *
 * Ön yüzle aynı sonucu ürettiği tests/fixtures/panel-urls.json vektörleriyle sınanır.
 * Manifest yoksa (derleme yapılmamış) her adres 5.x'in kökü `/panel/`dir (sunucu derlenince yenisine yönlendirir).
 */
final class PanelUrl
{
    /** @var array<string, array{panel: array, full?: array}> site kökü → derlemenin panel tablosu ve paketlerle birleşmişi */
    private static array $config = [];

    public static function to(string $name, array $params = [], array $query = []): string
    {
        $config = self::config();
        $en = ($config['locale'] ?? 'tr') !== 'tr';
        $base = self::base();
        $pattern = $en ? ($config['routesEn'][$name] ?? null) : ($config['routes'][$name] ?? null);
        if (! is_string($pattern)) {
            return $base.'/';
        }
        $parts = [];
        foreach (array_filter(explode('/', $pattern), static fn (string $s): bool => $s !== '') as $part) {
            $optional = str_ends_with($part, '?');
            $token = rtrim($part, '?');
            if (! str_starts_with($token, ':')) {
                $parts[] = $token;

                continue;
            }
            $value = self::segment($token, $params, $name, $config, $en);
            if ($value !== null) {
                $parts[] = $value;
            } elseif (! $optional) {
                return $base.'/';
            }
        }

        return $base.'/'.implode('/', $parts).self::query($query);
    }

    public static function absolute(string $name, array $params = [], array $query = []): string
    {
        return rtrim((string) config('app.url'), '/').self::to($name, $params, $query);
    }

    /**
     * İçerik türünün Türkçe adres parçası (`posts` → `blog`; derlemenin ve paketlerin tür tablosu). İngilizce adreslerde
     * parça türün adıdır. App de kullanır (Account\AppUrl::content). Bilinmeyen tür null.
     */
    public static function typeSlug(string $type): ?string
    {
        $slug = self::config()['types'][$type] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /** Yönetimin kökü (`/yonetim` ya da `/manage`; manifest yoksa 5.x'in `/panel`'i). */
    public static function base(): string
    {
        return (string) (self::config()['base'] ?? '/panel');
    }

    /**
     * Sitenin varsayılan dilinden yönetimin dili: Türkçe sitede `tr`, diğerlerinde `en` (adreslerin dili, K35; kişi
     * arayüz dilini seçmemişse arayüzün dili de bu, K24).
     */
    public static function locale(): string
    {
        // Yalnızca derlemenin tablosundan, paketleri yüklemeden: dil paketler yüklenirken kurulan hata mesajında da
        // sorulur (UiLanguage → MessageCatalog::format); paketlere bakarsa döngüye girer.
        return (self::panel()['locale'] ?? 'tr') === 'tr' ? 'tr' : 'en';
    }

    /**
     * Eski hash adresi (`#/talepler/12`, `#/settings?tab=backup`) → yeni adres. Eski bildirim
     * kayıtlarının göçü için; ön yüzdeki fromLegacyHash() ile aynı eşleme.
     */
    public static function fromLegacyHash(string $hash): string
    {
        $value = (string) preg_replace('#^\#?/?#', '', $hash);
        [$path, $search] = array_pad(explode('?', $value, 2), 2, '');
        parse_str($search, $q);
        $segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== ''));
        $head = $segments[0] ?? '';
        $id = $segments[1] ?? null;
        $num = static fn ($v): ?int => preg_match('/^[1-9]\d*$/', (string) $v) ? (int) $v : null;
        $types = self::config()['types'] ?? [];

        return match (true) {
            $head === '' => self::to('overview'),
            isset($types[$head]) => $id !== null ? self::to('editor', ['type' => $head, 'id' => $id === 'new' ? 0 : ($num($id) ?? 0)]) : self::to('list', ['type' => $head]),
            $head === 'jarvis' => self::to('jarvis', ['id' => $num($id)]),
            $head === 'history' => self::to('history', ['tab' => ($q['scope'] ?? '') === 'all' ? 'all' : null, 'id' => $num($q['id'] ?? null)], ['user_id' => $q['user_id'] ?? null]),
            $head === 'users' => self::to('users', ['id' => $num($q['id'] ?? null)]),
            // Ayarlar ikiye ayrıldı: sistem sekmesi Sistem Ayarları'na, gerisi Proje Ayarları'na.
            $head === 'settings' => isset(self::config()['tabs']['settings'][$q['tab'] ?? '']) ? self::to('settings', ['tab' => $q['tab']]) : self::to('projectSettings'),
            in_array($head, ['seo', 'security'], true) => self::to($head, ['tab' => $q['tab'] ?? null]),
            // Sayfa metinleri kalktı (6.0): metinler Sayfa düzenleyicide.
            $head === 'texts' => self::to('builder'),
            // Kayıt kimliği alan sayfa (`talepler/:id?` gibi; modüllerin sayfaları dahil).
            isset(self::config()['routes'][$head]) && $num($id) !== null && str_contains((string) self::config()['routes'][$head], ':id') => self::to($head, ['id' => $num($id)]),
            isset(self::config()['routes'][$head]) => self::to($head),
            default => self::to('overview'),
        };
    }

    /** Saklanmış bağlantı: eski `#/…` ise yenisi, değilse olduğu gibi. */
    public static function normalize(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }
        if (str_starts_with($url, '#')) {
            return self::fromLegacyHash($url);
        }
        // 5.x'in kökü (`/panel/talepler/3`, `/panel/#/…`): yeni köke; yeniden adlanan sayfayı yönetim kendisi çevirir.
        if (preg_match('#^/panel/?\#(/.*)?$#', $url, $hash)) {
            return self::fromLegacyHash('#'.($hash[1] ?? '/'));
        }
        $base = self::base();
        if ($base !== '/panel' && preg_match('#^/panel(?=/|\?|$)#', $url)) {
            return $base.(substr($url, 6) === '' ? '/' : substr($url, 6));
        }

        return $url;
    }

    /** Rota tablosu okunabiliyor mu (manifest var ve `panel` bölümü dolu)? */
    public static function available(): bool
    {
        return ! empty(self::config()['routes']);
    }

    /** Testler ve site kökü değişince. */
    public static function flush(): void
    {
        self::$config = [];
    }

    private static function segment(string $token, array $params, string $name, array $config, bool $en = false): ?string
    {
        $key = $token === ':idOrNew' ? 'id' : substr($token, 1);
        $value = $params[$key] ?? null;
        $isId = static fn ($v): bool => is_numeric($v) && (int) $v > 0 && (string) (int) $v === (string) $v;

        // İngilizcede slug anahtarın kendisidir (tür → tür anahtarı, sekme → sekme anahtarı, yeni kayıt → new).
        return match ($token) {
            ':type' => isset($config['types'][$value]) ? ($en ? (string) $value : (string) $config['types'][$value]) : null,
            ':tab' => $value !== null && isset($config['tabs'][$name][(string) $value]) ? ($en ? (string) $value : (string) $config['tabs'][$name][(string) $value]) : null,
            ':idOrNew' => $value === 0 || $value === '0' || $value === 'new' ? ($en ? 'new' : 'yeni') : ($isId($value) ? (string) (int) $value : null),
            // Rehberin anahtarı (`kilavuz/site`): iki dilde aynı.
            ':guide' => is_string($value) && preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $value) ? $value : null,
            default => $isId($value) ? (string) (int) $value : null,
        };
    }

    /** İngilizce slug deseni: sabit ön ek yerine rotanın adı (kebab), sonra parametreler (ön yüz enSegmentsOf ile aynı). */
    private static function enPattern(string $name, string $path): string
    {
        $segs = array_values(array_filter(explode('/', $path), static fn ($s) => $s !== ''));
        $params = array_values(array_filter($segs, static fn ($s) => str_starts_with($s, ':')));
        $hasFixed = (bool) array_filter($segs, static fn ($s) => ! str_starts_with($s, ':'));
        $kebab = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $name));

        return implode('/', $hasFixed ? array_merge([$kebab], $params) : $params);
    }

    private static function query(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            foreach (is_array($value) ? $value : [$value] as $item) {
                $pairs[] = urlencode(is_array($value) ? $key.'[]' : (string) $key).'='.urlencode((string) $item);
            }
        }

        return $pairs ? '?'.implode('&', $pairs) : '';
    }

    /** Derlemenin panel tablosu (km-manifest.json `panel`), paketlerin sayfaları eklenmeden. */
    private static function panel(): array
    {
        $file = Paths::manifest();
        if (! isset(self::$config[$file])) {
            $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$config[$file] = ['panel' => is_array($manifest['panel'] ?? null) ? $manifest['panel'] : []];
        }

        return self::$config[$file]['panel'];
    }

    private static function config(): array
    {
        $file = Paths::manifest();
        if (! isset(self::$config[$file]['full'])) {
            $config = self::panel();
            // Modüllerin panel sayfaları derlemede yok (panel açılırken sunucudan gelir): adresleri ve sekmeleri tanımdan.
            foreach (Extensions::loaded() as $tool) {
                // Paketin içerik türleri (tanımın `types`'ı): `:type` parçası (/panel/urunler).
                foreach ($tool->panelTypes as $name => $type) {
                    $config['types'][$name] ??= (string) $type['slug'];
                }
                foreach ($tool->panelPages as $page) {
                    $config['routes'][$page['key']] ??= $page['path'];
                    $config['routesEn'][$page['key']] ??= is_string($page['en'] ?? null) ? trim($page['en'], '/') : self::enPattern($page['key'], (string) $page['path']);
                    if (! empty($page['tabs'])) {
                        $config['tabs'][$page['key']] ??= $page['tabs'];
                    }
                }
            }
            self::$config[$file]['full'] = $config;
        }

        return self::$config[$file]['full'];
    }
}

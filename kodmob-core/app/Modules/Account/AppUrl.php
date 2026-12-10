<?php

namespace App\Modules\Account;

use App\Core\Extensions\Extensions;
use App\Core\Modules;
use App\Core\Support\PanelUrl;
use App\Core\Support\SiteManifest;

/**
 * App'in sayfasının adresi (6.0; K5, K52): e-postadaki bağlantılar için (ör. yeni cihaz uyarısı → Hesabım › Giriş
 * yöntemleri). Kök derlemeden (sitenin `app` rotası: `/app/`, `/en/app/`); sayfa adları kökün dilinde, Türkçe ya da
 * İngilizce (öbür diller İngilizce). Tablo kodmob-frontend/src/app/pages.js `PAGES` ile aynı: biri değişirse öbürü de
 * (iki taraf aynı adresleri sınar: tests/Feature/AccountProfileTest, kodmob-frontend/tests/app-routes.test.mjs).
 * Açık paketlerin sayfaları (tanımın `app`'i; K63) anahtarlarıyla: `AppUrl::to('orgs', 'en', ['davet' => …])`; yönetimin
 * `surface: app` iş sayfaları da (4d, K81; 5a): `AppUrl::to('briefs', id: 12)` → `/app/talepler/12`.
 */
final class AppUrl
{
    private const PAGES = [
        'overview' => ['tr' => '', 'en' => ''],
        'accountProfile' => ['tr' => 'hesabim/profil', 'en' => 'account/profile'],
        'accountSignIn' => ['tr' => 'hesabim/giris-yontemleri', 'en' => 'account/sign-in'],
        'accountPrivacy' => ['tr' => 'hesabim/gizlilik', 'en' => 'account/privacy'],
        'accountContact' => ['tr' => 'hesabim/iletisim', 'en' => 'account/communication'],
        'notifications' => ['tr' => 'bildirimler', 'en' => 'notifications'],
        'media' => ['tr' => 'medya', 'en' => 'media'],
        'history' => ['tr' => 'hesabim/islemlerim', 'en' => 'account/activity'],
        'guide' => ['tr' => 'kilavuz', 'en' => 'guide'],
        'jarvis' => ['tr' => 'jarvis', 'en' => 'jarvis'],
        'announcements' => ['tr' => 'duyurular', 'en' => 'announcements'],
    ];

    /**
     * Sitenin kökünden adres (`/app/hesabim/giris-yontemleri`); bilinmeyen sayfa Genel bakışa.
     *
     * @param  array<string,scalar>  $query
     */
    public static function to(string $page, ?string $locale = null, array $query = [], int|string|null $id = null): string
    {
        [$lang, $base] = SiteManifest::pageIn('app', $locale);
        $segments = self::PAGES[$page] ?? self::packagePage($page) ?? self::PAGES['overview'];
        $search = http_build_query($query);

        $tail = $id !== null && $id !== '' ? '/'.rawurlencode((string) $id) : '';

        return rtrim($base !== '' ? $base : '/app/', '/').'/'.$segments[$lang === 'tr' ? 'tr' : 'en'].$tail.($search !== '' ? '?'.$search : '');
    }

    /**
     * İçerik türünün app'teki listesi (4b; kodmob-frontend/src/app/routes.js ile aynı): Türkçede `icerik/<slug>`,
     * İngilizcede `content/<tür>` (yönetimin adres kuralı; PanelUrl::typeSlug). Tablosunda olmayan türün parçası adıdır.
     * Kimlik verilirse kaydın adresi (`icerik/<slug>/<id>`; 4e: yönetimin düzenleyicisi yerine).
     */
    public static function content(string $type, ?string $locale = null, int $id = 0): string
    {
        [$lang, $base] = SiteManifest::pageIn('app', $locale);
        $part = $lang === 'tr' ? (PanelUrl::typeSlug($type) ?? $type) : $type;

        return rtrim($base !== '' ? $base : '/app/', '/').'/'.($lang === 'tr' ? 'icerik' : 'content').'/'.rawurlencode($part).($id > 0 ? '/'.$id : '');
    }

    /**
     * Tam adres (APP_URL ile).
     *
     * @param  array<string,scalar>  $query
     */
    public static function absolute(string $page, ?string $locale = null, array $query = [], int|string|null $id = null): string
    {
        return rtrim((string) config('app.url'), '/').self::to($page, $locale, $query, $id);
    }

    /** @return array{tr:string,en:string}|null açık paketin app sayfasının adresi */
    private static function packagePage(string $key): ?array
    {
        foreach (Extensions::loaded() as $module => $tool) {
            if (! Modules::enabled($module)) {
                continue;
            }
            foreach ($tool->appPages as $page) {
                if ($page['key'] === $key) {
                    return $page['path'];
                }
            }
            // Yönetimin `surface: app` iş sayfası (Talepler, Görevler…): adres `path` / `en`'in ilk parçası
            // (kodmob-frontend/src/app/runtime-pages.js `workPage` ile aynı).
            foreach ($tool->panelPages as $page) {
                if ($page['key'] === $key && ($page['surface'] ?? 'manage') === 'app') {
                    $segment = static fn (string $path) => explode('/:', $path)[0];

                    return ['tr' => $segment((string) $page['path']), 'en' => $segment((string) ($page['en'] ?? $page['path']))];
                }
            }
        }

        return null;
    }
}

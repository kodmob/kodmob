<?php

namespace App\Modules\Account;

use App\Core\Content\ContentRepository;
use App\Core\Content\ContentType;
use App\Core\Content\Fields;
use App\Core\Content\Languages;
use App\Core\Content\Locales;
use App\Core\Content\MediaPayload;
use App\Core\Content\PageCache;
use App\Core\Content\Types;
use App\Core\Modules;
use App\Core\Settings\SettingsService;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use App\Modules\Site\Render\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Herkese açık profil (6.0, K59, K65): sitenin `/uye/<kullanıcı-adı>/` sayfası (çatının rotası `profile`; kabuk
 * kodmob-frontend pages/profile). Kişinin Gizlilik ayarlarını okur (Privacy): profil kapalıysa sayfa yok, aranabilir
 * değilse arama motorlarına kapalı; ad, kullanıcı adı, fotoğraf ve katılma ayı her zaman, "Hakkında", telefon ve projenin
 * alanları kişi açtıysa. E-posta hiçbir zaman.
 *
 * - Bölümler: kişinin sitede yayında olan kayıtları (kişinin girdiği içerik türleri; ayar `account.profile_content`) ve
 *   modüllerin bölümleri (`section()`; Sosyal: Gönderileri). Bölümü olmayan profil arama motorlarına kapalı.
 * - Düğmeler sayfanın `profile.actions` yuvasında (paketlerin `site.slots`'u: Mesaj gönder, Engelle, Şikâyet et).
 * - Site üyeliğinden taşınırken adı değişen kişinin eski adresi yenisine 301 (eski üye tabloları 6.0 boyunca, K43).
 */
final class PublicProfile
{
    /** Sitenin rotası (kodmob-frontend vite/framework-routes.js `profileRoute`). */
    public const ROUTE = 'profile';

    /** Profilde kişinin kayıtları (kişinin girdiği içerik türleri) görünsün mü. */
    public const SHOW_CONTENT = 'account.profile_content';

    /** Bölümün en çok öğesi. */
    public const SECTION_MAX = 60;

    /** @var array<string,array{label:string,items:\Closure,setting:?string,module:?string}> modüllerin bölümleri */
    private static array $sections = [];

    /** Yeni açılış (AppServiceProvider): bölümleri modüllerin boot()'u yeniden yazar; kapanan modülünki kalmaz. */
    public static function reset(): void
    {
        self::$sections = [];
    }

    /**
     * Profile bölüm ekler (modülün boot()'unda). `$items($userId, $locale)` kişinin bu dilde herkese açık paylaştıkları:
     * `title`, `url`, isteğe bağlı `image` (MediaPayload::image), `text` (kısa); yeniden eskiye. `$setting`: bölümün
     * görünürlüğü (bool ayar; kapalıysa bölüm hiç sorulmaz). `$module`: bölümü veren araç (kapalıyken bölüm yok).
     *
     * @param  \Closure(int,string):list<array<string,mixed>>  $items
     */
    public static function section(string $key, string $label, \Closure $items, ?string $setting = null, ?string $module = null): void
    {
        self::$sections[$key] = ['label' => $label, 'items' => $items, 'setting' => $setting, 'module' => $module];
    }

    /**
     * Sayfanın verisi (Content\PageData::provide; rota `profile`). Olmayan, kapalı ya da profilini kapatmış kişi: null.
     *
     * @return array<string,mixed>|null
     */
    public static function page(string $username, string $locale): ?array
    {
        $username = mb_strtolower(trim($username));
        $user = $username === '' ? null : User::query()->where('username', $username)->where('status', User::ACTIVE)->first();
        if ($user === null) {
            $moved = self::moved($username);

            return $moved !== null ? ['_redirect' => self::url($moved, $locale)] : null;
        }
        $settings = Privacy::settings($user);
        if (! $settings['profile']) {
            return null;
        }
        $values = is_array($user->profile) ? $user->profile : [];
        $fields = [];
        foreach (Privacy::fields() as $name => $field) {
            if ($name !== 'about' && ! empty($settings['visible'][$name]) && ! Fields::isEmpty($values[$name] ?? null)) {
                $fields[] = ['name' => $name, 'label' => (string) $field['label'], 'value' => Fields::present($field, $values[$name], $locale)];
            }
        }
        $id = (int) $user->id;
        $name = (string) ($user->display_name ?: $user->username);
        $sections = self::sections($id, $locale);
        $avatar = $user->avatar_id ? MediaPayload::image((int) $user->avatar_id, 'medium', $locale) : null;
        $about = ! empty($settings['visible']['about']) ? (string) ($values['about'] ?? '') : '';

        return [
            'profile' => [
                'name' => $name,
                'username' => (string) $user->username,
                'avatar' => $avatar,
                'since' => substr((string) $user->created_at, 0, 7),
                'about' => $about,
                'phone' => ! empty($settings['visible']['phone']) ? (string) $user->phone : '',
                'fields' => $fields,
            ],
            // Bölümler (başlık + öğeler) ve hepsinin düz listesi (sunucuda bağlantılar: ListSsr iç içe listeyi yazmaz).
            'profileSections' => $sections,
            'profileItems' => array_merge(...array_map(static fn (array $s) => $s['items'], $sections ?: [['items' => []]])),
            // Dil seçici profilin öbür dillerdeki adresine.
            'available' => self::alternates((string) $user->username),
            '_tags' => [self::tag($id)],
            '_ssr' => 'profile',
            '_head' => [
                'title' => $name,
                'description' => $about !== '' ? mb_substr(Text::stripTags($about, true), 0, 160) : sprintf('%s (@%s)', $name, $user->username),
                'canonical' => self::url((string) $user->username, $locale),
                'image' => (string) ($avatar['src'] ?? ''),
                'noindex' => $sections === [] || ! $settings['searchable'],
                'type' => 'profile',
                'schema' => ['@type' => 'Person', 'name' => $name, 'alternateName' => '@'.$user->username],
            ],
        ];
    }

    /**
     * Kişilerin kısa kartı (yorum, gönderi, mesaj listesi): adı, kullanıcı adı, küçük fotoğrafı; profili açıksa adresi.
     * Kapatılmış ya da silinmiş hesap listede yoktur (çağıran "silinmiş hesap" yazar).
     *
     * @param  list<int>  $ids
     * @return array<int,array{id:int,name:string,username:string,avatar:?string,url:string}>
     */
    public static function cards(array $ids, ?string $locale = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $out = [];
        foreach ($ids === [] ? [] : User::query()->whereIn('id', $ids)->where('status', User::ACTIVE)->get() as $user) {
            $out[(int) $user->id] = [
                'id' => (int) $user->id,
                'name' => (string) ($user->display_name ?: $user->username),
                'username' => (string) $user->username,
                'avatar' => $user->avatar_id ? (MediaPayload::image((int) $user->avatar_id, 'thumbnail')['src'] ?? null) : null,
                'url' => Privacy::settings($user)['profile'] ? self::url((string) $user->username, $locale) : '',
            ];
        }

        return $out;
    }

    /** Profil adresi (kök göreli; derleme yoksa Türkçe yol). */
    public static function url(string $username, ?string $locale = null): string
    {
        if ($username === '') {
            return '';
        }
        try {
            $url = Router::load(Paths::siteRoot())?->url(self::ROUTE, $locale ?? Locales::default(), $username);
        } catch (\Throwable) {
            $url = null;
        }

        return $url ?? '/uye/'.rawurlencode($username).'/';
    }

    /** Profil sayfasının önbelleği (ad, fotoğraf, gizlilik, bölüm değişince). */
    public static function forget(int $userId): void
    {
        PageCache::forget([self::tag($userId)]);
    }

    public static function tag(int $userId): string
    {
        return 'profile.'.$userId;
    }

    /**
     * Profilin dolu bölümleri: kişinin girdiği içerik türleri (ayar açıksa), sonra modüllerin bölümleri.
     *
     * @return list<array{key:string,label:string,items:list<array<string,mixed>>}>
     */
    private static function sections(int $userId, string $locale): array
    {
        $settings = SettingsService::instance();
        $out = [];
        if ($settings->bool(self::SHOW_CONTENT)) {
            foreach (self::items($userId, $locale) as $name => $items) {
                $out[] = ['key' => 'content:'.$name, 'label' => (string) (Types::get($name)?->labels()[0] ?? $name), 'items' => $items];
            }
        }
        foreach (self::$sections as $key => $section) {
            if ($section['module'] !== null && ! Modules::enabled($section['module'])) {
                continue;
            }
            if ($section['setting'] !== null && ! $settings->bool($section['setting'])) {
                continue;
            }
            $items = array_slice(array_values(($section['items'])($userId, $locale)), 0, self::SECTION_MAX);
            if ($items !== []) {
                $out[] = ['key' => $key, 'label' => $section['label'], 'items' => $items];
            }
        }

        return $out;
    }

    /**
     * Kişinin bu dilde sitede görünen kayıtları, türe göre (yeniden eskiye, tür başına en çok 60): başlık, adres, görsel.
     *
     * @return array<string,list<array{type:string,id:int,title:string,url:string,image:?array}>>
     */
    private static function items(int $userId, string $locale): array
    {
        $out = [];
        $router = null;
        try {
            $router = Router::load(Paths::siteRoot());
        } catch (\Throwable) {
            // Derleme yok: adressiz.
        }
        foreach (array_filter(Types::all(), static fn (ContentType $type) => $type->memberEntry() !== null) as $type) {
            $route = SiteManifest::pageRoutes()[$type->recordKind()] ?? null;
            foreach (ContentRepository::owned($type->postType(), 'user', $userId, self::SECTION_MAX) as $record) {
                if ($record->status !== 'publish' || ! $type->visibleIn($record->data, $locale)) {
                    continue;
                }
                $item = $type->localize($record, $locale);
                $out[$type->name()][] = [
                    'type' => $type->name(),
                    'id' => $record->id,
                    'title' => (string) ($item['title'] ?? ''),
                    'url' => $router && is_string($route) && ($item['slug'] ?? '') !== '' ? (string) $router->url($route, $locale, (string) $item['slug']) : '',
                    'image' => $item['cover'] ?? $item['image'] ?? null,
                ];
            }
        }

        return $out;
    }

    /** @return list<array{code:string,label:string,url:string}> profilin sitenin dillerindeki adresleri */
    private static function alternates(string $username): array
    {
        $out = [];
        foreach (Languages::all() as $language) {
            if (in_array($language['code'], Locales::active(), true)) {
                $out[] = ['code' => (string) $language['code'], 'label' => (string) ($language['native'] ?? $language['code']), 'url' => self::url($username, (string) $language['code'])];
            }
        }

        return $out;
    }

    /** Site üyeliğinden taşınan kişinin eski kullanıcı adı → bugünkü adı (eski tablolar varsa). */
    private static function moved(string $username): ?string
    {
        if ($username === '' || ! Schema::hasTable('member_moves') || ! Schema::hasTable('members')) {
            return null;
        }
        $memberId = DB::table('members')->where('username', $username)->value('id');
        if ($memberId === null && Schema::hasTable('member_usernames')) {
            $memberId = DB::table('member_usernames')->where('username', $username)->value('member_id');
        }
        if ($memberId === null) {
            return null;
        }
        $current = DB::table('member_moves')->join('users', 'users.id', '=', 'member_moves.user_id')
            ->where('member_moves.member_id', (int) $memberId)->where('users.status', User::ACTIVE)->value('users.username');

        return is_string($current) && $current !== '' && $current !== $username ? $current : null;
    }
}

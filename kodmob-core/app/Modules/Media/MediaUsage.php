<?php

namespace App\Modules\Media;

use App\Core\Content\ContentLinks;
use App\Core\Content\PageCache;
use App\Core\Content\Types;
use App\Core\Http\MessageCatalog;
use App\Core\Settings\SettingsRegistry;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\Text;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Görsel nerede kullanılıyor: silmeden önce denetim, yetim görsel ("Kullanılmayanlar"), panelde görselin yerleri.
 *
 * - İçerik türlerinin kayıtları `content_links`'ten (Core\Content\ContentLinks; görsel alanları ve metindeki görseller,
 *   çöptekiler de): binlerce kayıtta da tek indeksli sorgu.
 * - Görsel ayarları (`SettingDefinition` `format: 'image'`: logo, varsayılan paylaşım görseli) burada.
 * - Öteki yerleri sahibi olan modül `boot()`'unda kaydeder (blog kapağı, SEO görseli, sayfa düzenleyicinin blokları):
 *   `used` bütün kullanılan kimlikler (az: yüzlerce), `where` bir görselin yerleri, `release` (isteğe bağlı) görsel
 *   silinince oradaki başvuruyu bırakır (varsayılana döner: ör. üyenin fotoğrafı baş harflere).
 *
 * Kullanılan görsel de silinebilir (`release`): görsel ayarları varsayılanına döner, kaynakların `release`'i çalışır,
 * içerik kayıtlarındaki kimlik kalır ve sayfada "resim yok" görseli gösterilir (Core\Content\MediaPayload::shown).
 */
final class MediaUsage
{
    /** @var array<string,array{used:Closure,where:Closure,release:?Closure}> */
    private static array $sources = [];

    /** Yeni açılış (AppServiceProvider): kaynakları modüllerin boot()'u yeniden yazar; kapanan modülünki kalmaz. */
    public static function reset(): void
    {
        self::$sources = [];
    }

    /**
     * @param  Closure():iterable<int>  $used
     * @param  Closure(int):list<array{source:string,title:string,url?:?string,trashed?:bool}>  $where
     * @param  (Closure(int):void)|null  $release
     */
    public static function register(string $name, Closure $used, Closure $where, ?Closure $release = null): void
    {
        self::$sources[$name] = ['used' => $used, 'where' => $where, 'release' => $release];
    }

    /**
     * Silinecek görselin başvurularını bırakır: görsel ayarları varsayılana, kaynakların `release`'i; görseli gösteren
     * sayfalar önbellekten düşer. Görselin kendisini silmez (MediaLibrary::delete).
     */
    public static function release(int $id): void
    {
        self::forgetPages($id);
        $settings = SettingsService::instance();
        foreach (self::settings() as $key => $value) {
            if ($value === $id) {
                $settings->reset($key);
            }
        }
        foreach (self::$sources as $source) {
            if ($source['release'] !== null) {
                ($source['release'])($id);
            }
        }
        PageCache::flush();
    }

    /**
     * Görselin kullanıldığı yerler (en çok 50 kayıt + öteki yerler). İçerik kaydında `type` ve `id` da: bağlantıyı
     * yüzey kurar (yönetimde düzenleyici, app'te düzenleyici ya da Kayıtlarım; 4c K80), `url` yönetiminki.
     *
     * @return list<array{source:string,title:string,url:?string,trashed:bool,type?:string,id?:int}>
     */
    public static function where(int $id): array
    {
        $out = [];
        foreach (ContentLinks::referrers(ContentLinks::MEDIA, $id) as $ref) {
            $type = Types::forPostType($ref['type']);
            $out[] = [
                'source' => $type ? MessageCatalog::text($type->labels()[1]) : $ref['type'],
                'title' => $ref['title'] !== '' ? $ref['title'] : '#'.$ref['id'],
                'url' => $type && ! $ref['trashed'] ? PanelUrl::to('editor', ['type' => $type->name(), 'id' => $ref['id']]) : null,
                'trashed' => $ref['trashed'],
            ] + ($type && ! $ref['trashed'] ? ['type' => $type->name(), 'id' => (int) $ref['id']] : []);
        }
        foreach (self::settings() as $key => $value) {
            if ($value === $id) {
                $definition = SettingsRegistry::get($key);
                $out[] = ['source' => 'Ayar', 'title' => (string) $definition?->label, 'url' => PanelUrl::to($definition?->scope() === 'system' ? 'settings' : 'projectSettings'), 'trashed' => false];
            }
        }
        foreach (self::$sources as $source) {
            foreach (($source['where'])($id) as $place) {
                $out[] = ['source' => (string) $place['source'], 'title' => Text::field((string) $place['title']), 'url' => $place['url'] ?? null, 'trashed' => (bool) ($place['trashed'] ?? false)];
            }
        }

        return $out;
    }

    public static function inUse(int $id): bool
    {
        return ContentLinks::counts(ContentLinks::MEDIA, [$id]) !== [] || isset(self::others()[$id]);
    }

    /**
     * Görsellerden kullanılanlar (panel listesindeki işaret).
     *
     * @param  list<int>  $ids
     * @return array<int,true>
     */
    public static function used(array $ids): array
    {
        $others = self::others();
        $out = array_map(static fn () => true, ContentLinks::counts(ContentLinks::MEDIA, $ids));
        foreach ($ids as $id) {
            if (isset($others[$id])) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /**
     * Kullanılmayan görselleri dosyalarıyla siler: `$age`'den eskiler (yeni yüklenip henüz kaydedilmemiş görsel
     * silinmesin), en çok `$limit`; `$scope` sorguyu daraltır (ör. üyelerin yüklemeleri).
     *
     * @param  (Closure(Builder):mixed)|null  $scope
     * @return array{deleted:int,remaining:int}
     */
    public static function purge(int $limit, ?Closure $scope = null, string $age = '-1 day'): array
    {
        $query = static function () use ($scope, $age): Builder {
            $query = self::unused(DB::table('media')->where('created_at', '<', Clock::later($age)));
            if ($scope) {
                $scope($query);
            }

            return $query;
        };
        $ids = $query()->orderBy('id')->limit($limit)->pluck('id')->map('intval')->all();
        foreach ($ids as $id) {
            MediaLibrary::delete($id);
        }

        return ['deleted' => count($ids), 'remaining' => $query()->count()];
    }

    /** Görselin göründüğü sayfalar önbellekten düşer (ara boyutları sonradan gelen görsel: MakeImageSizes). */
    public static function forgetPages(int $id): void
    {
        foreach (ContentLinks::referrers(ContentLinks::MEDIA, $id) as $ref) {
            if (! $ref['trashed'] && ($type = Types::forPostType($ref['type'])) !== null) {
                PageCache::content($type->name(), $type->recordKind().'.'.$ref['id']);
            }
        }
        // Blog, sayfa düzenleyici, SEO, ayar: hangi sayfada göründüğü bilinmez.
        if (isset(self::others()[$id])) {
            PageCache::flush();
        }
    }

    /** Sorguyu hiçbir yerde kullanılmayan görsellere daraltır (`media` tablosu). */
    public static function unused(Builder $query): Builder
    {
        return $query->whereNotIn('media.id', ContentLinks::usedQuery(ContentLinks::MEDIA))
            ->whereNotIn('media.id', array_keys(self::others()) ?: [0]);
    }

    /** @return array<int,true> içerik kayıtları dışında kullanılan görseller (ayarlar ve kaydedilen yerler) */
    private static function others(): array
    {
        $ids = array_fill_keys(array_values(self::settings()), true);
        foreach (self::$sources as $source) {
            foreach (($source['used'])() as $id) {
                if ((int) $id > 0) {
                    $ids[(int) $id] = true;
                }
            }
        }
        unset($ids[0]);

        return $ids;
    }

    /** @return array<string,int> görsel ayarları → seçili görsel */
    private static function settings(): array
    {
        $out = [];
        foreach (SettingsRegistry::all() as $key => $definition) {
            if ($definition->format === 'image' && ($id = (int) SettingsService::instance()->get($key)) > 0) {
                $out[$key] = $id;
            }
        }

        return $out;
    }
}

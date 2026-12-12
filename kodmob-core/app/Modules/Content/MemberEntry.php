<?php

namespace App\Modules\Content;

use App\Core\Content\ContentIndex;
use App\Core\Content\ContentRepository;
use App\Core\Content\ContentReviewed;
use App\Core\Content\ContentType;
use App\Core\Content\EditableContent;
use App\Core\Content\Fields;
use App\Core\Content\Locales;
use App\Core\Content\MediaPayload;
use App\Core\Content\Record;
use App\Core\Content\Types;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Translatable;
use App\Core\Security\Capability;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Core\Support\Text;
use App\Modules\Account\AppUrl;
use App\Modules\Auth\Models\User;
use App\Modules\Media\MediaLibrary;
use App\Modules\Media\MediaUsage;
use App\Modules\Notifications\NotificationService;
use App\Modules\Site\Render\Router;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Üyenin içerik girmesi (6.0, K69; 5.x'te Site üyeliğinin Kayıtlarım'ı): içerik türü `memberEntry()` ile açar (ilan,
 * gönderi, envanter). İçerik uçlarının ikinci stratejisi: türün yetkisi olmayan, "Kendi kayıtlarını girme"
 * (`km_submit_content`) yetkisi olan kişi aynı uçlarda (`v1/content/{tür}…`) bu kısa formla çalışır. Kişi yalnızca
 * kendi kaydını görür ve değiştirir; formu türün alanlarından (`member: false` olanlar ve başka kayda bağ, adres,
 * tablo, ikon hariç), tek dilde (istekteki `locale`, yoksa sitenin varsayılanı). Gönderilen kayıt onaya düşer
 * (`pending`; türün `review`'i ya da Üyelik › "Üye kayıtları onaydan geçsin"), onaysız türde doğrudan yayına girer.
 * Yayındaki kaydı düzenlemek onayı yeniler. Süresi dolan kayıt (`expired`) düzenlenip yeniden gönderilerek yenilenir.
 *
 * Sınırlar: e-postası ya da telefonu doğrulanmış kişi; tür başına yayında + bekleyen kayıt `limit`'i; görsel kotası
 * (Üyelik › "Üye başına görsel"); görsel alanında yalnızca kişinin kendi yüklediği görseller. Onay bildirimi türün
 * yetkisi olanlara.
 */
final class MemberEntry
{
    public const REVIEW = 'account.content_review';

    public const MEDIA_LIMIT = 'account.media_limit';

    /** Bu yolla yüklenen görselin kaynağı (`media.origin`): kullanılmayanı temizlik görevi siler. */
    public const ORIGIN = 'member';

    /** Kişiye kapalı alan türleri: başka kayda bağ (taslak kaydı da seçtirir), adres (başlıktan üretilir), tablo ve ikon seçicisi. */
    private const CLOSED = ['post', 'slug', 'rows', 'icon'];

    /** Tür başına varsayılan kayıt sınırı (türün `limit`'i yoksa). */
    private const LIMIT = 20;

    /** Kişi bu türde kısa formla mı çalışır: türün yetkisi yok, tür üye girişine açık, kişinin yetkisi var. */
    public static function opens(?User $user, EditableContent $type): bool
    {
        return $user !== null && $type instanceof ContentType && $type->memberEntry() !== null
            && ! $user->can($type->capability()) && $user->can(Capability::SUBMIT_CONTENT);
    }

    /** @return array<string,ContentType> API adı → kişinin girebildiği tür */
    public static function types(User $user): array
    {
        return array_filter(Types::all(), static fn (ContentType $type) => self::opens($user, $type));
    }

    /** İstekteki dil (geçerliyse), yoksa sitenin varsayılanı. */
    public static function locale(?string $locale): string
    {
        return Locales::valid($locale) ? (string) $locale : Locales::default();
    }

    /**
     * Kişinin form alanları.
     *
     * @return array{shared:array<string,array>,localized:array<string,array>}
     */
    public static function fields(ContentType $type): array
    {
        $open = static fn (array $field) => ($field['member'] ?? true) !== false && ! in_array($field['type'], self::CLOSED, true);

        return ['shared' => array_filter($type->shared(), $open), 'localized' => array_filter($type->localized(), $open)];
    }

    /** Türün kısa formu: alanlar (kategori seçenekleri o dilde), sınır, süre, onay. `entry` ön yüze formun türünü söyler. */
    public static function schema(User $user, ContentType $type, string $locale): array
    {
        $fields = self::fields($type);
        $schema = [];
        foreach ([...Fields::schema($fields['shared']), ...Fields::schema($fields['localized'])] as $field) {
            if ($field['type'] === 'terms') {
                $field['options'] = array_map(static fn (array $e) => ['value' => (string) $e['id'], 'label' => $e['title']],
                    ContentIndex::entries((string) ($field['postType'] ?? ''), $locale, 500));
            }
            $schema[] = array_diff_key($field, array_flip(['filter', 'member', 'postType', 'section', 'width']))
                + ['width' => $field['width'] ?? 'full'];
        }
        $entry = (array) $type->memberEntry();

        return [
            'entry' => true,
            'type' => $type->name(),
            'locale' => $locale,
            'labels' => ['plural' => $type->labels()[0], 'singular' => $type->labels()[1]],
            'fields' => $schema,
            'limit' => self::limit($type),
            'active' => ContentRepository::ownedActive($type->postType(), 'user', (int) $user->id),
            'days' => isset($entry['days']) ? (int) $entry['days'] : null,
            'review' => self::reviewed($type),
            'verified' => self::verified($user),
        ];
    }

    /** @return list<array> kişinin bu türdeki kayıtları (yeniden eskiye) */
    /** Kişinin kayıtları, sayfalı (yeniden eskiye; app'in "Kayıtlarım"ı). */
    public static function page(User $user, ContentType $type, string $locale, ListQuery $query): ListResult
    {
        $records = ContentRepository::owned($type->postType(), 'user', (int) $user->id, $query->perPage, $query->offset());
        MediaLibrary::prime(array_merge(...array_map(static fn (Record $r) => $type->imagesOf($r->data), $records ?: [])));

        return new ListResult(array_map(static fn (Record $record) => self::row($type, $record, $locale), $records), ContentRepository::ownedCount($type->postType(), 'user', (int) $user->id), $query);
    }

    public static function list(User $user, ContentType $type, string $locale): array
    {
        $records = ContentRepository::owned($type->postType(), 'user', (int) $user->id);
        MediaLibrary::prime(array_merge(...array_map(static fn (Record $r) => $type->imagesOf($r->data), $records ?: [])));

        return array_map(static fn (Record $record) => self::row($type, $record, $locale), $records);
    }

    /** Boş form: alanların boş değerleri. */
    public static function blank(ContentType $type): array
    {
        $fields = self::fields($type);

        return ['values' => array_map(static fn (array $field) => Fields::blank($field), $fields['shared'] + $fields['localized'])];
    }

    /** Düzenleme formu: kişinin alanlarının değerleri (dil alanları o dilde). */
    public static function item(User $user, ContentType $type, int $id, string $locale): array
    {
        $record = self::own($user, $type, $id);
        $fields = self::fields($type);
        $values = [];
        foreach ($fields['shared'] as $name => $field) {
            $values[$name] = self::expand($field, $record->data[$name] ?? Fields::blank($field));
        }
        foreach ($fields['localized'] as $name => $field) {
            $values[$name] = $record->data['i18n'][$locale][$name] ?? Fields::blank($field);
        }

        return self::row($type, $record, $locale) + ['values' => $values];
    }

    /**
     * Kaydeder (yeni ya da kişinin kaydı). `$input`: ['values' => [alan => değer], 'status' => 'publish' | 'draft'].
     * `publish` gönderir (onaylı türde `pending`), `draft` yayından kaldırır / taslakta tutar.
     */
    public static function save(User $user, ContentType $type, ?int $id, array $input, string $locale): array
    {
        if (! self::verified($user)) {
            throw new DomainException('km_member_unverified', 'Kayıt eklemek için önce e-posta adresinizi doğrulayın.', 403);
        }
        $record = $id ? self::own($user, $type, $id) : null;
        $submit = ($input['status'] ?? 'publish') !== 'draft';
        $status = $submit ? (self::reviewed($type) ? 'pending' : 'publish') : 'draft';
        $wasActive = $record !== null && in_array($record->status, ['publish', 'pending'], true);
        if ($submit && ! $wasActive && ContentRepository::ownedActive($type->postType(), 'user', (int) $user->id) >= self::limit($type)) {
            throw new DomainException('km_member_quota', MessageCatalog::format('En çok {count} kaydınız yayında ya da onay bekliyor olabilir. Eskilerden birini yayından kaldırın.', ['count' => self::limit($type)]), 422);
        }

        $values = (array) ($input['values'] ?? []);
        $fields = self::fields($type);
        $old = $record->data ?? [];
        // Kişinin göremediği alanlar ve öteki dillerin metinleri olduğu gibi kalır.
        $data = ['status' => $status, 'i18n' => (array) ($old['i18n'] ?? [])];
        foreach ($type->shared() as $name => $field) {
            $data[$name] = isset($fields['shared'][$name]) && array_key_exists($name, $values) ? $values[$name] : ($old[$name] ?? Fields::blank($field));
        }
        foreach ($fields['localized'] as $name => $field) {
            $data['i18n'][$locale][$name] = $values[$name] ?? Fields::blank($field);
        }
        $languages = $record ? $type->adminLocales($old) : [];
        $data['locales'] = array_map(static fn (array $l) => ['status' => $l['status']], $languages);
        $data['locales'][$locale] = ['status' => 'publish', 'current' => true];

        self::ownImages($user, $fields['shared'], $data, $old);
        $title = Text::stripTags((string) ($data['i18n'][$locale]['title'] ?? ''));
        self::fillAlts($user, $fields['shared'], $data, $title);

        $id = $type->save($record?->id, $data, $record ? null : ['user', (int) $user->id]);
        if ($record?->reviewNote !== null) {
            ContentRepository::update($id, $type->postType(), ['review_note' => null]);
        }
        if ($status === 'pending') {
            NotificationService::notifyCapable($type->capability(), 'content.pending',
                Translatable::of('Onay bekliyor: {title}', ['title' => $title !== '' ? $title : $type->labels()[1]]),
                sprintf('%s · %s', $type->labels()[1], (string) $user->display_name),
                AppUrl::content($type->name(), null, $id), 'warning', ['content_id' => $id]);
        }

        return self::row($type, $type->get($id), $locale);
    }

    /**
     * Onay ya da ret kaydın sahibine (ContentType::review → ContentReviewed; 4b2): kişisel bildirim, app'in zilinde;
     * bağlantı app'te türün listesi (Kayıtlarım), ret gerekçesi iletide. Sahibi kişi olmayan kayıt bildirim almaz.
     */
    public static function notifyOwner(ContentReviewed $event): void
    {
        $record = $event->record;
        if ($record->ownerType !== 'user' || ! $record->ownerId) {
            return;
        }
        $type = $event->type;
        $title = self::row($type, $record, Locales::default())['title'] ?: $type->labels()[1];
        $heading = $event->approved
            ? Translatable::of('Kaydınız yayında: {title}', ['title' => $title])
            : Translatable::of('Kaydınız yayına alınmadı: {title}', ['title' => $title]);
        (new NotificationService)->create($record->ownerId, 'content.reviewed', $heading, $event->approved ? '' : (string) $record->reviewNote,
            AppUrl::content($type->name()), $event->approved ? 'success' : 'warning', ['content_id' => $record->id]);
    }

    /** Kişinin kaydı çöpe (yönetim Silinenler'den geri alabilir; çöp boşalınca kalıcı silinir). */
    public static function delete(User $user, ContentType $type, int $id): void
    {
        self::own($user, $type, $id);
        $type->delete($id);
    }

    /** Kişinin görseli: kitaplığa (kotayla), alt metni verilen metin. */
    public static function upload(User $user, ?UploadedFile $file, string $alt): array
    {
        if (! self::verified($user)) {
            throw new DomainException('km_member_unverified', 'Görsel yüklemek için önce e-posta adresinizi doğrulayın.', 403);
        }
        $limit = max(0, SettingsService::instance()->int(self::MEDIA_LIMIT));
        if (DB::table('media')->where('user_id', $user->id)->count() >= $limit) {
            throw new DomainException('km_member_media_quota', MessageCatalog::format('En çok {count} görsel yükleyebilirsiniz. Kullanmadığınız kayıtları silin.', ['count' => $limit]), 422);
        }
        $id = (new MediaLibrary)->storeUpload($file, self::ORIGIN);
        DB::table('media')->where('id', $id)->update(['user_id' => $user->id]);
        $alt = mb_substr(Text::field($alt), 0, 200);
        if ($alt !== '') {
            MediaLibrary::saveAlts($id, array_fill_keys(Locales::all(), $alt));
        }
        MediaLibrary::forget($id);

        return MediaPayload::image($id, 'medium') ?? throw new DomainException('km_upload_failed', 'Dosya yüklenemedi. Tekrar deneyin.', 422);
    }

    /** Kısa formdan yüklenen, iki günden eski, hiçbir kayda bağlanmamış görseller (vazgeçilen form, boşalan çöp; kotayı tutmasın). */
    public static function orphans(): int
    {
        return MediaUsage::purge(1000, static fn ($q) => $q->where('origin', self::ORIGIN), '-2 days')['deleted'];
    }

    /** E-postası ya da telefonu doğrulanmış kişi. */
    private static function verified(User $user): bool
    {
        return $user->email_verified_at !== null || $user->phone_verified_at !== null;
    }

    /** Görsel alanlarında yalnızca kişinin yüklediği (ya da kayıtta zaten olan) görseller. */
    private static function ownImages(User $user, array $fields, array $data, array $old): void
    {
        $errors = [];
        foreach ($fields as $name => $field) {
            if (! in_array($field['type'], ['image', 'gallery'], true)) {
                continue;
            }
            $ids = array_filter(array_map(Fields::imageId(...), $field['type'] === 'image' ? [$data[$name]] : (array) $data[$name]));
            $known = array_map('intval', $field['type'] === 'image' ? [$old[$name] ?? 0] : (array) ($old[$name] ?? []));
            $foreign = array_diff($ids, $known);
            if ($foreign && DB::table('media')->whereIn('id', $foreign)->where('user_id', $user->id)->count() !== count(array_unique($foreign))) {
                $errors[$name] = 'Yalnızca kendi yüklediğiniz görselleri ekleyebilirsiniz.';
            }
        }
        if ($errors) {
            throw ValidationException::fields($errors);
        }
    }

    /** Kişinin alt metni boş görsellerine kaydın başlığı (görselsiz alt metin yönetimde kaydı durdurur). */
    private static function fillAlts(User $user, array $fields, array $data, string $title): void
    {
        if ($title === '') {
            return;
        }
        foreach ($fields as $name => $field) {
            if (! in_array($field['type'], ['image', 'gallery'], true)) {
                continue;
            }
            foreach (array_filter(array_map(Fields::imageId(...), $field['type'] === 'image' ? [$data[$name]] : (array) $data[$name])) as $id) {
                if (! MediaPayload::hasAlt($id) && DB::table('media')->where('id', $id)->where('user_id', $user->id)->exists()) {
                    MediaLibrary::saveAlts($id, array_fill_keys(Locales::all(), mb_substr($title, 0, 200)));
                }
            }
        }
    }

    private static function own(User $user, ContentType $type, int $id): Record
    {
        $record = $type->find($id);
        if ($record === null || ! $record->ownedBy('user', (int) $user->id)) {
            throw NotFoundException::message($type->labels()[1].' bulunamadı. Silinmiş olabilir.');
        }

        return $record;
    }

    /** Listedeki satır: durum, başlık, görsel, sitedeki adresi (yayındaysa), tarihler, ret gerekçesi. */
    private static function row(ContentType $type, Record $record, string $locale): array
    {
        $l = (array) ($record->data['i18n'][$locale] ?? []);
        $title = Text::stripTags((string) ($l['title'] ?? ''));
        if ($title === '') {
            foreach ((array) ($record->data['i18n'] ?? []) as $other) {
                $title = Text::stripTags((string) ($other['title'] ?? ''));
                if ($title !== '') {
                    break;
                }
            }
        }
        $image = $type->imagesOf($record->data)[0] ?? 0;

        return [
            'id' => $record->id,
            'status' => $record->status,
            'title' => $title,
            'image' => MediaPayload::shown((int) $image, 'medium', $locale),
            'url' => $record->status === 'publish' && $type->visibleIn($record->data, $locale) ? self::url($type, $locale, (string) ($l['slug'] ?? '')) : null,
            'created_at' => Clock::atom($record->createdAt),
            'published_at' => Clock::atom($record->publishedAt),
            'expires_at' => Clock::atom($record->expiresAt),
            'modified' => Clock::atom($record->updatedAt),
            'note' => $record->status === 'rejected' ? (string) $record->reviewNote : '',
        ];
    }

    /** Görsel alanı formda önizlemeli; öteki alanlar olduğu gibi. */
    private static function expand(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'image' => $value ? MediaPayload::image((int) $value, 'medium') : null,
            'gallery' => array_values(array_filter(array_map(static fn ($id) => MediaPayload::image((int) $id, 'medium'), (array) $value))),
            default => $value,
        };
    }

    private static function url(ContentType $type, string $locale, string $slug): ?string
    {
        $route = SiteManifest::pageRoutes()[$type->recordKind()] ?? null;
        if ($route === null || $slug === '') {
            return null;
        }
        try {
            return Router::load(Paths::siteRoot())?->url($route, $locale, $slug);
        } catch (Throwable) {
            return null;
        }
    }

    private static function limit(ContentType $type): int
    {
        return max(1, (int) ($type->memberEntry()['limit'] ?? self::LIMIT));
    }

    private static function reviewed(ContentType $type): bool
    {
        return (bool) ($type->memberEntry()['review'] ?? SettingsService::instance()->bool(self::REVIEW));
    }
}

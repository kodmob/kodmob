<?php

namespace App\Core\Content;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Http\MessageCatalog;
use App\Core\Search\Searchable;
use App\Core\Search\SearchQuery;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use App\Modules\Live\PulseFile;
use App\Modules\Media\MediaLibrary;
use Illuminate\Support\Facades\DB;

/**
 * Üç dilli içerik türü (projenin türleri: kodmob.com'da projeler, hizmetler, referanslar): `contents`
 * tablosunda tek JSON sütununda veri.
 *
 * Veri biçimi:
 *   [ ortak alanlar…, 'i18n' => [ 'tr' => [dil alanları…], 'en' => …, 'de' => … ],
 *     'locales' => [ 'tr' => ['status' => 'publish', 'source' => null], 'en' => ['status' => 'draft', 'source' => 'a1b2…'] ] ]
 * Yayın durumu `status` (publish | draft; kaydın tamamı), sıra `position`. Üyenin girdiği türde (`memberEntry()`) ayrıca
 * pending (onay bekliyor), rejected (reddedildi), expired (süresi doldu); sahip, yayın ve bitiş anı sütunlarda.
 *
 * Diller (done-coklu-dil-raporu.md §4.4, §6): `locales` kayda eklenmiş dillerdir; her dilin kendi
 * yayın durumu vardır. Bir kayıt bir dilde, kayıt yayındaysa, dil eklenmiş ve yayındaysa ve o
 * dilin "dolu" alanı (`localeKey()`, ör. başlık) varsa sitede görünür. Dil kaldırılınca
 * metinleri `i18n`'de saklanır; yeniden eklenince geri gelir. `source`: çevirinin dayandığı
 * kaynak dil metinlerinin özeti (Translations); tutmazsa çeviri "Güncellenmeli"dir.
 * `locales` olmayan eski veride diller dolu alanlardan çıkarılır.
 *
 * Alt sınıf alanlarını (`shared()`, `localized()`) ve ziyaretçi çıktısını
 * (`publicItem()`) tanımlar; kayıt, liste, sıralama, silme ve şema buradadır.
 */
abstract class ContentType implements EditableContent, OwnedContent, Searchable
{
    use ContentLanguages;
    use ContentSeo;
    use ContentTaxonomy;
    use ContentTransfer;

    /** Kaydın durumları; sitede yalnızca `publish` görünür. */
    public const STATUSES = ['publish', 'draft', 'pending', 'rejected', 'expired'];

    /** Kayıt türü (`contents.type`), ör. `km_project`. */
    abstract public function postType(): string;

    /** Panelde görünen ad: ['Projeler', 'Proje']. */
    abstract public function labels(): array;

    /** @return array<string,array> */
    abstract public function shared(): array;

    /** @return array<string,array> */
    abstract public function localized(): array;

    /** API adı: kayıt adının çoğulu (km_project → projects). Düzensiz çoğulda üzerine yazılır. */
    public function name(): string
    {
        return $this->recordKind().'s';
    }

    /** Ekleme ve düzenleme yetkisi (yetki listesine Types ekler). */
    /** Panel araması (Core\Search): başlıkta geçen kayıtlar. */
    public function searchRecords(string $term, int $limit): array
    {
        $rows = SearchQuery::anyLike(DB::table('contents')->where('type', $this->postType())->whereNull('deleted_at'), ['title'], $term)
            ->orderByDesc('updated_at')->limit($limit)->get(['id', 'title', 'status']);

        return $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'title' => (string) $r->title, 'subtitle' => MessageCatalog::text($this->labels()[1]), 'badge' => SearchQuery::statusBadge((string) $r->status),
        ])->all();
    }

    public function capability(): string
    {
        return 'km_manage_'.$this->name();
    }

    /**
     * Rol düzenleyicideki adı, isteğin dilinde (6.0, K41). Türkçe ek gerektiren tür üzerine yazar ("Projeleri
     * ekleme…"); onun İngilizcesi projenin `app/Project/messages.en.json`'unda.
     */
    public function capabilityLabel(): string
    {
        return MessageCatalog::format('{type} ekleme ve düzenleme', ['type' => MessageCatalog::text($this->labels()[0])]);
    }

    /**
     * Ziyaretçi çıktısı (bir dil). `$item`: ortak + o dilin alanları, görseller
     * `Fields::present` ile çevrilmiş; `id`, `order`, `date`, `modified`, `slugs` hazır.
     */
    abstract protected function publicItem(array $item, string $locale): array;

    /**
     * Site üyesi bu türde kayıt girebilir mi (ilan, gönderi, envanter): null ise girmez (yalnızca panel). Dizi:
     *
     *   'days'   => 30,   // yayında kalma süresi (gün); dolunca `expired`, üye yeniler. null: süresiz
     *   'limit'  => 20,   // üye başına yayında + onay bekleyen kayıt sayısı
     *   'review' => true, // panel onayı; verilmezse Üyelik ayarı (members.review)
     *
     * Üyenin formu türün alanlarından; alan tanımında `member: false` olan alan üyeye gösterilmez ve üye değiştiremez
     * (öne çıkan, panelin notu). `post`, `slug`, `rows` ve `icon` alanları üyeye kapalıdır (adres başlıktan üretilir).
     *
     * @return array{days?:int|null,limit?:int,review?:bool}|null
     */
    public function memberEntry(): ?array
    {
        return null;
    }

    /** Kaydın bir dilde yayında sayılması için dolu olması gereken dil alanı. */
    public function localeKey(): ?string
    {
        return 'title';
    }

    /** Panel listesinde başlık ve görsel olarak kullanılan alanlar. */
    protected function listTitle(array $data): string
    {
        foreach (Locales::all() as $locale) {
            $title = $data['i18n'][$locale]['title'] ?? '';
            if ($title !== '') {
                return $title;
            }
        }

        return '';
    }

    protected function listImage(array $data): int
    {
        return (int) ($data['cover'] ?? 0);
    }

    protected function listSubtitle(array $data): string
    {
        foreach (Locales::all() as $locale) {
            if (! empty($data['i18n'][$locale]['tagline'])) {
                return $data['i18n'][$locale]['tagline'];
            }
        }

        return '';
    }

    // ------------------------------------------------------------ okuma

    public function find(int $id): ?Record
    {
        return $id ? ContentRepository::find($id, $this->postType()) : null;
    }

    public function get(int $id): Record
    {
        return $this->find($id) ?? throw NotFoundException::message(MessageCatalog::format('{type} bulunamadı. Silinmiş olabilir.', ['type' => MessageCatalog::text($this->labels()[1])]));
    }

    /** @return list<Record> */
    public function records(bool $publishedOnly): array
    {
        return ContentRepository::all($this->postType(), $publishedOnly);
    }

    // ------------------------------------------------------------ panel

    /** Panel listesi, sayfalı (ContentList): süzgeç, arama, sıralama SQL'de; `$ownerId` kapsam politikası. */
    public function adminPage(ListQuery $query, ?int $ownerId = null): ListResult
    {
        return ContentList::page($this, $query, $ownerId, fn (array $records) => $this->listRows($records));
    }

    /** Panel listesi: hafif satırlar (bütün kayıtlar; sayfalı liste adminPage). */
    public function adminList(): array
    {
        return $this->listRows($this->records(false));
    }

    /** Panel listesi, yalnızca kişinin kayıtları (kapsam politikası, ContentScope). */
    public function adminListOf(int $userId): array
    {
        return $this->listRows(array_values(array_filter($this->records(false), static fn (Record $r) => $r->ownerType === 'user' && (int) $r->ownerId === $userId)));
    }

    /** Kaydın sahibi kişi (`owner_type = 'user'`); sahipsiz kayıt null. */
    public function ownerOf(int $id): ?int
    {
        $record = $this->find($id);

        return $record !== null && $record->ownerType === 'user' && $record->ownerId !== null ? (int) $record->ownerId : null;
    }

    /** Sahipsiz kaydın sahibi kişi olur (panelde ekleyen); sahibi olan kayıt değişmez. */
    public function claim(int $id, int $userId): void
    {
        $record = $this->find($id);
        if ($record !== null && $record->ownerType === null) {
            ContentRepository::update($id, $this->postType(), ['owner_type' => 'user', 'owner_id' => $userId]);
        }
    }

    /**
     * @param  list<Record>  $records
     * @return list<array>
     */
    private function listRows(array $records): array
    {
        MediaLibrary::prime(array_map(fn (Record $r) => $this->listImage($r->data), $records));
        $owners = $this->memberEntry() === null ? [] : Owners::names(array_values(array_filter(array_map(
            static fn (Record $r) => $r->ownerType !== null ? ['type' => $r->ownerType, 'id' => (int) $r->ownerId] : null, $records))));

        return array_map(function (Record $record) use ($owners) {
            $data = $record->data;
            $image = $this->listImage($data);

            return [
                'id' => $record->id,
                'status' => $record->status,
                'order' => $record->position,
                'title' => $this->listTitle($data) ?: '(Başlıksız)',
                'subtitle' => $this->listSubtitle($data),
                'image' => MediaPayload::shown((int) $image, 'thumbnail'),
                'locales' => array_keys($this->languages($data)),
                // Liste tablosunun dil sütunu: eklenmiş diller, durum ve eskime.
                'languages' => $this->languageStates($data),
                'featured' => ! empty($data['featured']),
                'modified' => Clock::atom($record->updatedAt),
            ] + ($this->memberEntry() === null ? [] : [
                'owner' => $record->ownerType !== null ? ($owners[$record->ownerType.':'.$record->ownerId] ?? '(silinmiş üye)') : '',
                'expires_at' => Clock::atom($record->expiresAt),
            ]);
        }, $records);
    }

    /** Panel düzenleme formu: bütün alanlar, görseller önizlemeli. */
    public function adminItem(int $id): array
    {
        $record = $this->get($id);

        return [
            'id' => $record->id,
            'status' => $record->status,
            'order' => $record->position,
            'modified' => Clock::atom($record->updatedAt),
            'locales' => $this->adminLocales($record->data),
        ] + ($this->memberEntry() === null ? [] : [
            'owner' => Owners::of($record),
            'published_at' => Clock::atom($record->publishedAt),
            'expires_at' => Clock::atom($record->expiresAt),
            'review_note' => (string) $record->reviewNote,
        ]) + (Types::page($this->recordKind()) === null ? [] : [
            // Kendi sayfası olan türde son 30 günün görüntülenmesi (ContentStats).
            'views' => ['days' => 30, 'total' => ContentStats::views([$record->id])[$record->id] ?? 0, 'daily' => array_values(ContentStats::daily($record->id))],
        ]) + $this->expandData($record->data);
    }

    /** Boş kayıt (yeni form). */
    public function blankItem(): array
    {
        $item = ['id' => 0, 'status' => 'draft', 'order' => 0, 'modified' => null, 'locales' => [Locales::default() => ['status' => 'publish', 'stale' => false]]];
        foreach ($this->shared() as $name => $field) {
            $item[$name] = Fields::expand($field, Fields::blank($field));
        }
        foreach (Locales::all() as $locale) {
            foreach ($this->localized() as $name => $field) {
                $item['i18n'][$locale][$name] = Fields::blank($field);
            }
        }

        return $item;
    }

    public function schema(): array
    {
        [$plural, $singular] = array_map(static fn ($label) => MessageCatalog::text($label), $this->labels());

        return [
            'type' => $this->postType(),
            'labels' => ['plural' => $plural, 'singular' => $singular],
            'locales' => Locales::labels(),
            'localeKey' => $this->localeKey(),
            'members' => $this->memberEntry() !== null,
            'shared' => Fields::schema($this->shared()),
            'localized' => Fields::schema($this->localized()),
        ];
    }

    /**
     * Kaydeder (yeni ya da mevcut). Hatalı alanlar `details.fields` ile döner
     * (`i18n.en.title` gibi yollarla). `$owner`: yeni kaydın sahibi (['member', kimlik]; Modules\Members\MemberContent).
     *
     * @param  array{0:string,1:int}|null  $owner
     */
    public function save(?int $id, array $input, ?array $owner = null): int
    {
        $record = $id ? $this->get($id) : null;
        $data = ['i18n' => []];
        $errors = [];

        foreach ($this->shared() as $name => $field) {
            $data[$name] = Fields::clean($field, $input[$name] ?? Fields::blank($field));
            if (! empty($field['required']) && Fields::isEmpty($data[$name])) {
                $errors[$name] = MessageCatalog::format('{label} gerekli.', ['label' => MessageCatalog::text($field['label'])]);
            }
        }
        foreach (Locales::all() as $locale) {
            $in = (array) ($input['i18n'][$locale] ?? []);
            foreach ($this->localized() as $name => $field) {
                $data['i18n'][$locale][$name] = Fields::clean($field, $in[$name] ?? Fields::blank($field));
            }
        }

        // Eklenmiş diller: her birinde dolu alan (başlık) gerekli.
        $languages = $this->cleanLanguages($input['locales'] ?? null, $record?->data, $data);
        $key = $this->localeKey();
        if (! $languages) {
            $errors['locales'] = 'En az bir dil ekleyin.';
        }
        foreach (array_keys($languages) as $code) {
            if ($key !== null && empty($data['i18n'][$code][$key])) {
                $errors['i18n.'.$code.'.'.$key] = sprintf('%s: %s gerekli.', Locales::labels()[$code] ?? $code, mb_strtolower($this->localized()[$key]['label']));
            }
        }
        $data['locales'] = $this->stampSources($languages, $data, $record?->data);
        $errors += Fields::missingAlts($this->shared(), $data);
        $errors += $this->validate($data, $record->id ?? 0);
        if ($errors) {
            throw ValidationException::fields($errors);
        }

        $data = $this->fillSlugs($data, $record->id ?? 0);
        $status = $this->statusOf((string) ($input['status'] ?? ''));
        $this->rememberSlugs($record->id ?? 0, $record->data ?? [], $data);
        $title = Text::stripTags($this->listTitle($data)) ?: $this->labels()[1];
        $columns = $this->lifecycle($record, $status);
        if ($record) {
            ContentRepository::update($record->id, $this->postType(), ['status' => $status, 'title' => $title, 'data' => $data] + $columns);
            $id = $record->id;
        } elseif ($owner !== null) {
            // Üyenin kaydı panelin sırasına girmez: sıra 0, aynı sırada yeniden eskiye (yayın anına göre).
            $id = ContentRepository::insert($this->postType(), $status, 0, $title, $data, null, $columns + ['owner_type' => $owner[0], 'owner_id' => $owner[1]]);
        } else {
            $id = ContentRepository::insert($this->postType(), $status, ContentRepository::nextPosition($this->postType()), $title, $data, null, $columns);
        }
        $this->changed($id);

        return $id;
    }

    /**
     * Panelin onayı: onay yayına alır (süre yeniden başlar), ret gerekçesiyle reddeder (gerekçe üyeye gösterilir).
     */
    public function review(int $id, bool $approve, string $note = ''): Record
    {
        $record = $this->get($id);
        $status = $approve ? 'publish' : 'rejected';
        $note = mb_substr(trim($note), 0, 500);
        ContentRepository::update($id, $this->postType(), ['status' => $status, 'review_note' => $approve || $note === '' ? null : $note]
            + $this->lifecycle($record, $status));
        $this->changed($id);
        $record = $this->get($id);
        event(new ContentReviewed($this, $record, $approve));

        return $record;
    }

    /** Girdideki durum: türün kabul ettiği durumlardan biri, yoksa taslak. */
    private function statusOf(string $status): string
    {
        $allowed = $this->memberEntry() === null ? ['publish', 'draft'] : self::STATUSES;

        return in_array($status, $allowed, true) ? $status : 'draft';
    }

    /**
     * Yayına giren kaydın yayın anı ve bitişi (üye türünün `days`'i); zaten yayındaysa değişmez.
     *
     * @return array<string,string|null>
     */
    private function lifecycle(?Record $record, string $status): array
    {
        if ($status !== 'publish' || $record?->status === 'publish') {
            return [];
        }
        $days = $this->memberEntry()['days'] ?? null;

        return ['published_at' => Clock::now(), 'expires_at' => $days ? Clock::later('+'.(int) $days.' days') : null];
    }

    public function delete(int $id): void
    {
        $this->get($id);
        ContentRepository::trash($id, $this->postType());
        $this->changed($id);
    }

    /**
     * Süresi dolan kayıtlar (ContentLifecycle durumlarını `expired` yaptı): sayfaları önbellekten düşer, sahiplerine
     * haber verilir (ContentExpired; Modules\Members dinler).
     *
     * @param  list<int>  $ids
     */
    public function expired(array $ids): void
    {
        foreach ($ids as $id) {
            $this->changed($id);
        }
        event(new ContentExpired($this->postType(), $ids));
    }

    /** Çöpten geri alır (Silinenler). */
    public function untrash(int $id): bool
    {
        $done = ContentRepository::untrash($id, $this->postType());
        if ($done) {
            $this->changed($id);
        }

        return $done;
    }

    /** Sürükle-bırak sıralaması: verilen sırayla 0, 1, 2… */
    public function reorder(array $ids): void
    {
        foreach (array_values(array_map(static fn ($id) => abs((int) $id), $ids)) as $order => $id) {
            if ($this->find($id)) {
                ContentRepository::update($id, $this->postType(), ['position' => $order]);
            }
        }
        $this->changed();
    }

    /** Türe özel ek doğrulama. @return array<string,string> */
    protected function validate(array $data, int $id): array
    {
        return [];
    }

    // ------------------------------------------------------------ ziyaretçi

    /**
     * Bir dilde yayındaki kayıtlar (sıralı); `$limit` verilirse yalnızca o sayfa (dil indeksinden, ContentIndex).
     * `$filter` ve `$sort`: listFilter().
     *
     * @param  array<string,mixed>  $filter
     * @return list<array>
     */
    public function publicList(string $locale, ?int $limit = null, int $offset = 0, array $filter = [], ?string $sort = null): array
    {
        $records = ContentRepository::many($this->postType(), ContentIndex::visibleIds($this->postType(), $locale, $limit, $offset, $this->listFilter($filter, $sort)));
        MediaLibrary::prime($this->imageIds($records));
        $items = [];
        foreach ($records as $record) {
            $item = $this->localize($record, $locale);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Bir dilde yayındaki kayıt sayısı (sayfalama).
     *
     * @param  array<string,mixed>  $filter  publicList gibi
     */
    public function publicCount(string $locale, array $filter = []): int
    {
        return ContentIndex::countVisible($this->postType(), $locale, $this->listFilter($filter));
    }

    // ------------------------------------------------------------ yardımcılar

    /** İşlem kaydı ve adres geçmişindeki tür adı: km_project → project. */
    public function recordKind(): string
    {
        return (string) preg_replace('/^km_/', '', $this->postType());
    }

    /**
     * Kayıt değişti: türün listesini gösteren sayfalar ve kaydın kendi sayfası önbellekten silinir (PageCache::content;
     * `$id` yoksa, ör. sıralama, yalnızca listeler), açık paneller haberdar edilir.
     */
    protected function changed(?int $id = null): void
    {
        PageCache::content($this->name(), $id !== null ? $this->recordKind().'.'.$id : null);
        PulseFile::touch('content');
    }

    private function expandData(array $data): array
    {
        $out = [];
        foreach ($this->shared() as $name => $field) {
            $out[$name] = Fields::expand($field, $data[$name] ?? Fields::blank($field));
        }
        foreach (Locales::all() as $locale) {
            foreach ($this->localized() as $name => $field) {
                $out['i18n'][$locale][$name] = $data['i18n'][$locale][$name] ?? Fields::blank($field);
            }
        }

        return $out;
    }
}

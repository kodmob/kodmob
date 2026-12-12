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
        $errors += $this->validate($data, $record?->id ?? 0);
        if ($errors) {
            throw ValidationException::fields($errors);
        }

        $data = $this->fillSlugs($data, $record?->id ?? 0);
        $status = $this->statusOf((string) ($input['status'] ?? ''));
        $this->rememberSlugs($record?->id ?? 0, $record?->data ?? [], $data);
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

    // ------------------------------------------------------------ yedek

    /** Yedek için ham kayıt: durum, sıra, tarih ve veri (görseller kimlik). */
    public function export(Record $record): array
    {
        return [
            'id' => $record->id,
            'status' => $record->status,
            'order' => $record->position,
            'date' => $record->createdAt,
            'data' => $record->data,
        ] + ($record->ownerType !== null || $record->publishedAt !== null || $record->expiresAt !== null ? [
            'owner' => Owners::export($record),
            'published_at' => $record->publishedAt,
            'expires_at' => $record->expiresAt,
        ] : []);
    }

    /**
     * Yedekten geri yükleme: alanlar temizlenir ama doğrulanmaz (eksik görsel
     * geri yüklemeyi durdurmasın). `$data` görsel kimlikleri bu sitedekilerdir.
     */
    public function restore(array $record, array $data): int
    {
        return $this->restoreInto(null, $record, $data);
    }

    /**
     * Geri yüklemenin aynısı, ama `$id` verilirse o kaydın üzerine yazar (aktarım: Modules\Content\Transfer; kayıt
     * aynı anahtarla hedefte varsa güncellenir, kimliği ve oluşturma tarihi kalır).
     */
    public function restoreInto(?int $id, array $record, array $data): int
    {
        $clean = ['i18n' => []];
        foreach ($this->shared() as $name => $field) {
            $clean[$name] = Fields::clean($field, $data[$name] ?? Fields::blank($field));
        }
        foreach (Locales::all() as $locale) {
            foreach ($this->localized() as $name => $field) {
                $clean['i18n'][$locale][$name] = Fields::clean($field, $data['i18n'][$locale][$name] ?? Fields::blank($field));
            }
        }
        // Dil durumları yedekte varsa korunur, yoksa (eski yedek) dolu alanlardan çıkarılır.
        $clean = $this->withLanguages($clean + (isset($data['locales']) && is_array($data['locales']) ? ['locales' => $data['locales']] : []));
        $clean = $this->fillSlugs($clean, $id ?? 0);
        $date = self::moment($record['date'] ?? null);
        // Sahip (üye) burada yazılmaz: Backup üyeler de geri yüklendikten sonra anahtarından eşler (Owners::find).
        $status = $this->statusOf((string) ($record['status'] ?? ''));
        if ($id !== null) {
            ContentRepository::update($id, $this->postType(), [
                'status' => $status,
                'position' => (int) ($record['order'] ?? 0),
                'title' => Text::stripTags($this->listTitle($clean)) ?: $this->labels()[1],
                'data' => $clean,
                'published_at' => self::moment($record['published_at'] ?? null) ?? ($status === 'publish' ? ($date ?? Clock::now()) : null),
                'expires_at' => self::moment($record['expires_at'] ?? null),
            ]);

            return $id;
        }

        return ContentRepository::insert(
            $this->postType(),
            $status,
            (int) ($record['order'] ?? 0),
            Text::stripTags($this->listTitle($clean)) ?: $this->labels()[1],
            $clean,
            $date,
            [
                'published_at' => self::moment($record['published_at'] ?? null) ?? ($status === 'publish' ? ($date ?? Clock::now()) : null),
                'expires_at' => self::moment($record['expires_at'] ?? null),
            ]
        );
    }

    private static function moment(mixed $value): ?string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return $time ? date('Y-m-d H:i:s', $time) : null;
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

    /**
     * Bu türün `post` alanıyla (`$field`) verilen kayda bağlanan kayıtları, her durumda (yeniden eskiye; çöptekiler
     * yok): "bu ilanın teklifleri", "bu kategorinin alt kategorileri". İndeks `content_links` (ContentLinks).
     *
     * @return list<Record>
     */
    public function linkedTo(string $field, int $id, int $limit = 100): array
    {
        return ContentRepository::many($this->postType(), ContentLinks::linkedTo($this->postType(), $field, $id, $limit));
    }

    /**
     * Bir kategori alanında kategori başına yayındaki kayıt sayısı (süzme hapları); üst kategori alt kategorilerinin
     * kayıtlarını da sayar (bir kayıt bir kez). `$filter`: öteki alanların seçimi.
     *
     * @param  array<string,mixed>  $filter
     * @return array<int,int> kategori kimliği → kayıt sayısı (kaydı olmayan kategori yok)
     */
    public function termCounts(string $locale, string $field, array $filter = []): array
    {
        $taxonomy = $this->taxonomyOf($field);
        $filter = $this->listFilter($filter);
        if ($taxonomy === null || $taxonomy->parentField() === null) {
            return $taxonomy === null ? [] : ContentIndex::termCounts($this->postType(), $locale, $field, $filter);
        }
        $records = ContentIndex::termRecords($this->postType(), $locale, $field, $filter);
        $ancestry = $taxonomy->ancestry();
        $out = [];
        foreach (array_keys($ancestry) as $term) {
            $ids = [];
            foreach ([$term, ...$taxonomy->descendantsOf($term, $ancestry)] as $member) {
                foreach ($records[$member] ?? [] as $id) {
                    $ids[$id] = true;
                }
            }
            if ($ids) {
                $out[$term] = count($ids);
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ kategori (taksonomi)
    // Kategori de bir içerik türüdür (adı, adresi, sırası, sayfası, çevirileri bu türden). Başka tür onu `terms`
    // alanıyla bağlar (Fields); hiyerarşi kategorinin `parentField()` alanındaki üst kategoriden.

    /** Üst kategori alanı (kendi türüne `post` alanı); hiyerarşisi olmayan türde null. */
    public function parentField(): ?string
    {
        return null;
    }

    /**
     * Kayıt → üst kategorileri (yakından uzağa), yayındaki kayıtlarla. Döngü (A'nın üstü B, B'nin üstü A) kırılır.
     *
     * @return array<int,list<int>>
     */
    public function ancestry(): array
    {
        $field = $this->parentField();
        $parents = [];
        foreach ($this->records(true) as $record) {
            $parents[$record->id] = $field !== null ? (int) ($record->data[$field] ?? 0) : 0;
        }
        $out = [];
        foreach (array_keys($parents) as $id) {
            $chain = [];
            for ($p = $parents[$id]; $p > 0 && isset($parents[$p]) && ! in_array($p, $chain, true) && $p !== $id; $p = $parents[$p]) {
                $chain[] = $p;
            }
            $out[$id] = $chain;
        }

        return $out;
    }

    /**
     * Kaydın bütün alt kategorileri (her derinlikte).
     *
     * @param  array<int,list<int>>|null  $ancestry  ancestry() (döngüde bir kez kurulup verilir)
     * @return list<int>
     */
    public function descendantsOf(int $id, ?array $ancestry = null): array
    {
        $out = [];
        foreach ($ancestry ?? $this->ancestry() as $term => $ancestors) {
            if (in_array($id, $ancestors, true)) {
                $out[] = $term;
            }
        }

        return $out;
    }

    /** Kategori alanının bağlandığı tür (`terms` alanı değilse null). */
    public function taxonomyOf(string $field): ?ContentType
    {
        $definition = $this->shared()[$field] ?? null;

        return ($definition['type'] ?? '') === 'terms' ? Types::forPostType((string) ($definition['postType'] ?? '')) : null;
    }

    /**
     * Filtre alanının (`filter: true`) değerleri: metin / seçim alanında değer → kayıt sayısı (il hapları), sayı
     * alanında en küçük / en büyük (fiyat aralığı; para kuruş). `$filter`: öteki alanların seçimi.
     *
     * @param  array<string,mixed>  $filter
     * @return array{values:array<string,int>,min:int|null,max:int|null}
     */
    public function valueStats(string $locale, string $field, array $filter = []): array
    {
        $column = $this->filterColumn($field);

        return $column === null ? ['values' => [], 'min' => null, 'max' => null] : ContentIndex::valueStats($this->postType(), $locale, $field, $column, $this->listFilter($filter));
    }

    /**
     * Ziyaretçi girdisinden süzme ve sıra (yalnızca türün alanları; bilinmeyen alan ve biçim atılır):
     *
     * - kategori alanı (`terms`): kategori kimliği ya da listesi; alt kategorileriyle, alan içinde biri;
     * - filtre alanı (`filter: true`): değer ya da liste (biri), ya da ['min' => …, 'max' => …] (aralık; para kuruş);
     * - `q`: arama metni; sözcüklerin hepsi kaydın o dildeki metninde (searchText; ön ek, aksansız);
     * - `$sort`: filtre alanının adı, azalan için başına `-` (ör. `-price`); çoklu seçim alanına göre sıralanmaz.
     *
     * Alanlar arasında hepsi geçerli.
     *
     * @param  array<string,mixed>  $filter
     */
    public function listFilter(array $filter = [], ?string $sort = null): ListFilter
    {
        $terms = [];
        $values = [];
        $words = [];
        foreach ($filter as $field => $wanted) {
            $field = (string) $field;
            if ($field === 'q') {
                // Arama (alan adı değil): sözcükler kaydın metninde (sunucu araması).
                $words = is_string($wanted) ? ContentIndex::words($wanted) : [];

                continue;
            }
            if (($taxonomy = $this->taxonomyOf($field)) !== null) {
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($wanted) ? $wanted : [$wanted]))));
                if ($ids === []) {
                    continue;
                }
                if ($taxonomy->parentField() !== null) {
                    $ancestry = $taxonomy->ancestry();
                    foreach ($ids as $id) {
                        array_push($ids, ...$taxonomy->descendantsOf($id, $ancestry));
                    }
                }
                $terms[$field] = array_slice(array_values(array_unique($ids)), 0, 500);
            } elseif (($column = $this->filterColumn($field)) !== null) {
                $cast = static fn ($v) => $column === 'num' ? (int) $v : mb_substr((string) $v, 0, 190);
                if (is_array($wanted) && (array_key_exists('min', $wanted) || array_key_exists('max', $wanted))) {
                    $range = ['column' => $column];
                    foreach (['min', 'max'] as $end) {
                        if (isset($wanted[$end]) && $wanted[$end] !== '' && is_scalar($wanted[$end])) {
                            $range[$end] = $cast($wanted[$end]);
                        }
                    }
                    if (count($range) > 1) {
                        $values[$field] = $range;
                    }
                } else {
                    $in = array_values(array_unique(array_map($cast, array_filter(is_array($wanted) ? $wanted : [$wanted], static fn ($v) => is_scalar($v) && $v !== ''))));
                    if ($in !== []) {
                        $values[$field] = ['column' => $column, 'in' => array_slice($in, 0, 100)];
                    }
                }
            }
        }
        $order = null;
        if ($sort !== null && $sort !== '') {
            $name = ltrim($sort, '-');
            $column = $this->filterColumn($name);
            if ($column !== null && ($this->shared()[$name]['type'] ?? '') !== 'multiselect') {
                $order = ['field' => $name, 'column' => $column, 'desc' => str_starts_with($sort, '-')];
            }
        }

        return new ListFilter($terms, $values, $order, $words);
    }

    /** Filtre alanının indeks sütunu (num | str); filtre alanı değilse null. */
    public function filterColumn(string $field): ?string
    {
        $definition = $this->shared()[$field] ?? null;

        return ! empty($definition['filter']) ? (ContentIndex::COLUMNS[$definition['type']] ?? null) : null;
    }

    /** Dile göre tek kayıt; o dilde yayında değilse null. */
    public function localize(Record $record, string $locale): ?array
    {
        $data = $record->data;
        if (! $this->visibleIn($data, $locale)) {
            return null;
        }
        $l = $data['i18n'][$locale] ?? [];
        $item = [
            'id' => $record->id,
            'order' => $record->position,
            'date' => Clock::atom($record->createdAt),
            'modified' => Clock::atom($record->updatedAt),
            'slugs' => $this->slugs($data),
        ];
        foreach ($this->shared() as $name => $field) {
            $item[$name] = Fields::present($field, $data[$name] ?? Fields::blank($field), $locale);
        }
        foreach ($this->localized() as $name => $field) {
            $item[$name] = Fields::present($field, $l[$name] ?? Fields::blank($field), $locale);
        }

        return $this->publicItem($item, $locale);
    }

    /** Dil → adres (slug alanı olan türlerde; yalnızca kaydın görünür olduğu diller). */
    public function slugs(array $data): array
    {
        if (! isset($this->localized()['slug'])) {
            return [];
        }
        $out = [];
        foreach (Locales::all() as $locale) {
            $slug = (string) ($data['i18n'][$locale]['slug'] ?? '');
            if ($slug !== '' && $this->visibleIn($data, $locale)) {
                $out[$locale] = $slug;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ diller

    /**
     * Aktarım anahtarı (Modules\Content\Transfer): iki sitede aynı kaydı bulan, kimlikten bağımsız değer. Boşsa
     * varsayılan dildeki adres (yoksa başlık). Varsayılan dilde adresi olmayan kayıtlar (ör. yalnızca İngilizce
     * sayfalar) kendi doğal anahtarını verir.
     *
     * @param  array<string,mixed>  $data  kaydın verisi (i18n, paylaşılan alanlar)
     */
    public function transferKey(array $data): string
    {
        return '';
    }

    /**
     * Aktarımda hedefe ait kalan alanlar (Modules\Content\Transfer): karşılaştırmaya girmez, hedefte var olan kayıtta
     * hedefin değeri korunur, yeni kayıt `transferDefaults()`'la girer. `status` kaydın yayın durumu, diğerleri ortak
     * alan adları (ör. yerelde denenen yayın canlıya taşınmasın: `['status', 'queued']`).
     *
     * @return list<string>
     */
    public function transferKeeps(): array
    {
        return [];
    }

    /**
     * Aktarımla gelen yeni kaydın `transferKeeps()` alanlarındaki başlangıç değeri (ör. `['status' => 'draft']`); verilmeyen
     * dosyadaki değeri alır.
     *
     * @return array<string,mixed>
     */
    public function transferDefaults(): array
    {
        return [];
    }

    /** İşlem kaydı ve adres geçmişindeki tür adı: km_project → project. */
    public function recordKind(): string
    {
        return (string) preg_replace('/^km_/', '', $this->postType());
    }

    /**
     * Kayda eklenmiş diller (kayıt sırasıyla): kod → ['status' => publish|draft, 'source' => özet|null].
     * Eski veride (`locales` yok) dolu dillerden çıkarılır; dil alanı olmayan türde hiç dolu dil
     * yoksa bütün diller sayılır (ör. yalnızca logosu olan referans).
     */
    public function languages(array $data): array
    {
        $out = [];
        if (isset($data['locales']) && is_array($data['locales'])) {
            foreach (Locales::all() as $code) {
                $l = $data['locales'][$code] ?? null;
                if (is_array($l)) {
                    $out[$code] = ['status' => ($l['status'] ?? '') === 'draft' ? 'draft' : 'publish', 'source' => isset($l['source']) && is_string($l['source']) ? $l['source'] : null];
                }
            }

            return $out;
        }
        $key = $this->localeKey();
        foreach (Locales::all() as $code) {
            $l = (array) ($data['i18n'][$code] ?? []);
            if ($key !== null ? ! empty($l[$key]) : Translations::filled($l)) {
                $out[$code] = ['status' => 'publish', 'source' => null];
            }
        }
        if (! $out && $key === null) {
            foreach (Locales::all() as $code) {
                $out[$code] = ['status' => 'publish', 'source' => null];
            }
        }

        return $out;
    }

    /** `locales` yoksa ekler (kaynak özetleriyle; eskimiş sayılmaz). Göç ve yedekten geri yükleme için. */
    public function withLanguages(array $data): array
    {
        $languages = $this->languages($data);
        $source = $this->sourceLocale($languages);
        foreach ($languages as $code => &$language) {
            $language['source'] = $code === $source ? null : ($language['source'] ?? $this->sourceHash($data, (string) $source));
        }
        unset($language);
        $data['locales'] = $languages;

        return $data;
    }

    /** Kaynak dil: varsayılan dil eklenmişse o, değilse ilk eklenen. */
    public function sourceLocale(array $languages): ?string
    {
        $default = Locales::default();

        return isset($languages[$default]) ? $default : (array_key_first($languages) ?? null);
    }

    /** Bir dilin metinlerinin özeti (adres hariç). */
    public function sourceHash(array $data, string $code): string
    {
        return Translations::hash(Translations::texts($this->localized(), (array) ($data['i18n'][$code] ?? [])));
    }

    /** Kayıt bu dilde sitede görünür mü (kaydın kendi yayın durumu ayrıca denetlenir). */
    public function visibleIn(array $data, string $locale): bool
    {
        $language = $this->languages($data)[$locale] ?? null;
        if ($language === null || $language['status'] !== 'publish') {
            return false;
        }
        $key = $this->localeKey();

        return $key === null || ! empty($data['i18n'][$locale][$key]);
    }

    /** Panel formu: kod → ['status', 'stale']. */
    public function adminLocales(array $data): array
    {
        $out = [];
        foreach ($this->languageStates($data) as $state) {
            $out[$state['code']] = ['status' => $state['status'], 'stale' => $state['stale']];
        }

        return $out;
    }

    /** @return list<array{code:string,status:string,stale:bool,source:bool}> */
    public function languageStates(array $data): array
    {
        $languages = $this->languages($data);
        $source = $this->sourceLocale($languages);
        $current = $source !== null ? $this->sourceHash($data, $source) : null;
        $out = [];
        foreach ($languages as $code => $language) {
            $out[] = [
                'code' => $code,
                'status' => $language['status'],
                'source' => $code === $source,
                'stale' => $code !== $source && $language['source'] !== null && $language['source'] !== $current,
            ];
        }

        return $out;
    }

    /**
     * Formdan gelen diller: yalnızca kayıtlı diller; durum publish|draft. Gelmezse (eski istemci)
     * önceki diller, o da yoksa dolu diller. `current: true` = "Güncel say" (özet yenilenir).
     */
    private function cleanLanguages(mixed $input, ?array $old, array $data): array
    {
        if (! is_array($input)) {
            // Yeni kayıtta dil bilgisi yoksa varsayılan dil: eksik başlık o dilin alanında gösterilir.
            return $old !== null ? $this->languages($old) : ($this->languages($data) ?: [Locales::default() => ['status' => 'publish', 'source' => null]]);
        }
        $out = [];
        foreach (Locales::all() as $code) {
            $l = $input[$code] ?? null;
            if (is_array($l)) {
                $out[$code] = ['status' => ($l['status'] ?? '') === 'draft' ? 'draft' : 'publish', 'current' => ! empty($l['current'])];
            }
        }

        return $out;
    }

    /**
     * Kaynak özetleri: kaynak dilin özeti yok; çeviri yeni eklendiyse, metni değiştiyse ya da
     * "Güncel say" denildiyse bugünkü kaynak özeti yazılır; yoksa önceki özet kalır.
     */
    private function stampSources(array $languages, array $data, ?array $old): array
    {
        $source = $this->sourceLocale($languages);
        $current = $source !== null ? $this->sourceHash($data, $source) : null;
        $before = $old !== null ? $this->languages($old) : [];
        $out = [];
        foreach ($languages as $code => $language) {
            $stamp = null;
            if ($code !== $source) {
                $changed = $old === null || ! isset($before[$code]) || $this->sourceHash($data, $code) !== $this->sourceHash($old, $code);
                $stamp = $changed || ! empty($language['current']) || ($before[$code]['source'] ?? null) === null ? $current : $before[$code]['source'];
            }
            $out[$code] = ['status' => $language['status'], 'source' => $stamp];
        }

        return $out;
    }

    /**
     * Metinlerdeki bağlantıları değiştirir (Seo\Services\LinkChecker). Bağlantı düzeltmesi çeviriyi
     * eskitmez: kaynağa göre güncel olan diller güncel kalır.
     *
     * @param  array<string,string>  $map  eski href → yeni href
     */
    public function replaceLinks(int $id, array $map): bool
    {
        $record = $this->find($id);
        if ($record === null) {
            return false;
        }
        $data = $record->data;
        $source = $this->sourceLocale($this->languages($data));
        $before = $source !== null ? $this->sourceHash($data, $source) : null;
        $changed = false;
        foreach ((array) ($data['i18n'] ?? []) as $code => $values) {
            array_walk_recursive($values, static function (&$value) use ($map, &$changed) {
                if (is_string($value) && ($swapped = Translations::swapLinks($value, $map)) !== $value) {
                    $value = $swapped;
                    $changed = true;
                }
            });
            $data['i18n'][$code] = $values;
        }
        if (! $changed) {
            return false;
        }
        if ($source !== null && isset($data['locales'])) {
            $after = $this->sourceHash($data, $source);
            foreach ($data['locales'] as $code => $state) {
                if (($state['source'] ?? null) === $before) {
                    $data['locales'][$code]['source'] = $after;
                }
            }
        }
        ContentRepository::update($id, $this->postType(), ['data' => $data]);
        $this->changed($id);

        return true;
    }

    /** Adresi değişen dillerin eski adresi geçmişe yazılır (sitede 301); yeni adres geçmişten düşer. */
    private function rememberSlugs(int $id, array $old, array $new): void
    {
        if (! isset($this->localized()['slug'])) {
            return;
        }
        foreach (Locales::all() as $code) {
            $before = (string) ($old['i18n'][$code]['slug'] ?? '');
            $after = (string) ($new['i18n'][$code]['slug'] ?? '');
            if ($after !== '') {
                SlugHistory::forget($this->recordKind(), $code, $after);
            }
            if ($before !== '' && $before !== $after) {
                SlugHistory::remember($this->recordKind(), $code, $before, $id);
            }
        }
    }

    /** Adres (slug) ile kayıt; yalnızca yayındakiler. */
    public function findBySlug(string $slug, string $locale): ?Record
    {
        $id = $slug !== '' ? ContentIndex::idBySlug($this->postType(), $locale, $slug) : null;

        return $id !== null ? $this->find($id) : null;
    }

    // ------------------------------------------------------------ kayıt sayfası (Types::paged)
    // Türün kendi sayfası varsa (sitenin rotasında `dynamic: '<kayıt adı>'`) çatı bunları kullanır.
    // `$entry` ziyaretçi çıktısıdır (publicItem); tür kendi alanlarına göre üzerine yazar.

    /**
     * Arama motoru varsayılanları (SEO modülünde düzenleme yoksa): başlık ve açıklama.
     *
     * @return array{title:string,description:string}
     */
    public function seoDefaults(array $entry): array
    {
        return ['title' => (string) ($entry['title'] ?? ''), 'description' => (string) ($entry['summary'] ?? '')];
    }

    /** SEO analizinin okuduğu metin (SEO > İçerik puanı). */
    public function seoText(array $entry): string
    {
        return trim((string) ($entry['summary'] ?? '').' '.Text::stripTags((string) ($entry['body'] ?? '')));
    }

    /**
     * Kayıt sayfasının yapısal verisi (schema.org); boş alanlar sonra atılır.
     *
     * @param  array{url:string,description:string,image:string,locale:string,organization:string}  $page
     */
    public function structuredData(array $entry, array $page): array
    {
        return [
            '@type' => 'CreativeWork',
            'name' => $entry['title'] ?? '',
            'description' => $page['description'],
            'url' => $page['url'],
            'inLanguage' => $page['locale'],
            'image' => $page['image'] ?: null,
            'dateCreated' => $entry['date'] ?? null,
            'dateModified' => $entry['modified'] ?? null,
            'creator' => ['@id' => $page['organization']],
        ];
    }

    /**
     * llms-full.txt: kaydın başlığı ve düz metin paragrafları.
     *
     * @return array{title:string,paragraphs:list<string>}
     */
    public function llmsText(array $entry): array
    {
        return [
            'title' => (string) ($entry['title'] ?? ''),
            'paragraphs' => array_values(array_filter([(string) ($entry['summary'] ?? ''), Text::stripTags((string) ($entry['body'] ?? ''))])),
        ];
    }

    /**
     * Site içi aramanın kaydı: adres parçası, başlık, metin.
     *
     * @return array{slug:string,title:string,text:string}
     */
    /**
     * Kaydın bir dildeki aranacak metni (sunucu araması; ContentIndex sadeleştirip `content_locales.search`'e yazar):
     * o dilin metin alanları ve ortak metin / seçim alanları (seçimin etiketi: "Konya"). Tür daraltabilir ya da
     * genişletebilir.
     */
    public function searchText(array $data, string $locale): string
    {
        $parts = [];
        foreach ($this->localized() as $name => $field) {
            $value = $data['i18n'][$locale][$name] ?? null;
            if (in_array($field['type'], ['text', 'textarea', 'html', 'list'], true)) {
                $parts[] = is_array($value) ? implode(' ', $value) : Text::stripTags((string) $value);
            }
        }
        foreach ($this->shared() as $name => $field) {
            $value = $data[$name] ?? null;
            if (in_array($field['type'], ['text', 'textarea'], true)) {
                $parts[] = (string) $value;
            } elseif (in_array($field['type'], ['select', 'multiselect'], true)) {
                foreach ((array) $value as $one) {
                    $parts[] = (string) ($field['options'][$one] ?? $one);
                }
            }
        }

        return implode(' ', array_filter($parts, static fn ($p) => $p !== ''));
    }

    public function searchItem(array $entry): array
    {
        return ['slug' => (string) ($entry['slug'] ?? ''), 'title' => (string) ($entry['title'] ?? ''), 'text' => (string) ($entry['summary'] ?? '')];
    }

    // ------------------------------------------------------------ yardımcılar

    /**
     * Kayıt değişti: türün listesini gösteren sayfalar ve kaydın kendi sayfası önbellekten silinir (PageCache::content;
     * `$id` yoksa, ör. sıralama, yalnızca listeler), açık paneller haberdar edilir.
     */
    protected function changed(?int $id = null): void
    {
        PageCache::content($this->name(), $id !== null ? $this->recordKind().'.'.$id : null);
        PulseFile::touch('content');
    }

    /** @param list<Record> $records @return list<int> */
    private function imageIds(array $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            array_push($ids, ...$this->imagesOf($record->data));
        }

        return $ids;
    }

    /**
     * Kaydın ortak görsel alanlarındaki görseller (alan sırasıyla; ör. kapak, galeri): site haritası.
     *
     * @return list<int>
     */
    public function imagesOf(array $data): array
    {
        $ids = [];
        foreach ($this->shared() as $name => $field) {
            if ($field['type'] === 'image') {
                $ids[] = (int) ($data[$name] ?? 0);
            } elseif ($field['type'] === 'gallery') {
                array_push($ids, ...array_map('intval', (array) ($data[$name] ?? [])));
            }
        }

        return $ids;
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

    /**
     * Boş adresleri kaynak alandan (ör. başlık) üretir; aynı dilde aynı adres başka (çöpte olmayan) kayıtta
     * varsa sonuna -2, -3… ekler (dil indeksinden).
     */
    private function fillSlugs(array $data, int $id): array
    {
        $fields = $this->localized();
        if (! isset($fields['slug'])) {
            return $data;
        }
        $from = $fields['slug']['from'] ?? 'title';
        foreach (Locales::all() as $locale) {
            $l = &$data['i18n'][$locale];
            if (($l[$from] ?? '') === '') {
                $l['slug'] = $l['slug'] ?? '';
                unset($l);

                continue;
            }
            $base = ($l['slug'] ?? '') !== '' ? $l['slug'] : Text::slug($l[$from]);
            $slug = $base;
            for ($n = 2; ContentIndex::slugTaken($this->postType(), $locale, $slug, $id); $n++) {
                $slug = $base.'-'.$n;
            }
            $l['slug'] = $slug;
            unset($l);
        }

        return $data;
    }
}

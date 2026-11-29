<?php

namespace App\Modules\Content\Transfer;

use App\Core\Content\ContentRepository;
use App\Core\Content\ContentType;
use App\Core\Content\Types;
use App\Core\Support\Text;
use App\Modules\Seo\Services\SeoMeta;

/**
 * Bir içerik türünün kayıtları. Anahtar: **varsayılan dildeki adres** (`slug`); adresi olmayan türde başlıktan
 * türetilen adres. Görseller, başka kayda bağlar (`post`, `terms`), gövdedeki görseller ve kayıt SEO'su (kendi sayfası
 * olan türde) taşınabilir biçimde. Aynı türe bağlanan alanlar (üst kategori) bütün kayıtlar yazıldıktan sonra çözülür.
 */
final class ContentUnit extends Unit
{
    /** @var array<int,array<string,mixed>> kimlik → çözülemeyen kendi-tür bağları (alan → taşınabilir değer) */
    private array $pending = [];

    public function __construct(private readonly ContentType $type, private readonly string $name) {}

    public function key(): string
    {
        return 'content:'.$this->name;
    }

    public function label(): string
    {
        return (string) $this->type->labels()[0];
    }

    public function group(): string
    {
        return 'content';
    }

    /** Kaydın iki sitede aynı olan anahtarı. */
    public static function keyOf(ContentType $type, array $data, int $id): string
    {
        // Türün kendi doğal anahtarı (ContentType::transferKey; ör. hizmet + yer).
        if (($own = $type->transferKey($data)) !== '') {
            return $own;
        }
        $locale = Context::defaultLocale();
        $slug = (string) ($data['i18n'][$locale]['slug'] ?? $data['slug'] ?? '');
        if ($slug === '') {
            $slug = Text::slug((string) ($data['i18n'][$locale]['title'] ?? $data['title'] ?? $data['name'] ?? ''));
        }

        return $slug !== '' ? $slug : 'id-'.$id;
    }

    public function rows(Context $ctx): array
    {
        $kind = $this->type->recordKind();
        $paged = isset(Types::paged()[$kind]);
        $rows = [];
        foreach ($this->type->records(false) as $record) {
            $item = $this->type->export($record);
            $row = [
                'status' => $item['status'],
                'order' => $item['order'],
                'date' => $item['date'],
                'published_at' => $item['published_at'] ?? null,
                'expires_at' => $item['expires_at'] ?? null,
                'data' => $this->portable($item['data'], $ctx),
                '_updated' => $record->updatedAt,
            ];
            if ($paged && ($seo = SeoMeta::export($kind, $record->id))) {
                $seo['image_id'] = $ctx->mediaRef((int) $seo['image_id']);
                $row['seo'] = $seo;
            }
            $rows[self::keyOf($this->type, $record->data, $record->id)] = $row;
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        [$data, $own] = $this->restorePortable((array) ($row['data'] ?? []), $ctx);
        $current = $exists ? ($ctx->idsOf($this->type)[$key] ?? null) : null;
        // Hedefe ait alanlar (ContentType::transferKeeps): var olan kayıtta hedefinki, yenide türün başlangıç değeri.
        $keeps = $this->type->transferKeeps();
        $target = $current !== null ? ContentRepository::find($current, $this->type->postType()) : null;
        $defaults = $this->type->transferDefaults();
        foreach ($keeps as $name) {
            $has = $target !== null || array_key_exists($name, $defaults);
            $value = $target !== null ? ($name === 'status' ? $target->status : ($target->data[$name] ?? null)) : ($defaults[$name] ?? null);
            if (! $has) {
                continue;
            }
            if ($name === 'status') {
                $row['status'] = $value;
                // Durumu hedefte belirlenen kaydın yayın anı da hedefinki (yeni taslakta yok).
                $row['published_at'] = $target?->publishedAt;
            } else {
                $data[$name] = $value;
            }
        }
        $id = $this->type->restoreInto($current, $row, $data);
        $ctx->remember($this->type, $key, $id);
        if ($own) {
            $this->pending[$id] = $own;
        }
        if (isset($row['seo']) && is_array($row['seo'])) {
            $seo = $row['seo'];
            $image = $ctx->mediaId((string) ($seo['image_id'] ?? ''));
            SeoMeta::import($this->type->recordKind(), $id, ['image_id' => $image] + $seo, [$image => $image]);
        }
    }

    /** Hedefe ait alanlar (ContentType::transferKeeps) "değişti" saydırmaz. */
    public function comparable(array $row): array
    {
        $row = parent::comparable($row);
        foreach ($this->type->transferKeeps() as $name) {
            if ($name === 'status') {
                unset($row['status'], $row['published_at']);
            } else {
                unset($row['data'][$name]);
            }
        }

        return $row;
    }

    /** Aynı türe bağlanan alanlar: bütün kayıtlar yazıldı, şimdi çözülür. */
    public function finish(Context $ctx): void
    {
        foreach ($this->pending as $id => $fields) {
            $record = ContentRepository::find($id, $this->type->postType());
            if (! $record) {
                continue;
            }
            $data = $record->data;
            foreach ($fields as $name => $value) {
                $data[$name] = is_array($value)
                    ? array_values(array_filter(array_map(static fn ($ref) => $ctx->contentId((string) $ref), $value)))
                    : $ctx->contentId((string) $value);
            }
            if ($data !== $record->data) {
                ContentRepository::update($id, $this->type->postType(), ['data' => $data]);
            }
        }
        $this->pending = [];
    }

    /** Kimlikler → dosya adı / `tür:anahtar`; gövdedeki görseller işaretli. */
    private function portable(array $data, Context $ctx): array
    {
        foreach ($this->type->shared() as $name => $field) {
            $data[$name] = $this->portableValue($field, $data[$name] ?? null, $ctx);
        }
        foreach ((array) ($data['i18n'] ?? []) as $locale => $values) {
            foreach ($this->type->localized() as $name => $field) {
                if (($field['type'] ?? '') === 'html' && isset($values[$name])) {
                    $data['i18n'][$locale][$name] = $ctx->portableHtml((string) $values[$name]);
                }
            }
        }

        return $data;
    }

    private function portableValue(array $field, mixed $value, Context $ctx): mixed
    {
        return match ($field['type'] ?? '') {
            'image' => $ctx->mediaRef((int) $value),
            'gallery' => array_values(array_filter(array_map(static fn ($id) => $ctx->mediaRef((int) $id), (array) $value))),
            'post' => $ctx->contentRef((string) ($field['postType'] ?? ''), (int) $value),
            'terms' => array_values(array_filter(array_map(static fn ($id) => $ctx->contentRef((string) ($field['postType'] ?? ''), (int) $id), (array) $value))),
            'html' => $ctx->portableHtml((string) $value),
            default => $value,
        };
    }

    /**
     * Taşınabilir → bu sitenin kimlikleri.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>} veri, çözülemeyen kendi-tür bağları
     */
    private function restorePortable(array $data, Context $ctx): array
    {
        $own = [];
        foreach ($this->type->shared() as $name => $field) {
            $value = $data[$name] ?? null;
            $selfLink = in_array($field['type'] ?? '', ['post', 'terms'], true) && Context::typeOf((string) ($field['postType'] ?? '')) === $this->type;
            $data[$name] = match ($field['type'] ?? '') {
                'image' => $ctx->mediaId((string) $value),
                'gallery' => array_values(array_filter(array_map(static fn ($ref) => $ctx->mediaId((string) $ref), (array) $value))),
                'post' => $ctx->contentId((string) $value),
                'terms' => array_values(array_filter(array_map(static fn ($ref) => $ctx->contentId((string) $ref), (array) $value))),
                'html' => $ctx->restoreHtml((string) $value),
                default => $value,
            };
            if ($selfLink && $value) {
                $own[$name] = $value;
            }
        }
        foreach ((array) ($data['i18n'] ?? []) as $locale => $values) {
            foreach ($this->type->localized() as $name => $field) {
                if (($field['type'] ?? '') === 'html' && isset($values[$name])) {
                    $data['i18n'][$locale][$name] = $ctx->restoreHtml((string) $values[$name]);
                }
            }
        }

        return [$data, $own];
    }
}

<?php

namespace Tests\Support\Taxonomy;

use App\Core\Content\ContentType;

/** Test türü: hiyerarşisiz kategori (etiket). */
final class TagType extends ContentType
{
    public const POST_TYPE = 'km_tag';

    public function postType(): string
    {
        return self::POST_TYPE;
    }

    public function labels(): array
    {
        return ['Etiketler', 'Etiket'];
    }

    public function shared(): array
    {
        return [];
    }

    public function localized(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'Ad', 'required' => true, 'section' => 'Genel'],
            'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'section' => 'Genel'],
        ];
    }

    protected function publicItem(array $item, string $locale): array
    {
        return ['id' => $item['id'], 'title' => $item['title'], 'slug' => $item['slug']];
    }
}

<?php

namespace Tests\Support\Taxonomy;

use App\Core\Content\ContentType;

/** Test türü: konulara (`terms`) ve etiketlere (hiyerarşisiz `terms`) bağlanan kayıt. */
final class NoteType extends ContentType
{
    public const POST_TYPE = 'km_note';

    public function postType(): string
    {
        return self::POST_TYPE;
    }

    public function labels(): array
    {
        return ['Notlar', 'Not'];
    }

    public function shared(): array
    {
        return [
            'topics' => ['type' => 'terms', 'label' => 'Konular', 'postType' => TopicType::POST_TYPE, 'section' => 'Genel'],
            'tags' => ['type' => 'terms', 'label' => 'Etiketler', 'postType' => TagType::POST_TYPE, 'max' => 2, 'section' => 'Genel'],
            // Filtre indeksi (content_values): sayı, seçim, çoklu seçim.
            'price' => ['type' => 'money', 'label' => 'Fiyat', 'filter' => true, 'section' => 'Genel'],
            'city' => ['type' => 'select', 'label' => 'İl', 'options' => ['konya' => 'Konya', 'izmir' => 'İzmir'], 'filter' => true, 'section' => 'Genel'],
            'features' => ['type' => 'multiselect', 'label' => 'Özellikler', 'options' => ['organik' => 'Organik', 'yerli' => 'Yerli'], 'filter' => true, 'section' => 'Genel'],
            'note' => ['type' => 'text', 'label' => 'İç not', 'section' => 'Genel'],
        ];
    }

    public function localized(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'Başlık', 'required' => true, 'section' => 'Genel'],
            'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'section' => 'Genel'],
        ];
    }

    protected function publicItem(array $item, string $locale): array
    {
        return ['id' => $item['id'], 'title' => $item['title'], 'slug' => $item['slug'], 'slugs' => $item['slugs'], 'topics' => $item['topics'], 'tags' => $item['tags']];
    }
}

<?php

namespace Tests\Support\Taxonomy;

use App\Core\Content\ContentType;

/** Test türü: üyenin girdiği ilan (memberEntry: 30 gün, üye başına 2 kayıt); öne çıkan ve iç not üyeye kapalı. */
final class AdType extends ContentType
{
    public const POST_TYPE = 'km_ad';

    public function postType(): string
    {
        return self::POST_TYPE;
    }

    public function labels(): array
    {
        return ['İlanlar', 'İlan'];
    }

    public function memberEntry(): ?array
    {
        return ['days' => 30, 'limit' => 2];
    }

    public function shared(): array
    {
        return [
            'cover' => ['type' => 'image', 'label' => 'Görsel', 'section' => 'Genel'],
            'topics' => ['type' => 'terms', 'label' => 'Konular', 'postType' => TopicType::POST_TYPE, 'section' => 'Genel'],
            'price' => ['type' => 'money', 'label' => 'Fiyat', 'filter' => true, 'section' => 'Genel'],
            'featured' => ['type' => 'bool', 'label' => 'Öne çıkan', 'member' => false, 'section' => 'Genel'],
            'related' => ['type' => 'post', 'label' => 'İlgili', 'postType' => self::POST_TYPE, 'section' => 'Genel'],
        ];
    }

    public function localized(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'Başlık', 'required' => true, 'section' => 'Genel'],
            'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'section' => 'Genel'],
            'body' => ['type' => 'html', 'label' => 'Açıklama', 'section' => 'Genel'],
        ];
    }

    protected function publicItem(array $item, string $locale): array
    {
        return ['id' => $item['id'], 'title' => $item['title'], 'slug' => $item['slug'], 'slugs' => $item['slugs'], 'price' => $item['price']];
    }
}

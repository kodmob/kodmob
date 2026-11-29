<?php

namespace Tests\Support\Taxonomy;

use App\Core\Content\ContentType;

/**
 * Test türü: kategori (taksonomi). Kategori de bir içerik türüdür; üst kategorisi `parent` alanında (kendi türüne
 * `post`). NoteType onu `terms` alanıyla bağlar.
 */
final class TopicType extends ContentType
{
    public const POST_TYPE = 'km_topic';

    public function postType(): string
    {
        return self::POST_TYPE;
    }

    public function labels(): array
    {
        return ['Konular', 'Konu'];
    }

    public function shared(): array
    {
        return [
            'parent' => ['type' => 'post', 'label' => 'Üst konu', 'postType' => self::POST_TYPE, 'section' => 'Genel'],
        ];
    }

    public function localized(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'Ad', 'required' => true, 'section' => 'Genel'],
            'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'section' => 'Genel'],
        ];
    }

    public function parentField(): ?string
    {
        return 'parent';
    }

    protected function publicItem(array $item, string $locale): array
    {
        return ['id' => $item['id'], 'title' => $item['title'], 'slug' => $item['slug'], 'parent' => $item['parent'] ?: null];
    }
}

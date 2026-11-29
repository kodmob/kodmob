<?php

namespace Tests\Support\Areas;

use App\Core\Content\ContentType;

/**
 * Test türü: çok parçalı adresli kayıt (`hizmet/il/ilce`; adres alanı `path: true`, rotası `deep` ve `last`) ve kendi
 * aktarım anahtarı (`code`). Test sitesinin rotası tests/fixtures/site/km-manifest.json (`areas`).
 */
final class AreaType extends ContentType
{
    public const POST_TYPE = 'km_area';

    public function postType(): string
    {
        return self::POST_TYPE;
    }

    public function labels(): array
    {
        return ['Bölgeler', 'Bölge'];
    }

    public function shared(): array
    {
        return [
            'code' => ['type' => 'text', 'label' => 'Kod', 'section' => 'Genel'],
        ];
    }

    public function localized(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'Başlık', 'required' => true, 'section' => 'Genel'],
            'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'path' => true, 'section' => 'Genel'],
        ];
    }

    public function transferKey(array $data): string
    {
        return (string) ($data['code'] ?? '');
    }

    /** Yayın durumu hedefin: yeni kayıt taslak girer, var olanın durumu değişmez. */
    public function transferKeeps(): array
    {
        return ['status'];
    }

    public function transferDefaults(): array
    {
        return ['status' => 'draft'];
    }

    protected function publicItem(array $item, string $locale): array
    {
        return ['id' => $item['id'], 'title' => $item['title'], 'slug' => $item['slug'], 'slugs' => $item['slugs']];
    }
}

<?php

namespace App\Core\Content;

use App\Core\Support\Text;

/**
 * İçerik türünün kayıt sayfası yüzü (Types::paged): SEO varsayılanları, yapılandırılmış veri, llms.txt
 * metni, arama dizini ve görseller. ContentType'ın parçası (yöntemleri onun; alt sınıf ezebilir).
 *
 * Türün kendi sayfası varsa (sitenin rotasında `dynamic: '<kayıt adı>'`) çatı bunları kullanır. `$entry` ziyaretçi
 * çıktısıdır (publicItem); tür kendi alanlarına göre üzerine yazar.
 */
trait ContentSeo
{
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

    /**
     * Site içi aramanın kaydı: adres parçası, başlık, metin.
     *
     * @return array{slug:string,title:string,text:string}
     */
    public function searchItem(array $entry): array
    {
        return ['slug' => (string) ($entry['slug'] ?? ''), 'title' => (string) ($entry['title'] ?? ''), 'text' => (string) ($entry['summary'] ?? '')];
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
}

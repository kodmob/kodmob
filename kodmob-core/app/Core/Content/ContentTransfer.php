<?php

namespace App\Core\Content;

use App\Core\Support\Clock;
use App\Core\Support\Text;

/**
 * İçerik türünün yedek ve aktarım yüzü: dışa aktarma, geri yükleme, aktarım anahtarı ve korunan
 * alanlar (Modules/Content: Backup, Transfer). ContentType'ın parçası (yöntemleri onun; alt sınıf ezebilir).
 */
trait ContentTransfer
{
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
}

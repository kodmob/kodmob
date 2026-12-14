<?php

namespace App\Core\Content;

use App\Core\Support\Clock;
use App\Core\Support\Text;

/**
 * İçerik türünün dil yüzü: kaydın dilleri ve yayın durumları, dile göre kayıt, adresler (slug),
 * çeviri kaynağının özeti, bağlantıların dile çevrilmesi. ContentType'ın parçası (yöntemleri onun; alt sınıf ezebilir).
 */
trait ContentLanguages
{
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

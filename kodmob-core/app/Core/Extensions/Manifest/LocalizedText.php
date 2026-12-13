<?php

namespace App\Core\Extensions\Manifest;

/**
 * Tanımdaki dil başına metin: düz metin (Türkçe; İngilizcesi paketin messages.en.json'unda, K96) ya da dil → metin
 * (`{"tr": "Kurumlarım", "en": "Organizations"}`; Türkçesi zorunlu). Sayfa adı, rehber başlığı ve özeti.
 */
final class LocalizedText
{
    public static function valid(mixed $value): bool
    {
        if (is_string($value)) {
            return trim($value) !== '';
        }

        return is_array($value) && isset($value['tr'])
            && ! array_filter($value, static fn ($v, $k) => ! is_string($v) || trim($v) === '' || ! preg_match('/^[a-z]{2}$/', (string) $k), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string,string> dil → metin (düz metin Türkçesidir) */
    public static function map(string|array $value): array
    {
        return is_string($value) ? ['tr' => $value] : $value;
    }
}

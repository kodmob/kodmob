<?php

namespace App\Core\Extensions\Manifest;

/**
 * Kılavuz'un rehberleri (`guides`; 6.0, K20, K91): kendi yüzeyinin (manage | app) Kılavuz'una düşer; metin `guides/`
 * altında, dil başına (`guides/x.{lang}.html`; İngilizcesi yoksa Türkçesi).
 */
final class GuideSection
{
    /** @return array{0:list<array<string,mixed>>,1:?string} */
    public static function guides(string $dir, mixed $list): array
    {
        if (! is_array($list) || ($list !== [] && ! array_is_list($list))) {
            return [[], 'guides, rehber listesi olmalı.'];
        }
        $guides = [];
        $keys = [];
        foreach ($list as $i => $entry) {
            $entry = is_array($entry) ? $entry : [];
            $problem = self::problem($dir, $entry) ?? (isset($keys[$entry['key']]) ? "{$entry['key']}: anahtar iki kez." : null);
            if ($problem !== null) {
                return [$guides, "guides[{$i}]: {$problem}"];
            }
            $keys[$entry['key']] = true;
            $guides[] = self::guide($entry);
        }

        return [$guides, null];
    }

    /** Rehberin tanımındaki sorun (yoksa null). */
    private static function problem(string $dir, array $entry): ?string
    {
        $key = $entry['key'] ?? '';
        if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key)) {
            return 'anahtar (key) küçük harf, rakam ve tire olmalı.';
        }
        if (! in_array($entry['surface'] ?? 'manage', ['manage', 'app'], true)) {
            return "{$key}: surface, \"manage\" ya da \"app\" olmalı.";
        }
        foreach (['title' => true, 'summary' => true, 'audience' => false] as $field => $required) {
            $value = $entry[$field] ?? null;
            if ($value === null && ! $required) {
                continue;
            }
            if (! LocalizedText::valid($value)) {
                return "{$key}: {$field}, metin ya da dil → metin olmalı (Türkçesi zorunlu).";
            }
        }
        $file = $entry['file'] ?? '';
        if (! is_string($file) || ! preg_match('#^guides/[a-z0-9_-]+(\.\{lang\})?\.html$#', $file) || ! is_file($dir.'/'.str_replace('{lang}', 'tr', $file))) {
            return "{$key}: file, guides/ altındaki rehber olmalı (ör. guides/{$key}.{lang}.html; Türkçesi var).";
        }
        $can = $entry['can'] ?? '';
        if (! is_string($can) || ($can !== '' && ! preg_match('/^km_[a-z0-9_]{2,60}(\|km_[a-z0-9_]{2,60})*$/', $can))) {
            return "{$key}: can boş ya da yetki adı (km_…; \"km_a|km_b\") olmalı.";
        }
        if (isset($entry['icon']) && (! is_string($entry['icon']) || ! preg_match('/^[a-z][a-z0-9-]{0,30}$/', $entry['icon']))) {
            return "{$key}: icon geçersiz.";
        }
        if (isset($entry['tone']) && ! in_array($entry['tone'], ['primary', 'info', 'success', 'warning', 'danger'], true)) {
            return "{$key}: tone, primary, info, success, warning ya da danger olmalı.";
        }
        if (isset($entry['minutes']) && (! is_int($entry['minutes']) || $entry['minutes'] < 1 || $entry['minutes'] > 60)) {
            return "{$key}: minutes 1–60 arası tam sayı olmalı.";
        }

        return null;
    }

    /** Doğrulanmış rehber; metinler dil → metin. */
    private static function guide(array $entry): array
    {
        return [
            'key' => (string) $entry['key'],
            'surface' => (string) ($entry['surface'] ?? 'manage'),
            'title' => LocalizedText::map($entry['title']),
            'summary' => LocalizedText::map($entry['summary']),
            'audience' => isset($entry['audience']) ? LocalizedText::map($entry['audience']) : null,
            'icon' => (string) ($entry['icon'] ?? 'book'),
            'tone' => (string) ($entry['tone'] ?? 'info'),
            'minutes' => (int) ($entry['minutes'] ?? 5),
            'can' => (string) ($entry['can'] ?? ''),
            'file' => (string) $entry['file'],
        ];
    }
}

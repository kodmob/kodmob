<?php

namespace App\Core\Settings;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Secret;
use App\Core\Support\Text;

/**
 * Tek bir ayarın tanımı: tür, varsayılan, sınırlar ve arayüz metinleri.
 * Modüller tanımlarını `settings()` ile verir (Core\Module); değerler
 * `settings` tablosunda, tanımlar kodda durur.
 */
final class SettingDefinition
{
    public const TYPES = ['int', 'float', 'bool', 'string'];

    /**
     * Panelde özel alan: `color` metin (#rrggbb ya da boş), `image` sayı (medya kimliği, 0 = yok), `secret` metin
     * (API anahtarı gibi: APP_KEY ile mühürlü saklanır, panele boş döner, işlem geçmişine ve yedeğe girmez), `district`
     * sayı (1.7: Türkiye ilçe kimliği, 0 = yok; panelde adres seçicinin il ve ilçesi, Modules\Addresses).
     */
    public const FORMATS = ['', 'color', 'image', 'secret', 'district'];

    public const SCOPES = ['', 'project', 'system'];

    /** Kapsamı verilmemiş tanımda sistem sayılan gruplar (Sistem Ayarları; Güvenlik kendi sayfasında). */
    public const SYSTEM_GROUPS = ['Güvenlik', 'Sistem sağlığı'];

    /**
     * @param  array<string,string>  $options  metin ayarında izin verilen değer => etiket
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly int|float|bool|string $default,
        public readonly string $label,
        public readonly string $group = 'Genel',
        public readonly string $help = '',
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
        public readonly string $unit = '',
        public readonly array $options = [],
        public readonly string $format = '',
        public readonly string $scope = ''
    ) {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException("Geçersiz ayar kapsamı: {$key} ({$scope})");
        }
        if (! preg_match('/^[a-z][a-z0-9_.]*$/', $key)) {
            throw new \InvalidArgumentException('Geçersiz ayar anahtarı: '.$key);
        }
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Geçersiz ayar türü: '.$type);
        }
        if (! in_array($format, self::FORMATS, true) || (in_array($format, ['color', 'secret'], true) && $type !== 'string') || (in_array($format, ['image', 'district'], true) && $type !== 'int')) {
            throw new \InvalidArgumentException("Geçersiz ayar biçimi: {$key} ({$type}, {$format})");
        }
    }

    /**
     * Ham değeri (formdan, JSON'dan) türüne çevirir ve sınırları doğrular.
     *
     * @throws ValidationException
     */
    public function cast(mixed $raw): int|float|bool|string
    {
        switch ($this->type) {
            case 'bool':
                $value = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($value === null) {
                    throw ValidationException::field($this->key, MessageCatalog::format('{label}: evet ya da hayır olmalı.', ['label' => MessageCatalog::text($this->label)]));
                }

                return $value;
            case 'int':
                $value = filter_var(is_string($raw) ? trim($raw) : $raw, FILTER_VALIDATE_INT);
                if ($value === false) {
                    throw ValidationException::field($this->key, MessageCatalog::format('{label}: tam sayı olmalı.', ['label' => MessageCatalog::text($this->label)]));
                }
                break;
            case 'float':
                $normalized = is_string($raw) ? str_replace(',', '.', trim($raw)) : $raw;
                $value = filter_var($normalized, FILTER_VALIDATE_FLOAT);
                if ($value === false) {
                    throw ValidationException::field($this->key, MessageCatalog::format('{label}: sayı olmalı.', ['label' => MessageCatalog::text($this->label)]));
                }
                break;
            default:
                $text = Text::field($raw);
                if ($this->options && ! array_key_exists($text, $this->options)) {
                    throw ValidationException::field($this->key, MessageCatalog::format('{label}: geçersiz seçim.', ['label' => MessageCatalog::text($this->label)]));
                }
                if ($this->format === 'color' && $text !== '') {
                    if (! preg_match('/^#?([0-9a-f]{6})$/i', $text, $m)) {
                        throw ValidationException::field($this->key, MessageCatalog::format('{label}: #1F5EFF gibi altı haneli renk kodu olmalı.', ['label' => MessageCatalog::text($this->label)]));
                    }
                    $text = '#'.strtolower($m[1]);
                }

                return $text;
        }

        // Mesaj isteğin dilinde: ad ve birim de (6.0, K41).
        $params = ['label' => MessageCatalog::text($this->label), 'unit' => MessageCatalog::text($this->unit)];
        if ($this->min !== null && $value < $this->min) {
            throw ValidationException::field($this->key, $this->unit !== ''
                ? MessageCatalog::format('{label} en az {min} {unit} olmalı.', $params + ['min' => $this->min])
                : MessageCatalog::format('{label} en az {min} olmalı.', $params + ['min' => $this->min]));
        }
        if ($this->max !== null && $value > $this->max) {
            throw ValidationException::field($this->key, $this->unit !== ''
                ? MessageCatalog::format('{label} en fazla {max} {unit} olmalı.', $params + ['max' => $this->max])
                : MessageCatalog::format('{label} en fazla {max} olmalı.', $params + ['max' => $this->max]));
        }

        return $value;
    }

    public function encode(int|float|bool|string $value): string
    {
        if ($this->format === 'secret') {
            return (string) $value === '' ? '' : Secret::seal((string) $value);
        }

        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    public function decode(string $stored): int|float|bool|string
    {
        return match ($this->type) {
            'bool' => $stored === '1',
            'int' => (int) $stored,
            'float' => (float) $stored,
            default => $this->format === 'secret' ? Secret::open($stored) : $stored,
        };
    }

    /**
     * Panelin tanımı: metinler isteğin dilinde (6.0, K41; MessageCatalog::text). `group` Türkçe kalır (ayarın yeri ve
     * sekmenin adresi ondan, ör. `?grup=kimlik`); ekranda `group_label`.
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'default' => $this->default,
            'label' => MessageCatalog::text($this->label),
            'group' => $this->group,
            'group_label' => MessageCatalog::text($this->group),
            'help' => MessageCatalog::text($this->help),
            'min' => $this->min,
            'max' => $this->max,
            'unit' => MessageCatalog::text($this->unit),
            'options' => (object) array_map(static fn ($label) => MessageCatalog::text((string) $label), $this->options),
            'format' => $this->format,
            'scope' => $this->scope(),
        ];
    }

    /**
     * Ayarın yeri: `project` (Proje Ayarları: kimlik, iletişim, modüllerin ayarları) ya da `system` (Sistem
     * Ayarları: kurulumun tamamı). Tanımda verilmezse çekirdeğin sistem grupları sistemdir.
     */
    public function scope(): string
    {
        return $this->scope !== '' ? $this->scope : (in_array($this->group, self::SYSTEM_GROUPS, true) ? 'system' : 'project');
    }
}

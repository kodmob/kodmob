<?php

namespace App\Core\Http;

/**
 * Okuyanın dilinde sonra kurulacak metin (6.0, K41): Türkçe kalıp ve değerleri. Saklanan ama kişiye dili sonra belli
 * olan metin için (bildirim: zilde okuyanın dilinde, anlık bildirimde alıcınınkinde). Kurulumu MessageCatalog::format
 * (`{ad}` değerleri, `count` ile çoğul). Kalıp katalogda taranır: değişmez olarak yazılmalı.
 *
 *   NotificationService::notifyCapable($yetki, 'seo.broken_link', Translatable::of(<kalıp: "{count} kırık iç bağlantı">, ['count' => 3]));
 */
final class Translatable
{
    /** @param  array<string,scalar|null>  $params */
    private function __construct(
        public readonly string $template,
        public readonly array $params,
    ) {}

    /** @param  array<string,scalar|null>  $params */
    public static function of(string $template, array $params = []): self
    {
        return new self($template, $params);
    }

    /** Verilen dilde (verilmezse isteğin dili). */
    public function render(?string $lang = null): string
    {
        return MessageCatalog::format($this->template, $this->params, $lang);
    }

    /** Saklanan biçim: [kalıp, değerler]. @return array{0:string,1:array<string,scalar|null>} */
    public function toArray(): array
    {
        return [$this->template, $this->params];
    }

    /** Saklanandan geri (bozuksa null). */
    public static function fromArray(mixed $stored): ?self
    {
        if (! is_array($stored) || ! is_string($stored[0] ?? null)) {
            return null;
        }
        $params = array_filter((array) ($stored[1] ?? []), static fn ($value) => $value === null || is_scalar($value));

        return new self($stored[0], $params);
    }
}

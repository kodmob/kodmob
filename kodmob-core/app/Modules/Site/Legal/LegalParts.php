<?php

namespace App\Modules\Site\Legal;

use App\Modules\Site\Blocks\Template;

/**
 * Yasal belgenin yerleri (`{{{parts.<yer>}}}`): modüllerin belgeye kattığı paragraflar. Genel belgeler (gizlilik, KVKK,
 * çerez, kullanım koşulları) modül bilmez; Talepler'in veri tablosu satırı, Stripe'ın aktarım maddesi kendi
 * parçalarıdır. Kaynaklar (LegalDocs::parts): çatının modüllerininki derlemede (`src/legal/_modules/<modül>/`),
 * paketlerinki paketin `legal/` klasöründe; ikisi de `<belge>/<yer>.<dil>.html`.
 *
 * - Yalnızca açık modüllerin parçası gelir; sırası modülün `legal.json` `order`'ı (eşitse anahtar), aynı yerdeki
 *   parçalar arka arkaya eklenir. Parça belgenin verisiyle çizilir (LegalData; `retention.briefs` gibi).
 * - Parça başka bir yeri içerebilir (Mağaza'nın paragrafında ödeme kuruluşlarının cümlesi: `{{{parts.payment}}}`);
 *   döngü boş kalır.
 * - Belgenin şablonu hangi dildeyse (yoksa İngilizcesi) parçalar da o dilden; o dilde parçası olmayan modülün
 *   İngilizcesi, o da yoksa ilki.
 */
final class LegalParts
{
    private const REF = '/\{\{\{\s*parts\.([a-zA-Z][a-zA-Z0-9]*)\s*\}\}\}/';

    /**
     * @param  array<string,array{order?:int,docs?:array<string,array<string,array<string,string>>>}>  $sources  modül → parçaları
     * @param  array<string,mixed>  $data  belgenin verisi
     * @param  list<string>  $enabled  açık modüller
     * @return array<string,string> yer → HTML
     */
    public static function render(array $sources, string $doc, string $lang, array $data, array $enabled): array
    {
        $slots = self::collect($sources, $doc, $lang, $enabled);
        $done = $busy = [];
        foreach (array_keys($slots) as $slot) {
            self::resolve($slot, $slots, $data, $done, $busy);
        }

        return $done;
    }

    /**
     * Yer → açık modüllerin o yerdeki şablonları (sırayla).
     *
     * @return array<string,list<string>>
     */
    private static function collect(array $sources, string $doc, string $lang, array $enabled): array
    {
        $on = array_intersect_key($sources, array_flip($enabled));
        uksort($on, static fn (string $a, string $b) => [(int) ($on[$a]['order'] ?? 50), $a] <=> [(int) ($on[$b]['order'] ?? 50), $b]);
        $slots = [];
        foreach ($on as $source) {
            foreach ((array) ($source['docs'][$doc] ?? []) as $slot => $byLocale) {
                $byLocale = (array) $byLocale;
                $template = $byLocale[$lang] ?? $byLocale['en'] ?? reset($byLocale);
                if (is_string($template) && $template !== '') {
                    $slots[(string) $slot][] = $template;
                }
            }
        }

        return $slots;
    }

    /**
     * @param  array<string,list<string>>  $slots
     * @param  array<string,string>  $done
     * @param  array<string,bool>  $busy
     */
    private static function resolve(string $slot, array $slots, array $data, array &$done, array &$busy): string
    {
        if (isset($done[$slot])) {
            return $done[$slot];
        }
        if (isset($busy[$slot]) || ! isset($slots[$slot])) {
            return '';
        }
        $busy[$slot] = true;
        $html = '';
        foreach ($slots[$slot] as $template) {
            preg_match_all(self::REF, $template, $refs);
            foreach (array_unique($refs[1]) as $ref) {
                self::resolve($ref, $slots, $data, $done, $busy);
            }
            $html .= Template::render($template, ['parts' => $done] + $data);
        }
        unset($busy[$slot]);

        return $done[$slot] = $html;
    }
}

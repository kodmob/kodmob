<?php

namespace App\Modules\Jarvis\Skills;

/**
 * Becerinin sohbette nasıl görüneceği (isteğe bağlı; Skill'le birlikte uygulanır). Jarvis'in ekranı becerinin adını
 * bilmez: simgeyi ve sonucun görünümünü buradan alır (Transcript; paketin becerisi de aynı yoldan). Uygulamayan
 * becerinin kartı yalnızca adını ve ham verisini gösterir.
 */
interface PresentsResult
{
    /** Araç kartının simgesi: panelin ikon adı (ör. `search`, `layers`). */
    public function icon(): string;

    /**
     * Sonucun görünümü. Hepsi isteğe bağlı: `summary` kartın tek satırlık özeti; `card` sonucun bağlandığı kayıt
     * (rozet, başlık, panel bağlantısı); `rows` açılınca görünen satırlar (en çok 100).
     *
     * @param  array<string,mixed>  $result  run()'ın dönüşü
     * @return array{summary?:string, card?:array{badge?:array{label:string,tone:string},title:string,link?:array{route:string,params?:array<string,mixed>,label:string}}, rows?:list<array{text:string,meta?:string,badge?:array{label:string,tone:string}}>}
     */
    public function present(array $result): array;
}

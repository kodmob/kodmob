<?php

namespace App\Core\Http;

use Closure;
use Illuminate\Http\Request;

/**
 * İstek kapıları: paketlerin API isteklerine koyduğu denetim (ör. lisans kilidi paketi: lisanssız projenin paneli salt
 * okunur). Kapı geçirmeyeceği isteği istisnayla durdurur (DomainException, ör. 423); geçirirse bir şey yapmaz.
 *
 *   RequestGates::add(static function (Request $request, ?string $module): void { … });   // modülün boot()'unda
 *
 * `$module` null: projenin geneli (her API isteği; Middleware\RunRequestGates). Dolu: modülün ucu (`module:<anahtar>`
 * ara katmanı; Middleware\RequireModule, modül açıksa). Liste her açılışta sıfırlanır (AppServiceProvider).
 */
final class RequestGates
{
    /** @var list<Closure(Request,?string):void> */
    private static array $gates = [];

    /** @param  Closure(Request,?string):void  $gate */
    public static function add(Closure $gate): void
    {
        self::$gates[] = $gate;
    }

    public static function reset(): void
    {
        self::$gates = [];
    }

    public static function run(Request $request, ?string $module = null): void
    {
        foreach (self::$gates as $gate) {
            $gate($request, $module);
        }
    }
}

<?php

namespace Kodmob\Members;

use App\Core\Content\Locales;
use App\Core\Extensions\Extensions;
use App\Core\Modules;

/**
 * Üye paneli (Hesabım; docs/uye-paneli-raporu.md): açık modüllerin tanımlarındaki `account` sayfaları. Menüyü ve sayfanın
 * parçasını sunucu verir; üye yalnızca koşulu tutan sayfayı görür, öbürünün parçası ona hiç gitmez. Koşul (`can`):
 *
 *   member        oturumu olan her üye
 *   verified      e-postası doğrulanmış üye
 *   org           seçili kurumun üyesi (Organizations; kurumlar sitede açıksa)
 *   org.manager   seçili kurumun yöneticisi ya da sahibi
 *   org.owner     seçili kurumun sahibi
 *
 * Koşulun ötesi kodla: modül `boot()`'unda `AccountPages::gate('anahtar', fn (array $member, ?array $org) => bool)`
 * (ör. Siparişlerim yalnızca Mağaza açıkken). Sayfanın verisini veren uç yetkiyi yine kendisi denetler.
 */
final class AccountPages
{
    /** @var array<string, callable(array, ?array): bool> */
    private static array $gates = [];

    public static function gate(string $key, callable $check): void
    {
        self::$gates[$key] = $check;
    }

    /**
     * Açık modüllerin sayfaları, menü sırasıyla (aynı anahtarı ilk tanımlayan modül alır).
     *
     * @return array<string,array{key:string,page:string,label:array<string,string>,icon:string,can:string,order:int,module:string}>
     */
    public static function defined(): array
    {
        $out = [];
        foreach (Extensions::loaded() as $module => $tool) {
            if (! Modules::enabled($module)) {
                continue;
            }
            foreach ($tool->accountPages as $page) {
                $out[$page['key']] ??= $page + ['module' => (string) $module];
            }
        }
        uasort($out, static fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return $out;
    }

    /** @param  array{id:int,role:string}|null  $org  seçili kurum ve üyenin oradaki rolü */
    public static function allows(array $page, array $member, ?array $org): bool
    {
        $can = $page['can'];
        if (str_starts_with($can, 'org') && (! Organizations::enabled() || $org === null)) {
            return false;
        }
        $ok = match ($can) {
            'verified' => ! empty($member['verified']),
            'org' => true,
            'org.manager' => Organizations::atLeast($org['role'] ?? null, Organizations::MANAGER),
            'org.owner' => Organizations::atLeast($org['role'] ?? null, Organizations::OWNER),
            default => true,
        };
        $gate = self::$gates[$page['key']] ?? null;

        return $ok && ($gate === null || (bool) $gate($member, $org));
    }

    /** Üyenin menüsü. @return list<array{key:string,label:string,icon:string,module:string,org:bool}> */
    public static function visible(array $member, ?array $org, string $locale): array
    {
        $out = [];
        foreach (self::defined() as $page) {
            if (self::allows($page, $member, $org)) {
                $out[] = [
                    'key' => $page['key'], 'label' => self::label($page['label'], $locale), 'icon' => $page['icon'],
                    'module' => $page['module'], 'org' => str_starts_with($page['can'], 'org'),
                ];
            }
        }

        return $out;
    }

    /** Üyenin açabileceği sayfa (yoksa ya da koşul tutmuyorsa null). */
    public static function find(string $key, array $member, ?array $org): ?array
    {
        $page = self::defined()[$key] ?? null;

        return $page !== null && self::allows($page, $member, $org) ? $page : null;
    }

    /** Dildeki ad; yoksa varsayılan dilinki, o da yoksa ilki. */
    private static function label(array $label, string $locale): string
    {
        return (string) ($label[$locale] ?? $label[Locales::default()] ?? reset($label));
    }
}

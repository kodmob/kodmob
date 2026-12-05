<?php

namespace App\Core\License;

use App\Core\Exceptions\DomainException;

/**
 * Lisans kilidi: açık depodaki suret. Kodmob'un lisans kilidi (anahtar doğrulama, lisans sunucusu, kira, sınır
 * denetimi) ücretli bir modüldür ve açık depoda yoktur: Kodmob Keşfet'te "Lisans kilidi". Bu suret aynı arayüzü
 * verir; kilit hep kapalıdır (her şey açık), yönetim işlemleri modülün gerektiğini söyler.
 */
final class Licenses
{
    public const OPTION = 'license_store';

    /** Durumların panel ve hata metni. */
    public const STATES = [
        'off' => 'Lisans denetimi kapalı',
    ];

    public static function forget(): void {}

    public static function enforced(): bool
    {
        return false;
    }

    public static function projectProduct(): ?string
    {
        return null;
    }

    public static function publicKey(): string
    {
        return '';
    }

    /** @return array<string,array{scope:string,module:?string,label:string}> */
    public static function products(): array
    {
        return [];
    }

    public static function project(): ?array
    {
        return null;
    }

    public static function module(string $key): ?array
    {
        return null;
    }

    public static function moduleProduct(string $key): ?string
    {
        return null;
    }

    /** @return array{mode:string,device:string,server:string,public_key:bool,usage:array<string,mixed>,items:list<array<string,mixed>>} */
    public static function summary(): array
    {
        return ['mode' => 'off', 'device' => '', 'server' => '', 'public_key' => false, 'usage' => [], 'items' => []];
    }

    /** @return list<array<string,mixed>> */
    public static function notices(): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public static function state(string $product): array
    {
        return ['product' => $product, 'scope' => 'project', 'module' => null, 'label' => $product, 'state' => 'off', 'effect' => 'allow', 'message' => self::STATES['off'], 'warn' => null];
    }

    /** @return array<string,mixed> */
    public static function saveKey(string $token): array
    {
        throw self::unavailable();
    }

    /** @return array<string,mixed> */
    public static function removeKey(string $product): array
    {
        throw self::unavailable();
    }

    /** @return list<array<string,mixed>> */
    public static function refresh(?string $only = null): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public static function importLease(string $token): array
    {
        throw self::unavailable();
    }

    public static function device(): string
    {
        return '';
    }

    private static function unavailable(): DomainException
    {
        return new DomainException('km_license_unavailable', 'Lisans kilidi bu kurulumda yok: Kodmob Keşfet\'teki "Lisans kilidi" modülüyle gelir.', 404);
    }
}

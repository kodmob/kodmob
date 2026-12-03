<?php

namespace App\Core\AiNative;

use App\Core\Exceptions\NotFoundException;

/**
 * Katman 1: Anlamlı Yetenek Kayıt Defteri (Capability Registry).
 *
 * Modüller ve çekirdek kendi yeteneklerini açılışta (`Module::boot`) buraya kaydeder.
 * Kayıtlar kodla tanımlanır (site verisi değildir; ArchitectureTest::STATIC_NOT_SITE_DATA).
 */
final class CapabilityRegistry
{
    /** @var array<string,CapabilityHandler> */
    private static array $handlers = [];

    public static function register(CapabilityHandler ...$handlers): void
    {
        foreach ($handlers as $handler) {
            self::$handlers[$handler->definition()->id] = $handler;
        }
    }

    public static function has(string $id): bool
    {
        return isset(self::$handlers[$id]);
    }

    public static function get(string $id): CapabilityHandler
    {
        if (! isset(self::$handlers[$id])) {
            throw NotFoundException::for('capability', $id, 'İstenen yetenek bulunamadı.');
        }

        return self::$handlers[$id];
    }

    /** @return array<string,CapabilityHandler> */
    public static function all(): array
    {
        ksort(self::$handlers);

        return self::$handlers;
    }

    /** @return list<array<string,mixed>> */
    public static function describe(): array
    {
        return array_values(array_map(
            static fn (CapabilityHandler $handler) => $handler->definition()->toArray(),
            self::all()
        ));
    }

    public static function reset(): void
    {
        self::$handlers = [];
    }
}

<?php

namespace App\Core\AiNative;

use App\Core\Exceptions\NotFoundException;

/**
 * Katman 4: Doğrulama Orakılları Kayıt Defteri (Oracle Registry).
 *
 * Kodla kaydedilir (site verisi değildir; ArchitectureTest::STATIC_NOT_SITE_DATA).
 */
final class OracleRegistry
{
    /** @var array<string,OracleProbe> */
    private static array $probes = [];

    public static function register(OracleProbe ...$probes): void
    {
        foreach ($probes as $probe) {
            self::$probes[$probe->id()] = $probe;
        }
    }

    public static function has(string $id): bool
    {
        return isset(self::$probes[$id]);
    }

    public static function get(string $id): OracleProbe
    {
        if (! isset(self::$probes[$id])) {
            throw NotFoundException::for('oracle', $id, 'Doğrulama orakılı bulunamadı.');
        }

        return self::$probes[$id];
    }

    /** @return array<string,OracleProbe> */
    public static function all(): array
    {
        ksort(self::$probes);

        return self::$probes;
    }

    /** @return list<array{id:string,kind:string,title:string}> */
    public static function describe(): array
    {
        return array_values(array_map(
            static fn (OracleProbe $probe) => [
                'id' => $probe->id(),
                'kind' => $probe->kind(),
                'title' => $probe->title(),
            ],
            self::all()
        ));
    }

    public static function reset(): void
    {
        self::$probes = [];
    }
}

<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Statik analizin (phpstan.neon) çalışır kalması ve borcunun büyümemesi. 4.11'de modüller extensions/'a taşınınca
 * baseline'daki bir yol eskimiş, analiz yapılandırma hatasıyla durmuştu (CI'de de); bu test onu analiz çalışmadan yakalar.
 */
class StaticAnalysisTest extends TestCase
{
    /**
     * Baseline'daki uyarıların toplamı (`count:` toplamı). Yalnızca azalır: eski uyarı düzeltilince baseline yeniden
     * üretilir (`vendor/bin/phpstan analyse --generate-baseline`) ve bu sayı yeni toplama indirilir.
     */
    private const MAX_BASELINE = 44;

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->root().'/'.$file);
    }

    public function test_baseline_does_not_grow(): void
    {
        preg_match_all('/^\s*count:\s*(\d+)\s*$/m', $this->read('phpstan-baseline.neon'), $m);
        $total = array_sum(array_map('intval', $m[1]));

        $this->assertLessThanOrEqual(self::MAX_BASELINE, $total, 'Baseline büyüdü: yeni uyarıyı baseline\'a almayın, kodu düzeltin.');
    }

    /** Çatının dosyalarına (app/, routes/) ait satırlar her kurulumda var olan dosyayı anar; paketlerinki yoksa sayılmaz. */
    public function test_baseline_paths_of_framework_files_exist(): void
    {
        preg_match_all('/^\s*path:\s*(\S+)\s*$/m', $this->read('phpstan-baseline.neon'), $m);
        $missing = array_values(array_filter(
            array_unique($m[1]),
            fn (string $path) => ! str_starts_with($path, 'extensions/') && ! is_file($this->root().'/'.$path),
        ));

        $this->assertNotSame([], $m[1], 'Baseline okunamadı.');
        $this->assertSame([], $missing, 'Baseline var olmayan çatı dosyasını anıyor (taşındı ya da silindi): baseline\'ı yeniden üretin.');
    }

    public function test_analysed_paths_exist(): void
    {
        preg_match('/^\s*paths:\s*\n((?:\s+-\s*\S+\s*\n)+)/m', $this->read('phpstan.neon'), $m);
        preg_match_all('/-\s*(\S+)/', $m[1] ?? '', $paths);

        $this->assertNotSame([], $paths[1], 'phpstan.neon paths okunamadı.');
        foreach ($paths[1] as $path) {
            $this->assertDirectoryExists($this->root().'/'.$path, "phpstan.neon taranan klasör yok: {$path}");
        }
    }
}

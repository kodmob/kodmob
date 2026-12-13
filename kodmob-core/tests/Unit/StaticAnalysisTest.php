<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Statik analizin (phpstan.neon) çalışır kalması ve eski uyarı listesinin (baseline) boş kalması. 4.11'de modüller extensions/'a taşınınca
 * baseline'daki bir yol eskimiş, analiz yapılandırma hatasıyla durmuştu (CI'de de); bu test onu analiz çalışmadan yakalar.
 */
class StaticAnalysisTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->root().'/'.$file);
    }

    /**
     * Baseline boş (eski uyarılar düzeltildi): yeni uyarı baseline'a değil düzeltmeye gider. Dosya kalır, çünkü
     * phpstan.neon onu içerir; projenin kendi eski uyarıları phpstan-project.neon'da.
     */
    public function test_baseline_is_empty(): void
    {
        $this->assertDoesNotMatchRegularExpression('/message:|identifier:|path:/', $this->read('phpstan-baseline.neon'), 'Baseline\'a uyarı eklendi: kodu düzeltin.');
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

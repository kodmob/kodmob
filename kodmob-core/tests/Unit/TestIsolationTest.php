<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase as PlainTestCase;
use Tests\TestCase;

/**
 * Çatının testleri (`Tests\`) kurulu paketlerden yalıtılır (TestCase::isFrameworkTest). Paketlerin testleri, yayımcısı
 * kim olursa olsun (Kodmob'unkiler de: `Kodmob\…\Tests`), kurulu paketlerle birlikte çalışır: gerçek kurulumun hâli.
 */
class TestIsolationTest extends PlainTestCase
{
    public function test_package_tests_are_not_framework_tests(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/extensions/*/kodmob-tool.json') ?: [] as $file) {
            $namespace = (string) (json_decode((string) file_get_contents($file), true)['namespace'] ?? '');
            $this->assertFalse(TestCase::isFrameworkTest($namespace.'\\Tests\\OrnekTest'), "{$file}: paketin testi paketlerle çalışır");
        }
        $this->assertFalse(TestCase::isFrameworkTest('Kodmob\\Members\\Tests\\MembersTest'));
    }

    public function test_package_and_framework_namespaces(): void
    {
        $this->assertTrue(TestCase::isFrameworkTest('Tests\\Feature\\ContentTest'));
        $this->assertTrue(TestCase::isFrameworkTest('Tests\\Project\\HalTest'));
        $this->assertFalse(TestCase::isFrameworkTest('KodmobTools\\Nobet\\Tests\\NobetTest'));
        $this->assertFalse(TestCase::isFrameworkTest('KodmobTools\\Licenses\\Tests\\LicensesTest'));
    }
}

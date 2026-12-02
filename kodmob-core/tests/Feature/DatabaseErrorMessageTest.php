<?php

namespace Tests\Feature;

use App\Core\Http\ErrorRenderer;
use Illuminate\Database\QueryException;
use PDOException;
use Tests\TestCase;

/**
 * Veritabanı hatası kullanıcıya duruma göre anlatılır (ErrorRenderer::database): sunucuya ulaşılamıyor (503, biraz sonra),
 * tablolar güncel değil (yönetici kurulum adresini açmalı), öteki hata (değişiklik yapılmadı). Önceden hepsi "Kayıt
 * sırasında … tekrar deneyin" diyordu: girişte bile, ve tekrar denemek işe yaramazken.
 */
class DatabaseErrorMessageTest extends TestCase
{
    private function classify(string $driver, string $message): array
    {
        return ErrorRenderer::database(new QueryException($driver, 'select 1', [], new PDOException($message)));
    }

    public function test_unreachable_database(): void
    {
        foreach ([
            ['mysql', 'SQLSTATE[HY000] [2002] Hedef makine etkin olarak reddettiğinden bağlantı kurulamadı'],
            ['mysql', 'SQLSTATE[HY000] [2006] MySQL server has gone away'],
            ['pgsql', 'SQLSTATE[08006] [7] could not connect to server: Connection refused'],
        ] as [$driver, $message]) {
            [$status, $code, $text] = $this->classify($driver, $message);
            $this->assertSame([503, 'km_database_unavailable'], [$status, $code], $message);
            $this->assertStringContainsString('ulaşılamıyor', $text);
        }
    }

    public function test_missing_table_or_column_means_pending_update(): void
    {
        foreach ([
            ['mysql', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x.user_tokens' doesn't exist"],
            ['mysql', "SQLSTATE[42S22]: Column not found: 1054 Unknown column 'y'"],
            ['pgsql', 'SQLSTATE[42P01]: Undefined table: 7 ERROR:  relation "user_tokens" does not exist'],
            ['sqlite', 'SQLSTATE[HY000]: General error: 1 no such table: user_tokens'],
        ] as [$driver, $message]) {
            [$status, $code, $text] = $this->classify($driver, $message);
            $this->assertSame([500, 'km_database_outdated'], [$status, $code], $message);
            $this->assertStringContainsString('kurulum adresini', $text);
        }
    }

    public function test_other_errors_do_not_claim_a_save(): void
    {
        [$status, $code, $text] = $this->classify('mysql', 'SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');
        $this->assertSame([500, 'km_database_error'], [$status, $code]);
        $this->assertStringNotContainsString('Kayıt sırasında', $text);
        $this->assertStringContainsString('değişiklik yapılmadı', $text);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Migration'lar taşınabilir (CLAUDE.md "Veritabanı"): CI'daki MySQL 8 ve PostgreSQL'in kabul ettiği her şey eski MySQL /
 * MariaDB'de çalışmaz. Paylaşımlı hostinglerde sık görülen ayar (`explicit_defaults_for_timestamp=0`, katı kip
 * NO_ZERO_DATE): varsayılanı olmayan NOT NULL `timestamp` sütunu "1067 Invalid default value" ile tabloyu kurdurmaz
 * (3.6'nın user_tokens.expires_at'i yerelde ve böyle sunucularda kurulmuyordu). Zorunlu zaman sütunu `dateTime`'dır.
 */
class MigrationPortabilityTest extends TestCase
{
    public function test_no_not_null_timestamp_without_default(): void
    {
        $bad = [];
        $files = array_merge(glob(base_path('database/migrations/*.php')) ?: [], glob(base_path('extensions/*/database/migrations/*.php')) ?: []);
        foreach ($files as $file) {
            foreach (file($file) ?: [] as $no => $line) {
                if (! preg_match('/->timestamp(?:Tz)?\(\s*[\'"]([a-z_]+)[\'"]/', $line, $m)) {
                    continue;
                }
                if (preg_match('/->(nullable|useCurrent|default)\(/', $line)) {
                    continue;
                }
                $bad[] = basename($file).':'.($no + 1).' '.$m[1];
            }
        }
        $this->assertSame([], $bad, 'Zorunlu zaman sütunu dateTime olmalı (ya da nullable / useCurrent / default).');
    }
}

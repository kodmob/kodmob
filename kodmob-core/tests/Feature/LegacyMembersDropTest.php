<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** 6.1: Site üyeliğinin eski tabloları kalkar; üyeleri taşınmamış site (5.x'ten doğrudan) durur. */
class LegacyMembersDropTest extends TestCase
{
    public function test_moved_members_tables_go_and_unmoved_site_stops(): void
    {
        $migration = require database_path('migrations/2026_12_11_000100_drop_legacy_members.php');
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
        });
        DB::table('members')->insert(['email' => 'uye@ornek.test']);

        try {
            $migration->up();
            $this->fail('Taşınmamış üyeler varken tablolar silinmemeli.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('6.0.x', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('members'));

        Schema::create('member_moves', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id')->primary();
        });
        $migration->up();
        $this->assertFalse(Schema::hasTable('members'));
        $this->assertFalse(Schema::hasTable('member_moves'));
    }
}

<?php

use Illuminate\Database\Migrations\Migration;

/*
 * Site üyeliği paketinin üyelerini tek kimliğe taşıyordu (6.0 aşama 3b, K8; `member_moves` eşlemesi). 6.1'de eski
 * üye tablolarıyla birlikte kalktı (2026_12_11_000100_drop_legacy_members): üyesi olan 5.x sitesi önce 6.0.x'e
 * yükseltilir, sonra 6.1'e.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};

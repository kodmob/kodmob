<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bildirimin yüzeyi (6.0 aşama 3f3b, K56): `manage` yönetimin zili (yetkiye gönderilen sistem bildirimi), `app`
 * app'in zili (kişiye gönderilen). Eski kayıtlar yönetimde; site üyeliği paketinden taşınanlar (aşama 3b, MemberMove)
 * app'te: üyenin eski bildirimiyle türü ve zamanı aynı olan kayıt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notifications', 'surface')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->string('surface', 10)->default('manage');
                $table->index(['user_id', 'surface', 'is_read', 'id'], 'notifications_surface_index');
            });
        }
        if (! Schema::hasTable('member_moves') || ! Schema::hasTable('member_notifications')) {
            return;
        }
        foreach (DB::table('member_moves')->orderBy('member_id')->get(['member_id', 'user_id']) as $move) {
            $rows = DB::table('member_notifications')->where('member_id', $move->member_id)->get(['type', 'created_at']);
            foreach ($rows as $row) {
                DB::table('notifications')->where('user_id', $move->user_id)->where('surface', 'manage')
                    ->where('type', (string) $row->type)->where('created_at', $row->created_at)->update(['surface' => 'app']);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('notifications', 'surface')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_surface_index');
                $table->dropColumn('surface');
            });
        }
    }
};

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bekleyen tablo güncellemesi panelin her sayfasında (oturum bilgisi `pending_updates`; panel üstte uyarı gösterir):
 * yalnızca Sistem Sağlığı'nı görebilene. Önceden yalnızca Sistem Sağlığı'na giren görüyordu; ötekiler yalnızca
 * "veritabanı hatası" alıyordu.
 */
class PendingUpdatesNoticeTest extends TestCase
{
    public function test_admin_sees_pending_table_updates(): void
    {
        $h = $this->admin();
        $this->getJson('/v1/me', $h)->assertOk()->assertJsonPath('pending_updates', 0);

        DB::table('migrations')->where('migration', 'like', '%create_user_tokens_and_passkeys')->delete();
        $this->getJson('/v1/me', $h)->assertOk()->assertJsonPath('pending_updates', 1);
    }

    public function test_others_do_not_get_the_notice(): void
    {
        DB::table('migrations')->where('migration', 'like', '%create_user_tokens_and_passkeys')->delete();
        $this->getJson('/v1/me', $this->as('author', 'yazar'))->assertOk()->assertJsonPath('pending_updates', 0);
    }
}

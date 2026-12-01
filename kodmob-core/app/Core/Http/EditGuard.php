<?php

namespace App\Core\Http;

use App\Core\Exceptions\DomainException;
use App\Core\Support\Clock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Çakışma koruması (docs/birlikte-calisma-raporu.md): iki kişi aynı kaydı açıp kaydederse, sonra kaydeden öncekinin
 * değişikliğini sessizce silmesin. Panel kaydı açtığı andaki sürümü (`modified`) `If-Match: "<modified>"` başlığıyla
 * gönderir; kayıt o andan sonra değiştiyse 412 `km_edit_conflict` (kim, ne zaman). Başlık yoksa denetim yok
 * (API istemcileri, Jarvis, eski panel); `If-Match: *` bilerek üstüne yazar.
 *
 *   EditGuard::assertFresh($request, $item['modified'], 'project', $id);
 */
final class EditGuard
{
    public static function assertFresh(Request $request, ?string $current, string $subjectType, int $id): void
    {
        $expected = self::expected($request);
        if ($expected === null || $current === null) {
            return;
        }
        $was = strtotime($expected);
        $now = strtotime($current);
        if ($was === false || $now === false || $was >= $now) {
            return;
        }
        // Son değiştiren: işlem geçmişindeki son kayıt (kaydetme olayı yazıldıktan sonra).
        $event = DB::table('events')->where('subject_type', $subjectType)->where('subject_id', $id)->orderByDesc('id')->first(['user_id']);
        $user = $event?->user_id ? DB::table('users')->where('id', $event->user_id)->first(['id', 'display_name', 'username']) : null;

        throw new DomainException('km_edit_conflict', 'Bu kayıt siz açtıktan sonra değiştirildi.', 412, [
            'modified' => Clock::atom($current),
            'by' => $user ? (string) ($user->display_name ?: $user->username) : null,
            'by_id' => $user ? (int) $user->id : null,
            'self' => $user !== null && (int) $user->id === (int) $request->user()?->id,
        ]);
    }

    /** `If-Match` başlığındaki sürüm (tırnaklı ya da tırnaksız; zayıf `W/` öneki atılır); yoksa ya da `*` ise null. */
    private static function expected(Request $request): ?string
    {
        $value = trim((string) $request->header('If-Match', ''));
        $value = trim((string) preg_replace('#^W/#', '', $value), " \t\"");

        return $value === '' || $value === '*' ? null : $value;
    }
}

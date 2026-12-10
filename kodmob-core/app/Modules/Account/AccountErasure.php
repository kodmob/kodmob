<?php

namespace App\Modules\Account;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Hooks\ErasesPersonalData;
use App\Core\Modules;
use App\Modules\Auth\Models\User;
use App\Modules\Media\MediaLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Kişinin kendi hesabını silmesi (6.0, K58; KVKK; Hesabım › Profil). Yalnızca yönetime giremeyen kişi (Üye ve
 * projenin yönetimsiz rolleri) kendi hesabını siler: yönetime girebilenin hesabını Kullanıcılar'dan yönetici pasife
 * alır (son yönetici, sahipsiz kalan yönetim işleri). Onay: şifresi olan hesapta şifre, her hesapta onay sözcüğü.
 *
 * Silinen: hesap satırı, oturumlar, jetonlar, geçiş anahtarları, dış hesaplar, bilinen cihazlar, fotoğraf ve her
 * modülün kişiye bağlı verisi (Core\Hooks\ErasesPersonalData: bildirimler, anlık bildirim cihazları, içerik kayıtları
 * Silinenler'e ve kişiden ayrılır, kullanılmayan yüklemeler, Jarvis konuşmaları; paketler kendi tablolarını). İşlem
 * Geçmişi yönetimin kaydıdır, kalır (kişinin girişleri zaten yazılmaz).
 */
final class AccountErasure
{
    /** Onay sözcüğü: arayüzün dilindeki (SİL, DELETE…); harf büyüklüğü ve Türkçe İ / I farkı sayılmaz. */
    public const WORDS = ['SİL', 'SIL', 'DELETE', 'LÖSCHEN', 'LOSCHEN', 'حذف'];

    /** @param array{password?:string,confirm?:string} $input */
    public static function erase(User $user, array $input): void
    {
        if ($user->canAccessPanel()) {
            throw new DomainException('km_account_manager_delete', 'Yönetime girebilen hesap buradan silinemez; site yöneticisine başvurun.', 409);
        }
        $errors = [];
        $hash = (string) $user->getAuthPassword();
        if ($hash !== '' && ! Hash::check((string) ($input['password'] ?? ''), $hash)) {
            $errors['password'] = 'Şifre hatalı.';
        }
        if (! in_array(mb_strtoupper(trim((string) ($input['confirm'] ?? ''))), self::WORDS, true)) {
            $errors['confirm'] = 'Onaylamak için SİL yazın.';
        }
        if ($errors) {
            throw ValidationException::fields($errors);
        }
        self::purge($user);
    }

    /** Kişiyi ve ona bağlı her şeyi siler (onay sorulmadan; `erase()` sorar). */
    public static function purge(User $user): void
    {
        $id = (int) $user->id;
        foreach (Modules::with(ErasesPersonalData::class) as $module) {
            $module->erasePersonalData($id);
        }
        $avatar = (int) $user->avatar_id;
        DB::transaction(static function () use ($id) {
            foreach (['refresh_tokens', 'user_tokens', 'user_passkeys', 'user_identities', 'known_devices', 'handoff_tokens'] as $table) {
                DB::table($table)->where('user_id', $id)->delete();
            }
            DB::table('users')->where('id', $id)->delete();
        });
        if ($avatar > 0) {
            MediaLibrary::delete($avatar);
        }
    }
}

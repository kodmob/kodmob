<?php

namespace App\Modules\Account\Http;

use App\Core\Activity\Activity;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\Support\Text;
use App\Modules\Account\AccountErasure;
use App\Modules\Account\AccountExport;
use App\Modules\Account\AccountView;
use App\Modules\Account\ContactPreferences;
use App\Modules\Account\EmailChange;
use App\Modules\Account\ExternalLogin;
use App\Modules\Account\PhoneChange;
use App\Modules\Account\Privacy;
use App\Modules\Account\PublicProfile;
use App\Modules\Auth\Http\AuthController;
use App\Modules\Auth\Models\User;
use App\Modules\Media\MediaLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Kişinin kendi hesap bilgileri (6.0, Hesabım › Profil; herkese açık, jeton yeterli). Yanıt hesabın görünümü
 * (AccountView, `GET /auth/me` ile aynı).
 *
 *   PUT    /me                  { display_name, email } ad hemen; e-posta yeni adres doğrulanınca (K54)
 *   POST   /me/email/confirm    { code } yeni adrese gelen kod
 *   POST   /me/email/resend     kodu yeniden gönderir (saatte 3)
 *   DELETE /me/email            bekleyen değişiklikten vazgeçer
 *   POST   /me/avatar           (multipart `file`) fotoğraf; eskisi silinir
 *   DELETE /me/avatar           fotoğrafı kaldırır (baş harfler)
 *
 *   PUT    /me/phone            { phone } SMS varsa yeni numaraya kod gider, kod girilince geçer; yoksa doğrudan (K57);
 *                                boş numara telefonu kaldırır
 *   POST   /me/phone/confirm    { code } numaraya gelen kod
 *   POST   /me/phone/resend     kodu yeniden gönderir (saatte 3)
 *   DELETE /me/phone/pending    bekleyen değişiklikten vazgeçer
 *   DELETE /me                  { password, confirm } hesabı siler (K58; yönetime giremeyen kişi)
 *   GET|PUT /me/privacy          herkese açık profil, aranabilirlik, alan açıklığı ve değerleri (K59)
 *   GET    /me/export           kişinin verisi, JSON dosyası (K59)
 *   GET|PUT /me/contact          duyuru iletileri için e-posta / SMS izni, iletilerin dili (K60)
 *   GET    /me/identities       bağlı hesaplar (Google, Apple… paketlerden; K61)
 *   POST   /me/identities/{m}   bağlamanın başı → { url } (tarayıcı oraya gider, dönüş Giriş yöntemleri'ne)
 *   DELETE /me/identities/{m}   bağı kaldırır (son giriş yöntemi kaldırılamaz)
 */
final class MeController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $this->input($request);
        $changes = [];
        if (array_key_exists('display_name', $input)) {
            $name = mb_substr(Text::field($input['display_name']), 0, 120);
            if (mb_strlen($name) < 2) {
                throw ValidationException::field('display_name', 'Ad en az 2 karakter olmalı.');
            }
            if ($name !== (string) $user->display_name) {
                $changes['display_name'] = ['label' => 'Ad', 'from' => (string) $user->display_name, 'to' => $name];
                $user->display_name = $name;
            }
        }
        if (array_key_exists('email', $input)) {
            EmailChange::start($user, (string) $input['email']);
        }
        if ($changes) {
            $user->save();
            PublicProfile::forget((int) $user->id);
            Activity::type('profile.updated');
            Activity::subject('user', (int) $user->id, (string) $user->display_name);
            Activity::with(['changes' => $changes, 'fields' => []]);
        }

        return $this->noStore(AccountView::of($user->refresh()));
    }

    public function confirmEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $old = EmailChange::confirm($user, (string) self::confirmSchema()->validate($this->input($request))['code']);
        Activity::type('profile.email_changed');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);
        Activity::with(['changes' => ['email' => ['label' => 'E-posta', 'from' => $old, 'to' => (string) $user->email]], 'fields' => []]);

        return $this->noStore(AccountView::of($user->refresh()));
    }

    public function resendEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        EmailChange::resend($user);

        return $this->noStore(AccountView::of($user));
    }

    public function cancelEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        EmailChange::cancel($user);

        return $this->noStore(AccountView::of($user->refresh()));
    }

    public function avatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $id = (new MediaLibrary)->storeUpload($request->file('file'), 'avatar');
        $old = (int) $user->avatar_id;
        $user->avatar_id = $id;
        $user->save();
        PublicProfile::forget((int) $user->id);
        if ($old > 0) {
            MediaLibrary::delete($old);
        }

        return $this->noStore(AccountView::of($user));
    }

    public function removeAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $old = (int) $user->avatar_id;
        if ($old > 0) {
            $user->avatar_id = null;
            $user->save();
            PublicProfile::forget((int) $user->id);
            MediaLibrary::delete($old);
        }

        return $this->noStore(AccountView::of($user));
    }

    public function phone(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $before = (string) $user->phone;
        PhoneChange::start($user, (string) (self::phoneSchema()->validate($this->input($request))['phone'] ?? ''));
        if ((string) $user->phone !== $before) {
            self::phoneChanged($user, $before);
        }

        return $this->noStore(AccountView::of($user->refresh()));
    }

    public function confirmPhone(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $old = PhoneChange::confirm($user, (string) self::confirmSchema()->validate($this->input($request))['code']);
        self::phoneChanged($user, $old);

        return $this->noStore(AccountView::of($user->refresh()));
    }

    public function resendPhone(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        PhoneChange::resend($user);

        return $this->noStore(AccountView::of($user));
    }

    public function cancelPhone(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        PhoneChange::cancel($user);

        return $this->noStore(AccountView::of($user->refresh()));
    }

    /** Hesabı siler; yenileme çerezi de düşer (sayfa giriş sayfasına döner). */
    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        AccountErasure::erase($user, self::deleteSchema()->validate($this->input($request)));

        return $this->noStore(['deleted' => true])->withCookie(AuthController::cookie('', $request, true));
    }

    public function privacy(Request $request): JsonResponse
    {
        return $this->noStore(Privacy::of($request->user()));
    }

    public function savePrivacy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // Şema türü denetler; kaydedilen yalnızca gönderilen alanlar (gönderilmeyen ayar değişmez).
        $input = $this->input($request);
        self::privacySchema()->validate($input);
        Privacy::save($user, $input);

        return $this->noStore(Privacy::of($user->refresh()));
    }

    /** Kişinin verisi: indirilecek JSON dosyası. */
    public function export(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $name = 'hesabim-'.preg_replace('/[^a-z0-9-]/', '', mb_strtolower((string) $user->username)).'-'.date('Ymd').'.json';

        return response((string) json_encode(AccountExport::of($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function contact(Request $request): JsonResponse
    {
        return $this->noStore(ContactPreferences::of($request->user()));
    }

    public function saveContact(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $this->input($request);
        self::contactSchema()->validate($input);
        ContactPreferences::save($user, array_intersect_key($input, array_flip(['email', 'sms', 'locale'])));

        return $this->noStore(ContactPreferences::of($user->refresh()));
    }

    public function identities(Request $request): JsonResponse
    {
        return $this->noStore(['accounts' => ExternalLogin::accounts($request->user())]);
    }

    public function linkIdentity(Request $request, string $method): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->noStore(['url' => ExternalLogin::linkUrl($user, $method, (string) ($this->input($request)['locale'] ?? ''))]);
    }

    public function unlinkIdentity(Request $request, string $method): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        ExternalLogin::unlink($user, $method);

        return $this->noStore(['accounts' => ExternalLogin::accounts($user)]);
    }

    public static function privacySchema(): Schema
    {
        return Schema::object([
            // `visible` (alan → herkese açık mı: about, phone, projenin alanları) ve `values` (alan → değer) nesne; Privacy::save süzer.
            'profile' => Field::boolean()->optional()->describe('Herkese açık profil açık mı.'),
            'searchable' => Field::boolean()->optional()->describe('Profil arama motorlarına açık mı (kapalıysa noindex).'),
        ]);
    }

    public static function contactSchema(): Schema
    {
        return Schema::object([
            'email' => Field::boolean()->optional()->describe('Duyuru ve bilgilendirme iletileri e-postayla gelsin mi.'),
            'sms' => Field::boolean()->optional()->describe('Duyuru ve bilgilendirme iletileri SMS ile gelsin mi.'),
            'locale' => Field::string()->optional()->max(10)->describe('İletilerin dili (tr, en ya da içe aktarılan); boş: varsayılan.'),
        ]);
    }

    private static function phoneChanged(User $user, string $old): void
    {
        Activity::type('profile.phone_changed');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);
        Activity::with(['changes' => ['phone' => ['label' => 'Telefon', 'from' => $old, 'to' => (string) $user->phone]], 'fields' => []]);
    }

    public static function phoneSchema(): Schema
    {
        return Schema::object([
            'phone' => Field::string()->optional()->max(30)->describe('Ülke koduyla telefon (+90 532 000 00 00); boş: telefonu kaldırır.'),
        ]);
    }

    public static function deleteSchema(): Schema
    {
        return Schema::object([
            'password' => Field::string()->optional()->max(200)->describe('Şifresi olan hesapta şifre.'),
            'confirm' => Field::string('Onaylamak için SİL yazın.')->max(20)->describe('Onay sözcüğü: SİL (ya da DELETE).'),
        ]);
    }

    public static function schema(): Schema
    {
        return Schema::object([
            'display_name' => Field::string()->optional()->max(120)->describe('Görünen ad (en az 2 karakter).'),
            'email' => Field::email()->optional()->max(190)->describe('Yeni e-posta: kod bu adrese gider, kod girilince geçer (K54).'),
        ]);
    }

    public static function confirmSchema(): Schema
    {
        return Schema::object([
            'code' => Field::string('Doğrulama kodunu girin.')->max(20)->describe('Yeni adrese gelen 6 haneli kod.'),
        ]);
    }
}

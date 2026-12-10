<?php

namespace App\Core\Security;

use App\Core\Http\MessageCatalog;

/**
 * Giriş yöntemi (6.0, §8; Core\Hooks\ProvidesLoginMethods): yöntem kendini tanıtır, giriş sayfası onu buna göre çizer.
 * Kimliği yöntemin kendi ucu doğrular; ardından herkes aynı zincirden geçer (Modules\Account\LoginChain: hesap durumu,
 * iki adımlı doğrulama, oturum, sonraki adım).
 *
 *   key     `password`, `passkey`, `google`…: oturumun ve işlem geçmişinin yöntemi
 *   label   düğmenin ya da formun adı (Türkçe; isteğin dilinde döner)
 *   icon    simge adı
 *   kind    form (kullanıcı adı / e-posta + şifre) | passkey (cihazın anahtarı) | redirect (`url`'ye gider; Google, Apple)
 *           | code (telefona ya da e-postaya kod)
 *   strong  ikinci adımın yerini tutar mı (geçiş anahtarı: cihaz + PIN / biyometri). Tutmayan yöntemde hesabın iki
 *           adımlı doğrulaması açıksa zincir kodu ister (G3: yöntem ne olursa olsun)
 *   order   giriş sayfasındaki sırası (küçük önce)
 */
final readonly class LoginMethod
{
    public const KINDS = ['form', 'passkey', 'redirect', 'code'];

    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public string $kind,
        public bool $strong = false,
        public int $order = 50,
        public string $url = '',
    ) {
        if (! in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Bilinmeyen giriş yöntemi türü: '.$kind);
        }
    }

    /** @return array{key:string,label:string,icon:string,kind:string,url?:string} giriş sayfasına */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => MessageCatalog::text($this->label), 'icon' => $this->icon, 'kind' => $this->kind]
            + ($this->url !== '' ? ['url' => $this->url] : []);
    }
}

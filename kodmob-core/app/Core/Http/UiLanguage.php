<?php

namespace App\Core\Http;

use App\Core\Support\Options;
use App\Core\Support\PanelUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * İsteğin arayüz dili (6.0, K41): sunucunun kullanıcıya giden metinleri (hata mesajları, alan hataları) bu dilde döner;
 * çeviri MessageCatalog::translate'te. Ön yüz dili `X-Kodmob-Lang` başlığıyla gönderir (kodmob-frontend
 * services/language.js: `<html lang>`; panelde arayüzün, sitede sayfanın dili). Tarayıcının `Accept-Language`'ı
 * okunmaz: işletim sisteminin dilidir, sayfanınki değil. Dil gelmezse ya da kurulu değilse (çatıyla gelen Türkçe ve
 * İngilizce, içe aktarılan panel dilleri) yönetimin dili: sitenin varsayılanından (PanelUrl::locale).
 */
final class UiLanguage
{
    /** Çatıyla gelen arayüz dilleri; içe aktarılanlar `panel_languages` ayarında (Modules\System\PanelLanguage). */
    public const BUILT_IN = ['tr' => 'Türkçe', 'en' => 'English'];

    public const OPTION = 'panel_languages';

    public const HEADER = 'X-Kodmob-Lang';

    /** Kişinin yönetimin kullanıcı menüsünde seçtiği panel dili (`users.preferences`; Modules\System\PanelLanguageController). */
    public const PREFERENCE = 'panel_language';

    /** using() süresince geçerli dil (e-posta, bildirim: alıcının dili). */
    private static ?string $forced = null;

    /**
     * `$fn` boyunca sunucunun metinleri `$lang` dilinde: isteğin dili değil, alıcınınki (e-posta, bildirim). Komut
     * satırında da çalışır.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public static function using(string $lang, callable $fn): mixed
    {
        $before = self::$forced;
        self::$forced = $lang;
        try {
            return $fn();
        } finally {
            self::$forced = $before;
        }
    }

    /**
     * Alıcının dili (e-posta, SMS, bildirim): kişinin seçtiği ileti dili (Hesabım › İletişim tercihleri, `users.locale`;
     * 6.0 K60), yoksa yönetimde seçtiği panel dili, o da yoksa yönetimin dili; kurulu olmayan dil sayılmaz. Kişinin
     * kimliği ya da kaydı (`locale` ve `preferences` sütunları okunur); kişi yoksa yönetimin dili.
     */
    public static function of(int|object|null $user): string
    {
        $row = is_object($user) ? $user : ($user ? DB::table('users')->where('id', $user)->first(['locale', 'preferences']) : null);
        $locale = (string) ($row->locale ?? '');
        if ($locale !== '' && self::installed($locale)) {
            return $locale;
        }
        $raw = $row->preferences ?? null;
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $raw;
        $code = is_array($data) && is_string($data[self::PREFERENCE] ?? null) ? $data[self::PREFERENCE] : '';

        return $code !== '' && self::installed($code) ? $code : PanelUrl::locale();
    }

    /** E-posta adresinin sahibinin dili (adresle girilen alıcı: sağlık raporu); kullanıcının değilse yönetimin dili. */
    public static function ofEmail(string $email): string
    {
        return self::of($email !== '' ? DB::table('users')->where('email', $email)->first(['locale', 'preferences']) : null);
    }

    /**
     * Seçilebilen diller: çatıyla gelenler ve içe aktarılanlar (Hesabım › İletişim tercihleri).
     *
     * @return list<array{code:string,name:string}>
     */
    public static function choices(): array
    {
        $out = [];
        foreach (self::BUILT_IN as $code => $name) {
            $out[] = ['code' => $code, 'name' => $name];
        }
        foreach (self::stored() as $code => $entry) {
            if (! isset(self::BUILT_IN[$code])) {
                $name = $entry['name'] ?? '';
                $out[] = ['code' => (string) $code, 'name' => is_string($name) && $name !== '' ? $name : (string) $code];
            }
        }

        return $out;
    }

    /** Bu isteğin dili (istekte bir kez bulunur, isteğin kendisinde saklanır). */
    public static function current(): string
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        $request = app()->bound('request') ? app('request') : null;
        if (! $request instanceof Request) {
            return PanelUrl::locale();
        }
        $known = $request->attributes->get('km_ui_language');
        if (is_string($known)) {
            return $known;
        }
        $lang = self::detect((string) $request->header(self::HEADER, ''));
        $request->attributes->set('km_ui_language', $lang);

        return $lang;
    }

    /** Gelen dil (`pt-BR` → önce pt-br, sonra pt) kuruluysa o, değilse yönetimin dili. */
    public static function detect(string $lang): string
    {
        $lang = strtolower(trim($lang));
        foreach (array_unique([$lang, explode('-', $lang)[0]]) as $code) {
            if ($code !== '' && self::installed($code)) {
                return $code;
            }
        }

        return PanelUrl::locale();
    }

    public static function installed(string $code): bool
    {
        return isset(self::BUILT_IN[$code]) || isset(self::stored()[$code]);
    }

    /** İçe aktarılan dilin sunucu mesajları: kod → metin. @return array<string,string> */
    public static function imported(string $code): array
    {
        $messages = self::stored()[$code]['messages'] ?? [];

        return is_array($messages) ? array_filter($messages, 'is_string') : [];
    }

    /** @return array<string,array<string,mixed>> */
    private static function stored(): array
    {
        $stored = Options::get(self::OPTION, []);

        return is_array($stored) ? $stored : [];
    }
}

<?php

namespace App\Modules\Auth\Http;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Http\MessageCatalog;
use App\Modules\Auth\Services\FormMemory;
use App\Modules\Auth\Services\UserPreferences;
use Illuminate\Http\Request;

/**
 * Kişiye özel tercihler (UserPreferences). İşlem geçmişine yazılmaz.
 *
 *   GET    /me/quick-actions     { keys: [...] | null }   null: hiç düzenlemedi (panel varsayılanı gösterir)
 *   PUT    /me/quick-actions     { keys: [...] }          Diğer İşlemler > Hızlı İşlemler, sırasıyla, en fazla 12
 *   DELETE /me/quick-actions                              varsayılana dön
 *   GET    /me/form-memory/{form}  { values, history }   form belleği (FormMemory: son değerler, öneri geçmişi)
 *   PUT    /me/form-memory/{form}  { values: {alan: metin}, defaults?: [alan] }   hatırla
 *   DELETE /me/form-memory/{form}                         unut
 *
 * Anahtarlar panelin işlem kataloğundadır (kodmob-frontend/src/panel/operations.js); sunucu yalnızca biçimi
 * denetler. Katalogdan kalkan ya da yetkisi olmayan anahtarı panel göstermez.
 */
final class PreferencesController extends Controller
{
    public const QUICK_ACTIONS = 'quick_actions';

    public const QUICK_ACTIONS_MAX = 12;

    public function quickActions(Request $request): array
    {
        return ['keys' => $this->keys($request)];
    }

    public function saveQuickActions(Request $request): array
    {
        $keys = $this->input($request)['keys'] ?? null;
        if (! is_array($keys)) {
            throw ValidationException::field('keys', 'İşlem listesi gönderin.');
        }
        $clean = [];
        foreach ($keys as $key) {
            if (! is_string($key) || ! preg_match('/^[a-z0-9][a-z0-9:_-]{0,59}$/', $key)) {
                throw ValidationException::field('keys', 'Geçersiz işlem anahtarı.');
            }
            $clean[$key] = true;
        }
        if (count($clean) > self::QUICK_ACTIONS_MAX) {
            throw ValidationException::field('keys', MessageCatalog::format('Hızlı İşlemler\'e en fazla {count} işlem eklenir.', ['count' => self::QUICK_ACTIONS_MAX]));
        }
        UserPreferences::set($request->user(), self::QUICK_ACTIONS, array_keys($clean));

        return ['keys' => $this->keys($request)];
    }

    public function resetQuickActions(Request $request): array
    {
        UserPreferences::forget($request->user(), self::QUICK_ACTIONS);

        return ['keys' => null];
    }

    /** @return list<string>|null */
    private function keys(Request $request): ?array
    {
        $keys = UserPreferences::get($request->user(), self::QUICK_ACTIONS);

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : null;
    }

    // ------------------------------------------------------------ form belleği
    public function formMemory(Request $request, string $form): array
    {
        return FormMemory::get($request->user(), $this->form($form));
    }

    public function rememberForm(Request $request, string $form): array
    {
        $input = $this->input($request);
        $values = $input['values'] ?? null;
        $defaults = $input['defaults'] ?? [];
        if (! is_array($values) || ($values !== [] && array_is_list($values)) || count($values) > FormMemory::FIELDS) {
            throw ValidationException::field('values', MessageCatalog::format('Alan → değer listesi gönderin (en çok {count} alan).', ['count' => FormMemory::FIELDS]));
        }
        foreach ($values as $field => $value) {
            if (! is_string($field) || ! preg_match(FormMemory::FIELD, $field) || ! (is_string($value) || is_numeric($value) || $value === null)) {
                throw ValidationException::field('values', 'Geçersiz alan ya da değer.');
            }
        }
        if (! is_array($defaults) || ! array_is_list($defaults) || array_filter($defaults, static fn ($d) => ! is_string($d) || ! preg_match(FormMemory::FIELD, $d))) {
            throw ValidationException::field('defaults', 'Varsayılan alanların listesini gönderin.');
        }

        return FormMemory::remember($request->user(), $this->form($form), array_map(static fn ($v) => (string) ($v ?? ''), $values), $defaults);
    }

    public function forgetForm(Request $request, string $form): array
    {
        FormMemory::forget($request->user(), $this->form($form));

        return ['values' => [], 'history' => []];
    }

    private function form(string $form): string
    {
        if (! preg_match(FormMemory::FORM, $form)) {
            throw ValidationException::field('form', 'Geçersiz form adı.');
        }

        return $form;
    }
}

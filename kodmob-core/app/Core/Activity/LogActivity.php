<?php

namespace App\Core\Activity;

use App\Core\Content\Types;
use App\Core\Events\Event;
use App\Core\Events\EventBus;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use Closure;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paneldeki her başarılı yazma isteğini İşlem Geçmişi'ne yazar (genel işlem kaydı).
 *
 * - Olay türü: `Activity::type()` ile verilen, yoksa rotanın adı (`users.update`).
 * - Kayıt: `Activity::subject()`, yoksa rotadaki `{type}` ve `{id}`.
 * - Ayrıntı: `Activity::with()` + değiştirilen alanların adları (değerleri değil;
 *   şifre, anahtar gibi alanlar adıyla bile yazılmaz).
 * - Okuma istekleri (GET) yazılmaz; `Activity::force()` ya da rotada
 *   `->defaults('activity', true)` ile yazılır (ör. yedek indirme).
 * - `->defaults('activity', false)`: yazma isteği de yazılmaz (iş tetikleme, önizleme, okundu işareti).
 * - Hata dönen istek (4xx/5xx) yazılmaz: olmayan işlem geçmişe girmez.
 * - İşlem Geçmişi yönetimin kaydıdır: yönetime giremeyen kişinin (Üye; 6.0) kendi hesabındaki işlemleri yazılmaz
 *   (girişi de yazılmaz: Account\LoginChain).
 *
 * Kayıt yazılamazsa istek bozulmaz; uygulama günlüğüne düşer.
 */
final class LogActivity
{
    private const SECRET = '/pass|token|secret|key|otp|code/i';

    /** 6.x takma adlarının (K68, eski `admin/…` adresleri) rota adı öneki: rota önbelleği adların tekil olmasını ister. */
    public const LEGACY = 'legacy.';

    public function __construct(private readonly EventBus $events) {}

    /**
     * Kişinin işlemleri yazılır mı: sitenin üyesininkiler yazılmaz, yalnızca app'te çalışan personelinki yazılır (6.0, 4e,
     * K88). App'in İşlemlerim'i de yalnızca ona görünür (Account\AccountView `activity`).
     */
    public static function records(User $user): bool
    {
        return $user->can(Capability::ACCESS_PANEL) || (string) $user->role !== Roles::MEMBER;
    }

    /**
     * Rotanın olay türü: `->defaults('event', …)` (aynı işi yapan ikinci uç adsızdır), yoksa adı; takma adın öneki
     * atılır, adsız rotanın türü yok. Sözleşme de bunu okur (Contracts).
     */
    public static function eventOf(Route $route): ?string
    {
        $name = $route->defaults['event'] ?? $route->getName();
        if (! is_string($name)) {
            return null;
        }
        $name = str_starts_with($name, self::LEGACY) ? substr($name, strlen(self::LEGACY)) : $name;

        // Adsız rota: önbellekte Laravel `generated::…` adı verir; takma adların adsızları önekten ibarettir.
        return $name === '' || str_contains($name, '::') ? null : $name;
    }

    public function handle(Request $request, Closure $next): Response
    {
        Activity::reset();
        $response = $next($request);

        try {
            $this->record($request, $response);
        } catch (\Throwable $e) {
            Log::warning('[Kodmob] işlem kaydı yazılamadı: '.$e->getMessage());
        } finally {
            Activity::reset();
        }

        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        $state = Activity::state();
        $route = $request->route();
        $read = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        if ($state['skip'] || $response->getStatusCode() >= 400 || ! $route || ($route->defaults['activity'] ?? null) === false) {
            return;
        }
        $user = $request->user();
        if ($user && ! self::records($user)) {
            return;
        }
        if ($read && ! $state['force'] && empty($route->defaults['activity'])) {
            return;
        }
        $type = $state['type'] ?? (string) self::eventOf($route);
        if (! preg_match('/^[a-z_]+(\.[a-z_]+)+$/', $type)) {
            return;
        }

        $params = $route->parameters();
        $subject = $state['subject'] ?? [
            // Rotadaki içerik türü (projects) → kayıt türü (project).
            'type' => (Types::editable()[$params['type'] ?? ''] ?? null)?->recordKind() ?? explode('.', $type)[0],
            'id' => (int) ($params['id'] ?? 0),
            'label' => '',
        ];

        $payload = $state['payload'];
        if (! $read && ! isset($payload['fields'])) {
            $fields = array_values(array_filter(array_keys($this->input($request)), static fn ($k) => is_string($k) && ! preg_match(self::SECRET, $k)));
            if ($fields) {
                $payload['fields'] = array_slice($fields, 0, 30);
            }
        }

        $this->events->publish(new Event(
            $type,
            (string) $subject['type'],
            (int) $subject['id'],
            $payload,
            [],
            $request->user() ? (int) $request->user()->id : null,
            null,
            null,
            (string) ($subject['label'] ?? ''),
            (string) $request->ip(),
        ));
    }

    private function input(Request $request): array
    {
        $json = $request->isJson() ? $request->json()->all() : null;

        return is_array($json) ? $json : $request->post();
    }
}

<?php

namespace App\Core\Planning;

use App\Core\Exceptions\DomainException;
use App\Core\Hooks\ProvidesPlannedActions;
use App\Core\Http\MessageCatalog;
use App\Core\Modules;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Açık modüllerin planlanabilir işleri (1.1; Core\Hooks\ProvidesPlannedActions). Çatı işi saklamaz ve zamanlamaz: planlayıcı
 * (ör. Görevler paketi) listeyi buradan alır, vakti gelince run()'ı çağırır. Hata planlayıcıya sıçramaz, `failed` döner.
 */
final class PlannedActions
{
    /** @return array<string, PlannedAction> anahtara göre; aynı anahtarı ilk bildiren modül kazanır */
    public static function all(): array
    {
        $all = [];
        foreach (Modules::with(ProvidesPlannedActions::class) as $module) {
            foreach ($module->plannedActions() as $action) {
                $all[$action->key] ??= $action;
            }
        }

        return $all;
    }

    public static function find(string $key): ?PlannedAction
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Kullanıcının planlayabildiği işler (panelin seçicisi). Yalnızca yerelde çalışan iş, kurulum yerel değilse
     * `available: false` ile gelir: planlanır ama çalışmaz, planlayıcı bunu söyler.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(?Authenticatable $user): array
    {
        $local = self::isLocalInstall();
        $list = array_filter(self::all(), static fn (PlannedAction $a) => $a->can === '' || ($user && method_exists($user, 'can') && $user->can($a->can)));

        return array_values(array_map(static fn (PlannedAction $a) => $a->toArray() + ['available' => ! $a->local || $local], $list));
    }

    /**
     * İşi bir tur çalıştırır. Modülü kapalı ya da kaldırılmış iş, yerel olmayan kurulumda yerel iş ve hata
     * `failed` olur.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $state
     */
    public static function run(string $key, array $params, array $state = []): PlannedResult
    {
        $action = self::find($key);
        if (! $action) {
            return PlannedResult::failed(MessageCatalog::text('İş bulunamadı: modülü kapalı ya da kaldırılmış.'));
        }
        if ($action->local && ! self::isLocalInstall()) {
            return PlannedResult::failed(MessageCatalog::text('Bu iş yalnızca bu bilgisayarda çalışan kurulumda (masaüstü uygulaması ya da localhost) yapılır.'));
        }
        try {
            $result = ($action->run)($params, $state);
        } catch (DomainException $e) {
            return PlannedResult::failed($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return PlannedResult::failed(MessageCatalog::text('İş beklenmeyen bir hata verdi; ayrıntı hata günlüğünde.'));
        }

        return $result instanceof PlannedResult ? $result : PlannedResult::failed(MessageCatalog::text('İş geçerli bir sonuç döndürmedi.'));
    }

    /** Kurulum bu bilgisayarda mı: sitenin adresi (APP_URL) yerel. Masaüstü uygulaması 127.0.0.1 verir. */
    public static function isLocalInstall(): bool
    {
        $host = strtolower(trim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '[]'));

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost');
    }
}

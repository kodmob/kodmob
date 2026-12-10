<?php

namespace App\Modules\History;

use App\Core\Activity\EventGroups;
use App\Core\Exceptions\DomainException;
use App\Core\Http\UiSurface;
use App\Core\Security\Capability;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Query\Builder;

/**
 * İşlem Geçmişi görünürlüğü:
 *
 * - `mine` (İşlemlerim, varsayılan): yalnızca kullanıcının kendi işlemleri. Herkes görür. Yüzey verilirse (6.0, K19,
 *   K89) yalnızca orada yapılanlar: app'inki app'te yapılanlar, yönetiminki ötekiler (eski ve başlıksız kayıtlar da).
 * - `all` (Tüm İşlemler): `km_view_all_history` yetkisi olan herkesin bütün işlemlerini;
 *   diğerleri yetkilerinin ilgili olduğu grupların (EventGroups::DEPARTMENTS)
 *   işlemlerini ve kendi işlemlerini görür.
 */
final class HistoryScope
{
    public const MINE = 'mine';

    public const ALL = 'all';

    private function __construct(
        public readonly string $scope,
        public readonly int $userId,
        /** null: sınırsız; boş dizi: yalnızca kendi işlemleri. */
        public readonly ?array $groups,
        /** İşlemlerim'in yüzeyi (UiSurface; null: hepsi). */
        public readonly ?string $surface = null,
    ) {}

    public static function for(User $user, string $scope, ?string $surface = null): self
    {
        if ($scope !== self::ALL) {
            return new self(self::MINE, (int) $user->id, [], UiSurface::clean($surface));
        }

        return new self(self::ALL, (int) $user->id, $user->can(Capability::VIEW_ALL_HISTORY) ? null : EventGroups::forCaps($user->capabilities()));
    }

    /** Sorguyu yüzeyde yapılanlara daraltır (Son işlemlerim kartı da kullanır). */
    public static function onSurface(Builder $query, ?string $surface, string $column = 'surface'): Builder
    {
        return match (UiSurface::clean($surface)) {
            UiSurface::APP => $query->where($column, UiSurface::APP),
            UiSurface::MANAGE => $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, '<>', UiSurface::APP)),
            default => $query,
        };
    }

    /** @return array{0:string,1:array}|null SQL koşulu ve değerleri; sınırsızsa null */
    public function sql(string $alias = 't'): ?array
    {
        if ($this->scope === self::MINE) {
            return match ($this->surface) {
                UiSurface::APP => ["{$alias}.user_id = ? AND {$alias}.surface = ?", [$this->userId, UiSurface::APP]],
                UiSurface::MANAGE => ["{$alias}.user_id = ? AND ({$alias}.surface IS NULL OR {$alias}.surface <> ?)", [$this->userId, UiSurface::APP]],
                default => ["{$alias}.user_id = ?", [$this->userId]],
            };
        }
        if ($this->groups === null) {
            return null;
        }
        if (! $this->groups) {
            return ["{$alias}.user_id = ?", [$this->userId]];
        }

        return ["({$alias}.user_id = ? OR {$alias}.group_key IN (".implode(',', array_fill(0, count($this->groups), '?')).'))', array_merge([$this->userId], $this->groups)];
    }

    public function allows(array $row): bool
    {
        if ((int) ($row['user_id'] ?? 0) === $this->userId || ($this->scope === self::ALL && $this->groups === null)) {
            return true;
        }

        return $this->scope === self::ALL && in_array((string) ($row['group_key'] ?? ''), $this->groups ?? [], true);
    }

    public function assertAllows(array $row): void
    {
        if (! $this->allows($row)) {
            throw new DomainException('km_forbidden', 'Bu işlemi görme yetkiniz yok.', 403);
        }
    }

    public function toArray(): array
    {
        return ['key' => $this->scope, 'groups' => $this->groups];
    }
}

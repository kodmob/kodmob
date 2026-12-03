<?php

namespace App\Core\Portal;

use App\Core\Content\Locales;
use Closure;

/**
 * 3. Arayüz (Üye & Uygulama Portalı) merkezi kayıt defteri.
 *
 * Çekirdekten modüllere bağımlılık kurmadan (ArchitectureTest) tüm açık modüllerin (`Module::portalRoles`,
 * `Module::portalGroups`, `Module::portalPages`), araç paketlerinin (`kodmob-tool.json` `portal`/`account`)
 * ve projenin kendi yapılandırmasının (`config/project.php` → `member_roles`, `portal`) tek noktada
 * birleşmesini sağlar. Yetki ve menü süzmesi her zaman sunucuda yapılır.
 */
final class PortalRegistry
{
    public const LAYOUTS = ['default', 'wide', 'full', 'custom'];

    /** @var array<string,array{label:string,permissions:list<string>,landing:?string,order:int}> */
    private static array $roles = [];

    /** @var array<string,array{key:string,label:array<string,string>|string,icon:?string,order:int}> */
    private static array $groups = [];

    /** @var array<string,array<string,mixed>> */
    private static array $pages = [];

    /** @var array<string,Closure(array<string,mixed>, ?array<string,mixed>): bool> */
    private static array $gates = [];

    /** @var array<string,Closure(array<string,mixed>, ?array<string,mixed>): mixed> */
    private static array $contexts = [];

    /**
     * Üye rolleri tanımlar (modülün `portalRoles()` kancası veya `config/project.php` `member_roles`).
     *
     * @param  array<string,array{label?:string,permissions?:list<string>,landing?:?string,order?:int}>  $roles
     */
    public static function defineRoles(array $roles): void
    {
        foreach ($roles as $slug => $def) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || ! preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) {
                continue;
            }
            $existing = self::$roles[$slug] ?? null;
            $perms = array_values(array_unique([
                ...($existing['permissions'] ?? []),
                ...array_map('strval', (array) ($def['permissions'] ?? [])),
            ]));
            self::$roles[$slug] = [
                'label' => (string) ($def['label'] ?? $existing['label'] ?? $slug),
                'permissions' => $perms,
                'landing' => array_key_exists('landing', $def) ? ($def['landing'] !== null ? (string) $def['landing'] : null) : ($existing['landing'] ?? null),
                'order' => (int) ($def['order'] ?? $existing['order'] ?? 50),
            ];
        }
    }

    /**
     * Portal menü gruplarını tanımlar (`workspace`, `operations`, `org`, `account`…).
     *
     * @param  list<array{key?:string,label?:array<string,string>|string,icon?:?string,order?:int}>  $groups
     */
    public static function defineGroups(array $groups): void
    {
        foreach ($groups as $g) {
            $key = strtolower(trim((string) ($g['key'] ?? '')));
            if ($key === '' || ! preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $key)) {
                continue;
            }
            self::$groups[$key] = [
                'key' => $key,
                'label' => $g['label'] ?? $key,
                'icon' => isset($g['icon']) ? (string) $g['icon'] : null,
                'order' => (int) ($g['order'] ?? 50),
            ];
        }
    }

    /**
     * Modül veya proje PHP kodundan Portal sayfaları kaydeder (`Module::portalPages()`).
     *
     * @param  list<array<string,mixed>>  $pages
     */
    public static function definePages(array $pages): void
    {
        foreach ($pages as $page) {
            $key = trim((string) ($page['key'] ?? ''));
            if ($key === '' || ! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key)) {
                continue;
            }
            $layout = (string) ($page['layout'] ?? 'default');
            if (! in_array($layout, self::LAYOUTS, true)) {
                $layout = 'default';
            }
            self::$pages[$key] = [
                'key' => $key,
                'path' => trim((string) ($page['path'] ?? $key), '/'),
                'page' => isset($page['page']) ? (string) $page['page'] : null,
                'module' => isset($page['module']) ? (string) $page['module'] : null,
                'custom' => (bool) ($page['custom'] ?? empty($page['page'])),
                'label' => is_array($page['label'] ?? null) ? $page['label'] : ['tr' => (string) ($page['label'] ?? $key)],
                'icon' => (string) ($page['icon'] ?? 'layers'),
                'group' => (string) ($page['group'] ?? (str_starts_with((string) ($page['can'] ?? ''), 'org') ? 'org' : 'workspace')),
                'layout' => $layout,
                'can' => (string) ($page['can'] ?? 'member'),
                'order' => (int) ($page['order'] ?? 50),
                'badge' => ($page['badge'] ?? null) instanceof Closure ? $page['badge'] : null,
            ];
        }
    }

    /**
     * Sayfa anahtarına özel dinamik erişim kuralı ekler.
     *
     * @param  Closure(array<string,mixed>, ?array<string,mixed>): bool  $check
     */
    public static function gate(string $key, Closure $check): void
    {
        self::$gates[$key] = $check;
    }

    /**
     * Public sayfalardaki üyeye özel gösterimler (`GET /v1/members/context`) için veri sağlayıcısı kaydeder.
     *
     * @param  Closure(array<string,mixed>, ?array<string,mixed>): mixed  $provider
     */
    public static function provideContext(string $key, Closure $provider): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,40}$/', $key)) {
            self::$contexts[$key] = $provider;
        }
    }

    /**
     * Tüm tanımlı üye rolleri (varsayılan `member` + modüller + `config/project.php` `member_roles`).
     *
     * @return array<string,array{label:string,permissions:list<string>,landing:?string,order:int}>
     */
    public static function roles(): array
    {
        $roles = [
            'member' => ['label' => 'Üye', 'permissions' => [], 'landing' => null, 'order' => 10],
        ] + self::$roles;

        foreach ((array) config('project.member_roles', []) as $slug => $def) {
            if (! is_array($def)) {
                continue;
            }
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || ! preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) {
                continue;
            }
            $existing = $roles[$slug] ?? null;
            $roles[$slug] = [
                'label' => (string) ($def['label'] ?? $existing['label'] ?? $slug),
                'permissions' => array_values(array_unique([
                    ...($existing['permissions'] ?? []),
                    ...array_map('strval', (array) ($def['permissions'] ?? [])),
                ])),
                'landing' => array_key_exists('landing', $def) ? ($def['landing'] !== null ? (string) $def['landing'] : null) : ($existing['landing'] ?? null),
                'order' => (int) ($def['order'] ?? $existing['order'] ?? 50),
            ];
        }

        uasort($roles, static fn (array $a, array $b) => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);

        return $roles;
    }

    /**
     * Menü grupları (varsayılanlar + modüller + `config/project.php` `portal.groups`).
     *
     * @return array<string,array{key:string,label:string,icon:?string,order:int}>
     */
    public static function groups(string $locale): array
    {
        $defaults = [
            'workspace' => ['key' => 'workspace', 'label' => ['tr' => 'Çalışma alanı', 'en' => 'Workspace'], 'icon' => 'grid', 'order' => 10],
            'org' => ['key' => 'org', 'label' => ['tr' => 'Kurum', 'en' => 'Organisation'], 'icon' => 'briefcase', 'order' => 50],
            'account' => ['key' => 'account', 'label' => ['tr' => 'Hesap', 'en' => 'Account'], 'icon' => 'user', 'order' => 90],
        ];
        $all = $defaults + self::$groups;

        foreach ((array) config('project.portal.groups', []) as $g) {
            if (! is_array($g) || empty($g['key'])) {
                continue;
            }
            $key = strtolower(trim((string) $g['key']));
            $all[$key] = [
                'key' => $key,
                'label' => $g['label'] ?? $key,
                'icon' => isset($g['icon']) ? (string) $g['icon'] : null,
                'order' => (int) ($g['order'] ?? 50),
            ];
        }

        uasort($all, static fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        $out = [];
        foreach ($all as $key => $g) {
            $out[$key] = [
                'key' => $key,
                'label' => self::text($g['label'], $locale),
                'icon' => $g['icon'],
                'order' => $g['order'],
            ];
        }

        return $out;
    }

    /**
     * PHP üzerinden kayıtlı sayfalar (modüller + `config/project.php` `portal.pages`).
     *
     * @return array<string,array<string,mixed>>
     */
    public static function pages(): array
    {
        $out = self::$pages;
        foreach ((array) config('project.portal.pages', []) as $page) {
            if (! is_array($page) || empty($page['key'])) {
                continue;
            }
            $key = trim((string) $page['key']);
            $layout = (string) ($page['layout'] ?? 'default');
            if (! in_array($layout, self::LAYOUTS, true)) {
                $layout = 'default';
            }
            $out[$key] = [
                'key' => $key,
                'path' => trim((string) ($page['path'] ?? $key), '/'),
                'page' => isset($page['page']) ? (string) $page['page'] : null,
                'module' => isset($page['module']) ? (string) $page['module'] : null,
                'custom' => (bool) ($page['custom'] ?? empty($page['page'])),
                'label' => is_array($page['label'] ?? null) ? $page['label'] : ['tr' => (string) ($page['label'] ?? $key)],
                'icon' => (string) ($page['icon'] ?? 'layers'),
                'group' => (string) ($page['group'] ?? 'workspace'),
                'layout' => $layout,
                'can' => (string) ($page['can'] ?? 'member'),
                'order' => (int) ($page['order'] ?? 50),
                'badge' => ($page['badge'] ?? null) instanceof Closure ? $page['badge'] : null,
            ];
        }

        return $out;
    }

    /**
     * Üyenin rollerini, çözümlenmiş yetkilerini ve rol bazlı varsayılan açılış sayfasını hesaplar.
     *
     * @param  array<string,mixed>  $member
     * @param  array{id:int,role:string,name?:string,title?:string}|null  $org
     * @return array{roles:list<string>,permissions:list<string>,landing:?string}
     */
    public static function resolveAccess(array $member, ?array $org = null): array
    {
        $defined = self::roles();
        $raw = (array) ($member['roles'] ?? []);
        $roles = array_values(array_unique(array_filter(array_map(
            static fn ($r) => strtolower(trim((string) $r)),
            $raw
        ))));
        if ($roles === []) {
            $roles = ['member'];
        }
        if ($org !== null && ! empty($org['role'])) {
            $orgRole = 'org.'.strtolower((string) $org['role']);
            if (! in_array($orgRole, $roles, true)) {
                $roles[] = $orgRole;
            }
        }

        $permissions = [];
        $landing = null;
        $bestOrder = PHP_INT_MIN;

        foreach ($roles as $role) {
            $def = $defined[$role] ?? null;
            if ($def === null) {
                continue;
            }
            array_push($permissions, ...$def['permissions']);
            // Daha yüksek öncelikli (order büyük) rolün varsayılan açılış sayfası kazanır (ör. chamber_admin > pharmacist).
            if ($def['landing'] !== null && $def['order'] >= $bestOrder) {
                $landing = $def['landing'];
                $bestOrder = $def['order'];
            }
        }

        if ($landing === null && is_string(config('project.portal.default_page'))) {
            $landing = (string) config('project.portal.default_page');
        }

        return [
            'roles' => $roles,
            'permissions' => array_values(array_unique($permissions)),
            'landing' => $landing,
        ];
    }

    /**
     * Bir `can` ifadesinin (ör. `member`, `verified`, `org.manager`, `role:chamber_admin`, `nobet.manage|org.owner`)
     * mevcut üye + seçili kurum için geçerli olup olmadığını sunucuda denetler.
     *
     * @param  array<string,mixed>  $member
     * @param  array{id:int,role?:string,name?:string,title?:string}|null  $org
     */
    public static function allows(string $can, array $member, ?array $org = null, bool $orgsEnabled = false): bool
    {
        $can = trim($can);
        if ($can === '' || $can === 'member') {
            return true;
        }

        $access = self::resolveAccess($member, $org);
        $orgRank = ['member' => 1, 'manager' => 2, 'owner' => 3];
        $memberOrgRank = ($orgsEnabled && $org !== null) ? ($orgRank[(string) ($org['role'] ?? '')] ?? 0) : 0;

        foreach (array_filter(array_map('trim', explode('|', $can))) as $token) {
            $ok = match (true) {
                $token === 'member' => true,
                $token === 'verified' => ! empty($member['verified']) || ! empty($member['phone_verified']),
                $token === 'org' => $memberOrgRank >= 1,
                $token === 'org.manager' => $memberOrgRank >= 2,
                $token === 'org.owner' => $memberOrgRank >= 3,
                str_starts_with($token, 'role:') => in_array(strtolower(substr($token, 5)), $access['roles'], true),
                str_starts_with($token, 'perm:') => in_array(substr($token, 5), $access['permissions'], true),
                default => in_array($token, $access['permissions'], true) || in_array(strtolower($token), $access['roles'], true),
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $member @param array<string,mixed>|null $org */
    public static function passesGate(string $key, array $member, ?array $org = null): bool
    {
        $gate = self::$gates[$key] ?? null;

        return $gate === null || (bool) $gate($member, $org);
    }

    /**
     * Public sayfalardaki üyeye özel veri sağlayıcılarını çalıştırır (`GET /v1/members/context`).
     *
     * @param  array<string,mixed>  $member
     * @param  array<string,mixed>|null  $org
     * @return array<string,mixed>
     */
    public static function collectContext(array $member, ?array $org = null): array
    {
        $out = [];
        foreach (self::$contexts as $key => $provider) {
            try {
                $out[$key] = $provider($member, $org);
            } catch (\Throwable) {
                $out[$key] = null;
            }
        }

        return $out;
    }

    /** @param array<string,string>|string $label */
    public static function text(array|string $label, string $locale): string
    {
        if (is_string($label)) {
            return $label;
        }

        return (string) ($label[$locale] ?? $label[Locales::default()] ?? reset($label));
    }

    public static function reset(): void
    {
        self::$roles = [];
        self::$groups = [];
        self::$pages = [];
        self::$gates = [];
        self::$contexts = [];
    }
}

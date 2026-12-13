# Stability

A project or package that uses Kodmob should know what will not break when the framework is upgraded. This page is
that promise: what the version number says, which surface is protected, how something is removed. Turkish:
[11 Kararlılık](../gelistirici/11-kararlilik.md).

## Version numbers

`MAJOR.MINOR.PATCH` (semver). Release notes are in the [CHANGELOG](../../CHANGELOG.md); to upgrade a project:
`php artisan kodmob:upgrade` ([07 Güncelleme](../gelistirici/07-guncelleme.md)).

| Release | What it brings | In your project |
|---|---|---|
| Patch (1.0.1) | Bug and security fixes | `kodmob:upgrade`; no code changes |
| Minor (1.1.0) | New features; the protected surface does not break | `kodmob:upgrade`; read the "Kullanımdan kalkıyor" (deprecated) lines of the CHANGELOG |
| Major (2.0.0) | Breaking changes | Follow the migration guide (`docs/rehber/gecis-<n>.md`) |

At most one major release a year. **The promise starts with 1.0.0** (13 December 2026): the numbers 2.4–6.3 in the
CHANGELOG were pre-1.0 development releases; moving from 6.x to 1.0.0 is not breaking. Which versions receive security fixes: [SECURITY.md](../../SECURITY.md).

## The protected surface

What keeps its name, shape and meaning for a whole major version (for example all of 1.x). Projects and packages
rely only on these:

| Surface | Detail |
|---|---|
| Package manifest `kodmob-tool.json` | Fields and rules ([Writing a package](packages.md)) |
| Module class and hooks | `App\Core\Module`, `App\Core\Hooks\*`; the registries (permissions, settings, activity log, notifications, CSP…) |
| Content types and fields | `ContentType`, field definitions, `Core\Http\Schema` + `Field`, `DomainException` and error codes (`km_…`) |
| HTTP endpoints | Address, method, permission and body in [docs/contracts/openapi.json](../contracts/openapi.json). Fields may be added to responses, not removed; a new required field is breaking |
| Blocks | `block.json`, the template language, `block-variants.json`; a block's outer element (`data-km-block`, `data-km-variant`) |
| Profile | `profile.js`, `routes.config.js`, `panel.js` `PAGES`, `zone()` and `t()` in templates |
| Where project code lives | `app/Project`, `config/project.php`, `routes/project.php`, `tests/Project` |
| Commands | `kodmob:*` names and options; the `npm` scripts in the README |
| Data | Upgrades migrate data themselves; any manual step is in the migration guide |

Anything else may change in any release: `App\Core` and `App\Modules` classes and methods not listed above, the
panel and app front-end code (`kodmob-frontend/src/`), blocks' inner HTML and classes, database table layouts (code
writing SQL straight into framework tables does so at its own risk), UI texts and layout.

## How something is removed

1. **Announced:** in a minor release, under "Kullanımdan kalkıyor" (deprecated) in the CHANGELOG, with its
   replacement.
2. **Keeps working:** for the rest of that major version. If the installation uses it, System health shows a
   **Deprecated usage** card: what is going away, in which version, who uses it, what to use instead
   (`php artisan kodmob:health` shows it too). Deprecated endpoints are marked `deprecated: true` in OpenAPI.
3. **Removed:** in the next major version, with a step in the migration guide.

Removed in 2.0 (announced before 1.0):

| What | Since | Instead |
|---|---|---|
| Old content addresses `v1/admin/content`, `schema`, `options`, `translate`, `media`, `attachments` | 1.0 | The resource's own address: `v1/content/…`, `v1/schema/…`, `v1/media…` |
| The `ProvidesPortalPages`, `ProvidesPortalRoles`, `ProvidesPortalGroups` hooks (no effect) | 1.0 | The `app` list of the package manifest |
| The `account` / `portal` sections of the package manifest (not read) | 1.0 | The `app` list of the package manifest |

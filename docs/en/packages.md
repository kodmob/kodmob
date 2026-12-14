# Writing a package

A package adds a module to a Kodmob project: its own endpoints, permissions, settings, panel and app pages, blocks,
tables and scheduled jobs. It is installed per installation from **Tool market › Discover** (or a zip) and turned on
or off per project. A package belongs neither to the framework nor to the project: `kodmob:upgrade` never touches it.
The full reference, in Turkish: [docs/arac-paketi.md](../arac-paketi.md). Published packages and the page blocks they
add: [Discover](https://kodmob.github.io/kodmob-explore/).

## Scaffold

```bash
cd kodmob-core
php artisan kodmob:tool new stock --label="Stock" --author="Your name"
php artisan test --filter=Stock            # the package's own test
php artisan kodmob:tool check stock --strict
```

The skeleton is written to `kodmob-core/extensions/stock/` and is installed at once: it shows in the Tool market with
a "Community" badge, its page in the menu, its setting in Project settings and its permission in Roles.

## Structure

```
stock/
  kodmob-tool.json          the manifest (below)
  php/                      namespace root (PSR-4): StockModule.php, controllers, services
  php/routes.php            (optional) endpoints under /api/v1; 404 while the tool is off
  database/migrations/      (optional) tables
  panel/stock.js|.html      (optional) admin panel page: a plain ES module + Alpine template, no build
  app/stock.js, app/stock.<lang>.html   (optional) a page in the app (/app/)
  site/stock.<lang>.html    (optional) a site page fragment; site/stock.js, site/stock.css
  blocks/<name>/            (optional) page builder blocks: block.json, block.html, block.css, block.js
  i18n/<lang>.json          (optional) the package's dictionary
  tests/                    PHP tests and front-end tests (*.test.mjs)
  README.md · LICENSE
```

No Composer: the namespace is mapped to `php/` at runtime, so packages work on shared hosting.

## The manifest (`kodmob-tool.json`)

| Field | Meaning |
|---|---|
| `key` | Folder name: lowercase letters, digits, dashes (2–31). Must not clash with framework modules. |
| `label`, `description` | Name and one-line description in the Tool market. |
| `version` | `x.y.z`. |
| `kodmob` | Compatible framework versions, e.g. `">=1.0 <2"`. An incompatible package is not loaded; the reason shows in the Tool market. |
| `author`, `license`, `homepage` | The package's licence is yours ([additional permission](../../LICENSE-EXCEPTION.md)); MIT is recommended for the community catalog. |
| `namespace`, `module` | PHP namespace (e.g. `KodmobTools\\Stock`) and the module class in `php/` (extends `App\Core\Module`). |
| `kind` | `tool` (default; turned on and off per project) or `base` (always on while installed). |
| `table_prefix` | (optional) Short table prefix; otherwise table names start with the key. |
| `requires` | (optional) Modules it depends on, e.g. `["commerce"]`. |
| `panel`, `app`, `guides` | (optional) Pages in the admin panel, pages in the app, user guide entries. Address and name are a string (English in `en`) or `{"tr": …, "en": …}`. |
| `public` | (optional) Public endpoints with a reason, e.g. `{"POST v1/stock/webhook": "signed callback"}`. Any other unauthenticated endpoint is rejected by the architecture test. |

## Rules (the same as the framework's)

- **Hooks:** the module class declares its hooks with interfaces from `App\Core\Hooks` (`ProvidesCapabilities`,
  `ProvidesSettings`, `ProvidesEvents`, `ProvidesHealth`…). A hook method without its interface stops the package
  from loading. While the tool is off, nothing of it is loaded.
- **Endpoints:** every panel endpoint uses `auth.jwt` + `cap:<permission>`; a writing route has a name defined in
  the module's `events()` (activity log). Errors are `DomainException` / `ValidationException::fields()` with a code.
  Secrets are stored with `Core\Support\Secret::seal()` and never sent back to the panel.
- **Lists:** every `items` endpoint is `paged`, `bounded` (at most 500 rows) or `cursor` (chronological feeds).
- **Database:** migrations run on SQLite, MySQL / MariaDB and PostgreSQL; table names start with the key or
  `table_prefix`; a package with tables defines `backup()` (personal data `personal: true`).
- **Multi-site:** the package belongs to the whole installation, each site keeps its own tables and data; use
  `storage_path()` and `Paths::…`, no static per-request caches.
- **Texts:** write UI texts in Turkish; their English goes in the package's dictionary (`i18n/<lang>.json`) and
  `messages.en.json`. The panel shows the reader's language.

## Install and update

From the panel: **Tool market › Discover › Install** (catalog packages; the zip's sha256 is checked) or **Upload a
zip**. From the command line:

```bash
php artisan kodmob:add ../downloads/stock          # a folder
php artisan kodmob:add stock                       # from the catalog
php artisan kodmob:add stock --update
php artisan kodmob:tool pack stock --out=dist      # a reproducible zip and its sha256
```

## Publishing to Discover

The community catalog is the [kodmob-explore](https://github.com/kodmob/kodmob-explore) repository.

1. `php artisan kodmob:tool check <key> --strict` passes; `php artisan test` passes with the package installed (the
   framework's architecture test also checks the package's endpoints); the package has its own tests.
2. Fork kodmob-explore and copy the package folder to `tools/<key>/`. Run `node scripts/build-catalog.mjs --check`
   there: it is what CI runs on your pull request.
3. Open a pull request and tick the checklist in its template.
4. When it is merged, CI builds `dist/<key>-<version>.zip` and `catalog.json`. Installations read the catalog at most
   every 6 hours (**Discover › Refresh** reads it at once).
5. A maintainer who has reviewed a version adds `"<key>@<version>"` to `verified.json`: Discover shows a "Verified"
   badge for that version only.

A new version is a new pull request that raises `version`. A package runs on the server with the framework's own
rights: install only packages you trust.

Paid packages are allowed (the package's licence is yours); see "Ücretli modül" in
[docs/arac-paketi.md](../arac-paketi.md) for the licence-key flow.

# Kodmob

[Türkçe](README.tr.md) · **English**

[![CI](https://github.com/kodmob/kodmob/actions/workflows/ci.yml/badge.svg)](https://github.com/kodmob/kodmob/actions/workflows/ci.yml)
[![Docs](https://img.shields.io/badge/docs-kodmob.github.io-0b5fff)](https://kodmob.github.io/kodmob/)
[![License: AGPL-3.0](https://img.shields.io/badge/license-AGPL--3.0-blue)](LICENSE)

A starter framework for company websites with a multi-user admin panel: a Laravel 12 API and a Vite + Alpine.js +
Tailwind front end. Identity, roles, multiple languages, SEO, backups, the panel and system health are ready; you
write only the code that is specific to your project. It installs on shared hosting without a server-side build.
[kodmob.com](https://kodmob.com) is the first site built on it.

**Documentation: [English core](docs/en/index.md)** (quick start, concepts, writing a package, stability) · full
reference in Turkish: [kodmob.github.io/kodmob](https://kodmob.github.io/kodmob/) · releases:
[CHANGELOG.md](CHANGELOG.md) · known limits: [docs/dikkat.md](docs/dikkat.md)

The admin panel, the app and server messages are in Turkish and English. UI texts, code comments and commit messages
in this repository are in Turkish; English issues and pull requests are welcome.

## What ships

- **Panel:** users, roles and permissions (core settings only for the System Administrator, the client gets
  Administrator), two-step sign-in, an activity log, panel search, a user guide (tour and guides), System health,
  notifications, tables (filters, bulk actions, CSV).
- **Content:** content types (fields from a schema; list, form, translation, backup and search come with it), blog,
  media, a page builder (drag-and-drop blocks, drafts and publish history), block pages, legal documents.
- **Languages and SEO:** per-language URLs, 301 URL history, 404 suggestions, sitemap, structured data, llms.txt,
  redirects, a visibility report for AI crawlers, server-rendered HTML (SSR) and a page cache.
- **Infrastructure:** automatic backups (encrypted, to remote storage), mail and SMS, background jobs, several
  projects from one installation, SQLite / MySQL / PostgreSQL, framework upgrades (`kodmob:upgrade`).
- **Optional tools:** Shop (Stripe, PayTR), Bookings, Hotels, Newsletter, requests, the Jarvis AI assistant (Claude,
  OpenAI, Gemini), domain search and an estimate calculator (packages from Discover); switched on or off per
  project in the tool marketplace. Browse all modules and page blocks on
  [Discover](https://kodmob.github.io/kodmob-explore/); writing your own: [docs/en/packages.md](docs/en/packages.md).
- **Ready for AI-assisted development:** assistant guides ([CLAUDE.md](CLAUDE.md), [AGENTS.md](AGENTS.md)), a
  registry-based architecture, contracts and OpenAPI generated from code (`docs/contracts/`), content types from an
  intent file.

## Quick start

Node.js 20+, PHP 8.4 (`pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd`) and Composer. Locally the database is a
SQLite file: no MySQL or Apache needed. If PHP is not on your PATH, point to it with the `KM_PHP` environment
variable.

**With the wizard:** `git clone https://github.com/kodmob/kodmob.git my-project && cd my-project/kodmob-frontend && npm run new`
(Windows: `new.cmd` in the root folder). It asks where the application runs (web, desktop program or both; an Android
+ iOS mobile app can be added to the web) and what kind it is (corporate, e-commerce, office, booking, mini), then
installs the rest; afterwards `npm run start`. Details: [Quick start](docs/en/quick-start.md). By hand:

```bash
git clone https://github.com/kodmob/kodmob.git my-project && cd my-project
cd kodmob-core && composer install
php artisan kodmob:install --profile=my-site      # .env, keys, SQLite, tables, first administrator, profile
cd ../kodmob-frontend && npm ci && npm run deploy:local && npm run serve:local
# site: http://127.0.0.1:8090/   admin: http://127.0.0.1:8090/yonetim/ (on the English site /manage/)
```

`kodmob:install` copies your site's profile from the starter (`kodmob-frontend/src/profiles/my-site/`) and makes it
active; it asks for the administrator's name and e-mail (`--admin`, `--email`, `--password`; without a password a
random one is generated and shown once). It does not touch an existing `.env` or keys. Next:
[Concepts](docs/en/concepts.md).

## Common commands

```bash
# Tests
cd kodmob-core && php artisan test        # back end (SQLite, in memory)
cd kodmob-frontend && npm run test:db                 # back end: SQLite + MySQL + PostgreSQL (local PostgreSQL starts by itself)
cd kodmob-frontend && npm test                        # front-end unit tests
cd kodmob-frontend && npm run lint                    # JS checks (ESLint)
cd kodmob-frontend && npm run e2e                     # end to end (installed Chrome)

# New content type (list, form, permission, backup and search in the panel come with it)
cd kodmob-core && php artisan kodmob:module courses --label=Courses --singular=Course
cd kodmob-core && php artisan kodmob:module --intent=courses.intent.json        # from an intent file

# Tool package (community tool)
cd kodmob-core && php artisan kodmob:tool new stock-tracking --label="Stock tracking"
cd kodmob-core && php artisan kodmob:add <folder | zip | key in the catalog>

# System health and the live package (release/)
cd kodmob-core && php artisan kodmob:health && php artisan kodmob:links
node build.mjs --bump minor

# Framework upgrade: only framework files unchanged in the project are replaced
cd kodmob-core && php artisan kodmob:lock                     # once per project
cd kodmob-core && php artisan kodmob:upgrade --from=kodmob-1.1.0.zip --dry-run
```

## Folders

| Folder | Contents |
|---|---|
| `kodmob-core/` | Laravel 12 API: core (`app/Core`), modules (`app/Modules`), tests. `kodmob-core/` on the live server too |
| `kodmob-frontend/` | Front end: site pages and the panel (Vite 7, Alpine 3, Tailwind 4, Nunjucks), end-to-end tests |
| `docs/` | Developer docs (`en/` English core, `gelistirici/` full reference, VitePress site), contracts and OpenAPI (`contracts/`), templates |
| `build.mjs` | The live package in one command (`node build.mjs`) |

The project's own files are separate; framework upgrades do not touch them:

| Place | Contents |
|---|---|
| `kodmob-frontend/src/profiles/<name>/` | site: `site.config.js`, `routes.config.js`, `locales.js`, `i18n/`, `pages/`, `shell/`, `blocks/`; panel extension `panel.js`; the profile's tests `tests/` |
| `kodmob-core/app/Project/` | the project's content types and modules (namespace `App\Project`) |
| `kodmob-core/config/project.php` | registrations: `content_types`, `modules` |
| `kodmob-core/routes/project.php` | the project's endpoints (`/api/v1/…`) |
| `kodmob-core/tests/Project/` | the project's tests |

The active profile is `kodmob-frontend/profile.js` (`KM_PROFILE` in the environment takes precedence). The starter
profile `starter`: home page (blocks), blog, contact form, legal documents, 404; Turkish and English.

## Database and hosting

SQLite, MySQL / MariaDB and PostgreSQL are officially supported; the tests run on all three (CI matrix). MySQL (or
SQLite) is recommended on shared hosting, PostgreSQL on a VPS or in the cloud. Moving: `php artisan kodmob:db-move
--to="pgsql://user:password@host:5432/database"`. Sub-projects from one installation (each with its own domain;
separate database, storage and sessions): Management › Sites in the panel or `php artisan kodmob:site create`.
Deployment: [06 Yayın](docs/gelistirici/06-yayin.md) (Turkish).

## Contributing and security

Contribution guide: [CONTRIBUTING.md](CONTRIBUTING.md). Contributions are accepted under the
[Contributor License Agreement](CLA.md) (free of charge, the same for everyone). Report a vulnerability not as a
public issue but through **Security › Report a vulnerability** on GitHub: [SECURITY.md](SECURITY.md). Supported
versions and the stability promise: [docs/en/stability.md](docs/en/stability.md).

## Kodmob Cloud, support and paid modules

Kodmob is open source (AGPL-3.0): you can install it on your own server, build sites and applications for your
clients and sell them. If you like:

- **Kodmob Cloud:** hosted Kodmob with server, updates, backups and security taken care of.
- **Setup:** domain, hosting, e-mail, SSL, first content; publishing the desktop program and the mobile app to the
  stores.
- **Maintenance:** updates, backups, monitoring, security, small fixes.
- **Paid modules:** industry-specific tool packages (installed from the tool marketplace; a license per project, one
  year of updates and support).
- **Custom development.**
- **Commercial license:** for companies that want to use Kodmob outside the terms of the AGPL.

Information and quotes: kodmob.com. You can write and sell your own paid module: `php artisan kodmob:tool new <key>
--ticari` (commercial LICENSE and agreement template, [docs/sablonlar/TICARI-LISANS.md](docs/sablonlar/TICARI-LISANS.md);
[writing a package](docs/en/packages.md)).

## License and trademarks

Kodmob is licensed under the [GNU AGPL-3.0](LICENSE) with [additional permissions](LICENSE-EXCEPTION.md):

- **Your site's files are yours:** profile, theme, content and tool packages can be under any license, closed or
  paid.
- **If you modify Kodmob itself:** you offer its source to the people who use your modified version over the
  internet (AGPL section 13).
- **The mobile shell (`mobile/`) is MIT:** for compatibility with app stores and platform SDKs.

The name "Kodmob" and its logo are the owner's trademarks and are not covered by the license: what may be done
without permission (e.g. "Built with Kodmob", "<Your name> — Kodmob module", a Kodmob setup service) and what needs
permission is in [TRADEMARK.md](TRADEMARK.md). Open source software in use and its licenses:
[THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md) (`npm run licenses`; licenses the project accepts on purpose are in
`third-party.json`). Stripe, PayTR, Claude, OpenAI, Gemini, NetGSM, Hostinger and similar names in the docs and code
are trademarks of their owners and are used only to describe compatibility. Kodmob is not affiliated with or endorsed
by these companies. Integrations are written against public API documentation. The typeface is Google Sans Flex,
under the SIL Open Font License 1.1 (`kodmob-frontend/public/assets/fonts/OFL.txt`).

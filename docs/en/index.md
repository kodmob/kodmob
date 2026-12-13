# Kodmob in English

Kodmob is an open source (AGPL-3.0, with [additional permissions](../../LICENSE-EXCEPTION.md)) starter framework for
company websites with a multi-user admin panel. The back end is a Laravel 12 API (PHP 8.4); the front end is Vite,
Alpine.js, Tailwind and Nunjucks. It installs on shared hosting without a server-side build, runs several sites from
one installation, and supports SQLite, MySQL / MariaDB and PostgreSQL.

These pages are the English core of the documentation. The full reference is in Turkish
([docs/gelistirici](../gelistirici/README.md)); code identifiers, commands and file names are the same in both.

| Page | What it covers |
|---|---|
| [Quick start](quick-start.md) | Install, sign in, first change, a 10-minute tour |
| [Concepts](concepts.md) | Framework, project, profile, module, package, block, permission: one page |
| [Writing a package](packages.md) | Scaffold, structure, manifest, rules, install, publish to Discover |
| [Stability](stability.md) | Version numbers, the protected surface, how something is removed |
| [Security policy](../../SECURITY.md) | Reporting a vulnerability, supported versions, response times |

## What ships

Users, roles and permissions, two-step sign-in, an activity log, content types with a generated editor, media,
blog, forms and requests, multilingual URLs and translations, SEO (sitemap, redirects, AI crawler report), encrypted
local and remote backups, mail and SMS, background jobs, a page builder with blocks, System health, panel search,
a user guide, several sites from one installation, AI providers (Claude, OpenAI, Gemini) with the Jarvis assistant,
and a package marketplace (shop, bookings, newsletter and more).

## Language

The admin panel, the app and server messages are available in Turkish and English: each person picks the panel
language from the user menu, and the server answers in the language of the request. Site content is multilingual
(per-language URLs and translations). Comments in the code and the long-form reference are in Turkish; issues and
pull requests in English are welcome ([CONTRIBUTING](../../CONTRIBUTING.md)).

# Quick start (15 minutes)

**At the end:** a site and admin panel running on your computer, you are signed in, your first change shows on the
site (5 minutes); then a 10-minute tour of the three core jobs: a page from the panel, a new list, who can do what.

## Requirements

- **Node.js 20+** (`node -v`)
- **PHP 8.4** with `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd` (`php -v`). If PHP is not on your PATH, point
  `KM_PHP` at it.
- **Composer** (`composer -V`)

No database server is needed locally: a SQLite file is used. The wizard tells you what is missing.

## Steps

**1. Get Kodmob**

```bash
git clone https://github.com/kodmob/kodmob.git my-project
cd my-project/kodmob-frontend
```

**2. Run the wizard** (on Windows you can also double-click `new.cmd` in the root folder)

```bash
npm run new
```

It asks three questions (where it runs, whether you want a mobile app, which starter recipe) and does the rest:
Composer, tables, the first administrator, your profile and the build.

**3. Start**

```bash
npm run start
```

**4. Sign in to the panel**

```bash
cd ../kodmob-core && php artisan kodmob:login
```

The browser opens the panel already signed in. To switch the panel to English, open the user menu (top right) and
pick the panel language.

## Did it work?

- `http://127.0.0.1:8090/` opens the site.
- `http://127.0.0.1:8090/yonetim/` (`/manage/` on an English-default site) opens the admin panel.
- In the panel, change the site name in **Project settings**: reload the site and it shows (no build needed).

## Your first change

Your folder is `kodmob-frontend/src/profiles/<project>/`:

| File | For |
|---|---|
| `site.config.js` | live address, enabled tools, organisation details |
| `i18n/<lang>.json` | texts on the site |
| `pages/` | pages (Nunjucks template + small script) |
| `panel.js` | your own panel pages and the panel side of content types |

For hot reload on the front end: `npm run dev` (port 5173; requests go to 8090).

## A 10-minute tour

Each step shows one concept; all of them on one page: [Concepts](concepts.md).

**1. Change a page from the panel (2 min).** In the admin panel open **Pages** and click the home page row: the page
builder opens. Drag a block from **Add** onto the page, double-click its text to edit, then **Publish**. The site
changed without a build: the page skeleton lives in your profile, the blocks in its zones live in the database.
*Concept: zone and block.*

**2. Add a new list (4 min).**

```bash
cd ../kodmob-core && php artisan kodmob:module courses --label=Courses --singular=Course
cd ../kodmob-frontend && npm run start
```

In the app (`/app/`), **Content › Courses**: add a record. The form, translations, search, backup and the activity
log came for free; the type's code and test are in your folder (`app/Project/Courses/`, `tests/Project/`).
*Concept: content type, project code.*

**3. Who can do what (2 min).** In the admin panel, **Roles and permissions**: the Courses permission is there too.
Grant it to a role or take it away; people in that role see the list or don't. Every API address is protected by a
permission. *Concept: permission and role.*

**4. Turn on a tool and check health (2 min).** In the **Tool market** turn on a tool that is off (e.g. Jarvis): it
arrives with its own page and settings and leaves when turned off; packages from Discover install the same way. Then
**System health**: server, database, backups and deployment readiness on one screen. *Concept: module, hook.*

Then the tests: `cd ../kodmob-core && php artisan test --filter=Courses` and `cd ../kodmob-frontend && npm test`.

## Next

[Concepts](concepts.md) · [Writing a package](packages.md) · [Stability](stability.md)

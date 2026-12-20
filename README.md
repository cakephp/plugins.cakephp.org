# plugins.cakephp.org

This repository contains the code responsible for https://plugins.cakephp.org

## Starting local development

You need PHP 8.5 and [DDEV](https://docs.ddev.com/en/stable/) installed and configured on your machine.

After that start the app via `ddev start` and install the PHP dependencies and runtime assets:

```bash
ddev exec composer install
ddev exec bin/cake plugin assets symlink Interact
```

Next you need to apply migrations to create the database tables:

```bash
ddev exec bin/cake migrations migrate -p Tags
ddev exec bin/cake migrations migrate
ddev exec bin/cake migrations migrate -p ADmad/SocialAuth
```

After that you can perform a fresh sync via

```bash
ddev exec bin/cake sync_packages
```

While that is running (takes quite a while) you should install node modules and start the dev server via

```bash
ddev exec npm ci
ddev exec npm run dev
```

Open the DDEV site URL while Vite is running. DDEV exposes Vite on HTTPS port
5173; restart DDEV after changing its port configuration. Development uses
`DEBUG=true`. CakeVite loads the dev server and provides CSS hot reload.

For a production preview, run `npm run build` and use `?vprod=1` on the site URL.
With `DEBUG=false`, CakeVite always uses the built assets. Builds write hashed
JavaScript, CSS, and the Vite manifest into `webroot/build`.

Outside DDEV, run `npm run dev` alongside the PHP server. Vite defaults to
`http://localhost:5173`; set `VITE_DEV_SERVER_URL` in the PHP environment when
using a different address.

## Categories and Awesome CakePHP

`sync_packages` refreshes Packagist packages first, then imports categories from
the Plugins section of [Awesome CakePHP](https://github.com/FriendsOfCake/awesome-cakephp).
Run either source independently when needed:

```bash
ddev exec bin/cake sync_packages --source packagist
ddev exec bin/cake sync_packages --source awesome
```

Apply migrations before the first category import. The Awesome importer matches
primary GitHub repository links to existing packages; it does not create packages.
Plugins can belong to several categories. Categories are stored separately from
compatibility tags, so Packagist updates preserve them.

The **Awesome CakePHP** badge means inclusion in that community-curated list,
not a score or certification. Plugins without a badge remain in the directory.
Category and Awesome-only filters combine with search and compatibility filters.
Browse categories in the expandable grid, with directory-wide plugin counts and
an optional local search. Selecting a category collapses the grid; its chip beside
the results count clears that category while retaining other filters.

A failed fetch, invalid source, or failed write retains the previous curation.
Unmatched and ambiguous links are summarized; use `--verbose` to see them.
Resolve moved or shared repositories with explicit URL-to-Composer-name mappings
in `Packages.awesomeAliases` in `config/app.php`:

```php
'awesomeAliases' => [
    'https://github.com/old-owner/plugin' => 'current-vendor/plugin',
],
```

Both importers and the Markdown parser are registered in `Application::services()`.
The console command receives its importers through CakePHP's container.

## Composer keywords

The normal Packagist sync imports keywords from each plugin's latest stable
release, or its selected installation release for development-only plugins.
Keywords extend name and description search. Plugin details show useful terms
as links to an exact keyword filter, which combines with the directory's other
filters and works on namespace pages too.

Keywords are author-provided metadata, stored separately from compatibility tags
and community-curated categories. Generic terms (`cake`, `cakephp`,
`cakephp-plugin`, `php`, `plugin`, and `plugins`) remain searchable but are hidden
from plugin details. An empty keyword set needs no special handling by authors.

Apply migrations and run `bin/cake sync_packages --source packagist` to populate
keywords on an existing installation.

## Administration

Sign in with GitHub, then grant your account admin access:

```bash
ddev exec bin/cake migrations migrate
ddev exec bin/cake users your-github-username --role admin --active yes
```

Manage users at `/admin/users` and featured plugins at `/admin/featured-plugins`.

## Get social auth working

If you want to test/develop social auth via Github you need to set the following 2 environment variables in your `config/.env` file:

```
export AUTH_ID_GITHUB="someid"
export AUTH_SECRET_GITHUB="somesecret"
```

You can get these tokens via creating a Github OAuth App on https://github.com/settings/developers

## Cleaning up packages

If you want to clean up package data, you can run the following command:

```bash
ddev exec bin/cake clean
```

## Start with a fresh DB

If you want to start with a fresh DB, you can run the following command:

```bash
ddev exec -s db mysql -uroot -proot -e "DROP DATABASE IF EXISTS db; CREATE DATABASE db; CREATE DATABASE testdb;"
```

> [!NOTE]
> Don't forget to apply migrations again.

## Checking changes

Run the PHP suite with `ddev exec composer test`, code style with
`ddev exec composer cs-check`, and static analysis with `ddev exec composer phpstan`.

The frontend uses project-local Vite+ and TypeScript 7. Use Node 24.11 or later
in the Node 24 line, as in DDEV and CI. Run `composer install` before `npm ci`
so npm can find Interact's package in `vendor/josbeir/cakephp-interact/dist`.

| Command | Purpose |
| --- | --- |
| `npm run format` | Format JavaScript, TypeScript and CSS with Vite+ |
| `npm run lint` | Check formatting, lint rules and types without editing files |
| `npm run typecheck` | Run the TypeScript compiler in strict mode |
| `npm test` | Run the Vitest unit tests in `tests/js` using jsdom |
| `npm run check` | Run the checks and unit tests, build assets and run Playwright |

For browser regressions, install dependencies with `npm ci`, build with
`npm run build`, and install Chromium with `npx playwright install chromium`.
Then run `npm run test:browser` with PHP 8.5 and SQLite available. The suite
starts a local PHP server using a separate `tmp/browser.sqlite` fixture database.

Interact owns Alpine startup. Add Alpine components under `resources/ts/components`
and register their factories in `resources/ts/app.ts`. For components that
use `this.$server`, import `defineIslandComponent` from
`@josbeir/cakephp-interact/component`. PHP islands live in
`src/Island` with templates in
`templates/island`. Composer supplies `/interact/js/runtime.js`. The layout
renders the app module before Interact's script block so components register
before Alpine initializes.

## Changelog

## v6.1.2

- New command `./console sitegroups:invalidate-favicons` (`--idsite=1,2,3` or `--all`, `--fetch` to fetch them at once) to fetch again the favicon of a website that changed it, without waiting 30 days.
- `./console sitegroups:fetch-favicons` explains how to fetch stored favicons again when the queue is empty, and the websites it fetches with `--idsite` or `--all` leave the queue.

## v6.1.1

- Favicons are only fetched for websites and intranets. Roll-ups and mobile apps show a dedicated icon at once, without request or queue, other measurables the neutral globe.
- The neutral globe is shown while a favicon is loading, instead of an empty space.
- The website selector widens to fit the longest website name, up to 550px, longer names end with an ellipsis.
- Updating the plugin queues the favicons of every website, as activating it does.
- New optional `[SiteGroups]` section in `config/config.ini.php`: `favicon_refresh_days` (30 by default) and `favicon_batch_size` (200 websites per hourly run by default).

## v6.1.0

- The website selector shows the favicon of each website before its name, the website id moves to the end of the row.
- New General settings **Display website favicons** and **Display website ids**, both on by default.
- The General settings show how many websites the selector lists without searching, and how to raise it with `site_selector_max_sites`.
- Favicons are fetched by Matomo in the background: every website is queued at activation and when added, then fetched by an hourly scheduled task (2 minutes per run at most), or by the new command `./console sitegroups:fetch-favicons` (`--all`, `--idsite`, `--limit` to work in batches), then kept 30 days. Your users' browsers never contact the tracked websites, and the selector loads the favicons of the rows on screen in a single request. Private network addresses are refused unless allowed with `[General] allowed_private_egress_ranges`.

## v6.0.3

- Documentation: how to list more than 15 websites in the website selector with the Matomo setting `site_selector_max_sites`.

## v6.0.2

- Request parameters are read with `Piwik\Request` instead of the deprecated `Common::getRequestVar`, ready for the next Matomo versions.

## v6.0.1

- Plugin translated into 12 languages (Arabic, Chinese simplified and traditional, Dutch, English, French, German, Italian, Japanese, Polish, Portuguese, Spanish).
- Shorter Marketplace description that fits the plugin cards, and campaign parameters on the Openmost links of the README.
- README: the plugin description now shows in the Description tab of the Matomo Marketplace.

## v6.0.0

### Matomo 6

- Compatibility with Matomo 6.x (`>=6.0.0-b1,<7.0.0-b1`), requires PHP 8.1+ and MySQL 8.0+ (or MariaDB 10.6+).

### Improvements

- Groups are now stored in the Matomo website group (`site.group`), so the **All Websites dashboard** lists your websites by group, with totals per group, and the website selector search also finds websites by group name.
- Existing groups are migrated automatically when updating from 5.x.
- The website selector follows the Matomo 6 design: collapsible group headers with the number of websites, website id before each name, light and dark modes.
- The group of the current website is open by default, and the groups you open or close are remembered.
- The "Group" field suggests the existing groups, and a group typed with a different case joins the existing one ("clients" joins "Clients").
- The group is shown on the Websites > Manage cards and updated right after saving a website.
- Group headers are keyboard accessible buttons.
- English and French translations.

### Fixes

- The website selector was no longer grouped with the Matomo 6 selector.
- The "All websites" entry is no longer listed inside a group.

### Technical

- The JavaScript is replaced by a TypeScript library built with the Matomo Vite build (`vue/`).
- New API method `SiteGroups.getSiteGroups`, a light request replacing the full websites list the selector used to load on every page. Groups are only requested when the website selector is used.
- The `site_group` property is no longer added to the SitesManager API responses, use the core `group` property.
- PHP integration tests (storage, permissions, migration, API) and Vitest specs (website selector, website cards).

## v5.1.0

- Collapsible groups in the website selector, website id badges and group shown on the Websites > Manage cards

## v5.0.5

- update: marketplace cover

## v5.0.4

- update: marketplace category and cover

## v5.0.1

- Publishing plugin

## v5.0.0

- Plugin setup

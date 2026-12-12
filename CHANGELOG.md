## Changelog

### v5.3.2

- New command `./console sitegroups:invalidate-favicons` (`--idsite=1,2,3` or `--all`, `--fetch` to fetch them at once) to fetch again the favicon of a website that changed it, without waiting 30 days.
- `./console sitegroups:fetch-favicons` explains how to fetch stored favicons again when the queue is empty, and the websites it fetches with `--idsite` or `--all` leave the queue.

### v5.3.1

- Favicons are only fetched for websites and intranets. Roll-ups and mobile apps show a dedicated icon at once, without request or queue, other measurables the neutral globe.
- The neutral globe is shown while a favicon is loading, instead of an empty space.
- The website selector widens to fit the longest website name, up to 550px, longer names end with an ellipsis.
- Updating the plugin queues the favicons of every website, as activating it does.
- New optional `[SiteGroups]` section in `config/config.ini.php`: `favicon_refresh_days` (30 by default) and `favicon_batch_size` (200 websites per hourly run by default).

### v5.3.0

- The website selector shows the favicon of each website before its name, the website id moves to the end of the row.
- New General settings **Display website favicons** and **Display website ids**, both on by default.
- The General settings show how many websites the selector lists without searching, and how to raise it with `site_selector_max_sites`.
- No group header is shown while no website has a group.
- Favicons are fetched by Matomo in the background: every website is queued at activation and when added, then fetched by an hourly scheduled task (2 minutes per run at most), or by the new command `./console sitegroups:fetch-favicons` (`--all`, `--idsite`, `--limit` to work in batches), then kept 30 days. Your users' browsers never contact the tracked websites, and the selector loads the favicons of the rows on screen in a single request. Private network addresses are refused unless allowed with `[General] allowed_private_egress_ranges`. Matomo 5.13.0 or later fetches the favicons, older versions show a neutral globe instead.

### v5.2.1

- Documentation: how to list more than 15 websites in the website selector with the Matomo setting `site_selector_max_sites`, and the full list of website selector behaviors.

### v5.2.0

- Fix: the `group` parameter of `SitesManager.addSite` and `SitesManager.updateSite` is now taken into account ([#1](https://github.com/openmost/SiteGroups/issues/1)).
- Groups are now stored in the Matomo website group (`site.group`), like SiteGroups 6.x, so the **All Websites dashboard** lists your websites by group, with totals per group, and the website selector search also finds websites by group name.
- Existing groups are migrated automatically during the update.
- The "Group" field suggests the existing groups, and a group typed with a different case joins the existing one ("clients" joins "Clients").
- Any user with admin access on a website can change its group, groups longer than 250 characters are rejected.
- The group is updated on the *Websites > Manage* card right after saving a website.
- New API method `SiteGroups.getSiteGroups`, a light request replacing the full websites list the selector used to load.
- The `site_group` property of the SitesManager API responses is deprecated, use the core `group` property.
- Translated group labels in the website selector and on the website cards.
- PHP integration tests (storage, permissions, migration, API).
- Requires Matomo 5.0.0 or later (`>=5.0.0,<6.0.0-b1`).

### v5.1.2

- Fix: the site groups styles no longer remove the padding of the period selector and the other Matomo dropdowns, they only apply to the site selector.

### v5.1.1

- Request parameters are read with `Piwik\Request` instead of the deprecated `Common::getRequestVar`, ready for the next Matomo versions.

### v5.1.0

- Collapsible groups in the website selector: websites sorted by group then by name, "Ungrouped" listed last, groups start collapsed with 10 websites or more, all groups open while searching.
- Website id shown before each website name in the selector, group shown on the *Websites > Manage* cards.
- Groups typed with a different case are listed together.
- Plugin translated into 12 languages (Arabic, Chinese simplified and traditional, Dutch, English, French, German, Italian, Japanese, Polish, Portuguese, Spanish).
- Plugin homepage moved to https://openmost.com/matomo/extensions/site-groups.
- Shorter Marketplace description that fits the plugin cards, and campaign parameters on the Openmost links of the README.
- Requires Matomo 5.0.0 or later (`>=5.0.0,<6.0.0-b1`).
- README: the plugin description now shows in the Description tab of the Matomo Marketplace.

### v5.0.5

update: marketplace cover

### v5.0.4

update: marketplace category and cover

### v5.0.1

Publishing plugin

### v5.0.0

Plugin setup

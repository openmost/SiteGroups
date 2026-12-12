## Documentation

SiteGroups organizes your websites into groups, and lists them by group in the website selector and in the All Websites dashboard.

### Set the group of a website

1. Go to *Administration > Websites > Manage*.
2. Edit a website and fill in the **Group** field. Existing groups are suggested while typing, pick one or type a new group name.
3. Save. Leave the field empty to remove the website from its group.

Any user with admin access on a website can change its group. A group typed with a different case joins the existing group, for example "clients" is saved as "Clients" when this group already exists.

The group is also shown on the website card of the *Websites > Manage* page.

### Website selector

As soon as one website has a group, the website selector lists your websites under group headers:

- groups are sorted by name, websites without a group are listed last under "Ungrouped",
- each header shows the number of websites of the group, click it (or press Enter) to open or close the group,
- the favicon of each website is displayed before its name, and its id at the end of the row (**Display website favicons** and **Display website ids** in the General settings, both on by default),
- with 10 websites or more, groups start collapsed except the group of the current website. The groups you open or close are remembered in your browser,
- while searching, all groups are open. The search also matches group names.

The selector lists 15 websites by default, and 15 search results at most. With more websites, raise the Matomo setting `site_selector_max_sites` so every group is complete without searching:

```ini
; config/config.ini.php
[General]
site_selector_max_sites = 100
```

The SiteGroups General settings recall this limit with its current value.

### Website favicons

The website selector shows the favicon of each website. Turn it off with **Display website favicons** in *Administration > System > General settings > SiteGroups*.

Matomo fetches the favicons in the background, never while a user waits. When the plugin is activated or updated every website is queued, and so is every website added later: the next hourly scheduled task fetches them one after the other, 200 websites or 2 minutes per run at most, the rest waits for the next hour. The website selector also asks for the favicons of the rows on screen in a single request and queues the missing or expired ones. Only websites and intranets get a favicon, roll-ups and mobile apps show a dedicated icon. Favicons are fetched from the website URL (the icon declared by the home page, otherwise `/favicon.ico`). Until then, and for websites without a favicon, a neutral globe is shown. Favicons are kept for 30 days, a missing favicon is retried after a day. A website that does not answer, answers with an error or takes more than 5 seconds simply keeps the globe: the task logs nothing above debug level, so it never fails or slows down the archiving cron. The browsers of your users never contact the tracked websites or a third party service, and the favicons of collapsed groups are not requested until the group is opened.

To fetch the favicons right away (after adding many websites for example):

```bash
./console sitegroups:fetch-favicons          # the websites waiting for their favicon
./console sitegroups:fetch-favicons --all    # every website
./console sitegroups:fetch-favicons --idsite=3,7   # some websites, even if their favicon is already stored
./console sitegroups:fetch-favicons --all --limit=500   # in batches, on a very large instance
```

Without option, the command only fetches the websites waiting in the queue, so it reports 0 once every favicon is stored. When a website changes its favicon, fetch it again with `--idsite`, or invalidate it and let the hourly task fetch it:

```bash
./console sitegroups:invalidate-favicons --idsite=3,7          # forgotten and queued for the next hourly run
./console sitegroups:invalidate-favicons --idsite=3,7 --fetch  # forgotten and fetched now
./console sitegroups:invalidate-favicons --all                 # every website, after a redesign of many sites for example
```

An invalidated website shows the neutral globe until its favicon is fetched again.

The task and the fetching do nothing while **Display website favicons** is off.

On an instance where websites are rarely added, contact the websites less often, or process larger batches on a large instance, in the optional `[SiteGroups]` section of the Matomo configuration:

```ini
; config/config.ini.php
[SiteGroups]
favicon_refresh_days = 30   ; days a favicon is kept before the website is contacted again
favicon_batch_size = 200    ; websites contacted per hourly run at most (a run also stops after 2 minutes)
```

A new `favicon_refresh_days` applies to the favicons fetched from then on. An invalid value falls back to its default.

Matomo only fetches favicons from public addresses. A website hosted on a private network shows a neutral globe, unless its IP range is allowed in the Matomo configuration:

```ini
; config/config.ini.php
[General]
allowed_private_egress_ranges[] = "10.0.0.0/8"
```

### All Websites dashboard

The groups are the Matomo website groups, so the All Websites dashboard lists your websites by group, with the totals of each group.

### API

`SiteGroups.getSiteGroups` returns the group of every website the current user can view:

```
?module=API&method=SiteGroups.getSiteGroups&format=JSON&token_auth=...
```

```json
[{"idsite": 1, "group": "Clients"}, {"idsite": 2, "group": ""}]
```

The group is also available in the `group` property of the SitesManager API responses, for example `SitesManager.getSitesWithAtLeastViewAccess`.

### Updating from SiteGroups 5.x

The groups saved with SiteGroups 5.x are moved automatically to the Matomo website groups during the update. A website that already had a Matomo group keeps it.

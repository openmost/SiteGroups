<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups;

use Piwik\Access;
use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\Db;
use Piwik\Piwik;
use Piwik\Site;

/**
 * API for plugin SiteGroups.
 *
 * Groups are stored in the core `site.group` column, the same one the All Websites dashboard
 * and the website search rely on.
 *
 * @method static \Piwik\Plugins\SiteGroups\API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    public const MAX_FAVICON_SITES = 100;

    /**
     * Returns the group of every website the current user can view.
     *
     * Lighter than `SitesManager.getSitesWithMinimumAccess`, it only reads two columns, which is
     * what the website selector needs to group the websites it lists.
     *
     * @return list<array{idsite: int, group: string, icon?: string}> An empty group means the website is ungrouped,
     *         `icon` is the data URI of the roll-up or mobile app icon.
     */
    public function getSiteGroups(): array
    {
        Piwik::checkUserHasSomeViewAccess();

        $idSites = array_map('intval', Access::getInstance()->getSitesIdWithAtLeastViewAccess());
        if (empty($idSites)) {
            return [];
        }

        $table = Common::prefixTable('site');
        $rows = Db::fetchAll(
            "SELECT idsite, `group`, `type` FROM `$table` WHERE idsite IN (" . implode(',', $idSites) . ') ORDER BY idsite'
        );

        // the icons of roll-ups and mobile apps are known without download, the selector shows them at once
        $displayFavicons = StaticContainer::get(SystemSettings::class)->areFaviconsDisplayed();

        return array_map(static function (array $row) use ($displayFavicons): array {
            $site = [
                'idsite' => (int) $row['idsite'],
                'group' => trim((string) $row['group']),
            ];
            $icon = $displayFavicons ? FaviconProvider::getIconForType((string) $row['type']) : null;
            if ($icon) {
                $site['icon'] = FaviconProvider::toDataUri($icon);
            }

            return $site;
        }, $rows);
    }

    /**
     * The stored favicons of the given websites, as data URIs the website selector shows before
     * their names. No website is contacted here: the missing or expired favicons are queued and
     * fetched by the SiteGroups scheduled task (or `./console sitegroups:fetch-favicons`).
     *
     * @param string $idSites comma separated website ids
     * @return list<array{idsite: int, favicon: string|null, queued: bool}> `favicon` is null for a
     *         website without a known favicon, and for every website when the setting is off.
     */
    public function getFavicons($idSites): array
    {
        Piwik::checkUserHasSomeViewAccess();

        $ids = array_slice(array_unique(array_map('intval', Site::getIdSitesFromIdSitesString($idSites))), 0, self::MAX_FAVICON_SITES);
        $ids = array_values(array_filter($ids, static function (int $idSite): bool {
            return $idSite > 0 && Piwik::isUserHasViewAccess($idSite);
        }));

        $displayFavicons = StaticContainer::get(SystemSettings::class)->areFaviconsDisplayed();
        $provider = StaticContainer::get(FaviconProvider::class);

        $favicons = [];
        $toQueue = [];
        foreach ($ids as $idSite) {
            $icon = null;
            $queued = false;
            if ($displayFavicons && !$provider->findStored($idSite, $icon)) {
                $toQueue[] = $idSite;
                $queued = true;
            }

            $favicons[] = [
                'idsite' => $idSite,
                'favicon' => $icon ? FaviconProvider::toDataUri($icon) : null,
                'queued' => $queued,
            ];
        }

        if ($toQueue) {
            $provider->queue($toQueue);
        }

        return $favicons;
    }
}

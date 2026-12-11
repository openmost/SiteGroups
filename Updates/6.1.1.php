<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\SiteGroups;

use Piwik\Container\StaticContainer;
use Piwik\Updater;
use Piwik\Updates as PiwikUpdates;

/**
 * 6.1.1: an update does not activate the plugin again, the favicons of every website are queued here.
 */
class Updates_6_1_1 extends PiwikUpdates
{
    public function doUpdate(Updater $updater)
    {
        StaticContainer::get(FaviconProvider::class)->queueAllSites();
    }
}

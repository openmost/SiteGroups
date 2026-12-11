<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups;

use Piwik\Container\StaticContainer;
use Piwik\Plugins\SiteGroups\Settings\IniConfig;

class Tasks extends \Piwik\Plugin\Tasks
{
    // a run also stops after this many seconds, whatever [SiteGroups] favicon_batch_size says
    public const TIME_BUDGET = 120;

    public function schedule()
    {
        $this->hourly('fetchQueuedFavicons', null, self::LOWEST_PRIORITY);
    }

    /**
     * Fetches the favicons the website selector asked for since the last run.
     */
    public function fetchQueuedFavicons(): void
    {
        if (!StaticContainer::get(SystemSettings::class)->areFaviconsDisplayed()) {
            return;
        }

        StaticContainer::get(FaviconProvider::class)->processQueue(IniConfig::getFaviconBatchSize(), self::TIME_BUDGET);
    }
}

<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups\Commands;

use Piwik\Container\StaticContainer;
use Piwik\Plugin\ConsoleCommand;
use Piwik\Plugins\SiteGroups\FaviconProvider;
use Piwik\Plugins\SiteGroups\SystemSettings;
use Piwik\Plugins\SitesManager\API as SitesManagerAPI;

/**
 * Fetches the website favicons now, instead of waiting for the hourly SiteGroups task.
 */
class FetchFavicons extends ConsoleCommand
{
    protected function configure()
    {
        $this->setName('sitegroups:fetch-favicons');
        $this->setDescription('Fetches the favicons shown in the website selector: the queued websites, or every website with --all.');
        $this->addNoValueOption('all', null, 'Fetch the favicon of every website again, even the ones already stored.');
        $this->addRequiredValueOption('idsite', null, 'Comma separated website ids to fetch again, even when their favicon is already stored.');
        $this->addRequiredValueOption('limit', null, 'Fetch this many websites at most, to work through a large instance in several runs.');
    }

    protected function doExecute(): int
    {
        $input = $this->getInput();
        $output = $this->getOutput();
        $provider = StaticContainer::get(FaviconProvider::class);

        if (!StaticContainer::get(SystemSettings::class)->areFaviconsDisplayed()) {
            $output->writeln('Website favicons are turned off in the SiteGroups General settings, nothing fetched.');
            return self::SUCCESS;
        }

        $limit = (int) $input->getOption('limit') ?: PHP_INT_MAX;

        if ($input->getOption('all')) {
            $idSites = array_map('intval', SitesManagerAPI::getInstance()->getAllSitesId());
        } elseif ($input->getOption('idsite')) {
            $idSites = array_map('intval', explode(',', (string) $input->getOption('idsite')));
        } else {
            $idSites = $provider->processQueue($limit);
            $output->writeln(sprintf('%d queued website(s) processed, %d left in the queue.', count($idSites), count($provider->getQueue())));
            if (!$idSites) {
                $output->writeln('Every favicon is up to date. To fetch some again, use --idsite=1,2,3 or --all, or sitegroups:invalidate-favicons to let the hourly task do it.');
            }
            return self::SUCCESS;
        }

        $idSites = array_slice($idSites, 0, $limit);
        $total = count($idSites);
        foreach ($idSites as $index => $idSite) {
            if (FaviconProvider::getTypeIcon($idSite)) {
                $output->writeln(sprintf('[%d/%d] Website %d: roll-up or mobile app, its icon needs no download', $index + 1, $total, $idSite));
                continue;
            }

            $icon = $provider->refresh($idSite);
            $output->writeln(sprintf('[%d/%d] Website %d: %s', $index + 1, $total, $idSite, $icon ? $icon['mime'] : 'no favicon found'));
        }
        $provider->dequeue($idSites);

        return self::SUCCESS;
    }
}

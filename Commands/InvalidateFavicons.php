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
 * Forgets stored favicons, for a website whose favicon changed, so they are fetched again.
 */
class InvalidateFavicons extends ConsoleCommand
{
    protected function configure()
    {
        $this->setName('sitegroups:invalidate-favicons');
        $this->setDescription('Forgets the stored favicons of some or all websites and queues them to be fetched again.');
        $this->addNoValueOption('all', null, 'Invalidate the favicon of every website.');
        $this->addRequiredValueOption('idsite', null, 'Comma separated website ids to invalidate.');
        $this->addNoValueOption('fetch', null, 'Fetch the invalidated favicons now instead of waiting for the hourly SiteGroups task.');
    }

    protected function doExecute(): int
    {
        $input = $this->getInput();
        $output = $this->getOutput();
        $provider = StaticContainer::get(FaviconProvider::class);

        if ($input->getOption('all')) {
            $idSites = array_map('intval', SitesManagerAPI::getInstance()->getAllSitesId());
        } elseif ($input->getOption('idsite')) {
            $idSites = array_map('intval', explode(',', (string) $input->getOption('idsite')));
        } else {
            $output->writeln('<error>Pass --idsite=1,2,3 or --all to choose the websites to invalidate.</error>');
            return self::FAILURE;
        }

        $queued = $provider->invalidate($idSites);
        $output->writeln(sprintf('%d favicon(s) invalidated and queued.', count($queued)));

        if (!$input->getOption('fetch')) {
            $output->writeln('They are fetched by the next hourly SiteGroups task, or now with ./console sitegroups:fetch-favicons');
            return self::SUCCESS;
        }

        if (!StaticContainer::get(SystemSettings::class)->areFaviconsDisplayed()) {
            $output->writeln('Website favicons are turned off in the SiteGroups General settings, nothing fetched.');
            return self::SUCCESS;
        }

        $total = count($queued);
        foreach ($queued as $index => $idSite) {
            $icon = $provider->refresh($idSite);
            $output->writeln(sprintf('[%d/%d] Website %d: %s', $index + 1, $total, $idSite, $icon ? $icon['mime'] : 'no favicon found'));
        }
        $provider->dequeue($queued);

        return self::SUCCESS;
    }
}

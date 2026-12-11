<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\SiteGroups;

use Piwik\Access;
use Piwik\Container\StaticContainer;
use Piwik\Option;
use Piwik\Plugins\SitesManager\API as SitesManagerAPI;

class SiteGroups extends \Piwik\Plugin
{
    public function registerEvents()
    {
        return [
            'Template.afterEventsReport' => 'renderOpenmostCommunicationAfterEvents',
            'Widget.filterWidgets' => 'addOpenmostCommunicationWidgets',
            'Template.beforeContent' => 'renderOpenmostCommunication',
            'AssetManager.getStylesheetFiles' => 'getStylesheetFiles',
            'Translate.getClientSideTranslationKeys' => 'getClientSideTranslationKeys',
            'Template.jsGlobalVariables' => 'addJsGlobalVariables',
            'SitesManager.deleteSite.end' => 'deleteSiteFavicon',
            'SitesManager.addSite.end' => 'queueSiteFavicon',
        ];
    }

    public function activate()
    {
        // an install reactivating the plugin may still hold the groups saved by SiteGroups 5.x
        LegacySettingsMigration::run();

        // the next hourly task run fetches every favicon, so the selector shows them from the start
        $idSites = Access::doAsSuperUser(function () {
            return SitesManagerAPI::getInstance()->getAllSitesId();
        });
        StaticContainer::get(FaviconProvider::class)->queue($idSites);
    }

    public function uninstall()
    {
        FaviconProvider::deleteAll();
    }

    public function queueSiteFavicon($idSite)
    {
        StaticContainer::get(FaviconProvider::class)->queue([(int) $idSite]);
    }

    public function deleteSiteFavicon($idSite)
    {
        Option::delete(FaviconProvider::OPTION_PREFIX . (int) $idSite);
    }

    public function addJsGlobalVariables(&$out)
    {
        // read by the website selector: favicons before the website names, ids at the end of the rows
        $settings = StaticContainer::get(SystemSettings::class);
        $out .= 'piwik.siteGroupsFavicons = ' . ($settings->areFaviconsDisplayed() ? 'true' : 'false') . ";\n";
        $out .= 'piwik.siteGroupsSiteIds = ' . ($settings->areSiteIdsDisplayed() ? 'true' : 'false') . ";\n";
    }

    public function getStylesheetFiles(&$stylesheets)
    {
        $stylesheets[] = 'plugins/SiteGroups/stylesheets/sitegroups.less';
    }

    public function getClientSideTranslationKeys(&$translationKeys)
    {
        $translationKeys[] = 'SiteGroups_Group';
        $translationKeys[] = 'SiteGroups_Ungrouped';
        $translationKeys[] = 'SiteGroups_ToggleGroup';
    }

    public function renderOpenmostCommunication(&$out, $layout, $module = '', $action = '')
    {
        OpenmostCommunication::beforeContent($out, (string) $layout, (string) $module, (string) $action, $this->getPluginName());
    }

    public function addOpenmostCommunicationWidgets($list)
    {
        OpenmostCommunication::filterWidgets($list, $this->getPluginName());
    }

    public function renderOpenmostCommunicationAfterEvents(&$out, $dataTable = null)
    {
        OpenmostCommunication::afterEventsReport($out, $this->getPluginName());
    }
}

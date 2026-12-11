<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups;

use Piwik\Config;
use Piwik\Piwik;
use Piwik\Plugins\SiteGroups\Settings\IniConfig;
use Piwik\Settings\FieldConfig;
use Piwik\Settings\Setting;

class SystemSettings extends \Piwik\Settings\Plugin\SystemSettings
{
    /** @var Setting */
    public $displayFavicons;

    /** @var Setting */
    public $displaySiteIds;

    protected function init()
    {
        $this->displayFavicons = $this->makeSetting('displayFavicons', true, FieldConfig::TYPE_BOOL, function (FieldConfig $field) {
            $field->title = Piwik::translate('SiteGroups_DisplayFavicons');
            $field->description = Piwik::translate('SiteGroups_DisplayFaviconsDescription', IniConfig::getFaviconRefreshDays());
            $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
        });

        $this->displaySiteIds = $this->makeSetting('displaySiteIds', true, FieldConfig::TYPE_BOOL, function (FieldConfig $field) {
            $field->title = Piwik::translate('SiteGroups_DisplaySiteIds');
            // the core limit of the selector is easy to miss, shown here with its current value
            $field->description = Piwik::translate('SiteGroups_DisplaySiteIdsDescription') . ' '
                . Piwik::translate('SiteGroups_SelectorLimitNotice', (int) (Config::getInstance()->General['site_selector_max_sites'] ?? 15));
            $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
        });
    }

    public function areFaviconsDisplayed(): bool
    {
        return (bool) $this->displayFavicons->getValue();
    }

    public function areSiteIdsDisplayed(): bool
    {
        return (bool) $this->displaySiteIds->getValue();
    }
}

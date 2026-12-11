<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups\Settings;

use Exception;
use Piwik\Config;

/**
 * The optional [SiteGroups] section of config/config.ini.php: install-wide values only a server
 * administrator changes, kept out of the settings pages. An invalid value falls back to its default.
 */
class IniConfig
{
    public const SECTION = 'SiteGroups';

    public const DEFAULT_FAVICON_REFRESH_DAYS = 30;
    public const DEFAULT_FAVICON_BATCH_SIZE = 200;

    /**
     * Days a fetched favicon is kept before the website is contacted again
     */
    public static function getFaviconRefreshDays(): int
    {
        return self::getInteger('favicon_refresh_days', self::DEFAULT_FAVICON_REFRESH_DAYS, 1);
    }

    /**
     * Websites contacted per run of the hourly task at most
     */
    public static function getFaviconBatchSize(): int
    {
        return self::getInteger('favicon_batch_size', self::DEFAULT_FAVICON_BATCH_SIZE, 1);
    }

    private static function getInteger(string $key, int $default, int $min): int
    {
        $value = self::get($key);
        if (is_int($value)) {
            return $value >= $min ? $value : $default;
        }
        if (is_string($value) && preg_match('/^\d{1,9}$/', trim($value))) {
            $value = (int) trim($value);
            return $value >= $min ? $value : $default;
        }

        return $default;
    }

    /**
     * @return mixed
     */
    private static function get(string $key)
    {
        try {
            $section = Config::getInstance()->{self::SECTION};
        } catch (Exception $e) {
            return null;
        }

        return is_array($section) ? ($section[$key] ?? null) : null;
    }
}

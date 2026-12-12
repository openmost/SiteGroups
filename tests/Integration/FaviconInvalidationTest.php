<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups\tests\Integration;

use Piwik\Option;
use Piwik\Plugins\SiteGroups\FaviconProvider;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group SiteGroups
 * @group Plugins
 */
class FaviconInvalidationTest extends IntegrationTestCase
{
    private FaviconProvider $provider;

    public function setUp(): void
    {
        parent::setUp();

        FakeAccess::$superUser = true;
        Fixture::createWebsite('2024-01-01 00:00:00', 0, 'Site 1', 'https://one.example.com');
        Fixture::createWebsite('2024-01-01 00:00:00', 0, 'Site 2', 'https://two.example.com');
        Fixture::createWebsite('2024-01-01 00:00:00', 0, 'App', false, 1, null, null, null, 'mobileapp');

        $this->provider = new FaviconProvider();
        Option::delete(FaviconProvider::QUEUE_OPTION);
        foreach ([1, 2] as $idSite) {
            Option::set(FaviconProvider::OPTION_PREFIX . $idSite, json_encode([
                'url' => md5('https://example.com'),
                'expires' => time() + 86400,
                'mime' => 'image/png',
                'data' => base64_encode('png'),
            ]));
        }
    }

    public function testInvalidateForgetsTheStoredFaviconAndQueuesTheWebsite(): void
    {
        $this->assertSame([1], $this->provider->invalidate([1]));

        $this->assertFalse(Option::get(FaviconProvider::OPTION_PREFIX . 1));
        $this->assertNotFalse(Option::get(FaviconProvider::OPTION_PREFIX . 2));
        $this->assertSame([1], $this->provider->getQueue());
    }

    public function testInvalidateLeavesOutMeasurablesWithoutFavicon(): void
    {
        $this->assertSame([1, 2], $this->provider->invalidate([1, 2, 3, 3]));
        $this->assertSame([1, 2], $this->provider->getQueue());
    }

    public function testDequeueOnlyRemovesTheGivenWebsites(): void
    {
        $this->provider->queue([1, 2]);
        $this->provider->dequeue([1]);

        $this->assertSame([2], $this->provider->getQueue());
    }
}

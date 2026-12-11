<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\SiteGroups\FaviconProvider;

/**
 * @group SiteGroups
 * @group Plugins
 */
class FaviconProviderTest extends TestCase
{
    public function testFindIconUrlsListsIconLinksBeforeTouchIcons(): void
    {
        $html = '<html><head>
            <link rel="apple-touch-icon" href="/apple.png">
            <link rel="stylesheet" href="/style.css">
            <link href="img/favicon.svg" rel="icon" type="image/svg+xml">
            <LINK REL="shortcut icon" HREF=\'https://cdn.example.org/fav.ico\'>
        </head></html>';

        $this->assertSame([
            'https://example.com/blog/img/favicon.svg',
            'https://cdn.example.org/fav.ico',
            'https://example.com/apple.png',
        ], FaviconProvider::findIconUrls($html, 'https://example.com/blog/index.html'));
    }

    public function testFindIconUrlsDecodesEntitiesAndIgnoresOtherSchemes(): void
    {
        $html = '<link rel="icon" href="/fav.png?v=1&amp;s=32"><link rel="icon" href="javascript:alert(1)">';

        $this->assertSame(
            ['https://example.com/fav.png?v=1&s=32'],
            FaviconProvider::findIconUrls($html, 'https://example.com')
        );
    }

    /**
     * @dataProvider getUrlsToResolve
     */
    public function testResolveUrl(string $href, string $base, ?string $expected): void
    {
        $this->assertSame($expected, FaviconProvider::resolveUrl($href, $base));
    }

    public function getUrlsToResolve(): array
    {
        return [
            ['/favicon.ico', 'https://example.com/a/b', 'https://example.com/favicon.ico'],
            ['favicon.ico', 'https://example.com/a/b', 'https://example.com/a/favicon.ico'],
            ['favicon.ico', 'https://example.com', 'https://example.com/favicon.ico'],
            ['//cdn.example.org/f.png', 'http://example.com', 'http://cdn.example.org/f.png'],
            ['/f.png', 'https://example.com:8443/', 'https://example.com:8443/f.png'],
            ['https://other.org/f.png', 'https://example.com', 'https://other.org/f.png'],
            ['file:///etc/passwd', 'https://example.com', null],
            ['ftp://example.com/f.ico', 'https://example.com', null],
            ['/f.png', 'not a url', null],
        ];
    }

    public function testDetectMimeTypeReadsTheSignature(): void
    {
        $this->assertSame('image/png', FaviconProvider::detectMimeType("\x89PNG\r\n\x1a\n...."));
        $this->assertSame('image/x-icon', FaviconProvider::detectMimeType("\x00\x00\x01\x00\x01\x00"));
        $this->assertSame('image/gif', FaviconProvider::detectMimeType('GIF89a....'));
        $this->assertSame('image/jpeg', FaviconProvider::detectMimeType("\xFF\xD8\xFF\xE0"));
        $this->assertSame('image/webp', FaviconProvider::detectMimeType('RIFF0000WEBPVP8 '));
        $this->assertSame('image/svg+xml', FaviconProvider::detectMimeType('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>'));
        $this->assertNull(FaviconProvider::detectMimeType('<!DOCTYPE html><html><svg></svg></html>'));
        $this->assertNull(FaviconProvider::detectMimeType('{"error": "not found"}'));
    }

    public function testDecodeDataUriKeepsImagesOnly(): void
    {
        $png = "\x89PNG\r\n\x1a\nrest";

        $this->assertSame(
            ['mime' => 'image/png', 'data' => $png],
            FaviconProvider::decodeDataUri('data:image/png;base64,' . base64_encode($png))
        );
        $this->assertNull(FaviconProvider::decodeDataUri('data:image/png;base64,' . base64_encode('<html>')));
        $this->assertNull(FaviconProvider::decodeDataUri('data:text/html;base64,' . base64_encode($png)));
    }
}

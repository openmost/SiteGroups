<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

declare(strict_types=1);

namespace Piwik\Plugins\SiteGroups;

use Piwik\Http;
use Piwik\Log;
use Piwik\Option;
use Piwik\Site;

/**
 * Fetches the favicon of a website from its main URL, server side, so the browsers of the Matomo
 * users never call the tracked websites or a third party favicon service.
 *
 * Favicons are fetched in the background (scheduled task, console command), never while a user
 * waits, then stored in the option table.
 *
 * The URL of a website is set by its admins, so it is untrusted: requests only go through the
 * SSRF-safe HTTP path of Matomo (public IPs, or `[General] allowed_private_egress_ranges`), and
 * only image bytes recognized by their signature are kept and served.
 */
class FaviconProvider
{
    public const MAX_ICON_BYTES = 102400;
    public const MAX_HTML_BYTES = 262144;
    public const TIMEOUT = 5;
    public const CACHE_TTL = 2592000;
    public const MISS_CACHE_TTL = 86400;
    private const MAX_CANDIDATES = 4;

    public const OPTION_PREFIX = 'SiteGroups.favicon.';

    public const QUEUE_OPTION = 'SiteGroups.faviconQueue';
    public const MAX_QUEUE_SIZE = 20000;

    /**
     * Fetches the favicon of a website now and stores it in the option table, where it survives a
     * cache clear and the development mode, so a website is contacted once per CACHE_TTL at most.
     *
     * Only called from the scheduled task and the console command: a user request never waits
     * for a tracked website.
     *
     * @return array{mime: string, data: string}|null
     */
    public function refresh(int $idSite): ?array
    {
        $siteUrl = self::getSiteUrl($idSite);
        if ($siteUrl === '') {
            return null;
        }

        $icon = $this->fetch($siteUrl);
        Option::set(self::OPTION_PREFIX . $idSite, json_encode([
            'url' => md5($siteUrl),
            'expires' => time() + ($icon ? self::CACHE_TTL : self::MISS_CACHE_TTL),
            'mime' => $icon['mime'] ?? null,
            'data' => $icon ? base64_encode($icon['data']) : null,
        ]));

        return $icon;
    }

    /**
     * Websites whose favicon is missing or expired, fetched by the next scheduled task run.
     *
     * @param int[] $idSites
     */
    public function queue(array $idSites): void
    {
        $queue = array_values(array_unique(array_merge($this->getQueue(), array_map('intval', $idSites))));
        Option::set(self::QUEUE_OPTION, implode(',', array_slice($queue, 0, self::MAX_QUEUE_SIZE)));
    }

    /**
     * @return int[]
     */
    public function getQueue(): array
    {
        $queue = trim((string) Option::get(self::QUEUE_OPTION));

        return $queue === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $queue))));
    }

    /**
     * Fetches the favicons of the queued websites one after the other, until $limit websites or
     * $timeBudget seconds (0 for no limit). The ones left over stay queued for the next run.
     *
     * @return int[] the websites processed
     */
    public function processQueue(int $limit, int $timeBudget = 0): array
    {
        $deadline = $timeBudget > 0 ? time() + $timeBudget : PHP_INT_MAX;
        $processed = [];

        while (count($processed) < $limit && time() < $deadline) {
            $queue = $this->getQueue();
            if (!$queue) {
                break;
            }

            $idSite = array_shift($queue);
            // dequeued first: a website failing for an unexpected reason must not block the queue
            Option::set(self::QUEUE_OPTION, implode(',', $queue));
            $this->refresh($idSite);
            $processed[] = $idSite;
        }

        return $processed;
    }

    /**
     * Reads the stored favicon without contacting the website.
     *
     * @param array{mime: string, data: string}|null $icon set to the favicon, null for a website without one
     * @return bool false when the favicon was never fetched, expired or the website URL changed
     */
    public function findStored(int $idSite, ?array &$icon): bool
    {
        $icon = null;
        $siteUrl = self::getSiteUrl($idSite);
        if ($siteUrl === '') {
            return true;
        }

        $stored = json_decode((string) Option::get(self::OPTION_PREFIX . $idSite), true);
        if (!is_array($stored) || ($stored['url'] ?? '') !== md5($siteUrl) || (int) ($stored['expires'] ?? 0) <= time()) {
            return false;
        }

        $icon = self::fromStoredEntry($stored);

        return true;
    }

    public static function toDataUri(array $icon): string
    {
        return 'data:' . $icon['mime'] . ';base64,' . base64_encode($icon['data']);
    }

    public static function deleteAll(): void
    {
        Option::deleteLike(self::OPTION_PREFIX . '%');
        Option::delete(self::QUEUE_OPTION);
    }

    /**
     * @return array{mime: string, data: string}|null
     */
    public function fetch(string $siteUrl): ?array
    {
        if (!self::isSafeFetchAvailable() || !self::isHttpUrl($siteUrl)) {
            return null;
        }

        $candidates = [];
        $page = $this->download($siteUrl, self::MAX_HTML_BYTES, true);
        if ($page !== null) {
            $candidates = self::findIconUrls($page['data'], $page['url']);
        }
        $fallback = self::resolveUrl('/favicon.ico', $page['url'] ?? $siteUrl);
        if ($fallback !== null && !in_array($fallback, $candidates, true)) {
            $candidates[] = $fallback;
        }

        foreach (array_slice($candidates, 0, self::MAX_CANDIDATES) as $candidate) {
            $icon = strpos($candidate, 'data:') === 0
                ? self::decodeDataUri($candidate)
                : $this->downloadIcon($candidate);
            if ($icon !== null) {
                return $icon;
            }
        }

        return null;
    }

    /**
     * Icon URLs declared by a page, best first: `icon` links in document order, then the
     * `apple-touch-icon` ones, which are bigger but still fine once scaled down.
     *
     * @return string[]
     */
    public static function findIconUrls(string $html, string $baseUrl): array
    {
        if (!preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
            return [];
        }

        $icons = [];
        $touchIcons = [];
        foreach ($tags[0] as $tag) {
            $rel = strtolower(self::getAttribute($tag, 'rel'));
            $href = html_entity_decode(self::getAttribute($tag, 'href'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($rel === '' || $href === '') {
                continue;
            }

            $relTokens = preg_split('/\s+/', $rel) ?: [];
            if (in_array('icon', $relTokens, true)) {
                $url = self::resolveUrl($href, $baseUrl);
                if ($url !== null) {
                    $icons[] = $url;
                }
            } elseif (in_array('apple-touch-icon', $relTokens, true) || in_array('apple-touch-icon-precomposed', $relTokens, true)) {
                $url = self::resolveUrl($href, $baseUrl);
                if ($url !== null) {
                    $touchIcons[] = $url;
                }
            }
        }

        return array_values(array_unique(array_merge($icons, $touchIcons)));
    }

    public static function resolveUrl(string $href, string $baseUrl): ?string
    {
        $href = trim($href);
        if ($href === '') {
            return null;
        }

        if (preg_match('#^data:image/#i', $href)) {
            return $href;
        }

        if (preg_match('#^https?://#i', $href)) {
            return self::isHttpUrl($href) ? $href : null;
        }

        $base = parse_url($baseUrl);
        if (empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        $scheme = strtolower($base['scheme']);
        $origin = $scheme . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');

        if (strpos($href, '//') === 0) {
            $url = $scheme . ':' . $href;
            return self::isHttpUrl($url) ? $url : null;
        }

        // any other scheme (javascript:, file:, ...) is not an icon we fetch
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return null;
        }

        if ($href[0] === '/') {
            return $origin . $href;
        }

        $path = $base['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin . ($directory === '' ? '/' : $directory) . $href;
    }

    /**
     * The image type read from the bytes themselves, the Content-Type of the response is not trusted.
     */
    public static function detectMimeType(string $data): ?string
    {
        if (strncmp($data, "\x89PNG\r\n\x1a\n", 8) === 0) {
            return 'image/png';
        }
        if (strncmp($data, 'GIF87a', 6) === 0 || strncmp($data, 'GIF89a', 6) === 0) {
            return 'image/gif';
        }
        if (strncmp($data, "\xFF\xD8\xFF", 3) === 0) {
            return 'image/jpeg';
        }
        if (strncmp($data, "\x00\x00\x01\x00", 4) === 0) {
            return 'image/x-icon';
        }
        if (strncmp($data, 'RIFF', 4) === 0 && substr($data, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        $head = ltrim(substr($data, 0, 1024), "\xEF\xBB\xBF \t\r\n");
        if (preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $head)) {
            return 'image/svg+xml';
        }

        return null;
    }

    /**
     * @return array{mime: string, data: string}|null
     */
    public static function decodeDataUri(string $uri): ?array
    {
        if (!preg_match('#^data:image/[a-z0-9.+-]+(;[a-z0-9=-]+)*;base64,(.+)$#is', $uri, $matches)) {
            return null;
        }

        $data = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);

        return $data === false ? null : self::toIcon($data);
    }

    public static function isSafeFetchAvailable(): bool
    {
        // the SSRF-safe path ships with every Matomo 6, checked anyway as the favicons rely on it
        return (new \ReflectionMethod(Http::class, 'sendHttpRequest'))->getNumberOfParameters() >= 13;
    }

    /**
     * @return array{mime: string, data: string}|null
     */
    private function downloadIcon(string $url): ?array
    {
        $response = $this->download($url, self::MAX_ICON_BYTES, false);

        return $response === null ? null : self::toIcon($response['data']);
    }

    /**
     * @return array{data: string, url: string}|null
     */
    private function download(string $url, int $maxBytes, bool $allowTruncated): ?array
    {
        try {
            $response = Http::sendHttpRequest(
                $url,
                self::TIMEOUT,
                null,
                null,
                0,
                false,
                [0, $maxBytes],
                true,
                'GET',
                null,
                null,
                true,
                true
            );
        } catch (\Throwable $e) {
            Log::debug('SiteGroups: favicon request to %s refused or failed: %s', $url, $e->getMessage());
            return null;
        }

        $status = (int) ($response['status'] ?? 0);
        $data = (string) ($response['data'] ?? '');
        if (($status !== 200 && $status !== 206) || $data === '') {
            return null;
        }

        if (strlen($data) > $maxBytes) {
            if (!$allowTruncated) {
                return null;
            }
            $data = substr($data, 0, $maxBytes);
        }

        $effectiveUrl = (string) ($response['effectiveUrl'] ?? '');

        return ['data' => $data, 'url' => self::isHttpUrl($effectiveUrl) ? $effectiveUrl : $url];
    }

    /**
     * @return array{mime: string, data: string}|null
     */
    private static function toIcon(string $data): ?array
    {
        if ($data === '' || strlen($data) > self::MAX_ICON_BYTES) {
            return null;
        }

        $mime = self::detectMimeType($data);

        return $mime === null ? null : ['mime' => $mime, 'data' => $data];
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{mime: string, data: string}|null
     */
    private static function fromStoredEntry(array $entry): ?array
    {
        if (!is_string($entry['mime'] ?? null) || !is_string($entry['data'] ?? null)) {
            return null;
        }

        $data = base64_decode($entry['data'], true);

        return $data === false ? null : ['mime' => $entry['mime'], 'data' => $data];
    }

    private static function getSiteUrl(int $idSite): string
    {
        return trim((string) Site::getMainUrlFor($idSite));
    }

    private static function getAttribute(string $tag, string $name): string
    {
        $pattern = '/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
        if (!preg_match($pattern, $tag, $matches)) {
            return '';
        }

        foreach ([1, 2, 3] as $group) {
            if (isset($matches[$group]) && $matches[$group] !== '') {
                return trim($matches[$group]);
            }
        }

        return '';
    }

    private static function isHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']);
    }
}

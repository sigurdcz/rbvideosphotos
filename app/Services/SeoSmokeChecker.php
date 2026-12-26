<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMXPath;

final class SeoSmokeChecker
{
    /** @var callable(string): array{status:int,body:string,headers:array<string,string>} */
    private $fetch;

    /** @param callable(string): array{status:int,body:string,headers:array<string,string>} $fetch */
    public function __construct(callable $fetch)
    {
        $this->fetch = $fetch;
    }

    /**
     * @param list<string> $requiredPaths
     * @param array<string,string> $requiredLinks Source paths mapped to required main-content link destinations.
     * @param array<string,string> $permanentRedirects Absolute legacy URLs mapped to absolute targets.
     * @return array{ok:bool,checked:int,errors:list<string>}
     */
    public function check(
        string $baseUrl,
        array $requiredPaths,
        ?string $canonicalOrigin = null,
        array $requiredLinks = [],
        array $permanentRedirects = []
    ): array {
        $baseUrl = rtrim($baseUrl, '/');
        $canonicalOrigin = rtrim($canonicalOrigin ?? $baseUrl, '/');
        $errors = [];
        $checked = [];
        $internalLinks = [];

        foreach ($requiredPaths as $path) {
            $url = $this->url($baseUrl, $path);
            $response = $this->fetchOnce($url, $checked);
            $this->checkPage($url, $this->url($canonicalOrigin, $path), $response, $errors);
            $this->collectInternalLinks($baseUrl, $url, $response, $internalLinks);
        }

        $sitemapUrl = $baseUrl . '/sitemap.xml';
        $sitemap = $this->fetchOnce($sitemapUrl, $checked);
        $sitemapUrls = $this->parseSitemap($sitemapUrl, $sitemap, $errors);
        $this->checkDiscoveryFiles($baseUrl, $canonicalOrigin, $checked, $errors);
        $sitemapSet = array_fill_keys($sitemapUrls, true);

        foreach ($requiredPaths as $path) {
            $canonicalUrl = $this->url($canonicalOrigin, $path);
            if (!isset($sitemapSet[$canonicalUrl])) {
                $errors[] = $canonicalUrl . ': missing from sitemap.xml';
            }
        }

        foreach ($sitemapUrls as $canonicalUrl) {
            if (!str_starts_with($canonicalUrl, $canonicalOrigin . '/')) {
                $errors[] = $canonicalUrl . ': sitemap URL is outside the canonical origin';
                continue;
            }
            $url = $baseUrl . substr($canonicalUrl, strlen($canonicalOrigin));
            $response = $this->fetchOnce($url, $checked);
            $this->checkPage($url, $canonicalUrl, $response, $errors);
            $this->collectInternalLinks($baseUrl, $url, $response, $internalLinks);
        }

        foreach (array_keys($internalLinks) as $url) {
            $response = $this->fetchOnce($url, $checked);
            if ($response['status'] >= 400 || $response['status'] === 0) {
                $errors[] = $url . ': internal link returned HTTP ' . $response['status'];
            }
        }

        foreach ($requiredLinks as $source => $target) {
            $url = $this->url($baseUrl, $source);
            $response = $this->fetchOnce($url, $checked);
            $xpath = $response['status'] === 200 ? $this->htmlXPath($response['body']) : null;
            $found = false;
            if ($xpath !== null) {
                foreach ($xpath->query('//main//a[@href and normalize-space(.) != ""]') ?: [] as $anchor) {
                    if ($anchor->getAttribute('href') === $target) {
                        $found = true;
                        break;
                    }
                }
            }
            if (!$found) {
                $errors[] = $url . ': missing a text link to ' . $target . ' in main HTML';
            }
        }

        foreach ($permanentRedirects as $source => $target) {
            $response = $this->fetchOnce($source, $checked);
            $location = $response['headers']['location'] ?? '';
            if ($response['status'] !== 301 || $location !== $target) {
                $errors[] = $source . ': expected 301 to ' . $target . ', got HTTP '
                    . $response['status'] . ' ' . ($location === '' ? '(no Location)' : $location);
            }
        }

        return ['ok' => $errors === [], 'checked' => count($checked), 'errors' => array_values(array_unique($errors))];
    }

    private function checkDiscoveryFiles(string $baseUrl, string $canonicalOrigin, array &$checked, array &$errors): void
    {
        $sitemap = preg_quote($canonicalOrigin . '/sitemap.xml', '~');
        $requirements = [
            '/robots.txt' => ['~^Sitemap:[ \t]*' . $sitemap . '[ \t]*\r?$~mi' => 'canonical Sitemap directive'],
            '/llms.txt' => [
                '~\A# [^\r\n]+~' => 'Markdown site heading',
                '~\]\(' . $sitemap . '\)~' => 'Markdown link to the canonical sitemap',
            ],
        ];

        foreach ($requirements as $path => $patterns) {
            $url = $baseUrl . $path;
            $response = $this->fetchOnce($url, $checked);
            if ($response['status'] !== 200) {
                $errors[] = $url . ': expected HTTP 200, got ' . $response['status'];
                continue;
            }

            $contentType = explode(';', $response['headers']['content-type'] ?? '', 2)[0];
            if (strtolower(trim($contentType)) !== 'text/plain') {
                $errors[] = $url . ': expected Content-Type text/plain, got ' . ($contentType ?: '(missing)');
            }
            foreach ($patterns as $pattern => $description) {
                if (preg_match($pattern, $response['body']) !== 1) {
                    $errors[] = $url . ': missing ' . $description;
                }
            }
        }
    }

    /** @param array<string,array{status:int,body:string,headers:array<string,string>}> $cache */
    private function fetchOnce(string $url, array &$cache): array
    {
        if (!isset($cache[$url])) {
            $cache[$url] = ($this->fetch)($url);
        }
        return $cache[$url];
    }

    /** @param array{status:int,body:string,headers:array<string,string>} $response @param list<string> $errors */
    private function checkPage(string $url, string $canonicalUrl, array $response, array &$errors): void
    {
        if ($response['status'] !== 200) {
            $errors[] = $url . ': expected HTTP 200, got ' . $response['status'];
            return;
        }

        $xpath = $this->htmlXPath($response['body']);
        if ($xpath === null) {
            $errors[] = $url . ': HTML cannot be parsed';
            return;
        }

        $this->requireOneNonEmpty($xpath, '//title', 'title', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content', 'meta description', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//h1', 'H1', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[@property="og:title"]/@content', 'og:title', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[@property="og:description"]/@content', 'og:description', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[@property="og:url"]/@content', 'og:url', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[@name="twitter:card"]/@content', 'twitter:card', $url, $errors);
        $this->requireOneNonEmpty($xpath, '//meta[@name="twitter:title"]/@content', 'twitter:title', $url, $errors);
        if (!str_contains($response['body'], 'cms-tracking-config')) {
            $errors[] = $url . ': tracking runtime marker is missing';
        }

        $robots = strtolower(trim($this->firstValue($xpath, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots"]/@content')));
        if (parse_url($url, PHP_URL_HOST) === 'staging.rbvideosphotos.cz') {
            if (!in_array('noindex', array_map('trim', explode(',', $robots)), true)) {
                $errors[] = $url . ': staging requires noindex, got ' . $robots;
            }
        } elseif (!in_array('index', array_map('trim', explode(',', $robots)), true)) {
            $errors[] = $url . ': expected explicit index robots directive, got ' . ($robots === '' ? '(missing)' : $robots);
        }

        $canonical = rtrim($this->firstValue($xpath, '//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]/@href'), '/');
        if ($canonical !== rtrim($canonicalUrl, '/')) {
            $errors[] = $url . ': expected canonical ' . $canonicalUrl . ', got ' . ($canonical === '' ? '(missing)' : $canonical);
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $node) {
            $json = trim((string) $node->textContent);
            if ($json === '' || json_decode($json, true) === null && json_last_error() !== JSON_ERROR_NONE) {
                $errors[] = $url . ': invalid JSON-LD (' . json_last_error_msg() . ')';
            }
        }
    }

    /** @param list<string> $errors */
    private function requireOneNonEmpty(DOMXPath $xpath, string $query, string $label, string $url, array &$errors): void
    {
        $nodes = $xpath->query($query);
        $count = $nodes === false ? 0 : $nodes->length;
        if ($count !== 1) {
            $errors[] = $url . ': expected exactly one ' . $label . ', found ' . $count;
            return;
        }
        if (trim((string) $nodes->item(0)?->textContent) === '') {
            $errors[] = $url . ': empty ' . $label;
        }
    }

    private function firstValue(DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        return $nodes !== false && $nodes->length > 0 ? trim((string) $nodes->item(0)?->nodeValue) : '';
    }

    /** @param array{status:int,body:string,headers:array<string,string>} $response @param array<string,true> $links */
    private function collectInternalLinks(string $baseUrl, string $pageUrl, array $response, array &$links): void
    {
        if ($response['status'] !== 200 || $response['body'] === '') {
            return;
        }
        $xpath = $this->htmlXPath($response['body']);
        if ($xpath === null) {
            return;
        }
        foreach ($xpath->query('//a[@href]/@href') ?: [] as $node) {
            $href = trim((string) $node->nodeValue);
            if ($href === '' || str_starts_with($href, '#') || preg_match('~^(mailto|tel|javascript):~i', $href)) {
                continue;
            }
            if (str_starts_with($href, '/')) {
                $url = $this->url($baseUrl, (string) parse_url($href, PHP_URL_PATH));
            } elseif (preg_match('~^https?://~i', $href)) {
                $url = preg_replace('~#.*$~', '', $href) ?? $href;
            } else {
                $directory = rtrim(dirname((string) parse_url($pageUrl, PHP_URL_PATH)), '/\\');
                $url = $this->url($baseUrl, $directory . '/' . (string) parse_url($href, PHP_URL_PATH));
            }
            if ($this->sameOrigin($baseUrl, $url)) {
                $links[$url] = true;
            }
        }
    }

    private function htmlXPath(string $html): ?DOMXPath
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded ? new DOMXPath($dom) : null;
    }

    /** @param array{status:int,body:string,headers:array<string,string>} $response @param list<string> $errors @return list<string> */
    private function parseSitemap(string $url, array $response, array &$errors): array
    {
        if ($response['status'] !== 200) {
            $errors[] = $url . ': expected HTTP 200, got ' . $response['status'];
            return [];
        }
        $xml = simplexml_load_string($response['body']);
        if ($xml === false) {
            $errors[] = $url . ': invalid XML';
            return [];
        }
        $urls = [];
        foreach ($xml->url as $item) {
            $loc = trim((string) $item->loc);
            if ($loc !== '') {
                $urls[] = $loc;
            }
        }
        if ($urls === []) {
            $errors[] = $url . ': sitemap contains no URLs';
        }
        if (count($urls) !== count(array_unique($urls))) {
            $errors[] = $url . ': sitemap contains duplicate URLs';
        }
        return array_values(array_unique($urls));
    }

    private function url(string $baseUrl, string $path): string
    {
        $path = trim($path);
        return $path === '' || $path === '/' ? $baseUrl . '/' : $baseUrl . '/' . ltrim($path, '/');
    }

    private function sameOrigin(string $baseUrl, string $url): bool
    {
        return strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) === strtolower((string) parse_url($url, PHP_URL_SCHEME))
            && strtolower((string) parse_url($baseUrl, PHP_URL_HOST)) === strtolower((string) parse_url($url, PHP_URL_HOST))
            && (parse_url($baseUrl, PHP_URL_PORT) ?: null) === (parse_url($url, PHP_URL_PORT) ?: null);
    }
}

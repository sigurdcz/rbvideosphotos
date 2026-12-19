<?php

declare(strict_types=1);

use App\Services\SeoSmokeChecker;
use App\Services\RobotsGenerator;

function register_seo_smoke_checker_tests(callable $test, callable $assert): void
{
    $discovery = static fn(string $origin, string $canonical): array => [
        $origin . '/robots.txt' => [
            'status' => 200,
            'body' => "User-agent: *\nAllow: /\nSitemap: $canonical/sitemap.xml\n",
            'headers' => ['content-type' => 'text/plain; charset=UTF-8'],
        ],
        $origin . '/llms.txt' => [
            'status' => 200,
            'body' => "# Example\n\n- [Sitemap]($canonical/sitemap.xml)\n",
            'headers' => ['content-type' => 'text/plain'],
        ],
    ];
    $page = static fn(string $url, string $robots = 'index,follow'): string => '<!doctype html><html><head>'
        . '<title>Unique title</title><meta name="description" content="Useful description">'
        . '<meta name="robots" content="' . $robots . '"><link rel="canonical" href="' . $url . '">'
        . '<meta property="og:title" content="OG title"><meta property="og:description" content="OG description"><meta property="og:url" content="' . $url . '">'
        . '<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="Twitter title">'
        . '<script id="cms-tracking-config" type="application/json">{}</script>'
        . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebPage"}</script>'
        . '</head><body><h1>Page heading</h1></body></html>';

    $test('SEO smoke accepts complete indexable pages and discovery files', function () use ($assert, $page, $discovery): void {
        $responses = [
            'https://example.test/' => ['status' => 200, 'body' => $page('https://example.test/'), 'headers' => []],
            'https://example.test/service' => ['status' => 200, 'body' => $page('https://example.test/service'), 'headers' => []],
            'https://example.test/sitemap.xml' => ['status' => 200, 'body' => '<?xml version="1.0"?><urlset><url><loc>https://example.test/</loc></url><url><loc>https://example.test/service</loc></url></urlset>', 'headers' => []],
        ] + $discovery('https://example.test', 'https://example.test');
        $result = (new SeoSmokeChecker(static fn(string $url): array => $responses[$url]))->check('https://example.test', ['/', '/service']);
        $assert($result['ok'] === true, implode("\n", $result['errors']));
        $assert($result['checked'] === 5);
    });

    $test('SEO smoke rejects 404, noindex, missing sitemap URL and invalid JSON-LD', function () use ($assert, $page, $discovery): void {
        $broken = str_replace('{"@context":"https://schema.org","@type":"WebPage"}', '{broken', $page('https://example.test/', 'noindex,nofollow'));
        $responses = [
            'https://example.test/' => ['status' => 200, 'body' => $broken, 'headers' => []],
            'https://example.test/service' => ['status' => 404, 'body' => '', 'headers' => []],
            'https://example.test/sitemap.xml' => ['status' => 200, 'body' => '<?xml version="1.0"?><urlset><url><loc>https://example.test/</loc></url></urlset>', 'headers' => []],
        ] + $discovery('https://example.test', 'https://example.test');
        $result = (new SeoSmokeChecker(static fn(string $url): array => $responses[$url]))->check('https://example.test', ['/', '/service']);
        $joined = implode("\n", $result['errors']);
        $assert($result['ok'] === false);
        $assert(str_contains($joined, 'expected HTTP 200, got 404'));
        $assert(str_contains($joined, 'expected explicit index robots directive'));
        $assert(str_contains($joined, 'invalid JSON-LD'));
        $assert(str_contains($joined, 'missing from sitemap.xml'));
    });

    $test('SEO smoke validates staging pages, discovery files and redirects against the configured origins', function () use ($assert, $page, $discovery): void {
        $staging = 'https://staging.example.test';
        $production = 'https://example.test';
        $service = $staging . '/service';
        $article = $staging . '/article';
        $legacy = $staging . '/reference/';
        $link = '<a href="/article">Read our article</a>';
        $responses = [
            $service => ['status' => 200, 'body' => str_replace('</body>', '<main>' . $link . '</main></body>', $page($production . '/service')), 'headers' => []],
            $article => ['status' => 200, 'body' => $page($production . '/article'), 'headers' => []],
            $staging . '/sitemap.xml' => ['status' => 200, 'body' => '<urlset><url><loc>' . $production . '/service</loc></url><url><loc>' . $production . '/article</loc></url></urlset>', 'headers' => []],
            $legacy => ['status' => 301, 'body' => '', 'headers' => ['location' => $service]],
        ] + $discovery($staging, $production);
        $checker = new SeoSmokeChecker(static function (string $url) use (&$responses): array { return $responses[$url]; });
        $check = static fn(): array => $checker->check($staging, ['/service'], $production, ['/service' => '/article'], [$legacy => $service]);
        $result = $check();
        $assert($result['ok'] && $result['checked'] === 6, implode("\n", $result['errors']));

        $responses[$service]['body'] = str_replace('<main>' . $link . '</main>', '<nav>' . $link . '</nav>', $responses[$service]['body']);
        $responses[$legacy]['headers']['location'] = $staging . '/reference';
        $responses[$staging . '/robots.txt']['body'] = "Sitemap: $staging/sitemap.xml\n";
        $responses[$staging . '/llms.txt'] = [
            'status' => 200,
            'body' => '<html>Maintenance</html>',
            'headers' => ['content-type' => 'text/html'],
        ];
        $joined = implode("\n", $check()['errors']);
        $assert(str_contains($joined, 'missing a text link to /article in main HTML'));
        $assert(str_contains($joined, 'expected 301 to ' . $service));
        $assert(str_contains($joined, '/robots.txt: missing canonical Sitemap directive'));
        $assert(str_contains($joined, '/llms.txt: expected Content-Type text/plain'));
        $assert(str_contains($joined, '/llms.txt: missing Markdown link to the canonical sitemap'));
    });

    $test('Robots training opt-out leaves the search and user-request rules allowed', function () use ($assert): void {
        $default = (new RobotsGenerator())->generate('https://example.test/');
        $optOut = (new RobotsGenerator('disallow'))->generate('https://example.test/');
        $expected = $default;
        foreach (['GPTBot', 'ClaudeBot', 'Applebot-Extended'] as $agent) {
            $assert(str_contains($default, "User-agent: $agent\nAllow: /\n"));
            $expected = str_replace("User-agent: $agent\nAllow: /\n", "User-agent: $agent\nDisallow: /\n", $expected);
        }
        $assert($optOut === $expected);
        foreach (['*', 'OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot', 'ChatGPT-User', 'Claude-User', 'Google-Extended'] as $agent) {
            $assert(str_contains($optOut, "User-agent: $agent\nAllow: /\n"));
        }
        try {
            new RobotsGenerator('typo');
        } catch (\InvalidArgumentException $exception) {
            $assert(str_contains($exception->getMessage(), 'SEO_AI_TRAINING'));
            return;
        }
        $assert(false, 'Invalid policy should be reported.');
    });
}

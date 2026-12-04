<?php

namespace App\Services;

class SitemapGenerator
{
    public function generate(array $pages, string $domain, string $changefreq = 'monthly', string $priority = '0.8'): string
    {
        $domain = rtrim($domain, '/');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($pages as $page) {
            $path    = trim((string)($page['url_path'] ?? ''), '/');
            $loc     = $this->buildUrl($domain, $path);
            $lastmod = $this->lastModified($page);
            $xml .= "  <url>\n";
            $xml .= "    <loc>" . htmlspecialchars($loc, ENT_XML1) . "</loc>\n";
            if ($lastmod !== null) {
                $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
            }
            $xml .= "    <changefreq>{$changefreq}</changefreq>\n";
            $xml .= "    <priority>{$priority}</priority>\n";
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';
        return $xml;
    }

    private function lastModified(array $page): ?string
    {
        $latest = null;
        $result = null;
        foreach (['published_at', 'updated_at', 'content_updated_at', 'seo_updated_at'] as $key) {
            $value = trim((string)($page[$key] ?? ''));
            $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date === false || $date->format($format) !== $value || $date->format('Y') === '0000') {
                continue;
            }
            if ($latest === null || $date > $latest) {
                $latest = $date;
                $result = $format === 'Y-m-d' ? $value : $date->format(DATE_ATOM);
            }
        }
        return $result;
    }

    private function buildUrl(string $domain, string $path): string
    {
        if ($path === '') {
            return $domain . '/';
        }

        return $domain . '/' . ltrim($path, '/');
    }
}

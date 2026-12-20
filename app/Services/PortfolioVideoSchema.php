<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Repositories\PortfolioRepository;
use App\Services\Render\PortfolioVisual;

/** Shared metadata for the primary video in live pages and standalone exports. */
final class PortfolioVideoSchema
{
    public static function build(array $site, array $entry, string $canonical, ?string $imageUrl = null): array
    {
        $videoUrl = trim((string)($entry['video_url'] ?? ''));
        if ($videoUrl === '' || !empty($entry['is_intro_article'])) {
            return [];
        }

        // JSON-LD URLs are metadata for crawlers. The browser's visible player and
        // poster are rendered separately, using a local image only.
        $thumbnail = trim((string)$imageUrl);
        if (parse_url($thumbnail, PHP_URL_PATH) === PortfolioVisual::VIDEO_PLACEHOLDER) {
            $thumbnail = '';
        }
        if ($thumbnail === '' && preg_match('~^https://www\.youtube\.com/embed/([A-Za-z0-9_-]{11})(?:[?&]|$)~', PortfolioRepository::embedUrl($videoUrl), $match)) {
            $thumbnail = 'https://img.youtube.com/vi/' . $match[1] . '/hqdefault.jpg';
        }
        if (str_starts_with($thumbnail, '//')) {
            $thumbnail = 'https:' . $thumbnail;
        } elseif ($thumbnail !== '' && !preg_match('~^https?://~i', $thumbnail)) {
            $thumbnail = rtrim((string)($site['domain'] ?? ''), '/') . '/' . ltrim($thumbnail, '/');
        }
        if (filter_var($thumbnail, FILTER_VALIDATE_URL) === false || !preg_match('~^https?://~i', $thumbnail)) {
            Logger::warning('portfolio-video-schema', 'VideoObject omitted: no public video thumbnail is available.', [
                'portfolio_id' => $entry['id'] ?? null,
                'canonical' => $canonical,
            ]);
            return [];
        }

        $payload = [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => trim((string)($entry['title'] ?? 'Ukázka videa')),
            'description' => trim(strip_tags((string)($entry['meta_description'] ?? $entry['description'] ?? ''))),
            'url' => $canonical,
            'embedUrl' => PortfolioRepository::embedUrl($videoUrl),
            'thumbnailUrl' => $thumbnail,
        ];
        $facts = json_decode((string)($entry['primary_video_facts'] ?? ''), true);
        $verifiedUpload = is_array($facts) && ($facts['embedUrl'] ?? null) === $payload['embedUrl']
            ? trim((string)($facts['uploadDate'] ?? ''))
            : '';
        if ($verifiedUpload !== '') {
            $payload['uploadDate'] = $verifiedUpload;
        } elseif (!empty($entry['primary_video_facts'])) {
            Logger::warning('portfolio-video-schema', 'Verified facts do not match the current video.', [
                'portfolio_id' => $entry['id'] ?? null,
            ]);
        } elseif (!empty($entry['published_at'])) {
            // Legacy entries keep their existing metadata until provider facts have been verified.
            $payload['uploadDate'] = date(DATE_ATOM, strtotime((string)$entry['published_at']));
        }
        return $payload;
    }
}

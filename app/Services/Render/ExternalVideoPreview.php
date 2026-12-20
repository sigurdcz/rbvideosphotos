<?php

declare(strict_types=1);

namespace App\Services\Render;

/** Strip the active player from HTML before it reaches the browser's preload scanner. */
final class ExternalVideoPreview
{
    public static function replaceEmbeds(string $html): string
    {
        return preg_replace_callback(
            '~<!--.*?-->|<(?:script|style|textarea)\b[^>]*>.*?</(?:script|style|textarea)\s*>|<iframe\b((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>.*?</iframe\s*>~is',
            static function (array $match): string {
                if (!isset($match[1])) {
                    return $match[0];
                }
                preg_match_all('~(?:^|\s)([^\s=\/]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~', $match[1], $attributes, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
                $attrs = [];
                foreach ($attributes as $attribute) {
                    $attrs[strtolower($attribute[1])] ??= html_entity_decode($attribute[2] ?? $attribute[3] ?? $attribute[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                $url = trim($attrs['src'] ?? '');
                $parts = parse_url(str_starts_with($url, '//') ? 'https:' . $url : $url);
                $host = strtolower($parts['host'] ?? '');
                $path = $parts['path'] ?? '';
                $youtube = in_array($host, ['youtube.com', 'www.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true);
                if (!$youtube && $host !== 'player.vimeo.com') {
                    return $match[0];
                }
                $title = $attrs['title'] ?? 'Video';
                $poster = $attrs['data-cms-video-poster'] ?? '';
                if (!preg_match('~^/(?![/\\\\])[^\\\\]*$~D', $poster)) {
                    $poster = '/assets/video-placeholder.svg';
                }
                // Preserve the original query, including the unlisted Vimeo video's privacy hash.
                if (!preg_match($youtube ? '~^/embed/[A-Za-z0-9_-]+/?$~D' : '~^/video/[0-9]+/?$~D', $path)) {
                    return '<p role="status">Video nelze načíst. Neplatná adresa přehrávače.</p>';
                }
                $url = ($youtube ? 'https://www.youtube-nocookie.com' : 'https://player.vimeo.com') . $path;
                parse_str($parts['query'] ?? '', $query);
                if (!$youtube) {
                    $query['dnt'] = '1';
                }
                $url .= $query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
                // A provider-derived poster is tied to this iframe, including when
                // a portfolio contains several videos. Explicit CMS images stay in use.
                if ($poster === PortfolioVisual::VIDEO_PLACEHOLDER || str_starts_with($poster, '/media/video-thumbnails/')) {
                    $poster = ExternalVideoThumbnail::localUrl($url) ?: PortfolioVisual::VIDEO_PLACEHOLDER;
                }
                $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                return '<div class="cms-video-preview" data-cms-video="' . $escape($url) . '" data-cms-video-title="' . $escape($title) . '" data-cms-video-poster="' . $escape($poster) . '">'
                    . '<img class="cms-video-preview__poster" src="' . $escape($poster) . '" alt="" loading="lazy" decoding="async">'
                    . '<button class="cms-video-preview__play" type="button" aria-label="Přehrát video: ' . $escape($title) . '"><span aria-hidden="true">&#9654;</span> Přehrát video</button>'
                    . '<noscript><p class="cms-video-preview__note">Pro načtení videa po souhlasu je nutný JavaScript.</p></noscript></div>';
            },
            $html
        ) ?? throw new \RuntimeException('Nepodařilo se bezpečně připravit náhledy externích videí.');
    }
}

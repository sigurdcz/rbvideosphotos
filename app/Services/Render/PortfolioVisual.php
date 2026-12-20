<?php

declare(strict_types=1);

namespace App\Services\Render;

/** Covers come from this work only. The film graphic is a UI cue, never a video still for search. */
final class PortfolioVisual
{
    public const VIDEO_PLACEHOLDER = '/assets/video-placeholder.svg';

    /** @return array{thumb:string,listingThumb:string,poster:string,hero:string,fullHero:string,hasHero:bool} */
    public static function forEntry(array $entry, ?array $firstPhoto): array
    {
        $thumbnail = ArticleVisual::media($entry, 'thumbnail');
        $hero = ArticleVisual::media($entry, 'hero');
        $isFilm = empty($entry['is_intro_article']) && !empty($entry['video_url']);
        $providerPoster = $isFilm ? ExternalVideoThumbnail::localUrl((string)$entry['video_url']) : '';
        $graphic = $isFilm ? ($providerPoster ?: self::VIDEO_PLACEHOLDER) : '';

        $thumb = ArticleVisual::url($thumbnail);
        $cover = ArticleVisual::url($firstPhoto);
        $tileCover = MediaUrlResolver::publicMediaUrl((string)($firstPhoto['medium_path'] ?? $firstPhoto['thumb_path'] ?? $firstPhoto['storage_path'] ?? ''));
        $fullCover = self::originalUrl($firstPhoto);
        $heroImage = ArticleVisual::url($hero);
        $preview = ArticleVisual::previewUrl($hero);

        return [
            'thumb' => $thumb ?: ($tileCover ?: ($heroImage ?: $graphic)),
            'listingThumb' => $thumb ?: ($fullCover ?: ($heroImage ?: $graphic)),
            'poster' => $preview ?: (ArticleVisual::previewUrl($thumbnail) ?: (ArticleVisual::previewUrl($firstPhoto) ?: $graphic)),
            'hero' => $heroImage ?: ($cover ?: ($isFilm ? $thumb : '')),
            'fullHero' => self::originalUrl($hero) ?: ($fullCover ?: self::originalUrl($thumbnail)),
            'hasHero' => $preview !== '',
        ];
    }

    private static function originalUrl(?array $media): string
    {
        return MediaUrlResolver::publicMediaUrl((string)($media['storage_path'] ?? $media['medium_path'] ?? $media['thumb_path'] ?? ''));
    }
}

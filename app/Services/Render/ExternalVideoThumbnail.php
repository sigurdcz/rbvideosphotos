<?php

declare(strict_types=1);

namespace App\Services\Render;

use RuntimeException;

/**
 * Stores provider thumbnails locally. Public page rendering uses localUrl() only;
 * the separate synchronization command is the only caller that contacts providers.
 */
final class ExternalVideoThumbnail
{
    private const DIRECTORY = 'video-thumbnails';
    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    private const MAX_JSON_BYTES = 128 * 1024;

    /**
     * Recognize only the official video domains and known URL forms. Aliases for the
     * same video share a cache file. A Vimeo unlisted hash stays out of the filename.
     *
     * @return array{provider:string,id:string,hash:string,path:string}|null
     */
    public static function describe(string $videoUrl): ?array
    {
        $parts = parse_url(trim($videoUrl));
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $id = '';
        $hash = '';
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            $provider = 'youtube';
            if ($path === '/watch') {
                $id = is_string($query['v'] ?? null) ? $query['v'] : '';
            } elseif (preg_match('~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})/?$~D', $path, $match)) {
                $id = $match[1];
            }
        } elseif (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $provider = 'youtube';
            if (preg_match('~^/([A-Za-z0-9_-]{11})/?$~D', $path, $match)) {
                $id = $match[1];
            }
        } elseif (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)) {
            $provider = 'vimeo';
            if (preg_match('~^/(?:video/)?([1-9][0-9]{0,19})(?:/([A-Za-z0-9_-]{1,64}))?/?$~D', $path, $match)) {
                $id = $match[1];
                $hash = $match[2] ?? '';
                if (isset($query['h'])) {
                    if (!is_string($query['h']) || !preg_match('~^[A-Za-z0-9_-]{1,64}$~D', $query['h'])
                        || ($hash !== '' && $hash !== $query['h'])) {
                        return null;
                    }
                    $hash = $query['h'];
                }
            }
        } else {
            return null;
        }

        $idPattern = $provider === 'youtube' ? '~^[A-Za-z0-9_-]{11}$~D' : '~^[1-9][0-9]{0,19}$~D';
        if (!preg_match($idPattern, $id)) {
            return null;
        }

        $hashSuffix = $hash !== '' ? '-' . substr(hash('sha256', $hash), 0, 24) : '';
        return [
            'provider' => $provider,
            'id' => $id,
            'hash' => $hash,
            'path' => self::DIRECTORY . '/' . $provider . '-' . $id . $hashSuffix . '.jpg',
        ];
    }

    public static function relativePath(string $videoUrl): string
    {
        return self::describe($videoUrl)['path'] ?? '';
    }

    /** Resolve an existing, valid local thumbnail without making a network request. */
    public static function localUrl(string $videoUrl, ?string $mediaRoot = null): string
    {
        $relative = self::relativePath($videoUrl);
        if ($relative === '') {
            return '';
        }
        // Release thumbnails ship with Git. Explicit roots keep CLI cache reads
        // and writes confined to the media directory supplied by the caller.
        $bundled = $mediaRoot === null && self::bundledFile($relative) !== '';
        return $bundled || self::validImageFile($mediaRoot ?? self::defaultMediaRoot(), $relative) !== ''
            ? '/media/' . $relative
            : '';
    }

    /** Select only the release JPEGs corresponding to public video thumbnail URLs. */
    public static function bundledFile(string $relative): string
    {
        if (!preg_match('~^video-thumbnails/(?:youtube-[A-Za-z0-9_-]{11}|vimeo-[1-9][0-9]{0,19}(?:-[a-f0-9]{24})?)\.jpg$~D', $relative)) {
            return '';
        }
        return self::validImageFile(dirname(__DIR__, 3) . '/public/assets', $relative);
    }

    private static function validImageFile(string $base, string $relative): string
    {
        $root = realpath($base);
        if ($root === false) {
            return '';
        }
        $candidate = $root . DIRECTORY_SEPARATOR . $relative;
        $file = realpath($candidate);
        if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)
            || !is_file($file) || is_link($candidate)) {
            return '';
        }
        $size = @getimagesize($file);
        return $size !== false && $size[2] === IMAGETYPE_JPEG && $size[0] >= 240 && $size[1] >= 135
            ? $file
            : '';
    }

    /**
     * Fetch an actual still from the provider. The caller supplies the HTTPS
     * transport: callable(string, int): array{status:int,body:string}.
     */
    public static function cache(string $videoUrl, callable $fetcher, ?string $mediaRoot = null, bool $refresh = false): string
    {
        $video = self::describe($videoUrl);
        if ($video === null) {
            throw new RuntimeException('Nepodporovaná adresa externího videa.');
        }
        $mediaRoot ??= self::defaultMediaRoot();
        $existing = self::localUrl($videoUrl, $mediaRoot);
        if (!$refresh && $existing !== '') {
            return $existing;
        }
        if (!function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Pro uložení náhledu chybí PHP GD.');
        }

        $body = $video['provider'] === 'youtube'
            ? self::youtubeImage($video['id'], $fetcher)
            : self::vimeoImage($video, $fetcher);
        $image = self::decodeImage($body);
        if (!is_dir($mediaRoot) && !mkdir($mediaRoot, 0775, true) && !is_dir($mediaRoot)) {
            throw new RuntimeException('Nelze vytvořit kořenový adresář pro média.');
        }
        $root = realpath($mediaRoot);
        if ($root === false) {
            throw new RuntimeException('Kořenový adresář médií je nedostupný.');
        }
        $directory = $root . DIRECTORY_SEPARATOR . self::DIRECTORY;
        if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0775) && !is_dir($directory))
            || realpath($directory) !== $directory) {
            throw new RuntimeException('Adresář náhledů není bezpečný nebo jej nelze vytvořit.');
        }

        $file = $root . DIRECTORY_SEPARATOR . $video['path'];
        $temp = tempnam($directory, 'preview-');
        if ($temp === false || realpath(dirname($temp)) !== $directory) {
            throw new RuntimeException('Nelze vytvořit dočasný náhled videa.');
        }
        try {
            if (!imagejpeg($image, $temp, 86) || filesize($temp) === 0) {
                throw new RuntimeException('Nelze uložit dekódovaný náhled jako JPEG.');
            }
            if (is_link($file) || !chmod($temp, 0644) || !rename($temp, $file)) {
                throw new RuntimeException('Nelze dokončit uložení náhledu.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }

        $public = self::localUrl($videoUrl, $mediaRoot);
        if ($public === '') {
            throw new RuntimeException('Uložený náhled se nepodařilo ověřit.');
        }
        return $public;
    }

    private static function defaultMediaRoot(): string
    {
        return dirname(__DIR__, 3) . '/storage/media';
    }

    private static function youtubeImage(string $id, callable $fetch): string
    {
        $base = 'https://i.ytimg.com/vi/' . $id . '/';
        $response = $fetch($base . 'maxresdefault.jpg', self::MAX_IMAGE_BYTES);
        if ($response['status'] === 200) {
            $info = self::imageInfo($response['body']);
            if ($info !== null && $info[0] >= 640 && $info[1] >= 360) {
                return $response['body'];
            }
            // YouTube sometimes serves a 120x90 placeholder for an unavailable
            // max-resolution still. Ask for the documented HQ variant and validate it.
        } elseif (!in_array($response['status'], [404, 410], true)) {
            throw new RuntimeException('YouTube odmítl stažení náhledu (HTTP ' . $response['status'] . ').');
        }
        $response = $fetch($base . 'hqdefault.jpg', self::MAX_IMAGE_BYTES);
        if ($response['status'] !== 200) {
            throw new RuntimeException('YouTube nemá dostupný náhled (HTTP ' . $response['status'] . ').');
        }
        return $response['body'];
    }

    /** @param array{provider:string,id:string,hash:string,path:string} $video */
    private static function vimeoImage(array $video, callable $fetch): string
    {
        $watch = 'https://vimeo.com/' . $video['id']
            . ($video['hash'] !== '' ? '/' . $video['hash'] : '');
        $response = $fetch('https://vimeo.com/api/oembed.json?' . http_build_query([
            'url' => $watch,
            'width' => 1280,
        ], '', '&', PHP_QUERY_RFC3986), self::MAX_JSON_BYTES);
        if ($response['status'] !== 200) {
            throw new RuntimeException('Vimeo neposkytl metadata náhledu (HTTP ' . $response['status'] . ').');
        }
        $data = json_decode($response['body'], true);
        $thumbnailUrl = is_array($data) && is_string($data['thumbnail_url'] ?? null) ? $data['thumbnail_url'] : '';
        if (!self::isVimeoThumbnailUrl($thumbnailUrl)) {
            throw new RuntimeException('Vimeo neposkytl bezpečnou adresu náhledu z vlastní CDN.');
        }
        $response = $fetch($thumbnailUrl, self::MAX_IMAGE_BYTES);
        if ($response['status'] !== 200) {
            throw new RuntimeException('Vimeo nemá dostupný náhled (HTTP ' . $response['status'] . ').');
        }
        return $response['body'];
    }

    private static function isVimeoThumbnailUrl(string $url): bool
    {
        $parts = parse_url($url);
        return $parts !== false && ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), ['i.vimeocdn.com', 'secure-a.vimeocdn.com'], true)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port'])
            && str_starts_with($parts['path'] ?? '', '/video/');
    }

    private static function imageInfo(string $body): ?array
    {
        if ($body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
            return null;
        }
        $size = @getimagesizefromstring($body);
        if ($size === false || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $size[0] > 4096 || $size[1] > 4096 || $size[0] * $size[1] > 10000000) {
            return null;
        }
        return $size;
    }

    private static function decodeImage(string $body): \GdImage
    {
        $size = self::imageInfo($body);
        if ($size === null || $size[0] < 240 || $size[1] < 135) {
            throw new RuntimeException('Poskytovatel neposkytl použitelný snímek videa.');
        }
        $image = @imagecreatefromstring($body);
        if ($image === false) {
            throw new RuntimeException('Stažený snímek je poškozený.');
        }
        if (max($size[0], $size[1]) > 1280) {
            $factor = 1280 / max($size[0], $size[1]);
            $scaled = imagescale($image, (int)round($size[0] * $factor), (int)round($size[1] * $factor), IMG_BICUBIC);
            if ($scaled === false) {
                throw new RuntimeException('Nepodařilo se upravit velikost náhledu.');
            }
            $image = $scaled;
        }
        return $image;
    }
}

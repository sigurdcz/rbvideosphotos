<?php

declare(strict_types=1);

use App\Services\Render\ExternalVideoThumbnail;
use App\Services\Render\ExternalVideoPreview;

function register_external_video_thumbnail_tests(callable $test, callable $assert): void
{
    $test('external video aliases resolve to one local thumbnail path', static function () use ($assert): void {
        $urls = [
            'https://youtu.be/AbCdEf_1234?t=10',
            'https://www.youtube.com/watch?v=AbCdEf_1234',
            'https://www.youtube-nocookie.com/embed/AbCdEf_1234?rel=0',
        ];
        foreach ($urls as $url) {
            $assert(ExternalVideoThumbnail::relativePath($url) === 'video-thumbnails/youtube-AbCdEf_1234.jpg');
        }
        $a = ExternalVideoThumbnail::relativePath('https://vimeo.com/123456/secretABC');
        $b = ExternalVideoThumbnail::relativePath('https://player.vimeo.com/video/123456?h=secretABC&dnt=1');
        $assert($a === $b && str_starts_with($a, 'video-thumbnails/vimeo-123456-') && !str_contains($a, 'secretABC'));
        foreach ([
            'https://example.test/AbCdEf_1234',
            'https://www.youtube.com.example.test/embed/AbCdEf_1234',
            'https://www.youtube.com:8080/embed/AbCdEf_1234',
            'https://example.test@www.youtube.com/embed/AbCdEf_1234',
            'https://player.vimeo.com/video/123456?h[]=secretABC',
        ] as $invalid) {
            $assert(ExternalVideoThumbnail::relativePath($invalid) === '');
        }
    });

    $test('release thumbnails use tracked JPEGs and remain specific to each video', static function () use ($assert): void {
        $youtube = 'https://youtu.be/L-zaa5hj-aU';
        $vimeo = 'https://player.vimeo.com/video/1237043595';
        $youtubePoster = '/media/video-thumbnails/youtube-L-zaa5hj-aU.jpg';
        $vimeoPoster = '/media/video-thumbnails/vimeo-1237043595.jpg';
        $assert(ExternalVideoThumbnail::localUrl($youtube) === $youtubePoster);
        $assert(ExternalVideoThumbnail::localUrl($vimeo) === $vimeoPoster);
        $assert(ExternalVideoThumbnail::bundledFile(ExternalVideoThumbnail::relativePath($vimeo))
            === realpath(dirname(__DIR__) . '/public/assets/video-thumbnails/vimeo-1237043595.jpg'));
        $assert(ExternalVideoThumbnail::bundledFile('video-thumbnails/../logo.jpg') === '');

        $html = ExternalVideoPreview::replaceEmbeds(
            '<iframe src="' . $vimeo . '" data-cms-video-poster="' . $youtubePoster . '"></iframe>'
            . '<iframe src="' . $vimeo . '" data-cms-video-poster="/media/editorial-cover.jpg"></iframe>'
        );
        $assert(str_contains($html, 'src="' . $vimeoPoster . '"'));
        $assert(str_contains($html, 'src="/media/editorial-cover.jpg"'));
        $assert(!str_contains($html, $youtubePoster) && !str_contains($html, '<iframe'));
    });

    $test('thumbnail import stores a real JPEG and rejects provider placeholders and foreign CDN URLs', static function () use ($assert): void {
        $root = sys_get_temp_dir() . '/cms-video-thumbnails-test-' . bin2hex(random_bytes(6));
        $jpeg = static function (int $width, int $height): string {
            $image = imagecreatetruecolor($width, $height);
            imagefill($image, 0, 0, imagecolorallocate($image, 135, 85, 55));
            ob_start();
            imagejpeg($image);
            return (string)ob_get_clean();
        };
        $youtube = 'https://www.youtube.com/embed/AbCdEf_1234';
        $vimeo = 'https://player.vimeo.com/video/12345678?h=abcXYZ';
        $requests = [];
        $fetch = static function (string $url, int $maxBytes) use ($jpeg, &$requests): array {
            $requests[] = $url;
            if (str_ends_with($url, 'maxresdefault.jpg')) {
                return ['status' => 200, 'body' => $jpeg(120, 90)];
            }
            if (str_ends_with($url, 'hqdefault.jpg')) {
                return ['status' => 200, 'body' => $jpeg(480, 360)];
            }
            if (str_starts_with($url, 'https://vimeo.com/api/oembed.json?')) {
                return ['status' => 200, 'body' => '{"thumbnail_url":"https://i.vimeocdn.com/video/sample.jpg"}'];
            }
            return ['status' => 200, 'body' => $jpeg(1600, 900)];
        };
        try {
            $assert(ExternalVideoThumbnail::localUrl($youtube, $root) === '');
            $ytPath = ExternalVideoThumbnail::cache($youtube, $fetch, $root);
            $assert($ytPath === '/media/video-thumbnails/youtube-AbCdEf_1234.jpg' && count($requests) === 2);
            $assert(ExternalVideoThumbnail::cache($youtube, $fetch, $root) === $ytPath && count($requests) === 2);
            $viPath = ExternalVideoThumbnail::cache($vimeo, $fetch, $root);
            $assert(ExternalVideoThumbnail::localUrl($vimeo, $root) === $viPath && count($requests) === 4);
            $assert(str_contains($requests[2], '12345678%2FabcXYZ'));
            $image = getimagesize($root . '/' . ExternalVideoThumbnail::relativePath($vimeo));
            $assert($image[0] === 1280 && $image[1] === 720 && $image[2] === IMAGETYPE_JPEG);
            $blocked = false;
            try {
                ExternalVideoThumbnail::cache($vimeo, static fn() => [
                    'status' => 200,
                    'body' => '{"thumbnail_url":"https://i.vimeocdn.com.example.test/video/sample.jpg"}',
                ], $root, true);
            } catch (RuntimeException) {
                $blocked = true;
            }
            $assert($blocked && ExternalVideoThumbnail::localUrl($vimeo, $root) === $viPath);
        } finally {
            foreach ([$youtube, $vimeo] as $url) {
                $file = $root . '/' . ExternalVideoThumbnail::relativePath($url);
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($root . '/video-thumbnails')) {
                rmdir($root . '/video-thumbnails');
            }
            if (is_dir($root)) {
                rmdir($root);
            }
        }
    });
}

<?php

declare(strict_types=1);

use App\Services\Render\ExternalVideoThumbnail;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Collect the inert video URLs in the public sitemap and pages. This command
 * deliberately runs outside visitor requests and stores images under /media.
 *
 * curl uses the operating system's trust store on Windows and the runner's
 * CA bundle on Linux. No redirects, cookies or visitor headers are sent.
 *
 * @return array{status:int,body:string}
 */
function fetchThumbnailSource(string $url, int $maxBytes): array
{
    $target = tempnam(sys_get_temp_dir(), 'cms-video-');
    if ($target === false) {
        throw new RuntimeException('Cannot create a temporary download.');
    }

    try {
        $command = [
            PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl',
            '--silent', '--show-error', '--proto', '=https',
            '--connect-timeout', '10', '--max-time', '25',
            '--max-filesize', (string)$maxBytes,
            '--user-agent', 'CMS-Video-Thumbnail-Sync/1.0',
            '--output', $target, '--write-out', '%{http_code}', $url,
        ];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start the HTTPS download.');
        }
        fclose($pipes[0]);
        $status = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        // Error text can contain an unlisted Vimeo video's URL. Report the exit code only.
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $body = file_get_contents($target);
        if ($exit !== 0 || !preg_match('~^[1-5][0-9]{2}$~D', $status) || $body === false || strlen($body) > $maxBytes) {
            throw new RuntimeException('HTTPS download failed (curl exit ' . $exit . ').');
        }
        return ['status' => (int)$status, 'body' => $body];
    } finally {
        unlink($target);
    }
}

/** @return list<string> */
function discoverPublicPages(string $origin): array
{
    $response = fetchThumbnailSource($origin . '/sitemap.xml', 4 * 1024 * 1024);
    if ($response['status'] !== 200) {
        throw new RuntimeException('Sitemap returned HTTP ' . $response['status'] . '.');
    }
    $xml = new DOMDocument();
    if (!$xml->loadXML($response['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        throw new RuntimeException('The sitemap is not valid XML.');
    }
    $xpath = new DOMXPath($xml);
    $paths = ['/' => true, '/nase-prace' => true];
    foreach ($xpath->query('//*[local-name()="url"]/*[local-name()="loc"]') as $location) {
        // Canonicals on staging point to production. Reuse only the URL path,
        // and make each request to the explicitly selected host.
        $parts = parse_url(trim($location->textContent));
        $path = $parts['path'] ?? '/';
        if (!is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || str_contains($path, '\\') || preg_match('~[\x00-\x20]~', $path)) {
            throw new RuntimeException('The sitemap contains an invalid page path.');
        }
        $paths[$path] = true;
    }
    if (count($paths) > 500) {
        throw new RuntimeException('The sitemap exceeds the thumbnail sync page limit.');
    }
    return array_keys($paths);
}

/** @return array<string,string> */
function discoverVideoUrls(string $origin, array $pages): array
{
    $videos = [];
    $attributes = ['data-cms-video', 'data-video-embed', 'data-embed-url', 'data-embed-url-tablet', 'data-embed-url-mobile'];
    foreach ($pages as $path) {
        $response = fetchThumbnailSource($origin . $path, 8 * 1024 * 1024);
        if ($response['status'] !== 200) {
            throw new RuntimeException('A public page returned HTTP ' . $response['status'] . ' (' . $path . ').');
        }
        $document = new DOMDocument();
        if (!$document->loadHTML('<?xml encoding="UTF-8">' . $response['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('A public page could not be parsed (' . $path . ').');
        }
        $xpath = new DOMXPath($document);
        $query = '//*[' . implode(' or ', array_map(static fn(string $attribute): string => '@' . $attribute, $attributes)) . '] | //iframe[@src]';
        foreach ($xpath->query($query) as $element) {
            foreach ($attributes as $attribute) {
                if ($element->hasAttribute($attribute)) {
                    $url = $element->getAttribute($attribute);
                    $key = ExternalVideoThumbnail::relativePath($url);
                    if ($key !== '') {
                        $videos[$key] = $url;
                    }
                }
            }
            if ($element->tagName === 'iframe') {
                $url = $element->getAttribute('src');
                $key = ExternalVideoThumbnail::relativePath($url);
                if ($key !== '') {
                    $videos[$key] = $url;
                }
            }
        }
    }
    ksort($videos);
    return $videos;
}

function remoteThumbnailExists(string $origin, string $relative): bool
{
    $response = fetchThumbnailSource($origin . '/media/' . $relative, 5 * 1024 * 1024);
    if (in_array($response['status'], [404, 410], true)) {
        return false;
    }
    if ($response['status'] !== 200) {
        throw new RuntimeException('The published thumbnail returned HTTP ' . $response['status'] . '.');
    }
    $size = @getimagesizefromstring($response['body']);
    if ($size === false || $size[2] !== IMAGETYPE_JPEG || $size[0] < 240 || $size[1] < 135) {
        throw new RuntimeException('The published thumbnail is not a valid JPEG image.');
    }
    return true;
}

$options = getopt('', ['origin:', 'media-root:', 'skip-existing', 'refresh']);
$origin = rtrim((string)($options['origin'] ?? ''), '/');
$originParts = parse_url($origin);
if ($originParts === false || ($originParts['scheme'] ?? '') !== 'https'
    || !isset($originParts['host']) || isset($originParts['user']) || isset($originParts['pass'])
    || isset($originParts['query']) || isset($originParts['fragment']) || isset($originParts['path'])) {
    fwrite(STDERR, "Usage: php bin/sync-external-video-thumbnails.php --origin=https://example.cz [--media-root=/path/to/storage/media] [--skip-existing|--refresh]\n");
    exit(2);
}

$mediaRoot = (string)($options['media-root'] ?? dirname(__DIR__) . '/storage/media');
$refresh = isset($options['refresh']);
$skipExisting = isset($options['skip-existing']) && !$refresh;
try {
    $pages = discoverPublicPages($origin);
    $videos = discoverVideoUrls($origin, $pages);
    echo 'Discovered ' . count($videos) . ' unique external videos in ' . count($pages) . " public pages.\n";
    if ($videos === []) {
        throw new RuntimeException('No external videos were discovered; verify that the expected website is reachable.');
    }
    $failures = 0;
    $downloaded = 0;
    $skipped = 0;
    foreach ($videos as $relative => $url) {
        try {
            if ($skipExisting && remoteThumbnailExists($origin, $relative)) {
                echo "EXISTS {$relative}\n";
                $skipped++;
                continue;
            }
            ExternalVideoThumbnail::cache($url, 'fetchThumbnailSource', $mediaRoot, $refresh);
            echo "READY {$relative}\n";
            $downloaded++;
        } catch (Throwable $error) {
            echo "FAIL {$relative}: {$error->getMessage()}\n";
            $failures++;
        }
    }
    echo "Thumbnail synchronization: {$downloaded} ready, {$skipped} already on site, {$failures} failed.\n";
    exit($failures === 0 ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, "Thumbnail synchronization failed: {$error->getMessage()}\n");
    exit(1);
}

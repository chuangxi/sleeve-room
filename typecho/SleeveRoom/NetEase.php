<?php
namespace TypechoPlugin\SleeveRoom;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }

class NetEase
{
    public static function artistId($value): string
    {
        if (!is_string($value)) { throw new ShelfError('Enter a NetEase artist link or ID.', 422); }
        $value = trim($value);
        if (preg_match('/^\d{1,20}$/D', $value)) { return $value; }
        if (preg_match('~^https://music\.163\.com/(?:\#/)?artist\?id=(\d{1,20})(?:&[^\s]*)?$~D', $value, $match)) { return $match[1]; }
        throw new ShelfError('Enter a valid NetEase artist link or ID.', 422);
    }

    public static function isImageUrl(string $url): bool
    {
        $parts = parse_url($url);
        return $parts && ($parts['scheme'] ?? '') === 'https'
            && preg_match('/^p[1-9]\.music\.126\.net$/D', $parts['host'] ?? '')
            && !isset($parts['port']) && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['fragment']) && !preg_match('/[\x00-\x20\x7f\\\\]/', $url);
    }

    public static function sizedImageUrl(string $url): string
    {
        if (!self::isImageUrl($url)) { throw new ShelfError('Invalid NetEase image URL.', 422); }
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $query['param'] = '600y600';
        return 'https://' . $parts['host'] . ($parts['path'] ?? '/') . '?' . http_build_query($query);
    }

    public static function ensurePortraitSize(string $file)
    {
        $info = Store::imageInfo($file);
        if ($info['width'] === 600 && $info['height'] === 600) { return; }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecopyresampled')) {
            throw new ShelfError('The original portrait is smaller than 600 pixels. Enable PHP GD to normalize it, or upload a 600 × 600 portrait.', 503);
        }
        $source = @imagecreatefromstring(file_get_contents($file));
        $target = imagecreatetruecolor(600, 600);
        if (!$source || !$target) { throw new ShelfError('The portrait could not be resized.', 422); }
        try {
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
            $side = min($info['width'], $info['height']);
            imagecopyresampled($target, $source, 0, 0, (int) (($info['width'] - $side) / 2), (int) (($info['height'] - $side) / 2), 600, 600, $side, $side);
            $saved = $info['extension'] === 'jpg' ? imagejpeg($target, $file, 90) : imagepng($target, $file, 6);
            if (!$saved) { throw new ShelfError('The resized portrait could not be saved.', 500); }
        } finally { imagedestroy($source); imagedestroy($target); }
        clearstatcache(true, $file);
    }

    public static function preparePortrait(string $file)
    {
        self::ensurePortraitSize($file);
        if (Store::imageInfo($file)['extension'] === 'webp' || !function_exists('imagewebp') || !function_exists('imagecreatefromstring')) { return; }
        $image = @imagecreatefromstring(file_get_contents($file));
        if (!$image) { throw new ShelfError('The portrait could not be decoded.', 422); }
        try {
            if (!imagewebp($image, $file, 85)) { throw new ShelfError('The portrait could not be saved.', 500); }
        } finally { imagedestroy($image); }
        clearstatcache(true, $file);
    }

    private static function download(string $url, string $file, int $limit)
    {
        if (!function_exists('curl_init')) { throw new ShelfError('Enable the PHP cURL extension to fetch portraits, or use Upload portrait.', 503); }
        $output = @fopen($file, 'wb');
        if (!$output) { throw new ShelfError('The server cannot create a temporary image file.', 500); }
        $received = 0;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'Mozilla/5.0 SleeveRoom/1.0',
            CURLOPT_HTTPHEADER => ['Referer: https://music.163.com/'],
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use ($output, $limit, &$received) {
                $received += strlen($chunk);
                if ($received > $limit) { return 0; }
                return fwrite($output, $chunk);
            }
        ]);
        try {
            $success = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($curl); fclose($output);
        }
        if (!$success || $status !== 200 || $received < 1) {
            throw new ShelfError('NetEase could not be reached or returned an invalid image. Try again, or use Upload portrait.', 502);
        }
    }

    public static function artistMetadata(array $artist, string $id): array
    {
        $name = $artist['name'] ?? null;
        if ((string) ($artist['id'] ?? '') !== $id || !is_string($name) || trim($name) === ''
            || strlen($name) > 1200 || preg_match_all('/./us', $name) > 300
            || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new ShelfError('No valid artist details were found on NetEase.', 502);
        }
        return ['artist' => trim($name), 'artistId' => $id, 'artistUrl' => 'https://music.163.com/#/artist?id=' . $id];
    }

    public static function portrait($artistUrl, $name): array
    {
        $id = self::artistId($artistUrl);
        if (!is_string($name) || strlen($name) > 1200) { throw new ShelfError('Enter a valid artist name.', 422); }
        $file = tempnam(sys_get_temp_dir(), 'sleeve-room-');
        if ($file === false) { throw new ShelfError('The server cannot create a temporary file.', 500); }
        try {
            // The API host is fixed. Returned image URLs must match NetEase's image CDN exactly.
            // Redirects are disabled for both requests, so arbitrary URLs cannot be fetched.
            self::download('https://music.163.com/api/artist/' . $id, $file, 1048576);
            $payload = json_decode(file_get_contents($file), true);
            $artist = $payload['artist'] ?? [];
            if (!is_array($artist)) { throw new ShelfError('No valid artist details were found on NetEase.', 502); }
            $metadata = self::artistMetadata($artist, $id);
            $image = $artist['img1v1Url'] ?? $artist['picUrl'] ?? '';
            if (!is_string($image)) { $image = ''; }
            $image = preg_replace('~^http://~', 'https://', $image);
            if ((string) ($artist['id'] ?? '') !== $id || !self::isImageUrl($image)) {
                throw new ShelfError('No valid NetEase portrait was found for this artist.', 502);
            }
            self::download(self::sizedImageUrl($image), $file, Store::MAX_IMAGE_BYTES);
            self::preparePortrait($file);
            $metadata['url'] = Store::storeArtistPortrait($file, $id);
            return $metadata;
        } finally { @unlink($file); }
    }
}

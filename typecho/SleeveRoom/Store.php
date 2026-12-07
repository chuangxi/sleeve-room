<?php
namespace TypechoPlugin\SleeveRoom;

use Typecho\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }

class ShelfError extends \RuntimeException {}

class Store
{
    const MAX_ALBUMS = 500;
    const MAX_IMAGE_BYTES = 12582912;
    const MAX_JSON_BYTES = 524288;

    private static function table(): string
    {
        $prefix = Db::get()->getPrefix();
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $prefix)) {
            throw new ShelfError('Unsupported database table prefix.', 500);
        }
        return $prefix . 'music_shelf';
    }

    public static function encode($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function install()
    {
        $db = Db::get();
        $adapter = strtolower($db->getAdapterName());
        $type = strpos($adapter, 'mysql') !== false ? 'LONGTEXT' : 'TEXT';
        if (strpos($adapter, 'mysql') === false && strpos($adapter, 'sqlite') === false) {
            throw new ShelfError('Sleeve Room requires MySQL or SQLite.', 500);
        }
        $suffix = $type === 'LONGTEXT' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
        $db->query('CREATE TABLE IF NOT EXISTS ' . self::table()
            . ' (id INTEGER PRIMARY KEY, payload ' . $type . ' NOT NULL, revision VARCHAR(64) NOT NULL)' . $suffix, Db::WRITE);
        if (!$db->fetchRow($db->select()->from(self::table())->where('id = ?', 1))) {
            $db->query($db->insert(self::table())->rows([
                'id' => 1,
                'payload' => self::encode(['albums' => [], 'backups' => [], 'initialized' => false]),
                'revision' => bin2hex(random_bytes(16))
            ]));
        }
    }

    public static function read(): array
    {
        $db = Db::get();
        $row = $db->fetchRow($db->select()->from(self::table())->where('id = ?', 1));
        if (!$row) { throw new ShelfError('Enable Sleeve Room in Typecho first.', 503); }
        $state = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        $state['revision'] = $row['revision'];
        return $state;
    }

    public static function snapshot(array $state, bool $private = false): array
    {
        $result = [
            'albums' => $state['albums'], 'revision' => $state['revision'],
            'initialized' => $state['initialized']
        ];
        if ($private) {
            $result['backups'] = array_map(function ($backup) {
                return ['id' => $backup['id'], 'time' => $backup['time'], 'count' => count($backup['albums'])];
            }, $state['backups']);
        }
        return $result;
    }

    public static function requireRevision(array $state, string $revision)
    {
        if (!hash_equals($state['revision'], $revision)) {
            throw new ShelfError('The collection changed in another window. Reload before saving again. Your draft is preserved.', 409);
        }
    }

    public static function save(array $state, array $albums): array
    {
        $albums = array_values($albums);
        foreach ($albums as $index => &$album) { $album['index'] = $index; }
        unset($album);
        $backups = $state['backups'];
        array_unshift($backups, ['id' => $state['revision'], 'time' => time(), 'albums' => $state['albums']]);
        $next = [
            'albums' => $albums, 'backups' => array_slice($backups, 0, 30),
            'initialized' => true, 'revision' => bin2hex(random_bytes(16))
        ];
        // Stay below typical MySQL packet limits even with a large collection.
        while (strlen(self::encode($next)) > 2097152 && count($next['backups']) > 1) {
            array_pop($next['backups']);
        }
        // One atomic compare-and-swap stores both the collection and its previous version.
        $db = Db::get();
        $changed = $db->query($db->update(self::table())->rows([
            'payload' => self::encode(array_diff_key($next, ['revision' => true])),
            'revision' => $next['revision']
        ])->where('id = ?', 1)->where('revision = ?', $state['revision']));
        if ($changed !== 1) { throw new ShelfError('The collection changed in another window. Reload before saving again.', 409); }
        return self::snapshot($next, true);
    }

    private static function text($value, string $label): string
    {
        if (!is_string($value)) { throw new ShelfError('Enter a valid ' . $label . '.', 422); }
        $value = trim($value);
        if ($value === '' || preg_match_all('/./us', $value) > 300 || strlen($value) > 1200
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new ShelfError('Enter a ' . $label . ' with 1–300 characters.', 422);
        }
        return $value;
    }

    private static function netease($value, string $kind): ?string
    {
        if ($value === null || $value === '') { return null; }
        if (!is_string($value)) { throw new ShelfError('Enter a valid NetEase ' . $kind . ' link.', 422); }
        $value = trim($value);
        if (preg_match('/^\d{1,20}$/D', $value)) { $id = $value; }
        elseif (preg_match('~^https://music\.163\.com/(?:\#/)?' . $kind . '\?id=(\d{1,20})(?:&[^\s]*)?$~D', $value, $match)) { $id = $match[1]; }
        else { throw new ShelfError('Enter a valid NetEase ' . $kind . ' link or ID.', 422); }
        return 'https://music.163.com/#/' . $kind . '?id=' . $id;
    }

    public static function imageUrl($value, bool $optional = false): ?string
    {
        if (($value === null || $value === '') && $optional) { return null; }
        if (!is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            throw new ShelfError('Upload an image or enter a valid HTTPS image URL.', 422);
        }
        $parts = parse_url($value);
        $site = parse_url(Options::alloc()->siteUrl);
        if ($parts && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment'])
            && !empty($parts['host']) && (isset($parts['scheme']) && $parts['scheme'] === 'https'
                || (isset($parts['scheme']) && $parts['scheme'] === 'http' && ($site['scheme'] ?? '') === 'http'
                    && $parts['host'] === ($site['host'] ?? '') && ($parts['port'] ?? 80) === ($site['port'] ?? 80)))) {
            return $value;
        }
        // Existing static-deployment covers are also accepted, but cannot escape their directory.
        $relative = ltrim($value, '/');
        if (strpos($relative, 'music-assets/covers/') === 0) {
            $decoded = rawurldecode($relative);
            if (!preg_match('~(?:^|/)\.\.?(/|$)|[\\\\\x00-\x1f?#]~', $decoded)) {
                $file = realpath(__TYPECHO_ROOT_DIR__ . '/' . $decoded);
                $base = realpath(__TYPECHO_ROOT_DIR__ . '/music-assets/covers');
                if ($file && $base && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
                    return rtrim(Options::alloc()->siteUrl, '/') . '/' . $relative;
                }
            }
        }
        throw new ShelfError('Upload an image or enter a valid HTTPS image URL.', 422);
    }

    public static function album(array $data, ?string $id = null): array
    {
        return [
            'id' => $id ?: bin2hex(random_bytes(16)),
            'album' => self::text($data['album'] ?? null, 'album title'),
            'artist' => self::text($data['artist'] ?? null, 'artist name'),
            'url' => self::netease($data['url'] ?? null, 'album'),
            'artistUrl' => self::netease($data['artistUrl'] ?? null, 'artist'),
            'coverArt' => self::imageUrl($data['coverArt'] ?? null),
            'artistImage' => self::imageUrl($data['artistImage'] ?? null, true)
        ];
    }

    public static function albums($data): array
    {
        if (!is_array($data) || array_values($data) !== $data || count($data) > self::MAX_ALBUMS) {
            throw new ShelfError('Import a JSON album list with up to 500 albums.', 422);
        }
        $albums = []; $seen = [];
        foreach ($data as $row) {
            if (!is_array($row)) { throw new ShelfError('Invalid album in import file.', 422); }
            $id = $row['id'] ?? bin2hex(random_bytes(16));
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9-]{1,64}$/D', $id) || isset($seen[$id])) {
                throw new ShelfError('Album IDs must be unique.', 422);
            }
            $seen[$id] = true;
            $albums[] = self::album($row, $id);
        }
        return $albums;
    }

    public static function imageInfo(string $source): array
    {
        $size = @filesize($source);
        if (!$size || $size > self::MAX_IMAGE_BYTES) { throw new ShelfError('Images must be smaller than 12 MB.', 413); }
        $info = @getimagesize($source);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]]) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) {
            throw new ShelfError('Choose a valid JPG, PNG, WebP or GIF image (up to 40 megapixels).', 422);
        }
        return ['extension' => $types[$info[2]], 'bytes' => $size, 'width' => $info[0], 'height' => $info[1]];
    }

    private static function storedImageUrl(string $name, ?string $hash = null): string
    {
        $url = rtrim(Options::alloc()->siteUrl, '/') . '/music-assets/covers/' . rawurlencode($name);
        return $hash === null ? $url : $url . '?v=' . substr($hash, 0, 12);
    }

    public static function storeArtistPortrait(string $source, string $id): string
    {
        if (!preg_match('/^\d{1,20}$/D', $id)) { throw new ShelfError('Invalid NetEase artist ID.', 422); }
        $info = self::imageInfo($source);
        return self::storeImage($source, 'artist-' . $id, false, 'artist-' . $id . '.' . $info['extension'], true);
    }

    public static function storeImage(string $source, string $title, bool $uploaded = true, ?string $preferredName = null, bool $replacePortrait = false): string
    {
        if ($replacePortrait && ($uploaded || !preg_match('/^artist-\d{1,20}\.(?:jpg|png|gif|webp)$/D', $preferredName ?? ''))) {
            throw new ShelfError('Invalid portrait filename.', 422);
        }
        if ($uploaded && !is_uploaded_file($source)) { throw new ShelfError('Upload was not received. Please try again.', 422); }
        $info = self::imageInfo($source);
        if ($replacePortrait && strtolower(pathinfo($preferredName, PATHINFO_EXTENSION)) !== $info['extension']) {
            throw new ShelfError('Portrait filename does not match the image format.', 422);
        }
        $directory = __TYPECHO_ROOT_DIR__ . '/music-assets/covers';
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new ShelfError('The server cannot create music-assets/covers. Check directory ownership.', 500);
        }
        // Retain readable album titles; the suffix prevents accidental overwrites.
        $title = preg_replace('~[<>:"/\\\\|?*\x00-\x1f\x7f]~u', '-', $title);
        $title = preg_replace('/\s+/u', ' ', $title);
        $title = trim($title, " .-\t\n\r\0\x0B");
        $title = preg_replace('/^(.{0,60}).*$/us', '$1', $title) ?: 'artwork';
        $suffix = $uploaded ? bin2hex(random_bytes(8)) : substr(hash_file('sha256', $source), 0, 16);
        $name = $title . '-' . $suffix . '.' . $info['extension'];
        // Initial imports retain already-deployed paths such as music-assets/covers/32.webp.
        if (!$uploaded && $preferredName !== null && basename($preferredName) === $preferredName
            && !preg_match('~[\\\\\x00-\x1f]~', $preferredName)
            && strtolower(pathinfo($preferredName, PATHINFO_EXTENSION)) === $info['extension']) {
            $existing = $directory . '/' . $preferredName;
            if (!$replacePortrait && is_file($existing)) {
                self::imageInfo($existing);
                return self::storedImageUrl($preferredName);
            }
            $name = $preferredName;
        }
        $destination = $directory . '/' . $name;
        $hash = $replacePortrait ? hash_file('sha256', $source) : null;
        if (!$uploaded && is_file($destination) && hash_file('sha256', $destination) === hash_file('sha256', $source)) {
            return self::storedImageUrl($name, $hash);
        }
        // Refresh a fixed artist filename atomically, keeping the previous image readable until ready.
        $workingFile = $replacePortrait ? $directory . '/.portrait-' . bin2hex(random_bytes(8)) . '.tmp' : $destination;
        $output = @fopen($workingFile, 'xb');
        if (!$output) { throw new ShelfError('The server cannot save the image. Check upload directory ownership.', 500); }
        $input = @fopen($source, 'rb');
        $copied = $input ? stream_copy_to_stream($input, $output) : false;
        if ($input) { fclose($input); }
        fclose($output);
        if ($copied !== $info['bytes']) {
            @unlink($workingFile);
            throw new ShelfError('The image could not be saved completely. Please try again.', 500);
        }
        @chmod($workingFile, 0644);
        if ($replacePortrait && !@rename($workingFile, $destination)) {
            @unlink($workingFile);
            throw new ShelfError('The portrait could not be updated. Check upload directory ownership.', 500);
        }
        clearstatcache(true, $destination);
        return self::storedImageUrl($name, $hash);
    }

    public static function seed(): array
    {
        $file = __DIR__ . '/seed/albums.json';
        if (!is_file($file)) { throw new ShelfError('The initial collection is not included in this plugin package.', 404); }
        $albums = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        foreach ($albums as &$album) {
            foreach (['coverArt', 'artistImage'] as $field) {
                $path = $album[$field] ?? '';
                if ($field === 'artistImage' && strpos($path, 'covers/') !== 0) { continue; }
                if (strpos($path, 'covers/') !== 0 || basename($path) !== substr($path, 7)) {
                    throw new ShelfError('Invalid initial artwork path.', 422);
                }
                $album[$field] = self::storeImage(__DIR__ . '/seed/' . $path, $field === 'coverArt' ? $album['album'] : 'artist-' . $album['artist'], false, basename($path));
            }
        }
        unset($album);
        return self::albums($albums);
    }
}

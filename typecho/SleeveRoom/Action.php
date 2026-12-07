<?php
namespace TypechoPlugin\SleeveRoom;

use Typecho\Widget;
use Widget\ActionInterface;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }
require_once __DIR__ . '/Store.php';

class Action extends Widget implements ActionInterface
{
    public static function authorize(string $op, string $method, bool $admin, string $token, string $expected)
    {
        if ($method === 'GET' && $op === 'list') { return; }
        if (!$admin) { throw new ShelfError('Sign in to Typecho as an administrator to continue.', 401); }
        if ($method === 'GET' && in_array($op, ['manage', 'export'], true)) { return; }
        if ($method !== 'POST') { throw new ShelfError('Method not allowed.', 405); }
        if ($expected === '' || !hash_equals($expected, $token)) {
            throw new ShelfError('Your security token expired. Reload the editor before continuing.', 403);
        }
    }

    private static function reply(array $data, int $status = 200)
    {
        // The release's HTTP reason-phrase table does not contain 422.
        if ($status === 422) { $status = 400; }
        // Typecho 1.3 sends its buffered status at shutdown; set it on the framework response.
        \Typecho\Response::getInstance()->setStatus($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo Store::encode($data);
    }

    private static function body(): array
    {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > Store::MAX_JSON_BYTES) { throw new ShelfError('The import file is too large (maximum 512 KB).', 413); }
        $raw = file_get_contents('php://input', false, null, 0, Store::MAX_JSON_BYTES + 1);
        if (strlen($raw) > Store::MAX_JSON_BYTES) { throw new ShelfError('The request is too large.', 413); }
        try { $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new ShelfError('Invalid JSON. Your collection has not changed.', 422); }
        if (!is_array($data)) { throw new ShelfError('Invalid request.', 422); }
        return $data;
    }

    public static function change(string $op, array $body): array
    {
        $state = Store::read();
        Store::requireRevision($state, is_string($body['revision'] ?? null) ? $body['revision'] : '');
        $albums = $state['albums'];
        if ($op === 'save') {
            $id = $body['id'] ?? null;
            $index = $id === null ? false : array_search($id, array_column($albums, 'id'), true);
            if ($id !== null && $index === false) { throw new ShelfError('This album no longer exists.', 404); }
            if ($index === false && count($albums) >= Store::MAX_ALBUMS) { throw new ShelfError('The collection can contain up to 500 albums.', 422); }
            if (!is_array($body['album'] ?? null)) { throw new ShelfError('Invalid album data.', 422); }
            $album = Store::album($body['album'], $index === false ? null : $id);
            $position = $body['position'] ?? ($index === false ? count($albums) + 1 : $index + 1);
            if (!is_int($position) || $position < 1 || $position > count($albums) + ($index === false ? 1 : 0)) {
                throw new ShelfError('Enter a valid position in the collection.', 422);
            }
            if ($index !== false) { array_splice($albums, $index, 1); }
            array_splice($albums, $position - 1, 0, [$album]);
            // An artist has one shared portrait/link across their collected albums.
            foreach ($albums as &$row) {
                if ($row['artist'] === $album['artist']) {
                    $row['artistUrl'] = $album['artistUrl'];
                    $row['artistImage'] = $album['artistImage'];
                }
            }
            unset($row);
            $result = Store::save($state, $albums);
            $result['savedId'] = $album['id'];
            return $result;
        }
        if ($op === 'reorder') {
            $ids = $body['ids'] ?? null;
            $expected = array_column($albums, 'id');
            if (!is_array($ids) || array_values($ids) !== $ids || count($ids) !== count($expected)) {
                throw new ShelfError('The order must include every album exactly once.', 422);
            }
            foreach ($ids as $id) {
                if (!is_string($id)) { throw new ShelfError('Invalid album ID in order.', 422); }
            }
            $sorted = $ids; $sortedExpected = $expected;
            sort($sorted, SORT_STRING); sort($sortedExpected, SORT_STRING);
            if ($sorted !== $sortedExpected) { throw new ShelfError('The order must include every album exactly once.', 422); }
            if ($ids === $expected) { return Store::snapshot($state, true); }
            $byId = array_column($albums, null, 'id');
            $albums = array_map(function ($id) use ($byId) { return $byId[$id]; }, $ids);
        } elseif ($op === 'delete') {
            $index = array_search($body['id'] ?? null, array_column($albums, 'id'), true);
            if ($index === false) { throw new ShelfError('This album no longer exists.', 404); }
            array_splice($albums, $index, 1);
        } elseif ($op === 'seed') {
            if ($state['initialized'] || $albums) { throw new ShelfError('The initial collection can only be imported into an empty, uninitialized library.', 409); }
            $albums = Store::seed();
        } elseif ($op === 'import') {
            $albums = Store::albums($body['albums'] ?? null);
        } elseif ($op === 'restore') {
            $index = array_search($body['backupId'] ?? null, array_column($state['backups'], 'id'), true);
            if ($index === false) { throw new ShelfError('This backup is no longer available.', 404); }
            $albums = $state['backups'][$index]['albums'];
        } else { throw new ShelfError('Unknown action.', 404); }
        return Store::save($state, $albums);
    }

    public function action()
    {
        try {
            $op = $this->request->get('op', 'list');
            if (!is_string($op)) { throw new ShelfError('Invalid action.', 422); }
            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $admin = User::alloc()->pass('administrator', true);
            self::authorize($op, $method, $admin, $_SERVER['HTTP_X_MUSIC_SHELF_TOKEN'] ?? '', Security::alloc()->getToken('SleeveRoom'));
            if ($method === 'GET') {
                if ($op === 'export') { header('Content-Disposition: attachment; filename="sleeve-room-backup.json"'); }
                self::reply(Store::snapshot(Store::read(), $op === 'manage'));
                return;
            }
            if ($op === 'upload') {
                $file = $_FILES['image'] ?? null;
                if (!$file || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
                    throw new ShelfError('Upload failed. Check the PHP upload size limit and try again.', 422);
                }
                $title = $_POST['title'] ?? 'artwork';
                if (!is_string($title) || strlen($title) > 1200) { throw new ShelfError('Invalid image title.', 422); }
                self::reply(['url' => Store::storeImage($file['tmp_name'], $title)]);
            } elseif ($op === 'fetch-portrait') {
                $body = self::body();
                self::reply(NetEase::portrait($body['artistUrl'] ?? null, $body['artist'] ?? ''));
            } else {
                self::reply(self::change($op, self::body()));
            }
        } catch (ShelfError $error) {
            self::reply(['error' => $error->getMessage()], $error->getCode() ?: 422);
        } catch (\Throwable $error) {
            error_log('SleeveRoom: ' . $error->getMessage());
            self::reply(['error' => 'The server could not complete the request. Check the PHP error log and database/upload permissions.'], 500);
        }
    }
}

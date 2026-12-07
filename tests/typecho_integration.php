<?php
// Run only against a disposable copy of official Typecho 1.3.0, never a live site.
// php tests/typecho_integration.php /tmp/sleeve-room-qa/typecho-1.3.0
$root = $argv[1] ?? '';
if (strpos(realpath($root) ?: '', '/tmp/') !== 0 && strpos(realpath($root) ?: '', '/private/tmp/') !== 0) {
    fwrite(STDERR, "Use a disposable Typecho installation under /tmp.\n"); exit(1);
}
define('__TYPECHO_ROOT_DIR__', realpath($root));
define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
define('__TYPECHO_THEME_DIR__', '/usr/themes');
define('__TYPECHO_ADMIN_DIR__', '/admin/');
define('__TYPECHO_ROOT_URL__', 'http://127.0.0.1:8781');
require_once $root . '/var/Typecho/Common.php';
\Typecho\Common::init();
set_error_handler(function ($level, $message, $file, $line) {
    if (error_reporting() & $level) { throw new \ErrorException($message, 0, $level, $file, $line); }
    return false;
});
$dbFile = $root . '/usr/sleeve-room-test.db';
if (is_file($dbFile)) { unlink($dbFile); }
$db = new \Typecho\Db('Pdo_SQLite', 'typecho_');
$db->addServer(['file' => $dbFile], \Typecho\Db::READ | \Typecho\Db::WRITE);
\Typecho\Db::set($db);
foreach (explode(';', file_get_contents($root . '/install/SQLite.sql')) as $query) {
    if (trim($query) !== '') { $db->query($query, \Typecho\Db::WRITE); }
}
// Use the release's own defaults/routers without running its interactive installer.
$installer = file_get_contents($root . '/install.php');
$start = strpos($installer, 'function install_get_lang()');
$end = strpos($installer, 'function install_get_db_type(');
eval(substr($installer, $start, $end - $start));
$_SERVER['TYPECHO_SITE_URL'] = 'http://127.0.0.1:8781/';
$options = install_get_default_options();
$options['installed'] = 1;
$options['siteUrl'] = 'http://127.0.0.1:8781/';
foreach ($options as $key => $value) {
    $db->query($db->insert('table.options')->rows(['name' => $key, 'value' => $value, 'user' => 0]));
}
// These are disposable local test accounts, never included in the deployment.
foreach (['administrator', 'subscriber'] as $index => $group) {
    $db->query($db->insert('table.users')->rows([
        'uid' => $index + 1, 'name' => $group, 'password' => \Typecho\Common::hash('qa-test-password'),
        'mail' => $group . '@example.test', 'screenName' => $group, 'group' => $group,
        'created' => time(), 'activated' => time() - 60, 'logged' => time() - 60, 'authCode' => ''
    ]));
}
$config = "<?php\ndefine('__TYPECHO_ROOT_DIR__', __DIR__);\ndefine('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');\ndefine('__TYPECHO_THEME_DIR__', '/usr/themes');\ndefine('__TYPECHO_ADMIN_DIR__', '/admin/');\nrequire_once __DIR__ . '/var/Typecho/Common.php';\n\\Typecho\\Common::init();\n\$db = new \\Typecho\\Db('Pdo_SQLite', 'typecho_');\n\$db->addServer(['file' => __DIR__ . '/usr/sleeve-room-test.db'], \\Typecho\\Db::READ | \\Typecho\\Db::WRITE);\n\\Typecho\\Db::set(\$db);\n";
file_put_contents($root . '/config.inc.php', $config);

use TypechoPlugin\SleeveRoom\Store;
use TypechoPlugin\SleeveRoom\Action;
use TypechoPlugin\SleeveRoom\Plugin;
use TypechoPlugin\SleeveRoom\ShelfError;
use TypechoPlugin\SleeveRoom\NetEase;

$passed = 0;
function check($condition, $message) {
    global $passed;
    if (!$condition) { throw new \RuntimeException($message); }
    $passed++;
}
function rejects(callable $work, int $code) {
    try { $work(); } catch (ShelfError $error) { check($error->getCode() === $code, $error->getMessage()); return; }
    throw new \RuntimeException('Expected rejection ' . $code);
}
Plugin::activate();
check(!Store::read()['initialized'], 'New collection is uninitialized');
check(\Widget\Options::alloc()->actionTable['sleeve-room'] === Action::class, 'Action is registered');
check(in_array(urlencode('SleeveRoom/panel.php'), \Widget\Options::alloc()->panelTable['file']), 'Admin panel registered');
Action::authorize('list', 'GET', false, '', ''); check(true, 'Public read allowed');
foreach (['manage', 'export', 'upload', 'save', 'delete', 'import', 'seed', 'restore', 'reorder'] as $op) {
    rejects(function () use ($op) { Action::authorize($op, $op === 'manage' || $op === 'export' ? 'GET' : 'POST', false, '', 'valid'); }, 401);
}
rejects(function () { Action::authorize('save', 'GET', true, 'valid', 'valid'); }, 405);
rejects(function () { Action::authorize('save', 'POST', true, 'invalid', 'valid'); }, 403);
Action::authorize('save', 'POST', true, 'valid', 'valid'); check(true, 'Admin token accepted');

$seed = Action::change('seed', ['revision' => Store::read()['revision']]);
$expected = json_decode(file_get_contents(__DIR__ . '/../scrobble_shelf.json'), true);
$seedCount = count($expected);
check(count($seed['albums']) === $seedCount, 'Seed imported the example collection');
check(count(array_unique(array_column($seed['albums'], 'artist'))) === count(array_unique(array_column($expected, 'artist'))), 'Example artists imported');
foreach ($seed['albums'] as $album) {
    $file = $root . rawurldecode(parse_url($album['coverArt'], PHP_URL_PATH));
    check(is_file($file) && @getimagesize($file), 'Seed image copied to server');
    $portrait = $root . rawurldecode(parse_url($album['artistImage'], PHP_URL_PATH));
    check(strpos($album['artistImage'], 'http://127.0.0.1:8781/music-assets/covers/') === 0 && is_file($portrait), 'Artist portrait hosted on own server');
    $portraitInfo = getimagesize($portrait);
    check($portraitInfo[0] === 600 && $portraitInfo[1] === 600, 'Portrait is exactly 600 × 600');
}
check(NetEase::artistId('https://music.163.com/#/artist?id=1132243') === '1132243', 'NetEase artist link parsed');
check(NetEase::artistMetadata(['id' => 1132243, 'name' => 'Men I Trust'], '1132243') === [
    'artist' => 'Men I Trust', 'artistId' => '1132243', 'artistUrl' => 'https://music.163.com/#/artist?id=1132243'
], 'Fetched portrait includes canonical artist details');
foreach ([['id' => 1132243], ['id' => 1132243, 'name' => ''], ['id' => 1, 'name' => 'Wrong artist'], ['id' => 1132243, 'name' => []]] as $badArtist) {
    rejects(function () use ($badArtist) { NetEase::artistMetadata($badArtist, '1132243'); }, 502);
}
rejects(function () { NetEase::artistId('https://evil.test/artist?id=1'); }, 422);
check(NetEase::isImageUrl('https://p2.music.126.net/path/image.jpg'), 'NetEase CDN allowed');
check(NetEase::sizedImageUrl('https://p2.music.126.net/path/image.jpg?param=100y100') === 'https://p2.music.126.net/path/image.jpg?param=600y600', 'NetEase size parameter normalized');
foreach (['http://p2.music.126.net/a.jpg', 'https://127.0.0.1/a.jpg', 'https://p2.music.126.net.evil.test/a.jpg', 'https://p2.music.126.net@127.0.0.1/a.jpg', 'https://p2.music.126.net:8443/a.jpg'] as $url) {
    check(!NetEase::isImageUrl($url), 'Untrusted remote portrait URL rejected');
}
$smallImage = $root . '/usr/small-portrait.png';
$canvas = imagecreatetruecolor(100, 100); imagepng($canvas, $smallImage); imagedestroy($canvas);
NetEase::preparePortrait($smallImage);
$normalized = Store::imageInfo($smallImage);
check($normalized['width'] === 600 && $normalized['height'] === 600 && $normalized['extension'] === 'webp', 'Small portraits are normalized and compressed to 600 × 600 WebP');
$portraitId = '12345678';
$firstPortrait = Store::storeArtistPortrait($smallImage, $portraitId);
check(parse_url($firstPortrait, PHP_URL_PATH) === '/music-assets/covers/artist-12345678.webp', 'Fetched portrait uses only the NetEase ID');
check(Store::storeArtistPortrait($smallImage, $portraitId) === $firstPortrait, 'Identical refetch reuses the same filename and URL');
$destination = $root . '/music-assets/covers/artist-12345678.webp';
$oldHash = hash_file('sha256', $destination);
$canvas = imagecreatetruecolor(600, 600); imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 80, 40)); imagewebp($canvas, $smallImage, 85); imagedestroy($canvas); clearstatcache(true, $smallImage);
$updatedPortrait = Store::storeArtistPortrait($smallImage, $portraitId);
check(parse_url($updatedPortrait, PHP_URL_PATH) === parse_url($firstPortrait, PHP_URL_PATH), 'Refresh keeps the fixed image filename');
check($updatedPortrait !== $firstPortrait && hash_file('sha256', $destination) !== $oldHash, 'Changed portrait updates file and cache version');
check(hash_file('sha256', $destination) === hash_file('sha256', $smallImage), 'Refreshed portrait was copied completely');
check(count(glob($root . '/music-assets/covers/artist-12345678.*')) === 1 && !glob($root . '/music-assets/covers/.portrait-*.tmp'), 'Refetch leaves no duplicate portrait or temporary files');
rejects(function () use ($smallImage) { Store::storeArtistPortrait($smallImage, '../bad'); }, 422);
$invalidPortrait = $root . '/usr/invalid-portrait.tmp'; file_put_contents($invalidPortrait, 'not an image');
$validHash = hash_file('sha256', $destination);
rejects(function () use ($invalidPortrait, $portraitId) { Store::storeArtistPortrait($invalidPortrait, $portraitId); }, 422);
check(hash_file('sha256', $destination) === $validHash, 'Rejected image does not damage the existing portrait');
rejects(function () use ($seed) { Action::change('seed', ['revision' => $seed['revision']]); }, 409);
$original = $seed['albums'][0];
$changed = $original; $changed['album'] = 'Test <album> & "quotes"';
$saved = Action::change('save', ['id' => $original['id'], 'album' => $changed, 'position' => 2, 'revision' => $seed['revision']]);
check($saved['albums'][1]['album'] === $changed['album'], 'Update and reorder preserved text');
rejects(function () use ($seed, $original) { Action::change('delete', ['id' => $original['id'], 'revision' => $seed['revision']]); }, 409);
$added = Action::change('save', ['album' => $changed, 'position' => 1, 'revision' => $saved['revision']]);
check(count($added['albums']) === $seedCount + 1 && $added['savedId'] !== $original['id'], 'New album gets distinct ID');
$deleted = Action::change('delete', ['id' => $added['savedId'], 'revision' => $added['revision']]);
check(count($deleted['albums']) === $seedCount, 'Delete works');
$restored = Action::change('restore', ['backupId' => $seed['revision'], 'revision' => $deleted['revision']]);
check($restored['albums'] === $seed['albums'], 'Automatic backup restores exact collection');
$order = array_reverse(array_column($restored['albums'], 'id'));
$reordered = Action::change('reorder', ['ids' => $order, 'revision' => $restored['revision']]);
check(array_column($reordered['albums'], 'id') === $order, 'Complete custom order saved');
check(array_column($reordered['albums'], 'index') === range(0, $seedCount - 1), 'Indices updated consistently');
$byId = array_column($seed['albums'], null, 'id');
foreach ($reordered['albums'] as $row) {
    $originalRow = $byId[$row['id']]; unset($row['index'], $originalRow['index']);
    check($row === $originalRow, 'Reordering preserves all album metadata');
}
rejects(function () use ($order, $restored) { Action::change('reorder', ['ids' => $order, 'revision' => $restored['revision']]); }, 409);
foreach ([array_slice($order, 1), array_merge([$order[0]], array_slice($order, 0, $seedCount - 1)), array_merge(['unknown'], array_slice($order, 1)), array_merge([123], array_slice($order, 1))] as $invalidOrder) {
    rejects(function () use ($invalidOrder, $reordered) { Action::change('reorder', ['ids' => $invalidOrder, 'revision' => $reordered['revision']]); }, 422);
}
check(Store::read()['revision'] === $reordered['revision'], 'Invalid reorders do not change collection');
$noOp = Action::change('reorder', ['ids' => $order, 'revision' => $reordered['revision']]);
check($noOp['revision'] === $reordered['revision'], 'Unchanged order avoids extra backup');
$before = Store::read();
$invalid = $original; $invalid['url'] = 'javascript:alert(1)';
rejects(function () use ($invalid, $before) { Action::change('save', ['album' => $invalid, 'revision' => $before['revision']]); }, 422);
check(Store::read()['revision'] === $before['revision'], 'Invalid input does not alter data');
rejects(function () use ($original) { Store::albums([$original, $original]); }, 422);
foreach (['javascript:alert(1)', 'data:image/svg+xml,bad', '//evil.test/image.jpg', 'https://example.test/a b.jpg', 'music-assets/covers/../../config.inc.php'] as $url) {
    rejects(function () use ($url) { Store::imageUrl($url); }, 422);
}
$bad = $root . '/usr/bad-image.tmp'; file_put_contents($bad, '<?php echo "not an image";');
rejects(function () use ($bad) { Store::storeImage($bad, '../../bad.php', false); }, 422);
$image = glob($root . '/music-assets/covers/*')[0];
rejects(function () use ($image) { Store::storeImage($image, 'test', true); }, 422);
$copy = Store::storeImage($image, '../../test.php', false);
check(strpos(parse_url($copy, PHP_URL_PATH), '..') === false, 'Filename sanitization prevents traversal');
$stale = Store::read();
Store::save($stale, []);
rejects(function () use ($stale) { Store::save($stale, $stale['albums']); }, 409);
for ($i = 0; $i < 32; $i++) { Store::save(Store::read(), $seed['albums']); }
check(count(Store::read()['backups']) === 30, 'History limited to 30 versions');
check(!isset(Store::snapshot(Store::read())['backups']), 'Public snapshot excludes history');
Plugin::deactivate();
check(count(Store::read()['albums']) === $seedCount, 'Deactivation preserves collection');
Plugin::activate();
check(count(Store::read()['albums']) === $seedCount, 'Reactivation preserves collection');
// Mark plugin active for actual HTTP dispatch in the optional browser/request harness.
$plugins = ['activated' => ['SleeveRoom' => []]];
$db->query($db->update('table.options')->rows(['value' => json_encode($plugins)])->where('name = ?', 'plugins'));
restore_error_handler();
echo 'PASS: ' . $passed . " Typecho/PHP integration assertions\n";

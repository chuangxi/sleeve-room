<?php
if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }
\Widget\User::alloc()->pass('administrator');
$options = \Widget\Options::alloc();
$assetUrl = rtrim($options->pluginUrl, '/') . '/SleeveRoom/assets/';
$config = [
    'endpoint' => \Typecho\Router::url('do', ['action' => 'sleeve-room'], \Typecho\Common::url('index.php', $options->rootUrl)),
    'token' => \Widget\Security::alloc()->getToken('SleeveRoom'),
    'loginUrl' => $options->loginUrl,
    'portraitUrl' => $assetUrl . 'artist-portraits.json',
    'publicUrl' => \Typecho\Common::url('music.html', $options->siteUrl)
];
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
echo strtr(file_get_contents(__DIR__ . '/editor.html'), [
    '{{ASSETS}}' => htmlspecialchars($assetUrl, ENT_QUOTES, 'UTF-8'),
    '{{PUBLIC_URL}}' => htmlspecialchars($config['publicUrl'], ENT_QUOTES, 'UTF-8'),
    '{{ADMIN_URL}}' => htmlspecialchars($options->adminUrl, ENT_QUOTES, 'UTF-8'),
    '{{CONFIG}}' => json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
]);

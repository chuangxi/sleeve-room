<?php
namespace TypechoPlugin\SleeveRoom;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }

/**
 * Manage your album collection and upload artwork to your own server.
 * @package SleeveRoom
 * @author SleeveRoom contributors
 * @version 1.0.1
 * @link https://example.com/music.html
 */
class Plugin implements PluginInterface
{
    public static function activate()
    {
        Store::install();
        Helper::addAction('sleeve-room', Action::class);
        Helper::addPanel(3, 'SleeveRoom/panel.php', 'Sleeve Room', 'Sleeve Room', 'administrator');
        return 'Sleeve Room is ready. Open Manage → Sleeve Room to import your collection.';
    }

    public static function deactivate()
    {
        Helper::removeAction('sleeve-room');
        Helper::removePanel(3, 'SleeveRoom/panel.php');
        // Preserve the database, history and uploaded images when disabling/updating.
    }

    public static function config(Form $form) {}
    public static function personalConfig(Form $form) {}
}

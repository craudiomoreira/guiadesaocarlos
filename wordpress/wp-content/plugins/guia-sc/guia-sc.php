<?php
/**
 * Plugin Name: Guia de São Carlos
 * Description: Diretório local, contas, moderação, mapa e serviços do Guia de São Carlos.
 * Version: 1.1.16
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Text Domain: guia-sc
 */

defined('ABSPATH') || exit;

define('GSC_VERSION', '1.1.16');
define('GSC_PLUGIN', __FILE__);

foreach (['core', 'directory', 'services', 'google-oauth', 'accounts', 'address', 'hours', 'moderation', 'geo', 'payments', 'subscriptions', 'plans', 'gmail', 'notifications', 'metrics'] as $gsc_module) {
    require_once __DIR__ . '/includes/' . $gsc_module . '.php';
}
unset($gsc_module);

register_activation_hook(__FILE__, 'gsc_install');

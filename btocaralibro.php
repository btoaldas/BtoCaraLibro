<?php
/**
 * Plugin Name:       BtoCaraLibro
 * Plugin URI:        https://github.com/btoaldas/BtoCaraLibro
 * Description:       Imports the public posts of a Facebook page as regular posts, with cover image, video and scheduled checks. No keys or cookies. / Trae las publicaciones públicas de una página de Facebook, sin claves ni cookies.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            btoaldas
 * Author URI:        https://github.com/btoaldas
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       btocaralibro
 */

if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/includes/class-idioma.php';
require_once __DIR__ . '/includes/class-caralibro.php';

use BtoCaraLibro\CaraLibro;
use BtoCaraLibro\Idioma;

add_filter('cron_schedules', [CaraLibro::class, 'registrar_intervalo']);
add_action(CaraLibro::HOOK_CRON, [CaraLibro::class, 'importar']);
add_filter('the_content', [CaraLibro::class, 'mostrar_contenido'], 20);
add_action('admin_menu', [CaraLibro::class, 'menu']);
add_action('admin_enqueue_scripts', [CaraLibro::class, 'assets']);
add_action('admin_post_btocaralibro_guardar', [CaraLibro::class, 'guardar_admin']);
add_action('admin_post_btocaralibro_traer', [CaraLibro::class, 'traer_admin']);
add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $enlaces): array {
    array_unshift($enlaces, '<a href="' . esc_url(admin_url('options-general.php?page=btocaralibro')) . '">' . esc_html(Idioma::t('ajustes')) . '</a>');
    return $enlaces;
});

add_filter('all_plugins', static function (array $plugins): array {
    $yo = plugin_basename(__FILE__);
    if (isset($plugins[$yo])) {
        $plugins[$yo]['Description'] = Idioma::t('descripcion');
    }
    return $plugins;
});

register_activation_hook(__FILE__, [CaraLibro::class, 'reprogramar']);
register_deactivation_hook(__FILE__, [CaraLibro::class, 'desactivar_cron']);

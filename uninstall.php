<?php
// Al desinstalar se borran solo los ajustes. Las entradas y sus portadas se conservan.
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

wp_clear_scheduled_hook('btocaralibro_importar');
foreach (['btocaralibro', 'btocaralibro_vistos', 'btocaralibro_ultimo'] as $opcion) {
    delete_option($opcion);
}
delete_transient('btocaralibro_candado');

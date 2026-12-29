<?php
namespace BtoCaraLibro;

if (!defined('ABSPATH')) exit;

class CaraLibro {

    public const OPCION        = 'btocaralibro';
    public const OPCION_VISTOS = 'btocaralibro_vistos';
    public const OPCION_ULTIMO = 'btocaralibro_ultimo';
    public const CANDADO       = 'btocaralibro_candado';
    public const HOOK_CRON     = 'btocaralibro_importar';
    public const INTERVALO     = 'btocaralibro';

    private const MAX_BYTES_IMAGEN = 3145728; // 3 MB
    private const TITULOS          = ['asunto', 'fecha_asunto', 'fecha'];
    private const MAX_ASUNTO       = 70;
    private const MINUTOS_VALIDOS  = [30, 60, 120, 360, 720];

    private const CABECERAS_NAVEGADOR = [
        'User-Agent'                => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
        'Accept'                    => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language'           => 'es-EC,es;q=0.9',
        'Sec-Fetch-Mode'            => 'navigate',
        'Sec-Fetch-Dest'            => 'document',
        'Sec-Fetch-Site'            => 'none',
        'Sec-Fetch-User'            => '?1',
        'Upgrade-Insecure-Requests' => '1',
        'sec-ch-ua'                 => '"Chromium";v="143", "Not A(Brand";v="24"',
        'sec-ch-ua-mobile'          => '?0',
        'sec-ch-ua-platform'        => '"macOS"',
    ];

    public static function opciones(): array {
        $guardadas = get_option(self::OPCION, []);
        if (!is_array($guardadas)) {
            $guardadas = [];
        }

        $pagina = isset($guardadas['pagina']) && is_string($guardadas['pagina'])
            ? trim($guardadas['pagina'])
            : '';
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $pagina)) {
            $pagina = '';
        }

        $minutos = (int) ($guardadas['minutos'] ?? 60);
        if (!in_array($minutos, self::MINUTOS_VALIDOS, true)) {
            $minutos = 60;
        }

        $horas = (int) ($guardadas['horas'] ?? 12);
        $horas = max(1, min(168, $horas));

        $estado = isset($guardadas['estado']) && in_array($guardadas['estado'], ['publish', 'draft'], true)
            ? $guardadas['estado']
            : 'draft';

        return [
            'activo'    => !empty($guardadas['activo']) ? 1 : 0,
            'pagina'    => $pagina,
            'minutos'   => $minutos,
            'horas'     => $horas,
            'estado'    => $estado,
            'imagen_id' => max(0, (int) ($guardadas['imagen_id'] ?? 0)),
            'tipo'      => self::tipo_valido((string) ($guardadas['tipo'] ?? 'post')),
            'titulo'    => in_array($guardadas['titulo'] ?? '', self::TITULOS, true) ? $guardadas['titulo'] : 'asunto',
            'incrustar' => (int) !empty($guardadas['incrustar'] ?? 1),
            'idioma'    => self::idioma_valido($guardadas['idioma'] ?? 'auto'),
        ];
    }

    public static function registrar_intervalo(array $schedules): array {
        $op = self::opciones();
        $min = (int) $op['minutos'];
        $schedules[self::INTERVALO] = [
            'interval' => $min * MINUTE_IN_SECONDS,
            'display'  => Idioma::t('cada_minutos', ['n' => $min]),
        ];
        return $schedules;
    }

    public static function reprogramar(): void {
        wp_clear_scheduled_hook(self::HOOK_CRON);
        $op = self::opciones();
        if (!empty($op['activo'])) {
            wp_schedule_event(time() + ((int) $op['minutos'] * MINUTE_IN_SECONDS), self::INTERVALO, self::HOOK_CRON);
        }
    }

    public static function desactivar_cron(): void {
        wp_clear_scheduled_hook(self::HOOK_CRON);
        delete_transient(self::CANDADO);
    }

    /**
     * Lee una URL pública de https://www.facebook.com con cabeceras de navegador.
     */
    public static function leer(string $url): string|\WP_Error {
        if (!self::es_url_facebook($url)) {
            return new \WP_Error('facebook_url', Idioma::t('err_url'));
        }

        $res = wp_remote_get($url, [
            'timeout'            => 12,
            'redirection'        => 3,
            'reject_unsafe_urls' => true,
            'headers'            => self::CABECERAS_NAVEGADOR,
        ]);
        if (is_wp_error($res)) {
            return $res;
        }

        if (isset($res['http_response']) && is_object($res['http_response']) && method_exists($res['http_response'], 'get_response_object')) {
            $obj = $res['http_response']->get_response_object();
            if (is_object($obj) && !empty($obj->url) && !self::es_url_facebook((string) $obj->url)) {
                return new \WP_Error('facebook_redireccion', Idioma::t('err_redireccion'));
            }
        }

        $codigo = (int) wp_remote_retrieve_response_code($res);
        if ($codigo !== 200) {
            return new \WP_Error('facebook_http', Idioma::t('err_http', ['n' => $codigo]));
        }

        return (string) wp_remote_retrieve_body($res);
    }

    /**
     * Extrae el arreglo JSON tras "timelinePosts": respetando cadenas y escapes.
     * Devuelve null si la clave no existe o el JSON es inválido.
     */
    public static function publicaciones(string $html): ?array {
        $pos = strpos($html, '"timelinePosts":');
        if ($pos === false) {
            return null;
        }

        $i = $pos + 16;
        $len = strlen($html);
        while ($i < $len && ($html[$i] === ' ' || $html[$i] === "\t" || $html[$i] === "\r" || $html[$i] === "\n")) {
            $i++;
        }
        if ($i >= $len || $html[$i] !== '[') {
            return null;
        }

        $inicio = $i;
        $nivel = 0;
        $en_cadena = false;
        $escape = false;

        for (; $i < $len; $i++) {
            $c = $html[$i];
            if ($en_cadena) {
                if ($escape) {
                    $escape = false;
                } elseif ($c === '\\') {
                    $escape = true;
                } elseif ($c === '"') {
                    $en_cadena = false;
                }
                continue;
            }
            if ($c === '"') {
                $en_cadena = true;
            } elseif ($c === '[') {
                $nivel++;
            } elseif ($c === ']') {
                $nivel--;
                if ($nivel === 0) {
                    $datos = json_decode(substr($html, $inicio, $i - $inicio + 1), true);
                    return is_array($datos) ? array_values(array_filter($datos, 'is_array')) : null;
                }
            }
        }

        return null;
    }

    /**
     * Extrae videos indexados por createdTime (publish_time => [id, url, imagen]).
     */
    public static function videos(string $html): array {
        $salida = [];

        self::recorrer_scripts_json($html, '"publish_time"', function (array $nodo) use (&$salida): void {
            if (!isset($nodo['publish_time'])) {
                return;
            }
            $pt = self::entero_positivo($nodo['publish_time']);
            if ($pt <= 0) {
                return;
            }

            $raw_id = $nodo['id'] ?? ($nodo['video_id'] ?? null);
            if (!is_string($raw_id) && !is_int($raw_id)) {
                return;
            }
            $id = (string) $raw_id;
            if (!preg_match('/^[1-9]\d*$/', $id)) {
                return;
            }

            $url = '';
            foreach (['canonical_uri_with_fallback', 'url', 'permalink_url'] as $campo) {
                if (!empty($nodo[$campo]) && is_string($nodo[$campo]) && self::es_url_facebook($nodo[$campo])) {
                    $url = $nodo[$campo];
                    break;
                }
            }
            if ($url === '') {
                return;
            }

            $imagen = '';
            if (isset($nodo['image']) && is_array($nodo['image']) && !empty($nodo['image']['uri']) && is_string($nodo['image']['uri'])) {
                $imagen = $nodo['image']['uri'];
            }

            if (!isset($salida[$pt])) {
                $salida[$pt] = [
                    'id'     => $id,
                    'url'    => $url,
                    'imagen' => $imagen,
                ];
            } elseif ($salida[$pt]['imagen'] === '' && $imagen !== '') {
                $salida[$pt]['imagen'] = $imagen;
            }
        });

        return $salida;
    }

    /**
     * Extrae enlaces permanentes de publicaciones (creation_time => url con /posts/).
     */
    public static function enlaces(string $html): array {
        $salida = [];

        self::recorrer_scripts_json($html, '"creation_time"', function (array $nodo) use (&$salida): void {
            if (!isset($nodo['creation_time'], $nodo['url']) || !is_string($nodo['url'])) {
                return;
            }
            $ct = self::entero_positivo($nodo['creation_time']);
            if ($ct <= 0) {
                return;
            }
            $url = $nodo['url'];
            if (!str_contains($url, '/posts/') || !self::es_url_facebook($url)) {
                return;
            }
            if (!isset($salida[$ct])) {
                $salida[$ct] = $url;
            }
        });

        return $salida;
    }

    /**
     * Importa publicaciones recientes de la página pública de Facebook como entradas.
     */
    public static function importar(): array|\WP_Error {
        if (get_transient(self::CANDADO)) {
            return new \WP_Error('facebook_ocupado', Idioma::t('err_ocupado'));
        }

        set_transient(self::CANDADO, time(), 5 * MINUTE_IN_SECONDS);
        try {
            $op = self::opciones();
            $pagina = $op['pagina'];
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $pagina)) {
                $err = new \WP_Error('facebook_pagina', Idioma::t('err_pagina'));
                self::registrar_ultimo(0, $err->get_error_message());
                return $err;
            }

            $url_pagina = 'https://www.facebook.com/' . $pagina;
            $url_plugin = 'https://www.facebook.com/plugins/page.php?href=' . rawurlencode($url_pagina) . '&tabs=timeline&width=500&height=1500';

            $html_plugin = self::leer($url_plugin);
            if (is_wp_error($html_plugin)) {
                self::registrar_ultimo(0, $html_plugin->get_error_message());
                return $html_plugin;
            }

            $todas = self::publicaciones($html_plugin);
            unset($html_plugin);

            if ($todas === null) {
                $err = new \WP_Error('facebook_formato', Idioma::t('err_formato'));
                self::registrar_ultimo(0, $err->get_error_message());
                return $err;
            }

            $ahora = time();
            $desde = $ahora - ((int) $op['horas'] * HOUR_IN_SECONDS);
            $vistos = self::obtener_vistos();
            $mapa_vistos = array_fill_keys($vistos, true);

            $pendientes = [];
            $fotos_por_tiempo = [];
            foreach ($todas as $item) {
                $t = self::entero_positivo($item['createdTime'] ?? 0);
                if ($t <= 0) {
                    continue;
                }
                if (($item['attachmentType'] ?? '') === 'album') {
                    $fotos_por_tiempo[$t] = max(1, (int) ($item['albumPhotoCount'] ?? 1));
                } elseif (($item['attachmentType'] ?? '') === 'photo') {
                    $fotos_por_tiempo[$t] = 1;
                }
                if ($t < $desde || isset($mapa_vistos[$t]) || self::existe_entrada($t)) {
                    continue;
                }
                $pendientes[] = $item;
            }

            if (!$pendientes) {
                self::registrar_ultimo(0, '');
                return ['creadas' => 0, 'ids' => []];
            }

            $hay_videos = false;
            $hay_posts = false;
            $tiempos_fotos_pendientes = [];
            foreach ($pendientes as $item) {
                $t = (int) $item['createdTime'];
                if (self::es_item_video($item)) {
                    $hay_videos = true;
                } else {
                    $hay_posts = true;
                    if (in_array($item['attachmentType'] ?? '', ['photo', 'album'], true)) {
                        $tiempos_fotos_pendientes[$t] = true;
                    }
                }
            }

            $mapa_videos = [];
            if ($hay_videos) {
                $html_v = self::leer($url_pagina . '/videos');
                if (!is_wp_error($html_v)) {
                    $mapa_videos = self::videos($html_v);
                    unset($html_v);
                }
            }

            $mapa_enlaces = [];
            $fbids_perfil = [];
            if ($hay_posts) {
                $html_p = self::leer($url_pagina);
                if (!is_wp_error($html_p)) {
                    $mapa_enlaces = self::enlaces($html_p);
                    foreach (self::extraer_fbids_fotos($html_p) as $fid) {
                        $fbids_perfil[$fid] = true;
                    }
                    unset($html_p);
                }
            }

            if (self::faltan_enlaces($tiempos_fotos_pendientes, $mapa_enlaces)) {
                $html_f = self::leer($url_pagina . '/photos');
                if (!is_wp_error($html_f)) {
                    $mapa_enlaces += self::enlaces($html_f);
                    $cola = [];
                    foreach (self::extraer_fbids_fotos($html_f) as $fid) {
                        if (!isset($fbids_perfil[$fid])) {
                            $cola[] = $fid;
                        }
                    }
                    unset($html_f);

                    $reserva = [];
                    $lecturas_foto = 0;
                    while ($lecturas_foto < 5 && self::faltan_enlaces($tiempos_fotos_pendientes, $mapa_enlaces)) {
                        if (!$cola) {
                            if (!$reserva) {
                                break;
                            }
                            $cola = $reserva;
                            $reserva = [];
                        }
                        $fbid = array_shift($cola);
                        $lecturas_foto++;
                        $html_ph = self::leer('https://www.facebook.com/photo/?fbid=' . $fbid);
                        if (is_wp_error($html_ph)) {
                            continue;
                        }
                        $hallados = self::enlaces($html_ph);
                        unset($html_ph);
                        foreach ($hallados as $ct_h => $url_h) {
                            if (!isset($mapa_enlaces[$ct_h])) {
                                $mapa_enlaces[$ct_h] = $url_h;
                            }
                            $saltar = ($fotos_por_tiempo[$ct_h] ?? 1) - 1;
                            while ($saltar > 0 && $cola) {
                                $reserva[] = array_shift($cola);
                                $saltar--;
                            }
                        }
                    }
                }
            }

            usort($pendientes, static fn(array $a, array $b): int => ((int) $a['createdTime']) <=> ((int) $b['createdTime']));

            $ids_creados = [];
            foreach ($pendientes as $item) {
                $tiempo = (int) $item['createdTime'];
                if (isset($mapa_vistos[$tiempo])) {
                    continue;
                }

                $es_video = self::es_item_video($item);
                $video = $es_video ? self::buscar_video($item, $mapa_videos) : null;
                if ($es_video) {
                    if ($video) {
                        $enlace = $video['url'];
                    } elseif (($ahora - $tiempo) < 3 * HOUR_IN_SECONDS) {
                        continue;
                    } else {
                        $enlace = $url_pagina;
                    }
                } else {
                    $enlace = $mapa_enlaces[$tiempo] ?? $url_pagina;
                }

                $mensaje = isset($item['message']) && is_string($item['message']) ? trim($item['message']) : '';
                $titulo = self::construir_titulo($mensaje, $tiempo, $es_video, $op['titulo']);
                $contenido = self::construir_contenido($mensaje);
                $tipo_meta = $es_video ? 'video' : 'post';

                $post_id = wp_insert_post([
                    'post_type'     => $op['tipo'],
                    'post_status'   => $op['estado'],
                    'post_title'    => wp_slash($titulo),
                    'post_content'  => wp_slash($contenido),
                    'post_date'     => wp_date('Y-m-d H:i:s', $tiempo),
                    'post_date_gmt' => gmdate('Y-m-d H:i:s', $tiempo),
                    'edit_date'     => true,
                ], true);

                if (is_wp_error($post_id) || !$post_id) {
                    continue;
                }

                update_post_meta($post_id, '_btocaralibro_tiempo', wp_slash((string) $tiempo));
                update_post_meta($post_id, '_btocaralibro_url', wp_slash($enlace));
                update_post_meta($post_id, '_btocaralibro_tipo', wp_slash($tipo_meta));

                $vistos[] = $tiempo;
                $mapa_vistos[$tiempo] = true;
                if (count($vistos) > 300) {
                    $vistos = array_slice($vistos, -300);
                }
                update_option(self::OPCION_VISTOS, $vistos, false);

                self::asignar_portada($post_id, $item, $tiempo, $titulo, $es_video, $enlace, $video, (int) $op['imagen_id']);
                $ids_creados[] = (int) $post_id;
            }

            self::registrar_ultimo(count($ids_creados), '');
            return [
                'creadas' => count($ids_creados),
                'ids'     => $ids_creados,
            ];
        } finally {
            delete_transient(self::CANDADO);
        }
    }

    /**
     * Incrusta el reproductor o publicación de Facebook al mostrar una entrada individual.
     */
    public static function mostrar_contenido(string $contenido): string {
        if (!is_singular() || !in_the_loop() || !is_main_query()) {
            return $contenido;
        }

        $post_id = (int) get_the_ID();
        if ($post_id <= 0) {
            return $contenido;
        }

        $url = (string) get_post_meta($post_id, '_btocaralibro_url', true);
        if ($url === '' || !self::es_url_facebook($url)) {
            return $contenido;
        }

        $tipo = (string) get_post_meta($post_id, '_btocaralibro_tipo', true);
        $incrustar = self::opciones()['incrustar'];
        $titulo_post = get_the_title($post_id);
        $bloque = '';

        if ($incrustar && $tipo === 'video' && self::es_url_video_incrustable($url)) {
            $src = 'https://www.facebook.com/plugins/video.php?href=' . rawurlencode($url) . '&show_text=false&width=560';
            $titulo_iframe = Idioma::t('video_de') . ($titulo_post !== '' ? ': ' . $titulo_post : '');
            $bloque .= '<div class="btocaralibro-embed btocaralibro-embed--video" style="position:relative;width:100%;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:8px;background:#000;margin:1.25rem 0;">'
                . '<iframe src="' . esc_url($src) . '" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0;" loading="lazy" title="' . esc_attr($titulo_iframe) . '" allow="autoplay; encrypted-media; picture-in-picture; web-share" allowfullscreen></iframe>'
                . '</div>';
        } elseif ($incrustar && $tipo !== 'video' && str_contains($url, '/posts/')) {
            $src = 'https://www.facebook.com/plugins/post.php?href=' . rawurlencode($url) . '&show_text=false&width=350';
            $titulo_iframe = Idioma::t('publicacion_de') . ($titulo_post !== '' ? ': ' . $titulo_post : '');
            $bloque .= '<div class="btocaralibro-embed btocaralibro-embed--post" style="margin:1.25rem 0;max-width:350px;">'
                . '<iframe src="' . esc_url($src) . '" width="350" height="750" style="width:100%;max-width:350px;height:750px;border:0;overflow:hidden;" scrolling="no" loading="lazy" title="' . esc_attr($titulo_iframe) . '" allow="encrypted-media; web-share" allowfullscreen></iframe>'
                . '</div>';
        }

        $bloque .= '<p class="btocaralibro-enlace"><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html(Idioma::t('ver_en')) . '</a></p>';

        return $contenido . "\n" . $bloque;
    }

    public static function menu(): void {
        add_options_page('BtoCaraLibro', 'BtoCaraLibro', 'manage_options', 'btocaralibro', [self::class, 'render_admin']);
    }

    public static function assets(string $hook): void {
        if ($hook !== 'settings_page_btocaralibro') {
            return;
        }
        wp_enqueue_media();
    }

    public static function guardar_admin(): void {
        if (!current_user_can('manage_options')) {
            wp_die(Idioma::t('sin_permisos'), 403);
        }
        check_admin_referer('btocaralibro_guardar');

        $actual = self::opciones();
        $pagina = trim((string) wp_unslash($_POST['pagina'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $pagina)) {
            wp_safe_redirect(add_query_arg('aviso', 'pagina_invalida', admin_url('options-general.php?page=btocaralibro')));
            exit;
        }

        $minutos = (int) ($_POST['minutos'] ?? 60);
        if (!in_array($minutos, self::MINUTOS_VALIDOS, true)) {
            $minutos = 60;
        }

        $horas = max(1, min(168, (int) ($_POST['horas'] ?? 12)));

        $estado_raw = (string) wp_unslash($_POST['estado'] ?? 'draft');
        $estado = in_array($estado_raw, ['publish', 'draft'], true) ? $estado_raw : 'draft';

        $imagen_id = absint($_POST['imagen_id'] ?? 0);
        if ($imagen_id > 0 && !wp_attachment_is_image($imagen_id)) {
            $imagen_id = $actual['imagen_id'];
        }

        $nuevos = [
            'activo'    => !empty($_POST['activo']) ? 1 : 0,
            'pagina'    => $pagina,
            'minutos'   => $minutos,
            'horas'     => $horas,
            'estado'    => $estado,
            'imagen_id' => $imagen_id,
            'tipo'      => self::tipo_valido(sanitize_key((string) wp_unslash($_POST['tipo'] ?? 'post'))),
            'titulo'    => sanitize_key((string) wp_unslash($_POST['titulo'] ?? 'asunto')),
            'incrustar' => !empty($_POST['incrustar']) ? 1 : 0,
            'idioma'    => self::idioma_valido(wp_unslash($_POST['idioma'] ?? 'auto')),
        ];

        update_option(self::OPCION, $nuevos, false);
        self::reprogramar();

        wp_safe_redirect(add_query_arg('aviso', 'guardado', admin_url('options-general.php?page=btocaralibro')));
        exit;
    }

    public static function traer_admin(): void {
        if (!current_user_can('manage_options')) {
            wp_die(Idioma::t('sin_permisos'), 403);
        }
        check_admin_referer('btocaralibro_traer');

        $res = self::importar();
        $url_retorno = admin_url('options-general.php?page=btocaralibro');
        if (is_wp_error($res)) {
            $url_retorno = add_query_arg('aviso', 'error', $url_retorno);
        } else {
            $url_retorno = add_query_arg([
                'aviso'   => 'importado',
                'creadas' => (int) ($res['creadas'] ?? 0),
            ], $url_retorno);
        }

        wp_safe_redirect($url_retorno);
        exit;
    }

    public static function render_admin(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        $op = self::opciones();
        $ultimo = get_option(self::OPCION_ULTIMO, []);
        if (!is_array($ultimo)) {
            $ultimo = [];
        }
        $proxima = wp_next_scheduled(self::HOOK_CRON);
        $aviso = isset($_GET['aviso']) ? sanitize_key((string) wp_unslash($_GET['aviso'])) : '';
        $thumb_inst = $op['imagen_id'] > 0 ? wp_get_attachment_image_url((int) $op['imagen_id'], 'thumbnail') : '';

        $etiquetas_minutos = [
            30  => Idioma::t('cada_30'),
            60  => Idioma::t('cada_60'),
            120 => Idioma::t('cada_120'),
            360 => Idioma::t('cada_360'),
            720 => Idioma::t('cada_720'),
        ];
        ?>
        <div class="wrap">
            <h1>BtoCaraLibro</h1>
            <p class="description"><?php Idioma::e('intro'); ?></p>

            <?php if ($aviso === 'guardado'): ?>
                <div class="notice notice-success is-dismissible"><p><?php Idioma::e('guardado'); ?></p></div>
            <?php elseif ($aviso === 'pagina_invalida'): ?>
                <div class="notice notice-error is-dismissible"><p><?php Idioma::e('pagina_invalida'); ?></p></div>
            <?php elseif ($aviso === 'importado'): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html(Idioma::t('importado', ['n' => absint($_GET['creadas'] ?? 0)])); ?></p></div>
            <?php elseif ($aviso === 'error'): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html(Idioma::t('no_importado') . (string) ($ultimo['error'] ?? Idioma::t('err_desconocido'))); ?></p></div>
            <?php endif; ?>

            <h2><?php Idioma::e('estado_sinc'); ?></h2>
            <table class="widefat striped" style="max-width:760px;margin-top:8px;">
                <tbody>
                    <tr>
                        <th style="width:200px;"><?php Idioma::e('ultima'); ?></th>
                        <td>
                            <?php if (!empty($ultimo['hora'])): ?>
                                <?php echo esc_html((string) $ultimo['hora']); ?>
                                (<?php Idioma::e('creadas', ['n' => (int) ($ultimo['creadas'] ?? 0)]); ?>)
                                <?php if (!empty($ultimo['error'])): ?>
                                    <br><strong style="color:#b32d2e;">Error: <?php echo esc_html((string) $ultimo['error']); ?></strong>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php Idioma::e('sin_corridas'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php Idioma::e('proxima'); ?></th>
                        <td>
                            <?php echo $proxima ? esc_html(wp_date('Y-m-d H:i:s', (int) $proxima)) : esc_html(Idioma::t('no_programada')); ?>
                        </td>
                    </tr>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
                <input type="hidden" name="action" value="btocaralibro_traer">
                <?php wp_nonce_field('btocaralibro_traer'); ?>
                <button type="submit" class="button button-secondary"><?php Idioma::e('traer'); ?></button>
            </form>

            <hr style="margin:24px 0;">

            <h2><?php Idioma::e('ajustes'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="btocaralibro_guardar">
                <?php wp_nonce_field('btocaralibro_guardar'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php Idioma::e('auto'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="activo" value="1" <?php checked(1, (int) $op['activo']); ?>>
                                <?php Idioma::e('auto_txt'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-pagina"><?php Idioma::e('pagina'); ?></label></th>
                        <td>
                            <input type="text" id="btocaralibro-pagina" name="pagina" value="<?php echo esc_attr($op['pagina']); ?>" class="regular-text" pattern="[A-Za-z0-9._-]+" required>
                            <p class="description"><?php Idioma::e('pagina_ayuda'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-minutos"><?php Idioma::e('frecuencia'); ?></label></th>
                        <td>
                            <select id="btocaralibro-minutos" name="minutos">
                                <?php foreach ($etiquetas_minutos as $val => $etiqueta): ?>
                                    <option value="<?php echo (int) $val; ?>" <?php selected((int) $op['minutos'], $val); ?>><?php echo esc_html($etiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-horas"><?php Idioma::e('ventana'); ?></label></th>
                        <td>
                            <input type="number" id="btocaralibro-horas" name="horas" value="<?php echo (int) $op['horas']; ?>" min="1" max="168" class="small-text" required>
                            <p class="description"><?php Idioma::e('ventana_ayuda'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-estado"><?php Idioma::e('estado'); ?></label></th>
                        <td>
                            <select id="btocaralibro-estado" name="estado">
                                <option value="draft" <?php selected($op['estado'], 'draft'); ?>><?php Idioma::e('borrador'); ?></option>
                                <option value="publish" <?php selected($op['estado'], 'publish'); ?>><?php Idioma::e('publicada'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-idioma"><?php Idioma::e('idioma_ajuste'); ?></label></th>
                        <td>
                            <select id="btocaralibro-idioma" name="idioma">
                                <option value="auto"><?php Idioma::e('idioma_auto'); ?></option>
                                <?php foreach (Idioma::disponibles() as $codigo => $nombre): ?>
                                    <option value="<?php echo esc_attr($codigo); ?>" <?php selected($op['idioma'], $codigo); ?>><?php echo esc_html($nombre); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php Idioma::e('idioma_ayuda'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-tipo"><?php Idioma::e('guardar_como'); ?></label></th>
                        <td>
                            <select id="btocaralibro-tipo" name="tipo">
                                <?php foreach (get_post_types(['public' => true], 'objects') as $t): if ($t->name === 'attachment') continue; ?>
                                    <option value="<?php echo esc_attr($t->name); ?>" <?php selected($op['tipo'], $t->name); ?>><?php echo esc_html($t->labels->singular_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-titulo"><?php Idioma::e('titulo'); ?></label></th>
                        <td>
                            <select id="btocaralibro-titulo" name="titulo">
                                <option value="asunto" <?php selected($op['titulo'], 'asunto'); ?>><?php Idioma::e('t_asunto'); ?></option>
                                <option value="fecha_asunto" <?php selected($op['titulo'], 'fecha_asunto'); ?>><?php Idioma::e('t_fecha_asunto'); ?></option>
                                <option value="fecha" <?php selected($op['titulo'], 'fecha'); ?>><?php Idioma::e('t_fecha'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php Idioma::e('recuadro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="incrustar" value="1" <?php checked(1, (int) $op['incrustar']); ?>>
                                <?php Idioma::e('recuadro_txt'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="btocaralibro-imagen-id"><?php Idioma::e('respaldo'); ?></label></th>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <input type="number" id="btocaralibro-imagen-id" name="imagen_id" value="<?php echo (int) $op['imagen_id']; ?>" min="0" class="small-text">
                                <button type="button" class="button" id="btocaralibro-elegir-img"><?php Idioma::e('elegir'); ?></button>
                                <button type="button" class="button" id="btocaralibro-quitar-img"><?php Idioma::e('quitar'); ?></button>
                            </div>
                            <div id="btocaralibro-preview-img" style="margin-top:8px;">
                                <?php if ($thumb_inst): ?>
                                    <img src="<?php echo esc_url($thumb_inst); ?>" alt="" style="max-height:80px;border-radius:4px;border:1px solid #c3c4c7;">
                                <?php endif; ?>
                            </div>
                            <p class="description"><?php Idioma::e('respaldo_ayuda'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(Idioma::t('guardar')); ?>
            </form>

            <script>
            (function(){
                const btnElegir = document.getElementById('btocaralibro-elegir-img');
                const btnQuitar = document.getElementById('btocaralibro-quitar-img');
                const campoId = document.getElementById('btocaralibro-imagen-id');
                const preview = document.getElementById('btocaralibro-preview-img');
                if (!btnElegir || !campoId) return;
                let marco = null;
                btnElegir.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (typeof wp === 'undefined' || !wp.media) return;
                    if (!marco) {
                        marco = wp.media({
                            title: <?php echo wp_json_encode(Idioma::t('elegir_titulo')); ?>,
                            button: { text: <?php echo wp_json_encode(Idioma::t('usar')); ?> },
                            library: { type: 'image' },
                            multiple: false
                        });
                        marco.on('select', function() {
                            const adj = marco.state().get('selection').first().toJSON();
                            campoId.value = adj.id || 0;
                            const url = (adj.sizes && adj.sizes.thumbnail ? adj.sizes.thumbnail.url : adj.url) || '';
                            preview.textContent = '';
                            if (url) {
                                const img = document.createElement('img');
                                img.src = url;
                                img.alt = '';
                                img.style.cssText = 'max-height:80px;border-radius:4px;border:1px solid #c3c4c7;';
                                preview.appendChild(img);
                            }
                        });
                    }
                    marco.open();
                });
                if (btnQuitar) {
                    btnQuitar.addEventListener('click', function(e) {
                        e.preventDefault();
                        campoId.value = '0';
                        preview.textContent = '';
                    });
                }
            })();
            </script>
        </div>
        <?php
    }

    // ============================================================
    // AUXILIARES PRIVADOS
    // ============================================================

    private static function idioma_valido($idioma): string {
        return is_string($idioma) && isset(Idioma::disponibles()[$idioma]) ? $idioma : 'auto';
    }

    private static function tipo_valido(string $tipo): string {
        return $tipo !== 'attachment' && in_array($tipo, get_post_types(['public' => true]), true) ? $tipo : 'post';
    }

    private static function es_url_facebook(string $url): bool {
        $p = wp_parse_url($url);
        if (!is_array($p)) {
            return false;
        }
        return ($p['scheme'] ?? '') === 'https'
            && strtolower((string) ($p['host'] ?? '')) === 'www.facebook.com'
            && empty($p['user'])
            && empty($p['pass'])
            && empty($p['port']);
    }

    private static function es_url_fbcdn(string $url): bool {
        $p = wp_parse_url($url);
        if (!is_array($p)) {
            return false;
        }
        $host = strtolower((string) ($p['host'] ?? ''));
        return ($p['scheme'] ?? '') === 'https'
            && strlen($host) > 10
            && str_ends_with($host, '.fbcdn.net')
            && empty($p['user'])
            && empty($p['pass'])
            && empty($p['port']);
    }

    private static function es_url_video_incrustable(string $url): bool {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        return str_contains($path, '/videos/') || str_contains($path, '/reel/') || str_contains($path, '/watch');
    }

    private static function es_item_video(array $item): bool {
        return (($item['attachmentType'] ?? '') === 'video') || !empty($item['videoDurationMs']);
    }

    /**
     * Ubica el video de una publicación: por hora exacta o, si se subió antes de publicarse, por la misma imagen de portada.
     */
    private static function buscar_video(array $item, array $videos): ?array {
        $tiempo = (int) $item['createdTime'];
        if (isset($videos[$tiempo])) {
            return $videos[$tiempo];
        }
        $archivo = static fn($url): string => is_string($url) ? basename((string) wp_parse_url($url, PHP_URL_PATH)) : '';
        $portada = $archivo($item['photoURL'] ?? '');
        foreach ($portada !== '' ? $videos : [] as $video) {
            if ($archivo($video['imagen']) === $portada) {
                return $video;
            }
        }
        return null;
    }

    private static function entero_positivo(mixed $val): int {
        if (is_int($val)) {
            return $val > 0 ? $val : 0;
        }
        if (is_string($val) && ctype_digit($val)) {
            return (int) $val;
        }
        return 0;
    }

    /**
     * Recorre bloques <script type="application/json"> decodificando solo los que contienen $clave_literal.
     */
    private static function recorrer_scripts_json(string $html, string $clave_literal, callable $visitante): void {
        $offset = 0;
        $marca = '<script type="application/json"';
        while (($ini_tag = strpos($html, $marca, $offset)) !== false) {
            $cierre_tag = strpos($html, '>', $ini_tag + 31);
            if ($cierre_tag === false) {
                break;
            }
            $ini_json = $cierre_tag + 1;
            $fin_json = strpos($html, '</script>', $ini_json);
            if ($fin_json === false) {
                break;
            }
            $offset = $fin_json + 9;

            $pos_clave = strpos($html, $clave_literal, $ini_json);
            if ($pos_clave === false || $pos_clave >= $fin_json) {
                continue;
            }

            $datos = json_decode(substr($html, $ini_json, $fin_json - $ini_json), true);
            if (!is_array($datos)) {
                continue;
            }

            $pila = [$datos];
            unset($datos);

            while ($pila) {
                $actual = array_pop($pila);
                if (!is_array($actual)) {
                    continue;
                }
                $visitante($actual);
                foreach ($actual as $hijo) {
                    if (is_array($hijo)) {
                        $pila[] = $hijo;
                    }
                }
            }
        }
    }

    private static function extraer_fbids_fotos(string $html): array {
        if (!preg_match_all('/photo\.php\?fbid=([1-9]\d*)/', $html, $m)) {
            return [];
        }
        return array_values(array_unique($m[1]));
    }

    private static function faltan_enlaces(array $tiempos_requeridos, array $mapa_enlaces): bool {
        foreach ($tiempos_requeridos as $t => $_) {
            if (!isset($mapa_enlaces[$t])) {
                return true;
            }
        }
        return false;
    }

    private static function obtener_vistos(): array {
        $raw = get_option(self::OPCION_VISTOS, []);
        if (!is_array($raw)) {
            return [];
        }
        $limpios = [];
        foreach ($raw as $v) {
            $n = self::entero_positivo($v);
            if ($n > 0) {
                $limpios[] = $n;
            }
        }
        $limpios = array_values(array_unique($limpios));
        return count($limpios) > 300 ? array_slice($limpios, -300) : $limpios;
    }

    private static function existe_entrada(int $tiempo): bool {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_btocaralibro_tiempo'
               AND pm.meta_value = %s
             LIMIT 1",
            (string) $tiempo
        ));
        return !empty($id);
    }

    private static function registrar_ultimo(int $creadas, string $error): void {
        update_option(self::OPCION_ULTIMO, [
            'hora'    => current_time('mysql'),
            'creadas' => $creadas,
            'error'   => $error,
        ], false);
    }

    /**
     * Título según el modo: primeras palabras del asunto, fecha y asunto, o solo la fecha.
     * Sin asunto siempre se usa la fecha.
     */
    private static function construir_titulo(string $mensaje, int $tiempo, bool $es_video, string $modo): string {
        // El título queda guardado: usa el idioma del sitio, no el de quien pulsa el botón.
        $idioma = Idioma::actual(true);
        $meses = explode(',', Idioma::t('meses', [], $idioma));
        $fecha = Idioma::t($es_video ? 't_video' : 't_post', [
            'dia'  => wp_date('j', $tiempo),
            'mes'  => $meses[(int) wp_date('n', $tiempo) - 1] ?? '',
            'anio' => wp_date('Y', $tiempo),
        ], $idioma);
        if ($modo === 'fecha') {
            return $fecha;
        }

        $regex_emoji = '/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{2300}-\x{23FF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{200D}\x{20E3}\x{E0020}-\x{E007F}\x{203C}\x{2049}\x{2122}\x{2139}\x{2194}-\x{21AA}\x{24C2}\x{25AA}-\x{25FE}\x{2934}-\x{2935}\x{3030}\x{303D}\x{3297}\x{3299}\x{00A9}\x{00AE}\p{Cc}]/u';
        foreach (preg_split('/\R/u', $mensaje) ?: [] as $linea) {
            $asunto = (string) preg_replace($regex_emoji, '', sanitize_text_field($linea));
            $asunto = (string) preg_replace('/^(?:\s*#+)+\s*/u', '', trim($asunto));
            $asunto = trim((string) preg_replace('/\s+/u', ' ', $asunto));
            if ($asunto === '' || !preg_match('/\p{L}/u', $asunto)) {
                continue;
            }
            if (mb_strlen($asunto, 'UTF-8') > self::MAX_ASUNTO) {
                $corte = mb_substr($asunto, 0, self::MAX_ASUNTO + 1, 'UTF-8');
                $espacio = mb_strrpos($corte, ' ', 0, 'UTF-8');
                $corte = mb_substr($corte, 0, $espacio ?: self::MAX_ASUNTO, 'UTF-8');
                $asunto = rtrim($corte, " \t.,;:-_|") . '…';
            }
            return $modo === 'asunto' ? $asunto : $fecha . ': ' . $asunto;
        }

        return $fecha;
    }

    private static function construir_contenido(string $mensaje): string {
        if ($mensaje === '') {
            return '';
        }
        $normalizado = str_replace(["\r\n", "\r"], "\n", $mensaje);
        // Los corchetes van como entidades para que WordPress no ejecute shortcodes venidos de Facebook.
        $escapado = str_replace(['[', ']'], ['&#91;', '&#93;'], esc_html($normalizado));
        $clicable = make_clickable($escapado);
        return trim(wpautop($clicable));
    }

    private static function asignar_portada(
        int $post_id,
        array $item,
        int $tiempo,
        string $titulo,
        bool $es_video,
        string $enlace,
        ?array $info_video,
        int $imagen_respaldo_id
    ): void {
        $candidatas = [];
        $photo_url = isset($item['photoURL']) && is_string($item['photoURL']) ? $item['photoURL'] : '';

        if ($es_video) {
            if (!empty($info_video['imagen']) && is_string($info_video['imagen'])) {
                $candidatas[] = $info_video['imagen'];
            }
            if ($photo_url !== '') {
                $candidatas[] = $photo_url;
            }
        } elseif (($item['attachmentType'] ?? '') === 'album') {
            $base_album = $photo_url;
            if ($base_album === '' && !empty($item['albumPhotoURLs'][0]) && is_string($item['albumPhotoURLs'][0])) {
                $base_album = $item['albumPhotoURLs'][0];
            }
            if ($base_album !== '' && str_contains($enlace, '/posts/')) {
                $url_960 = self::buscar_imagen_album_960($enlace, $base_album);
                if ($url_960 !== '') {
                    $candidatas[] = $url_960;
                }
            }
            if ($base_album !== '') {
                $candidatas[] = $base_album;
            }
        } elseif ($photo_url !== '') {
            $candidatas[] = $photo_url;
        }

        foreach (array_values(array_unique($candidatas)) as $url_img) {
            $att_id = self::descargar_portada($url_img, $post_id, $tiempo, $titulo);
            if ($att_id > 0) {
                set_post_thumbnail($post_id, $att_id);
                return;
            }
        }

        if ($imagen_respaldo_id > 0 && wp_attachment_is_image($imagen_respaldo_id)) {
            set_post_thumbnail($post_id, $imagen_respaldo_id);
        }
    }

    private static function buscar_imagen_album_960(string $enlace_post, string $photo_url): string {
        $archivo = basename((string) wp_parse_url($photo_url, PHP_URL_PATH));
        if ($archivo === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $archivo)) {
            return '';
        }

        $html_pp = self::leer('https://www.facebook.com/plugins/post.php?href=' . rawurlencode($enlace_post) . '&show_text=false&width=500');
        if (is_wp_error($html_pp)) {
            return '';
        }

        $patron = '#"(https:(?:\\\\/|/)[^"]*' . preg_quote($archivo, '#') . '[^"]*)"#';
        if (!preg_match_all($patron, $html_pp, $m)) {
            return '';
        }

        foreach ($m[1] as $cruda) {
            if (!str_contains($cruda, '960x960')) {
                continue;
            }
            $dec = str_contains($cruda, '\\/')
                ? json_decode('"' . $cruda . '"')
                : html_entity_decode($cruda, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (is_string($dec) && self::es_url_fbcdn($dec)) {
                return $dec;
            }
        }

        return '';
    }

    private static function descargar_portada(string $url, int $post_id, int $tiempo, string $titulo): int {
        if (!self::es_url_fbcdn($url)) {
            return 0;
        }

        $res = wp_remote_get($url, [
            'timeout'             => 12,
            'redirection'         => 0,
            'reject_unsafe_urls'  => true,
            'limit_response_size' => self::MAX_BYTES_IMAGEN + 1,
            'headers'             => [
                'User-Agent' => self::CABECERAS_NAVEGADOR['User-Agent'],
                'Accept'     => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
            ],
        ]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
            return 0;
        }

        $cl = wp_remote_retrieve_header($res, 'content-length');
        if ($cl !== '' && is_numeric($cl) && (int) $cl > self::MAX_BYTES_IMAGEN) {
            return 0;
        }

        $bin = (string) wp_remote_retrieve_body($res);
        unset($res);

        $tam = strlen($bin);
        if ($tam <= 0 || $tam > self::MAX_BYTES_IMAGEN) {
            return 0;
        }

        $info = @getimagesizefromstring($bin);
        if (
            !is_array($info)
            || ($info[0] ?? 0) <= 0
            || ($info[1] ?? 0) <= 0
            || !in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        ) {
            return 0;
        }

        $uploads = wp_upload_dir();
        if (!empty($uploads['error']) || empty($uploads['basedir']) || empty($uploads['baseurl'])) {
            return 0;
        }

        $anio = wp_date('Y', $tiempo);
        $rel_dir = 'btocaralibro/' . $anio;
        $abs_dir = trailingslashit($uploads['basedir']) . $rel_dir;
        if (!wp_mkdir_p($abs_dir)) {
            return 0;
        }

        $fp = tmpfile();
        if ($fp === false) {
            return 0;
        }

        try {
            $escrito = fwrite($fp, $bin);
            unset($bin);
            if ($escrito !== $tam) {
                return 0;
            }
            fflush($fp);

            $meta_stream = stream_get_meta_data($fp);
            $tmp_uri = $meta_stream['uri'] ?? '';
            if ($tmp_uri === '') {
                return 0;
            }

            $editor = wp_get_image_editor($tmp_uri, ['mime_type' => $info['mime']]);
            if (is_wp_error($editor)) {
                return 0;
            }

            $editor->set_quality(70);
            $dim = $editor->get_size();
            if ((int) ($dim['width'] ?? 0) > 720 || (int) ($dim['height'] ?? 0) > 720) {
                $redim = $editor->resize(720, 720, false);
                if (is_wp_error($redim)) {
                    return 0;
                }
            }

            $nombre = wp_unique_filename($abs_dir, 'fb-' . $tiempo . '.jpg');
            $destino = $abs_dir . '/' . $nombre;
            $guardado = $editor->save($destino, 'image/jpeg');
            if (is_wp_error($guardado) || empty($guardado['path'])) {
                return 0;
            }

            $ruta_final = (string) $guardado['path'];
            $archivo_rel = $rel_dir . '/' . basename($ruta_final);

            $att_id = wp_insert_attachment([
                'post_mime_type' => 'image/jpeg',
                'post_title'     => wp_slash($titulo),
                'post_content'   => '',
                'post_status'    => 'inherit',
                'guid'           => trailingslashit($uploads['baseurl']) . $archivo_rel,
            ], $ruta_final, $post_id, true);

            if (is_wp_error($att_id) || !$att_id) {
                return 0;
            }

            wp_update_attachment_metadata((int) $att_id, [
                'width'  => (int) ($guardado['width'] ?? 0),
                'height' => (int) ($guardado['height'] ?? 0),
                'file'   => $archivo_rel,
            ]);

            return (int) $att_id;
        } finally {
            fclose($fp);
        }
    }
}

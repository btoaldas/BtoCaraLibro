<?php
/** Pruebas con datos inventados. Uso: wp eval-file tests/prueba.php */
use BtoCaraLibro\CaraLibro;
use BtoCaraLibro\Idioma;

$fallos = 0;
$ver = static function (string $nombre, $obtenido, $esperado) use (&$fallos): void {
    $ok = $obtenido === $esperado;
    $fallos += $ok ? 0 : 1;
    echo ($ok ? 'ok    ' : 'FALLA ') . $nombre . ($ok ? '' : ' -> ' . var_export($obtenido, true)) . "\n";
};
$privado = static function (string $metodo, ...$args) {
    $m = new ReflectionMethod(CaraLibro::class, $metodo);
    $m->setAccessible(true);
    return $m->invoke(null, ...$args);
};
$json = static fn(array $d): string => '<script type="application/json" data-x>' . json_encode($d) . '</script>';

$previo = get_option('btocaralibro');
update_option('btocaralibro', ['idioma' => 'es']);
$t = 1767225600; // 2026-01-01 00:00 UTC
$pagina = 'x "timelinePosts":' . json_encode([['createdTime' => $t, 'message' => 'Corchete ] y "comillas"'], ['createdTime' => $t + 1]]) . ',"otro":1';
$ver('lee las publicaciones', count(CaraLibro::publicaciones($pagina)), 2);
$ver('sin datos devuelve null', CaraLibro::publicaciones('<html></html>'), null);

$video = ['a' => ['publish_time' => $t, 'id' => '123', 'image' => ['uri' => 'https://x.fbcdn.net/a.jpg'], 'canonical_uri_with_fallback' => 'https://www.facebook.com/ejemplo/videos/123/']];
$ver('ubica el video por su hora', CaraLibro::videos($json($video))[$t]['id'] ?? null, '123');
$videos = CaraLibro::videos($json($video));
$ver('ubica el video por su portada', $privado('buscar_video', ['createdTime' => $t + 90, 'photoURL' => 'https://y.fbcdn.net/z/a.jpg?q=1'], $videos)['id'] ?? null, '123');
$ver('no confunde videos distintos', $privado('buscar_video', ['createdTime' => $t + 90, 'photoURL' => 'https://y.fbcdn.net/z/b.jpg'], $videos), null);
$enlace = 'https://www.facebook.com/ejemplo/posts/abc';
$ver('ubica el enlace por su hora', CaraLibro::enlaces($json(['n' => ['creation_time' => $t, 'url' => $enlace]])), [$t => $enlace]);
$ver('rechaza enlaces de otro sitio', CaraLibro::enlaces($json(['n' => ['creation_time' => $t, 'url' => 'https://malo.example/posts/abc']])), []);

$ver('solo lee facebook.com', is_wp_error(CaraLibro::leer('https://www.facebook.com.malo.example/')), true);
$ver('imagen solo de fbcdn.net', $privado('es_url_fbcdn', 'https://fbcdn.net.malo.example/a.jpg'), false);
$ver('imagen de fbcdn.net', $privado('es_url_fbcdn', 'https://scontent.x.fbcdn.net/a.jpg'), true);

$ver('título sin HTML', $privado('construir_titulo', 'Hola <img src=x onerror=alert(1)> mundo', $t, false, 'asunto'), 'Hola mundo');
$ver('título largo se corta', mb_strlen($privado('construir_titulo', str_repeat('palabra ', 40), $t, false, 'asunto')) <= 71, true);
$ver('título sin asunto usa la fecha', str_starts_with($privado('construir_titulo', '', $t, true, 'asunto'), 'Video del '), true);

$ver('fecha en español', $privado('construir_titulo', '', $t + 86400, false, 'fecha'), 'Publicación del 2 de enero de 2026');

add_shortcode('btocaralibro_prueba', static fn() => 'EJECUTADO');
$html = do_shortcode($privado('construir_contenido', '<script>x</script> [btocaralibro_prueba]'));
$ver('no ejecuta shortcodes ni HTML', str_contains($html, 'EJECUTADO') || str_contains($html, '<script>'), false);

$es = include dirname((new ReflectionClass(Idioma::class))->getFileName(), 2) . '/languages/es.php';
$en = include dirname((new ReflectionClass(Idioma::class))->getFileName(), 2) . '/languages/en.php';
$ver('español e inglés tienen las mismas claves', array_keys($es), array_keys($en));
$datos = static fn(string $x): array => preg_match_all('/\{\w+\}/', $x, $m) ? (sort($m[0]) ? $m[0] : []) : [];
$ver('y los mismos datos entre llaves', array_filter(array_keys($es), static fn($k) => $datos($es[$k]) !== $datos($en[$k])), []);
$codigo = (string) file_get_contents((new ReflectionClass(CaraLibro::class))->getFileName());
preg_match_all("/Idioma::[te]\('(\w+)'/", $codigo, $usadas);
$ver('no falta ninguna clave usada', array_values(array_diff($usadas[1], array_keys($es))), []);
update_option('btocaralibro', ['idioma' => 'en']);
$ver('fecha en inglés', $privado('construir_titulo', '', $t + 86400, false, 'fecha'), 'Post from January 2, 2026');
update_option('btocaralibro', ['idioma' => '../../wp-config']);
$ver('idioma no válido vuelve a automático', CaraLibro::opciones()['idioma'], 'auto');
$previo === false ? delete_option('btocaralibro') : update_option('btocaralibro', $previo);

echo $fallos ? "$fallos fallas\n" : "Todo correcto\n";
exit($fallos ? 1 : 0);

<?php
namespace BtoCaraLibro;

if (!defined('ABSPATH')) exit;

/**
 * Textos del plugin. Cada idioma es un archivo de languages/ (es.php, en.php…).
 * Para añadir uno basta copiar un archivo, cambiarle el nombre y traducirlo.
 */
class Idioma {

    private static array $cargados = [];

    /** @return array<string,string> código => nombre visible */
    public static function disponibles(): array {
        $idiomas = [];
        foreach (glob(self::carpeta() . '*.php') ?: [] as $archivo) {
            $codigo = basename($archivo, '.php');
            if (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $codigo)) {
                $idiomas[$codigo] = (string) (self::cargar($codigo)['idioma'] ?? $codigo);
            }
        }
        return $idiomas;
    }

    /**
     * Idioma en uso: el elegido en los ajustes o, en automático, el de WordPress
     * (el del usuario en la administración y el del sitio en la parte pública).
     */
    public static function actual(bool $del_sitio = false): string {
        $elegido = CaraLibro::opciones()['idioma'];
        if ($elegido !== 'auto') {
            return $elegido;
        }
        $local = $del_sitio ? get_locale() : determine_locale();
        foreach ([$local, strtok($local, '_')] as $codigo) {
            if (isset(self::disponibles()[$codigo])) {
                return $codigo;
            }
        }
        return 'en';
    }

    /** Texto en el idioma actual, con los datos {nombre} reemplazados. */
    public static function t(string $clave, array $datos = [], ?string $codigo = null): string {
        $codigo ??= self::actual();
        $texto = self::cargar($codigo)[$clave] ?? self::cargar('en')[$clave] ?? $clave;
        foreach ($datos as $nombre => $valor) {
            $texto = str_replace('{' . $nombre . '}', (string) $valor, $texto);
        }
        return $texto;
    }

    /** Imprime un texto escapado para HTML. */
    public static function e(string $clave, array $datos = []): void {
        echo esc_html(self::t($clave, $datos));
    }

    private static function carpeta(): string {
        return dirname(__DIR__) . '/languages/';
    }

    private static function cargar(string $codigo): array {
        if (!isset(self::$cargados[$codigo])) {
            $archivo = self::carpeta() . $codigo . '.php';
            $textos = is_file($archivo) ? include $archivo : [];
            self::$cargados[$codigo] = is_array($textos) ? $textos : [];
        }
        return self::$cargados[$codigo];
    }
}

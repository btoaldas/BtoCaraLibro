# BtoCaraLibro

Plugin de WordPress que trae las publicaciones públicas de una página de Facebook y las publica como entradas de tu sitio: texto, portada, fotos y video. Revisa la página cada cierto tiempo y no repite lo que ya trajo.

No pide claves, tokens ni cookies: lee lo mismo que ve cualquier visitante sin iniciar sesión.

[English version](README.en.md)

## Instalación

1. Descarga `btocaralibro.zip` desde [Releases](https://github.com/btoaldas/BtoCaraLibro/releases).
2. En WordPress: **Plugins > Añadir nuevo > Subir plugin**, elige el archivo y actívalo.
3. En **Ajustes > BtoCaraLibro**, escribe la página (de `https://www.facebook.com/mipagina`, solo `mipagina`), guarda y pulsa **Traer ahora**.

En WordPress en inglés los menús son **Plugins > Add New > Upload Plugin** y **Settings > BtoCaraLibro**.

Las entradas llegan como borrador hasta que elijas **Publicada**. La revisión periódica empieza apagada.

Requiere WordPress 6.0, PHP 8.0 y la extensión GD o Imagick.

## Ajustes

| Ajuste | Opciones |
|---|---|
| Revisión periódica | 30 minutos, 1, 2, 6 o 12 horas |
| Ventana hacia atrás | De 1 a 168 horas |
| Estado inicial | Borrador o publicada |
| Guardar como | Entradas o cualquier tipo de contenido público |
| Idioma | Automático (el de WordPress), español o inglés |
| Título | Primeras palabras, fecha y primeras palabras, o solo la fecha |
| Recuadro de Facebook | Mostrar u ocultar la publicación o el video dentro de la entrada |
| Imagen de respaldo | Portada cuando la publicación no trae imagen |

## Idiomas

Incluye español e inglés, tanto en los ajustes como en lo que ven los visitantes. Todos los textos están en un archivo por idioma:

- `languages/es.php`
- `languages/en.php`

Para cambiar una frase, edita el texto de la derecha. Para añadir un idioma, copia uno de los archivos con su código (por ejemplo, `fr.php` o `pt_BR.php`), tradúcelo y aparecerá solo en los ajustes. El texto de las publicaciones no se traduce. Al actualizar el plugin se reemplazan estos archivos: guarda una copia de tus cambios.

## Cómo guarda las imágenes

Los enlaces de imagen de Facebook caducan a los pocos días. Por eso se guarda una sola portada por entrada, de 720 px como máximo y sin tamaños adicionales. Las demás fotos y los videos se ven desde Facebook y no ocupan espacio en tu servidor.

## Límites

- No usa la API oficial de Meta. Si Facebook cambia sus páginas o bloquea tu servidor, deja de traer publicaciones y el motivo aparece en los ajustes.
- En cada revisión ve las 5 publicaciones más recientes.
- A veces Facebook no entrega el enlace propio de una publicación. En ese caso la entrada lleva texto y portada, y el enlace abre la página.
- Las tareas de WordPress se activan con las visitas. En un sitio con pocas, programa una llamada externa a `wp-cron.php`.
- El recuadro de Facebook carga contenido de Facebook en el navegador del visitante. Si tu sitio usa una política CSP, permite `https://www.facebook.com` en `frame-src`.

Úsalo con páginas tuyas o con permiso para republicar su contenido, y revisa las condiciones de Meta que te apliquen.

## Desarrollo

```bash
wp eval-file tests/prueba.php   # en un WordPress con el plugin activo
scripts/construir.sh            # genera dist/btocaralibro.zip
```

Al desinstalar se borran los ajustes; las entradas y sus portadas se conservan.

## Licencia

GPL-2.0-or-later. Proyecto independiente, sin relación con Meta Platforms, Inc. Facebook es una marca de Meta.

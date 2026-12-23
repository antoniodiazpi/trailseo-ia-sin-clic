=== TrailSEO IA sin clic ===
Contributors: trailseo
Tags: seo, geo, search console, ai overviews, ai mode
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later

Detecta las páginas que salen en las respuestas de IA de Google y no reciben clics, y propone qué herramienta añadir a cada una.

== Description ==

* Lee el listado de IA generativa que exportas de Search Console (Excel, CSV o ZIP). La pantalla explica cómo sacarlo.
* Separa las páginas sin clics, con CTR bajo y con pocos datos.
* Ordena por los clics que faltan respecto al CTR de referencia.
* Compara el CTR en IA por tipo de contenido.
* Propone un formato para cada página: calculadora, simulador, comparador, plantilla, buscador, datos propios o lista de comprobación.
* Prepara once textos para cada página: el encargo para mejorarla, siete guiones de vídeo, un carrusel, una publicación y un bloque de newsletter.
* Exporta el resultado en CSV.

No carga nada en la parte pública de la web.

== Servicios externos ==

Los listados que subes se analizan en tu web y no salen de ella.

Para avisarte de versiones nuevas, el plugin consulta api.github.com cuando WordPress busca actualizaciones. No envía datos de tus páginas; como en cualquier conexión, GitHub recibe la IP del servidor y la identificación que añade WordPress, que incluye la dirección de tu web.

En los formatos de vídeo aparece un enlace de afiliado a Vuela AI (vuela.ai): TrailSEO puede recibir una comisión si contratas desde él. También hay un enlace a los servicios de TrailSEO. El plugin no carga nada de esas webs ni les envía datos, y puedes ocultar los dos en la pantalla inicial.

== Créditos ==

La idea parte de un análisis publicado en LinkedIn por Álvaro Peña de Luna, basado en la función find_ai_no_click_pages de burns-gsc (burnszilla, licencia MIT). El código de este plugin es propio.

== Changelog ==

= 1.4.0 =
* Más sencillo: solo tienes que subir los listados de Search Console. Se quita la conexión con Google y se borra el permiso que hubiera guardado.
* Ayuda paso a paso para sacar los listados.
* Al desinstalar en multisitio, limpia todos los sitios.

= 1.2.0 =
* Once formatos por página, en lugar de un solo guion.
* Cada formato de vídeo abre la herramienta adecuada de Vuela AI.
* Enlace opcional a los servicios de TrailSEO.
* Avisos de versión nueva desde GitHub.

= 1.1.0 =
* Guion de vídeo para cada página y enlace opcional a Vuela AI.
* Créditos del origen de la idea.

= 1.0.0 =
* Primera versión.

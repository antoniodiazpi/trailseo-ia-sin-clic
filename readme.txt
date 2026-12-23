=== TrailSEO IA sin clic ===
Contributors: trailseo
Tags: seo, geo, search console, ai overviews, ai mode
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Detecta las páginas que salen en las respuestas de IA de Google y no reciben clics, y propone qué herramienta añadir a cada una.

== Description ==

* Lee el rendimiento en IA generativa (AI Overviews, AI Mode y Discover) desde la API de Search Console o desde un archivo exportado (CSV, ZIP o Excel).
* Separa las páginas sin clics, con CTR bajo y con pocos datos.
* Ordena por los clics que faltan respecto al CTR de referencia.
* Compara el CTR en IA por tipo de contenido.
* Propone un formato para cada página: calculadora, simulador, comparador, plantilla, buscador, datos propios o lista de comprobación.
* Prepara once textos para cada página: el encargo para mejorarla, siete guiones de vídeo, un carrusel, una publicación y un bloque de newsletter.
* Exporta el resultado en CSV.

No carga nada en la parte pública de la web.

== Servicios externos ==

Si conectas Search Console, el plugin lee en Google (www.googleapis.com) la lista de propiedades y el rendimiento de la que elijas, solo con permiso de lectura. Hay dos formas de conectar:

* En un clic: tu navegador pasa por trailseo.com y por Google (accounts.google.com). El conector de trailseo.com recibe la dirección de tu escritorio y el permiso de Google, consulta la lista de propiedades para comprobar que la web es tuya, entrega el permiso a tu web y lo borra. Después interviene cada vez que hay que renovar el acceso, más o menos cada hora de uso, y no guarda el permiso. Los datos de rendimiento van directos de Google a tu web, sin pasar por trailseo.com.
* Con tus propias credenciales de Google Cloud: todo va directo entre tu web y Google (accounts.google.com y oauth2.googleapis.com).

Si trabajas con archivos, los datos no salen de tu web.

Para avisarte de versiones nuevas, el plugin consulta api.github.com cuando WordPress busca actualizaciones. No envía datos de tus páginas; como en cualquier conexión, GitHub recibe la IP del servidor y la identificación que añade WordPress, que incluye la dirección de tu web.

En los formatos de vídeo aparece un enlace de afiliado a Vuela AI (vuela.ai): TrailSEO puede recibir una comisión si contratas desde él. También hay un enlace a los servicios de TrailSEO. El plugin no carga nada de esas webs ni les envía datos, y puedes ocultar los dos en la pestaña Conexión.

== Créditos ==

La idea parte de un análisis publicado en LinkedIn por Álvaro Peña de Luna, basado en la función find_ai_no_click_pages de burns-gsc (burnszilla, licencia MIT). El código de este plugin es propio.

== Changelog ==

= 1.3.0 =
* Conexión con Search Console en un clic, sin crear nada en Google Cloud. Las credenciales propias siguen disponibles como opción avanzada.
* Desconectar una web ya no desconecta las demás que usan la misma cuenta.
* Botón para conectar de nuevo cuando el permiso caduca.
* Propone la propiedad de dominio de tu web y reconoce los subdominios.
* Reintenta con un acceso nuevo si Google rechaza el guardado.
* Evita un error grave en servidores que desactivan set_time_limit.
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

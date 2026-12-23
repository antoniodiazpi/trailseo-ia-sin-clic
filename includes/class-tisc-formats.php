<?php
defined( 'ABSPATH' ) || exit;

/** Textos listos para usar a partir de una página: encargo de mejora, vídeos y publicaciones. */
class TISC_Formats {

	const SERVICES = 'https://trailseo.com/solicitar-propuesta/?utm_source=plugin-ia-sin-clic&utm_medium=plugin';
	const AFF      = '?aff=b4eh8q0z7i'; // Enlace de afiliado de TrailSEO. No lleva datos de la web ni del usuario.

	/** id => grupo, nombre, qué es, ruta en Vuela AI (o vacío) y qué hay que llevar allí. */
	const ALL = array(
		'mejora'       => array( 'En la página', 'Encargo para mejorar la página', 'Qué añadir, dónde y cómo comprobarlo. Para dárselo a quien lleve tu web o a un asistente de IA.', '', '' ),
		'video'        => array( 'Vídeo', 'Vídeo vertical de 30 segundos', 'Resume la página e invita a entrar.', 'herramientas/video/web-a-video-ia', 'Allí pega la dirección de la página. Usa este guion para revisar y corregir el resultado.' ),
		'short'        => array( 'Vídeo', 'Short para YouTube', 'Una sola idea, contada rápido.', 'herramientas/video/creador-shorts-youtube-ia', 'Copia el guion y pégalo allí.' ),
		'anuncio'      => array( 'Vídeo', 'Anuncio para redes', 'Problema, solución y llamada a la acción.', 'generador-de-videos-con-ia', 'Copia el guion y pégalo allí.' ),
		'presentador'  => array( 'Vídeo', 'Explicación con presentador', 'Una persona o un avatar cuenta la página a cámara.', 'herramientas/video/generador-video-ugc', 'Copia el guion y pégalo allí. Di que es un avatar si lo usas en publicidad.' ),
		'producto'     => array( 'Vídeo', 'Vídeo de producto', 'Para fichas de tienda.', 'herramientas/video/generador-videos-producto-ia', 'Copia el guion, pégalo allí y añade fotos del producto.' ),
		'inmobiliaria' => array( 'Vídeo', 'Tour de una vivienda', 'Para fichas de inmuebles.', 'herramientas/video/video-marketing-inmobiliario-ia', 'Copia el guion, pégalo allí y añade fotos del inmueble.' ),
		'alojamiento'  => array( 'Vídeo', 'Reel de un alojamiento', 'Para hoteles, casas rurales y apartamentos.', 'herramientas/video/video-imagen-ia', 'Sube allí tus fotos y usa el guion como descripción de cada plano.' ),
		'carrusel'     => array( 'Publicaciones', 'Carrusel de cinco láminas', 'Para Instagram o LinkedIn.', '', '' ),
		'publicacion'  => array( 'Publicaciones', 'Publicación para LinkedIn', 'Texto corto con el enlace al final.', '', '' ),
		'newsletter'   => array( 'Publicaciones', 'Bloque para newsletter', 'Asunto, resumen y enlace.', '', '' ),
	);

	/** Qué debe tener cada recurso propuesto. */
	const SPECS = array(
		'Calculadora de precio'     => array( 'Tres a cinco datos que el lector ya conoce, como medidas, cantidad o calidad.', 'Un rango de precio, no una cifra cerrada, con la fecha de tus tarifas.', 'Una línea que diga qué incluye y qué no.' ),
		'Simulador'                 => array( 'Los datos mínimos para calcular el caso del lector.', 'El resultado y la fórmula o norma que lo explica.', 'La fecha de los datos y un aviso de que es orientativo.' ),
		'Comparador con filtros'    => array( 'Los mismos criterios para todas las opciones.', 'Filtros por precio, zona o característica.', 'La fecha de la última revisión y cómo se eligieron las opciones.' ),
		'Plantilla descargable'     => array( 'Un archivo que se pueda editar, no solo un PDF.', 'Un ejemplo ya relleno.', 'La descarga directa, sin pedir el correo.' ),
		'Buscador o mapa'           => array( 'Filtros por zona, fecha u horario.', 'Datos comprobados, con la fecha de revisión.', 'Teléfono o enlace para confirmar.' ),
		'Datos propios'             => array( 'Una tabla o gráfico con datos tuyos.', 'De dónde salen, de qué fechas y con cuántos casos.', 'La descarga en CSV.' ),
		'Test o ejemplo interactivo' => array( 'De tres a cinco preguntas, o un ejemplo que se pueda cambiar.', 'Un resultado útil al terminar.', 'Un enlace a la herramienta o al servicio relacionado.' ),
		'Lista de comprobación'     => array( 'Los pasos en orden, con una casilla cada uno.', 'Cómo saber que cada paso está bien hecho.', 'Una versión para descargar o imprimir.' ),
		'Prediagnóstico o estimador' => array( 'Tres o cuatro preguntas sobre el caso.', 'Un resultado antes de pedir ningún dato de contacto.', 'Un botón de contacto que lleve las respuestas.' ),
		'Listado con filtros'       => array( 'Filtros u orden por lo que más busca el lector.', 'Una frase de presentación que diga qué hay.', 'Las entradas más útiles arriba.' ),
	);

	public static function show( $what ) {
		return '0' !== get_option( 'vuela' === $what ? 'tisc_vuela' : 'tisc_servicios', '1' );
	}

	public static function vuela_url( $id ) {
		return self::ALL[ $id ][3] ? 'https://vuela.ai/es/' . self::ALL[ $id ][3] . self::AFF : '';
	}

	private static function clean( $html ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** Apartados H2 con la primera frase de su primer párrafo. No ejecuta shortcodes ni bloques. */
	private static function sections( $content ) {
		$html  = preg_replace( '#<(script|style)\b.*?</\1>#is', '', strip_shortcodes( $content ) );
		$parts = preg_split( '#<h2\b[^>]*>(.*?)</h2>#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$first = function ( $chunk ) {
			preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $chunk, $m );
			foreach ( $m[1] as $p ) {
				$p = self::clean( $p );
				if ( str_word_count( remove_accents( $p ) ) >= 5 ) {
					return wp_trim_words( preg_split( '/(?<=[.!?])\s+/u', $p, 2 )[0], 22, '…' );
				}
			}
			return '';
		};
		$out = array( 'intro' => $first( $parts[0] ), 'items' => array() );
		for ( $i = 1; $i < count( $parts ) && count( $out['items'] ) < 3; $i += 2 ) {
			$h = self::clean( $parts[ $i ] );
			if ( $h && ! preg_match( '/^(faq|preguntas frecuentes|conclusi|fuentes|resumen)/iu', $h ) ) {
				$out['items'][] = array( $h, $first( $parts[ $i + 1 ] ?? '' ) );
			}
		}
		return $out;
	}

	/** @return array|WP_Error title, text y local (si se ha podido leer el contenido). */
	public static function build( $row, $id ) {
		$post = $row['post'] ? get_post( $row['post'] ) : null;
		if ( $post && ( 'publish' !== $post->post_status || $post->post_password || ! current_user_can( 'edit_post', $post->ID ) ) ) {
			return new WP_Error( 'tisc', 'Esa página ya no es pública o no tienes permiso para editarla.' );
		}
		$path  = trim( rawurldecode( (string) wp_parse_url( $row['url'], PHP_URL_PATH ) ), '/' );
		$title = $post ? self::clean( $post->post_title ) : ucfirst( str_replace( array( '-', '_' ), ' ', basename( $path ) ) );
		$title = $title ? $title : (string) wp_parse_url( $row['url'], PHP_URL_HOST );
		$s     = $post ? self::sections( $post->post_content ) : array( 'intro' => '', 'items' => array() );
		$ideas = array();
		foreach ( $s['items'] as $item ) {
			$ideas[] = $item[0] . ( $item[1] ? ': ' . $item[1] : '' );
		}
		$local = (bool) $ideas;
		while ( count( $ideas ) < 3 ) {
			$ideas[] = '[Completa: otra idea de la página]';
		}
		$l = 'mejora' === $id ? self::brief( $row, $title ) : self::lines( $id, $row, $title, $s['intro'], $ideas );
		return array( 'title' => $title, 'text' => implode( "\n", $l ), 'local' => $local );
	}

	private static function brief( $row, $title ) {
		$spec = self::SPECS[ $row['format'] ] ?? null;
		$l    = array(
			'Página: ' . $title,
			'Dirección: ' . $row['url'],
			sprintf( 'Punto de partida: %s impresiones y %s clics en las respuestas de IA de Google.', number_format_i18n( $row['impr'] ), number_format_i18n( $row['clicks'] ) ),
			'',
			'QUÉ AÑADIR',
			$row['format'] . '. ' . $row['idea'],
		);
		if ( $spec ) {
			$l[] = '';
			$l[] = 'QUÉ DEBE TENER';
			foreach ( $spec as $x ) {
				$l[] = '- ' . $x;
			}
		}
		return array_merge(
			$l,
			array(
				'',
				'DÓNDE',
				'- Arriba, antes del primer apartado. Al final no lo verá casi nadie.',
				'- El texto actual se queda. Debajo del recurso sirve para explicarlo.',
				'- Que funcione en el móvil y con el teclado.',
				'',
				'TÍTULO Y DESCRIPCIÓN',
				'- Nombra el recurso en el título y en la metadescripción, solo cuando ya esté publicado.',
				'',
				'CÓMO COMPROBARLO',
				'- Fecha del cambio: [apúntala]',
				'- Repite el análisis a las cuatro o seis semanas y compara impresiones, clics y CTR.',
				'- Si no mejora, revisa la página antes de repetir el cambio en otras.',
				'',
				'No inventes datos, precios ni opiniones de clientes. Lo que falte, pregúntalo.',
			)
		);
	}

	private static function lines( $id, $row, $title, $intro, $ideas ) {
		$context = $intro ? $intro : '[Completa: por qué le importa al lector]';
		$url     = $row['url'];
		$rules   = 'Reglas: usa solo los datos de este texto. No inventes cifras, precios ni opiniones de clientes. Completa lo que está entre corchetes.';
		$video   = function ( $kind, $scenes ) use ( $title, $url, $rules ) {
			$l = array( $kind . ' En español de España, con voz en off y subtítulos.', 'Tema: ' . $title, 'Página de origen: ' . $url );
			foreach ( $scenes as $name => $text ) {
				$l[] = '';
				$l[] = $name;
				$l   = array_merge( $l, (array) $text );
			}
			return array_merge( $l, array( '', $rules ) );
		};
		switch ( $id ) {
			case 'video':
				return $video( 'Vídeo vertical (9:16) de 30 segundos.', array(
					'0-3 s. Apertura'   => 'La duda en una frase: ' . $title,
					'3-25 s. Desarrollo' => array_merge( array( $context ), $ideas ),
					'25-30 s. Cierre'   => 'Invita a entrar en la página y di qué encontrará allí.',
				) );
			case 'short':
				return $video( 'YouTube Short vertical (9:16) de 20 segundos, con una sola idea.', array(
					'0-2 s. Gancho'     => $title,
					'2-16 s. La idea'   => $ideas[0],
					'16-20 s. Cierre'   => 'El resto está en la página. Enlace en la descripción.',
				) );
			case 'anuncio':
				return $video( 'Anuncio vertical (9:16) de 15 segundos.', array(
					'0-3 s. Problema'   => $context,
					'3-11 s. Solución'  => array( $ideas[0], $ideas[1] ),
					'11-15 s. Acción'   => '[Completa: qué tiene que hacer quien lo ve]',
				) );
			case 'presentador':
				return $video( 'Presentador a cámara, vertical (9:16), 30 segundos. Explica, no da su testimonio: no puede decir que es cliente.', array(
					'Saludo y tema'     => $title,
					'Qué cuenta'        => array_merge( array( $context ), $ideas ),
					'Despedida'         => 'Dónde ampliar la información.',
				) );
			case 'producto':
				return $video( 'Vídeo de producto de 20 segundos, vertical (9:16).', array(
					'Plano 1. El producto' => $title,
					'Plano 2. Qué resuelve' => $context,
					'Plano 3. Detalles'  => $ideas,
					'Plano 4. Compra'    => '[Completa: precio, envío y dónde comprarlo]',
				) );
			case 'inmobiliaria':
				return $video( 'Tour de una vivienda de 30 segundos, vertical (9:16).', array(
					'Plano 1. Fachada o zona' => $title,
					'Plano 2. Salón y cocina' => '[Completa: metros, luz y distribución]',
					'Plano 3. Habitaciones y baños' => '[Completa: número y estado]',
					'Plano 4. Lo mejor de la vivienda' => $ideas[0],
					'Cierre'             => '[Completa: precio, referencia y contacto]',
				) );
			case 'alojamiento':
				return $video( 'Reel de un alojamiento de 20 segundos, vertical (9:16), con fotos reales.', array(
					'Plano 1. Llegada'   => $title,
					'Plano 2. Habitación' => '[Completa: capacidad y equipamiento]',
					'Plano 3. Lo que lo hace distinto' => $ideas[0],
					'Plano 4. Alrededores' => '[Completa: qué ver cerca y a qué distancia]',
					'Cierre'             => '[Completa: cómo reservar]',
				) );
			case 'carrusel':
				return array( 'LÁMINA 1. Portada', $title, '', 'LÁMINA 2', $ideas[0], '', 'LÁMINA 3', $ideas[1], '', 'LÁMINA 4', $ideas[2], '', 'LÁMINA 5. Cierre', 'Está todo en la página: ' . $url, '', $rules );
			case 'publicacion':
				return array( $title . '.', '', $context, '', '- ' . $ideas[0], '- ' . $ideas[1], '- ' . $ideas[2], '', 'Lo tienes entero aquí:', $url, '', $rules );
			default:
				return array( 'ASUNTO', $title, '', 'TEXTO', $context, '', 'Dentro verás:', '- ' . $ideas[0], '- ' . $ideas[1], '- ' . $ideas[2], '', 'Leer la página completa: ' . $url, '', $rules );
		}
	}
}

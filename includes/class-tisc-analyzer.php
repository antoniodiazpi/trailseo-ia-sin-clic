<?php
defined( 'ABSPATH' ) || exit;

/** Cruza los datos, clasifica cada página y calcula su prioridad. */
class TISC_Analyzer {

	const MAX_LOCAL = 500;  // Páginas de este WordPress cuyo contenido se revisa.
	const MAX_ROWS  = 3000; // Páginas que se guardan por análisis.

	const TYPES = array(
		'home'        => 'Portada',
		'herramienta' => 'Herramientas y plantillas',
		'servicio'    => 'Servicios y productos',
		'ranking'     => 'Rankings y comparativas',
		'glosario'    => 'Glosario y «qué es»',
		'blog'        => 'Blog y noticias',
		'archivo'     => 'Categorías y archivos',
		'otra'        => 'Otras páginas',
	);

	const STATES = array(
		'sin_clic' => 'Sin clics',
		'ctr_bajo' => 'CTR bajo',
		'bien'     => 'Bien',
		'pocos'    => 'Pocos datos',
	);

	const PRIORITIES = array(
		'alta'  => 'Alta',
		'media' => 'Media',
		'baja'  => 'Baja',
		''      => '—',
	);

	/** Formato propuesto según lo que busca la página. Gana la primera regla que encaja. */
	const RULES = array(
		array( 'precios?|cuanto cuesta|cuanto vale|cuanto cobra|costes?|presupuestos?|tarifas?', 'Calculadora de precio', 'Que el usuario meta sus datos y vea un rango de precio para su caso.' ),
		array( 'hipotecas?|alquiler|sueldo|salario|nomina|finiquito|impuestos?|iva|irpf|calcular|ahorro|rentabilidad|consumo', 'Simulador', 'Un cálculo con las cifras del usuario. La IA da la regla general; aquí sale su resultado.' ),
		array( 'mejor|mejores|ranking|top|comparativas?|vs|alternativas?|diferencias?|best', 'Comparador con filtros', 'Tabla filtrable por precio, zona o característica, con fecha de actualización.' ),
		array( 'plantillas?|modelos?|ejemplos?|contratos?|cartas?|formularios?', 'Plantilla descargable', 'El documento listo para rellenar, con descarga directa arriba.' ),
		array( 'donde|cerca|horarios?|farmacias?|restaurantes?|agenda|eventos?|telefonos?|rutas?|pueblos?|direcciones', 'Buscador o mapa', 'Listado filtrable por zona, fecha u horario, con datos comprobados.' ),
		array( 'estadisticas?|datos|estudios?|informes?|encuestas?|evolucion', 'Datos propios', 'Una tabla o gráfico con datos tuyos y descarga en CSV.' ),
		array( 'que es|que son|significado|definicion|glosario|para que sirve|what is', 'Test o ejemplo interactivo', 'Un test corto o un ejemplo que se pueda tocar, y enlace a tu herramienta o servicio.' ),
		array( 'como|guia|pasos?|tutorial|consejos|trucos|crear|hacer|optimizar|optimizando|mejorar|how to', 'Lista de comprobación', 'Los pasos como lista marcable y descargable, no solo como texto.' ),
	);

	/**
	 * @param array      $ai      url => [clics, impresiones] en IA.
	 * @param array|null $overall url => [clics, impresiones] en total (la IA va incluida).
	 * @param array      $opts    min_impr, ref_ctr (en %, 0 = automático).
	 */
	public static function run( $ai, $overall, $opts ) {
		$min    = max( 1, (int) $opts['min_impr'] );
		$clicks = 0;
		$impr   = 0;
		$zero   = 0;
		$n_clk  = 0;
		$n_imp  = 0;
		$types  = array();
		$rows   = array();
		$warn   = array();

		$ai = array_filter( $ai, function ( $r ) { return $r[1] > 0; } );
		uasort( $ai, function ( $a, $b ) { return $b[1] <=> $a[1]; } );

		$local = 0;
		foreach ( $ai as $url => $r ) {
			$clicks += $r[0];
			$impr   += $r[1];
			$zero   += 0 === $r[0] ? 1 : 0;

			$post = null;
			if ( $local < self::MAX_LOCAL && self::is_local( $url ) ) {
				$local++;
				$id   = url_to_postid( $url );
				$post = $id ? get_post( $id ) : null;
			}
			$text = self::text( $url, $post );
			$type = self::type( $url, $text, $post );

			$types += array( $type => array( 'pages' => 0, 'zero' => 0, 'clicks' => 0, 'impr' => 0 ) );
			$types[ $type ]['pages']++;
			$types[ $type ]['zero']   += 0 === $r[0] ? 1 : 0;
			$types[ $type ]['clicks'] += $r[0];
			$types[ $type ]['impr']   += $r[1];

			$row = array(
				'url'    => $url,
				'type'   => $type,
				'clicks' => $r[0],
				'impr'   => $r[1],
				'has'    => $post ? self::interactive( $post->post_content ) : null,
				'post'   => $post ? $post->ID : 0,
				'nonai'  => null, // CTR fuera de la IA, en tanto por uno.
				'text'   => $text,
			);
			if ( isset( $overall[ $url ] ) ) {
				$nc = $overall[ $url ][0] - $r[0];
				$ni = $overall[ $url ][1] - $r[1];
				if ( $nc >= 0 && $ni > 0 && $nc <= $ni ) {
					$row['nonai'] = $nc / $ni;
					$n_clk       += $nc;
					$n_imp       += $ni;
				}
			}
			$rows[] = $row;
		}

		// CTR con el que se compara cada página.
		$ref  = null;
		$from = 'ninguno';
		if ( $opts['ref_ctr'] > 0 ) {
			$ref  = $opts['ref_ctr'] / 100;
			$from = 'manual';
		} elseif ( $clicks > 0 ) {
			$ref  = $clicks / $impr;
			$from = 'ia';
			if ( $clicks < 5 ) {
				$warn[] = 'El sitio suma menos de 5 clics desde la IA. El CTR de referencia es poco fiable: usa un periodo más largo.';
			}
		} elseif ( $n_clk > 0 ) {
			$ref    = $n_clk / $n_imp;
			$from   = 'normal';
			$warn[] = 'Ninguna página tiene clics desde la IA. Se compara con el CTR de esas mismas páginas fuera de la IA, que es solo una orientación.';
		} else {
			$warn[] = 'No hay clics con los que comparar. Las páginas van ordenadas solo por impresiones y no se asigna prioridad.';
		}

		$count = array_fill_keys( array_keys( self::STATES ), 0 );
		foreach ( $rows as &$row ) {
			$ctr         = $row['clicks'] / $row['impr'];
			$row['lost'] = null === $ref ? null : max( 0, round( $row['impr'] * $ref - $row['clicks'], 2 ) );
			if ( $row['impr'] < $min ) {
				$row['state'] = 'pocos';
			} elseif ( 0 === $row['clicks'] ) {
				$row['state'] = 'sin_clic';
			} elseif ( null !== $ref && $ctr < $ref / 2 ) {
				$row['state'] = 'ctr_bajo';
			} else {
				$row['state'] = 'bien';
			}
			$count[ $row['state'] ]++;

			$todo        = in_array( $row['state'], array( 'sin_clic', 'ctr_bajo' ), true );
			$row['prio'] = '';
			if ( $todo && null !== $row['lost'] ) {
				// Con 3 clics esperados, quedarse a cero por azar pasa solo un 5 % de las veces.
				$row['prio'] = $row['lost'] >= 3 ? 'alta' : ( $row['lost'] >= 1 ? 'media' : 'baja' );
			}
			list( $row['format'], $row['idea'] ) = $todo ? self::idea( $row ) : array( '', '' );
			unset( $row['text'] );
		}
		unset( $row );

		usort(
			$rows,
			function ( $a, $b ) {
				$x = in_array( $a['state'], array( 'sin_clic', 'ctr_bajo' ), true );
				$y = in_array( $b['state'], array( 'sin_clic', 'ctr_bajo' ), true );
				return array( $y, $b['lost'], $b['impr'] ) <=> array( $x, $a['lost'], $a['impr'] );
			}
		);

		$total = count( $rows );
		if ( $total > self::MAX_ROWS ) {
			$rows   = array_slice( $rows, 0, self::MAX_ROWS );
			$warn[] = sprintf( 'Se guardan las %s páginas más prioritarias de %s. Los totales sí cuentan todas.', number_format_i18n( self::MAX_ROWS ), number_format_i18n( $total ) );
		}
		uasort( $types, function ( $a, $b ) { return $b['clicks'] / $b['impr'] <=> $a['clicks'] / $a['impr']; } );

		return array(
			'pages'    => $total,
			'zero'     => $zero,
			'clicks'   => $clicks,
			'impr'     => $impr,
			'ref'      => $ref,
			'ref_from' => $from,
			'overall'  => null !== $overall,
			'min_impr' => $min,
			'types'    => $types,
			'count'    => $count,
			'warnings' => $warn,
			'rows'     => $rows,
		);
	}

	private static function host( $url ) {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}

	public static function is_local( $url ) {
		return self::host( $url ) === self::host( home_url() );
	}

	/** Ruta y título en minúsculas, sin acentos y con espacios, para aplicar las reglas. */
	private static function text( $url, $post ) {
		$t = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) . ' ' . ( $post ? $post->post_title : '' );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $t ) ) ) );
	}

	private static function type( $url, $text, $post ) {
		$path = strtolower( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === trim( $path, '/' ) && ! wp_parse_url( $url, PHP_URL_QUERY ) ) {
			return 'home';
		}
		if ( preg_match( '~/(category|categoria|tag|etiqueta|author|autor|page/\d+)(/|$)~', $path ) ) {
			return 'archivo';
		}
		if ( preg_match( '/\b(mejor|mejores|ranking|top \d+|comparativas?|vs|best)\b/', $text ) ) {
			return 'ranking';
		}
		if ( preg_match( '/\b(calculadoras?|simuladore?s?|comparadore?s?|generadore?s?|herramientas?|plantillas?|conversore?s?|buscadore?s?|configuradore?s?|test|tools?|calculator|templates?)\b/', $text ) ) {
			return 'herramienta';
		}
		if ( ( $post && 'product' === $post->post_type ) || preg_match( '~/(servicios?|services?|tienda|shop|productos?|products?)(/|$)~', $path ) ) {
			return 'servicio';
		}
		if ( preg_match( '/\b(glosario|diccionario|que es|que son|significado|definicion|what is)\b/', $text ) ) {
			return 'glosario';
		}
		if ( ( $post && 'post' === $post->post_type ) || preg_match( '~/(blog|noticias?|news|articulos?|20\d\d)(/|$)~', $path ) ) {
			return 'blog';
		}
		return 'otra';
	}

	/** herramienta | descarga | '' según el contenido guardado de la entrada. */
	private static function interactive( $html ) {
		if ( preg_match( '/<(input|select|canvas)\b/i', $html ) || preg_match( '/\[[\w-]*(calc|simulad|simulat|compara|quiz|configurad|generad|convers|wpdatatable|tablepress|table )/i', $html ) ) {
			return 'herramienta';
		}
		return preg_match( '/href=["\'][^"\']+\.(pdf|xlsx?|docx?|ods|odt|csv|zip)\b/i', $html ) ? 'descarga' : '';
	}

	private static function idea( $row ) {
		if ( 'herramienta' === $row['has'] ) {
			return array( 'Destacar lo que ya tiene', 'Ya incluye algo interactivo. Súbelo al principio y nómbralo en el título y la metadescripción.' );
		}
		if ( 'descarga' === $row['has'] ) {
			return array( 'Destacar la descarga', 'Ya ofrece un archivo. Ponlo arriba y anúncialo en el título.' );
		}
		if ( 'herramienta' === $row['type'] ) {
			return array( 'Revisar la herramienta', 'La URL promete una herramienta. Comprueba que se vea y funcione sin bajar de la primera pantalla.' );
		}
		if ( 'home' === $row['type'] ) {
			return array( 'Acceso a tu herramienta', 'Enlaza desde la portada la herramienta o el servicio principal, bien visible.' );
		}
		if ( 'archivo' === $row['type'] ) {
			return array( 'Listado con filtros', 'Convierte el archivo en un listado que se pueda filtrar u ordenar.' );
		}
		foreach ( self::RULES as $rule ) {
			if ( preg_match( '/\b(' . $rule[0] . ')\b/', $row['text'] ) ) {
				return array( $rule[1], $rule[2] );
			}
		}
		if ( 'servicio' === $row['type'] ) {
			return array( 'Prediagnóstico o estimador', 'Tres o cuatro preguntas que acaben en un resultado y un botón de contacto con esos datos.' );
		}
		return array( 'Revisar a mano', 'La URL no deja clara la intención. Mira qué consultas trae en el informe normal y decide.' );
	}
}

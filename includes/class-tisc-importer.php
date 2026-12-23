<?php
defined( 'ABSPATH' ) || exit;

/** Lee las exportaciones de Search Console: CSV, ZIP con CSV o Excel. */
class TISC_Importer {

	const MAX_BYTES = 31457280; // 30 MB, también ya descomprimido.

	const HEADERS = array(
		'page'   => array( 'paginas principales', 'pagina', 'paginas', 'url', 'top pages', 'page', 'pages', 'principais paginas', 'paginas mais acessadas' ),
		'clicks' => array( 'clics', 'clicks', 'cliques', 'clics totales', 'total clicks' ),
		'impr'   => array( 'impresiones', 'impressions', 'impressoes', 'impresiones totales', 'total impressions' ),
		'pos'    => array( 'posicion', 'position', 'posicao', 'posicion media', 'average position' ),
	);

	public static function clean_url( $url ) {
		$url = trim( (string) $url );
		if ( ! preg_match( '~^https?://[^\s/]+~i', $url ) ) {
			return '';
		}
		return explode( '#', $url, 2 )[0]; // Los enlaces a secciones cuentan para su página.
	}

	public static function add( &$rows, $url, $clicks, $impr ) {
		if ( ! isset( $rows[ $url ] ) ) {
			$rows[ $url ] = array( 0, 0 );
		}
		$rows[ $url ][0] += $clicks;
		$rows[ $url ][1] += $impr;
	}

	/**
	 * @return array|WP_Error rows (url => [clics, impresiones]) y has_position.
	 */
	public static function read( $path, $name ) {
		if ( filesize( $path ) > self::MAX_BYTES ) {
			return new WP_Error( 'tisc', 'El archivo supera los 30 MB.' );
		}
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'csv' === $ext ) {
			$tables = array( self::csv( (string) file_get_contents( $path ) ) );
		} elseif ( 'zip' === $ext || 'xlsx' === $ext ) {
			if ( ! class_exists( 'ZipArchive' ) ) {
				return new WP_Error( 'tisc', 'Este servidor no puede abrir ZIP ni Excel. Descomprime la exportación y sube el CSV de páginas.' );
			}
			$tables = self::zipped( $path, $ext );
			if ( is_wp_error( $tables ) ) {
				return $tables;
			}
		} else {
			return new WP_Error( 'tisc', 'Formato no admitido. Sube el CSV, el ZIP o el Excel que exporta Search Console.' );
		}

		$error = new WP_Error( 'tisc', 'No encuentro la tabla de páginas en «' . $name . '». Exporta desde la pestaña Páginas del informe.' );
		foreach ( $tables as $table ) {
			$r = self::table( $table );
			if ( is_array( $r ) ) {
				return $r;
			}
			if ( is_wp_error( $r ) ) {
				$error = $r;
			}
		}
		return $error;
	}

	private static function norm( $text ) {
		return trim( preg_replace( '/\s+/', ' ', strtolower( remove_accents( (string) $text ) ) ) );
	}

	/** @return array|WP_Error|null null si la tabla no es la de páginas. */
	private static function table( $table ) {
		foreach ( array_slice( $table, 0, 10, true ) as $i => $cells ) {
			$col  = array();
			$head = array_map( array( __CLASS__, 'norm' ), $cells );
			foreach ( self::HEADERS as $key => $names ) {
				foreach ( $head as $c => $h ) {
					if ( in_array( $h, $names, true ) ) {
						$col[ $key ] = $c;
						break;
					}
				}
			}
			if ( ! isset( $col['page'] ) ) {
				continue;
			}
			if ( ! isset( $col['clicks'], $col['impr'] ) ) {
				return new WP_Error( 'tisc', 'La tabla de páginas no trae las columnas Clics e Impresiones. Activa las dos métricas en el informe, quita la comparación de fechas y exporta otra vez.' );
			}
			$rows    = array();
			$has_pos = false;
			foreach ( array_slice( $table, $i + 1 ) as $cells ) {
				$url = self::clean_url( $cells[ $col['page'] ] ?? '' );
				if ( ! $url ) {
					continue;
				}
				self::add( $rows, $url, self::int( $cells[ $col['clicks'] ] ?? 0 ), self::int( $cells[ $col['impr'] ] ?? 0 ) );
				if ( isset( $col['pos'] ) && (float) str_replace( ',', '.', $cells[ $col['pos'] ] ?? '0' ) > 0 ) {
					$has_pos = true;
				}
			}
			if ( ! $rows ) {
				return new WP_Error( 'tisc', 'La tabla de páginas está vacía.' );
			}
			return array( 'rows' => $rows, 'has_position' => $has_pos );
		}
		return null;
	}

	private static function int( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^\d{1,3}([.,\s]\d{3})+$/', $v ) ) {
			$v = preg_replace( '/\D/', '', $v ); // Separador de miles.
		}
		return max( 0, (int) round( (float) str_replace( ',', '.', $v ) ) );
	}

	private static function csv( $text ) {
		if ( 0 === strpos( $text, "\xFF\xFE" ) || 0 === strpos( $text, "\xFE\xFF" ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-16' );
		} elseif ( ! preg_match( '//u', $text ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}
		$text  = preg_replace( '/^\x{FEFF}/u', '', $text );
		$first = strtok( $text, "\r\n" );
		$sep   = ',';
		foreach ( array( ';', "\t" ) as $s ) {
			if ( substr_count( (string) $first, $s ) > substr_count( (string) $first, $sep ) ) {
				$sep = $s;
			}
		}
		$h = fopen( 'php://temp', 'r+' );
		fwrite( $h, $text );
		rewind( $h );
		$rows = array();
		while ( false !== ( $r = fgetcsv( $h, 0, $sep, '"', '' ) ) ) {
			$rows[] = array_map( 'strval', $r );
		}
		fclose( $h );
		return $rows;
	}

	private static function zipped( $path, $ext ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'tisc', 'No se puede abrir el archivo. Puede estar dañado.' );
		}
		$size  = 0;
		$parts = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$st    = $zip->statIndex( $i );
			$want  = 'zip' === $ext
				? preg_match( '/\.csv$/i', $st['name'] )
				: preg_match( '~^xl/(sharedStrings|worksheets/sheet\d+)\.xml$~', $st['name'] );
			if ( ! $want ) {
				continue;
			}
			$size += $st['size'];
			if ( $size > self::MAX_BYTES ) {
				$zip->close();
				return new WP_Error( 'tisc', 'El contenido descomprimido supera los 30 MB.' );
			}
			$parts[ $st['name'] ] = (string) $zip->getFromIndex( $i );
		}
		$zip->close();

		if ( 'zip' === $ext ) {
			return array_map( array( __CLASS__, 'csv' ), array_values( $parts ) );
		}

		$shared = array();
		if ( isset( $parts['xl/sharedStrings.xml'] ) ) {
			$xml = simplexml_load_string( $parts['xl/sharedStrings.xml'], 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR );
			foreach ( $xml ? $xml->si : array() as $si ) {
				$shared[] = self::xml_text( $si );
			}
			unset( $parts['xl/sharedStrings.xml'] );
		}
		$tables = array();
		foreach ( $parts as $data ) {
			$xml  = simplexml_load_string( $data, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR );
			$rows = array();
			foreach ( $xml ? $xml->sheetData->row : array() as $row ) {
				$cells = array();
				$next  = 0;
				foreach ( $row->c as $c ) {
					$n = isset( $c['r'] ) ? self::column( (string) $c['r'] ) : $next;
					$t = (string) $c['t'];
					if ( 's' === $t ) {
						$cells[ $n ] = $shared[ (int) $c->v ] ?? '';
					} else {
						$cells[ $n ] = 'inlineStr' === $t ? self::xml_text( $c->is ) : (string) $c->v;
						// En Excel el punto siempre es decimal, nunca de miles.
						if ( ( '' === $t || 'n' === $t ) && false !== strpos( $cells[ $n ], '.' ) ) {
							$cells[ $n ] = number_format( (float) $cells[ $n ], 4, '.', '' );
						}
					}
					$next = $n + 1;
				}
				$rows[] = $cells;
			}
			$tables[] = $rows;
		}
		return $tables;
	}

	private static function xml_text( $node ) {
		$text = (string) $node->t;
		foreach ( $node->r as $run ) {
			$text .= (string) $run->t;
		}
		return $text;
	}

	private static function column( $ref ) {
		$n = 0;
		foreach ( str_split( preg_replace( '/[^A-Z]/', '', $ref ) ) as $ch ) {
			$n = $n * 26 + ord( $ch ) - 64;
		}
		return $n - 1;
	}
}

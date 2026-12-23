<?php
defined( 'ABSPATH' ) || exit;

class TISC_Admin {

	const SLUG     = 'tisc';
	const CAP      = 'manage_options';
	const PER_PAGE = 50;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'run_file', 'csv', 'delete', 'ctas' ) as $a ) {
			add_action( 'admin_post_tisc_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	public static function menu() {
		add_menu_page( 'IA sin clic', 'IA sin clic', self::CAP, self::SLUG, array( __CLASS__, 'page' ), 'dashicons-visibility', 81 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'tisc', TISC_URL . 'assets/admin.css', array(), TISC_VERSION );
			wp_enqueue_script( 'tisc', TISC_URL . 'assets/admin.js', array(), TISC_VERSION, true );
		}
	}

	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	private static function action_url( $action, $args = array() ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'tisc_' . $action ) + $args, admin_url( 'admin-post.php' ) ), 'tisc_' . $action );
	}

	/* ---------- Acciones ---------- */

	private static function guard( $action = null ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'No tienes permiso para hacer esto.', '', array( 'response' => 403 ) );
		}
		if ( $action ) {
			check_admin_referer( 'tisc_' . $action );
		}
	}

	private static function back( $args, $message = '', $type = 'success' ) {
		if ( is_wp_error( $message ) ) {
			$type    = 'error';
			$message = $message->get_error_message();
		}
		if ( $message ) {
			set_transient( 'tisc_notice_' . get_current_user_id(), array( $type, $message ), 60 );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function post( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function get( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function options() {
		return array(
			'min_impr' => max( 1, (int) self::post( 'min_impr' ) ),
			'ref_ctr'  => min( 100, max( 0, (float) str_replace( ',', '.', self::post( 'ref_ctr' ) ) ) ),
		);
	}

	private static function upload( $field ) {
		$f = $_FILES[ $field ] ?? null; // phpcs:ignore
		if ( ! $f || ! is_string( $f['name'] ) || UPLOAD_ERR_NO_FILE === $f['error'] ) {
			return null;
		}
		if ( UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new WP_Error( 'tisc', 'No se ha podido subir «' . sanitize_file_name( $f['name'] ) . '». Puede superar el tamaño que admite el servidor.' );
		}
		return TISC_Importer::read( $f['tmp_name'], sanitize_file_name( $f['name'] ) );
	}

	public static function do_run_file() {
		self::guard( 'run_file' );
		wp_raise_memory_limit( 'admin' );
		$ai  = self::upload( 'file_ai' );
		$all = self::upload( 'file_all' );
		if ( null === $ai ) {
			self::back( array(), 'Falta el listado de IA generativa.', 'error' );
		}
		if ( is_wp_error( $ai ) || is_wp_error( $all ) ) {
			self::back( array(), is_wp_error( $ai ) ? $ai : $all );
		}
		if ( $ai['has_position'] ) {
			self::back( array(), 'Ese archivo trae posición media, así que es el informe normal de Rendimiento. Sube en el primer campo el del informe de IA generativa. El que has subido sirve para el segundo.', 'error' );
		}
		$warnings = array();
		if ( count( $ai['rows'] ) >= 990 ) {
			$warnings[] = 'Search Console exporta como máximo 1.000 filas. Es probable que falten páginas.';
		}
		if ( $all && ! array_intersect_key( $ai['rows'], $all['rows'] ) ) {
			$warnings[] = 'Los dos archivos no comparten ninguna página. Comprueba que son del mismo sitio.';
		}
		$host = wp_parse_url( (string) array_key_first( $ai['rows'] ), PHP_URL_HOST );
		$a = TISC_Analyzer::run( $ai['rows'], $all ? $all['rows'] : null, self::options() );
		if ( ! $a['pages'] ) {
			self::back( array(), 'No hay páginas con impresiones en respuestas de IA en estos datos.', 'warning' );
		}
		$a['warnings'] = array_merge( $warnings, $a['warnings'] );
		$id            = TISC_Store::save( array( 'label' => (string) $host, 'range' => 'Archivo', 'time' => time() ) + $a );
		self::back( is_wp_error( $id ) ? array() : array( 'ver' => $id ), is_wp_error( $id ) ? $id : '' );
	}

	public static function do_delete() {
		self::guard( 'delete' );
		TISC_Store::delete( self::get( 'id' ) );
		self::back( array(), 'Análisis borrado.' );
	}

	public static function do_ctas() {
		self::guard( 'ctas' );
		update_option( 'tisc_vuela', '1' === self::post( 'vuela' ) ? '1' : '0', false );
		update_option( 'tisc_servicios', '1' === self::post( 'servicios' ) ? '1' : '0', false );
		self::back( array(), 'Guardado.' );
	}

	public static function do_csv() {
		self::guard( 'csv' );
		$a = TISC_Store::get( self::get( 'id' ) );
		if ( ! $a ) {
			self::back( array(), 'Ese análisis ya no existe.', 'error' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ia-sin-clic-' . sanitize_file_name( $a['label'] ) . '-' . wp_date( 'Y-m-d', $a['time'] ) . '.csv"' );
		$o = fopen( 'php://output', 'w' );
		fwrite( $o, "\xEF\xBB\xBF" );
		fputcsv( $o, array( 'URL', 'Tipo', 'Estado', 'Prioridad', 'Impresiones IA', 'Clics IA', 'CTR IA %', 'CTR fuera de IA %', 'Clics que faltan', 'Ya tiene', 'Formato propuesto', 'Idea' ), ';', '"', '' );
		$dec = function ( $v, $d = 2 ) { return null === $v ? '' : number_format( $v, $d, ',', '' ); };
		foreach ( $a['rows'] as $r ) {
			fputcsv(
				$o,
				array(
					$r['url'], // Siempre empieza por http, así que Excel no lo toma por fórmula.
					TISC_Analyzer::TYPES[ $r['type'] ],
					TISC_Analyzer::STATES[ $r['state'] ],
					$r['prio'] ? TISC_Analyzer::PRIORITIES[ $r['prio'] ] : '',
					$r['impr'],
					$r['clicks'],
					$dec( 100 * $r['clicks'] / $r['impr'] ),
					$dec( null === $r['nonai'] ? null : 100 * $r['nonai'] ),
					$dec( $r['lost'], 1 ),
					$r['has'],
					$r['format'],
					$r['idea'],
				),
				';',
				'"',
				''
			);
		}
		fclose( $o );
		exit;
	}

	/* ---------- Pantallas ---------- */

	private static function pct( $v, $d = 2 ) {
		return null === $v ? '—' : number_format_i18n( 100 * $v, $d ) . "\u{00A0}%";
	}

	private static function form( $action, $files = false ) {
		printf( '<form method="post" action="%s"%s>', esc_url( admin_url( 'admin-post.php' ) ), $files ? ' enctype="multipart/form-data"' : '' );
		echo '<input type="hidden" name="action" value="tisc_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'tisc_' . $action );
	}

	public static function page() {
		$ver = self::get( 'ver' );
		echo '<div class="wrap tisc"><h1>IA sin clic</h1><hr class="wp-header-end">';

		$name   = 'tisc_notice_' . get_current_user_id();
		$notice = get_transient( $name );
		if ( $notice ) {
			delete_transient( $name );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}

		if ( $ver ) {
			$a = TISC_Store::get( $ver );
			if ( ! $a ) {
				echo '<p>Ese análisis ya no existe.</p>';
			} elseif ( self::get( 'guion' ) ) {
				self::screen_content( $ver, $a, self::get( 'guion' ) );
			} else {
				self::screen_result( $ver, $a );
			}
		} else {
			self::screen_start();
		}
		echo '</div>';
	}

	private static function screen_start() {
		delete_option( 'tisc_google' ); // Permiso que guardaban las versiones con conexión a Google.
		?>
		<p class="tisc-lead">Encuentra las páginas que Google enseña en sus respuestas de IA y que no reciben clics, y qué añadir a cada una para que haya un motivo para entrar.</p>
		<div class="tisc-cols"><section class="tisc-box">
			<h2>Sube los listados</h2>
			<?php self::form( 'run_file', true ); ?>
			<p><label for="tisc-ai">1. Listado de IA generativa</label>
			<input type="file" name="file_ai" id="tisc-ai" accept=".xlsx,.csv,.zip" required>
			<span class="description">Obligatorio. Excel, CSV o ZIP, tal como lo descargas de Search Console.</span></p>
			<p><label for="tisc-all">2. Listado normal de rendimiento</label>
			<input type="file" name="file_all" id="tisc-all" accept=".xlsx,.csv,.zip">
			<span class="description">Opcional. Sirve para comparar el CTR de cada página dentro y fuera de la IA.</span></p>
			<details>
				<summary>Ajustes del cálculo</summary>
				<p><label for="tisc-min">Impresiones mínimas en IA</label>
				<input type="number" min="1" name="min_impr" id="tisc-min" value="10" class="small-text">
				<span class="description">Por debajo, la página queda como «Pocos datos».</span></p>
				<p><label for="tisc-ref">CTR de referencia (%)</label>
				<input type="text" inputmode="decimal" name="ref_ctr" id="tisc-ref" value="" class="small-text">
				<span class="description">Vacío: usa el CTR medio del sitio en IA.</span></p>
			</details>
			<?php submit_button( 'Analizar' ); ?>
			</form>
		</section><section class="tisc-box tisc-help">
			<h2>Cómo sacar los listados</h2>
			<h3>1. IA generativa</h3>
			<ol>
				<li>Abre <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a> y elige tu web.</li>
				<li>En el menú, entra en <strong>Rendimiento</strong> y abre el informe de <strong>IA generativa</strong> de la Búsqueda.</li>
				<li>Elige las fechas. Tres meses es un buen punto de partida.</li>
				<li>Encima del gráfico, deja activados <strong>Clics</strong> e <strong>Impresiones</strong>.</li>
				<li>En la tabla, abre la pestaña <strong>Páginas</strong>.</li>
				<li>Arriba a la derecha, pulsa <strong>Exportar</strong> y elige Excel.</li>
			</ol>
			<h3>2. Rendimiento normal (opcional)</h3>
			<p>Repite los pasos en <strong>Rendimiento &gt; Resultados de búsqueda</strong>, con las mismas fechas.</p>
			<h3>Si algo no sale</h3>
			<ul>
				<li><strong>No aparece el informe de IA:</strong> Google solo lo enseña si tu web tiene suficientes impresiones en sus respuestas de IA.</li>
				<li><strong>Faltan páginas:</strong> Google exporta como máximo 1.000 filas.</li>
				<li><strong>El archivo da error:</strong> súbelo sin abrirlo ni cambiarlo, y sin comparar fechas.</li>
			</ul>
			<p><a href="https://support.google.com/webmasters/answer/16984139?hl=es" target="_blank" rel="noopener">Ayuda de Google sobre este informe</a></p>
		</section></div>
		<?php
		self::saved_table();
		?>
		<details class="tisc-links" id="enlaces">
			<summary>Enlaces dentro del plugin</summary>
			<?php self::form( 'ctas' ); ?>
				<p><label><input type="checkbox" name="vuela" value="1" <?php checked( TISC_Formats::show( 'vuela' ) ); ?>> Mostrar Vuela AI en los formatos de vídeo (enlaces de afiliado de TrailSEO)</label></p>
				<p><label><input type="checkbox" name="servicios" value="1" <?php checked( TISC_Formats::show( 'servicios' ) ); ?>> Mostrar los servicios de TrailSEO</label></p>
				<p class="description">El plugin no envía datos de tu web a ninguno de los dos.</p>
				<?php submit_button( 'Guardar', 'secondary' ); ?>
			</form>
		</details>
		<?php
	}

	private static function saved_table() {
		$index = TISC_Store::index();
		if ( ! $index ) {
			return;
		}
		echo '<h2>Análisis guardados</h2><div class="tisc-scroll"><table class="widefat striped tisc-saved"><thead><tr><th>Sitio</th><th>Datos</th><th>Hecho el</th><th class="num">Páginas en IA</th><th class="num">Sin clics</th><th class="num">Prioridad alta</th><th></th></tr></thead><tbody>';
		foreach ( $index as $id => $i ) {
			printf(
				'<tr><td><a href="%s"><strong>%s</strong></a></td><td>%s</td><td>%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td><a class="tisc-del" href="%s">Borrar</a></td></tr>',
				esc_url( self::url( array( 'ver' => $id ) ) ),
				esc_html( $i['label'] ),
				esc_html( $i['range'] ),
				esc_html( wp_date( 'j M Y, H:i', $i['time'] ) ),
				esc_html( number_format_i18n( $i['pages'] ) ),
				esc_html( number_format_i18n( $i['zero'] ) ),
				esc_html( number_format_i18n( $i['high'] ) ),
				esc_url( self::action_url( 'delete', array( 'id' => $id ) ) )
			);
		}
		echo '</tbody></table></div>';
	}

	private static function services_box( $title, $text ) {
		if ( ! TISC_Formats::show( 'servicios' ) ) {
			return;
		}
		printf(
			'<div class="tisc-cta"><h3>%s</h3><p>%s</p><p><a class="button" href="%s" target="_blank" rel="noopener">Pedir propuesta a TrailSEO</a></p></div>',
			esc_html( $title ),
			esc_html( $text ),
			esc_url( TISC_Formats::SERVICES )
		);
	}

	private static function screen_content( $id, $a, $hash ) {
		$row = null;
		foreach ( $a['rows'] as $r ) {
			if ( md5( $r['url'] ) === $hash && $r['format'] ) {
				$row = $r;
				break;
			}
		}
		$f = self::get( 'formato' );
		$f = isset( TISC_Formats::ALL[ $f ] ) ? $f : 'mejora';
		$v = $row ? TISC_Formats::build( $row, $f ) : new WP_Error( 'tisc', 'Esa página no está en este análisis.' );
		printf( '<p><a href="%s">Volver al análisis</a></p>', esc_url( self::url( array( 'ver' => $id ) ) ) );
		if ( is_wp_error( $v ) ) {
			printf( '<p class="tisc-err">%s</p>', esc_html( $v->get_error_message() ) );
			return;
		}
		$groups = array();
		foreach ( TISC_Formats::ALL as $k => $x ) {
			$groups[ $x[0] ][ $k ] = $x[1];
		}
		$url = TISC_Formats::vuela_url( $f );
		?>
		<section class="tisc-box tisc-content">
			<h2><?php echo esc_html( $v['title'] ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="tisc-pick">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="ver" value="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="guion" value="<?php echo esc_attr( $hash ); ?>">
				<label for="tisc-format">Qué quieres preparar</label>
				<select name="formato" id="tisc-format">
				<?php foreach ( $groups as $g => $opts ) : ?>
					<optgroup label="<?php echo esc_attr( $g ); ?>">
					<?php foreach ( $opts as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f, $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
				</select>
				<button class="button">Preparar</button>
			</form>
			<p><?php echo esc_html( TISC_Formats::ALL[ $f ][2] . ( 'mejora' === $f || $v['local'] ? '' : ' No se han podido leer los apartados de esta página: completa los corchetes.' ) ); ?></p>
			<label for="tisc-script">Texto para copiar</label>
			<textarea id="tisc-script" rows="22" class="large-text"><?php echo esc_textarea( $v['text'] ); ?></textarea>
			<p><button type="button" class="button button-primary" data-tisc-copy="tisc-script">Copiar texto</button> <span id="tisc-copied" role="status"></span></p>
			<?php if ( $url && TISC_Formats::show( 'vuela' ) ) : ?>
			<div class="tisc-cta tisc-vuela">
				<h3>Hazlo con Vuela AI</h3>
				<p><?php echo esc_html( TISC_Formats::ALL[ $f ][4] ); ?> Crear el vídeo puede tener coste.</p>
				<p><a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="sponsored nofollow noopener noreferrer">Abrir Vuela AI (enlace de afiliado)</a></p>
				<p class="description">Si contratas desde este enlace, TrailSEO puede recibir una comisión. No se envía ningún dato de tu web.</p>
			</div>
			<?php endif; ?>
			<?php
			if ( 'mejora' === $f ) {
				self::services_box( '¿Prefieres que lo hagamos nosotros?', 'Preparamos el recurso, lo montamos en tu WordPress y comprobamos el resultado contigo.' );
			} else {
				self::services_box( '¿Te falta tiempo para la página?', 'Un vídeo o una publicación puede traer visitas. Si además quieres que la página dé un motivo para entrar desde la IA, la mejoramos contigo.' );
			}
			if ( TISC_Formats::show( 'vuela' ) || TISC_Formats::show( 'servicios' ) ) {
				printf( '<p class="description">Puedes ocultar estos enlaces en <a href="%s">la pantalla inicial</a>.</p>', esc_url( self::url() . '#enlaces' ) );
			}
			?>
		</section>
		<?php
	}

	private static function screen_result( $id, $a ) {
		$n    = 'number_format_i18n';
		$todo = $a['count']['sin_clic'] + $a['count']['ctr_bajo'];
		printf( '<p><a href="%s">Volver al inicio</a></p>', esc_url( self::url() ) );
		printf(
			'<div class="tisc-head"><div><h2>%s</h2><p>%s</p></div><a class="button button-primary" href="%s">Descargar CSV</a></div>',
			esc_html( $a['label'] ),
			esc_html( ( 'Archivo' === $a['range'] ? 'Desde archivo' : $a['range'] ) . '. Análisis del ' . wp_date( 'j M Y', $a['time'] ) . '.' ),
			esc_url( self::action_url( 'csv', array( 'id' => $id ) ) )
		);
		foreach ( $a['warnings'] as $w ) {
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $w ) );
		}

		echo '<dl class="tisc-stats">';
		foreach (
			array(
				'Páginas en respuestas de IA'  => $n( $a['pages'] ),
				'Sin ningún clic desde la IA'  => $n( $a['zero'] ) . ' (' . self::pct( $a['zero'] / $a['pages'], 1 ) . ')',
				'Impresiones en IA'            => $n( $a['impr'] ),
				'Clics desde la IA'            => $n( $a['clicks'] ),
				'CTR en IA'                    => self::pct( $a['clicks'] / $a['impr'] ),
			) as $k => $v
		) {
			printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( $k ), esc_html( $v ) );
		}
		echo '</dl>';

		echo '<h3>CTR en IA por tipo de contenido</h3><table class="widefat tisc-types"><thead><tr><th>Tipo</th><th class="num">Páginas</th><th class="num">Sin clics</th><th class="num">Impresiones</th><th class="num">Clics</th><th class="tisc-ctr">CTR</th></tr></thead><tbody>';
		$max = 0;
		foreach ( $a['types'] as $t ) {
			$max = max( $max, $t['clicks'] / $t['impr'] );
		}
		foreach ( $a['types'] as $k => $t ) {
			$ctr = $t['clicks'] / $t['impr'];
			printf(
				'<tr><td>%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td class="tisc-ctr"><span class="track"><i style="width:%d%%"></i></span>%s</td></tr>',
				esc_html( TISC_Analyzer::TYPES[ $k ] ),
				esc_html( $n( $t['pages'] ) ),
				esc_html( self::pct( $t['zero'] / $t['pages'], 0 ) ),
				esc_html( $n( $t['impr'] ) ),
				esc_html( $n( $t['clicks'] ) ),
				$max > 0 ? (int) round( 100 * $ctr / $max ) : 0,
				esc_html( self::pct( $ctr ) )
			);
		}
		echo '</tbody></table><p class="description">El tipo se deduce de la URL y, si la página es de este WordPress, de su título y contenido.</p>';

		// Filtros.
		$views  = array( '' => array( 'Por trabajar', $todo ) );
		foreach ( TISC_Analyzer::STATES as $k => $label ) {
			$views[ $k ] = array( $label, $a['count'][ $k ] );
		}
		$views['todas'] = array( 'Todas', $a['pages'] );
		$view = self::get( 'estado' );
		$view = isset( $views[ $view ] ) ? $view : '';
		echo '<h3>Páginas</h3><ul class="subsubsub">';
		$li = array();
		foreach ( $views as $k => $v ) {
			$li[] = sprintf( '<li><a href="%s"%s>%s <span class="count">(%s)</span></a>', esc_url( self::url( array( 'ver' => $id ) + ( $k ? array( 'estado' => $k ) : array() ) ) ), $k === $view ? ' class="current" aria-current="page"' : '', esc_html( $v[0] ), esc_html( $n( $v[1] ) ) );
		}
		echo implode( ' |</li>', $li ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput

		$rows = array_values(
			array_filter(
				$a['rows'],
				function ( $r ) use ( $view ) {
					return 'todas' === $view || $view === $r['state'] || ( '' === $view && in_array( $r['state'], array( 'sin_clic', 'ctr_bajo' ), true ) );
				}
			)
		);
		$last  = max( 1, (int) ceil( count( $rows ) / self::PER_PAGE ) );
		$paged = min( $last, max( 1, (int) self::get( 'paged' ) ) );

		echo '<table class="widefat striped tisc-pages"><thead><tr><th>Página</th><th>Prioridad</th><th class="num">Impr. IA</th><th class="num">Clics IA</th><th class="num">CTR IA</th>' . ( $a['overall'] ? '<th class="num">CTR fuera de IA</th>' : '' ) . '<th class="num">Clics que faltan</th><th>Qué añadir</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">No hay páginas en este grupo.</td></tr>';
		}
		foreach ( array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $r ) {
			$path = rawurldecode( (string) preg_replace( '~^https?://[^/]+~i', '', $r['url'] ) );
			$edit = $r['post'] ? get_edit_post_link( $r['post'] ) : '';
			printf(
				'<tr><td class="page"><a href="%s" target="_blank" rel="noopener">%s</a><small>%s · %s%s</small></td><td>%s</td><td class="num" data-l="Impr. IA">%s</td><td class="num" data-l="Clics">%s</td><td class="num" data-l="CTR">%s</td>%s<td class="num" data-l="Faltan">%s</td><td class="idea">%s</td></tr>',
				esc_url( $r['url'] ),
				esc_html( '' === $path ? '/' : $path ),
				esc_html( TISC_Analyzer::TYPES[ $r['type'] ] ),
				esc_html( TISC_Analyzer::STATES[ $r['state'] ] ),
				$edit ? ' · <a href="' . esc_url( $edit ) . '">Editar</a>' : '',
				$r['prio'] ? '<span class="tisc-p ' . esc_attr( $r['prio'] ) . '">' . esc_html( TISC_Analyzer::PRIORITIES[ $r['prio'] ] ) . '</span>' : '—',
				esc_html( $n( $r['impr'] ) ),
				esc_html( $n( $r['clicks'] ) ),
				esc_html( self::pct( $r['clicks'] / $r['impr'] ) ),
				$a['overall'] ? '<td class="num" data-l="CTR fuera de IA">' . esc_html( self::pct( $r['nonai'] ) ) . '</td>' : '',
				null === $r['lost'] ? '—' : esc_html( $n( $r['lost'], 1 ) ),
				$r['format'] ? '<strong>' . esc_html( $r['format'] ) . '</strong> ' . esc_html( $r['idea'] ) . ' <a class="tisc-video-link" href="' . esc_url( self::url( array( 'ver' => $id, 'guion' => md5( $r['url'] ) ) ) ) . '">Preparar contenido</a>' : '—'
			);
		}
		echo '</tbody></table>';

		if ( $last > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( array( 'ver' => $id ) + ( $view ? array( 'estado' => $view ) : array() ) ) ),
						'format'  => '',
						'total'   => $last,
						'current' => $paged,
					)
				)
			) . '</div></div>';
		}

		if ( $todo ) {
			echo '<div class="tisc-result-cta">';
			self::services_box( '¿No sabes por dónde empezar?', 'Revisamos esta lista contigo, elegimos las páginas que merecen el trabajo y hacemos los cambios.' );
			echo '</div>';
		}

		$from = array(
			'manual'  => 'el CTR que fijaste',
			'ia'      => 'el CTR medio del sitio en IA',
			'normal'  => 'el CTR de estas páginas fuera de la IA',
			'ninguno' => '',
		);
		echo '<details class="tisc-how"><summary>Cómo se calcula</summary><ul>';
		if ( null !== $a['ref'] ) {
			printf( '<li><strong>Clics que faltan:</strong> impresiones de la página × %s (%s), menos los clics que ya tiene. Es una comparación, no una previsión.</li>', esc_html( $from[ $a['ref_from'] ] ), esc_html( self::pct( $a['ref'] ) ) );
		}
		printf( '<li><strong>Prioridad:</strong> alta si faltan 3 clics o más, media desde 1 y baja por debajo.</li><li><strong>CTR bajo:</strong> la página tiene clics, pero menos de la mitad de la referencia. <strong>Pocos datos:</strong> menos de %s impresiones.</li>', esc_html( $n( $a['min_impr'] ) ) );
		echo '<li>Las propuestas salen de reglas sobre la URL y el título. Son un punto de partida, no un diagnóstico.</li><li>Google no da consultas ni posición para la IA, y una impresión no equivale a una cita en el texto de la respuesta.</li></ul></details>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TISC_Admin {

	const SLUG     = 'tisc';
	const CAP      = 'manage_options';
	const PER_PAGE = 50;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'client', 'connect', 'disconnect', 'oauth', 'run_api', 'run_file', 'csv', 'delete', 'ctas' ) as $a ) {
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

	public static function do_client() {
		self::guard( 'client' );
		$id     = self::post( 'client_id' );
		$secret = self::post( 'client_secret' );
		if ( ! preg_match( '/\.apps\.googleusercontent\.com$/', $id ) ) {
			self::back( array( 'tab' => 'conexion' ), 'El ID de cliente debe acabar en .apps.googleusercontent.com.', 'error' );
		}
		if ( ! $secret && ( ! TISC_Google::has_client() || TISC_Google::settings()['client_id'] !== $id ) ) {
			self::back( array( 'tab' => 'conexion' ), 'Falta el secreto de ese cliente.', 'error' );
		}
		TISC_Google::save_client( $id, $secret );
		self::back( array( 'tab' => 'conexion' ), 'Credenciales guardadas. Ya puedes conectar.' );
	}

	public static function do_connect() {
		self::guard( 'connect' );
		$mode = 'propio' === self::get( 'modo' ) ? 'propio' : 'trailseo';
		if ( 'propio' === $mode && ! TISC_Google::has_client() ) {
			self::back( array( 'tab' => 'conexion' ), 'Guarda antes el ID y el secreto de cliente.', 'error' );
		}
		if ( 'trailseo' === $mode && ! TISC_Google::connector_ready() ) {
			self::back( array( 'tab' => 'conexion' ), 'La conexión en un clic no está disponible ahora mismo. Prueba más tarde, sube un archivo exportado o usa tus propias credenciales.', 'error' );
		}
		wp_redirect( TISC_Google::auth_url( $mode ) ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/** Vuelta de Google. La protege el parámetro state, no un nonce. */
	public static function do_oauth() {
		self::guard();
		if ( self::get( 'error' ) || ! self::get( 'code' ) ) {
			self::back( array( 'tab' => 'conexion' ), 'No se ha completado la conexión con Google.', 'error' );
		}
		$r = TISC_Google::finish_auth( self::get( 'code' ), self::get( 'state' ) );
		self::back( is_wp_error( $r ) ? array( 'tab' => 'conexion' ) : array(), is_wp_error( $r ) ? $r : 'Search Console conectado. Ya puedes analizar.' );
	}

	public static function do_disconnect() {
		self::guard( 'disconnect' );
		TISC_Google::disconnect();
		self::back( array( 'tab' => 'conexion' ), 'Search Console desconectado de esta web. Para retirar también el permiso en Google, hazlo en myaccount.google.com/connections: dejarán de funcionar todas las webs que usen la misma app.' );
	}

	private static function options() {
		return array(
			'min_impr' => max( 1, (int) self::post( 'min_impr' ) ),
			'ref_ctr'  => min( 100, max( 0, (float) str_replace( ',', '.', self::post( 'ref_ctr' ) ) ) ),
		);
	}

	private static function finish( $ai, $overall, $meta, $warnings ) {
		$a = TISC_Analyzer::run( $ai, $overall, self::options() );
		if ( ! $a['pages'] ) {
			self::back( array(), 'No hay páginas con impresiones en respuestas de IA en estos datos.', 'warning' );
		}
		$a['warnings'] = array_merge( $warnings, $a['warnings'] );
		$id            = TISC_Store::save( $meta + array( 'time' => time() ) + $a );
		self::back( is_wp_error( $id ) ? array() : array( 'ver' => $id ), is_wp_error( $id ) ? $id : '' );
	}

	public static function do_run_api() {
		self::guard( 'run_api' );
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) { // Algunos servidores la desactivan.
			set_time_limit( 300 );
		}
		$site  = self::post( 'site' );
		$sites = TISC_Google::sites();
		if ( is_wp_error( $sites ) ) {
			self::back( array(), $sites );
		}
		if ( ! in_array( $site, $sites, true ) ) {
			self::back( array(), 'Elige una propiedad de la lista.', 'error' );
		}
		$type               = 'discover' === self::post( 'type' ) ? 'discover' : 'web';
		list( $start, $end ) = TISC_Google::window( (int) self::post( 'days' ) );

		$ai = TISC_Google::pages( $site, $start, $end, $type, 'generativeAi' );
		if ( is_wp_error( $ai ) ) {
			self::back( array(), $ai );
		}
		$warnings = array();
		if ( ! $ai[1] ) {
			$warnings[] = 'La propiedad tiene más páginas de las que se leen en un análisis (100.000). Faltan las que menos clics tienen.';
		}
		$overall = $ai[0] ? TISC_Google::pages( $site, $start, $end, $type, 'overall', $ai[0] ) : null;
		if ( is_wp_error( $overall ) ) {
			$warnings[] = 'No se han podido leer los datos generales, así que falta el CTR fuera de la IA. ' . $overall->get_error_message();
			$overall    = null;
		}
		self::finish(
			$ai[0],
			$overall ? $overall[0] : null,
			array(
				'label' => preg_replace( '~^sc-domain:|^https?://|/$~', '', $site ) . ( 'discover' === $type ? ' (Discover)' : '' ),
				'range' => wp_date( 'j M Y', strtotime( $start . ' 12:00 UTC' ) ) . ' – ' . wp_date( 'j M Y', strtotime( $end . ' 12:00 UTC' ) ),
			),
			$warnings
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
			self::back( array(), 'Falta el archivo del informe de IA generativa.', 'error' );
		}
		if ( is_wp_error( $ai ) || is_wp_error( $all ) ) {
			self::back( array(), is_wp_error( $ai ) ? $ai : $all );
		}
		if ( $ai['has_position'] ) {
			self::back( array(), 'Ese archivo trae posición media, así que es el informe normal de Rendimiento. Los datos de IA están en Rendimiento > Resultados de búsqueda > IA generativa. El que has subido sirve para el segundo campo.', 'error' );
		}
		$warnings = array();
		if ( count( $ai['rows'] ) >= 990 ) {
			$warnings[] = 'Search Console exporta como máximo 1.000 filas. Es probable que falten páginas: conecta la API para verlas todas.';
		}
		if ( $all && ! array_intersect_key( $ai['rows'], $all['rows'] ) ) {
			$warnings[] = 'Los dos archivos no comparten ninguna página. Comprueba que son del mismo sitio.';
		}
		$host = wp_parse_url( (string) array_key_first( $ai['rows'] ), PHP_URL_HOST );
		self::finish(
			$ai['rows'],
			$all ? $all['rows'] : null,
			array( 'label' => (string) $host, 'range' => 'Archivo' ),
			$warnings
		);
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
		self::back( array( 'tab' => 'conexion' ), 'Guardado.' );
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
		$tab = self::get( 'tab' );
		$ver = self::get( 'ver' );
		echo '<div class="wrap tisc"><h1>IA sin clic</h1><hr class="wp-header-end">';

		$name   = 'tisc_notice_' . get_current_user_id();
		$notice = get_transient( $name );
		if ( $notice ) {
			delete_transient( $name );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}

		echo '<nav class="nav-tab-wrapper">';
		foreach ( array( '' => 'Análisis', 'conexion' => 'Conexión' ) as $k => $label ) {
			$on = ( 'conexion' === $tab ? 'conexion' : '' ) === $k;
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( self::url( $k ? array( 'tab' => $k ) : array() ) ), $on ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';

		if ( 'conexion' === $tab ) {
			self::screen_connection();
		} elseif ( $ver ) {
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

	private static function connect_button( $label = 'Conectar con Google' ) {
		printf(
			'<p><a class="button button-primary button-hero" href="%s">%s</a></p><p class="description">Eliges tu cuenta en Google, aceptas y vuelves aquí. Solo lectura. El permiso pasa por trailseo.com, que no lo guarda, y queda cifrado en tu web.</p>',
			esc_url( self::action_url( 'connect' ) ),
			esc_html( $label )
		);
	}

	private static function common_fields( $p ) {
		?>
		<details>
			<summary>Ajustes del cálculo</summary>
			<p><label for="<?php echo esc_attr( $p ); ?>-min">Impresiones mínimas en IA</label>
			<input type="number" min="1" name="min_impr" id="<?php echo esc_attr( $p ); ?>-min" value="10" class="small-text">
			<span class="description">Por debajo, la página queda como «Pocos datos».</span></p>
			<p><label for="<?php echo esc_attr( $p ); ?>-ref">CTR de referencia (%)</label>
			<input type="text" inputmode="decimal" name="ref_ctr" id="<?php echo esc_attr( $p ); ?>-ref" value="" class="small-text">
			<span class="description">Vacío: usa el CTR medio del sitio en IA.</span></p>
		</details>
		<?php
	}

	private static function screen_start() {
		echo '<p class="tisc-lead">Encuentra las páginas que Google enseña en sus respuestas de IA y que no reciben clics, y qué añadir a cada una para que haya un motivo para entrar.</p>';
		echo '<div class="tisc-cols"><section class="tisc-box"><h2>Desde Search Console</h2>';
		if ( ! TISC_Google::is_connected() ) {
			echo '<p>Lee todas las páginas, sin el tope de 1.000 filas, y añade el CTR fuera de la IA.</p>';
			self::connect_button();
		} else {
			$sites = TISC_Google::sites();
			if ( is_wp_error( $sites ) ) {
				printf( '<p class="tisc-err">%s</p>', esc_html( $sites->get_error_message() ) );
				if ( 'tisc_grant' === $sites->get_error_code() && 'trailseo' === TISC_Google::settings()['mode'] ) {
					self::connect_button( 'Conectar de nuevo' );
				} else {
					printf( '<p><a class="button" href="%s">Revisar la conexión</a></p>', esc_url( self::url( array( 'tab' => 'conexion' ) ) ) );
				}
			} elseif ( ! $sites ) {
				echo '<p>La cuenta conectada no tiene propiedades verificadas.</p>';
			} else {
				self::form( 'run_api' );
				echo '<p><label for="tisc-site">Propiedad</label><select name="site" id="tisc-site">';
				$mine = TISC_Google::own_site( $sites );
				foreach ( $sites as $s ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $s ), selected( $mine, $s, false ), esc_html( $s ) );
				}
				echo '</select></p>';
				?>
				<p><label for="tisc-days">Periodo</label><select name="days" id="tisc-days">
					<option value="28">Últimos 28 días</option>
					<option value="90" selected>Últimos 90 días</option>
					<option value="0">Todo (desde el 18 de mayo de 2026)</option>
				</select></p>
				<p><label for="tisc-type">Superficie</label><select name="type" id="tisc-type">
					<option value="web">Búsqueda (AI Overviews y AI Mode)</option>
					<option value="discover">Discover</option>
				</select></p>
				<?php
				self::common_fields( 'api' );
				submit_button( 'Analizar propiedad' );
				echo '</form>';
			}
		}
		echo '</section><section class="tisc-box"><h2>Con un archivo exportado</h2>';
		self::form( 'run_file', true );
		?>
			<p><label for="tisc-ai">Informe de IA generativa (obligatorio)</label>
			<input type="file" name="file_ai" id="tisc-ai" accept=".csv,.zip,.xlsx" required>
			<span class="description">En Search Console: Rendimiento &gt; Resultados de búsqueda &gt; IA generativa, con Clics e Impresiones activados. Pulsa Exportar.</span></p>
			<p><label for="tisc-all">Informe normal de Rendimiento (opcional)</label>
			<input type="file" name="file_all" id="tisc-all" accept=".csv,.zip,.xlsx">
			<span class="description">Mismas fechas. Añade el CTR de cada página fuera de la IA.</span></p>
		<?php
		self::common_fields( 'file' );
		submit_button( 'Analizar archivo' );
		echo '</form></section></div>';

		$index = TISC_Store::index();
		if ( ! $index ) {
			return;
		}
		echo '<h2>Análisis guardados</h2><table class="widefat striped tisc-saved"><thead><tr><th>Sitio</th><th>Datos</th><th>Hecho el</th><th class="num">Páginas en IA</th><th class="num">Sin clics</th><th class="num">Prioridad alta</th><th></th></tr></thead><tbody>';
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
		echo '</tbody></table>';
	}

	private static function screen_connection() {
		$s   = TISC_Google::settings();
		$on  = TISC_Google::is_connected();
		$own = $on && 'propio' === $s['mode'];
		echo '<div class="tisc-cols"><section class="tisc-box"><h2>Search Console</h2>';
		if ( $on ) {
			printf(
				'<p>Conectado%s, solo con permiso de lectura.</p><p><a class="button" href="%s">Conectar de nuevo o cambiar de cuenta</a> <a class="button" href="%s">Desconectar</a></p>',
				$own ? ' con tus credenciales' : '',
				esc_url( self::action_url( 'connect', $own ? array( 'modo' => 'propio' ) : array() ) ),
				esc_url( self::action_url( 'disconnect' ) )
			);
		} else {
			self::connect_button();
		}
		?>
		</section><section class="tisc-box">
			<h2>Enlaces dentro del plugin</h2>
			<?php self::form( 'ctas' ); ?>
				<p><label class="tisc-check"><input type="checkbox" name="vuela" value="1" <?php checked( TISC_Formats::show( 'vuela' ) ); ?>> Mostrar Vuela AI en los formatos de vídeo</label>
				<span class="description">Son enlaces de afiliado de TrailSEO.</span></p>
				<p><label class="tisc-check"><input type="checkbox" name="servicios" value="1" <?php checked( TISC_Formats::show( 'servicios' ) ); ?>> Mostrar los servicios de TrailSEO</label></p>
				<p class="description">El plugin no envía datos de tu web a ninguno de los dos.</p>
				<?php submit_button( 'Guardar', 'secondary' ); ?>
			</form>
		</section></div>
		<details class="tisc-own"<?php echo $own || TISC_Google::has_client() ? ' open' : ''; ?>><summary>Avanzado: usar tus propias credenciales de Google Cloud</summary>
		<p>Con esta opción el permiso no pasa por trailseo.com. Lleva unos minutos y no hace falta si has conectado con el botón.</p>
		<div class="tisc-cols"><section class="tisc-box">
			<h2>1. Crea el acceso en Google Cloud</h2>
			<ol>
				<li>En <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud</a>, crea un proyecto y activa la <strong>Google Search Console API</strong>.</li>
				<li>Configura la pantalla de consentimiento como <strong>Externa</strong> y publica la app. Si la dejas en pruebas, tendrás que reconectar cada 7 días.</li>
				<li>Crea una credencial <strong>ID de cliente de OAuth</strong> de tipo <strong>Aplicación web</strong>.</li>
				<li>En «URI de redireccionamiento autorizados», pega esta dirección:
				<input type="text" readonly class="large-text code" onfocus="this.select()" aria-label="URI de redirección" value="<?php echo esc_attr( TISC_Google::redirect_uri() ); ?>"></li>
			</ol>
			<p class="description">El mismo cliente vale para todas tus webs: añade la URI de cada una. Al conectar, Google avisará de que la app no está verificada; es la tuya, así que puedes continuar.</p>
		</section><section class="tisc-box">
			<h2>2. Guarda las credenciales y conecta</h2>
			<?php self::form( 'client' ); ?>
				<p><label for="tisc-cid">ID de cliente</label><input type="text" name="client_id" id="tisc-cid" class="large-text code" required value="<?php echo esc_attr( $s['client_id'] ); ?>"></p>
				<p><label for="tisc-sec">Secreto de cliente</label><input type="password" name="client_secret" id="tisc-sec" class="large-text code" autocomplete="new-password" placeholder="<?php echo $s['secret'] ? 'Guardado. Escribe solo si lo cambias' : ''; ?>">
				<span class="description">Se guarda cifrado con las claves de tu wp-config.php.</span></p>
				<?php submit_button( 'Guardar credenciales', TISC_Google::has_client() ? 'secondary' : 'primary' ); ?>
			</form>
			<?php
			if ( TISC_Google::has_client() && ! $own ) {
				printf( '<p><a class="button" href="%s">Conectar con estas credenciales</a></p>', esc_url( self::action_url( 'connect', array( 'modo' => 'propio' ) ) ) );
			}
			?>
		</section></div></details>
		<?php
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
				printf( '<p class="description">Puedes ocultar estos enlaces en <a href="%s">Conexión</a>.</p>', esc_url( self::url( array( 'tab' => 'conexion' ) ) ) );
			}
			?>
		</section>
		<?php
	}

	private static function screen_result( $id, $a ) {
		$n    = 'number_format_i18n';
		$todo = $a['count']['sin_clic'] + $a['count']['ctr_bajo'];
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

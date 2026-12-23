<?php
defined( 'ABSPATH' ) || exit;

/** Conexión OAuth con Google y lectura de la API de Search Console. */
class TISC_Google {

	const OPTION     = 'tisc_google';
	const SCOPE      = 'https://www.googleapis.com/auth/webmasters.readonly';
	const API        = 'https://www.googleapis.com/webmasters/v3/';
	const AI_START   = '2026-05-18'; // Primer día con datos de IA generativa en Google.
	const PAGE_SIZE  = 25000;
	const MAX_PAGES  = 4;

	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=tisc_oauth' );
	}

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'tisc', true );
	}

	private static function encrypt( $text ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key() ) );
	}

	private static function decrypt( $data ) {
		$raw = base64_decode( (string) $data, true );
		if ( ! $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$text  = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
		return false === $text ? '' : $text;
	}

	public static function settings() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), array( 'client_id' => '', 'secret' => '', 'refresh' => '' ) );
	}

	public static function has_client() {
		$s = self::settings();
		return $s['client_id'] && $s['secret'];
	}

	public static function is_connected() {
		return self::has_client() && self::settings()['refresh'];
	}

	public static function save_client( $id, $secret ) {
		$s = self::settings();
		if ( $id !== $s['client_id'] || '' !== $secret ) {
			$s['refresh'] = '';
			self::forget_cache();
		}
		$s['client_id'] = $id;
		if ( '' !== $secret ) {
			$s['secret'] = self::encrypt( $secret );
		}
		update_option( self::OPTION, $s, false );
	}

	private static function forget_cache() {
		delete_transient( 'tisc_token' );
		delete_transient( 'tisc_sites' );
	}

	public static function auth_url() {
		$state = wp_generate_password( 32, false );
		set_transient( 'tisc_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
			array(
				'client_id'     => self::settings()['client_id'],
				'redirect_uri'  => self::redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPE,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			),
			'',
			'&'
		);
	}

	/** Cambia el código de vuelta de Google por el permiso permanente. */
	public static function finish_auth( $code, $state ) {
		$name     = 'tisc_state_' . get_current_user_id();
		$expected = get_transient( $name );
		delete_transient( $name );
		if ( ! $expected || ! hash_equals( $expected, $state ) ) {
			return new WP_Error( 'tisc', 'La conexión ha caducado o no salió de esta página. Pulsa Conectar otra vez.' );
		}
		$s    = self::settings();
		$data = self::token_request(
			array(
				'code'         => $code,
				'grant_type'   => 'authorization_code',
				'redirect_uri' => self::redirect_uri(),
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['refresh_token'] ) ) {
			return new WP_Error( 'tisc', 'Google no ha dado permiso permanente. Quita el acceso de la app en tu cuenta de Google y conecta de nuevo.' );
		}
		if ( isset( $data['scope'] ) && false === strpos( $data['scope'], 'webmasters' ) ) {
			return new WP_Error( 'tisc', 'Falta el permiso de Search Console. Conecta otra vez y marca la casilla que lo pide.' );
		}
		$s['refresh'] = self::encrypt( $data['refresh_token'] );
		update_option( self::OPTION, $s, false );
		self::forget_cache();
		self::cache_token( $data );
		return true;
	}

	public static function disconnect() {
		$s       = self::settings();
		$refresh = self::decrypt( $s['refresh'] );
		if ( $refresh ) {
			wp_remote_post( 'https://oauth2.googleapis.com/revoke', array( 'body' => array( 'token' => $refresh ), 'timeout' => 10 ) );
		}
		$s['refresh'] = '';
		update_option( self::OPTION, $s, false );
		self::forget_cache();
	}

	private static function cache_token( $data ) {
		if ( ! empty( $data['access_token'] ) ) {
			set_transient( 'tisc_token', self::encrypt( $data['access_token'] ), max( 60, (int) ( $data['expires_in'] ?? 3600 ) - 120 ) );
		}
	}

	private static function token_request( $body ) {
		$s      = self::settings();
		$secret = self::decrypt( $s['secret'] );
		if ( ! $secret ) {
			return new WP_Error( 'tisc', 'No se puede leer el secreto guardado (suele pasar al cambiar las claves de wp-config.php). Vuelve a guardarlo en Conexión.' );
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 20,
				'body'    => $body + array( 'client_id' => $s['client_id'], 'client_secret' => $secret ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $res ) || ! is_array( $data ) ) {
			$err = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : 'sin detalle';
			if ( 'invalid_grant' === $err ) {
				return new WP_Error( 'tisc', 'El permiso de Google ha caducado. Conecta de nuevo. Si te pasa cada 7 días, la app de Google Cloud sigue «En pruebas»: publícala.' );
			}
			return new WP_Error( 'tisc', 'Google ha rechazado la conexión: ' . $err . '. Revisa el ID, el secreto y la URI de redirección.' );
		}
		return $data;
	}

	private static function access_token() {
		$token = self::decrypt( get_transient( 'tisc_token' ) );
		if ( $token ) {
			return $token;
		}
		$refresh = self::decrypt( self::settings()['refresh'] );
		if ( ! $refresh ) {
			return new WP_Error( 'tisc', 'Search Console no está conectado.' );
		}
		$data = self::token_request( array( 'grant_type' => 'refresh_token', 'refresh_token' => $refresh ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		self::cache_token( $data );
		return $data['access_token'] ?? new WP_Error( 'tisc', 'Google no ha devuelto un token válido.' );
	}

	private static function call( $path, $body = null ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => null === $body ? 'GET' : 'POST',
			'timeout' => 45,
			'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code ) {
			if ( 401 === $code ) {
				delete_transient( 'tisc_token' );
			}
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'sin detalle';
			return new WP_Error( 'tisc', sprintf( 'Search Console ha respondido con error %d: %s', $code, $msg ) );
		}
		return is_array( $data ) ? $data : array();
	}

	/** Propiedades verificadas a las que llega la cuenta conectada. */
	public static function sites() {
		$sites = get_transient( 'tisc_sites' );
		if ( is_array( $sites ) ) {
			return $sites;
		}
		$data = self::call( 'sites' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$sites = array();
		foreach ( $data['siteEntry'] ?? array() as $e ) {
			if ( 'siteUnverifiedUser' !== ( $e['permissionLevel'] ?? '' ) && ! empty( $e['siteUrl'] ) ) {
				$sites[] = $e['siteUrl'];
			}
		}
		sort( $sites );
		set_transient( 'tisc_sites', $sites, 10 * MINUTE_IN_SECONDS );
		return $sites;
	}

	/** Fechas del periodo. Los datos definitivos de Google llegan con unos tres días de retraso. */
	public static function window( $days ) {
		$end   = new DateTimeImmutable( '-3 days', new DateTimeZone( 'America/Los_Angeles' ) );
		$start = $days > 0 ? $end->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ) : self::AI_START;
		return array( max( $start, self::AI_START ), $end->format( 'Y-m-d' ) );
	}

	/**
	 * Filas por página.
	 *
	 * @param string     $scope generativeAi | overall.
	 * @param array|null $only  Si se pasa, solo se guardan las URL que sean clave de este array.
	 * @return array|WP_Error [ filas, completo ]
	 */
	public static function pages( $site, $start, $end, $type, $scope, $only = null ) {
		$rows = array();
		for ( $i = 0; $i < self::MAX_PAGES; $i++ ) {
			$data = self::call(
				'sites/' . rawurlencode( $site ) . '/searchAnalytics/query',
				array(
					'startDate'       => $start,
					'endDate'         => $end,
					'type'            => $type,
					'scope'           => $scope,
					'dimensions'      => array( 'page' ),
					'aggregationType' => 'byPage',
					'rowLimit'        => self::PAGE_SIZE,
					'startRow'        => $i * self::PAGE_SIZE,
				)
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$batch = $data['rows'] ?? array();
			foreach ( $batch as $r ) {
				$url = TISC_Importer::clean_url( $r['keys'][0] ?? '' );
				if ( ! $url || ( null !== $only && ! isset( $only[ $url ] ) ) ) {
					continue;
				}
				TISC_Importer::add( $rows, $url, (int) $r['clicks'], (int) $r['impressions'] );
			}
			if ( count( $batch ) < self::PAGE_SIZE ) {
				return array( $rows, true );
			}
		}
		return array( $rows, false );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/** Avisa en Plugins cuando hay una versión nueva en GitHub. */
class TISC_Updater {

	const REPO  = 'antoniodiazpi/trailseo-ia-sin-clic';
	const SLUG  = 'trailseo-ia-sin-clic';
	const ASSET = 'trailseo-ia-sin-clic.zip';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
	}

	/** Última versión publicada, o null. Se consulta como mucho cada seis horas. */
	private static function latest() {
		$cached = get_site_transient( 'tisc_release' );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$out = array();
		$res = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/releases/latest', array( 'timeout' => 8, 'headers' => array( 'Accept' => 'application/vnd.github+json' ) ) );
		if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
			$r       = json_decode( wp_remote_retrieve_body( $res ), true );
			$version = ltrim( (string) ( $r['tag_name'] ?? '' ), 'vV' );
			foreach ( (array) ( $r['assets'] ?? array() ) as $a ) {
				$url = (string) ( $a['browser_download_url'] ?? '' );
				if ( self::ASSET === ( $a['name'] ?? '' ) && preg_match( '/^\d+(\.\d+)+$/', $version ) && 0 === strpos( $url, 'https://github.com/' . self::REPO . '/releases/download/' ) ) {
					$out = array( 'version' => $version, 'package' => $url, 'notes' => (string) ( $r['body'] ?? '' ) );
				}
			}
		}
		set_site_transient( 'tisc_release', $out, $out ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $out ? $out : null;
	}

	public static function check( $update, $data, $file ) {
		if ( plugin_basename( TISC_FILE ) !== $file ) {
			return $update;
		}
		$r = self::latest();
		return $r ? array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'version'      => $r['version'],
			'url'          => $data['PluginURI'],
			'package'      => $r['package'],
			'requires_php' => $data['RequiresPHP'],
		) : $update;
	}

	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$r = self::latest();
		return (object) array(
			'name'          => 'TrailSEO IA sin clic',
			'slug'          => self::SLUG,
			'version'       => $r ? $r['version'] : TISC_VERSION,
			'author'        => '<a href="https://trailseo.com/">TrailSEO</a>',
			'homepage'      => 'https://trailseo.com/recursos/plugin-ia-sin-clic-wordpress/',
			'download_link' => $r ? $r['package'] : '',
			'sections'      => array( 'changelog' => $r && $r['notes'] ? wpautop( esc_html( $r['notes'] ) ) : 'Sin notas de versión.' ),
		);
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/** Guarda los últimos análisis en opciones sin carga automática. */
class TISC_Store {

	const KEEP = 20;

	public static function index() {
		return (array) get_option( 'tisc_index', array() );
	}

	public static function save( $analysis ) {
		$id    = strtolower( wp_generate_password( 10, false ) );
		if ( ! add_option( 'tisc_a_' . $id, $analysis, '', false ) ) {
			return new WP_Error( 'tisc', 'No se ha podido guardar el análisis en la base de datos.' );
		}
		$index = array(
			$id => array(
				'label' => $analysis['label'],
				'time'  => $analysis['time'],
				'range' => $analysis['range'],
				'pages' => $analysis['pages'],
				'zero'  => $analysis['zero'],
				'high'  => count( wp_list_filter( $analysis['rows'], array( 'prio' => 'alta' ) ) ),
			),
		) + self::index();
		foreach ( array_slice( array_keys( $index ), self::KEEP ) as $old ) {
			delete_option( 'tisc_a_' . $old );
			unset( $index[ $old ] );
		}
		update_option( 'tisc_index', $index, false );
		return $id;
	}

	public static function get( $id ) {
		return isset( self::index()[ $id ] ) ? get_option( 'tisc_a_' . $id, null ) : null;
	}

	public static function delete( $id ) {
		$index = self::index();
		if ( isset( $index[ $id ] ) ) {
			unset( $index[ $id ] );
			delete_option( 'tisc_a_' . $id );
			update_option( 'tisc_index', $index, false );
		}
	}
}

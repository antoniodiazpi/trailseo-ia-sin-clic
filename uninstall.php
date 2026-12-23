<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Borra los datos del plugin en el sitio actual. */
function tisc_uninstall_site() {
	foreach ( array_keys( (array) get_option( 'tisc_index', array() ) ) as $id ) {
		delete_option( 'tisc_a_' . $id );
	}
	foreach ( array( 'tisc_index', 'tisc_google', 'tisc_vuela', 'tisc_servicios' ) as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'tisc_token', 'tisc_sites', 'tisc_connector' ) as $transient ) {
		delete_transient( $transient );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $tisc_site ) {
		switch_to_blog( $tisc_site );
		tisc_uninstall_site();
		restore_current_blog();
	}
} else {
	tisc_uninstall_site();
}
delete_site_transient( 'tisc_release' );

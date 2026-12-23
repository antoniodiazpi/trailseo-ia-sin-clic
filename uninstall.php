<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array_keys( (array) get_option( 'tisc_index', array() ) ) as $tisc_id ) {
	delete_option( 'tisc_a_' . $tisc_id );
}
delete_option( 'tisc_index' );
delete_option( 'tisc_google' );
delete_option( 'tisc_vuela' );
delete_option( 'tisc_servicios' );
delete_site_transient( 'tisc_release' );
delete_transient( 'tisc_token' );
delete_transient( 'tisc_sites' );

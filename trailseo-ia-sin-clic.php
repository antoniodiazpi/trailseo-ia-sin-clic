<?php
/**
 * Plugin Name:       TrailSEO IA sin clic
 * Plugin URI:        https://trailseo.com/recursos/plugin-ia-sin-clic-wordpress/
 * Description:       Detecta las páginas que aparecen en las respuestas de IA de Google (AI Overviews y AI Mode) y no reciben clics, las ordena por prioridad y propone qué añadir a cada una. Con Search Console conectado o subiendo su exportación.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            TrailSEO
 * Author URI:        https://trailseo.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/antoniodiazpi/trailseo-ia-sin-clic
 * Text Domain:       trailseo-ia-sin-clic
 */

defined( 'ABSPATH' ) || exit;

define( 'TISC_VERSION', '1.3.0' );
define( 'TISC_FILE', __FILE__ );
define( 'TISC_DIR', plugin_dir_path( __FILE__ ) );
define( 'TISC_URL', plugin_dir_url( __FILE__ ) );
// Conector de TrailSEO para enlazar Search Console sin crear credenciales. Se puede cambiar en wp-config.php.
defined( 'TISC_CONNECTOR' ) || define( 'TISC_CONNECTOR', 'https://trailseo.com/wp-json/trailseo-conector/v1/' );

// Solo trabaja en el escritorio: en la parte pública no carga nada.
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once TISC_DIR . 'includes/class-tisc-updater.php';
	TISC_Updater::init();
}
if ( is_admin() ) {
	require_once TISC_DIR . 'includes/class-tisc-google.php';
	require_once TISC_DIR . 'includes/class-tisc-importer.php';
	require_once TISC_DIR . 'includes/class-tisc-analyzer.php';
	require_once TISC_DIR . 'includes/class-tisc-store.php';
	require_once TISC_DIR . 'includes/class-tisc-formats.php';
	require_once TISC_DIR . 'includes/class-tisc-admin.php';
	TISC_Admin::init();
}

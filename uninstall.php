<?php
/**
 * Uninstall: removes settings and tracking data.
 *
 * Imported pages, posts and images belong to the site owner and stay, unless
 * the owner switched on "Delete imported demo content when the plugin is
 * deleted" in the plugin settings.
 *
 * @package Doruva_Starter_Sites
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

$doruva_ss_settings = get_option( 'doruva_ss_settings', array() );

if ( ! empty( $doruva_ss_settings['purge'] ) ) {
	require_once __DIR__ . '/includes/class-state.php';
	\Doruva\StarterSites\State::reset();
}

delete_option( 'doruva_ss_state' );
delete_option( 'doruva_ss_settings' );
delete_option( 'doruva_ss_media' );

// Temporary, unpacked media of an import that did not finish (inside uploads).
$doruva_ss_uploads = wp_upload_dir( null, false );
$doruva_ss_tmp     = trailingslashit( $doruva_ss_uploads['basedir'] ) . 'doruva-starter-sites-tmp';
if ( is_dir( $doruva_ss_tmp ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( $doruva_ss_tmp, true );
	}
}
delete_metadata( 'post', 0, '_doruva_ss_demo', '', true );
delete_metadata( 'term', 0, '_doruva_ss_demo', '', true );

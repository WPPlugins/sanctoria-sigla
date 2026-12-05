<?php
/**
 * Uninstall Sigla: remove its settings, scan results, and the local copies
 * of the fonts it downloaded into uploads/sigla/.
 *
 * @package Sigla
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove Sigla data for the current site (including the font library in
 * uploads/sigla/library and the admin preview cache in uploads/sigla/previews).
 */
function sigla_uninstall_site() {
	foreach ( array( 'sigla_settings', 'sigla_manifest', 'sigla_map', 'sigla_scan', 'sigla_privacy', 'sigla_leftovers', 'sigla_last_error', 'sigla_library' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'sigla_scan_token' );
	delete_metadata( 'user', 0, 'sigla_upsell_dismissed', '', true );

	$upload = wp_upload_dir( null, false );
	if ( empty( $upload['basedir'] ) ) {
		return;
	}
	$dir = trailingslashit( $upload['basedir'] ) . 'sigla';
	if ( ! is_dir( $dir ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( $dir, true );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sigla_site_id ) {
		switch_to_blog( $sigla_site_id );
		sigla_uninstall_site();
		restore_current_blog();
	}
} else {
	sigla_uninstall_site();
}

<?php
/**
 * Admin-bar indicator: test mode, and a warning when fonts still load from
 * Google, Bunny, or WordPress.com.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin bar.
 */
class Sigla_Admin_Bar {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'node' ), 100 );
	}

	/**
	 * Add the node.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function node( $bar ) {
		if ( ! current_user_can( 'manage_options' ) || ! Sigla_Settings::get_value( 'admin_bar' ) ) {
			return;
		}
		$mode      = Sigla_Settings::get_value( 'mode' );
		$leftovers = 'off' !== $mode ? count( Sigla_Rewriter::leftovers() ) : 0;
		$title     = '';
		if ( Sigla_Util::disabled() && 'off' !== $mode ) {
			/* translators: %s: plugin name. */
			$title = sprintf( __( '%s is switched off in wp-config.php', 'sanctoria-sigla' ), Sigla_Util::name() );
		} elseif ( $leftovers ) {
			/* translators: %d: number of font URLs. */
			$title = sprintf( _n( 'Fonts: %d request still goes to a font CDN', 'Fonts: %d requests still go to a font CDN', $leftovers, 'sanctoria-sigla' ), $leftovers );
		} elseif ( 'test' === $mode ) {
			/* translators: %s: plugin name. */
			$title = sprintf( __( '%s test mode: only admins see local fonts', 'sanctoria-sigla' ), Sigla_Util::name() );
		}
		if ( '' === $title ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'sigla',
				'title' => esc_html( $title ),
				'href'  => admin_url( 'options-general.php?page=sigla' ),
				'meta'  => array( 'class' => 'sigla-admin-bar' ),
			)
		);
	}
}

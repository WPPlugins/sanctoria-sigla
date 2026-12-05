<?php
/**
 * Detect other local-font features that would fight with Sigla.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conflict detection.
 */
class Sigla_Conflicts {

	/**
	 * Active conflicts, each { name, fix }.
	 *
	 * @return array
	 */
	public static function detect() {
		$out    = array();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$has = static function ( $slug ) use ( $active ) {
			foreach ( $active as $file ) {
				if ( 0 === strpos( $file, $slug . '/' ) ) {
					return true;
				}
			}
			return false;
		};

		if ( $has( 'host-webfonts-local' ) ) {
			$out[] = array(
				'name' => 'OMGF',
				'fix'  => __( 'OMGF also rewrites Google Fonts. Use one of the two: deactivate OMGF, or deactivate Sigla.', 'sanctoria-sigla' ),
			);
		}
		if ( $has( 'local-google-fonts' ) ) {
			$out[] = array(
				'name' => 'Local Google Fonts',
				'fix'  => __( 'Local Google Fonts also hosts Google Fonts. Deactivate it so the two plugins do not rewrite the same stylesheets.', 'sanctoria-sigla' ),
			);
		}
		if ( $has( 'disable-remove-google-fonts' ) ) {
			$out[] = array(
				'name' => 'Disable and Remove Google Fonts',
				'fix'  => __( 'This plugin removes Google Fonts before Sigla can host them. Deactivate it, or the theme will fall back to system fonts.', 'sanctoria-sigla' ),
			);
		}
		if ( $has( 'wp-rocket' ) ) {
			$rocket = get_option( 'wp_rocket_settings', array() );
			if ( ! empty( $rocket['host_fonts_locally'] ) || ! empty( $rocket['minify_google_fonts'] ) ) {
				$out[] = array(
					'name' => 'WP Rocket',
					'fix'  => __( 'In WP Rocket > Settings > Media, turn off "Self-host Google Fonts" (and Google Fonts optimization), then clear the cache.', 'sanctoria-sigla' ),
				);
			}
		}
		if ( $has( 'perfmatters' ) ) {
			$pm = get_option( 'perfmatters_options', array() );
			if ( ! empty( $pm['fonts']['local_google_fonts'] ) || ! empty( $pm['fonts']['disable_google_fonts'] ) ) {
				$out[] = array(
					'name' => 'Perfmatters',
					'fix'  => __( 'In Perfmatters > Fonts, turn off "Local Google Fonts" and "Disable Google Fonts".', 'sanctoria-sigla' ),
				);
			}
		}
		if ( $has( 'autoptimize' ) ) {
			$ao = get_option( 'autoptimize_extra_settings', array() );
			if ( ! empty( $ao['autoptimize_extra_radio_field_4'] ) && '1' !== (string) $ao['autoptimize_extra_radio_field_4'] ) {
				$out[] = array(
					'name' => 'Autoptimize',
					'fix'  => __( 'In Autoptimize > Extra > Google Fonts, choose "Leave as is".', 'sanctoria-sigla' ),
				);
			}
		}
		if ( $has( 'litespeed-cache' ) && get_option( 'litespeed.conf.optm-ggfonts_async' ) ) {
			$out[] = array(
				'name' => 'LiteSpeed Cache',
				'fix'  => __( 'In LiteSpeed Cache > Page Optimization, turn off "Load Google Fonts Asynchronously". It loads fonts with JavaScript that Sigla cannot see.', 'sanctoria-sigla' ),
			);
		}
		if ( $has( 'elementor' ) && ( '1' === (string) get_option( 'elementor_local_google_fonts' ) || 'active' === get_option( 'elementor_experiment-e_local_google_fonts' ) ) ) {
			$out[] = array(
				'name' => 'Elementor',
				'fix'  => __( 'Elementor\'s "Load Google Fonts Locally" is on. That is fine on its own; Sigla treats those fonts as already local. Turn it off if you want Sigla to manage Elementor fonts instead.', 'sanctoria-sigla' ),
			);
		}
		$theme = get_template();
		if ( 'Divi' === $theme || 'Extra' === $theme ) {
			$et = get_option( 'et_divi', array() );
			if ( isset( $et['et_use_google_fonts'] ) && 'on' === $et['et_use_google_fonts'] && ( ! isset( $et['divi_google_fonts_inline'] ) || 'on' === $et['divi_google_fonts_inline'] ) ) {
				$out[] = array(
					'name' => 'Divi',
					'fix'  => __( 'In Divi > Theme Options > Performance, turn off "Improve Google Fonts Loading" so Sigla can see the font stylesheet.', 'sanctoria-sigla' ),
				);
			}
		}
		if ( 'astra' === $theme ) {
			$astra = get_option( 'astra-settings', array() );
			if ( ! empty( $astra['load-google-fonts-locally'] ) ) {
				$out[] = array(
					'name' => 'Astra',
					'fix'  => __( 'Astra\'s "Load Google Fonts Locally" is on (Customizer > Performance). Keep one: turn it off to let Sigla manage fonts.', 'sanctoria-sigla' ),
				);
			}
		}
		if ( 'kadence' === $theme && get_theme_mod( 'load_fonts_local' ) ) {
			$out[] = array(
				'name' => 'Kadence',
				'fix'  => __( 'Kadence\'s "Load Google Fonts Locally" is on (Customizer > Performance). Keep one: turn it off to let Sigla manage fonts.', 'sanctoria-sigla' ),
			);
		}
		/**
		 * Filter detected conflicts.
		 *
		 * @param array $out Conflicts.
		 */
		return (array) apply_filters( 'sigla_conflicts', $out );
	}
}

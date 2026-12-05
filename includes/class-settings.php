<?php
/**
 * Settings storage and sanitizing.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings helper. Everything lives in the `sigla_settings` option.
 */
class Sigla_Settings {

	const OPTION = 'sigla_settings';

	/**
	 * Defaults. Mode "off" means Sigla is idle: it rewrites nothing.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'            => 'off',
			'font_display'    => 'swap',
			'preload_auto'    => 1,
			'preload'         => array(),
			'unload_families' => array(),
			'unload_faces'    => array(),
			'drop_subsets'    => array(),
			'remove_hints'    => 1,
			'admin_bar'       => 1,
			'extra_urls'      => '',
		);
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get_value( $key ) {
		$s = self::get();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/**
	 * Merge and save values.
	 *
	 * @param array $values Values.
	 */
	public static function update( $values ) {
		$s = array_merge( self::get(), $values );
		update_option( self::OPTION, self::sanitize( $s ) );
	}

	/**
	 * Allowed modes.
	 *
	 * @return array
	 */
	public static function modes() {
		return array( 'off', 'test', 'live' );
	}

	/**
	 * Allowed font-display values.
	 *
	 * @return array
	 */
	public static function display_values() {
		return array( 'swap', 'fallback', 'optional', 'block', 'auto' );
	}

	/**
	 * Sanitize a whole settings array.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	public static function sanitize( $s ) {
		$d   = self::defaults();
		$out = array();

		$out['mode']         = in_array( $s['mode'] ?? '', self::modes(), true ) ? $s['mode'] : 'off';
		$out['font_display'] = in_array( $s['font_display'] ?? '', self::display_values(), true ) ? $s['font_display'] : $d['font_display'];
		$out['preload_auto'] = empty( $s['preload_auto'] ) ? 0 : 1;
		$out['remove_hints'] = empty( $s['remove_hints'] ) ? 0 : 1;
		$out['admin_bar']    = empty( $s['admin_bar'] ) ? 0 : 1;

		foreach ( array( 'preload', 'unload_families', 'unload_faces', 'drop_subsets' ) as $list ) {
			$vals = isset( $s[ $list ] ) && is_array( $s[ $list ] ) ? $s[ $list ] : array();
			$vals = array_map( array( __CLASS__, 'clean_token' ), $vals );
			$vals = array_values( array_unique( array_filter( $vals, 'strlen' ) ) );
			sort( $vals );
			$out[ $list ] = $vals;
		}

		$urls = array();
		$raw  = isset( $s['extra_urls'] ) ? (string) $s['extra_urls'] : '';
		foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$url = esc_url_raw( $line );
			if ( $url && Sigla_Util::is_same_site( $url ) ) {
				$urls[] = $url;
			}
		}
		$out['extra_urls'] = implode( "\n", array_slice( array_unique( $urls ), 0, 20 ) );

		return $out;
	}

	/**
	 * Clean a family / face / subset token (letters, digits, spaces, | and -).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_token( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = preg_replace( '/[^A-Za-z0-9 |\-_.+]/', '', $value );
		return trim( substr( (string) $value, 0, 120 ) );
	}
}

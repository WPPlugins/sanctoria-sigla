<?php
/**
 * Core plugin bootstrap.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Sigla_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Sigla_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Sigla_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		Sigla_Rewriter::init();
		Sigla_Library::init();
		Sigla_Admin_Bar::init();
		add_filter( 'veila_bypass', array( 'Sigla_Scanner', 'veila_bypass' ) );

		if ( is_admin() ) {
			Sigla_Admin::init();
		}
	}
}

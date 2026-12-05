<?php
/**
 * Flush page caches and page-builder CSS caches after Sigla changes what a
 * page loads, so no cached page keeps pointing at stale font URLs.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache helper.
 */
class Sigla_Cache {

	/**
	 * Purge every cache Sigla knows about. Each call is guarded, so nothing
	 * happens when a plugin is not installed.
	 *
	 * @return array Names of the caches that were asked to purge.
	 */
	public static function purge_all() {
		$done = array();
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin hooks.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
			$done[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'WP Super Cache';
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
			$done[] = 'WP Fastest Cache';
		}
		if ( class_exists( 'WP_Optimize' ) && function_exists( 'WP_Optimize' ) ) {
			$wpo = WP_Optimize();
			if ( is_object( $wpo ) && method_exists( $wpo, 'get_page_cache' ) ) {
				$cache = $wpo->get_page_cache();
				if ( is_object( $cache ) && method_exists( $cache, 'purge' ) ) {
					$cache->purge();
					$done[] = 'WP-Optimize';
				}
			}
		}
		if ( class_exists( '\FlyingPress\Purge' ) && method_exists( '\FlyingPress\Purge', 'purge_everything' ) ) {
			\FlyingPress\Purge::purge_everything();
			$done[] = 'FlyingPress';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$done[] = 'SiteGround Optimizer';
		}
		if ( isset( $GLOBALS['kinsta_cache'] ) && is_object( $GLOBALS['kinsta_cache'] ) && isset( $GLOBALS['kinsta_cache']->kinsta_cache_purge ) && method_exists( $GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_complete_caches' ) ) {
			$GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches();
			$done[] = 'Kinsta';
		}
		do_action( 'breeze_clear_all_cache' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'rt_nginx_helper_purge_all' );

		// Page-builder CSS caches.
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			$done[] = 'Elementor CSS';
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( 'all', 'all' );
			$done[] = 'Divi CSS';
		}
		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
			FLBuilderModel::delete_asset_cache_for_all_posts();
			$done[] = 'Beaver Builder CSS';
		}
		if ( function_exists( 'fusion_reset_all_caches' ) ) {
			fusion_reset_all_caches();
			$done[] = 'Avada CSS';
		}
		if ( function_exists( 'oxygen_vsb_cache_universal_css' ) ) {
			oxygen_vsb_cache_universal_css();
			$done[] = 'Oxygen CSS';
		}
		do_action( 'bricks_clear_cache' );
		// phpcs:enable
		wp_cache_flush();

		/**
		 * Fires after Sigla asked caches to purge. Hook in to clear a CDN.
		 *
		 * @param array $done Caches purged.
		 */
		do_action( 'sigla_purge_caches', $done );
		return $done;
	}
}

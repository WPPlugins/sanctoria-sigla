<?php
/**
 * Scanner: fetch sample pages from this site and list the font requests
 * they make. Scanning never changes anything on the site.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font scanner.
 */
class Sigla_Scanner {

	const OPTION    = 'sigla_scan';
	const TOKEN     = 'sigla_scan_token';
	const QUERY_ARG = 'sigla_scan';

	/**
	 * Short-lived token so scan requests can ask for the unmodified page.
	 *
	 * @return string
	 */
	public static function token() {
		$token = get_transient( self::TOKEN );
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			$token = wp_generate_password( 32, false );
			set_transient( self::TOKEN, $token, 15 * MINUTE_IN_SECONDS );
		}
		return $token;
	}

	/**
	 * Which view the current request asked for: '' (normal visitor), 'raw'
	 * (no rewriting, used by scans) or 'check' (rewrite as if published).
	 *
	 * @return string
	 */
	public static function request_view() {
		static $view = null;
		if ( null !== $view ) {
			return $view;
		}
		$view = '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only token compared with hash_equals().
		if ( empty( $_GET[ self::QUERY_ARG ] ) ) {
			return $view;
		}
		$given = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
		$want  = get_transient( self::TOKEN );
		if ( is_string( $want ) && '' !== $want && hash_equals( $want, $given ) ) {
			$v    = isset( $_GET['sigla_view'] ) ? sanitize_key( wp_unslash( $_GET['sigla_view'] ) ) : 'raw';
			$view = in_array( $v, array( 'raw', 'check' ), true ) ? $v : 'raw';
		}
		// phpcs:enable
		return $view;
	}

	/**
	 * Let Sigla's own scan requests see the real site behind a Veila
	 * coming-soon or maintenance page. Only requests that carry the current
	 * secret scan token are let through.
	 *
	 * @param bool $bypass Bypass.
	 * @return bool
	 */
	public static function veila_bypass( $bypass ) {
		return $bypass || '' !== self::request_view();
	}

	/**
	 * Pages to fetch: home, the latest post and page, the posts page, and
	 * any extra URLs from Settings.
	 *
	 * @return array
	 */
	public static function sample_urls() {
		$urls = array( home_url( '/' ) );
		foreach ( array( 'post', 'page' ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'orderby'        => 'modified',
					'has_password'   => false,
				)
			);
			foreach ( $ids as $id ) {
				$urls[] = get_permalink( $id );
			}
		}
		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page ) {
			$urls[] = get_permalink( $posts_page );
		}
		$extra = (string) Sigla_Settings::get_value( 'extra_urls' );
		foreach ( preg_split( '/[\r\n]+/', $extra ) as $line ) {
			if ( trim( $line ) ) {
				$urls[] = trim( $line );
			}
		}
		/**
		 * Filter the pages Sigla scans. Pro adds a wider site-wide sample.
		 *
		 * @param array $urls URLs on this site.
		 */
		$urls = (array) apply_filters( 'sigla_sample_urls', $urls );
		$urls = array_values( array_unique( array_filter( $urls, array( 'Sigla_Util', 'is_same_site' ) ) ) );
		return array_slice( $urls, 0, 40 );
	}

	/**
	 * Fetch one page of this site as an anonymous visitor.
	 *
	 * @param string $url  URL.
	 * @param string $view 'raw', 'check', or '' for exactly what visitors get.
	 * @return array|WP_Error
	 */
	public static function fetch( $url, $view = 'raw' ) {
		$args = array( 'sigla_nc' => wp_rand( 1000, 999999 ) );
		if ( $view ) {
			$args[ self::QUERY_ARG ] = self::token();
			$args['sigla_view']      = $view;
		}
		$target = add_query_arg( $args, $url );
		/** This filter is documented in wp-includes/class-wp-http-streams.php */
		$verify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		return Sigla_Util::get(
			$target,
			array(
				'timeout'     => 25,
				'sslverify'   => $verify,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
	}

	/**
	 * Find font requests in a page's HTML.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function find_in_html( $html ) {
		$out = array(
			'css'         => array(),
			'files'       => array(),
			'hints'       => array(),
			'adobe'       => array(),
			'local'       => array(),
			'stylesheets' => array(),
		);
		if ( preg_match_all( '#<link\b[^>]*>#i', $html, $links ) ) {
			foreach ( $links[0] as $tag ) {
				$href = self::attr( $tag, 'href' );
				if ( '' === $href ) {
					continue;
				}
				$rel = strtolower( self::attr( $tag, 'rel' ) );
				if ( Sigla_Util::is_font_css( $href ) && ( false !== strpos( $rel, 'stylesheet' ) || false !== strpos( $rel, 'preload' ) ) ) {
					$out['css'][] = Sigla_Util::clean_url( $href );
				} elseif ( Sigla_Util::is_font_host( $href ) ) {
					if ( Sigla_Util::is_font_file( $href ) && false !== strpos( $rel, 'preload' ) ) {
						$out['files'][] = Sigla_Util::clean_url( $href );
					}
					$out['hints'][] = Sigla_Util::clean_url( $href );
				} elseif ( preg_match( '#(use|p)\.typekit\.net#i', $href ) ) {
					$out['adobe'][] = Sigla_Util::clean_url( $href );
				} elseif ( false !== strpos( $rel, 'stylesheet' ) && Sigla_Util::is_same_site( Sigla_Util::clean_url( $href ) ) ) {
					$out['stylesheets'][] = Sigla_Util::clean_url( $href );
				}
			}
		}
		if ( preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $html, $styles ) ) {
			foreach ( $styles[1] as $css ) {
				$found        = Sigla_Css::find_remote( $css );
				$out['css']   = array_merge( $out['css'], $found['css'] );
				$out['files'] = array_merge( $out['files'], $found['files'] );
				if ( preg_match( '#(use|p)\.typekit\.net#i', $css ) ) {
					$out['adobe'][] = 'https://use.typekit.net/';
				}
			}
		}
		if ( preg_match( '#<script\b[^>]*src=[\'"][^\'"]*use\.typekit\.net#i', $html ) ) {
			$out['adobe'][] = 'https://use.typekit.net/';
		}
		if ( false !== strpos( $html, 'porta-login-fonts' ) ) {
			$out['local'][] = 'Porta Pro';
		}
		if ( false !== strpos( $html, 'veila-pro/assets/fonts' ) ) {
			$out['local'][] = 'Veila Pro';
		}
		if ( false !== strpos( $html, '/sigla/' . Sigla_Library::DIR . '/' ) ) {
			$out['local'][] = __( 'your font library', 'sanctoria-sigla' );
		}
		foreach ( $out as $k => $list ) {
			$out[ $k ] = array_values( array_unique( $list ) );
		}
		return $out;
	}

	/**
	 * Read an attribute from a tag.
	 *
	 * @param string $tag  Tag.
	 * @param string $name Attribute.
	 * @return string
	 */
	public static function attr( $tag, $name ) {
		if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $tag, $m ) ) {
			$v = isset( $m[3] ) && '' !== $m[3] ? $m[3] : ( isset( $m[2] ) && '' !== $m[2] ? $m[2] : $m[1] );
			return html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return '';
	}

	/**
	 * Scan the sample pages and store the result. Changes nothing on the site.
	 *
	 * @return array
	 */
	public static function run() {
		$result = array(
			'time'  => time(),
			'pages' => array(),
			'css'   => array(),
			'files' => array(),
			'hints' => 0,
			'adobe' => array(),
			'local' => array(),
		);
		$html_by_page = array();
		foreach ( self::sample_urls() as $url ) {
			$resp = self::fetch( $url, 'raw' );
			if ( is_wp_error( $resp ) ) {
				$result['pages'][ $url ] = array(
					'ok'    => 0,
					'error' => $resp->get_error_message(),
				);
				continue;
			}
			$result['pages'][ $url ] = array(
				'ok' => 1,
				'ms' => $resp['ms'],
			);
			$html_by_page[ $url ]    = $resp['body'];
			$found                   = self::find_in_html( $resp['body'] );
			foreach ( $found['css'] as $css ) {
				self::add( $result['css'], $css, $url, 'html' );
			}
			foreach ( $found['files'] as $file ) {
				self::add( $result['files'], $file, $url, 'html' );
			}
			$result['hints'] += count( $found['hints'] );
			$result['adobe']  = array_merge( $result['adobe'], $found['adobe'] );
			$result['local']  = array_merge( $result['local'], $found['local'] );
		}
		$result['adobe'] = array_values( array_unique( $result['adobe'] ) );
		$result['local'] = array_values( array_unique( $result['local'] ) );

		/**
		 * Filter scan results. Pro adds fonts found inside theme and plugin
		 * stylesheets, page-builder caches, JavaScript loaders, and theme.json.
		 *
		 * @param array $result       Result.
		 * @param array $html_by_page Raw HTML keyed by URL.
		 */
		$result = (array) apply_filters( 'sigla_scan_results', $result, $html_by_page );

		update_option( self::OPTION, $result, false );

		/**
		 * Fires after a scan is stored.
		 *
		 * @param array $result       Result.
		 * @param array $html_by_page Raw HTML keyed by URL.
		 */
		do_action( 'sigla_scan_completed', $result, $html_by_page );
		return $result;
	}

	/**
	 * Add a URL to a result list keyed by its normalized key.
	 *
	 * @param array  $list List (by reference).
	 * @param string $url  URL.
	 * @param string $page Page it was found on.
	 * @param string $via  How it was found.
	 */
	public static function add( &$list, $url, $page, $via ) {
		$key = Sigla_Util::key( $url );
		if ( ! isset( $list[ $key ] ) ) {
			$list[ $key ] = array(
				'url'      => Sigla_Util::fetch_url( $url ),
				'provider' => Sigla_Util::provider( $url ),
				'pages'    => array(),
				'via'      => $via,
			);
		}
		if ( $page && ! in_array( $page, $list[ $key ]['pages'], true ) && count( $list[ $key ]['pages'] ) < 10 ) {
			$list[ $key ]['pages'][] = $page;
		}
	}

	/**
	 * Last stored scan.
	 *
	 * @return array
	 */
	public static function last() {
		$r = get_option( self::OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Fetch the sample pages as if Sigla were published and list any font
	 * requests that still reach Google, Bunny, or WordPress.com.
	 *
	 * @return array { time, pages, failed, remaining: array of url => pages }
	 */
	public static function check() {
		$out = array(
			'time'      => time(),
			'pages'     => 0,
			'failed'    => 0,
			'remaining' => array(),
		);
		foreach ( self::sample_urls() as $url ) {
			$resp = self::fetch( $url, 'check' );
			if ( is_wp_error( $resp ) ) {
				++$out['failed'];
				continue;
			}
			++$out['pages'];
			$found = self::find_in_html( $resp['body'] );
			foreach ( array_merge( $found['css'], $found['files'], $found['hints'] ) as $remote ) {
				$out['remaining'][ $remote ][] = $url;
			}
		}
		return $out;
	}
}

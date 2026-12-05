<?php
/**
 * Front-end rewriting: swap hosted font stylesheets for local copies, remove
 * leftover hints to font hosts, and preload key fonts.
 *
 * First pass: style_loader_src / wp_resource_hints (fonts enqueued the
 * WordPress way). Second pass: a narrow output buffer that only touches
 * <link> and <style> tags pointing at known font hosts.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewriter.
 */
class Sigla_Rewriter {

	const LEFTOVERS = 'sigla_leftovers';

	/**
	 * Unmapped font URLs seen during this request.
	 *
	 * @var array
	 */
	private static $seen = array();

	/**
	 * Output buffer level started by this class on older WordPress, or null.
	 *
	 * @var int|null
	 */
	private static $buffer_level = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Sigla_Util::disabled() ) {
			return;
		}
		add_filter( 'style_loader_src', array( __CLASS__, 'style_src' ), 9999, 2 );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'resource_hints' ), 9999, 2 );
		add_action( 'wp_head', array( __CLASS__, 'preload' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 9999 );
		add_action( 'template_redirect', array( __CLASS__, 'scan_request_headers' ), 1 );
	}

	/**
	 * Should this request get local fonts?
	 *
	 * @return bool
	 */
	public static function active() {
		static $active = null;
		if ( null !== $active ) {
			return $active;
		}
		$active = false;
		if ( Sigla_Util::disabled() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $active;
		}
		$view = Sigla_Scanner::request_view();
		if ( 'raw' === $view ) {
			return $active;
		}
		if ( 'check' === $view ) {
			$active = Sigla_Host::has_hosted();
			return $active;
		}
		$mode = Sigla_Settings::get_value( 'mode' );
		if ( 'live' === $mode ) {
			$active = true;
		} elseif ( 'test' === $mode ) {
			$active = is_user_logged_in() && current_user_can( 'manage_options' );
		}
		$active = $active && Sigla_Host::has_hosted();
		/**
		 * Filter whether Sigla serves local fonts on this request.
		 *
		 * @param bool $active Active.
		 */
		$active = (bool) apply_filters( 'sigla_active', $active );
		return $active;
	}

	/**
	 * Scan requests must never be cached.
	 */
	public static function scan_request_headers() {
		if ( '' === Sigla_Scanner::request_view() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant read by cache plugins.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex' );
		}
	}

	/**
	 * Local URL for a remote font stylesheet, or '' when it is not hosted.
	 *
	 * @param string $url Remote URL.
	 * @return string
	 */
	public static function local_css( $url ) {
		$map = Sigla_Host::map();
		$key = Sigla_Util::key( $url );
		if ( ! isset( $map['css'][ $key ] ) ) {
			return '';
		}
		return Sigla_Util::url( $map['css'][ $key ]['file'] ) . '?ver=' . rawurlencode( $map['css'][ $key ]['ver'] );
	}

	/**
	 * Local URL for a remote font file, or ''.
	 *
	 * @param string $url Remote URL.
	 * @return string
	 */
	public static function local_file( $url ) {
		$map = Sigla_Host::map();
		$key = Sigla_Util::key( $url );
		return isset( $map['files'][ $key ] ) ? Sigla_Util::url( $map['files'][ $key ] ) : '';
	}

	/**
	 * First pass: enqueued stylesheets.
	 *
	 * @param string $src    Source.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function style_src( $src, $handle ) {
		unset( $handle );
		if ( ! $src || ! self::active() || ! Sigla_Util::is_font_css( $src ) ) {
			return $src;
		}
		$local = self::local_css( $src );
		if ( $local ) {
			return $local;
		}
		self::$seen[] = Sigla_Util::fetch_url( $src );
		return $src;
	}

	/**
	 * First pass: drop preconnect / dns-prefetch hints to font hosts.
	 *
	 * @param array  $urls Hints.
	 * @param string $type Relation type.
	 * @return array
	 */
	public static function resource_hints( $urls, $type ) {
		if ( ! self::active() || ! Sigla_Settings::get_value( 'remove_hints' ) || ! in_array( $type, array( 'preconnect', 'dns-prefetch', 'preload', 'prefetch' ), true ) ) {
			return $urls;
		}
		$out = array();
		foreach ( (array) $urls as $hint ) {
			$href = is_array( $hint ) ? ( $hint['href'] ?? '' ) : $hint;
			if ( $href && Sigla_Util::is_font_host( $href ) ) {
				continue;
			}
			$out[] = $hint;
		}
		return $out;
	}

	/**
	 * Preload key local font files.
	 */
	public static function preload() {
		if ( ! self::active() ) {
			return;
		}
		$map = Sigla_Host::map();
		foreach ( $map['preload'] as $rel ) {
			printf( "<link rel=\"preload\" href=\"%s\" as=\"font\" type=\"font/woff2\" crossorigin>\n", esc_url( Sigla_Util::url( $rel ) ) );
		}
	}

	/**
	 * Second pass: rewrite the final HTML. On WordPress 6.9 or later this uses
	 * the core template enhancement output buffer. On older versions it starts
	 * its own buffer and closes that buffer on shutdown.
	 */
	public static function start_buffer() {
		if ( ! self::active() || is_feed() || is_embed() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( 'get' !== $method && 'head' !== $method ) {
			return;
		}
		if ( function_exists( 'wp_should_output_buffer_template_for_enhancement' ) ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'rewrite_html' ) );
			return;
		}
		self::$buffer_level = ob_get_level() + 1;
		ob_start( array( __CLASS__, 'rewrite_html' ) );
		add_action( 'shutdown', array( __CLASS__, 'end_buffer' ), 0 );
	}

	/**
	 * Close the fallback output buffer started in start_buffer(), only if it
	 * is still the current buffer.
	 */
	public static function end_buffer() {
		if ( null === self::$buffer_level ) {
			return;
		}
		if ( ob_get_level() === self::$buffer_level ) {
			ob_end_flush();
		}
		self::$buffer_level = null;
	}

	/**
	 * Rewrite leftover font tags in the final HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<head' ) ) {
			return $html;
		}
		$has_font_host = false;
		foreach ( Sigla_Util::all_font_hosts() as $host ) {
			if ( false !== stripos( $html, $host ) ) {
				$has_font_host = true;
				break;
			}
		}
		if ( $has_font_host ) {
			$html = self::rewrite_links( $html );
			$html = preg_replace_callback( '#(<style\b[^>]*>)(.*?)(</style>)#is', array( __CLASS__, 'rewrite_style_block' ), $html );
		}
		/**
		 * Filter the rewritten HTML. Pro handles stylesheet copies, JavaScript
		 * font loaders, and fallback font stacks here.
		 *
		 * @param string $html HTML.
		 */
		$html = (string) apply_filters( 'sigla_rewrite_html', $html );
		self::record_leftovers();
		return $html;
	}

	/**
	 * Rewrite <link> tags.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite_links( $html ) {
		$remove_hints = (bool) Sigla_Settings::get_value( 'remove_hints' );
		return preg_replace_callback(
			'#<link\b[^>]*>\s*#i',
			static function ( $m ) use ( $remove_hints ) {
				$tag  = $m[0];
				$href = Sigla_Scanner::attr( $tag, 'href' );
				if ( '' === $href || ! Sigla_Util::is_font_host( $href ) ) {
					return $tag;
				}
				$rel = strtolower( Sigla_Scanner::attr( $tag, 'rel' ) );
				if ( Sigla_Util::is_font_css( $href ) ) {
					$local = self::local_css( $href );
					if ( $local ) {
						if ( false === strpos( $rel, 'stylesheet' ) && false !== strpos( $rel, 'preload' ) ) {
							return ''; // A preload for the remote stylesheet is no longer needed.
						}
						return self::replace_attr( $tag, 'href', $local );
					}
					if ( false !== strpos( $rel, 'stylesheet' ) ) {
						self::$seen[] = Sigla_Util::fetch_url( $href );
						return $tag;
					}
				}
				if ( Sigla_Util::is_font_file( $href ) ) {
					$local = self::local_file( $href );
					if ( $local ) {
						return self::replace_attr( $tag, 'href', $local );
					}
				}
				if ( false !== strpos( $rel, 'stylesheet' ) ) {
					// A stylesheet Sigla cannot host (yet): never remove it.
					self::$seen[] = Sigla_Util::fetch_url( $href );
					return $tag;
				}
				// Preconnect, dns-prefetch, and preloads that point at a font host.
				return $remove_hints ? '' : $tag;
			},
			$html
		);
	}

	/**
	 * Rewrite one inline <style> block: @import and url() to font hosts.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function rewrite_style_block( $m ) {
		$css = $m[2];
		if ( ! preg_match( '#fonts\.(googleapis|gstatic|bunny|wp)\.|fonts-api\.wp\.com#i', $css ) ) {
			return $m[0];
		}
		return $m[1] . self::rewrite_css( $css ) . $m[3];
	}

	/**
	 * Rewrite @import and url() references to hosted fonts inside CSS.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function rewrite_css( $css ) {
		$css = preg_replace_callback(
			'#@import\s+(?:url\(\s*)?(?:"([^"]+)"|\'([^\']+)\'|([^\'")\s;]+))\s*\)?([^;]*);#i',
			static function ( $m ) {
				$url = '' !== $m[1] ? $m[1] : ( '' !== $m[2] ? $m[2] : $m[3] );
				if ( ! Sigla_Util::is_font_css( $url ) ) {
					return $m[0];
				}
				$local = self::local_css( $url );
				if ( ! $local ) {
					self::$seen[] = Sigla_Util::fetch_url( $url );
					return $m[0];
				}
				return '@import url("' . esc_url_raw( $local ) . '")' . $m[4] . ';';
			},
			$css
		);
		return preg_replace_callback(
			'#url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)#i',
			static function ( $m ) {
				if ( ! Sigla_Util::is_font_file( $m[2] ) ) {
					return $m[0];
				}
				$local = self::local_file( $m[2] );
				if ( ! $local ) {
					self::$seen[] = Sigla_Util::clean_url( $m[2] );
					return $m[0];
				}
				return 'url(' . $m[1] . esc_url_raw( $local ) . $m[1] . ')';
			},
			(string) $css
		);
	}

	/**
	 * Replace an attribute value in a tag.
	 *
	 * @param string $tag   Tag.
	 * @param string $name  Attribute.
	 * @param string $value New value.
	 * @return string
	 */
	public static function replace_attr( $tag, $name, $value ) {
		return preg_replace_callback(
			'#(\s' . preg_quote( $name, '#' ) . '\s*=\s*)(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i',
			static function ( $m ) use ( $value ) {
				return $m[1] . '"' . esc_url( $value ) . '"';
			},
			$tag,
			1
		);
	}

	/**
	 * Note any font URL Sigla saw but has not hosted yet ("still talking to
	 * Google"). Writes only when something new shows up.
	 */
	public static function record_leftovers() {
		if ( ! self::$seen || '' !== Sigla_Scanner::request_view() ) {
			return;
		}
		$stored = get_option( self::LEFTOVERS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$new    = false;
		foreach ( array_unique( self::$seen ) as $url ) {
			$key = Sigla_Util::key( $url );
			if ( ! isset( $stored[ $key ] ) && count( $stored ) < 50 ) {
				$stored[ $key ] = array(
					'url'  => esc_url_raw( $url ),
					'time' => time(),
				);
				$new            = true;
			}
		}
		self::$seen = array();
		if ( $new ) {
			update_option( self::LEFTOVERS, $stored, false );
		}
	}

	/**
	 * Unhosted font URLs seen on the front end.
	 *
	 * @return array
	 */
	public static function leftovers() {
		$stored = get_option( self::LEFTOVERS, array() );
		return is_array( $stored ) ? $stored : array();
	}
}

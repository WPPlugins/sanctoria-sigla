<?php
/**
 * Shared helpers: font hosts, URL keys, HTTP, and the uploads/sigla folder.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utility functions.
 */
class Sigla_Util {

	/**
	 * Modern Chrome user agent, so Google returns WOFF2 files split by unicode-range.
	 */
	const MODERN_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

	/**
	 * Largest font file Sigla will store (bytes).
	 */
	const MAX_FILE_BYTES = 6291456;

	/**
	 * Hosts that serve font stylesheets, keyed to a provider name.
	 *
	 * @return array host => provider label.
	 */
	public static function css_hosts() {
		return array(
			'fonts.googleapis.com' => 'Google Fonts',
			'fonts.bunny.net'      => 'Bunny Fonts',
			'fonts-api.wp.com'     => 'WordPress.com Fonts',
		);
	}

	/**
	 * Hosts that serve the font files themselves.
	 *
	 * @return array
	 */
	public static function file_hosts() {
		return array( 'fonts.gstatic.com', 'fonts.bunny.net', 'fonts.wp.com', 'fonts-api.wp.com' );
	}

	/**
	 * Every font host (stylesheets, files, and resource hints).
	 *
	 * @return array
	 */
	public static function all_font_hosts() {
		return array_values( array_unique( array_merge( array_keys( self::css_hosts() ), self::file_hosts() ) ) );
	}

	/**
	 * Stylesheet paths Sigla knows how to host. Pro adds Google's /icon endpoint.
	 *
	 * @return array
	 */
	public static function css_paths() {
		/**
		 * Filter the font-stylesheet paths Sigla treats as hostable.
		 *
		 * @param array $paths Paths such as /css and /css2.
		 */
		return (array) apply_filters( 'sigla_css_paths', array( '/css', '/css2' ) );
	}

	/**
	 * Lower-cased host of a URL (protocol-relative URLs allowed).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$url = self::clean_url( $url );
		$h   = wp_parse_url( $url, PHP_URL_HOST );
		return $h ? strtolower( $h ) : '';
	}

	/**
	 * Decode HTML entities and make protocol-relative URLs absolute.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function clean_url( $url ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), " \t\n\r\0\x0B\"'" );
		$url = str_replace( '\\/', '/', $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		return $url;
	}

	/**
	 * Is this a font stylesheet Sigla can host?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_font_css( $url ) {
		$url  = self::clean_url( $url );
		$host = self::host( $url );
		if ( ! isset( self::css_hosts()[ $host ] ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = '/' . trim( $path, '/' );
		return in_array( $path, self::css_paths(), true );
	}

	/**
	 * Is this a font file on a known font host?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_font_file( $url ) {
		$url = self::clean_url( $url );
		if ( ! in_array( self::host( $url ), self::file_hosts(), true ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return (bool) preg_match( '/\.(woff2?|ttf|otf|eot)$/i', $path ) || 'fonts.gstatic.com' === self::host( $url );
	}

	/**
	 * Is the URL on one of the font hosts at all?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_font_host( $url ) {
		return in_array( self::host( $url ), self::all_font_hosts(), true );
	}

	/**
	 * Provider label for a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function provider( $url ) {
		$host  = self::host( $url );
		$hosts = self::css_hosts();
		if ( isset( $hosts[ $host ] ) ) {
			return $hosts[ $host ];
		}
		if ( 'fonts.gstatic.com' === $host ) {
			return 'Google Fonts';
		}
		if ( 'fonts.wp.com' === $host ) {
			return 'WordPress.com Fonts';
		}
		return $host;
	}

	/**
	 * Normalized key for a font URL. Query arguments are split by hand because
	 * the css2 API repeats `family=`; the WordPress `ver` argument is ignored.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function key( $url ) {
		$url   = self::clean_url( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return md5( $url );
		}
		$args = array();
		if ( ! empty( $parts['query'] ) ) {
			foreach ( explode( '&', $parts['query'] ) as $pair ) {
				if ( '' === $pair ) {
					continue;
				}
				$name = strtolower( rawurldecode( strtok( $pair, '=' ) ) );
				if ( 'ver' === $name ) {
					continue;
				}
				$args[] = str_replace( '%20', '+', $pair );
			}
		}
		sort( $args );
		$path = isset( $parts['path'] ) ? '/' . trim( $parts['path'], '/' ) : '/';
		return md5( strtolower( $parts['host'] ) . $path . '?' . implode( '&', $args ) );
	}

	/**
	 * URL Sigla actually downloads for a stylesheet: absolute https, no `ver`.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function fetch_url( $url ) {
		$url = self::clean_url( $url );
		$url = preg_replace( '#^http://#i', 'https://', $url );
		$url = preg_replace( '/([?&])ver=[^&]*(&|$)/', '$1', $url );
		return rtrim( $url, '?&' );
	}

	/**
	 * Is a URL on this site (same host as home or site URL)?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_same_site( $url ) {
		$host = self::host( $url );
		if ( '' === $host ) {
			return true;
		}
		$own = array( self::host( home_url( '/' ) ), self::host( site_url( '/' ) ) );
		$cdn = self::host( self::base_url() );
		if ( $cdn ) {
			$own[] = $cdn;
		}
		return in_array( $host, $own, true );
	}

	/**
	 * GET a URL with the WordPress HTTP API. Returns body + timing or WP_Error.
	 *
	 * @param string $url  URL.
	 * @param array  $args Extra args (user-agent, timeout, headers).
	 * @return array|WP_Error
	 */
	public static function get( $url, $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'timeout'    => 20,
				'user-agent' => self::MODERN_UA,
				'headers'    => array(),
				'sslverify'  => true,
			)
		);
		$start = microtime( true );
		$resp  = wp_remote_get( $url, $args );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: 1: HTTP status code, 2: URL. */
			return new WP_Error( 'sigla_http', sprintf( __( 'HTTP %1$d from %2$s', 'sanctoria-sigla' ), $code, $url ) );
		}
		return array(
			'body'    => (string) wp_remote_retrieve_body( $resp ),
			'ms'      => $ms,
			'type'    => (string) wp_remote_retrieve_header( $resp, 'content-type' ),
			'headers' => wp_remote_retrieve_headers( $resp ),
		);
	}

	/**
	 * Uploads/sigla folder (path + URL). The URL can be pointed at a CDN by Pro.
	 *
	 * @param bool $create Create the folder.
	 * @return array|WP_Error
	 */
	public static function dir( $create = true ) {
		$upload = wp_upload_dir( null, $create );
		if ( ! empty( $upload['error'] ) && $create ) {
			return new WP_Error( 'sigla_upload', $upload['error'] );
		}
		$path = trailingslashit( $upload['basedir'] ) . 'sigla';
		if ( $create && ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
			return new WP_Error( 'sigla_mkdir', __( 'Could not create the uploads/sigla folder.', 'sanctoria-sigla' ) );
		}
		if ( $create && ! file_exists( $path . '/index.php' ) ) {
			self::write( $path . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		return array(
			'path' => $path,
			'url'  => self::base_url(),
		);
	}

	/**
	 * Public base URL of uploads/sigla.
	 *
	 * @return string
	 */
	public static function base_url() {
		$upload = wp_upload_dir( null, false );
		$url    = trailingslashit( set_url_scheme( $upload['baseurl'] ) ) . 'sigla';
		/**
		 * Filter the public URL of the uploads/sigla folder (for example a CDN).
		 *
		 * @param string $url Base URL without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'sigla_base_url', $url ) );
	}

	/**
	 * Public URL for a path relative to uploads/sigla.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function url( $rel ) {
		return self::base_url() . '/' . ltrim( $rel, '/' );
	}

	/**
	 * Absolute path for a path relative to uploads/sigla.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function path( $rel ) {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . 'sigla/' . ltrim( $rel, '/' );
	}

	/**
	 * Write a file atomically (temp file, then rename).
	 *
	 * @param string $path Path.
	 * @param string $data Data.
	 * @return bool
	 */
	public static function write( $path, $data ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$tmp = $path . '.' . wp_generate_password( 6, false ) . '.tmp';
		if ( false === file_put_contents( $tmp, $data ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic write into uploads/sigla.
			return false;
		}
		if ( ! rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic swap.
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}

	/**
	 * Read a local file.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function read( $path ) {
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		return false === $data ? '' : $data;
	}

	/**
	 * Delete the hosted-font files in uploads/sigla (used by Revert). The font
	 * library and its preview cache are kept: they are fonts the admin added
	 * on purpose, not copies of the theme's fonts. Uninstall removes all.
	 *
	 * @param array $keep Top-level folder names to keep.
	 * @return bool
	 */
	public static function delete_all_files( $keep = array( 'library', 'previews' ) ) {
		$upload = wp_upload_dir( null, false );
		$dir    = trailingslashit( $upload['basedir'] ) . 'sigla';
		if ( ! is_dir( $dir ) ) {
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			return false;
		}
		global $wp_filesystem;
		if ( ! $keep ) {
			return (bool) $wp_filesystem->delete( $dir, true );
		}
		$ok = true;
		foreach ( (array) scandir( $dir ) as $entry ) {
			if ( '.' === $entry || '..' === $entry || 'index.php' === $entry || in_array( $entry, $keep, true ) ) {
				continue;
			}
			$ok = $wp_filesystem->delete( $dir . '/' . $entry, true ) && $ok;
		}
		return (bool) $ok;
	}

	/**
	 * Local paths that other Sanctoria plugins already serve fonts from.
	 * Sigla never rewrites, re-downloads, or unloads fonts under these paths.
	 *
	 * @return array Path fragments.
	 */
	public static function protected_paths() {
		$paths = array(
			'/porta-login-fonts/',      // Porta Pro login fonts (downloaded on an admin click).
			'/plugins/veila-pro/assets/fonts/', // Veila Pro bundled WOFF2 fonts.
			'/plugins/veila/assets/',
			'/plugins/porta/',
			'/plugins/porta-pro/',
		);
		/**
		 * Filter the local font paths Sigla must leave alone.
		 *
		 * @param array $paths Path fragments.
		 */
		return (array) apply_filters( 'sigla_protected_paths', $paths );
	}

	/**
	 * Is a URL inside a protected path?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_protected( $url ) {
		foreach ( self::protected_paths() as $frag ) {
			if ( false !== strpos( (string) $url, $frag ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Slug for a family name.
	 *
	 * @param string $family Family.
	 * @return string
	 */
	public static function slug( $family ) {
		$slug = sanitize_title( $family );
		return $slug ? $slug : 'font';
	}

	/**
	 * Human file size.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function size( $bytes ) {
		return size_format( max( 0, (int) $bytes ), $bytes >= 1048576 ? 1 : 0 );
	}

	/**
	 * Whether branding (credits, stylesheet comments, Sanctoria links) may show.
	 * Pro's white label turns this off.
	 *
	 * @return bool
	 */
	public static function show_branding() {
		/**
		 * Filter whether Sigla shows its own branding.
		 *
		 * @param bool $show Show.
		 */
		return (bool) apply_filters( 'sigla_show_branding', true );
	}

	/**
	 * Whether any Sanctoria plugin on this site is white-labeled. When true,
	 * Sigla hides every Sanctoria cross-promotion and upsell.
	 *
	 * @return bool
	 */
	public static function sanctoria_white_label_active() {
		/**
		 * Shared filter across Sanctoria plugins. Each Pro add-on returns true
		 * when its own white label is on.
		 *
		 * @param bool $active Active.
		 */
		return (bool) apply_filters( 'sanctoria_white_label_active', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared hook across Sanctoria plugins.
	}

	/**
	 * Plugin display name (white label can rename it).
	 *
	 * @return string
	 */
	public static function name() {
		/**
		 * Filter the plugin name shown in the admin.
		 *
		 * @param string $name Name.
		 */
		return (string) apply_filters( 'sigla_menu_label', __( 'Sanctoria Sigla', 'sanctoria-sigla' ) );
	}

	/**
	 * Is the emergency off switch defined in wp-config.php?
	 *
	 * @return bool
	 */
	public static function disabled() {
		return ( defined( 'SIGLA_DISABLE' ) && SIGLA_DISABLE ) || ( defined( 'SIGLA_DISABLED' ) && SIGLA_DISABLED );
	}
}

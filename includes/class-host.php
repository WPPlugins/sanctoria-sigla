<?php
/**
 * Hosting: download font stylesheets and files from the official hosts into
 * uploads/sigla/, build local stylesheets, and keep a manifest for revert.
 *
 * Downloads are all-or-nothing per stylesheet: if any file fails, the
 * previous good local copy (or the original remote stylesheet) stays in use.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font hosting.
 */
class Sigla_Host {

	const MANIFEST = 'sigla_manifest';
	const MAP      = 'sigla_map';
	const ERROR    = 'sigla_last_error';

	/**
	 * Stored manifest.
	 *
	 * @return array
	 */
	public static function manifest() {
		$m = get_option( self::MANIFEST, array() );
		if ( ! is_array( $m ) ) {
			$m = array();
		}
		return array_merge(
			array(
				'sources' => array(),
				'files'   => array(),
				'updated' => 0,
			),
			$m
		);
	}

	/**
	 * Front-end lookup map (small, autoloaded).
	 *
	 * @return array
	 */
	public static function map() {
		$m = get_option( self::MAP, array() );
		if ( ! is_array( $m ) ) {
			$m = array();
		}
		return array_merge(
			array(
				'css'     => array(),
				'files'   => array(),
				'preload' => array(),
			),
			$m
		);
	}

	/**
	 * Is anything hosted right now?
	 *
	 * @return bool
	 */
	public static function has_hosted() {
		$map = self::map();
		return ! empty( $map['css'] ) || ! empty( $map['files'] );
	}

	/**
	 * Download everything found by the last scan (plus anything hosted before)
	 * and rebuild the local stylesheets.
	 *
	 * @param array|null $scan  Scan result; the stored scan when null.
	 * @param bool       $force Download files again even if a local copy exists.
	 * @return array Report.
	 */
	public static function host( $scan = null, $force = false ) {
		if ( null === $scan ) {
			$scan = Sigla_Scanner::last();
		}
		$report = array(
			'hosted' => 0,
			'failed' => array(),
			'files'  => 0,
			'bytes'  => 0,
		);
		$dir    = Sigla_Util::dir( true );
		if ( is_wp_error( $dir ) ) {
			$report['failed']['uploads'] = $dir->get_error_message();
			update_option( self::ERROR, $report['failed'], false );
			return $report;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Admin-triggered download of many font files; some hosts disable set_time_limit.
		}

		$manifest = self::manifest();
		$wanted   = isset( $scan['css'] ) && is_array( $scan['css'] ) ? $scan['css'] : array();
		$scan_ok  = false;
		foreach ( (array) ( $scan['pages'] ?? array() ) as $page ) {
			if ( ! empty( $page['ok'] ) ) {
				$scan_ok = true;
				break;
			}
		}
		foreach ( $manifest['sources'] as $key => $src ) {
			if ( $scan_ok && ! isset( $wanted[ $key ] ) ) {
				// No longer requested by any scanned page: stop serving it. The
				// files stay on disk, so it is instant to host again.
				unset( $manifest['sources'][ $key ] );
				continue;
			}
			if ( ! isset( $wanted[ $key ] ) ) {
				$wanted[ $key ] = array(
					'url'      => $src['url'],
					'provider' => $src['provider'],
				);
			}
		}

		foreach ( $wanted as $key => $item ) {
			$existing = isset( $manifest['sources'][ $key ] ) ? $manifest['sources'][ $key ] : null;
			if ( $existing && ! $force && self::files_present( $existing ) ) {
				$manifest['sources'][ $key ]['pages'] = isset( $item['pages'] ) ? $item['pages'] : ( $existing['pages'] ?? array() );
				continue;
			}
			$result = self::download_source( $item['url'], $force );
			if ( is_wp_error( $result ) ) {
				$report['failed'][ $item['url'] ] = $result->get_error_message();
				continue; // Keep the previous good copy, or leave the remote stylesheet in place.
			}
			$result['provider']          = isset( $item['provider'] ) ? $item['provider'] : Sigla_Util::provider( $item['url'] );
			$result['pages']             = isset( $item['pages'] ) ? $item['pages'] : array();
			$result['via']               = isset( $item['via'] ) ? $item['via'] : 'html';
			$manifest['sources'][ $key ] = $result;
		}

		$files = isset( $scan['files'] ) && is_array( $scan['files'] ) ? $scan['files'] : array();
		foreach ( $files as $key => $item ) {
			if ( isset( $manifest['files'][ $key ] ) && ! $force && file_exists( Sigla_Util::path( $manifest['files'][ $key ]['file'] ) ) ) {
				continue;
			}
			/**
			 * Filter the URL Sigla downloads for a loose font file. Pro swaps
			 * TrueType / WOFF files for the WOFF2 file of the same face.
			 *
			 * @param string $url  Original URL.
			 * @param array  $item Scan item.
			 */
			$download = (string) apply_filters( 'sigla_file_download_url', $item['url'], $item );
			$got      = self::download_file( $download, 'inline', '' );
			if ( is_wp_error( $got ) ) {
				$report['failed'][ $item['url'] ] = $got->get_error_message();
				continue;
			}
			$manifest['files'][ $key ] = array(
				'url'      => $item['url'],
				'file'     => $got['file'],
				'bytes'    => $got['bytes'],
				'ms'       => $got['ms'],
				'provider' => Sigla_Util::provider( $item['url'] ),
			);
		}

		$manifest['updated'] = time();
		update_option( self::MANIFEST, $manifest, false );
		$built = self::rebuild();

		$report['hosted'] = count( $built['css'] );
		$report['files']  = count( $built['files'] );
		foreach ( $manifest['sources'] as $src ) {
			foreach ( $src['faces'] as $face ) {
				$report['bytes'] += isset( $face['bytes'] ) ? (int) $face['bytes'] : 0;
			}
		}
		update_option( self::ERROR, $report['failed'], false );

		/**
		 * Fires after Sigla hosted fonts.
		 *
		 * @param array $report   Report.
		 * @param array $manifest Manifest.
		 */
		do_action( 'sigla_hosted', $report, self::manifest() );
		return $report;
	}

	/**
	 * Are all files of a source on disk?
	 *
	 * @param array $source Source.
	 * @return bool
	 */
	public static function files_present( $source ) {
		if ( empty( $source['faces'] ) ) {
			return false;
		}
		foreach ( $source['faces'] as $face ) {
			if ( empty( $face['file'] ) || ! file_exists( Sigla_Util::path( $face['file'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Download one stylesheet and all its font files.
	 *
	 * @param string $url   Remote stylesheet URL.
	 * @param bool   $force Re-download files.
	 * @return array|WP_Error Source record.
	 */
	public static function download_source( $url, $force = false ) {
		$url = Sigla_Util::fetch_url( $url );
		if ( ! Sigla_Util::is_font_css( $url ) ) {
			return new WP_Error( 'sigla_host', __( 'Not a supported font stylesheet.', 'sanctoria-sigla' ) );
		}
		/**
		 * Filter the user agent used to request a font stylesheet.
		 *
		 * @param string $ua  User agent.
		 * @param string $url Stylesheet URL.
		 */
		$ua   = (string) apply_filters( 'sigla_css_user_agent', Sigla_Util::MODERN_UA, $url );
		$resp = Sigla_Util::get( $url, array( 'user-agent' => $ua ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$parsed = Sigla_Css::parse( $resp['body'] );
		if ( empty( $parsed['faces'] ) ) {
			return new WP_Error( 'sigla_empty', __( 'The font stylesheet had no @font-face rules.', 'sanctoria-sigla' ) );
		}
		$new   = array();
		$faces = array();
		foreach ( $parsed['faces'] as $face ) {
			$got = self::download_file( $face['remote'], $face['family'], $face['weight'] . '-' . $face['style'] . ( $face['subset'] ? '-' . $face['subset'] : '' ), $force );
			if ( is_wp_error( $got ) ) {
				foreach ( $new as $rel ) {
					wp_delete_file( Sigla_Util::path( $rel ) );
				}
				return $got;
			}
			if ( $got['new'] ) {
				$new[] = $got['file'];
			}
			$face['file']  = $got['file'];
			$face['bytes'] = $got['bytes'];
			$face['ms']    = $got['ms'];
			$face['sha1']  = $got['sha1'];
			$faces[]       = $face;
		}
		return array(
			'url'     => $url,
			'faces'   => $faces,
			'extra'   => $parsed['extra'],
			'css_ms'  => $resp['ms'],
			'hosted'  => time(),
			'license' => __( 'SIL Open Font License 1.1 or Apache 2.0 (see the font family page on the provider)', 'sanctoria-sigla' ),
		);
	}

	/**
	 * Download one font file from an allowed font host.
	 *
	 * @param string $url    Remote URL.
	 * @param string $family Family (folder name).
	 * @param string $label  Label used in the file name.
	 * @param bool   $force  Re-download.
	 * @return array|WP_Error { file, bytes, ms, sha1, new }
	 */
	public static function download_file( $url, $family, $label, $force = false ) {
		$url = Sigla_Util::clean_url( $url );
		if ( ! Sigla_Util::is_font_file( $url ) || 0 !== stripos( $url, 'https://' ) ) {
			return new WP_Error( 'sigla_file', __( 'Font file is not on a known font host.', 'sanctoria-sigla' ) );
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'woff2', 'woff', 'ttf', 'otf', 'eot' ), true ) ) {
			$ext = 'woff2';
		}
		$slug  = Sigla_Util::slug( $family );
		$label = sanitize_file_name( strtolower( str_replace( ' ', '_', (string) $label ) ) );
		$name  = $slug . ( $label ? '-' . $label : '' ) . '-' . substr( md5( $url ), 0, 10 ) . '.' . $ext;
		$rel   = 'fonts/' . $slug . '/' . $name;
		$abs   = Sigla_Util::path( $rel );
		if ( ! $force && file_exists( $abs ) && filesize( $abs ) > 0 ) {
			$bytes = (int) filesize( $abs );
			return array(
				'file'  => $rel,
				'bytes' => $bytes,
				'ms'    => 0,
				'sha1'  => sha1_file( $abs ),
				'new'   => false,
			);
		}
		$resp = Sigla_Util::get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$body = $resp['body'];
		if ( '' === $body || strlen( $body ) > Sigla_Util::MAX_FILE_BYTES ) {
			return new WP_Error( 'sigla_file', __( 'A font file was empty or too large.', 'sanctoria-sigla' ) );
		}
		if ( ! Sigla_Util::write( $abs, $body ) ) {
			return new WP_Error( 'sigla_write', __( 'Could not save a font file in uploads/sigla.', 'sanctoria-sigla' ) );
		}
		return array(
			'file'  => $rel,
			'bytes' => strlen( $body ),
			'ms'    => $resp['ms'],
			'sha1'  => sha1( $body ),
			'new'   => true,
		);
	}

	/**
	 * Rebuild every local stylesheet and the front-end map from the manifest.
	 * No downloads. A stylesheet that fails verification is left unmapped, so
	 * the original remote request keeps working.
	 *
	 * @return array Map.
	 */
	public static function rebuild() {
		$manifest = self::manifest();
		$map      = array(
			'css'     => array(),
			'files'   => array(),
			'preload' => array(),
		);
		foreach ( $manifest['sources'] as $key => $source ) {
			if ( empty( $source['faces'] ) || ! self::files_present( $source ) ) {
				continue;
			}
			$css = Sigla_Css::build( $source );
			if ( '' === trim( $css ) ) {
				// Every face was switched off: serve an empty local file so the
				// remote request is still replaced.
				$css = "/* No font faces selected. */\n";
			}
			// Verify every referenced file exists before publishing the stylesheet.
			$ok = true;
			if ( preg_match_all( "#url\\('\\.\\./([^']+)'\\)#", $css, $m ) ) {
				foreach ( $m[1] as $rel ) {
					if ( ! file_exists( Sigla_Util::path( $rel ) ) ) {
						$ok = false;
						break;
					}
				}
			}
			if ( ! $ok ) {
				continue;
			}
			$rel = 'css/' . substr( $key, 0, 12 ) . '.css';
			if ( ! Sigla_Util::write( Sigla_Util::path( $rel ), $css ) ) {
				continue;
			}
			$map['css'][ $key ] = array(
				'file' => $rel,
				'ver'  => substr( md5( $css ), 0, 8 ),
			);
		}
		foreach ( $manifest['files'] as $key => $file ) {
			if ( file_exists( Sigla_Util::path( $file['file'] ) ) ) {
				$map['files'][ $key ] = $file['file'];
			}
		}
		$map['preload'] = self::preload_files( $manifest );

		/**
		 * Filter the front-end map before it is saved. Pro adds rewritten
		 * stylesheet copies here.
		 *
		 * @param array $map      Map.
		 * @param array $manifest Manifest.
		 */
		$map = (array) apply_filters( 'sigla_map', $map, $manifest );
		update_option( self::MAP, $map, true );
		return $map;
	}

	/**
	 * Font files to preload: the families the user ticked, plus the first
	 * regular text face when automatic preload is on. At most four files.
	 *
	 * @param array $manifest Manifest.
	 * @return array Relative paths.
	 */
	public static function preload_files( $manifest ) {
		$s        = Sigla_Settings::get();
		$families = $s['preload'];
		$all      = array();
		foreach ( $manifest['sources'] as $source ) {
			foreach ( Sigla_Css::faces_to_serve( $source['faces'], $source ) as $face ) {
				$all[] = $face;
			}
		}
		if ( $s['preload_auto'] && $all ) {
			array_unshift( $families, Sigla_Settings::clean_token( $all[0]['family'] ) );
		}
		$out = array();
		foreach ( array_unique( $families ) as $family ) {
			$best = null;
			foreach ( $all as $face ) {
				if ( Sigla_Settings::clean_token( $face['family'] ) !== $family || 'normal' !== $face['style'] ) {
					continue;
				}
				if ( $face['subset'] && 'latin' !== $face['subset'] ) {
					continue;
				}
				if ( self::weight_covers( $face['weight'], 400 ) ) {
					$best = $face;
					break;
				}
				if ( ! $best ) {
					$best = $face;
				}
			}
			if ( $best && ! empty( $best['file'] ) && 'woff2' === $best['format'] ) {
				$out[] = $best['file'];
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 4 );
	}

	/**
	 * Does a font-weight value (single or "100 900" range) include a weight?
	 *
	 * @param string $weight Weight descriptor.
	 * @param int    $want   Weight.
	 * @return bool
	 */
	public static function weight_covers( $weight, $want ) {
		$weight = str_replace( array( 'normal', 'bold' ), array( '400', '700' ), (string) $weight );
		$parts  = preg_split( '/\s+/', trim( $weight ) );
		if ( 2 === count( $parts ) ) {
			return $want >= (int) $parts[0] && $want <= (int) $parts[1];
		}
		return (int) $parts[0] === (int) $want;
	}

	/**
	 * Revert: stop rewriting and optionally delete the downloaded files.
	 *
	 * @param bool $delete_files Delete uploads/sigla and the manifest.
	 */
	public static function revert( $delete_files = false ) {
		Sigla_Settings::update( array( 'mode' => 'off' ) );
		delete_option( self::MAP );
		delete_option( 'sigla_leftovers' );
		if ( $delete_files ) {
			Sigla_Util::delete_all_files();
			delete_option( self::MANIFEST );
		}
		Sigla_Cache::purge_all();
		/**
		 * Fires after Sigla reverted to the site's original fonts.
		 *
		 * @param bool $delete_files Whether files were deleted.
		 */
		do_action( 'sigla_reverted', $delete_files );
	}

	/**
	 * All families in the manifest with their faces, for the Fonts tab.
	 *
	 * @return array family => list of faces.
	 */
	public static function families() {
		$out = array();
		foreach ( self::manifest()['sources'] as $source ) {
			foreach ( $source['faces'] as $face ) {
				$out[ $face['family'] ][] = $face;
			}
		}
		ksort( $out );
		return $out;
	}
}

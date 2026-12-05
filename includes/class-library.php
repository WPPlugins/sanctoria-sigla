<?php
/**
 * Font library: Google Fonts the admin adds from the bundled catalog (and,
 * with Sigla Pro, fonts the admin uploads). Files live in
 * uploads/sigla/library/<family>/ and are served from this site only.
 *
 * Adding a family is all-or-nothing: every file is downloaded into a staging
 * folder and checked first. Only then is the folder swapped in and the
 * stylesheet rebuilt, so a failed download never leaves a half-added family
 * or a stylesheet that points at Google.
 *
 * Admin previews are cut server-side (Google's `text=` subset of the sample
 * line) and cached in uploads/sigla/previews/, so the admin's browser never
 * contacts Google either.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font library.
 */
class Sigla_Library {

	const OPTION        = 'sigla_library';
	const DIR           = 'library';
	const PREVIEWS      = 'previews';
	const MAX_FILES     = 300;
	const MAX_BYTES     = 52428800;
	const MAX_PREVIEWS  = 600;
	const PREVIEW_TEXT  = 'The quick brown fox jumps over the lazy dog 0123456789 AaBbGgQqRr';
	const STYLE_HANDLE  = 'sigla-library';
	const GOOGLE_CSS    = 'https://fonts.googleapis.com/css2';
	const CATALOG_FILE  = 'data/google-fonts.json';

	/**
	 * Catalog cache for this request.
	 *
	 * @var array|null
	 */
	private static $catalog = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'sigla_get_local_fonts', array( __CLASS__, 'api_fonts' ), 5 );
		add_action( 'update_option_' . Sigla_Settings::OPTION, array( __CLASS__, 'settings_changed' ), 10, 2 );
		if ( Sigla_Util::disabled() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue' ), 5 );
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'theme_json' ) );

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party hooks (Elementor, Astra, GeneratePress).
		add_filter( 'elementor/fonts/groups', array( __CLASS__, 'elementor_groups' ) );
		add_filter( 'elementor/fonts/additional_fonts', array( __CLASS__, 'elementor_fonts' ) );
		add_action( 'elementor/fonts/print_font_links/sigla', array( __CLASS__, 'enqueue' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue' ) );
		add_filter( 'astra_system_fonts', array( __CLASS__, 'astra_fonts' ) );
		add_filter( 'generate_typography_default_fonts', array( __CLASS__, 'generatepress_fonts' ) );
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Stored library.
	 *
	 * @return array { families: array slug => record, ver: string }
	 */
	public static function data() {
		$d = get_option( self::OPTION, array() );
		if ( ! is_array( $d ) ) {
			$d = array();
		}
		$d = array_merge(
			array(
				'families' => array(),
				'ver'      => '',
			),
			$d
		);
		if ( ! is_array( $d['families'] ) ) {
			$d['families'] = array();
		}
		return $d;
	}

	/**
	 * Library families keyed by slug, sorted by name.
	 *
	 * @return array
	 */
	public static function families() {
		$f = self::data()['families'];
		uasort(
			$f,
			static function ( $a, $b ) {
				return strcasecmp( $a['family'], $b['family'] );
			}
		);
		return $f;
	}

	/**
	 * Anything in the library?
	 *
	 * @return bool
	 */
	public static function has_fonts() {
		return (bool) self::data()['families'];
	}

	/**
	 * Path of a file inside uploads/sigla/library.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function path( $rel = '' ) {
		return Sigla_Util::path( self::DIR . '/' . ltrim( $rel, '/' ) );
	}

	/**
	 * Public URL of a file inside uploads/sigla/library.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function url( $rel = '' ) {
		return Sigla_Util::url( self::DIR . '/' . ltrim( $rel, '/' ) );
	}

	/**
	 * Generic CSS fallback for a catalog category.
	 *
	 * @param string $category Category.
	 * @return string
	 */
	public static function generic( $category ) {
		$map = array(
			'serif'       => 'serif',
			'monospace'   => 'monospace',
			'handwriting' => 'cursive',
			'cursive'     => 'cursive',
			'display'     => 'sans-serif',
			'sans-serif'  => 'sans-serif',
		);
		return isset( $map[ $category ] ) ? $map[ $category ] : 'sans-serif';
	}

	/**
	 * CSS font-family stack for a record.
	 *
	 * @param array $rec Record.
	 * @return string
	 */
	public static function stack( $rec ) {
		return "'" . str_replace( array( "'", '"', '\\', ';', '{', '}' ), '', $rec['family'] ) . "', " . self::generic( $rec['category'] ?? '' );
	}

	/**
	 * Preset slug used in the block editor (prefixed so it never collides
	 * with a theme's own preset slugs).
	 *
	 * @param array $rec Record.
	 * @return string
	 */
	public static function preset_slug( $rec ) {
		return 'sigla-' . $rec['slug'];
	}

	/* ------------------------------------------------------------------ */
	/* Catalog                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * The bundled Google Fonts catalog (no API key, no remote request).
	 *
	 * @return array { generated, count, fonts: list of [family, category, variants, subsets, axis?] }
	 */
	public static function catalog() {
		if ( null !== self::$catalog ) {
			return self::$catalog;
		}
		$raw  = Sigla_Util::read( SIGLA_DIR . self::CATALOG_FILE );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || empty( $data['fonts'] ) ) {
			$data = array(
				'generated' => '',
				'count'     => 0,
				'fonts'     => array(),
			);
		}
		self::$catalog = $data;
		return $data;
	}

	/**
	 * One catalog entry by exact family name.
	 *
	 * @param string $family Family.
	 * @return array|null { family, category, variants: string[], subsets: string[] }
	 */
	public static function catalog_family( $family ) {
		$family = trim( (string) $family );
		foreach ( self::catalog()['fonts'] as $row ) {
			if ( $row[0] === $family ) {
				return array(
					'family'   => $row[0],
					'category' => $row[1],
					'variants' => array_filter( explode( ',', (string) $row[2] ), 'strlen' ),
					'subsets'  => (array) $row[3],
				);
			}
		}
		return null;
	}

	/**
	 * Parse a variant token ("400", "700i") into weight and style.
	 *
	 * @param string $v Variant.
	 * @return array { weight, style }
	 */
	public static function variant_parts( $v ) {
		$v = (string) $v;
		return array(
			'weight' => (string) (int) rtrim( $v, 'i' ),
			'style'  => 'i' === substr( $v, -1 ) ? 'italic' : 'normal',
		);
	}

	/**
	 * Google css2 URL for a family and variants.
	 *
	 * @param string $family   Family.
	 * @param array  $variants Variant tokens.
	 * @param string $text     Optional text= subset (previews only).
	 * @return string
	 */
	public static function css2_url( $family, $variants, $text = '' ) {
		$ital  = false;
		$pairs = array();
		foreach ( $variants as $v ) {
			$p = self::variant_parts( $v );
			if ( 'italic' === $p['style'] ) {
				$ital = true;
			}
			$pairs[] = array( 'italic' === $p['style'] ? 1 : 0, (int) $p['weight'] );
		}
		usort(
			$pairs,
			static function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
			}
		);
		$spec = str_replace( '%20', '+', rawurlencode( $family ) );
		if ( $ital ) {
			$spec .= ':ital,wght@' . implode(
				';',
				array_map(
					static function ( $p ) {
						return $p[0] . ',' . $p[1];
					},
					$pairs
				)
			);
		} else {
			$spec .= ':wght@' . implode(
				';',
				array_map(
					static function ( $p ) {
						return (string) $p[1];
					},
					$pairs
				)
			);
		}
		$url = self::GOOGLE_CSS . '?family=' . $spec . '&display=swap';
		if ( '' !== $text ) {
			$url .= '&text=' . rawurlencode( $text );
		}
		return $url;
	}

	/* ------------------------------------------------------------------ */
	/* Adding and removing                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Is this a real WOFF2 file?
	 *
	 * @param string $bytes Bytes.
	 * @return bool
	 */
	public static function is_woff2( $bytes ) {
		if ( strlen( $bytes ) < 48 || 'wOF2' !== substr( $bytes, 0, 4 ) ) {
			return false;
		}
		$len = unpack( 'N', substr( $bytes, 8, 4 ) );
		return isset( $len[1] ) && (int) $len[1] === strlen( $bytes );
	}

	/**
	 * Add (or replace) a Google family in the library. All-or-nothing.
	 *
	 * @param string $family   Exact family name from the catalog.
	 * @param array  $variants Variant tokens such as 400, 700, 400i.
	 * @param array  $subsets  Character sets; empty = latin (+ latin-ext) or all.
	 * @return array|WP_Error The stored record.
	 */
	public static function add_google( $family, $variants, $subsets = array() ) {
		$entry = self::catalog_family( $family );
		if ( ! $entry ) {
			return new WP_Error( 'sigla_library', __( 'That family is not in the Google Fonts catalog that ships with Sigla.', 'sanctoria-sigla' ) );
		}
		$variants = array_values( array_intersect( $entry['variants'], array_map( 'strval', (array) $variants ) ) );
		if ( ! $variants ) {
			return new WP_Error( 'sigla_library', __( 'Pick at least one weight or style.', 'sanctoria-sigla' ) );
		}
		$subsets = array_values( array_intersect( $entry['subsets'], array_map( 'sanitize_key', (array) $subsets ) ) );
		if ( ! $subsets ) {
			$subsets = array_values( array_intersect( array( 'latin', 'latin-ext' ), $entry['subsets'] ) );
			if ( ! $subsets ) {
				$subsets = $entry['subsets'];
			}
		}
		$slug     = Sigla_Util::slug( $entry['family'] );
		$existing = self::data()['families'][ $slug ] ?? null;
		if ( $existing && 'google' !== ( $existing['source'] ?? '' ) ) {
			return new WP_Error( 'sigla_library', __( 'An uploaded font with this name is already in your library. Remove it first.', 'sanctoria-sigla' ) );
		}

		$url  = self::css2_url( $entry['family'], $variants );
		$resp = Sigla_Util::get( $url, array( 'user-agent' => Sigla_Util::MODERN_UA ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$parsed = Sigla_Css::parse( $resp['body'] );
		$faces  = array();
		foreach ( $parsed['faces'] as $face ) {
			$sub = (string) $face['subset'];
			// Named sets are filtered; numbered slices (CJK) and unlabeled faces are kept.
			if ( '' !== $sub && ! ctype_digit( $sub ) && ! in_array( $sub, $subsets, true ) ) {
				continue;
			}
			if ( 'woff2' !== $face['format'] || 'fonts.gstatic.com' !== Sigla_Util::host( $face['remote'] ) || 0 !== stripos( Sigla_Util::clean_url( $face['remote'] ), 'https://' ) ) {
				return new WP_Error( 'sigla_library', __( 'Google answered with a font format Sigla does not store. Nothing was added.', 'sanctoria-sigla' ) );
			}
			$faces[] = $face;
		}
		if ( ! $faces ) {
			return new WP_Error( 'sigla_library', __( 'Google returned no font files for that selection. Nothing was added.', 'sanctoria-sigla' ) );
		}
		$urls = array();
		foreach ( $faces as $face ) {
			$urls[ Sigla_Util::clean_url( $face['remote'] ) ] = true;
		}
		if ( count( $urls ) > self::MAX_FILES ) {
			/* translators: %d: number of files. */
			return new WP_Error( 'sigla_library', sprintf( __( 'That selection needs %d files, which is more than Sigla adds at once. Pick fewer weights or character sets.', 'sanctoria-sigla' ), count( $urls ) ) );
		}

		$staging = self::staging_dir();
		if ( is_wp_error( $staging ) ) {
			return $staging;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Admin-triggered download; some hosts disable set_time_limit.
		}
		$names = array();
		$total = 0;
		foreach ( array_keys( $urls ) as $remote ) {
			/**
			 * Filter a font file request before Sigla downloads it for the library
			 * (tests use this to simulate failures).
			 *
			 * @param string $remote Remote URL.
			 */
			$remote = (string) apply_filters( 'sigla_library_download_url', $remote );
			$got    = Sigla_Util::get( $remote, array( 'timeout' => 30 ) );
			if ( is_wp_error( $got ) ) {
				self::delete_dir( $staging );
				/* translators: %s: error message. */
				return new WP_Error( 'sigla_library', sprintf( __( 'A font file could not be downloaded (%s). Nothing was added, and nothing on the site changed.', 'sanctoria-sigla' ), $got->get_error_message() ) );
			}
			$body = $got['body'];
			if ( strlen( $body ) > Sigla_Util::MAX_FILE_BYTES || ! self::is_woff2( $body ) ) {
				self::delete_dir( $staging );
				return new WP_Error( 'sigla_library', __( 'A downloaded file was not a valid WOFF2 font. Nothing was added.', 'sanctoria-sigla' ) );
			}
			$total += strlen( $body );
			if ( $total > self::MAX_BYTES ) {
				self::delete_dir( $staging );
				return new WP_Error( 'sigla_library', __( 'That selection is larger than 50 MB. Pick fewer weights or character sets. Nothing was added.', 'sanctoria-sigla' ) );
			}
			$name = $slug . '-' . substr( md5( $remote ), 0, 12 ) . '.woff2';
			if ( ! Sigla_Util::write( $staging . '/' . $name, $body ) ) {
				self::delete_dir( $staging );
				return new WP_Error( 'sigla_write', __( 'Could not save a font file in uploads/sigla. Nothing was added.', 'sanctoria-sigla' ) );
			}
			$names[ $remote ] = array( $name, strlen( $body ) );
		}

		$rec_faces = array();
		foreach ( $faces as $face ) {
			$remote      = Sigla_Util::clean_url( $face['remote'] );
			$rec_faces[] = array(
				'weight'  => $face['weight'],
				'style'   => $face['style'],
				'stretch' => $face['stretch'],
				'subset'  => $face['subset'],
				'range'   => $face['range'],
				'file'    => $names[ $remote ][0],
				'format'  => 'woff2',
				'bytes'   => $names[ $remote ][1],
			);
		}
		$record = array(
			'family'   => $entry['family'],
			'slug'     => $slug,
			'source'   => 'google',
			'category' => $entry['category'],
			'variants' => $variants,
			'subsets'  => $subsets,
			'faces'    => $rec_faces,
			'bytes'    => $total,
			'added'    => $existing['added'] ?? time(),
			'updated'  => time(),
			'license'  => __( 'SIL Open Font License 1.1 or Apache 2.0 (see the family page on fonts.google.com)', 'sanctoria-sigla' ),
		);
		return self::commit_family( $record, $staging );
	}

	/**
	 * Create an empty staging folder inside uploads/sigla/library.
	 *
	 * @return string|WP_Error Absolute path.
	 */
	public static function staging_dir() {
		$dir = Sigla_Util::dir( true );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$base = self::path();
		if ( ! is_dir( $base ) && ! wp_mkdir_p( $base ) ) {
			return new WP_Error( 'sigla_mkdir', __( 'Could not create the uploads/sigla/library folder.', 'sanctoria-sigla' ) );
		}
		if ( ! file_exists( $base . 'index.php' ) ) {
			Sigla_Util::write( $base . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		$staging = $base . '.staging-' . strtolower( wp_generate_password( 10, false ) );
		if ( ! wp_mkdir_p( $staging ) ) {
			return new WP_Error( 'sigla_mkdir', __( 'Could not create a staging folder in uploads/sigla/library.', 'sanctoria-sigla' ) );
		}
		return $staging;
	}

	/**
	 * Swap a fully prepared staging folder in as a family's folder, store the
	 * record and rebuild the stylesheet. Used by the Google browser and by
	 * Sigla Pro uploads. The staging folder must hold every file the record's
	 * faces reference.
	 *
	 * @param array  $record  Family record.
	 * @param string $staging Staging folder (absolute).
	 * @return array|WP_Error Record.
	 */
	public static function commit_family( $record, $staging ) {
		$slug = Sigla_Util::slug( $record['slug'] ?? $record['family'] );
		if ( '' === $slug || empty( $record['faces'] ) ) {
			self::delete_dir( $staging );
			return new WP_Error( 'sigla_library', __( 'Nothing to add.', 'sanctoria-sigla' ) );
		}
		$record['slug'] = $slug;
		foreach ( $record['faces'] as $face ) {
			$file = (string) ( $face['file'] ?? '' );
			if ( '' === $file || basename( $file ) !== $file || ! preg_match( '/^[a-z0-9][a-z0-9._\-]*\.(woff2|woff|ttf|otf)$/', $file ) || ! is_file( $staging . '/' . $file ) || ! filesize( $staging . '/' . $file ) ) {
				self::delete_dir( $staging );
				return new WP_Error( 'sigla_library', __( 'A font file was missing before the swap. Nothing was added.', 'sanctoria-sigla' ) );
			}
		}
		$final = self::path( $slug );
		$old   = '';
		if ( is_dir( $final ) ) {
			$old = self::path( '.old-' . $slug . '-' . strtolower( wp_generate_password( 6, false ) ) );
			if ( ! rename( $final, $old ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic folder swap inside uploads/sigla.
				self::delete_dir( $staging );
				return new WP_Error( 'sigla_write', __( 'Could not replace the existing font folder. Nothing changed.', 'sanctoria-sigla' ) );
			}
		}
		if ( ! rename( $staging, $final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic folder swap inside uploads/sigla.
			if ( $old ) {
				rename( $old, $final ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Roll back.
			}
			self::delete_dir( $staging );
			return new WP_Error( 'sigla_write', __( 'Could not move the new font folder into place. Nothing changed.', 'sanctoria-sigla' ) );
		}
		$data                      = self::data();
		$data['families'][ $slug ] = $record;
		update_option( self::OPTION, $data, true );
		self::rebuild();
		if ( $old ) {
			self::delete_dir( $old );
		}
		Sigla_Cache::purge_all();
		/**
		 * Fires after a family was added to or replaced in the font library.
		 *
		 * @param array $record Family record.
		 */
		do_action( 'sigla_library_changed', $record );
		return $record;
	}

	/**
	 * Remove a family and its files.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function remove( $slug ) {
		$slug = sanitize_title( (string) $slug );
		$data = self::data();
		if ( '' === $slug || ! isset( $data['families'][ $slug ] ) ) {
			return false;
		}
		$record = $data['families'][ $slug ];
		unset( $data['families'][ $slug ] );
		update_option( self::OPTION, $data, true );
		self::rebuild(); // The stylesheet stops pointing at the files before they go.
		self::delete_dir( self::path( $slug ) );
		Sigla_Cache::purge_all();
		/** This action is documented in includes/class-library.php */
		do_action( 'sigla_library_changed', $record );
		return true;
	}

	/**
	 * Delete a folder inside uploads/sigla recursively.
	 *
	 * @param string $dir Absolute path.
	 * @return bool
	 */
	public static function delete_dir( $dir ) {
		$base = wp_normalize_path( Sigla_Util::path( '' ) );
		$dir  = wp_normalize_path( (string) $dir );
		if ( '' === $dir || 0 !== strpos( $dir, $base ) || strlen( $dir ) <= strlen( $base ) || ! is_dir( $dir ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			return false;
		}
		global $wp_filesystem;
		return (bool) $wp_filesystem->delete( $dir, true );
	}

	/* ------------------------------------------------------------------ */
	/* Stylesheets                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Rebuild library.css and each family's font.css from the stored records.
	 * Families with a missing file are left out (never a broken or remote URL).
	 *
	 * @return array Slugs written.
	 */
	public static function rebuild() {
		$data    = self::data();
		$display = (string) Sigla_Settings::get_value( 'font_display' );
		$all     = Sigla_Util::show_branding() ? "/* Font library served from this site by Sigla. */\n" : '';
		$written = array();
		foreach ( $data['families'] as $slug => $rec ) {
			$css = '';
			$ok  = true;
			foreach ( (array) $rec['faces'] as $face ) {
				$file = (string) $face['file'];
				if ( basename( $file ) !== $file || ! is_file( self::path( $slug . '/' . $file ) ) ) {
					$ok = false;
					break;
				}
				$face['family'] = $rec['family'];
				$face['subset'] = isset( $face['subset'] ) ? (string) $face['subset'] : '';
				$face['extra']  = array();
				$css           .= Sigla_Css::face_css( $face, $display, '{{SRC}}' . $file );
			}
			if ( ! $ok || '' === $css ) {
				continue;
			}
			if ( Sigla_Util::write( self::path( $slug . '/font.css' ), str_replace( '{{SRC}}', '', $css ) ) ) {
				$all      .= str_replace( '{{SRC}}', $slug . '/', $css );
				$written[] = $slug;
			}
		}
		$data['ver'] = $written ? substr( md5( $all ), 0, 10 ) : '';
		if ( $written ) {
			Sigla_Util::write( self::path( 'library.css' ), $all );
		} elseif ( file_exists( self::path( 'library.css' ) ) ) {
			wp_delete_file( self::path( 'library.css' ) );
		}
		$data['written'] = $written;
		update_option( self::OPTION, $data, true );
		return $written;
	}

	/**
	 * font-display changed in Sigla settings: rebuild the library stylesheet.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public static function settings_changed( $old, $new ) {
		$a = is_array( $old ) ? ( $old['font_display'] ?? '' ) : '';
		$b = is_array( $new ) ? ( $new['font_display'] ?? '' ) : '';
		if ( $a !== $b && self::has_fonts() ) {
			self::rebuild();
		}
	}

	/**
	 * Families whose stylesheet is live.
	 *
	 * @return array slug => record
	 */
	public static function live_families() {
		$data    = self::data();
		$written = isset( $data['written'] ) ? (array) $data['written'] : array();
		$out     = array();
		foreach ( self::families() as $slug => $rec ) {
			if ( in_array( $slug, $written, true ) ) {
				$out[ $slug ] = $rec;
			}
		}
		return $out;
	}

	/**
	 * Enqueue library.css (front end, block editor, Elementor editor).
	 */
	public static function enqueue() {
		$data = self::data();
		if ( '' === $data['ver'] || Sigla_Util::disabled() || ! file_exists( self::path( 'library.css' ) ) ) {
			return;
		}
		if ( ! wp_style_is( self::STYLE_HANDLE, 'enqueued' ) ) {
			wp_enqueue_style( self::STYLE_HANDLE, self::url( 'library.css' ), array(), $data['ver'] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Editors and builders                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Add library families as font-family presets (block editor, Site Editor,
	 * global styles). No fontFace entries: the faces come from library.css,
	 * so WordPress never prints a second copy or a remote URL.
	 *
	 * @param WP_Theme_JSON_Data $theme_json Theme data.
	 * @return WP_Theme_JSON_Data
	 */
	public static function theme_json( $theme_json ) {
		$fams = self::live_families();
		if ( ! $fams || ! is_object( $theme_json ) || ! method_exists( $theme_json, 'get_data' ) ) {
			return $theme_json;
		}
		$data     = $theme_json->get_data();
		$existing = isset( $data['settings']['typography']['fontFamilies'] ) && is_array( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
		if ( isset( $existing['theme'] ) && is_array( $existing['theme'] ) ) {
			$existing = $existing['theme'];
		}
		$slugs = array();
		foreach ( $existing as $preset ) {
			if ( isset( $preset['slug'] ) ) {
				$slugs[] = $preset['slug'];
			}
		}
		foreach ( $fams as $rec ) {
			$slug = self::preset_slug( $rec );
			if ( in_array( $slug, $slugs, true ) ) {
				continue;
			}
			$existing[] = array(
				'name'       => $rec['family'],
				'slug'       => $slug,
				'fontFamily' => self::stack( $rec ),
			);
		}
		return $theme_json->update_with(
			array(
				'version'  => isset( $data['version'] ) ? (int) $data['version'] : 2,
				'settings' => array(
					'typography' => array(
						'fontFamilies' => $existing,
					),
				),
			)
		);
	}

	/**
	 * Elementor font group.
	 *
	 * @param array $groups Groups.
	 * @return array
	 */
	public static function elementor_groups( $groups ) {
		if ( self::live_families() ) {
			/* translators: %s: plugin name (white label can rename it). */
			$groups = array( 'sigla' => sprintf( __( '%s (local)', 'sanctoria-sigla' ), Sigla_Util::name() ) ) + (array) $groups;
		}
		return $groups;
	}

	/**
	 * Elementor font list. A library family replaces Elementor's Google entry
	 * of the same name, so Elementor stops requesting it from Google.
	 *
	 * @param array $fonts family => group.
	 * @return array
	 */
	public static function elementor_fonts( $fonts ) {
		foreach ( self::live_families() as $rec ) {
			$fonts[ $rec['family'] ] = 'sigla';
		}
		return $fonts;
	}

	/**
	 * Astra Customizer font list.
	 *
	 * @param array $fonts Fonts.
	 * @return array
	 */
	public static function astra_fonts( $fonts ) {
		foreach ( self::live_families() as $rec ) {
			$fonts[ $rec['family'] ] = array(
				'fallback' => self::generic( $rec['category'] ?? '' ),
				'weights'  => self::weights( $rec ),
			);
		}
		return $fonts;
	}

	/**
	 * GeneratePress Customizer font list.
	 *
	 * @param array $fonts Fonts.
	 * @return array
	 */
	public static function generatepress_fonts( $fonts ) {
		foreach ( self::live_families() as $rec ) {
			$fonts[] = $rec['family'];
		}
		return array_values( array_unique( (array) $fonts ) );
	}

	/**
	 * Distinct weights of a record.
	 *
	 * @param array $rec Record.
	 * @return array
	 */
	public static function weights( $rec ) {
		$w = array();
		foreach ( (array) $rec['faces'] as $f ) {
			$w[] = (string) $f['weight'];
		}
		$w = array_values( array_unique( $w ) );
		sort( $w, SORT_NATURAL );
		return $w;
	}

	/**
	 * Distinct "weight style" labels of a record (for the admin list).
	 *
	 * @param array $rec Record.
	 * @return array
	 */
	public static function style_labels( $rec ) {
		$out = array();
		foreach ( (array) $rec['faces'] as $f ) {
			$out[ ( 'italic' === $f['style'] ? 1 : 0 ) . '|' . str_pad( (string) $f['weight'], 3, '0', STR_PAD_LEFT ) ] = $f['weight'] . ( 'italic' === $f['style'] ? ' ' . __( 'italic', 'sanctoria-sigla' ) : '' );
		}
		ksort( $out );
		return array_values( $out );
	}

	/* ------------------------------------------------------------------ */
	/* Public API for other plugins (for example a future Porta release)   */
	/* ------------------------------------------------------------------ */

	/**
	 * Callback for the `sigla_get_local_fonts` filter.
	 *
	 * Usage from another plugin (safe when Sigla is not installed):
	 * `$fonts = apply_filters( 'sigla_get_local_fonts', array() );`
	 *
	 * @param array $fonts Fonts from earlier callbacks.
	 * @return array List of { family, slug, source, category, stack, css_url, library_css_url, weights, styles, faces }.
	 */
	public static function api_fonts( $fonts ) {
		$fonts = is_array( $fonts ) ? $fonts : array();
		if ( Sigla_Util::disabled() ) {
			return $fonts;
		}
		foreach ( self::live_families() as $slug => $rec ) {
			$styles = array();
			$faces  = array();
			foreach ( (array) $rec['faces'] as $f ) {
				$styles[]                                = $f['style'];
				$faces[ $f['weight'] . '|' . $f['style'] ] = array(
					'weight' => (string) $f['weight'],
					'style'  => $f['style'],
				);
			}
			$fonts[] = array(
				'family'          => $rec['family'],
				'slug'            => $slug,
				'source'          => $rec['source'],
				'category'        => $rec['category'] ?? '',
				'stack'           => self::stack( $rec ),
				'css_url'         => self::url( $slug . '/font.css' ) . '?ver=' . rawurlencode( (string) self::data()['ver'] ),
				'library_css_url' => self::url( 'library.css' ) . '?ver=' . rawurlencode( (string) self::data()['ver'] ),
				'weights'         => self::weights( $rec ),
				'styles'          => array_values( array_unique( $styles ) ),
				'faces'           => array_values( $faces ),
			);
		}
		return $fonts;
	}

	/* ------------------------------------------------------------------ */
	/* Admin previews (server-side, cached)                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Preview faces for a family: a tiny subset of the sample line, cut by
	 * Google's text= option and cached in uploads/sigla/previews/.
	 *
	 * @param string $family   Family.
	 * @param array  $variants Variants (at most 18).
	 * @return array|WP_Error List of { weight, style, url }.
	 */
	public static function preview( $family, $variants ) {
		$entry = self::catalog_family( $family );
		if ( ! $entry ) {
			return new WP_Error( 'sigla_library', __( 'Unknown family.', 'sanctoria-sigla' ) );
		}
		$variants = array_slice( array_values( array_intersect( $entry['variants'], array_map( 'strval', (array) $variants ) ) ), 0, 18 );
		if ( ! $variants ) {
			$variants = in_array( '400', $entry['variants'], true ) ? array( '400' ) : array( $entry['variants'][0] );
		}
		$text = $entry['family'] . ' ' . self::PREVIEW_TEXT;
		$key  = md5( $entry['family'] . '|' . implode( ',', $variants ) . '|' . $text );
		$dir  = Sigla_Util::path( self::PREVIEWS );
		$idx  = $dir . '/' . $key . '.json';
		$hit  = json_decode( Sigla_Util::read( $idx ), true );
		if ( is_array( $hit ) && $hit ) {
			$fine = true;
			foreach ( $hit as $f ) {
				if ( ! is_file( $dir . '/' . $f['file'] ) ) {
					$fine = false;
				}
			}
			if ( $fine ) {
				return self::preview_urls( $hit );
			}
		}
		if ( is_wp_error( Sigla_Util::dir( true ) ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			return new WP_Error( 'sigla_mkdir', __( 'Could not create uploads/sigla/previews.', 'sanctoria-sigla' ) );
		}
		self::prune_previews( $dir );
		$resp = Sigla_Util::get( self::css2_url( $entry['family'], $variants, $text ), array( 'timeout' => 15 ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$parsed = Sigla_Css::parse( $resp['body'] );
		$out    = array();
		$saved  = array();
		foreach ( $parsed['faces'] as $face ) {
			$remote = Sigla_Util::clean_url( $face['remote'] );
			if ( 'fonts.gstatic.com' !== Sigla_Util::host( $remote ) ) {
				continue;
			}
			$name = $key . '-' . substr( md5( $remote ), 0, 8 ) . '.woff2';
			if ( ! isset( $saved[ $name ] ) ) {
				$got = Sigla_Util::get( $remote, array( 'timeout' => 15 ) );
				if ( is_wp_error( $got ) || ! self::is_woff2( $got['body'] ) || strlen( $got['body'] ) > 1048576 || ! Sigla_Util::write( $dir . '/' . $name, $got['body'] ) ) {
					continue;
				}
				$saved[ $name ] = true;
			}
			$out[] = array(
				'weight' => $face['weight'],
				'style'  => $face['style'],
				'file'   => $name,
			);
		}
		if ( ! $out ) {
			return new WP_Error( 'sigla_library', __( 'No preview available.', 'sanctoria-sigla' ) );
		}
		Sigla_Util::write( $idx, wp_json_encode( $out ) );
		return self::preview_urls( $out );
	}

	/**
	 * Turn cached preview records into local URLs.
	 *
	 * @param array $faces Faces.
	 * @return array
	 */
	private static function preview_urls( $faces ) {
		$out = array();
		foreach ( $faces as $f ) {
			$out[] = array(
				'weight' => (string) $f['weight'],
				'style'  => (string) $f['style'],
				'url'    => Sigla_Util::url( self::PREVIEWS . '/' . $f['file'] ),
			);
		}
		return $out;
	}

	/**
	 * Keep the preview cache small: when it grows past the limit, delete the
	 * oldest half.
	 *
	 * @param string $dir Previews folder.
	 */
	private static function prune_previews( $dir ) {
		$idx = glob( $dir . '/*.json' );
		if ( ! $idx || count( $idx ) < self::MAX_PREVIEWS ) {
			return;
		}
		usort(
			$idx,
			static function ( $a, $b ) {
				return filemtime( $a ) - filemtime( $b );
			}
		);
		foreach ( array_slice( $idx, 0, (int) ( count( $idx ) / 2 ) ) as $file ) {
			$key = basename( $file, '.json' );
			foreach ( (array) glob( $dir . '/' . $key . '-*.woff2' ) as $font ) {
				wp_delete_file( $font );
			}
			wp_delete_file( $file );
		}
	}
}

/**
 * Fonts in Sigla's local font library, for other plugins.
 *
 * @return array See Sigla_Library::api_fonts().
 */
function sigla_get_local_fonts() {
	/**
	 * Local fonts Sigla serves from this site.
	 *
	 * @param array $fonts Fonts.
	 */
	return (array) apply_filters( 'sigla_get_local_fonts', array() );
}

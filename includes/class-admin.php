<?php
/**
 * Settings screen (Settings > Sanctoria Sigla).
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI and form handlers.
 */
class Sigla_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SIGLA_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'wp_ajax_sigla_dismiss_upsell', array( __CLASS__, 'dismiss_upsell' ) );
		add_action( 'wp_ajax_sigla_library_preview', array( __CLASS__, 'ajax_library_preview' ) );
		foreach ( array( 'scan', 'host', 'publish', 'test', 'revert', 'save_fonts', 'save_tools', 'privacy_scan', 'check', 'clear_leftovers', 'library_add', 'library_remove' ) as $action ) {
			add_action( 'admin_post_sigla_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Add Settings > Sanctoria Sigla.
	 */
	public static function menu() {
		add_options_page( Sigla_Util::name(), Sigla_Util::name(), 'manage_options', 'sigla', array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings URL.
	 *
	 * @param string $tab Tab id.
	 * @return string
	 */
	public static function settings_url( $tab = '' ) {
		$url = admin_url( 'options-general.php?page=sigla' );
		return $tab ? $url . '#sigla-tab-' . $tab : $url;
	}

	/**
	 * Settings link before Deactivate.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'sanctoria-sigla' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Settings link in the row meta.
	 *
	 * @param array  $links Links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( SIGLA_FILE ) === $file && current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'sanctoria-sigla' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Assets for the settings page only.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_sigla' !== $hook ) {
			return;
		}
		$css = SIGLA_DIR . 'admin/css/admin.css';
		$js  = SIGLA_DIR . 'admin/js/admin.js';
		wp_enqueue_style( 'sigla-admin', SIGLA_URL . 'admin/css/admin.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : SIGLA_VERSION );
		wp_enqueue_script( 'sigla-admin', SIGLA_URL . 'admin/js/admin.js', array(), file_exists( $js ) ? (string) filemtime( $js ) : SIGLA_VERSION, true );
		wp_localize_script(
			'sigla-admin',
			'siglaAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'working' => __( 'Working… this can take a minute.', 'sanctoria-sigla' ),
			)
		);
		// The library's own stylesheet, so "Your fonts" shows each family in its font.
		Sigla_Library::enqueue();
		$lib = SIGLA_DIR . 'admin/js/library.js';
		wp_enqueue_script( 'sigla-library', SIGLA_URL . 'admin/js/library.js', array(), file_exists( $lib ) ? (string) filemtime( $lib ) : SIGLA_VERSION, true );
		$owned = array();
		foreach ( Sigla_Library::families() as $rec ) {
			if ( 'google' === $rec['source'] ) {
				$owned[ $rec['family'] ] = array(
					'variants' => array_values( (array) $rec['variants'] ),
					'subsets'  => array_values( (array) $rec['subsets'] ),
				);
			}
		}
		wp_localize_script(
			'sigla-library',
			'siglaLibrary',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'catalogUrl' => SIGLA_URL . Sigla_Library::CATALOG_FILE . '?ver=' . SIGLA_VERSION,
				'nonce'      => wp_create_nonce( 'sigla_library_preview' ),
				'sample'     => Sigla_Library::PREVIEW_TEXT,
				'owned'      => $owned,
				'i18n'       => array(
					'loading'    => __( 'Loading the catalog…', 'sanctoria-sigla' ),
					'failed'     => __( 'The catalog could not be loaded.', 'sanctoria-sigla' ),
					/* translators: %1$d: shown, %2$d: matching families. */
					'count'      => __( 'Showing %1$d of %2$d families', 'sanctoria-sigla' ),
					'more'       => __( 'Show more', 'sanctoria-sigla' ),
					'choose'     => __( 'Choose styles', 'sanctoria-sigla' ),
					'close'      => __( 'Close', 'sanctoria-sigla' ),
					'add'        => __( 'Add to site', 'sanctoria-sigla' ),
					'update'     => __( 'Update on site', 'sanctoria-sigla' ),
					'inLibrary'  => __( 'In your library', 'sanctoria-sigla' ),
					'styles'     => __( 'Weights and styles', 'sanctoria-sigla' ),
					'subsets'    => __( 'Character sets', 'sanctoria-sigla' ),
					'italic'     => __( 'italic', 'sanctoria-sigla' ),
					/* translators: %d: number of styles. */
					'nStyles'    => __( '%d styles', 'sanctoria-sigla' ),
					'variable'   => __( 'variable', 'sanctoria-sigla' ),
					'noResults'  => __( 'No families match.', 'sanctoria-sigla' ),
					'pickStyle'  => __( 'Pick at least one weight or style.', 'sanctoria-sigla' ),
					'subsetHelp' => __( 'Browsers only download a set when a page uses it, but each set adds files on your server.', 'sanctoria-sigla' ),
					'working'    => __( 'Downloading to your server…', 'sanctoria-sigla' ),
					'search'        => __( 'Search families', 'sanctoria-sigla' ),
					'category'      => __( 'Category', 'sanctoria-sigla' ),
					'allCats'       => __( 'All categories', 'sanctoria-sigla' ),
					'sort'          => __( 'Sort', 'sanctoria-sigla' ),
					'popular'       => __( 'Popular', 'sanctoria-sigla' ),
					'az'            => __( 'A–Z', 'sanctoria-sigla' ),
					'confirmRemove' => __( 'Remove this font and its files from your site?', 'sanctoria-sigla' ),
				),
				'categories' => array(
					'sans-serif'  => __( 'Sans serif', 'sanctoria-sigla' ),
					'serif'       => __( 'Serif', 'sanctoria-sigla' ),
					'display'     => __( 'Display', 'sanctoria-sigla' ),
					'handwriting' => __( 'Handwriting', 'sanctoria-sigla' ),
					'monospace'   => __( 'Monospace', 'sanctoria-sigla' ),
				),
				'addAction'  => admin_url( 'admin-post.php' ),
				'addNonce'   => wp_create_nonce( 'sigla_library_add' ),
			)
		);
	}

	/**
	 * Free tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'overview' => __( 'Overview', 'sanctoria-sigla' ),
			'fonts'    => __( 'Fonts', 'sanctoria-sigla' ),
			'library'  => __( 'Font library', 'sanctoria-sigla' ),
			'privacy'  => __( 'Privacy scan', 'sanctoria-sigla' ),
			'tools'    => __( 'Tools', 'sanctoria-sigla' ),
		);
		/**
		 * Filter settings tabs. Pro adds its own.
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters( 'sigla_settings_tabs', $tabs );
	}

	/**
	 * Check capability and nonce for a form action.
	 *
	 * @param string $action Action.
	 */
	public static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sanctoria-sigla' ), 403 );
		}
		check_admin_referer( 'sigla_' . $action );
	}

	/**
	 * Store a notice for the current user and redirect to a tab.
	 *
	 * @param string $type success|error|warning|info.
	 * @param string $text Text.
	 * @param string $tab  Tab.
	 */
	public static function done( $type, $text, $tab = 'overview' ) {
		self::notice( $type, $text );
		wp_safe_redirect( self::settings_url( $tab ) );
		exit;
	}

	/**
	 * Queue a notice.
	 *
	 * @param string $type Type.
	 * @param string $text Text.
	 */
	public static function notice( $type, $text ) {
		$key   = 'sigla_notice_' . get_current_user_id();
		$queue = get_transient( $key );
		$queue = is_array( $queue ) ? $queue : array();
		$queue[] = array(
			'type' => $type,
			'text' => $text,
		);
		set_transient( $key, $queue, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Show queued notices and the kill-switch warning.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( Sigla_Util::disabled() && $screen && in_array( $screen->id, array( 'settings_page_sigla', 'plugins', 'dashboard' ), true ) ) {
			/* translators: %s: plugin name. */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( '%s is switched off by SIGLA_DISABLE in wp-config.php. Visitors get the theme\'s original font requests until that line is removed.', 'sanctoria-sigla' ), Sigla_Util::name() ) ) . '</p></div>';
		}
		if ( ! $screen || 'settings_page_sigla' !== $screen->id ) {
			return;
		}
		$key   = 'sigla_notice_' . get_current_user_id();
		$queue = get_transient( $key );
		if ( ! is_array( $queue ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $queue as $n ) {
			$class = in_array( $n['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $n['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $class ) . ' is-dismissible"><p>' . wp_kses( $n['text'], array( 'strong' => array(), 'code' => array(), 'br' => array() ) ) . '</p></div>';
		}
	}

	/**
	 * Dismiss the Pro note.
	 */
	public static function dismiss_upsell() {
		check_ajax_referer( 'sigla_dismiss_upsell', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), 'sigla_upsell_dismissed', 1 );
		wp_send_json_success();
	}

	/* ------------------------------------------------------------------ */
	/* Form handlers                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Scan only.
	 */
	public static function handle_scan() {
		self::guard( 'scan' );
		$scan = Sigla_Scanner::run();
		self::done( 'success', self::scan_summary( $scan ) );
	}

	/**
	 * Scan, then host in test mode (or refresh files when already live).
	 */
	public static function handle_host() {
		self::guard( 'host' );
		$scan = Sigla_Scanner::run();
		if ( empty( $scan['css'] ) && empty( $scan['files'] ) && ! Sigla_Host::has_hosted() ) {
			self::done( 'info', self::scan_summary( $scan ) . ' ' . __( 'There was nothing to host.', 'sanctoria-sigla' ) );
		}
		$report = Sigla_Host::host( $scan );
		if ( 'off' === Sigla_Settings::get_value( 'mode' ) ) {
			Sigla_Settings::update( array( 'mode' => 'test' ) );
		}
		delete_option( Sigla_Rewriter::LEFTOVERS );
		$purged = Sigla_Cache::purge_all();
		/* translators: 1: number of stylesheets, 2: number of loose font files, 3: total size. */
		$text = sprintf( __( 'Hosted %1$d font stylesheet(s) and %2$d loose font file(s) on your server (%3$s).', 'sanctoria-sigla' ), $report['hosted'], $report['files'], Sigla_Util::size( $report['bytes'] ) );
		if ( 'test' === Sigla_Settings::get_value( 'mode' ) ) {
			$text .= ' ' . __( 'Test mode is on: only administrators see the local fonts. Check a few pages, then click Publish.', 'sanctoria-sigla' );
		}
		if ( $report['failed'] ) {
			/* translators: %d: number of failures. */
			$text .= '<br>' . sprintf( __( '%d download(s) failed. Those fonts keep loading from their original host until the next try; nothing was broken.', 'sanctoria-sigla' ), count( $report['failed'] ) );
		}
		if ( $purged ) {
			/* translators: %s: list of caches. */
			$text .= '<br>' . sprintf( __( 'Cleared: %s.', 'sanctoria-sigla' ), implode( ', ', $purged ) );
		}
		self::done( $report['failed'] ? 'warning' : 'success', $text );
	}

	/**
	 * Publish to everyone.
	 */
	public static function handle_publish() {
		self::guard( 'publish' );
		if ( ! Sigla_Host::has_hosted() ) {
			self::done( 'error', __( 'Host the fonts first.', 'sanctoria-sigla' ) );
		}
		Sigla_Settings::update( array( 'mode' => 'live' ) );
		Sigla_Cache::purge_all();
		self::done( 'success', __( 'Published. Every visitor now gets the fonts from your own server.', 'sanctoria-sigla' ) );
	}

	/**
	 * Back to test mode.
	 */
	public static function handle_test() {
		self::guard( 'test' );
		Sigla_Settings::update( array( 'mode' => Sigla_Host::has_hosted() ? 'test' : 'off' ) );
		Sigla_Cache::purge_all();
		self::done( 'success', __( 'Test mode: only administrators see the local fonts. Visitors get the original requests.', 'sanctoria-sigla' ) );
	}

	/**
	 * Revert.
	 */
	public static function handle_revert() {
		self::guard( 'revert' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checked in self::guard().
		$delete = ! empty( $_POST['sigla_delete_files'] );
		Sigla_Host::revert( $delete );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$text = $delete ? __( 'Reverted. The original font requests are back and the local copies were deleted.', 'sanctoria-sigla' ) : __( 'Reverted. The original font requests are back. The local copies are kept, so hosting again is instant.', 'sanctoria-sigla' );
		self::done( 'success', $text . ' ' . __( 'Page caches were asked to clear; if you use a CDN cache, purge it too.', 'sanctoria-sigla' ) );
	}

	/**
	 * Save font options and rebuild local stylesheets.
	 */
	public static function handle_save_fonts() {
		self::guard( 'save_fonts' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checked in self::guard().
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Sigla_Settings::sanitize().
		$post = wp_unslash( $_POST );
		// phpcs:enable
		Sigla_Settings::update(
			array(
				'font_display'    => isset( $post['font_display'] ) ? sanitize_key( $post['font_display'] ) : 'swap',
				'preload_auto'    => empty( $post['preload_auto'] ) ? 0 : 1,
				'preload'         => isset( $post['preload'] ) ? (array) $post['preload'] : array(),
				'unload_families' => isset( $post['unload_families'] ) ? (array) $post['unload_families'] : array(),
				'unload_faces'    => isset( $post['unload_faces'] ) ? (array) $post['unload_faces'] : array(),
				'drop_subsets'    => isset( $post['drop_subsets'] ) ? (array) $post['drop_subsets'] : array(),
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		Sigla_Host::rebuild();
		Sigla_Cache::purge_all();
		self::done( 'success', __( 'Font settings saved and the local stylesheets rebuilt.', 'sanctoria-sigla' ), 'fonts' );
	}

	/**
	 * Save tool options.
	 */
	public static function handle_save_tools() {
		self::guard( 'save_tools' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checked in self::guard().
		Sigla_Settings::update(
			array(
				'remove_hints' => empty( $_POST['remove_hints'] ) ? 0 : 1,
				'admin_bar'    => empty( $_POST['admin_bar'] ) ? 0 : 1,
				'extra_urls'   => isset( $_POST['extra_urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['extra_urls'] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::done( 'success', __( 'Settings saved.', 'sanctoria-sigla' ), 'tools' );
	}

	/**
	 * Privacy scan.
	 */
	public static function handle_privacy_scan() {
		self::guard( 'privacy_scan' );
		$r = Sigla_Privacy::run();
		$n = Sigla_Privacy::count_services( $r );
		/* translators: %d: number of services. */
		self::done( 'success', sprintf( _n( 'Privacy scan done: the scanned pages contact %d outside service.', 'Privacy scan done: the scanned pages contact %d outside services.', $n, 'sanctoria-sigla' ), $n ), 'privacy' );
	}

	/**
	 * Check sample pages for leftover font requests.
	 */
	public static function handle_check() {
		self::guard( 'check' );
		$r = Sigla_Scanner::check();
		set_transient( 'sigla_check_' . get_current_user_id(), $r, HOUR_IN_SECONDS );
		$failed = (int) ( $r['failed'] ?? 0 );
		$pages  = (int) $r['pages'];
		// Only clear the leftover warning when every sample page was fetched.
		if ( $failed || 0 === $pages ) {
			if ( $r['remaining'] ) {
				/* translators: 1: number of leftover font URLs, 2: number of pages that could not be fetched. */
				self::done(
					'warning',
					sprintf(
						__( '%1$d font request(s) would still reach a font host. %2$d page(s) could not be checked, so the leftover warning was left in place. Click "Scan & host fonts" to host them; the list is below.', 'sanctoria-sigla' ),
						count( $r['remaining'] ),
						$failed
					)
				);
			}
			if ( $failed ) {
				/* translators: 1: pages checked, 2: pages that failed. */
				self::done(
					'warning',
					sprintf(
						__( 'Checked %1$d page(s), but %2$d page(s) could not be fetched. The leftover warning was left in place.', 'sanctoria-sigla' ),
						$pages,
						$failed
					)
				);
			}
			self::done( 'warning', __( 'No pages could be checked. The leftover warning was left in place.', 'sanctoria-sigla' ) );
		}
		if ( ! $r['remaining'] ) {
			delete_option( Sigla_Rewriter::LEFTOVERS );
			/* translators: %d: pages checked. */
			self::done( 'success', sprintf( __( 'Checked %d page(s): no requests to Google, Bunny, or WordPress.com font hosts remain when Sigla is published.', 'sanctoria-sigla' ), $r['pages'] ) );
		}
		/* translators: %d: number of URLs. */
		self::done( 'warning', sprintf( __( '%d font request(s) would still reach a font host. Click "Scan & host fonts" to host them; the list is below.', 'sanctoria-sigla' ), count( $r['remaining'] ) ) );
	}

	/**
	 * Clear the leftover warning.
	 */
	public static function handle_clear_leftovers() {
		self::guard( 'clear_leftovers' );
		delete_option( Sigla_Rewriter::LEFTOVERS );
		self::done( 'success', __( 'Warning cleared.', 'sanctoria-sigla' ) );
	}

	/**
	 * Add a Google family to the font library.
	 */
	public static function handle_library_add() {
		self::guard( 'library_add' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checked in self::guard().
		$family   = isset( $_POST['family'] ) ? sanitize_text_field( wp_unslash( $_POST['family'] ) ) : '';
		$variants = isset( $_POST['variants'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['variants'] ) ) : array();
		$subsets  = isset( $_POST['subsets'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['subsets'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$r = Sigla_Library::add_google( $family, $variants, $subsets );
		if ( is_wp_error( $r ) ) {
			self::done( 'error', esc_html( $r->get_error_message() ), 'library' );
		}
		/* translators: 1: family, 2: number of files, 3: size. */
		self::done( 'success', sprintf( __( 'Added <strong>%1$s</strong>: %2$d file(s), %3$s, stored on your server. It is now in the block editor, Elementor, and the font list of supported themes.', 'sanctoria-sigla' ), esc_html( $r['family'] ), count( array_unique( wp_list_pluck( $r['faces'], 'file' ) ) ), esc_html( Sigla_Util::size( $r['bytes'] ) ) ), 'library' );
	}

	/**
	 * Remove a family from the font library.
	 */
	public static function handle_library_remove() {
		self::guard( 'library_remove' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checked in self::guard().
		$slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$fams = Sigla_Library::families();
		$name = isset( $fams[ $slug ] ) ? $fams[ $slug ]['family'] : $slug;
		if ( ! Sigla_Library::remove( $slug ) ) {
			self::done( 'error', __( 'That font is not in the library.', 'sanctoria-sigla' ), 'library' );
		}
		/* translators: %s: family. */
		self::done( 'success', sprintf( __( 'Removed <strong>%s</strong> and its files. Text that used it falls back to the next font in its stack.', 'sanctoria-sigla' ), esc_html( $name ) ), 'library' );
	}

	/**
	 * AJAX: cached local preview faces for one family (admin only).
	 */
	public static function ajax_library_preview() {
		check_ajax_referer( 'sigla_library_preview', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$family   = isset( $_POST['family'] ) ? sanitize_text_field( wp_unslash( $_POST['family'] ) ) : '';
		$variants = isset( $_POST['variants'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['variants'] ) ) ) ) : array();
		$r        = Sigla_Library::preview( $family, $variants );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		wp_send_json_success( $r );
	}

	/**
	 * One-line scan summary.
	 *
	 * @param array $scan Scan.
	 * @return string
	 */
	public static function scan_summary( $scan ) {
		$pages = isset( $scan['pages'] ) ? count( $scan['pages'] ) : 0;
		$css   = isset( $scan['css'] ) ? count( $scan['css'] ) : 0;
		$files = isset( $scan['files'] ) ? count( $scan['files'] ) : 0;
		/* translators: 1: pages, 2: stylesheets, 3: files. */
		$text = sprintf( __( 'Scanned %1$d page(s): found %2$d remote font stylesheet(s) and %3$d loose remote font file(s). Nothing on the site was changed.', 'sanctoria-sigla' ), $pages, $css, $files );
		if ( ! empty( $scan['adobe'] ) ) {
			$text .= ' ' . __( 'Adobe Fonts were found too; their license does not allow self-hosting, so Sigla leaves them alone.', 'sanctoria-sigla' );
		}
		return $text;
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Hidden fields for an admin-post form.
	 *
	 * @param string $action Action without the sigla_ prefix.
	 */
	public static function form_fields( $action ) {
		echo '<input type="hidden" name="action" value="sigla_' . esc_attr( $action ) . '" />';
		wp_nonce_field( 'sigla_' . $action );
	}

	/**
	 * Small button form.
	 *
	 * @param string $action  Action.
	 * @param string $label   Label.
	 * @param string $class   Button class.
	 * @param string $extra   Extra HTML inside the form (already escaped).
	 */
	public static function button_form( $action, $label, $class = 'button', $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sigla-inline-form sigla-busy-form">';
		self::form_fields( $action );
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts by callers.
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$s    = Sigla_Settings::get();
		?>
		<div class="wrap sigla-wrap">
			<h1><?php echo esc_html( Sigla_Util::name() ); ?></h1>
			<p class="sigla-lead"><?php esc_html_e( 'Host the fonts your site already uses on your own server, so visitors never contact Google for them, and see every other outside service your pages load.', 'sanctoria-sigla' ); ?></p>
			<?php self::status_strip( $s ); ?>
			<nav class="sigla-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'sanctoria-sigla' ); ?>">
				<?php
				$first = true;
				foreach ( $tabs as $id => $label ) :
					?>
					<a href="#sigla-tab-<?php echo esc_attr( $id ); ?>" class="sigla-tab<?php echo $first ? ' is-active' : ''; ?>" data-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php
					$first = false;
				endforeach;
				?>
			</nav>
			<div id="sigla-tab-overview" class="sigla-panel is-active"><?php self::panel_overview( $s ); ?></div>
			<div id="sigla-tab-fonts" class="sigla-panel"><?php self::panel_fonts( $s ); ?></div>
			<div id="sigla-tab-library" class="sigla-panel"><?php self::panel_library(); ?></div>
			<div id="sigla-tab-privacy" class="sigla-panel"><?php self::panel_privacy(); ?></div>
			<div id="sigla-tab-tools" class="sigla-panel"><?php self::panel_tools( $s ); ?></div>
			<?php
			/**
			 * Print extra panels (Pro). Each panel is a div with id sigla-tab-{id} and class sigla-panel.
			 */
			do_action( 'sigla_settings_panels' );
			self::footer();
			?>
		</div>
		<?php
	}

	/**
	 * Mode strip at the top.
	 *
	 * @param array $s Settings.
	 */
	public static function status_strip( $s ) {
		$labels = array(
			'off'  => __( 'Idle: nothing is rewritten. Scan first, then host.', 'sanctoria-sigla' ),
			'test' => __( 'Test mode: administrators see local fonts; visitors still get the original requests.', 'sanctoria-sigla' ),
			'live' => __( 'Published: every visitor gets fonts from this site.', 'sanctoria-sigla' ),
		);
		$mode   = $s['mode'];
		echo '<div class="sigla-status sigla-status-' . esc_attr( $mode ) . '"><strong>' . esc_html__( 'Status:', 'sanctoria-sigla' ) . '</strong> ' . esc_html( $labels[ $mode ] );
		if ( Sigla_Util::disabled() ) {
			echo ' <em>' . esc_html__( '(Overridden: SIGLA_DISABLE is set in wp-config.php, so nothing is rewritten.)', 'sanctoria-sigla' ) . '</em>';
		}
		echo '</div>';
	}

	/**
	 * Overview tab.
	 *
	 * @param array $s Settings.
	 */
	public static function panel_overview( $s ) {
		$scan      = Sigla_Scanner::last();
		$hosted    = Sigla_Host::has_hosted();
		$manifest  = Sigla_Host::manifest();
		$leftovers = Sigla_Rewriter::leftovers();
		$check     = get_transient( 'sigla_check_' . get_current_user_id() );
		$errors    = get_option( Sigla_Host::ERROR, array() );

		echo '<h2>' . esc_html__( '1. Scan', 'sanctoria-sigla' ) . '</h2>';
		if ( $scan ) {
			echo '<p>' . esc_html( self::scan_summary( $scan ) ) . ' <span class="description">';
			/* translators: %s: date and time. */
			echo esc_html( sprintf( __( 'Last scan: %s.', 'sanctoria-sigla' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $scan['time'] ) ) );
			echo '</span></p>';
			self::scan_table( $scan );
			if ( ! empty( $scan['local'] ) ) {
				/* translators: %s: plugin names. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Already local and left alone: fonts served by %s.', 'sanctoria-sigla' ), implode( ', ', $scan['local'] ) ) ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Sigla has not scanned this site yet. A scan only reads your pages; it changes nothing.', 'sanctoria-sigla' ) . '</p>';
		}
		echo '<div class="sigla-actions">';
		self::button_form( 'host', $hosted ? __( 'Scan & host again', 'sanctoria-sigla' ) : __( 'Scan & host fonts', 'sanctoria-sigla' ), 'button button-primary' );
		self::button_form( 'scan', __( 'Scan only', 'sanctoria-sigla' ) );
		echo '</div>';

		echo '<h2>' . esc_html__( '2. Test, then publish', 'sanctoria-sigla' ) . '</h2>';
		if ( ! $hosted ) {
			echo '<p>' . esc_html__( '"Scan & host fonts" downloads the font files into wp-content/uploads/sigla/ and turns on test mode, so only you see the change until you publish.', 'sanctoria-sigla' ) . '</p>';
		} else {
			$families = array_keys( Sigla_Host::families() );
			/* translators: %s: family names. */
			echo '<p>' . esc_html( sprintf( __( 'Hosted families: %s.', 'sanctoria-sigla' ), implode( ', ', $families ) ) ) . '</p>';
			echo '<div class="sigla-actions">';
			if ( 'live' !== $s['mode'] ) {
				self::button_form( 'publish', __( 'Publish to all visitors', 'sanctoria-sigla' ), 'button button-primary' );
				echo '<a class="button" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View site as admin', 'sanctoria-sigla' ) . '</a>';
			} else {
				self::button_form( 'test', __( 'Back to test mode', 'sanctoria-sigla' ) );
			}
			self::button_form( 'check', __( 'Check pages for leftover requests', 'sanctoria-sigla' ) );
			echo '</div>';
		}

		if ( $errors ) {
			echo '<div class="sigla-info sigla-warn"><p><strong>' . esc_html__( 'Some downloads failed on the last run.', 'sanctoria-sigla' ) . '</strong> ' . esc_html__( 'Those fonts keep loading from their original host, so nothing looks broken. Try again later.', 'sanctoria-sigla' ) . '</p><ul>';
			foreach ( array_slice( (array) $errors, 0, 8, true ) as $url => $msg ) {
				echo '<li><code>' . esc_html( $url ) . '</code> — ' . esc_html( $msg ) . '</li>';
			}
			echo '</ul></div>';
		}

		if ( $leftovers && 'off' !== $s['mode'] ) {
			echo '<div class="sigla-info sigla-warn"><p><strong>' . esc_html__( 'Still talking to a font CDN:', 'sanctoria-sigla' ) . '</strong> ' . esc_html__( 'these font requests appeared on your pages after hosting (often after a theme or plugin update). Run "Scan & host again" to host them.', 'sanctoria-sigla' ) . '</p><ul>';
			foreach ( array_slice( $leftovers, 0, 10 ) as $row ) {
				echo '<li><code>' . esc_html( $row['url'] ) . '</code></li>';
			}
			echo '</ul>';
			self::button_form( 'clear_leftovers', __( 'Clear this warning', 'sanctoria-sigla' ), 'button-link' );
			echo '</div>';
		}

		if ( is_array( $check ) && ! empty( $check['remaining'] ) ) {
			echo '<div class="sigla-info sigla-warn"><p><strong>' . esc_html__( 'Last check found these requests:', 'sanctoria-sigla' ) . '</strong></p><ul>';
			foreach ( array_slice( $check['remaining'], 0, 10, true ) as $url => $pages ) {
				echo '<li><code>' . esc_html( $url ) . '</code></li>';
			}
			echo '</ul></div>';
		}

		$conflicts = Sigla_Conflicts::detect();
		if ( $conflicts ) {
			echo '<h2>' . esc_html__( 'Conflicts to fix', 'sanctoria-sigla' ) . '</h2><div class="sigla-info sigla-warn"><ul>';
			foreach ( $conflicts as $c ) {
				echo '<li><strong>' . esc_html( $c['name'] ) . ':</strong> ' . esc_html( $c['fix'] ) . '</li>';
			}
			echo '</ul></div>';
		}

		if ( $hosted || ! empty( $manifest['sources'] ) ) {
			echo '<h2>' . esc_html__( '3. Undo', 'sanctoria-sigla' ) . '</h2>';
			echo '<p>' . esc_html__( 'Revert puts the original font requests back right away and clears page caches.', 'sanctoria-sigla' ) . '</p>';
			$extra = '<label class="sigla-check-inline"><input type="checkbox" name="sigla_delete_files" value="1" /> ' . esc_html__( 'Also delete the downloaded font files', 'sanctoria-sigla' ) . '</label> ';
			self::button_form( 'revert', __( 'Revert to original fonts', 'sanctoria-sigla' ), 'button sigla-danger', $extra );
		}

		self::upsell();
	}

	/**
	 * Table of found stylesheets.
	 *
	 * @param array $scan Scan.
	 */
	public static function scan_table( $scan ) {
		$map  = Sigla_Host::map();
		$rows = array();
		foreach ( (array) $scan['css'] as $key => $item ) {
			$rows[] = array( $item, isset( $map['css'][ $key ] ), __( 'Stylesheet', 'sanctoria-sigla' ) );
		}
		foreach ( (array) $scan['files'] as $key => $item ) {
			$rows[] = array( $item, isset( $map['files'][ $key ] ), __( 'Font file', 'sanctoria-sigla' ) );
		}
		if ( ! $rows ) {
			return;
		}
		echo '<table class="widefat striped sigla-table"><thead><tr><th>' . esc_html__( 'Request', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Provider', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Found by', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Status', 'sanctoria-sigla' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			list( $item, $is_hosted, $type ) = $row;
			echo '<tr><td><code class="sigla-url">' . esc_html( $item['url'] ) . '</code><br><span class="description">' . esc_html( $type ) . '</span></td>';
			echo '<td>' . esc_html( $item['provider'] ) . '</td>';
			echo '<td>' . esc_html( isset( $item['via'] ) ? $item['via'] : 'html' ) . '</td>';
			echo '<td>' . ( $is_hosted ? '<span class="sigla-ok">' . esc_html__( 'Local copy ready', 'sanctoria-sigla' ) . '</span>' : esc_html__( 'Remote', 'sanctoria-sigla' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Fonts tab: inventory, unload, subsets, preload, font-display.
	 *
	 * @param array $s Settings.
	 */
	public static function panel_fonts( $s ) {
		$families = Sigla_Host::families();
		$library  = Sigla_Library::families();
		if ( $library ) {
			/* translators: %s: family names. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Font library (local, managed on the Font library tab): %s.', 'sanctoria-sigla' ), implode( ', ', wp_list_pluck( $library, 'family' ) ) ) ) . '</p>';
		}
		if ( ! $families ) {
			echo '<p>' . esc_html__( 'No theme fonts hosted yet. Use "Scan & host fonts" on the Overview tab first.', 'sanctoria-sigla' ) . '</p>';
			return;
		}
		$subsets = array();
		foreach ( $families as $faces ) {
			foreach ( $faces as $f ) {
				if ( $f['subset'] ) {
					$subsets[ $f['subset'] ] = true;
				}
			}
		}
		ksort( $subsets );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_fields( 'save_fonts' );

		echo '<h2>' . esc_html__( 'Inventory', 'sanctoria-sigla' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Untick a family, weight, or style your site does not need. Nothing is removed unless you untick it. Files stay on disk, so you can tick it again at any time.', 'sanctoria-sigla' ) . '</p>';
		echo '<table class="widefat striped sigla-table"><thead><tr><th>' . esc_html__( 'Family', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Weights and styles', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Size on disk', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Preload', 'sanctoria-sigla' ) . '</th></tr></thead><tbody>';
		foreach ( $families as $family => $faces ) {
			$token = Sigla_Settings::clean_token( $family );
			$bytes = 0;
			$keys  = array();
			foreach ( $faces as $f ) {
				$bytes                              += (int) ( $f['bytes'] ?? 0 );
				$keys[ Sigla_Css::face_key( $f ) ] = $f;
			}
			echo '<tr><td><label><input type="checkbox" class="sigla-keep" name="unload_families[]" value="' . esc_attr( $token ) . '" ' . checked( in_array( $token, $s['unload_families'], true ), true, false ) . ' /> ' . esc_html__( 'Unload', 'sanctoria-sigla' ) . '</label> <strong>' . esc_html( $family ) . '</strong></td><td>';
			foreach ( $keys as $key => $f ) {
				$label = $f['weight'] . ( 'normal' !== $f['style'] ? ' ' . $f['style'] : '' );
				echo '<label class="sigla-chip"><input type="checkbox" name="unload_faces[]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $s['unload_faces'], true ), true, false ) . ' /> ' . esc_html( $label ) . '</label> ';
			}
			echo '<br><span class="description">' . esc_html__( 'Ticked = unloaded.', 'sanctoria-sigla' ) . '</span></td><td>' . esc_html( Sigla_Util::size( $bytes ) ) . '</td>';
			echo '<td><input type="checkbox" name="preload[]" value="' . esc_attr( $token ) . '" ' . checked( in_array( $token, $s['preload'], true ), true, false ) . ' aria-label="' . esc_attr__( 'Preload', 'sanctoria-sigla' ) . '" /></td></tr>';
		}
		echo '</tbody></table>';

		if ( $subsets ) {
			echo '<h2>' . esc_html__( 'Character sets', 'sanctoria-sigla' ) . '</h2>';
			echo '<p class="description">' . esc_html__( 'Browsers only download a character set when a page uses it, so leaving these on is safe. Tick a set to stop serving it entirely.', 'sanctoria-sigla' ) . '</p><p>';
			foreach ( array_keys( $subsets ) as $sub ) {
				echo '<label class="sigla-chip"><input type="checkbox" name="drop_subsets[]" value="' . esc_attr( $sub ) . '" ' . checked( in_array( $sub, $s['drop_subsets'], true ), true, false ) . ' /> ' . esc_html( $sub ) . '</label> ';
			}
			echo '</p>';
		}

		echo '<h2>' . esc_html__( 'Loading', 'sanctoria-sigla' ) . '</h2>';
		echo '<div class="sigla-row"><label for="sigla-display">font-display</label><select id="sigla-display" name="font_display">';
		foreach ( Sigla_Settings::display_values() as $v ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( $s['font_display'], $v, false ) . '>' . esc_html( $v ) . '</option>';
		}
		echo '</select></div><p class="description">' . esc_html__( '"swap" shows text right away in a fallback font and swaps when the font arrives. It is what Lighthouse recommends.', 'sanctoria-sigla' ) . '</p>';
		echo '<p><label><input type="checkbox" name="preload_auto" value="1" ' . checked( $s['preload_auto'], 1, false ) . ' /> ' . esc_html__( 'Preload the main text font automatically (the first regular face found)', 'sanctoria-sigla' ) . '</label></p>';
		submit_button( __( 'Save font settings', 'sanctoria-sigla' ) );
		echo '</form>';
	}

	/**
	 * Font library tab: your fonts, the Google Fonts browser, and uploads (Pro).
	 */
	public static function panel_library() {
		$fams = Sigla_Library::families();
		echo '<p>' . esc_html__( 'Add new fonts to your site. Sigla downloads them to your own server and serves them from there, so visitors never contact Google. Added fonts show up in the block editor, Elementor, and the font list of supported themes.', 'sanctoria-sigla' ) . '</p>';

		echo '<h2>' . esc_html__( 'Your fonts', 'sanctoria-sigla' ) . '</h2>';
		if ( ! $fams ) {
			echo '<p class="description">' . esc_html__( 'Nothing added yet. Browse Google Fonts below and click "Add to site".', 'sanctoria-sigla' ) . '</p>';
		} else {
			echo '<table class="widefat striped sigla-table sigla-library-table"><thead><tr><th>' . esc_html__( 'Family', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Source', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Weights and styles', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Size on disk', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'CSS', 'sanctoria-sigla' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'sanctoria-sigla' ) . '</span></th></tr></thead><tbody>';
			$live = Sigla_Library::live_families();
			foreach ( $fams as $slug => $rec ) {
				$source = 'google' === $rec['source'] ? __( 'Google Fonts (stored here)', 'sanctoria-sigla' ) : __( 'Uploaded', 'sanctoria-sigla' );
				echo '<tr><td><span class="sigla-lib-name" style="font-family:' . esc_attr( Sigla_Library::stack( $rec ) ) . '">' . esc_html( $rec['family'] ) . '</span>';
				if ( ! isset( $live[ $slug ] ) ) {
					echo '<br><span class="sigla-warn-text">' . esc_html__( 'A file is missing, so this family is not served. Add it again.', 'sanctoria-sigla' ) . '</span>';
				}
				echo '</td><td>' . esc_html( $source );
				if ( ! empty( $rec['subsets'] ) ) {
					echo '<br><span class="description">' . esc_html( implode( ', ', (array) $rec['subsets'] ) ) . '</span>';
				}
				echo '</td><td>' . esc_html( implode( ', ', Sigla_Library::style_labels( $rec ) ) ) . '</td>';
				echo '<td>' . esc_html( Sigla_Util::size( (int) $rec['bytes'] ) ) . '</td>';
				echo '<td><code class="sigla-url">font-family: ' . esc_html( Sigla_Library::stack( $rec ) ) . ';</code></td><td>';
				$extra = '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '" />';
				self::button_form( 'library_remove', __( 'Remove', 'sanctoria-sigla' ), 'button-link sigla-danger sigla-confirm', $extra );
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Browse Google Fonts', 'sanctoria-sigla' ) . '</h2>';
		$cat = Sigla_Library::catalog();
		/* translators: 1: number of families, 2: date. */
		echo '<p class="description">' . esc_html( sprintf( __( '%1$d open-source families from the catalog bundled with Sigla (%2$s). Previews are cut on your server and cached there, so even this screen never loads anything from Google in your browser.', 'sanctoria-sigla' ), (int) $cat['count'], (string) $cat['generated'] ) ) . '</p>';
		echo '<div id="sigla-browser" class="sigla-browser"><noscript><p>' . esc_html__( 'The font browser needs JavaScript.', 'sanctoria-sigla' ) . '</p></noscript></div>';

		echo '<h2>' . esc_html__( 'Upload your own fonts', 'sanctoria-sigla' ) . '</h2>';
		if ( has_action( 'sigla_library_upload_panel' ) ) {
			/**
			 * Print the upload form (Sigla Pro).
			 */
			do_action( 'sigla_library_upload_panel' );
		} elseif ( Sigla_Util::sanctoria_white_label_active() || ! Sigla_Util::show_branding() ) {
			echo '<p class="description">' . esc_html__( 'Uploading font files is not available on this site.', 'sanctoria-sigla' ) . '</p>';
		} else {
			echo '<div class="sigla-locked"><p><span class="dashicons dashicons-lock" aria-hidden="true"></span> ' . esc_html__( 'Upload WOFF2, WOFF, TTF, or OTF files, name the family, set each file\'s weight and style, and use them everywhere the fonts above appear. TrueType and OpenType files are compressed to WOFF on upload. This is part of Sigla Pro.', 'sanctoria-sigla' ) . '</p></div>';
		}
	}

	/**
	 * Privacy tab.
	 */
	public static function panel_privacy() {
		$r = Sigla_Privacy::last();
		echo '<p>' . esc_html__( 'Lists every outside service your pages contact when a visitor opens them, not only fonts. Sigla fixes the font items; everything else is listed so you can decide what to do. This is a scan result, not legal advice.', 'sanctoria-sigla' ) . '</p>';
		self::button_form( 'privacy_scan', $r ? __( 'Run the privacy scan again', 'sanctoria-sigla' ) : __( 'Run privacy scan', 'sanctoria-sigla' ), 'button button-primary' );
		if ( ! $r ) {
			return;
		}
		$n = Sigla_Privacy::count_services( $r );
		/* translators: 1: number of services, 2: number of pages, 3: date. */
		echo '<p class="sigla-big">' . esc_html( sprintf( _n( 'Your site talks to %1$d outside service', 'Your site talks to %1$d outside services', $n, 'sanctoria-sigla' ), $n ) ) . '</p>';
		/* translators: 1: pages, 2: date. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Scanned %1$d page(s) as an anonymous visitor on %2$s.', 'sanctoria-sigla' ), count( $r['pages'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['time'] ) ) ) . '</p>';
		self::privacy_table( $r );
		$library = Sigla_Library::live_families();
		if ( $library ) {
			/* translators: %s: family names. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Local fonts from your font library (served by this site, not an outside service): %s.', 'sanctoria-sigla' ), implode( ', ', wp_list_pluck( $library, 'family' ) ) ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Fonts inside third-party frames (Google Maps, YouTube, reCAPTCHA) load inside that frame and cannot be changed by any plugin.', 'sanctoria-sigla' ) . '</p>';
	}

	/**
	 * Privacy results table (also used by Pro's report).
	 *
	 * @param array $r Result.
	 */
	public static function privacy_table( $r ) {
		if ( empty( $r['services'] ) ) {
			echo '<p class="sigla-ok">' . esc_html__( 'No outside services were found on the scanned pages.', 'sanctoria-sigla' ) . '</p>';
			return;
		}
		$cats = Sigla_Privacy::categories();
		echo '<table class="widefat striped sigla-table"><thead><tr><th>' . esc_html__( 'Service', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Type', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'What it means', 'sanctoria-sigla' ) . '</th><th>' . esc_html__( 'Requests', 'sanctoria-sigla' ) . '</th></tr></thead><tbody>';
		foreach ( $r['services'] as $row ) {
			echo '<tr><td><strong>' . esc_html( $row['label'] ) . '</strong><br><code class="sigla-url">' . esc_html( implode( ', ', $row['hosts'] ) ) . '</code></td>';
			echo '<td>' . esc_html( $cats[ $row['category'] ] ?? $row['category'] ) . '</td>';
			echo '<td>' . esc_html( $row['note'] );
			if ( $row['fixable'] ) {
				echo ' <strong>' . esc_html__( 'Sigla can fix this.', 'sanctoria-sigla' ) . '</strong>';
			}
			echo '</td><td>' . esc_html( (string) $row['count'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Tools tab.
	 *
	 * @param array $s Settings.
	 */
	public static function panel_tools( $s ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_fields( 'save_tools' );
		echo '<p><label><input type="checkbox" name="remove_hints" value="1" ' . checked( $s['remove_hints'], 1, false ) . ' /> ' . esc_html__( 'Remove preconnect, dns-prefetch, and preload hints to font hosts once fonts are local', 'sanctoria-sigla' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="admin_bar" value="1" ' . checked( $s['admin_bar'], 1, false ) . ' /> ' . esc_html__( 'Show test mode and "still talking to a font CDN" warnings in the admin bar', 'sanctoria-sigla' ) . '</label></p>';
		echo '<h2>' . esc_html__( 'Extra pages to scan', 'sanctoria-sigla' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Sigla scans the home page, the newest post and page, and the posts page. Add other pages from this site that use different fonts (for example a landing page or the shop), one URL per line.', 'sanctoria-sigla' ) . '</p>';
		echo '<textarea name="extra_urls" rows="4" class="large-text code">' . esc_textarea( $s['extra_urls'] ) . '</textarea>';
		submit_button( __( 'Save', 'sanctoria-sigla' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Emergency off switch', 'sanctoria-sigla' ) . '</h2>';
		echo '<p>' . esc_html__( 'If fonts ever look wrong and you cannot reach this screen, add this line to wp-config.php. Sigla stops rewriting immediately; remove the line to turn it back on.', 'sanctoria-sigla' ) . '</p>';
		echo "<pre class=\"sigla-code\">define( 'SIGLA_DISABLE', true );</pre>";

		echo '<h2>' . esc_html__( 'Where files live', 'sanctoria-sigla' ) . '</h2>';
		echo '<p><code>' . esc_html( Sigla_Util::path( '' ) ) . '</code><br><span class="description">' . esc_html__( 'Fonts keep their original family names and open licenses (SIL Open Font License or Apache 2.0). Adobe Fonts are never downloaded.', 'sanctoria-sigla' ) . '</span></p>';
	}

	/**
	 * Pro note (never when Pro is active or any Sanctoria plugin is white-labeled).
	 */
	public static function upsell() {
		if ( defined( 'SIGLA_PRO_VERSION' ) || Sigla_Util::sanctoria_white_label_active() || ! Sigla_Util::show_branding() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), 'sigla_upsell_dismissed', true ) ) {
			return;
		}
		?>
		<div class="sigla-upsell" id="sigla-upsell">
			<p><?php esc_html_e( 'Sigla Pro adds a weekly re-scan that hosts new fonts automatically and emails you, a printable compliance report, detection inside page builders and theme stylesheets, character-set subsetting, unused-weight cleanup, layout-shift-free fallbacks, measured before/after speed, multisite and settings transfer, and white label. One-time purchase: Sigla Pro ($20, one site, three years of updates), Sigla Pro Trinity ($50, three sites, lifetime updates), or Sigla Pro Infinity ($99, unlimited sites, lifetime updates). The free plugin stays fully usable on its own.', 'sanctoria-sigla' ); ?></p>
			<button type="button" class="button-link" id="sigla-dismiss-upsell" data-nonce="<?php echo esc_attr( wp_create_nonce( 'sigla_dismiss_upsell' ) ); ?>"><?php esc_html_e( 'Dismiss', 'sanctoria-sigla' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Footer credit (hidden when anything is white-labeled).
	 */
	public static function footer() {
		if ( Sigla_Util::sanctoria_white_label_active() || ! Sigla_Util::show_branding() ) {
			return;
		}
		echo '<p class="sigla-footer description">' . esc_html__( 'Sigla by Sanctoria.', 'sanctoria-sigla' ) . ' <a href="https://sanctoria.com/" target="_blank" rel="noopener">sanctoria.com</a></p>';
	}
}

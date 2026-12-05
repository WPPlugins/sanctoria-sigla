<?php
/**
 * Privacy scan: list every outside service the site's front end contacts.
 * Read-only for everything except fonts, which Sigla can host.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy scanner.
 */
class Sigla_Privacy {

	const OPTION = 'sigla_privacy';

	/**
	 * Known services. Each: hosts (suffix match), optional path, label,
	 * category, plain-language note, and whether Sigla fixes it.
	 *
	 * @return array
	 */
	public static function services() {
		// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Hostnames used only to recognise outside requests in scanned HTML. Sigla never loads anything from these hosts.
		$s = array(
			'google-fonts'   => array( array( 'fonts.googleapis.com', 'fonts.gstatic.com' ), __( 'Google Fonts', 'sanctoria-sigla' ), 'fonts', __( 'Font files and stylesheets from Google. Visitors\' IP addresses reach Google on every page view. Sigla can host these on your server.', 'sanctoria-sigla' ), true ),
			'bunny-fonts'    => array( array( 'fonts.bunny.net' ), __( 'Bunny Fonts', 'sanctoria-sigla' ), 'fonts', __( 'A privacy-friendlier font CDN, but still a third party. Sigla can host these on your server.', 'sanctoria-sigla' ), true ),
			'wpcom-fonts'    => array( array( 'fonts-api.wp.com', 'fonts.wp.com' ), __( 'WordPress.com Fonts', 'sanctoria-sigla' ), 'fonts', __( 'Fonts served by WordPress.com / Jetpack. Sigla can host these on your server.', 'sanctoria-sigla' ), true ),
			'adobe-fonts'    => array( array( 'use.typekit.net', 'p.typekit.net' ), __( 'Adobe Fonts (Typekit)', 'sanctoria-sigla' ), 'fonts', __( 'Adobe\'s license does not allow copying these files to your server, so Sigla only reports them. Consider replacing them with an open-license font.', 'sanctoria-sigla' ), false ),
			'font-awesome'   => array( array( 'use.fontawesome.com', 'kit.fontawesome.com', 'ka-f.fontawesome.com', 'ka-p.fontawesome.com' ), __( 'Font Awesome CDN', 'sanctoria-sigla' ), 'cdn', __( 'Icon font loaded from Font Awesome\'s CDN. Many themes can load a local copy instead.', 'sanctoria-sigla' ), false ),
			'gravatar'       => array( array( 'gravatar.com' ), __( 'Gravatar', 'sanctoria-sigla' ), 'media', __( 'Profile pictures next to comments come from Gravatar (Automattic). Settings > Discussion can turn avatars off.', 'sanctoria-sigla' ), false ),
			'wp-emoji'       => array( array( 's.w.org' ), __( 'WordPress emoji images', 'sanctoria-sigla' ), 'media', __( 'WordPress\'s emoji script can load emoji images from s.w.org when a browser lacks emoji support.', 'sanctoria-sigla' ), false ),
			'youtube'        => array( array( 'youtube.com', 'youtube-nocookie.com', 'ytimg.com', 'youtu.be' ), __( 'YouTube', 'sanctoria-sigla' ), 'embeds', __( 'Embedded videos load YouTube (Google) as soon as the page opens. A click-to-load preview avoids this.', 'sanctoria-sigla' ), false ),
			'vimeo'          => array( array( 'player.vimeo.com', 'vimeocdn.com' ), __( 'Vimeo', 'sanctoria-sigla' ), 'embeds', __( 'Embedded Vimeo videos contact Vimeo when the page opens.', 'sanctoria-sigla' ), false ),
			'google-maps'    => array( array( 'maps.googleapis.com', 'maps.gstatic.com', 'maps.google.com' ), __( 'Google Maps', 'sanctoria-sigla' ), 'embeds', __( 'Map embeds load Google Maps when the page opens. Fonts inside the map frame cannot be changed by any plugin.', 'sanctoria-sigla' ), false ),
			'recaptcha'      => array( array( 'recaptcha.net' ), __( 'Google reCAPTCHA', 'sanctoria-sigla' ), 'embeds', __( 'Spam protection from Google, often added by form plugins.', 'sanctoria-sigla' ), false ),
			'google-tags'    => array( array( 'googletagmanager.com', 'google-analytics.com', 'analytics.google.com', 'doubleclick.net', 'googlesyndication.com', 'googleadservices.com' ), __( 'Google Analytics / Tag Manager / Ads', 'sanctoria-sigla' ), 'analytics', __( 'Analytics or advertising tags from Google.', 'sanctoria-sigla' ), false ),
			'meta'           => array( array( 'connect.facebook.net', 'facebook.com', 'fbcdn.net', 'instagram.com', 'cdninstagram.com' ), __( 'Meta (Facebook / Instagram)', 'sanctoria-sigla' ), 'analytics', __( 'Facebook pixel, like buttons, or Instagram embeds.', 'sanctoria-sigla' ), false ),
			'x-twitter'      => array( array( 'platform.twitter.com', 'twimg.com', 'x.com' ), __( 'X (Twitter)', 'sanctoria-sigla' ), 'embeds', __( 'Embedded posts or share buttons from X.', 'sanctoria-sigla' ), false ),
			'microsoft'      => array( array( 'clarity.ms', 'bat.bing.com' ), __( 'Microsoft Clarity / Bing', 'sanctoria-sigla' ), 'analytics', __( 'Session recording or ad tracking from Microsoft.', 'sanctoria-sigla' ), false ),
			'hotjar'         => array( array( 'hotjar.com', 'hotjar.io' ), __( 'Hotjar', 'sanctoria-sigla' ), 'analytics', __( 'Session recording and heatmaps.', 'sanctoria-sigla' ), false ),
			'linkedin'       => array( array( 'licdn.com', 'linkedin.com' ), __( 'LinkedIn', 'sanctoria-sigla' ), 'analytics', __( 'LinkedIn Insight tag or embeds.', 'sanctoria-sigla' ), false ),
			'tiktok'         => array( array( 'tiktok.com', 'tiktokcdn.com' ), __( 'TikTok', 'sanctoria-sigla' ), 'analytics', __( 'TikTok pixel or embeds.', 'sanctoria-sigla' ), false ),
			'pinterest'      => array( array( 'pinimg.com', 'pinterest.com' ), __( 'Pinterest', 'sanctoria-sigla' ), 'analytics', __( 'Pinterest tag or buttons.', 'sanctoria-sigla' ), false ),
			'cloudflare-web' => array( array( 'cloudflareinsights.com' ), __( 'Cloudflare Web Analytics', 'sanctoria-sigla' ), 'analytics', __( 'Cloudflare\'s analytics beacon.', 'sanctoria-sigla' ), false ),
			'jetpack'        => array( array( 'stats.wp.com', 'pixel.wp.com', 'i0.wp.com', 'i1.wp.com', 'i2.wp.com', 'c0.wp.com', 'widgets.wp.com' ), __( 'Jetpack / WordPress.com', 'sanctoria-sigla' ), 'analytics', __( 'Jetpack stats, image CDN, or widgets served by WordPress.com.', 'sanctoria-sigla' ), false ),
			'cdn-libraries'  => array( array( 'cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'unpkg.com', 'ajax.googleapis.com', 'code.jquery.com', 'stackpath.bootstrapcdn.com', 'maxcdn.bootstrapcdn.com', 'cdn.datatables.net' ), __( 'Public code CDNs', 'sanctoria-sigla' ), 'cdn', __( 'Scripts or stylesheets loaded from a public CDN. A local copy usually works the same.', 'sanctoria-sigla' ), false ),
			'stripe'         => array( array( 'js.stripe.com', 'm.stripe.network' ), __( 'Stripe', 'sanctoria-sigla' ), 'commerce', __( 'Payment scripts. Usually required on checkout pages.', 'sanctoria-sigla' ), false ),
			'paypal'         => array( array( 'paypal.com', 'paypalobjects.com' ), __( 'PayPal', 'sanctoria-sigla' ), 'commerce', __( 'Payment buttons or scripts.', 'sanctoria-sigla' ), false ),
			'chat'           => array( array( 'tawk.to', 'crisp.chat', 'intercom.io', 'intercomcdn.com', 'zdassets.com', 'hs-scripts.com', 'hubspot.com', 'hsforms.net' ), __( 'Chat / CRM widgets', 'sanctoria-sigla' ), 'analytics', __( 'Live chat, CRM, or form widgets from an outside provider.', 'sanctoria-sigla' ), false ),
			'mailchimp'      => array( array( 'chimpstatic.com', 'list-manage.com' ), __( 'Mailchimp', 'sanctoria-sigla' ), 'analytics', __( 'Mailchimp popup or signup scripts.', 'sanctoria-sigla' ), false ),
			'spotify-sc'     => array( array( 'open.spotify.com', 'w.soundcloud.com', 'soundcloud.com' ), __( 'Spotify / SoundCloud', 'sanctoria-sigla' ), 'embeds', __( 'Embedded audio players.', 'sanctoria-sigla' ), false ),
		);
		// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		$out = array();
		foreach ( $s as $id => $row ) {
			$out[ $id ] = array(
				'hosts'    => $row[0],
				'label'    => $row[1],
				'category' => $row[2],
				'note'     => $row[3],
				'fixable'  => $row[4],
			);
		}
		/**
		 * Filter the list of outside services the privacy scan recognises.
		 *
		 * @param array $out Services.
		 */
		return (array) apply_filters( 'sigla_privacy_services', $out );
	}

	/**
	 * Category labels.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'fonts'     => __( 'Fonts', 'sanctoria-sigla' ),
			'cdn'       => __( 'Code and icon CDNs', 'sanctoria-sigla' ),
			'media'     => __( 'Images and avatars', 'sanctoria-sigla' ),
			'embeds'    => __( 'Embeds', 'sanctoria-sigla' ),
			'analytics' => __( 'Analytics, ads, and widgets', 'sanctoria-sigla' ),
			'commerce'  => __( 'Payments', 'sanctoria-sigla' ),
			'other'     => __( 'Other outside hosts', 'sanctoria-sigla' ),
		);
	}

	/**
	 * Match a URL to a service id ('' when unknown).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function match( $url ) {
		$host = Sigla_Util::host( $url );
		$path = (string) wp_parse_url( Sigla_Util::clean_url( $url ), PHP_URL_PATH );
		if ( in_array( $host, array( 'www.google.com', 'google.com' ), true ) ) {
			if ( 0 === strpos( $path, '/recaptcha' ) ) {
				return 'recaptcha';
			}
			if ( 0 === strpos( $path, '/maps' ) ) {
				return 'google-maps';
			}
		}
		if ( 'www.gstatic.com' === $host && false !== strpos( $path, 'recaptcha' ) ) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Recognises a request; nothing is loaded.
			return 'recaptcha';
		}
		foreach ( self::services() as $id => $svc ) {
			foreach ( $svc['hosts'] as $h ) {
				if ( $host === $h || ( strlen( $host ) > strlen( $h ) && substr( $host, -strlen( $h ) - 1 ) === '.' . $h ) ) {
					return $id;
				}
			}
		}
		return '';
	}

	/**
	 * Every outside resource a page loads (not ordinary links).
	 *
	 * @param string $html HTML.
	 * @return array List of { url, kind }.
	 */
	public static function extract( $html ) {
		$found = array();
		$add   = static function ( $url, $kind ) use ( &$found ) {
			$url = Sigla_Util::clean_url( $url );
			if ( ! preg_match( '#^https?://#i', $url ) || Sigla_Util::is_same_site( $url ) ) {
				return;
			}
			$found[] = array(
				'url'  => $url,
				'kind' => $kind,
			);
		};
		if ( preg_match_all( '#<link\b[^>]*>#i', $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				$rel = strtolower( Sigla_Scanner::attr( $tag, 'rel' ) );
				if ( preg_match( '/stylesheet|preload|preconnect|dns-prefetch|modulepreload|icon|prefetch/', $rel ) ) {
					$add( Sigla_Scanner::attr( $tag, 'href' ), false !== strpos( $rel, 'stylesheet' ) ? 'stylesheet' : 'hint' );
				}
			}
		}
		$tags = array(
			'script' => 'script',
			'img'    => 'image',
			'iframe' => 'iframe',
			'video'  => 'media',
			'audio'  => 'media',
			'source' => 'media',
			'embed'  => 'iframe',
		);
		foreach ( $tags as $tag => $kind ) {
			if ( preg_match_all( '#<' . $tag . '\b[^>]*>#i', $html, $m ) ) {
				foreach ( $m[0] as $t ) {
					foreach ( array( 'src', 'data-src', 'poster' ) as $attr ) {
						$v = Sigla_Scanner::attr( $t, $attr );
						if ( $v ) {
							$add( $v, $kind );
						}
					}
					$srcset = Sigla_Scanner::attr( $t, 'srcset' );
					if ( $srcset ) {
						foreach ( explode( ',', $srcset ) as $part ) {
							$add( strtok( trim( $part ), ' ' ), $kind );
						}
					}
				}
			}
		}
		if ( preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $html, $m ) ) {
			foreach ( $m[1] as $css ) {
				if ( preg_match_all( '#(?:url\(\s*|@import\s+)[\'"]?(https?:)?//([^\'")\s;]+)#i', $css, $u ) ) {
					foreach ( $u[2] as $rest ) {
						$add( 'https://' . $rest, 'font-or-style' );
					}
				}
			}
		}
		if ( preg_match_all( '#style=(["\'])(.*?)\1#is', $html, $m ) ) {
			foreach ( $m[2] as $css ) {
				if ( preg_match_all( '#url\(\s*(?:&quot;|[\'"])?(https?:)?//([^\'")\s;&]+)#i', $css, $u ) ) {
					foreach ( $u[2] as $rest ) {
						$add( 'https://' . $rest, 'image' );
					}
				}
			}
		}
		// URLs inside inline scripts: only known services, to avoid noise.
		if ( preg_match_all( '#<script\b(?![^>]*(?:\bsrc=|ld\+json))[^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $js ) {
				$js = str_replace( '\\/', '/', $js );
				if ( preg_match_all( '#https?://([a-z0-9\-\.]+\.[a-z]{2,})(/[^\s\'"<>\\\\]*)?#i', $js, $u, PREG_SET_ORDER ) ) {
					foreach ( $u as $hit ) {
						$url = 'https://' . $hit[1] . ( isset( $hit[2] ) ? $hit[2] : '/' );
						if ( '' !== self::match( $url ) && ! in_array( self::match( $url ), array( 'x-twitter', 'meta', 'linkedin', 'pinterest' ), true ) ) {
							$add( $url, 'script' );
						}
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Run the privacy scan on the sample pages exactly as visitors get them.
	 *
	 * @return array
	 */
	public static function run() {
		$services = self::services();
		$result   = array(
			'time'     => time(),
			'pages'    => array(),
			'services' => array(),
			'requests' => 0,
		);
		foreach ( Sigla_Scanner::sample_urls() as $page ) {
			$resp = Sigla_Scanner::fetch( $page, '' );
			if ( is_wp_error( $resp ) ) {
				$result['pages'][ $page ] = 0;
				continue;
			}
			$result['pages'][ $page ] = 1;
			foreach ( self::extract( $resp['body'] ) as $item ) {
				$id = self::match( $item['url'] );
				if ( '' === $id ) {
					$id = 'host:' . Sigla_Util::host( $item['url'] );
				}
				if ( ! isset( $result['services'][ $id ] ) ) {
					$known                        = isset( $services[ $id ] ) ? $services[ $id ] : null;
					$result['services'][ $id ]    = array(
						'label'    => $known ? $known['label'] : Sigla_Util::host( $item['url'] ),
						'category' => $known ? $known['category'] : 'other',
						'note'     => $known ? $known['note'] : __( 'An outside host this site contacts. Check which plugin or theme adds it.', 'sanctoria-sigla' ),
						'fixable'  => $known ? (bool) $known['fixable'] : false,
						'hosts'    => array(),
						'kinds'    => array(),
						'pages'    => array(),
						'samples'  => array(),
						'count'    => 0,
					);
				}
				$row = &$result['services'][ $id ];
				++$row['count'];
				++$result['requests'];
				$h = Sigla_Util::host( $item['url'] );
				if ( ! in_array( $h, $row['hosts'], true ) ) {
					$row['hosts'][] = $h;
				}
				if ( ! in_array( $item['kind'], $row['kinds'], true ) ) {
					$row['kinds'][] = $item['kind'];
				}
				if ( ! in_array( $page, $row['pages'], true ) ) {
					$row['pages'][] = $page;
				}
				if ( count( $row['samples'] ) < 3 && ! in_array( $item['url'], $row['samples'], true ) ) {
					$row['samples'][] = esc_url_raw( substr( $item['url'], 0, 300 ) );
				}
				unset( $row );
			}
		}
		uasort(
			$result['services'],
			static function ( $a, $b ) {
				return strcmp( $a['category'] . $a['label'], $b['category'] . $b['label'] );
			}
		);
		update_option( self::OPTION, $result, false );
		/**
		 * Fires after a privacy scan. Pro compares runs and sends alerts.
		 *
		 * @param array $result Result.
		 */
		do_action( 'sigla_privacy_scan_completed', $result );
		return $result;
	}

	/**
	 * Last stored privacy scan.
	 *
	 * @return array
	 */
	public static function last() {
		$r = get_option( self::OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Number of distinct outside companies/services in a result.
	 *
	 * @param array $result Result.
	 * @return int
	 */
	public static function count_services( $result ) {
		return isset( $result['services'] ) ? count( $result['services'] ) : 0;
	}
}

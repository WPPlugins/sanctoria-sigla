<?php
/**
 * Parse font stylesheets into faces and build the local stylesheet.
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font CSS helper.
 */
class Sigla_Css {

	/**
	 * Parse @font-face blocks. Google and Bunny put the subset name in a
	 * comment right before each block.
	 *
	 * @param string $css CSS.
	 * @return array { faces: array, extra: string }
	 */
	public static function parse( $css ) {
		$faces = array();
		$re    = '#(?:/\*\s*([A-Za-z0-9\-\[\]\. ]{1,40}?)\s*\*/\s*)?@font-face\s*\{([^}]*)\}#i';
		if ( preg_match_all( $re, $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $block ) {
				$face = self::parse_block( $block[2] );
				if ( ! $face ) {
					continue;
				}
				$face['subset'] = isset( $block[1] ) && '' !== $block[1] ? sanitize_key( trim( $block[1], '[] ' ) ) : '';
				$faces[]        = $face;
			}
		}
		$extra = preg_replace( $re, '', $css );
		$extra = preg_replace( '#/\*.*?\*/#s', '', (string) $extra );
		$extra = trim( (string) $extra );
		return array(
			'faces' => $faces,
			'extra' => $extra,
		);
	}

	/**
	 * Parse the body of one @font-face block.
	 *
	 * @param string $body Declarations.
	 * @return array|null
	 */
	public static function parse_block( $body ) {
		$props = array();
		foreach ( self::split_declarations( $body ) as $decl ) {
			$pos = strpos( $decl, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name           = strtolower( trim( substr( $decl, 0, $pos ) ) );
			$props[ $name ] = trim( substr( $decl, $pos + 1 ) );
		}
		if ( empty( $props['font-family'] ) || empty( $props['src'] ) ) {
			return null;
		}
		$srcs = array();
		if ( preg_match_all( '#url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)\s*(?:format\(\s*[\'"]?([a-z0-9\-]+)[\'"]?\s*\))?#i', $props['src'], $sm, PREG_SET_ORDER ) ) {
			foreach ( $sm as $s ) {
				$srcs[] = array(
					'url'    => $s[1],
					'format' => isset( $s[2] ) ? strtolower( $s[2] ) : '',
				);
			}
		}
		if ( ! $srcs ) {
			return null;
		}
		// Prefer WOFF2, then the first listed source.
		$pick = $srcs[0];
		foreach ( $srcs as $s ) {
			if ( 'woff2' === $s['format'] || preg_match( '/\.woff2(\?|$)/i', $s['url'] ) ) {
				$pick = $s;
				break;
			}
		}
		$format = $pick['format'];
		if ( '' === $format ) {
			$ext    = strtolower( pathinfo( (string) wp_parse_url( $pick['url'], PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$map    = array(
				'woff2' => 'woff2',
				'woff'  => 'woff',
				'ttf'   => 'truetype',
				'otf'   => 'opentype',
			);
			$format = isset( $map[ $ext ] ) ? $map[ $ext ] : 'woff2';
		}
		return array(
			'family'  => trim( $props['font-family'], " '\"" ),
			'style'   => isset( $props['font-style'] ) ? strtolower( $props['font-style'] ) : 'normal',
			'weight'  => isset( $props['font-weight'] ) ? strtolower( $props['font-weight'] ) : '400',
			'stretch' => isset( $props['font-stretch'] ) ? $props['font-stretch'] : '',
			'range'   => isset( $props['unicode-range'] ) ? $props['unicode-range'] : '',
			'remote'  => $pick['url'],
			'format'  => $format,
			'extra'   => self::extra_descriptors( $props ),
		);
	}

	/**
	 * Descriptors Sigla does not manage but must keep (font-feature-settings etc.).
	 *
	 * @param array $props Props.
	 * @return array
	 */
	private static function extra_descriptors( $props ) {
		$skip = array( 'font-family', 'font-style', 'font-weight', 'font-stretch', 'unicode-range', 'src', 'font-display' );
		$out  = array();
		foreach ( $props as $k => $v ) {
			if ( ! in_array( $k, $skip, true ) && preg_match( '/^[a-z\-]+$/', $k ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Split declarations on semicolons outside quotes and parentheses.
	 *
	 * @param string $body Body.
	 * @return array
	 */
	public static function split_declarations( $body ) {
		$out   = array();
		$buf   = '';
		$depth = 0;
		$quote = '';
		$len   = strlen( $body );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $body[ $i ];
			if ( $quote ) {
				if ( $c === $quote ) {
					$quote = '';
				}
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c ) {
				++$depth;
			} elseif ( ')' === $c ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( ';' === $c && 0 === $depth ) {
				$out[] = trim( $buf );
				$buf   = '';
				continue;
			}
			$buf .= $c;
		}
		if ( '' !== trim( $buf ) ) {
			$out[] = trim( $buf );
		}
		return array_filter( $out, 'strlen' );
	}

	/**
	 * Unload key for a face ("Family|weight|style").
	 *
	 * @param array $face Face.
	 * @return string
	 */
	public static function face_key( $face ) {
		return Sigla_Settings::clean_token( $face['family'] . '|' . $face['weight'] . '|' . $face['style'] );
	}

	/**
	 * Faces that should be served for a source after the user's choices.
	 *
	 * @param array $faces  Faces.
	 * @param array $source Source record.
	 * @return array
	 */
	public static function faces_to_serve( $faces, $source = array() ) {
		$s   = Sigla_Settings::get();
		$out = array();
		foreach ( $faces as $face ) {
			if ( in_array( Sigla_Settings::clean_token( $face['family'] ), $s['unload_families'], true ) ) {
				continue;
			}
			if ( in_array( self::face_key( $face ), $s['unload_faces'], true ) ) {
				continue;
			}
			if ( $face['subset'] && in_array( $face['subset'], $s['drop_subsets'], true ) ) {
				continue;
			}
			$out[] = $face;
		}
		/**
		 * Filter the faces Sigla serves for one hosted stylesheet. Pro uses
		 * this for automatic subsetting and unused-weight cleanup.
		 *
		 * @param array $out    Faces to serve.
		 * @param array $faces  All downloaded faces.
		 * @param array $source Source record.
		 */
		return (array) apply_filters( 'sigla_faces_to_serve', $out, $faces, $source );
	}

	/**
	 * Build the local stylesheet for a source.
	 *
	 * @param array $source Source record (faces with local file paths).
	 * @return string
	 */
	public static function build( $source ) {
		$display = Sigla_Settings::get_value( 'font_display' );
		$faces   = self::faces_to_serve( $source['faces'], $source );
		$css     = '';
		if ( Sigla_Util::show_branding() ) {
			$css .= '/* Local copy made by Sigla from ' . esc_url_raw( $source['url'] ) . " */\n";
		}
		foreach ( $faces as $face ) {
			if ( empty( $face['file'] ) ) {
				continue;
			}
			$css .= self::face_css( $face, $display, '../' . $face['file'] );
		}
		if ( ! empty( $source['extra'] ) ) {
			$css .= $source['extra'] . "\n";
		}
		/**
		 * Filter the generated local stylesheet. Pro appends metric-adjusted fallbacks here.
		 *
		 * @param string $css    CSS.
		 * @param array  $source Source.
		 * @param array  $faces  Faces served.
		 */
		return (string) apply_filters( 'sigla_generated_css', $css, $source, $faces );
	}

	/**
	 * One @font-face rule.
	 *
	 * @param array  $face    Face.
	 * @param string $display font-display.
	 * @param string $src     URL (relative to the stylesheet).
	 * @return string
	 */
	public static function face_css( $face, $display, $src ) {
		$lines   = array();
		$lines[] = "font-family:'" . str_replace( "'", '', $face['family'] ) . "'";
		$lines[] = 'font-style:' . $face['style'];
		$lines[] = 'font-weight:' . $face['weight'];
		if ( ! empty( $face['stretch'] ) ) {
			$lines[] = 'font-stretch:' . $face['stretch'];
		}
		if ( $display && 'auto' !== $display ) {
			$lines[] = 'font-display:' . $display;
		}
		$lines[] = "src:url('" . $src . "') format('" . $face['format'] . "')";
		if ( ! empty( $face['range'] ) ) {
			$lines[] = 'unicode-range:' . $face['range'];
		}
		if ( ! empty( $face['extra'] ) && is_array( $face['extra'] ) ) {
			foreach ( $face['extra'] as $k => $v ) {
				$lines[] = $k . ':' . $v;
			}
		}
		$prefix = $face['subset'] ? '/* ' . $face['subset'] . " */\n" : '';
		return $prefix . "@font-face{\n\t" . implode( ";\n\t", $lines ) . ";\n}\n";
	}

	/**
	 * Find every font-stylesheet URL and font-file URL inside a CSS string.
	 *
	 * @param string $css CSS.
	 * @return array { css: string[], files: string[] }
	 */
	public static function find_remote( $css ) {
		$found = array(
			'css'   => array(),
			'files' => array(),
		);
		if ( preg_match_all( '#@import\s+(?:url\(\s*)?(?:"([^"]+)"|\'([^\']+)\'|([^\'")\s;]+))#i', $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$u = '' !== $hit[1] ? $hit[1] : ( isset( $hit[3] ) && '' !== $hit[3] ? $hit[3] : $hit[2] );
				if ( Sigla_Util::is_font_css( $u ) ) {
					$found['css'][] = Sigla_Util::clean_url( $u );
				}
			}
		}
		if ( preg_match_all( '#url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)#i', $css, $m ) ) {
			foreach ( $m[1] as $u ) {
				if ( Sigla_Util::is_font_file( $u ) ) {
					$found['files'][] = Sigla_Util::clean_url( $u );
				} elseif ( Sigla_Util::is_font_css( $u ) ) {
					$found['css'][] = Sigla_Util::clean_url( $u );
				}
			}
		}
		$found['css']   = array_values( array_unique( $found['css'] ) );
		$found['files'] = array_values( array_unique( $found['files'] ) );
		return $found;
	}
}

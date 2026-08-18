<?php
/**
 * Layout CSS capture and frontend output.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Layout
 */
class Site_Cloner_Layout {

	/**
	 * Option storing active cloned stylesheet URL.
	 */
	const STYLE_OPTION = 'site_cloner_stylesheet_url';

	/**
	 * Option storing cloned site identity for the front end.
	 */
	const SITE_OPTION = 'site_cloner_site_setup';

	/**
	 * Hook frontend styles.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_cloned_styles' ), 30 );
		add_filter( 'body_class', array( $this, 'filter_body_class' ) );
	}

	/**
	 * Collect remote + inline CSS with rewritten urls (unscoped).
	 *
	 * @param string[] $stylesheet_urls Stylesheet URLs.
	 * @param string   $inline_css      Inline CSS.
	 * @return string|WP_Error
	 */
	public function collect_css( array $stylesheet_urls, $inline_css ) {
		$chunks = array();

		if ( $inline_css ) {
			$chunks[] = "/* Inline styles */\n" . $inline_css;
		}

		$stylesheet_urls = array_slice( array_values( array_unique( $stylesheet_urls ) ), 0, 12 );

		foreach ( $stylesheet_urls as $css_url ) {
			$css = $this->fetch_css( $css_url );
			if ( is_wp_error( $css ) || '' === trim( $css ) ) {
				continue;
			}

			$css      = $this->rewrite_css_urls( $css, $css_url );
			$chunks[] = "/* Source: {$css_url} */\n" . $css;
		}

		if ( empty( $chunks ) ) {
			return new WP_Error( 'no_css', __( 'No stylesheet content could be captured.', 'site-cloner' ) );
		}

		return implode( "\n\n", $chunks );
	}

	/**
	 * Fetch remote stylesheets and inline CSS, rewrite relative urls(), optionally scope.
	 *
	 * @param string[] $stylesheet_urls Stylesheet URLs.
	 * @param string   $inline_css      Inline CSS already extracted.
	 * @param string   $job_id          Job id for storage path.
	 * @param string   $scope           Optional selector scope; empty = unscoped.
	 * @return array{url:string,path:string,bytes:int,raw:string}|WP_Error
	 */
	public function build_stylesheet( array $stylesheet_urls, $inline_css, $job_id, $scope = '.site-cloner-content' ) {
		$combined = $this->collect_css( $stylesheet_urls, $inline_css );
		if ( is_wp_error( $combined ) ) {
			return $combined;
		}

		$raw = $combined;
		if ( $scope ) {
			$combined = $this->scope_css( $combined, $scope );
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'upload_dir', $upload['error'] );
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'site-cloner/' . sanitize_file_name( $job_id );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'mkdir', __( 'Could not create stylesheet directory.', 'site-cloner' ) );
		}

		$path  = $dir . '/cloned-styles.css';
		$bytes = file_put_contents( $path, $combined ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( false === $bytes ) {
			return new WP_Error( 'write_failed', __( 'Could not write stylesheet file.', 'site-cloner' ) );
		}

		$url = trailingslashit( $upload['baseurl'] ) . 'site-cloner/' . rawurlencode( sanitize_file_name( $job_id ) ) . '/cloned-styles.css';

		update_option( self::STYLE_OPTION, esc_url_raw( $url ), false );

		return array(
			'url'   => $url,
			'path'  => $path,
			'bytes' => (int) $bytes,
			'raw'   => $raw,
		);
	}

	/**
	 * Persist front-end site setup details.
	 *
	 * @param array $setup Setup data.
	 */
	public function save_site_setup( array $setup ) {
		update_option( self::SITE_OPTION, $setup, false );
	}

	/**
	 * Enqueue captured stylesheet on the front end.
	 */
	public function enqueue_cloned_styles() {
		if ( is_admin() ) {
			return;
		}

		// Cloned themes ship their own full stylesheet.
		if ( get_option( 'site_cloner_active_theme', '' ) && get_stylesheet() === get_option( 'site_cloner_active_theme', '' ) ) {
			return;
		}

		$url = get_option( self::STYLE_OPTION, '' );
		if ( ! $url ) {
			return;
		}

		wp_enqueue_style(
			'site-cloner-cloned',
			esc_url( $url ),
			array(),
			SITE_CLONER_VERSION
		);

		$extra = '
			.site-cloner-content { max-width: 100%; }
			.site-cloner-content img { max-width: 100%; height: auto; }
			.site-cloner-content * { box-sizing: border-box; }
		';
		wp_add_inline_style( 'site-cloner-cloned', $extra );
	}

	/**
	 * Mark cloned pages in body class.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function filter_body_class( $classes ) {
		if ( is_singular() ) {
			$source = get_post_meta( get_the_ID(), '_site_cloner_source_url', true );
			if ( $source ) {
				$classes[] = 'site-cloner-page';
			}
		}

		$setup = get_option( self::SITE_OPTION, array() );
		if ( ! empty( $setup['home_post_id'] ) && is_front_page() ) {
			$classes[] = 'site-cloner-home';
		}

		return $classes;
	}

	/**
	 * Fetch CSS text from a remote stylesheet.
	 *
	 * @param string $url Stylesheet URL.
	 * @return string|WP_Error
	 */
	private function fetch_css( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'SiteCloner/' . SITE_CLONER_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'bad_status', 'HTTP ' . $code );
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Make url(...) values in CSS absolute against the stylesheet URL.
	 *
	 * @param string $css      CSS text.
	 * @param string $css_url  Stylesheet URL.
	 * @return string
	 */
	public function rewrite_css_urls( $css, $css_url ) {
		$crawler = new Site_Cloner_Crawler();

		return preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i',
			function ( $matches ) use ( $crawler, $css_url ) {
				$raw = trim( $matches[2] );
				if ( '' === $raw || 0 === strpos( $raw, 'data:' ) || 0 === strpos( $raw, '#' ) ) {
					return $matches[0];
				}

				$absolute = $crawler->make_absolute_url( $raw, $css_url );
				if ( ! $absolute ) {
					return $matches[0];
				}

				return 'url("' . esc_url_raw( $absolute ) . '")';
			},
			$css
		);
	}

	/**
	 * Prefix selectors with a scope class, preserving at-rules where possible.
	 *
	 * @param string $css   CSS.
	 * @param string $scope Scope selector.
	 * @return string
	 */
	public function scope_css( $css, $scope = '.site-cloner-content' ) {
		// Protect strings / comments lightly by working line-based on rule blocks.
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );

		$out      = '';
		$offset   = 0;
		$length   = strlen( $css );
		$buffer   = '';

		while ( $offset < $length ) {
			$char = $css[ $offset ];

			if ( '@' === $char && '' === trim( $buffer ) ) {
				if ( preg_match( '/^@(keyframes|font-face|import|charset|namespace)[^;{]*[;{]/i', substr( $css, $offset ), $am ) ) {
					$chunk = $am[0];
					if ( substr( $chunk, -1 ) === '{' ) {
						$block = $this->extract_block( $css, $offset + strlen( $chunk ) - 1 );
						$name  = strtolower( $am[1] );
						if ( 'keyframes' === $name || 'font-face' === $name ) {
							$out .= substr( $css, $offset, strlen( $chunk ) - 1 ) . $block['text'];
						} elseif ( 'import' === $name || 'charset' === $name || 'namespace' === $name ) {
							$out .= $chunk;
						}
						$offset = $block['end'];
						continue;
					}
					$out   .= $chunk;
					$offset += strlen( $chunk );
					continue;
				}

				if ( preg_match( '/^@(media|supports|layer)[^{]+\{/i', substr( $css, $offset ), $am ) ) {
					$open  = $am[0];
					$block = $this->extract_block( $css, $offset + strlen( $open ) - 1 );
					$inner = substr( $block['text'], 1, -1 );
					$out  .= substr( $open, 0, -1 ) . '{' . $this->scope_css( $inner, $scope ) . '}';
					$offset = $block['end'];
					continue;
				}
			}

			if ( '{' === $char ) {
				$selectors = trim( $buffer );
				$block     = $this->extract_block( $css, $offset );
				$out      .= $this->prefix_selectors( $selectors, $scope ) . $block['text'];
				$buffer    = '';
				$offset    = $block['end'];
				continue;
			}

			$buffer .= $char;
			$offset++;
		}

		return $out . $buffer;
	}

	/**
	 * Extract a `{ ... }` block starting at the opening brace.
	 *
	 * @param string $css    Full CSS.
	 * @param int    $start  Index of `{`.
	 * @return array{text:string,end:int}
	 */
	private function extract_block( $css, $start ) {
		$depth  = 0;
		$length = strlen( $css );

		for ( $i = $start; $i < $length; $i++ ) {
			if ( '{' === $css[ $i ] ) {
				$depth++;
			} elseif ( '}' === $css[ $i ] ) {
				$depth--;
				if ( 0 === $depth ) {
					return array(
						'text' => substr( $css, $start, $i - $start + 1 ),
						'end'  => $i + 1,
					);
				}
			}
		}

		return array(
			'text' => substr( $css, $start ),
			'end'  => $length,
		);
	}

	/**
	 * Prefix a selector list.
	 *
	 * @param string $selectors Selector list.
	 * @param string $scope     Scope.
	 * @return string
	 */
	private function prefix_selectors( $selectors, $scope ) {
		if ( '' === $selectors ) {
			return $selectors;
		}

		$parts  = array_map( 'trim', explode( ',', $selectors ) );
		$scoped = array();

		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}

			if ( 0 === stripos( $part, '@' ) || 'from' === strtolower( $part ) || 'to' === strtolower( $part ) || preg_match( '/^\d+%/', $part ) ) {
				$scoped[] = $part;
				continue;
			}

			if ( 'html' === strtolower( $part ) || 'body' === strtolower( $part ) || ':root' === strtolower( $part ) ) {
				$scoped[] = $scope;
				continue;
			}

			if ( preg_match( '/^(body|html)([\.\#\[\:\s].*)$/i', $part, $m ) ) {
				$scoped[] = $scope . $m[2];
				continue;
			}

			$scoped[] = $scope . ' ' . $part;
		}

		return implode( ', ', $scoped );
	}
}

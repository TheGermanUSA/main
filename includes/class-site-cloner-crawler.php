<?php
/**
 * Website crawler.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Crawler
 */
class Site_Cloner_Crawler {

	/**
	 * Fetch a remote HTML page.
	 *
	 * @param string $url Absolute URL.
	 * @return array|WP_Error
	 */
	public function fetch_page( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 5,
				'user-agent'  => 'SiteCloner/' . SITE_CLONER_VERSION . '; ' . home_url( '/' ),
				'headers'     => array(
					'Accept' => 'text/html,application/xhtml+xml',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'bad_status',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'HTTP %d while fetching page.', 'site-cloner' ),
					(int) $code
				)
			);
		}

		$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( $content_type && false === stripos( $content_type, 'text/html' ) && false === stripos( $content_type, 'application/xhtml' ) ) {
			return new WP_Error( 'not_html', __( 'Remote URL did not return HTML.', 'site-cloner' ) );
		}

		$html = (string) wp_remote_retrieve_body( $response );
		if ( '' === trim( $html ) ) {
			return new WP_Error( 'empty_body', __( 'Remote page returned an empty body.', 'site-cloner' ) );
		}

		$final_url = $this->normalize_url( $this->resolve_final_url( $response, $url ) );
		$host      = (string) wp_parse_url( $final_url, PHP_URL_HOST );

		$extracted = $this->extract_layout_content( $html, $final_url );
		$content   = $this->absolutize_content_urls( $extracted['content'], $final_url );
		$menus     = $this->extract_menus( $html, $final_url, $host );
		$chrome    = $this->extract_theme_chrome( $html, $final_url, $host );
		$menu_design = $this->extract_menu_design( $html, $final_url );

		return array(
			'url'          => $this->normalize_url( $url ),
			'final_url'    => $final_url,
			'title'        => $this->extract_title( $html ),
			'description'  => $this->extract_meta_description( $html ),
			'content'      => $content,
			'html'         => $html,
			'images'       => $this->extract_images( $html, $final_url ),
			'assets'       => $this->extract_stylesheet_links( $html, $final_url ),
			'inline_css'   => $extracted['inline_css'],
			'body_class'   => $extracted['body_class'],
			'menus'        => $menus,
			'theme_chrome' => $chrome,
			'menu_design'  => $menu_design,
			'is_home'      => $this->is_likely_home( $final_url, $url ),
		);
	}

	/**
	 * Extract menu structure/classes/toggle markup for the mirrored menu plugin.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Base URL.
	 * @return array
	 */
	public function extract_menu_design( $html, $base_url ) {
		$design = array(
			'nav_tag'            => 'nav',
			'nav_id'             => '',
			'nav_class'          => 'main-navigation',
			'nav_aria_label'     => 'Primary',
			'menu_id'            => 'primary-menu',
			'menu_class'         => 'menu',
			'item_class'         => 'menu-item',
			'link_class'         => '',
			'has_children_class' => 'menu-item-has-children',
			'sub_menu_class'     => 'sub-menu',
			'current_class'      => 'current-menu-item',
			'toggle_html'        => '',
			'toggle_class'       => 'menu-toggle',
			'toggle_label'       => 'Menu',
			'breakpoint'         => 768,
			'depth'              => 3,
			'hover_dropdowns'    => true,
			'click_submenus'     => true,
		);

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $design;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );

		$nav = $this->first_node(
			$xpath,
			array(
				'//nav',
				'//*[@role="navigation"]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " main-navigation ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " primary-menu ")]',
				'//*[@id="site-navigation" or @id="main-navigation" or @id="primary-navigation"]',
			)
		);

		if ( ! $nav ) {
			return $design;
		}

		$design['nav_tag'] = strtolower( $nav->nodeName );
		$design['nav_id']  = trim( (string) $nav->getAttribute( 'id' ) );
		$nav_class         = trim( (string) $nav->getAttribute( 'class' ) );
		if ( $nav_class ) {
			$design['nav_class'] = $nav_class;
		}
		$aria = trim( (string) $nav->getAttribute( 'aria-label' ) );
		if ( $aria ) {
			$design['nav_aria_label'] = $aria;
		}

		$ul = null;
		$uls = $xpath->query( './/ul', $nav );
		if ( $uls && $uls->length > 0 ) {
			$best = null;
			$best_count = -1;
			foreach ( $uls as $candidate ) {
				// Prefer top-level lists (parent is nav or direct wrapper).
				$count = $xpath->query( './li', $candidate )->length;
				if ( $count > $best_count ) {
					$best_count = $count;
					$best       = $candidate;
				}
			}
			$ul = $best;
		}

		if ( $ul ) {
			$menu_class = trim( (string) $ul->getAttribute( 'class' ) );
			if ( $menu_class ) {
				$design['menu_class'] = $menu_class;
			}
			$menu_id = trim( (string) $ul->getAttribute( 'id' ) );
			if ( $menu_id ) {
				$design['menu_id'] = $menu_id;
			}

			$first_li = $xpath->query( './li', $ul )->item( 0 );
			if ( $first_li instanceof DOMElement ) {
				$li_class = trim( (string) $first_li->getAttribute( 'class' ) );
				if ( $li_class ) {
					$design['item_class'] = $this->first_token( $li_class, 'menu-item' );
					if ( preg_match( '/(menu-item-has-children|has-children|has-submenu|has_children|dropdown|menu-item-has-child)/i', $li_class, $m ) ) {
						$design['has_children_class'] = $m[1];
					}
				}

				$anchor = $xpath->query( './a', $first_li )->item( 0 );
				if ( $anchor instanceof DOMElement ) {
					$link_class = trim( (string) $anchor->getAttribute( 'class' ) );
					if ( $link_class ) {
						$design['link_class'] = $link_class;
					}
				}

				$sub = $xpath->query( './ul', $first_li )->item( 0 );
				if ( ! $sub ) {
					// Look for any submenu under top-level items.
					$sub = $xpath->query( './li/ul', $ul )->item( 0 );
				}
				if ( $sub instanceof DOMElement ) {
					$sub_class = trim( (string) $sub->getAttribute( 'class' ) );
					if ( $sub_class ) {
						$design['sub_menu_class'] = $sub_class;
					}
					$design['depth'] = max( 2, (int) $design['depth'] );
				}
			}

			// Detect has-children class from any li that contains a nested ul.
			$parents = $xpath->query( './li[ul]', $ul );
			if ( $parents && $parents->length > 0 ) {
				$parent_class = trim( (string) $parents->item( 0 )->getAttribute( 'class' ) );
				if ( preg_match( '/(menu-item-has-children|has-children|has-submenu|has_children|dropdown)/i', $parent_class, $m ) ) {
					$design['has_children_class'] = $m[1];
				}
			}
		}

		// Mobile toggle near the nav / in header.
		$toggle = $this->first_node(
			$xpath,
			array(
				'//button[contains(concat(" ", normalize-space(@class), " "), " menu-toggle ")]',
				'//button[contains(concat(" ", normalize-space(@class), " "), " navbar-toggle ")]',
				'//button[contains(concat(" ", normalize-space(@class), " "), " nav-toggle ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " menu-toggle ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " hamburger ")]',
				'//button[@aria-controls="' . ( $design['nav_id'] ? $design['nav_id'] : 'site-navigation' ) . '"]',
				'//button[contains(translate(@aria-label,"MENU","menu"),"menu")]',
			)
		);

		if ( $toggle ) {
			$toggle_class = trim( (string) $toggle->getAttribute( 'class' ) );
			if ( $toggle_class ) {
				$design['toggle_class'] = $toggle_class;
			}
			$label = trim( (string) $toggle->getAttribute( 'aria-label' ) );
			if ( ! $label ) {
				$label = trim( preg_replace( '/\s+/', ' ', $toggle->textContent ) );
			}
			if ( $label ) {
				$design['toggle_label'] = $label;
			}
			$clone = $toggle->cloneNode( true );
			// Neutralize inline handlers.
			if ( $clone instanceof DOMElement ) {
				$clone->removeAttribute( 'onclick' );
				$design['toggle_html'] = $dom->saveHTML( $clone );
			}
		}

		return $design;
	}

	/**
	 * First class token or fallback.
	 *
	 * @param string $class_attr Class attribute.
	 * @param string $fallback   Fallback.
	 * @return string
	 */
	private function first_token( $class_attr, $fallback ) {
		$parts = preg_split( '/\s+/', trim( $class_attr ) );
		return ! empty( $parts[0] ) ? $parts[0] : $fallback;
	}

	/**
	 * Extract header/footer chrome and branding for theme generation.
	 *
	 * @param string $html     Full HTML.
	 * @param string $base_url Base URL.
	 * @param string $host     Host.
	 * @return array
	 */
	public function extract_theme_chrome( $html, $base_url, $host ) {
		$chrome = array(
			'site_name'      => $this->extract_site_name( $html ),
			'logo_url'       => '',
			'favicon'        => '',
			'header_html'    => '',
			'footer_html'    => '',
			'menu_class'     => 'menu',
			'header_classes' => 'site-header',
			'footer_classes' => 'site-footer',
			'body_class'     => '',
		);

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $chrome;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );

		$bodies = $dom->getElementsByTagName( 'body' );
		if ( $bodies->length > 0 ) {
			$chrome['body_class'] = trim( (string) $bodies->item( 0 )->getAttribute( 'class' ) );
		}

		$header = $this->first_node(
			$xpath,
			array(
				'//header',
				'//*[@role="banner"]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " site-header ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " main-header ")]',
				'//*[@id="header" or @id="masthead" or @id="site-header"]',
			)
		);

		if ( $header ) {
			$this->strip_scripts_from_node( $header );
			$class = trim( (string) $header->getAttribute( 'class' ) );
			if ( $class ) {
				$chrome['header_classes'] = $class;
			}
			$chrome['header_html'] = $this->absolutize_content_urls( $dom->saveHTML( $header ), $base_url );
			$chrome['logo_url']    = $this->find_logo_in_node( $header, $base_url, $xpath );
			$chrome['menu_class']  = $this->find_menu_class( $header, $xpath );
		}

		$footer = $this->first_node(
			$xpath,
			array(
				'//footer',
				'//*[@role="contentinfo"]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " site-footer ")]',
				'//*[@id="footer" or @id="colophon" or @id="site-footer"]',
			)
		);

		if ( $footer ) {
			$this->strip_scripts_from_node( $footer );
			$class = trim( (string) $footer->getAttribute( 'class' ) );
			if ( $class ) {
				$chrome['footer_classes'] = $class;
			}
			$chrome['footer_html'] = $this->absolutize_content_urls( $dom->saveHTML( $footer ), $base_url );
		}

		if ( ! $chrome['logo_url'] ) {
			$chrome['logo_url'] = $this->extract_logo_fallback( $html, $base_url );
		}

		$chrome['favicon'] = $this->extract_favicon( $html, $base_url );

		return $chrome;
	}

	/**
	 * Return the first matching XPath node.
	 *
	 * @param DOMXPath $xpath   XPath.
	 * @param string[] $queries Queries.
	 * @return DOMElement|null
	 */
	private function first_node( DOMXPath $xpath, array $queries ) {
		foreach ( $queries as $query ) {
			$nodes = $xpath->query( $query );
			if ( $nodes && $nodes->length > 0 && $nodes->item( 0 ) instanceof DOMElement ) {
				return $nodes->item( 0 );
			}
		}
		return null;
	}

	/**
	 * Remove script/noscript nodes under a chrome node.
	 *
	 * @param DOMElement $root Root.
	 */
	private function strip_scripts_from_node( DOMElement $root ) {
		$remove = array();
		foreach ( array( 'script', 'noscript' ) as $tag ) {
			foreach ( $root->getElementsByTagName( $tag ) as $node ) {
				$remove[] = $node;
			}
		}
		foreach ( $remove as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	/**
	 * Find a logo image inside a header node.
	 *
	 * @param DOMElement $header   Header.
	 * @param string     $base_url Base URL.
	 * @param DOMXPath   $xpath    XPath.
	 * @return string
	 */
	private function find_logo_in_node( DOMElement $header, $base_url, DOMXPath $xpath ) {
		$images = $xpath->query( './/img', $header );
		if ( ! $images ) {
			return '';
		}

		foreach ( $images as $img ) {
			$class = strtolower( (string) $img->getAttribute( 'class' ) . ' ' . (string) $img->parentNode->getAttribute( 'class' ) );
			$alt   = strtolower( (string) $img->getAttribute( 'alt' ) );
			$src   = $img->getAttribute( 'src' ) ? $img->getAttribute( 'src' ) : $img->getAttribute( 'data-src' );

			if ( ! $src ) {
				continue;
			}

			$score = 0;
			if ( false !== strpos( $class, 'logo' ) || false !== strpos( $alt, 'logo' ) ) {
				$score += 10;
			}
			if ( false !== strpos( strtolower( $src ), 'logo' ) ) {
				$score += 5;
			}

			if ( $score > 0 ) {
				$absolute = $this->make_absolute_url( $src, $base_url );
				return $absolute ? $absolute : '';
			}
		}

		// Fall back to first header image.
		$first = $images->item( 0 );
		if ( $first ) {
			$src = $first->getAttribute( 'src' ) ? $first->getAttribute( 'src' ) : $first->getAttribute( 'data-src' );
			$absolute = $this->make_absolute_url( $src, $base_url );
			return $absolute ? $absolute : '';
		}

		return '';
	}

	/**
	 * Detect menu UL class from header.
	 *
	 * @param DOMElement $header Header.
	 * @param DOMXPath   $xpath  XPath.
	 * @return string
	 */
	private function find_menu_class( DOMElement $header, DOMXPath $xpath ) {
		$uls = $xpath->query( './/nav//ul|.//*[@role="navigation"]//ul|.//ul[contains(concat(" ", normalize-space(@class), " "), " menu ")]', $header );
		if ( $uls && $uls->length > 0 ) {
			$class = trim( (string) $uls->item( 0 )->getAttribute( 'class' ) );
			if ( $class ) {
				return $class;
			}
		}
		return 'menu';
	}

	/**
	 * Extract a human site name.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function extract_site_name( $html ) {
		if ( preg_match( '/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\'](.*?)["\']/is', $html, $m ) ) {
			return html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( preg_match( '/<meta[^>]+content=["\'](.*?)["\'][^>]+property=["\']og:site_name["\']/is', $html, $m ) ) {
			return html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
			$title = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$parts = preg_split( '/\s*[\|\-–—]\s*/u', $title );
			if ( ! empty( $parts ) ) {
				$candidate = trim( end( $parts ) );
				if ( $candidate ) {
					return $candidate;
				}
			}
			return trim( $title );
		}
		return '';
	}

	/**
	 * Favicon URL.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Base.
	 * @return string
	 */
	private function extract_favicon( $html, $base_url ) {
		if ( preg_match( '/<link[^>]+rel=["\'](?:shortcut )?icon["\'][^>]+href=["\']([^"\']+)["\']/is', $html, $m ) ) {
			$absolute = $this->make_absolute_url( $m[1], $base_url );
			return $absolute ? $absolute : '';
		}
		if ( preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\'](?:shortcut )?icon["\']/is', $html, $m ) ) {
			$absolute = $this->make_absolute_url( $m[1], $base_url );
			return $absolute ? $absolute : '';
		}
		return '';
	}

	/**
	 * Logo fallback from common meta/link tags.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Base.
	 * @return string
	 */
	private function extract_logo_fallback( $html, $base_url ) {
		if ( preg_match( '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/is', $html, $m ) ) {
			$absolute = $this->make_absolute_url( $m[1], $base_url );
			return $absolute ? $absolute : '';
		}
		return '';
	}

	/**
	 * Extract layout-preserving main content and inline CSS.
	 *
	 * Keeps structural markup/classes/inline styles; removes scripts and
	 * chrome that WordPress will replace (primary nav / site footer).
	 *
	 * @param string $html     Full HTML.
	 * @param string $base_url Base URL.
	 * @return array{content:string,inline_css:string,body_class:string}
	 */
	public function extract_layout_content( $html, $base_url ) {
		$inline_css = $this->extract_inline_styles( $html );

		if ( ! class_exists( 'DOMDocument' ) ) {
			return array(
				'content'    => $this->strip_dangerous( $html ),
				'inline_css' => $inline_css,
				'body_class' => '',
			);
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		$xpath      = new DOMXPath( $dom );
		$body_class = '';
		$bodies     = $dom->getElementsByTagName( 'body' );
		if ( $bodies->length > 0 ) {
			$body_class = trim( (string) $bodies->item( 0 )->getAttribute( 'class' ) );
		}

		$target = $this->find_content_root( $xpath, $dom );
		if ( ! $target ) {
			return array(
				'content'    => $this->strip_dangerous( $html ),
				'inline_css' => $inline_css,
				'body_class' => $body_class,
			);
		}

		$this->remove_nodes(
			$xpath,
			$target,
			array(
				'.//script',
				'.//noscript',
				'.//iframe[not(contains(@src,"youtube") or contains(@src,"vimeo") or contains(@src,"maps"))]',
				'.//template',
			)
		);

		// Drop site chrome WordPress will replace, but keep hero/header content blocks.
		$this->remove_nodes(
			$xpath,
			$target,
			array(
				'.//nav',
				'.//*[@role="navigation"]',
				'.//*[contains(concat(" ", normalize-space(@class), " "), " navbar ")]',
				'.//*[contains(concat(" ", normalize-space(@class), " "), " main-navigation ")]',
				'.//*[contains(concat(" ", normalize-space(@class), " "), " primary-menu ")]',
				'.//*[@id="menu" or @id="main-menu" or @id="primary-menu" or @id="site-navigation"]',
				'.//footer',
				'.//*[@role="contentinfo"]',
				'.//*[contains(concat(" ", normalize-space(@class), " "), " site-footer ")]',
				'.//*[@id="footer" or @id="colophon"]',
			)
		);

		// Prefer keeping attributes that drive layout.
		$content = '';
		foreach ( $target->childNodes as $child ) {
			$content .= $dom->saveHTML( $child );
		}

		if ( '' === trim( $content ) ) {
			$content = $dom->saveHTML( $target );
		}

		$content = $this->strip_dangerous( $content );
		$content = $this->preserve_lazy_images( $content );

		return array(
			'content'    => trim( $content ),
			'inline_css' => $inline_css,
			'body_class' => $body_class,
		);
	}

	/**
	 * Choose the best content root node for layout fidelity.
	 *
	 * @param DOMXPath    $xpath XPath.
	 * @param DOMDocument $dom   Document.
	 * @return DOMElement|null
	 */
	private function find_content_root( DOMXPath $xpath, DOMDocument $dom ) {
		$candidates = array(
			'//main',
			'//*[@role="main"]',
			'//*[contains(concat(" ", normalize-space(@class), " "), " site-main ")]',
			'//*[@id="content" or @id="main" or @id="primary" or @id="main-content"]',
			'//article',
			'//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
			'//*[contains(concat(" ", normalize-space(@class), " "), " content ")]',
			'//body',
		);

		$best      = null;
		$best_score = -1;

		foreach ( $candidates as $query ) {
			$nodes = $xpath->query( $query );
			if ( ! $nodes || 0 === $nodes->length ) {
				continue;
			}

			$node  = $nodes->item( 0 );
			$text  = trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
			$score = strlen( $text );

			// Prefer landmarks with rich structure.
			$score += $xpath->query( './/section|.//div|.//img|.//h1|.//h2', $node )->length * 20;

			if ( 'body' === strtolower( $node->nodeName ) ) {
				$score = (int) ( $score * 0.85 );
			}

			if ( $score > $best_score ) {
				$best_score = $score;
				$best       = $node;
			}
		}

		return $best instanceof DOMElement ? $best : null;
	}

	/**
	 * Remove nodes matched by XPath queries under a root.
	 *
	 * @param DOMXPath   $xpath   XPath.
	 * @param DOMNode    $root    Root.
	 * @param string[]   $queries Queries relative to root.
	 */
	private function remove_nodes( DOMXPath $xpath, $root, array $queries ) {
		foreach ( $queries as $query ) {
			$nodes  = $xpath->query( $query, $root );
			$remove = array();
			if ( ! $nodes ) {
				continue;
			}
			foreach ( $nodes as $node ) {
				$remove[] = $node;
			}
			foreach ( $remove as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}
	}

	/**
	 * Extract nested navigation menus from the page.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Base URL.
	 * @param string $host     Source host.
	 * @return array[]
	 */
	public function extract_menus( $html, $base_url, $host ) {
		$menus = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $menus;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );
		$roots = $xpath->query(
			'//nav|//*[@role="navigation"]|//*[contains(concat(" ", normalize-space(@class), " "), " menu ")]|//*[contains(concat(" ", normalize-space(@class), " "), " nav ")]|//*[@id="menu" or @id="main-menu" or @id="primary-menu" or @id="site-navigation"]'
		);

		if ( ! $roots ) {
			return $menus;
		}

		$seen_signatures = array();
		$index           = 0;

		foreach ( $roots as $root ) {
			$ul = null;
			if ( 'ul' === strtolower( $root->nodeName ) ) {
				$ul = $root;
			} else {
				$uls = $xpath->query( './/ul', $root );
				if ( $uls && $uls->length > 0 ) {
					// Prefer the largest top-level list.
					$best_ul    = null;
					$best_count = -1;
					foreach ( $uls as $candidate ) {
						$count = $xpath->query( './li', $candidate )->length;
						if ( $count > $best_count ) {
							$best_count = $count;
							$best_ul    = $candidate;
						}
					}
					$ul = $best_ul;
				}
			}

			if ( ! $ul ) {
				continue;
			}

			$items = $this->parse_menu_list( $ul, $base_url, $host, $xpath );
			if ( count( $items ) < 1 ) {
				continue;
			}

			$signature = wp_json_encode( $items );
			if ( isset( $seen_signatures[ $signature ] ) ) {
				continue;
			}
			$seen_signatures[ $signature ] = true;

			$name = $this->guess_menu_name( $root, $index );
			$menus[] = array(
				'name'  => $name,
				'items' => $items,
			);
			$index++;

			if ( count( $menus ) >= 3 ) {
				break;
			}
		}

		return $menus;
	}

	/**
	 * Parse a UL into a menu tree.
	 *
	 * @param DOMElement $ul       List element.
	 * @param string     $base_url Base URL.
	 * @param string     $host     Host.
	 * @param DOMXPath   $xpath    XPath.
	 * @return array[]
	 */
	private function parse_menu_list( DOMElement $ul, $base_url, $host, DOMXPath $xpath ) {
		$items = array();

		foreach ( $xpath->query( './li', $ul ) as $li ) {
			$anchor = null;
			foreach ( $xpath->query( './a', $li ) as $a ) {
				$anchor = $a;
				break;
			}

			if ( ! $anchor ) {
				continue;
			}

			$href  = trim( (string) $anchor->getAttribute( 'href' ) );
			$title = trim( preg_replace( '/\s+/', ' ', $anchor->textContent ) );
			if ( '' === $title ) {
				$title = __( 'Menu item', 'site-cloner' );
			}

			$url = '';
			if ( $href && '#' !== $href && 0 !== stripos( $href, 'javascript:' ) && 0 !== stripos( $href, 'mailto:' ) && 0 !== stripos( $href, 'tel:' ) ) {
				$absolute = $this->make_absolute_url( $href, $base_url );
				if ( $absolute && wp_http_validate_url( $absolute ) ) {
					$link_host = (string) wp_parse_url( $absolute, PHP_URL_HOST );
					if ( ! $host || strtolower( $link_host ) === strtolower( $host ) ) {
						$url = $this->normalize_url( $absolute );
					} else {
						$url = $absolute;
					}
				}
			}

			$child_items = array();
			$child_ul    = $xpath->query( './ul', $li );
			if ( $child_ul && $child_ul->length > 0 ) {
				$child_items = $this->parse_menu_list( $child_ul->item( 0 ), $base_url, $host, $xpath );
			}

			$items[] = array(
				'title'    => html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'url'      => $url,
				'children' => $child_items,
			);
		}

		return $items;
	}

	/**
	 * Guess a readable menu name.
	 *
	 * @param DOMElement $root  Nav root.
	 * @param int        $index Index.
	 * @return string
	 */
	private function guess_menu_name( DOMElement $root, $index ) {
		$aria = trim( (string) $root->getAttribute( 'aria-label' ) );
		if ( $aria ) {
			return $aria;
		}

		$id = trim( (string) $root->getAttribute( 'id' ) );
		if ( $id ) {
			return ucwords( str_replace( array( '-', '_' ), ' ', $id ) );
		}

		$class = trim( (string) $root->getAttribute( 'class' ) );
		if ( $class && preg_match( '/(primary|main|header|footer|top|secondary)[-_\s]?menu/i', $class, $m ) ) {
			return ucwords( str_replace( array( '-', '_' ), ' ', $m[0] ) );
		}

		if ( 0 === $index ) {
			return __( 'Primary Menu', 'site-cloner' );
		}

		return sprintf(
			/* translators: %d: menu index */
			__( 'Cloned Menu %d', 'site-cloner' ),
			$index + 1
		);
	}

	/**
	 * Whether a URL looks like the site homepage.
	 *
	 * @param string $final_url Final URL.
	 * @param string $requested Requested URL.
	 * @return bool
	 */
	public function is_likely_home( $final_url, $requested = '' ) {
		foreach ( array( $final_url, $requested ) as $candidate ) {
			if ( ! $candidate ) {
				continue;
			}
			$path = (string) wp_parse_url( $candidate, PHP_URL_PATH );
			$path = trim( $path );
			if ( '' === $path || '/' === $path || preg_match( '#^/index\.(html?|php)$#i', $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extract CSS from <style> tags.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function extract_inline_styles( $html ) {
		$css = array();
		if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $matches ) ) {
			foreach ( $matches[1] as $block ) {
				$block = trim( $block );
				if ( $block ) {
					$css[] = $block;
				}
			}
		}

		return implode( "\n\n", $css );
	}

	/**
	 * Promote common lazy-load attributes to src.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	private function preserve_lazy_images( $content ) {
		$content = preg_replace_callback(
			'/<img\b([^>]*)>/i',
			function ( $m ) {
				$attrs = $m[1];
				if ( ! preg_match( '/\bsrc=/i', $attrs ) ) {
					if ( preg_match( '/\bdata-src=(["\'])(.*?)\1/i', $attrs, $ds ) ) {
						$attrs .= ' src="' . esc_attr( $ds[2] ) . '"';
					} elseif ( preg_match( '/\bdata-lazy-src=(["\'])(.*?)\1/i', $attrs, $ds ) ) {
						$attrs .= ' src="' . esc_attr( $ds[2] ) . '"';
					}
				}
				return '<img' . $attrs . '>';
			},
			$content
		);

		return $content;
	}

	/**
	 * Rewrite relative src/href values in a content fragment to absolute URLs.
	 *
	 * @param string $content  HTML fragment.
	 * @param string $base_url Base page URL.
	 * @return string
	 */
	public function absolutize_content_urls( $content, $base_url ) {
		if ( '' === trim( (string) $content ) || ! class_exists( 'DOMDocument' ) ) {
			return $content;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$wrapped = '<div id="site-cloner-root">' . $content . '</div>';
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $wrapped );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );
		$nodes = $xpath->query( '//*[@src]|//*[@href]|//*[@srcset]|//*[@style]' );

		if ( $nodes ) {
			foreach ( $nodes as $node ) {
				foreach ( array( 'src', 'href', 'data-src', 'data-lazy-src' ) as $attr ) {
					if ( ! $node->hasAttribute( $attr ) ) {
						continue;
					}
					$value = trim( $node->getAttribute( $attr ) );
					if ( '' === $value || 0 === strpos( $value, '#' ) || 0 === strpos( $value, 'data:' ) || 0 === stripos( $value, 'mailto:' ) || 0 === stripos( $value, 'tel:' ) || 0 === stripos( $value, 'javascript:' ) ) {
						continue;
					}
					$absolute = $this->make_absolute_url( $value, $base_url );
					if ( $absolute ) {
						$node->setAttribute( $attr, $absolute );
					}
				}

				if ( $node->hasAttribute( 'srcset' ) ) {
					$srcset = $this->absolutize_srcset( $node->getAttribute( 'srcset' ), $base_url );
					$node->setAttribute( 'srcset', $srcset );
				}

				if ( $node->hasAttribute( 'style' ) ) {
					$style = $this->absolutize_style_urls( $node->getAttribute( 'style' ), $base_url );
					$node->setAttribute( 'style', $style );
				}
			}
		}

		$root = $dom->getElementById( 'site-cloner-root' );
		if ( ! $root ) {
			return $content;
		}

		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}

		return $out;
	}

	/**
	 * Absolutize srcset candidates.
	 *
	 * @param string $srcset   Srcset attribute.
	 * @param string $base_url Base URL.
	 * @return string
	 */
	private function absolutize_srcset( $srcset, $base_url ) {
		$parts = array();
		foreach ( preg_split( '/\s*,\s*/', $srcset ) as $part ) {
			$bits = preg_split( '/\s+/', trim( $part ) );
			if ( empty( $bits[0] ) ) {
				continue;
			}
			$absolute = $this->make_absolute_url( $bits[0], $base_url );
			$bits[0]  = $absolute ? $absolute : $bits[0];
			$parts[]  = implode( ' ', $bits );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Absolutize url() values inside inline style attributes.
	 *
	 * @param string $style    Style attribute.
	 * @param string $base_url Base URL.
	 * @return string
	 */
	private function absolutize_style_urls( $style, $base_url ) {
		return preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i',
			function ( $matches ) use ( $base_url ) {
				$raw = trim( $matches[2] );
				if ( '' === $raw || 0 === strpos( $raw, 'data:' ) ) {
					return $matches[0];
				}
				$absolute = $this->make_absolute_url( $raw, $base_url );
				return $absolute ? 'url("' . $absolute . '")' : $matches[0];
			},
			$style
		);
	}

	/**
	 * Extract same-site (or all) links from HTML.
	 *
	 * @param string $html      Page HTML.
	 * @param string $base_url  Base URL for relative links.
	 * @param string $host      Allowed host when same-host filtering is on.
	 * @param bool   $same_host Restrict to source host.
	 * @return string[]
	 */
	public function extract_links( $html, $base_url, $host, $same_host = true ) {
		$links = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $links;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		foreach ( $dom->getElementsByTagName( 'a' ) as $anchor ) {
			$href = trim( (string) $anchor->getAttribute( 'href' ) );
			if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) || 0 === stripos( $href, 'javascript:' ) ) {
				continue;
			}

			$absolute = $this->make_absolute_url( $href, $base_url );
			if ( ! $absolute || ! wp_http_validate_url( $absolute ) ) {
				continue;
			}

			$absolute  = $this->normalize_url( $absolute );
			$link_host = wp_parse_url( $absolute, PHP_URL_HOST );

			if ( $same_host && $host && strtolower( (string) $link_host ) !== strtolower( (string) $host ) ) {
				continue;
			}

			$path = (string) wp_parse_url( $absolute, PHP_URL_PATH );
			if ( $this->looks_like_binary_path( $path ) ) {
				continue;
			}

			$links[ $absolute ] = $absolute;
		}

		return array_values( $links );
	}

	/**
	 * Extract image URLs from HTML.
	 *
	 * @param string $html     Page HTML.
	 * @param string $base_url Base URL.
	 * @return string[]
	 */
	public function extract_images( $html, $base_url ) {
		$images = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $images;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		foreach ( $dom->getElementsByTagName( 'img' ) as $img ) {
			$candidates = array(
				$img->getAttribute( 'src' ),
				$img->getAttribute( 'data-src' ),
				$img->getAttribute( 'data-lazy-src' ),
			);

			$srcset = $img->getAttribute( 'srcset' );
			if ( $srcset ) {
				foreach ( preg_split( '/\s*,\s*/', $srcset ) as $part ) {
					$bits = preg_split( '/\s+/', trim( $part ) );
					if ( ! empty( $bits[0] ) ) {
						$candidates[] = $bits[0];
					}
				}
			}

			foreach ( $candidates as $candidate ) {
				$candidate = trim( (string) $candidate );
				if ( '' === $candidate || 0 === strpos( $candidate, 'data:' ) ) {
					continue;
				}

				$absolute = $this->make_absolute_url( $candidate, $base_url );
				if ( $absolute && wp_http_validate_url( $absolute ) ) {
					$images[ $absolute ] = $absolute;
				}
			}
		}

		// Background images in inline styles.
		if ( preg_match_all( '/background(?:-image)?\s*:[^;]*url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', $html, $bg ) ) {
			foreach ( $bg[1] as $candidate ) {
				$candidate = trim( $candidate );
				if ( '' === $candidate || 0 === strpos( $candidate, 'data:' ) ) {
					continue;
				}
				$absolute = $this->make_absolute_url( $candidate, $base_url );
				if ( $absolute && wp_http_validate_url( $absolute ) ) {
					$images[ $absolute ] = $absolute;
				}
			}
		}

		return array_values( $images );
	}

	/**
	 * Extract stylesheet URLs.
	 *
	 * @param string $html     Page HTML.
	 * @param string $base_url Base URL.
	 * @return string[]
	 */
	public function extract_stylesheet_links( $html, $base_url ) {
		$assets = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $assets;
		}

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		foreach ( $dom->getElementsByTagName( 'link' ) as $link ) {
			$rel = strtolower( (string) $link->getAttribute( 'rel' ) );
			if ( false === strpos( $rel, 'stylesheet' ) ) {
				continue;
			}

			$href     = trim( (string) $link->getAttribute( 'href' ) );
			$absolute = $this->make_absolute_url( $href, $base_url );
			if ( $absolute && wp_http_validate_url( $absolute ) ) {
				$assets[ $absolute ] = $absolute;
			}
		}

		return array_values( $assets );
	}

	/**
	 * Extract document title.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function extract_title( $html ) {
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $matches ) ) {
			$title = html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$title = trim( preg_replace( '/\s*[\|\-–—].*$/u', '', $title ) );
			if ( $title ) {
				return $title;
			}
		}

		if ( preg_match( '/<h1[^>]*>(.*?)<\/h1>/is', $html, $matches ) ) {
			return html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		return __( 'Untitled page', 'site-cloner' );
	}

	/**
	 * Extract meta description.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function extract_meta_description( $html ) {
		if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/is', $html, $matches ) ) {
			return html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		if ( preg_match( '/<meta[^>]+content=["\'](.*?)["\'][^>]+name=["\']description["\']/is', $html, $matches ) ) {
			return html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		return '';
	}

	/**
	 * Strip scripts/comments while keeping layout markup.
	 *
	 * @param string $html HTML fragment.
	 * @return string
	 */
	private function strip_dangerous( $html ) {
		$html = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );
		$html = preg_replace( '/<noscript\b[^>]*>.*?<\/noscript>/is', '', $html );
		$html = preg_replace( '/<!--.*?-->/s', '', $html );

		return trim( (string) $html );
	}

	/**
	 * Resolve the effective final URL after redirects.
	 *
	 * @param array|WP_HTTP_Requests_Response $response HTTP response.
	 * @param string                          $fallback Original URL.
	 * @return string
	 */
	private function resolve_final_url( $response, $fallback ) {
		$history = wp_remote_retrieve_header( $response, 'location' );
		if ( is_string( $history ) && $history && wp_http_validate_url( $history ) ) {
			return $history;
		}

		return $fallback;
	}

	/**
	 * Convert a possibly relative URL to absolute.
	 *
	 * @param string $url      URL.
	 * @param string $base_url Base.
	 * @return string|false
	 */
	public function make_absolute_url( $url, $base_url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return false;
		}

		if ( preg_match( '#^(https?:)?//#i', $url ) ) {
			if ( 0 === strpos( $url, '//' ) ) {
				$scheme = wp_parse_url( $base_url, PHP_URL_SCHEME );
				$url    = ( $scheme ? $scheme : 'https' ) . ':' . $url;
			}
			return $url;
		}

		$parts = wp_parse_url( $base_url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		$origin = $parts['scheme'] . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . $parts['port'];
		}

		if ( 0 === strpos( $url, '/' ) ) {
			return $origin . $url;
		}

		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$dir  = preg_replace( '#/[^/]*$#', '/', $path );

		return $origin . $dir . $url;
	}

	/**
	 * Normalize URL for de-duplication.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function normalize_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
		$query  = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';

		$path = preg_replace( '#/index\.(html?|php)$#i', '/', $path );

		return $scheme . '://' . $host . $port . $path . $query;
	}

	/**
	 * Detect asset-like paths that should not be crawled as pages.
	 *
	 * @param string $path URL path.
	 * @return bool
	 */
	private function looks_like_binary_path( $path ) {
		return (bool) preg_match( '/\.(pdf|zip|rar|7z|tar|gz|jpg|jpeg|png|gif|webp|svg|ico|mp3|mp4|avi|mov|wmv|css|js|json|xml|woff2?|ttf|eot)(\?|$)/i', $path );
	}
}

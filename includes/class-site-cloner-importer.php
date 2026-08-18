<?php
/**
 * Import crawled pages into WordPress.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Importer
 */
class Site_Cloner_Importer {

	/**
	 * Layout helper.
	 *
	 * @var Site_Cloner_Layout
	 */
	private $layout;

	/**
	 * Theme builder.
	 *
	 * @var Site_Cloner_Theme_Builder
	 */
	private $theme_builder;

	/**
	 * Menu plugin builder.
	 *
	 * @var Site_Cloner_Menu_Plugin_Builder
	 */
	private $menu_plugin_builder;

	/**
	 * Constructor.
	 *
	 * @param Site_Cloner_Layout              $layout              Layout helper.
	 * @param Site_Cloner_Theme_Builder       $theme_builder       Theme builder.
	 * @param Site_Cloner_Menu_Plugin_Builder $menu_plugin_builder Menu plugin builder.
	 */
	public function __construct( Site_Cloner_Layout $layout, Site_Cloner_Theme_Builder $theme_builder, Site_Cloner_Menu_Plugin_Builder $menu_plugin_builder ) {
		$this->layout              = $layout;
		$this->theme_builder       = $theme_builder;
		$this->menu_plugin_builder = $menu_plugin_builder;
	}

	/**
	 * Import one crawled page as a WordPress page, sideloading images.
	 *
	 * @param array $page Page data from crawler.
	 * @param array $job  Current job (for context / meta).
	 * @return array|WP_Error
	 */
	public function import_page( array $page, array $job ) {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$title   = ! empty( $page['title'] ) ? sanitize_text_field( $page['title'] ) : __( 'Untitled page', 'site-cloner' );
		$content = isset( $page['content'] ) ? $page['content'] : '';
		$source  = isset( $page['url'] ) ? esc_url_raw( $page['url'] ) : '';
		$final   = ! empty( $page['final_url'] ) ? esc_url_raw( $page['final_url'] ) : $source;

		$existing     = $this->find_existing_by_source( $source );
		$assets_saved = 0;
		$image_map    = array();

		$images = isset( $page['images'] ) && is_array( $page['images'] ) ? $page['images'] : array();
		$images = array_slice( $images, 0, 60 );

		foreach ( $images as $image_url ) {
			$attachment_id = $this->sideload_image( $image_url, 0, $title );
			if ( is_wp_error( $attachment_id ) ) {
				continue;
			}

			$local = wp_get_attachment_url( $attachment_id );
			if ( $local ) {
				$image_map[ $image_url ] = $local;
				$assets_saved++;
			}
		}

		if ( ! empty( $image_map ) ) {
			$content = strtr( $content, $image_map );
		}

		$content = $this->sanitize_content( $content );
		$content = $this->wrap_layout_content( $content, isset( $page['body_class'] ) ? $page['body_class'] : '' );

		$postarr = array(
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_excerpt' => isset( $page['description'] ) ? sanitize_text_field( $page['description'] ) : '',
			'meta_input'   => array(
				'_site_cloner_source_url' => $source,
				'_site_cloner_final_url'  => $final,
				'_site_cloner_job_id'     => isset( $job['id'] ) ? sanitize_text_field( $job['id'] ) : '',
				'_site_cloner_depth'      => isset( $job['discovered'][ $source ]['depth'] ) ? (int) $job['discovered'][ $source ]['depth'] : 0,
				'_site_cloner_is_home'    => ! empty( $page['is_home'] ) ? 1 : 0,
				'_site_cloner_body_class' => isset( $page['body_class'] ) ? sanitize_text_field( $page['body_class'] ) : '',
			),
		);

		if ( $existing ) {
			$postarr['ID'] = $existing;
			$post_id       = wp_update_post( $postarr, true );
		} else {
			$post_id = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( ! empty( $image_map ) ) {
			$first_local = reset( $image_map );
			$attach_id   = attachment_url_to_postid( $first_local );
			if ( $attach_id ) {
				set_post_thumbnail( $post_id, $attach_id );
			}
		}

		return array(
			'post_id'      => (int) $post_id,
			'title'        => $title,
			'edit_link'    => get_edit_post_link( $post_id, 'raw' ),
			'view_link'    => get_permalink( $post_id ),
			'assets_saved' => $assets_saved,
			'is_home'      => ! empty( $page['is_home'] ),
			'menus'        => isset( $page['menus'] ) && is_array( $page['menus'] ) ? $page['menus'] : array(),
			'assets'       => isset( $page['assets'] ) && is_array( $page['assets'] ) ? $page['assets'] : array(),
			'inline_css'   => isset( $page['inline_css'] ) ? $page['inline_css'] : '',
			'source_url'   => $source,
			'final_url'    => $final,
		);
	}

	/**
	 * Finalize clone: rewrite links, build CSS, menus, homepage, and theme.
	 *
	 * @param array $job Job data.
	 * @return array Updated job.
	 */
	public function finalize_job( array $job ) {
		$this->rewrite_imported_links( $job );

		$stylesheet = $this->build_job_stylesheet( $job );
		if ( ! is_wp_error( $stylesheet ) ) {
			$job['stylesheet'] = $stylesheet;
			$job['stats']['stylesheet'] = 1;
		} else {
			$job['stats']['stylesheet'] = 0;
		}

		$menus = $this->build_menus( $job );
		$job['menus_created'] = $menus;
		$job['stats']['menus'] = count( $menus );

		$home = $this->set_homepage( $job );
		$job['homepage'] = $home;

		if ( ! empty( $home['post_id'] ) ) {
			$job['stats']['homepage_set'] = 1;
		}

		$theme = $this->theme_builder->build_and_activate( $job );
		if ( is_wp_error( $theme ) ) {
			$job['failed'][] = array(
				'url'   => isset( $job['source_url'] ) ? $job['source_url'] : '',
				'error' => $theme->get_error_message(),
			);
			$job['stats']['errors']++;
			$job['stats']['theme'] = 0;
			$job['theme']          = null;
		} else {
			$job['theme']         = $theme;
			$job['stats']['theme'] = 1;
		}

		// Keep raw CSS available for menu CSS extraction during plugin build.
		$menu_plugin = $this->menu_plugin_builder->build_and_activate( $job );
		if ( is_wp_error( $menu_plugin ) ) {
			$job['failed'][] = array(
				'url'   => isset( $job['source_url'] ) ? $job['source_url'] : '',
				'error' => $menu_plugin->get_error_message(),
			);
			$job['stats']['errors']++;
			$job['stats']['menu_plugin'] = 0;
			$job['menu_plugin']          = null;
		} else {
			$job['menu_plugin']         = $menu_plugin;
			$job['stats']['menu_plugin'] = 1;
		}

		$this->layout->save_site_setup(
			array(
				'job_id'       => isset( $job['id'] ) ? $job['id'] : '',
				'home_post_id' => ! empty( $home['post_id'] ) ? (int) $home['post_id'] : 0,
				'menu_ids'     => wp_list_pluck( $menus, 'menu_id' ),
				'source_url'   => isset( $job['source_url'] ) ? $job['source_url'] : '',
				'theme_slug'   => ( ! is_wp_error( $theme ) && ! empty( $theme['slug'] ) ) ? $theme['slug'] : '',
				'menu_plugin'  => ( ! is_wp_error( $menu_plugin ) && ! empty( $menu_plugin['plugin'] ) ) ? $menu_plugin['plugin'] : '',
				'updated_at'   => time(),
			)
		);

		unset( $job['stylesheet_urls'], $job['inline_css'], $job['menu_definitions'], $job['theme_chrome'], $job['menu_design'] );
		if ( isset( $job['stylesheet']['raw'] ) ) {
			unset( $job['stylesheet']['raw'] );
		}

		return $job;
	}

	/**
	 * Capture and store stylesheet assets collected during the crawl.
	 *
	 * @param array $job Job.
	 * @return array|WP_Error
	 */
	private function build_job_stylesheet( array $job ) {
		$stylesheet_urls = array();
		if ( ! empty( $job['stylesheet_urls'] ) && is_array( $job['stylesheet_urls'] ) ) {
			$stylesheet_urls = array_values( $job['stylesheet_urls'] );
		}

		$inline_css = ! empty( $job['inline_css'] ) ? $job['inline_css'] : '';

		return $this->layout->build_stylesheet(
			$stylesheet_urls,
			$inline_css,
			isset( $job['id'] ) ? $job['id'] : uniqid( 'sc_', true )
		);
	}

	/**
	 * Create WordPress menus from extracted navigation.
	 *
	 * @param array $job Job.
	 * @return array[]
	 */
	public function build_menus( array $job ) {
		if ( ! function_exists( 'wp_create_nav_menu' ) ) {
			require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
		}

		$created   = array();
		$menu_data = $this->collect_menu_definitions( $job );

		if ( empty( $menu_data ) ) {
			$menu_data = array(
				array(
					'name'  => __( 'Primary Menu', 'site-cloner' ),
					'items' => $this->fallback_menu_items( $job ),
				),
			);
		}

		$url_to_post = $this->build_url_to_post_map( $job );
		$locations   = get_theme_mod( 'nav_menu_locations', array() );
		if ( ! is_array( $locations ) ) {
			$locations = array();
		}

		$registered = get_registered_nav_menus();
		$location_keys = array_keys( is_array( $registered ) ? $registered : array() );

		foreach ( $menu_data as $index => $menu ) {
			$items = isset( $menu['items'] ) ? $menu['items'] : array();
			if ( empty( $items ) ) {
				continue;
			}

			$name = ! empty( $menu['name'] ) ? $menu['name'] : __( 'Primary Menu', 'site-cloner' );
			$name = $this->unique_menu_name( $name );

			$menu_id = wp_create_nav_menu( $name );
			if ( is_wp_error( $menu_id ) ) {
				continue;
			}

			$this->insert_menu_items( (int) $menu_id, $items, $url_to_post, 0 );

			$assigned_location = '';
			if ( ! empty( $location_keys[ $index ] ) ) {
				$assigned_location = $location_keys[ $index ];
				$locations[ $assigned_location ] = (int) $menu_id;
			} elseif ( 0 === $index ) {
				// Prefer common primary location names.
				foreach ( array( 'primary', 'menu-1', 'main', 'header', 'primary-menu', 'main-menu' ) as $candidate ) {
					if ( isset( $registered[ $candidate ] ) ) {
						$assigned_location = $candidate;
						$locations[ $candidate ] = (int) $menu_id;
						break;
					}
				}
				if ( ! $assigned_location && ! empty( $location_keys[0] ) ) {
					$assigned_location = $location_keys[0];
					$locations[ $assigned_location ] = (int) $menu_id;
				}
			}

			$created[] = array(
				'menu_id'  => (int) $menu_id,
				'name'     => $name,
				'location' => $assigned_location,
				'items'    => count( $items, COUNT_RECURSIVE ),
				'edit_url' => admin_url( 'nav-menus.php?action=edit&menu=' . (int) $menu_id ),
			);
		}

		if ( ! empty( $locations ) ) {
			set_theme_mod( 'nav_menu_locations', $locations );
		}

		return $created;
	}

	/**
	 * Set WordPress static front page to the cloned homepage.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public function set_homepage( array $job ) {
		$home_post_id = $this->find_home_post_id( $job );

		if ( ! $home_post_id ) {
			return array(
				'post_id' => 0,
				'message' => __( 'Could not determine a homepage from the crawl.', 'site-cloner' ),
			);
		}

		wp_update_post(
			array(
				'ID'          => $home_post_id,
				'post_status' => 'publish',
			)
		);

		update_post_meta( $home_post_id, '_site_cloner_is_home', 1 );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home_post_id );

		// Avoid leaving an invalid posts page selection pointing at the home page.
		$page_for_posts = (int) get_option( 'page_for_posts' );
		if ( $page_for_posts && $page_for_posts === $home_post_id ) {
			update_option( 'page_for_posts', 0 );
		}

		return array(
			'post_id'   => $home_post_id,
			'title'     => get_the_title( $home_post_id ),
			'edit_link' => get_edit_post_link( $home_post_id, 'raw' ),
			'view_link' => get_permalink( $home_post_id ),
			'message'   => __( 'Static front page updated to the cloned home page.', 'site-cloner' ),
		);
	}

	/**
	 * Rewrite cloned page content links using the completed URL map.
	 *
	 * @param array $job Job data.
	 */
	public function rewrite_imported_links( array $job ) {
		if ( empty( $job['imported'] ) || empty( $job['url_map'] ) ) {
			return;
		}

		$map = array();
		foreach ( $job['url_map'] as $remote => $local ) {
			$map[ $remote ] = $local;
			$map[ untrailingslashit( $remote ) ] = $local;
			$map[ trailingslashit( $remote ) ]   = $local;
		}

		foreach ( $job['imported'] as $remote_url => $import ) {
			if ( empty( $import['post_id'] ) ) {
				continue;
			}

			$post = get_post( (int) $import['post_id'] );
			if ( ! $post ) {
				continue;
			}

			$updated = strtr( $post->post_content, $map );
			if ( $updated !== $post->post_content ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => $updated,
					)
				);
			}
		}
	}

	/**
	 * Collect menu definitions captured during the crawl.
	 *
	 * @param array $job Job.
	 * @return array[]
	 */
	private function collect_menu_definitions( array $job ) {
		if ( ! empty( $job['menu_definitions'] ) && is_array( $job['menu_definitions'] ) ) {
			return $job['menu_definitions'];
		}

		return array();
	}

	/**
	 * Fallback flat menu from imported pages.
	 *
	 * @param array $job Job.
	 * @return array[]
	 */
	private function fallback_menu_items( array $job ) {
		$items = array();
		foreach ( $this->imported_in_priority_order( $job ) as $import ) {
			if ( empty( $import['post_id'] ) ) {
				continue;
			}
			$items[] = array(
				'title'    => ! empty( $import['title'] ) ? $import['title'] : get_the_title( $import['post_id'] ),
				'url'      => ! empty( $import['source_url'] ) ? $import['source_url'] : '',
				'children' => array(),
			);
			if ( count( $items ) >= 12 ) {
				break;
			}
		}
		return $items;
	}

	/**
	 * Imported pages with homepage first, then depth order.
	 *
	 * @param array $job Job.
	 * @return array[]
	 */
	private function imported_in_priority_order( array $job ) {
		if ( empty( $job['imported'] ) || ! is_array( $job['imported'] ) ) {
			return array();
		}

		$items = array_values( $job['imported'] );
		usort(
			$items,
			function ( $a, $b ) {
				$ah = ! empty( $a['is_home'] ) ? 0 : 1;
				$bh = ! empty( $b['is_home'] ) ? 0 : 1;
				if ( $ah !== $bh ) {
					return $ah - $bh;
				}
				return 0;
			}
		);

		return $items;
	}

	/**
	 * Map remote URLs to local post IDs.
	 *
	 * @param array $job Job.
	 * @return array<string,int>
	 */
	private function build_url_to_post_map( array $job ) {
		$map = array();
		if ( empty( $job['imported'] ) ) {
			return $map;
		}

		$crawler = new Site_Cloner_Crawler();

		foreach ( $job['imported'] as $url => $import ) {
			if ( empty( $import['post_id'] ) ) {
				continue;
			}
			$post_id = (int) $import['post_id'];
			$candidates = array( $url );
			if ( ! empty( $import['source_url'] ) ) {
				$candidates[] = $import['source_url'];
			}
			if ( ! empty( $import['final_url'] ) ) {
				$candidates[] = $import['final_url'];
			}

			foreach ( $candidates as $candidate ) {
				$normalized = $crawler->normalize_url( $candidate );
				$map[ $normalized ] = $post_id;
				$map[ untrailingslashit( $normalized ) ] = $post_id;
				$map[ trailingslashit( $normalized ) ]   = $post_id;
			}
		}

		return $map;
	}

	/**
	 * Recursively insert nav menu items.
	 *
	 * @param int   $menu_id     Menu ID.
	 * @param array $items       Items.
	 * @param array $url_to_post URL map.
	 * @param int   $parent_id   Parent menu item ID.
	 */
	private function insert_menu_items( $menu_id, array $items, array $url_to_post, $parent_id = 0 ) {
		$crawler = new Site_Cloner_Crawler();
		$position = 1;

		foreach ( $items as $item ) {
			$title = ! empty( $item['title'] ) ? $item['title'] : __( 'Menu item', 'site-cloner' );
			$url   = ! empty( $item['url'] ) ? $item['url'] : '';
			$args  = array(
				'menu-item-title'     => $title,
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => (int) $parent_id,
				'menu-item-position'  => $position,
			);

			$post_id = 0;
			if ( $url ) {
				$normalized = $crawler->normalize_url( $url );
				if ( isset( $url_to_post[ $normalized ] ) ) {
					$post_id = (int) $url_to_post[ $normalized ];
				} elseif ( isset( $url_to_post[ untrailingslashit( $normalized ) ] ) ) {
					$post_id = (int) $url_to_post[ untrailingslashit( $normalized ) ];
				} elseif ( isset( $url_to_post[ trailingslashit( $normalized ) ] ) ) {
					$post_id = (int) $url_to_post[ trailingslashit( $normalized ) ];
				}
			}

			if ( $post_id ) {
				$args['menu-item-object-id'] = $post_id;
				$args['menu-item-object']    = 'page';
				$args['menu-item-type']      = 'post_type';
			} elseif ( $url ) {
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = esc_url_raw( $url );
			} else {
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = '#';
			}

			$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );
			$position++;

			if ( ! is_wp_error( $item_id ) && ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				$this->insert_menu_items( $menu_id, $item['children'], $url_to_post, (int) $item_id );
			}
		}
	}

	/**
	 * Ensure menu name is unique.
	 *
	 * @param string $name Desired name.
	 * @return string
	 */
	private function unique_menu_name( $name ) {
		$base  = $name;
		$i     = 2;
		$existing = wp_get_nav_menus();

		$names = array();
		foreach ( $existing as $menu ) {
			$names[ $menu->name ] = true;
		}

		while ( isset( $names[ $name ] ) ) {
			$name = $base . ' (' . $i . ')';
			$i++;
		}

		return $name;
	}

	/**
	 * Find the post ID that should become the front page.
	 *
	 * @param array $job Job.
	 * @return int
	 */
	private function find_home_post_id( array $job ) {
		$crawler = new Site_Cloner_Crawler();
		$source  = isset( $job['source_url'] ) ? $crawler->normalize_url( $job['source_url'] ) : '';

		if ( ! empty( $job['imported'] ) ) {
			foreach ( $job['imported'] as $url => $import ) {
				if ( ! empty( $import['is_home'] ) && ! empty( $import['post_id'] ) ) {
					return (int) $import['post_id'];
				}
			}

			$candidates = array( $source, untrailingslashit( $source ), trailingslashit( $source ) );
			foreach ( $job['imported'] as $url => $import ) {
				$normalized = $crawler->normalize_url( $url );
				foreach ( $candidates as $candidate ) {
					if ( $candidate && ( $normalized === $candidate || untrailingslashit( $normalized ) === untrailingslashit( $candidate ) ) ) {
						return (int) $import['post_id'];
					}
				}
			}

			// Path "/" page.
			foreach ( $job['imported'] as $url => $import ) {
				$path = (string) wp_parse_url( $url, PHP_URL_PATH );
				if ( ( '' === $path || '/' === $path ) && ! empty( $import['post_id'] ) ) {
					return (int) $import['post_id'];
				}
			}

			// First imported page (usually the seed URL).
			$first = reset( $job['imported'] );
			if ( ! empty( $first['post_id'] ) ) {
				return (int) $first['post_id'];
			}
		}

		return 0;
	}

	/**
	 * Wrap content for scoped layout CSS.
	 *
	 * @param string $content    HTML.
	 * @param string $body_class Original body classes.
	 * @return string
	 */
	private function wrap_layout_content( $content, $body_class = '' ) {
		$classes = array( 'site-cloner-content' );
		if ( $body_class ) {
			foreach ( preg_split( '/\s+/', $body_class ) as $class ) {
				$class = sanitize_html_class( $class );
				if ( $class ) {
					$classes[] = 'sc-body-' . $class;
				}
			}
		}

		return '<div class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '">' . $content . '</div>';
	}

	/**
	 * Find a previously cloned page by source URL.
	 *
	 * @param string $source_url Remote URL.
	 * @return int Post ID or 0.
	 */
	private function find_existing_by_source( $source_url ) {
		if ( empty( $source_url ) ) {
			return 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => '_site_cloner_source_url',
						'value' => $source_url,
					),
				),
			)
		);

		return ! empty( $query->posts[0] ) ? (int) $query->posts[0] : 0;
	}

	/**
	 * Sideload a remote image into the media library.
	 *
	 * @param string $url     Image URL.
	 * @param int    $post_id Parent post.
	 * @param string $desc    Description.
	 * @return int|WP_Error Attachment ID.
	 */
	private function sideload_image( $url, $post_id, $desc ) {
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$file_array = array(
			'name'     => $this->filename_from_url( $url ),
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file_array, $post_id, $desc );

		if ( is_wp_error( $attachment_id ) && file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}

		return $attachment_id;
	}

	/**
	 * Build a safe filename from a URL.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	private function filename_from_url( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name = $path ? wp_basename( $path ) : 'image.jpg';
		$name = preg_replace( '/[^A-Za-z0-9._-]/', '-', $name );

		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|svg|bmp|ico)$/i', $name ) ) {
			$name .= '.jpg';
		}

		return $name;
	}

	/**
	 * Sanitize imported HTML while preserving layout markup.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	private function sanitize_content( $content ) {
		$allowed = wp_kses_allowed_html( 'post' );

		$layout_tags = array(
			'section', 'header', 'footer', 'aside', 'main', 'nav', 'article',
			'figure', 'figcaption', 'picture', 'source', 'time', 'mark',
			'video', 'audio', 'track', 'details', 'summary', 'dialog',
		);

		foreach ( $layout_tags as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array(
					'class' => true,
					'id'    => true,
					'style' => true,
					'role'  => true,
					'title' => true,
				);
			}
		}

		foreach ( array_keys( $allowed ) as $tag ) {
			$allowed[ $tag ]['class'] = true;
			$allowed[ $tag ]['id']    = true;
			$allowed[ $tag ]['style'] = true;
			$allowed[ $tag ]['role']  = true;
		}

		if ( isset( $allowed['img'] ) ) {
			$allowed['img']['data-src']      = true;
			$allowed['img']['data-lazy-src'] = true;
			$allowed['img']['srcset']        = true;
			$allowed['img']['sizes']         = true;
			$allowed['img']['loading']       = true;
			$allowed['img']['width']         = true;
			$allowed['img']['height']        = true;
			$allowed['img']['alt']           = true;
		}

		if ( isset( $allowed['source'] ) || true ) {
			$allowed['source'] = array(
				'src'    => true,
				'srcset' => true,
				'type'   => true,
				'media'  => true,
				'sizes'  => true,
			);
		}

		if ( isset( $allowed['video'] ) ) {
			$allowed['video']['src']      = true;
			$allowed['video']['poster']   = true;
			$allowed['video']['controls'] = true;
			$allowed['video']['autoplay'] = true;
			$allowed['video']['loop']     = true;
			$allowed['video']['muted']    = true;
			$allowed['video']['width']    = true;
			$allowed['video']['height']   = true;
		}

		return wp_kses( $content, $allowed );
	}
}

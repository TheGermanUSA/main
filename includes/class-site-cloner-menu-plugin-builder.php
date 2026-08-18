<?php
/**
 * Generate, configure, and activate the Site Cloner Menu plugin.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Menu_Plugin_Builder
 */
class Site_Cloner_Menu_Plugin_Builder {

	/**
	 * Layout helper.
	 *
	 * @var Site_Cloner_Layout
	 */
	private $layout;

	/**
	 * Constructor.
	 *
	 * @param Site_Cloner_Layout $layout Layout helper.
	 */
	public function __construct( Site_Cloner_Layout $layout ) {
		$this->layout = $layout;
	}

	/**
	 * Build the mirrored menu plugin, configure it from the job, and activate it.
	 *
	 * @param array $job Job data.
	 * @return array|WP_Error
	 */
	public function build_and_activate( array $job ) {
		$design = ! empty( $job['menu_design'] ) && is_array( $job['menu_design'] ) ? $job['menu_design'] : array();
		if ( empty( $design ) && ! empty( $job['theme_chrome']['menu_class'] ) ) {
			$design = array(
				'menu_class' => $job['theme_chrome']['menu_class'],
			);
		}
		$design = $this->normalize_design( $design );

		$plugin_slug = 'site-cloner-menu';
		$plugin_dir  = trailingslashit( WP_PLUGIN_DIR ) . $plugin_slug;
		$plugin_file = $plugin_slug . '/site-cloner-menu.php';

		if ( ! wp_mkdir_p( $plugin_dir ) || ! wp_mkdir_p( $plugin_dir . '/includes' ) || ! wp_mkdir_p( $plugin_dir . '/assets' ) ) {
			return new WP_Error( 'menu_plugin_mkdir', __( 'Could not create the menu plugin directory.', 'site-cloner' ) );
		}

		$menu_css = $this->build_menu_css( $job, $design );

		$files = array(
			'site-cloner-menu.php'           => $this->render_bootstrap(),
			'includes/class-scm-plugin.php'  => $this->render_plugin_class(),
			'includes/class-scm-walker.php'  => $this->render_walker_class(),
			'assets/menu.js'                 => $this->render_menu_js(),
			'assets/menu-base.css'           => $this->render_base_css( $design ),
			'assets/cloned-menu.css'         => $menu_css,
			'readme.txt'                     => $this->render_readme( $job ),
		);

		foreach ( $files as $relative => $contents ) {
			$path = $plugin_dir . '/' . $relative;
			if ( ! wp_mkdir_p( dirname( $path ) ) ) {
				return new WP_Error( 'menu_plugin_mkdir', __( 'Could not create menu plugin subdirectory.', 'site-cloner' ) );
			}
			$written = file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === $written ) {
				return new WP_Error(
					'menu_plugin_write',
					sprintf(
						/* translators: %s: relative file path */
						__( 'Could not write menu plugin file: %s', 'site-cloner' ),
						$relative
					)
				);
			}
		}

		$menu_id = 0;
		if ( ! empty( $job['menus_created'][0]['menu_id'] ) ) {
			$menu_id = (int) $job['menus_created'][0]['menu_id'];
		}

		$config = array(
			'enabled'       => true,
			'source_url'    => isset( $job['source_url'] ) ? $job['source_url'] : '',
			'job_id'        => isset( $job['id'] ) ? $job['id'] : '',
			'menu_id'       => $menu_id,
			'theme_location'=> 'primary',
			'design'        => $design,
			'updated_at'    => time(),
		);

		update_option( 'site_cloner_menu_config', $config, false );

		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Ensure WP can see the new plugin.
		wp_cache_delete( 'plugins', 'plugins' );

		if ( ! is_plugin_active( $plugin_file ) ) {
			$result = activate_plugin( $plugin_file, '', false, true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		// Assign menu to primary if available.
		if ( $menu_id ) {
			$locations = get_theme_mod( 'nav_menu_locations', array() );
			if ( ! is_array( $locations ) ) {
				$locations = array();
			}
			$locations['primary']     = $menu_id;
			$locations['scm_primary'] = $menu_id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}

		return array(
			'slug'       => $plugin_slug,
			'plugin'     => $plugin_file,
			'name'       => __( 'Site Cloner Menu', 'site-cloner' ),
			'activated'  => is_plugin_active( $plugin_file ),
			'menu_id'    => $menu_id,
			'plugins_url'=> admin_url( 'plugins.php' ),
			'menus_url'  => admin_url( 'nav-menus.php' ),
		);
	}

	/**
	 * Fill design defaults.
	 *
	 * @param array $design Raw design.
	 * @return array
	 */
	private function normalize_design( array $design ) {
		$defaults = array(
			'nav_tag'            => 'nav',
			'nav_id'             => 'site-navigation',
			'nav_class'          => 'main-navigation scm-nav',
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

		$design = array_merge( $defaults, $design );
		$design['breakpoint'] = max( 320, min( 1400, absint( $design['breakpoint'] ) ) );
		$design['depth']      = max( 1, min( 4, absint( $design['depth'] ) ) );

		if ( ! empty( $design['toggle_html'] ) ) {
			$design['toggle_html'] = wp_kses(
				$design['toggle_html'],
				array(
					'button' => array(
						'class'          => true,
						'id'             => true,
						'type'           => true,
						'aria-label'     => true,
						'aria-controls'  => true,
						'aria-expanded'  => true,
						'aria-haspopup'  => true,
						'data-toggle'    => true,
						'data-target'    => true,
					),
					'a'      => array(
						'class' => true,
						'href'  => true,
						'role'  => true,
						'id'    => true,
					),
					'span'   => array(
						'class'       => true,
						'aria-hidden' => true,
						'id'          => true,
					),
					'div'    => array(
						'class' => true,
						'id'    => true,
						'role'  => true,
					),
					'i'      => array( 'class' => true ),
					'em'     => array( 'class' => true ),
					'strong' => array( 'class' => true ),
				)
			);
		}

		// Ensure scm classes for reliable JS hooks without breaking source classes.
		if ( false === strpos( ' ' . $design['nav_class'] . ' ', ' scm-nav ' ) ) {
			$design['nav_class'] .= ' scm-nav';
		}
		if ( false === strpos( ' ' . $design['menu_class'] . ' ', ' scm-menu ' ) ) {
			$design['menu_class'] .= ' scm-menu';
		}
		if ( false === strpos( ' ' . $design['toggle_class'] . ' ', ' scm-toggle ' ) ) {
			$design['toggle_class'] .= ' scm-toggle';
		}

		return $design;
	}

	/**
	 * Pull menu-related CSS rules from the captured stylesheet.
	 *
	 * @param array $job    Job.
	 * @param array $design Design.
	 * @return string
	 */
	private function build_menu_css( array $job, array $design ) {
		$raw = '';
		if ( ! empty( $job['stylesheet']['raw'] ) ) {
			$raw = $job['stylesheet']['raw'];
		} else {
			$collected = $this->layout->collect_css(
				! empty( $job['stylesheet_urls'] ) ? array_values( (array) $job['stylesheet_urls'] ) : array(),
				! empty( $job['inline_css'] ) ? $job['inline_css'] : ''
			);
			if ( ! is_wp_error( $collected ) ) {
				$raw = $collected;
			}
		}

		$filtered = $this->filter_menu_css( $raw, $design );
		$base     = $this->render_base_css( $design );

		return $base . "\n\n/* Captured menu-related rules */\n" . $filtered;
	}

	/**
	 * Keep CSS rules that look like navigation/menu styles.
	 *
	 * @param string $css    Full CSS.
	 * @param array  $design Design tokens.
	 * @return string
	 */
	private function filter_menu_css( $css, array $design ) {
		if ( '' === trim( (string) $css ) ) {
			return '';
		}

		$tokens = array_filter(
			array(
				'nav',
				'menu',
				'navbar',
				'dropdown',
				'submenu',
				'sub-menu',
				'hamburger',
				'toggle',
				'megamenu',
				'mega-menu',
				isset( $design['nav_id'] ) ? $design['nav_id'] : '',
				isset( $design['menu_id'] ) ? $design['menu_id'] : '',
				isset( $design['nav_class'] ) ? explode( ' ', $design['nav_class'] )[0] : '',
				isset( $design['menu_class'] ) ? explode( ' ', $design['menu_class'] )[0] : '',
				isset( $design['toggle_class'] ) ? explode( ' ', $design['toggle_class'] )[0] : '',
				isset( $design['sub_menu_class'] ) ? explode( ' ', $design['sub_menu_class'] )[0] : '',
				isset( $design['has_children_class'] ) ? $design['has_children_class'] : '',
			)
		);

		$quoted = array();
		foreach ( array_unique( $tokens ) as $token ) {
			$token = trim( (string) $token );
			if ( '' !== $token ) {
				$quoted[] = preg_quote( $token, '/' );
			}
		}
		if ( empty( $quoted ) ) {
			return '';
		}
		$pattern = '/(' . implode( '|', $quoted ) . ')/i';

		$out    = '';
		$offset = 0;
		$length = strlen( $css );
		$buffer = '';

		while ( $offset < $length ) {
			$char = $css[ $offset ];

			if ( '@' === $char && '' === trim( $buffer ) ) {
				if ( preg_match( '/^@(media|supports)[^{]+\{/i', substr( $css, $offset ), $am ) ) {
					$open  = $am[0];
					$block = $this->extract_css_block( $css, $offset + strlen( $open ) - 1 );
					$inner = substr( $block['text'], 1, -1 );
					$kept  = $this->filter_menu_css( $inner, $design );
					if ( trim( $kept ) ) {
						$out .= substr( $open, 0, -1 ) . '{' . $kept . '}';
					}
					$offset = $block['end'];
					$buffer = '';
					continue;
				}
				if ( preg_match( '/^@(keyframes|font-face|import|charset)[^;{]*[;{]/i', substr( $css, $offset ), $am ) ) {
					// Skip non-menu at-rules unless font-face (keep lightly).
					$chunk = $am[0];
					if ( substr( $chunk, -1 ) === '{' ) {
						$block  = $this->extract_css_block( $css, $offset + strlen( $chunk ) - 1 );
						$offset = $block['end'];
					} else {
						$offset += strlen( $chunk );
					}
					$buffer = '';
					continue;
				}
			}

			if ( '{' === $char ) {
				$selectors = trim( $buffer );
				$block     = $this->extract_css_block( $css, $offset );
				if ( $selectors && preg_match( $pattern, $selectors ) ) {
					$out .= $selectors . $block['text'];
				}
				$buffer = '';
				$offset = $block['end'];
				continue;
			}

			$buffer .= $char;
			$offset++;
		}

		return $out;
	}

	/**
	 * Extract a `{...}` block.
	 *
	 * @param string $css   CSS.
	 * @param int    $start Brace index.
	 * @return array{text:string,end:int}
	 */
	private function extract_css_block( $css, $start ) {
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
	 * Bootstrap plugin file.
	 *
	 * @return string
	 */
	private function render_bootstrap() {
		return <<<'PHP'
<?php
/**
 * Plugin Name:       Site Cloner Menu
 * Description:       Mirrored navigation menu design and behavior captured from a cloned source site.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Site Cloner
 * License:           GPL-2.0-or-later
 * Text Domain:       site-cloner-menu
 *
 * @package SiteClonerMenu
 */

defined( 'ABSPATH' ) || exit;

define( 'SCM_VERSION', '1.0.0' );
define( 'SCM_FILE', __FILE__ );
define( 'SCM_PATH', plugin_dir_path( __FILE__ ) );
define( 'SCM_URL', plugin_dir_url( __FILE__ ) );

require_once SCM_PATH . 'includes/class-scm-walker.php';
require_once SCM_PATH . 'includes/class-scm-plugin.php';

/**
 * Bootstrap.
 *
 * @return SCM_Plugin
 */
function site_cloner_menu() {
	return SCM_Plugin::instance();
}

/**
 * Render the mirrored primary menu.
 *
 * @param array $args Optional wp_nav_menu args overrides.
 */
function site_cloner_menu_render( $args = array() ) {
	site_cloner_menu()->render( $args );
}

site_cloner_menu();
PHP;
	}

	/**
	 * Main plugin class source.
	 *
	 * @return string
	 */
	private function render_plugin_class() {
		return <<<'PHP'
<?php
/**
 * Site Cloner Menu frontend plugin.
 *
 * @package SiteClonerMenu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SCM_Plugin
 */
class SCM_Plugin {

	/**
	 * Singleton.
	 *
	 * @var SCM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Config.
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Instance.
	 *
	 * @return SCM_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->config = get_option( 'site_cloner_menu_config', array() );
		if ( ! is_array( $this->config ) ) {
			$this->config = array();
		}

		add_action( 'after_setup_theme', array( $this, 'register_location' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 40 );
		add_filter( 'wp_nav_menu_args', array( $this, 'filter_nav_menu_args' ), 20 );
		add_filter( 'nav_menu_css_class', array( $this, 'filter_item_classes' ), 20, 4 );
		add_filter( 'nav_menu_submenu_css_class', array( $this, 'filter_submenu_classes' ), 20, 3 );
		add_filter( 'nav_menu_link_attributes', array( $this, 'filter_link_attributes' ), 20, 4 );
		add_shortcode( 'site_cloner_menu', array( $this, 'shortcode' ) );
	}

	/**
	 * Design settings.
	 *
	 * @return array
	 */
	public function design() {
		$design = isset( $this->config['design'] ) && is_array( $this->config['design'] ) ? $this->config['design'] : array();
		return wp_parse_args(
			$design,
			array(
				'nav_id'             => 'site-navigation',
				'nav_class'          => 'main-navigation scm-nav',
				'nav_aria_label'     => 'Primary',
				'menu_id'            => 'primary-menu',
				'menu_class'         => 'menu scm-menu',
				'item_class'         => 'menu-item',
				'link_class'         => '',
				'has_children_class' => 'menu-item-has-children',
				'sub_menu_class'     => 'sub-menu',
				'current_class'      => 'current-menu-item',
				'toggle_html'        => '',
				'toggle_class'       => 'menu-toggle scm-toggle',
				'toggle_label'       => 'Menu',
				'breakpoint'         => 768,
				'depth'              => 3,
				'hover_dropdowns'    => true,
				'click_submenus'     => true,
			)
		);
	}

	/**
	 * Register fallback menu location.
	 */
	public function register_location() {
		register_nav_menus(
			array(
				'scm_primary' => __( 'Site Cloner Primary Menu', 'site-cloner-menu' ),
			)
		);
	}

	/**
	 * Front-end assets.
	 */
	public function enqueue_assets() {
		if ( is_admin() || empty( $this->config['enabled'] ) ) {
			return;
		}

		$design = $this->design();

		wp_enqueue_style(
			'scm-menu-base',
			SCM_URL . 'assets/menu-base.css',
			array(),
			SCM_VERSION
		);

		wp_enqueue_style(
			'scm-menu-cloned',
			SCM_URL . 'assets/cloned-menu.css',
			array( 'scm-menu-base' ),
			SCM_VERSION
		);

		wp_enqueue_script(
			'scm-menu',
			SCM_URL . 'assets/menu.js',
			array(),
			SCM_VERSION,
			true
		);

		wp_localize_script(
			'scm-menu',
			'SCMMenu',
			array(
				'breakpoint'      => (int) $design['breakpoint'],
				'hoverDropdowns'  => ! empty( $design['hover_dropdowns'] ),
				'clickSubmenus'   => ! empty( $design['click_submenus'] ),
				'hasChildrenClass'=> $design['has_children_class'],
				'subMenuClass'    => $design['sub_menu_class'],
				'toggleSelector'  => '.scm-toggle, .' . preg_replace( '/\s+/', '.', trim( $design['toggle_class'] ) ),
				'navSelector'     => '.scm-nav',
			)
		);
	}

	/**
	 * Force mirrored walker/classes on primary menus.
	 *
	 * @param array $args Menu args.
	 * @return array
	 */
	public function filter_nav_menu_args( $args ) {
		if ( empty( $this->config['enabled'] ) ) {
			return $args;
		}

		$location = isset( $args['theme_location'] ) ? $args['theme_location'] : '';
		$targets  = array( 'primary', 'scm_primary', 'menu-1', 'main', 'header', 'primary-menu', 'main-menu' );

		$force = in_array( $location, $targets, true );
		if ( ! $force && empty( $location ) && ! empty( $args['scm_mirror'] ) ) {
			$force = true;
		}
		if ( ! $force ) {
			return $args;
		}

		$design = $this->design();

		$args['container']       = 'nav';
		$args['container_id']    = $design['nav_id'];
		$args['container_class'] = $design['nav_class'];
		$args['menu_id']         = $design['menu_id'];
		$args['menu_class']      = $design['menu_class'];
		$args['depth']           = (int) $design['depth'];
		$args['fallback_cb']     = array( $this, 'fallback' );
		$args['walker']          = new SCM_Walker( $design );
		$args['items_wrap']      = '<ul id="%1$s" class="%2$s">%3$s</ul>';
		$args['scm_mirrored']    = true;

		if ( ! empty( $this->config['menu_id'] ) && empty( $args['menu'] ) ) {
			$args['menu'] = (int) $this->config['menu_id'];
		}

		return $args;
	}

	/**
	 * Ensure source-like item classes exist.
	 *
	 * @param string[] $classes Classes.
	 * @param WP_Post  $item    Item.
	 * @param stdClass $args    Args.
	 * @param int      $depth   Depth.
	 * @return string[]
	 */
	public function filter_item_classes( $classes, $item, $args, $depth ) {
		if ( empty( $args->scm_mirrored ) ) {
			return $classes;
		}

		$design = $this->design();
		if ( ! empty( $design['item_class'] ) && ! in_array( $design['item_class'], $classes, true ) ) {
			$classes[] = $design['item_class'];
		}
		if ( in_array( 'menu-item-has-children', $classes, true ) && ! empty( $design['has_children_class'] ) && 'menu-item-has-children' !== $design['has_children_class'] ) {
			$classes[] = $design['has_children_class'];
		}
		if ( ( in_array( 'current-menu-item', $classes, true ) || in_array( 'current_page_item', $classes, true ) ) && ! empty( $design['current_class'] ) ) {
			$classes[] = $design['current_class'];
		}
		$classes[] = 'scm-item';
		if ( $depth > 0 ) {
			$classes[] = 'scm-item-depth-' . (int) $depth;
		}
		return array_unique( $classes );
	}

	/**
	 * Submenu classes from source.
	 *
	 * @param string[] $classes Classes.
	 * @param stdClass $args    Args.
	 * @param int      $depth   Depth.
	 * @return string[]
	 */
	public function filter_submenu_classes( $classes, $args, $depth ) {
		if ( empty( $args->scm_mirrored ) ) {
			return $classes;
		}
		$design = $this->design();
		$classes[] = 'scm-sub-menu';
		if ( ! empty( $design['sub_menu_class'] ) ) {
			foreach ( preg_split( '/\s+/', $design['sub_menu_class'] ) as $class ) {
				if ( $class ) {
					$classes[] = $class;
				}
			}
		}
		return array_unique( $classes );
	}

	/**
	 * Link attributes / classes.
	 *
	 * @param array    $atts  Attributes.
	 * @param WP_Post  $item  Item.
	 * @param stdClass $args  Args.
	 * @param int      $depth Depth.
	 * @return array
	 */
	public function filter_link_attributes( $atts, $item, $args, $depth ) {
		if ( empty( $args->scm_mirrored ) ) {
			return $atts;
		}
		$design = $this->design();
		$class  = isset( $atts['class'] ) ? $atts['class'] . ' ' : '';
		$class .= 'scm-link';
		if ( ! empty( $design['link_class'] ) ) {
			$class .= ' ' . $design['link_class'];
		}
		$atts['class'] = trim( $class );
		return $atts;
	}

	/**
	 * Render mirrored menu with optional toggle.
	 *
	 * @param array $args Overrides.
	 */
	public function render( $args = array() ) {
		$design = $this->design();

		echo '<div class="scm-menu-shell">';

		$this->render_toggle( $design );

		$defaults = array(
			'theme_location' => ! empty( $this->config['theme_location'] ) ? $this->config['theme_location'] : 'primary',
			'scm_mirror'     => true,
			'echo'           => true,
		);

		if ( ! empty( $this->config['menu_id'] ) ) {
			$defaults['menu'] = (int) $this->config['menu_id'];
		}

		wp_nav_menu( array_merge( $defaults, $args ) );

		echo '</div>';
	}

	/**
	 * Output toggle control.
	 *
	 * @param array $design Design.
	 */
	private function render_toggle( array $design ) {
		$html = ! empty( $design['toggle_html'] ) ? $design['toggle_html'] : '';

		if ( $html ) {
			// Ensure toggle class + data attr for JS.
			if ( false === stripos( $html, 'scm-toggle' ) ) {
				$html = preg_replace( '/<(button|a|div|span)(\s+)/i', '<$1 class="scm-toggle" data-scm-toggle="1"$2', $html, 1 );
			} else {
				$html = preg_replace( '/<(button|a|div|span)(\s+)/i', '<$1 data-scm-toggle="1"$2', $html, 1 );
			}
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized at capture time / admin-generated.
			return;
		}

		printf(
			'<button type="button" class="%1$s" data-scm-toggle="1" aria-expanded="false" aria-controls="%2$s">%3$s</button>',
			esc_attr( $design['toggle_class'] ),
			esc_attr( $design['nav_id'] ? $design['nav_id'] : 'site-navigation' ),
			esc_html( $design['toggle_label'] )
		);
	}

	/**
	 * Fallback page list.
	 */
	public function fallback() {
		$design = $this->design();
		echo '<ul class="' . esc_attr( $design['menu_class'] ) . '">';
		wp_list_pages(
			array(
				'title_li' => '',
				'depth'    => 1,
			)
		);
		echo '</ul>';
	}

	/**
	 * Shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		ob_start();
		$this->render();
		return (string) ob_get_clean();
	}
}
PHP;
	}

	/**
	 * Custom walker source.
	 *
	 * @return string
	 */
	private function render_walker_class() {
		return <<<'PHP'
<?php
/**
 * Nav walker that preserves source-like submenu markup.
 *
 * @package SiteClonerMenu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SCM_Walker
 */
class SCM_Walker extends Walker_Nav_Menu {

	/**
	 * Design tokens.
	 *
	 * @var array
	 */
	private $design = array();

	/**
	 * Constructor.
	 *
	 * @param array $design Design.
	 */
	public function __construct( array $design = array() ) {
		$this->design = $design;
	}

	/**
	 * Start submenu level.
	 *
	 * @param string   $output Output.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Args.
	 */
	public function start_lvl( &$output, $depth = 0, $args = null ) {
		$indent    = str_repeat( "\t", $depth );
		$classes   = array( 'sub-menu', 'scm-sub-menu' );
		if ( ! empty( $this->design['sub_menu_class'] ) ) {
			foreach ( preg_split( '/\s+/', $this->design['sub_menu_class'] ) as $class ) {
				if ( $class ) {
					$classes[] = $class;
				}
			}
		}
		$class_attr = esc_attr( implode( ' ', array_unique( $classes ) ) );
		$output    .= "\n{$indent}<ul class=\"{$class_attr}\">\n";
	}

	/**
	 * Start element — add dropdown affordance for parents.
	 *
	 * @param string   $output Output.
	 * @param WP_Post  $item   Item.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Args.
	 * @param int      $id     ID.
	 */
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
		$before = $output;
		parent::start_el( $output, $item, $depth, $args, $id );

		// Inject submenu toggle button for parent items (mobile / click mode).
		if ( in_array( 'menu-item-has-children', (array) $item->classes, true ) || in_array( isset( $this->design['has_children_class'] ) ? $this->design['has_children_class'] : '', (array) $item->classes, true ) ) {
			$button = '<button type="button" class="scm-submenu-toggle" aria-expanded="false"><span class="screen-reader-text">' . esc_html__( 'Expand submenu', 'site-cloner-menu' ) . '</span><span aria-hidden="true">▾</span></button>';
			// Insert before closing </li> is handled in end_el; append after link instead.
			$output .= $button;
		}

		unset( $before );
	}
}
PHP;
	}

	/**
	 * Menu behavior JS.
	 *
	 * @return string
	 */
	private function render_menu_js() {
		return <<<'JS'
(function () {
	'use strict';

	var cfg = window.SCMMenu || {};
	var breakpoint = cfg.breakpoint || 768;
	var hasChildrenClass = cfg.hasChildrenClass || 'menu-item-has-children';

	function qs(selector, root) {
		return (root || document).querySelector(selector);
	}

	function qsa(selector, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(selector));
	}

	function isMobile() {
		return window.matchMedia('(max-width: ' + breakpoint + 'px)').matches;
	}

	function initToggle() {
		qsa('[data-scm-toggle], .scm-toggle').forEach(function (btn) {
			btn.addEventListener('click', function (event) {
				event.preventDefault();
				var shell = btn.closest('.scm-menu-shell') || btn.parentElement;
				var nav =
					(shell && qs('.scm-nav', shell)) ||
					qs(cfg.navSelector || '.scm-nav') ||
					qs('nav.main-navigation') ||
					qs('nav');

				if (!nav) {
					return;
				}

				var open = nav.classList.toggle('scm-is-open');
				nav.classList.toggle('toggled', open);
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				document.documentElement.classList.toggle('scm-menu-open', open);
			});
		});
	}

	function initSubmenus() {
		qsa('.' + hasChildrenClass.split(/\s+/)[0] + ', .menu-item-has-children').forEach(function (item) {
			var toggle = qs('.scm-submenu-toggle', item);
			var link = qs(':scope > a', item);
			var sub = qs(':scope > ul', item);

			if (!sub) {
				return;
			}

			function setOpen(open) {
				item.classList.toggle('scm-submenu-open', open);
				item.classList.toggle('focus', open);
				if (toggle) {
					toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				}
			}

			if (toggle) {
				toggle.addEventListener('click', function (event) {
					event.preventDefault();
					event.stopPropagation();
					setOpen(!item.classList.contains('scm-submenu-open'));
				});
			}

			if (cfg.clickSubmenus !== false && link) {
				link.addEventListener('click', function (event) {
					if (!isMobile()) {
						return;
					}
					if (!item.classList.contains('scm-submenu-open')) {
						event.preventDefault();
						setOpen(true);
					}
				});
			}

			if (cfg.hoverDropdowns !== false) {
				item.addEventListener('mouseenter', function () {
					if (!isMobile()) {
						setOpen(true);
					}
				});
				item.addEventListener('mouseleave', function () {
					if (!isMobile()) {
						setOpen(false);
					}
				});
			}
		});
	}

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn();
		} else {
			document.addEventListener('DOMContentLoaded', fn);
		}
	}

	ready(function () {
		initToggle();
		initSubmenus();
	});
})();
JS;
	}

	/**
	 * Functional base CSS so menus work even if capture is thin.
	 *
	 * @param array $design Design.
	 * @return string
	 */
	private function render_base_css( array $design ) {
		$bp       = (int) $design['breakpoint'];
		$sub      = preg_replace( '/[^A-Za-z0-9_-]/', '', explode( ' ', $design['sub_menu_class'] )[0] );
		$sub      = $sub ? $sub : 'sub-menu';
		$has      = preg_replace( '/[^A-Za-z0-9_-]/', '', explode( ' ', $design['has_children_class'] )[0] );
		$has      = $has ? $has : 'menu-item-has-children';

		return <<<CSS
/* Site Cloner Menu — functional mirror layer */
.scm-menu-shell {
	position: relative;
	width: 100%;
}

.scm-toggle,
.menu-toggle {
	display: none;
	appearance: none;
	border: 1px solid currentColor;
	background: transparent;
	color: inherit;
	padding: 0.5rem 0.85rem;
	cursor: pointer;
	font: inherit;
}

.scm-nav .scm-menu,
.scm-nav .menu {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.25rem 1.25rem;
}

.scm-nav .scm-menu ul,
.scm-nav .{$sub},
.scm-nav .sub-menu {
	list-style: none;
	margin: 0;
	padding: 0.5rem 0;
}

.scm-nav .scm-item,
.scm-nav .menu-item {
	position: relative;
}

.scm-nav .scm-link,
.scm-nav a {
	display: inline-block;
	text-decoration: none;
	padding: 0.35rem 0;
}

.scm-submenu-toggle {
	display: none;
	margin-left: 0.25rem;
	border: 0;
	background: transparent;
	color: inherit;
	cursor: pointer;
	font: inherit;
	line-height: 1;
}

.scm-nav .{$has} > .{$sub},
.scm-nav .menu-item-has-children > .sub-menu,
.scm-nav .menu-item-has-children > .{$sub} {
	position: absolute;
	left: 0;
	top: 100%;
	min-width: 12rem;
	background: #fff;
	color: #111;
	box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
	opacity: 0;
	visibility: hidden;
	transform: translateY(0.35rem);
	transition: opacity 0.15s ease, transform 0.15s ease, visibility 0.15s ease;
	z-index: 1000;
}

.scm-nav .{$has}:hover > .{$sub},
.scm-nav .{$has}:focus-within > .{$sub},
.scm-nav .{$has}.scm-submenu-open > .{$sub},
.scm-nav .menu-item-has-children:hover > .sub-menu,
.scm-nav .menu-item-has-children:focus-within > .sub-menu,
.scm-nav .menu-item-has-children.scm-submenu-open > .sub-menu {
	opacity: 1;
	visibility: visible;
	transform: translateY(0);
}

.scm-nav .{$sub} .{$sub},
.scm-nav .sub-menu .sub-menu {
	top: 0;
	left: 100%;
}

.screen-reader-text {
	border: 0;
	clip: rect(1px, 1px, 1px, 1px);
	clip-path: inset(50%);
	height: 1px;
	margin: -1px;
	overflow: hidden;
	padding: 0;
	position: absolute;
	width: 1px;
	word-wrap: normal !important;
}

@media (max-width: {$bp}px) {
	.scm-toggle,
	.menu-toggle {
		display: inline-flex;
		align-items: center;
		gap: 0.35rem;
	}

	.scm-nav {
		display: none;
		width: 100%;
	}

	.scm-nav.scm-is-open,
	.scm-nav.toggled {
		display: block;
	}

	.scm-nav .scm-menu,
	.scm-nav .menu {
		flex-direction: column;
		align-items: stretch;
		gap: 0;
	}

	.scm-nav .scm-item,
	.scm-nav .menu-item {
		width: 100%;
		border-bottom: 1px solid rgba(0, 0, 0, 0.08);
	}

	.scm-nav .scm-link,
	.scm-nav a {
		display: block;
		padding: 0.75rem 0.25rem;
	}

	.scm-submenu-toggle {
		display: inline-flex;
		float: right;
		padding: 0.75rem;
	}

	.scm-nav .{$has} > .{$sub},
	.scm-nav .menu-item-has-children > .sub-menu,
	.scm-nav .menu-item-has-children > .{$sub} {
		position: static;
		box-shadow: none;
		opacity: 1;
		visibility: visible;
		transform: none;
		display: none;
		padding-left: 1rem;
		background: transparent;
	}

	.scm-nav .{$has}.scm-submenu-open > .{$sub},
	.scm-nav .menu-item-has-children.scm-submenu-open > .sub-menu,
	.scm-nav .menu-item-has-children.scm-submenu-open > .{$sub} {
		display: block;
	}
}
CSS;
	}

	/**
	 * Plugin readme.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private function render_readme( array $job ) {
		$source = isset( $job['source_url'] ) ? $job['source_url'] : '';
		return "=== Site Cloner Menu ===\n\nAuto-generated menu plugin mirroring navigation from {$source}.\n\nUse the shortcode [site_cloner_menu] or assign a menu to the Primary / Site Cloner Primary Menu location.\n";
	}
}

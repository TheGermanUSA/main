<?php
/**
 * Generate and activate a WordPress theme that mirrors the source site.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Theme_Builder
 */
class Site_Cloner_Theme_Builder {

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
	 * Build a theme from job data and activate it.
	 *
	 * @param array $job Job data.
	 * @return array|WP_Error
	 */
	public function build_and_activate( array $job ) {
		$chrome = ! empty( $job['theme_chrome'] ) && is_array( $job['theme_chrome'] ) ? $job['theme_chrome'] : array();
		$host   = (string) wp_parse_url( isset( $job['source_url'] ) ? $job['source_url'] : '', PHP_URL_HOST );
		$slug   = $this->theme_slug( $host, isset( $job['id'] ) ? $job['id'] : '' );
		$name   = $this->theme_name( $chrome, $host );

		$theme_root = trailingslashit( get_theme_root() );
		$theme_dir  = $theme_root . $slug;

		if ( ! wp_mkdir_p( $theme_dir ) || ! wp_mkdir_p( $theme_dir . '/assets' ) || ! wp_mkdir_p( $theme_dir . '/template-parts' ) ) {
			return new WP_Error( 'theme_mkdir', __( 'Could not create theme directory.', 'site-cloner' ) );
		}

		if ( ! empty( $job['stylesheet']['raw'] ) ) {
			$css = $job['stylesheet']['raw'];
		} else {
			$css = $this->layout->collect_css(
				! empty( $job['stylesheet_urls'] ) ? array_values( (array) $job['stylesheet_urls'] ) : array(),
				! empty( $job['inline_css'] ) ? $job['inline_css'] : ''
			);
		}

		if ( is_wp_error( $css ) || '' === trim( (string) $css ) ) {
			$css = "/* No remote CSS captured */\n";
		}

		$theme_css = $this->theme_base_css( $chrome ) . "\n\n" . $css;

		$files = array(
			'style.css'                   => $this->render_style_css( $name, $slug, $job ),
			'functions.php'               => $this->render_functions_php( $slug, $chrome ),
			'header.php'                  => $this->render_header_php( $chrome ),
			'footer.php'                  => $this->render_footer_php( $chrome ),
			'index.php'                   => $this->render_index_php(),
			'front-page.php'              => $this->render_page_php( true ),
			'page.php'                    => $this->render_page_php( false ),
			'singular.php'                => $this->render_page_php( false ),
			'assets/cloned.css'           => $theme_css,
			'assets/theme.css'            => $this->theme_base_css( $chrome ),
			'template-parts/content.php'  => $this->render_content_part(),
			'readme.txt'                  => $this->render_readme( $name, $job ),
		);

		foreach ( $files as $relative => $contents ) {
			$path = $theme_dir . '/' . $relative;
			$dir  = dirname( $path );
			if ( ! wp_mkdir_p( $dir ) ) {
				return new WP_Error( 'theme_mkdir', __( 'Could not create theme subdirectory.', 'site-cloner' ) );
			}
			$written = file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === $written ) {
				return new WP_Error(
					'theme_write',
					sprintf(
						/* translators: %s: relative theme file path */
						__( 'Could not write theme file: %s', 'site-cloner' ),
						$relative
					)
				);
			}
		}

		$logo_id = $this->sideload_logo( ! empty( $chrome['logo_url'] ) ? $chrome['logo_url'] : '' );

		// Refresh theme cache so the new theme is discoverable.
		if ( function_exists( 'wp_clean_themes_cache' ) ) {
			wp_clean_themes_cache();
		}
		search_theme_directories();

		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			return new WP_Error( 'theme_missing', __( 'Theme was written but WordPress could not load it.', 'site-cloner' ) );
		}

		switch_theme( $slug );
		update_option( 'site_cloner_active_theme', $slug, false );

		if ( ! empty( $chrome['site_name'] ) ) {
			update_option( 'blogname', sanitize_text_field( $chrome['site_name'] ) );
		}

		if ( $logo_id && ! is_wp_error( $logo_id ) ) {
			set_theme_mod( 'custom_logo', (int) $logo_id );
		}

		// Re-assign menus to this theme's locations.
		$this->assign_menus_to_theme( $job );

		return array(
			'slug'      => $slug,
			'name'      => $name,
			'directory' => $theme_dir,
			'activated' => true,
			'logo_id'   => $logo_id && ! is_wp_error( $logo_id ) ? (int) $logo_id : 0,
			'customize' => admin_url( 'customize.php' ),
			'themes'    => admin_url( 'themes.php' ),
		);
	}

	/**
	 * Build a filesystem-safe theme slug.
	 *
	 * @param string $host  Source host.
	 * @param string $job_id Job id.
	 * @return string
	 */
	private function theme_slug( $host, $job_id ) {
		$base = $host ? sanitize_title( $host ) : 'cloned-site';
		$base = $base ? $base : 'cloned-site';
		$slug = 'site-cloner-' . $base;

		// Keep under typical filesystem limits; ensure uniqueness lightly.
		$suffix = substr( preg_replace( '/[^a-z0-9]/i', '', (string) $job_id ), -6 );
		if ( $suffix ) {
			$slug .= '-' . strtolower( $suffix );
		}

		return substr( $slug, 0, 40 );
	}

	/**
	 * Human theme name.
	 *
	 * @param array  $chrome Chrome data.
	 * @param string $host   Host.
	 * @return string
	 */
	private function theme_name( array $chrome, $host ) {
		if ( ! empty( $chrome['site_name'] ) ) {
			return sprintf(
				/* translators: %s: site name */
				__( '%s (Cloned)', 'site-cloner' ),
				$chrome['site_name']
			);
		}

		if ( $host ) {
			return sprintf(
				/* translators: %s: hostname */
				__( '%s (Cloned)', 'site-cloner' ),
				$host
			);
		}

		return __( 'Cloned Site', 'site-cloner' );
	}

	/**
	 * Assign created menus to the new theme locations.
	 *
	 * @param array $job Job.
	 */
	private function assign_menus_to_theme( array $job ) {
		if ( empty( $job['menus_created'] ) || ! is_array( $job['menus_created'] ) ) {
			return;
		}

		$locations = array();

		foreach ( $job['menus_created'] as $index => $menu ) {
			if ( empty( $menu['menu_id'] ) ) {
				continue;
			}
			if ( 0 === $index ) {
				$locations['primary'] = (int) $menu['menu_id'];
			} elseif ( 1 === $index ) {
				$locations['footer'] = (int) $menu['menu_id'];
			}
		}

		if ( ! empty( $locations ) ) {
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	/**
	 * Sideload logo into media library.
	 *
	 * @param string $url Logo URL.
	 * @return int|WP_Error|0
	 */
	private function sideload_logo( $url ) {
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return 0;
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name = $path ? wp_basename( $path ) : 'logo.png';
		$name = preg_replace( '/[^A-Za-z0-9._-]/', '-', $name );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|svg)$/i', $name ) ) {
			$name .= '.png';
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			0,
			__( 'Site logo', 'site-cloner' )
		);

		if ( is_wp_error( $attachment_id ) && file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}

		return $attachment_id;
	}

	/**
	 * Minimal structural CSS so the mirrored theme remains usable without remote CSS.
	 *
	 * @param array $chrome Chrome.
	 * @return string
	 */
	private function theme_base_css( array $chrome ) {
		return <<<CSS
/* Site Cloner theme base */
*,
*::before,
*::after { box-sizing: border-box; }

body {
	margin: 0;
	font-family: Georgia, "Times New Roman", serif;
	line-height: 1.6;
	color: #1a1a1a;
	background: #fff;
}

a { color: inherit; }

img { max-width: 100%; height: auto; }

.sc-site-header,
.site-header {
	width: 100%;
}

.sc-branding {
	display: flex;
	align-items: center;
	gap: 1rem;
}

.sc-branding img,
.custom-logo {
	max-height: 64px;
	width: auto;
}

.sc-nav .menu,
.sc-nav ul {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem 1.25rem;
}

.sc-nav a {
	text-decoration: none;
}

.sc-site-main {
	display: block;
	width: 100%;
}

.site-cloner-content {
	max-width: 100%;
}

.sc-site-footer,
.site-footer {
	width: 100%;
}

@media (max-width: 782px) {
	.sc-nav .menu,
	.sc-nav ul {
		flex-direction: column;
	}
}
CSS;
	}

	/**
	 * style.css theme header + tiny note.
	 *
	 * @param string $name Theme name.
	 * @param string $slug Theme slug.
	 * @param array  $job  Job.
	 * @return string
	 */
	private function render_style_css( $name, $slug, array $job ) {
		$source = isset( $job['source_url'] ) ? $job['source_url'] : '';
		$name   = str_replace( array( '*/', "\n", "\r" ), '', $name );
		$source = str_replace( array( '*/', "\n", "\r" ), '', $source );
		$desc   = sprintf(
			/* translators: %s: source URL */
			__( 'Auto-generated theme mirroring %s', 'site-cloner' ),
			$source
		);
		$desc = str_replace( array( '*/', "\n", "\r" ), '', $desc );

		return "/*
Theme Name: {$name}
Theme URI: {$source}
Author: Site Cloner
Description: {$desc}
Version: 1.0.0
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Text Domain: {$slug}
Tags: custom-logo, custom-menu, one-column, featured-images
*/

/* Main visual styles load from assets/cloned.css via functions.php */
";
	}

	/**
	 * functions.php contents.
	 *
	 * @param string $slug   Theme slug.
	 * @param array  $chrome Chrome.
	 * @return string
	 */
	private function render_functions_php( $slug, array $chrome ) {
		$menu_class = ! empty( $chrome['menu_class'] ) ? $chrome['menu_class'] : 'menu';
		$slug_export = var_export( $slug, true );
		$menu_export = var_export( $menu_class, true );

		return <<<PHP
<?php
/**
 * Cloned theme functions.
 *
 * @package SiteClonerTheme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Theme setup.
 */
function site_cloner_theme_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 120,
			'width'       => 320,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);

	register_nav_menus(
		array(
			'primary' => __( 'Primary Menu', {$slug_export} ),
			'footer'  => __( 'Footer Menu', {$slug_export} ),
		)
	);
}
add_action( 'after_setup_theme', 'site_cloner_theme_setup' );

/**
 * Enqueue mirrored styles.
 */
function site_cloner_theme_assets() {
	\$ver = wp_get_theme()->get( 'Version' );

	wp_enqueue_style(
		'site-cloner-theme-base',
		get_template_directory_uri() . '/assets/theme.css',
		array(),
		\$ver
	);

	wp_enqueue_style(
		'site-cloner-theme-cloned',
		get_template_directory_uri() . '/assets/cloned.css',
		array( 'site-cloner-theme-base' ),
		\$ver
	);

	wp_enqueue_style(
		'site-cloner-theme-style',
		get_stylesheet_uri(),
		array( 'site-cloner-theme-cloned' ),
		\$ver
	);
}
add_action( 'wp_enqueue_scripts', 'site_cloner_theme_assets' );

/**
 * Default menu args helper.
 *
 * @return array
 */
function site_cloner_theme_primary_menu_args() {
	return array(
		'theme_location' => 'primary',
		'container'      => false,
		'menu_class'     => {$menu_export},
		'fallback_cb'    => 'site_cloner_theme_fallback_menu',
		'depth'          => 3,
	);
}

/**
 * Fallback menu when none assigned.
 */
function site_cloner_theme_fallback_menu() {
	echo '<ul class="' . esc_attr( {$menu_export} ) . '">';
	wp_list_pages(
		array(
			'title_li' => '',
			'depth'    => 1,
		)
	);
	echo '</ul>';
}

PHP;
	}

	/**
	 * header.php with mirrored chrome + WP menu slot.
	 *
	 * @param array $chrome Chrome.
	 * @return string
	 */
	private function render_header_php( array $chrome ) {
		$header_html    = ! empty( $chrome['header_html'] ) ? $chrome['header_html'] : '';
		$header_classes = ! empty( $chrome['header_classes'] ) ? $chrome['header_classes'] : 'site-header';
		$body_extra     = ! empty( $chrome['body_class'] ) ? $chrome['body_class'] : '';

		$prepared = $this->prepare_header_markup( $header_html, $header_classes );

		$body_classes_export = var_export( array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $body_extra ) ) ), true );

		return <<<PHP
<?php
/**
 * Theme header.
 *
 * @package SiteClonerTheme
 */
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( array_merge( array( 'site-cloner-theme' ), {$body_classes_export} ) ); ?>>
<?php wp_body_open(); ?>
{$prepared}
<main id="content" class="sc-site-main site-cloner-content" role="main">
PHP;
	}

	/**
	 * Convert captured header HTML into a PHP template fragment with a menu slot.
	 *
	 * @param string $header_html    Header HTML.
	 * @param string $header_classes Fallback classes.
	 * @return string
	 */
	private function prepare_header_markup( $header_html, $header_classes ) {
		$menu_php = "<?php\nif ( function_exists( 'site_cloner_menu_render' ) ) {\n\tsite_cloner_menu_render();\n} elseif ( has_nav_menu( 'primary' ) || true ) {\n\twp_nav_menu( site_cloner_theme_primary_menu_args() );\n}\n?>";

		if ( $header_html ) {
			// Strip outer doctype leftovers; keep element.
			$html = $header_html;

			// Replace first nav's inner UL (or entire nav contents) with WP menu.
			$replaced = preg_replace(
				'/(<nav\b[^>]*>)(.*?)(<\/nav>)/is',
				'$1' . $menu_php . '$3',
				$html,
				1,
				$count
			);

			if ( $count > 0 ) {
				$html = $replaced;
			} else {
				$replaced = preg_replace(
					'/(<ul\b[^>]*(?:menu|nav)[^>]*>)(.*?)(<\/ul>)/is',
					$menu_php,
					$html,
					1,
					$count2
				);
				if ( ! empty( $count2 ) ) {
					$html = $replaced;
				} else {
					$html .= '<div class="sc-nav">' . $menu_php . '</div>';
				}
			}

			// Prefer WP custom logo when available: wrap first logo-like img.
			$html = preg_replace_callback(
				'/<img\b[^>]*(?:logo|brand|site-title)[^>]*>/i',
				function () {
					return '<?php if ( function_exists( \'the_custom_logo\' ) && has_custom_logo() ) { the_custom_logo(); } else { ?><a class="sc-brand-link" href="<?php echo esc_url( home_url( \'/\' ) ); ?>"><?php bloginfo( \'name\' ); ?></a><?php } ?>';
				},
				$html,
				1,
				$logo_count
			);

			if ( empty( $logo_count ) ) {
				// Leave images as-is; branding still available via site title in fallback header path.
			}

			return $html;
		}

		$classes = esc_attr( $header_classes );

		return <<<HTML
<header class="{$classes} sc-site-header">
	<div class="sc-branding">
		<?php if ( has_custom_logo() ) : ?>
			<?php the_custom_logo(); ?>
		<?php else : ?>
			<a class="sc-brand-link" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
		<?php endif; ?>
	</div>
	<div class="sc-nav-wrap">
		{$menu_php}
	</div>
</header>
HTML;
	}

	/**
	 * footer.php
	 *
	 * @param array $chrome Chrome.
	 * @return string
	 */
	private function render_footer_php( array $chrome ) {
		$footer_html    = ! empty( $chrome['footer_html'] ) ? $chrome['footer_html'] : '';
		$footer_classes = ! empty( $chrome['footer_classes'] ) ? esc_attr( $chrome['footer_classes'] ) : 'site-footer';

		if ( $footer_html ) {
			// Soft-replace footer nav lists with footer menu when present.
			$menu_php = "<?php if ( has_nav_menu( 'footer' ) ) { wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'depth' => 1 ) ); } ?>";
			$footer_html = preg_replace(
				'/(<nav\b[^>]*>)(.*?)(<\/nav>)/is',
				'$1' . $menu_php . '$3',
				$footer_html,
				1,
				$count
			);
			if ( empty( $count ) ) {
				// keep original footer lists
			}

			return <<<PHP
<?php
/**
 * Theme footer.
 *
 * @package SiteClonerTheme
 */
?>
</main>
{$footer_html}
<?php wp_footer(); ?>
</body>
</html>
PHP;
		}

		return <<<PHP
<?php
/**
 * Theme footer.
 *
 * @package SiteClonerTheme
 */
?>
</main>
<footer class="{$footer_classes} sc-site-footer">
	<div class="sc-footer-inner">
		<?php if ( has_nav_menu( 'footer' ) ) : ?>
			<nav class="sc-footer-nav" aria-label="<?php esc_attr_e( 'Footer', 'site-cloner' ); ?>">
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'footer',
						'container'      => false,
						'depth'          => 1,
					)
				);
				?>
			</nav>
		<?php endif; ?>
		<p class="sc-copyright">&copy; <?php echo esc_html( date_i18n( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
PHP;
	}

	/**
	 * index.php
	 *
	 * @return string
	 */
	private function render_index_php() {
		return <<<'PHP'
<?php
/**
 * Main fallback template.
 *
 * @package SiteClonerTheme
 */

get_header();
?>
<?php if ( have_posts() ) : ?>
	<?php while ( have_posts() ) : ?>
		<?php the_post(); ?>
		<?php get_template_part( 'template-parts/content' ); ?>
	<?php endwhile; ?>
<?php else : ?>
	<article class="sc-empty">
		<h1><?php esc_html_e( 'Nothing found', 'site-cloner' ); ?></h1>
	</article>
<?php endif; ?>
<?php
get_footer();
PHP;
	}

	/**
	 * page / front-page template.
	 *
	 * @param bool $is_front Whether front-page template.
	 * @return string
	 */
	private function render_page_php( $is_front ) {
		$doc = $is_front ? 'Front page template.' : 'Page template.';

		return <<<PHP
<?php
/**
 * {$doc}
 *
 * @package SiteClonerTheme
 */

get_header();
?>
<?php while ( have_posts() ) : ?>
	<?php the_post(); ?>
	<?php get_template_part( 'template-parts/content' ); ?>
<?php endwhile; ?>
<?php
get_footer();
PHP;
	}

	/**
	 * Content template part — trust cloned HTML layout.
	 *
	 * @return string
	 */
	private function render_content_part() {
		return <<<'PHP'
<?php
/**
 * Content partial.
 *
 * @package SiteClonerTheme
 */
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'sc-article' ); ?>>
	<?php if ( ! is_front_page() && ! is_home() ) : ?>
		<header class="sc-entry-header">
			<?php the_title( '<h1 class="sc-entry-title">', '</h1>' ); ?>
		</header>
	<?php endif; ?>
	<div class="sc-entry-content">
		<?php the_content(); ?>
	</div>
</article>
PHP;
	}

	/**
	 * Theme readme.
	 *
	 * @param string $name Theme name.
	 * @param array  $job  Job.
	 * @return string
	 */
	private function render_readme( $name, array $job ) {
		$source = isset( $job['source_url'] ) ? $job['source_url'] : '';
		return "=== {$name} ===\n\nAuto-generated by Site Cloner from {$source}.\n\nThis theme loads captured CSS and uses header/footer chrome from the source site, with WordPress menus injected into navigation areas.\n";
	}
}

<?php
/**
 * Main plugin orchestrator.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner
 */
class Site_Cloner {

	/**
	 * Singleton instance.
	 *
	 * @var Site_Cloner|null
	 */
	private static $instance = null;

	/**
	 * Admin handler.
	 *
	 * @var Site_Cloner_Admin
	 */
	public $admin;

	/**
	 * Crawler.
	 *
	 * @var Site_Cloner_Crawler
	 */
	public $crawler;

	/**
	 * Layout helper.
	 *
	 * @var Site_Cloner_Layout
	 */
	public $layout;

	/**
	 * Importer.
	 *
	 * @var Site_Cloner_Importer
	 */
	public $importer;

	/**
	 * Theme builder.
	 *
	 * @var Site_Cloner_Theme_Builder
	 */
	public $theme_builder;

	/**
	 * Menu plugin builder.
	 *
	 * @var Site_Cloner_Menu_Plugin_Builder
	 */
	public $menu_plugin_builder;

	/**
	 * Option key for the active job.
	 */
	const JOB_OPTION = 'site_cloner_job';

	/**
	 * Get singleton instance.
	 *
	 * @return Site_Cloner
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
		$this->crawler             = new Site_Cloner_Crawler();
		$this->layout              = new Site_Cloner_Layout();
		$this->theme_builder       = new Site_Cloner_Theme_Builder( $this->layout );
		$this->menu_plugin_builder = new Site_Cloner_Menu_Plugin_Builder( $this->layout );
		$this->importer            = new Site_Cloner_Importer( $this->layout, $this->theme_builder, $this->menu_plugin_builder );
		$this->admin               = new Site_Cloner_Admin( $this );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'site-cloner', false, dirname( plugin_basename( SITE_CLONER_FILE ) ) . '/languages' );
	}

	/**
	 * Start a new clone job.
	 *
	 * @param string $url   Source URL.
	 * @param int    $depth Crawl depth.
	 * @param array  $args  Extra options.
	 * @return array|WP_Error
	 */
	public function start_job( $url, $depth = 1, $args = array() ) {
		$url = esc_url_raw( trim( $url ) );

		if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'invalid_url', __( 'Please enter a valid URL.', 'site-cloner' ) );
		}

		$depth     = max( 0, min( 5, absint( $depth ) ) );
		$same_host = ! isset( $args['same_host'] ) || ! empty( $args['same_host'] );

		$job = array(
			'id'         => uniqid( 'sc_', true ),
			'status'     => 'queued',
			'source_url' => $url,
			'depth'      => $depth,
			'same_host'  => (bool) $same_host,
			'created_at' => time(),
			'updated_at' => time(),
			'queue'      => array(
				array(
					'url'   => $url,
					'depth' => 0,
				),
			),
			'visited'    => array(),
			'discovered' => array(),
			'imported'   => array(),
			'failed'     => array(),
			'url_map'    => array(),
			'homepage'         => null,
			'menus_created'    => array(),
			'stylesheet'       => null,
			'stylesheet_urls'  => array(),
			'inline_css'       => '',
			'menu_definitions' => array(),
			'theme_chrome'     => null,
			'menu_design'      => null,
			'theme'            => null,
			'menu_plugin'      => null,
			'message'          => __( 'Job queued. Starting crawl…', 'site-cloner' ),
			'stats'            => array(
				'pages_found'    => 0,
				'pages_imported' => 0,
				'assets_saved'   => 0,
				'errors'         => 0,
				'menus'          => 0,
				'homepage_set'   => 0,
				'stylesheet'     => 0,
				'theme'          => 0,
				'menu_plugin'    => 0,
			),
		);

		update_option( self::JOB_OPTION, $job, false );

		return $job;
	}

	/**
	 * Get the current job.
	 *
	 * @return array|null
	 */
	public function get_job() {
		$job = get_option( self::JOB_OPTION, null );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Persist a job.
	 *
	 * @param array $job Job data.
	 */
	public function save_job( array $job ) {
		$job['updated_at'] = time();
		update_option( self::JOB_OPTION, $job, false );
	}

	/**
	 * Clear the current job.
	 */
	public function clear_job() {
		delete_option( self::JOB_OPTION );
	}

	/**
	 * Process one batch of the active job.
	 *
	 * @param int $batch_size Pages to process per request.
	 * @return array|WP_Error
	 */
	public function process_batch( $batch_size = 3 ) {
		$job = $this->get_job();

		if ( ! $job ) {
			return new WP_Error( 'no_job', __( 'No active clone job found.', 'site-cloner' ) );
		}

		if ( in_array( $job['status'], array( 'completed', 'failed', 'cancelled' ), true ) ) {
			return $job;
		}

		if ( 'finalizing' === $job['status'] ) {
			$job = $this->importer->finalize_job( $job );
			$job['status']  = 'completed';
			$job['message'] = $this->completion_message( $job );
			$this->save_job( $job );
			return $job;
		}

		$job['status']  = 'running';
		$job['message'] = __( 'Crawling and importing pages…', 'site-cloner' );
		$batch_size     = max( 1, min( 10, absint( $batch_size ) ) );
		$processed      = 0;

		while ( $processed < $batch_size && ! empty( $job['queue'] ) ) {
			$item  = array_shift( $job['queue'] );
			$url   = isset( $item['url'] ) ? $item['url'] : '';
			$depth = isset( $item['depth'] ) ? (int) $item['depth'] : 0;

			if ( empty( $url ) || isset( $job['visited'][ $url ] ) ) {
				continue;
			}

			$job['visited'][ $url ] = true;

			$page = $this->crawler->fetch_page( $url );

			if ( is_wp_error( $page ) ) {
				$job['failed'][] = array(
					'url'   => $url,
					'error' => $page->get_error_message(),
				);
				$job['stats']['errors']++;
				$processed++;
				continue;
			}

			// Seed URL always counts as home candidate.
			if ( $this->crawler->normalize_url( $url ) === $this->crawler->normalize_url( $job['source_url'] ) ) {
				$page['is_home'] = true;
			}

			$job['discovered'][ $url ] = array(
				'title'   => $page['title'],
				'depth'   => $depth,
				'is_home' => ! empty( $page['is_home'] ),
			);
			$job['stats']['pages_found'] = count( $job['discovered'] );

			$import = $this->importer->import_page( $page, $job );

			if ( is_wp_error( $import ) ) {
				$job['failed'][] = array(
					'url'   => $url,
					'error' => $import->get_error_message(),
				);
				$job['stats']['errors']++;
			} else {
				if ( ! empty( $import['assets'] ) && is_array( $import['assets'] ) ) {
					foreach ( $import['assets'] as $asset_url ) {
						$job['stylesheet_urls'][ $asset_url ] = $asset_url;
					}
				}

				if ( empty( $job['inline_css'] ) && ! empty( $import['inline_css'] ) ) {
					$job['inline_css'] = $import['inline_css'];
				}

				if ( empty( $job['menu_definitions'] ) && ! empty( $import['menus'] ) ) {
					$job['menu_definitions'] = $import['menus'];
				} elseif ( ! empty( $import['is_home'] ) && ! empty( $import['menus'] ) ) {
					// Prefer navigation captured on the homepage.
					$job['menu_definitions'] = $import['menus'];
				}

				if ( ! empty( $page['theme_chrome'] ) && ( empty( $job['theme_chrome'] ) || ! empty( $page['is_home'] ) ) ) {
					$job['theme_chrome'] = $page['theme_chrome'];
				}

				if ( ! empty( $page['menu_design'] ) && ( empty( $job['menu_design'] ) || ! empty( $page['is_home'] ) ) ) {
					$job['menu_design'] = $page['menu_design'];
				}

				unset( $import['menus'], $import['assets'], $import['inline_css'] );

				$job['imported'][ $url ] = $import;
				$job['url_map'][ $url ]  = get_permalink( $import['post_id'] );
				if ( ! empty( $page['final_url'] ) ) {
					$job['url_map'][ $page['final_url'] ] = get_permalink( $import['post_id'] );
				}
				$job['stats']['pages_imported']++;
				$job['stats']['assets_saved'] += (int) $import['assets_saved'];
			}

			if ( $depth < (int) $job['depth'] ) {
				$host  = wp_parse_url( $job['source_url'], PHP_URL_HOST );
				$links = $this->crawler->extract_links( $page['html'], $url, $host, ! empty( $job['same_host'] ) );

				foreach ( $links as $link ) {
					if ( isset( $job['visited'][ $link ] ) ) {
						continue;
					}

					$already_queued = false;
					foreach ( $job['queue'] as $queued ) {
						if ( isset( $queued['url'] ) && $queued['url'] === $link ) {
							$already_queued = true;
							break;
						}
					}

					if ( $already_queued ) {
						continue;
					}

					$job['queue'][] = array(
						'url'   => $link,
						'depth' => $depth + 1,
					);
				}
			}

			$processed++;
		}

		if ( empty( $job['queue'] ) ) {
			$job['status']  = 'finalizing';
			$job['message'] = __( 'Building theme, menu plugin, menus, stylesheet, and homepage…', 'site-cloner' );
			$this->save_job( $job );

			$job = $this->importer->finalize_job( $job );

			$job['status']  = 'completed';
			$job['message'] = $this->completion_message( $job );
		} else {
			$job['message'] = sprintf(
				/* translators: 1: pages imported, 2: pages still queued */
				__( 'Imported %1$d page(s). %2$d remaining in queue…', 'site-cloner' ),
				(int) $job['stats']['pages_imported'],
				count( $job['queue'] )
			);
		}

		$this->save_job( $job );

		return $job;
	}

	/**
	 * Build a human-readable completion summary.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private function completion_message( array $job ) {
		$parts = array( __( 'Clone finished.', 'site-cloner' ) );

		if ( ! empty( $job['homepage']['post_id'] ) ) {
			$parts[] = __( 'Front page set.', 'site-cloner' );
		}

		if ( ! empty( $job['menus_created'] ) ) {
			$parts[] = sprintf(
				/* translators: %d: number of menus */
				_n( '%d menu created.', '%d menus created.', count( $job['menus_created'] ), 'site-cloner' ),
				count( $job['menus_created'] )
			);
		}

		if ( ! empty( $job['stylesheet']['url'] ) ) {
			$parts[] = __( 'Layout stylesheet applied.', 'site-cloner' );
		}

		if ( ! empty( $job['theme']['slug'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: theme name */
				__( 'Theme “%s” activated.', 'site-cloner' ),
				isset( $job['theme']['name'] ) ? $job['theme']['name'] : $job['theme']['slug']
			);
		}

		if ( ! empty( $job['menu_plugin']['activated'] ) ) {
			$parts[] = __( 'Mirrored menu plugin activated.', 'site-cloner' );
		}

		return implode( ' ', $parts );
	}
}

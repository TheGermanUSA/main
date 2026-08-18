<?php
/**
 * Admin UI and AJAX handlers.
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Cloner_Admin
 */
class Site_Cloner_Admin {

	/**
	 * Plugin instance.
	 *
	 * @var Site_Cloner
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Site_Cloner $plugin Main plugin.
	 */
	public function __construct( Site_Cloner $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_site_cloner_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_site_cloner_process', array( $this, 'ajax_process' ) );
		add_action( 'wp_ajax_site_cloner_status', array( $this, 'ajax_status' ) );
		add_action( 'wp_ajax_site_cloner_cancel', array( $this, 'ajax_cancel' ) );
	}

	/**
	 * Register Tools submenu page.
	 */
	public function register_menu() {
		add_management_page(
			__( 'Site Cloner', 'site-cloner' ),
			__( 'Site Cloner', 'site-cloner' ),
			'manage_options',
			'site-cloner',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets on the plugin screen.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'tools_page_site-cloner' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'site-cloner-admin',
			SITE_CLONER_URL . 'admin/css/admin.css',
			array(),
			SITE_CLONER_VERSION
		);

		wp_enqueue_script(
			'site-cloner-admin',
			SITE_CLONER_URL . 'admin/js/admin.js',
			array(),
			SITE_CLONER_VERSION,
			true
		);

		wp_localize_script(
			'site-cloner-admin',
			'SiteClonerAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'site_cloner_admin' ),
				'i18n'    => array(
					'starting'   => __( 'Starting clone…', 'site-cloner' ),
					'processing' => __( 'Working…', 'site-cloner' ),
					'completed'  => __( 'Clone completed.', 'site-cloner' ),
					'failed'     => __( 'Clone failed.', 'site-cloner' ),
					'cancelled'  => __( 'Clone cancelled.', 'site-cloner' ),
					'confirm'    => __( 'Start cloning this website? Pages will be published, a matching theme and menu plugin will be generated and activated, menus will be created, and the start URL will become the front page.', 'site-cloner' ),
				),
			)
		);
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-cloner' ) );
		}

		$job = $this->plugin->get_job();
		include SITE_CLONER_PATH . 'admin/views/admin-page.php';
	}

	/**
	 * AJAX: start a new job.
	 */
	public function ajax_start() {
		$this->authorize_request();

		$url       = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$depth     = isset( $_POST['depth'] ) ? absint( $_POST['depth'] ) : 1;
		$same_host = ! isset( $_POST['same_host'] ) || '0' !== (string) wp_unslash( $_POST['same_host'] );

		$job = $this->plugin->start_job(
			$url,
			$depth,
			array(
				'same_host' => $same_host,
			)
		);

		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'job' => $this->public_job( $job ) ) );
	}

	/**
	 * AJAX: process one batch.
	 */
	public function ajax_process() {
		$this->authorize_request();

		// Allow longer runs for remote fetches.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 );
		}

		$job = $this->plugin->process_batch( 2 );

		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'job' => $this->public_job( $job ) ) );
	}

	/**
	 * AJAX: get job status.
	 */
	public function ajax_status() {
		$this->authorize_request();

		$job = $this->plugin->get_job();
		wp_send_json_success( array( 'job' => $job ? $this->public_job( $job ) : null ) );
	}

	/**
	 * AJAX: cancel / clear job.
	 */
	public function ajax_cancel() {
		$this->authorize_request();

		$job = $this->plugin->get_job();
		if ( $job && 'running' === $job['status'] ) {
			$job['status']  = 'cancelled';
			$job['message'] = __( 'Cancelled by user.', 'site-cloner' );
			$this->plugin->save_job( $job );
		} else {
			$this->plugin->clear_job();
			$job = null;
		}

		wp_send_json_success( array( 'job' => $job ? $this->public_job( $job ) : null ) );
	}

	/**
	 * Verify capability + nonce.
	 */
	private function authorize_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'site-cloner' ) ), 403 );
		}

		check_ajax_referer( 'site_cloner_admin', 'nonce' );
	}

	/**
	 * Shape job data for the browser (drop bulky HTML).
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function public_job( array $job ) {
		$imported = array();
		if ( ! empty( $job['imported'] ) && is_array( $job['imported'] ) ) {
			foreach ( $job['imported'] as $url => $item ) {
				$imported[] = array(
					'url'       => $url,
					'title'     => isset( $item['title'] ) ? $item['title'] : '',
					'post_id'   => isset( $item['post_id'] ) ? (int) $item['post_id'] : 0,
					'edit_link' => isset( $item['edit_link'] ) ? $item['edit_link'] : '',
					'view_link' => isset( $item['view_link'] ) ? $item['view_link'] : '',
				);
			}
		}

		$failed = array();
		if ( ! empty( $job['failed'] ) && is_array( $job['failed'] ) ) {
			$failed = array_slice( $job['failed'], -20 );
		}

		$queue_count    = ! empty( $job['queue'] ) ? count( $job['queue'] ) : 0;
		$visited_count  = ! empty( $job['visited'] ) ? count( $job['visited'] ) : 0;
		$total_estimate = $visited_count + $queue_count;
		$progress       = $total_estimate > 0 ? (int) round( ( $visited_count / $total_estimate ) * 100 ) : 0;

		if ( 'completed' === $job['status'] ) {
			$progress = 100;
		}

		$menus = array();
		if ( ! empty( $job['menus_created'] ) && is_array( $job['menus_created'] ) ) {
			foreach ( $job['menus_created'] as $menu ) {
				$menus[] = array(
					'menu_id'  => isset( $menu['menu_id'] ) ? (int) $menu['menu_id'] : 0,
					'name'     => isset( $menu['name'] ) ? $menu['name'] : '',
					'location' => isset( $menu['location'] ) ? $menu['location'] : '',
					'edit_url' => isset( $menu['edit_url'] ) ? $menu['edit_url'] : '',
				);
			}
		}

		$homepage = null;
		if ( ! empty( $job['homepage'] ) && is_array( $job['homepage'] ) ) {
			$homepage = array(
				'post_id'   => isset( $job['homepage']['post_id'] ) ? (int) $job['homepage']['post_id'] : 0,
				'title'     => isset( $job['homepage']['title'] ) ? $job['homepage']['title'] : '',
				'edit_link' => isset( $job['homepage']['edit_link'] ) ? $job['homepage']['edit_link'] : '',
				'view_link' => isset( $job['homepage']['view_link'] ) ? $job['homepage']['view_link'] : '',
				'message'   => isset( $job['homepage']['message'] ) ? $job['homepage']['message'] : '',
			);
		}

		$theme = null;
		if ( ! empty( $job['theme'] ) && is_array( $job['theme'] ) ) {
			$theme = array(
				'slug'      => isset( $job['theme']['slug'] ) ? $job['theme']['slug'] : '',
				'name'      => isset( $job['theme']['name'] ) ? $job['theme']['name'] : '',
				'activated' => ! empty( $job['theme']['activated'] ),
				'themes'    => isset( $job['theme']['themes'] ) ? $job['theme']['themes'] : admin_url( 'themes.php' ),
				'customize' => isset( $job['theme']['customize'] ) ? $job['theme']['customize'] : admin_url( 'customize.php' ),
			);
		}

		$menu_plugin = null;
		if ( ! empty( $job['menu_plugin'] ) && is_array( $job['menu_plugin'] ) ) {
			$menu_plugin = array(
				'name'        => isset( $job['menu_plugin']['name'] ) ? $job['menu_plugin']['name'] : '',
				'activated'   => ! empty( $job['menu_plugin']['activated'] ),
				'plugins_url' => isset( $job['menu_plugin']['plugins_url'] ) ? $job['menu_plugin']['plugins_url'] : admin_url( 'plugins.php' ),
				'menus_url'   => isset( $job['menu_plugin']['menus_url'] ) ? $job['menu_plugin']['menus_url'] : admin_url( 'nav-menus.php' ),
			);
		}

		return array(
			'id'         => isset( $job['id'] ) ? $job['id'] : '',
			'status'     => isset( $job['status'] ) ? $job['status'] : '',
			'source_url' => isset( $job['source_url'] ) ? $job['source_url'] : '',
			'depth'      => isset( $job['depth'] ) ? (int) $job['depth'] : 0,
			'same_host'  => ! empty( $job['same_host'] ),
			'message'    => isset( $job['message'] ) ? $job['message'] : '',
			'stats'      => isset( $job['stats'] ) ? $job['stats'] : array(),
			'imported'   => $imported,
			'failed'     => $failed,
			'queue'      => $queue_count,
			'visited'    => $visited_count,
			'progress'   => $progress,
			'homepage'   => $homepage,
			'menus'      => $menus,
			'stylesheet'  => ! empty( $job['stylesheet']['url'] ) ? $job['stylesheet']['url'] : '',
			'theme'       => $theme,
			'menu_plugin' => $menu_plugin,
		);
	}
}

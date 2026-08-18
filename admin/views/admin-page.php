<?php
/**
 * Admin page template.
 *
 * @package SiteCloner
 *
 * @var array|null $job Current job.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap site-cloner-wrap">
	<h1><?php esc_html_e( 'Site Cloner', 'site-cloner' ); ?></h1>
	<p class="site-cloner-lead">
		<?php esc_html_e( 'Enter a public website URL, choose how many link levels deep to follow, and import pages, images, menus, and styles. Site Cloner also generates a mirroring theme and a menu plugin that recreates the source navigation design and behavior. The start URL becomes the front page.', 'site-cloner' ); ?>
	</p>

	<div class="site-cloner-layout">
		<section class="site-cloner-panel">
			<h2><?php esc_html_e( 'Clone settings', 'site-cloner' ); ?></h2>

			<form id="site-cloner-form" class="site-cloner-form">
				<p>
					<label for="site-cloner-url"><strong><?php esc_html_e( 'Website URL', 'site-cloner' ); ?></strong></label><br />
					<input
						type="url"
						id="site-cloner-url"
						name="url"
						class="regular-text"
						placeholder="https://example.com"
						required
						value="<?php echo $job ? esc_attr( $job['source_url'] ) : ''; ?>"
					/>
				</p>

				<p>
					<label for="site-cloner-depth"><strong><?php esc_html_e( 'Crawl depth', 'site-cloner' ); ?></strong></label><br />
					<select id="site-cloner-depth" name="depth">
						<?php
						$selected_depth = $job ? (int) $job['depth'] : 1;
						$depth_labels   = array(
							0 => __( '0 — Only the URL you entered', 'site-cloner' ),
							1 => __( '1 — Start page + pages linked from it', 'site-cloner' ),
							2 => __( '2 — Two levels of links', 'site-cloner' ),
							3 => __( '3 — Three levels of links', 'site-cloner' ),
							4 => __( '4 — Four levels of links', 'site-cloner' ),
							5 => __( '5 — Five levels of links (max)', 'site-cloner' ),
						);
						foreach ( $depth_labels as $value => $label ) :
							?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $selected_depth, $value ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<span class="description">
						<?php esc_html_e( 'Depth controls how far link-following goes from the start URL.', 'site-cloner' ); ?>
					</span>
				</p>

				<p>
					<label>
						<input
							type="checkbox"
							id="site-cloner-same-host"
							name="same_host"
							value="1"
							<?php checked( ! $job || ! empty( $job['same_host'] ) ); ?>
						/>
						<?php esc_html_e( 'Stay on the same domain (recommended)', 'site-cloner' ); ?>
					</label>
				</p>

				<p class="site-cloner-actions">
					<button type="submit" class="button button-primary" id="site-cloner-start">
						<?php esc_html_e( 'Start cloning', 'site-cloner' ); ?>
					</button>
					<button type="button" class="button" id="site-cloner-cancel" <?php echo ( $job && in_array( $job['status'], array( 'queued', 'running' ), true ) ) ? '' : 'disabled'; ?>>
						<?php esc_html_e( 'Cancel / clear', 'site-cloner' ); ?>
					</button>
				</p>
			</form>
		</section>

		<section class="site-cloner-panel site-cloner-status-panel">
			<h2><?php esc_html_e( 'Progress', 'site-cloner' ); ?></h2>

			<div id="site-cloner-status" data-has-job="<?php echo $job ? '1' : '0'; ?>">
				<div class="site-cloner-progress-track" aria-hidden="true">
					<div class="site-cloner-progress-bar" id="site-cloner-progress-bar" style="width: 0%"></div>
				</div>
				<p class="site-cloner-message" id="site-cloner-message">
					<?php
					if ( $job ) {
						echo esc_html( $job['message'] );
					} else {
						esc_html_e( 'No active job. Configure a URL and start cloning.', 'site-cloner' );
					}
					?>
				</p>

				<ul class="site-cloner-stats" id="site-cloner-stats">
					<li><span><?php esc_html_e( 'Status', 'site-cloner' ); ?></span> <strong id="stat-status">—</strong></li>
					<li><span><?php esc_html_e( 'Pages found', 'site-cloner' ); ?></span> <strong id="stat-found">0</strong></li>
					<li><span><?php esc_html_e( 'Pages imported', 'site-cloner' ); ?></span> <strong id="stat-imported">0</strong></li>
					<li><span><?php esc_html_e( 'Assets saved', 'site-cloner' ); ?></span> <strong id="stat-assets">0</strong></li>
					<li><span><?php esc_html_e( 'Menus', 'site-cloner' ); ?></span> <strong id="stat-menus">0</strong></li>
					<li><span><?php esc_html_e( 'Errors', 'site-cloner' ); ?></span> <strong id="stat-errors">0</strong></li>
					<li><span><?php esc_html_e( 'Queue', 'site-cloner' ); ?></span> <strong id="stat-queue">0</strong></li>
					<li><span><?php esc_html_e( 'Front page', 'site-cloner' ); ?></span> <strong id="stat-home">—</strong></li>
					<li><span><?php esc_html_e( 'Theme', 'site-cloner' ); ?></span> <strong id="stat-theme">—</strong></li>
					<li><span><?php esc_html_e( 'Menu plugin', 'site-cloner' ); ?></span> <strong id="stat-menu-plugin">—</strong></li>
				</ul>
			</div>
		</section>
	</div>

	<section class="site-cloner-panel site-cloner-results-panel">
		<h2><?php esc_html_e( 'Site setup', 'site-cloner' ); ?></h2>
		<div id="site-cloner-setup">
			<p class="description"><?php esc_html_e( 'Theme, homepage, menus, and stylesheet details appear when the clone finishes.', 'site-cloner' ); ?></p>
		</div>

		<h2><?php esc_html_e( 'Imported pages', 'site-cloner' ); ?></h2>
		<div id="site-cloner-imported">
			<p class="description"><?php esc_html_e( 'Imported pages will appear here.', 'site-cloner' ); ?></p>
		</div>

		<h3><?php esc_html_e( 'Recent errors', 'site-cloner' ); ?></h3>
		<div id="site-cloner-failed">
			<p class="description"><?php esc_html_e( 'No errors yet.', 'site-cloner' ); ?></p>
		</div>
	</section>

	<section class="site-cloner-panel site-cloner-help">
		<h2><?php esc_html_e( 'What gets cloned', 'site-cloner' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'A generated WordPress theme using the source header/footer chrome, logo, and CSS.', 'site-cloner' ); ?></li>
			<li><?php esc_html_e( 'A Site Cloner Menu plugin that mirrors source nav classes, dropdowns, mobile toggle, and menu CSS.', 'site-cloner' ); ?></li>
			<li><?php esc_html_e( 'Page content with structural markup, classes, and inline styles for better layout fidelity.', 'site-cloner' ); ?></li>
			<li><?php esc_html_e( 'Reading settings updated so the start URL becomes the static front page.', 'site-cloner' ); ?></li>
		</ul>
		<p>
			<?php esc_html_e( 'Pages are published so menus and the front page work immediately. Only clone websites you own or are authorized to copy.', 'site-cloner' ); ?>
		</p>
	</section>
</div>

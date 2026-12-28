<?php
/** Console markup.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

/**
 * Map stable protocol keys to localized display text.
 *
 * @return array
 */
function labels() {
	return array(
		'overview'           => __( 'Overview', 'dusk-doctor' ),
		'health'             => __( 'Site Health', 'dusk-doctor' ),
		'diagnostics'        => __( 'Diagnostics', 'dusk-doctor' ),
		'errors'             => __( 'Error Monitor', 'dusk-doctor' ),
		'database'           => __( 'Database Monitor', 'dusk-doctor' ),
		'performance'        => __( 'Performance', 'dusk-doctor' ),
		'conflicts'          => __( 'Plugin and Theme Conflicts', 'dusk-doctor' ),
		'updates'            => __( 'Update checks', 'dusk-doctor' ),
		'activity'           => __( 'Activity Log', 'dusk-doctor' ),
		'recovery'           => __( 'Recovery', 'dusk-doctor' ),
		'notifications'      => __( 'Notifications', 'dusk-doctor' ),
		'settings'           => __( 'Settings', 'dusk-doctor' ),
		'wordpress'          => __( 'WordPress', 'dusk-doctor' ),
		'php'                => __( 'PHP', 'dusk-doctor' ),
		'server'             => __( 'Server', 'dusk-doctor' ),
		'memory'             => __( 'Peak memory', 'dusk-doctor' ),
		'uploads'            => __( 'Uploads', 'dusk-doctor' ),
		'cron'               => __( 'Cron', 'dusk-doctor' ),
		'https'              => __( 'HTTPS', 'dusk-doctor' ),
		'debug'              => __( 'Debug output', 'dusk-doctor' ),
		'rest'               => __( 'REST API', 'dusk-doctor' ),
		'fatal'              => __( 'Critical PHP error', 'dusk-doctor' ),
		'warning'            => __( 'Warning', 'dusk-doctor' ),
		'notice'             => __( 'Notice', 'dusk-doctor' ),
		'javascript'         => __( 'JavaScript error', 'dusk-doctor' ),
		'activated_plugin'   => __( 'Plugin activated', 'dusk-doctor' ),
		'deactivated_plugin' => __( 'Plugin deactivated', 'dusk-doctor' ),
		'switch_theme'       => __( 'Theme changed', 'dusk-doctor' ),
		'wp_login'           => __( 'Sign-in', 'dusk-doctor' ),
		'wp_logout'          => __( 'Sign-out', 'dusk-doctor' ),
		'user_register'      => __( 'Registration', 'dusk-doctor' ),
		'profile_update'     => __( 'Profile edited', 'dusk-doctor' ),
		'deleted_user'       => __( 'Account removed', 'dusk-doctor' ),
		'configuration'      => __( 'Configuration changed', 'dusk-doctor' ),
		'finished'           => __( 'Upgrade process finished', 'dusk-doctor' ),
		'failed'             => __( 'Check or update failed', 'dusk-doctor' ),
		'installed'          => __( 'Package installed', 'dusk-doctor' ),
		'sent'               => __( 'Email accepted', 'dusk-doctor' ),
		'unsent'             => __( 'Email failed', 'dusk-doctor' ),
		'baseline'           => __( 'Baseline', 'dusk-doctor' ),
		'passed'             => __( 'Checks passed', 'dusk-doctor' ),
		'duplicate'          => __( 'Duplicate query', 'dusk-doctor' ),
		'pattern'            => __( 'Possible N+1', 'dusk-doctor' ),
		'slow'               => __( 'Slow query (ms)', 'dusk-doctor' ),
		'queries'            => __( 'Queries', 'dusk-doctor' ),
		'duration'           => __( 'Database time (ms)', 'dusk-doctor' ),
		'elapsed'            => __( 'Sample time (ms)', 'dusk-doctor' ),
		'peak'               => __( 'Peak memory (bytes)', 'dusk-doctor' ),
		'probe'              => __( 'Active plugins in test', 'dusk-doctor' ),
		'home'               => __( 'Homepage', 'dusk-doctor' ),
		'plugins'            => __( 'Active plugins', 'dusk-doctor' ),
		'theme'              => __( 'Theme version', 'dusk-doctor' ),
		'time'               => __( 'Time', 'dusk-doctor' ),
		'home_valid'         => __( 'HTML detected', 'dusk-doctor' ),
		'rest_valid'         => __( 'Post schema detected', 'dusk-doctor' ),
		'hold'               => __( 'Emergency hold', 'dusk-doctor' ),
		'resume'             => __( 'Active list restored', 'dusk-doctor' ),
		'accept'             => __( 'Checkpoint closed', 'dusk-doctor' ),
		'checkpoint'         => __( 'Package checkpoint', 'dusk-doctor' ),
		'rollback'           => __( 'Package restored', 'dusk-doctor' ),
		'config'             => __( 'Configuration permissions', 'dusk-doctor' ),
		'display'            => __( 'PHP error display', 'dusk-doctor' ),
		'logging'            => __( 'Server error logging', 'dusk-doctor' ),
		'fast'               => __( 'Under 10 ms', 'dusk-doctor' ),
		'normal'             => __( '10 to under 50 ms', 'dusk-doctor' ),
		'slow_band'          => __( '50 to under 100 ms', 'dusk-doctor' ),
		'very_slow'          => __( '100 to under 500 ms', 'dusk-doctor' ),
		'critical'           => __( '500 ms and above', 'dusk-doctor' ),
		'repeat_ms'          => __( 'Time in repeated queries (ms)', 'dusk-doctor' ),
		'total_ms'           => __( 'Total database time (ms)', 'dusk-doctor' ),
		'backup_create'      => __( 'Backup created', 'dusk-doctor' ),
		'backup_verify'      => __( 'Backup verified', 'dusk-doctor' ),
		'backup_restore'     => __( 'Backup restored', 'dusk-doctor' ),
		'backup_requested'   => __( 'Backup requested', 'dusk-doctor' ),
	);
}

/**
 * Render the secure administration console.
 *
 * @return void
 */
function screen() {
	if ( ! allowed() ) {
		return;
	}
	$labels = labels();
	$config = settings();
	$checks = checks();
	$passed = count( array_filter( array_column( $checks, 0 ) ) );
	?>
	<div id="dd" class="wrap">
	<div class="dd-header">
		<button id="dd-menu" aria-controls="dd-nav" aria-expanded="false" aria-label="<?php esc_attr_e( 'Navigation', 'dusk-doctor' ); ?>" data-icon="menu"></button>
		<img width="40" height="40" alt="" src="<?php echo esc_url( plugins_url( 'ui/logo.svg', ENTRY ) ); ?>">
		<strong>DUSK <span>Doctor</span></strong>
		<small dir="ltr">v<?php echo esc_html( VERSION ); ?></small>
		<div class="dd-host" data-icon="globe"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></div>
		<div id="dd-mode" role="group" aria-label="<?php esc_attr_e( 'Appearance', 'dusk-doctor' ); ?>">
		<?php
		foreach ( array(
			'auto'  => __( 'System', 'dusk-doctor' ),
			'light' => __( 'Light', 'dusk-doctor' ),
			'dark'  => __( 'Dark', 'dusk-doctor' ),
		) as $key => $title ) :
			?>
			<button data-icon="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $title ); ?>" title="<?php echo esc_attr( $title ); ?>"></button>
		<?php endforeach; ?>
		</div>
	</div>
	<div class="dd-layout">
	<nav id="dd-nav" aria-label="DUSK Doctor">
	<?php
	$groups = array(
		'overview'      => __( 'Workspace', 'dusk-doctor' ),
		'errors'        => __( 'Monitoring', 'dusk-doctor' ),
		'conflicts'     => __( 'Tools', 'dusk-doctor' ),
		'notifications' => __( 'Preferences', 'dusk-doctor' ),
	);
	foreach ( array_slice( $labels, 0, 12 ) as $id => $title ) :
		if ( isset( $groups[ $id ] ) ) :
			?>
			<small><?php echo esc_html( $groups[ $id ] ); ?></small>
		<?php endif; ?>
		<a data-icon="<?php echo esc_attr( $id ); ?>" href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></a>
	<?php endforeach; ?>
	</nav>
	<div class="dd-content">
	<div class="dd-row dd-title">
		<h1 tabindex="-1"></h1>
		<button id="dd-refresh" data-icon="refresh"><?php esc_html_e( 'Refresh', 'dusk-doctor' ); ?></button>
		<a class="dd-primary" data-icon="diagnostics" href="#diagnostics" data-panel="overview"><?php esc_html_e( 'Diagnostics', 'dusk-doctor' ); ?></a>
	</div>
	<progress aria-label="<?php esc_attr_e( 'Loading', 'dusk-doctor' ); ?>" hidden></progress>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
	<input type="hidden" name="action" value="dusk_doctor">
	<?php wp_nonce_field( 'dusk_doctor' ); ?>
	<section data-panel="overview">
		<div class="dd-hero">
			<div class="dd-gauge">
				<svg viewBox="0 0 120 120" aria-hidden="true">
					<circle cx="60" cy="60" r="52" stroke="#ffffff26"/>
					<circle cx="60" cy="60" r="52" pathLength="100" stroke="#74f6d2" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( round( 100 * $passed / count( $checks ), 2 ) ); ?> 100"/>
				</svg>
				<b dir="ltr"><?php echo esc_html( number_format_i18n( $passed ) ); ?><span> / <?php echo esc_html( number_format_i18n( count( $checks ) ) ); ?></span></b>
			</div>
			<div class="dd-score">
				<h2><?php echo esc_html( $labels['health'] ); ?></h2>
				<p><?php esc_html_e( 'Health checks passed', 'dusk-doctor' ); ?></p>
				<a href="#health"><?php esc_html_e( 'Review checks', 'dusk-doctor' ); ?> <span aria-hidden="true"><?php echo is_rtl() ? '←' : '→'; ?></span></a>
			</div>
		</div>
		<div class="dd-split">
			<div id="dd-bars" class="dd-card"></div>
			<div class="dd-card dd-system">
				<div class="dd-row"><h2><?php esc_html_e( 'System', 'dusk-doctor' ); ?></h2><a href="#health" data-icon="arrow" aria-label="<?php echo esc_attr( $labels['health'] ); ?>"></a></div>
				<?php foreach ( array( 'wordpress', 'php', 'database', 'memory' ) as $key ) : ?>
				<div class="dd-fact" data-icon="<?php echo esc_attr( $key ); ?>">
					<span><?php echo 'database' === $key ? esc_html__( 'Database', 'dusk-doctor' ) : esc_html( $labels[ $key ] ); ?></span>
					<b dir="ltr"><?php echo esc_html( $checks[ $key ][1] ); ?></b>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<section data-panel="health diagnostics" class="dd-card">
	<?php foreach ( $checks as $key => list( $ok, $value, $hint ) ) : ?>
		<div class="dd-check" data-result="<?php echo $ok ? 'ok' : 'review'; ?>"><div class="dd-row"><strong data-icon="<?php echo $ok ? 'check' : 'warning'; ?>"><?php echo esc_html( $labels[ $key ] ); ?></strong><span><?php echo esc_html( $value ); ?></span>
		<b class="<?php echo $ok ? 'dd-good' : 'dd-review'; ?>"><?php echo $ok ? esc_html__( 'Passed', 'dusk-doctor' ) : esc_html__( 'Review', 'dusk-doctor' ); ?></b></div>
		<?php
		if ( ! $ok ) :
			?>
			<p><?php echo esc_html( $hint ); ?></p><?php endif; ?></div>
	<?php endforeach; ?>
	</section>
	<section data-panel="database performance diagnostics" class="dd-card">
	<?php $profile = get_option( 'dusk_doctor_profile' ); ?>
	<?php if ( $profile ) : ?>
	<h2><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $profile['stamp'] ) ); ?></h2>
		<?php foreach ( $profile['bands'] as $band => $hits ) : ?>
	<div class="dd-row"><span><?php echo esc_html( $labels[ 'slow' === $band ? 'slow_band' : $band ] ); ?></span>
	<meter aria-label="<?php echo esc_attr( $labels[ 'slow' === $band ? 'slow_band' : $band ] ); ?>" max="<?php echo esc_attr( max( 1, $profile['count'] ) ); ?>" value="<?php echo esc_attr( $hits ); ?>"></meter>
	<b><?php echo esc_html( number_format_i18n( $hits ) ); ?></b></div>
	<?php endforeach; ?>
		<?php foreach ( array( 'total_ms', 'repeat_ms' ) as $metric ) : ?>
	<div class="dd-row"><strong><?php echo esc_html( $labels[ $metric ] ); ?></strong><b><?php echo esc_html( number_format_i18n( $profile[ $metric ], 2 ) ); ?></b></div>
	<?php endforeach; ?>
	<?php endif; ?>
	<p><?php esc_html_e( 'Profile a fresh posts query and health checks in one admin request. Only counts, sources and timings are stored.', 'dusk-doctor' ); ?></p>
	<?php if ( defined( 'SAVEQUERIES' ) && ! SAVEQUERIES ) : ?>
		<p><?php esc_html_e( 'Query recording is disabled by server configuration.', 'dusk-doctor' ); ?></p>
	<?php else : ?>
		<button name="task" value="sample"><?php esc_html_e( 'Run sample', 'dusk-doctor' ); ?></button>
	<?php endif; ?>
	</section>
	<section data-panel="diagnostics recovery" class="dd-card">
	<button name="task" value="export"><?php esc_html_e( 'Download diagnostic JSON', 'dusk-doctor' ); ?></button>
	</section>
	<section data-panel="conflicts" class="dd-card">
	<?php if ( 'production' !== wp_get_environment_type() && ! is_multisite() && current_user_can( 'activate_plugins' ) && file_exists( WPMU_PLUGIN_DIR . '/dusk-doctor-probe.php' ) ) : ?>
	<p><?php esc_html_e( 'Run a control with no exclusions. Then exclude one plugin at a time for a single admin request. Compare results on staging.', 'dusk-doctor' ); ?></p>
		<?php foreach ( array_diff( get_option( 'active_plugins' ), array( plugin_basename( ENTRY ) ) ) as $plugin ) : ?>
	<label><input type="checkbox" name="skip[]" value="<?php echo esc_attr( $plugin ); ?>"> <?php echo esc_html( $plugin ); ?></label>
	<?php endforeach; ?>
		<?php if ( current_user_can( 'switch_themes' ) ) : ?>
	<label><?php esc_html_e( 'Theme for this request', 'dusk-doctor' ); ?>
	<select id="dd-theme">
	<option value=""><?php echo esc_html( wp_get_theme()->get( 'Name' ) ); ?></option>
			<?php foreach ( wp_get_themes( array( 'errors' => false ) ) as $slug => $theme ) : ?>
				<?php if ( get_stylesheet() !== $slug ) : ?>
	<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $theme->get( 'Name' ) ); ?></option>
	<?php endif; ?>
	<?php endforeach; ?>
	</select></label>
	<?php endif; ?>
	<button type="button" id="dd-probe"><?php esc_html_e( 'Test request', 'dusk-doctor' ); ?></button>
	<ol id="dd-results" aria-live="polite"></ol>
	<?php else : ?>
	<p><?php esc_html_e( 'Single-site staging only. An administrator with plugin permissions must install the optional probe in mu-plugins. See README.', 'dusk-doctor' ); ?></p>
	<?php endif; ?>
	</section>
	<?php Ecosystem::render(); ?>
	<section data-panel="updates" class="dd-card">
	<p><?php esc_html_e( 'Make a verified backup first. Compare homepage and REST responses before and after updating. Zero means no HTTP response. Use the host CLI for a confirmed package rollback on staging. See README.', 'dusk-doctor' ); ?></p>
	<button name="task" value="baseline"><?php esc_html_e( 'Capture baseline', 'dusk-doctor' ); ?></button>
	<?php if ( get_option( 'dusk_doctor_before' ) ) : ?>
	<button name="task" value="compare"><?php esc_html_e( 'Check again', 'dusk-doctor' ); ?></button>
	<table><thead><tr><td></td><th scope="col"><?php esc_html_e( 'Before', 'dusk-doctor' ); ?></th><th scope="col"><?php esc_html_e( 'After', 'dusk-doctor' ); ?></th></tr></thead><tbody>
		<?php foreach ( get_option( 'dusk_doctor_before' ) as $field => $value ) : ?>
	<tr><th scope="row"><?php echo esc_html( $labels[ $field ] ); ?></th>
			<?php foreach ( array( $value, get_option( 'dusk_doctor_after' )[ $field ] ?? null ) as $item ) : ?>
	<td><?php echo esc_html( null === $item ? '—' : ( 'time' === $field ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item ) : ( is_bool( $item ) ? ( $item ? __( 'Passed', 'dusk-doctor' ) : __( 'Review', 'dusk-doctor' ) ) : $item ) ) ); ?></td>
	<?php endforeach; ?></tr>
	<?php endforeach; ?></tbody></table>
	<?php endif; ?>
	</section>
	<section data-panel="recovery" class="dd-card">
	<h2><?php esc_html_e( 'Offline recovery', 'dusk-doctor' ); ?></h2>
	<p><?php esc_html_e( 'Before updates, save a verified core and database snapshot with the separate host tool. Restore into a new directory and database. See README.md for prerequisites and verification.', 'dusk-doctor' ); ?></p>
	<p><?php esc_html_e( 'If the dashboard fails, use the WordPress recovery email or run this read-only command from a trusted host shell. Replace the table prefix if needed.', 'dusk-doctor' ); ?></p>
	<code dir="ltr">wp --skip-plugins --skip-themes eval-file wp-content/plugins/dusk-doctor/rescue.php status</code>
	<p><?php esc_html_e( 'If WordPress cannot start, query the database directly.', 'dusk-doctor' ); ?></p>
	<code dir="ltr">wp --skip-plugins --skip-themes db query "SELECT stamp,kind,origin,metric FROM wp_dusk_doctor ORDER BY id DESC LIMIT 20"</code>
	</section>
	<section data-panel="settings notifications" class="dd-card">
	<label><?php esc_html_e( 'Retention in days', 'dusk-doctor' ); ?><input type="number" name="days" required min="1" max="90" value="<?php echo esc_attr( $config['days'] ); ?>"></label>
	<label><?php esc_html_e( 'Email the site administrator', 'dusk-doctor' ); ?>
	<select name="level">
	<?php foreach ( array( __( 'Off', 'dusk-doctor' ), __( 'Critical errors and failures', 'dusk-doctor' ), __( 'Include warnings, database and browser errors', 'dusk-doctor' ) ) as $i => $option ) : ?>
	<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $i, $config['level'] ); ?>><?php echo esc_html( $option ); ?></option>
	<?php endforeach; ?></select></label>
	<label><?php esc_html_e( 'Minimum interval in hours', 'dusk-doctor' ); ?><input type="number" name="hours" required min="1" max="168" value="<?php echo esc_attr( $config['hours'] ); ?>"></label>
	<button name="task" value="settings"><?php esc_html_e( 'Save settings', 'dusk-doctor' ); ?></button>
	<input type="hidden" name="confirm_clear" value="">
	<button class="dd-delete" name="task" value="clear"><?php esc_html_e( 'Erase event log', 'dusk-doctor' ); ?></button>
	</section>
	</form>
	<section data-panel="overview activity errors database performance conflicts updates recovery notifications" class="dd-card">
	<div class="dd-row dd-recent"><h2><?php esc_html_e( 'Recent events', 'dusk-doctor' ); ?></h2>
	<div role="status" aria-atomic="true" id="dd-state"></div>
	<button id="dd-tools" data-icon="filter" aria-expanded="false" aria-controls="dd-search-tools"><?php esc_html_e( 'Filters', 'dusk-doctor' ); ?></button></div>
	<div class="dd-row" id="dd-search-tools"><input type="search" id="dd-search" aria-label="<?php esc_attr_e( 'Search events', 'dusk-doctor' ); ?>" placeholder="<?php esc_attr_e( 'Search events', 'dusk-doctor' ); ?>">
	<select id="dd-filter" aria-label="<?php esc_attr_e( 'Event type', 'dusk-doctor' ); ?>"></select>
	<select id="dd-order" aria-label="<?php esc_attr_e( 'Order', 'dusk-doctor' ); ?>"><option><?php esc_html_e( 'Newest first', 'dusk-doctor' ); ?></option><option><?php esc_html_e( 'Oldest first', 'dusk-doctor' ); ?></option></select></div>
	<div id="dd-match" class="screen-reader-text" role="status" aria-atomic="true"></div>
	<div id="dd-stream"></div>
	<a class="dd-all" data-panel="overview" href="#activity"><?php esc_html_e( 'View activity log', 'dusk-doctor' ); ?> <span aria-hidden="true"><?php echo is_rtl() ? '←' : '→'; ?></span></a>
	</section>
	</div></div></div>
	<?php
}

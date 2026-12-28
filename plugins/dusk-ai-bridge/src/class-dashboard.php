<?php
/**
 * WordPress administrator interface for connections, diagnostics, and activity.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class Dashboard {
	private const PAGE = 'dusk-ai-bridge';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_dusk_connect_settings', array( self::class, 'settings' ) );
		add_action( 'admin_post_dusk_connect_export', array( self::class, 'export' ) );
	}

	public static function menu(): void {
		$mark = file_get_contents( DUSK_CONNECT_PLUGIN_DIR . 'assets/logo.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local read-only release asset.
		add_menu_page(
			'DUSK AI Bridge',
			'DUSK AI Bridge',
			'manage_options',
			self::PAGE,
			array( self::class, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( (string) $mark ),
			83
		);
	}

	public static function assets( string $hook ): void {
		if ( 'toplevel_page_dusk-ai-bridge' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'dusk-ai-bridge-dashboard', DUSK_CONNECT_PLUGIN_URL . 'assets/dashboard.css', array(), DUSK_CONNECT_FORK_VERSION );
		wp_enqueue_script( 'dusk-ai-bridge-dashboard', DUSK_CONNECT_PLUGIN_URL . 'assets/dashboard.js', array( 'wp-i18n' ), DUSK_CONNECT_FORK_VERSION, true );
		wp_set_script_translations( 'dusk-ai-bridge-dashboard', 'dusk-ai-bridge' );
	}

	private static function page_url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	private static function authorized(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'dusk-ai-bridge' ), '', array( 'response' => 403 ) );
		}
	}

	public static function settings(): void {
		self::authorized();
		check_admin_referer( 'dusk_connect_settings' );
		$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$scopes    = LocalAuth::scopes( array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope'] ?? array() ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each item passes through sanitize_key.
		$label     = isset( $_POST['label'] ) && is_string( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$notice    = 'saved';
		switch ( $operation ) {
			case 'create':
				if ( ! $label || ! $scopes || ! is_ssl() || LocalAuth::disabled() ) {
					$notice = 'invalid';
					break;
				}
				$token = CredentialStore::create( get_current_user_id(), mb_substr( $label, 0, 100 ), 'bearer', $scopes, 7 * DAY_IN_SECONDS );
				if ( is_wp_error( $token ) ) {
					$notice = 'invalid';
					break;
				}
				self::show_credential( $token['access_token'] );
				return;
			case 'revoke':
				$id = isset( $_POST['connection'] ) && is_string( $_POST['connection'] ) ? sanitize_text_field( wp_unslash( $_POST['connection'] ) ) : '';
				if ( wp_is_uuid( $id ) ) {
					CredentialStore::revoke( $id );
				}
				break;
			case 'disconnect':
				update_option( 'dusk_connect_remote_disabled', 1, false );
				CredentialStore::revoke();
				delete_option( 'dusk_connect_application_passwords' );
				break;
			case 'resume':
				delete_option( 'dusk_connect_remote_disabled' );
				break;
			case 'pause':
				update_option( 'dusk_connect_remote_disabled', 1, false );
				break;
			case 'agency':
				update_option( 'dusk_connect_agency_name', mb_substr( $label, 0, 120 ), false );
				break;
			case 'live':
				update_user_meta( get_current_user_id(), 'dusk_connect_live_reload', isset( $_POST['enable_live_reload'] ) ? '1' : '0' );
				break;
			case 'register':
				$redirect = isset( $_POST['redirect'] ) && is_string( $_POST['redirect'] ) ? esc_url_raw( wp_unslash( $_POST['redirect'] ), array( 'https', 'http' ) ) : '';
				if ( ! AuthorizationServer::add_client( mb_substr( $label, 0, 100 ), $redirect ) ) {
					$notice = 'invalid';
				}
				break;
			case 'application':
			case 'application_revoke':
				$uuid      = isset( $_POST['password_uuid'] ) && is_string( $_POST['password_uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['password_uuid'] ) ) : '';
				$approved  = (array) get_option( 'dusk_connect_application_passwords', array() );
				$passwords = array_column( \WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ), 'uuid' );
				if ( 'application_revoke' === $operation && wp_is_uuid( $uuid ) ) {
					unset( $approved[ $uuid ] );
					update_option( 'dusk_connect_application_passwords', $approved, false );
				} elseif ( in_array( $uuid, $passwords, true ) && $scopes ) {
					$approved[ $uuid ] = array(
						'user_id' => get_current_user_id(),
						'scopes'  => $scopes,
					);
					update_option( 'dusk_connect_application_passwords', $approved, false );
				} else {
					$notice = 'invalid';
				}
				break;
			default:
				$notice = 'invalid';
		}

		wp_safe_redirect( self::page_url( array( 'dusk_message' => $notice ) ) );
		exit;
	}

	/**
	 * Show the newly issued credential once in the nonce-protected admin flow.
	 *
	 * @param string $access_token The credential to display.
	 */
	private static function show_credential( string $access_token ): void {
		nocache_headers();
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		wp_die(
			'<h1>' . esc_html__( 'Copy the access token', 'dusk-ai-bridge' ) . '</h1><p>' . esc_html__( 'The token expires in 7 days and is shown only once.', 'dusk-ai-bridge' ) . '</p><p><code>' . esc_html( $access_token ) . '</code></p><p><a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Return to DUSK AI Bridge', 'dusk-ai-bridge' ) . '</a></p>',
			'DUSK AI Bridge',
			array( 'response' => 200 )
		);
	}

	public static function render(): void {
		self::authorized();
		$tab         = isset( $_GET['view'] ) && 'activity' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'activity' : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only dashboard navigation.
		$connections = CredentialStore::list_connections();
		$verified    = count(
			array_filter(
				$connections,
				static fn ( $row ) => (int) $row['last_used'] > 0 && max( (int) $row['access_expires'], (int) $row['refresh_expires'] ) > time()
			)
		);
		$available   = is_ssl() && ! LocalAuth::disabled();
		$agency      = (string) get_option( 'dusk_connect_agency_name', '' );
		$status      = ! $available ? __( 'Remote access unavailable', 'dusk-ai-bridge' ) : ( $verified ? __( 'Connection verified', 'dusk-ai-bridge' ) : __( 'Awaiting connection', 'dusk-ai-bridge' ) );
		?>
		<div class="wrap dusk-dashboard">
			<header class="dusk-header">
				<img width="52" height="52" src="<?php echo esc_url( DUSK_CONNECT_PLUGIN_URL . 'assets/logo.svg' ); ?>" alt="">
				<div><h1>DUSK AI Bridge</h1><span class="dusk-muted"><?php esc_html_e( 'by BRINKHAGEN', 'dusk-ai-bridge' ); ?></span></div>
				<span class="dusk-status <?php echo $verified && $available ? 'dusk-status-good' : ''; ?>"><?php echo esc_html( $status ); ?></span>
			</header>
			<?php
			if ( '' !== $agency ) :
				?>
				<p><strong><?php echo esc_html( $agency ); ?></strong></p><?php endif; ?>
			<p class="dusk-claim"><?php esc_html_e( 'Your WordPress. Your AI. Your Control.', 'dusk-ai-bridge' ); ?></p>
			<p class="dusk-muted"><?php esc_html_e( 'Open Source. Self-hosted. No Paywalls.', 'dusk-ai-bridge' ); ?></p>
			<nav class="dusk-tabs" aria-label="<?php esc_attr_e( 'DUSK AI Bridge', 'dusk-ai-bridge' ); ?>">
				<a <?php echo 'overview' === $tab ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Overview', 'dusk-ai-bridge' ); ?></a>
				<a <?php echo 'activity' === $tab ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( self::page_url( array( 'view' => 'activity' ) ) ); ?>"><?php esc_html_e( 'Activity', 'dusk-ai-bridge' ); ?></a>
			</nav>
			<?php self::notice(); ?>
			<?php
			if ( 'activity' === $tab ) :
				self::activity();
else :
	self::overview( $available, $verified, $connections, $agency );
endif;
?>
		</div>
		<?php
	}

	private static function notice(): void {
		$notice = sanitize_key( wp_unslash( (string) ( $_GET['dusk_message'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display hint only.
		if ( in_array( $notice, array( 'saved', 'invalid' ), true ) ) {
			echo '<p role="status" class="dusk-card">' . esc_html( 'saved' === $notice ? __( 'Settings saved.', 'dusk-ai-bridge' ) : __( 'Check the settings and try again.', 'dusk-ai-bridge' ) ) . '</p>';
		}
	}

	private static function overview( bool $available, int $verified, array $connections, string $agency ): void {
		?>
		<section class="dusk-card">
			<h2><?php esc_html_e( 'Get connected', 'dusk-ai-bridge' ); ?></h2>
			<ol class="dusk-steps">
				<li><span><?php esc_html_e( 'Install DUSK AI Bridge', 'dusk-ai-bridge' ); ?></span><strong><?php esc_html_e( 'Active', 'dusk-ai-bridge' ); ?></strong></li>
				<li><span><?php esc_html_e( 'Check website connectivity', 'dusk-ai-bridge' ); ?></span><span id="dusk-health-result" role="status"><?php esc_html_e( 'Ready to check', 'dusk-ai-bridge' ); ?></span></li>
				<li><a href="#dusk-connections"><?php esc_html_e( 'Connect your AI assistant', 'dusk-ai-bridge' ); ?></a><strong><?php echo esc_html( $connections ? __( 'Credentials created', 'dusk-ai-bridge' ) : __( 'Pending', 'dusk-ai-bridge' ) ); ?></strong></li>
				<li><span><?php esc_html_e( 'Verify authorized access', 'dusk-ai-bridge' ); ?></span><strong><?php echo esc_html( $available && $verified ? __( 'Verified request received', 'dusk-ai-bridge' ) : __( 'Pending', 'dusk-ai-bridge' ) ); ?></strong></li>
				<li><span><?php esc_html_e( 'Start building', 'dusk-ai-bridge' ); ?></span><strong><?php echo esc_html( $available && $verified ? __( 'Ready', 'dusk-ai-bridge' ) : __( 'Connect first', 'dusk-ai-bridge' ) ); ?></strong></li>
			</ol>
			<button class="button dusk-health" type="button" data-url="<?php echo esc_url( LocalPlugin::url( 'health' ) ); ?>" data-ready="<?php esc_attr_e( 'Endpoint reachable over HTTPS', 'dusk-ai-bridge' ); ?>" data-paused="<?php esc_attr_e( 'Endpoint reached, remote access is unavailable', 'dusk-ai-bridge' ); ?>" data-error="<?php esc_attr_e( 'WordPress REST endpoint could not be reached', 'dusk-ai-bridge' ); ?>"><?php esc_html_e( 'Check connectivity', 'dusk-ai-bridge' ); ?></button>
		</section>
		<section class="dusk-card" id="dusk-connections">
			<h2><?php esc_html_e( 'Connection management', 'dusk-ai-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Use this MCP endpoint in your AI client. Tell the client to call site.info to verify access.', 'dusk-ai-bridge' ); ?></p>
			<label for="dusk-endpoint"><?php esc_html_e( 'MCP endpoint', 'dusk-ai-bridge' ); ?></label>
			<input id="dusk-endpoint" class="dusk-endpoint" readonly value="<?php echo esc_url( LocalPlugin::url( 'mcp' ) ); ?>">
			<button class="button dusk-copy" type="button"><?php esc_html_e( 'Copy endpoint', 'dusk-ai-bridge' ); ?></button> <span class="dusk-copy-status" role="status"></span>
			<?php
			if ( ! $available ) :
				?>
				<p class="dusk-muted"><?php esc_html_e( 'HTTPS and enabled remote access are required before you can connect.', 'dusk-ai-bridge' ); ?></p><?php endif; ?>
			<?php self::connections( $connections ); ?>
			<details><summary><?php esc_html_e( 'Create a bearer token', 'dusk-ai-bridge' ); ?></summary>
				<?php self::form( 'create' ); ?>
				<label><?php esc_html_e( 'Client name', 'dusk-ai-bridge' ); ?> <input name="label" maxlength="100" required></label>
				<?php self::scope_fields(); ?>
				<button type="submit" class="button button-primary" <?php disabled( ! $available ); ?>><?php esc_html_e( 'Create token', 'dusk-ai-bridge' ); ?></button></form>
			</details>
			<details><summary><?php esc_html_e( 'Register an OAuth client', 'dusk-ai-bridge' ); ?></summary>
				<?php self::form( 'register' ); ?>
				<label><?php esc_html_e( 'Client name', 'dusk-ai-bridge' ); ?> <input name="label" maxlength="100" required></label>
				<label><?php esc_html_e( 'Exact redirect URL', 'dusk-ai-bridge' ); ?> <input type="url" name="redirect" maxlength="600" required></label>
				<button type="submit" class="button"><?php esc_html_e( 'Register client', 'dusk-ai-bridge' ); ?></button></form>
				<?php foreach ( AuthorizationServer::clients() as $client_id => $client ) : ?>
					<p><?php echo esc_html( $client['name'] ); ?> <code><?php echo esc_html( $client_id ); ?></code></p>
				<?php endforeach; ?>
			</details>
			<details><summary><?php esc_html_e( 'Authorize a WordPress application password', 'dusk-ai-bridge' ); ?></summary>
				<p><a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'Manage application passwords in your WordPress profile', 'dusk-ai-bridge' ); ?></a></p>
				<?php self::form( 'application' ); ?>
				<label><?php esc_html_e( 'Application password', 'dusk-ai-bridge' ); ?>
					<select name="password_uuid" required><option value=""><?php esc_html_e( 'Select a password', 'dusk-ai-bridge' ); ?></option>
					<?php foreach ( \WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) as $password ) : ?>
						<option value="<?php echo esc_attr( $password['uuid'] ); ?>"><?php echo esc_html( $password['name'] ); ?></option>
					<?php endforeach; ?>
					</select>
				</label>
				<?php self::scope_fields(); ?>
				<button class="button" type="submit"><?php esc_html_e( 'Authorize password', 'dusk-ai-bridge' ); ?></button></form>
				<?php foreach ( (array) get_option( 'dusk_connect_application_passwords', array() ) as $uuid => $grant ) : ?>
					<?php self::form( 'application_revoke' ); ?>
					<input type="hidden" name="password_uuid" value="<?php echo esc_attr( $uuid ); ?>">
					<code><?php echo esc_html( $uuid ); ?></code> <button class="button" type="submit"><?php esc_html_e( 'Revoke DUSK access', 'dusk-ai-bridge' ); ?></button></form>
				<?php endforeach; ?>
			</details>
		</section>
		<section class="dusk-card">
			<h2><?php esc_html_e( 'White label & live reload', 'dusk-ai-bridge' ); ?></h2>
			<?php self::form( 'agency' ); ?>
			<label><?php esc_html_e( 'Agency name', 'dusk-ai-bridge' ); ?> <input name="label" value="<?php echo esc_attr( $agency ); ?>" maxlength="120"></label>
			<button class="button" type="submit"><?php esc_html_e( 'Save agency name', 'dusk-ai-bridge' ); ?></button></form>
			<?php self::form( 'live' ); ?>
			<label><input name="enable_live_reload" type="checkbox" value="1" <?php checked( '1', get_user_meta( get_current_user_id(), 'dusk_connect_live_reload', true ) ); ?>> <?php esc_html_e( 'Reload the frontend page I am viewing after a DUSK AI Bridge edit', 'dusk-ai-bridge' ); ?></label>
			<button type="submit" class="button"><?php esc_html_e( 'Save live reload', 'dusk-ai-bridge' ); ?></button></form>
		</section>
		<section class="dusk-card">
			<h2><?php esc_html_e( 'Access & diagnostics', 'dusk-ai-bridge' ); ?></h2>
			<dl class="dusk-metadata">
				<dt><?php esc_html_e( 'HTTPS', 'dusk-ai-bridge' ); ?></dt><dd><?php echo esc_html( is_ssl() ? __( 'Detected', 'dusk-ai-bridge' ) : __( 'Unavailable', 'dusk-ai-bridge' ) ); ?></dd>
				<dt><?php esc_html_e( 'Credential storage', 'dusk-ai-bridge' ); ?></dt><dd><?php echo esc_html( CredentialStore::SCHEMA === (int) get_option( 'dusk_connect_schema_version' ) ? __( 'Available', 'dusk-ai-bridge' ) : __( 'Unavailable', 'dusk-ai-bridge' ) ); ?></dd>
			</dl>
			<div class="dusk-actions">
				<?php self::form( LocalAuth::disabled() ? 'resume' : 'pause' ); ?>
				<button type="submit" class="button"><?php echo esc_html( LocalAuth::disabled() ? __( 'Resume remote access', 'dusk-ai-bridge' ) : __( 'Pause remote access', 'dusk-ai-bridge' ) ); ?></button></form>
				<?php self::form( 'disconnect' ); ?>
				<button class="button dusk-disconnect" type="submit" data-confirm="<?php esc_attr_e( 'Revoke all DUSK AI Bridge credentials and pause remote access?', 'dusk-ai-bridge' ); ?>"><?php esc_html_e( 'Disconnect website', 'dusk-ai-bridge' ); ?></button></form>
			</div>
		</section>
		<?php
	}

	private static function form( string $operation ): void {
		echo '<form class="dusk-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="dusk_connect_settings"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		wp_nonce_field( 'dusk_connect_settings' );
	}

	private static function scope_fields(): void {
		$labels = array(
			'read'    => __( 'Read', 'dusk-ai-bridge' ),
			'write'   => __( 'Edit drafts', 'dusk-ai-bridge' ),
			'publish' => __( 'Publish or edit published pages', 'dusk-ai-bridge' ),
			'media'   => __( 'Upload images', 'dusk-ai-bridge' ),
			'restore' => __( 'Restore snapshots', 'dusk-ai-bridge' ),
		);
		echo '<fieldset class="dusk-scopes"><legend>' . esc_html__( 'Access permissions', 'dusk-ai-bridge' ) . '</legend>';
		foreach ( $labels as $scope => $label ) {
			echo '<label><input type="checkbox" name="scope[]" value="' . esc_attr( $scope ) . '" ' . checked( 'read', $scope, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset>';
	}

	private static function connections( array $connections ): void {
		if ( ! $connections ) {
			echo '<p class="dusk-muted">' . esc_html__( 'No access tokens or OAuth connections yet.', 'dusk-ai-bridge' ) . '</p>';
			return;
		}
		echo '<ul class="dusk-connections">';
		foreach ( $connections as $row ) {
			$status = max( (int) $row['access_expires'], (int) $row['refresh_expires'] ) < time()
				? __( 'Expired', 'dusk-ai-bridge' )
				: ( $row['last_used'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['last_used'] ) : __( 'Never used', 'dusk-ai-bridge' ) );
			echo '<li><div><strong>' . esc_html( $row['label'] ) . '</strong><br><span class="dusk-muted">' . esc_html( $row['scopes'] . ' · ' . $status ) . '</span></div>';
			self::form( 'revoke' );
			echo '<input type="hidden" name="connection" value="' . esc_attr( $row['id'] ) . '"><button class="button" type="submit">' . esc_html__( 'Revoke', 'dusk-ai-bridge' ) . '</button></form></li>';
		}
		echo '</ul>';
	}

	private static function activity_rows( string $search, int $count, int $offset ): array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT user_id, operation, params_json, result_summary, created_at FROM %i WHERE operation LIKE %s OR result_summary LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d',
				\Dusk_Connect_Audit_Log::table_name(),
				$like,
				$like,
				$count,
				$offset
			),
			ARRAY_A
		) ?? array();
	}

	private static function row( array $entry ): array {
		$params = json_decode( (string) $entry['params_json'], true );
		$params = is_array( $params ) ? $params : array();
		return array( $entry['created_at'], (string) $entry['user_id'], $params['client'] ?? '', $entry['operation'], (string) ( $params['resource'] ?? '' ), $entry['result_summary'], $params['permission'] ?? '', $params['snapshot'] ?? '' );
	}

	private static function columns(): array {
		return array(
			__( 'Date (UTC)', 'dusk-ai-bridge' ),
			__( 'User ID', 'dusk-ai-bridge' ),
			__( 'Client', 'dusk-ai-bridge' ),
			__( 'Operation', 'dusk-ai-bridge' ),
			__( 'Resource ID', 'dusk-ai-bridge' ),
			__( 'Result', 'dusk-ai-bridge' ),
			__( 'Permission', 'dusk-ai-bridge' ),
			__( 'Snapshot', 'dusk-ai-bridge' ),
		);
	}

	private static function activity(): void {
		$search = sanitize_text_field( wp_unslash( (string) ( $_GET['activity_search'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filtering.
		$page   = min( 200, max( 1, absint( $_GET['activity_page'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$items  = \Dusk_Connect_Audit_Log::ready() ? self::activity_rows( $search, 26, ( $page - 1 ) * 25 ) : array();
		?>
		<section class="dusk-card">
			<h2><?php esc_html_e( 'Activity log', 'dusk-ai-bridge' ); ?></h2>
			<form class="dusk-form" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="dusk-ai-bridge"><input type="hidden" name="view" value="activity">
				<label><?php esc_html_e( 'Search operation or result', 'dusk-ai-bridge' ); ?> <input name="activity_search" value="<?php echo esc_attr( $search ); ?>"></label>
				<button class="button" type="submit"><?php esc_html_e( 'Search', 'dusk-ai-bridge' ); ?></button>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'dusk_connect_export', admin_url( 'admin-post.php' ) ), 'dusk_connect_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'dusk-ai-bridge' ); ?></a>
			</form>
			<?php
			if ( ! $items ) :
				?>
				<p><?php esc_html_e( 'No matching activity.', 'dusk-ai-bridge' ); ?></p><?php endif; ?>
			<?php if ( $items ) : ?>
				<div class="dusk-table-wrap"><table class="widefat striped"><thead><tr>
				<?php
				foreach ( self::columns() as $label ) :
					?>
					<th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?>
				</tr></thead><tbody>
				<?php
				foreach ( array_slice( $items, 0, 25 ) as $entry ) :
					?>
					<tr>
					<?php
					foreach ( self::row( $entry ) as $value ) :
						?>
						<td><?php echo esc_html( $value ); ?></td><?php endforeach; ?>
				</tr><?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
			<nav class="dusk-actions" aria-label="<?php esc_attr_e( 'Activity pages', 'dusk-ai-bridge' ); ?>">
				<?php
				if ( $page > 1 ) :
					?>
					<a href="
					<?php
					echo esc_url(
						self::page_url(
							array(
								'view'            => 'activity',
								'activity_page'   => $page - 1,
								'activity_search' => $search,
							)
						)
					);
					?>
					"><?php esc_html_e( 'Previous', 'dusk-ai-bridge' ); ?></a><?php endif; ?>
				<?php
				if ( count( $items ) > 25 ) :
					?>
					<a href="
					<?php
					echo esc_url(
						self::page_url(
							array(
								'view'            => 'activity',
								'activity_page'   => $page + 1,
								'activity_search' => $search,
							)
						)
					);
					?>
					"><?php esc_html_e( 'Next', 'dusk-ai-bridge' ); ?></a><?php endif; ?>
			</nav>
		</section>
		<?php
	}

	public static function export(): void {
		self::authorized();
		check_admin_referer( 'dusk_connect_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dusk-ai-bridge-activity.csv"' );
		$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- HTTP output stream.
		fputcsv( $output, self::columns(), ',', '"', '' );
		$items = \Dusk_Connect_Audit_Log::ready() ? self::activity_rows( '', 2000, 0 ) : array();
		foreach ( $items as $entry ) {
			$values = array_map( static fn ( $value ) => preg_match( '/^(?:[\t\r\n]|[[:space:]]*[=+\-@])/', (string) $value ) ? "'" . $value : $value, self::row( $entry ) );
			fputcsv( $output, $values, ',', '"', '' );
		}
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- HTTP output stream.
		exit;
	}
}

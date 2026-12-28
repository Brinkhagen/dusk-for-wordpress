<?php
/** Optional local adapters. No credentials, network dispatch or automatic restoration.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

/** Permission-aware integration with optional local companions. */
final class Ecosystem {
	private const VAULT  = '/dusk-backup/v1/vault';
	private const BRIDGE = '/dusk-ai-bridge/v1/health';

	/**
	 * Subscribe to companion events without a hard plugin dependency.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'dusk_backup_completed',
			static function ( $action ) {
				if ( in_array( $action, array( 'create', 'restore', 'verify' ), true ) ) {
					record( 'backup_' . $action, 'dusk-backup' );
				}
			}
		);
		add_action( 'dusk_backup_worker_error', static fn() => record( 'failed', 'dusk-backup' ) );
	}

	/**
	 * Read only permitted checkpoint counts and bridge availability.
	 *
	 * @return array
	 */
	public static function status(): array {
		$info = array();
		if ( ! allowed() ) {
			return $info;
		}
		$routes = rest_get_server()->get_routes();
		if ( isset( $routes[ self::VAULT ] ) ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', self::VAULT ) );
			$data     = $response->get_data();
			if ( 200 === $response->get_status() && isset( $data['items'] ) && is_array( $data['items'] ) ) {
				$info['points']  = count( $data['items'] );
				$info['pending'] = ! empty( $data['pending'] );
			}
		}
		if ( isset( $routes[ self::BRIDGE ] ) ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', self::BRIDGE ) );
			$data     = $response->get_data();
			if ( 200 === $response->get_status() && ! empty( $data['reachable'] ) ) {
				$info['bridge'] = ! empty( $data['remote_enabled'] );
			}
		}
		return $info;
	}

	/**
	 * Request a full backup through the companion's permission-checked route.
	 *
	 * @return bool
	 */
	public static function queue(): bool {
		if ( is_multisite() || ! allowed() || ! current_user_can( 'install_plugins' ) ) {
			return false;
		}
		$status = self::status();
		if ( ! isset( $status['points'] ) || $status['pending'] ) {
			return false;
		}
		$request = new \WP_REST_Request( 'POST', self::VAULT );
		$request->set_body_params(
			array(
				'action' => 'queue',
				'mode'   => 'full',
			)
		);
		$response = rest_do_request( $request );
		$data     = $response->get_data();
		if ( 200 !== $response->get_status() || ! is_array( $data ) || empty( $data['pending'] ) ) {
			return false;
		}
		record( 'backup_requested', 'dusk-backup' );
		return true;
	}

	/**
	 * Show controls only for available local integrations.
	 *
	 * @return void
	 */
	public static function render(): void {
		$info = self::status();
		if ( isset( $info['points'] ) ) {
			$url = is_multisite() ? network_admin_url( 'admin.php?page=dusk-backup' ) : admin_url( 'admin.php?page=dusk-backup' );
			?>
			<section data-panel="updates recovery" class="dd-card">
				<h2><a href="<?php echo esc_url( $url ); ?>">DUSK Backup</a></h2>
				<p><?php esc_html_e( 'Available checkpoints', 'dusk-doctor' ); ?> · <?php echo esc_html( number_format_i18n( $info['points'] ) ); ?></p>
				<?php if ( $info['pending'] ) : ?>
				<p role="status"><?php esc_html_e( 'A backup job is pending. Check its progress in DUSK Backup.', 'dusk-doctor' ); ?></p>
				<?php elseif ( ! is_multisite() && current_user_can( 'install_plugins' ) ) : ?>
				<button name="task" value="backup"><?php esc_html_e( 'Queue full backup', 'dusk-doctor' ); ?></button>
				<p><?php esc_html_e( 'Wait for completion and verify the backup in DUSK Backup before updating.', 'dusk-doctor' ); ?></p>
				<?php endif; ?>
			</section>
			<?php
		}
		if ( isset( $info['bridge'] ) ) {
			?>
			<section data-panel="diagnostics errors" class="dd-card">
				<h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=dusk-ai-bridge' ) ); ?>">DUSK AI Bridge</a></h2>
				<p><?php echo $info['bridge'] ? esc_html__( 'Remote access enabled in Bridge', 'dusk-doctor' ) : esc_html__( 'Remote access disabled in Bridge', 'dusk-doctor' ); ?></p>
				<p><?php esc_html_e( 'Select a category and review the local summary. Doctor sends nothing. Sharing with an external assistant may incur provider charges.', 'dusk-doctor' ); ?></p>
				<label><?php esc_html_e( 'Incident category', 'dusk-doctor' ); ?>
				<select id="dd-incident">
				<?php foreach ( array( 'fatal', 'warning', 'javascript', 'database', 'failed' ) as $kind ) : ?>
					<option value="<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( labels()[ $kind ] ); ?></option>
				<?php endforeach; ?>
				</select></label>
				<output id="dd-summary" for="dd-incident"></output>
			</section>
			<?php
		}
	}
}

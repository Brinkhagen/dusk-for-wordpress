<?php
/**
 * Manage authenticated archives in a private local directory.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

use ZipArchive;

/** Manage authenticated archives in a private local directory. */
final class Vault {
	/**
	 * Local filesystem driver.
	 *
	 * @var object
	 */
	private object $files;

	/**
	 * Catalog authentication key.
	 *
	 * @var string
	 */
	private string $key;

	/**
	 * Canonical WordPress root.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Canonical private vault directory.
	 *
	 * @var string
	 */
	private string $dir;


	/**
	 * Reject an invalid state with a stable error code.
	 *
	 * @param bool   $valid Condition to enforce.
	 * @param string $reason Failure code.
	 * @return void
	 * @throws \RuntimeException When validation or execution fails.
	 */
	public static function check( bool $valid, string $reason ): void {
		if ( ! $valid ) {
			if ( defined( 'ABSPATH' ) ) {
				throw new \RuntimeException( esc_html( $reason ) );
			}
			dusk_backup_offline_failure( $reason );
		}
	}

	/**
	 * Initialize the storage context.
	 *
	 * @param string                         $root Site root.
	 * @param string                         $dir Directory path.
	 * @param Database|Offline_Database|null $db Database adapter.
	 * @param string                         $password Archive password.
	 */
	public function __construct( string $root, string $dir, private Database|Offline_Database|null $db = null, private string $password = '' ) {
		self::check( class_exists( ZipArchive::class ), 'zip' );
		if ( defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$this->files = new \WP_Filesystem_Direct( null );
		} else {
			$this->files = new Offline_Files();
		}
		self::check( is_dir( $root ) && is_dir( $dir ) && ! is_link( $dir ) && $this->files->is_writable( $dir ), 'vault' );
		$this->root = realpath( $root ) . DIRECTORY_SEPARATOR;
		$this->dir  = realpath( $dir ) . DIRECTORY_SEPARATOR;
		self::check( stripos( $this->root, $this->dir ) !== 0, 'vault' );
		if ( DIRECTORY_SEPARATOR === '/' ) {
			self::check( ( fileperms( $dir ) & 0077 ) === 0, 'vault' );
		}
		foreach ( array( $root, (string) getenv( 'DOCUMENT_ROOT' ), defined( 'DUSK_BACKUP_PUBLIC_ROOT' ) ? DUSK_BACKUP_PUBLIC_ROOT : '' ) as $web ) {
			if ( '' !== $web ) {
				self::check( is_dir( $web ) && stripos( $this->dir, realpath( $web ) . DIRECTORY_SEPARATOR ) !== 0, 'vault' );
			}
		}
		self::check( '' === $password || strlen( $password ) >= 16, 'key' );
		$key = $this->dir . 'auth.key';
		self::check( ! is_link( $key ) && ( is_file( $key ) || ! glob( $this->dir . '*.json' ) ), 'key' );
		if ( ! file_exists( $key ) ) {
			$fp = new \SplFileObject( $key, 'xb' );
			$this->files->chmod( $key, 0600 );
			self::check( $fp->fwrite( random_bytes( 32 ) ) === 32, 'key' );
			unset( $fp );
		}
		$this->key = $this->files->get_contents( $key );
		self::check( strlen( $this->key ) === 32, 'key' );
	}

	/**
	 * Encode metadata identically in WordPress and shell recovery.
	 *
	 * @param array $data Metadata fields.
	 * @return string
	 */
	private function encode( array $data ): string {
		return defined( 'ABSPATH' ) ? wp_json_encode( $data, JSON_THROW_ON_ERROR ) : dusk_backup_offline_json( $data );
	}

	/**
	 * Publish a private metadata record.
	 *
	 * @param string $name Entry name.
	 * @param array  $data Metadata fields.
	 * @return void
	 */
	private function save( string $name, array $data ): void {
		$json = $this->encode( $data );
		$path = $this->dir . $name;
		self::check( $this->files->put_contents( $path . '.tmp', $json, 0600 ) && $this->files->move( $path . '.tmp', $path, true ), 'write' );
	}

	/**
	 * Read dashboard data under the current vault identity.
	 *
	 * @return array
	 */
	public function status(): array {
		$path = $this->dir . 'job';
		return array(
			'items'     => $this->catalog(),
			'recovery'  => $this->intent(),
			'remotes'   => $this->destinations(),
			'accounts'  => $this->accounts(),
			'pending'   => is_file( $this->dir . 'queue' ),
			'events'    => $this->events(),
			'job'       => is_file( $path ) ? json_decode( $this->files->get_contents( $path ), true ) : null,
			'free'      => disk_free_space( $this->dir ),
			'encrypted' => '' !== $this->password,
			'import'    => self::digest(),
		);
	}

	/**
	 * List supervised accounts without exposing the pending OAuth challenge.
	 *
	 * @param bool $internal Include host capability data.
	 * @return array
	 */
	private function accounts( bool $internal = false ): array {
		$result = array();
		foreach ( glob( $this->dir . 'account-*.status' ) as $path ) {
			if ( is_link( $path ) || ! preg_match( '/^account-([a-z][a-z0-9_-]{0,47})\.status$/D', basename( $path ), $matches ) ) {
				continue;
			}
			$record = json_decode( $this->files->get_contents( $path ), true );
			self::check( isset( $record['data'], $record['mac'] ) && hash_equals( hash_hmac( 'sha256', 'destination:' . $record['data'], $this->key ), $record['mac'] ), 'remote' );
			$state = json_decode( $record['data'], true );
			self::check( $matches[1] === $state['alias'] && isset( $state['mode'], $state['provider'] ), 'remote' );
			if ( ! $internal ) {
				unset( $state['url'], $state['nonce'] );
			}
			$state['queued'] = is_file( $this->dir . 'account-' . $matches[1] . '.request' );
			$result[]        = $state;
		}
		return $result;
	}

	/**
	 * Bind consent to the initiating operator and hand the code to a trusted worker.
	 *
	 * @param array $args Authenticated request fields.
	 * @return array
	 */
	public function account( array $args ): array {
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ) && ! $this->intent(), 'busy' );
		$alias     = (string) ( $args['alias'] ?? '' );
		$operation = (string) ( $args['operation'] ?? '' );
		$state     = array_column( $this->accounts( true ), null, 'alias' )[ $alias ] ?? null;
		self::check( $state && ! $state['queued'] && ! file_exists( $this->dir . 'remote-' . $alias . '.request' ), 'remote' );
		$job = array(
			'alias'     => $alias,
			'operation' => $operation,
			'time'      => time(),
			'nonce'     => $state['nonce'],
		);
		if ( in_array( $operation, array( 'authorize', 'connect' ), true ) ) {
			$url = wp_parse_url( $state['url'] );
			self::check( 'detached' === $state['mode'] && 'https' === $url['scheme'] && in_array( $url['host'], array( 'accounts.google.com', 'www.dropbox.com', 'login.microsoftonline.com' ), true ), 'remote' );
			parse_str( $url['query'], $query );
			$key = 'dusk_oauth_' . hash( 'sha256', get_current_user_id() . ':' . wp_get_session_token() . ':' . $alias );
			if ( 'authorize' === $operation ) {
				self::check( set_transient( $key, $query['state'], 600 ) || get_transient( $key ) === $query['state'], 'write' );
				return array( 'url' => $state['url'] );
			}
			self::check( ! empty( $args['code'] ) && strlen( $args['code'] ) <= 8192 && hash_equals( $query['state'], (string) ( $args['state'] ?? '' ) ) && hash_equals( $query['state'], (string) get_transient( $key ) ), 'remote' );
			delete_transient( $key );
			$job['code']  = $args['code'];
			$job['state'] = $args['state'];
		} else {
			self::check( in_array( $operation, array( 'pause', 'enable', 'disconnect' ), true ) && hash_equals( $alias, (string) ( $args['confirm'] ?? '' ) ), 'invalid' );
		}
		$data = $this->encode( $job );
		$this->save(
			'account-' . $alias . '.request',
			array(
				'data' => $data,
				'mac'  => hash_hmac( 'sha256', 'account:' . $data, $this->key ),
			)
		);
		return array( 'queued' => true );
	}

	/**
	 * Show authenticated worker records without exposing paths or credentials.
	 *
	 * @param bool $internal Include the internal request nonce.
	 * @return array
	 */
	private function destinations( bool $internal = false ): array {
		$result = array();
		foreach ( glob( $this->dir . 'remote-*.status' ) as $path ) {
			if ( is_link( $path ) || ! preg_match( '/^remote-([a-z][a-z0-9_-]{0,47})\.status$/D', basename( $path ), $matches ) ) {
				continue;
			}
			$record = json_decode( $this->files->get_contents( $path ), true );
			if ( ! is_string( $record['data'] ?? null ) || ! is_string( $record['mac'] ?? null ) || ! hash_equals( hash_hmac( 'sha256', 'destination:' . $record['data'], $this->key ), $record['mac'] ) ) {
				continue;
			}
			$state = json_decode( $record['data'], true );
			if ( $state['alias'] !== $matches[1] ) {
				continue;
			}
			unset( $state['binding'] );
			if ( ! $internal ) {
				unset( $state['nonce'] );
			}
			$state['queued'] = is_file( $this->dir . 'remote-' . $matches[1] . '.request' );
			$result[]        = $state;
		}
		return $result;
	}

	/**
	 * Publish one signed job for a destination provisioned by the host.
	 *
	 * @param string $alias Host alias.
	 * @param string $operation Permitted action.
	 * @param string $id Recovery point.
	 * @return void
	 */
	public function dispatch( string $alias, string $operation, string $id ): void {
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		self::check( ! $this->intent() && ! is_file( $this->dir . 'queue' ), 'busy' );
		$state = array_column( $this->destinations( true ), null, 'alias' )[ $alias ] ?? null;
		self::check( $state && ! $state['queued'] && ! file_exists( $this->dir . 'account-' . $alias . '.request' ) && abs( time() - $state['time'] ) < 3600, 'remote' );
		self::check( preg_match( '/^[0-9]{14}-[a-f0-9]{12}$/D', $id ) && in_array( $operation, array( 'push', 'fetch', 'verify' ), true ), 'invalid' );
		$local = array_column( $this->catalog(), null, 'id' )[ $id ] ?? null;
		if ( 'push' === $operation ) {
			self::check( ! empty( $local['encrypted'] ), 'key' );
		} else {
			self::check( in_array( $id, $state['items'], true ) && ( 'fetch' !== $operation || ! $local ), 'invalid' );
		}
		$data = $this->encode(
			array(
				'alias'  => $alias,
				'action' => $operation,
				'id'     => $id,
				'time'   => time(),
				'nonce'  => $state['nonce'],
			)
		);
		$this->save(
			'remote-' . $alias . '.request',
			array(
				'data' => $data,
				'mac'  => hash_hmac( 'sha256', 'transfer:' . $data, $this->key ),
			)
		);
	}

	/**
	 * Read the host-approved import checksum.
	 *
	 * @return string
	 */
	private static function digest(): string {
		$digest = defined( 'DUSK_BACKUP_IMPORT_SHA256' ) ? DUSK_BACKUP_IMPORT_SHA256 : getenv( 'DUSK_BACKUP_IMPORT_SHA256' );
		return is_string( $digest ) && preg_match( '/^[a-f0-9]{64}$/D', $digest ) ? $digest : '';
	}

	/**
	 * Return the local prefix length for this operator and authorized archive.
	 *
	 * @param int $user Operator.
	 * @param int $total Expected size.
	 * @return int
	 */
	public function uploaded( int $user, int $total ): int {
		self::check( $user > 0 && $total > 0 && '' !== self::digest(), 'origin' );
		$path = $this->dir . 'transfer-' . $user . '-' . self::digest() . '-' . $total . '.part';
		clearstatcache( true, $path );
		self::check( ! is_link( $path ), 'path' );
		$bytes = is_file( $path ) ? filesize( $path ) : 0;
		return $bytes < $total ? (int) $bytes : 0;
	}

	/**
	 * Append one contiguous upload chunk and verify the completed archive.
	 *
	 * @param int    $user Authenticated user ID.
	 * @param int    $offset Expected byte offset.
	 * @param int    $total Declared archive length.
	 * @param string $chunk Current binary payload.
	 * @return array
	 */
	public function receive( int $user, int $offset, int $total, string $chunk ): array {
		$digest = self::digest();
		$length = strlen( $chunk );
		self::check( $user > 0 && '' !== $digest && $offset >= 0 && $length > 0 && $length <= 2097152 && $total >= $offset + $length, 'origin' );
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		self::check( ! $this->intent(), 'interrupted' );
		$path = $this->dir . 'transfer-' . $user . '-' . $digest . '-' . $total . '.part';
		self::check( ! is_link( $path ) && disk_free_space( $this->dir ) > $total - $offset + 1048576, 'space' );
		clearstatcache( true, $path );
		$file = new \SplFileObject( $path, 0 === $offset ? 'wb' : 'ab' );
		clearstatcache( true, $path );
		self::check( $file->getSize() === $offset && $file->fwrite( $chunk ) === $length, 'write' );
		unset( $file );
		$next = $offset + $length;
		if ( $next < $total ) {
			return array( 'offset' => $next );
		}
		try {
			self::check( hash_equals( $digest, hash_file( 'sha256', $path ) ), 'invalid' );
			$zip = new ZipArchive();
			self::check( true === $zip->open( $path, ZipArchive::RDONLY ), 'invalid' );
			$meta = json_decode( (string) $zip->getArchiveComment(), true );
			self::check( 1 === ( $meta['format'] ?? 0 ) && in_array( $meta['mode'], array( 'full', 'files', 'database' ), true ), 'origin' );
			$network = ! empty( $meta['network'] );
			self::check( is_multisite() === $network && ( ! $network || ( defined( 'WP_CLI' ) && WP_CLI && 'full' === $meta['mode'] && ! empty( $meta['origin']['domain'] ) ) ), 'network' );
			$mapping = new Migration( $meta['origin'], $this->db->origin() );
			$tables  = array();
			$free    = disk_free_space( $this->dir );
			$count   = $zip->count();
			self::check( $count > 0, 'invalid' );
			for ( $i = 0; $i < $count; ++$i ) {
				$entry = $zip->statIndex( $i );
				if ( $network && str_starts_with( $entry['name'], 'rows/' ) ) {
					$tables[] = $mapping->table( substr( $entry['name'], 5 ) );
				}
				$free -= $entry['size'];
				self::check( $free > 1048576 && $zip->locateName( $entry['name'] ) === $i, 'space' );
			}
			if ( $network ) {
				$required = $this->db->tables();
				sort( $tables );
				sort( $required );
				self::check( $tables === $required, 'schema' );
			}
			$zip->close();
			$id   = gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 6 ) );
			$base = $this->dir . $id;
			$item = array(
				'id'        => $id,
				'time'      => time(),
				'format'    => 1,
				'mode'      => $meta['mode'],
				'network'   => $network,
				'origin'    => $meta['origin'],
				'stage'     => ! empty( $meta['stage'] ),
				'baseline'  => $meta['baseline'] ?? '',
				'sha256'    => $digest,
				'kind'      => 'imported',
				'size'      => $total,
				'count'     => $count,
				'encrypted' => (bool) $meta['encrypted'],
			);
			self::check( $this->files->move( $path, $base . '.zip' ), 'write' );
			$this->open( $item )->close();
			$this->save( $id . '.json', $item + array( 'mac' => hash_hmac( 'sha256', $this->encode( $item ), $this->key ) ) );
			$this->record(
				array(
					'state'  => 'done',
					'action' => 'imported',
					'time'   => time(),
					'id'     => $id,
				)
			);
			return array(
				'offset' => $next,
				'id'     => $id,
			);
		} finally {
			unset( $zip );
			if ( is_file( $path ) ) {
				$this->files->delete( $path );
			}
			if ( isset( $base ) && ! is_file( $base . '.json' ) && is_file( $base . '.zip' ) ) {
				$this->files->delete( $base . '.zip' );
			}
		}
	}

	/**
	 * Read recent operations.
	 *
	 * @return array
	 */
	private function events(): array {
		$path = $this->dir . 'events';
		return is_file( $path ) ? ( json_decode( $this->files->get_contents( $path ), true ) ?? array() ) : array();
	}

	/**
	 * Persist terminal state and bounded activity history.
	 *
	 * @param array $event Activity fields.
	 * @return void
	 */
	private function record( array $event ): void {
		$this->save( 'job', $event );
		$this->save( 'events', array_slice( array_merge( array( $event ), $this->events() ), 0, 100 ) );
	}

	/**
	 * Authenticate metadata before returning recovery points.
	 *
	 * @return array
	 */
	private function catalog(): array {
		$items = array();
		foreach ( glob( $this->dir . '*.json' ) as $path ) {
			$data = json_decode( $this->files->get_contents( $path ), true );
			self::check( isset( $data['mac'] ), 'invalid' );
			$mac = $data['mac'];
			unset( $data['mac'] );
			self::check(
				hash_equals( $mac, hash_hmac( 'sha256', $this->encode( $data ), $this->key ) )
				&& basename( $path ) === $data['id'] . '.json',
				'invalid'
			);
			$items[ $data['id'] ] = $data;
		}
		krsort( $items );
		return array_values( $items );
	}

	/**
	 * Resolve each path segment within the site root.
	 *
	 * @param string $name Entry name.
	 * @return string
	 */
	private function target( string $name ): string {
		self::check( '' !== $name && ! preg_match( '~[\\\\:\x00-\x1f]~', $name ), 'path' );
		$path = $this->root;
		foreach ( explode( '/', $name ) as $part ) {
			self::check( '' !== $part && rtrim( $part, ' .' ) === $part, 'path' );
			$path .= $part;
			self::check( ! is_link( $path ), 'path' );
			if ( file_exists( $path ) ) {
				self::check( stripos( (string) realpath( $path ), $this->root ) === 0, 'path' );
			}
			$path .= DIRECTORY_SEPARATOR;
		}
		return substr( $path, 0, -1 );
	}

	/**
	 * Verify the archive and all entry digests before use.
	 *
	 * @param array    $item   Verified catalog record.
	 * @param int|null $cursor Optional position during pre-publication verification.
	 * @return ZipArchive
	 */
	private function open( array $item, ?int &$cursor = null ): ZipArchive {
		$path = $this->dir . $item['id'] . '.zip';
		self::check(
			1 === $item['format'] && is_file( $path ) && ! is_link( $path )
			&& hash_equals( $item['sha256'], hash_file( 'sha256', $path ) ),
			'invalid'
		);
		$zip = new ZipArchive();
		self::check( true === $zip->open( $path, ZipArchive::RDONLY ), 'invalid' );
		if ( $item['encrypted'] ) {
			self::check( '' !== $this->password && $zip->setPassword( $this->password ), 'key' );
		}
		$entries = $zip->count();
		$first   = $cursor ?? 0;
		$start   = microtime( true );
		for ( $i = $first; $i < $entries; ++$i ) {
			if ( null !== $cursor && $i > $first && ( $i - $first >= 512 || microtime( true ) - $start >= 3 ) ) {
				break;
			}
			$name = $zip->getNameIndex( $i );
			if ( str_starts_with( $name, 'site/' ) ) {
				$this->target( substr( $name, 5 ) );
			} else {
				self::check( (bool) preg_match( '~^rows/[A-Za-z0-9_]+$~D', $name ), 'invalid' );
			}
			$stream = $zip->getStream( $name );
			self::check( (bool) $stream, 'key' );
			$hash = hash_init( 'sha256' );
			$size = hash_update_stream( $hash, $stream );
			unset( $stream );
			self::check(
				$size === $zip->statIndex( $i )['size'] &&
				hash_equals( $zip->getCommentIndex( $i ), hash_final( $hash ) ),
				'invalid'
			);
		}
		if ( null !== $cursor ) {
			$cursor = $i;
		}
		return $zip;
	}

	/**
	 * Enumerate regular files while pruning excluded subtrees.
	 *
	 * @param array $exclude Relative paths.
	 * @return \Generator
	 */
	private function inventory( array $exclude ): \Generator {
		$tree   = new \RecursiveDirectoryIterator( $this->root, \FilesystemIterator::SKIP_DOTS );
		$filter = new \RecursiveCallbackFilterIterator(
			$tree,
			function ( $file ) use ( $exclude ) {
				$name = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $this->root ) ) );
				if ( $file->isLink() || in_array( $name, $exclude, true ) || 'wp-content/database' === $name ) {
					return false;
				}
				$this->target( $name );
				return $file->isDir() || $file->isFile();
			}
		);
		foreach ( new \RecursiveIteratorIterator( $filter ) as $file ) {
			yield str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $this->root ) ) );
		}
	}

	/**
	 * Start or advance a checkpointed file snapshot under the vault lock.
	 *
	 * @param string $operation Queue, step or cancel.
	 * @param array  $options Scope, filters and optional incremental base.
	 * @return array
	 */
	public function worker( string $operation, array $options = array() ): array {
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		self::check( ! $this->intent(), 'interrupted' );
		$job = $this->dir . 'queue';
		if ( ! empty( $options['task'] ) ) {
			self::check( is_file( $job ) && $options['task'] === $this->read_task( 'queue' )['id'], 'busy' );
		}
		if ( 'cancel' === $operation ) {
			$this->clear_queue();
			$this->record(
				array(
					'state'  => 'cancelled',
					'action' => 'create',
					'time'   => time(),
				)
			);
			return array();
		}
		$start = microtime( true );
		if ( 'queue' === $operation ) {
			self::check( ! is_file( $job ), 'busy' );
			$this->clear_queue();
			$mode = $options['mode'] ?? 'full';
			self::check( in_array( $mode, array( 'files', 'full' ), true ), 'mode' );
			$task = array(
				'id'        => gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 6 ) ),
				'mode'      => $mode,
				'paths'     => array(),
				'dirs'      => array( '' ),
				'exclude'   => $options['exclude'] ?? array(),
				'parent'    => $options['parent'] ?? '',
				'tables'    => $options['tables'] ?? array(),
				'encrypted' => '' !== $this->password,
				'kind'      => 'scheduled' === ( $options['kind'] ?? '' ) ? 'scheduled' : 'create',
				'profile'   => $options['profile'] ?? '',
				'keep'      => (int) ( $options['keep'] ?? 0 ),
			);
			if ( '' !== $task['parent'] ) {
				$this->parent_item( $task );
			}
			$task['binding'] = hash_hmac( 'sha256', $task['id'] . ':' . $this->password, $this->key );
			$this->scan( $task, $start );
			$this->seal( 'queue', $task );
			return $this->progress( $task );
		}
		self::check( 'step' === $operation, 'mode' );
		if ( ! is_file( $job ) ) {
			return array();
		}
		$task = $this->read_task( 'queue' );
		foreach ( array( 'batch.0', 'batch.1' ) as $slot ) {
			if ( is_file( $this->dir . $slot ) ) {
				$other = $this->read_task( $slot );
				self::check( $other['id'] === $task['id'], 'invalid' );
				if ( $other['sequence'] > ( $task['sequence'] ?? 0 ) ) {
					$task = $other;
				}
			}
		}
		self::check( ( '' !== $this->password ) === $task['encrypted'], 'key' );
		if ( isset( $task['binding'] ) ) {
			self::check( hash_equals( $task['binding'], hash_hmac( 'sha256', $task['id'] . ':' . $this->password, $this->key ) ), 'key' );
		}
		$task += array(
			'count'    => 0,
			'reused'   => 0,
			'sequence' => 0,
			'kind'     => 'create',
			'profile'  => '',
			'keep'     => 0,
		);
		if ( is_file( $this->dir . $task['id'] . '.json' ) ) {
			$item = array_column( $this->catalog(), null, 'id' )[ $task['id'] ];
			return $this->finish( $task, $item );
		}
		if ( ! empty( $task['dirs'] ) ) {
			$this->scan( $task, $start );
			return $this->checkpoint( $task );
		}
		if ( ! isset( $task['candidate'] ) ) {
			if ( $task['count'] < count( $task['paths'] ) ) {
				$this->append_batch( $task, $start );
				$progress = $this->checkpoint( $task );
				if ( $task['count'] < count( $task['paths'] ) || count( $task['paths'] ) > 512 || microtime( true ) - $start > 3 ) {
					return $progress;
				}
			}
			$task['candidate'] = $this->build( $task['mode'], array(), $task['tables'], $task['kind'], $task, $task['profile'] );
			$task['checked']   = 0;
			$progress          = $this->checkpoint( $task );
			if ( $task['candidate']['count'] > 512 || microtime( true ) - $start > 3 ) {
				return $progress;
			}
		}
		$item = $task['candidate'];
		$zip  = $this->open( $item, $task['checked'] );
		$more = $task['checked'] < $zip->count();
		$zip->close();
		if ( $more ) {
			return $this->checkpoint( $task );
		}
		$this->seal( $item['id'] . '.json', $item );
		return $this->finish( $task, $item );
	}

	/**
	 * Read a signed private checkpoint.
	 *
	 * @param string $name Checkpoint filename inside the vault.
	 */
	private function read_task( string $name ): array {
		$path = $this->dir . $name;
		self::check( ! is_link( $path ), 'path' );
		$data = json_decode( $this->files->get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
		$mac  = $data['mac'] ?? '';
		unset( $data['mac'] );
		self::check( is_string( $mac ) && hash_equals( hash_hmac( 'sha256', $this->encode( $data ), $this->key ), $mac ), 'invalid' );
		self::check( (bool) preg_match( '/^[0-9]{14}-[a-f0-9]{12}$/D', $data['id'] ), 'invalid' );
		return $data;
	}

	/**
	 * Authenticate metadata before writing it to a private file.
	 *
	 * @param string $name Destination filename inside the vault.
	 * @param array  $data Metadata to authenticate.
	 */
	private function seal( string $name, array $data ): void {
		$this->save( $name, $data + array( 'mac' => hash_hmac( 'sha256', $this->encode( $data ), $this->key ) ) );
	}

	/**
	 * Overwrite only the older slot so a failed move cannot erase the last commit.
	 *
	 * @param array $task Worker state whose sequence number advances.
	 */
	private function checkpoint( array &$task ): array {
		++$task['sequence'];
		$this->seal( 'batch.' . ( $task['sequence'] % 2 ), $task );
		return $this->progress( $task );
	}

	/**
	 * Report progress without exposing the private inventory.
	 *
	 * @param array $task Current worker state.
	 */
	private function progress( array $task ): array {
		$progress = array(
			'state'  => isset( $task['checked'] ) ? 'checking' : ( empty( $task['dirs'] ) ? 'queued' : 'starting' ),
			'count'  => $task['checked'] ?? $task['count'] ?? 0,
			'reused' => $task['reused'] ?? 0,
			'total'  => $task['candidate']['count'] ?? count( $task['paths'] ),
			'time'   => time(),
			'task'   => $task['id'],
		);
		$this->save( 'job', $progress );
		return $progress;
	}

	/**
	 * Resume a sorted directory listing only if its membership still matches.
	 *
	 * @param array $task  Inventory and directory cursor to update.
	 * @param float $start Worker start time in seconds.
	 */
	private function scan( array &$task, float $start ): void {
		$left = 1024;
		while ( $task['dirs'] && $left > 0 && microtime( true ) - $start < 3 ) {
			$dir   = array_pop( $task['dirs'] );
			$path  = '' === $dir ? $this->root : $this->target( $dir );
			$names = scandir( $path );
			self::check( false !== $names, 'path' );
			$stamp = hash( 'sha256', implode( "\0", $names ) );
			self::check( ! isset( $task['stamp'] ) || $task['stamp'] === $stamp, 'path' );
			$size = count( $names );
			for ( $i = $task['offset'] ?? 0; $i < $size; ++$i ) {
				if ( $left-- <= 0 || microtime( true ) - $start >= 3 ) {
					$task['dirs'][] = $dir;
					$task['stamp']  = $stamp;
					$task['offset'] = $i;
					return;
				}
				$leaf = $names[ $i ];
				$name = ( '' === $dir ? '' : $dir . '/' ) . $leaf;
				if ( '.' === $leaf || '..' === $leaf || 'wp-content/database' === $name || in_array( $name, $task['exclude'], true ) || is_link( $path . DIRECTORY_SEPARATOR . $leaf ) ) {
					continue;
				}
				$file = $this->target( $name );
				if ( is_dir( $file ) ) {
					$task['dirs'][] = $name;
				} elseif ( is_file( $file ) ) {
					$task['paths'][] = $name;
				}
			}
			unset( $task['offset'], $task['stamp'] );
		}
		self::check( $task['dirs'] || $task['paths'], 'path' );
	}

	/**
	 * Resolve a compatible signed incremental base.
	 *
	 * @param array $task Worker state identifying the parent archive.
	 */
	private function parent_item( array $task ): array {
		$base = array_column( $this->catalog(), null, 'id' )[ $task['parent'] ] ?? null;
		self::check( $base && 'database' !== $base['mode'] && ! isset( $base['origin'] ) && $task['encrypted'] === $base['encrypted'], 'invalid' );
		return $base;
	}

	/**
	 * Work on a second ZIP until its complete digest is committed.
	 *
	 * @param array $task  Archive state to update after closing the ZIP.
	 * @param float $start Worker start time in seconds.
	 */
	private function append_batch( array &$task, float $start ): void {
		$this->discard_scratch( $task['id'] );
		$slot    = 'work-' . $task['id'];
		$first   = $slot . '-a.zip';
		$current = $task['work'] ?? '';
		$next    = $first === $current ? $slot . '-b.zip' : $first;
		$work    = $this->dir . $next;
		self::check( ! is_link( $work ) && ( ! is_file( $work ) || $this->files->delete( $work ) ), 'write' );
		$reserve = 1048576;
		if ( isset( $task['work'] ) || '' !== $task['parent'] ) {
			if ( isset( $task['work'] ) ) {
				$source = $this->dir . $task['work'];
				$digest = $task['digest'];
			} else {
				$base   = $this->parent_item( $task );
				$source = $this->dir . $base['id'] . '.zip';
				$digest = $base['sha256'];
			}
			self::check( is_file( $source ) && ! is_link( $source ), 'path' );
			$reserve += filesize( $source );
			self::check( disk_free_space( $this->dir ) > 2 * $reserve, 'space' );
			self::check( $this->files->copy( $source, $work, false, 0600 ) && hash_equals( $digest, hash_file( 'sha256', $work ) ), 'invalid' );
		}
		$zip = new ZipArchive();
		self::check( true === $zip->open( $work, ZipArchive::CREATE ), 'write' );
		if ( $task['encrypted'] ) {
			self::check( $zip->setPassword( $this->password ), 'key' );
		}
		$limit = min( count( $task['paths'] ), $task['count'] + 256 );
		$bytes = 0;
		do {
			$relative = $task['paths'][ $task['count'] ];
			$path     = $this->target( $relative );
			$name     = 'site/' . $relative;
			self::check( is_file( $path ) && is_readable( $path ), 'path' );
			$hash = hash_file( 'sha256', $path );
			self::check( false !== $hash, 'write' );
			if ( false !== $zip->locateName( $name ) && $hash === $zip->getCommentName( $name ) ) {
				++$task['reused'];
			} else {
				if ( false !== $zip->locateName( $name ) ) {
					self::check( $zip->deleteName( $name ), 'write' );
				}
				$bytes += filesize( $path );
				self::check( disk_free_space( $this->dir ) > $bytes + $reserve, 'space' );
				self::check( $zip->addFile( $path, $name ) && $zip->setCommentName( $name, $hash ), 'write' );
				if ( $task['encrypted'] ) {
					self::check( $zip->setEncryptionName( $name, ZipArchive::EM_AES_256, $this->password ), 'key' );
				}
			}
			++$task['count'];
		} while ( $task['count'] < $limit && $bytes < 67108864 && microtime( true ) - $start < 3 );
		self::check( $zip->close(), 'write' );
		$task['work']   = $next;
		$task['digest'] = hash_file( 'sha256', $work );
		self::check( false !== $task['digest'], 'write' );
	}

	/**
	 * Finish retention and cleanup even after termination just after publication.
	 *
	 * @param array $task Worker state with the retention policy.
	 * @param array $item Published archive metadata.
	 */
	private function finish( array $task, array $item ): array {
		$this->retain( $item, $task['keep'] );
		$this->record(
			array(
				'state'  => 'done',
				'action' => $item['kind'],
				'time'   => time(),
				'id'     => $item['id'],
			)
		);
		$this->clear_queue();
		return $item;
	}

	/**
	 * Rotate only verified scheduled points of the same profile.
	 *
	 * @param array $item Newly published archive metadata.
	 * @param int   $keep Number of scheduled archives to retain.
	 */
	private function retain( array $item, int $keep ): void {
		if ( 'scheduled' === $item['kind'] && $keep > 0 ) {
			$scheduled = array_filter( $this->catalog(), fn( $row ) => 'scheduled' === $row['kind'] && ( $row['profile'] ?? '' ) === $item['profile'] && $row['id'] !== $item['id'] );
			foreach ( array_slice( $scheduled, $keep - 1 ) as $old ) {
				$this->remove( $old['id'] );
			}
		}
	}

	/**
	 * Clean up temporary files left by libzip after an interrupted close.
	 *
	 * @param string $id Archive identifier used to scope temporary filenames.
	 */
	private function discard_scratch( string $id ): void {
		foreach ( array( 'work-' . $id . '-a.zip.', 'work-' . $id . '-b.zip.', $id . '.part.' ) as $prefix ) {
			foreach ( glob( $this->dir . $prefix . '*' ) as $path ) {
				if ( preg_match( '/^(?:[A-Za-z0-9]{6}|[A-Fa-f0-9]{8})$/D', substr( basename( $path ), strlen( $prefix ) ) ) ) {
					self::check( ! is_link( $path ) && $this->files->delete( $path ), 'write' );
				}
			}
		}
	}

	/**
	 * Remove only the private working files belonging to this queue.
	 *
	 * @return void
	 */
	private function clear_queue(): void {
		$queue = $this->dir . 'queue';
		if ( is_file( $queue ) ) {
			self::check( ! is_link( $queue ), 'path' );
			$task = json_decode( $this->files->get_contents( $queue ), true, 512, JSON_THROW_ON_ERROR );
			$mac  = $task['mac'] ?? '';
			unset( $task['mac'] );
			self::check( is_string( $mac ) && hash_equals( $mac, hash_hmac( 'sha256', $this->encode( $task ), $this->key ) ), 'invalid' );
			$id = $task['id'];
			self::check( preg_match( '/^[0-9]{14}-[a-f0-9]{12}$/D', $id ), 'invalid' );
			$this->discard_scratch( $id );
			foreach ( array( '-a.zip', '-b.zip' ) as $suffix ) {
				$work = $this->dir . 'work-' . $id . $suffix;
				if ( is_file( $work ) ) {
					self::check( ! is_link( $work ) && $this->files->delete( $work ), 'write' );
				}
			}
			$candidate = $this->dir . $id . '.zip';
			if ( ! is_file( $this->dir . $id . '.json' ) && is_file( $candidate ) ) {
				self::check( ! is_link( $candidate ) && $this->files->delete( $candidate ), 'write' );
			}
			foreach ( glob( $this->dir . $id . '.*' ) as $path ) {
				if ( preg_match( '/^\.(?:part|[a-zA-Z0-9_]+\.rows)$/D', substr( basename( $path ), strlen( $id ) ) ) ) {
					self::check( ! is_link( $path ) && $this->files->delete( $path ), 'write' );
				}
			}
		}
		foreach ( glob( $this->dir . 'page-*.cache*' ) as $page ) {
			if ( preg_match( '/^page-[a-f0-9]{64}\.cache(\.tmp)?$/D', basename( $page ) ) ) {
				self::check( ! is_link( $page ) && $this->files->delete( $page ), 'write' );
			}
		}
		foreach ( array( 'queue', 'working.zip', 'batch.0', 'batch.1', 'batch.0.tmp', 'batch.1.tmp' ) as $name ) {
			$path = $this->dir . $name;
			if ( is_file( $path ) ) {
				self::check( $this->files->delete( $path ), 'write' );
			}
		}
	}

	/**
	 * Build and verify a local recovery point.
	 *
	 * @param string $mode Snapshot scope.
	 * @param array  $exclude Excluded relative paths.
	 * @param array  $tables Selected tables.
	 * @param string $kind Creation reason.
	 * @param array  $task Optional completed file checkpoint.
	 * @param string $profile Retention scope.
	 * @return array
	 */
	private function build( string $mode, array $exclude, array $tables, string $kind, array $task = array(), string $profile = '' ): array {
		self::check( in_array( $mode, array( 'full', 'files', 'database' ), true ), 'mode' );
		$id            = $task['id'] ?? ( gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 6 ) ) );
		$base          = $this->dir . $id;
		$zip           = new ZipArchive();
		$temp          = array();
		$count         = 0;
		$bytes         = 0;
		$reused_tables = 0;
		$allowed       = array();
		if ( 'files' !== $mode ) {
			self::check( null !== $this->db, 'database' );
			$allowed = $this->db->tables();
			self::check( $allowed && ! array_diff( $tables, $allowed ), 'schema' );
		}
		$selected = array_unique( $tables ? $tables : $allowed );
		$add      = function ( $path, $name ) use ( $zip, &$count, &$bytes, &$reused_tables ) {
			self::check( is_readable( $path ), 'path' );
			$bytes += filesize( $path );
			self::check( disk_free_space( $this->dir ) > $bytes + 1048576, 'space' );
			$hash = hash_file( 'sha256', $path );
			if ( str_starts_with( $name, 'rows/' ) && false !== $zip->locateName( $name ) ) {
				if ( $hash && $hash === $zip->getCommentName( $name ) ) {
					++$reused_tables;
					++$count;
					return;
				}
				self::check( $zip->deleteName( $name ), 'write' );
			}
			self::check( $hash && $zip->addFile( $path, $name ) && $zip->setCommentName( $name, $hash ), 'write' );
			if ( '' !== $this->password ) {
				self::check( $zip->setEncryptionName( $name, ZipArchive::EM_AES_256, $this->password ), 'key' );
			}
			++$count;
			if ( 1 === $count % 50 ) {
				$this->save(
					'job',
					array(
						'state' => 'building',
						'count' => $count,
						'bytes' => $bytes,
						'time'  => time(),
					)
				);
			}
		};
		try {
			if ( $task ) {
				$source = $this->dir . $task['work'];
				self::check( ! is_link( $source ) && is_file( $source ) && hash_equals( $task['digest'], hash_file( 'sha256', $source ) ), 'invalid' );
				self::check( disk_free_space( $this->dir ) > 2 * filesize( $source ), 'space' );
				self::check( $this->files->copy( $source, $base . '.part', true, 0600 ), 'write' );
				self::check( true === $zip->open( $base . '.part' ), 'write' );
				if ( $task['encrypted'] ) {
					self::check( $zip->setPassword( $this->password ), 'key' );
				}
				$keep  = array_fill_keys( $task['paths'], true );
				$count = count( $keep );
				for ( $i = $zip->count() - 1; $i >= 0; --$i ) {
					$name = $zip->getNameIndex( $i );
					if ( 'full' === $mode && str_starts_with( $name, 'rows/' ) && in_array( substr( $name, 5 ), $selected, true ) ) {
						continue;
					}
					if ( ! str_starts_with( $name, 'site/' ) || ! isset( $keep[ substr( $name, 5 ) ] ) ) {
						self::check( $zip->deleteIndex( $i ), 'write' );
					}
				}
			} else {
				self::check( true === $zip->open( $base . '.part', ZipArchive::CREATE | ZipArchive::EXCL ), 'write' );
			}
			if ( 'files' !== $mode ) {
				$this->db->snapshot(
					function () use ( $selected, &$temp, $base, $add, $task ) {
						$cache = function ( string $slot, ?array $value = null ) use ( $base ) {
							$path = $this->dir . 'page-' . $slot . '.cache';
							$key  = hash_hmac( 'sha256', 'export:' . $base . ':' . $slot, $this->key, true );
							self::check( ! is_link( $path ) && ! is_link( $path . '.tmp' ), 'path' );
							if ( null === $value ) {
								if ( ! is_file( $path ) ) {
									return null;
								}
								self::check( filesize( $path ) <= 10485760, 'invalid' );
								$data = $this->files->get_contents( $path );
								$size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
								self::check( strlen( $data ) > $size + SODIUM_CRYPTO_SECRETBOX_MACBYTES, 'invalid' );
								$plain = sodium_crypto_secretbox_open( substr( $data, $size ), substr( $data, 0, $size ), $key );
								self::check( false !== $plain, 'invalid' );
								return json_decode( $plain, true, 512, JSON_THROW_ON_ERROR );
							}
							$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
							$data  = $nonce . sodium_crypto_secretbox( $this->encode( $value ), $nonce, $key );
							self::check( $this->files->put_contents( $path . '.tmp', $data, 0600 ) && $this->files->move( $path . '.tmp', $path, true ), 'write' );
							return null;
						};
						foreach ( $selected as $name ) {
							$path   = $base . '.' . $name . '.rows';
							$temp[] = $path;
							if ( $task && is_file( $path ) ) {
								self::check( ! is_link( $path ) && $this->files->delete( $path ), 'write' );
							}
							$this->db->dump( $name, $path, $task ? $cache : null );
							$add( $path, 'rows/' . $name );
						}
					}
				);
			}
			if ( 'database' !== $mode && ! $task ) {
				foreach ( $this->inventory( $exclude ) as $relative ) {
					$add( $this->target( $relative ), 'site/' . $relative );
				}
			}
			if ( $this->db instanceof Database ) {
				$metadata = array(
					'format'    => 1,
					'mode'      => $mode,
					'network'   => is_multisite(),
					'wordpress' => get_bloginfo( 'version' ),
					'stage'     => defined( 'DUSK_BACKUP_STAGE' ) && DUSK_BACKUP_STAGE,
					'baseline'  => get_option( 'dusk_backup_stage_source', '' ),
					'origin'    => $this->db->origin(),
					'encrypted' => '' !== $this->password,
				);
				self::check( $zip->setArchiveComment( wp_json_encode( $metadata ) ), 'write' );
			}
			self::check( $count > 0 && $zip->close() && $this->files->move( $base . '.part', $base . '.zip' ), 'write' );
			$this->save(
				'job',
				array(
					'state' => 'checking',
					'count' => $count,
					'bytes' => $bytes,
					'time'  => time(),
				)
			);
			$item = array(
				'id'            => $id,
				'mode'          => $mode,
				'kind'          => $kind,
				'profile'       => $profile,
				'network'       => defined( 'ABSPATH' ) && is_multisite(),
				'parent'        => $task['parent'] ?? '',
				'reused'        => $task['reused'] ?? 0,
				'reused_tables' => $reused_tables,
				'count'         => $count,
				'format'        => 1,
				'time'          => time(),
				'encrypted'     => '' !== $this->password,
				'size'          => filesize( $base . '.zip' ),
				'sha256'        => hash_file( 'sha256', $base . '.zip' ),
			);
			if ( $task ) {
				$prepared = true;
				return $item;
			}
			$this->open( $item )->close();
			$this->save( $id . '.json', $item + array( 'mac' => hash_hmac( 'sha256', $this->encode( $item ), $this->key ) ) );
			return $item;
		} finally {
			unset( $add, $zip );
			if ( empty( $prepared ) && ! is_file( $base . '.json' ) ) {
				$temp[] = $base . '.zip';
			}
			foreach ( array_merge( $temp, array( $base . '.part' ) ) as $path ) {
				if ( is_file( $path ) ) {
					$this->files->delete( $path );
				}
			}
		}
	}

	/**
	 * Authenticate the immutable replay instructions before allowing new writes.
	 *
	 * @return array|null
	 */
	private function intent(): ?array {
		$path = $this->dir . 'restore.intent';
		clearstatcache( true, $path );
		self::check( ! is_link( $path ), 'interrupted' );
		if ( ! file_exists( $path ) ) {
			return null;
		}
		$data = json_decode( $this->files->get_contents( $path ), true );
		self::check( is_string( $data['mac'] ?? null ), 'interrupted' );
		$mac = $data['mac'];
		unset( $data['mac'] );
		self::check( hash_equals( hash_hmac( 'sha256', 'restore:' . $this->encode( $data ), $this->key ), $mac ) && hash( 'sha256', $this->root ) === $data['root'], 'interrupted' );
		return $data;
	}

	/**
	 * Execute a single operation under an exclusive lock.
	 *
	 * @param string $action Operation name.
	 * @param array  $args Operation parameters.
	 * @throws \Throwable When validation or execution fails.
	 */
	public function run( string $action, array $args = array() ): array {
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		try {
			self::check( ! is_file( $this->dir . 'queue' ) || 'verify' === $action, 'busy' );
			$intent = $this->intent();
			if ( 'promote-data' === $action ) {
				self::check( ! $intent && defined( 'WP_CLI' ) && WP_CLI && Plugin::allowed() && ! is_multisite() && ! defined( 'DUSK_BACKUP_STAGE' ), 'stage' );
				$item = array_column( $this->catalog(), null, 'id' )[ $args['id'] ?? '' ] ?? null;
				self::check( ! empty( $item['stage'] ) && self::digest() === $item['sha256'] && 'files' !== $item['mode'], 'stage' );
				$base = array_column( $this->catalog(), null, 'sha256' )[ $item['baseline'] ] ?? null;
				self::check( $base && ! isset( $base['origin'] ) && 'full' === $base['mode'], 'stage' );
				$keys  = isset( $args['options'] ) ? array_unique( explode( ',', (string) $args['options'] ) ) : array();
				$posts = isset( $args['posts'] ) ? array_unique( explode( ',', (string) $args['posts'] ) ) : array();
				self::check( $keys || $posts, 'stage' );
				$before = $this->settings( $this->open( $base ), $keys, $posts );
				$after  = $this->settings( $this->open( $item ), $keys, $posts );
				self::check( $this->db instanceof Database, 'database' );
				$preview = ! empty( $args['preview'] );
				$safety  = $preview ? null : $this->build( 'database', array(), array(), 'safety' );
				$this->db->promote( $before, $after, $preview );
				return array(
					'before' => $before,
					'after'  => $after,
					'safety' => $safety['id'] ?? null,
				);
			}
			if ( 'compare' === $action ) {
				self::check( ! $intent, 'interrupted' );
				$catalog = array_column( $this->catalog(), null, 'id' );
				$before  = $catalog[ $args['parent'] ?? '' ] ?? null;
				$after   = $catalog[ $args['id'] ?? '' ] ?? null;
				self::check( $before && $after && $before['id'] !== $after['id'] && $before['mode'] === $after['mode'] && ( $before['network'] ?? false ) === ( $after['network'] ?? false ), 'invalid' );
				$offset = filter_var( $args['offset'] ?? 0, FILTER_VALIDATE_INT );
				self::check( false !== $offset && $offset >= 0, 'invalid' );
				$previous = $this->open( $before );
				try {
					$current = $this->open( $after );
					try {
						return Changes::compare( $previous, $current, $offset );
					} finally {
						$current->close();
					}
				} finally {
					$previous->close();
				}
			}
			if ( $intent && 'verify' !== $action ) {
				self::check( 'restore' === $action && ( $args['id'] ?? '' ) === $intent['id'] && ( $args['mode'] ?? '' ) === $intent['mode'] && ! empty( $args['resume'] ), 'interrupted' );
			} else {
				self::check( empty( $args['resume'] ), 'interrupted' );
			}
			self::check( in_array( $action, array( 'create', 'scheduled', 'delete', 'restore', 'verify' ), true ), 'mode' );
			if ( empty( $args['preview'] ) ) {
				$this->save(
					'job',
					array(
						'state' => 'starting',
						'time'  => time(),
					)
				);
			}
			if ( in_array( $action, array( 'create', 'scheduled' ), true ) ) {
				$item = $this->build( $args['mode'] ?? 'full', $args['exclude'] ?? array(), $args['tables'] ?? array(), $action, array(), $args['profile'] ?? '' );
				$this->retain( $item, (int) ( $args['keep'] ?? 0 ) );
			} else {
				$item = array_column( $this->catalog(), null, 'id' )[ $args['id'] ?? '' ] ?? null;
				self::check( null !== $item, 'invalid' );
				if ( 'delete' === $action ) {
					$this->remove( $item['id'] );
				} else {
					self::check( in_array( $action, array( 'verify', 'restore' ), true ), 'mode' );
					$zip = $this->open( $item );
					if ( 'restore' === $action ) {
						self::check( ! defined( 'ABSPATH' ) || is_multisite() === ( $item['network'] ?? false ), 'network' );
						$scope = $args['mode'] ?? $item['mode'];
						if ( ! empty( $item['network'] ) && isset( $item['origin'] ) ) {
							self::check( 'full' === $scope && defined( 'WP_CLI' ) && WP_CLI && Plugin::allowed(), 'network' );
						}
						self::check( $scope === $item['mode'] || ( 'full' === $item['mode'] && in_array( $scope, array( 'database', 'files' ), true ) ), 'mode' );
						self::check( ! isset( $item['origin'] ) || $this->db instanceof Database, 'origin' );
						$migration = isset( $item['origin'] ) ? new Migration( $item['origin'], $this->db->origin() ) : null;
						$selection = $intent['selection'] ?? array();
						if ( ! empty( $item['stage'] ) || ! empty( $args['promotion'] ) ) {
							self::check( ! empty( $item['stage'] ) && ! empty( $args['promotion'] ) && 'files' === $scope && defined( 'WP_CLI' ) && WP_CLI && Plugin::allowed() && ! is_multisite(), 'stage' );
							self::check( ( ! defined( 'DUSK_BACKUP_STAGE' ) || ! DUSK_BACKUP_STAGE ) && self::digest() === $item['sha256'], 'stage' );
							if ( ! $intent ) {
								$selection = $this->promotion( $zip, $item, $args );
							}
							self::check( ! empty( $selection ), 'stage' );
							if ( ! empty( $args['preview'] ) ) {
								return array( 'files' => $selection );
							}
						}
						if ( ! $intent ) {
							$safety        = $this->build( $scope, array(), array(), 'safety' );
							$intent        = array(
								'id'        => $item['id'],
								'mode'      => $scope,
								'safety'    => $safety['id'],
								'selection' => $selection,
								'root'      => hash( 'sha256', $this->root ),
							);
							$intent['mac'] = hash_hmac( 'sha256', 'restore:' . $this->encode( $intent ), $this->key );
							$this->save( 'restore.intent', $intent );
							self::check( $this->intent() === array_diff_key( $intent, array( 'mac' => true ) ), 'interrupted' );
						} else {
							$copy = array_column( $this->catalog(), null, 'id' )[ $intent['safety'] ] ?? null;
							self::check( 'safety' === ( $copy['kind'] ?? '' ), 'interrupted' );
							$this->open( $copy )->close();
						}
						$this->save(
							'job',
							array(
								'state'  => 'restoring',
								'time'   => time(),
								'safety' => $intent['safety'],
							)
						);
						$this->apply( $zip, $scope, $migration, $selection );
						self::check( $this->files->delete( $this->dir . 'restore.intent' ), 'write' );
					}
					$zip->close();
				}
			}
			$this->record(
				array(
					'state'  => 'done',
					'action' => $action,
					'time'   => time(),
					'id'     => $item['id'],
				)
			);
			return $item;
		} catch ( \Throwable $error ) {
			if ( 'compare' === $action || ! empty( $args['preview'] ) ) {
				throw $error;
			}
			$this->record(
				array(
					'state'  => 'error',
					'action' => in_array( $action, array( 'create', 'scheduled', 'delete', 'restore', 'verify' ), true ) ? $action : 'error',
					'time'   => time(),
					'id'     => $item['id'] ?? '',
				)
			);
			throw $error;
		} finally {
			$lock->flock( LOCK_UN );
		}
	}

	/**
	 * Read explicitly selected scalar settings without unserializing input.
	 *
	 * @param ZipArchive $zip Verified ZIP.
	 * @param array      $keys Option names.
	 * @param array      $posts Selected existing post IDs.
	 * @return array
	 */
	private function settings( ZipArchive $zip, array $keys, array $posts ): array {
		self::check( ! array_diff( $keys, array( 'blogname', 'blogdescription', 'posts_per_page', 'rss_use_excerpt', 'posts_per_rss' ) ), 'stage' );
		$meta   = json_decode( $zip->getArchiveComment(), true );
		$stream = $zip->getStream( 'rows/' . $meta['origin']['prefix'] . 'options' );
		self::check( (bool) $stream, 'schema' );
		Schema::read( $stream );
		$result = array();
		while ( ! feof( $stream ) ) {
			$line = fgets( $stream );
			if ( false === $line ) {
				break;
			}
			$row  = json_decode( $line, true, 512, JSON_THROW_ON_ERROR );
			$name = sodium_base642bin( $row['option_name'], SODIUM_BASE64_VARIANT_ORIGINAL );
			if ( in_array( $name, $keys, true ) ) {
				$value = sodium_base642bin( $row['option_value'], SODIUM_BASE64_VARIANT_ORIGINAL );
				self::check( strlen( $value ) <= 1024 && ! is_serialized( $value ) && sanitize_text_field( $value ) === $value, 'stage' );
				if ( ! in_array( $name, array( 'blogname', 'blogdescription' ), true ) ) {
					self::check( 'rss_use_excerpt' === $name ? in_array( $value, array( '0', '1' ), true ) : (bool) preg_match( '/^[1-9][0-9]{0,3}$/D', $value ), 'stage' );
				}
				$result[ $name ] = $value;
			}
		}
		self::check( ! array_diff( $keys, array_keys( $result ) ) && feof( $stream ), 'schema' );
		if ( $posts ) {
			foreach ( $posts as $id ) {
				self::check( (string) (int) $id === $id && (int) $id > 0 && current_user_can( 'edit_post', (int) $id ), 'stage' );
			}
			$stream = $zip->getStream( 'rows/' . $meta['origin']['prefix'] . 'posts' );
			self::check( (bool) $stream && $this->db instanceof Database, 'schema' );
			Schema::read( $stream );
			$map = new Migration( $meta['origin'], $this->db->origin() );
			while ( ! feof( $stream ) ) {
				$line = fgets( $stream );
				if ( false === $line ) {
					break;
				}
				$row = json_decode( $line, true, 512, JSON_THROW_ON_ERROR );
				$id  = sodium_base642bin( $row['ID'], SODIUM_BASE64_VARIANT_ORIGINAL );
				if ( in_array( $id, $posts, true ) ) {
					$record = array();
					foreach ( array( 'post_type', 'post_status', 'post_name', 'post_author', 'post_parent', 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
						$record[ $field ] = $map->rewrite( sodium_base642bin( $row[ $field ], SODIUM_BASE64_VARIANT_ORIGINAL ) );
					}
					self::check( in_array( $record['post_type'], array( 'post', 'page' ), true ) && '' === $row['post_password'] && ! isset( $result[ 'post:' . $id ] ), 'stage' );
					$result[ 'post:' . $id ] = $record;
				}
			}
			self::check( feof( $stream ) && count( $result ) === count( $keys ) + count( $posts ), 'schema' );
		}
		unset( $stream );
		$zip->close();
		return $result;
	}

	/**
	 * Require a three-way match against the original local snapshot.
	 *
	 * @param ZipArchive $zip Approved staging export.
	 * @param array      $item Catalog entry.
	 * @param array      $args Explicit relative paths.
	 * @return array
	 */
	private function promotion( ZipArchive $zip, array $item, array $args ): array {
		$base = array_column( $this->catalog(), null, 'sha256' )[ $item['baseline'] ] ?? null;
		self::check( $base && ! isset( $base['origin'] ) && 'full' === $base['mode'], 'stage' );
		$original  = $this->open( $base );
		$selection = array();
		foreach ( array_unique( explode( ',', (string) ( $args['paths'] ?? '' ) ) ) as $path ) {
			self::check( preg_match( '~^wp-content/(themes|plugins)/[a-zA-Z0-9_-]+/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.(?:css|js|json|html|png|jpg|webp|woff2)$~D', $path ), 'path' );
			$member = 'site/' . $path;
			$target = $this->target( $path );
			$before = false === $original->locateName( $member ) ? false : $original->getCommentName( $member );
			$after  = $zip->getCommentName( $member );
			self::check( $after && $before !== $after && ! preg_match( '/\.(?:php\d*|phtml|phar|cgi|shtml)\./i', $path ), 'conflict' );
			if ( false === $before ) {
				self::check( ! empty( $args['add'] ) && ! file_exists( $target ) && is_dir( dirname( $target ) ), 'conflict' );
			} else {
				self::check( is_file( $target ) && hash_file( 'sha256', $target ) === $before, 'conflict' );
			}
			$selection[ $path ] = array(
				'before' => $before,
				'after'  => $after,
			);
		}
		$original->close();
		return $selection;
	}

	/**
	 * Remove an authenticated archive and its catalog entry.
	 *
	 * @param string $id Recovery point ID.
	 * @return void
	 */
	private function remove( string $id ): void {
		self::check( $this->files->delete( $this->dir . $id . '.zip' ) && $this->files->delete( $this->dir . $id . '.json' ), 'write' );
	}

	/**
	 * Create missing parents within the validated site tree.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	private function ensure_directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			$this->ensure_directory( dirname( $dir ) );
			self::check( $this->files->mkdir( $dir, 0755 ), 'write' );
		}
	}

	/**
	 * Revert installed files on recoverable errors.
	 *
	 * @param ZipArchive     $zip Verified archive.
	 * @param string         $scope Restore scope.
	 * @param Migration|null $migration Optional target mapping.
	 * @param array          $selection Approved staging members.
	 * @return void
	 * @throws \Throwable When validation or execution fails.
	 */
	private function apply( ZipArchive $zip, string $scope, ?Migration $migration, array $selection ): void {
		$undo   = array();
		$prefix = 'restore-' . $this->intent()['safety'] . '-';
		try {
			$this->install( $zip, $scope, $migration, $undo, $prefix, $selection );
		} catch ( \Throwable $failure ) {
			$complete = true;
			foreach ( array_reverse( $undo, true ) as $path => $original ) {
				if ( is_file( $path ) && ! $this->files->delete( $path ) ) {
					$complete = false;
					continue;
				}
				if ( $original && ! $this->files->move( $original, $path ) ) {
					$complete = false;
				}
			}
			self::check( $complete, 'rollback' );
			throw $failure;
		}
		foreach ( new \DirectoryIterator( $this->dir ) as $entry ) {
			if ( str_starts_with( $entry->getFilename(), $prefix ) && preg_match( '/^[a-f0-9]{32}\.tmp(?:\.previous)?$/D', substr( $entry->getFilename(), strlen( $prefix ) ) ) ) {
				self::check( $this->files->delete( $entry->getPathname() ), 'write' );
			}
		}
	}

	/**
	 * Replace files and apply the database transaction.
	 *
	 * @param ZipArchive     $zip Verified archive.
	 * @param string         $scope Restore scope.
	 * @param Migration|null $migration Optional target mapping.
	 * @param array          $undo Rollback file list.
	 * @param string         $prefix Private replay file prefix.
	 * @param array          $selection Approved staging members.
	 * @return void
	 */
	private function install( ZipArchive $zip, string $scope, ?Migration $migration, array &$undo, string $prefix, array $selection ): void {
		$streams = array();
		$entries = $zip->count();
		for ( $i = 0; $i < $entries; ++$i ) {
			$name = $zip->getNameIndex( $i );
			if ( str_starts_with( $name, 'rows/' ) ) {
				if ( 'files' !== $scope ) {
					$table = substr( $name, 5 );
					$streams[ $migration ? $migration->table( $table ) : $table ] = $zip->getStream( $name );
				}
				continue;
			}
			if ( 'database' === $scope || ( $migration && in_array( strtolower( basename( $name ) ), array( 'wp-config.php', '.htaccess', '.user.ini', 'web.config', 'php.ini' ), true ) ) ) {
				continue;
			}
			$relative = substr( $name, 5 );
			if ( $selection && ! isset( $selection[ $relative ] ) ) {
				continue;
			}
			$path = $this->target( $relative );
			$dir  = dirname( $path );
			$this->ensure_directory( $dir );
			$device = stat( $this->dir )['dev'];
			self::check( stat( $dir )['dev'] === $device, 'write' );
			$tmp = $this->dir . $prefix . bin2hex( random_bytes( 16 ) ) . '.tmp';
			try {
				$out  = new \SplFileObject( $tmp, 'xb' );
				$in   = $zip->getStream( $name );
				$size = 0;
				while ( ! feof( $in ) ) {
					$chunk = stream_get_contents( $in, 1048576 );
					self::check( false !== $chunk && ( '' !== $chunk || feof( $in ) ) && $out->fwrite( $chunk ) === strlen( $chunk ), 'write' );
					$size += strlen( $chunk );
				}
				unset( $out, $in );
				self::check( $size === $zip->statIndex( $i )['size'] && hash_file( 'sha256', $tmp ) === $zip->getCommentIndex( $i ), 'write' );
				self::check( $this->files->chmod( $tmp, is_file( $path ) ? fileperms( $path ) & 0777 : 0640 ), 'write' );
				if ( $selection ) {
					$rule = $selection[ $relative ];
					self::check( hash_file( 'sha256', $tmp ) === $rule['after'] && ( ! file_exists( $path ) || in_array( hash_file( 'sha256', $path ), $rule, true ) ), 'conflict' );
				}
				if ( $selection && false === $rule['before'] ) {
					if ( ! file_exists( $path ) ) {
						self::check( link( $tmp, $path ), 'conflict' );
						$undo[ $path ] = null;
					}
					continue;
				}
				$previous = null;
				if ( is_file( $path ) ) {
					$previous = $tmp . '.previous';
					self::check( $this->files->move( $path, $previous ), 'write' );
				}
				$undo[ $path ] = $previous;
				self::check( $this->files->move( $tmp, $path ), 'write' );
			} finally {
				unset( $out, $in );
				if ( is_file( $tmp ) ) {
					$this->files->delete( $tmp );
				}
			}
		}
		if ( $streams ) {
			$this->db->restore( $streams, $migration );
		}
	}
}

<?php
namespace Dusk\Backup;

use ZipArchive;

final class Vault {
	private object $files;
	private string $key;
	private string $root;
	private string $dir;

	public static function check( bool $valid, string $reason ): void {
		if ( ! $valid ) {
			if ( defined( 'ABSPATH' ) ) {
				throw new \RuntimeException( esc_html( $reason ) );
			}
			dusk_backup_offline_failure( $reason );
		}
	}

	public function __construct( string $root, string $dir, private ?Database $db = null, private string $password = '' ) {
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
		foreach ( array( $root, getenv( 'DOCUMENT_ROOT' ) ?: '', defined( 'DUSK_BACKUP_PUBLIC_ROOT' ) ? DUSK_BACKUP_PUBLIC_ROOT : '' ) as $web ) {
			if ( $web !== '' ) {
				self::check( is_dir( $web ) && stripos( $this->dir, realpath( $web ) . DIRECTORY_SEPARATOR ) !== 0, 'vault' );
			}
		}
		self::check( $password === '' || strlen( $password ) >= 16, 'key' );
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

	private function encode( array $data ): string {
		return defined( 'ABSPATH' ) ? wp_json_encode( $data, JSON_THROW_ON_ERROR ) : dusk_backup_offline_json( $data );
	}

	private function save( string $name, array $data ): void {
		$json = $this->encode( $data );
		$path = $this->dir . $name;
		self::check( $this->files->put_contents( $path . '.tmp', $json, 0600 ) && $this->files->move( $path . '.tmp', $path, true ), 'write' );
	}

	public function status(): array {
		$path = $this->dir . 'job';
		return array(
			'items'     => $this->catalog(),
			'events'    => $this->events(),
			'job'       => is_file( $path ) ? json_decode( $this->files->get_contents( $path ), true ) : null,
			'free'      => disk_free_space( $this->dir ),
			'encrypted' => $this->password !== '',
			'import'    => self::digest(),
		);
	}

	private static function digest(): string {
		$digest = defined( 'DUSK_BACKUP_IMPORT_SHA256' ) ? DUSK_BACKUP_IMPORT_SHA256 : getenv( 'DUSK_BACKUP_IMPORT_SHA256' );
		return is_string( $digest ) && preg_match( '/^[a-f0-9]{64}$/D', $digest ) ? $digest : '';
	}

	public function receive( int $user, int $offset, int $total, string $chunk ): array {
		$digest = self::digest();
		$length = strlen( $chunk );
		self::check( $user > 0 && '' !== $digest && $offset >= 0 && $length > 0 && $length <= 2097152 && $total >= $offset + $length, 'origin' );
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		$path = $this->dir . 'transfer-' . $user . '.part';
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
			new Migration( $meta['origin'], $this->db->origin() );
			$free = disk_free_space( $this->dir );
			$count = $zip->numFiles;
			self::check( $count > 0, 'invalid' );
			for ( $i = 0; $i < $count; ++$i ) {
				$entry = $zip->statIndex( $i );
				$free -= $entry['size'];
				self::check( $free > 1048576 && $zip->locateName( $entry['name'] ) === $i, 'space' );
			}
			$zip->close();
			$id = gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 6 ) );
			$base = $this->dir . $id;
			$item = array(
				'id' => $id, 'time' => time(), 'format' => 1, 'mode' => $meta['mode'],
				'origin' => $meta['origin'], 'sha256' => $digest, 'kind' => 'imported',
				'size' => $total, 'count' => $count, 'encrypted' => (bool) $meta['encrypted'],
			);
			self::check( $this->files->move( $path, $base . '.zip' ), 'write' );
			$this->open( $item )->close();
			$this->save( $id . '.json', $item + array( 'mac' => hash_hmac( 'sha256', $this->encode( $item ), $this->key ) ) );
			$this->record( array( 'state' => 'done', 'action' => 'imported', 'time' => time(), 'id' => $id ) );
			return array( 'offset' => $next, 'id' => $id );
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

	private function events(): array {
		$path = $this->dir . 'events';
		return is_file( $path ) ? ( json_decode( $this->files->get_contents( $path ), true ) ?: array() ) : array();
	}

	private function record( array $event ): void {
		$this->save( 'job', $event );
		$this->save( 'events', array_slice( array_merge( array( $event ), $this->events() ), 0, 100 ) );
	}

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

	private function target( string $name ): string {
		self::check( $name !== '' && ! preg_match( '~[\\\\:\x00-\x1f]~', $name ), 'path' );
		$path = $this->root;
		foreach ( explode( '/', $name ) as $part ) {
			self::check( $part !== '' && rtrim( $part, ' .' ) === $part, 'path' );
			$path .= $part;
			self::check( ! is_link( $path ), 'path' );
			if ( file_exists( $path ) ) {
				self::check( stripos( (string) realpath( $path ), $this->root ) === 0, 'path' );
			}
			$path .= DIRECTORY_SEPARATOR;
		}
		return substr( $path, 0, -1 );
	}

	private function open( array $item ): ZipArchive {
		$path = $this->dir . $item['id'] . '.zip';
		self::check(
			$item['format'] === 1 && is_file( $path ) && ! is_link( $path )
			&& hash_equals( $item['sha256'], hash_file( 'sha256', $path ) ),
			'invalid'
		);
		$zip = new ZipArchive();
		self::check( true === $zip->open( $path, ZipArchive::RDONLY ), 'invalid' );
		if ( $item['encrypted'] ) {
			self::check( $this->password !== '' && $zip->setPassword( $this->password ), 'key' );
		}
		for ( $i = 0; $i < $zip->numFiles; ++$i ) {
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
		return $zip;
	}

	private function build( string $mode, array $exclude, array $tables, string $kind ): array {
		self::check( in_array( $mode, array( 'full', 'files', 'database' ), true ), 'mode' );
		$id    = gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 6 ) );
		$base  = $this->dir . $id;
		$zip   = new ZipArchive();
		$temp  = array();
		$count = $bytes = 0;
		$add   = function ( $path, $name ) use ( $zip, &$count, &$bytes ) {
			$bytes += filesize( $path );
			self::check( disk_free_space( $this->dir ) > $bytes + 1048576, 'space' );
			$hash = hash_file( 'sha256', $path );
			self::check( $hash && $zip->addFile( $path, $name ) && $zip->setCommentName( $name, $hash ), 'write' );
			if ( $this->password !== '' ) {
				self::check( $zip->setEncryptionName( $name, ZipArchive::EM_AES_256, $this->password ), 'key' );
			}
			if ( ++$count % 50 === 1 ) {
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
			self::check( true === $zip->open( $base . '.part', ZipArchive::CREATE | ZipArchive::EXCL ), 'write' );
			if ( $mode !== 'files' ) {
				self::check( $this->db !== null, 'database' );
				$allowed = $this->db->tables();
				self::check( $allowed && ! array_diff( $tables, $allowed ), 'schema' );
				$this->db->snapshot(
					function () use ( $tables, $allowed, &$temp, $base, $add ) {
						foreach ( array_unique( $tables ? $tables : $allowed ) as $name ) {
							$path   = $base . '.' . $name . '.rows';
							$temp[] = $path;
							$this->db->dump( $name, $path );
							$add( $path, 'rows/' . $name );
						}
					}
				);
			}
			if ( $mode !== 'database' ) {
				$tree   = new \RecursiveDirectoryIterator( $this->root, \FilesystemIterator::SKIP_DOTS );
				$filter = new \RecursiveCallbackFilterIterator(
					$tree,
					function ( $file ) use ( $exclude ) {
						$name = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $this->root ) ) );
						if ( $file->isLink() || in_array( $name, $exclude, true ) || $name === 'wp-content/database' ) {
							return false;
						}
						$this->target( $name );
						return $file->isDir() || $file->isFile();
					}
				);
				foreach ( new \RecursiveIteratorIterator( $filter ) as $file ) {
					$add( $file->getPathname(), 'site/' . str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $this->root ) ) ) );
				}
			}
			if ( $this->db ) {
				$metadata = array( 'format' => 1, 'mode' => $mode, 'origin' => $this->db->origin(), 'encrypted' => '' !== $this->password );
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
			$item = compact( 'id', 'mode', 'kind', 'count' ) + array(
				'format'    => 1,
				'time'      => time(),
				'encrypted' => $this->password !== '',
				'size'      => filesize( $base . '.zip' ),
				'sha256'    => hash_file( 'sha256', $base . '.zip' ),
			);
			$this->open( $item )->close();
			$this->save( $id . '.json', $item + array( 'mac' => hash_hmac( 'sha256', $this->encode( $item ), $this->key ) ) );
			return $item;
		} finally {
			unset( $add, $zip );
			if ( ! is_file( $base . '.json' ) ) {
				$temp[] = $base . '.zip';
			}
			foreach ( array_merge( $temp, array( $base . '.part' ) ) as $path ) {
				if ( is_file( $path ) ) {
					$this->files->delete( $path );
				}
			}
		}
	}

	public function run( string $action, array $args = array() ): array {
		$lock = new \SplFileObject( $this->dir . 'lock', 'c' );
		self::check( $lock->flock( LOCK_EX | LOCK_NB ), 'busy' );
		try {
			self::check( in_array( $action, array( 'create', 'scheduled', 'delete', 'restore', 'verify' ), true ), 'mode' );
			$this->save(
				'job',
				array(
					'state' => 'starting',
					'time'  => time(),
				)
			);
			if ( in_array( $action, array( 'create', 'scheduled' ), true ) ) {
				$item = $this->build( $args['mode'] ?? 'full', $args['exclude'] ?? array(), $args['tables'] ?? array(), $action );
				if ( $action === 'scheduled' && ( $args['keep'] ?? 0 ) > 0 ) {
					$scheduled = array_filter( $this->catalog(), fn( $row ) => $row['kind'] === 'scheduled' && $row['id'] !== $item['id'] );
					foreach ( array_slice( $scheduled, $args['keep'] - 1 ) as $old ) {
						$this->remove( $old['id'] );
					}
				}
			} else {
				$item = array_column( $this->catalog(), null, 'id' )[ $args['id'] ?? '' ] ?? null;
				self::check( $item !== null, 'invalid' );
				if ( $action === 'delete' ) {
					$this->remove( $item['id'] );
				} else {
					self::check( in_array( $action, array( 'verify', 'restore' ), true ), 'mode' );
					$zip = $this->open( $item );
					if ( $action === 'restore' ) {
						$scope = $args['mode'] ?? $item['mode'];
						self::check( $scope === $item['mode'] || ( $item['mode'] === 'full' && in_array( $scope, array( 'database', 'files' ), true ) ), 'mode' );
						$safety = $this->build( $scope, array(), array(), 'safety' );
						$this->save(
							'job',
							array(
								'state'  => 'restoring',
								'time'   => time(),
								'safety' => $safety['id'],
							)
						);
						$migration = isset( $item['origin'] ) ? new Migration( $item['origin'], $this->db->origin() ) : null;
						$this->apply( $zip, $scope, $migration );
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

	private function remove( string $id ): void {
		self::check( $this->files->delete( $this->dir . $id . '.zip' ) && $this->files->delete( $this->dir . $id . '.json' ), 'write' );
	}

	private function ensure_directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			$this->ensure_directory( dirname( $dir ) );
			self::check( $this->files->mkdir( $dir, 0755 ), 'write' );
		}
	}

	private function apply( ZipArchive $zip, string $scope, ?Migration $migration = null ): void {
		$undo = array();
		try {
			$this->install( $zip, $scope, $migration, $undo );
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
		foreach ( array_filter( $undo ) as $previous ) {
			$this->files->delete( $previous );
		}
	}

	private function install( ZipArchive $zip, string $scope, ?Migration $migration, array &$undo ): void {
		$streams = array();
		for ( $i = 0; $i < $zip->numFiles; ++$i ) {
			$name = $zip->getNameIndex( $i );
			if ( str_starts_with( $name, 'rows/' ) ) {
				if ( $scope !== 'files' ) {
					$table = substr( $name, 5 );
					$streams[ $migration ? $migration->table( $table ) : $table ] = $zip->getStream( $name );
				}
				continue;
			}
			if ( 'database' === $scope || ( $migration && in_array( strtolower( basename( $name ) ), array( 'wp-config.php', '.htaccess', '.user.ini', 'web.config', 'php.ini' ), true ) ) ) {
				continue;
			}
			$path = $this->target( substr( $name, 5 ) );
			$dir  = dirname( $path );
			$this->ensure_directory( $dir );
			self::check( stat( $dir )['dev'] === stat( $this->dir )['dev'], 'write' );
			$tmp = $this->dir . 'restore-' . bin2hex( random_bytes( 16 ) ) . '.tmp';
			try {
				$out = new \SplFileObject( $tmp, 'xb' );
				$in  = $zip->getStream( $name );
				$size = 0;
				while ( ! feof( $in ) ) {
					$chunk = stream_get_contents( $in, 1048576 );
					self::check( false !== $chunk && ( '' !== $chunk || feof( $in ) ) && $out->fwrite( $chunk ) === strlen( $chunk ), 'write' );
					$size += strlen( $chunk );
				}
				unset( $out, $in );
				self::check( $size === $zip->statIndex( $i )['size'] && hash_file( 'sha256', $tmp ) === $zip->getCommentIndex( $i ), 'write' );
				self::check( $this->files->chmod( $tmp, is_file( $path ) ? fileperms( $path ) & 0777 : 0640 ), 'write' );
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

<?php
/**
 * Feed file storage, naming and archive.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Every generated file keeps its legally required name, so the directory
 * itself is the archive: listing it gives the past price lists.
 *
 * Each source (see Sources) has its own subfolder and its own sequence. The
 * webshop's files used to sit in the root; migrate_legacy() moves them, and
 * until then they still count as the webshop's.
 */
final class FeedStorage {
	const SEQUENCE_OPTION = 'nap_feed_sequence';

	// Keeps `nap_feed_sequence_{key}` inside WordPress's 191-character option name limit and the key a sane folder name.
	const MAX_KEY_LENGTH = 64;

	/**
	 * Whether a string can be a source key: a lowercase slug of limited length.
	 *
	 * @param string $key Key.
	 *
	 * @return bool
	 */
	public static function is_valid_key( string $key ): bool {
		return strlen( $key ) <= self::MAX_KEY_LENGTH && 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $key );
	}

	/**
	 * Absolute path of the feed directory, or of one source's subfolder.
	 *
	 * @param string $source Source key; '' for the root directory.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the key is not valid. A cleaned-up key could point at another folder, such as the root.
	 */
	public static function get_dir_path( string $source = '' ): string {
		$upload_dir = wp_upload_dir( null, false );
		$root       = trailingslashit( $upload_dir['basedir'] ) . sanitize_file_name( (string) Config::get( 'storage_dir' ) );

		if ( '' === $source ) {
			return $root;
		}

		if ( ! self::is_valid_key( $source ) ) {
			throw new InvalidArgumentException( 'Invalid price list source key.' );
		}

		return $root . '/' . $source;
	}

	/**
	 * Keys of the subfolders that exist, registered or not.
	 *
	 * @return string[]
	 */
	public static function source_dirs(): array {
		$keys = array();

		foreach ( (array) glob( self::get_dir_path() . '/*', GLOB_ONLYDIR ) as $dir ) {
			if ( self::is_valid_key( basename( $dir ) ) ) {
				$keys[] = basename( $dir );
			}
		}

		return $keys;
	}

	/**
	 * Public URL of a feed file (served through the pretty route).
	 *
	 * @param string $filename File name.
	 *
	 * @return string
	 */
	public static function get_file_url( string $filename ): string {
		return FeedEndpoint::get_base_url() . rawurlencode( $filename );
	}

	/**
	 * Build the file name required by Odluka 2.4:
	 * {type}_{address}_{code}_{sequence}_{d.m.Y}_{H-i}.xml
	 *
	 * The regulation's example uses "07:45"; a colon is not a valid file
	 * name character on every system, so the time uses a hyphen.
	 *
	 * @param int        $sequence  Sequence number (broj pohrane).
	 * @param int        $timestamp Unix timestamp of the run.
	 * @param array|null $source    Source with `store_type`, `store_address` and `store_code`; null for the webshop.
	 *
	 * @return string
	 */
	public static function build_filename( int $sequence, int $timestamp, ?array $source = null ): string {
		$source = is_null( $source ) ? Sources::webshop() : $source;
		$parts  = array(
			self::filename_part( $source['store_type'] ),
			self::filename_part( self::get_store_address( $source['store_address'] ) ),
			self::filename_part( $source['store_code'] ),
			str_pad( (string) $sequence, 3, '0', STR_PAD_LEFT ),
			wp_date( 'd.m.Y', $timestamp ),
			wp_date( 'H-i', $timestamp ),
		);

		return implode( '_', $parts ) . '.xml';
	}

	/**
	 * What makes file names unique: the three name parts, as they appear in the name.
	 *
	 * @param string $type    Store type.
	 * @param string $address Store address.
	 * @param string $code    Store code.
	 *
	 * @return string
	 */
	public static function filename_signature( string $type, string $address, string $code ): string {
		return strtolower( implode( '_', array( self::filename_part( $type ), self::filename_part( self::get_store_address( $address ) ), self::filename_part( $code ) ) ) );
	}

	/**
	 * Store address, or the site domain when empty.
	 *
	 * @param string|null $address Address; null reads the webshop's from config.
	 *
	 * @return string
	 */
	public static function get_store_address( ?string $address = null ): string {
		$address = trim( is_null( $address ) ? (string) Config::get( 'store_address' ) : $address );

		if ( '' === $address ) {
			$address = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}

		return $address;
	}

	/**
	 * Option holding a source's last committed sequence number. The webshop
	 * keeps the original option name.
	 *
	 * @param string $source Source key.
	 *
	 * @return string
	 */
	private static function sequence_option( string $source ): string {
		return Sources::WEBSHOP === $source ? self::SEQUENCE_OPTION : self::SEQUENCE_OPTION . '_' . $source;
	}

	/**
	 * Next sequence number. Never resets; committed only after a successful run.
	 *
	 * @param string $source Source key.
	 *
	 * @return int
	 */
	public static function next_sequence( string $source = Sources::WEBSHOP ): int {
		return (int) get_option( self::sequence_option( $source ), 0 ) + 1;
	}

	/**
	 * Store the sequence number of a successfully published file.
	 *
	 * @param int    $sequence Sequence number.
	 * @param string $source   Source key.
	 */
	public static function commit_sequence( int $sequence, string $source = Sources::WEBSHOP ): void {
		update_option( self::sequence_option( $source ), $sequence, false );
	}

	/**
	 * List one source's published feed files, newest first.
	 *
	 * @param string $source Source key.
	 *
	 * @return array<int, array{name: string, path: string, time: int}>
	 */
	public static function list_files( string $source = Sources::WEBSHOP ): array {
		$paths = self::xml_paths( self::get_dir_path( $source ) );

		// Not migrated yet: the webshop's files are still in the root.
		if ( Sources::WEBSHOP === $source ) {
			$paths = array_merge( $paths, self::xml_paths( self::get_dir_path() ) );
		}

		return self::to_files( $paths );
	}

	/**
	 * Delete one source's feed files older than the retention period.
	 *
	 * @param string $source Source key.
	 *
	 * @return int Number of deleted files.
	 */
	public static function prune( string $source = Sources::WEBSHOP ): int {
		$cutoff  = time() - max( 30, (int) Config::get( 'retention_days' ) ) * DAY_IN_SECONDS;
		$deleted = 0;

		foreach ( self::list_files( $source ) as $file ) {
			if ( $file['time'] < $cutoff && wp_delete_file_from_directory( $file['path'], self::get_dir_path() ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Move the webshop's files from the root into its subfolder.
	 *
	 * @return int Number of moved files.
	 */
	public static function migrate_legacy(): int {
		$paths = self::xml_paths( self::get_dir_path() );

		if ( empty( $paths ) ) {
			return 0;
		}

		$target = self::get_dir_path( Sources::WEBSHOP );

		if ( ! wp_mkdir_p( $target ) ) {
			return 0;
		}

		$moved = 0;

		foreach ( $paths as $path ) {
			$destination = trailingslashit( $target ) . basename( $path );

			if ( ! file_exists( $destination ) && rename( $path, $destination ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same filesystem, keeps the modified time the archive is sorted by.
				++$moved;
			}
		}

		return $moved;
	}

	/**
	 * Resolve a requested file name to a path inside the feed directory.
	 *
	 * Searches every subfolder, not only those of registered sources, so a
	 * source that is no longer registered still serves its archive.
	 *
	 * @param string $filename Requested file name.
	 *
	 * @return string|null Absolute path, or null when not a published feed file.
	 */
	public static function resolve( string $filename ): ?string {
		$filename = basename( $filename );
		$root     = self::get_dir_path();
		$dirs     = array_merge( array( $root ), (array) glob( $root . '/*', GLOB_ONLYDIR ) );

		foreach ( $dirs as $dir ) {
			foreach ( self::xml_paths( $dir ) as $path ) {
				if ( basename( $path ) === $filename ) {
					return $path;
				}
			}
		}

		return null;
	}

	/**
	 * XML files directly inside a directory.
	 *
	 * @param string $dir Absolute path.
	 *
	 * @return string[]
	 */
	private static function xml_paths( string $dir ): array {
		$paths = glob( trailingslashit( $dir ) . '*.xml' );

		return empty( $paths ) ? array() : $paths;
	}

	/**
	 * Turn paths into file rows, newest first.
	 *
	 * @param string[] $paths Absolute paths.
	 *
	 * @return array<int, array{name: string, path: string, time: int}>
	 */
	private static function to_files( array $paths ): array {
		$files = array();

		foreach ( $paths as $path ) {
			$files[] = array(
				'name' => basename( $path ),
				'path' => $path,
				'time' => (int) filemtime( $path ),
			);
		}

		usort(
			$files,
			function ( $a, $b ) {
				if ( $a['time'] !== $b['time'] ) {
					return $b['time'] <=> $a['time'];
				}

				// Same second: natural name order puts the higher sequence number first.
				return strnatcmp( $b['name'], $a['name'] );
			}
		);

		return $files;
	}

	/**
	 * Make a value safe for a file name without dropping information.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private static function filename_part( string $value ): string {
		$value = remove_accents( trim( $value ) );
		$value = (string) preg_replace( '/[^A-Za-z0-9.-]+/', '-', $value );

		return trim( (string) preg_replace( '/-{2,}/', '-', $value ), '-.' );
	}
}

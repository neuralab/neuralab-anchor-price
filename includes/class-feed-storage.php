<?php
/**
 * Feed file storage, naming and archive.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Every generated file keeps its legally required name, so the directory
 * itself is the archive: listing it gives the past price lists.
 */
final class FeedStorage {
	const SEQUENCE_OPTION = 'nap_feed_sequence';

	/**
	 * Absolute path of the feed directory.
	 *
	 * @return string
	 */
	public static function get_dir_path(): string {
		$upload_dir = wp_upload_dir( null, false );

		return trailingslashit( $upload_dir['basedir'] ) . sanitize_file_name( (string) Config::get( 'storage_dir' ) );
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
	 * @param int $sequence  Sequence number (broj pohrane).
	 * @param int $timestamp Unix timestamp of the run.
	 *
	 * @return string
	 */
	public static function build_filename( int $sequence, int $timestamp ): string {
		$parts = array(
			self::filename_part( (string) Config::get( 'store_type' ) ),
			self::filename_part( self::get_store_address() ),
			self::filename_part( (string) Config::get( 'store_code' ) ),
			str_pad( (string) $sequence, 3, '0', STR_PAD_LEFT ),
			wp_date( 'd.m.Y', $timestamp ),
			wp_date( 'H-i', $timestamp ),
		);

		return implode( '_', $parts ) . '.xml';
	}

	/**
	 * Store address from config, or the site domain when not set.
	 *
	 * @return string
	 */
	public static function get_store_address(): string {
		$address = trim( (string) Config::get( 'store_address' ) );

		if ( '' === $address ) {
			$address = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}

		return $address;
	}

	/**
	 * Next sequence number. Never resets; committed only after a successful run.
	 *
	 * @return int
	 */
	public static function next_sequence(): int {
		return (int) get_option( self::SEQUENCE_OPTION, 0 ) + 1;
	}

	/**
	 * Store the sequence number of a successfully published file.
	 *
	 * @param int $sequence Sequence number.
	 */
	public static function commit_sequence( int $sequence ): void {
		update_option( self::SEQUENCE_OPTION, $sequence, false );
	}

	/**
	 * List published feed files, newest first.
	 *
	 * @return array<int, array{name: string, path: string, time: int}>
	 */
	public static function list_files(): array {
		$paths = glob( trailingslashit( self::get_dir_path() ) . '*.xml' );

		if ( empty( $paths ) ) {
			return array();
		}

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
	 * Delete feed files older than the retention period.
	 *
	 * @return int Number of deleted files.
	 */
	public static function prune(): int {
		$cutoff  = time() - max( 30, (int) Config::get( 'retention_days' ) ) * DAY_IN_SECONDS;
		$deleted = 0;

		foreach ( self::list_files() as $file ) {
			if ( $file['time'] < $cutoff && wp_delete_file_from_directory( $file['path'], self::get_dir_path() ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Resolve a requested file name to a path inside the feed directory.
	 *
	 * @param string $filename Requested file name.
	 *
	 * @return string|null Absolute path, or null when not a published feed file.
	 */
	public static function resolve( string $filename ): ?string {
		$filename = basename( $filename );

		foreach ( self::list_files() as $file ) {
			if ( $file['name'] === $filename ) {
				return $file['path'];
			}
		}

		return null;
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

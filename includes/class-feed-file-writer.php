<?php
/**
 * Streaming feed file writer.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem has no streaming or locking API.

/**
 * Adapted from woo-agentic-commerce-feeds FeedFileWriter. Writes to a
 * `.tmp` file under an exclusive lock and renames it to the final name only
 * when the feed is complete, so a partial file is never published.
 */
abstract class FeedFileWriter {
	/**
	 * Start a feed file.
	 *
	 * @param string $filename File name.
	 *
	 * @return true|WP_Error
	 */
	public function start( string $filename ) {
		$dir_result = static::ensure_feed_dir();

		if ( is_wp_error( $dir_result ) ) {
			return $dir_result;
		}

		if ( ! static::is_feed_dir_writable() ) {
			return new WP_Error(
				'feed_dir_not_writable',
				'Feed directory is not writable.'
			);
		}

		$temp_file = static::get_temp_file_path( $filename );

		if ( file_exists( $temp_file ) && ! unlink( $temp_file ) ) {
			return new WP_Error(
				'feed_temp_file_delete_failed',
				'Failed to delete old temporary feed file.'
			);
		}

		$handle = fopen( $temp_file, 'w' );

		if ( false === $handle ) {
			return new WP_Error(
				'feed_file_open_failed',
				sprintf( 'Failed to open temporary feed file for writing: %s', $temp_file )
			);
		}

		return $this->write_and_close( $handle, $this->get_start_content(), $temp_file );
	}

	/**
	 * Append items to a feed file.
	 *
	 * @param string $filename File name.
	 * @param array  $items    Feed rows.
	 *
	 * @return true|WP_Error
	 */
	public function append_items( string $filename, array $items ) {
		if ( empty( $items ) ) {
			return true;
		}

		$temp_file = static::get_temp_file_path( $filename );

		if ( ! file_exists( $temp_file ) ) {
			return new WP_Error(
				'feed_temp_file_missing',
				sprintf( 'Temporary feed file does not exist: %s', $temp_file )
			);
		}

		$handle = fopen( $temp_file, 'a' );

		if ( false === $handle ) {
			return new WP_Error(
				'feed_file_open_failed',
				sprintf( 'Failed to open temporary feed file for appending: %s', $temp_file )
			);
		}

		$content = '';

		foreach ( $items as $item ) {
			$content .= $this->format_item( $item );
		}

		return $this->write_and_close( $handle, $content, $temp_file );
	}

	/**
	 * Finish the feed file and move it to its final name.
	 *
	 * @param string $filename File name.
	 *
	 * @return true|WP_Error
	 */
	public function finish( string $filename ) {
		$temp_file  = static::get_temp_file_path( $filename );
		$final_file = static::get_file_path( $filename );

		if ( ! file_exists( $temp_file ) ) {
			return new WP_Error(
				'feed_temp_file_missing',
				sprintf( 'Temporary feed file does not exist: %s', $temp_file )
			);
		}

		$handle = fopen( $temp_file, 'a' );

		if ( false === $handle ) {
			return new WP_Error(
				'feed_file_open_failed',
				sprintf( 'Failed to open temporary feed file for finishing: %s', $temp_file )
			);
		}

		$written = $this->write_and_close( $handle, $this->get_finish_content(), $temp_file );

		if ( is_wp_error( $written ) ) {
			return $written;
		}

		// rename() replaces an existing target atomically on the same filesystem.
		if ( ! rename( $temp_file, $final_file ) ) {
			return new WP_Error(
				'feed_file_move_failed',
				sprintf( 'Failed to move temporary feed file to final location: %s', $temp_file )
			);
		}

		return true;
	}

	/**
	 * Delete the temporary file of an aborted run.
	 *
	 * @param string $filename File name.
	 *
	 * @return true|WP_Error
	 */
	public function abort( string $filename ) {
		$temp_path = static::get_temp_file_path( $filename );

		if ( file_exists( $temp_path ) && ! unlink( $temp_path ) ) {
			return new WP_Error(
				'feed_temp_file_delete_failed',
				sprintf( 'Failed to delete temporary feed file: %s', $temp_path )
			);
		}

		return true;
	}

	/**
	 * Lock a handle, write content, unlock and close it.
	 *
	 * @param resource $handle    Open file handle.
	 * @param string   $content   Content to write.
	 * @param string   $temp_file Path, for error messages.
	 *
	 * @return true|WP_Error
	 */
	protected function write_and_close( $handle, string $content, string $temp_file ) {
		if ( ! flock( $handle, LOCK_EX ) ) {
			fclose( $handle );

			return new WP_Error(
				'feed_file_lock_failed',
				'Failed to lock feed file.'
			);
		}

		$result = ( '' === $content || false !== fwrite( $handle, $content ) );

		flock( $handle, LOCK_UN );
		fclose( $handle );

		if ( ! $result ) {
			return new WP_Error(
				'feed_file_write_failed',
				sprintf( 'Failed to write feed file: %s', $temp_file )
			);
		}

		return true;
	}

	/**
	 * Ensure the feed directory exists and is not listable.
	 *
	 * @return true|WP_Error
	 */
	protected static function ensure_feed_dir() {
		$dir = FeedStorage::get_dir_path();

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'feed_dir_create_failed',
				sprintf( 'Failed to create feed directory: %s', $dir )
			);
		}

		// Check before writing index.php, so a permissions problem gives this
		// error instead of a PHP warning.
		if ( ! is_writable( $dir ) ) {
			return new WP_Error(
				'feed_dir_not_writable',
				sprintf( 'Feed directory is not writable: %s', $dir )
			);
		}

		$index = trailingslashit( $dir ) . 'index.php';

		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		return true;
	}

	/**
	 * Get starting content for format.
	 *
	 * @return string
	 */
	abstract protected function get_start_content(): string;

	/**
	 * Get finish content for format.
	 *
	 * @return string
	 */
	abstract protected function get_finish_content(): string;

	/**
	 * Format one feed item.
	 *
	 * @param array $item Feed row.
	 *
	 * @return string
	 */
	abstract protected function format_item( array $item ): string;

	/**
	 * Get a feed file path.
	 *
	 * @param string $filename File name.
	 *
	 * @return string
	 */
	public static function get_file_path( string $filename ): string {
		// Names come from FeedStorage::build_filename(), already sanitized.
		// sanitize_file_name() would alter dotted parts like "shop.hr" to "shop_.hr".
		return trailingslashit( FeedStorage::get_dir_path() ) . basename( $filename );
	}

	/**
	 * Get a temporary file path.
	 *
	 * @param string $filename File name.
	 *
	 * @return string
	 */
	public static function get_temp_file_path( string $filename ): string {
		return static::get_file_path( $filename ) . '.tmp';
	}

	/**
	 * Check if the feed directory is writable.
	 *
	 * @return bool
	 */
	public static function is_feed_dir_writable(): bool {
		$dir = FeedStorage::get_dir_path();

		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			return false;
		}

		$temp_file = trailingslashit( $dir ) . '__writable_test_' . wp_generate_uuid4();
		$handle    = fopen( $temp_file, 'w' );

		if ( false === $handle ) {
			return false;
		}

		fclose( $handle );
		unlink( $temp_file );

		return true;
	}
}

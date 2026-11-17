<?php
/**
 * Feed generator.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use Generator;
use Throwable;
use UnexpectedValueException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Pagination and stale-aware locking adapted from woo-agentic-commerce-feeds
 * FeedGenerator. Progress is kept in memory instead of wp_options: a WP-CLI
 * run is one process, and a run that dies should start over for a clean
 * daily snapshot rather than resume.
 *
 * One run publishes one file per source (see Sources), under one lock. A
 * source that fails keeps its previous file as the latest and does not stop
 * the others.
 */
final class FeedGenerator {
	const LOCK_OPTION = 'nap_feed_lock';
	const LOCK_TTL    = 600;

	/**
	 * Product data provider.
	 *
	 * @var ProductDataProvider
	 */
	private $provider;

	/**
	 * Feed row builder.
	 *
	 * @var FeedFields
	 */
	private $fields;

	/**
	 * File writer.
	 *
	 * @var XmlFileWriter
	 */
	private $writer;

	/**
	 * Webshop rows without an anchor price in the current run.
	 *
	 * @var int
	 */
	private $missing = 0;

	/**
	 * Unix time the lock was last refreshed.
	 *
	 * @var int
	 */
	private $lock_refreshed_at = 0;

	/**
	 * Set up the product source, row builder and writer.
	 */
	public function __construct() {
		$this->provider = new ProductDataProvider();
		$this->fields   = new FeedFields();
		$this->writer   = new XmlFileWriter();
	}

	/**
	 * Generate and publish today's price lists.
	 *
	 * @param callable|null $on_page Called after each batch with the source key and its running row count.
	 * @param string        $only    Source key to generate alone; '' for all sources except on-demand ones.
	 *
	 * @return array|WP_Error `migrated` (legacy files moved), `skipped` (keys of on-demand sources a full run
	 *                        left out), `idle_pruned` (old files of sources that did not run, whether skipped or
	 *                        no longer registered; only on a full run) and `sources`: per source key, either an
	 *                        array with `title`, `file`, `url`, `rows`, `missing_anchor`, `pruned`, `oib_missing`, or a WP_Error.
	 *                        WP_Error when the run could not start at all.
	 */
	public function generate( ?callable $on_page = null, string $only = '' ) {
		$sources = Sources::all( true );
		$skipped = array();

		if ( '' === $only ) {
			// On-demand sources run only when asked for by key.
			$skipped = wp_list_pluck( wp_list_filter( $sources, array( 'on_demand' => true ) ), 'key' );
			$sources = array_values( wp_list_filter( $sources, array( 'on_demand' => false ) ) );
		} else {
			$sources = array_values(
				array_filter(
					$sources,
					function ( $source ) use ( $only ) {
						return $source['key'] === $only;
					}
				)
			);

			if ( empty( $sources ) ) {
				return new WP_Error( 'unknown_source', sprintf( 'Unknown price list source: %s', $only ) );
			}
		}

		$lock = $this->add_lock();

		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		try {
			$results = array(
				'migrated'    => FeedStorage::migrate_legacy(),
				'skipped'     => array_values( $skipped ),
				'idle_pruned' => 0,
				'sources'     => array(),
			);

			foreach ( $sources as $source ) {
				$results['sources'][ $source['key'] ] = $this->run( $source, $on_page );
			}

			if ( '' === $only ) {
				$results['idle_pruned'] = $this->prune_idle( wp_list_pluck( $sources, 'key' ) );
			}

			return $results;
		} finally {
			$this->remove_lock();
		}
	}

	/**
	 * Apply retention to the folders of sources that did not run: on-demand
	 * ones left out of this run and ones no longer registered. A run only
	 * prunes the source it publishes, so these would otherwise keep their files.
	 *
	 * @param string[] $ran Keys of the sources that ran.
	 *
	 * @return int Number of deleted files.
	 */
	private function prune_idle( array $ran ): int {
		$deleted = 0;

		foreach ( FeedStorage::source_dirs() as $key ) {
			if ( ! in_array( $key, $ran, true ) ) {
				$deleted += FeedStorage::prune( $key );
			}
		}

		return $deleted;
	}

	/**
	 * Publish one source's price list while holding the lock.
	 *
	 * @param array         $source  Source from Sources::all().
	 * @param callable|null $on_page Progress callback.
	 *
	 * @return array|WP_Error
	 */
	private function run( array $source, ?callable $on_page ) {
		$key         = $source['key'];
		$timestamp   = time();
		$sequence    = FeedStorage::next_sequence( $key );
		$parts       = FeedStorage::name_parts( $timestamp, $source );
		$filename    = FeedStorage::filename_from_parts( $sequence, $parts );
		$oib_missing = FeedStorage::parts_lack_oib( $parts );

		if ( $oib_missing ) {
			DebugLog::write( sprintf( 'source "%s": no OIB in the file name (config key oib).', $key ) );
		}

		$this->missing = 0;
		$this->writer->set_source( $key );
		$this->writer->set_attributes(
			array(
				'oblik_objekta'  => $source['store_type'],
				'adresa_objekta' => $source['store_address'],
				'oznaka_objekta' => $source['store_code'],
				'broj_pohrane'   => (string) $sequence,
				'vrijeme'        => wp_date( 'c', $timestamp ),
			)
		);

		$start = $this->writer->start( $filename );

		if ( is_wp_error( $start ) ) {
			return $start;
		}

		$rows = 0;

		$this->lock_refreshed_at = time();

		try {
			$batches = Sources::WEBSHOP === $key ? $this->webshop_batches() : $this->source_batches( $source );

			foreach ( $batches as $items ) {
				$append = $this->writer->append_items( $filename, $items );

				if ( is_wp_error( $append ) ) {
					$this->writer->abort( $filename );

					return $append;
				}

				$rows += count( $items );
				$this->refresh_lock();

				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}

				if ( $on_page ) {
					call_user_func( $on_page, $key, $rows );
				}
			}
		} catch ( Throwable $e ) {
			$this->writer->abort( $filename );

			return new WP_Error( 'source_failed', sprintf( 'Price list source "%s" failed: %s', $key, $e->getMessage() ) );
		}

		$finish = $this->writer->finish( $filename );

		if ( is_wp_error( $finish ) ) {
			$this->writer->abort( $filename );

			return $finish;
		}

		FeedStorage::commit_sequence( $sequence, $key );

		// Published anyway: an empty list is better than none. Surfaced in the CLI and the debug log.
		if ( 0 === $rows ) {
			DebugLog::write( sprintf( 'source "%s" published an empty price list (%s).', $key, $filename ) );
		}

		return array(
			'title'          => $source['title'],
			'file'           => $filename,
			'url'            => FeedStorage::get_file_url( $filename ),
			'rows'           => $rows,
			'missing_anchor' => $this->missing,
			'pruned'         => FeedStorage::prune( $key ),
			'oib_missing'    => $oib_missing,
		);
	}

	/**
	 * Webshop rows, one batch per product page.
	 *
	 * @return Generator<int, array>
	 */
	private function webshop_batches(): Generator {
		$limit = max( 1, (int) Config::get( 'batch_size' ) );
		$page  = 1;

		do {
			$products = $this->provider->get_products( $page, $limit );
			$count    = count( $products );
			$items    = array();

			foreach ( $products as $product ) {
				if ( ! $this->provider->is_listed( $product ) || '' === (string) $product->get_price() ) {
					continue;
				}

				if ( is_null( Anchor::get( $product ) ) ) {
					++$this->missing;
				}

				$items[] = $this->fields->build( $product );
			}

			yield $items;

			++$page;
		} while ( $count === $limit );
	}

	/**
	 * Rows of a hooked source, in batches of `batch_size`.
	 *
	 * @param array $source Source.
	 *
	 * @return Generator<int, array>
	 *
	 * @throws UnexpectedValueException When `items` returns something other than rows.
	 */
	private function source_batches( array $source ): Generator {
		$limit   = max( 1, (int) Config::get( 'batch_size' ) );
		$rows    = call_user_func( $source['items'] );
		$items   = array();
		$index   = 0;
		$columns = null;

		if ( ! is_iterable( $rows ) ) {
			throw new UnexpectedValueException( 'items did not return an iterable' );
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				throw new UnexpectedValueException( sprintf( 'row %d is not an array', $index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI and log output, not HTML.
			}

			$items[] = $this->row( $row, $index, $columns );
			++$index;

			// A slow source can go long without a full batch; keep the lock from looking stale.
			$this->maybe_refresh_lock();

			if ( count( $items ) === $limit ) {
				yield $items;
				$items = array();
			}
		}

		if ( ! empty( $items ) ) {
			yield $items;
		}
	}

	/**
	 * A hooked source's row as strings.
	 *
	 * @param array      $row     Row keyed by XML element name.
	 * @param int        $index   Row position, for error messages.
	 * @param array|null $columns Column names of the first row; set by it, then every row must match. In first-row order.
	 *
	 * @return array<string, string>
	 *
	 * @throws UnexpectedValueException When a value is not a scalar or null, or the columns differ between rows.
	 */
	private function row( array $row, int $index, ?array &$columns ): array {
		$clean = array();

		foreach ( $row as $column => $value ) {
			if ( ! is_null( $value ) && ! is_scalar( $value ) ) {
				throw new UnexpectedValueException( sprintf( 'row %d, column %s is not a scalar', $index, $column ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI and log output, not HTML.
			}

			$clean[ (string) $column ] = (string) $value;
		}

		if ( is_null( $columns ) ) {
			$columns = $this->first_row_columns( $clean );
		}

		if ( count( $clean ) !== count( $columns ) || ! empty( array_diff_key( $clean, array_flip( $columns ) ) ) ) {
			throw new UnexpectedValueException( sprintf( 'row %d has different columns than the first row', $index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI and log output, not HTML.
		}

		// Same order in every row, whatever order the source built them in.
		return array_replace( array_fill_keys( $columns, '' ), $clean );
	}

	/**
	 * Column names of a source's first row, checked for use as XML elements.
	 *
	 * @param array<string, string> $row First row.
	 *
	 * @return string[]
	 *
	 * @throws UnexpectedValueException When the row is empty or two columns become the same element name.
	 */
	private function first_row_columns( array $row ): array {
		if ( empty( $row ) ) {
			throw new UnexpectedValueException( 'the first row has no columns' );
		}

		$names = array();

		foreach ( array_keys( $row ) as $column ) {
			$name = $this->writer->sanitize_key( (string) $column );

			if ( isset( $names[ $name ] ) ) {
				throw new UnexpectedValueException( sprintf( 'columns "%s" and "%s" would both be written as <%s>', $names[ $name ], $column, $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI and log output, not HTML.
			}

			$names[ $name ] = (string) $column;
		}

		return array_values( $names );
	}

	/**
	 * Acquire the generation lock. A lock older than LOCK_TTL is treated as stale.
	 *
	 * @return true|WP_Error
	 */
	private function add_lock() {
		$existing = get_option( self::LOCK_OPTION );

		if ( is_array( $existing ) && ! empty( $existing['acquired_at'] ) ) {
			if ( time() - (int) $existing['acquired_at'] < self::LOCK_TTL ) {
				return new WP_Error( 'feed_locked', 'The price list is already being generated.' );
			}

			delete_option( self::LOCK_OPTION );
		}

		if ( ! add_option( self::LOCK_OPTION, array( 'acquired_at' => time() ), '', false ) ) {
			return new WP_Error( 'feed_lock_failed', 'Failed to acquire the generation lock.' );
		}

		return true;
	}

	/**
	 * Keep the lock fresh so long runs are not mistaken for stale ones.
	 */
	private function refresh_lock(): void {
		$this->lock_refreshed_at = time();

		update_option( self::LOCK_OPTION, array( 'acquired_at' => time() ), false );
	}

	/**
	 * Refresh the lock if it was last refreshed 30 seconds ago or more.
	 */
	private function maybe_refresh_lock(): void {
		if ( time() - $this->lock_refreshed_at >= 30 ) {
			$this->refresh_lock();
		}
	}

	/**
	 * Release the generation lock.
	 */
	private function remove_lock(): void {
		delete_option( self::LOCK_OPTION );
	}
}

<?php
/**
 * Feed generator.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Pagination and stale-aware locking adapted from woo-agentic-commerce-feeds
 * FeedGenerator. Progress is kept in memory instead of wp_options: a WP-CLI
 * run is one process, and a run that dies should start over for a clean
 * daily snapshot rather than resume.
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
	 * Set up the product source, row builder and writer.
	 */
	public function __construct() {
		$this->provider = new ProductDataProvider();
		$this->fields   = new FeedFields();
		$this->writer   = new XmlFileWriter();
	}

	/**
	 * Generate and publish today's price list.
	 *
	 * @param callable|null $on_page Called after each page with the running row count.
	 *
	 * @return array|WP_Error Result with `file`, `url`, `rows`, `missing_anchor`, `pruned`.
	 */
	public function generate( ?callable $on_page = null ) {
		$lock = $this->add_lock();

		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		try {
			return $this->run( $on_page );
		} finally {
			$this->remove_lock();
		}
	}

	/**
	 * Run generation while holding the lock.
	 *
	 * @param callable|null $on_page Progress callback.
	 *
	 * @return array|WP_Error
	 */
	private function run( ?callable $on_page ) {
		$timestamp = time();
		$sequence  = FeedStorage::next_sequence();
		$filename  = FeedStorage::build_filename( $sequence, $timestamp );
		$limit     = max( 1, (int) Config::get( 'batch_size' ) );

		$this->writer->set_attributes(
			array(
				'oblik_objekta'  => (string) Config::get( 'store_type' ),
				'adresa_objekta' => FeedStorage::get_store_address(),
				'oznaka_objekta' => (string) Config::get( 'store_code' ),
				'broj_pohrane'   => (string) $sequence,
				'vrijeme'        => wp_date( 'c', $timestamp ),
			)
		);

		$start = $this->writer->start( $filename );

		if ( is_wp_error( $start ) ) {
			return $start;
		}

		$rows    = 0;
		$missing = 0;
		$page    = 1;

		do {
			$products = $this->provider->get_products( $page, $limit );
			$count    = count( $products );
			$items    = array();

			foreach ( $products as $product ) {
				if ( ! $this->provider->is_listed( $product ) || '' === (string) $product->get_price() ) {
					continue;
				}

				if ( is_null( Anchor::get( $product ) ) ) {
					++$missing;
				}

				$items[] = $this->fields->build( $product );
			}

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
				call_user_func( $on_page, $rows );
			}

			++$page;
		} while ( $count === $limit );

		$finish = $this->writer->finish( $filename );

		if ( is_wp_error( $finish ) ) {
			$this->writer->abort( $filename );

			return $finish;
		}

		FeedStorage::commit_sequence( $sequence );

		return array(
			'file'           => $filename,
			'url'            => FeedStorage::get_file_url( $filename ),
			'rows'           => $rows,
			'missing_anchor' => $missing,
			'pruned'         => FeedStorage::prune(),
		);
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
		update_option( self::LOCK_OPTION, array( 'acquired_at' => time() ), false );
	}

	/**
	 * Release the generation lock.
	 */
	private function remove_lock(): void {
		delete_option( self::LOCK_OPTION );
	}
}

<?php
/**
 * Price list sources.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * A source is one price list group: one table on the archive page, one
 * subfolder of files, one sequence of file numbers. It can be a store, a
 * service price list or anything else that needs its own published list.
 *
 * The WooCommerce webshop is the built-in source. Other code adds sources
 * before or after it with the `neuralab_anchor_price_sources_before_webshop`
 * and `neuralab_anchor_price_sources_after_webshop` filters. The plugin only
 * defines the shape; where the rows come from is not its concern:
 *
 *     array(
 *         'key'           => 'ilica',            // Slug: subfolder and sequence id.
 *         'title'         => 'Poslovnica Ilica', // Table heading.
 *         'store_type'    => 'poslovnica',       // File name part and oblik_objekta.
 *         'store_address' => 'Ilica 150 Zagreb', // File name part and adresa_objekta.
 *         'store_code'    => 'PO-01',            // File name part and oznaka_objekta.
 *         'items'         => callable,           // Returns an iterable of rows, array<string, string>.
 *         'on_demand'     => false,              // Optional. true: skipped by the daily run, generated only when asked for.
 *     )
 */
final class Sources {
	const WEBSHOP = 'webshop';

	/**
	 * All valid sources in display order: before, webshop, after.
	 *
	 * @param bool $report Report dropped entries (action and debug log). Only the price list run
	 *                     does; page views and lookups stay quiet so a bad entry can't flood the log.
	 *
	 * @return array<int, array{key: string, title: string, store_type: string, store_address: string, store_code: string, items: callable|null, on_demand: bool}>
	 */
	public static function all( bool $report = false ): array {
		$webshop = self::webshop();
		$keys    = array( self::WEBSHOP => true );
		$files   = array( self::file_signature( $webshop ) => true );

		/**
		 * Filter the sources listed before the webshop.
		 *
		 * @param array $sources Sources; see the Sources class for the shape.
		 */
		$before = (array) apply_filters( 'neuralab_anchor_price_sources_before_webshop', array() );

		/**
		 * Filter the sources listed after the webshop.
		 *
		 * @param array $sources Sources; see the Sources class for the shape.
		 */
		$after = (array) apply_filters( 'neuralab_anchor_price_sources_after_webshop', array() );

		$before = self::validate( $before, $keys, $files, $report );
		$after  = self::validate( $after, $keys, $files, $report );

		return array_merge( $before, array( $webshop ), $after );
	}

	/**
	 * Find a source by key.
	 *
	 * @param string $key Source key.
	 *
	 * @return array|null
	 */
	public static function get( string $key ): ?array {
		foreach ( self::all() as $source ) {
			if ( $source['key'] === $key ) {
				return $source;
			}
		}

		return null;
	}

	/**
	 * The built-in WooCommerce source. Its rows come from the product feed,
	 * so it has no `items` callable.
	 *
	 * @return array
	 */
	public static function webshop(): array {
		return array(
			'key'           => self::WEBSHOP,
			'title'         => (string) Config::get( 'webshop_title' ),
			'store_type'    => (string) Config::get( 'store_type' ),
			'store_address' => FeedStorage::get_store_address(),
			'store_code'    => (string) Config::get( 'store_code' ),
			'items'         => null,
			'on_demand'     => false,
		);
	}

	/**
	 * Keep the valid entries; report and drop the rest.
	 *
	 * @param array $entries Entries from a filter.
	 * @param array $keys    Keys already taken; updated.
	 * @param array $files   File name signatures already taken; updated.
	 * @param bool  $report  Report dropped entries.
	 *
	 * @return array
	 */
	private static function validate( array $entries, array &$keys, array &$files, bool $report ): array {
		$valid = array();

		foreach ( $entries as $entry ) {
			$reason = '';
			$source = self::normalize( $entry, $reason );

			if ( is_null( $source ) ) {
				self::reject( $entry, $reason, $report );
				continue;
			}

			if ( isset( $keys[ $source['key'] ] ) ) {
				self::reject( $entry, 'duplicate key', $report );
				continue;
			}

			$signature = self::file_signature( $source );

			if ( isset( $files[ $signature ] ) ) {
				self::reject( $entry, 'same store_type, store_address and store_code as another source', $report );
				continue;
			}

			$keys[ $source['key'] ] = true;
			$files[ $signature ]    = true;
			$valid[]                = $source;
		}

		return $valid;
	}

	/**
	 * Check the shape of one entry.
	 *
	 * @param mixed  $entry  Entry from a filter.
	 * @param string $reason Set to why the entry is invalid.
	 *
	 * @return array|null Normalized source, or null when invalid.
	 */
	private static function normalize( $entry, string &$reason ): ?array {
		if ( ! is_array( $entry ) ) {
			$reason = 'not an array';
			return null;
		}

		foreach ( array( 'key', 'title', 'store_type', 'store_code' ) as $field ) {
			if ( ! isset( $entry[ $field ] ) || ! is_string( $entry[ $field ] ) || '' === trim( $entry[ $field ] ) ) {
				$reason = sprintf( '%s is missing or not a non-empty string', $field );
				return null;
			}
		}

		if ( isset( $entry['store_address'] ) && ! is_string( $entry['store_address'] ) ) {
			$reason = 'store_address is not a string';
			return null;
		}

		if ( ! FeedStorage::is_valid_key( $entry['key'] ) ) {
			$reason = sprintf( 'key must be a lowercase slug (a-z, 0-9, hyphens), at most %d characters', FeedStorage::MAX_KEY_LENGTH );
			return null;
		}

		if ( ! isset( $entry['items'] ) || ! is_callable( $entry['items'] ) ) {
			$reason = 'items is not callable';
			return null;
		}

		return array(
			'key'           => $entry['key'],
			'title'         => trim( $entry['title'] ),
			'store_type'    => trim( $entry['store_type'] ),
			'store_address' => FeedStorage::get_store_address( isset( $entry['store_address'] ) ? $entry['store_address'] : '' ),
			'store_code'    => trim( $entry['store_code'] ),
			'items'         => $entry['items'],
			'on_demand'     => ! empty( $entry['on_demand'] ),
		);
	}

	/**
	 * What makes a source's file names unique. Two sources with the same
	 * signature would publish files with the same name.
	 *
	 * @param array $source Normalized source.
	 *
	 * @return string
	 */
	private static function file_signature( array $source ): string {
		return FeedStorage::filename_signature( $source['store_type'], $source['store_address'], $source['store_code'] );
	}

	/**
	 * Report a dropped entry.
	 *
	 * @param mixed  $entry  Entry from a filter.
	 * @param string $reason Why it was dropped.
	 * @param bool   $report Whether to report it.
	 */
	private static function reject( $entry, string $reason, bool $report ): void {
		if ( ! $report ) {
			return;
		}

		/**
		 * Fires when a source from the before/after filters is dropped.
		 *
		 * @param mixed  $entry  The entry as received.
		 * @param string $reason Why it was dropped.
		 */
		do_action( 'neuralab_anchor_price_source_rejected', $entry, $reason );

		$key = is_array( $entry ) && isset( $entry['key'] ) && is_string( $entry['key'] ) ? $entry['key'] : '?';

		DebugLog::write( sprintf( 'source "%s" dropped: %s.', $key, $reason ) );
	}
}

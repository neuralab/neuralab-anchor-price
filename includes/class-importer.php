<?php
/**
 * Anchor price import from a CSV snapshot.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a CSV with `product_id` and `regular_price` columns (a price snapshot
 * taken on the anchor date) and writes them as anchor price and date. Used by
 * `wp neuralab-anchor-price import-anchor-prices`.
 */
final class Importer {
	/**
	 * Import anchor prices.
	 *
	 * @param string $file    Path to the CSV file.
	 * @param string $date    Anchor date (Y-m-d) written with every price.
	 * @param bool   $dry_run Count only, write nothing.
	 * @param bool   $force   Also overwrite anchor prices that are already set.
	 *
	 * @return array{imported: int, overwritten: int, skipped_has_set: int, skipped_type: int, skipped_duplicate: int, not_found: int, invalid: int}
	 *
	 * @throws InvalidArgumentException When the file or the date is not usable.
	 */
	public function run( string $file, string $date, bool $dry_run = false, bool $force = false ): array {
		if ( '' === Anchor::sanitize_date( $date ) ) {
			throw new InvalidArgumentException( 'Date must be a valid Y-m-d date.' );
		}

		if ( ! is_readable( $file ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Cannot read file: %s', $file ) ) );
		}

		$handle = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $handle ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Cannot open file: %s', $file ) ) );
		}

		$header = fgetcsv( $handle, 0, ',', '"', '' );
		$header = is_array( $header ) ? array_map( array( $this, 'clean_header' ), $header ) : array();
		$id_col = array_search( 'product_id', $header, true );
		$pr_col = array_search( 'regular_price', $header, true );

		if ( false === $id_col || false === $pr_col ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			throw new InvalidArgumentException( 'The first row must contain the columns product_id and regular_price.' );
		}

		$counts = array(
			'imported'          => 0,
			'overwritten'       => 0,
			'skipped_has_set'   => 0,
			'skipped_type'      => 0,
			'skipped_duplicate' => 0,
			'not_found'         => 0,
			'invalid'           => 0,
		);
		$seen   = array();
		$rows   = 0;

		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
			if ( array( null ) === $row ) {
				continue; // Blank line.
			}

			$id    = isset( $row[ $id_col ] ) ? trim( (string) $row[ $id_col ] ) : '';
			$price = isset( $row[ $pr_col ] ) ? trim( (string) $row[ $pr_col ] ) : '';

			if ( ! ctype_digit( $id ) || '0' === $id || ! is_numeric( $price ) || (float) $price < 0 ) {
				++$counts['invalid'];
				continue;
			}

			$id = (int) $id;

			if ( isset( $seen[ $id ] ) ) {
				++$counts['skipped_duplicate'];
				continue;
			}

			$seen[ $id ] = true;
			$product     = wc_get_product( $id );

			if ( ! $product ) {
				++$counts['not_found'];
				continue;
			}

			if ( ! Anchor::supports( $product ) ) {
				++$counts['skipped_type'];
				continue;
			}

			$has_set = '' !== (string) $product->get_meta( Anchor::PRICE_KEY, true );

			if ( $has_set && ! $force ) {
				++$counts['skipped_has_set'];
				continue;
			}

			++$counts[ $has_set ? 'overwritten' : 'imported' ];

			if ( ! $dry_run ) {
				$product->update_meta_data( Anchor::PRICE_KEY, $price );
				$product->update_meta_data( Anchor::DATE_KEY, $date );
				$product->save_meta_data();
			}

			++$rows;

			if ( 0 === $rows % 500 && function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $counts;
	}

	/**
	 * Normalise a header cell: strip a UTF-8 BOM, whitespace and case.
	 *
	 * @param mixed $cell Header cell.
	 *
	 * @return string
	 */
	private function clean_header( $cell ): string {
		return strtolower( trim( (string) $cell, " \t\n\r\0\x0B\xEF\xBB\xBF" ) );
	}
}

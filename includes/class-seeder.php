<?php
/**
 * Bulk anchor price seeding.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Copies the current regular price (never the sale price, per clause 1.3)
 * into the anchor price and sets the default anchor date, for every listed
 * simple product and variation. Used by `wp neuralab-anchor-price seed-anchor-prices`.
 */
final class Seeder {
	/**
	 * Seed anchor prices.
	 *
	 * @param bool $dry_run Count only, write nothing.
	 * @param bool $force   Also overwrite anchor prices that are already set.
	 *
	 * @return array{seeded: int, overwritten: int, skipped_has_set: int, skipped_no_price: int}
	 */
	public function run( bool $dry_run = false, bool $force = false ): array {
		$provider = new ProductDataProvider();
		$limit    = max( 1, (int) Config::get( 'batch_size' ) );
		$date     = Anchor::default_date();
		$page     = 1;
		$counts   = array(
			'seeded'           => 0,
			'overwritten'      => 0,
			'skipped_has_set'  => 0,
			'skipped_no_price' => 0,
		);

		do {
			$products = $provider->get_products( $page, $limit );
			$count    = count( $products );

			foreach ( $products as $product ) {
				if ( ! $provider->is_listed( $product ) ) {
					continue;
				}

				$regular = (string) $product->get_regular_price();
				$has_set = '' !== (string) $product->get_meta( Anchor::PRICE_KEY, true );

				if ( '' === $regular ) {
					++$counts['skipped_no_price'];
					continue;
				}

				if ( $has_set && ! $force ) {
					++$counts['skipped_has_set'];
					continue;
				}

				++$counts[ $has_set ? 'overwritten' : 'seeded' ];

				if ( $dry_run ) {
					continue;
				}

				$product->update_meta_data( Anchor::PRICE_KEY, $regular );
				$product->update_meta_data( Anchor::DATE_KEY, $date );
				$product->save_meta_data();
			}

			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}

			++$page;
		} while ( $count === $limit );

		return $counts;
	}
}

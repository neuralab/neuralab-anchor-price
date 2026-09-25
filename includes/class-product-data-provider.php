<?php
/**
 * Product data provider.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Paginated product loading, adapted from woo-agentic-commerce-feeds.
 * Loads simple products and variations only: variable parents have no price
 * of their own, grouped and external products are out of scope.
 */
final class ProductDataProvider {
	/**
	 * Get one page of products.
	 *
	 * The raw page is returned unfiltered so callers can detect the last page
	 * by count. Use is_listed() to drop rows that should not be processed.
	 *
	 * @param int $page  Page number, starting at 1.
	 * @param int $limit Products per page.
	 *
	 * @return WC_Product[]
	 */
	public function get_products( int $page, int $limit ): array {
		return wc_get_products(
			array(
				'status'  => 'publish',
				'type'    => array( 'simple', 'variation' ),
				'limit'   => max( 1, $limit ),
				'page'    => max( 1, $page ),
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);
	}

	/**
	 * Whether a product is publicly listed: variations need a published parent.
	 *
	 * @param WC_Product $product Product.
	 *
	 * @return bool
	 */
	public function is_listed( WC_Product $product ): bool {
		if ( ! $product->is_type( 'variation' ) ) {
			return true;
		}

		return 'publish' === get_post_status( $product->get_parent_id() );
	}
}

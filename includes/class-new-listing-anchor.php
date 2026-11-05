<?php
/**
 * Automatic anchor price for new listings.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Clause 1.3: a product first listed after the default anchor date anchors
 * at its first listing price and that date. When a new listing is saved as
 * published with a regular price and no anchor price yet, this sets the
 * anchor to the current regular price (never the sale price) and the
 * listing date.
 *
 * Products that already have an anchor price are never touched. Products
 * listed on or before the default date are left to seed-anchor-prices or
 * manual entry.
 */
final class NewListingAnchor {
	/**
	 * Register hooks. Runs before WooCommerce writes the product, so the meta
	 * is saved together with it and no second save is needed. Variations
	 * fire the same hook (their object type is also "product").
	 */
	public function register(): void {
		add_action( 'woocommerce_before_product_object_save', array( $this, 'before_product_save' ) );
	}

	/**
	 * Simple products and variations; variable parents pass the check on to
	 * their variations when published, since those aren't saved again then.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public function before_product_save( $product ): void {
		if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status() ) {
			return;
		}

		if ( $product->is_type( 'variation' ) ) {
			$this->before_variation_save( $product );
			return;
		}

		if ( $product->is_type( 'variable' ) ) {
			$changes = $product->get_changes();

			if ( isset( $changes['status'] ) ) {
				$this->apply_to_variations( $product );
			}

			return;
		}

		if ( $this->needs_anchor( $product ) ) {
			$this->set_anchor( $product );
		}
	}

	/**
	 * Variations saved on their own: only under a published parent.
	 *
	 * @param WC_Product $variation Variation being saved.
	 */
	private function before_variation_save( WC_Product $variation ): void {
		if ( 'publish' !== get_post_status( $variation->get_parent_id() ) ) {
			return;
		}

		if ( $this->needs_anchor( $variation ) ) {
			$this->set_anchor( $variation );
		}
	}

	/**
	 * Set anchors on a variable product's variations when the parent goes live.
	 *
	 * @param WC_Product $variable Variable product being published.
	 */
	private function apply_to_variations( WC_Product $variable ): void {
		foreach ( $variable->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );

			if ( $variation instanceof WC_Product && $this->needs_anchor( $variation ) ) {
				$this->set_anchor( $variation );
				$variation->save_meta_data();
			}
		}
	}

	/**
	 * Whether a product should get an automatic anchor price.
	 *
	 * @param WC_Product $product Simple product or variation.
	 *
	 * @return bool
	 */
	private function needs_anchor( WC_Product $product ): bool {
		return Anchor::supports( $product )
			&& 'publish' === $product->get_status()
			&& '' === (string) $product->get_meta( Anchor::PRICE_KEY, true )
			&& '' !== Anchor::seed_price( $product )
			&& Anchor::is_new_listing( $product );
	}

	/**
	 * Store the current regular price (or the seed price filter's value) and
	 * the listing date as the anchor.
	 *
	 * @param WC_Product $product Simple product or variation.
	 */
	private function set_anchor( WC_Product $product ): void {
		$product->update_meta_data( Anchor::PRICE_KEY, Anchor::seed_price( $product ) );
		$product->update_meta_data( Anchor::DATE_KEY, Anchor::listing_date( $product ) );
	}
}

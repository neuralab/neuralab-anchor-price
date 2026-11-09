<?php
/**
 * Anchor price shortcode.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * [neuralab_anchor_price] prints a product's anchor price in content that is
 * not a product template: banners, landing pages, promo blocks (Odluka 1.4).
 *
 * Attributes:
 * - id:         product or variation ID
 * - sku:        product or variation SKU, used when id is empty
 * - show_price: "yes" prints the full price markup (current price + anchor price)
 *
 * Without id or sku, the current global product is used.
 */
final class Shortcode {
	const TAG = 'neuralab_anchor_price';

	/**
	 * Register the shortcode.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 *
	 * @return string Empty string when the product has no anchor price.
	 */
	public function render( $atts ): string {
		if ( ! Gate::is_enabled( Gate::CONTEXT_SHORTCODE ) ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'id'         => '',
				'sku'        => '',
				'show_price' => 'no',
			),
			$atts,
			self::TAG
		);

		$product = $this->find_product( $atts );

		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		// get_price_html() already carries the anchor price through PriceDisplay.
		if ( 'yes' === $atts['show_price'] ) {
			return '<span class="nap-price">' . $product->get_price_html() . '</span>';
		}

		return trim( ( new PriceDisplay() )->render( $product, 'shortcode' ) );
	}

	/**
	 * Find the product from shortcode attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 *
	 * @return WC_Product|null
	 */
	private function find_product( array $atts ): ?WC_Product {
		$id = absint( $atts['id'] );

		if ( ! $id && '' !== $atts['sku'] ) {
			$id = (int) wc_get_product_id_by_sku( sanitize_text_field( $atts['sku'] ) );
		}

		if ( ! $id ) {
			global $product;

			return $product instanceof WC_Product ? $product : null;
		}

		$found = wc_get_product( $id );

		return $found instanceof WC_Product ? $found : null;
	}
}

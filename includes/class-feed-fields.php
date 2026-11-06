<?php
/**
 * Feed row builder.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use Closure;
use WC_Product;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a product into one feed row using the `feed_fields` map from
 * config.php, then passes the row through `neuralab_anchor_price_feed_fields`.
 */
final class FeedFields {
	/**
	 * Build a feed row for a product.
	 *
	 * @param WC_Product $product Simple product or variation.
	 *
	 * @return array<string, string>
	 */
	public function build( WC_Product $product ): array {
		$map    = (array) Config::get( 'feed_fields' );
		$anchor = Anchor::get( $product );
		$fields = array();

		foreach ( $map as $column => $source ) {
			$fields[ (string) $column ] = $this->resolve( $source, $product, $anchor );
		}

		/**
		 * Filter a feed row before it is written.
		 *
		 * @param array<string, string> $fields  Row, keyed by XML element name.
		 * @param WC_Product            $product Product.
		 * @param string                $context Feed context; always `webshop` in the MVP.
		 */
		$fields = (array) apply_filters( 'neuralab_anchor_price_feed_fields', $fields, $product, 'webshop' );

		return array_map( 'strval', $fields );
	}

	/**
	 * Resolve one source definition.
	 *
	 * @param mixed      $source  Source from config.
	 * @param WC_Product $product Product.
	 * @param array|null $anchor  Anchor data.
	 *
	 * @return string
	 */
	private function resolve( $source, WC_Product $product, ?array $anchor ): string {
		if ( $source instanceof Closure ) {
			return (string) $source( $product );
		}

		$source = (string) $source;

		if ( '' === $source ) {
			return '';
		}

		if ( str_contains( $source, ':' ) ) {
			list( $type, $key ) = explode( ':', $source, 2 );

			switch ( $type ) {
				case 'meta':
					return $this->meta( $product, $key );
				case 'attribute':
					return $this->text( (string) $product->get_attribute( $key ) );
				case 'taxonomy':
					return $this->terms( $product, $key );
			}

			return '';
		}

		switch ( $source ) {
			case 'sku':
				return $this->text( (string) $product->get_sku() );
			case 'gtin':
				return $this->text( (string) $product->get_global_unique_id() );
			case 'name':
				return $this->name( $product );
			case 'price':
				return $this->decimal( $product, (string) $product->get_price() );
			case 'regular_price':
				return $this->decimal( $product, (string) $product->get_regular_price() );
			case 'on_sale':
				return $product->is_on_sale() ? 'da' : 'ne';
			case 'sale_name':
				// Paired with on_sale: when that says "da", the form of sale must be named.
				return $product->is_on_sale() ? $this->sale_name( $product ) : '';
			case 'anchor_price':
				return is_null( $anchor ) ? '' : $this->decimal( $product, $anchor['price'] );
			case 'anchor_date':
				return is_null( $anchor ) ? '' : $anchor['date'];
		}

		return '';
	}

	/**
	 * Product name; variations get their attribute summary appended.
	 *
	 * @param WC_Product $product Product.
	 *
	 * @return string
	 */
	private function name( WC_Product $product ): string {
		if ( ! $product instanceof WC_Product_Variation ) {
			return $this->text( (string) $product->get_name() );
		}

		// Built from the parent, because WooCommerce only puts attributes into
		// some variation titles depending on their count.
		$parent     = wc_get_product( $product->get_parent_id() );
		$name       = $parent ? $this->text( (string) $parent->get_name() ) : $this->text( (string) $product->get_name() );
		$attributes = $this->text( wp_strip_all_tags( wc_get_formatted_variation( $product, true, false ) ) );

		return '' === $attributes ? $name : $name . ' - ' . $attributes;
	}

	/**
	 * The product's own sale name (variations fall back to the parent), or the
	 * `sale_name` config default.
	 *
	 * @param WC_Product $product Product.
	 *
	 * @return string
	 */
	private function sale_name( WC_Product $product ): string {
		$name = $this->meta( $product, Anchor::SALE_NAME_KEY );

		return '' === $name ? (string) Config::get( 'sale_name' ) : $name;
	}

	/**
	 * Meta value; variations fall back to the parent product.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 *
	 * @return string
	 */
	private function meta( WC_Product $product, string $key ): string {
		$value = $product->get_meta( $key, true );

		if ( ( '' === $value || false === $value ) && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$value  = $parent ? $parent->get_meta( $key, true ) : '';
		}

		return is_scalar( $value ) ? $this->text( (string) $value ) : '';
	}

	/**
	 * Term names of a taxonomy, read from the parent for variations.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $taxonomy Taxonomy.
	 *
	 * @return string
	 */
	private function terms( WC_Product $product, string $taxonomy ): string {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}

		$post_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$names   = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );

		if ( is_wp_error( $names ) || empty( $names ) ) {
			return '';
		}

		return $this->text( implode( ', ', $names ) );
	}

	/**
	 * Price as a plain decimal with a dot, in the store's display tax basis.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $price   Raw price.
	 *
	 * @return string
	 */
	private function decimal( WC_Product $product, string $price ): string {
		if ( '' === $price ) {
			return '';
		}

		$amount = (float) wc_get_price_to_display( $product, array( 'price' => (float) $price ) );

		return number_format( $amount, wc_get_price_decimals(), '.', '' );
	}

	/**
	 * Decode HTML entities WordPress stores in titles and terms.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function text( string $value ): string {
		return trim( wp_specialchars_decode( $value, ENT_QUOTES ) );
	}
}

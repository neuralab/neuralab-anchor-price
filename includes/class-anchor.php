<?php
/**
 * Anchor price data.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use DateTimeImmutable;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Single place that knows where the anchor price and date are stored and
 * which product types carry them. Variable products hold no anchor data;
 * their variations do.
 */
final class Anchor {
	const PRICE_KEY = '_nap_anchor_price';
	const DATE_KEY  = '_nap_anchor_date';

	/**
	 * Name of the special form of sale, shown in the feed while on sale.
	 */
	const SALE_NAME_KEY = '_nap_sale_name';

	/**
	 * Whether a product type carries its own anchor price.
	 *
	 * @param WC_Product $product Product.
	 *
	 * @return bool
	 */
	public static function supports( WC_Product $product ): bool {
		return $product->is_type( array( 'simple', 'variation' ) );
	}

	/**
	 * Get the anchor price and date for a product.
	 *
	 * @param WC_Product $product Product.
	 *
	 * @return array|null Array with `price` (string) and `date` (Y-m-d), or null when not set.
	 */
	public static function get( WC_Product $product ): ?array {
		if ( ! self::supports( $product ) ) {
			return null;
		}

		$price = (string) $product->get_meta( self::PRICE_KEY, true );

		if ( '' === $price ) {
			return null;
		}

		$date = self::sanitize_date( (string) $product->get_meta( self::DATE_KEY, true ) );

		return array(
			'price' => $price,
			'date'  => '' === $date ? self::default_date() : $date,
		);
	}

	/**
	 * Get the default anchor date.
	 *
	 * @return string
	 */
	public static function default_date(): string {
		return (string) Config::get( 'default_anchor_date' );
	}

	/**
	 * Price copied into the anchor price by seed-anchor-prices and for new
	 * listings: the regular price (never the sale price, clause 1.3).
	 *
	 * @param WC_Product $product Simple product or variation.
	 *
	 * @return string Decimal price, or '' when the product has none (it is then skipped).
	 */
	public static function seed_price( WC_Product $product ): string {
		/**
		 * Filter the price used to fill in an empty anchor price.
		 *
		 * For stores whose selling price is calculated outside WooCommerce's
		 * regular price. Return '' to skip the product.
		 *
		 * @param string     $price   Regular price.
		 * @param WC_Product $product Simple product or variation.
		 */
		return (string) apply_filters( 'neuralab_anchor_price_seed_price', (string) $product->get_regular_price(), $product );
	}

	/**
	 * Anchor date for a product that has none yet (clause 1.3).
	 *
	 * Products first listed on or before the default date anchor at the
	 * default date; products listed later anchor at their own listing date.
	 * A variation counts as listed when both it and its parent exist, so the
	 * later of the two creation dates is used.
	 *
	 * @param WC_Product $product Simple product or variation.
	 *
	 * @return string Date in Y-m-d, site timezone.
	 */
	public static function listing_date( WC_Product $product ): string {
		$dates   = array();
		$created = $product->get_date_created();

		if ( $created ) {
			$dates[] = $created->date( 'Y-m-d' );
		}

		if ( $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( $parent && $parent->get_date_created() ) {
				$dates[] = $parent->get_date_created()->date( 'Y-m-d' );
			}
		}

		$listed  = empty( $dates ) ? wp_date( 'Y-m-d' ) : max( $dates );
		$default = self::default_date();

		return $listed > $default ? $listed : $default;
	}

	/**
	 * Whether a product counts as a new listing: first listed after the default date.
	 *
	 * @param WC_Product $product Simple product or variation.
	 *
	 * @return bool
	 */
	public static function is_new_listing( WC_Product $product ): bool {
		return self::listing_date( $product ) > self::default_date();
	}

	/**
	 * Return the date if it is a valid Y-m-d date, otherwise an empty string.
	 *
	 * @param string $date Date string.
	 *
	 * @return string
	 */
	public static function sanitize_date( string $date ): string {
		$date   = trim( $date );
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		if ( false === $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return '';
		}

		return $date;
	}

	/**
	 * Format a Y-m-d date for display.
	 *
	 * @param string $date   Date in Y-m-d.
	 * @param string $format PHP date format.
	 *
	 * @return string
	 */
	public static function format_date( string $date, string $format ): string {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		if ( false === $parsed ) {
			return $date;
		}

		return (string) wp_date( $format, $parsed->getTimestamp() );
	}
}

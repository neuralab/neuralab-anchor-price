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

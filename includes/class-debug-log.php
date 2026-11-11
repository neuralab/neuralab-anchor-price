<?php
/**
 * Debug log.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to the PHP error log, only when WP_DEBUG and WP_DEBUG_LOG are on.
 */
final class DebugLog {
	/**
	 * Write one line.
	 *
	 * @param string $message Message.
	 */
	public static function write( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'neuralab-anchor-price: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only runs when WP_DEBUG_LOG is on.
		}
	}
}

<?php
/**
 * On/off switch for the plugin's public output.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the `neuralab_anchor_price_enabled` filter whether the anchor price
 * display and the public price list are on. On unless something turns them off.
 *
 * Call it when a hook runs, never while the plugin loads: conditions such as
 * the current language are not known that early.
 */
final class Gate {
	const CONTEXT_DISPLAY   = 'display';
	const CONTEXT_SHORTCODE = 'shortcode';
	const CONTEXT_FEED      = 'feed';

	/**
	 * Whether the plugin is on for a context.
	 *
	 * @param string $context display, shortcode or feed.
	 *
	 * @return bool
	 */
	public static function is_enabled( string $context = self::CONTEXT_DISPLAY ): bool {
		/**
		 * Filter whether the plugin is on.
		 *
		 * Return true to keep it on, false to turn it off. The plugin does not
		 * care why: language, currency, domain, anything. Return `$enabled`
		 * when the condition does not apply, and turn it off only when the
		 * condition is positively met.
		 *
		 * Controls the anchor price on product, cart and checkout pages, the
		 * shortcode and the public price list. Anchor price data (admin fields,
		 * automatic anchors for new products) and `feed generate` are not
		 * affected.
		 *
		 * @param bool   $enabled Whether the plugin is on. Default true.
		 * @param string $context display, shortcode or feed.
		 */
		return (bool) apply_filters( 'neuralab_anchor_price_enabled', true, $context );
	}
}

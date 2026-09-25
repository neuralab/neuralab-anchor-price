<?php
/**
 * Configuration access.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Reads config.php once per request and passes it through the
 * `neuralab_anchor_price_config` filter.
 */
final class Config {
	/**
	 * Loaded configuration.
	 *
	 * @var array|null
	 */
	private static $config = null;

	/**
	 * Get a configuration value.
	 *
	 * @param string $key Configuration key.
	 *
	 * @return mixed
	 */
	public static function get( string $key ) {
		$config = self::all();

		return isset( $config[ $key ] ) ? $config[ $key ] : null;
	}

	/**
	 * Get the whole configuration.
	 *
	 * @return array
	 */
	public static function all(): array {
		if ( ! is_null( self::$config ) ) {
			return self::$config;
		}

		$config = require NEURALAB_ANCHOR_PRICE_DIR . 'config.php';

		/**
		 * Filter the plugin configuration.
		 *
		 * Safe to use from a theme's functions.php or a mu-plugin.
		 *
		 * @param array $config Configuration from config.php.
		 */
		$config = (array) apply_filters( 'neuralab_anchor_price_config', $config );

		// Themes load after plugins. Caching before that would lock out
		// filters added in functions.php, so early reads are not cached.
		if ( did_action( 'after_setup_theme' ) ) {
			self::$config = $config;
		}

		return $config;
	}
}

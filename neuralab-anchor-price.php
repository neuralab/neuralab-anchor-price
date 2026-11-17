<?php
/**
 * Plugin Name: Neuralab Anchor Price
 * Plugin URI: https://www.neuralab.net
 * Description: Croatian anchor price (sidrena cijena) display and daily XML price list feed for WooCommerce (NN 101/26).
 * Version: 0.4.0-rc1
 * License: GPL-2.0-or-later
 * Author: development@neuralab.net
 * Author URI: https://www.neuralab.net
 * Text Domain: neuralab-anchor-price
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 9.2
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

use NeuralabAnchorPrice\Cli;
use NeuralabAnchorPrice\FeedEndpoint;
use NeuralabAnchorPrice\NewListingAnchor;
use NeuralabAnchorPrice\PriceDisplay;
use NeuralabAnchorPrice\ProductFields;
use NeuralabAnchorPrice\Shortcode;

defined( 'ABSPATH' ) || exit;

// The Version header above is the only place the version is set.
define( 'NEURALAB_ANCHOR_PRICE_VERSION', get_file_data( __FILE__, array( 'Version' => 'Version' ) )['Version'] );
define( 'NEURALAB_ANCHOR_PRICE_FILE', __FILE__ );
define( 'NEURALAB_ANCHOR_PRICE_DIR', plugin_dir_path( __FILE__ ) );

// Class files only declare classes; nothing runs until neuralab_anchor_price_init().
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-config.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-gate.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-anchor.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-product-fields.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-price-display.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-shortcode.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-product-data-provider.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-feed-fields.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-debug-log.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-sources.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-feed-storage.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-feed-file-writer.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-xml-file-writer.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-feed-generator.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-feed-endpoint.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-seeder.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-importer.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-sale-name.php';
require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-new-listing-anchor.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once NEURALAB_ANCHOR_PRICE_DIR . 'includes/class-cli.php';
}

register_activation_hook( __FILE__, 'neuralab_anchor_price_activate' );
register_deactivation_hook( __FILE__, 'neuralab_anchor_price_deactivate' );

add_action( 'before_woocommerce_init', 'neuralab_anchor_price_declare_hpos' );
add_action( 'plugins_loaded', 'neuralab_anchor_price_init' );
add_action( 'init', 'neuralab_anchor_price_load_textdomain' );

/**
 * Starts the plugin once all plugins are loaded.
 *
 * Bails with an admin notice if WooCommerce is not active. Otherwise each
 * component registers its own hooks.
 *
 * The /cjenik/ route needs no deploy failsafe: FeedEndpoint flushes rewrite
 * rules on the first request whenever its stored path is missing or changed,
 * so a plugin copied in without activation still works.
 */
function neuralab_anchor_price_init(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>'
					. esc_html__( 'Neuralab Anchor Price requires WooCommerce to be active.', 'neuralab-anchor-price' )
					. '</p></div>';
			}
		);
		return;
	}

	( new ProductFields() )->register();
	( new PriceDisplay() )->register();
	( new Shortcode() )->register();
	( new FeedEndpoint() )->register();
	( new NewListingAnchor() )->register();

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		Cli::register();
	}
}

/**
 * Loads the translations shipped in /languages.
 */
function neuralab_anchor_price_load_textdomain(): void {
	load_plugin_textdomain( 'neuralab-anchor-price', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

/**
 * Declares HPOS compatibility; the plugin never touches orders.
 */
function neuralab_anchor_price_declare_hpos(): void {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}

/**
 * Runs on activation: registers the public price list route on the next request.
 */
function neuralab_anchor_price_activate(): void {
	FeedEndpoint::schedule_rewrite_flush();
}

/**
 * Runs on deactivation: removes the public price list route.
 *
 * Our rules are still registered in this request, so a flush would keep them.
 * Deleting the option makes WordPress rebuild the rules without the plugin.
 */
function neuralab_anchor_price_deactivate(): void {
	delete_option( 'rewrite_rules' );
}

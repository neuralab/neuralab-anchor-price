<?php
/**
 * Front-end anchor price display.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * Appends the anchor price after whatever price markup the theme and other
 * plugins produced. Runs late and never replaces existing output.
 */
final class PriceDisplay {
	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'woocommerce_get_price_html', array( $this, 'product_price_html' ), 999, 2 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 999, 2 );
		add_filter( 'woocommerce_checkout_cart_item_quantity', array( $this, 'checkout_item_quantity' ), 999, 2 );
		add_filter( 'woocommerce_show_variation_price', array( $this, 'show_variation_price' ), 999, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_style' ) );
	}

	/**
	 * Append the anchor price to product price markup (single, loop, variation).
	 *
	 * @param string     $html    Price markup.
	 * @param WC_Product $product Product.
	 *
	 * @return string
	 */
	public function product_price_html( $html, $product ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $html;
		}

		if ( ! Gate::is_enabled() ) {
			return $html;
		}

		if ( ! $product instanceof WC_Product ) {
			return $html;
		}

		return $html . $this->render( $product, 'product' );
	}

	/**
	 * Append the anchor price to classic cart and mini-cart item prices.
	 *
	 * @param string $html      Price markup.
	 * @param array  $cart_item Cart item.
	 * @param string $context   Display context passed to the template.
	 *
	 * @return string
	 */
	public function cart_item_price( $html, $cart_item, $context = 'cart' ) {
		if ( ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
			return $html;
		}

		if ( ! Gate::is_enabled() ) {
			return $html;
		}

		// WooCommerce passes the cart item key as the third argument.
		$context = in_array( $context, array( 'cart', 'checkout' ), true ) ? $context : 'cart';

		return $html . $this->render( $cart_item['data'], $context );
	}

	/**
	 * Append the anchor price to the classic checkout order summary.
	 *
	 * The summary shows line subtotals and never runs woocommerce_cart_item_price.
	 * This filter only runs in the checkout template, so the cart isn't affected.
	 *
	 * @param string $html      Quantity markup.
	 * @param array  $cart_item Cart item.
	 *
	 * @return string
	 */
	public function checkout_item_quantity( $html, $cart_item ) {
		return $this->cart_item_price( $html, $cart_item, 'checkout' );
	}

	/**
	 * Show variation price markup when the variation has an anchor price.
	 *
	 * WooCommerce hides the variation price when all variations cost the
	 * same, which would also hide the anchor price.
	 *
	 * @param bool                 $show      Whether to show the price.
	 * @param WC_Product_Variable  $product   Parent product.
	 * @param WC_Product_Variation $variation Variation.
	 *
	 * @return bool
	 */
	public function show_variation_price( $show, $product, $variation ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( Gate::is_enabled() && $variation instanceof WC_Product && null !== Anchor::get( $variation ) ) {
			return true;
		}

		return $show;
	}

	/**
	 * Print the configured CSS. An empty `display_css` leaves styling to the theme.
	 */
	public function enqueue_style(): void {
		if ( ! Gate::is_enabled() ) {
			return;
		}

		$css = trim( (string) Config::get( 'display_css' ) );

		if ( '' === $css ) {
			return;
		}

		wp_register_style( 'nap-anchor-price', false, array(), NEURALAB_ANCHOR_PRICE_VERSION );
		wp_enqueue_style( 'nap-anchor-price' );
		wp_add_inline_style( 'nap-anchor-price', $css );
	}

	/**
	 * Build the anchor price markup for a product.
	 *
	 * Rendered through templates/anchor-price.php, which a theme can override
	 * at yourtheme/neuralab-anchor-price/anchor-price.php.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $context Where it is shown: product, cart, checkout or shortcode.
	 *
	 * @return string Empty string when the product has no anchor price.
	 */
	public function render( WC_Product $product, string $context = 'product' ): string {
		$anchor = Anchor::get( $product );

		if ( is_null( $anchor ) ) {
			return '';
		}

		$price = wc_price( wc_get_price_to_display( $product, array( 'price' => (float) $anchor['price'] ) ) );
		$date  = Anchor::format_date( $anchor['date'], (string) Config::get( 'display_date_format' ) );
		$label = str_replace(
			array( '{date}', '{price}' ),
			array( esc_html( $date ), $price ),
			esc_html( (string) Config::get( 'display_label' ) )
		);

		$html = wc_get_template_html(
			'anchor-price.php',
			array(
				'product' => $product,
				'anchor'  => $anchor,
				'context' => $context,
				'label'   => $label,
				'date'    => $date,
				'price'   => $price,
			),
			'neuralab-anchor-price/',
			NEURALAB_ANCHOR_PRICE_DIR . 'templates/'
		);

		$html = '' === trim( $html ) ? '' : ' ' . trim( $html );

		/**
		 * Filter the anchor price markup.
		 *
		 * @param string     $html    Markup.
		 * @param WC_Product $product Product.
		 * @param array      $anchor  Raw anchor price and date (Y-m-d).
		 * @param string     $context product, cart, checkout or shortcode.
		 */
		return (string) apply_filters( 'neuralab_anchor_price_html', $html, $product, $anchor, $context );
	}
}

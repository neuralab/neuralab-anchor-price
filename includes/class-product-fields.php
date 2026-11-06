<?php
/**
 * Anchor price fields on the product edit screen.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;
use WC_Product_Variation;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Simple products get the fields in the General tab, variations get them in
 * each variation's pricing row. Variable parents get none.
 *
 * Nonces are verified by WooCommerce before the process hooks used here run.
 */
final class ProductFields {
	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_simple_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_simple_fields' ) );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation_fields' ), 10, 2 );
	}

	/**
	 * Render fields for simple products.
	 */
	public function render_simple_fields(): void {
		global $product_object;

		if ( ! $product_object instanceof WC_Product ) {
			return;
		}

		echo '<div class="options_group show_if_simple">';

		woocommerce_wp_text_input(
			array(
				'id'          => Anchor::PRICE_KEY,
				'label'       => $this->price_label(),
				'data_type'   => 'price',
				'value'       => (string) $product_object->get_meta( Anchor::PRICE_KEY, true ),
				'desc_tip'    => true,
				'description' => $this->price_help(),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'          => Anchor::DATE_KEY,
				'label'       => __( 'Anchor date', 'neuralab-anchor-price' ),
				'type'        => 'date',
				'class'       => 'short',
				// WooCommerce floats text inputs but not date inputs; match them so the help tip lines up.
				// Width comes from WooCommerce's own .short rule, same as the price field.
				'style'       => 'float:left;',
				'value'       => (string) $product_object->get_meta( Anchor::DATE_KEY, true ),
				'placeholder' => Anchor::default_date(),
				'desc_tip'    => true,
				'description' => $this->date_help(),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'          => Anchor::SALE_NAME_KEY,
				'label'       => __( 'Sale name', 'neuralab-anchor-price' ),
				'value'       => (string) $product_object->get_meta( Anchor::SALE_NAME_KEY, true ),
				'placeholder' => (string) Config::get( 'sale_name' ),
				'desc_tip'    => true,
				'description' => $this->sale_name_help(),
			)
		);

		echo '</div>';
	}

	/**
	 * Save fields for simple products.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public function save_simple_fields( WC_Product $product ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce.
		if ( ! isset( $_POST[ Anchor::PRICE_KEY ], $_POST[ Anchor::DATE_KEY ] ) ) {
			return;
		}

		$this->save(
			$product,
			sanitize_text_field( wp_unslash( $_POST[ Anchor::PRICE_KEY ] ) ),
			sanitize_text_field( wp_unslash( $_POST[ Anchor::DATE_KEY ] ) ),
			isset( $_POST[ Anchor::SALE_NAME_KEY ] ) ? sanitize_text_field( wp_unslash( $_POST[ Anchor::SALE_NAME_KEY ] ) ) : null
		);
		// phpcs:enable
	}

	/**
	 * Render fields for a variation.
	 *
	 * @param int     $loop           Variation index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post.
	 */
	public function render_variation_fields( $loop, $variation_data, $variation ): void {
		$product = wc_get_product( $variation->ID );

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		woocommerce_wp_text_input(
			array(
				'id'            => Anchor::PRICE_KEY . $loop,
				'name'          => Anchor::PRICE_KEY . '[' . $loop . ']',
				'label'         => $this->price_label(),
				'data_type'     => 'price',
				'value'         => (string) $product->get_meta( Anchor::PRICE_KEY, true ),
				'wrapper_class' => 'form-row form-row-first',
				'desc_tip'      => true,
				'description'   => $this->price_help(),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'            => Anchor::DATE_KEY . $loop,
				'name'          => Anchor::DATE_KEY . '[' . $loop . ']',
				'label'         => __( 'Anchor date', 'neuralab-anchor-price' ),
				'type'          => 'date',
				'value'         => (string) $product->get_meta( Anchor::DATE_KEY, true ),
				'placeholder'   => Anchor::default_date(),
				'wrapper_class' => 'form-row form-row-last',
				'desc_tip'      => true,
				'description'   => $this->date_help(),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'            => Anchor::SALE_NAME_KEY . $loop,
				'name'          => Anchor::SALE_NAME_KEY . '[' . $loop . ']',
				'label'         => __( 'Sale name', 'neuralab-anchor-price' ),
				'value'         => (string) $product->get_meta( Anchor::SALE_NAME_KEY, true ),
				'placeholder'   => (string) Config::get( 'sale_name' ),
				'wrapper_class' => 'form-row form-row-full',
				'desc_tip'      => true,
				'description'   => $this->sale_name_help(),
			)
		);
	}

	/**
	 * Save fields for a variation.
	 *
	 * @param WC_Product_Variation $variation Variation being saved.
	 * @param int                  $i         Variation index.
	 */
	public function save_variation_fields( $variation, $i ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce.
		if ( ! isset( $_POST[ Anchor::PRICE_KEY ][ $i ], $_POST[ Anchor::DATE_KEY ][ $i ] ) ) {
			return;
		}

		$this->save(
			$variation,
			sanitize_text_field( wp_unslash( $_POST[ Anchor::PRICE_KEY ][ $i ] ) ),
			sanitize_text_field( wp_unslash( $_POST[ Anchor::DATE_KEY ][ $i ] ) ),
			isset( $_POST[ Anchor::SALE_NAME_KEY ][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST[ Anchor::SALE_NAME_KEY ][ $i ] ) ) : null
		);
		// phpcs:enable
	}

	/**
	 * Store anchor meta on the product object. WooCommerce saves it afterwards.
	 *
	 * @param WC_Product  $product Product.
	 * @param string      $price   Raw price input.
	 * @param string      $date    Raw date input.
	 * @param string|null $sale_name Sale name; null when the field wasn't posted, which leaves it as is.
	 */
	private function save( WC_Product $product, string $price, string $date, ?string $sale_name = null ): void {
		$price = '' === $price ? '' : (string) wc_format_decimal( $price );
		$date  = Anchor::sanitize_date( $date );

		if ( '' === $price ) {
			$product->delete_meta_data( Anchor::PRICE_KEY );
		} else {
			$product->update_meta_data( Anchor::PRICE_KEY, $price );
		}

		if ( '' === $date ) {
			$product->delete_meta_data( Anchor::DATE_KEY );
		} else {
			$product->update_meta_data( Anchor::DATE_KEY, $date );
		}

		if ( null === $sale_name ) {
			return;
		}

		if ( '' === $sale_name ) {
			$product->delete_meta_data( Anchor::SALE_NAME_KEY );
		} else {
			$product->update_meta_data( Anchor::SALE_NAME_KEY, $sale_name );
		}
	}

	/**
	 * Anchor price field label.
	 *
	 * @return string
	 */
	private function price_label(): string {
		/* translators: %s: currency symbol */
		return sprintf( __( 'Anchor price (%s)', 'neuralab-anchor-price' ), get_woocommerce_currency_symbol() );
	}

	/**
	 * Anchor price help text, summarising Odluka clause 1.3.
	 *
	 * @return string
	 */
	private function price_help(): string {
		return __( 'Regular price on the anchor date, not a sale price. Loyalty or cash discounts do not count. If the product was out of stock that day, use the price recorded in the system. New products (first listed after the default anchor date) get their regular price and listing date filled in automatically when first published with a price.', 'neuralab-anchor-price' );
	}

	/**
	 * Anchor date help text.
	 *
	 * @return string
	 */
	private function date_help(): string {
		return sprintf(
			/* translators: %s: default anchor date */
			__( 'Date the anchor price applies to. Leave empty for %s. FMCG products (food, drinks, cosmetics, cleaning and household items) use 2025-05-02; new listings use their first listing date.', 'neuralab-anchor-price' ),
			Anchor::default_date()
		);
	}

	/**
	 * Sale name help text.
	 *
	 * @return string
	 */
	private function sale_name_help(): string {
		return __( 'Name of the promotion for the price list, e.g. Black Friday. Used only while the product is on sale. Leave empty for the default name. Clear it when the promotion ends. Bulk: wp neuralab-anchor-price sale-name.', 'neuralab-anchor-price' );
	}
}

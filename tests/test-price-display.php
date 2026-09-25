<?php
/**
 * Tests for PriceDisplay and Shortcode — the on-page anchor price (clauses 1, 1.1, 1.4).
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\PriceDisplay;

class Test_PriceDisplay extends TestCase {

	/**
	 * Default wording follows the Ministry's example: "Cijena na 10. 9. 2026.".
	 */
	public function test_default_output(): void {
		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );

		$this->assertSame( 'Cijena na 2. 5. 2025.: 19,99 €', $this->text( ( new PriceDisplay() )->render( $product ) ) );
	}

	/**
	 * The anchor line is appended after existing price markup, including output
	 * from other plugins (e.g. a 30-day lowest price line), never replacing it.
	 */
	public function test_appends_after_other_price_filters(): void {
		add_filter(
			'woocommerce_get_price_html',
			function ( $html ) {
				return $html . '<span class="lowest-30">Najniža cijena u 30 dana: 17,00 €</span>';
			},
			10
		);

		$html = $this->create_simple( '20', '18', '19.99' )->get_price_html();

		$this->assertStringContainsString( '<del', $html, 'Original sale markup is kept' );
		$this->assertStringContainsString( 'lowest-30', $html, 'Other plugin output is kept' );
		$this->assertGreaterThan( strpos( $html, 'lowest-30' ), strpos( $html, 'nap-anchor-price' ), 'Anchor line comes last' );
	}

	/**
	 * Nothing extra for products without an anchor price or for variable parents.
	 */
	public function test_nothing_without_anchor(): void {
		$this->assertStringNotContainsString( 'nap-anchor-price', $this->create_simple( '20' )->get_price_html() );

		list( $parent ) = $this->create_variable( array( 'blue' => array( 'anchor' => '45' ) ) );
		$this->assertStringNotContainsString( 'nap-anchor-price', $parent->get_price_html() );
	}

	/**
	 * wp-admin screens are left alone (prices there are for editing).
	 */
	public function test_nothing_in_admin(): void {
		$product = $this->create_simple( '20', '', '19.99' );
		set_current_screen( 'edit-product' );

		$this->assertStringNotContainsString( 'nap-anchor-price', $product->get_price_html() );

		set_current_screen( 'front' );
	}

	/**
	 * Wording and date format come from config.
	 */
	public function test_wording_and_date_format_are_configurable(): void {
		$this->set_config(
			array(
				'display_label'       => 'Sidrena cijena ({date}): {price}',
				'display_date_format' => 'd.m.Y.',
			)
		);

		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );

		$this->assertSame( 'Sidrena cijena (02.05.2025.): 19,99 €', $this->text( ( new PriceDisplay() )->render( $product ) ) );
	}

	/**
	 * Context is exposed as a CSS class and passed to the markup filter.
	 */
	public function test_context_class_and_filter_argument(): void {
		$seen = array();

		add_filter(
			'neuralab_anchor_price_html',
			function ( $html, $product, $anchor, $context ) use ( &$seen ) {
				$seen[] = $context;
				return $html;
			},
			10,
			4
		);

		$product = $this->create_simple( '20', '', '19.99' );
		$display = new PriceDisplay();

		foreach ( array( 'product', 'cart', 'checkout', 'shortcode' ) as $context ) {
			$this->assertStringContainsString( "nap-anchor-price--$context", $display->render( $product, $context ) );
		}

		$this->assertSame( array( 'product', 'cart', 'checkout', 'shortcode' ), $seen );
	}

	/**
	 * Regression: WooCommerce passes the cart item key as the third argument of
	 * woocommerce_cart_item_price; it must not end up as the context.
	 */
	public function test_cart_item_key_is_not_used_as_context(): void {
		$product = $this->create_simple( '20', '', '19.99' );
		$html    = ( new PriceDisplay() )->cart_item_price( '20,00 €', array( 'data' => $product ), 'a1b2c3d4e5' );

		$this->assertStringContainsString( 'nap-anchor-price--cart', $html );
		$this->assertStringStartsWith( '20,00 €', $html );
	}

	/**
	 * When all variations cost the same, WooCommerce hides the variation price;
	 * variations with an anchor price must still show it.
	 */
	public function test_equal_price_variations_still_show_anchor(): void {
		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'anchor' => '39.90' ),
				'red'  => array(),
			)
		);

		$by_id = array_column( $parent->get_available_variations(), 'price_html', 'variation_id' );

		$this->assertStringContainsString( 'nap-anchor-price', $by_id[ $variations['blue']->get_id() ] );
		$this->assertSame( '', $by_id[ $variations['red']->get_id() ], 'Without an anchor price WooCommerce default applies' );
	}

	/**
	 * Shortcode: by ID, by SKU, full price, and nothing for unknown or unsupported products.
	 */
	public function test_shortcode(): void {
		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );
		$product->set_sku( 'nap-test-sku' );
		$product->save();

		list( $parent, $variations ) = $this->create_variable( array( 'blue' => array( 'anchor' => '39.90' ) ) );

		$this->assertSame( 'Cijena na 2. 5. 2025.: 19,99 €', $this->text( do_shortcode( '[neuralab_anchor_price id="' . $product->get_id() . '"]' ) ) );
		$this->assertSame( 'Cijena na 2. 5. 2025.: 19,99 €', $this->text( do_shortcode( '[neuralab_anchor_price sku="nap-test-sku"]' ) ) );
		$this->assertStringContainsString( '20,00 €', $this->text( do_shortcode( '[neuralab_anchor_price id="' . $product->get_id() . '" show_price="yes"]' ) ) );
		$this->assertStringContainsString( '39,90 €', $this->text( do_shortcode( '[neuralab_anchor_price id="' . $variations['blue']->get_id() . '"]' ) ) );

		foreach ( array( 'id="' . $parent->get_id() . '"', 'id="999999"', 'sku="nope"', '' ) as $atts ) {
			$this->assertSame( '', do_shortcode( "[neuralab_anchor_price $atts]" ), $atts );
		}
	}
}

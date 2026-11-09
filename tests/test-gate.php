<?php
/**
 * Tests for Gate — the `neuralab_anchor_price_enabled` switch.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\FeedEndpoint;
use NeuralabAnchorPrice\Gate;
use NeuralabAnchorPrice\PriceDisplay;

class Test_Gate extends TestCase {

	/**
	 * Turn the plugin off.
	 */
	private function disable(): void {
		add_filter( 'neuralab_anchor_price_enabled', '__return_false' );
	}

	/**
	 * On by default, in every context.
	 */
	public function test_enabled_by_default(): void {
		foreach ( array( 'display', 'shortcode', 'feed' ) as $context ) {
			$this->assertTrue( Gate::is_enabled( $context ) );
		}

		$this->assertStringContainsString( 'nap-anchor-price', $this->create_simple( '20', '', '19.99' )->get_price_html() );
	}

	/**
	 * The filter receives the context and can switch per context.
	 */
	public function test_filter_receives_context(): void {
		add_filter(
			'neuralab_anchor_price_enabled',
			function ( $enabled, $context ) {
				return 'feed' === $context ? false : $enabled;
			},
			10,
			2
		);

		$this->assertTrue( Gate::is_enabled( 'display' ) );
		$this->assertFalse( Gate::is_enabled( 'feed' ) );
	}

	/**
	 * Anything the filter returns is read as a boolean: null or '' means off.
	 */
	public function test_non_boolean_result_is_cast(): void {
		add_filter( 'neuralab_anchor_price_enabled', '__return_null' );

		$this->assertFalse( Gate::is_enabled() );
	}

	/**
	 * Off: product price markup is left exactly as it was.
	 */
	public function test_disabled_leaves_price_html_alone(): void {
		$product = $this->create_simple( '20', '', '19.99' );
		$before  = $product->get_price_html();

		$this->disable();

		$this->assertStringNotContainsString( 'nap-anchor-price', $product->get_price_html() );
		$this->assertStringContainsString( 'nap-anchor-price', $before );
	}

	/**
	 * Off: no anchor line in the cart or on the checkout summary.
	 */
	public function test_disabled_leaves_cart_alone(): void {
		$item = array( 'data' => $this->create_simple( '20', '', '19.99' ) );
		$this->disable();

		$display = new PriceDisplay();

		$this->assertSame( '<b>20</b>', $display->cart_item_price( '<b>20</b>', $item ) );
		$this->assertSame( '<b>1</b>', $display->checkout_item_quantity( '<b>1</b>', $item ) );
	}

	/**
	 * Off: WooCommerce keeps hiding the variation price when all variations cost the same.
	 */
	public function test_disabled_does_not_force_variation_price(): void {
		list( $parent, $variations ) = $this->create_variable( array( 'blue' => array( 'regular' => '45', 'anchor' => '40' ) ) );
		$display                     = new PriceDisplay();

		$this->assertTrue( $display->show_variation_price( false, $parent, $variations['blue'] ) );

		$this->disable();

		$this->assertFalse( $display->show_variation_price( false, $parent, $variations['blue'] ) );
	}

	/**
	 * Off: the shortcode prints nothing.
	 */
	public function test_disabled_shortcode_is_empty(): void {
		$product = $this->create_simple( '20', '', '19.99' );
		$code    = '[neuralab_anchor_price id="' . $product->get_id() . '"]';

		$this->assertNotSame( '', do_shortcode( $code ) );

		$this->disable();

		$this->assertSame( '', do_shortcode( $code ) );
	}

	/**
	 * Off: the price list route answers 404 instead of serving.
	 */
	public function test_disabled_feed_route_is_404(): void {
		global $wp_query;

		set_query_var( FeedEndpoint::QUERY_VAR, 'index' );
		$this->disable();

		( new FeedEndpoint() )->maybe_serve();

		$this->assertTrue( $wp_query->is_404() );
	}

	/**
	 * Off: anchor data is still written, so turning the plugin on later has data.
	 */
	public function test_disabled_still_saves_anchor_data(): void {
		$this->disable();

		$product = $this->create_simple( '20', '', '19.99', '2026-09-10' );

		$this->assertSame( '19.99', wc_get_product( $product->get_id() )->get_meta( '_nap_anchor_price' ) );
	}
}

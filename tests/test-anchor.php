<?php
/**
 * Tests for Anchor — where anchor data lives and which products carry it.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use WC_Product_External;
use WC_Product_Grouped;

class Test_Anchor extends TestCase {

	/**
	 * A price without a date falls back to the default anchor date (clause 1.1).
	 */
	public function test_price_without_date_uses_default_date(): void {
		$product = $this->create_simple( '20', '', '19.99' );

		$this->assertSame(
			array(
				'price' => '19.99',
				'date'  => '2026-09-10',
			),
			Anchor::get( $product )
		);
	}

	/**
	 * A manual date override (e.g. FMCG 2025-05-02) is returned as entered.
	 */
	public function test_manual_date_overrides_default(): void {
		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );

		$this->assertSame( '2025-05-02', Anchor::get( $product )['date'] );
	}

	/**
	 * No anchor price means no anchor data at all, even with a date set.
	 */
	public function test_no_price_returns_null(): void {
		$product = $this->create_simple( '20', '', null, '2025-05-02' );

		$this->assertNull( Anchor::get( $product ) );
	}

	/**
	 * Variable parents, grouped and external products never carry anchor data,
	 * even if the meta is present.
	 */
	public function test_unsupported_product_types_return_null(): void {
		list( $variable ) = $this->create_variable( array( 'blue' => array() ) );

		$grouped = new WC_Product_Grouped();
		$grouped->set_status( 'publish' );
		$grouped->save();

		$external = new WC_Product_External();
		$external->set_status( 'publish' );
		$external->set_regular_price( '10' );
		$external->save();

		foreach ( array( $variable, $grouped, $external ) as $product ) {
			$product->update_meta_data( Anchor::PRICE_KEY, '10' );
			$product->save();

			$this->assertNull( Anchor::get( $product ), $product->get_type() . ' must not carry anchor data' );
		}
	}

	/**
	 * Variations carry their own anchor data.
	 */
	public function test_variation_carries_anchor(): void {
		list( , $variations ) = $this->create_variable(
			array(
				'blue' => array(
					'anchor' => '39.90',
					'date'   => '2025-05-02',
				),
			)
		);

		$this->assertSame( '39.90', Anchor::get( $variations['blue'] )['price'] );
	}

	/**
	 * Invalid or non-ISO dates are rejected; a stored invalid date falls back to the default.
	 */
	public function test_invalid_dates_are_rejected(): void {
		$this->assertSame( '2026-09-10', Anchor::sanitize_date( '2026-09-10' ) );

		foreach ( array( '2026-02-30', '2026-13-45', '10.9.2026', '2026-9-10', '', 'yesterday' ) as $invalid ) {
			$this->assertSame( '', Anchor::sanitize_date( $invalid ), $invalid );
		}

		$product = $this->create_simple( '20', '', '19.99', '2026-02-30' );
		$this->assertSame( '2026-09-10', Anchor::get( $product )['date'] );
	}

	/**
	 * Display date format follows config (Ministry example: "10. 9. 2026.").
	 */
	public function test_format_date(): void {
		$this->assertSame( '10. 9. 2026.', Anchor::format_date( '2026-09-10', 'j. n. Y.' ) );
		$this->assertSame( '02.05.2025.', Anchor::format_date( '2025-05-02', 'd.m.Y.' ) );
	}
}

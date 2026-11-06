<?php
/**
 * Tests for ProductFields — saving the admin fields.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\ProductFields;

class Test_ProductFields extends TestCase {

	public function tear_down(): void {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Save a simple product through the admin handler, then reload it.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $price   Posted price.
	 * @param string      $date    Posted date.
	 */
	private function save_simple( $product, string $price, string $date ): \WC_Product {
		$_POST = array(
			Anchor::PRICE_KEY => $price,
			Anchor::DATE_KEY  => $date,
		);

		( new ProductFields() )->save_simple_fields( $product );
		$product->save();

		return wc_get_product( $product->get_id() );
	}

	/**
	 * A comma decimal (store separator) is stored as a dot decimal.
	 */
	public function test_saves_localized_price_and_date(): void {
		$product = $this->save_simple( $this->create_simple(), '21,50', '2026-09-24' );

		$this->assertSame( '21.50', $product->get_meta( Anchor::PRICE_KEY ) );
		$this->assertSame( '2026-09-24', $product->get_meta( Anchor::DATE_KEY ) );
	}

	/**
	 * An empty price removes the anchor; an invalid date is dropped (default applies).
	 */
	public function test_empty_price_and_invalid_date(): void {
		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );

		$product = $this->save_simple( $product, '', '2026-13-45' );

		$this->assertSame( '', $product->get_meta( Anchor::PRICE_KEY ) );
		$this->assertSame( '', $product->get_meta( Anchor::DATE_KEY ) );
		$this->assertNull( Anchor::get( $product ) );
	}

	/**
	 * Nothing happens when the fields weren't posted (e.g. another form saved the product).
	 */
	public function test_missing_fields_leave_meta_untouched(): void {
		$product = $this->create_simple( '20', '', '19.99', '2025-05-02' );
		$_POST   = array();

		( new ProductFields() )->save_simple_fields( $product );
		$product->save();

		$this->assertSame( '19.99', wc_get_product( $product->get_id() )->get_meta( Anchor::PRICE_KEY ) );
	}

	/**
	 * The sale name is saved, trimmed of markup, and an empty value removes it.
	 */
	public function test_saves_and_clears_sale_name(): void {
		$product = $this->create_simple();
		$_POST   = array(
			Anchor::PRICE_KEY     => '',
			Anchor::DATE_KEY      => '',
			Anchor::SALE_NAME_KEY => '<b>Black Friday</b>',
		);

		( new ProductFields() )->save_simple_fields( $product );
		$product->save();

		$this->assertSame( 'Black Friday', wc_get_product( $product->get_id() )->get_meta( Anchor::SALE_NAME_KEY ) );

		$_POST[ Anchor::SALE_NAME_KEY ] = '';

		( new ProductFields() )->save_simple_fields( $product );
		$product->save();

		$this->assertSame( '', wc_get_product( $product->get_id() )->get_meta( Anchor::SALE_NAME_KEY ) );
	}

	/**
	 * A form without the sale name field leaves an existing name alone.
	 */
	public function test_missing_sale_name_field_leaves_name_untouched(): void {
		$product = $this->create_simple();
		$product->update_meta_data( Anchor::SALE_NAME_KEY, 'Black Friday' );
		$product->save();

		$_POST = array(
			Anchor::PRICE_KEY => '',
			Anchor::DATE_KEY  => '',
		);

		( new ProductFields() )->save_simple_fields( $product );
		$product->save();

		$this->assertSame( 'Black Friday', wc_get_product( $product->get_id() )->get_meta( Anchor::SALE_NAME_KEY ) );
	}

	/**
	 * Variation sale names are read by the variation's loop index.
	 */
	public function test_saves_variation_sale_name_by_index(): void {
		list( , $variations ) = $this->create_variable(
			array(
				'blue' => array(),
				'red'  => array(),
			)
		);

		$_POST = array(
			Anchor::PRICE_KEY     => array(
				0 => '',
				1 => '',
			),
			Anchor::DATE_KEY      => array(
				0 => '',
				1 => '',
			),
			Anchor::SALE_NAME_KEY => array(
				0 => 'Black Friday',
				1 => '',
			),
		);

		$fields = new ProductFields();
		$fields->save_variation_fields( $variations['blue'], 0 );
		$variations['blue']->save();
		$fields->save_variation_fields( $variations['red'], 1 );
		$variations['red']->save();

		$this->assertSame( 'Black Friday', wc_get_product( $variations['blue']->get_id() )->get_meta( Anchor::SALE_NAME_KEY ) );
		$this->assertSame( '', wc_get_product( $variations['red']->get_id() )->get_meta( Anchor::SALE_NAME_KEY ) );
	}

	/**
	 * Variation fields are read by the variation's loop index.
	 */
	public function test_saves_variation_by_index(): void {
		list( , $variations ) = $this->create_variable(
			array(
				'blue' => array(),
				'red'  => array(),
			)
		);

		$_POST = array(
			Anchor::PRICE_KEY => array(
				0 => '39,90',
				1 => '45',
			),
			Anchor::DATE_KEY  => array(
				0 => '2025-05-02',
				1 => '',
			),
		);

		$fields = new ProductFields();
		$fields->save_variation_fields( $variations['blue'], 0 );
		$variations['blue']->save();
		$fields->save_variation_fields( $variations['red'], 1 );
		$variations['red']->save();

		$this->assertSame(
			array(
				'price' => '39.90',
				'date'  => '2025-05-02',
			),
			Anchor::get( wc_get_product( $variations['blue']->get_id() ) )
		);
		$this->assertSame(
			array(
				'price' => '45',
				'date'  => '2026-09-10',
			),
			Anchor::get( wc_get_product( $variations['red']->get_id() ) )
		);
	}
}

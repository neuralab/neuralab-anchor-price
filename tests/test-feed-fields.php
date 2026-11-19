<?php
/**
 * Tests for FeedFields — per-row values and the remapping mechanisms.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\Config;
use NeuralabAnchorPrice\FeedFields;
use WC_Product_Attribute;

class Test_FeedFields extends TestCase {

	/**
	 * Build a row.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function row( $product ): array {
		return ( new FeedFields() )->build( $product );
	}

	/**
	 * Columns follow the config order; the default map is the clause 2.5 field set.
	 */
	public function test_default_columns_in_config_order(): void {
		$row = $this->row( $this->create_simple() );

		$this->assertSame( array_keys( Config::get( 'feed_fields' ) ), array_keys( $row ) );

		foreach ( array( 'naziv', 'sifra', 'marka', 'neto_kolicina', 'jedinica_mjere', 'jedinicna_cijena', 'maloprodajna_cijena', 'posebni_oblik_prodaje', 'naziv_posebnog_oblika_prodaje', 'bazna_cijena', 'barkod' ) as $required ) {
			$this->assertArrayHasKey( $required, $row, "Clause 2.5 column $required" );
		}
	}

	/**
	 * The anchor date is shown on the storefront only; the feed has no date column.
	 */
	public function test_anchor_date_is_not_in_the_feed(): void {
		$this->assertArrayNotHasKey( 'datum_sidrene_cijene', $this->row( $this->create_simple( '20', '', '19.99', '2025-05-02' ) ) );
	}

	/**
	 * neto_kolicina has no native source: empty by default, filled when mapped.
	 */
	public function test_neto_kolicina_is_empty_unless_mapped(): void {
		$product = $this->create_simple();
		$product->update_meta_data( '_net_quantity', '500' );
		$product->save();

		$this->assertSame( '', $this->row( $product )['neto_kolicina'] );

		$this->set_config( array( 'feed_fields' => array( 'neto_kolicina' => 'meta:_net_quantity' ) ) );

		$this->assertSame( '500', $this->row( $product )['neto_kolicina'] );
	}

	/**
	 * Prices are plain dot decimals, even though the store displays "1.234,50".
	 */
	public function test_prices_use_dot_decimals(): void {
		$row = $this->row( $this->create_simple( '1234.5', '', '1100' ) );

		$this->assertSame( '1234.50', $row['maloprodajna_cijena'] );
		$this->assertSame( '1100.00', $row['bazna_cijena'] );
	}

	/**
	 * When posebni_oblik_prodaje is "da", naziv_posebnog_oblika_prodaje must name it;
	 * otherwise both say there is no special form of sale.
	 */
	public function test_sale_name_follows_on_sale(): void {
		$on_sale = $this->row( $this->create_simple( '20', '18' ) );
		$regular = $this->row( $this->create_simple( '20' ) );

		$this->assertSame( 'da', $on_sale['posebni_oblik_prodaje'] );
		$this->assertSame( 'Akcijska prodaja', $on_sale['naziv_posebnog_oblika_prodaje'] );

		$this->assertSame( 'ne', $regular['posebni_oblik_prodaje'] );
		$this->assertSame( '', $regular['naziv_posebnog_oblika_prodaje'] );
	}

	/**
	 * The default name is configurable.
	 */
	public function test_sale_name_is_configurable(): void {
		$this->set_config( array( 'sale_name' => 'Sniženje' ) );

		$this->assertSame( 'Sniženje', $this->row( $this->create_simple( '20', '18' ) )['naziv_posebnog_oblika_prodaje'] );
	}

	/**
	 * A product's own sale name wins over the config default, but only while it is on sale.
	 */
	public function test_own_sale_name_overrides_default_while_on_sale(): void {
		$named   = $this->create_simple( '20', '18' );
		$default = $this->create_simple( '20', '18' );
		$regular = $this->create_simple( '20' );

		foreach ( array( $named, $regular ) as $product ) {
			$product->update_meta_data( Anchor::SALE_NAME_KEY, 'Black Friday' );
			$product->save();
		}

		$this->assertSame( 'Black Friday', $this->row( $named )['naziv_posebnog_oblika_prodaje'] );
		$this->assertSame( 'Akcijska prodaja', $this->row( $default )['naziv_posebnog_oblika_prodaje'] );
		$this->assertSame( '', $this->row( $regular )['naziv_posebnog_oblika_prodaje'] );
	}

	/**
	 * A variation uses its own name, then its parent's, then the default.
	 */
	public function test_variation_sale_name_falls_back_to_parent(): void {
		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'sale' => '30' ),
				'red'  => array( 'sale' => '30' ),
			)
		);

		$this->assertSame( 'Akcijska prodaja', $this->row( $variations['blue'] )['naziv_posebnog_oblika_prodaje'] );

		$parent->update_meta_data( Anchor::SALE_NAME_KEY, 'Black Friday' );
		$parent->save();
		$variations['red']->update_meta_data( Anchor::SALE_NAME_KEY, 'Ljetno sniženje' );
		$variations['red']->save();

		$this->assertSame( 'Black Friday', $this->row( $variations['blue'] )['naziv_posebnog_oblika_prodaje'] );
		$this->assertSame( 'Ljetno sniženje', $this->row( $variations['red'] )['naziv_posebnog_oblika_prodaje'] );
	}

	/**
	 * Variation names include their attributes so rows are distinguishable.
	 */
	public function test_variation_name_includes_attributes(): void {
		list( , $variations ) = $this->create_variable( array( 'blue' => array() ) );

		$this->assertSame( 'Hoodie - blue', $this->row( $variations['blue'] )['naziv'] );
	}

	/**
	 * Remapping via config: taxonomy (parent for variations, HTML entities decoded),
	 * meta (parent fallback), attribute, closure and empty sources.
	 */
	public function test_config_remapping_sources(): void {
		register_taxonomy( 'nap_test_brand', 'product' );

		list( $parent, $variations ) = $this->create_variable( array( 'blue' => array() ) );
		wp_set_object_terms( $parent->get_id(), array( 'Kožna galanterija & Co', 'Woo Apparel' ), 'nap_test_brand' );
		$parent->update_meta_data( '_unit', 'kom' );
		$parent->save();

		$this->set_config(
			array(
				'feed_fields' => array(
					'marka'          => 'taxonomy:nap_test_brand',
					'jedinica_mjere' => 'meta:_unit',
					'boja'           => 'attribute:color',
					'izracun'        => function ( $product ) {
						return 'id-' . $product->get_id();
					},
					'prazno'         => '',
					'nepoznato'      => 'no_such_source',
				),
			)
		);

		$variation = $variations['blue'];

		$this->assertSame(
			array(
				'marka'          => 'Kožna galanterija & Co, Woo Apparel',
				'jedinica_mjere' => 'kom',
				'boja'           => 'blue',
				'izracun'        => 'id-' . $variation->get_id(),
				'prazno'         => '',
				'nepoznato'      => '',
			),
			$this->row( $variation )
		);
	}

	/**
	 * A local product attribute works as a source on simple products.
	 */
	public function test_attribute_source_on_simple_product(): void {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Jedinica mjere' );
		$attribute->set_options( array( 'kg' ) );

		$product = $this->create_simple();
		$product->set_attributes( array( $attribute ) );
		$product->save();

		$this->set_config( array( 'feed_fields' => array( 'jedinica_mjere' => 'attribute:Jedinica mjere' ) ) );

		$this->assertSame( 'kg', $this->row( wc_get_product( $product->get_id() ) )['jedinica_mjere'] );
	}

	/**
	 * The row filter runs after the config mapping and can change any field.
	 */
	public function test_row_filter_overrides_fields(): void {
		add_filter(
			'neuralab_anchor_price_feed_fields',
			function ( $fields, $product, $context ) {
				$this->assertSame( 'webshop', $context );

				if ( 'da' === $fields['posebni_oblik_prodaje'] ) {
					$fields['naziv_posebnog_oblika_prodaje'] = 'Jesenska akcija';
				}

				return $fields;
			},
			10,
			3
		);

		$this->assertSame( 'Jesenska akcija', $this->row( $this->create_simple( '20', '18' ) )['naziv_posebnog_oblika_prodaje'] );
		$this->assertSame( '', $this->row( $this->create_simple( '20' ) )['naziv_posebnog_oblika_prodaje'] );
	}
}

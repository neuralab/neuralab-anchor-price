<?php
/**
 * Tests for SaleName — `wp neuralab-anchor-price sale-name`.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\SaleName;

class Test_SaleName extends TestCase {

	/**
	 * Re-read a product's sale name from the database.
	 *
	 * @param int $id Product ID.
	 */
	private function name_of( int $id ): string {
		return (string) wc_get_product( $id )->get_meta( Anchor::SALE_NAME_KEY );
	}

	/**
	 * Put a product in a new category and return its slug.
	 *
	 * @param \WC_Product[] $products Products.
	 * @param string        $slug     Category slug.
	 */
	private function categorize( array $products, string $slug ): string {
		$term = wp_insert_term( $slug, 'product_cat', array( 'slug' => $slug ) );

		foreach ( $products as $product ) {
			$product->set_category_ids( array( $term['term_id'] ) );
			$product->save();
		}

		return $slug;
	}

	/**
	 * IDs and SKUs select products; unknown values are reported, not fatal.
	 */
	public function test_targets_by_ids_and_skus(): void {
		$a = $this->create_simple();
		$b = $this->create_simple();
		$b->set_sku( 'SKU-B' );
		$b->save();

		$targets = ( new SaleName() )->targets(
			array(
				'ids'  => array( $a->get_id(), 999999 ),
				'skus' => array( 'SKU-B', 'NOPE' ),
			)
		);

		$this->assertSame( array( $a->get_id(), $b->get_id() ), $targets['ids'] );
		$this->assertSame( array( 'NOPE', '999999' ), $targets['unknown'] );
	}

	/**
	 * A variable product expands to its variations; the parent is never a target.
	 */
	public function test_variable_product_expands_to_variations(): void {
		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array(),
				'red'  => array(),
			)
		);

		$targets = ( new SaleName() )->targets( array( 'ids' => array( $parent->get_id() ) ) );

		$this->assertEqualsCanonicalizing(
			array( $variations['blue']->get_id(), $variations['red']->get_id() ),
			$targets['ids']
		);
	}

	/**
	 * Categories select products; an unknown slug is reported.
	 */
	public function test_targets_by_category(): void {
		$in  = $this->create_simple();
		$out = $this->create_simple();
		$cat = $this->categorize( array( $in ), 'obuca' );

		$targets = ( new SaleName() )->targets( array( 'categories' => array( $cat, 'missing' ) ) );

		$this->assertSame( array( $in->get_id() ), $targets['ids'] );
		$this->assertSame( array( 'missing' ), $targets['unknown'] );
		$this->assertNotContains( $out->get_id(), $targets['ids'] );
	}

	/**
	 * --on-sale alone selects every product on sale.
	 */
	public function test_on_sale_alone(): void {
		$sale    = $this->create_simple( '20', '15' );
		$regular = $this->create_simple( '20' );

		$targets = ( new SaleName() )->targets( array( 'on_sale' => true ) );

		$this->assertContains( $sale->get_id(), $targets['ids'] );
		$this->assertNotContains( $regular->get_id(), $targets['ids'] );
	}

	/**
	 * --on-sale with another selector keeps only the products on sale, and a
	 * variable product contributes only its variations on sale.
	 */
	public function test_on_sale_narrows_other_selectors(): void {
		$sale    = $this->create_simple( '20', '15' );
		$regular = $this->create_simple( '20' );
		$elsewhere = $this->create_simple( '20', '15' );

		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'sale' => '30' ),
				'red'  => array(),
			)
		);

		$cat = $this->categorize( array( $sale, $regular, $parent ), 'akcija' );

		$targets = ( new SaleName() )->targets(
			array(
				'categories' => array( $cat ),
				'on_sale'    => true,
			)
		);

		$this->assertEqualsCanonicalizing(
			array( $sale->get_id(), $variations['blue']->get_id() ),
			$targets['ids']
		);
		$this->assertNotContains( $elsewhere->get_id(), $targets['ids'] );
	}

	/**
	 * Nothing selected means nothing targeted.
	 */
	public function test_no_selectors_select_nothing(): void {
		$this->create_simple();

		$this->assertSame( array(), ( new SaleName() )->targets( array() )['ids'] );
	}

	/**
	 * Types without a sale price of their own are skipped and counted.
	 */
	public function test_unsupported_types_are_skipped(): void {
		$grouped = new \WC_Product_Grouped();
		$grouped->set_name( 'Bundle' );
		$grouped->set_status( 'publish' );
		$grouped->save();

		$targets = ( new SaleName() )->targets( array( 'ids' => array( $grouped->get_id() ) ) );

		$this->assertSame( array(), $targets['ids'] );
		$this->assertSame( 1, $targets['skipped'] );
	}

	/**
	 * set() overwrites another name and reports whether it changed anything.
	 */
	public function test_set_overwrites_and_reports(): void {
		$product = $this->create_simple( '20', '15' );
		$sale    = new SaleName();

		$first = $sale->set( $product->get_id(), 'Black Friday' );
		$again = $sale->set( $product->get_id(), 'Black Friday' );
		$other = $sale->set( $product->get_id(), 'Ljetno sniženje' );

		$this->assertSame(
			array(
				'changed' => true,
				'on_sale' => true,
			),
			$first
		);
		$this->assertFalse( $again['changed'] );
		$this->assertTrue( $other['changed'] );
		$this->assertSame( 'Ljetno sniženje', $this->name_of( $product->get_id() ) );
	}

	/**
	 * set() reports products that are not on sale, and a dry run writes nothing.
	 */
	public function test_set_dry_run_and_not_on_sale(): void {
		$product = $this->create_simple( '20' );

		$result = ( new SaleName() )->set( $product->get_id(), 'Black Friday', true );

		$this->assertSame(
			array(
				'changed' => true,
				'on_sale' => false,
			),
			$result
		);
		$this->assertSame( '', $this->name_of( $product->get_id() ) );
		$this->assertNull( ( new SaleName() )->set( 999999, 'Black Friday' ) );
	}

	/**
	 * with_name() finds simple products and variations by exact name.
	 */
	public function test_with_name_finds_variations(): void {
		$sale   = new SaleName();
		$simple = $this->create_simple();
		$other  = $this->create_simple();

		list( , $variations ) = $this->create_variable( array( 'blue' => array() ) );

		$sale->set( $simple->get_id(), 'Black Friday' );
		$sale->set( $variations['blue']->get_id(), 'Black Friday' );
		$sale->set( $other->get_id(), 'Ljetno sniženje' );

		$this->assertEqualsCanonicalizing(
			array( $simple->get_id(), $variations['blue']->get_id() ),
			$sale->with_name( 'Black Friday' )
		);
		$this->assertCount( 3, $sale->with_name() );
	}

	/**
	 * clear() removes the name; with $only it leaves other names alone.
	 */
	public function test_clear(): void {
		$sale = new SaleName();
		$a    = $this->create_simple();
		$b    = $this->create_simple();
		$none = $this->create_simple();

		$sale->set( $a->get_id(), 'Black Friday' );
		$sale->set( $b->get_id(), 'Ljetno sniženje' );

		$this->assertFalse( $sale->clear( $b->get_id(), 'Black Friday' ) );
		$this->assertSame( 'Ljetno sniženje', $this->name_of( $b->get_id() ) );

		$this->assertTrue( $sale->clear( $a->get_id(), 'Black Friday', true ) );
		$this->assertSame( 'Black Friday', $this->name_of( $a->get_id() ) );

		$this->assertTrue( $sale->clear( $a->get_id(), 'Black Friday' ) );
		$this->assertTrue( $sale->clear( $b->get_id() ) );
		$this->assertFalse( $sale->clear( $none->get_id() ) );
		$this->assertSame( '', $this->name_of( $a->get_id() ) );
		$this->assertSame( '', $this->name_of( $b->get_id() ) );
	}

	/**
	 * names() counts the products per name.
	 */
	public function test_names_counts_products(): void {
		$sale = new SaleName();

		foreach ( array( 'Black Friday', 'Black Friday', 'Ljetno sniženje' ) as $name ) {
			$sale->set( $this->create_simple()->get_id(), $name );
		}

		$this->create_simple();

		$this->assertSame(
			array(
				'Black Friday'    => 2,
				'Ljetno sniženje' => 1,
			),
			$sale->names()
		);
	}
}

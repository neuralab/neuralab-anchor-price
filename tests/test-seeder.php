<?php
/**
 * Tests for Seeder — `wp neuralab-anchor-price seed-anchor-prices`.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\Seeder;

class Test_Seeder extends TestCase {

	/**
	 * Re-read a product's anchor meta from the database.
	 *
	 * @param int $id Product ID.
	 */
	private function anchor_meta( int $id ): array {
		$product = wc_get_product( $id );

		return array( $product->get_meta( Anchor::PRICE_KEY ), $product->get_meta( Anchor::DATE_KEY ) );
	}

	/**
	 * Seeds the regular price, not the sale price (clause 1.3), with the default date.
	 */
	public function test_seeds_regular_price_not_sale_price(): void {
		$product = $this->create_simple( '20', '18' );

		$counts = ( new Seeder() )->run();

		$this->assertSame( 1, $counts['seeded'] );
		$this->assertSame( array( '20', '2026-09-10' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Existing anchor prices (manual corrections) are skipped by default.
	 */
	public function test_skips_existing_values(): void {
		$manual = $this->create_simple( '20', '', '17.50', '2025-05-02' );
		$empty  = $this->create_simple( '30' );

		$counts = ( new Seeder() )->run();

		$this->assertSame( 1, $counts['seeded'] );
		$this->assertSame( 1, $counts['skipped_has_set'] );
		$this->assertSame( array( '17.50', '2025-05-02' ), $this->anchor_meta( $manual->get_id() ) );
		$this->assertSame( array( '30', '2026-09-10' ), $this->anchor_meta( $empty->get_id() ) );
	}

	/**
	 * --force overwrites existing values.
	 */
	public function test_force_overwrites(): void {
		$manual = $this->create_simple( '20', '', '17.50', '2025-05-02' );

		$counts = ( new Seeder() )->run( false, true );

		$this->assertSame( 1, $counts['overwritten'] );
		$this->assertSame( array( '20', '2026-09-10' ), $this->anchor_meta( $manual->get_id() ) );
	}

	/**
	 * --dry-run counts but writes nothing.
	 */
	public function test_dry_run_writes_nothing(): void {
		$product = $this->create_simple( '20' );

		$counts = ( new Seeder() )->run( true );

		$this->assertSame( 1, $counts['seeded'] );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Variations are seeded individually; variable parents are not.
	 */
	public function test_seeds_variations_not_parent(): void {
		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'regular' => '45' ),
				'red'  => array(
					'regular' => '50',
					'sale'    => '40',
				),
			)
		);

		( new Seeder() )->run();

		$this->assertSame( array( '45', '2026-09-10' ), $this->anchor_meta( $variations['blue']->get_id() ) );
		$this->assertSame( array( '50', '2026-09-10' ), $this->anchor_meta( $variations['red']->get_id() ) );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $parent->get_id() ) );
	}

	/**
	 * The seed price filter replaces the regular price, e.g. for calculated prices;
	 * returning '' skips the product.
	 */
	public function test_seed_price_filter(): void {
		$calculated = $this->create_simple( '20' );
		$calculated->update_meta_data( '_calculated_price', '123.45' );
		$calculated->save_meta_data();
		$skipped = $this->create_simple( '30' );

		add_filter(
			'neuralab_anchor_price_seed_price',
			function ( $price, $product ) use ( $skipped ) {
				if ( $product->get_id() === $skipped->get_id() ) {
					return '';
				}

				$calc = (string) $product->get_meta( '_calculated_price', true );

				return '' !== $calc ? $calc : $price;
			},
			10,
			2
		);

		$counts = ( new Seeder() )->run();

		$this->assertSame( array( '123.45', '2026-09-10' ), $this->anchor_meta( $calculated->get_id() ) );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $skipped->get_id() ) );
		$this->assertSame( 1, $counts['skipped_no_price'] );
	}

	/**
	 * Products without a regular price are counted and left alone.
	 */
	public function test_skips_products_without_regular_price(): void {
		$product = $this->create_simple( '' );

		$counts = ( new Seeder() )->run();

		$this->assertSame( 1, $counts['skipped_no_price'] );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $product->get_id() ) );
	}
}

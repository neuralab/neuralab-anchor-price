<?php
/**
 * Tests for NewListingAnchor — automatic anchor price for new listings (clause 1.3).
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\Seeder;

class Test_NewListingAnchor extends TestCase {

	/**
	 * Anchor data as stored in the database.
	 *
	 * @param int $id Product ID.
	 */
	private function stored( int $id ): array {
		$product = wc_get_product( $id );

		return array( $product->get_meta( Anchor::PRICE_KEY ), $product->get_meta( Anchor::DATE_KEY ) );
	}

	/**
	 * A product published today gets its current regular price (not the sale
	 * price) and today's date.
	 */
	public function test_new_product_gets_regular_price_and_today(): void {
		$product = $this->create_simple( '20', '18', null, null, null );

		$this->assertSame( array( '20', wp_date( 'Y-m-d' ) ), $this->stored( $product->get_id() ) );
	}

	/**
	 * New listings use the same seed price filter as the seed command.
	 */
	public function test_new_product_uses_seed_price_filter(): void {
		add_filter(
			'neuralab_anchor_price_seed_price',
			function () {
				return '99.90';
			}
		);

		$product = $this->create_simple( '20', '', null, null, null );

		$this->assertSame( array( '99.90', wp_date( 'Y-m-d' ) ), $this->stored( $product->get_id() ) );
	}

	/**
	 * A new listing that already has an anchor price is never touched.
	 */
	public function test_existing_anchor_is_not_overwritten(): void {
		$product = $this->create_simple( '20', '', '15.50', '2026-09-20', null );

		$product->set_regular_price( '25' );
		$product->save();

		$this->assertSame( array( '15.50', '2026-09-20' ), $this->stored( $product->get_id() ) );
	}

	/**
	 * Products listed on or before the default date are left to seeding or manual entry.
	 */
	public function test_old_listing_gets_nothing(): void {
		$product = $this->create_simple( '20', '', null, null, '2026-09-10 12:00:00' );

		$this->assertSame( array( '', '' ), $this->stored( $product->get_id() ) );
	}

	/**
	 * Drafts get nothing; the anchor is set when the product is published.
	 */
	public function test_draft_gets_anchor_on_publish(): void {
		$product = new \WC_Product_Simple();
		$product->set_status( 'draft' );
		$product->set_regular_price( '30' );
		$product->save();

		$this->assertSame( array( '', '' ), $this->stored( $product->get_id() ) );

		$product->set_status( 'publish' );
		$product->save();

		$this->assertSame( array( '30', wp_date( 'Y-m-d' ) ), $this->stored( $product->get_id() ) );
	}

	/**
	 * Published without a price, the anchor is set once a price is added.
	 */
	public function test_anchor_set_when_price_is_added(): void {
		$product = $this->create_simple( '', '', null, null, null );

		$this->assertSame( array( '', '' ), $this->stored( $product->get_id() ) );

		$product->set_regular_price( '40' );
		$product->save();

		$this->assertSame( '40', $this->stored( $product->get_id() )[0] );
	}

	/**
	 * Variations added under a published parent get their own anchor; the parent gets none.
	 */
	public function test_variations_under_published_parent(): void {
		list( $parent, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'regular' => '45' ),
				'red'  => array(
					'regular' => '50',
					'sale'    => '40',
					'anchor'  => '48',
					'date'    => '2026-09-15',
				),
			),
			'publish',
			null
		);

		$this->assertSame( array( '45', wp_date( 'Y-m-d' ) ), $this->stored( $variations['blue']->get_id() ) );
		$this->assertSame( array( '48', '2026-09-15' ), $this->stored( $variations['red']->get_id() ), 'Existing anchor kept' );
		$this->assertSame( array( '', '' ), $this->stored( $parent->get_id() ) );
	}

	/**
	 * Variations of a draft parent get their anchor when the parent is published.
	 */
	public function test_variations_get_anchor_when_parent_is_published(): void {
		list( $parent, $variations ) = $this->create_variable( array( 'blue' => array( 'regular' => '45' ) ), 'draft', null );

		$this->assertSame( array( '', '' ), $this->stored( $variations['blue']->get_id() ) );

		$parent->set_status( 'publish' );
		$parent->save();

		$this->assertSame( array( '45', wp_date( 'Y-m-d' ) ), $this->stored( $variations['blue']->get_id() ) );
	}

	/**
	 * Listing date: default date up to and including it, own date after it;
	 * a variation uses the later of its own and its parent's creation date.
	 */
	public function test_listing_date(): void {
		$this->assertSame( '2026-09-10', Anchor::listing_date( $this->create_simple( '20', '', '1', null, '2026-05-01 10:00:00' ) ) );
		$this->assertSame( '2026-09-10', Anchor::listing_date( $this->create_simple( '20', '', '1', null, '2026-09-10 23:00:00' ) ) );
		$this->assertSame( '2026-09-20', Anchor::listing_date( $this->create_simple( '20', '', '1', null, '2026-09-20 10:00:00' ) ) );

		list( , $variations ) = $this->create_variable( array( 'blue' => array( 'anchor' => '1' ) ), 'publish', '2026-09-20 10:00:00' );
		$variations['blue']->set_date_created( '2026-09-25 10:00:00' );
		$variations['blue']->save();

		$this->assertSame( '2026-09-25', Anchor::listing_date( wc_get_product( $variations['blue']->get_id() ) ) );
	}

	/**
	 * Seeding dates new listings at their listing date, older products at the default date.
	 */
	public function test_seeder_uses_listing_date(): void {
		$old = $this->create_simple( '20' );
		$new = $this->create_simple( '30', '', null, null, '2026-09-20 10:00:00' );

		// Simulate a new listing without an anchor (e.g. added before this plugin was installed).
		$new->delete_meta_data( Anchor::PRICE_KEY );
		$new->delete_meta_data( Anchor::DATE_KEY );
		$new->save_meta_data();

		$counts = ( new Seeder() )->run();

		$this->assertSame( 2, $counts['seeded'] );
		$this->assertSame( 1, $counts['new_listings'] );
		$this->assertSame( array( '20', '2026-09-10' ), $this->stored( $old->get_id() ) );
		$this->assertSame( array( '30', '2026-09-20' ), $this->stored( $new->get_id() ) );
	}
}

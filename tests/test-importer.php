<?php
/**
 * Tests for Importer — `wp neuralab-anchor-price import-anchor-prices`.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use InvalidArgumentException;
use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\Importer;

class Test_Importer extends TestCase {

	/**
	 * Write a CSV file and return its path.
	 *
	 * @param string $content File content.
	 */
	private function csv( string $content ): string {
		$file = wp_tempnam( 'nap-import.csv' );
		file_put_contents( $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents

		return $file;
	}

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
	 * Writes the CSV price (not the current price) with the given date.
	 */
	public function test_imports_price_and_date(): void {
		$product = $this->create_simple( '25' );
		$file    = $this->csv( "product_id,regular_price\n{$product->get_id()},19.50\n" );

		$counts = ( new Importer() )->run( $file, '2026-09-10' );

		$this->assertSame( 1, $counts['imported'] );
		$this->assertSame( array( '19.50', '2026-09-10' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Column order and a UTF-8 BOM do not matter; extra columns are ignored.
	 */
	public function test_header_by_name_with_bom(): void {
		$product = $this->create_simple( '25' );
		$file    = $this->csv( "\xEF\xBB\xBFname,Regular_Price,product_id\nx,19.50,{$product->get_id()}\n" );

		( new Importer() )->run( $file, '2026-09-10' );

		$this->assertSame( array( '19.50', '2026-09-10' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Existing anchor prices are skipped by default and replaced with force.
	 */
	public function test_skips_existing_unless_forced(): void {
		$product = $this->create_simple( '25', '', '17.50', '2025-05-02' );
		$file    = $this->csv( "product_id,regular_price\n{$product->get_id()},19.50\n" );

		$counts = ( new Importer() )->run( $file, '2026-09-10' );

		$this->assertSame( 1, $counts['skipped_has_set'] );
		$this->assertSame( array( '17.50', '2025-05-02' ), $this->anchor_meta( $product->get_id() ) );

		$counts = ( new Importer() )->run( $file, '2026-09-10', false, true );

		$this->assertSame( 1, $counts['overwritten'] );
		$this->assertSame( array( '19.50', '2026-09-10' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Dry run counts but writes nothing.
	 */
	public function test_dry_run_writes_nothing(): void {
		$product = $this->create_simple( '25' );
		$file    = $this->csv( "product_id,regular_price\n{$product->get_id()},19.50\n" );

		$counts = ( new Importer() )->run( $file, '2026-09-10', true );

		$this->assertSame( 1, $counts['imported'] );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $product->get_id() ) );
	}

	/**
	 * Variations are imported; variable parents are skipped.
	 */
	public function test_variations_yes_variable_parent_no(): void {
		list( $parent, $variations ) = $this->create_variable( array( 'blue' => array( 'regular' => '45' ) ) );
		$variation_id                = $variations['blue']->get_id();
		$file                        = $this->csv( "product_id,regular_price\n{$parent->get_id()},40\n{$variation_id},40\n" );

		$counts = ( new Importer() )->run( $file, '2026-09-10' );

		$this->assertSame( 1, $counts['imported'] );
		$this->assertSame( 1, $counts['skipped_type'] );
		$this->assertSame( array( '40', '2026-09-10' ), $this->anchor_meta( $variation_id ) );
		$this->assertSame( array( '', '' ), $this->anchor_meta( $parent->get_id() ) );
	}

	/**
	 * Bad rows are counted, the rest still import.
	 */
	public function test_counts_bad_rows(): void {
		$product = $this->create_simple( '25' );
		$id      = $product->get_id();
		$file    = $this->csv( "product_id,regular_price\n999999,10\nabc,10\n{$id},\n{$id},-5\n{$id},19.50\n{$id},20\n\n" );

		$counts = ( new Importer() )->run( $file, '2026-09-10' );

		$this->assertSame( 1, $counts['not_found'] );
		$this->assertSame( 3, $counts['invalid'] );
		$this->assertSame( 1, $counts['imported'] );
		$this->assertSame( 1, $counts['skipped_duplicate'] );
		$this->assertSame( array( '19.50', '2026-09-10' ), $this->anchor_meta( $id ) );
	}

	/**
	 * A file without the required columns is rejected.
	 */
	public function test_rejects_missing_columns(): void {
		$this->expectException( InvalidArgumentException::class );

		( new Importer() )->run( $this->csv( "id,price\n1,2\n" ), '2026-09-10' );
	}

	/**
	 * An invalid date is rejected.
	 */
	public function test_rejects_invalid_date(): void {
		$this->expectException( InvalidArgumentException::class );

		( new Importer() )->run( $this->csv( "product_id,regular_price\n" ), '2026-02-30' );
	}
}

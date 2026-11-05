<?php
/**
 * Tests for FeedGenerator — the daily price list run (clauses 2.1–2.5).
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\FeedGenerator;
use NeuralabAnchorPrice\FeedStorage;
use SimpleXMLElement;
use WC_Product_External;
use WC_Product_Grouped;

class Test_FeedGenerator extends TestCase {

	/**
	 * Generate a feed and return the result plus the parsed XML.
	 *
	 * The default feed has no product ID column, so by default a test-only `id`
	 * element is added to let row() find rows.
	 *
	 * @param bool $with_ids Add the test-only `id` element.
	 *
	 * @return array{0: array, 1: SimpleXMLElement}
	 */
	private function generate( bool $with_ids = true ): array {
		$add_id = static function ( $fields, $product ) {
			return array( 'id' => (string) $product->get_id() ) + $fields;
		};

		if ( $with_ids ) {
			add_filter( 'neuralab_anchor_price_feed_fields', $add_id, 10, 2 );
		}

		$result = ( new FeedGenerator() )->generate();

		remove_filter( 'neuralab_anchor_price_feed_fields', $add_id, 10 );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : 'generate() failed' );

		$xml = simplexml_load_file( FeedStorage::get_dir_path() . '/' . $result['file'] );
		$this->assertInstanceOf( SimpleXMLElement::class, $xml, 'Feed must be well-formed XML' );

		return array( $result, $xml );
	}

	/**
	 * Row for a product ID, or null.
	 *
	 * @param SimpleXMLElement $xml Feed.
	 * @param int              $id  Product ID.
	 */
	private function row( SimpleXMLElement $xml, int $id ): ?SimpleXMLElement {
		$rows = $xml->xpath( "//proizvod[id=$id]" );

		return $rows ? $rows[0] : null;
	}

	/**
	 * One row per listed simple product and variation; everything else is left out.
	 */
	public function test_row_selection(): void {
		$simple = $this->create_simple( '20', '', '19.99' );

		list( $variable, $variations ) = $this->create_variable(
			array(
				'blue' => array( 'anchor' => '45' ),
				'red'  => array(),
			)
		);

		list( , $draft_parent_variations ) = $this->create_variable( array( 'green' => array() ), 'draft' );

		$draft = $this->create_simple( '20' );
		$draft->set_status( 'draft' );
		$draft->save();

		$grouped = new WC_Product_Grouped();
		$grouped->set_status( 'publish' );
		$grouped->save();

		$external = new WC_Product_External();
		$external->set_status( 'publish' );
		$external->set_regular_price( '10' );
		$external->save();

		list( $result, $xml ) = $this->generate();

		$this->assertSame( 3, $result['rows'] );
		$this->assertNotNull( $this->row( $xml, $simple->get_id() ) );
		$this->assertNotNull( $this->row( $xml, $variations['blue']->get_id() ) );
		$this->assertNotNull( $this->row( $xml, $variations['red']->get_id() ) );

		foreach ( array( $variable, $draft_parent_variations['green'], $draft, $grouped, $external ) as $excluded ) {
			$this->assertNull( $this->row( $xml, $excluded->get_id() ), $excluded->get_type() . ' ' . $excluded->get_id() . ' must not be in the feed' );
		}
	}

	/**
	 * Anchor price and date are written per row; a missing anchor gives empty elements and is counted.
	 */
	public function test_anchor_columns(): void {
		$override = $this->create_simple( '20', '18', '19.99', '2025-05-02' );
		$default  = $this->create_simple( '30', '', '30' );
		$missing  = $this->create_simple( '40' );

		list( $result, $xml ) = $this->generate();

		$this->assertSame( '19.99', (string) $this->row( $xml, $override->get_id() )->sidrena_cijena );
		$this->assertSame( '2025-05-02', (string) $this->row( $xml, $override->get_id() )->datum_sidrene_cijene );
		$this->assertSame( '18.00', (string) $this->row( $xml, $override->get_id() )->maloprodajna_cijena );
		$this->assertSame( 'da', (string) $this->row( $xml, $override->get_id() )->posebni_oblik_prodaje );

		$this->assertSame( '2026-09-10', (string) $this->row( $xml, $default->get_id() )->datum_sidrene_cijene );

		$this->assertSame( '', (string) $this->row( $xml, $missing->get_id() )->sidrena_cijena );
		$this->assertSame( '', (string) $this->row( $xml, $missing->get_id() )->datum_sidrene_cijene );
		$this->assertSame( 1, $result['missing_anchor'] );
	}

	/**
	 * Every row has every configured column, in config order.
	 */
	public function test_every_row_has_every_column(): void {
		$this->create_simple( '20', '', '19.99' );
		$this->create_simple( '30' );

		list( , $xml ) = $this->generate( false );

		$expected = array_keys( \NeuralabAnchorPrice\Config::get( 'feed_fields' ) );

		foreach ( $xml->proizvod as $row ) {
			$this->assertSame( $expected, array_keys( get_object_vars( $row ) ) );
		}
	}

	/**
	 * Root attributes carry the store data and the sequence number.
	 */
	public function test_root_attributes(): void {
		$this->set_config(
			array(
				'store_address' => 'Ilica 150 Zagreb',
				'store_code'    => 'P-01',
			)
		);
		$this->create_simple();

		$sequence = FeedStorage::next_sequence();

		list( , $xml ) = $this->generate();

		$this->assertSame( 'webshop', (string) $xml['oblik_objekta'] );
		$this->assertSame( 'Ilica 150 Zagreb', (string) $xml['adresa_objekta'] );
		$this->assertSame( 'P-01', (string) $xml['oznaka_objekta'] );
		$this->assertSame( (string) $sequence, (string) $xml['broj_pohrane'] );
	}

	/**
	 * A successful run publishes the file under its final name, leaves no .tmp and uses the next sequence number.
	 */
	public function test_successful_run_publishes_and_commits_sequence(): void {
		$this->create_simple();
		$sequence = FeedStorage::next_sequence();

		list( $result ) = $this->generate();

		$this->assertStringContainsString( '_' . str_pad( (string) $sequence, 3, '0', STR_PAD_LEFT ) . '_', $result['file'] );
		$this->assertFileExists( FeedStorage::get_dir_path() . '/' . $result['file'] );
		$this->assertSame( array(), glob( FeedStorage::get_dir_path() . '/*.tmp' ) );
		$this->assertSame( $sequence + 1, FeedStorage::next_sequence() );
		$this->assertFalse( get_option( FeedGenerator::LOCK_OPTION ), 'Lock must be released' );
	}

	/**
	 * Pagination: products beyond the first batch are included.
	 */
	public function test_pagination_covers_all_batches(): void {
		$this->set_config( array( 'batch_size' => 2 ) );

		for ( $i = 0; $i < 5; $i++ ) {
			$this->create_simple();
		}

		list( $result ) = $this->generate();

		$this->assertSame( 5, $result['rows'] );
	}

	/**
	 * A fresh lock blocks a second run and doesn't consume a sequence number.
	 */
	public function test_fresh_lock_blocks_run(): void {
		$this->create_simple();
		add_option( FeedGenerator::LOCK_OPTION, array( 'acquired_at' => time() ), '', false );
		$sequence = FeedStorage::next_sequence();

		$result = ( new FeedGenerator() )->generate();

		$this->assertWPError( $result );
		$this->assertSame( 'feed_locked', $result->get_error_code() );
		$this->assertSame( $sequence, FeedStorage::next_sequence() );
	}

	/**
	 * A lock older than LOCK_TTL is treated as stale (crashed run) and taken over.
	 */
	public function test_stale_lock_is_taken_over(): void {
		$this->create_simple();
		add_option( FeedGenerator::LOCK_OPTION, array( 'acquired_at' => time() - FeedGenerator::LOCK_TTL - 1 ), '', false );

		list( $result ) = $this->generate();

		$this->assertSame( 1, $result['rows'] );
	}

	/**
	 * A failed run (unwritable directory) returns an error and doesn't consume a sequence number.
	 */
	public function test_failed_run_does_not_consume_sequence(): void {
		if ( 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Running as root; directory permissions are not enforced.' );
		}

		$this->create_simple();
		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );
		chmod( $dir, 0555 );
		$sequence = FeedStorage::next_sequence();

		$result = ( new FeedGenerator() )->generate();

		chmod( $dir, 0755 );

		$this->assertWPError( $result );
		$this->assertSame( $sequence, FeedStorage::next_sequence() );
		$this->assertFalse( get_option( FeedGenerator::LOCK_OPTION ), 'Lock must be released after a failure' );
	}
}

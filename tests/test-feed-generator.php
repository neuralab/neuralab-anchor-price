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

		$run = ( new FeedGenerator() )->generate();

		remove_filter( 'neuralab_anchor_price_feed_fields', $add_id, 10 );

		$this->assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : 'generate() failed' );

		$result = $run['sources']['webshop'];

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : 'webshop failed' );

		$xml = simplexml_load_file( FeedStorage::get_dir_path( 'webshop' ) . '/' . $result['file'] );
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
		$this->assertFileExists( FeedStorage::get_dir_path( 'webshop' ) . '/' . $result['file'] );
		$this->assertSame( array(), glob( FeedStorage::get_dir_path( 'webshop' ) . '/*.tmp' ) );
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

		$this->assertWPError( $result['sources']['webshop'] );
		$this->assertSame( $sequence, FeedStorage::next_sequence() );
		$this->assertFalse( get_option( FeedGenerator::LOCK_OPTION ), 'Lock must be released after a failure' );
	}

	/**
	 * Add a source through a hook.
	 *
	 * @param string $hook   before or after.
	 * @param string $key    Source key.
	 * @param mixed  $items  Value or callable for `items`.
	 * @param array  $fields Other fields to override.
	 */
	private function add_source( string $hook, string $key, $items, array $fields = array() ): void {
		add_filter(
			'neuralab_anchor_price_sources_' . $hook . '_webshop',
			function ( $sources ) use ( $key, $items, $fields ) {
				$sources[] = array_merge(
					array(
						'key'           => $key,
						'title'         => 'Title ' . $key,
						'store_type'    => 'poslovnica',
						'store_address' => 'Ilica 150 Zagreb',
						'store_code'    => strtoupper( $key ),
						'items'         => is_callable( $items ) ? $items : function () use ( $items ) {
							return $items;
						},
					),
					$fields
				);

				return $sources;
			}
		);
	}

	/**
	 * A hooked source is written to its own subfolder with its own attributes and rows.
	 */
	public function test_hooked_source_is_published(): void {
		$this->add_source(
			'before',
			'ilica',
			array(
				array(
					'naziv'               => 'Šišanje',
					'maloprodajna_cijena' => '15.00',
					'sidrena_cijena'      => null,
				),
				array(
					'naziv'               => 'Brijanje & njega',
					'maloprodajna_cijena' => 8,
					'sidrena_cijena'      => '7.50',
				),
			)
		);

		$run    = ( new FeedGenerator() )->generate();
		$result = $run['sources']['ilica'];

		$this->assertIsArray( $result );
		$this->assertSame( 'Title ilica', $result['title'] );
		$this->assertSame( 2, $result['rows'] );
		$this->assertStringStartsWith( 'poslovnica_Ilica-150-Zagreb_ILICA_roba_001_', $result['file'] );

		$xml = simplexml_load_file( FeedStorage::get_dir_path( 'ilica' ) . '/' . $result['file'] );

		$this->assertSame( 'poslovnica', (string) $xml['oblik_objekta'] );
		$this->assertSame( 'Ilica 150 Zagreb', (string) $xml['adresa_objekta'] );
		$this->assertSame( 'ILICA', (string) $xml['oznaka_objekta'] );
		$this->assertSame( '1', (string) $xml['broj_pohrane'] );
		$this->assertSame( 'Šišanje', (string) $xml->proizvod[0]->naziv );
		$this->assertSame( '', (string) $xml->proizvod[0]->sidrena_cijena );
		$this->assertSame( 'Brijanje & njega', (string) $xml->proizvod[1]->naziv );
		$this->assertSame( '8', (string) $xml->proizvod[1]->maloprodajna_cijena );
		$this->assertSame( 2, FeedStorage::next_sequence( 'ilica' ) );
	}

	/**
	 * The name filter runs once per source per run, not once for the name and again for the OIB check.
	 */
	public function test_name_filter_runs_once_per_source(): void {
		$calls  = 0;
		$filter = function ( $parts ) use ( &$calls ) {
			++$calls;

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		( new FeedGenerator() )->generate();

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertSame( 1, $calls );
	}

	/**
	 * Results come in display order; every source gets a file.
	 */
	public function test_all_sources_in_order(): void {
		$this->add_source( 'after', 'c', array() );
		$this->add_source( 'before', 'a', array() );

		$run = ( new FeedGenerator() )->generate();

		$this->assertSame( array( 'a', 'webshop', 'c' ), array_keys( $run['sources'] ) );

		foreach ( array( 'a', 'webshop', 'c' ) as $key ) {
			$this->assertCount( 1, FeedStorage::list_files( $key ), $key );
		}
	}

	/**
	 * Rows from a generator are written in batches and all arrive.
	 */
	public function test_hooked_source_batches(): void {
		$this->set_config( array( 'batch_size' => 2 ) );
		$this->add_source(
			'after',
			'gen',
			function () {
				for ( $i = 0; $i < 5; $i++ ) {
					yield array( 'naziv' => 'Row ' . $i );
				}
			}
		);

		$pages = array();
		$run   = ( new FeedGenerator() )->generate(
			function ( $key, $rows ) use ( &$pages ) {
				if ( 'gen' === $key ) {
					$pages[] = $rows;
				}
			}
		);

		$this->assertSame( 5, $run['sources']['gen']['rows'] );
		$this->assertSame( array( 2, 4, 5 ), $pages );
	}

	/**
	 * A failing source returns an error, leaves no file or .tmp, keeps its
	 * sequence, and the other sources are still published.
	 *
	 * @dataProvider failing_items_provider
	 *
	 * @param mixed $items Value or callable for `items`.
	 */
	public function test_failing_source_does_not_stop_others( $items ): void {
		$this->add_source( 'before', 'bad', $items );
		$this->add_source( 'after', 'good', array( array( 'naziv' => 'x' ) ) );

		$run = ( new FeedGenerator() )->generate();

		$this->assertWPError( $run['sources']['bad'] );
		$this->assertIsArray( $run['sources']['webshop'] );
		$this->assertIsArray( $run['sources']['good'] );
		$this->assertSame( array(), glob( FeedStorage::get_dir_path( 'bad' ) . '/*' . '.{xml,tmp}', GLOB_BRACE ) );
		$this->assertSame( 1, FeedStorage::next_sequence( 'bad' ) );
		$this->assertFalse( get_option( FeedGenerator::LOCK_OPTION ), 'Lock must be released' );
	}

	/**
	 * Cases for test_failing_source_does_not_stop_others.
	 *
	 * @return array
	 */
	public function failing_items_provider(): array {
		return array(
			'throws'           => array(
				function () {
					throw new \RuntimeException( 'POS offline' );
				},
			),
			'throws midway'    => array(
				function () {
					yield array( 'naziv' => 'ok' );
					throw new \RuntimeException( 'connection lost' );
				},
			),
			'not iterable'     => array( 'not a list' ),
			'row not an array' => array( array( array( 'naziv' => 'ok' ), 'oops' ) ),
			'nested value'     => array( array( array( 'naziv' => array( 'x' ) ) ) ),
		);
	}

	/**
	 * --source runs only that source; an unknown key fails before taking the lock.
	 */
	public function test_only_one_source(): void {
		$this->add_source( 'before', 'a', array() );

		$run = ( new FeedGenerator() )->generate( null, 'a' );

		$this->assertSame( array( 'a' ), array_keys( $run['sources'] ) );
		$this->assertSame( array(), FeedStorage::list_files( 'webshop' ) );

		$unknown = ( new FeedGenerator() )->generate( null, 'nope' );

		$this->assertWPError( $unknown );
		$this->assertSame( 'unknown_source', $unknown->get_error_code() );
		$this->assertFalse( get_option( FeedGenerator::LOCK_OPTION ) );
	}

	/**
	 * A run moves the webshop's old root files into its subfolder.
	 */
	public function test_run_migrates_legacy_files(): void {
		$root = FeedStorage::get_dir_path();
		wp_mkdir_p( $root );
		file_put_contents( $root . '/legacy.xml', '<cjenik/>' );

		$run = ( new FeedGenerator() )->generate();

		$this->assertSame( 1, $run['migrated'] );
		$this->assertFileExists( FeedStorage::get_dir_path( 'webshop' ) . '/legacy.xml' );
		$this->assertCount( 2, FeedStorage::list_files( 'webshop' ) );
	}

	/**
	 * Old files of a source that is no longer registered are pruned by a full run, not by a single-source run.
	 */
	public function test_unregistered_source_files_are_pruned(): void {
		$dir = FeedStorage::get_dir_path( 'gone' );
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/older.xml", '<cjenik/>' );
		touch( "$dir/older.xml", time() - 60 * DAY_IN_SECONDS );
		file_put_contents( "$dir/old.xml", '<cjenik/>' );
		touch( "$dir/old.xml", time() - 40 * DAY_IN_SECONDS );
		file_put_contents( "$dir/recent.xml", '<cjenik/>' );

		$only = ( new FeedGenerator() )->generate( null, 'webshop' );
		$this->assertSame( 0, $only['idle_pruned'] );
		$this->assertFileExists( "$dir/older.xml" );

		// older.xml was replaced 40 days ago; old.xml was replaced just now and stays for now.
		$run = ( new FeedGenerator() )->generate();
		$this->assertSame( 1, $run['idle_pruned'] );
		$this->assertFileDoesNotExist( "$dir/older.xml" );
		$this->assertFileExists( "$dir/old.xml" );
		$this->assertFileExists( "$dir/recent.xml" );
	}

	/**
	 * An empty hooked source still publishes a file, with zero rows, so the CLI can warn.
	 */
	public function test_empty_source_is_published_with_zero_rows(): void {
		$this->add_source( 'before', 'empty', array() );

		$run = ( new FeedGenerator() )->generate();

		$this->assertSame( 0, $run['sources']['empty']['rows'] );
		$this->assertCount( 1, FeedStorage::list_files( 'empty' ) );
	}

	/**
	 * Rows must have the same columns as the first row; their order doesn't matter and is normalised.
	 */
	public function test_rows_share_columns_of_first_row(): void {
		$this->add_source(
			'before',
			'ok',
			array(
				array(
					'naziv' => 'A',
					'cijena' => '1',
				),
				array(
					'cijena' => '2',
					'naziv'  => 'B',
				),
			)
		);

		$run = ( new FeedGenerator() )->generate();
		$xml = simplexml_load_file( FeedStorage::get_dir_path( 'ok' ) . '/' . $run['sources']['ok']['file'] );

		$this->assertSame( array( 'naziv', 'cijena' ), array_keys( get_object_vars( $xml->proizvod[1] ) ) );
		$this->assertSame( 'B', (string) $xml->proizvod[1]->naziv );
	}

	/**
	 * Rows with different columns, an empty first row, or columns that collide as XML names fail the source.
	 *
	 * @dataProvider bad_structure_provider
	 *
	 * @param array $rows Rows from the source.
	 */
	public function test_bad_row_structure_fails_source( array $rows ): void {
		$this->add_source( 'before', 'bad', $rows );

		$run = ( new FeedGenerator() )->generate();

		$this->assertWPError( $run['sources']['bad'] );
		$this->assertSame( array(), FeedStorage::list_files( 'bad' ) );
		$this->assertSame( 1, FeedStorage::next_sequence( 'bad' ) );
	}

	/**
	 * Cases for test_bad_row_structure_fails_source.
	 *
	 * @return array
	 */
	public function bad_structure_provider(): array {
		return array(
			'missing column'   => array( array( array( 'a' => '1', 'b' => '2' ), array( 'a' => '1' ) ) ),
			'extra column'     => array( array( array( 'a' => '1' ), array( 'a' => '1', 'b' => '2' ) ) ),
			'different column' => array( array( array( 'a' => '1' ), array( 'b' => '1' ) ) ),
			'empty first row'  => array( array( array() ) ),
			'colliding names'  => array( array( array( 'a b' => '1', 'a_b' => '2' ) ) ),
		);
	}

	/**
	 * The lock is refreshed during long row pulls, but not on every row.
	 */
	public function test_lock_refresh_is_throttled(): void {
		$generator = new FeedGenerator();
		$method    = new \ReflectionMethod( $generator, 'maybe_refresh_lock' );
		$method->setAccessible( true );
		$property = new \ReflectionProperty( $generator, 'lock_refreshed_at' );
		$property->setAccessible( true );

		add_option( FeedGenerator::LOCK_OPTION, array( 'acquired_at' => 1000 ), '', false );

		$property->setValue( $generator, time() - 5 );
		$method->invoke( $generator );
		$this->assertSame( 1000, get_option( FeedGenerator::LOCK_OPTION )['acquired_at'], 'Within 30 seconds: no write' );

		$property->setValue( $generator, time() - 31 );
		$method->invoke( $generator );
		$this->assertGreaterThan( 1000, get_option( FeedGenerator::LOCK_OPTION )['acquired_at'], 'After 30 seconds: refreshed' );
	}

	/**
	 * An on-demand source is left out of a full run, listed as skipped, and its items() is never called.
	 */
	public function test_full_run_skips_on_demand_source(): void {
		$called = false;
		$this->add_source(
			'before',
			'upload',
			function () use ( &$called ) {
				$called = true;

				return array( array( 'naziv' => 'x' ) );
			},
			array( 'on_demand' => true )
		);

		$run = ( new FeedGenerator() )->generate();

		$this->assertSame( array( 'webshop' ), array_keys( $run['sources'] ) );
		$this->assertSame( array( 'upload' ), $run['skipped'] );
		$this->assertFalse( $called );
		$this->assertSame( array(), FeedStorage::list_files( 'upload' ) );
		$this->assertSame( 1, FeedStorage::next_sequence( 'upload' ) );
	}

	/**
	 * Asking for an on-demand source by key runs it, and only it.
	 */
	public function test_on_demand_source_runs_when_asked_for(): void {
		$this->add_source( 'before', 'upload', array( array( 'naziv' => 'x' ) ), array( 'on_demand' => true ) );

		$run = ( new FeedGenerator() )->generate( null, 'upload' );

		$this->assertSame( array( 'upload' ), array_keys( $run['sources'] ) );
		$this->assertSame( array(), $run['skipped'] );
		$this->assertSame( 1, $run['sources']['upload']['rows'] );
		$this->assertCount( 1, FeedStorage::list_files( 'upload' ) );
	}

	/**
	 * Retention still applies to an on-demand source's replaced files when the daily run skips it,
	 * but its current file stays however old: a list published once must remain available.
	 */
	public function test_full_run_prunes_skipped_on_demand_files(): void {
		$this->add_source( 'before', 'upload', array(), array( 'on_demand' => true ) );

		$dir = FeedStorage::get_dir_path( 'upload' );
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/older.xml", '<cjenik/>' );
		touch( "$dir/older.xml", time() - 60 * DAY_IN_SECONDS );
		file_put_contents( "$dir/current.xml", '<cjenik/>' );
		touch( "$dir/current.xml", time() - 40 * DAY_IN_SECONDS );

		$run = ( new FeedGenerator() )->generate();

		$this->assertSame( 1, $run['idle_pruned'] );
		$this->assertFileDoesNotExist( "$dir/older.xml" );
		$this->assertFileExists( "$dir/current.xml" );
	}
}

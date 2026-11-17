<?php
/**
 * Tests for Sources — the webshop source and the before/after hooks.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Sources;

class Test_Sources extends TestCase {

	/**
	 * A valid source definition.
	 *
	 * @param string $key  Key.
	 * @param array  $over Fields to override.
	 */
	private function source( string $key, array $over = array() ): array {
		return array_merge(
			array(
				'key'           => $key,
				'title'         => 'Source ' . $key,
				'store_type'    => 'poslovnica',
				'store_address' => 'Ilica 150 Zagreb',
				'store_code'    => strtoupper( $key ),
				'items'         => function () {
					return array();
				},
			),
			$over
		);
	}

	/**
	 * Add sources through one of the hooks.
	 *
	 * @param string $hook    before or after.
	 * @param array  $sources Sources.
	 */
	private function add( string $hook, array $sources ): void {
		add_filter(
			'neuralab_anchor_price_sources_' . $hook . '_webshop',
			function ( $list ) use ( $sources ) {
				return array_merge( $list, $sources );
			}
		);
	}

	/**
	 * Keys of the current sources, in order.
	 */
	private function keys(): array {
		return wp_list_pluck( Sources::all(), 'key' );
	}

	/**
	 * Without hooks the webshop is the only source, built from config.
	 */
	public function test_webshop_is_the_default_source(): void {
		$this->set_config(
			array(
				'webshop_title' => 'Internetska trgovina',
				'store_type'    => 'webshop',
				'store_address' => 'www.shop.hr',
				'store_code'    => 'WS-01',
			)
		);

		$all = Sources::all();

		$this->assertCount( 1, $all );
		$this->assertSame( 'webshop', $all[0]['key'] );
		$this->assertSame( 'Internetska trgovina', $all[0]['title'] );
		$this->assertSame( 'www.shop.hr', $all[0]['store_address'] );
		$this->assertNull( $all[0]['items'] );
	}

	/**
	 * Sources from the before hook come before the webshop, after-hook ones after it.
	 */
	public function test_order_is_before_webshop_after(): void {
		$this->add( 'after', array( $this->source( 'c' ) ) );
		$this->add( 'before', array( $this->source( 'a' ), $this->source( 'b' ) ) );
		$this->add( 'after', array( $this->source( 'd' ) ) );

		$this->assertSame( array( 'a', 'b', 'webshop', 'c', 'd' ), $this->keys() );
	}

	/**
	 * An empty address falls back to the site domain, as for the webshop.
	 */
	public function test_empty_address_falls_back_to_domain(): void {
		$this->add( 'before', array( $this->source( 'a', array( 'store_address' => '' ) ) ) );

		$this->assertSame( 'example.org', Sources::get( 'a' )['store_address'] );
	}

	/**
	 * Invalid entries are dropped and reported; valid ones are kept.
	 *
	 * @dataProvider invalid_provider
	 *
	 * @param array $override Fields to override on a valid source.
	 * @param array $remove   Fields to remove.
	 */
	public function test_invalid_entries_are_dropped( array $override, array $remove = array() ): void {
		$entry = array_merge( $this->source( 'bad' ), $override );

		foreach ( $remove as $field ) {
			unset( $entry[ $field ] );
		}

		$reasons = array();
		add_action(
			'neuralab_anchor_price_source_rejected',
			function ( $rejected, $reason ) use ( &$reasons ) {
				$reasons[] = $reason;
			},
			10,
			2
		);

		$this->add( 'before', array( $entry, $this->source( 'good' ) ) );

		$this->assertSame( array( 'good', 'webshop' ), wp_list_pluck( Sources::all( true ), 'key' ) );
		$this->assertCount( 1, $reasons );
	}

	/**
	 * Cases for test_invalid_entries_are_dropped.
	 *
	 * @return array
	 */
	public function invalid_provider(): array {
		return array(
			'no title'           => array( array(), array( 'title' ) ),
			'blank title'        => array( array( 'title' => '  ' ) ),
			'no store type'      => array( array(), array( 'store_type' ) ),
			'bad key'            => array( array( 'key' => 'Bad Key' ) ),
			'no items'           => array( array(), array( 'items' ) ),
			'items not callable' => array( array( 'items' => 'nope_not_a_function' ) ),
			'reserved key'       => array( array( 'key' => 'webshop', 'store_code' => 'X-1' ) ),
		);
	}

	/**
	 * Dropped entries are reported only when asked to (the price list run), not on page views.
	 */
	public function test_rejections_are_reported_only_on_request(): void {
		$reported = 0;
		add_action(
			'neuralab_anchor_price_source_rejected',
			function () use ( &$reported ) {
				++$reported;
			}
		);

		$this->add( 'before', array( $this->source( 'bad', array( 'title' => '' ) ) ) );

		Sources::all();
		Sources::get( 'bad' );
		$this->assertSame( 0, $reported );

		Sources::all( true );
		$this->assertSame( 1, $reported );
	}

	/**
	 * Keys are limited to 64 characters: the sequence option name has a hard limit.
	 */
	public function test_key_length_is_limited(): void {
		$this->add( 'before', array( $this->source( str_repeat( 'a', 64 ) ), $this->source( str_repeat( 'b', 65 ) ) ) );

		$this->assertSame( array( str_repeat( 'a', 64 ), 'webshop' ), $this->keys() );
	}

	/**
	 * on_demand defaults to false and is read as a boolean; the webshop is never on demand.
	 */
	public function test_on_demand_flag(): void {
		$this->add( 'before', array( $this->source( 'a' ), $this->source( 'b', array( 'on_demand' => true ) ) ) );

		$this->assertFalse( Sources::get( 'a' )['on_demand'] );
		$this->assertTrue( Sources::get( 'b' )['on_demand'] );
		$this->assertFalse( Sources::get( 'webshop' )['on_demand'] );
	}

	/**
	 * A non-array entry is dropped.
	 */
	public function test_non_array_entry_is_dropped(): void {
		$this->add( 'after', array( 'string', 42, $this->source( 'ok' ) ) );

		$this->assertSame( array( 'webshop', 'ok' ), $this->keys() );
	}

	/**
	 * Duplicate keys: the first one wins. File names are not compared.
	 */
	public function test_duplicates_first_wins(): void {
		$this->add( 'before', array( $this->source( 'a' ), $this->source( 'a', array( 'store_code' => 'OTHER' ) ) ) );
		$this->add( 'after', array( $this->source( 'b', array( 'store_code' => 'A' ) ) ) );

		$this->assertSame( array( 'a', 'webshop', 'b' ), $this->keys() );
	}

	/**
	 * Lookup by key.
	 */
	public function test_get_returns_source_or_null(): void {
		$this->add( 'after', array( $this->source( 'a' ) ) );

		$this->assertSame( 'Source a', Sources::get( 'a' )['title'] );
		$this->assertNull( Sources::get( 'missing' ) );
	}

	/**
	 * Sources default to goods and a named location.
	 */
	public function test_source_defaults_to_goods_and_location(): void {
		$this->add( 'after', array( $this->source( 'ilica' ) ) );

		$source = Sources::get( 'ilica' );

		$this->assertSame( 'roba', $source['kind'] );
	}

	/**
	 * Any kind is accepted, so new kinds of goods need no plugin update.
	 */
	public function test_any_kind_is_accepted(): void {
		$this->add( 'after', array( $this->source( 'ljekarna', array( 'kind' => 'lijekovi' ) ) ) );

		$this->assertSame( 'lijekovi', Sources::get( 'ljekarna' )['kind'] );
	}

	/**
	 * An empty or non-string kind falls back to roba.
	 */
	public function test_empty_kind_falls_back_to_goods(): void {
		$this->add( 'after', array( $this->source( 'a', array( 'kind' => '' ) ), $this->source( 'b', array( 'kind' => 5, 'store_code' => 'B' ) ) ) );

		$this->assertSame( 'roba', Sources::get( 'a' )['kind'] );
		$this->assertSame( 'roba', Sources::get( 'b' )['kind'] );
	}

	/**
	 * Goods and services of the same store get different file names.
	 */
	public function test_kind_separates_file_names(): void {
		$this->add(
			'after',
			array(
				$this->source( 'ilica', array( 'store_code' => 'P-1' ) ),
				$this->source( 'ilica-usluge', array( 'store_code' => 'P-1', 'kind' => 'usluge' ) ),
			)
		);

		$this->assertNotNull( Sources::get( 'ilica' ) );
		$this->assertNotNull( Sources::get( 'ilica-usluge' ) );
	}

	/**
	 * The store code is optional.
	 */
	public function test_store_code_is_optional(): void {
		$source = $this->source( 'all' );
		unset( $source['store_code'] );

		$this->add( 'after', array( $source ) );

		$this->assertSame( '', Sources::get( 'all' )['store_code'] );
	}
}

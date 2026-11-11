<?php
/**
 * Tests for FeedEndpoint — the HTML archive index.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\FeedEndpoint;
use NeuralabAnchorPrice\FeedStorage;
use ReflectionMethod;

class Test_Feed_Endpoint extends TestCase {

	/**
	 * Render the index page.
	 */
	private function index(): string {
		$method = new ReflectionMethod( FeedEndpoint::class, 'render_index' );
		$method->setAccessible( true );

		return (string) $method->invoke( new FeedEndpoint() );
	}

	/**
	 * The index is HTML with a link to each published file, newest first.
	 */
	public function test_index_lists_files_as_links(): void {
		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/old.xml", '<cjenik/>' );
		touch( "$dir/old.xml", time() - DAY_IN_SECONDS );
		file_put_contents( "$dir/new.xml", '<cjenik/>' );

		$html = $this->index();

		$this->assertStringStartsWith( '<!DOCTYPE html>', $html );
		$this->assertStringContainsString( '<a href="' . FeedStorage::get_file_url( 'new.xml' ) . '">new.xml</a>', $html );
		$this->assertStringContainsString( '<a href="' . FeedStorage::get_file_url( 'old.xml' ) . '">old.xml</a>', $html );
		$this->assertLessThan( strpos( $html, 'old.xml' ), strpos( $html, 'new.xml' ) );
		$this->assertStringNotContainsString( 'xml-stylesheet', $html );
	}

	/**
	 * Title and subtitle come from config and are escaped; an empty subtitle is hidden.
	 */
	public function test_index_heading_is_escaped_and_subtitle_optional(): void {
		$this->set_config(
			array(
				'archive_title'    => 'Cjenik <b>',
				'archive_subtitle' => '',
			)
		);

		$html = $this->index();

		$this->assertStringContainsString( 'Cjenik &lt;b&gt;', $html );
		$this->assertStringNotContainsString( 'Cjenik <b>', $html );
		$this->assertStringNotContainsString( '<p>', $html );
	}

	/**
	 * Add a source through a hook.
	 *
	 * @param string $hook  before or after.
	 * @param string $key   Source key.
	 * @param string $title Table title.
	 */
	private function add_source( string $hook, string $key, string $title ): void {
		add_filter(
			'neuralab_anchor_price_sources_' . $hook . '_webshop',
			function ( $sources ) use ( $key, $title ) {
				$sources[] = array(
					'key'           => $key,
					'title'         => $title,
					'store_type'    => 'poslovnica',
					'store_address' => 'Ilica 150 Zagreb',
					'store_code'    => strtoupper( $key ),
					'items'         => function () {
						return array();
					},
				);

				return $sources;
			}
		);
	}

	/**
	 * Write a published file into a source's subfolder.
	 *
	 * @param string $source Source key.
	 * @param string $name   File name.
	 */
	private function publish( string $source, string $name ): void {
		$dir = FeedStorage::get_dir_path( $source );
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/$name", '<cjenik/>' );
	}

	/**
	 * Without hooks there is one table, titled from config.
	 */
	public function test_webshop_table_has_its_title(): void {
		$this->set_config( array( 'webshop_title' => 'Internetska <trgovina>' ) );
		$this->publish( 'webshop', 'web.xml' );

		$html = $this->index();

		$this->assertSame( 1, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<h2 id="nap-source-webshop">Internetska &lt;trgovina&gt;</h2>', $html );
		$this->assertStringContainsString( '>web.xml</a>', $html );
	}

	/**
	 * Tables come in the order before, webshop, after; each lists only its own files.
	 */
	public function test_tables_in_order_with_own_files(): void {
		$this->add_source( 'after', 'c', 'Usluge' );
		$this->add_source( 'before', 'a', 'Poslovnica Ilica' );

		$this->publish( 'a', 'a-file.xml' );
		$this->publish( 'webshop', 'web-file.xml' );
		$this->publish( 'c', 'c-file.xml' );

		$html = $this->index();

		$this->assertSame( 3, substr_count( $html, '<table' ) );

		$positions = array(
			strpos( $html, 'Poslovnica Ilica' ),
			strpos( $html, 'a-file.xml' ),
			strpos( $html, 'Webshop' ),
			strpos( $html, 'web-file.xml' ),
			strpos( $html, 'Usluge' ),
			strpos( $html, 'c-file.xml' ),
		);

		$sorted = $positions;
		sort( $sorted );

		$this->assertNotContains( false, $positions );
		$this->assertSame( $sorted, $positions );
	}

	/**
	 * A source without files still shows its table, with a message.
	 */
	public function test_source_without_files_shows_empty_state(): void {
		$this->add_source( 'before', 'a', 'Poslovnica Ilica' );

		$html = $this->index();

		$this->assertSame( 2, substr_count( $html, 'Još nema objavljenih cjenika.' ) );
		$this->assertStringContainsString( 'Poslovnica Ilica', $html );
	}

	/**
	 * Titles from hooks are escaped.
	 */
	public function test_hooked_title_is_escaped(): void {
		$this->add_source( 'before', 'a', '<script>alert(1)</script>' );

		$html = $this->index();

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	/**
	 * A file of an unregistered source is still served, but not listed.
	 */
	public function test_unregistered_source_is_not_listed(): void {
		$this->publish( 'gone', 'gone-file.xml' );

		$this->assertStringNotContainsString( 'gone-file.xml', $this->index() );
		$this->assertNotNull( FeedStorage::resolve( 'gone-file.xml' ) );
	}
}

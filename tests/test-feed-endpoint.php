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
}

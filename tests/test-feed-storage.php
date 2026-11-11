<?php
/**
 * Tests for FeedStorage — file names (clause 2.4), sequence, archive, pruning.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use DateTimeImmutable;
use DateTimeZone;
use NeuralabAnchorPrice\FeedFileWriter;
use NeuralabAnchorPrice\FeedStorage;

class Test_FeedStorage extends TestCase {

	/**
	 * Unix timestamp for a Zagreb local time.
	 *
	 * @param string $local Local date and time.
	 */
	private function zagreb( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( 'Europe/Zagreb' ) ) )->getTimestamp();
	}

	/**
	 * Matches the regulation's pattern, using its own example values.
	 */
	public function test_filename_follows_regulation_pattern(): void {
		$this->set_config(
			array(
				'store_type'    => 'prodavaonica',
				'store_address' => 'Ilica 150 Zagreb',
				'store_code'    => 'P-01',
			)
		);

		$this->assertSame(
			'prodavaonica_Ilica-150-Zagreb_P-01_104_01.10.2026_07-45.xml',
			FeedStorage::build_filename( 104, $this->zagreb( '2026-10-01 07:45' ) )
		);
	}

	/**
	 * Diacritics are transliterated, nothing is dropped.
	 */
	public function test_filename_transliterates_diacritics(): void {
		$this->set_config( array( 'store_address' => 'Đure Basaričeka 5 Čakovec' ) );

		$this->assertStringContainsString(
			'_Dure-Basariceka-5-Cakovec_',
			FeedStorage::build_filename( 1, time() )
		);
	}

	/**
	 * Underscore is the part separator, so it must never appear inside a part.
	 */
	public function test_filename_parts_contain_no_underscore(): void {
		$this->set_config(
			array(
				'store_type'    => 'web_shop',
				'store_address' => 'A_B',
				'store_code'    => 'W_1',
			)
		);

		$parts = explode( '_', FeedStorage::build_filename( 1, $this->zagreb( '2026-10-01 07:45' ) ) );

		$this->assertCount( 6, $parts );
		$this->assertSame( array( 'web-shop', 'A-B', 'W-1', '001' ), array_slice( $parts, 0, 4 ) );
	}

	/**
	 * Sequence is padded to 3 digits and grows past 999.
	 */
	public function test_sequence_padding(): void {
		$ts = $this->zagreb( '2026-10-01 07:45' );

		$this->assertStringContainsString( '_007_', FeedStorage::build_filename( 7, $ts ) );
		$this->assertStringContainsString( '_1234_', FeedStorage::build_filename( 1234, $ts ) );
	}

	/**
	 * An empty store address falls back to the site domain.
	 */
	public function test_empty_address_uses_site_domain(): void {
		$this->set_config( array( 'store_address' => '' ) );

		$this->assertStringContainsString( '_example.org_', FeedStorage::build_filename( 1, time() ) );
	}

	/**
	 * Regression: dotted parts must survive into the written file path.
	 * sanitize_file_name() turned short middle segments like "ddev" in
	 * "greenfield-test.ddev.site" into "ddev_", so the saved file didn't match its URL.
	 */
	public function test_dotted_address_is_kept_in_file_path(): void {
		$this->set_config( array( 'store_address' => 'www.shop.hr' ) );

		$filename = FeedStorage::build_filename( 1, time() );

		$this->assertStringContainsString( '_www.shop.hr_', $filename );
		$this->assertSame( $filename, basename( FeedFileWriter::get_file_path( $filename ) ) );
	}

	/**
	 * next_sequence() only advances once a run commits it.
	 */
	public function test_sequence_advances_only_on_commit(): void {
		$first = FeedStorage::next_sequence();

		$this->assertSame( $first, FeedStorage::next_sequence(), 'Reading must not consume a number' );

		FeedStorage::commit_sequence( $first );

		$this->assertSame( $first + 1, FeedStorage::next_sequence() );
	}

	/**
	 * resolve() only returns published feed files, never paths outside the directory.
	 */
	public function test_resolve_rejects_unknown_and_traversal(): void {
		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/webshop_a_b_001_01.10.2026_07-45.xml', '<cjenik/>' );

		$this->assertSame( $dir . '/webshop_a_b_001_01.10.2026_07-45.xml', FeedStorage::resolve( 'webshop_a_b_001_01.10.2026_07-45.xml' ) );

		foreach ( array( 'nope.xml', '../wp-config.php', '../../../wp-config.xml', 'index.php', '' ) as $bad ) {
			$this->assertNull( FeedStorage::resolve( $bad ), $bad );
		}
	}

	/**
	 * Pruning deletes files older than retention_days and keeps newer ones.
	 */
	public function test_prune_respects_retention(): void {
		$this->set_config( array( 'retention_days' => 35 ) );

		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );

		$files = array(
			'old.xml'    => time() - 40 * DAY_IN_SECONDS,
			'recent.xml' => time() - 30 * DAY_IN_SECONDS,
			'today.xml'  => time(),
		);

		foreach ( $files as $name => $mtime ) {
			file_put_contents( "$dir/$name", '<cjenik/>' );
			touch( "$dir/$name", $mtime );
		}

		$this->assertSame( 1, FeedStorage::prune() );
		$this->assertSame( array( 'today.xml', 'recent.xml' ), wp_list_pluck( FeedStorage::list_files(), 'name' ) );
	}

	/**
	 * Retention can never go below the legal 30 days, even if misconfigured.
	 */
	public function test_prune_never_goes_below_30_days(): void {
		$this->set_config( array( 'retention_days' => 1 ) );

		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/a.xml", '<cjenik/>' );
		touch( "$dir/a.xml", time() - 20 * DAY_IN_SECONDS );

		$this->assertSame( 0, FeedStorage::prune() );
	}

	/**
	 * A source's file name uses its own parameters, not the webshop's.
	 */
	public function test_filename_uses_source_parameters(): void {
		$source = array(
			'store_type'    => 'usluge',
			'store_address' => 'Ilica 150 Zagreb',
			'store_code'    => 'U-02',
		);

		$this->assertSame(
			'usluge_Ilica-150-Zagreb_U-02_003_01.10.2026_07-45.xml',
			FeedStorage::build_filename( 3, $this->zagreb( '2026-10-01 07:45' ), $source )
		);
	}

	/**
	 * Each source counts its own file numbers; the webshop keeps its option.
	 */
	public function test_sequence_is_per_source(): void {
		FeedStorage::commit_sequence( 5 );
		FeedStorage::commit_sequence( 2, 'ilica' );

		$this->assertSame( 6, FeedStorage::next_sequence() );
		$this->assertSame( 3, FeedStorage::next_sequence( 'ilica' ) );
		$this->assertSame( 1, FeedStorage::next_sequence( 'other' ) );
		$this->assertSame( 5, (int) get_option( 'nap_feed_sequence' ) );
	}

	/**
	 * Files are listed per source subfolder; the webshop also sees unmigrated root files.
	 */
	public function test_list_files_per_source_with_legacy_root(): void {
		$root = FeedStorage::get_dir_path();
		wp_mkdir_p( $root );
		wp_mkdir_p( FeedStorage::get_dir_path( 'webshop' ) );
		wp_mkdir_p( FeedStorage::get_dir_path( 'ilica' ) );

		file_put_contents( $root . '/legacy.xml', '<cjenik/>' );
		file_put_contents( FeedStorage::get_dir_path( 'webshop' ) . '/web.xml', '<cjenik/>' );
		file_put_contents( FeedStorage::get_dir_path( 'ilica' ) . '/shop.xml', '<cjenik/>' );

		$this->assertEqualsCanonicalizing( array( 'legacy.xml', 'web.xml' ), wp_list_pluck( FeedStorage::list_files(), 'name' ) );
		$this->assertSame( array( 'shop.xml' ), wp_list_pluck( FeedStorage::list_files( 'ilica' ), 'name' ) );
		$this->assertSame( array(), FeedStorage::list_files( 'none' ) );
	}

	/**
	 * Migration moves root files into the webshop folder and keeps their modified time.
	 */
	public function test_migrate_legacy_moves_root_files(): void {
		$root = FeedStorage::get_dir_path();
		wp_mkdir_p( $root );
		file_put_contents( $root . '/old.xml', '<cjenik/>' );
		touch( $root . '/old.xml', time() - 10 * DAY_IN_SECONDS );
		$mtime = filemtime( $root . '/old.xml' );

		$this->assertSame( 1, FeedStorage::migrate_legacy() );
		$this->assertFileDoesNotExist( $root . '/old.xml' );
		$this->assertFileExists( FeedStorage::get_dir_path( 'webshop' ) . '/old.xml' );
		$this->assertSame( $mtime, filemtime( FeedStorage::get_dir_path( 'webshop' ) . '/old.xml' ) );
		$this->assertSame( 0, FeedStorage::migrate_legacy(), 'Second run has nothing to move' );
	}

	/**
	 * resolve() finds files in any subfolder, even of an unregistered source.
	 */
	public function test_resolve_searches_subfolders(): void {
		$dir = FeedStorage::get_dir_path( 'gone' );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/archived.xml', '<cjenik/>' );

		$this->assertSame( $dir . '/archived.xml', FeedStorage::resolve( 'archived.xml' ) );
		$this->assertNull( FeedStorage::resolve( 'gone/archived.xml' . '/..' ) );
	}

	/**
	 * Pruning only touches the given source.
	 */
	public function test_prune_is_per_source(): void {
		$old = time() - 40 * DAY_IN_SECONDS;

		foreach ( array( 'webshop', 'ilica' ) as $key ) {
			wp_mkdir_p( FeedStorage::get_dir_path( $key ) );
			$file = FeedStorage::get_dir_path( $key ) . '/old.xml';
			file_put_contents( $file, '<cjenik/>' );
			touch( $file, $old );
		}

		$this->assertSame( 1, FeedStorage::prune( 'ilica' ) );
		$this->assertSame( array(), FeedStorage::list_files( 'ilica' ) );
		$this->assertCount( 1, FeedStorage::list_files() );
	}

	/**
	 * A key that is not a valid slug must throw, never resolve to another folder (such as the root, which prune() would then clean).
	 */
	public function test_invalid_source_key_throws(): void {
		foreach ( array( 'Ilica', '../x', 'a/b', '-a', str_repeat( 'a', 65 ) ) as $bad ) {
			try {
				FeedStorage::get_dir_path( $bad );
				$this->fail( 'Expected an exception for ' . $bad );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertSame( 'Invalid price list source key.', $e->getMessage() );
			}
		}

		$this->assertSame( FeedStorage::get_dir_path() . '/ilica-2', FeedStorage::get_dir_path( 'ilica-2' ) );
	}

	/**
	 * source_dirs() lists subfolders that are valid keys, registered or not.
	 */
	public function test_source_dirs(): void {
		wp_mkdir_p( FeedStorage::get_dir_path( 'webshop' ) );
		wp_mkdir_p( FeedStorage::get_dir_path( 'gone' ) );
		wp_mkdir_p( FeedStorage::get_dir_path() . '/Not A Key' );

		$dirs = FeedStorage::source_dirs();
		sort( $dirs );

		$this->assertSame( array( 'gone', 'webshop' ), $dirs );
	}
}

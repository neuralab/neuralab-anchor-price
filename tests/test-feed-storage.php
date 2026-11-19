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
use NeuralabAnchorPrice\Sources;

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
			'prodavaonica_Ilica-150-Zagreb_P-01_roba_104_20261001_0745.xml',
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

		$this->assertCount( 7, $parts );
		$this->assertSame( array( 'web-shop', 'A-B', 'W-1', 'roba', '001' ), array_slice( $parts, 0, 5 ) );
	}

	/**
	 * The OIB leads the name once it is set.
	 */
	public function test_filename_starts_with_oib(): void {
		$this->set_config( array( 'oib' => '12345678901' ) );

		$this->assertSame(
			'12345678901_webshop_example.org_WS-01_roba_001_20261001_0745.xml',
			FeedStorage::build_filename( 1, $this->zagreb( '2026-10-01 07:45' ) )
		);
	}

	/**
	 * A source of services says so in the name.
	 */
	public function test_filename_has_kind_of_source(): void {
		$source = array(
			'store_type'    => 'poslovnica',
			'store_address' => 'Ilica 1',
			'store_code'    => 'P-1',
			'kind'          => 'usluge',
		);

		$this->assertStringContainsString( '_P-1_usluge_001_', FeedStorage::build_filename( 1, time(), $source ) );
	}

	/**
	 * The filter can change, drop and reorder parts, but not the sequence number, even by adding a `sequence` key.
	 */
	public function test_filename_parts_filter(): void {
		$filter = function ( $parts ) {
			$parts['store_code'] = 'XYZ č';
			$parts['sequence']   = '999'; // Not a known part: must not reach the name.
			$parts['date']       = '17.11.2026';
			unset( $parts['kind'] );

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$name = FeedStorage::build_filename( 5, $this->zagreb( '2026-10-01 07:45' ) );

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertSame( 'webshop_example.org_XYZ-c_005_17.11.2026_0745.xml', $name );
	}

	/**
	 * The sequence number isn't in the filter's parts, so unsetting it changes nothing.
	 */
	public function test_filename_parts_filter_cannot_remove_sequence(): void {
		$filter = function ( $parts ) {
			unset( $parts['sequence'] );

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$name = FeedStorage::build_filename( 5, $this->zagreb( '2026-10-01 07:45' ) );

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertSame( 'webshop_example.org_WS-01_roba_005_20261001_0745.xml', $name );
	}

	/**
	 * A filter that returns a non-string part can't put "Array" in the name.
	 */
	public function test_non_scalar_filter_part_is_left_out(): void {
		$filter = function ( $parts ) {
			$parts['store_code'] = array( 'x' );

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$name = FeedStorage::build_filename( 1, $this->zagreb( '2026-10-01 07:45' ) );

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertSame( 'webshop_example.org_roba_001_20261001_0745.xml', $name );
	}

	/**
	 * The OIB can come from the filter, which then counts as set.
	 */
	public function test_oib_missing_follows_the_filter(): void {
		$source = Sources::webshop();

		$this->assertTrue( FeedStorage::parts_lack_oib( FeedStorage::name_parts( time(), $source ) ) );

		$filter = function ( $parts ) {
			$parts['oib'] = '12345678901';

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$missing = FeedStorage::parts_lack_oib( FeedStorage::name_parts( time(), $source ) );

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertFalse( $missing );
	}

	/**
	 * A store type is used as given; underscores become hyphens.
	 */
	public function test_store_type_is_used_as_given(): void {
		$this->set_config(
			array(
				'oib'        => '12345678901',
				'store_type' => 'ZA_SVA_PRODAJNA_MJESTA',
			)
		);

		$this->assertSame(
			'12345678901_ZA-SVA-PRODAJNA-MJESTA_example.org_WS-01_roba_002_20261001_0745.xml',
			FeedStorage::build_filename( 2, $this->zagreb( '2026-10-01 07:45' ) )
		);
	}

	/**
	 * Address and code can be left out with the filter.
	 */
	public function test_filter_can_leave_out_address_and_code(): void {
		$filter = function ( $parts ) {
			unset( $parts['store_address'], $parts['store_code'] );

			return $parts;
		};

		add_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$name = FeedStorage::build_filename( 1, $this->zagreb( '2026-10-01 07:45' ) );

		remove_filter( 'neuralab_anchor_price_filename_parts', $filter );

		$this->assertSame( 'webshop_roba_001_20261001_0745.xml', $name );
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
		file_put_contents( $dir . '/webshop_a_b_001_20261001_0745.xml', '<cjenik/>' );

		$this->assertSame( $dir . '/webshop_a_b_001_20261001_0745.xml', FeedStorage::resolve( 'webshop_a_b_001_20261001_0745.xml' ) );

		foreach ( array( 'nope.xml', '../wp-config.php', '../../../wp-config.xml', 'index.php', '' ) as $bad ) {
			$this->assertNull( FeedStorage::resolve( $bad ), $bad );
		}
	}

	/**
	 * Create files in the webshop's folder, with ages in days.
	 *
	 * @param array<string, int> $ages File name => age in days.
	 */
	private function make_files( array $ages ): void {
		$dir = FeedStorage::get_dir_path();
		wp_mkdir_p( $dir );

		foreach ( $ages as $name => $days ) {
			file_put_contents( "$dir/$name", '<cjenik/>' );
			touch( "$dir/$name", time() - $days * DAY_IN_SECONDS );
		}
	}

	/**
	 * A file goes retention_days after the next one replaced it, not after it was created.
	 */
	public function test_prune_counts_from_replacement(): void {
		$this->set_config( array( 'retention_days' => 20 ) );

		// a replaced 30 days ago (gone), b replaced 10 days ago, c replaced now, d current.
		$this->make_files(
			array(
				'a.xml' => 40,
				'b.xml' => 30,
				'c.xml' => 10,
				'd.xml' => 0,
			)
		);

		$this->assertSame( 1, FeedStorage::prune() );
		$this->assertSame( array( 'd.xml', 'c.xml', 'b.xml' ), wp_list_pluck( FeedStorage::list_files(), 'name' ) );
	}

	/**
	 * The newest file of a registered source is the current list: it stays however old.
	 */
	public function test_prune_keeps_the_current_file(): void {
		$this->set_config( array( 'retention_days' => 15 ) );
		$this->make_files( array( 'only.xml' => 200 ) );

		$this->assertSame( 0, FeedStorage::prune() );
		$this->assertSame( array( 'only.xml' ), wp_list_pluck( FeedStorage::list_files(), 'name' ) );
	}

	/**
	 * A source that is no longer registered has no current list, so its newest file ages out.
	 */
	public function test_prune_removes_files_of_unregistered_source(): void {
		$dir = FeedStorage::get_dir_path( 'gone' );
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/old.xml", '<cjenik/>' );
		touch( "$dir/old.xml", time() - 40 * DAY_IN_SECONDS );

		$this->assertSame( 1, FeedStorage::prune( 'gone' ) );
		$this->assertSame( array(), FeedStorage::list_files( 'gone' ) );
	}

	/**
	 * Retention can never go below the legal 15 days, even if misconfigured.
	 */
	public function test_prune_never_goes_below_15_days(): void {
		$this->set_config( array( 'retention_days' => 1 ) );

		// Replaced 10 days ago.
		$this->make_files(
			array(
				'a.xml' => 20,
				'b.xml' => 10,
			)
		);

		$this->assertSame( 0, FeedStorage::prune() );
	}

	/**
	 * A source's file name uses its own parameters, not the webshop's.
	 */
	public function test_filename_uses_source_parameters(): void {
		$source = array(
			'store_type'    => 'poslovnica',
			'store_address' => 'Ilica 150 Zagreb',
			'store_code'    => 'U-02',
			'kind'          => 'usluge',
		);

		$this->assertSame(
			'poslovnica_Ilica-150-Zagreb_U-02_usluge_003_20261001_0745.xml',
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

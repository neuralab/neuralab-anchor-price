<?php
/**
 * WP-CLI commands.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * `wp neuralab-anchor-price feed generate`, `seed-anchor-prices` and `import-anchor-prices`.
 */
final class Cli {
	/**
	 * Register commands.
	 */
	public static function register(): void {
		$cli = new self();

		WP_CLI::add_command(
			'neuralab-anchor-price feed generate',
			array( $cli, 'feed_generate' ),
			array(
				'shortdesc' => 'Generate and publish today\'s XML price lists.',
				'synopsis'  => array(
					array(
						'type'        => 'assoc',
						'name'        => 'source',
						'description' => 'Generate only this source (its key, e.g. webshop). Default: all sources.',
						'optional'    => true,
					),
				),
			)
		);

		WP_CLI::add_command(
			'neuralab-anchor-price seed-anchor-prices',
			array( $cli, 'seed_anchor_prices' ),
			array(
				'shortdesc' => 'Copy current regular prices into empty anchor prices.',
				'synopsis'  => array(
					array(
						'type'        => 'flag',
						'name'        => 'dry-run',
						'description' => 'Show counts without writing anything.',
						'optional'    => true,
					),
					array(
						'type'        => 'flag',
						'name'        => 'force',
						'description' => 'Also overwrite anchor prices that are already set.',
						'optional'    => true,
					),
				),
			)
		);

		WP_CLI::add_command(
			'neuralab-anchor-price import-anchor-prices',
			array( $cli, 'import_anchor_prices' ),
			array(
				'shortdesc' => 'Import anchor prices from a CSV snapshot (product_id, regular_price).',
				'synopsis'  => array(
					array(
						'type'        => 'positional',
						'name'        => 'file',
						'description' => 'Path to the CSV file.',
					),
					array(
						'type'        => 'assoc',
						'name'        => 'date',
						'description' => 'Anchor date (Y-m-d) set on every imported product.',
						'optional'    => true,
					),
					array(
						'type'        => 'flag',
						'name'        => 'dry-run',
						'description' => 'Show counts without writing anything.',
						'optional'    => true,
					),
					array(
						'type'        => 'flag',
						'name'        => 'force',
						'description' => 'Also overwrite anchor prices that are already set.',
						'optional'    => true,
					),
				),
			)
		);
	}

	/**
	 * Generate and publish today's XML price lists, one per source.
	 *
	 * Read-only against products. Meant to run once a day from the server
	 * crontab, before 08:00 local time. A failed source keeps its previous
	 * file and does not stop the others; the command then exits with an error.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price feed generate
	 *     wp neuralab-anchor-price feed generate --source=webshop
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function feed_generate( array $args, array $assoc_args ): void {
		$only   = isset( $assoc_args['source'] ) ? (string) $assoc_args['source'] : '';
		$result = ( new FeedGenerator() )->generate(
			function ( $source, $rows ) {
				WP_CLI::debug( sprintf( '%s: %d rows written', $source, $rows ), 'neuralab-anchor-price' );
			},
			$only
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		if ( $result['migrated'] > 0 ) {
			WP_CLI::log( sprintf( 'Moved %d webshop files into their subfolder.', $result['migrated'] ) );
		}

		if ( ! empty( $result['skipped'] ) ) {
			WP_CLI::log( sprintf( 'Skipped (on demand, generate with --source): %s', implode( ', ', $result['skipped'] ) ) );
		}

		if ( $result['idle_pruned'] > 0 ) {
			WP_CLI::log( sprintf( 'Old files deleted from sources that were not generated: %d', $result['idle_pruned'] ) );
		}

		$failed = 0;

		foreach ( $result['sources'] as $key => $source ) {
			if ( is_wp_error( $source ) ) {
				++$failed;
				WP_CLI::warning( sprintf( '%s: %s', $key, $source->get_error_message() ) );
				continue;
			}

			WP_CLI::log( sprintf( '%s (%s)', $source['title'], $key ) );
			WP_CLI::log( sprintf( '  File: %s', $source['file'] ) );
			WP_CLI::log( sprintf( '  URL: %s', $source['url'] ) );
			WP_CLI::log( sprintf( '  Rows: %d', $source['rows'] ) );
			WP_CLI::log( sprintf( '  Old files deleted: %d', $source['pruned'] ) );

			if ( 0 === $source['rows'] ) {
				WP_CLI::warning( sprintf( '%s: the price list is empty.', $key ) );
			}

			if ( $source['oib_missing'] ) {
				WP_CLI::warning( sprintf( '%s: the file name has no OIB, which the regulation requires (config key oib).', $key ) );
			}

			if ( $source['missing_anchor'] > 0 ) {
				WP_CLI::warning( sprintf( '%s: %d rows have no anchor price.', $key, $source['missing_anchor'] ) );
			}
		}

		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d of %d price lists failed.', $failed, count( $result['sources'] ) ) );
		}

		WP_CLI::success( sprintf( '%d price lists published.', count( $result['sources'] ) ) );
	}

	/**
	 * Copy current regular prices into empty anchor prices.
	 *
	 * Seeds `_nap_anchor_price` from the regular price (never the sale price)
	 * for every published simple product and variation. `_nap_anchor_date` is
	 * the default anchor date, or the product's own listing date if it was
	 * first listed later. Products that already have an anchor price are
	 * skipped unless --force is passed.
	 *
	 * The seeded value is only correct for products whose regular price has
	 * not changed since the anchor date (or listing date). Repriced products
	 * must be corrected by hand.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price seed-anchor-prices --dry-run
	 *     wp neuralab-anchor-price seed-anchor-prices
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function seed_anchor_prices( $args, $assoc_args ): void {
		$dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$force   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		$date    = Anchor::default_date();
		$counts  = ( new Seeder() )->run( $dry_run, $force );
		$verb    = $dry_run ? 'Would seed' : 'Seeded';

		WP_CLI::log( sprintf( '%s: %d', $verb, $counts['seeded'] ) );

		if ( $force ) {
			WP_CLI::log( sprintf( '%s (overwrite): %d', $verb, $counts['overwritten'] ) );
		} else {
			WP_CLI::log( sprintf( 'Skipped, anchor price already set: %d', $counts['skipped_has_set'] ) );
		}

		WP_CLI::log( sprintf( 'Skipped, no regular price: %d', $counts['skipped_no_price'] ) );
		WP_CLI::log( sprintf( 'Listed after %s, dated at their listing date: %d', $date, $counts['new_listings'] ) );

		if ( $dry_run ) {
			WP_CLI::success( 'Dry run, nothing written.' );
			return;
		}

		WP_CLI::success( 'Anchor prices set from current prices. Correct any product repriced since its anchor date by hand.' );
	}

	/**
	 * Import anchor prices from a CSV snapshot.
	 *
	 * The file needs a header row with `product_id` and `regular_price`
	 * columns; other columns are ignored. Every imported product gets the
	 * given date (default: the default anchor date). Products that already
	 * have an anchor price are skipped unless --force is passed. Variable
	 * products carry no anchor price and are skipped; use variation IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price import-anchor-prices prices.csv --dry-run
	 *     wp neuralab-anchor-price import-anchor-prices prices.csv --date=2026-09-10
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function import_anchor_prices( $args, $assoc_args ): void {
		$dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$force   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		$date    = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'date', Anchor::default_date() );
		$verb    = $dry_run ? 'Would import' : 'Imported';

		try {
			$counts = ( new Importer() )->run( (string) $args[0], $date, $dry_run, $force );
		} catch ( \InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		WP_CLI::log( sprintf( '%s: %d', $verb, $counts['imported'] ) );

		if ( $force ) {
			WP_CLI::log( sprintf( '%s (overwrite): %d', $verb, $counts['overwritten'] ) );
		} else {
			WP_CLI::log( sprintf( 'Skipped, anchor price already set: %d', $counts['skipped_has_set'] ) );
		}

		WP_CLI::log( sprintf( 'Skipped, variable or other product type: %d', $counts['skipped_type'] ) );
		WP_CLI::log( sprintf( 'Skipped, duplicate ID in file: %d', $counts['skipped_duplicate'] ) );
		WP_CLI::log( sprintf( 'Product not found: %d', $counts['not_found'] ) );
		WP_CLI::log( sprintf( 'Invalid row: %d', $counts['invalid'] ) );

		if ( $dry_run ) {
			WP_CLI::success( 'Dry run, nothing written.' );
			return;
		}

		WP_CLI::success( sprintf( 'Anchor prices imported with date %s.', $date ) );
	}
}

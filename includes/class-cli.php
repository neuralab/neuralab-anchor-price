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
 * `wp neuralab-anchor-price feed generate` and `wp neuralab-anchor-price seed-anchor-prices`.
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
			array( 'shortdesc' => 'Generate and publish today\'s XML price list.' )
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
	}

	/**
	 * Generate and publish today's XML price list.
	 *
	 * Read-only against products. Meant to run once a day from the server
	 * crontab, before 08:00 local time.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price feed generate
	 */
	public function feed_generate(): void {
		$result = ( new FeedGenerator() )->generate(
			function ( $rows ) {
				WP_CLI::debug( sprintf( '%d rows written', $rows ), 'neuralab-anchor-price' );
			}
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::log( sprintf( 'File: %s', $result['file'] ) );
		WP_CLI::log( sprintf( 'URL: %s', $result['url'] ) );
		WP_CLI::log( sprintf( 'Rows: %d', $result['rows'] ) );
		WP_CLI::log( sprintf( 'Old files deleted: %d', $result['pruned'] ) );

		if ( $result['missing_anchor'] > 0 ) {
			WP_CLI::warning( sprintf( '%d rows have no anchor price.', $result['missing_anchor'] ) );
		}

		WP_CLI::success( 'Price list published.' );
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

		WP_CLI::success( 'Anchor prices set from current regular prices. Correct any product repriced since its anchor date by hand.' );
	}
}

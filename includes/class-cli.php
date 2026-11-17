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
 * `wp neuralab-anchor-price feed generate`, `seed-anchor-prices`, `import-anchor-prices` and `sale-name`.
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

		$selectors = array(
			array(
				'type'        => 'assoc',
				'name'        => 'ids',
				'description' => 'Comma-separated product or variation IDs. A variable product covers all its variations.',
				'optional'    => true,
			),
			array(
				'type'        => 'assoc',
				'name'        => 'skus',
				'description' => 'Comma-separated SKUs.',
				'optional'    => true,
			),
			array(
				'type'        => 'assoc',
				'name'        => 'category',
				'description' => 'Comma-separated product category slugs.',
				'optional'    => true,
			),
			array(
				'type'        => 'assoc',
				'name'        => 'tag',
				'description' => 'Comma-separated product tag slugs.',
				'optional'    => true,
			),
			array(
				'type'        => 'flag',
				'name'        => 'on-sale',
				'description' => 'Products on sale now. Alone: all of them. With other selectors: only those that are on sale.',
				'optional'    => true,
			),
			array(
				'type'        => 'flag',
				'name'        => 'dry-run',
				'description' => 'Show counts without writing anything.',
				'optional'    => true,
			),
		);

		WP_CLI::add_command(
			'neuralab-anchor-price sale-name set',
			array( $cli, 'sale_name_set' ),
			array(
				'shortdesc' => 'Set the sale name on selected products.',
				'synopsis'  => array_merge(
					array(
						array(
							'type'        => 'positional',
							'name'        => 'name',
							'description' => 'Sale name, e.g. "Black Friday".',
						),
					),
					$selectors
				),
			)
		);

		WP_CLI::add_command(
			'neuralab-anchor-price sale-name clear',
			array( $cli, 'sale_name_clear' ),
			array(
				'shortdesc' => 'Remove sale names.',
				'synopsis'  => array_merge(
					array(
						array(
							'type'        => 'positional',
							'name'        => 'name',
							'description' => 'Only remove this name.',
							'optional'    => true,
						),
					),
					$selectors
				),
			)
		);

		WP_CLI::add_command(
			'neuralab-anchor-price sale-name list',
			array( $cli, 'sale_name_list' ),
			array(
				'shortdesc' => 'List sale names, or the products that have one.',
				'synopsis'  => array(
					array(
						'type'        => 'positional',
						'name'        => 'name',
						'description' => 'List the products with this name instead of the names.',
						'optional'    => true,
					),
					array(
						'type'        => 'assoc',
						'name'        => 'format',
						'description' => 'Output format.',
						'optional'    => true,
						'default'     => 'table',
						'options'     => array( 'table', 'csv', 'json', 'ids', 'count' ),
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

	/**
	 * Set the sale name on selected products.
	 *
	 * The name is used for `naziv_posebnog_oblika_prodaje` while a product is on sale.
	 * It is written to simple products and variations; a variable product
	 * covers all its variations. Any other name on a selected product is
	 * overwritten. At least one selector is required.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price sale-name set "Black Friday" --category=obuca --on-sale
	 *     wp neuralab-anchor-price sale-name set "Ljetno sniženje" --skus=A-100,A-101 --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sale_name_set( $args, $assoc_args ): void {
		$name = trim( sanitize_text_field( (string) $args[0] ) );

		if ( '' === $name ) {
			WP_CLI::error( 'The sale name is empty.' );
		}

		$dry_run   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$selectors = $this->sale_name_selectors( $assoc_args );

		if ( ! array_filter( $selectors ) ) {
			WP_CLI::error( 'Select products with --ids, --skus, --category, --tag or --on-sale.' );
		}

		$sale   = new SaleName();
		$ids    = $this->sale_name_targets( $sale, $selectors );
		$counts = array(
			'set'         => 0,
			'unchanged'   => 0,
			'not_on_sale' => 0,
		);

		$progress = $dry_run ? null : \WP_CLI\Utils\make_progress_bar( 'Setting sale name', count( $ids ) );

		foreach ( $ids as $position => $id ) {
			$result = $sale->set( $id, $name, $dry_run );

			if ( null !== $result ) {
				++$counts[ $result['changed'] ? 'set' : 'unchanged' ];

				if ( ! $result['on_sale'] ) {
					++$counts['not_on_sale'];
				}
			}

			$this->sale_name_tick( $progress, $position );
		}

		if ( $progress ) {
			$progress->finish();
		}

		WP_CLI::log( sprintf( '%s: %d', $dry_run ? 'Would set' : 'Set', $counts['set'] ) );
		WP_CLI::log( sprintf( 'Already had this name: %d', $counts['unchanged'] ) );

		if ( $counts['not_on_sale'] > 0 ) {
			WP_CLI::warning( sprintf( '%d products are not on sale. The name shows in the feed once they are.', $counts['not_on_sale'] ) );
		}

		WP_CLI::success( $dry_run ? 'Dry run, nothing written.' : 'Sale names set.' );
	}

	/**
	 * Remove sale names.
	 *
	 * With a name only, removes it from every product that has it. With
	 * selectors only, removes whatever name the selected products have. With
	 * both, removes the name only from selected products that have it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price sale-name clear "Black Friday"
	 *     wp neuralab-anchor-price sale-name clear --category=obuca
	 *     wp neuralab-anchor-price sale-name clear "Black Friday" --skus=A-100 --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sale_name_clear( $args, $assoc_args ): void {
		$name      = isset( $args[0] ) ? trim( sanitize_text_field( (string) $args[0] ) ) : '';
		$dry_run   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$selectors = $this->sale_name_selectors( $assoc_args );
		$sale      = new SaleName();

		if ( array_filter( $selectors ) ) {
			$ids = $this->sale_name_targets( $sale, $selectors );
		} elseif ( '' !== $name ) {
			$ids = $sale->with_name( $name );
		} else {
			WP_CLI::error( 'Pass a name, or select products with --ids, --skus, --category, --tag or --on-sale.' );
		}

		$cleared  = 0;
		$progress = $dry_run ? null : \WP_CLI\Utils\make_progress_bar( 'Clearing sale name', count( $ids ) );

		foreach ( $ids as $position => $id ) {
			if ( $sale->clear( $id, $name, $dry_run ) ) {
				++$cleared;
			}

			$this->sale_name_tick( $progress, $position );
		}

		if ( $progress ) {
			$progress->finish();
		}

		WP_CLI::log( sprintf( '%s: %d', $dry_run ? 'Would clear' : 'Cleared', $cleared ) );
		WP_CLI::success( $dry_run ? 'Dry run, nothing written.' : 'Sale names cleared.' );
	}

	/**
	 * List sale names, or the products that have one.
	 *
	 * Without a name, shows each name in use with its product count. With a
	 * name, shows the products that have it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp neuralab-anchor-price sale-name list
	 *     wp neuralab-anchor-price sale-name list "Black Friday"
	 *     wp neuralab-anchor-price sale-name list "Black Friday" --format=ids
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sale_name_list( $args, $assoc_args ): void {
		$format = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$sale   = new SaleName();

		if ( ! isset( $args[0] ) ) {
			if ( 'ids' === $format ) {
				WP_CLI::error( '--format=ids needs a sale name.' );
			}

			$rows = array();

			foreach ( $sale->names() as $name => $total ) {
				$rows[] = array(
					'name'     => $name,
					'products' => $total,
				);
			}

			\WP_CLI\Utils\format_items( $format, $rows, array( 'name', 'products' ) );
			return;
		}

		$rows = array();

		foreach ( $sale->with_name( trim( sanitize_text_field( (string) $args[0] ) ) ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product ) {
				continue;
			}

			$rows[] = array(
				'ID'      => $id,
				'sku'     => $product->get_sku(),
				'name'    => $product->get_name(),
				'on_sale' => $product->is_on_sale() ? 'yes' : 'no',
			);
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'ID', 'sku', 'name', 'on_sale' ) );
	}

	/**
	 * Read the product selectors from the command line.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return array
	 */
	private function sale_name_selectors( array $assoc_args ): array {
		return array(
			'ids'        => wp_parse_list( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'ids', '' ) ),
			'skus'       => wp_parse_list( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'skus', '' ) ),
			'categories' => wp_parse_list( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'category', '' ) ),
			'tags'       => wp_parse_list( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'tag', '' ) ),
			'on_sale'    => (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'on-sale', false ),
		);
	}

	/**
	 * Resolve selectors to product IDs and warn about what could not be used.
	 *
	 * @param SaleName $sale      Sale name service.
	 * @param array    $selectors Selectors.
	 *
	 * @return int[]
	 */
	private function sale_name_targets( SaleName $sale, array $selectors ): array {
		$targets = $sale->targets( $selectors );

		if ( $targets['unknown'] ) {
			WP_CLI::warning( sprintf( 'Nothing found for: %s', implode( ', ', $targets['unknown'] ) ) );
		}

		if ( $targets['skipped'] > 0 ) {
			WP_CLI::warning( sprintf( 'Skipped %d products that are neither simple nor variable.', $targets['skipped'] ) );
		}

		WP_CLI::log( sprintf( 'Products and variations selected: %d', count( $targets['ids'] ) ) );

		return $targets['ids'];
	}

	/**
	 * Advance the progress bar and free object cache memory every 100 products.
	 *
	 * @param object|null $progress Progress bar, null on a dry run.
	 * @param int         $position Position in the batch.
	 */
	private function sale_name_tick( $progress, int $position ): void {
		if ( $progress ) {
			$progress->tick();
		}

		if ( 99 === $position % 100 && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}
}

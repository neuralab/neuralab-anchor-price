<?php
/**
 * Bulk sale name management.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Finds products and sets or clears their sale name (`Anchor::SALE_NAME_KEY`,
 * feed column `naziv_posebnog_oblika_prodaje`). The name lives on simple products
 * and variations; variable parents hold none. Used by
 * `wp neuralab-anchor-price sale-name`.
 */
final class SaleName {
	/**
	 * Resolve selectors to the simple products and variations they cover.
	 *
	 * Selectors: `ids`, `skus`, `categories` (slugs) and `tags` (slugs) are
	 * added together. `on_sale` alone selects everything on sale; combined
	 * with the others it narrows them. A variable product expands to its
	 * variations.
	 *
	 * @param array $selectors Selectors.
	 *
	 * @return array{ids: int[], unknown: string[], skipped: int} Matched IDs,
	 *               selector values that matched nothing, and the number of
	 *               products of an unsupported type (grouped, external).
	 */
	public function targets( array $selectors ): array {
		$ids        = array_filter( array_map( 'absint', (array) ( $selectors['ids'] ?? array() ) ) );
		$skus       = array_filter( array_map( 'strval', (array) ( $selectors['skus'] ?? array() ) ) );
		$categories = array_filter( array_map( 'strval', (array) ( $selectors['categories'] ?? array() ) ) );
		$tags       = array_filter( array_map( 'strval', (array) ( $selectors['tags'] ?? array() ) ) );
		$on_sale    = ! empty( $selectors['on_sale'] );
		$unknown    = array();
		$skipped    = 0;
		$candidates = $ids;

		foreach ( $skus as $sku ) {
			$id = (int) wc_get_product_id_by_sku( $sku );

			if ( 0 === $id ) {
				$unknown[] = $sku;
				continue;
			}

			$candidates[] = $id;
		}

		$terms = array(
			array( 'product_cat', 'category', $categories ),
			array( 'product_tag', 'tag', $tags ),
		);

		foreach ( $terms as list( $taxonomy, $arg, $slugs ) ) {
			foreach ( $slugs as $slug ) {
				if ( ! term_exists( $slug, $taxonomy ) ) {
					$unknown[] = $slug;
					continue;
				}

				$candidates = array_merge(
					$candidates,
					wc_get_products(
						array(
							$arg     => array( $slug ),
							'status' => 'any',
							'limit'  => -1,
							'return' => 'ids',
						)
					)
				);
			}
		}

		if ( empty( $ids ) && empty( $skus ) && empty( $categories ) && empty( $tags ) ) {
			$candidates = $on_sale ? wc_get_product_ids_on_sale() : array();
		}

		$leaves = array();

		foreach ( array_unique( array_map( 'intval', $candidates ) ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product instanceof WC_Product ) {
				$unknown[] = (string) $id;
				continue;
			}

			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$leaves[ (int) $child_id ] = true;
				}
			} elseif ( Anchor::supports( $product ) ) {
				$leaves[ $id ] = true;
			} else {
				++$skipped;
			}
		}

		$leaf_ids = array_keys( $leaves );

		if ( $on_sale ) {
			$leaf_ids = array_filter(
				$leaf_ids,
				function ( $id ) {
					$product = wc_get_product( $id );

					return $product instanceof WC_Product && $product->is_on_sale();
				}
			);
		}

		sort( $leaf_ids );

		return array(
			'ids'     => array_values( $leaf_ids ),
			'unknown' => $unknown,
			'skipped' => $skipped,
		);
	}

	/**
	 * IDs of the simple products and variations that carry a sale name.
	 *
	 * @param string $name Exact name, or '' for any name.
	 *
	 * @return int[]
	 */
	public function with_name( string $name = '' ): array {
		$args = array(
			'post_type'      => array( 'product', 'product_variation' ),
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Run by hand from WP-CLI, not on page loads.
			'meta_key'       => Anchor::SALE_NAME_KEY,
		);

		if ( '' !== $name ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			$args['meta_value'] = $name;
		} else {
			$args['meta_compare'] = '!=';
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			$args['meta_value'] = '';
		}

		return array_map( 'intval', get_posts( $args ) );
	}

	/**
	 * Distinct sale names with the number of products carrying each.
	 *
	 * @return array<string, int>
	 */
	public function names(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Run by hand from WP-CLI, not cached on purpose.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS name, COUNT(*) AS total
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s
					AND pm.meta_value <> ''
					AND p.post_type IN ( 'product', 'product_variation' )
					AND p.post_status <> 'trash'
				GROUP BY pm.meta_value
				ORDER BY total DESC, name ASC",
				Anchor::SALE_NAME_KEY
			)
		);
		// phpcs:enable

		$names = array();

		foreach ( (array) $rows as $row ) {
			$names[ (string) $row->name ] = (int) $row->total;
		}

		return $names;
	}

	/**
	 * Set the name on one product, overwriting any other name.
	 *
	 * @param int    $id      Simple product or variation ID.
	 * @param string $name    Sale name.
	 * @param bool   $dry_run Report the result without writing.
	 *
	 * @return array{changed: bool, on_sale: bool}|null Null when the product does not exist.
	 */
	public function set( int $id, string $name, bool $dry_run = false ): ?array {
		$product = wc_get_product( $id );

		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$changed = $name !== (string) $product->get_meta( Anchor::SALE_NAME_KEY, true );

		if ( $changed && ! $dry_run ) {
			$product->update_meta_data( Anchor::SALE_NAME_KEY, $name );
			$product->save_meta_data();
		}

		return array(
			'changed' => $changed,
			'on_sale' => $product->is_on_sale(),
		);
	}

	/**
	 * Remove the name from one product.
	 *
	 * @param int    $id      Simple product or variation ID.
	 * @param string $only    When set, only clear if the product holds exactly this name.
	 * @param bool   $dry_run Report the result without writing.
	 *
	 * @return bool Whether a name was (or would be) removed.
	 */
	public function clear( int $id, string $only = '', bool $dry_run = false ): bool {
		$product = wc_get_product( $id );

		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		$current = (string) $product->get_meta( Anchor::SALE_NAME_KEY, true );

		if ( '' === $current || ( '' !== $only && $current !== $only ) ) {
			return false;
		}

		if ( ! $dry_run ) {
			$product->delete_meta_data( Anchor::SALE_NAME_KEY );
			$product->save_meta_data();
		}

		return true;
	}
}

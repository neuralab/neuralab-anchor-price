<?php
/**
 * Shared base for the plugin's tests.
 *
 * @package Neuralab_Anchor_Price
 */

namespace NeuralabAnchorPrice\Tests;

use NeuralabAnchorPrice\Anchor;
use NeuralabAnchorPrice\Config;
use NeuralabAnchorPrice\FeedStorage;
use ReflectionProperty;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Product_Attribute;
use WP_UnitTestCase;

/**
 * Sets up a Croatian store (EUR, "19,99 €", Europe/Zagreb), writes feed files
 * to a separate test directory and resets the plugin's cached config between
 * tests. Options and hooks are restored by WP_UnitTestCase automatically.
 */
abstract class TestCase extends WP_UnitTestCase {
	/**
	 * Config overrides for the current test.
	 *
	 * @var array
	 */
	private $config_overrides = array();

	public function set_up(): void {
		parent::set_up();

		update_option( 'timezone_string', 'Europe/Zagreb' );
		update_option( 'woocommerce_currency', 'EUR' );
		update_option( 'woocommerce_currency_pos', 'right_space' );
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		update_option( 'woocommerce_price_num_decimals', 2 );
		update_option( 'woocommerce_calc_taxes', 'no' );

		$this->config_overrides = array();
		$this->set_config( array( 'storage_dir' => 'neuralab-anchor-price-tests' ) );

		add_filter(
			'neuralab_anchor_price_config',
			function ( $config ) {
				return array_merge( $config, $this->config_overrides );
			}
		);
	}

	public function tear_down(): void {
		$this->delete_feed_dir();
		$this->reset_config_cache();

		parent::tear_down();
	}

	/**
	 * Override config keys for this test, as a theme's functions.php would.
	 *
	 * @param array $overrides Config keys and values.
	 */
	protected function set_config( array $overrides ): void {
		$this->config_overrides = array_merge( $this->config_overrides, $overrides );
		$this->reset_config_cache();
	}

	/**
	 * Clear Config's per-request cache so the next read applies current filters.
	 */
	protected function reset_config_cache(): void {
		$property = new ReflectionProperty( Config::class, 'config' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	/**
	 * Creation date for test products: before the default anchor date, so they
	 * are not new listings and get no automatic anchor price.
	 */
	const OLD_LISTING = '2026-09-01 10:00:00';

	/**
	 * Create a published simple product.
	 *
	 * @param string      $regular Regular price.
	 * @param string      $sale    Sale price, '' for none.
	 * @param string|null $anchor  Anchor price, null for none.
	 * @param string|null $date    Anchor date (Y-m-d), null for none.
	 * @param string|null $created Creation date; null for now (a new listing).
	 */
	protected function create_simple( string $regular = '20', string $sale = '', ?string $anchor = null, ?string $date = null, ?string $created = self::OLD_LISTING ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Test product' );
		$product->set_status( 'publish' );
		$product->set_regular_price( $regular );
		$product->set_sale_price( $sale );

		if ( null !== $created ) {
			$product->set_date_created( $created );
		}

		$this->set_anchor_meta( $product, $anchor, $date );
		$product->save();

		return $product;
	}

	/**
	 * Create a published variable product with one variation per color.
	 *
	 * @param array       $variations Color => array( 'regular' => '', 'sale' => '', 'anchor' => '', 'date' => '' ).
	 * @param string      $status     Parent status.
	 * @param string|null $created    Creation date of parent and variations; null for now (a new listing).
	 *
	 * @return array{0: WC_Product_Variable, 1: array<string, WC_Product_Variation>}
	 */
	protected function create_variable( array $variations, string $status = 'publish', ?string $created = self::OLD_LISTING ): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Color' );
		$attribute->set_options( array_keys( $variations ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Hoodie' );
		$parent->set_status( $status );
		$parent->set_attributes( array( $attribute ) );

		if ( null !== $created ) {
			$parent->set_date_created( $created );
		}

		$parent->save();

		$children = array();

		foreach ( $variations as $color => $data ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_status( 'publish' );
			$variation->set_attributes( array( 'color' => $color ) );
			$variation->set_regular_price( $data['regular'] ?? '45' );
			$variation->set_sale_price( $data['sale'] ?? '' );

			if ( null !== $created ) {
				$variation->set_date_created( $created );
			}

			$this->set_anchor_meta( $variation, $data['anchor'] ?? null, $data['date'] ?? null );
			$variation->save();

			$children[ $color ] = $variation;
		}

		WC_Product_Variable::sync( $parent->get_id() );

		return array( wc_get_product( $parent->get_id() ), $children );
	}

	/**
	 * Strip markup and normalise spaces, so price HTML can be compared as text.
	 *
	 * @param string $html Markup.
	 */
	protected function text( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $text ) ) );
	}

	/**
	 * Set anchor meta on an unsaved product.
	 *
	 * @param \WC_Product $product Product.
	 * @param string|null $anchor  Anchor price.
	 * @param string|null $date    Anchor date.
	 */
	private function set_anchor_meta( $product, ?string $anchor, ?string $date ): void {
		if ( null !== $anchor ) {
			$product->update_meta_data( Anchor::PRICE_KEY, $anchor );
		}

		if ( null !== $date ) {
			$product->update_meta_data( Anchor::DATE_KEY, $date );
		}
	}

	/**
	 * Remove the test feed directory and everything in it.
	 */
	private function delete_feed_dir(): void {
		$dir = FeedStorage::get_dir_path();

		if ( ! is_dir( $dir ) || false === strpos( $dir, 'neuralab-anchor-price-tests' ) ) {
			return;
		}

		$this->delete_tree( $dir );
	}

	/**
	 * Delete a directory and everything in it.
	 *
	 * @param string $dir Absolute path.
	 */
	private function delete_tree( string $dir ): void {
		foreach ( glob( trailingslashit( $dir ) . '{,.}*', GLOB_BRACE ) as $file ) {
			if ( is_dir( $file ) ) {
				if ( ! in_array( basename( $file ), array( '.', '..' ), true ) ) {
					$this->delete_tree( $file );
				}
			} else {
				chmod( $file, 0644 );
				unlink( $file );
			}
		}

		chmod( $dir, 0755 );
		rmdir( $dir );
	}
}

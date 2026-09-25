<?php
/**
 * Anchor price markup.
 *
 * Override by copying to yourtheme/neuralab-anchor-price/anchor-price.php.
 *
 * Available variables:
 *
 * @var WC_Product $product Product or variation.
 * @var array      $anchor  Raw values: `price` (decimal string) and `date` (Y-m-d).
 * @var string     $context Where it is shown: product, cart, checkout or shortcode.
 * @var string     $label   Escaped wording from `display_label` with {date} and {price} filled in.
 * @var string     $date    Date formatted with `display_date_format`, not escaped.
 * @var string     $price   Price HTML from wc_price(), in the store's display tax basis.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<span class="nap-anchor-price nap-anchor-price--<?php echo esc_attr( $context ); ?>"><?php echo wp_kses_post( $label ); ?></span>

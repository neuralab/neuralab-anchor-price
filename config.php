<?php
/**
 * Per-deployment configuration.
 *
 * Every value a developer may need to change per client lives here. These
 * become admin settings after the MVP. To keep plugin files untouched, the
 * same keys can be overridden from a theme or mu-plugin:
 *
 *     add_filter( 'neuralab_anchor_price_config', function ( $config ) {
 *         $config['store_address'] = 'Ilica 150 Zagreb';
 *         return $config;
 *     } );
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

return array(

	/*
	 * Feed file name, per Pravilnik NN 132/2026, članak 6:
	 * {oib}_{store_type}_{store_address}_{store_code}_roba_{sequence}_{GGGGMMDD}_{SSMM}.xml
	 * Sequence number is automatic. Diacritics are transliterated and spaces
	 * become hyphens so the name is safe in URLs and on any filesystem.
	 * An empty store_address falls back to the site domain. An empty oib is
	 * left out of the name; set it (OIB, or matični broj for a sole proprietor).
	 * All parts are used as given. Underscores become hyphens, since the underscore
	 * separates the parts. To leave a part out, use the filter below.
	 * Any part can be changed with the neuralab_anchor_price_filename_parts filter.
	 */
	'oib'                 => '',
	'store_type'          => 'webshop',
	'store_address'       => '',
	'store_code'          => 'WS-01',

	// Heading of the webshop's table on the archive page.
	'webshop_title'       => 'Webshop',

	// Anchor date used when a product has an anchor price but no date (Odluka 1.1).
	'default_anchor_date' => '2026-09-10',

	// Public URL path of the price list archive: https://example.com/{public_path}/.
	'public_path'         => 'cjenik',

	// Heading of the archive page, shown as "{archive_title} - {site name}".
	'archive_title'       => 'Cjenik',

	// Line under the archive page heading. Set to '' to hide it.
	'archive_subtitle'    => 'Arhiva objavljenih cjenika (NN 101/26).',

	// Directory inside wp-content/uploads where feed files are written.
	'storage_dir'         => 'neuralab-anchor-price',

	// A replaced feed file is deleted this many days after the file that replaced it was published (NN 132/2026 requires 15). The current file is never deleted.
	'retention_days'      => 15,

	// Products loaded per query during feed generation and seeding.
	'batch_size'          => 100,

	/*
	 * Front-end anchor price wording. Placeholders: {date}, {price}.
	 * Default follows the Ministry of Economy clarification (2026-09-18):
	 * "uz dodatnu cijenu dovoljno je navesti odgovarajući datum, primjerice
	 * „Cijena na 10. 9. 2026."".
	 * Markup lives in templates/anchor-price.php; a theme can override it at
	 * yourtheme/neuralab-anchor-price/anchor-price.php.
	 */
	'display_label'       => 'Cijena na {date}: {price}',

	// PHP date format for {date}. 'j. n. Y.' → 10. 9. 2026. (Ministry's example format).
	'display_date_format' => 'j. n. Y.',

	// Inline CSS printed on the front end. Set to '' to style it in the theme instead.
	'display_css'         => '.nap-anchor-price{display:block;font-size:.875em}',

	/*
	 * Default name of the special form of sale for products on sale (source
	 * `sale_name`). posebni_oblik_prodaje is "da" whenever WooCommerce has a
	 * sale price, so naziv_posebnog_oblika_prodaje must name it. A product's own
	 * "Sale name" field (_nap_sale_name) takes precedence; set it in bulk with
	 * `wp neuralab-anchor-price sale-name set`.
	 */
	'sale_name'           => 'Akcijska prodaja',

	/*
	 * Feed columns, in output order: XML element => source.
	 *
	 * Built-in sources: sku, gtin, name, price, regular_price,
	 * on_sale, sale_name, anchor_price, anchor_date.
	 * Prefixed sources: meta:{key}, attribute:{name}, taxonomy:{taxonomy}.
	 * A closure receives the WC_Product and returns a string.
	 * An empty string always outputs an empty element.
	 *
	 * Columns with no native WooCommerce source are empty by default.
	 */
	'feed_fields'         => array(
		'naziv'                         => 'name',
		'sifra'                         => 'sku',
		'marka'                         => 'taxonomy:product_brand',
		'neto_kolicina'                 => '',
		'jedinica_mjere'                => '',
		'maloprodajna_cijena'           => 'price',
		'posebni_oblik_prodaje'         => 'on_sale',
		'naziv_posebnog_oblika_prodaje' => 'sale_name',
		'jedinicna_cijena'              => '',
		'barkod'                        => 'gtin',
		'sidrena_cijena'                => 'anchor_price',
		'datum_sidrene_cijene'          => 'anchor_date',
	),
);

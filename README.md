# Neuralab Anchor Price

WooCommerce plugin for the Croatian anchor price rules (NN 101/26, from 2026-10-01):

- shows the anchor price next to the product price: `Cijena na 10. 9. 2026.: 15,00 €`,
- publishes a daily XML price list with a public archive (replaced lists stay for 15 days) at `/cjenik/`. The webshop is one price list; other code can add more (stores, services) with [two hooks](#additional-price-lists).

Requires PHP 8.1+, WordPress 6.5+, WooCommerce 9.2+ and pretty permalinks. WooCommerce blocks are not supported yet: use the classic `[woocommerce_cart]` and `[woocommerce_checkout]` shortcodes on the Cart and Checkout pages.

## Setup

Steps for a new site, in order. Installing and activating work from the admin; WP-CLI is only needed for steps 4 to 7.

1. **Install** the latest release, either way:
   - **In the admin:** download `neuralab-anchor-price-{version}.zip` from the [latest release](https://github.com/neuralab/neuralab-anchor-price/releases/latest) and upload it in **Plugins → Add New → Upload Plugin**.
   - **With WP-CLI:** `wp plugin install neuralab-anchor-price-{version}.zip` on the downloaded file (copy it to the server first).
   - **Locally:** copy the plugin folder into `wp-content/plugins/`.
2. **Activate** it in **Plugins → Installed Plugins**, or with `wp plugin activate neuralab-anchor-price`. WooCommerce must be active.
3. **Set the store details** in the theme's `functions.php` (see [Overriding](#overriding)):
   ```php
   add_filter( 'neuralab_anchor_price_config', function ( $config ) {
   	$config['store_address'] = 'Ilica 150 Zagreb';
   	$config['store_code']    = 'P-01';
   	return $config;
   } );
   ```
4. **Import the 10. 9. 2026 prices**, if you have a CSV with them (`product_id` and `regular_price` columns, see [Anchor prices](#anchor-prices)). Run `--dry-run` first, it only counts:
   ```sh
   wp neuralab-anchor-price import-anchor-prices regular-prices-2026-09-10.csv --dry-run
   wp neuralab-anchor-price import-anchor-prices regular-prices-2026-09-10.csv
   ```
5. **Seed the rest:** products that still have no anchor price get their current regular price. Without a CSV, this is the only anchor step. Both commands skip products that already have an anchor price, so import first and seed second:
   ```sh
   wp neuralab-anchor-price seed-anchor-prices --dry-run
   wp neuralab-anchor-price seed-anchor-prices
   ```
6. **Generate the first price list** and check `https://example.com/cjenik/`:
   ```sh
   wp --url=https://example.com neuralab-anchor-price feed generate
   ```
7. **Schedule it** with the crontab entry from [Daily price list](#daily-price-list).
8. **Link `/cjenik/`** from the site (menu, footer or legal page).

**Updating:** install the latest release the same way. WordPress asks to replace the installed version, or add `--force` to `wp plugin install`. Settings live in the theme, so nothing in the plugin folder needs keeping. Since 0.3.0, the webshop's files are stored in a `webshop/` subfolder. When updating from an older version, the first `feed generate` moves the existing files there; their URLs don't change.

## Anchor prices

Each simple product and each variation has two fields under the price in the product editor: **Anchor price** and **Anchor date**. An empty date means 10. 9. 2026. Products without an anchor price show nothing extra.

**New products** (first published after 10. 9. 2026) get their anchor automatically when first published with a price: the current regular price (never the sale price) and the listing date. For variations, that happens when both the variation and its parent are published. Products that already have an anchor price are never changed.

**Existing products:** `seed-anchor-prices` copies the current regular price into products that have no anchor price yet. The date is 10. 9. 2026 for products first published up to that day, and the publish date for products published later. It skips products that already have an anchor price; `--force` overwrites them, `--dry-run` only counts. Products repriced since their anchor date need correcting by hand.

**From a price snapshot:** if you have the regular prices as they were on the anchor date, import them instead of seeding. The CSV needs a header row with `product_id` and `regular_price` (other columns are ignored). Use variation IDs for variable products. Every row gets the same date, `--date` or the default 10. 9. 2026. Products that already have an anchor price are skipped, `--force` overwrites them, `--dry-run` only counts. Run it before `seed-anchor-prices`, which then fills in the rest.

```sh
wp neuralab-anchor-price import-anchor-prices regular-prices-2026-09-10.csv --dry-run
wp neuralab-anchor-price import-anchor-prices regular-prices-2026-09-10.csv
```

If a store's price is calculated outside WooCommerce's regular price, change the price both use with the `neuralab_anchor_price_seed_price` filter (return `''` to skip a product):

```php
add_filter( 'neuralab_anchor_price_seed_price', function ( $price, $product ) {
	return my_calculated_price( $product ); // the store's own calculation
}, 10, 2 );
```

## Sale names

`naziv_posebnog_oblika_prodaje` names the special form of sale for products on sale. It is `Akcijska prodaja` (the `sale_name` setting) unless the product has its own **Sale name**, a field under the anchor date in the product editor (simple products and variations). Several named sales can run at the same time. A name is only used while the product is on sale. A variation without a name uses its parent's, if it has one.

Set and clear names in batches with WP-CLI. Products are selected with `--ids`, `--skus`, `--category`, `--tag` (comma-separated) and `--on-sale`. `--on-sale` alone selects everything on sale; with other selectors it keeps only the ones on sale. A variable product covers all its variations. `set` overwrites any name the selected products already have. `set` and `clear` take `--dry-run`.

```sh
# Set a name (overwrites any other name on the selected products)
wp neuralab-anchor-price sale-name set "Black Friday" --category=obuca --on-sale
wp neuralab-anchor-price sale-name set "Ljetno sniženje" --skus=A-100,A-101

# Remove a name from every product that has it, or from selected products
wp neuralab-anchor-price sale-name clear "Black Friday"
wp neuralab-anchor-price sale-name clear --category=obuca

# See which names are in use, and where
wp neuralab-anchor-price sale-name list
wp neuralab-anchor-price sale-name list "Black Friday" --format=ids
```

Names are not cleared when a sale ends. Clear them when the promotion is over, otherwise a product that later goes on sale in a different promotion still shows the old name.

## Daily price list

```sh
wp --url=https://example.com neuralab-anchor-price feed generate
wp --url=https://example.com neuralab-anchor-price feed generate --source=webshop   # one source only
```

It publishes one file for each price list source: the webshop and any [additional ones](#additional-price-lists). A source that fails keeps its previous file and doesn't stop the others; the command then prints a warning for it and exits with an error, so cron still reports it.

Always pass `--url`, otherwise the store address in the file name and the archive links can come out as `localhost`.

Run it daily from the site user's crontab (`crontab -e`, not root's), before 08:00 Croatian time:

```cron
30 5 * * * cd /var/www/example.com && /usr/local/bin/wp --url=https://example.com neuralab-anchor-price feed generate >/dev/null 2>&1
```

- **Time:** cron uses the server's timezone, usually UTC. `30 5` UTC is 07:30 in Croatia in summer and 06:30 in winter, so it's before 08:00 all year. Check the server with `date`.
- **`wp` path:** cron has a minimal `PATH`; use the full path from `which wp`.
- **Check it ran** the next morning: `wp --url=https://example.com option get nap_feed_sequence` shows the last published number, or open `/cjenik/`.

- Files are named per Pravilnik NN 132/2026, e.g. `12345678901_webshop_Ilica-150-Zagreb_WS-01_roba_104_20261001_0745.xml` ([details](#file-names)), and stored in `wp-content/uploads/neuralab-anchor-price/{source}/` (`webshop/` for the webshop).
- `/cjenik/` is an HTML page with one titled table of archived files per source; each file is at `/cjenik/{file}.xml`, whatever its source.
- If a run reports "already being generated" and nothing is running, clear the lock with `wp option delete nap_feed_lock`.

### File names

`{oib}_{store_type}_{store_address}_{store_code}_{roba|usluge}_{sequence}_{GGGGMMDD}_{SSMM}.xml`, in the site's time zone.

- **`oib`:** the trader's OIB (matični broj for a sole proprietor). Set it in config. While it is empty the part is left out and `feed generate` warns. The plugin doesn't validate the value.
- **`kind`:** `roba` for the webshop. An [additional source](#additional-price-lists) can set `'kind'` to `usluge` or any other word (e.g. a new kind of goods). The value isn't checked, so a typo ends up in the file name; an empty value means `roba`.
- **Free naming:** every part is used as given, only made safe for a file name; underscores become hyphens. The regulation's example for one list for all sales locations, `ZA_SVA_PRODAJNA_MJESTA`, is set like any other value (it is written `ZA-SVA-PRODAJNA-MJESTA`). To leave address and code out, remove them in the filter below.
- **Any part** can be changed with `neuralab_anchor_price_filename_parts`. Parts are keyed `oib`, `store_type`, `store_address`, `store_code`, then `kind`, `date`, `time`. Return them in the order they should appear. Empty parts and parts that aren't strings or numbers are dropped without notice. The sequence number is not in the filter: the plugin puts it before `date` (last if `date` is removed), and a `sequence` key set by the filter is ignored. The filter also receives the source, so a source can get its own OIB.
- **No checks:** `kind`, the OIB and the other parts are used as given, only made safe for a file name. Keeping the name within the regulation is up to the developer or client. File names aren't compared between sources; each source has its own sequence number and subfolder.
- **After an upgrade** old files keep the old name until they pass `retention_days`, and the sequence continues from the old counter.

```php
add_filter( 'neuralab_anchor_price_filename_parts', function ( $parts, $source, $timestamp ) {
	$parts['store_code'] = 'WS-02';
	return $parts;
}, 10, 3 );
```

### Sequence number

The sequence number (`104` above) is stored in the `nap_feed_sequence` option: the number of the last published file. Additional sources count separately, in `nap_feed_sequence_{key}`. Each run uses the next number and saves it only once the file is published, so failed runs leave no gaps. It never resets, and deleted or pruned files don't free their numbers.

```sh
wp option get nap_feed_sequence          # last published number
wp option update nap_feed_sequence 57    # continue from 57; the next file gets 058
```

- **Copying a database onto production** (e.g. staging → production) brings the other environment's counter with it and can repeat numbers already published. Note the production value before and set it back after.
- **Test runs on production** publish real files and use up numbers. Test on staging.

## Additional price lists

The webshop is the plugin's own price list. Anything else that must be published (a physical store, a service price list) is added as a **source** by hooking one of two filters. Sources from `neuralab_anchor_price_sources_before_webshop` are listed above the webshop on `/cjenik/`, those from `neuralab_anchor_price_sources_after_webshop` below it. Each source gets its own titled table, its own subfolder, its own sequence numbers and the same file name pattern, with its own parameters. The plugin only defines the shape of the data; where the rows come from is up to the code that hooks in.

```php
add_filter( 'neuralab_anchor_price_sources_after_webshop', function ( $sources ) {
	$sources[] = array(
		'key'           => 'ilica',            // lowercase slug of up to 64 characters: subfolder name and sequence id
		'title'         => 'Poslovnica Ilica', // table heading on /cjenik/
		'store_type'    => 'poslovnica',       // file name part 1 and root attribute oblik_objekta
		'store_address' => 'Ilica 150 Zagreb', // part 2 and adresa_objekta; empty = site domain
		'store_code'    => 'PO-01',            // part 3 and oznaka_objekta; optional
		// 'kind'          => 'usluge',        // optional: file name part, 'roba' by default; 'usluge' or any other word
		'items'         => function () {
			// Return or yield rows. A row is one product: XML element name => value.
			yield array(
				'sifra'               => 'A-100',
				'naziv'               => 'Majica',
				'maloprodajna_cijena' => '19.99',
				'bazna_cijena'      => '24.99',
			);
		},
	);

	return $sources;
} );
```

- **Rows** have the same shape as the webshop's: an array keyed by XML element name, with the same elements as `feed_fields` in `config.php`. Values are cast to strings, `null` becomes empty. Every row must have the same columns as the first one (the order doesn't matter), and two column names can't become the same XML element (`a b` and `a_b` both become `a_b`). `items` can return an array or be a generator; rows are written in batches of `batch_size`.
- **On demand:** add `'on_demand' => true` to keep a source out of the daily `feed generate`, for example one fed by a file upload. It then runs only when asked for by key:
  - WP-CLI: `wp neuralab-anchor-price feed generate --source=<key>`
  - PHP: `( new \NeuralabAnchorPrice\FeedGenerator() )->generate( null, '<key>' )`. It returns the result or a `WP_Error` the caller can show.

  The plugin doesn't know what triggers the run or where the input comes from. Whatever calls `generate()` can set the input first (for example a file path the `items` callable reads), because both run in the same request. The source's table still shows, and the daily run still deletes its old files after `retention_days`.
- **Root attributes** `oblik_objekta`, `adresa_objekta`, `oznaka_objekta` come from the source. `broj_pohrane` (sequence) and `vrijeme` are set by the plugin.
- **`items` runs only in `feed generate`**, never when `/cjenik/` is viewed. Run `feed generate` once after adding a source; until then its table shows "Još nema objavljenih cjenika.".
- **A source is dropped** (and reported by `feed generate` with the `neuralab_anchor_price_source_rejected` action, plus the debug log when `WP_DEBUG_LOG` is on; page views don't report) if it is not an array, lacks `key`, `title`, `store_type` or a callable `items`, has a key that isn't a lowercase slug of at most 64 characters, repeats a key, uses `webshop` as key.
- **If `items` throws**, returns something that isn't rows, or returns rows with inconsistent columns, that source is skipped for the run (no partial file, no sequence number used) and the other sources are published.
- **If `items` returns no rows,** an empty price list is still published (better than none). `feed generate` warns about it, and with `WP_DEBUG_LOG` on it is also written to the debug log. Under cron with output discarded, only the log shows it.
- **Archive:** old files stay reachable at `/cjenik/{file}.xml` after a source is removed, but the source's table no longer shows. A full `feed generate` run deletes them once they pass `retention_days`.
- **On/off:** the `neuralab_anchor_price_enabled` filter with the `feed` context covers all sources.

## Overriding

Don't edit the plugin files. Override settings in the theme's `functions.php` with the `neuralab_anchor_price_config` filter; overrides apply on the site and in WP-CLI runs.

### Settings

| Key | Default | Description |
|---|---|---|
| `oib` | empty | OIB for the file name; empty leaves the part out |
| `store_type` | `webshop` | File name part 1 (webshop; [additional sources](#additional-price-lists) set their own) |
| `store_address` | site domain | File name part 2 |
| `store_code` | `WS-01` | File name part 3 |
| `webshop_title` | `Webshop` | Heading of the webshop's table on `/cjenik/` |
| `default_anchor_date` | `2026-09-10` | Used when a product has no anchor date |
| `public_path` | `cjenik` | Archive URL path |
| `archive_title` | `Cjenik` | Archive page heading, shown as "{title} - {site name}" |
| `archive_subtitle` | `Arhiva objavljenih cjenika (NN 101/26).` | Line under the heading; `''` hides it |
| `retention_days` | `15` | Days a file stays in the archive after the next one replaces it (minimum 15). The newest file of a source is never deleted |
| `display_label` | `Cijena na {date}: {price}` | Front-end wording |
| `display_date_format` | `j. n. Y.` | Date format for `{date}` |
| `display_css` | `.nap-anchor-price{display:block;font-size:.875em}` | `''` to style it in the theme |
| `sale_name` | `Akcijska prodaja` | Default `naziv_posebnog_oblika_prodaje` for products on sale that have no sale name of their own |
| `feed_fields` | see `config.php` | XML columns and their sources |

### Feed fields

`feed_fields` maps each XML element to a source, in output order:

- built-in: `sku`, `gtin`, `name`, `price`, `regular_price`, `on_sale`, `sale_name`, `anchor_price`. The anchor date is not a feed column; a site that needs it can return it from a function source.
- `meta:{key}`, `attribute:{name}`, `taxonomy:{taxonomy}` (variations read from the parent when empty)
- a function that receives the product
- `''` for an empty column

Brand comes from WooCommerce's built-in Brands. Products with a sale price get `posebni_oblik_prodaje` = `da` and `naziv_posebnog_oblika_prodaje` = their own sale name, or `Akcijska prodaja` (the `sale_name` setting) if they have none; others get `ne` and an empty name. Net quantity, unit of measure and unit price are empty until mapped.

```php
add_filter( 'neuralab_anchor_price_config', function ( $config ) {
	$config['feed_fields']['marka']            = 'taxonomy:pwb-brand';
	$config['feed_fields']['neto_kolicina']    = 'attribute:pa_neto-kolicina';
	$config['feed_fields']['jedinica_mjere']   = 'attribute:pa_jedinica-mjere';
	$config['feed_fields']['jedinicna_cijena'] = function ( $product ) {
		return (string) $product->get_meta( '_unit_price', true );
	};
	$config['feed_fields']['redovna_cijena']   = 'regular_price'; // add a column
	unset( $config['feed_fields']['marka'] );                        // remove a column
	return $config;
} );
```

For per-product logic, change the finished row:

```php
add_filter( 'neuralab_anchor_price_feed_fields', function ( $fields, $product ) {
	if ( 'da' === $fields['posebni_oblik_prodaje'] ) {
		$fields['naziv_posebnog_oblika_prodaje'] = 'Jesenska akcija';
	}
	return $fields;
}, 10, 2 );
```

### Display

- **Wording and date:** `display_label` and `display_date_format` settings. The default follows the Ministry of Economy's example, „Cijena na 10. 9. 2026.".
- **Markup:** copy `templates/anchor-price.php` to `yourtheme/neuralab-anchor-price/anchor-price.php`. It receives `$product`, `$anchor` (raw `price` and `date`), `$context` (`product`, `cart`, `checkout`, `shortcode`), `$label`, `$date` and `$price`.
- **Final HTML:** the `neuralab_anchor_price_html` filter (`$html, $product, $anchor, $context`).

The anchor line is always added after the existing price output (priority 999), so other plugins' price output, such as the 30-day lowest price, stays as is.

### Shortcode

For prices in banners or pages that don't go through WooCommerce:

```
[neuralab_anchor_price id="123"]
[neuralab_anchor_price sku="woo-beanie"]
[neuralab_anchor_price id="123" show_price="yes"]
```

`show_price="yes"` prints the full price with the anchor line. For variable products use a variation ID or SKU. Without `id` or `sku` it uses the current product.

### Turning it on or off

The plugin is always on. To turn it off under some condition, hook the `neuralab_anchor_price_enabled` filter in the theme's `functions.php` and return `true` or `false`. The plugin doesn't know or care what the condition is. The filter gets `$enabled` (default `true`) and a `$context`: `display` (product, cart and checkout pages), `shortcode` or `feed` (the `/cjenik/` pages).

Off means no anchor line on the front end, no shortcode output and a 404 on `/cjenik/`. Anchor price data is still saved (admin fields, automatic anchors for new products), and `wp neuralab-anchor-price feed generate` still runs. Generate the price list only for the sites or domains that need it, for example with `--url`.

Turn it off only when you positively know the condition is met, and return `$enabled` otherwise. If the condition can't be determined, such as in WP-CLI or when the plugin you check is inactive, the plugin then stays on.

```php
add_filter( 'neuralab_anchor_price_enabled', function ( $enabled, $context ) {
	// Your condition goes here. Return false to turn the plugin off.
	// A language, currency, domain or anything else that comes down to true or false.
	$is_off = false;

	return $is_off ? false : $enabled;
}, 10, 2 );
```

The plugin asks when each hook runs, not when it loads, so conditions that are only known once the request is routed (the current language, or the host with a domain per language) are available. Mini-cart and cart AJAX requests need that condition to resolve in AJAX too; check this on staging. A full-page cache that ignores what the condition depends on can serve the wrong version.

## Translations

The product editor labels and help texts are translated into Croatian (`languages/neuralab-anchor-price-hr.po`/`.mo`). They load when the site language is Croatian. Front-end wording (`display_label`) is set in `config.php`, not in the translation files.

After changing a translatable string, regenerate the template, update the `.po` and compile the `.mo`:

```sh
wp i18n make-pot . languages/neuralab-anchor-price.pot --domain=neuralab-anchor-price --exclude=vendor,tests,bin,assets
wp i18n update-po languages/neuralab-anchor-price.pot languages
# translate new entries in languages/neuralab-anchor-price-hr.po, then
wp i18n make-mo languages
```

## Releases

Pushing a version tag builds the installable zip and publishes it as a GitHub release:

1. Bump `Version:` in the header of `neuralab-anchor-price.php`. That's the only place the version is set.
2. Commit, then create an annotated tag whose message is the release description, and push the branch and the tag. The workflow only runs on a tag push:
   ```sh
   git tag -a v0.3.1 -m "Short title" -m "What changed, one line per change."
   git push origin main v0.3.1
   ```
   The tag message becomes the top of the release notes, followed by the generated list of commits.

A tag with a suffix, such as `v0.3.0-rc1` (with `Version: 0.3.0-rc1` in the header), is published as a pre-release and doesn't become the latest release.

The workflow (`.github/workflows/release.yml`) fails if the tag doesn't match the `Version:` header. Files marked `export-ignore` in `.gitattributes` (tests, Composer, lint/test config, Git files) are left out of the zip.

## Development

Clone the repository into the plugins folder. No `composer install` is needed to run the plugin, only for linting and tests. Update with `git pull`.

```sh
cd wp-content/plugins
git clone git@github.com:neuralab/neuralab-anchor-price.git
cd neuralab-anchor-price
composer install
composer lint   # WordPress Coding Standards
composer fix
```

Tests need a local WordPress with WooCommerce and MySQL. Run from the plugin directory:

```sh
MYSQL_SUPER_USER=root MYSQL_SUPER_PASS=secret bash bin/setup-tests.sh   # once: creates the test database
composer test
```

If the credentials in the generated `wp-tests-config.php` are wrong (for example when `DB_*` isn't defined directly in `wp-config.php`), edit that file by hand.

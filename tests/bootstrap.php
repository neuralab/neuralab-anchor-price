<?php
/**
 * PHPUnit bootstrap for Neuralab Anchor Price.
 *
 * Adapted from woodoo-sync. How WordPress test bootstrapping works:
 *   1. We tell wp-phpunit where to find wp-tests-config.php (DB credentials + ABSPATH).
 *   2. We register a callback on 'muplugins_loaded' that loads WooCommerce and our
 *      plugin — exactly the order they load on a real site.
 *   3. On 'setup_theme' we run WooCommerce's installer, so its tables, product
 *      types and options exist in the fresh test database.
 *   4. wp-phpunit's bootstrap.php then starts WordPress against the test database.
 *      WP_UnitTestCase wraps each test in a transaction that is rolled back on teardown,
 *      so tests never pollute each other. Files are not rolled back; TestCase cleans
 *      its own feed directory.
 */

// Point wp-phpunit at our generated config (created by bin/setup-tests.sh).
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/../wp-tests-config.php' );

// Load the WP test helper functions (tests_add_filter, etc.).
require dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		// WooCommerce must load before our plugin so WC_* classes exist.
		require ABSPATH . 'wp-content/plugins/woocommerce/woocommerce.php';
		require dirname( __DIR__ ) . '/neuralab-anchor-price.php';
	}
);

tests_add_filter(
	'setup_theme',
	function () {
		WC_Install::install();
	}
);

// Boot WordPress in test mode.
require dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit/includes/bootstrap.php';

require __DIR__ . '/includes/class-test-case.php';

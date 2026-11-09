<?php
/**
 * Public price list route.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use XMLWriter;

defined( 'ABSPATH' ) || exit;

/**
 * Serves, under the configured public path (default /cjenik/):
 * - /cjenik/            archive index (XML with an XSL stylesheet, so browsers show a clickable list)
 * - /cjenik/index.xsl   the stylesheet
 * - /cjenik/{file}.xml  one published price list
 */
final class FeedEndpoint {
	const QUERY_VAR      = 'nap_feed';
	const FILE_QUERY_VAR = 'nap_feed_file';
	const REWRITE_OPTION = 'nap_rewrite_path';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve' ) );
	}

	/**
	 * Configured public path without slashes.
	 *
	 * @return string
	 */
	public static function get_path(): string {
		return trim( (string) Config::get( 'public_path' ), '/' );
	}

	/**
	 * Public base URL with a trailing slash.
	 *
	 * @return string
	 */
	public static function get_base_url(): string {
		return home_url( '/' . self::get_path() . '/' );
	}

	/**
	 * Force a rewrite flush on the next request.
	 */
	public static function schedule_rewrite_flush(): void {
		delete_option( self::REWRITE_OPTION );
	}

	/**
	 * Register rewrite rules; flush once when the configured path changes.
	 */
	public function add_rewrite_rules(): void {
		$path  = self::get_path();
		$regex = '^' . preg_quote( $path, '#' );

		add_rewrite_rule( $regex . '/?$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		add_rewrite_rule( $regex . '/index\.xsl$', 'index.php?' . self::QUERY_VAR . '=xsl', 'top' );
		add_rewrite_rule( $regex . '/([^/]+\.xml)$', 'index.php?' . self::QUERY_VAR . '=file&' . self::FILE_QUERY_VAR . '=$matches[1]', 'top' );

		if ( get_option( self::REWRITE_OPTION ) !== $path ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OPTION, $path, true );
		}
	}

	/**
	 * Register query vars.
	 *
	 * @param array $vars Query vars.
	 *
	 * @return array
	 */
	public function add_query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::FILE_QUERY_VAR;

		return $vars;
	}

	/**
	 * Keep URLs exactly as requested; machines fetching the feed should not need to follow redirects.
	 *
	 * @param string|false $redirect_url Redirect URL.
	 *
	 * @return string|false
	 */
	public function disable_canonical_redirect( $redirect_url ) {
		if ( get_query_var( self::QUERY_VAR ) ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Serve the requested route.
	 */
	public function maybe_serve(): void {
		$route = (string) get_query_var( self::QUERY_VAR );

		if ( '' === $route ) {
			return;
		}

		// Off: behave as if the route did not exist.
		if ( ! Gate::is_enabled( Gate::CONTEXT_FEED ) ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		switch ( $route ) {
			case 'index':
				$this->send_headers( 'application/xml; charset=UTF-8' );
				echo $this->render_index(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with XMLWriter.
				exit;

			case 'xsl':
				$this->send_file( NEURALAB_ANCHOR_PRICE_DIR . 'assets/index.xsl', 'text/xsl; charset=UTF-8' );
				exit;

			case 'file':
				$path = FeedStorage::resolve( (string) get_query_var( self::FILE_QUERY_VAR ) );

				if ( is_null( $path ) ) {
					status_header( 404 );
					nocache_headers();
					exit;
				}

				$this->send_file( $path, 'application/xml; charset=UTF-8' );
				exit;
		}
	}

	/**
	 * Build the archive index.
	 *
	 * @return string
	 */
	private function render_index(): string {
		$xml = new XMLWriter();
		$xml->openMemory();
		$xml->setIndent( true );
		$xml->startDocument( '1.0', 'UTF-8' );
		$xml->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . esc_url( self::get_base_url() . 'index.xsl' ) . '"' );
		$xml->startElement( 'cjenici' );
		$xml->writeAttribute( 'naslov', (string) Config::get( 'archive_title' ) );
		$xml->writeAttribute( 'podnaslov', (string) Config::get( 'archive_subtitle' ) );
		$xml->writeAttribute( 'trgovac', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );

		foreach ( FeedStorage::list_files() as $file ) {
			$xml->startElement( 'cjenik' );
			$xml->writeElement( 'naziv', $file['name'] );
			$xml->writeElement( 'url', FeedStorage::get_file_url( $file['name'] ) );
			$xml->writeElement( 'vrijeme', wp_date( 'c', $file['time'] ) );
			$xml->endElement();
		}

		$xml->endElement();
		$xml->endDocument();

		return $xml->outputMemory();
	}

	/**
	 * Send a file with feed headers.
	 *
	 * @param string $path         Absolute path.
	 * @param string $content_type Content type.
	 */
	private function send_file( string $path, string $content_type ): void {
		$this->send_headers( $content_type );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $path ) ) . ' GMT' );

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams large files without loading them into memory.
	}

	/**
	 * Common response headers.
	 *
	 * @param string $content_type Content type.
	 */
	private function send_headers( string $content_type ): void {
		status_header( 200 );
		header( 'Content-Type: ' . $content_type );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Robots-Tag: noindex' );
	}
}

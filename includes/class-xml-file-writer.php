<?php
/**
 * XML price list writer.
 *
 * @package Neuralab_Anchor_Price
 */

declare( strict_types=1 );

namespace NeuralabAnchorPrice;

use XMLWriter;

defined( 'ABSPATH' ) || exit;

/**
 * Adapted from woo-agentic-commerce-feeds XmlFileWriter, with the price list
 * structure instead of RSS:
 *
 *     <cjenik oblik_objekta="…" adresa_objekta="…" oznaka_objekta="…" broj_pohrane="…" vrijeme="…">
 *       <proizvod><naziv>…</naziv>…</proizvod>
 *     </cjenik>
 */
class XmlFileWriter extends FeedFileWriter {
	/**
	 * Root element attributes.
	 *
	 * @var array<string, string>
	 */
	protected $attributes = array();

	/**
	 * Set root element attributes. Call before start().
	 *
	 * @param array<string, string> $attributes Attributes.
	 */
	public function set_attributes( array $attributes ): void {
		$this->attributes = $attributes;
	}

	/**
	 * Get starting content for format.
	 *
	 * @return string
	 */
	protected function get_start_content(): string {
		$xml = new XMLWriter();
		$xml->openMemory();
		$xml->startDocument( '1.0', 'UTF-8' );
		$xml->setIndent( true );
		$xml->startElement( 'cjenik' );

		foreach ( $this->attributes as $name => $value ) {
			$xml->writeAttribute( $this->sanitize_key( (string) $name ), (string) $value );
		}

		// Forces XMLWriter to close the start tag before output.
		$xml->text( "\n" );

		return $xml->outputMemory();
	}

	/**
	 * Get finish content for format.
	 *
	 * @return string
	 */
	protected function get_finish_content(): string {
		return "</cjenik>\n";
	}

	/**
	 * Format one feed item.
	 *
	 * Every configured column is written, empty or not, so all rows share
	 * one structure.
	 *
	 * @param array $item Feed row.
	 *
	 * @return string
	 */
	protected function format_item( array $item ): string {
		$xml = new XMLWriter();
		$xml->openMemory();
		$xml->setIndent( true );
		$xml->setIndentString( "\t" );
		$xml->startElement( 'proizvod' );

		foreach ( $item as $key => $value ) {
			$xml->writeElement( $this->sanitize_key( (string) $key ), (string) $value );
		}

		$xml->endElement();

		return "\t" . str_replace( "\n", "\n\t", rtrim( $xml->outputMemory() ) ) . "\n";
	}

	/**
	 * Make a string a valid XML element or attribute name.
	 *
	 * @param string $key Name.
	 *
	 * @return string
	 */
	protected function sanitize_key( string $key ): string {
		$key = (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '_', $key );

		if ( '' === $key ) {
			return 'polje';
		}

		if ( preg_match( '/^([0-9\-]|xml)/i', $key ) ) {
			$key = 'polje_' . $key;
		}

		return $key;
	}
}

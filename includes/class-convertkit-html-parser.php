<?php
/**
 * ConvertKit HTML Parser class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Provides functionality for parsing HTML content and extracting relevant information.
 *
 * @since   3.0.0
 */
class ConvertKit_HTML_Parser {

	/**
	 * DOMDocument.
	 *
	 * @var DOMDocument
	 */
	public $html;

	/**
	 * XPath.
	 *
	 * @var DOMXPath
	 */
	public $xpath;

	/**
	 * Loads HTML content into a DOMDocument and returns the DOMDocument and XPath.
	 *
	 * @since   3.0.0
	 *
	 * @param   string   $content            HTML content to load.
	 * @param   bool|int $flags              DOMDocument flags.
	 * @param   bool     $is_html_document   The content is a full HTML document, comprising of
	 *                                       <html>, <head> and <body> tags, instead of the HTML
	 *                                       that belongs within a <body> tag.
	 */
	public function __construct( $content, $flags = false, $is_html_document = false ) {

		if ( $is_html_document ) {
			// The content is a full HTML document. Add the UTF-8 Content-Type meta tag to its
			// <head>, instead of wrapping the document in another document, which would result
			// in the document's <head> elements being output within its <body>.
			$content = $this->add_content_type_meta_tag( $content );
		} else {
			// Wrap content in <html>, <head> and <body> tags with an UTF-8 Content-Type meta tag.
			// Forcibly tell DOMDocument that this HTML uses the UTF-8 charset.
			// <meta charset="utf-8"> isn't enough, as DOMDocument still interprets the HTML as ISO-8859, which breaks character encoding
			// Use of mb_convert_encoding() with HTML-ENTITIES is deprecated in PHP 8.2, so we have to use this method.
			// If we don't, special characters render incorrectly.
			$content = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $content . '</body></html>';
		}

		// Load the HTML into a DOMDocument.
		libxml_use_internal_errors( true );
		$this->html = new DOMDocument();
		if ( $flags ) {
			$this->html->loadHTML( $content, $flags );
		} else {
			$this->html->loadHTML( $content );
		}

		// Load DOMDocument into XPath.
		$this->xpath = new DOMXPath( $this->html );

	}

	/**
	 * Adds a UTF-8 Content-Type meta tag to the given HTML document's <head>.
	 *
	 * DOMDocument doesn't honor a document's <meta charset="utf-8"> tag, interpreting the
	 * HTML as ISO-8859 and therefore rendering special characters incorrectly. Use of
	 * mb_convert_encoding() with HTML-ENTITIES is deprecated in PHP 8.2, so we have to
	 * use this method.
	 *
	 * @since   3.4.1
	 *
	 * @param   string $content   HTML document.
	 * @return  string            HTML document, with a UTF-8 Content-Type meta tag.
	 */
	private function add_content_type_meta_tag( $content ) {

		$meta_tag = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">';

		// Add the meta tag immediately after the opening <head> tag.
		$html = preg_replace( '/<head(\s[^>]*)?>/i', '$0' . $meta_tag, $content, 1, $count );
		if ( $count ) {
			return (string) $html;
		}

		// No <head> tag exists; add one immediately after the opening <html> tag.
		$html = preg_replace( '/<html(\s[^>]*)?>/i', '$0<head>' . $meta_tag . '</head>', $content, 1, $count );
		if ( $count ) {
			return (string) $html;
		}

		// Neither a <head> or <html> tag exists; prepend the meta tag in its own <head> tag.
		return '<head>' . $meta_tag . '</head>' . $content;

	}

	/**
	 * Returns the HTML within the DOMDocument's <body> tag as a string.
	 *
	 * @since   3.0.0
	 *
	 * @return  string
	 */
	public function get_body_html() {

		$body = $this->html->getElementsByTagName( 'body' )->item( 0 );

		// Replace attribute values with placeholders, as DOMDocument doesn't escape some attribute values
		// (e.g. containing &{ or quotes). Later filters such as wptexturize would misread them as markup.
		$attributes   = array();
		$placeholders = array();
		$prefix       = 'kit-attribute-' . bin2hex( random_bytes( 8 ) ) . '-';
		foreach ( $this->xpath->query( '//body//@*' ) as $index => $attribute ) {
			// Skip anything that isn't an attribute. //@* only returns attributes, but this narrows the type for PHPStan.
			if ( ! $attribute instanceof DOMAttr ) {
				continue;
			}

			$element              = $attribute->ownerElement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$attributes[ $index ] = array( $element, $attribute );

			$placeholders[ '"' . $prefix . $index . '"' ] = '"' . htmlspecialchars( $attribute->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '"';

			// Remove the attribute first, as setAttribute() adds a second attribute for prefixed names (e.g. xml:lang).
			// Use setAttribute(), as setting the DOMAttr's value would parse entities.
			$element->removeAttributeNode( $attribute );
			$element->setAttribute( $attribute->nodeName, $prefix . $index ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		// Remove any attribute that doesn't have a placeholder, so no unescaped attribute value is output.
		foreach ( $this->xpath->query( '//body//@*' ) as $attribute ) {
			if ( $attribute instanceof DOMAttr && strpos( $attribute->value, $prefix ) !== 0 ) {
				$attribute->ownerElement->removeAttributeNode( $attribute ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}

		$html = '';
		foreach ( $body->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$html .= $this->html->saveHTML( $child );
		}

		// Restore the original attributes, in case the DOMDocument is used again.
		foreach ( $attributes as $attribute ) {
			$attribute[0]->removeAttribute( $attribute[1]->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$attribute[0]->setAttributeNode( $attribute[1] );
		}

		// Replace the placeholders with the escaped attribute values.
		return strtr( $html, $placeholders );

	}

	/**
	 * Calls the given callback for every tag in the given HTML, returning the updated HTML with every
	 * attribute value escaped, so no attribute value contains a raw < or >.
	 *
	 * The callback receives an object with the HTML API's tag methods: get_tag(), get_attribute(),
	 * set_attribute(), remove_attribute(), has_class() and add_class().
	 *
	 * Uses the HTML API (WordPress 6.4+, which added has_class()), which only rewrites attributes and keeps
	 * the rest of the HTML unchanged, falling back to DOMDocument on older WordPress versions.
	 *
	 * @since   3.5.7
	 *
	 * @param   string   $html       HTML.
	 * @param   callable $callback   Callback, receiving each tag.
	 * @return  string
	 */
	public static function update_tags( $html, $callback ) {

		// WP_HTML_Tag_Processor exists from WordPress 6.2, but has_class() was added in 6.4.
		if ( class_exists( 'WP_HTML_Tag_Processor' ) && version_compare( get_bloginfo( 'version' ), '6.4', '>=' ) ) {
			return self::update_tags_html_api( $html, $callback );
		}

		return self::update_tags_dom( $html, $callback );

	}

	/**
	 * Calls the given callback for every tag in the given HTML using the HTML API.
	 *
	 * @since   3.5.7
	 *
	 * @param   string   $html       HTML.
	 * @param   callable $callback   Callback, receiving each tag.
	 * @return  string
	 */
	private static function update_tags_html_api( $html, $callback ) {

		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			// Escape attributes containing characters that need escaping, by setting each to its own value, as the HTML API escapes values it sets.
			foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
				$value = $processor->get_attribute( $name );

				// Skip values that don't need escaping, as set_attribute() passes URL attributes through esc_url(), which changes relative URLs.
				if ( ! is_string( $value ) || false === strpbrk( $value, '<>"\'' ) ) {
					continue;
				}

				// Remove the attribute if escaping removes its value entirely e.g. esc_url() on an invalid URL.
				if ( false === $processor->set_attribute( $name, $value ) ) {
					$processor->remove_attribute( $name );
				}
			}

			call_user_func( $callback, $processor );
		}

		return $processor->get_updated_html();

	}

	/**
	 * Calls the given callback for every tag in the given HTML using DOMDocument, for WordPress < 6.4.
	 *
	 * @since   3.5.7
	 *
	 * @param   string   $html       HTML.
	 * @param   callable $callback   Callback, receiving each tag.
	 * @return  string
	 */
	private static function update_tags_dom( $html, $callback ) {

		$parser = new self( $html );
		foreach ( $parser->xpath->query( '//body//*' ) as $element ) {
			// Skip anything that isn't an element. //body//* only returns elements, but this narrows the type for PHPStan.
			if ( ! $element instanceof DOMElement ) {
				continue;
			}

			call_user_func( $callback, new ConvertKit_HTML_Parser_Tag( $element ) );
		}

		return $parser->get_body_html();

	}

}

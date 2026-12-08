<?php
/**
 * ConvertKit HTML Parser Tag class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Wraps a DOMElement with the same methods as the HTML API's WP_HTML_Tag_Processor,
 * so ConvertKit_HTML_Parser::update_tags() callbacks work with either.
 *
 * @since   3.5.7
 */
class ConvertKit_HTML_Parser_Tag {

	/**
	 * The element.
	 *
	 * @since   3.5.7
	 *
	 * @var     DOMElement
	 */
	private $element;

	/**
	 * Constructor.
	 *
	 * @since   3.5.7
	 *
	 * @param   DOMElement $element    Element.
	 */
	public function __construct( $element ) {

		$this->element = $element;

	}

	/**
	 * Returns the element's tag name, in uppercase.
	 *
	 * @since   3.5.7
	 *
	 * @return  string
	 */
	public function get_tag() {

		return strtoupper( $this->element->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	}

	/**
	 * Returns the given attribute's value, or null if it doesn't exist.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $name   Attribute name.
	 * @return  string|null
	 */
	public function get_attribute( $name ) {

		if ( ! $this->element->hasAttribute( $name ) ) {
			return null;
		}

		return $this->element->getAttribute( $name );

	}

	/**
	 * Sets the given attribute. True sets an attribute with no value; false removes it.
	 *
	 * @since   3.5.7
	 *
	 * @param   string      $name   Attribute name.
	 * @param   string|bool $value  Attribute value.
	 * @return  bool
	 */
	public function set_attribute( $name, $value ) {

		if ( false === $value ) {
			return $this->remove_attribute( $name );
		}

		$this->element->setAttribute( $name, true === $value ? '' : (string) $value );
		return true;

	}

	/**
	 * Removes the given attribute.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $name   Attribute name.
	 * @return  bool
	 */
	public function remove_attribute( $name ) {

		$this->element->removeAttribute( $name );
		return true;

	}

	/**
	 * Returns whether the element has the given CSS class.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $class_name  CSS class.
	 * @return  bool
	 */
	public function has_class( $class_name ) {

		return in_array( $class_name, $this->get_classes(), true );

	}

	/**
	 * Adds the given CSS class, if the element doesn't already have it.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $class_name  CSS class.
	 * @return  bool
	 */
	public function add_class( $class_name ) {

		$classes = $this->get_classes();
		if ( ! in_array( $class_name, $classes, true ) ) {
			$classes[] = $class_name;
			$this->element->setAttribute( 'class', implode( ' ', $classes ) );
		}

		return true;

	}

	/**
	 * Returns the element's CSS classes.
	 *
	 * @since   3.5.7
	 *
	 * @return  array
	 */
	private function get_classes() {

		return array_values( array_filter( preg_split( '/\s+/', $this->element->getAttribute( 'class' ) ) ) );

	}

}

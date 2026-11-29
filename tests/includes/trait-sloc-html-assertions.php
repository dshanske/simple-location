<?php
/**
 * HTML assertions that don't depend on how wp_kses() writes its output.
 *
 * WordPress 7.2 reimplements wp_kses() on the HTML API: attributes can come out in another order, void elements
 * lose their slash, and the text inside removed elements is dropped (#884). These assertions compare what the HTML
 * means, so tests pass with either parser.
 *
 * @package Simple_Location
 */

// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Named like PHPUnit's assertions.

/**
 * HTML assertions.
 */
trait Sloc_HTML_Assertions {

	/**
	 * Asserts that two HTML fragments are the same, ignoring attribute order and how void elements are closed.
	 *
	 * @param string $expected Expected HTML.
	 * @param string $actual   Actual HTML.
	 * @param string $message  Optional. Message.
	 */
	protected function assertSameHtml( $expected, $actual, $message = '' ) {
		$this->assertSame( self::canonical_html( $expected ), self::canonical_html( $actual ), $message );
	}

	/**
	 * Asserts that an HTML fragment contains another, ignoring attribute order and how void elements are closed.
	 *
	 * @param string $needle   HTML expected in the fragment.
	 * @param string $haystack HTML fragment.
	 * @param string $message  Optional. Message.
	 */
	protected function assertContainsHtml( $needle, $haystack, $message = '' ) {
		$this->assertStringContainsString( self::canonical_html( $needle ), self::canonical_html( $haystack ), $message );
	}

	/**
	 * Asserts that an option with a value is selected.
	 *
	 * @param string      $html    HTML with a select element or options.
	 * @param string|int  $value   Value of the option.
	 * @param string|null $label   Optional. The option's text, also checked when given.
	 * @param string      $message Optional. Message.
	 */
	protected function assertOptionSelected( $html, $value, $label = null, $message = '' ) {
		$found = false;
		foreach ( self::html_elements( $html, 'option' ) as $option ) {
			if ( (string) $value === $option->getAttribute( 'value' ) && $option->hasAttribute( 'selected' ) ) {
				$found = $option;
				break;
			}
		}
		$this->assertNotFalse( $found, $message ? $message : sprintf( 'Option "%s" is selected in: %s', $value, $html ) );
		if ( null !== $label ) {
			$this->assertSame( $label, trim( $found->textContent ), $message ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * Asserts how many options are selected.
	 *
	 * @param int    $count   Expected number.
	 * @param string $html    HTML with select elements or options.
	 * @param string $message Optional. Message.
	 */
	protected function assertSelectedCount( $count, $html, $message = '' ) {
		$selected = array_filter( self::html_elements( $html, 'option' ), fn( $option ) => $option->hasAttribute( 'selected' ) );
		$this->assertCount( $count, $selected, $message );
	}

	/**
	 * Whether wp_kses() keeps the text inside elements it removes, as the legacy parser does.
	 *
	 * @return bool True for the legacy parser, false for the HTML API one (WordPress 7.2 and later).
	 */
	protected static function kses_keeps_removed_text() {
		return 'x' === wp_kses( '<script>x</script>', array() );
	}

	/**
	 * Returns the elements of a tag in an HTML fragment.
	 *
	 * @param string $html HTML fragment.
	 * @param string $tag  Tag name.
	 * @return DOMElement[]
	 */
	protected static function html_elements( $html, $tag ) {
		$root = self::html_root( $html );
		return $root ? iterator_to_array( $root->getElementsByTagName( $tag ) ) : array();
	}

	/**
	 * Returns an HTML fragment written one way: attributes sorted, void elements without a slash, entities decoded.
	 *
	 * @param string $html HTML fragment.
	 * @return string HTML.
	 */
	protected static function canonical_html( $html ) {
		$root = self::html_root( $html );
		if ( ! $root ) {
			return (string) $html;
		}
		$out = '';
		foreach ( $root->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$out .= self::canonical_node( $child );
		}
		return $out;
	}

	/**
	 * Parses an HTML fragment into a wrapper element.
	 *
	 * @param string $html HTML fragment.
	 * @return DOMElement|null Wrapper, or null when it can't be parsed.
	 */
	protected static function html_root( $html ) {
		$document = new DOMDocument();
		$errors   = libxml_use_internal_errors( true );
		$loaded   = $document->loadHTML( '<?xml encoding="utf-8"?><div id="sloc-html-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $errors );
		return $loaded ? $document->getElementById( 'sloc-html-root' ) : null;
	}

	/**
	 * Writes a node canonically.
	 *
	 * @param DOMNode $node Node.
	 * @return string HTML.
	 */
	protected static function canonical_node( $node ) {
		if ( $node instanceof DOMText ) {
			return esc_html( $node->data );
		}
		if ( $node instanceof DOMComment ) {
			return '<!--' . $node->data . '-->';
		}
		if ( ! $node instanceof DOMElement ) {
			return '';
		}
		$name       = strtolower( $node->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$attributes = array();
		foreach ( $node->attributes as $attribute ) {
			$attributes[ strtolower( $attribute->name ) ] = $attribute->value;
		}
		ksort( $attributes );
		$out = '<' . $name;
		foreach ( $attributes as $key => $value ) {
			$out .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		}
		$out .= '>';
		$void = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' );
		if ( in_array( $name, $void, true ) ) {
			return $out;
		}
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$out .= self::canonical_node( $child );
		}
		return $out . '</' . $name . '>';
	}
}

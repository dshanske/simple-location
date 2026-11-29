<?php
/**
 * Tests for the HTML assertions used where wp_kses() output differs between parsers (#884).
 *
 * @package Simple_Location
 */

/**
 * HTML assertion tests.
 */
class HtmlAssertionsTest extends WP_UnitTestCase {
	use Sloc_HTML_Assertions;

	/**
	 * Attribute order, quotes and how void elements are closed don't matter; content does.
	 */
	public function test_canonical_html() {
		$this->assertSame(
			self::canonical_html( '<div id="a" class="b" hidden><img src="x.png" alt="X" /></div>' ),
			self::canonical_html( "<div hidden class='b' id=\"a\"><img alt=\"X\" src=\"x.png\"></div>" )
		);
		$this->assertNotSame( self::canonical_html( '<p class="a">x</p>' ), self::canonical_html( '<p class="b">x</p>' ) );
		$this->assertNotSame( self::canonical_html( '<p>x</p>' ), self::canonical_html( '<p>y</p>' ) );
		$this->assertContainsHtml( '<source srcset="a" media="b" />', '<picture><source media="b" srcset="a"></picture>' );
	}

	/**
	 * A selected option is found whichever way the attribute is written, and only when it is selected.
	 */
	public function test_option_selected() {
		foreach ( array( '<option value="a" selected="selected">A</option>', '<option selected value="a">A</option>', "<option value='a' selected>A</option>" ) as $html ) {
			$this->assertOptionSelected( '<select><option value="b">B</option>' . $html . '</select>', 'a', 'A' );
		}
		$this->assertSelectedCount( 1, '<select><option value="b">B</option><option selected value="a">A</option></select>' );
		$this->assertSelectedCount( 0, '<select><option value="b">B</option></select>' );

		$failed = false;
		try {
			$this->assertOptionSelected( '<select><option value="a">A</option><option value="b" selected>B</option></select>', 'a' );
		} catch ( PHPUnit\Framework\AssertionFailedError $e ) {
			$failed = true;
		}
		$this->assertTrue( $failed, 'An option that isn\'t selected fails.' );
	}
}

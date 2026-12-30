<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for the ConvertKit_HTML_Parser functions.
 *
 * @since   3.0.0
 */
class HTMLParserTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.0.0
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin.
		activate_plugins('convertkit/wp-convertkit.php');

		// Configure access and refresh token in Plugin settings.
		$this->settings = new \ConvertKit_Settings();
		$this->settings->save(
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.0.0
	 */
	public function tearDown(): void
	{
		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the parse_html() method returns the expected HTML.
	 *
	 * @since   3.0.0
	 */
	public function testContent()
	{
		$content = '<h1>Hello World</h1><p>This is a test</p>';

		// Initialize the class we want to test and confirm initialization didn't result in an error.
		$parser = new \ConvertKit_HTML_Parser( $content );
		$this->assertNotInstanceOf(\WP_Error::class, $parser);

		$this->assertEquals( $content, $parser->get_body_html() );
	}

	/**
	 * Test that the modified content is returned.
	 *
	 * @since   3.0.0
	 */
	public function testModifiedContent()
	{
		$content  = '<h1>Hello World</h1><p>This is a test</p>';
		$expected = '<h1>Hello World</h1><p>This is a test</p><form action="https://example.com" method="post"></form>';

		// Initialize the class we want to test and confirm initialization didn't result in an error.
		$parser = new \ConvertKit_HTML_Parser( $content );
		$this->assertNotInstanceOf(\WP_Error::class, $parser);

		// Create a Form element.
		$form = $parser->html->createElement( 'form' );
		$form->setAttribute( 'action', 'https://example.com' );
		$form->setAttribute( 'method', 'post' );

		// Insert form after the last paragraph.
		$paragraphs    = $parser->xpath->query('//p');
		$lastParagraph = $paragraphs->item($paragraphs->length - 1);
		$lastParagraph->parentNode->insertBefore($form, $lastParagraph->nextSibling);

		// Confirm the modified content is returned.
		$this->assertEquals( $expected, $parser->get_body_html() );
	}

	/**
	 * Test that special characters are correctly parsed.
	 *
	 * @since   3.0.0
	 */
	public function testSpecialCharacters()
	{
		$content  = '<h1>Vantar þinn ungling sjálfstraust í stærðfræði?</h1><p>This is a test</p>';
		$expected = '<h1>Vantar þinn ungling sjálfstraust í stærðfræði?</h1><p>This is a test</p><div class="convertkit-form-builder">Það er hægt að breyta því! Lausnin er ekki með því að reikna fleiri dæmi...</div>';

		// Initialize the class we want to test and confirm initialization didn't result in an error.
		$parser = new \ConvertKit_HTML_Parser( $content );
		$this->assertNotInstanceOf(\WP_Error::class, $parser);

		// Create a Div element.
		$div = $parser->html->createElement( 'div' );
		$div->setAttribute( 'class', 'convertkit-form-builder' );
		$div->textContent = 'Það er hægt að breyta því! Lausnin er ekki með því að reikna fleiri dæmi...';

		// Insert div after the last paragraph.
		$paragraphs    = $parser->xpath->query('//p');
		$lastParagraph = $paragraphs->item($paragraphs->length - 1);
		$lastParagraph->parentNode->insertBefore($div, $lastParagraph->nextSibling);

		// Confirm the modified content is returned.
		$this->assertEquals( $expected, $parser->get_body_html() );
	}

	/**
	 * Test that attribute values are escaped, including those DOMDocument doesn't escape (e.g. starting
	 * with &{, or containing quotes), so later filters such as wptexturize don't misread them as markup.
	 *
	 * @since   3.5.7
	 */
	public function testAttributeValuesEscaped()
	{
		$content  = '<p><abbr title="&amp;{&gt;}">Sign</abbr><a href="https://example.com/?a=1&amp;b=&amp;{&gt;}" data-options=\'{"key":"value"}\'>up</a></p>';
		$expected = '<p><abbr title="&amp;{&gt;}">Sign</abbr><a href="https://example.com/?a=1&amp;b=&amp;{&gt;}" data-options="{&quot;key&quot;:&quot;value&quot;}">up</a></p>';

		$parser = new \ConvertKit_HTML_Parser( $content );
		$this->assertEquals( $expected, $parser->get_body_html() );

		// Confirm the DOMDocument's attribute values are unchanged, so the parser can be used again.
		$this->assertEquals( '&{>}', $parser->xpath->query('//abbr')->item(0)->getAttribute('title') );
		$this->assertEquals( $expected, $parser->get_body_html() );
	}

	/**
	 * Test that attribute values are escaped when content is passed through wptexturize, so the
	 * next element's attribute text isn't output as attributes.
	 *
	 * @since   3.5.7
	 */
	public function testAttributeValuesNotMutatedByWptexturize()
	{
		$content = '<p><abbr title="&amp;{&gt;}">Sign</abbr><abbr title=" autofocus tabindex=1 onfocus=alert(1) x">up</abbr></p>';

		$parser = new \ConvertKit_HTML_Parser( $content );
		$html   = wptexturize( $parser->get_body_html() );

		// Confirm both abbr elements are output, with their title text intact and no onfocus attribute.
		$result = new \ConvertKit_HTML_Parser( $html );
		$abbrs  = $result->xpath->query('//abbr');
		$this->assertEquals( 2, $abbrs->length );
		$this->assertEquals( '&{>}', $abbrs->item(0)->getAttribute('title') );
		$this->assertEquals( 0, $result->xpath->query('//*[@onfocus]')->length );
	}

	/**
	 * Test that attribute values with a prefixed name (e.g. xml:lang) are escaped, and output once,
	 * so wptexturize doesn't output the next element's attribute text as attributes.
	 *
	 * @since   3.5.9
	 */
	public function testPrefixedAttributeValuesEscaped()
	{
		$content  = '<p xml:lang="x&amp;{z&gt;}">A</p><a title="onfocus=alert(1) autofocus tabindex=0">B</a>';
		$expected = '<p xml:lang="x&amp;{z&gt;}">A</p><a title="onfocus=alert(1) autofocus tabindex=0">B</a>';

		$parser = new \ConvertKit_HTML_Parser( $content );
		$this->assertEquals( $expected, $parser->get_body_html() );

		// Confirm the DOMDocument has one xml:lang attribute with its value unchanged, so the parser can be used again.
		// getAttribute('xml:lang') isn't used, as some PHP versions resolve the xml prefix to a namespace.
		$attributes = $parser->xpath->query('//p/@*');
		$this->assertEquals( 1, $attributes->length );
		$this->assertEquals( 'xml:lang', $attributes->item(0)->nodeName );
		$this->assertEquals( 'x&{z>}', $attributes->item(0)->value );
		$this->assertEquals( $expected, $parser->get_body_html() );

		// Confirm no onfocus attribute is output when passed through wptexturize.
		$result = new \ConvertKit_HTML_Parser( wptexturize( $parser->get_body_html() ) );
		$this->assertEquals( 0, $result->xpath->query('//*[@onfocus]')->length );
	}

	/**
	 * Test that update_tags() calls the callback for every tag, and escapes every attribute value,
	 * using the HTML API.
	 *
	 * @since   3.5.7
	 */
	public function testUpdateTagsUsingHTMLAPI()
	{
		$this->assertUpdateTags( \ConvertKit_HTML_Parser::update_tags( $this->getUpdateTagsContent(), $this->getUpdateTagsCallback() ) );
	}

	/**
	 * Test that update_tags() calls the callback for every tag, and escapes every attribute value,
	 * using DOMDocument, for WordPress < 6.2.
	 *
	 * @since   3.5.7
	 */
	public function testUpdateTagsUsingDOMDocument()
	{
		$method = new \ReflectionMethod(\ConvertKit_HTML_Parser::class, 'update_tags_dom');
		$method->setAccessible(true);

		$this->assertUpdateTags( $method->invoke(null, $this->getUpdateTagsContent(), $this->getUpdateTagsCallback()) );
	}

	/**
	 * Test that update_tags() doesn't change URL attributes that don't need escaping, such as relative
	 * URLs and Liquid tags, using the HTML API.
	 *
	 * @since   3.5.7
	 */
	public function testUpdateTagsUsingHTMLAPIKeepsURLAttributes()
	{
		$content = $this->getUpdateTagsURLContent();
		$this->assertEquals( $content, \ConvertKit_HTML_Parser::update_tags( $content, '__return_null' ) );
	}

	/**
	 * Test that update_tags() doesn't change URL attributes that don't need escaping, such as relative
	 * URLs and Liquid tags, using DOMDocument.
	 *
	 * @since   3.5.7
	 */
	public function testUpdateTagsUsingDOMDocumentKeepsURLAttributes()
	{
		$method = new \ReflectionMethod(\ConvertKit_HTML_Parser::class, 'update_tags_dom');
		$method->setAccessible(true);

		$content = $this->getUpdateTagsURLContent();
		$this->assertEquals( $content, $method->invoke(null, $content, '__return_null') );
	}

	/**
	 * Returns content with URL attributes that esc_url() would change, for the update_tags() tests.
	 *
	 * @since   3.5.7
	 *
	 * @return  string
	 */
	private function getUpdateTagsURLContent()
	{
		return '<p><a href="page.html">Relative</a><a href="../docs/">Parent</a><a href="{{ unsubscribe_url }}">Liquid</a><img src="images/photo.png" alt="Photo"></p>';
	}

	/**
	 * Returns the content for the update_tags() tests.
	 *
	 * @since   3.5.7
	 *
	 * @return  string
	 */
	private function getUpdateTagsContent()
	{
		return '<p class="intro"><img src="https://example.com/image.png" srcset="/image-300.png 300w" sizes="300px" alt="Image"><abbr title="&amp;{&gt;}">Sign</abbr><abbr title=" autofocus onfocus=alert(1) x">up</abbr></p>';
	}

	/**
	 * Returns the callback for the update_tags() tests, which removes srcset from images and
	 * adds a class and attribute to paragraphs.
	 *
	 * @since   3.5.7
	 *
	 * @return  callable
	 */
	private function getUpdateTagsCallback()
	{
		return function ( $tag ) {
			if ( $tag->get_tag() === 'IMG' ) {
				$tag->remove_attribute('srcset');
			}
			if ( $tag->get_tag() === 'P' && $tag->has_class('intro') ) {
				$tag->add_class('updated');
				$tag->set_attribute('data-test', 'a "quoted" value');
			}
		};
	}

	/**
	 * Asserts that the update_tags() output has the callback's changes, and is unchanged by wptexturize.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $html   update_tags() output.
	 */
	private function assertUpdateTags($html)
	{
		$parser = new \ConvertKit_HTML_Parser( wptexturize( $html ) );

		// Confirm the callback's changes.
		$this->assertEquals( 0, $parser->xpath->query('//img[@srcset]')->length );
		$this->assertEquals( '300px', $parser->xpath->query('//img')->item(0)->getAttribute('sizes') );
		$this->assertEquals( 'intro updated', $parser->xpath->query('//p')->item(0)->getAttribute('class') );
		$this->assertEquals( 'a "quoted" value', $parser->xpath->query('//p')->item(0)->getAttribute('data-test') );

		// Confirm attribute values are escaped, so wptexturize doesn't change them.
		$this->assertStringContainsString( 'title="&amp;{&gt;}"', $html );
		$this->assertEquals( 2, $parser->xpath->query('//abbr')->length );
		$this->assertEquals( '&{>}', $parser->xpath->query('//abbr')->item(0)->getAttribute('title') );
		$this->assertEquals( 0, $parser->xpath->query('//*[@onfocus]')->length );
	}
}

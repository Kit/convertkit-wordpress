<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for the ConvertKit_Term class.
 *
 * @since   3.5.8
 */
class TermTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Holds the Category ID created for each test.
	 *
	 * @since   3.5.8
	 *
	 * @var     int
	 */
	private $term_id;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.8
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin.
		activate_plugins('convertkit/wp-convertkit.php');

		// Create a Category.
		$this->term_id = static::factory()->category->create( [ 'name' => 'Kit: Term' ] );
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.8
	 */
	public function tearDown(): void
	{
		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that has_form() returns true when the Category has a Form ID.
	 *
	 * @since   3.5.8
	 */
	public function testHasFormWithFormID()
	{
		$term = $this->saveTermForm( (int) $_ENV['CONVERTKIT_API_FORM_ID'] );
		$this->assertTrue( $term->has_form() );
		$this->assertFalse( $term->uses_default_form() );
		$this->assertFalse( $term->uses_no_form() );
	}

	/**
	 * Test that has_form() returns true when the Category has a Form ID stored as a string.
	 *
	 * @since   3.5.8
	 */
	public function testHasFormWithFormIDString()
	{
		$term = $this->saveTermForm( (string) $_ENV['CONVERTKIT_API_FORM_ID'] );
		$this->assertTrue( $term->has_form() );
	}

	/**
	 * Test that has_form() returns false when the Category uses the Default Form.
	 *
	 * @since   3.5.8
	 */
	public function testHasFormWithDefault()
	{
		$term = $this->saveTermForm( -1 );
		$this->assertFalse( $term->has_form() );
		$this->assertTrue( $term->uses_default_form() );
	}

	/**
	 * Test that has_form() returns false when the Category uses no Form.
	 *
	 * @since   3.5.8
	 */
	public function testHasFormWithNone()
	{
		$term = $this->saveTermForm( 0 );
		$this->assertFalse( $term->has_form() );
		$this->assertTrue( $term->uses_no_form() );
	}

	/**
	 * Test that has_form() returns false when the Category has the legacy 'default' value,
	 * saved by 1.9.5 and earlier and not migrated by 2.6.6.
	 *
	 * @since   3.5.8
	 */
	public function testHasFormWithLegacyDefault()
	{
		$term = $this->saveTermForm( 'default' );
		$this->assertFalse( $term->has_form() );
		$this->assertFalse( $term->uses_no_form() );
	}

	/**
	 * Saves the given Form setting to the Category's Kit settings, returning the ConvertKit_Term.
	 *
	 * @since   3.5.8
	 *
	 * @param   int|string $form   Form setting.
	 * @return  \ConvertKit_Term
	 */
	private function saveTermForm( $form )
	{
		update_term_meta(
			$this->term_id,
			\ConvertKit_Term::TERM_META_KEY,
			[
				'form'          => $form,
				'form_position' => '',
			]
		);

		return new \ConvertKit_Term( $this->term_id );
	}
}

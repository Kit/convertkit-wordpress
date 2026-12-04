<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the ConvertKit_Rate_Limit class.
 *
 * @since   3.5.6
 */
class RateLimitTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.6
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin.
		activate_plugins('convertkit/wp-convertkit.php');
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.6
	 */
	public function tearDown(): void
	{
		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the limit is exceeded once the number of attempts reaches the limit.
	 *
	 * @since   3.5.6
	 */
	public function testExceededWhenLimitReached()
	{
		$rate_limit = new \ConvertKit_Rate_Limit('test', 'kit@example.com', 3, 60);

		for ( $i = 1; $i <= 3; $i++ ) {
			$this->assertFalse($rate_limit->exceeded());
			$rate_limit->hit();
			$this->assertEquals($i, $rate_limit->attempts());
		}

		$this->assertTrue($rate_limit->exceeded());
	}

	/**
	 * Test that attempts are counted separately for each name and identifier.
	 *
	 * @since   3.5.6
	 */
	public function testAttemptsCountedPerNameAndIdentifier()
	{
		$rate_limit = new \ConvertKit_Rate_Limit('test', 'kit@example.com', 1, 60);
		$rate_limit->hit();
		$this->assertTrue($rate_limit->exceeded());

		// Confirm a new instance reads the stored attempts.
		$this->assertTrue(( new \ConvertKit_Rate_Limit('test', 'kit@example.com', 1, 60) )->exceeded());

		// Confirm a different identifier or name is not affected.
		$this->assertFalse(( new \ConvertKit_Rate_Limit('test', 'other@example.com', 1, 60) )->exceeded());
		$this->assertFalse(( new \ConvertKit_Rate_Limit('other', 'kit@example.com', 1, 60) )->exceeded());
	}

	/**
	 * Test that attempts aren't counted once the window has expired, and the next attempt starts a new window.
	 *
	 * @since   3.5.6
	 */
	public function testNewWindowStartedWhenExpired()
	{
		// Store a window that has reached the limit but expired.
		set_transient(
			'convertkit_rate_limit_test_' . md5('kit@example.com'),
			[
				'count'   => 3,
				'expires' => time() - 1,
			],
			60
		);

		$rate_limit = new \ConvertKit_Rate_Limit('test', 'kit@example.com', 3, 60);
		$this->assertEquals(0, $rate_limit->attempts());
		$this->assertFalse($rate_limit->exceeded());

		$rate_limit->hit();
		$this->assertEquals(1, $rate_limit->attempts());
		$this->assertGreaterThan(time(), get_transient('convertkit_rate_limit_test_' . md5('kit@example.com'))['expires']);
	}

	/**
	 * Test that hitting within a window keeps the window's original expiry.
	 *
	 * @since   3.5.6
	 */
	public function testWindowNotExtendedByAttempts()
	{
		$expires = time() + 30;
		set_transient(
			'convertkit_rate_limit_test_' . md5('kit@example.com'),
			[
				'count'   => 1,
				'expires' => $expires,
			],
			30
		);

		( new \ConvertKit_Rate_Limit('test', 'kit@example.com', 3, 60) )->hit();
		$this->assertEquals($expires, get_transient('convertkit_rate_limit_test_' . md5('kit@example.com'))['expires']);
	}

	/**
	 * Test that reset clears all attempts.
	 *
	 * @since   3.5.6
	 */
	public function testReset()
	{
		$rate_limit = new \ConvertKit_Rate_Limit('test', 'kit@example.com', 1, 60);
		$rate_limit->hit();
		$rate_limit->reset();

		$this->assertEquals(0, $rate_limit->attempts());
		$this->assertFalse($rate_limit->exceeded());
	}
}

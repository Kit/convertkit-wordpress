<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the rate limits applied when requesting and verifying Member Content log in codes.
 *
 * @since   3.5.6
 */
class RestrictContentLoginRateLimitTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * Holds the Kit API requests made.
	 *
	 * @since   3.5.6
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Holds the Member Content class.
	 *
	 * @since   3.5.6
	 *
	 * @var     \ConvertKit_Output_Restrict_Content
	 */
	private $restrict_content;

	/**
	 * Holds the restricted Post ID.
	 *
	 * @since   3.5.6
	 *
	 * @var     int
	 */
	private $post_id;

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

		// Store Credentials in Plugin's settings.
		$settings = new \ConvertKit_Settings();
		$settings->save(
			array(
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
				'token_expires' => ( time() + 10000 ),
			)
		);

		// Mock Kit API requests, storing each request made.
		add_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10, 3);

		// Create a Post restricted by Product.
		$this->post_id = static::factory()->post->create(
			[
				'meta_input' => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		$this->restrict_content = new \ConvertKit_Output_Restrict_Content();
		$this->restrict_content->initialize_classes();
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.6
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that codes are no longer sent to Kit for verification once too many incorrect codes
	 * have been entered for a token.
	 *
	 * @since   3.5.6
	 */
	public function testIncorrectCodesLimitedPerToken()
	{
		// Enter 5 incorrect codes, each of which should be sent to Kit.
		for ( $i = 0; $i < 5; $i++ ) {
			$result = $this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '000000');
			$this->assertInstanceOf(\WP_Error::class, $result);
			$this->assertNotEquals('convertkit_restrict_content_rate_limited', $result->get_error_code());
		}
		$this->assertCount(5, $this->verifyRequests());

		// Confirm the 6th attempt, even with the correct code, is refused without a request to Kit.
		$result = $this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '123456');
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertEquals('convertkit_restrict_content_rate_limited', $result->get_error_code());
		$this->assertEquals('Too many incorrect codes have been entered. Please request a new code.', $result->get_error_message());
		$this->assertCount(5, $this->verifyRequests());

		// Confirm a different token is not affected.
		$result = $this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-b', '123456');
		$this->assertEquals('signed-subscriber-id', $result);
	}

	/**
	 * Test that a correct code resets the number of incorrect codes entered for the token.
	 *
	 * @since   3.5.6
	 */
	public function testCorrectCodeResetsIncorrectCodes()
	{
		for ( $i = 0; $i < 4; $i++ ) {
			$this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '000000');
		}

		$this->assertEquals('signed-subscriber-id', $this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '123456'));
		$this->assertFalse(get_transient('convertkit_rc_verify_' . md5('token-a')));
	}

	/**
	 * Test that log in codes are no longer requested from Kit once too many have been requested
	 * for an email address, regardless of case or whitespace.
	 *
	 * @since   3.5.6
	 */
	public function testCodesLimitedPerEmail()
	{
		// Request 3 codes, each of which should be sent to Kit.
		foreach ( [ 'kit@example.com', 'KIT@example.com', ' kit@example.com ' ] as $email ) {
			$this->assertEquals('token', $this->restrict_content->subscriber_authentication_send_code($email, $this->post_id));
		}
		$this->assertCount(3, $this->sendCodeRequests());

		// Confirm the 4th request is refused without a request to Kit.
		$result = $this->restrict_content->subscriber_authentication_send_code('kit@example.com', $this->post_id);
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertEquals('convertkit_restrict_content_rate_limited', $result->get_error_code());
		$this->assertEquals('Too many log in codes have been requested for this email address. Please try again in 15 minutes.', $result->get_error_message());
		$this->assertCount(3, $this->sendCodeRequests());

		// Confirm a different email address is not affected.
		$this->assertEquals('token', $this->restrict_content->subscriber_authentication_send_code('other@example.com', $this->post_id));
	}

	/**
	 * Test that codes can be requested again once the window has expired.
	 *
	 * @since   3.5.6
	 */
	public function testCodesAllowedAfterWindowExpires()
	{
		// Store a window that has reached the limit but expired.
		set_transient(
			'convertkit_rc_send_' . md5('kit@example.com'),
			[
				'count'   => 3,
				'expires' => time() - 1,
			],
			60
		);

		$this->assertEquals('token', $this->restrict_content->subscriber_authentication_send_code('kit@example.com', $this->post_id));
		$this->assertEquals(1, get_transient('convertkit_rc_send_' . md5('kit@example.com'))['count']);
	}

	/**
	 * Test that the convertkit_restrict_content_rate_limits filter changes the limits.
	 *
	 * @since   3.5.6
	 */
	public function testRateLimitsFilter()
	{
		add_filter(
			'convertkit_restrict_content_rate_limits',
			function ( $limits ) {
				$limits['verify_attempts_per_token'] = 1;
				$limits['codes_per_email']           = 1;
				return $limits;
			}
		);

		$this->restrict_content->subscriber_authentication_send_code('kit@example.com', $this->post_id);
		$result = $this->restrict_content->subscriber_authentication_send_code('kit@example.com', $this->post_id);
		$this->assertEquals('convertkit_restrict_content_rate_limited', $result->get_error_code());

		$this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '000000');
		$result = $this->restrict_content->subscriber_authentication_verify($this->post_id, 'token-a', '123456');
		$this->assertEquals('convertkit_restrict_content_rate_limited', $result->get_error_code());
	}

	/**
	 * Returns the subscriber_authentication/verify requests made to Kit.
	 *
	 * @since   3.5.6
	 *
	 * @return  array
	 */
	private function verifyRequests()
	{
		return preg_grep('/subscriber_authentication\/verify$/', array_column($this->requests, 'url'));
	}

	/**
	 * Returns the subscriber_authentication/send_code requests made to Kit.
	 *
	 * @since   3.5.6
	 *
	 * @return  array
	 */
	private function sendCodeRequests()
	{
		return preg_grep('/subscriber_authentication\/send_code$/', array_column($this->requests, 'url'));
	}

	/**
	 * Mocks Kit API requests, storing each request made and returning a response.
	 * Verifying returns an error unless the subscriber code is 123456.
	 *
	 * @since   3.5.6
	 *
	 * @param   false|array $response   Response.
	 * @param   array       $args       Request arguments.
	 * @param   string      $url        Request URL.
	 * @return  false|array
	 */
	public function mockKitAPIRequest($response, $args, $url)
	{
		// Don't mock requests to other services.
		if ( strpos($url, 'https://api.kit.com/') !== 0 ) {
			return $response;
		}

		// Store request.
		$body             = isset($args['body']) && is_string($args['body']) ? json_decode($args['body'], true) : null;
		$this->requests[] = [
			'url'  => $url,
			'body' => $body,
		];

		// Return an error for an incorrect code.
		if ( strpos($url, 'subscriber_authentication/verify') !== false && ( ! is_array($body) || $body['subscriber_code'] !== '123456' ) ) {
			return [
				'headers'  => [],
				'body'     => wp_json_encode(
					[
						'errors' => [ 'Not Found' ],
					]
				),
				'response' => [
					'code'    => 404,
					'message' => 'Not Found',
				],
				'cookies'  => [],
			];
		}

		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'token'         => 'token',
					'subscriber_id' => 'signed-subscriber-id',
				]
			),
			'response' => [
				'code'    => 201,
				'message' => '',
			],
			'cookies'  => [],
		];
	}
}

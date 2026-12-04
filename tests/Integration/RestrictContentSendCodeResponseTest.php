<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests that sending a Member Content login code responds the same way whether or not
 * the email address is a subscriber, so the site can't be used to check who's subscribed.
 *
 * @since   3.5.6
 */
class RestrictContentSendCodeResponseTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * The HTTP response code the mocked Kit API returns when sending a code.
	 *
	 * @since   3.5.6
	 *
	 * @var     int
	 */
	private $responseCode = 200;

	/**
	 * Holds the Member Content class.
	 *
	 * @since   3.5.6
	 *
	 * @var     \ConvertKit_Output_Restrict_Content
	 */
	private $output_restrict_content;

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

		// Mock Kit API requests.
		add_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10, 3);

		// Initialize the class we want to test.
		$this->output_restrict_content = new \ConvertKit_Output_Restrict_Content();
		$this->output_restrict_content->initialize_classes();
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
	 * Test that the token from Kit is returned for a subscriber.
	 *
	 * @since   3.5.6
	 */
	public function testSendCodeForSubscriber()
	{
		$this->assertEquals('token', $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $this->createPost()));
	}

	/**
	 * Test that a random token is returned, instead of an error, for an email address that isn't a subscriber.
	 *
	 * @since   3.5.6
	 */
	public function testSendCodeForNonSubscriber()
	{
		$this->responseCode = 404;

		$token = $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $this->createPost());
		$this->assertIsString($token);
		$this->assertEquals(32, strlen($token));
		$this->assertNotEquals($token, $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $this->createPost()));
	}

	/**
	 * Test that other errors from Kit, such as Kit being unavailable, are still returned as errors.
	 *
	 * @since   3.5.6
	 */
	public function testSendCodeWhenKitUnavailable()
	{
		$this->responseCode = 503;

		$this->assertInstanceOf(\WP_Error::class, $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $this->createPost()));
	}

	/**
	 * Test that the REST API route displays the subscriber code form, with no error, for an email address
	 * that isn't a subscriber, as it does for a subscriber.
	 *
	 * @since   3.5.6
	 */
	public function testRESTSubscriberAuthenticationForNonSubscriber()
	{
		$post_id = $this->createPost();

		$this->responseCode = 200;
		$subscriber         = $this->requestSubscriberAuthentication($post_id);

		$this->responseCode = 404;
		$non_subscriber     = $this->requestSubscriberAuthentication($post_id);

		foreach ( [ $subscriber, $non_subscriber ] as $data ) {
			$this->assertTrue($data['success']);
			$this->assertStringContainsString('convertkit-subscriber-code', $data['data']);
			$this->assertStringNotContainsString('convertkit-restrict-content-notice-error', $data['data']);
		}
	}

	/**
	 * Calls the REST API route to send a login code for the given Post, returning the response data.
	 *
	 * @since   3.5.6
	 *
	 * @param   int $post_id    Post ID.
	 * @return  array
	 */
	private function requestSubscriberAuthentication($post_id)
	{
		$request = new \WP_REST_Request('POST', '/kit/v1/restrict-content/subscriber-authentication');
		$request->set_param('convertkit_email', 'kit@example.com');
		$request->set_param('convertkit_post_id', $post_id);

		return rest_do_request($request)->get_data();
	}

	/**
	 * Creates a Post restricted to a Kit Product.
	 *
	 * @since   3.5.6
	 *
	 * @return  int
	 */
	private function createPost()
	{
		return static::factory()->post->create(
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
	}

	/**
	 * Mocks Kit API requests, returning the configured response code.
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

		return [
			'headers'  => [],
			'body'     => wp_json_encode( $this->responseCode === 200 ? [ 'token' => 'token' ] : [ 'errors' => [ 'invalid: Email address is invalid' ] ] ),
			'response' => [
				'code'    => $this->responseCode,
				'message' => '',
			],
			'cookies'  => [],
		];
	}
}

<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the URL Member Content uses in the magic link email and redirects.
 *
 * @since   3.5.5
 */
class RestrictContentURLTest extends WPTestCase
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
	 * @since   3.5.5
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Holds the Member Content class.
	 *
	 * @since   3.5.5
	 *
	 * @var     \ConvertKit_Output_Restrict_Content
	 */
	private $output_restrict_content;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.5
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

		// Use pretty permalinks, so a Post's permalink includes its slug.
		$this->set_permalink_structure('/%postname%/');

		// Restrict a Post, so Member Content is configured on the site and subscribers can log in.
		static::factory()->post->create(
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

		// Mock Kit API requests, storing each request made.
		add_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10, 3);

		// Initialize the class we want to test.
		$this->output_restrict_content = new \ConvertKit_Output_Restrict_Content();
		$this->output_restrict_content->initialize_classes();
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.5
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the URL is the Post's permalink for a published Post.
	 *
	 * @since   3.5.5
	 */
	public function testURLForPublishedPost()
	{
		$post_id = $this->createPost('publish');

		$this->assertEquals(get_permalink($post_id), $this->output_restrict_content->get_url($post_id));
		$this->assertStringContainsString('member-content-url-test', $this->output_restrict_content->get_url($post_id, true));
	}

	/**
	 * Test that the URL is the home URL, and doesn't disclose the Post's permalink, for a Post
	 * that isn't published.
	 *
	 * @since   3.5.5
	 */
	public function testURLForNonPublicPost()
	{
		foreach ( [ 'private', 'draft', 'pending', 'future' ] as $status ) {
			$post_id = $this->createPost($status);

			$this->assertEquals(home_url('/'), $this->output_restrict_content->get_url($post_id), $status);
			$this->assertStringNotContainsString('member-content-url-test', $this->output_restrict_content->get_url($post_id, true), $status);
		}
	}

	/**
	 * Test that the URL is the home URL for a Post that doesn't exist.
	 *
	 * @since   3.5.5
	 */
	public function testURLForInvalidPost()
	{
		$this->assertEquals(home_url('/'), $this->output_restrict_content->get_url(0));
		$this->assertEquals(home_url('/'), $this->output_restrict_content->get_url(999999));
	}

	/**
	 * Test that the magic link email doesn't disclose the permalink of a private Post.
	 *
	 * @since   3.5.5
	 */
	public function testSendCodeForPrivatePost()
	{
		$post_id = $this->createPost('private');

		$this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $post_id);

		// Confirm the code was sent with the home URL as the redirect URL.
		$this->assertCount(1, $this->requests);
		$this->assertStringContainsString('subscriber_authentication/send_code', $this->requests[0]['url']);
		$this->assertEquals(home_url('/'), $this->requests[0]['body']['redirect_url']);
	}

	/**
	 * Test that the REST API subscriber verification response doesn't disclose the permalink
	 * of a private Post.
	 *
	 * @since   3.5.5
	 */
	public function testRESTSubscriberVerificationForPrivatePost()
	{
		$post_id = $this->createPost('private');

		$request = new \WP_REST_Request('POST', '/kit/v1/restrict-content/subscriber-verification');
		$request->set_param('convertkit_post_id', $post_id);
		$request->set_param('token', 'token');
		$request->set_param('subscriber_code', '123456');
		$response = rest_do_request($request);

		$this->assertTrue($response->get_data()['success']);
		$this->assertStringNotContainsString('member-content-url-test', $response->get_data()['url']);
		$this->assertStringStartsWith(home_url('/'), $response->get_data()['url']);
	}

	/**
	 * Creates a Post with the given status.
	 *
	 * @since   3.5.5
	 *
	 * @param   string $status     Post status.
	 * @return  int
	 */
	private function createPost($status)
	{
		return static::factory()->post->create(
			[
				'post_type'   => 'post',
				'post_title'  => 'Member Content URL Test',
				'post_name'   => 'member-content-url-test',
				'post_status' => $status,
				'post_date'   => $status === 'future' ? gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS) : gmdate('Y-m-d H:i:s'),
			]
		);
	}

	/**
	 * Mocks Kit API requests, storing each request made and returning a response.
	 *
	 * @since   3.5.5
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
		$this->requests[] = [
			'url'  => $url,
			'body' => isset($args['body']) && is_string($args['body']) ? json_decode($args['body'], true) : null,
		];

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

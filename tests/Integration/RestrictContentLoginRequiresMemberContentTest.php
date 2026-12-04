<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests that subscribers can only log in, sending and verifying codes, on sites
 * where Member Content is configured.
 *
 * @since   3.5.6
 */
class RestrictContentLoginRequiresMemberContentTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * Holds the Kit API request URLs made.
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

		// Start with an empty restricted Posts cache.
		update_option(\ConvertKit_Restrict_Content_Cache::OPTION_NAME, []);
		delete_transient('convertkit_restrict_content_cache_rebuilt');

		// Mock Kit API requests, storing each request made.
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
		remove_all_filters('convertkit_restrict_content_enabled');

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that sending and verifying a code is refused, without a Kit API request, when no
	 * Posts are restricted.
	 *
	 * @since   3.5.6
	 */
	public function testLoginRefusedWhenNoRestrictedContent()
	{
		$post_id = $this->createPost('');

		$this->assertLoginRefused($post_id);
	}

	/**
	 * Test that sending and verifying a code is refused when the only restricted Post isn't published.
	 *
	 * @since   3.5.6
	 */
	public function testLoginRefusedWhenRestrictedContentNotPublished()
	{
		$this->createPost('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'], 'draft');
		$post_id = $this->createPost('');

		$this->assertLoginRefused($post_id);
	}

	/**
	 * Test that sending and verifying a code is sent to Kit when a Post is restricted, including
	 * when logging in on a different Post e.g. using the Member Content Login block.
	 *
	 * @since   3.5.6
	 */
	public function testLoginPermittedWhenRestrictedContentExists()
	{
		$this->createPost('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID']);
		$post_id = $this->createPost('');

		$this->assertTrue($this->output_restrict_content->member_content_enabled());
		$this->assertEquals('token', $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $post_id));
		$this->assertEquals('signed-subscriber-id', $this->output_restrict_content->subscriber_authentication_verify($post_id, 'token', '123456'));
		$this->assertCount(1, preg_grep('/subscriber_authentication\/send_code/', $this->requests));
		$this->assertCount(1, preg_grep('/subscriber_authentication\/verify/', $this->requests));
	}

	/**
	 * Test that the convertkit_restrict_content_enabled filter permits logging in when no Posts
	 * are restricted using the Post settings e.g. Posts restricted programmatically.
	 *
	 * @since   3.5.6
	 */
	public function testLoginPermittedByFilter()
	{
		add_filter('convertkit_restrict_content_enabled', '__return_true');
		$post_id = $this->createPost('');

		$this->assertEquals('token', $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $post_id));
		$this->assertCount(1, preg_grep('/subscriber_authentication\/send_code/', $this->requests));
	}

	/**
	 * Test that an empty cache is rebuilt, at most once an hour, so a restricted Post that's missing
	 * from the cache (e.g. imported into the database) still permits logging in.
	 *
	 * @since   3.5.6
	 */
	public function testEmptyCacheRebuiltAtMostOnceAnHour()
	{
		$post_id = $this->createPost('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID']);

		// Remove the restricted Post from the cache, as if it was imported directly into the database.
		update_option(\ConvertKit_Restrict_Content_Cache::OPTION_NAME, []);

		// Confirm the cache is rebuilt, finding the restricted Post.
		$this->assertTrue($this->output_restrict_content->member_content_enabled());
		$this->assertArrayHasKey($post_id, get_option(\ConvertKit_Restrict_Content_Cache::OPTION_NAME));

		// Confirm the cache isn't rebuilt again within the hour.
		update_option(\ConvertKit_Restrict_Content_Cache::OPTION_NAME, []);
		$this->assertFalse($this->output_restrict_content->member_content_enabled());
	}

	/**
	 * Asserts that sending and verifying a code is refused, without a Kit API request.
	 *
	 * @since   3.5.6
	 *
	 * @param   int $post_id    Post ID.
	 */
	private function assertLoginRefused($post_id)
	{
		$this->assertFalse($this->output_restrict_content->member_content_enabled());

		$result = $this->output_restrict_content->subscriber_authentication_send_code('kit@example.com', $post_id);
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertEquals('convertkit_restrict_content_not_enabled', $result->get_error_code());

		$result = $this->output_restrict_content->subscriber_authentication_verify($post_id, 'token', '123456');
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertEquals('convertkit_restrict_content_not_enabled', $result->get_error_code());

		$this->assertCount(0, $this->requests);
	}

	/**
	 * Creates a Post with the given Member Content setting and status.
	 *
	 * @since   3.5.6
	 *
	 * @param   string $restrict_content   Member Content setting.
	 * @param   string $status             Post status.
	 * @return  int
	 */
	private function createPost($restrict_content, $status = 'publish')
	{
		return static::factory()->post->create(
			[
				'post_status' => $status,
				'meta_input'  => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => $restrict_content,
					],
				],
			]
		);
	}

	/**
	 * Mocks Kit API requests, storing each request URL made and returning a response.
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

		$this->requests[] = $url;

		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'token'         => 'token',
					'subscriber_id' => 'signed-subscriber-id',
				]
			),
			'response' => [
				'code'    => 200,
				'message' => '',
			],
			'cookies'  => [],
		];
	}
}

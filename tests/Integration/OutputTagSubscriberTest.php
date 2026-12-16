<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests tagging a subscriber when viewing a Post with the "Add a Tag" setting.
 *
 * @since   3.5.7
 */
class OutputTagSubscriberTest extends WPTestCase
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
	 * @since   3.5.7
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.7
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

		// Don't run the Plugin's own tagging on the wp action, so only the instance in each test tags.
		// Check every callback, as more than one ConvertKit_Output instance may be hooked.
		global $wp_filter;
		if ( isset($wp_filter['wp']) ) {
			foreach ( $wp_filter['wp']->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array($callback['function']) && $callback['function'][0] instanceof \ConvertKit_Output && $callback['function'][1] === 'maybe_tag_subscriber' ) {
						remove_action('wp', $callback['function'], $priority);
					}
				}
			}
		}

		// Identify the visitor as a subscriber, using a signed subscriber ID cookie.
		$_COOKIE['ck_subscriber_id']           = '123';
		$_COOKIE['ck_subscriber_id_signature'] = hash_hmac('sha256', 'ck_subscriber_id_123', wp_salt());
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.7
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);
		unset($_COOKIE['ck_subscriber_id'], $_COOKIE['ck_subscriber_id_signature']);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the subscriber is tagged when viewing a published Post with the "Add a Tag" setting.
	 *
	 * @since   3.5.7
	 */
	public function testSubscriberTaggedOnPublishedPost()
	{
		$post_id = $this->createPost('publish');

		$this->go_to(get_permalink($post_id));
		( new \ConvertKit_Output() )->maybe_tag_subscriber();

		$this->assertCount(1, $this->tagRequests());
	}

	/**
	 * Test that the subscriber isn't tagged when the author previews their draft with the "Add a Tag" setting.
	 *
	 * @since   3.5.7
	 */
	public function testSubscriberNotTaggedWhenPreviewingDraft()
	{
		$contributor_id = static::factory()->user->create([ 'role' => 'contributor' ]);
		$post_id        = $this->createPost('draft', $contributor_id);

		wp_set_current_user($contributor_id);
		$this->go_to(
			add_query_arg(
				[
					'p'       => $post_id,
					'preview' => 'true',
				],
				home_url('/')
			)
		);
		$this->assertTrue(is_preview());
		( new \ConvertKit_Output() )->maybe_tag_subscriber();

		$this->assertCount(0, $this->tagRequests());
	}

	/**
	 * Test that the subscriber isn't tagged when a user who can read a private Post with the "Add a Tag" setting views it.
	 *
	 * @since   3.5.7
	 */
	public function testSubscriberNotTaggedOnPrivatePost()
	{
		$post_id = $this->createPost('private');

		wp_set_current_user(static::factory()->user->create([ 'role' => 'administrator' ]));
		$this->go_to(get_permalink($post_id));
		$this->assertTrue(is_singular());
		( new \ConvertKit_Output() )->maybe_tag_subscriber();

		$this->assertCount(0, $this->tagRequests());
	}

	/**
	 * Creates a Post with the "Add a Tag" setting.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $post_status    Post status.
	 * @param   int    $author_id      Post author.
	 * @return  int
	 */
	private function createPost($post_status, $author_id = 1)
	{
		return static::factory()->post->create(
			[
				'post_status' => $post_status,
				'post_author' => $author_id,
				'meta_input'  => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => $_ENV['CONVERTKIT_API_TAG_ID'],
						'restrict_content' => '',
					],
				],
			]
		);
	}

	/**
	 * Returns the tag requests made to Kit.
	 *
	 * @since   3.5.7
	 *
	 * @return  array
	 */
	private function tagRequests()
	{
		return preg_grep('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123$/', array_column($this->requests, 'url'));
	}

	/**
	 * Mocks Kit API requests, storing each request made and returning a response.
	 *
	 * @since   3.5.7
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
			'url' => $url,
		];

		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'subscriber' => [
						'id' => 123,
					],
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

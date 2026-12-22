<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the Member Content subscriber authentication request, when JavaScript is disabled.
 *
 * @since   3.5.3
 */
class RestrictContentSubscriberAuthenticationTest extends WPTestCase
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
	 * @since   3.5.3
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * The state of the subscriber in Kit, or null if the email address isn't a subscriber.
	 *
	 * @since   3.5.9
	 *
	 * @var     null|string
	 */
	private $subscriberState = null;

	/**
	 * The failures Kit returns when activating the subscriber.
	 *
	 * @since   3.5.9
	 *
	 * @var     array
	 */
	private $activateFailures = [];

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.3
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
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.3
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);
		unset($_REQUEST['_wpnonce'], $_REQUEST['convertkit_email'], $_REQUEST['convertkit_post_id'], $_REQUEST['convertkit_resource_type'], $_REQUEST['convertkit_resource_id']);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the subscriber is created but not tagged when entering their email address on a Post
	 * restricted by Tag, as their email address hasn't been verified yet.
	 *
	 * @since   3.5.5
	 */
	public function testSubscriberCreatedButNotTaggedBeforeVerification()
	{
		$this->authenticate('tag_' . $_ENV['CONVERTKIT_API_TAG_ID'], 'tag', 999);

		// Confirm the subscriber was created but not tagged, and the code sent.
		$urls = array_column($this->requests, 'url');
		$this->assertCount(1, preg_grep('/v4\/subscribers$/', $urls));
		$this->assertCount(0, preg_grep('/tags\//', $urls));
		$this->assertStringContainsString('subscriber_authentication/send_code', end($urls));
	}

	/**
	 * Test that a new subscriber is created as inactive when entering their email address on a Post
	 * restricted by Tag, so they aren't active until they verify their email address.
	 *
	 * @since   3.5.9
	 */
	public function testNewSubscriberCreatedAsInactiveBeforeVerification()
	{
		$this->authenticate('tag_' . $_ENV['CONVERTKIT_API_TAG_ID'], 'tag', 999);

		// Confirm the subscriber was looked up in any state, then created as inactive.
		$this->assertCount(1, $this->getRequests('/v4\/subscribers\?.*status=all/'));
		$create = $this->getRequests('/v4\/subscribers$/');
		$this->assertCount(1, $create);
		$this->assertEquals('inactive', reset($create)['body']['state']);
	}

	/**
	 * Test that an existing subscriber isn't created again when entering their email address on a Post
	 * restricted by Tag, so their state isn't changed, and the code is still sent.
	 *
	 * @since   3.5.9
	 */
	public function testExistingSubscriberNotCreatedBeforeVerification()
	{
		// Permit more than 3 codes for the same email address, as this test requests one per state.
		add_filter(
			'convertkit_restrict_content_rate_limits',
			function ($limits) {
				$limits['codes_per_email'] = 10;
				return $limits;
			}
		);

		foreach ( [ 'active', 'inactive', 'cancelled', 'bounced', 'complained' ] as $state ) {
			$this->requests        = [];
			$this->subscriberState = $state;

			$this->authenticate('tag_' . $_ENV['CONVERTKIT_API_TAG_ID'], 'tag', 999);

			// Confirm the subscriber wasn't created, and the code was sent.
			$urls = array_column($this->requests, 'url');
			$this->assertCount(0, preg_grep('/v4\/subscribers$/', $urls), $state);
			$this->assertStringContainsString('subscriber_authentication/send_code', end($urls), $state);
		}
	}

	/**
	 * Test that an inactive subscriber is activated before being tagged with the Post's Tag
	 * once they verify their email address.
	 *
	 * @since   3.5.9
	 */
	public function testVerifiedInactiveSubscriberActivatedThenTagged()
	{
		$this->subscriberState = 'inactive';
		$result                = $this->verify('tag_' . $_ENV['CONVERTKIT_API_TAG_ID']);

		// Confirm the subscriber was activated, then tagged.
		$this->assertEquals('signed-subscriber-id', $result);
		$activate = $this->getRequests('/v4\/bulk\/subscribers$/');
		$this->assertCount(1, $activate);
		$this->assertEquals(
			[
				[
					'email_address' => 'kit@example.com',
					'state'         => 'active',
				],
			],
			reset($activate)['body']['subscribers']
		);
		$tag = $this->getRequests('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/');
		$this->assertCount(1, $tag);
		$this->assertGreaterThan(key($activate), key($tag));
	}

	/**
	 * Test that an inactive subscriber isn't tagged, and verification returns an error, when Kit
	 * refuses to activate them.
	 *
	 * @since   3.5.9
	 */
	public function testVerifiedInactiveSubscriberNotTaggedWhenActivationFails()
	{
		$this->subscriberState  = 'inactive';
		$this->activateFailures = [
			[
				'subscriber' => [
					'email_address' => 'kit@example.com',
				],
				'errors'     => [ 'Subscriber could not be activated.' ],
			],
		];
		$result                 = $this->verify('tag_' . $_ENV['CONVERTKIT_API_TAG_ID']);

		// Confirm an error was returned, and the subscriber wasn't tagged.
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertEquals('Subscriber could not be activated.', $result->get_error_message());
		$this->assertCount(0, $this->getRequests('/tags\//'));
	}

	/**
	 * Test that a subscriber who isn't inactive isn't activated, but is still tagged with the Post's Tag,
	 * once they verify their email address, so unsubscribed, bounced and complained subscribers aren't made active.
	 *
	 * @since   3.5.9
	 */
	public function testVerifiedSubscriberNotInactiveNotActivatedButTagged()
	{
		foreach ( [ 'active', 'cancelled', 'bounced', 'complained' ] as $state ) {
			$this->requests        = [];
			$this->subscriberState = $state;

			$result = $this->verify('tag_' . $_ENV['CONVERTKIT_API_TAG_ID']);

			// Confirm the subscriber wasn't activated, but was tagged.
			$this->assertEquals('signed-subscriber-id', $result, $state);
			$this->assertCount(0, $this->getRequests('/v4\/bulk\/subscribers$/'), $state);
			$this->assertCount(1, $this->getRequests('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/'), $state);
		}
	}

	/**
	 * Test that a verified inactive subscriber isn't activated when the Post is restricted by Product,
	 * as only Posts restricted by Tag create subscribers.
	 *
	 * @since   3.5.9
	 */
	public function testVerifiedInactiveSubscriberNotActivatedWhenPostRestrictedByProduct()
	{
		$this->subscriberState = 'inactive';
		$result                = $this->verify('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID']);

		// Confirm the subscriber wasn't activated.
		$this->assertEquals('signed-subscriber-id', $result);
		$this->assertCount(0, $this->getRequests('/v4\/bulk\/subscribers$/'));
	}

	/**
	 * Test that the subscriber isn't tagged when the Post is restricted by Product,
	 * even if the request specifies a Tag.
	 *
	 * @since   3.5.3
	 */
	public function testSubscriberNotTaggedWhenPostRestrictedByProduct()
	{
		$this->authenticate('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'], 'tag', 999);

		// Confirm the subscriber wasn't tagged, and the code was sent.
		$urls = array_column($this->requests, 'url');
		$this->assertCount(0, preg_grep('/tags\//', $urls));
		$this->assertStringContainsString('subscriber_authentication/send_code', end($urls));
	}

	/**
	 * Test that the subscriber isn't tagged when the Post isn't restricted e.g. the Member Content
	 * Login block, even if the request specifies a Tag.
	 *
	 * @since   3.5.3
	 */
	public function testSubscriberNotTaggedWhenPostNotRestricted()
	{
		$this->authenticate('', 'tag', 999);

		// Confirm the subscriber wasn't tagged, and the code was sent.
		$urls = array_column($this->requests, 'url');
		$this->assertCount(0, preg_grep('/tags\//', $urls));
		$this->assertStringContainsString('subscriber_authentication/send_code', end($urls));
	}

	/**
	 * Test that the subscriber is tagged with the Post's Tag once they verify their email address.
	 *
	 * @since   3.5.5
	 */
	public function testVerifiedSubscriberTaggedWithPostTag()
	{
		$result = $this->verify('tag_' . $_ENV['CONVERTKIT_API_TAG_ID']);

		// Confirm the signed subscriber ID was returned, and the subscriber tagged after verification.
		$this->assertEquals('signed-subscriber-id', $result);
		$urls = array_column($this->requests, 'url');
		$this->assertStringContainsString('subscriber_authentication/verify', $urls[0]);
		$this->assertCount(1, preg_grep('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/', $urls));
	}

	/**
	 * Test that the verified subscriber isn't tagged when the Post is restricted by Product.
	 *
	 * @since   3.5.5
	 */
	public function testVerifiedSubscriberNotTaggedWhenPostRestrictedByProduct()
	{
		$result = $this->verify('product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID']);

		// Confirm the signed subscriber ID was returned, and the subscriber wasn't tagged.
		$this->assertEquals('signed-subscriber-id', $result);
		$this->assertCount(0, preg_grep('/tags\//', array_column($this->requests, 'url')));
	}

	/**
	 * Test that the verified subscriber isn't tagged when the Post isn't restricted e.g. the Member Content
	 * Login block.
	 *
	 * @since   3.5.5
	 */
	public function testVerifiedSubscriberNotTaggedWhenPostNotRestricted()
	{
		$result = $this->verify('');

		// Confirm the signed subscriber ID was returned, and the subscriber wasn't tagged.
		$this->assertEquals('signed-subscriber-id', $result);
		$this->assertCount(0, preg_grep('/tags\//', array_column($this->requests, 'url')));
	}

	/**
	 * Test that the verified subscriber isn't tagged with the Tag of a Post that isn't public, such as
	 * a Contributor's draft, and that verification still succeeds.
	 *
	 * @since   3.5.7
	 */
	public function testVerifiedSubscriberNotTaggedWhenPostNotPublic()
	{
		foreach ( [ 'draft', 'pending', 'private', 'future', 'trash' ] as $post_status ) {
			$this->requests = [];

			$result = $this->verify('tag_' . $_ENV['CONVERTKIT_API_TAG_ID'], $post_status);

			// Confirm the signed subscriber ID was returned, and the subscriber wasn't tagged.
			$this->assertEquals('signed-subscriber-id', $result, $post_status);
			$this->assertCount(0, preg_grep('/tags\//', array_column($this->requests, 'url')), $post_status);
		}
	}

	/**
	 * Test that the verified subscriber isn't tagged with the Tag of a Post that isn't public
	 * when verifying using the REST API.
	 *
	 * @since   3.5.7
	 */
	public function testRESTVerifiedSubscriberNotTaggedWhenPostNotPublic()
	{
		$request = new \WP_REST_Request('POST', '/kit/v1/restrict-content/subscriber-verification');
		$request->set_param('convertkit_post_id', $this->createPost('tag_' . $_ENV['CONVERTKIT_API_TAG_ID'], 'draft'));
		$request->set_param('token', 'token');
		$request->set_param('subscriber_code', '123456');
		$response = rest_do_request($request);

		// Confirm verification succeeded, and the subscriber wasn't tagged.
		$this->assertTrue($response->get_data()['success']);
		$this->assertCount(0, preg_grep('/tags\//', array_column($this->requests, 'url')));
	}

	/**
	 * Test that the verified subscriber is tagged with the Post's Tag when verifying using the REST API.
	 *
	 * @since   3.5.7
	 */
	public function testRESTVerifiedSubscriberTaggedWithPostTag()
	{
		$request = new \WP_REST_Request('POST', '/kit/v1/restrict-content/subscriber-verification');
		$request->set_param('convertkit_post_id', $this->createPost('tag_' . $_ENV['CONVERTKIT_API_TAG_ID']));
		$request->set_param('token', 'token');
		$request->set_param('subscriber_code', '123456');
		$response = rest_do_request($request);

		// Confirm verification succeeded, and the subscriber was tagged.
		$this->assertTrue($response->get_data()['success']);
		$this->assertCount(1, preg_grep('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/', array_column($this->requests, 'url')));
	}

	/**
	 * Creates a Post with the given Member Content setting.
	 *
	 * @since   3.5.5
	 *
	 * @param   string $restrict_content   Post's Member Content setting.
	 * @param   string $post_status        Post status.
	 * @return  int
	 */
	private function createPost($restrict_content, $post_status = 'publish')
	{
		return static::factory()->post->create(
			[
				'post_status' => $post_status,
				'post_date'   => $post_status === 'future' ? gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS) : gmdate('Y-m-d H:i:s'),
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
	 * Verifies the subscriber's token and code for a Post with the given Member Content setting.
	 *
	 * @since   3.5.5
	 *
	 * @param   string $restrict_content   Post's Member Content setting.
	 * @param   string $post_status        Post status.
	 * @return  WP_Error|string
	 */
	private function verify($restrict_content, $post_status = 'publish')
	{
		$output_restrict_content = new \ConvertKit_Output_Restrict_Content();
		$output_restrict_content->initialize_classes();
		return $output_restrict_content->subscriber_authentication_verify($this->createPost($restrict_content, $post_status), 'token', '123456');
	}

	/**
	 * Submits the subscriber authentication request for a Post with the given Member Content setting,
	 * and the given resource type and ID in the request.
	 *
	 * @since   3.5.3
	 *
	 * @param   string $restrict_content   Post's Member Content setting.
	 * @param   string $resource_type      Resource type in the request.
	 * @param   int    $resource_id        Resource ID in the request.
	 */
	private function authenticate($restrict_content, $resource_type, $resource_id)
	{
		$post_id = $this->createPost($restrict_content);

		$_REQUEST['_wpnonce']                 = wp_create_nonce('convertkit_restrict_content_login');
		$_REQUEST['convertkit_email']         = 'kit@example.com';
		$_REQUEST['convertkit_post_id']       = (string) $post_id;
		$_REQUEST['convertkit_resource_type'] = $resource_type;
		$_REQUEST['convertkit_resource_id']   = (string) $resource_id;

		$output_restrict_content = new \ConvertKit_Output_Restrict_Content();
		$output_restrict_content->initialize_classes();
		$output_restrict_content->maybe_run_subscriber_authentication();
	}

	/**
	 * Returns the Kit API requests made whose URL matches the given pattern, keyed by the order they were made.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $pattern    Regular expression.
	 * @return  array
	 */
	private function getRequests($pattern)
	{
		return array_filter(
			$this->requests,
			function ($request) use ($pattern) {
				return preg_match($pattern, $request['url']) === 1;
			}
		);
	}

	/**
	 * Mocks Kit API requests, storing each request made and returning a response.
	 *
	 * @since   3.5.3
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

		// The subscriber, as returned by Kit.
		$subscriber = [
			'id'            => 123456,
			'email_address' => 'kit@example.com',
			'state'         => $this->subscriberState ?? 'active',
		];

		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'subscriber'    => $subscriber,
					'subscribers'   => is_null($this->subscriberState) ? [] : [ $subscriber ],
					'failures'      => $this->activateFailures,
					'token'         => 'token',
					'subscriber_id' => 'signed-subscriber-id',
					'id'            => 123456,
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

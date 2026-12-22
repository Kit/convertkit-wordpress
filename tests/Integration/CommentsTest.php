<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the comment form subscribe checkbox, and subscribing commenters when their comment is approved.
 *
 * @since   3.5.9
 */
class CommentsTest extends WPTestCase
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
	 * @since   3.5.9
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Holds the number of comments created, so each has unique content.
	 *
	 * @since   3.5.9
	 *
	 * @var     int
	 */
	private $commentCount = 0;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.5.9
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

		// Don't treat comments made in quick succession as a flood, as WordPress' flood check stops the request.
		remove_action('check_comment_flood', 'check_comment_flood_db', 10);

		// Mock Kit API requests, storing each request made.
		add_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10, 3);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.9
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);
		add_action('check_comment_flood', 'check_comment_flood_db', 10, 4);
		remove_all_filters('pre_comment_approved');
		unset($_POST[ \ConvertKit_Comments::FIELD_NAME ]);
		delete_option(\ConvertKit_Settings_Comments::SETTINGS_NAME);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the checkbox isn't output when the Comments settings don't subscribe commenters.
	 *
	 * @since   3.5.9
	 */
	public function testCheckboxNotOutputWhenDisabled()
	{
		$this->assertStringNotContainsString(\ConvertKit_Comments::FIELD_NAME, $this->getSubmitField($this->createPost()));
	}

	/**
	 * Test that the checkbox is output, unchecked, with the default label, when the Comments settings subscribe commenters.
	 *
	 * @since   3.5.9
	 */
	public function testCheckboxOutputWhenEnabled()
	{
		$this->saveSettings([ 'subscribe' => 'form:' . $_ENV['CONVERTKIT_API_FORM_ID'] ]);
		$html = $this->getSubmitField($this->createPost());

		$this->assertStringContainsString('name="' . \ConvertKit_Comments::FIELD_NAME . '"', $html);
		$this->assertStringContainsString('Subscribe to my newsletter', $html);
		$this->assertStringNotContainsString('checked', $html);
		$this->assertStringEndsWith('SUBMIT', $html);
	}

	/**
	 * Test that the checkbox uses the label, and is checked, when defined in the Comments settings.
	 *
	 * @since   3.5.9
	 */
	public function testCheckboxLabelAndCheckedByDefault()
	{
		$this->saveSettings(
			[
				'subscribe'          => 'subscribe',
				'label'              => 'Join my list <b>now</b>',
				'checked_by_default' => 'on',
			]
		);
		$html = $this->getSubmitField($this->createPost());

		$this->assertStringContainsString('Join my list &lt;b&gt;now&lt;/b&gt;', $html);
		$this->assertStringContainsString("checked='checked'", $html);
	}

	/**
	 * Test that the checkbox isn't output when the Post is set to not subscribe commenters.
	 *
	 * @since   3.5.9
	 */
	public function testCheckboxNotOutputWhenPostSetToNone()
	{
		$this->saveSettings([ 'subscribe' => 'subscribe' ]);

		foreach ( [ '0', '' ] as $setting ) {
			$this->assertStringNotContainsString(\ConvertKit_Comments::FIELD_NAME, $this->getSubmitField($this->createPost($setting)), $setting);
		}
	}

	/**
	 * Test that the checkbox is output when the Post subscribes commenters, even though the Comments settings don't.
	 *
	 * @since   3.5.9
	 */
	public function testCheckboxOutputWhenPostOverridesSettings()
	{
		$this->assertStringContainsString(\ConvertKit_Comments::FIELD_NAME, $this->getSubmitField($this->createPost('tag:' . $_ENV['CONVERTKIT_API_TAG_ID'])));
	}

	/**
	 * Test that a commenter who checks the checkbox is subscribed to the form when their comment is approved
	 * on posting, created as inactive so the form's double opt-in setting is honored.
	 *
	 * @since   3.5.9
	 */
	public function testSubscribedToFormWhenApprovedCommentPosted()
	{
		$this->saveSettings([ 'subscribe' => 'form:' . $_ENV['CONVERTKIT_API_FORM_ID'] ]);
		$comment_id = $this->postComment($this->createPost(), 1);

		$create = $this->getRequests('/v4\/subscribers$/');
		$this->assertCount(1, $create);
		$this->assertEquals('commenter@example.com', reset($create)['body']['email_address']);
		$this->assertEquals('Jane', reset($create)['body']['first_name']);
		$this->assertEquals('inactive', reset($create)['body']['state']);
		$this->assertCount(1, $this->getRequests('/forms\/' . $_ENV['CONVERTKIT_API_FORM_ID'] . '\/subscribers\/123456$/'));
		$this->assertEmpty(get_comment_meta($comment_id, \ConvertKit_Comments::META_KEY, true));
	}

	/**
	 * Test that a commenter is tagged, or added to a sequence, depending on the setting.
	 *
	 * @since   3.5.9
	 */
	public function testSubscribedToTagAndSequence()
	{
		$resources = [
			'tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] => '/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/',
			'sequence:' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] => '/sequences\/' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] . '\/subscribers\/123456$/',
		];

		foreach ( $resources as $setting => $pattern ) {
			$this->requests = [];
			$this->saveSettings([ 'subscribe' => $setting ]);
			$this->postComment($this->createPost(), 1);

			$this->assertCount(1, $this->getRequests('/v4\/subscribers$/'), $setting);
			$this->assertCount(1, $this->getRequests($pattern), $setting);
		}
	}

	/**
	 * Test that a commenter is only created as a subscriber, without a resource, when the setting is Subscribe.
	 *
	 * @since   3.5.9
	 */
	public function testSubscribedWithoutResource()
	{
		$this->saveSettings([ 'subscribe' => 'subscribe' ]);
		$this->postComment($this->createPost(), 1);

		$this->assertCount(1, $this->requests);
		$this->assertCount(1, $this->getRequests('/v4\/subscribers$/'));
		$this->assertArrayNotHasKey('state', reset($this->requests)['body']);
	}

	/**
	 * Test that a commenter isn't subscribed until their comment is approved, and is then subscribed once.
	 *
	 * @since   3.5.9
	 */
	public function testSubscribedOnceWhenPendingCommentApproved()
	{
		$this->saveSettings([ 'subscribe' => 'tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] ]);
		$comment_id = $this->postComment($this->createPost(), 0);

		// Confirm the commenter wasn't subscribed while the comment is pending.
		$this->assertCount(0, $this->requests);

		// Approve, unapprove and approve the comment again.
		wp_set_comment_status($comment_id, 'approve');
		wp_set_comment_status($comment_id, 'hold');
		wp_set_comment_status($comment_id, 'approve');

		// Confirm the commenter was subscribed once.
		$this->assertCount(1, $this->getRequests('/v4\/subscribers$/'));
		$this->assertCount(1, $this->getRequests('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/'));
	}

	/**
	 * Test that a commenter isn't subscribed when their comment is marked as spam.
	 *
	 * @since   3.5.9
	 */
	public function testNotSubscribedWhenSpam()
	{
		$this->saveSettings([ 'subscribe' => 'subscribe' ]);
		$comment_id = $this->postComment($this->createPost(), 'spam');

		$this->assertCount(0, $this->requests);
		$this->assertEquals('spam', wp_get_comment_status($comment_id));
	}

	/**
	 * Test that a commenter isn't subscribed when they don't check the checkbox.
	 *
	 * @since   3.5.9
	 */
	public function testNotSubscribedWhenCheckboxNotChecked()
	{
		$this->saveSettings([ 'subscribe' => 'subscribe' ]);
		$comment_id = $this->postComment($this->createPost(), 1, false);

		$this->assertCount(0, $this->requests);
		$this->assertEmpty(get_comment_meta($comment_id, \ConvertKit_Comments::META_KEY, true));
	}

	/**
	 * Test that a commenter isn't subscribed when the Post is set to not subscribe commenters,
	 * even if the checkbox is submitted.
	 *
	 * @since   3.5.9
	 */
	public function testNotSubscribedWhenPostSetToNone()
	{
		$this->saveSettings([ 'subscribe' => 'subscribe' ]);
		$this->postComment($this->createPost('0'), 1);

		$this->assertCount(0, $this->requests);
	}

	/**
	 * Test that the Post's setting is used to subscribe the commenter, instead of the Comments settings.
	 *
	 * @since   3.5.9
	 */
	public function testSubscribedUsingPostSetting()
	{
		$this->saveSettings([ 'subscribe' => 'form:' . $_ENV['CONVERTKIT_API_FORM_ID'] ]);
		$this->postComment($this->createPost('tag:' . $_ENV['CONVERTKIT_API_TAG_ID']), 1);

		$this->assertCount(0, $this->getRequests('/forms\//'));
		$this->assertCount(1, $this->getRequests('/tags\/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '\/subscribers\/123456$/'));
	}

	/**
	 * Test that the Comments settings only save permitted subscribe values, and fall back to the default label.
	 *
	 * @since   3.5.9
	 */
	public function testSettingsSanitized()
	{
		// Load the WordPress Settings API, which the settings section uses.
		require_once ABSPATH . 'wp-admin/includes/template.php';

		$section  = new \ConvertKit_Admin_Section_Comments();
		$settings = $section->sanitize_settings(
			[
				'subscribe'          => 'product:123',
				'label'              => '',
				'checked_by_default' => 'yes',
			]
		);

		$this->assertSame('', $settings['subscribe']);
		$this->assertSame('Subscribe to my newsletter', $settings['label']);
		$this->assertSame('', $settings['checked_by_default']);
	}

	/**
	 * Saves the given Comments settings.
	 *
	 * @since   3.5.9
	 *
	 * @param   array $settings   Settings.
	 */
	private function saveSettings($settings)
	{
		update_option(\ConvertKit_Settings_Comments::SETTINGS_NAME, $settings);
	}

	/**
	 * Creates a Post with the given comments setting.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $comments   Post's comments setting.
	 * @return  int
	 */
	private function createPost($comments = '-1')
	{
		return static::factory()->post->create(
			[
				'comment_status' => 'open',
				'meta_input'     => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => '0',
						'comments'         => $comments,
					],
				],
			]
		);
	}

	/**
	 * Returns the comment form's submit field for the given Post, with the checkbox if output.
	 *
	 * @since   3.5.9
	 *
	 * @param   int $post_id    Post ID.
	 * @return  string
	 */
	private function getSubmitField($post_id)
	{
		// Load the Post, so get_the_ID() returns its ID.
		$this->go_to(get_permalink($post_id));

		return apply_filters('comment_form_submit_field', 'SUBMIT', []);
	}

	/**
	 * Posts a comment on the given Post, with the given approval status.
	 *
	 * @since   3.5.9
	 *
	 * @param   int        $post_id    Post ID.
	 * @param   int|string $approved   Approval status (1, 0 or 'spam').
	 * @param   bool       $checked    Whether the commenter checked the checkbox.
	 * @return  int
	 */
	private function postComment($post_id, $approved, $checked = true)
	{
		if ( $checked ) {
			$_POST[ \ConvertKit_Comments::FIELD_NAME ] = '1';
		} else {
			unset($_POST[ \ConvertKit_Comments::FIELD_NAME ]);
		}

		remove_all_filters('pre_comment_approved');
		add_filter(
			'pre_comment_approved',
			function () use ($approved) {
				return $approved;
			}
		);

		++$this->commentCount;

		return wp_new_comment(
			[
				'comment_post_ID'      => $post_id,
				'comment_author'       => 'Jane Commenter',
				'comment_author_email' => 'commenter@example.com',
				'comment_author_url'   => '',
				'comment_content'      => 'Comment ' . $this->commentCount,
				'comment_type'         => 'comment',
				'comment_parent'       => 0,
				'user_id'              => 0,
			]
		);
	}

	/**
	 * Returns the Kit API requests made whose URL matches the given pattern.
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
	 * @since   3.5.9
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
					'subscriber' => [
						'id' => 123456,
					],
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

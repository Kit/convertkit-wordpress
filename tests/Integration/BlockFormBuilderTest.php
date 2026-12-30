<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for the Form Builder block's subscribe functionality, mocking Kit API requests.
 *
 * @since   3.4.5
 */
class BlockFormBuilderTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Holds the Form Builder block class.
	 *
	 * @since   3.4.5
	 *
	 * @var     ConvertKit_Block_Form_Builder
	 */
	private $block;

	/**
	 * Holds the Kit API requests made.
	 *
	 * @since   3.4.5
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Holds the Kit API endpoints that should return an error.
	 *
	 * @since   3.4.5
	 *
	 * @var     array
	 */
	private $errorEndpoints = [];

	/**
	 * Holds the URL the block redirected to.
	 *
	 * @since   3.5.3
	 *
	 * @var     string
	 */
	private $redirect = '';

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.4.5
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

		// Define Forms as if the Forms resource class populated them from the API.
		update_option(
			'convertkit_forms',
			[
				$_ENV['CONVERTKIT_API_FORM_ID'] => [
					'id'     => $_ENV['CONVERTKIT_API_FORM_ID'],
					'name'   => $_ENV['CONVERTKIT_API_FORM_NAME'],
					'format' => 'inline',
				],
			]
		);
		update_option('convertkit_forms_last_queried', time());

		// Mock Kit API requests, storing each request made.
		add_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10, 3);

		// Throw an exception on redirect, as the block exits after redirecting.
		add_filter('wp_redirect', array( $this, 'throwOnRedirect' ));

		// Initialize the class we want to test.
		$this->block = new \ConvertKit_Block_Form_Builder();
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.4.5
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockKitAPIRequest' ), 10);
		remove_filter('wp_redirect', array( $this, 'throwOnRedirect' ));
		unset($_REQUEST['_wpnonce'], $_REQUEST['convertkit'], $_COOKIE['ck_subscriber_id'], $_COOKIE['ck_subscriber_id_signature']);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the subscriber is created as inactive when a Form is specified,
	 * so the Form's double optin setting is honored.
	 *
	 * @since   3.4.5
	 */
	public function testSubscriberInactiveWhenFormSpecified()
	{
		$this->submit(form_id: $_ENV['CONVERTKIT_API_FORM_ID']);

		// Confirm the subscriber was created as inactive, and added to the Form.
		$this->assertEquals('inactive', $this->requests[0]['body']['state']);
		$this->assertStringContainsString('forms/' . $_ENV['CONVERTKIT_API_FORM_ID'] . '/subscribers/123456', $this->requests[1]['url']);
	}

	/**
	 * Test that the subscriber is created as active when only a Tag is specified.
	 *
	 * @since   3.4.5
	 */
	public function testSubscriberActiveWhenTagSpecified()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID']);

		// Confirm the subscriber was created as active, and tagged.
		$this->assertCount(2, $this->requests);
		$this->assertEquals('active', $this->requests[0]['body']['state']);
		$this->assertStringContainsString('tags/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '/subscribers/123456', $this->requests[1]['url']);
	}

	/**
	 * Test that the subscriber is created as active when only a Sequence is specified.
	 *
	 * @since   3.4.5
	 */
	public function testSubscriberActiveWhenSequenceSpecified()
	{
		$this->submit(sequence_id: $_ENV['CONVERTKIT_API_SEQUENCE_ID']);

		// Confirm the subscriber was created as active, and added to the Sequence.
		$this->assertCount(2, $this->requests);
		$this->assertEquals('active', $this->requests[0]['body']['state']);
		$this->assertStringContainsString('sequences/' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] . '/subscribers/123456', $this->requests[1]['url']);
	}

	/**
	 * Test that the subscriber is still tagged and added to the Sequence when adding
	 * the subscriber to the Form fails.
	 *
	 * @since   3.4.5
	 */
	public function testTagAndSequenceWhenAddingSubscriberToFormFails()
	{
		// Return an error when adding the subscriber to the Form.
		$this->errorEndpoints = [ 'forms/' . $_ENV['CONVERTKIT_API_FORM_ID'] . '/subscribers/123456' ];

		$this->submit(
			form_id: $_ENV['CONVERTKIT_API_FORM_ID'],
			tag_id: $_ENV['CONVERTKIT_API_TAG_ID'],
			sequence_id: $_ENV['CONVERTKIT_API_SEQUENCE_ID']
		);

		// Confirm the subscriber was tagged and added to the Sequence.
		$this->assertCount(4, $this->requests);
		$this->assertStringContainsString('tags/' . $_ENV['CONVERTKIT_API_TAG_ID'] . '/subscribers/123456', $this->requests[2]['url']);
		$this->assertStringContainsString('sequences/' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] . '/subscribers/123456', $this->requests[3]['url']);
	}

	/**
	 * Test that the subscriber is created and the entry stored when the Name field
	 * was removed from the form.
	 *
	 * @since   3.4.5
	 */
	public function testSubscribeWhenNameFieldRemoved()
	{
		// Count existing entries, as earlier tests' entries can persist in the database.
		$entries = new \ConvertKit_Form_Entries();
		$total   = $entries->total();

		$this->submit(form_id: $_ENV['CONVERTKIT_API_FORM_ID'], include_name: false);

		// Confirm the subscriber was created without a first name.
		$this->assertArrayNotHasKey('first_name', $this->requests[0]['body']);

		// Confirm the entry was stored.
		$this->assertEquals($total + 1, $entries->total());
	}

	/**
	 * Test that the Email field is always required, even if the block's required
	 * attribute is false.
	 *
	 * @since   3.4.5
	 */
	public function testEmailFieldAlwaysRequired()
	{
		$field = new \ConvertKit_Block_Form_Builder_Field_Email();
		$this->assertStringContainsString(' required', $field->render([ 'required' => false ]));
	}

	/**
	 * Test that subscribing doesn't store the subscriber ID in a signed cookie, as the email
	 * address hasn't been verified, and anyone could submit another subscriber's email address.
	 *
	 * @since   3.5.3
	 */
	public function testSubscriberIDNotStoredInCookie()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID']);

		// Confirm no signed subscriber ID was stored.
		$this->assertArrayNotHasKey('ck_subscriber_id_signature', $_COOKIE);

		// Confirm the visitor isn't identified as the subscriber.
		$subscriber = new \ConvertKit_Subscriber();
		$this->assertFalse($subscriber->get_subscriber_id());
	}

	/**
	 * Test that subscribing redirects to the current page with the submitted block's index,
	 * so the subscribed message is displayed.
	 *
	 * @since   3.5.3
	 */
	public function testRedirectIncludesSubscribedBlockIndex()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], block_index: 2);

		$this->assertStringContainsString('convertkit_form_builder_subscribed=2', $this->redirect);
		$this->assertStringNotContainsString( (string) 123456, $this->redirect);
	}

	/**
	 * Test that square brackets in the request URI are encoded in the redirect URL.
	 *
	 * @since   3.5.9
	 */
	public function testRedirectEncodesSquareBrackets()
	{
		$request_uri            = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI'] = $this->getShortcodeRequestURI();

		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID']);

		$_SERVER['REQUEST_URI'] = $request_uri;

		$this->assertStringContainsString('convertkit_form_builder_subscribed=', $this->redirect);
		$this->assertStringNotContainsString('[', $this->redirect);
		$this->assertStringNotContainsString(']', $this->redirect);
	}

	/**
	 * Test that a shortcode in the request URI isn't run when the form's action URL is output
	 * and the content is passed through do_shortcode().
	 *
	 * @since   3.5.9
	 */
	public function testShortcodeInRequestURINotRun()
	{
		$ran = false;
		add_shortcode(
			'kit_test_shortcode',
			function () use ( &$ran ) {
				$ran = true;
				return '';
			}
		);

		$request_uri            = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI'] = $this->getShortcodeRequestURI();

		$html = $this->callBlockMethod(
			'add_form_to_block_content',
			[
				'<div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]"></div>',
				$this->getFormAtts(),
				0,
			]
		);
		do_shortcode($html);

		$_SERVER['REQUEST_URI'] = $request_uri;
		remove_shortcode('kit_test_shortcode');

		// Confirm the square brackets are encoded in the form's action URL, and the shortcode didn't run.
		$parser = new \ConvertKit_HTML_Parser( $html );
		$action = $parser->xpath->query('//form')->item(0)->getAttribute('action');
		$this->assertStringNotContainsString('[', $action);
		$this->assertStringNotContainsString(']', $action);
		$this->assertFalse($ran);
	}

	/**
	 * Test that the redirect after subscribing stays on the site when the request URI would make
	 * it a URL for another host, and keeps the path and query arguments of a normal request URI.
	 *
	 * @since   3.5.9
	 */
	public function testRedirectStaysOnSite()
	{
		$request_uri = $_SERVER['REQUEST_URI'] ?? null;

		// Use a different email address for each submission, so the per email rate limit isn't reached.
		foreach ( [ '//evil.example/', '/$/evil.example/', '/%0a/evil.example/', '/\\/evil.example/', "/'/evil.example/" ] as $index => $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'email' => 'kit' . $index . '@example.com' ]);

			// Confirm the redirect is relative, or for the site's host.
			$host = wp_parse_url( $this->redirect, PHP_URL_HOST );
			$this->assertStringStartsNotWith('//', $this->redirect, 'Request URI: ' . $uri);
			$this->assertTrue( ! $host || $host === wp_parse_url( home_url(), PHP_URL_HOST ), 'Request URI: ' . $uri );
		}

		// Confirm a normal request URI's path and query arguments are kept.
		$_SERVER['REQUEST_URI'] = '/join/?utm_source=x';
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'email' => 'kit-join@example.com' ]);

		$_SERVER['REQUEST_URI'] = $request_uri;

		$this->assertStringStartsWith('/join/?utm_source=x', $this->redirect);
	}

	/**
	 * Test that the form's action URL doesn't start with // when the request URI does.
	 *
	 * @since   3.5.9
	 */
	public function testFormActionStaysOnSite()
	{
		$request_uri            = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI'] = '//evil.example/';

		$html = $this->callBlockMethod(
			'add_form_to_block_content',
			[
				'<div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]"></div>',
				$this->getFormAtts(),
				0,
			]
		);

		$_SERVER['REQUEST_URI'] = $request_uri;

		$parser = new \ConvertKit_HTML_Parser( $html );
		$this->assertEquals( '/evil.example/', $parser->xpath->query('//form')->item(0)->getAttribute('action') );
	}

	/**
	 * Returns the block's default attributes, subscribing to a Tag.
	 *
	 * @since   3.5.9
	 *
	 * @return  array
	 */
	private function getFormAtts()
	{
		return array_merge(
			$this->block->get_default_values(),
			[
				'tag_id' => (int) $_ENV['CONVERTKIT_API_TAG_ID'],
			]
		);
	}

	/**
	 * Returns a request URI containing a shortcode, with a second // in the query string so
	 * esc_url() doesn't encode its square brackets.
	 *
	 * @since   3.5.9
	 *
	 * @return  string
	 */
	private function getShortcodeRequestURI()
	{
		return '/?p=1&x%5Bhttp%3A%2F%2Fexample.com%5D=1&foo%5B%5Bkit_test_shortcode%253D1%C2%A0a%253Db%5D=1&y%5D=1';
	}

	/**
	 * Test that the subscribed message is only displayed on the submitted block after redirecting.
	 *
	 * @since   3.5.3
	 */
	public function testSubscribedMessageDisplayedOnSubmittedBlock()
	{
		$content = '<div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]" /></div>';

		$_GET['convertkit_form_builder_subscribed'] = '2';
		$first                                      = $this->block->render([], $content);
		$second                                     = $this->block->render([], $content);
		unset($_GET['convertkit_form_builder_subscribed']);

		$this->assertStringNotContainsString('convertkit-form-builder-subscribed-message', $first);
		$this->assertStringContainsString('convertkit-form-builder-subscribed-message', $second);
	}

	/**
	 * Test that the form is hidden after redirecting when the block is configured to not display the form if subscribed.
	 *
	 * @since   3.5.3
	 */
	public function testFormHiddenAfterSubscribingWhenDisplayFormIfSubscribedDisabled()
	{
		$content = '<div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]" /></div>';

		$_GET['convertkit_form_builder_subscribed'] = '1';
		$html                                       = $this->block->render(
			[
				'display_form_if_subscribed' => false,
				'text_if_subscribed'         => 'Welcome to the newsletter!',
			],
			$content
		);
		unset($_GET['convertkit_form_builder_subscribed']);

		$this->assertStringContainsString('Welcome to the newsletter!', $html);
		$this->assertStringNotContainsString('name="convertkit[email]"', $html);
	}

	/**
	 * Test that the subscriber isn't created when the Tag, Form, Sequence or other block settings
	 * are changed in the request, as they don't match the block's signature.
	 *
	 * @since   3.5.3
	 */
	public function testSubscriberNotCreatedWhenBlockSettingsChanged()
	{
		$changes = [
			'form_id'           => '999',
			'tag_id'            => '999',
			'sequence_id'       => '999',
			'store_entries'     => '0',
			'redirect'          => 'https://example.com',
			'post_id'           => '999',
			'custom_field_keys' => 'last_name,secret',
		];

		foreach ( $changes as $key => $value ) {
			$this->requests = [];
			$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ $key => $value ], expect_redirect: false);

			// Confirm no requests were made to Kit, and the error is displayed.
			$this->assertCount(0, $this->requests, $key);
			$this->assertInstanceOf(\WP_Error::class, $this->block->error, $key);
			$this->assertEquals('convertkit_block_form_builder_invalid_signature', $this->block->error->get_error_code(), $key);
		}
	}

	/**
	 * Test that the subscriber isn't created when the signature is missing, such as a cached page
	 * from an older version of the Plugin.
	 *
	 * @since   3.5.3
	 */
	public function testSubscriberNotCreatedWhenSignatureMissing()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'signature' => null ], expect_redirect: false);

		$this->assertCount(0, $this->requests);
		$this->assertEquals('convertkit_block_form_builder_invalid_signature', $this->block->error->get_error_code());
	}

	/**
	 * Test that only custom fields included in the block are sent to Kit.
	 *
	 * @since   3.5.3
	 */
	public function testOnlyBlockCustomFieldsSubscribed()
	{
		$this->submit(
			tag_id: $_ENV['CONVERTKIT_API_TAG_ID'],
			changes: [
				'custom_fields' => [
					'last_name' => 'Last',
					'secret'    => 'Changed',
				],
			]
		);

		// Confirm only the block's custom field was sent when creating the subscriber.
		$this->assertEquals([ 'last_name' => 'Last' ], $this->requests[0]['body']['fields']);
	}

	/**
	 * Test that the signature matches when the block's redirect URL includes a query string.
	 *
	 * @since   3.5.3
	 */
	public function testSubscribeWithRedirectURL()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], redirect: 'https://example.com/thanks/?a=1&b=2');

		$this->assertStringStartsWith('https://example.com/thanks/', $this->redirect);
	}

	/**
	 * Test that the subscriber isn't created, tagged or redirected when the block was displayed on a
	 * Post that isn't published, such as a Contributor previewing their draft.
	 *
	 * @since   3.5.5
	 */
	public function testSubmissionRejectedForNonPublicPost()
	{
		foreach ( [ 'draft', 'pending', 'private', 'future' ] as $status ) {
			$this->requests = [];
			$this->redirect = '';

			// Render the block as a Contributor previewing their Post, then submit it as a logged out visitor.
			$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], redirect: 'https://example.com', expect_redirect: false, post_status: $status, author_role: 'contributor');

			// Confirm no requests were made to Kit, no redirect occurred, and the error is displayed.
			$this->assertCount(0, $this->requests, $status);
			$this->assertEquals('', $this->redirect, $status);
			$this->assertInstanceOf(\WP_Error::class, $this->block->error, $status);
			$this->assertEquals('convertkit_block_form_builder_invalid_signature', $this->block->error->get_error_code(), $status);
		}
	}

	/**
	 * Test that a user who can edit a draft Post can submit the block when previewing it.
	 *
	 * @since   3.5.5
	 */
	public function testSubmissionPermittedForDraftPostWhenUserCanEdit()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], post_status: 'draft', author_role: 'contributor', submit_as_author: true);

		$this->assertNotEmpty($this->requests);
	}

	/**
	 * Test that a published Post's block can be submitted by a logged out visitor.
	 *
	 * @since   3.5.5
	 */
	public function testSubmissionPermittedForPublishedPost()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], author_role: 'contributor');

		$this->assertNotEmpty($this->requests);
	}

	/**
	 * Test that a block displayed outside of a Post, such as a block theme's template, can be submitted.
	 *
	 * @since   3.5.5
	 */
	public function testSubmissionPermittedWhenNoPost()
	{
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], post_status: false);

		$this->assertNotEmpty($this->requests);
	}

	/**
	 * Test that submissions are refused without a request to Kit once too many have been made
	 * for an email address, regardless of case or whitespace.
	 *
	 * @since   3.5.6
	 */
	public function testSubmissionsLimitedPerEmail()
	{
		// Submit 5 times, each of which should subscribe.
		foreach ( [ 'kit@example.com', 'KIT@example.com', ' kit@example.com ', 'Kit@Example.com', 'kit@example.com' ] as $email ) {
			$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'email' => $email ]);
		}

		// Confirm the 6th submission is refused without a request to Kit or a redirect.
		$this->requests = [];
		$this->redirect = '';
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], expect_redirect: false);
		$this->assertCount(0, $this->requests);
		$this->assertEquals('', $this->redirect);
		$this->assertEquals('convertkit_block_form_builder_rate_limited', $this->block->error->get_error_code());
		$this->assertEquals('Too many requests have been made for this email address. Please try again in 15 minutes.', $this->block->error->get_error_message());

		// Confirm a different email address is not affected.
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'email' => 'other@example.com' ]);
		$this->assertNotEmpty($this->requests);
	}

	/**
	 * Test that submissions failing validation, such as an invalid signature, don't count towards the limit.
	 *
	 * @since   3.5.6
	 */
	public function testInvalidSubmissionsNotLimited()
	{
		for ( $i = 0; $i < 6; $i++ ) {
			$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], changes: [ 'signature' => null ], expect_redirect: false);
		}

		$this->assertEquals(0, ( new \ConvertKit_Rate_Limit('form_builder', 'kit@example.com', 5, HOUR_IN_SECONDS) )->attempts());
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID']);
	}

	/**
	 * Test that the convertkit_block_form_builder_rate_limits filter changes the limit.
	 *
	 * @since   3.5.6
	 */
	public function testRateLimitsFilter()
	{
		add_filter(
			'convertkit_block_form_builder_rate_limits',
			function ( $limits ) {
				$limits['submissions_per_email'] = 1;
				return $limits;
			}
		);

		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID']);
		$this->submit(tag_id: $_ENV['CONVERTKIT_API_TAG_ID'], expect_redirect: false);
		$this->assertEquals('convertkit_block_form_builder_rate_limited', $this->block->error->get_error_code());
	}

	/**
	 * Test that the block's inner HTML attributes aren't changed when rendered and passed through the_content,
	 * so a Contributor can't use attribute values that DOMDocument doesn't escape to add attributes.
	 *
	 * @since   3.5.7
	 */
	public function testInnerHTMLAttributesNotMutated()
	{
		$html = apply_filters(
			'the_content',
			'<!-- wp:convertkit/form-builder --><div class="wp-block-convertkit-form-builder"><!-- wp:paragraph --><p>Newsletter: <abbr title="&amp;{&gt;}">Sign</abbr><abbr title=" autofocus tabindex=1 onfocus=alert(1) x">up</abbr></p><!-- /wp:paragraph --></div><!-- /wp:convertkit/form-builder -->'
		);

		// Confirm the form was rendered, both abbr elements are output, and no onfocus attribute exists.
		$parser = new \ConvertKit_HTML_Parser( $html );
		$this->assertEquals( 1, $parser->xpath->query('//form')->length );
		$this->assertEquals( 2, $parser->xpath->query('//abbr')->length );
		$this->assertEquals( 0, $parser->xpath->query('//*[@onfocus]')->length );
	}

	/**
	 * Test that the form is output within the block container, with the error notice and subscribed message
	 * first, suffixed IDs and labels, the email field's error attributes, and the hidden fields.
	 *
	 * @since   3.5.7
	 */
	public function testFormOutput()
	{
		$content = '<div class="wp-block-convertkit-form-builder"><label for="kit-form-builder-email">Email</label><input type="email" id="kit-form-builder-email" name="convertkit[email]"><input type="text" name="convertkit[custom_fields][last_name]"></div>';
		$atts    = [
			'form_id'            => 0,
			'tag_id'             => (int) $_ENV['CONVERTKIT_API_TAG_ID'],
			'sequence_id'        => 0,
			'store_entries'      => true,
			'redirect'           => 'https://example.com/?a=1&b=2',
			'text_if_subscribed' => 'Thanks',
		];

		// Render as the second block, with an invalid email error.
		$this->block->render_count = 2;
		$this->block->error        = new \WP_Error('convertkit_block_form_builder_invalid_email', 'Please enter a valid email address.');

		$parser = new \ConvertKit_HTML_Parser( $this->callBlockMethod('add_form_to_block_content', [ $content, $atts, 0, true ]) );

		// Confirm the form is within the container, with the notice and subscribed message first.
		$this->assertEquals( 1, $parser->xpath->query('//div[contains(@class, "wp-block-convertkit-form-builder")]/form[@method="post"]')->length );
		$this->assertEquals( 'convertkit-form-builder-error-2', $parser->xpath->query('//form/div[1]')->item(0)->getAttribute('id') );
		$this->assertEquals( 'convertkit-form-builder-subscribed-message', $parser->xpath->query('//form/div[2]')->item(0)->getAttribute('class') );

		// Confirm IDs and labels are suffixed, and the email field is focused with the error described.
		$this->assertEquals( 'kit-form-builder-email-2', $parser->xpath->query('//label')->item(0)->getAttribute('for') );
		$email = $parser->xpath->query('//input[@name="convertkit[email]"]')->item(0);
		$this->assertEquals( 'kit-form-builder-email-2', $email->getAttribute('id') );
		$this->assertEquals( 'true', $email->getAttribute('aria-invalid') );
		$this->assertEquals( 'convertkit-form-builder-error-2', $email->getAttribute('aria-describedby') );
		$this->assertTrue( $email->hasAttribute('autofocus') );

		// Confirm the hidden fields, with the redirect URL as signed and the custom field keys.
		$fields = [];
		foreach ( $parser->xpath->query('//input[@type="hidden"]') as $input ) {
			$fields[ $input->getAttribute('name') ] = $input->getAttribute('value');
		}
		$this->assertEquals( esc_url('https://example.com/?a=1&b=2'), $fields['convertkit[redirect]'] );
		$this->assertEquals( 'last_name', $fields['convertkit[custom_field_keys]'] );
		$this->assertArrayHasKey( 'convertkit[signature]', $fields );
	}

	/**
	 * Test that a raw > in the block container's attribute doesn't change where the form is output.
	 *
	 * @since   3.5.7
	 */
	public function testContainerAttributeWithGreaterThan()
	{
		$html = $this->block->render(
			[],
			'<div class="wp-block-convertkit-form-builder" title="a>b"><p>Newsletter: <abbr title="&amp;{&gt;}">Sign</abbr><abbr title=" autofocus onfocus=alert(1) x">up</abbr></p><input type="email" name="convertkit[email]"></div>'
		);

		$parser    = new \ConvertKit_HTML_Parser( wptexturize( $html ) );
		$container = $parser->xpath->query('//div[contains(@class, "wp-block-convertkit-form-builder")]')->item(0);
		$this->assertEquals( 'a>b', $container->getAttribute('title') );
		$this->assertEquals( 1, $parser->xpath->query('//div[contains(@class, "wp-block-convertkit-form-builder")]/form//input[@name="convertkit[email]"]')->length );
		$this->assertEquals( 2, $parser->xpath->query('//abbr')->length );
		$this->assertEquals( 0, $parser->xpath->query('//*[@onfocus]')->length );
	}

	/**
	 * Test that the content is returned unchanged when the block container isn't the first element.
	 *
	 * @since   3.5.7
	 */
	public function testContentUnchangedWhenContainerNotFirstElement()
	{
		$content = '<p>Before</p><div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]"></div>';

		$this->assertEquals( $content, $this->block->render([], $content) );
	}

	/**
	 * Test that the submit button link is changed to a submit button, with no spam protection.
	 *
	 * @since   3.5.7
	 */
	public function testSubmitButtonWithoutSpamProtection()
	{
		$html = $this->block->render_form_button( $this->getButtonHTML(), $this->getButtonBlock() );

		$this->assertEquals( '<div class="wp-block-button convertkit-form-builder-submit-button"><button type="submit" class="wp-block-button__link wp-element-button">Subscribe</button></div>', $html );
	}

	/**
	 * Test that reCAPTCHA's attributes are added to the submit button.
	 *
	 * @since   3.5.7
	 */
	public function testSubmitButtonWithRecaptcha()
	{
		$this->saveSpamProtectionSettings(
			[
				'spam_protection_provider' => 'recaptcha',
				'recaptcha_site_key'       => 'site-key',
				'recaptcha_secret_key'     => 'secret-key',
			]
		);

		$parser = new \ConvertKit_HTML_Parser( $this->block->render_form_button( $this->getButtonHTML(), $this->getButtonBlock() ) );
		$button = $parser->xpath->query('//button[@type="submit"]')->item(0);
		$this->assertEquals( 'wp-block-button__link wp-element-button g-recaptcha', $button->getAttribute('class') );
		$this->assertEquals( 'site-key', $button->getAttribute('data-sitekey') );
		$this->assertEquals( 'convertKitRecaptchaFormSubmit', $button->getAttribute('data-callback') );
		$this->assertEquals( 'convertkit_form_builder', $button->getAttribute('data-action') );
	}

	/**
	 * Test that the Cloudflare Turnstile widget is output immediately before the submit button.
	 *
	 * @since   3.5.7
	 */
	public function testSubmitButtonWithCloudflareTurnstile()
	{
		$this->saveSpamProtectionSettings(
			[
				'spam_protection_provider'        => 'cloudflare_turnstile',
				'cloudflare_turnstile_site_key'   => 'site-key',
				'cloudflare_turnstile_secret_key' => 'secret-key',
			]
		);

		$html = $this->block->render_form_button( $this->getButtonHTML(), $this->getButtonBlock() );
		$this->assertStringContainsString( '<div class="cf-turnstile" data-sitekey="site-key" data-appearance="interaction-only" data-execution="execute" data-callback="convertKitTurnstileFormSubmit"></div><button type="submit"', $html );
	}

	/**
	 * Test that the submit button's inner HTML attributes aren't changed when spam protection is active
	 * and the content is passed through wptexturize.
	 *
	 * @since   3.5.7
	 */
	public function testSubmitButtonInnerHTMLAttributesNotMutated()
	{
		$this->saveSpamProtectionSettings(
			[
				'spam_protection_provider'        => 'cloudflare_turnstile',
				'cloudflare_turnstile_site_key'   => 'site-key',
				'cloudflare_turnstile_secret_key' => 'secret-key',
			]
		);

		$html = $this->block->render_form_button(
			'<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link"><abbr title="&amp;{&gt;}">Sign</abbr><abbr title=" autofocus onfocus=alert(1) x">up</abbr></a></div>',
			$this->getButtonBlock()
		);

		$parser = new \ConvertKit_HTML_Parser( wptexturize( $html ) );
		$this->assertEquals( 2, $parser->xpath->query('//button/abbr')->length );
		$this->assertEquals( 0, $parser->xpath->query('//*[@onfocus]')->length );
	}

	/**
	 * Returns the submit button block's HTML.
	 *
	 * @since   3.5.7
	 *
	 * @return  string
	 */
	private function getButtonHTML()
	{
		return '<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link wp-element-button">Subscribe</a></div>';
	}

	/**
	 * Returns the submit button block.
	 *
	 * @since   3.5.7
	 *
	 * @return  array
	 */
	private function getButtonBlock()
	{
		return [
			'blockName' => 'core/button',
			'attrs'     => [
				'className' => 'convertkit-form-builder-submit-button',
			],
		];
	}

	/**
	 * Saves the given spam protection settings to the Plugin's settings.
	 *
	 * @since   3.5.7
	 *
	 * @param   array $settings   Settings.
	 */
	private function saveSpamProtectionSettings($settings)
	{
		$plugin_settings = new \ConvertKit_Settings();
		$plugin_settings->save($settings);
	}

	/**
	 * Calls a private method on the block class.
	 *
	 * @since   3.5.7
	 *
	 * @param   string $name   Method name.
	 * @param   array  $args   Arguments.
	 * @return  mixed
	 */
	private function callBlockMethod($name, $args)
	{
		$method = new \ReflectionMethod(\ConvertKit_Block_Form_Builder::class, $name);
		$method->setAccessible(true);
		return $method->invokeArgs($this->block, $args);
	}

	/**
	 * Test that the block's settings aren't signed when a Contributor previews their draft, even when the block
	 * is rendered for a published Post (e.g. within a Query Loop), so the settings can't be submitted.
	 *
	 * @since   3.5.7
	 */
	public function testSettingsNotSignedInContributorDraftPreview()
	{
		$published_id   = static::factory()->post->create([ 'post_status' => 'publish' ]);
		$contributor_id = static::factory()->user->create([ 'role' => 'contributor' ]);
		$draft_id       = static::factory()->post->create(
			[
				'post_status' => 'draft',
				'post_author' => $contributor_id,
			]
		);

		// Preview the draft as the Contributor.
		wp_set_current_user($contributor_id);
		$this->go_to(
			add_query_arg(
				[
					'p'       => $draft_id,
					'preview' => 'true',
				],
				home_url('/')
			)
		);
		$this->assertTrue(is_preview());

		// Render the block as a Query Loop would, with the published Post as the global Post.
		$fields = $this->getHiddenFields($published_id, $this->getSettings());
		$this->assertEquals($published_id, $fields['post_id']);
		$this->assertArrayNotHasKey('signature', $fields);

		// Confirm submitting the settings as a visitor is rejected, with no requests to Kit and no redirect.
		$this->assertFalse($this->submitFields($fields, 0));
		$this->assertCount(0, $this->requests);
		$this->assertEquals('convertkit_block_form_builder_invalid_signature', $this->block->error->get_error_code());
	}

	/**
	 * Test that the block's settings aren't signed when rendered by the REST API, such as a draft's
	 * rendered content, which may include a Query Loop rendering the block for a published Post.
	 *
	 * @since   3.5.7
	 */
	public function testSettingsNotSignedInRESTAPI()
	{
		$contributor_id = static::factory()->user->create([ 'role' => 'contributor' ]);
		$draft_id       = static::factory()->post->create(
			[
				'post_status'  => 'draft',
				'post_author'  => $contributor_id,
				'post_content' => '<!-- wp:convertkit/form-builder {"tag_id":"' . $_ENV['CONVERTKIT_API_TAG_ID'] . '","redirect":"https://example.com"} --><div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]" /></div><!-- /wp:convertkit/form-builder -->',
			]
		);

		// Fetch the draft's rendered content as the Contributor.
		wp_set_current_user($contributor_id);
		$response = rest_get_server()->dispatch(new \WP_REST_Request('GET', '/wp/v2/posts/' . $draft_id));

		// Confirm the form is rendered, without a signature.
		$this->assertSame(200, $response->get_status());
		$this->assertStringContainsString('name="convertkit[post_id]"', $response->get_data()['content']['rendered']);
		$this->assertStringNotContainsString('name="convertkit[signature]"', $response->get_data()['content']['rendered']);
	}

	/**
	 * Test that the block's settings are signed, and can be submitted by a visitor, when viewing a published Post.
	 *
	 * @since   3.5.7
	 */
	public function testSettingsSignedForPublishedPost()
	{
		$published_id = static::factory()->post->create([ 'post_status' => 'publish' ]);

		wp_set_current_user(0);
		$this->go_to(get_permalink($published_id));

		$fields = $this->getHiddenFields($published_id, $this->getSettings());
		$this->assertArrayHasKey('signature', $fields);
		$this->assertTrue($this->submitFields($fields, 0));
	}

	/**
	 * Test that the block's settings are signed when a user who can publish the Post previews it.
	 *
	 * @since   3.5.7
	 */
	public function testSettingsSignedInPreviewForUserWhoCanPublish()
	{
		$author_id = static::factory()->user->create([ 'role' => 'author' ]);
		$draft_id  = static::factory()->post->create(
			[
				'post_status' => 'draft',
				'post_author' => $author_id,
			]
		);

		wp_set_current_user($author_id);
		$this->go_to(
			add_query_arg(
				[
					'p'       => $draft_id,
					'preview' => 'true',
				],
				home_url('/')
			)
		);
		$this->assertTrue(is_preview());

		$fields = $this->getHiddenFields($draft_id, $this->getSettings());
		$this->assertArrayHasKey('signature', $fields);
		$this->assertTrue($this->submitFields($fields, $author_id));
	}

	/**
	 * Returns block settings that subscribe, tag and redirect.
	 *
	 * @since   3.5.7
	 *
	 * @return  array
	 */
	private function getSettings()
	{
		return [
			'form_id'       => 0,
			'tag_id'        => (int) $_ENV['CONVERTKIT_API_TAG_ID'],
			'sequence_id'   => 0,
			'store_entries' => true,
			'redirect'      => 'https://example.com',
		];
	}

	/**
	 * Submits the given hidden fields with an email address as the given user, returning whether
	 * the block redirected, meaning the subscriber was subscribed.
	 *
	 * @since   3.5.7
	 *
	 * @param   array $fields     Hidden fields.
	 * @param   int   $user_id    User ID to submit as (0 for a visitor).
	 * @return  bool
	 */
	private function submitFields($fields, $user_id)
	{
		wp_set_current_user($user_id);
		$_REQUEST['_wpnonce']   = wp_create_nonce('convertkit_block_form_builder');
		$_REQUEST['convertkit'] = array_merge($fields, [ 'email' => 'kit@example.com' ]);

		try {
			$this->block->maybe_subscribe();
		} catch ( \Exception $e ) {
			return $e->getMessage() === 'redirect';
		}

		return false;
	}

	/**
	 * Submits the Form Builder block with the given Form, Tag and Sequence IDs, using the
	 * hidden fields output by the block.
	 *
	 * @since   3.4.5
	 *
	 * @param   int         $form_id          Form ID.
	 * @param   int         $tag_id           Tag ID.
	 * @param   int         $sequence_id      Sequence ID.
	 * @param   bool        $include_name     Include the Name field.
	 * @param   int         $block_index      Block index.
	 * @param   array       $changes          Changes to make to the submitted fields. A null value removes the field.
	 * @param   bool        $expect_redirect  Whether the block should redirect after subscribing.
	 * @param   string      $redirect         Redirect URL block setting.
	 * @param   bool|string $post_status Status of the Post the block is displayed on, or false for no Post.
	 * @param   bool|string $author_role Role of the Post's author, who renders the block. False renders as the current user.
	 * @param   bool        $submit_as_author Submit as the Post's author, instead of a logged out visitor.
	 */
	private function submit($form_id = 0, $tag_id = 0, $sequence_id = 0, $include_name = true, $block_index = 0, $changes = [], $expect_redirect = true, $redirect = '', $post_status = 'publish', $author_role = false, $submit_as_author = false)
	{
		$author_id = $author_role ? static::factory()->user->create([ 'role' => $author_role ]) : get_current_user_id();
		$post_id   = $post_status ? static::factory()->post->create(
			[
				'post_status' => $post_status,
				'post_author' => $author_id,
				'post_date'   => $post_status === 'future' ? gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS) : gmdate('Y-m-d H:i:s'),
			]
		) : 0;

		// Render the block as the Post's author.
		$user_id = get_current_user_id();
		wp_set_current_user($author_id);
		$fields = $this->getHiddenFields(
			$post_id,
			[
				'form_id'       => (int) $form_id,
				'tag_id'        => (int) $tag_id,
				'sequence_id'   => (int) $sequence_id,
				'store_entries' => true,
				'redirect'      => $redirect,
			]
		);

		// Submit as a logged out visitor, unless submitting as the Post's author.
		wp_set_current_user($submit_as_author ? $author_id : $user_id);

		// Build the request from the block's hidden fields.
		$_REQUEST['_wpnonce']   = wp_create_nonce('convertkit_block_form_builder');
		$_REQUEST['convertkit'] = array_merge(
			$fields,
			[
				'email' => 'kit@example.com',
			]
		);
		if ( $include_name ) {
			$_REQUEST['convertkit']['first_name'] = 'First';
		}
		if ( $block_index ) {
			$_REQUEST['convertkit']['block_index'] = (string) $block_index;
		}
		foreach ( $changes as $key => $value ) {
			if ( is_null($value) ) {
				unset($_REQUEST['convertkit'][ $key ]);
				continue;
			}
			$_REQUEST['convertkit'][ $key ] = $value;
		}

		try {
			$this->block->maybe_subscribe();
		} catch ( \Exception $e ) {
			// Confirm the block redirected, meaning no error occurred.
			$this->assertEquals('redirect', $e->getMessage());
			$this->assertTrue($expect_redirect, 'The block redirected after subscribing.');
			return;
		}

		if ( $expect_redirect ) {
			$this->fail('The block did not redirect after subscribing.');
		}
	}

	/**
	 * Renders the Form Builder block for the given Post, returning the hidden fields
	 * as they'd be submitted.
	 *
	 * @since   3.5.3
	 *
	 * @param   int   $post_id    Post ID.
	 * @param   array $atts       Block attributes.
	 * @return  array
	 */
	private function getHiddenFields($post_id, $atts)
	{
		global $post;
		$post = $post_id ? get_post($post_id) : null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$block = new \ConvertKit_Block_Form_Builder();
		$html  = $block->render($atts, '<div class="wp-block-convertkit-form-builder"><input type="email" name="convertkit[email]" /><input type="text" name="convertkit[custom_fields][last_name]" /></div>');

		$fields = [];
		preg_match_all('/<input type="hidden" name="convertkit\[([a-z_]+)\]" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);
		foreach ( $matches as $match ) {
			$fields[ $match[1] ] = html_entity_decode($match[2]);
		}

		return $fields;
	}

	/**
	 * Throws an exception when the block redirects, as the block exits after redirecting.
	 *
	 * @since   3.4.5
	 *
	 * @param   string $location   Redirect URL.
	 * @throws  \Exception         Redirect.
	 */
	public function throwOnRedirect($location)
	{
		$this->redirect = $location;
		throw new \Exception('redirect');
	}

	/**
	 * Mocks Kit API requests, storing each request made and returning a response.
	 *
	 * @since   3.4.5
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
			'body' => json_decode($args['body'], true),
		];

		// Return an error if this endpoint should fail.
		foreach ( $this->errorEndpoints as $endpoint ) {
			if ( strpos($url, $endpoint) !== false ) {
				return [
					'headers'  => [],
					'body'     => wp_json_encode([ 'errors' => [ 'Not Found' ] ]),
					'response' => [
						'code'    => 404,
						'message' => '',
					],
					'cookies'  => [],
				];
			}
		}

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

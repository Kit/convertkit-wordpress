<?php
namespace Tests\Support\Helper;

/**
 * Helper methods and actions related to the Kit Plugin,
 * which are then available using $I->{yourFunctionName}.
 *
 * @since   1.9.6
 */
class KitPlugin extends \Codeception\Module
{
	/**
	 * Helper method to activate the Kit Plugin, checking
	 * it activated and no errors were output.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I                       EndToEndTester.
	 * @param   bool           $wizardExpectsToDisplay  Whether the Plugin Setup Wizard is expected to display.
	 */
	public function activateKitPlugin($I, $wizardExpectsToDisplay = true)
	{
		// Wait before activating the Plugin, to avoid rate limits.
		$I->wait(2);
		$I->activateThirdPartyPlugin($I, 'convertkit', $wizardExpectsToDisplay);
	}

	/**
	 * Helper method to deactivate the Kit Plugin, checking
	 * it activated and no errors were output.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function deactivateKitPlugin($I)
	{
		$I->deactivateThirdPartyPlugin($I, 'convertkit');
	}

	/**
	 * Helper method to delete the Kit Plugin, checking
	 * it deleted and no errors were output.
	 *
	 * @since   3.2.4
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function deleteKitPlugin($I)
	{
		$I->deleteThirdPartyPlugin($I, 'convertkit');
	}

	/**
	 * Helper method to programmatically setup the Plugin's settings, as if the
	 * user configured the Plugin at `Settings > Kit`.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 * @param   bool|array     $options {
	 *         Optional. An array of settings.
	 *
	 *     @type string $access_token                    Access Token (if specified, used instead of CONVERTKIT_OAUTH_ACCESS_TOKEN).
	 *     @type string $refresh_token                   Refresh Token (if specified, used instead of CONVERTKIT_OAUTH_REFRESH_TOKEN).
	 *     @type string $debug                           Enable debugging (default: on).
	 *     @type string $no_scripts                      Disable JS (default: off).
	 *     @type string $no_css                          Disable CSS (default: off).
	 *     @type string $post_form                       Default Form ID for Posts (if specified, used instead of CONVERTKIT_API_FORM_ID).
	 *     @type string $page_form                       Default Form ID for Pages (if specified, used instead of CONVERTKIT_API_FORM_ID).
	 *     @type string $article_form                    Default Form ID for Articles (if specified, used instead of CONVERTKIT_API_FORM_ID).
	 *     @type string $product_form                    Default Form ID for WooCommerce Products (if specified, used instead of CONVERTKIT_API_FORM_ID).
	 *     @type string $non_inline_form                 Default Global non-inline Form ID (if specified, none if false).
	 *     @type string $spam_protection_provider        Spam Protection Provider (if specified, used instead of CONVERTKIT_API_SPAM_PROTECTION_PROVIDER).
	 *     @type string $recaptcha_site_key              reCAPTCHA Site Key (if specified, used instead of CONVERTKIT_API_RECAPTCHA_SITE_KEY).
	 *     @type string $recaptcha_secret_key            reCAPTCHA Secret Key (if specified, used instead of CONVERTKIT_API_RECAPTCHA_SECRET_KEY).
	 *     @type string $cloudflare_turnstile_site_key   Cloudflare Turnstile Site Key (if specified, used instead of CONVERTKIT_API_CLOUDFLARE_TURNSTILE_SITE_KEY).
	 *     @type string $cloudflare_turnstile_secret_key Cloudflare Turnstile Secret Key (if specified, used instead of CONVERTKIT_API_CLOUDFLARE_TURNSTILE_SECRET_KEY).
	 *     @type string $recaptcha_minimum_score         reCAPTCHA Minimum Score (if specified, used instead of 0.5).
	 *     @type string $usage_tracking                  Usage Tracking (if specified, used instead of on).
	 * }
	 */
	public function setupKitPlugin($I, $options = false)
	{
		// Define default options.
		$defaults = [
			'access_token'                       => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
			'refresh_token'                      => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			'app_server_site_secret'             => 'testAppServerSiteSecret',
			'debug'                              => 'on',
			'no_scripts'                         => '',
			'no_css'                             => '',
			'no_add_new_button'                  => '',
			'usage_tracking'                     => '',
			'post_form'                          => $_ENV['CONVERTKIT_API_FORM_ID'],
			'page_form'                          => $_ENV['CONVERTKIT_API_FORM_ID'],
			'article_form'                       => $_ENV['CONVERTKIT_API_FORM_ID'],
			'product_form'                       => $_ENV['CONVERTKIT_API_FORM_ID'],
			'non_inline_form'                    => array(),
			'non_inline_form_honor_none_setting' => '',
			'spam_protection_provider'           => 'recaptcha',
			'recaptcha_site_key'                 => '',
			'recaptcha_secret_key'               => '',
			'recaptcha_minimum_score'            => '',
			'cloudflare_turnstile_site_key'      => '',
			'cloudflare_turnstile_secret_key'    => '',
		];

		// If supplied options are an array, merge them with the defaults.
		if (is_array($options)) {
			$options = array_merge($defaults, $options);
		} else {
			$options = $defaults;
		}

		// Define settings in options table.
		$I->haveOptionInDatabase('_wp_convertkit_settings', $options);
	}

	/**
	 * Helper method to programmatically setup the Plugin's settings, as if the
	 * user configured the Plugin at `Settings > Kit` with a Kit
	 * account that has no data (no forms, products, tags etc).
	 *
	 * @since   2.4.0
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 */
	public function setupKitPluginCredentialsNoData($I)
	{
		$I->setupKitPlugin(
			$I,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN_NO_DATA'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN_NO_DATA'],
				'post_form'     => '',
				'page_form'     => '',
				'product_form'  => '',
			]
		);
	}

	/**
	 * Helper method to programmatically setup the Plugin's settings, as if the
	 * user configured the Plugin at `Settings > Kit` with an invalid
	 * Kit API Key and Secret.
	 *
	 * @since   2.4.0
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 */
	public function setupKitPluginFakeAPIKey($I)
	{
		$I->setupKitPlugin(
			$I,
			[
				'access_token'  => 'fakeAccessToken',
				'refresh_token' => 'fakeRefreshToken',
				'post_form'     => '',
				'page_form'     => '',
				'product_form'  => '',
			]
		);
	}

	/**
	 * Helper method to programmatically setup the Plugin's settings, as if the
	 * user configured the Plugin at `Settings > Kit` with a Kit
	 * API Key and Secret, and defined no default Forms for Posts, Pages and
	 * WooCommerce Products.
	 *
	 * @since   2.4.0
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 */
	public function setupKitPluginNoDefaultForms($I)
	{
		$I->setupKitPlugin(
			$I,
			[
				'post_form'    => '',
				'page_form'    => '',
				'article_form' => '',
				'product_form' => '',
			]
		);
	}

	/**
	 * Helper method to programmatically setup the Plugin's settings, as if the
	 * user configured the Plugin at `Settings > Kit` with a Kit
	 * API Key and Secret, and disabled JS.
	 *
	 * @since   2.4.0
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 */
	public function setupKitPluginDisableJS($I)
	{
		$I->setupKitPlugin(
			$I,
			[
				'no_scripts' => 'on',
			]
		);
	}

	/**
	 * Helper method to define cached Resources (Forms, Landing Pages, Posts, Products and Tags),
	 * directly into the database, instead of querying the API for them via the Resource classes.
	 *
	 * This can safely be done for EndToEnd tests, as WPUnit tests ensure that
	 * caching Resources from calls made to the API work and store data in the expected
	 * structure.
	 *
	 * Defining cached Resources here reduces the number of API calls made for each test,
	 * reducing the likelihood of hitting a rate limit due to running tests in parallel.
	 *
	 * Resources are deliberately not in order, to emulate how the data might not always
	 * be in alphabetical / published order from the API.
	 *
	 * @since   2.0.7
	 *
	 * @param   EndToEndTester $I              EndToEndTester.
	 */
	public function setupKitPluginResources($I)
	{
		// Define Forms as if the Forms resource class populated them from the API.
		$I->haveOptionInDatabase(
			'convertkit_forms',
			[
				3059218 => [
					'id'         => 3059218,
					'name'       => 'Auto Confirm Form',
					'created_at' => '2022-03-07T15:57:51Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/bfac9ed794/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/bfac9ed794',
					'archived'   => false,
					'uid'        => 'bfac9ed794',
				],
				2765143 => [
					'id'         => 2765143,
					'name'       => 'Double Optin Form',
					'created_at' => '2021-11-11T15:31:28Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/a04b384fc6/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/a04b384fc6',
					'archived'   => false,
					'uid'        => 'a04b384fc6',
				],
				3003590 => [
					'id'         => 3003590,
					'name'       => 'Third Party Integrations Form',
					'created_at' => '2022-02-17T15:05:31.000Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/71cbcc4042/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/71cbcc4042',
					'archived'   => false,
					'uid'        => '71cbcc4042',
				],
				2780977 => [
					'id'         => 2780977,
					'name'       => 'Modal Form',
					'created_at' => '2021-11-17T04:22:06.000Z',
					'type'       => 'embed',
					'format'     => 'modal',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/397e876257/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/397e876257',
					'archived'   => false,
					'uid'        => '397e876257',
				],
				2780979 => [
					'id'         => 2780979,
					'name'       => 'Slide In Form',
					'created_at' => '2021-11-17T04:22:24.000Z',
					'type'       => 'embed',
					'format'     => 'slide in',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/e0d65bed9d/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/e0d65bed9d',
					'archived'   => false,
					'uid'        => 'e0d65bed9d',
				],
				2765139 => [
					'id'         => 2765139,
					'name'       => 'Page Form',
					'created_at' => '2021-11-11T15:30:40.000Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/85629c512d/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/85629c512d',
					'archived'   => false,
					'uid'        => '85629c512d',
				],
				470099  => [
					'id'                  => 470099,
					'name'                => 'Legacy Form',
					'created_at'          => null,
					'type'                => 'embed',
					'url'                 => 'https://app.kit.com/landing_pages/470099',
					'embed_js'            => 'https://api.kit.com/api/v3/forms/470099.js?api_key=' . $_ENV['CONVERTKIT_API_KEY'],
					'embed_url'           => 'https://api.kit.com/api/v3/forms/470099.html?api_key=' . $_ENV['CONVERTKIT_API_KEY'],
					'title'               => 'Join the newsletter',
					'description'         => '<p>Subscribe to get our latest content by email.</p>',
					'sign_up_button_text' => 'Subscribe',
					'success_message'     => 'Success! Now check your email to confirm your subscription.',
					'archived'            => false,
				],
				2780980 => [
					'id'         => 2780980,
					'name'       => 'Sticky Bar Form',
					'created_at' => '2021-11-17T04:22:42.000Z',
					'type'       => 'embed',
					'format'     => 'sticky bar',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/9f5c601482/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/9f5c601482',
					'archived'   => false,
					'uid'        => '9f5c601482',
				],
				3437554 => [
					'id'         => 3437554,
					'name'       => 'AAA Test',
					'created_at' => '2022-07-15T15:06:32.000Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/3bb15822a2/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/3bb15822a2',
					'archived'   => false,
					'uid'        => '3bb15822a2',
				],
				2765149 => [
					'id'         => 2765149,
					'name'       => 'WooCommerce Product Form',
					'created_at' => '2021-11-11T15:32:54.000Z',
					'type'       => 'embed',
					'format'     => 'inline',
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/7e238f3920/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/7e238f3920',
					'archived'   => false,
					'uid'        => '7e238f3920',
				],
			]
		);

		// Define Landing Pages.
		$I->haveOptionInDatabase(
			'convertkit_landing_pages',
			[
				2765196 => [
					'id'         => 2765196,
					'name'       => 'Landing Page',
					'created_at' => '2021-11-11T15:45:33.000Z',
					'type'       => 'hosted',
					'format'     => null,
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/99f1db6843/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/99f1db6843',
					'archived'   => false,
					'uid'        => '99f1db6843',
				],
				2849151 => [
					'id'         => 2849151,
					'name'       => 'Character Encoding',
					'created_at' => '2021-12-16T14:55:58.000Z',
					'type'       => 'hosted',
					'format'     => null,
					'embed_js'   => 'https://cheerful-architect-3237.kit.com/cc5eb21744/index.js',
					'embed_url'  => 'https://cheerful-architect-3237.kit.com/cc5eb21744',
					'archived'   => false,
					'uid'        => 'cc5eb21744',
				],
				470103  => [
					'id'                  => 470103,
					'name'                => 'Legacy Landing Page',
					'created_at'          => null,
					'type'                => 'hosted',
					'url'                 => 'https://app.kit.com/landing_pages/470103',
					'embed_js'            => 'https://api.kit.com/api/v3/forms/470103.js?api_key=' . $_ENV['CONVERTKIT_API_KEY'],
					'embed_url'           => 'https://api.kit.com/api/v3/forms/470103.html?api_key=' . $_ENV['CONVERTKIT_API_KEY'],
					'title'               => '',
					'description'         => '',
					'sign_up_button_text' => 'Register',
					'success_message'     => null,
					'archived'            => false,
				],
			]
		);

		// Define Posts.
		$I->haveOptionInDatabase(
			'convertkit_posts',
			[
				224758  => [
					'id'            => 224758,
					'title'         => 'Test Subject',
					'url'           => 'https://cheerful-architect-3237.kit.com/posts/test-subject',
					'published_at'  => '2022-01-24T00:00:00.000Z',
					'description'   => 'Description text for Test Subject',
					'thumbnail_url' => 'https://placehold.co/600x400',
					'thumbnail_alt' => 'Alt text for Test Subject',
					'is_paid'       => null,
				],
				489480  => [
					'id'            => 489480,
					'title'         => 'Broadcast 2',
					'url'           => 'https://cheerful-architect-3237.kit.com/posts/broadcast-2',
					'published_at'  => '2022-04-08T00:00:00.000Z',
					'description'   => 'Description text for Broadcast 2',
					'thumbnail_url' => 'https://placehold.co/600x400',
					'thumbnail_alt' => 'Alt text for Broadcast 2',
					'is_paid'       => null,
				],
				3175837 => [
					'id'            => 3175837,
					'title'         => 'HTML Template Test',
					'url'           => 'https://cheerful-architect-3237.kit.com/posts/html-template-test',
					'published_at'  => '2023-08-02T16:34:51.000Z',
					'description'   => "Heading 1\nParagraph\nLorem ipsum dolor sit amet, consectetur adipiscing elit. Morbi ultrices vehicula erat, eu faucibus ligula viverra sit amet. Nullam porta scelerisque lacus eu dignissim. Curabitur mattis dui est, sed gravida ex tincidunt sed.\nLorem ipsum dolor sit amet, consectetur adipiscing...",
					'thumbnail_url' => 'https://embed.filekitcdn.com/e/pX62TATVeCKK5QzkXWNLw3/qM63x7vF3qN1whboGdEpuL',
					'thumbnail_alt' => 'MacBook Pro beside plant in vase',
					'is_paid'       => true,
				],
				572575  => [
					'id'            => 572575,
					'title'         => 'Paid Subscriber Broadcast',
					'url'           => 'https://cheerful-architect-3237.kit.com/posts/paid-subscriber-broadcast',
					'published_at'  => '2022-05-03T00:00:00.000Z',
					'description'   => 'Description text for Paid Subscriber Broadcast',
					'thumbnail_url' => 'https://placehold.co/600x400',
					'thumbnail_alt' => 'Alt text for Paid Subscriber Broadcast',
					'is_paid'       => true,
				],
				5395025 => [
					'id'            => 5395025,
					'title'         => 'New Broadcast',
					'url'           => 'https://cheerful-architect-3237.kit.com/posts/',
					'published_at'  => '2024-04-30T08:00:36.000Z',
					'description'   => 'Test Content',
					'thumbnail_url' => null,
					'thumbnail_alt' => null,
					'is_paid'       => null,
				],
			]
		);

		// Define Products.
		$I->haveOptionInDatabase(
			'convertkit_products',
			[
				42847 => [
					'id'        => 42847,
					'name'      => 'Example Tip Jar',
					'url'       => 'https://cheerful-architect-3237.kit.com/products/example-tip-jar',
					'published' => true,
				],
				36377 => [
					'id'        => 36377,
					'name'      => 'Newsletter Subscription',
					'url'       => 'https://cheerful-architect-3237.kit.com/products/newsletter-subscription',
					'published' => true,
				],
			]
		);

		// Define Sequences.
		$I->haveOptionInDatabase(
			'convertkit_sequences',
			[
				1341993 => [
					'id'         => 1341993,
					'name'       => 'Another Sequence',
					'hold'       => false,
					'repeat'     => false,
					'created_at' => '2023-01-30T17:25:54Z',
				],
				1030824 => [
					'id'         => 1030824,
					'name'       => 'WordPress Sequence',
					'hold'       => false,
					'repeat'     => false,
					'created_at' => '2022-01-04T13:00:15Z',
				],
			]
		);

		// Define Segments.
		$I->haveOptionInDatabase(
			'convertkit_segments',
			[
				$_ENV['CONVERTKIT_API_SEGMENT_ID'] => [
					'id'         => (int) $_ENV['CONVERTKIT_API_SEGMENT_ID'],
					'name'       => $_ENV['CONVERTKIT_API_SEGMENT_NAME'],
					'created_at' => '2024-01-01T00:00:00.000Z',
				],
			]
		);

		// Define Tags.
		$I->haveOptionInDatabase(
			'convertkit_tags',
			[
				2744672 => [
					'id'         => 2744672,
					'name'       => 'wordpress',
					'created_at' => '2021-11-11T19:30:06.000Z',
				],
				2907192 => [
					'id'         => 2907192,
					'name'       => 'gravityforms-tag-1',
					'created_at' => '2022-02-02T14:06:32.000Z',
				],
				3748541 => [
					'id'         => 3748541,
					'name'       => 'wpforms',
					'created_at' => '2023-03-29T12:32:38.000Z',
				],
				2907193 => [
					'id'         => 2907193,
					'name'       => 'gravityforms-tag-2',
					'created_at' => '2022-02-02T14:06:38.000Z',
				],
			]
		);

		// Define Custom Fields.
		$I->haveOptionInDatabase(
			'convertkit_custom_fields',
			[
				1075083 => [
					'id'    => 1075083,
					'name'  => 'ck_field_1075083_url',
					'key'   => 'url',
					'label' => 'URL',
				],
				276295  => [
					'id'    => 276295,
					'name'  => 'ck_field_276295_payment_method',
					'key'   => 'payment_method',
					'label' => 'Payment Method',
				],
				276273  => [
					'id'    => 276273,
					'name'  => 'ck_field_276273_billing_address',
					'key'   => 'billing_address',
					'label' => 'Billing Address',
				],
				276272  => [
					'id'    => 276272,
					'name'  => 'ck_field_276272_shipping_address',
					'key'   => 'shipping_address',
					'label' => 'Shipping Address',
				],
				276271  => [
					'id'    => 276271,
					'name'  => 'ck_field_276271_phone_number',
					'key'   => 'phone_number',
					'label' => 'Phone Number',
				],
				264073  => [
					'id'    => 264073,
					'name'  => 'ck_field_264073_last_name',
					'key'   => 'last_name',
					'label' => 'Last Name',
				],
				258240  => [
					'id'    => 258240,
					'name'  => 'ck_field_258240_notes',
					'key'   => 'notes',
					'label' => 'Notes',
				],
			]
		);

		// Define last queried to now for all resources, so they're not automatically immediately refreshed by the Plugin's logic.
		$I->haveOptionInDatabase( 'convertkit_forms_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_landing_pages_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_posts_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_products_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_tags_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_segments_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_custom_fields_last_queried', strtotime( 'now' ) );
	}

	/**
	 * Helper method to define cached Resources (Forms, Landing Pages, Posts, Products and Tags),
	 * directly into the database, instead of querying the API for them via the Resource classes
	 * as if the Kit account is new and has no resources defined in Kit.
	 *
	 * @since   2.0.7
	 *
	 * @param   EndToEndTester $I              EndToEndTester.
	 */
	public function setupKitPluginResourcesNoData($I)
	{
		// Define Forms as if the Forms resource class populated them from the API.
		$I->haveOptionInDatabase(
			'convertkit_forms',
			[]
		);

		// Define Landing Pages.
		$I->haveOptionInDatabase(
			'convertkit_landing_pages',
			[]
		);

		// Define Posts.
		$I->haveOptionInDatabase(
			'convertkit_posts',
			[]
		);

		// Define Products.
		$I->haveOptionInDatabase(
			'convertkit_products',
			[]
		);

		// Define Tags.
		$I->haveOptionInDatabase(
			'convertkit_tags',
			[]
		);

		// Define Custom Fields.
		$I->haveOptionInDatabase(
			'convertkit_custom_fields',
			[]
		);

		// Define last queried to now for all resources, so they're not automatically immediately refreshed by the Plugin's logic.
		$I->haveOptionInDatabase( 'convertkit_forms_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_landing_pages_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_posts_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_products_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_tags_last_queried', strtotime( 'now' ) );
		$I->haveOptionInDatabase( 'convertkit_custom_fields_last_queried', strtotime( 'now' ) );
	}

	/**
	 * Helper method to reset the Kit Plugin settings, as if it's a clean installation.
	 *
	 * @since   1.9.6.7
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function resetKitPlugin($I)
	{
		// Plugin Settings.
		$I->dontHaveOptionInDatabase('_wp_convertkit_settings');
		$I->dontHaveOptionInDatabase('_wp_convertkit_settings_restrict_content');
		$I->dontHaveOptionInDatabase('_wp_convertkit_settings_broadcasts');
		$I->dontHaveOptionInDatabase('_wp_convertkit_settings_mcp');
		$I->dontHaveOptionInDatabase('convertkit_version');

		// Resources.
		$I->dontHaveOptionInDatabase('convertkit_broadcasts');
		$I->dontHaveOptionInDatabase('convertkit_broadcasts_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_forms');
		$I->dontHaveOptionInDatabase('convertkit_forms_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_landing_pages');
		$I->dontHaveOptionInDatabase('convertkit_landing_pages_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_posts');
		$I->dontHaveOptionInDatabase('convertkit_posts_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_products');
		$I->dontHaveOptionInDatabase('convertkit_products_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_tags');
		$I->dontHaveOptionInDatabase('convertkit_tags_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_segments');
		$I->dontHaveOptionInDatabase('convertkit_segments_last_queried');
		$I->dontHaveOptionInDatabase('convertkit_custom_fields');
		$I->dontHaveOptionInDatabase('convertkit_custom_fields_last_queried');

		// Broadcasts webhook.
		$I->dontHaveOptionInDatabase('convertkit_broadcasts_webhook');
		$I->dontHaveOptionInDatabase('convertkit_broadcasts_webhook_events');
		$I->dontHaveTransientInDatabase('convertkit_broadcasts_webhook_error');
		$I->dontHaveTransientInDatabase('convertkit_broadcasts_webhook_status');

		// Persistent notices.
		$I->dontHaveOptionInDatabase('convertkit-admin-notices');

		// Review Request.
		$I->dontHaveOptionInDatabase('convertkit-review-request');
		$I->dontHaveOptionInDatabase('convertkit-review-dismissed');

		// Upgrades.
		$I->dontHaveOptionInDatabase('_wp_convertkit_upgrade_posts');

		// Cache.
		$I->dontHaveOptionInDatabase('convertkit_restrict_content_enabled');
		$I->dontHaveOptionInDatabase('_wp_convertkit_restrict_content_posts');

		// Cookies.
		$I->resetCookie('ck_subscriber_id');
		$I->resetCookie('wordpress_ck_subscriber_id');
		$I->resetCookie('ck_non_inline_form_displayed');
	}

	/**
	 * Helper method to load the Plugin's Settings > General screen.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function loadKitSettingsGeneralScreen($I)
	{
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Helper method to load the Plugin's Settings > Tools screen.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function loadKitSettingsToolsScreen($I)
	{
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=tools');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Helper method to load the Plugin's Settings > Form Entries screen.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function loadKitSettingsFormEntriesScreen($I)
	{
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=form-entries');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Helper method to clear the Plugin's debug log.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function clearDebugLog($I)
	{
		// Go to the Plugin's Tools Screen.
		$I->loadKitSettingsToolsScreen($I);

		// Click the Clear log button.
		$I->click('Clear log');
	}

	/**
	 * Helper method to determine if the given entry exists in the Plugin Debug Log screen's textarea.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 * @param   string         $entry     Log entry.
	 */
	public function seeInPluginDebugLog($I, $entry)
	{
		$I->loadKitSettingsToolsScreen($I);
		$I->seeInSource($entry);
	}

	/**
	 * Helper method to determine if the given entry does not exist in the Plugin Debug Log screen's textarea.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I         EndToEndTester.
	 * @param   string         $entry     Log entry.
	 */
	public function dontSeeInPluginDebugLog($I, $entry)
	{
		$I->loadKitSettingsToolsScreen($I);
		$I->dontSeeInSource($entry);
	}

	/**
	 * Helper method to determine that the order of the Form resources in the given
	 * select element are in the expected alphabetical order.
	 *
	 * @since   2.0.8
	 *
	 * @param   EndToEndTester $I                 EndToEndTester.
	 * @param   string         $selectElement     <select> element.
	 * @param   bool|array     $prependOptions    Option elements that should appear before the resources.
	 */
	public function checkSelectFormOptionOrder($I, $selectElement, $prependOptions = false)
	{
		// Form options include the format e.g. [inline], which isn't part of the sorted name.
		$I->checkSelectResourceOptionsSorted($I, $selectElement, $prependOptions, true);
	}

	/**
	 * Helper method to determine that the order of the Form resources in the given
	 * select element are in the expected alphabetical order.
	 *
	 * @since   2.0.8
	 *
	 * @param   EndToEndTester $I                 EndToEndTester.
	 * @param   string         $selectElement     <select> element.
	 * @param   bool|array     $prependOptions    Option elements that should appear before the resources.
	 */
	public function checkSelectLandingPageOptionOrder($I, $selectElement, $prependOptions = false)
	{
		$I->checkSelectResourceOptionsSorted($I, $selectElement, $prependOptions);
	}

	/**
	 * Helper method to determine that the order of the Form resources in the given
	 * select element are in the expected alphabetical order.
	 *
	 * @since   2.0.8
	 *
	 * @param   EndToEndTester $I                 EndToEndTester.
	 * @param   string         $selectElement     <select> element.
	 * @param   bool|array     $prependOptions    Option elements that should appear before the resources.
	 */
	public function checkSelectTagOptionOrder($I, $selectElement, $prependOptions = false)
	{
		$I->checkSelectResourceOptionsSorted($I, $selectElement, $prependOptions);
	}

	/**
	 * Helper method to determine that the resources in the given select element are in
	 * ascending alphabetical order, after any prepended options, regardless of which
	 * resources exist on the Kit account.
	 *
	 * @since   3.4.8
	 *
	 * @param   EndToEndTester $I                 EndToEndTester.
	 * @param   string         $selectElement     <select> element.
	 * @param   bool|array     $prependOptions    Option elements that should appear before the resources.
	 * @param   bool           $removeFormat      Remove the Form format e.g. [inline] from each option before comparing.
	 */
	public function checkSelectResourceOptionsSorted($I, $selectElement, $prependOptions = false, $removeFormat = false)
	{
		// Wait for the options to load.
		$I->waitForElementVisible('select' . $selectElement . ' option:last-child');

		// Get the text of each visible option, ignoring hidden copies of the select e.g. Quick Edit's template, whose text is blank.
		$options = array_values( array_filter( array_map( 'trim', $I->grabMultiple('select' . $selectElement . ' option') ), 'strlen' ) );

		// Assert the prepended options are first.
		$prependOptions = ( $prependOptions ? $prependOptions : [] );
		$I->assertEquals($prependOptions, array_slice($options, 0, count($prependOptions)));

		// Get the resources, removing the Form format if required.
		$resources = array_slice($options, count($prependOptions));
		if ($removeFormat) {
			$resources = preg_replace('/ \[[^\]]+\]$/', '', $resources);
		}

		// Assert resources exist, and are in ascending order, using the same comparison as the resource classes.
		$I->assertNotEmpty($resources);
		$sorted = $resources;
		usort($sorted, 'strcmp');
		$I->assertEquals($sorted, $resources);
	}

	/**
	 * Helper method to determine the order of <option> values for the given select element
	 * and values.
	 *
	 * @since   2.0.8
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   string         $selectElement <select> element.
	 * @param   array          $values        <option> values.
	 */
	public function checkSelectOptionOrder($I, $selectElement, $values)
	{
		foreach ( $values as $i => $value ) {
			// Define the applicable CSS selector.
			if ( $i === 0 ) {
				$nth = 'first-child';
			} elseif ( $i + 1 === count( $values ) ) {
				$nth = 'last-child';
			} else {
				$nth = 'nth-child(' . ( $i + 1 ) . ')';
			}

			// Wait for the option to be visible.
			$I->waitForElementVisible('select' . $selectElement . ' option:' . $nth);

			// Assert that the option text matches the expected value.
			$I->assertEquals(
				$I->grabTextFrom('select' . $selectElement . ' option:' . $nth),
				$value
			);
		}
	}

	/**
	 * Test that the 'Click here to connect your Kit account' link displays a popup window,
	 * when using a block with no credentials specified.
	 *
	 * @since   2.2.6
	 *
	 * @param   EndToEndTester $I                 Tester.
	 * @param   string         $blockName         Block Name.
	 * @param   bool|string    $expectedMessage   Expected message displayed in block after valid OAuth tokens are specified.
	 */
	public function testBlockNoCredentialsPopupWindow($I, $blockName, $expectedMessage = false)
	{
		// Confirm that the Form block displays instructions to the user on how to enter their API Key.
		$I->seeBlockHasNoContentMessage($I, 'Not connected to Kit.');

		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Click the link to confirm it loads the Plugin's setup wizard.
		$I->click(
			'Click here to connect your Kit account.',
			[
				'css' => '.convertkit-no-content',
			]
		);

		// Switch to the window that just opened.
		$I->switchToWindow('convertkit_popup_window');

		// Confirm that the OAuth login page is displayed, allowing longer than the default timeout as it loads from Kit.
		$I->waitForElementVisible('main[data-component="Page"]', 30);

		// Enter OAuth details as if we completed OAuth.
		$I->setupKitPlugin($I);

		// Close the popup window.
		$I->closeTab();

		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Wait until the block changes to refreshing.
		$I->waitForElementVisible('.' . $blockName . ' .convertkit-block-refreshing', 30);

		// Wait for the refresh button to disappear, confirming that the block refresh completed
		// and that resources now exist.
		$I->waitForElementNotVisible('div.convertkit-no-content button.wp-convertkit-refresh-resources', 30);

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}

		// Confirm that the block displays the expected message.
		if ($expectedMessage) {
			$I->seeBlockHasNoContentMessage($I, $expectedMessage);
		}
	}

	/**
	 * Helper method to click the refresh button in a Kit Gutenberg block.
	 *
	 * @since   2.7.7
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function clickBlockRefreshButton($I)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Click the refresh button.
		$I->click('div.convertkit-no-content button.wp-convertkit-refresh-resources');

		// Wait for the refresh button to disappear, confirming that credentials and resources now exist.
		$I->waitForElementNotVisible('div.convertkit-no-content button.wp-convertkit-refresh-resources');

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to assert that a message is displayed in a Kit Gutenberg block.
	 *
	 * @since   2.7.7
	 *
	 * @param   EndToEndTester $I           EndToEndTester.
	 * @param   string         $message     Message.
	 */
	public function seeBlockHasNoContentMessage($I, $message)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		$I->see(
			$message,
			[
				'css' => '.convertkit-no-content',
			]
		);

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to click a link in a Kit Gutenberg block and assert that the Kit login screen
	 * is displayed in a new tab.
	 *
	 * @since   2.7.7
	 *
	 * @param   EndToEndTester $I           EndToEndTester.
	 * @param   string         $linkText    Link text.
	 */
	public function clickLinkInBlockAndAssertKitLoginScreen($I, $linkText)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		$I->click(
			$linkText,
			[
				'css' => '.convertkit-no-content',
			]
		);

		// Switch to next browser tab, as the link opens in a new tab.
		$I->switchToNextTab();

		// Confirm the Kit login screen loaded.
		$I->waitForElementVisible('input[name="user[email]"]');

		// Close tab.
		$I->closeTab();

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to assert that a message is displayed in a Form block iframe sandbox preview.
	 *
	 * @since   2.7.7
	 *
	 * @param   EndToEndTester $I            EndToEndTester.
	 * @param   string         $message      Message.
	 * @param   bool           $isPostEditor If the block editor is being used on a Post edit screen.
	 */
	public function seeFormBlockIFrameHasMessage($I, $message, $isPostEditor = true)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled() && $isPostEditor) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Wait for the block to load the expected class.
		$I->waitForElementVisible('div.convertkit-no-content');

		// Switch to iframe preview for the Form block.
		$I->switchToIFrame('iframe[class="components-sandbox"]');

		// Confirm that the Form block iframe sandbox preview displays that the Modal form was selected, and to view the frontend
		// site to see it (we cannot preview Modal forms in the Gutenberg editor due to Gutenberg using an iframe).
		$I->waitForJS(
			'return document.body && document.body.innerText.includes(' . json_encode($message) . ')', // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			10
		);

		// Switch back to main window.
		$I->switchToIFrame();
	}

	/**
	 * Helper method to assert that the given element has the given CSS classes
	 *
	 * @since   3.1.4
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   string         $element       Element.
	 * @param   array          $classes       CSS classes.
	 */
	public function seeElementHasClasses($I, $element, $classes)
	{
		$I->seeElement($element);
		$element_classes = $I->grabAttributeFrom($element, 'class');
		foreach ($classes as $class) {
			$I->assertStringContainsString($class, $element_classes);
		}
	}

	/**
	 * Check that the given Page does output the Creator Network Recommendations
	 * script.
	 *
	 * @since   2.2.7
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $pageID        Page ID.
	 */
	public function seeCreatorNetworkRecommendationsScript($I, $pageID)
	{
		// Load the Page on the frontend site.
		$I->amOnPage('/?p=' . $pageID);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm the recommendations script was not loaded.
		$I->seeInSource('recommendations.js');
	}

	/**
	 * Check that the given Page does not output the Creator Network Recommendations
	 * script.
	 *
	 * @since   2.2.7
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $pageID        Page ID.
	 */
	public function dontSeeCreatorNetworkRecommendationsScript($I, $pageID)
	{
		// Load the Page on the frontend site.
		$I->amOnPage('/?p=' . $pageID);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm the recommendations script was not loaded.
		$I->dontSeeInSource('recommendations.js');
	}

	/**
	 * Selects all text for the given input field.
	 *
	 * @since   2.2.0
	 *
	 * @param   EndToEndTester $I         EndToEnd Tester.
	 * @param   string         $selector  CSS or ID selector for the input element.
	 */
	public function selectAllText($I, $selector)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Determine whether to use the control or command key, depending on the OS.
		$key = \Facebook\WebDriver\WebDriverKeys::CONTROL;

		// If we're on OSX, use the command key instead.
		if (array_key_exists('TERM_PROGRAM', $_SERVER) && strpos( $_SERVER['TERM_PROGRAM'], 'Apple') !== false) {
			$key = \Facebook\WebDriver\WebDriverKeys::COMMAND;
		}

		// Press Ctrl/Command + a on Keyboard.
		$I->pressKey($selector, array( $key, 'a' ));

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Changes the WPWebBrowser Chrome User Agent to a mobile device,
	 * restarting the headless Chrome instance.
	 *
	 * @since   2.4.6
	 */
	public function enableMobileEmulation()
	{
		$this->changeUserAgent(
			userAgent: $_ENV['TEST_SITE_HTTP_USER_AGENT_MOBILE'],
			isMobile: true
		);
	}

	/**
	 * Changes the WPWebBrowser Chrome User Agent to a desktop device,
	 * restarting the headless Chrome instance.
	 *
	 * @since   2.4.6
	 */
	public function disableMobileEmulation()
	{
		$this->changeUserAgent(
			userAgent: $_ENV['TEST_SITE_HTTP_USER_AGENT'],
			isMobile: false
		);
	}

	/**
	 * Changes the WPWebBrowser Chrome User Agent,
	 * restarting the headless Chrome instance.
	 *
	 * @since   3.3.6
	 *
	 * @param   string $userAgent User Agent.
	 * @param   bool   $isMobile  Whether the user agent is for a mobile device.
	 */
	public function changeUserAgent($userAgent, $isMobile = false)
	{
		// Build base options.
		$options = [
			'args' => [
				'--headless',
				'--disable-gpu',
				'--disable-dev-shm-usage',
				'--disable-software-rasterizer',
				"--proxy-server='direct://'",
				'--proxy-bypass-list=*',
				'--no-sandbox',
				'--user-agent=' . $userAgent,
			],
		];

		// If mobile, add mobile emulation options.
		if ($isMobile) {
			$options['mobileEmulation'] = [
				'deviceMetrics' => [
					'width'      => 430,
					'height'     => 932,
					'pixelRatio' => 1,
				],
				'clientHints'   => [
					'platform' => 'Android',
					'mobile'   => true,
				],
				'userAgent'     => $userAgent,
			];
		}

		// Restart chromedriver with the new options.
		$this->getModule(\lucatume\WPBrowser\Module\WPWebDriver::class)->_restart(
			[
				'browser'      => 'chrome',
				'capabilities' => [
					'goog:chromeOptions' => $options,
				],
			]
		);
	}

	/**
	 * Truncates the given database table.
	 *
	 * @since   3.0.0
	 *
	 * @param   string $table Table name.
	 */
	public function truncateDbTable($table)
	{
		$this->getModule(\lucatume\WPBrowser\Module\WPDb::class)->_getDbh()->query('TRUNCATE TABLE ' . $table);
	}

	/**
	 * Helper method to assert that the given column exists in the given table.
	 *
	 * @since   3.0.4
	 *
	 * @param   string $table Table name.
	 * @param   string $column Column name.
	 */
	public function seeColumnInDatabase(string $table, string $column): void
	{
		$wpDb = $this->getModule(\lucatume\WPBrowser\Module\WPDb::class);
		$dbh  = $wpDb->_getDbh();

		$stmt = $dbh->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
		$stmt->execute([ $column ]);
		$result = $stmt->fetch();

		$this->assertNotEmpty(
			$result,
			"Failed asserting that column '{$column}' exists in table '{$table}'."
		);
	}
}

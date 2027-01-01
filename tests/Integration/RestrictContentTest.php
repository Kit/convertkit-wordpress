<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for Restrict Content functionality.
 *
 * @since   2.4.2
 */
class RestrictContentTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Performs actions before each test.
	 *
	 * @since   2.4.2
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin.
		activate_plugins('convertkit/wp-convertkit.php');

		// Initialize the class we want to test.
		$this->resource = new \ConvertKit_Output_Restrict_Content();

		// Confirm initialization didn't result in an error.
		$this->assertNotInstanceOf(\WP_Error::class, $this->resource);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   2.4.2
	 */
	public function tearDown(): void
	{
		// Destroy the class we tested.
		unset($this->resource);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the Restrict Content enabled option is set to true when a published WordPress
	 * Post has the Restrict Content setting defined on the Post's creation.
	 *
	 * @since   3.0.4
	 */
	public function testRestrictContentEnabledOptionTrueWhenPublishedPostIsRestrictedOnCreation()
	{
		// Initialise class.
		$class = new \ConvertKit_Admin_Restrict_Content();

		// Delete any existing Restrict Content enabled option from the options table.
		delete_option($class->restrict_content_enabled_key);

		// Create a Post, restricting to a Kit Product.
		$post_id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_title'  => 'Restrict Content',
				'post_status' => 'publish',
				'meta_input'  => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Check that the Restrict Content enabled option is set to true.
		$this->assertTrue($class->restrict_content_enabled());

		// Trash the Post.
		wp_trash_post($post_id);

		// Check that the Restrict Content enabled option is set to false.
		$this->assertFalse($class->restrict_content_enabled());
	}

	/**
	 * Test that the Restrict Content enabled option is set to true when a published WordPress
	 * Post has the Restrict Content setting defined on the Post's update.
	 *
	 * @since   3.0.4
	 */
	public function testRestrictContentEnabledOptionTrueWhenPublishedPostIsRestrictedOnUpdate()
	{
		// Initialise class.
		$class = new \ConvertKit_Admin_Restrict_Content();

		// Delete any existing Restrict Content enabled option from the options table.
		delete_option($class->restrict_content_enabled_key);

		// Create a Post.
		$post_id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_title'  => 'Restrict Content',
				'post_status' => 'publish',
			]
		);

		// Check that the Restrict Content enabled option is set to false.
		$this->assertFalse($class->restrict_content_enabled());

		// Update the Post, restricting to a Kit Product.
		wp_update_post(
			[
				'ID'         => $post_id,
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

		// Check that the Restrict Content enabled option is set to true.
		$this->assertTrue($class->restrict_content_enabled());

		// Delete the Post.
		wp_delete_post($post_id, true);

		// Check that the Restrict Content enabled option is set to false.
		$this->assertFalse($class->restrict_content_enabled());
	}

	/**
	 * Test that the Restrict Content enabled option is set to true when a published WordPress
	 * Post has the Restrict Content setting removed on the Post's update.
	 *
	 * @since   3.0.4
	 */
	public function testRestrictContentEnabledOptionFalseWhenPublishedPostIsUnrestrictedOnUpdate()
	{
		// Initialise class.
		$class = new \ConvertKit_Admin_Restrict_Content();

		// Delete any existing Restrict Content enabled option from the options table.
		delete_option($class->restrict_content_enabled_key);

		// Create a Post, restricting to a Kit Product.
		$post_id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_title'  => 'Restrict Content',
				'post_status' => 'publish',
				'meta_input'  => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Check that the Restrict Content enabled option is set to true.
		$this->assertTrue($class->restrict_content_enabled());

		// Update the Post, removing the Restrict Content setting.
		wp_update_post(
			[
				'ID'         => $post_id,
				'meta_input' => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => '',
					],
				],
			]
		);

		// Check that the Restrict Content enabled option is set to false.
		$this->assertFalse($class->restrict_content_enabled());

		// Trash the Post.
		wp_trash_post($post_id);

		// Check that the Restrict Content enabled option is set to false.
		$this->assertFalse($class->restrict_content_enabled());
	}

	/**
	 * Test that permitted crawlers can access restricted content when the Permit Crawlers
	 * setting is enabled.
	 *
	 * @since   3.4.5
	 */
	public function testPermittedCrawlersCanAccessRestrictedContent()
	{
		// Store Credentials in Plugin's settings.
		$settings = new \ConvertKit_Settings();
		$settings->save(
			array(
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
				'token_expires' => ( time() + 10000 ),
			)
		);

		// Enable the Permit Crawlers setting.
		$restrict_content_settings = new \ConvertKit_Settings_Restrict_Content();
		$restrict_content_settings->save(
			array(
				'permit_crawlers' => 'on',
			)
		);

		// Create a Post, restricting to a Kit Product.
		$post_id = static::factory()->post->create(
			[
				'post_title' => 'Restrict Content: Crawlers',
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

		// Load the Post.
		$this->go_to(get_permalink($post_id));
		the_post();

		// Initialize the class' settings.
		$this->resource->initialize_classes();

		// Define crawler user agents and an IP address within each crawler's permitted IP addresses.
		$crawlers = [
			'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' => '34.100.182.96',
			'DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)' => '57.152.72.128',
		];

		foreach ($crawlers as $user_agent => $ip_address) {
			$_SERVER['HTTP_USER_AGENT'] = $user_agent;
			$_SERVER['REMOTE_ADDR']     = $ip_address;

			// Confirm the content is not restricted.
			$this->assertEquals('Member-only content.', $this->resource->maybe_restrict_content('Member-only content.'), $user_agent);
		}
	}

	/**
	 * Test that restricted content is not displayed when the Plugin has no credentials
	 * e.g. the access token was revoked and the credentials deleted.
	 *
	 * @since   3.5.1
	 */
	public function testRestrictedContentNotDisplayedWhenNoCredentials()
	{
		// Confirm the content is restricted.
		$this->assertContentRestricted($this->createRestrictedPostAndLoad());
	}

	/**
	 * Test that restricted content is not displayed when the Plugin's resources couldn't be
	 * fetched from Kit e.g. an API error.
	 *
	 * @since   3.5.1
	 */
	public function testRestrictedContentNotDisplayedWhenResourcesUnavailable()
	{
		// Store Credentials in Plugin's settings.
		$this->storeCredentials();

		// Remove the cached Products, as if they couldn't be fetched from Kit.
		delete_option('convertkit_products');
		update_option('convertkit_products_last_queried', time());

		// Confirm the content is restricted.
		$this->assertContentRestricted($this->createRestrictedPostAndLoad());
	}

	/**
	 * Test that restricted content is displayed when the Product it's restricted to
	 * no longer exists in Kit.
	 *
	 * @since   3.5.1
	 */
	public function testRestrictedContentDisplayedWhenResourceDeleted()
	{
		// Store Credentials in Plugin's settings.
		$this->storeCredentials();

		// Store no Products, as if the Product was deleted in Kit.
		update_option('convertkit_products', []);
		update_option('convertkit_products_last_queried', time());

		// Confirm the content is not restricted.
		$content = $this->createRestrictedPostAndLoad();
		$this->assertEquals($content, $this->resource->maybe_restrict_content($content));
	}

	/**
	 * Test that restricted content is not displayed when output in an AJAX request
	 * e.g. a Theme's "load more" button.
	 *
	 * @since   3.5.1
	 */
	public function testRestrictedContentNotDisplayedInAJAXRequest()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();

		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = static::factory()->post->create(
			[
				'post_content' => '<p>' . str_repeat('Preview ', 55) . 'Member-only content.</p>',
				'post_excerpt' => '', // Don't use the factory's excerpt, so the excerpt is generated from the content.
				'meta_input'   => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Register the content filter as if this were an AJAX request.
		add_filter('wp_doing_ajax', '__return_true');
		$this->resource->initialize_classes();
		$this->resource->register_ajax_content_filter();

		// Output the Post's content, as a Theme would in an AJAX request.
		$query = new \WP_Query([ 'p' => $post_id ]);
		$query->the_post();
		$output = apply_filters('the_content', get_the_content());
		wp_reset_postdata();

		// Confirm the content is restricted.
		$this->assertStringContainsString('Preview', $output);
		$this->assertStringNotContainsString('Member-only content.', $output);

		// Remove the content filter and AJAX override, so other tests aren't affected.
		remove_filter('the_content', [ $this->resource, 'maybe_restrict_content' ]);
		remove_filter('wp_doing_ajax', '__return_true');
	}

	/**
	 * Test that a 404 is displayed for the page of an attachment attached to a restricted Post,
	 * so its file URL isn't disclosed.
	 *
	 * @since   3.5.1
	 */
	public function testAttachmentPageNotDisplayedWhenAttachedToRestrictedPost()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();

		// Create an attachment attached to a restricted Post.
		$this->createRestrictedPostAndLoad();
		$attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => get_the_ID(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Load the attachment's page.
		$this->go_to(get_permalink($attachment_id));
		$this->resource->initialize_classes();
		$this->resource->maybe_restrict_attachment();

		// Confirm a 404 is displayed.
		$this->assertTrue(is_404());
	}

	/**
	 * Test that WordPress doesn't redirect a request for an attachment attached to a restricted Post
	 * (e.g. ?attachment_id=) to the attachment's permalink, which would disclose its file name.
	 *
	 * @since   3.5.8
	 */
	public function testAttachmentNotRedirectedWhenAttachedToRestrictedPost()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();

		// Create an attachment attached to a restricted Post.
		$this->createRestrictedPostAndLoad();
		$attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => get_the_ID(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Request the attachment by its ID.
		$this->go_to(add_query_arg('attachment_id', $attachment_id, home_url('/')));
		$this->resource->initialize_classes();
		$this->resource->maybe_restrict_attachment();

		// Confirm a 404 is displayed, and WordPress won't redirect to the attachment's permalink.
		$this->assertTrue(is_404());
		$this->assertFalse(has_action('template_redirect', 'redirect_canonical'));
	}

	/**
	 * Test that WordPress still redirects a request for an attachment attached to a Post that isn't restricted.
	 *
	 * @since   3.5.8
	 */
	public function testAttachmentRedirectedWhenAttachedToUnrestrictedPost()
	{
		// Create an attachment attached to a Post that isn't restricted.
		$attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'public-content.pdf',
				'post_parent'    => static::factory()->post->create(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Request the attachment by its ID.
		$this->go_to(add_query_arg('attachment_id', $attachment_id, home_url('/')));
		$this->resource->initialize_classes();
		$this->resource->maybe_restrict_attachment();

		// Confirm WordPress will still redirect to the attachment's permalink.
		$this->assertNotFalse(has_action('template_redirect', 'redirect_canonical'));
	}

	/**
	 * Test that an attachment's feed and embed don't display the attachment when it's attached to a restricted Post.
	 *
	 * @since   3.5.4
	 */
	public function testAttachmentFeedAndEmbedNotDisplayedWhenAttachedToRestrictedPost()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();

		// Create an attachment attached to a restricted Post.
		$this->createRestrictedPostAndLoad();
		$attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => get_the_ID(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Confirm the attachment's feed and embed display a 404, without the attachment.
		foreach ( [ add_query_arg('feed', 'rss2', get_permalink($attachment_id)), get_post_embed_url($attachment_id) ] as $url ) {
			$this->go_to($url);
			$this->resource->initialize_classes();
			$this->resource->maybe_restrict_attachment();
			$this->assertTrue(is_404());
			$this->assertFalse(is_feed());
			$this->assertFalse(is_embed());
			$this->assertFalse(have_posts());
		}
	}

	/**
	 * Test that a request for an attachment attached to a restricted Post by its Post Type and ID
	 * (?post_type=attachment&p=<ID>), as a page and a feed, displays a 404 without the attachment,
	 * as WordPress doesn't set is_attachment() for this request.
	 *
	 * @since   3.5.9
	 */
	public function testAttachmentByPostTypeAndIDNotDisplayedWhenAttachedToRestrictedPost()
	{
		$attachment_id = $this->createRestrictedAttachment();

		$url  = add_query_arg(
			[
				'post_type' => 'attachment',
				'p'         => $attachment_id,
			],
			home_url('/')
		);
		$feed = add_query_arg(
			[
				'feed'            => 'rss2',
				'withoutcomments' => 1,
			],
			$url
		);
		foreach ( [ $url, $feed ] as $request ) {
			$this->go_to($request);
			$this->resource->maybe_restrict_attachment();
			$this->assertTrue(is_404(), 'Request: ' . $request);
			$this->assertFalse(is_feed(), 'Request: ' . $request);
			$this->assertFalse(have_posts(), 'Request: ' . $request);
		}
	}

	/**
	 * Test that a request for an attachment attached to an unrestricted Post by its Post Type and ID is displayed.
	 *
	 * @since   3.5.9
	 */
	public function testAttachmentByPostTypeAndIDDisplayedWhenAttachedToUnrestrictedPost()
	{
		$attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'public-content.pdf',
				'post_parent'    => static::factory()->post->create(),
				'post_mime_type' => 'application/pdf',
			]
		);

		$this->go_to(
			add_query_arg(
				[
					'post_type' => 'attachment',
					'p'         => $attachment_id,
				],
				home_url('/')
			)
		);
		$this->resource->maybe_restrict_attachment();

		$this->assertFalse(is_404());
		$this->assertTrue(have_posts());
	}

	/**
	 * Test that the single attachment check runs on the `wp` action, which fires for every frontend request,
	 * including requests to wp-blog-header.php that don't run template_redirect.
	 *
	 * @since   3.5.9
	 */
	public function testAttachmentCheckRunsOnWPAction()
	{
		$this->assertNotFalse(has_action('wp', [ $this->resource, 'maybe_restrict_attachment' ]));
		$this->assertFalse(has_action('template_redirect', [ $this->resource, 'maybe_restrict_attachment' ]));
	}

	/**
	 * Test that feeds don't output the content, excerpt or enclosure of an attachment attached to a restricted Post,
	 * and do for an attachment attached to an unrestricted Post.
	 *
	 * @since   3.5.9
	 */
	public function testAttachmentFeedItemRestrictedWhenAttachedToRestrictedPost()
	{
		global $post;

		$restricted_id   = $this->createRestrictedAttachment();
		$unrestricted_id = static::factory()->attachment->create(
			[
				'file'           => 'public-content.pdf',
				'post_parent'    => static::factory()->post->create(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Setup the restricted attachment, as a feed's loop would.
		$post = get_post($restricted_id); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata($post);
		$this->assertEquals('', $this->resource->maybe_restrict_content_preview('<p>File link and description.</p>'));
		$this->assertEquals('', $this->resource->maybe_restrict_feed_excerpt('Description.'));
		$this->assertEquals('', $this->resource->maybe_restrict_feed_enclosure('<enclosure url="member-content.pdf" />'));

		// Setup the unrestricted attachment.
		$post = get_post($unrestricted_id); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata($post);
		$this->assertEquals('<p>File link and description.</p>', $this->resource->maybe_restrict_content_preview('<p>File link and description.</p>'));
		$this->assertEquals('<enclosure url="public-content.pdf" />', $this->resource->maybe_restrict_feed_enclosure('<enclosure url="public-content.pdf" />'));
	}

	/**
	 * Test that an attachment's oEmbed response is empty when it's attached to a restricted Post,
	 * and returned when it's attached to an unrestricted Post.
	 *
	 * @since   3.5.4
	 */
	public function testAttachmentOEmbedNotReturnedWhenAttachedToRestrictedPost()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();
		$this->resource->initialize_classes();

		// Create attachments attached to a restricted and an unrestricted Post.
		$restricted_attachment_id   = static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => $this->createRestrictedPost('<p>Memberonlyword</p>'),
				'post_mime_type' => 'application/pdf',
			]
		);
		$unrestricted_attachment_id = static::factory()->attachment->create(
			[
				'file'           => 'public-content.pdf',
				'post_parent'    => static::factory()->post->create(),
				'post_mime_type' => 'application/pdf',
			]
		);

		// Confirm only the unrestricted attachment's oEmbed response is returned.
		$this->assertFalse(get_oembed_response_data($restricted_attachment_id, 600));
		$this->assertIsArray(get_oembed_response_data($unrestricted_attachment_id, 600));
	}

	/**
	 * Test that a frontend search doesn't return a restricted Post when the search only matches
	 * its restricted content, and only displays the content preview when it does return it.
	 *
	 * @since   3.5.1
	 */
	public function testSearchResultsRestricted()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with no teaser or excerpt (the factory defines one by default), longer than the default excerpt length.
		$post_id = static::factory()->post->create(
			[
				'post_content' => '<p>' . str_repeat('Preview ', 55) . 'Memberonlyword.</p>',
				'post_excerpt' => '',
				'meta_input'   => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Search for a word in the restricted content, confirming the Post isn't returned.
		$this->go_to(home_url('?s=Memberonlyword'));
		$this->assertFalse(have_posts());

		// Search for a word in the content preview, confirming the Post is returned with only the content preview,
		// as a Theme would display it in search results.
		$this->go_to(home_url('?s=Preview'));
		$this->assertTrue(have_posts());
		the_post();
		$this->assertSame($post_id, get_the_ID());
		$this->assertStringNotContainsString('Memberonlyword', apply_filters('the_content', get_the_content()));
		$this->assertStringNotContainsString('Memberonlyword', get_the_excerpt());
	}

	/**
	 * Test that search results don't include a restricted Post when the search only matches its restricted
	 * content, and the Post has a manual excerpt, which is the only preview displayed to visitors.
	 *
	 * @since   3.5.3
	 */
	public function testSearchResultsRestrictedWithManualExcerpt()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with a manual excerpt and no Read More tag.
		$post_id = $this->createRestrictedPost(
			'<p>Memberonlyword opens the paid analysis. ' . str_repeat('Hidden ', 60) . '</p>',
			'Public teaser line'
		);

		// Confirm a search for the restricted content's first words doesn't return the Post.
		$this->go_to(home_url('?p=' . $post_id . '&s=Memberonlyword'));
		$this->assertFalse(have_posts());
		$this->go_to(home_url('?p=' . $post_id . '&s=' . rawurlencode('"Memberonlyword opens the paid"')));
		$this->assertFalse(have_posts());
		$this->assertSame([], $this->searchUsingRESTAPI('Memberonlyword', $post_id));

		// Confirm a search for the manual excerpt returns the Post.
		$this->go_to(home_url('?p=' . $post_id . '&s=' . rawurlencode('"Public teaser"')));
		$this->assertTrue(have_posts());
		$this->assertSame([ $post_id ], $this->searchUsingRESTAPI('teaser', $post_id));
	}

	/**
	 * Test that search results don't include a restricted Post when the search only matches a block
	 * that WordPress excludes from the excerpt, which is the preview displayed to visitors.
	 *
	 * @since   3.5.3
	 */
	public function testSearchResultsRestrictedWithBlockExcludedFromExcerpt()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post starting with a Code block, which WordPress excludes from excerpts.
		$post_id = $this->createRestrictedPost(
			'<!-- wp:code --><pre class="wp-block-code"><code>Memberonlyword</code></pre><!-- /wp:code --><!-- wp:paragraph --><p>Preview</p><!-- /wp:paragraph -->'
		);

		// Confirm the excerpt displayed to visitors doesn't include the Code block.
		$this->assertStringNotContainsString('Memberonlyword', get_the_excerpt($post_id));

		// Confirm a search for the Code block doesn't return the Post, and a search for the excerpt does.
		$this->go_to(home_url('?p=' . $post_id . '&s=Memberonlyword'));
		$this->assertFalse(have_posts());
		$this->go_to(home_url('?p=' . $post_id . '&s=Preview'));
		$this->assertTrue(have_posts());
	}

	/**
	 * Test that search results don't include a restricted Post when the search only matches the content
	 * before the Read More tag, and the teaser is hidden.
	 *
	 * @since   3.5.3
	 */
	public function testSearchResultsRestrictedWithNoTeaser()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with a hidden teaser.
		$post_id = $this->createRestrictedPost('<p>Teaserword</p><!--more--><!--noteaser--><p>Memberonlyword</p>');

		// Confirm a search for the hidden teaser doesn't return the Post.
		$this->go_to(home_url('?p=' . $post_id . '&s=Teaserword'));
		$this->assertFalse(have_posts());
	}

	/**
	 * Test that search results don't include a restricted Post when the search only matches a later page
	 * of the paginated Post, as only the first page is previewed.
	 *
	 * @since   3.5.3
	 */
	public function testSearchResultsRestrictedWithPagination()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with two pages.
		$post_id = $this->createRestrictedPost('<p>Pageoneword</p><!--nextpage--><p>Memberonlyword</p>');

		// Confirm a search for the second page doesn't return the Post, and a search for the first page does.
		$this->assertSame([], $this->searchUsingRESTAPI('Memberonlyword', $post_id));
		$this->assertSame([ $post_id ], $this->searchUsingRESTAPI('Pageoneword', $post_id));
	}

	/**
	 * Test that search results don't include a restricted Post when the search only matches a later page
	 * of a Post paginated using the Page Break block.
	 *
	 * @since   3.5.3
	 */
	public function testSearchResultsRestrictedWithPageBreakBlock()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with two pages, using the Page Break block.
		$post_id = $this->createRestrictedPost('<!-- wp:paragraph --><p>Pageoneword</p><!-- /wp:paragraph --><!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage --><!-- wp:paragraph --><p>Memberonlyword</p><!-- /wp:paragraph -->');

		// Confirm a search for the second page doesn't return the Post, and a search for the first page does.
		$this->assertSame([], $this->searchUsingRESTAPI('Memberonlyword', $post_id));
		$this->assertSame([ $post_id ], $this->searchUsingRESTAPI('Pageoneword', $post_id));
	}

	/**
	 * Test that the Latest Posts block, displaying excerpts longer than the default excerpt length,
	 * only displays the content preview of a restricted Post.
	 *
	 * @since   3.5.3
	 */
	public function testLatestPostsBlockExcerptRestricted()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$this->createRestrictedPost('<p>' . str_repeat('Preview ', 60) . 'Memberonlyword.</p>');

		// Load a Page displaying the Latest Posts block with the maximum excerpt length.
		$output = $this->loadPageAndGetContent('<!-- wp:latest-posts {"postsToShow":1,"displayPostContent":true,"excerptLength":100} /-->');

		// Confirm only the content preview is displayed.
		$this->assertStringContainsString('Preview', $output);
		$this->assertStringNotContainsString('Memberonlyword', $output);
	}

	/**
	 * Test that the Latest Posts block, displaying the full content of Posts, only displays the content preview
	 * of restricted Posts, and the full content of other Posts.
	 *
	 * @since   3.5.3
	 */
	public function testLatestPostsBlockFullContentRestricted()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create an unrestricted Post, a restricted Post with a Read More tag, and a restricted Post with no teaser or excerpt.
		static::factory()->post->create(
			[
				'post_content' => '<!-- wp:paragraph --><p>Publicword</p><!-- /wp:paragraph -->',
				'post_date'    => '2026-01-01 00:00:00',
			]
		);
		$teaser_post_id = $this->createRestrictedPost(
			'<!-- wp:paragraph --><p>Teaserword</p><!-- /wp:paragraph --><!-- wp:more --><!--more--><!-- /wp:more --><!-- wp:paragraph --><p>Memberonlyword</p><!-- /wp:paragraph -->'
		);
		$this->createRestrictedPost('<!-- wp:paragraph --><p>' . str_repeat('Preview ', 60) . 'Secondmemberonlyword.</p><!-- /wp:paragraph -->');

		// Load a Page displaying the Latest Posts block with the full content of Posts.
		$output = $this->loadPageAndGetContent('<!-- wp:latest-posts {"postsToShow":3,"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->');

		// Confirm only the content previews of restricted Posts are displayed, and the full content of the unrestricted Post.
		$this->assertStringContainsString('Publicword', $output);
		$this->assertStringContainsString('Teaserword', $output);
		$this->assertStringContainsString('Preview', $output);
		$this->assertStringNotContainsString('Memberonlyword', $output);
		$this->assertStringNotContainsString('Secondmemberonlyword', $output);

		// Confirm the restricted Post's content wasn't changed elsewhere.
		$this->assertStringContainsString('Memberonlyword', get_post($teaser_post_id)->post_content);
		$this->assertStringContainsString('Memberonlyword', get_post_field('post_content', $teaser_post_id));
	}

	/**
	 * Test that the Post Excerpt block, displaying an excerpt longer than the default excerpt length,
	 * only displays the content preview of a restricted Post.
	 *
	 * @since   3.5.3
	 */
	public function testPostExcerptBlockRestricted()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = $this->createRestrictedPost('<p>' . str_repeat('Preview ', 60) . 'Memberonlyword.</p>');

		// Load a Page displaying the Post using the Post Excerpt block with the maximum excerpt length.
		$output = $this->loadPageAndGetContent(
			'<!-- wp:query {"queryId":1,"query":{"perPage":1,"postType":"post","inherit":false,"include":[' . $post_id . ']}} -->' .
			'<div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-excerpt {"excerptLength":100} /--><!-- /wp:post-template --></div>' .
			'<!-- /wp:query -->'
		);

		// Confirm only the content preview is displayed.
		$this->assertStringContainsString('Preview', $output);
		$this->assertStringNotContainsString('Memberonlyword', $output);
	}

	/**
	 * Test that the second page of a paginated restricted Post doesn't display its content as the content preview.
	 *
	 * @since   3.5.3
	 */
	public function testPaginatedPostRestricted()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with two pages.
		$post_id = static::factory()->post->create(
			[
				'post_content' => '<p>Pageoneword</p><!--nextpage--><p>Memberonlyword</p>',
				'post_excerpt' => '',
				'meta_input'   => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Confirm the first page displays the content preview.
		$this->go_to(get_permalink($post_id));
		the_post();
		$this->resource->initialize_classes();
		$this->assertStringContainsString('Pageoneword', apply_filters('the_content', get_the_content()));

		// Confirm the second page doesn't display its restricted content.
		$this->go_to(add_query_arg('page', 2, get_permalink($post_id)));
		the_post();
		$output = apply_filters('the_content', get_the_content());
		$this->assertStringNotContainsString('Memberonlyword', $output);
		$this->assertStringContainsString('convertkit-restrict-content', $output);
	}

	/**
	 * Test that the second page of a restricted Post paginated using the Page Break block doesn't display
	 * its content as the content preview.
	 *
	 * @since   3.5.3
	 */
	public function testPaginatedPostRestrictedWithPageBreakBlock()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with two pages, using the Page Break block.
		$post_id = $this->createRestrictedPost('<!-- wp:paragraph --><p>Pageoneword</p><!-- /wp:paragraph --><!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage --><!-- wp:paragraph --><p>Memberonlyword</p><!-- /wp:paragraph -->');

		// Confirm the first page displays the content preview.
		$this->go_to(get_permalink($post_id));
		the_post();
		$this->resource->initialize_classes();
		$this->assertStringContainsString('Pageoneword', apply_filters('the_content', get_the_content()));

		// Confirm the second page doesn't display its restricted content.
		$this->go_to(add_query_arg('page', 2, get_permalink($post_id)));
		the_post();
		$output = apply_filters('the_content', get_the_content());
		$this->assertStringNotContainsString('Memberonlyword', $output);
		$this->assertStringContainsString('convertkit-restrict-content', $output);
	}

	/**
	 * Test that a frontend request for a restricted Post with a search term doesn't return the Post
	 * when the search only matches its restricted content, as WordPress applies the search term
	 * even though the request isn't a search.
	 *
	 * @since   3.5.2
	 */
	public function testSearchResultsRestrictedWithPostID()
	{
		// Store Credentials and the Product in Plugin's settings.
		$this->storeCredentials();
		$this->storeProduct();
		WP_ConvertKit()->get_class('output_restrict_content')->initialize_classes();

		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = static::factory()->post->create(
			[
				'post_content' => '<p>' . str_repeat('Preview ', 55) . 'Memberonlyword.</p>',
				'post_excerpt' => '',
				'meta_input'   => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Request the Post with a word in the restricted content, confirming the Post isn't returned.
		$this->go_to(home_url('?p=' . $post_id . '&s=Memberonlyword'));
		$this->assertFalse(have_posts());

		// Request the Post with a word in the content preview, confirming the Post is returned.
		$this->go_to(home_url('?p=' . $post_id . '&s=Preview'));
		$this->assertTrue(have_posts());
	}

	/**
	 * Test that IP addresses 34.100.182.96 through .111 (i.e. in the CIDR range /28)
	 * are returned as true by the ip_in_range() function.
	 *
	 * @since   2.4.2
	 */
	public function testIPAddressInRange()
	{
		for ($i = 96; $i <= 111; $i++) {
			$this->assertTrue($this->resource->ip_in_range('34.100.182.' . $i, '34.100.182.96/28'));
		}
	}

	/**
	 * Test that IP address 34.100.182.112 in the range 34.100.182.96/28
	 * are returned as false by the ip_in_range() function.
	 *
	 * @since   2.4.2
	 */
	public function testIPAddressOutsideRange()
	{
		$this->assertFalse($this->resource->ip_in_range('34.100.182.112', '34.100.182.96/28'));
	}

	/**
	 * Test that invalid IP addresses are returned as false by the ip_in_range() function.
	 *
	 * @since   2.4.2
	 */
	public function testInvalidIPAddresses()
	{
		$this->assertFalse($this->resource->ip_in_range('0.0.0.0', '34.100.182.96/28'));
		$this->assertFalse($this->resource->ip_in_range('999.999.999.999', '34.100.182.96/28'));
		$this->assertFalse($this->resource->ip_in_range('not-an-ip-address', '34.100.182.96/28'));
	}

	/**
	 * Test that invalid ranges return false by the ip_in_range() function.
	 *
	 * @since   2.4.2
	 */
	public function testInvalidRanges()
	{
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '34.100.182.96'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '34.100.182.96/999'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '34.100.182.96/not-a-range'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '0.0.0.0'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', 'not-an-ip-address'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '999.999.999.999/999'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', '999.999.999.999/not-a-range'));
		$this->assertFalse($this->resource->ip_in_range('34.100.182.96', 'not-an-ip-address/not-a-range'));
	}

	/**
	 * Creates a Post restricted to the Product, with the given content and excerpt.
	 *
	 * @since   3.5.3
	 *
	 * @param   string $content    Post content.
	 * @param   string $excerpt    Post excerpt.
	 * @return  int
	 */
	private function createRestrictedPost($content, $excerpt = '')
	{
		return static::factory()->post->create(
			[
				'post_content' => $content,
				'post_excerpt' => $excerpt,
				'meta_input'   => [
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
	 * Searches Posts using the REST API, limited to the given Post, returning the IDs of matching Posts.
	 *
	 * @since   3.5.3
	 *
	 * @param   string $search     Search terms.
	 * @param   int    $post_id    Post ID.
	 * @return  array
	 */
	private function searchUsingRESTAPI($search, $post_id)
	{
		$request = new \WP_REST_Request('GET', '/wp/v2/posts');
		$request->set_query_params(
			[
				'search'  => $search,
				'include' => [ $post_id ],
				'_fields' => 'id',
			]
		);
		return wp_list_pluck(rest_do_request($request)->get_data(), 'id');
	}

	/**
	 * Creates a Page with the given content, loads it and returns its content, as a Theme would display it.
	 *
	 * @since   3.5.3
	 *
	 * @param   string $content    Page content.
	 * @return  string
	 */
	private function loadPageAndGetContent($content)
	{
		$page_id = static::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => $content,
			]
		);

		$this->go_to(get_permalink($page_id));
		the_post();
		$this->resource->initialize_classes();
		return apply_filters('the_content', get_the_content());
	}

	/**
	 * Stores credentials in the Plugin's settings.
	 *
	 * @since   3.5.1
	 */
	private function storeCredentials()
	{
		$settings = new \ConvertKit_Settings();
		$settings->save(
			array(
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
				'token_expires' => ( time() + 10000 ),
			)
		);
	}

	/**
	 * Stores the Product that Posts are restricted to, so it exists without querying the API.
	 *
	 * @since   3.5.1
	 */
	private function storeProduct()
	{
		update_option(
			'convertkit_products',
			[
				$_ENV['CONVERTKIT_API_PRODUCT_ID'] => [
					'id'        => (int) $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					'name'      => 'Product',
					'url'       => 'https://example.com',
					'published' => true,
				],
			]
		);
		update_option('convertkit_products_last_queried', time());
	}

	/**
	 * Creates a Post restricted to a Kit Product, loads it and returns its content.
	 *
	 * @since   3.5.1
	 *
	 * @return  string
	 */
	private function createRestrictedPostAndLoad()
	{
		$content = '<p>Teaser content.</p><!--more--><p>Member-only content.</p>';
		$post_id = static::factory()->post->create(
			[
				'post_content' => $content,
				'meta_input'   => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => '',
						'restrict_content' => 'product_' . $_ENV['CONVERTKIT_API_PRODUCT_ID'],
					],
				],
			]
		);

		// Load the Post.
		$this->go_to(get_permalink($post_id));
		the_post();

		// Initialize the class' settings.
		$this->resource->initialize_classes();

		return $content;
	}

	/**
	 * Creates an attachment attached to a restricted Post, storing credentials and the Product it's restricted to.
	 *
	 * @since   3.5.9
	 *
	 * @return  int
	 */
	private function createRestrictedAttachment()
	{
		$this->storeCredentials();
		$this->storeProduct();
		$this->createRestrictedPostAndLoad();

		return static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => get_the_ID(),
				'post_mime_type' => 'application/pdf',
			]
		);
	}

	/**
	 * Asserts that the given content is restricted, displaying the teaser and not the member-only content.
	 *
	 * @since   3.5.1
	 *
	 * @param   string $content    Post content.
	 */
	private function assertContentRestricted($content)
	{
		$output = $this->resource->maybe_restrict_content($content);
		$this->assertStringContainsString('Teaser content.', $output);
		$this->assertStringNotContainsString('Member-only content.', $output);
	}
}

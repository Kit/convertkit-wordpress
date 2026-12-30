<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPRestApiTestCase;

/**
 * Tests for the REST API Restrict Content routes.
 *
 * @since   3.1.9
 */
class RESTAPIRestrictContentTest extends WPRestApiTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * Holds the ConvertKit Settings class.
	 *
	 * @since   3.1.9
	 *
	 * @var     ConvertKit_Settings
	 */
	private $settings;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.1.9
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin, to include the Plugin's constants in tests.
		activate_plugins('convertkit/wp-convertkit.php');

		// Store Credentials in Plugin's settings.
		$this->settings = new \ConvertKit_Settings();
		$this->settings->save(
			array(
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
				'token_expires' => ( time() + 10000 ),
			)
		);

		// Reload the Member Content class' settings, as they were loaded before credentials were stored.
		WP_ConvertKit()->get_class( 'output_restrict_content' )->initialize_classes();

		// Store the Product the Post is restricted to, so it exists without querying the API.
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
		update_option( 'convertkit_products_last_queried', time() );

		// Make requests as a visitor.
		wp_set_current_user( 0 );

		// Reset the REST API server, so rest_api_init runs in this test and registers the Plugin's REST API filters.
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.1.9
	 */
	public function tearDown(): void
	{
		// Delete Credentials from Plugin's settings.
		$this->settings->delete_credentials();
		parent::tearDown();
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Form ID and subscriber
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationForm()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => $_ENV['CONVERTKIT_API_SUBSCRIBER_EMAIL'],
				'convertkit_resource_type' => 'form',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_FORM_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data has the expected keys and data.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Form ID and an invalid subscriber email is given
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationFormInvalidEmail()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => 'fail@kit.com',
				'convertkit_resource_type' => 'form',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_FORM_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data is the same as for a subscriber, so the response can't be used to check
		// whether an email address is subscribed.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Tag ID and subscriber
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationTag()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => $_ENV['CONVERTKIT_API_SUBSCRIBER_EMAIL'],
				'convertkit_resource_type' => 'tag',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_TAG_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data has the expected keys and data.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Tag ID and an invalid subscriber email is given
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationTagInvalidEmail()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => 'fail@kit.com',
				'convertkit_resource_type' => 'tag',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_TAG_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data is the same as for a subscriber, so the response can't be used to check
		// whether an email address is subscribed.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Product ID and subscriber
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationProduct()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => $_ENV['CONVERTKIT_API_SUBSCRIBER_EMAIL'],
				'convertkit_resource_type' => 'product',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_PRODUCT_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data has the expected keys and data.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the /wp-json/kit/v1/restrict-content/subscriber-authentication REST API route when
	 * requesting the subscriber authentication email to be sent for a given Product ID and an invalid subscriber email is given
	 *
	 * @since   3.1.0
	 */
	public function testRestrictContentSubscriberAuthenticationProductInvalidEmail()
	{
		// Create a restricted Post, so Member Content is configured on the site and subscribers can log in.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		// Build request.
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'         => 'fail@kit.com',
				'convertkit_resource_type' => 'product',
				'convertkit_resource_id'   => $_ENV['CONVERTKIT_API_PRODUCT_ID'],
				'convertkit_post_id'       => $post_id,
			]
		);

		// Send request.
		$response = rest_get_server()->dispatch( $request );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		// Assert response data is the same as for a subscriber, so the response can't be used to check
		// whether an email address is subscribed.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
	}

	/**
	 * Test that the WordPress REST API returns the content preview, and not the full content,
	 * for a Post restricted by Member Content when requested by a visitor.
	 *
	 * @since   3.4.8
	 */
	public function testRESTAPIPostContentRestricted()
	{
		// Create a restricted Post with a teaser.
		$post_id = $this->createRestrictedPost( 'post', '<p>Teaser content.</p><!--more--><p>Member-only content.</p>' );

		// Request the Post as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/posts/' . $post_id );

		// Assert only the teaser is returned.
		$this->assertStringContainsString( 'Teaser content.', $data['content']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data['content']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns the excerpt, and not the full content,
	 * for a Page restricted by Member Content with no teaser when requested by a visitor.
	 *
	 * @since   3.4.8
	 */
	public function testRESTAPIPageContentRestricted()
	{
		// Create a restricted Page with an excerpt.
		$post_id = $this->createRestrictedPost( 'page', '<p>Member-only content.</p>', 'Excerpt content.' );

		// Request the Page as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/pages/' . $post_id );

		// Assert only the excerpt is returned.
		$this->assertStringContainsString( 'Excerpt content.', $data['content']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data['content']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API does not return the full content of a Post restricted
	 * by Member Content when requesting a collection of Posts as a visitor.
	 *
	 * @since   3.4.8
	 */
	public function testRESTAPIPostsCollectionContentRestricted()
	{
		// Create a restricted Post with a teaser.
		$post_id = $this->createRestrictedPost( 'post', '<p>Teaser content.</p><!--more--><p>Member-only content.</p>' );

		// Request the Posts as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/posts', [ 'include' => [ $post_id ] ] );

		// Assert only the teaser is returned.
		$this->assertCount( 1, $data );
		$this->assertStringContainsString( 'Teaser content.', $data[0]['content']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data[0]['content']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns an excerpt built from the content preview, and not
	 * from the full content, for a Post restricted by Member Content with no teaser or excerpt
	 * when requested by a visitor using the excerpt_length parameter.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIPostExcerptRestricted()
	{
		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = $this->createRestrictedPost( 'post', '<p>' . str_repeat( 'Preview ', 55 ) . 'Member-only content.</p>' );

		// Request the Post as a visitor, with an excerpt length covering the full content.
		$data = $this->getRESTAPIPost( '/wp/v2/posts/' . $post_id, [ 'excerpt_length' => 1000 ] );

		// Assert the full content is not returned in the content or excerpt.
		$this->assertStringContainsString( 'Preview', $data['excerpt']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data['content']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data['excerpt']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns an excerpt built from the content preview
	 * for a Post restricted by Member Content when the _fields parameter excludes the content.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIPostExcerptRestrictedWhenContentExcluded()
	{
		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = $this->createRestrictedPost( 'post', '<p>' . str_repeat( 'Preview ', 55 ) . 'Member-only content.</p>' );

		// Request the Posts as a visitor, only including the ID and excerpt.
		$data = $this->getRESTAPIPost(
			'/wp/v2/posts',
			[
				'include'        => [ $post_id ],
				'_fields'        => 'id,excerpt',
				'excerpt_length' => 1000,
			]
		);

		// Assert the full content is not returned in the excerpt.
		$this->assertCount( 1, $data );
		$this->assertArrayNotHasKey( 'content', $data[0] );
		$this->assertStringContainsString( 'Preview', $data[0]['excerpt']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data[0]['excerpt']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns the Post's manually defined excerpt
	 * for a Post restricted by Member Content when requested by a visitor.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIPostManualExcerptNotChanged()
	{
		// Create a restricted Post with an excerpt.
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>', 'Excerpt content.' );

		// Request the Post as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/posts/' . $post_id );

		// Assert the manually defined excerpt is returned.
		$this->assertStringContainsString( 'Excerpt content.', $data['excerpt']['rendered'] );
		$this->assertStringNotContainsString( 'Member-only content.', $data['excerpt']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API only returns the ID of an attachment attached to a Post
	 * restricted by Member Content when requested by a visitor, so its file URL isn't disclosed.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIAttachmentRestricted()
	{
		// Create an attachment attached to a restricted Post.
		$attachment_id = $this->createAttachment( $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' ) );

		// Request the attachment and attachments as a visitor.
		$data       = $this->getRESTAPIPost( '/wp/v2/media/' . $attachment_id );
		$collection = $this->getRESTAPIPost( '/wp/v2/media', [ 'include' => [ $attachment_id ] ] );

		// Assert only the attachment's ID is returned, and the attachment is excluded from collections.
		$this->assertSame( [ 'id' => $attachment_id ], $data );
		$this->assertSame( [], $collection );
	}

	/**
	 * Test that the WordPress REST API excludes an attachment attached to a Post restricted by Member Content
	 * from media collections requested by a visitor, including the total count, so its file name, type
	 * and upload date can't be discovered using the collection's filters.
	 *
	 * @since   3.5.8
	 */
	public function testRESTAPIAttachmentsCollectionExcludesRestrictedAttachments()
	{
		// Create an attachment attached to a restricted Post.
		$post_id       = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );
		$attachment_id = $this->createAttachment( $post_id );

		// Request attachments as a visitor, using each filter that could disclose the attachment's details.
		$filters = [
			[ 'parent' => [ $post_id ] ],
			[
				'include' => [ $attachment_id ],
				'search'  => 'member-content',
			],
			[
				'include'   => [ $attachment_id ],
				'mime_type' => 'application/pdf',
			],
			[
				'include' => [ $attachment_id ],
				'after'   => '2000-01-01T00:00:00',
			],
		];
		foreach ( $filters as $params ) {
			$response = $this->dispatchRESTAPIRequest( '/wp/v2/media', $params );

			// Assert the attachment is excluded from the results and the total count.
			$this->assertSame( [], $response->get_data() );
			$this->assertSame( 0, $response->get_headers()['X-WP-Total'] );
		}
	}

	/**
	 * Test that the WordPress REST API includes an attachment attached to a Post restricted by Member Content
	 * in media collections requested by a user who can edit the Post.
	 *
	 * @since   3.5.8
	 */
	public function testRESTAPIAttachmentsCollectionIncludesRestrictedAttachmentsForEditor()
	{
		// Create an attachment attached to a restricted Post.
		$post_id       = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );
		$attachment_id = $this->createAttachment( $post_id );

		// Request the Post's attachments as an editor.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$collection = $this->getRESTAPIPost( '/wp/v2/media', [ 'parent' => [ $post_id ] ] );

		// Assert the attachment is returned.
		$this->assertCount( 1, $collection );
		$this->assertSame( $attachment_id, $collection[0]['id'] );
		$this->assertArrayHasKey( 'source_url', $collection[0] );
	}

	/**
	 * Test that the WordPress REST API includes an attachment attached to a Post that is not
	 * restricted by Member Content in media collections.
	 *
	 * @since   3.5.8
	 */
	public function testRESTAPIAttachmentsCollectionIncludesUnrestrictedAttachments()
	{
		// Create an attachment attached to a restricted Post, and one attached to a Post that isn't restricted.
		$this->createAttachment( $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' ) );
		$post_id       = static::factory()->post->create( [ 'post_content' => '<p>Public content.</p>' ] );
		$attachment_id = $this->createAttachment( $post_id );

		// Request the Post's attachments as a visitor.
		$collection = $this->getRESTAPIPost( '/wp/v2/media', [ 'parent' => [ $post_id ] ] );

		// Assert the attachment is returned.
		$this->assertCount( 1, $collection );
		$this->assertSame( $attachment_id, $collection[0]['id'] );
		$this->assertArrayHasKey( 'source_url', $collection[0] );
	}

	/**
	 * Test that the WordPress REST API returns an attachment attached to a Post restricted
	 * by Member Content when requested by a user who can edit the Post.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIAttachmentNotRestrictedForEditor()
	{
		// Create an attachment attached to a restricted Post.
		$attachment_id = $this->createAttachment( $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' ) );

		// Request the attachment as an editor.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$data = $this->getRESTAPIPost( '/wp/v2/media/' . $attachment_id );

		// Assert the attachment's file URL is returned.
		$this->assertArrayHasKey( 'source_url', $data );
	}

	/**
	 * Test that the WordPress REST API returns an attachment attached to a Post
	 * that is not restricted by Member Content.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPIAttachmentNotRestricted()
	{
		// Create an attachment attached to a Post.
		$attachment_id = $this->createAttachment( static::factory()->post->create( [ 'post_content' => '<p>Public content.</p>' ] ) );

		// Request the attachment as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/media/' . $attachment_id );

		// Assert the attachment's file URL is returned.
		$this->assertArrayHasKey( 'source_url', $data );
	}

	/**
	 * Test that the WordPress REST API doesn't return a Post restricted by Member Content in search
	 * results when the search only matches its restricted content, including the total count.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPISearchExcludesRestrictedContentMatches()
	{
		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$this->createRestrictedPost( 'post', '<p>' . str_repeat( 'Preview ', 55 ) . 'Memberonlyword.</p>' );

		// Search as a visitor for a word in the restricted content.
		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_query_params( [ 'search' => 'Memberonlyword' ] );
		$response = rest_get_server()->dispatch( $request );

		// Assert the Post isn't returned or counted.
		$this->assertSame( [], $response->get_data() );
		$this->assertSame( 0, $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Test that the WordPress REST API doesn't return a Post restricted by Member Content in search
	 * results when the search only matches its restricted content and the include parameter is used,
	 * as WordPress ignores post__not_in when post__in is used.
	 *
	 * @since   3.5.2
	 */
	public function testRESTAPISearchExcludesRestrictedContentMatchesWithInclude()
	{
		// Create a restricted Post with no teaser or excerpt, longer than the default excerpt length.
		$post_id = $this->createRestrictedPost( 'post', '<p>' . str_repeat( 'Preview ', 55 ) . 'Memberonlyword.</p>' );

		// Search Posts as a visitor for a word in the restricted content, including the Post's ID.
		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_query_params(
			[
				'search'  => 'Memberonlyword',
				'include' => [ $post_id ],
			]
		);
		$response = rest_get_server()->dispatch( $request );

		// Assert the Post isn't returned or counted.
		$this->assertSame( [], $response->get_data() );
		$this->assertSame( 0, $response->get_headers()['X-WP-Total'] );

		// Assert the search endpoint doesn't return the Post.
		$this->assertSame(
			[],
			$this->getRESTAPIPost(
				'/wp/v2/search',
				[
					'search'  => 'Memberonlyword',
					'include' => [ $post_id ],
				]
			)
		);

		// Assert the Post is returned when searching for a word in the content preview.
		$data = $this->getRESTAPIPost(
			'/wp/v2/posts',
			[
				'search'  => 'Preview',
				'include' => [ $post_id ],
			]
		);
		$this->assertCount( 1, $data );
		$this->assertSame( $post_id, $data[0]['id'] );
	}

	/**
	 * Test that the WordPress REST API returns a Post restricted by Member Content in search
	 * results when the search matches its title, excerpt or content preview.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPISearchIncludesRestrictedContentPreviewMatches()
	{
		// Create a restricted Post with a teaser.
		$post_id = $this->createRestrictedPost( 'post', '<p>Teaserword content.</p><!--more--><p>Memberonlyword content.</p>' );

		// Search as a visitor for a word in the teaser.
		$data = $this->getRESTAPIPost( '/wp/v2/posts', [ 'search' => 'Teaserword' ] );

		// Assert the Post is returned, without its restricted content.
		$this->assertCount( 1, $data );
		$this->assertSame( $post_id, $data[0]['id'] );
		$this->assertStringNotContainsString( 'Memberonlyword', $data[0]['content']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns a Post restricted by Member Content in search
	 * results when the search matches its restricted content and the user can edit the Post.
	 *
	 * @since   3.5.1
	 */
	public function testRESTAPISearchIncludesRestrictedContentMatchesForEditor()
	{
		// Create a restricted Post with a teaser.
		$post_id = $this->createRestrictedPost( 'post', '<p>Teaser content.</p><!--more--><p>Memberonlyword content.</p>' );

		// Search as an editor for a word in the restricted content.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$data = $this->getRESTAPIPost( '/wp/v2/posts', [ 'search' => 'Memberonlyword' ] );

		// Assert the Post is returned.
		$this->assertCount( 1, $data );
		$this->assertSame( $post_id, $data[0]['id'] );
	}

	/**
	 * Test that the WordPress REST API returns the full content of a Post restricted
	 * by Member Content when requested by a user who can edit the Post.
	 *
	 * @since   3.4.8
	 */
	public function testRESTAPIPostContentNotRestrictedForEditor()
	{
		// Create a restricted Post with a teaser.
		$post_id = $this->createRestrictedPost( 'post', '<p>Teaser content.</p><!--more--><p>Member-only content.</p>' );

		// Request the Post as an editor.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$data = $this->getRESTAPIPost( '/wp/v2/posts/' . $post_id );

		// Assert the full content is returned.
		$this->assertStringContainsString( 'Member-only content.', $data['content']['rendered'] );
	}

	/**
	 * Test that the WordPress REST API returns the full content of a Post that is not
	 * restricted by Member Content.
	 *
	 * @since   3.4.8
	 */
	public function testRESTAPIPostContentNotRestricted()
	{
		// Create a Post.
		$post_id = static::factory()->post->create( [ 'post_content' => '<p>Public content.</p>' ] );

		// Request the Post as a visitor.
		$data = $this->getRESTAPIPost( '/wp/v2/posts/' . $post_id );

		// Assert the full content is returned.
		$this->assertStringContainsString( 'Public content.', $data['content']['rendered'] );
	}

	/**
	 * Test that the subscriber verification route doesn't disclose the permalink of an attachment
	 * on a restricted Post, when an invalid code is submitted for the attachment's ID.
	 *
	 * @since   3.5.9
	 */
	public function testRestrictContentSubscriberVerificationDoesNotDiscloseAttachmentSlug()
	{
		$attachment_id = $this->createAttachmentWithSlug();

		$data = $this->dispatchSubscriberVerificationRequest( $attachment_id );

		$this->assertFalse( $data['success'] );
		$this->assertStringNotContainsString( 'course-workbook', $data['data'] );
		$this->assertStringContainsString( 'action="' . esc_attr( add_query_arg( [ 'convertkit_login' => 1 ], home_url( '/' ) ) ) . '"', $data['data'] );
	}

	/**
	 * Test that the subscriber authentication route doesn't disclose the permalink of an attachment
	 * on a restricted Post, when the attachment's ID is submitted.
	 *
	 * @since   3.5.9
	 */
	public function testRestrictContentSubscriberAuthenticationDoesNotDiscloseAttachmentSlug()
	{
		$attachment_id = $this->createAttachmentWithSlug();

		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-authentication' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'convertkit_email'   => $_ENV['CONVERTKIT_API_SUBSCRIBER_EMAIL'],
				'convertkit_post_id' => $attachment_id,
			]
		);
		$data = rest_get_server()->dispatch( $request )->get_data();

		$this->assertStringNotContainsString( 'course-workbook', $data['data'] );
	}

	/**
	 * Test that the subscriber verification route's form action is a published restricted Post's permalink.
	 *
	 * @since   3.5.9
	 */
	public function testRestrictContentSubscriberVerificationFormActionIsPostPermalink()
	{
		$this->set_permalink_structure( '/%postname%/' );
		$post_id = $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' );

		$data = $this->dispatchSubscriberVerificationRequest( $post_id );

		$this->assertStringContainsString( 'action="' . esc_attr( add_query_arg( [ 'convertkit_login' => 1 ], get_permalink( $post_id ) ) ) . '"', $data['data'] );
	}

	/**
	 * Creates an attachment with the slug `course-workbook` on a restricted Post, using pretty permalinks
	 * so the attachment's permalink includes its slug.
	 *
	 * @since   3.5.9
	 *
	 * @return  int
	 */
	private function createAttachmentWithSlug()
	{
		$this->set_permalink_structure( '/%postname%/' );

		$attachment_id = $this->createAttachment( $this->createRestrictedPost( 'post', '<p>Member-only content.</p>' ) );
		wp_update_post(
			[
				'ID'        => $attachment_id,
				'post_name' => 'course-workbook',
			]
		);

		return $attachment_id;
	}

	/**
	 * Sends a request to the subscriber verification route with an invalid code for the given Post ID,
	 * returning the response data.
	 *
	 * @since   3.5.9
	 *
	 * @param   int $post_id    Post ID.
	 * @return  array
	 */
	private function dispatchSubscriberVerificationRequest( $post_id )
	{
		$request = new \WP_REST_Request( 'POST', '/kit/v1/restrict-content/subscriber-verification' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			[
				'token'              => 'invalid',
				'subscriber_code'    => '123456',
				'convertkit_post_id' => $post_id,
			]
		);

		return rest_get_server()->dispatch( $request )->get_data();
	}

	/**
	 * Creates a Post restricted to a Kit Product.
	 *
	 * @since   3.4.8
	 *
	 * @param   string $post_type      Post Type.
	 * @param   string $post_content   Post content.
	 * @param   string $post_excerpt   Post excerpt.
	 * @return  int
	 */
	private function createRestrictedPost( $post_type, $post_content, $post_excerpt = '' )
	{
		return static::factory()->post->create(
			[
				'post_type'    => $post_type,
				'post_content' => $post_content,
				'post_excerpt' => $post_excerpt,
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
	 * Creates an attachment attached to the given Post.
	 *
	 * @since   3.5.1
	 *
	 * @param   int $post_id    Post ID.
	 * @return  int
	 */
	private function createAttachment( $post_id )
	{
		return static::factory()->attachment->create(
			[
				'file'           => 'member-content.pdf',
				'post_parent'    => $post_id,
				'post_mime_type' => 'application/pdf',
			]
		);
	}

	/**
	 * Sends a GET request to the given WordPress REST API route, returning the response data.
	 *
	 * @since   3.4.8
	 *
	 * @param   string $route  REST API route.
	 * @param   array  $params Request parameters.
	 * @return  array
	 */
	private function getRESTAPIPost( $route, $params = [] )
	{
		$response = $this->dispatchRESTAPIRequest( $route, $params );

		// Assert response is successful.
		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	/**
	 * Sends a GET request to the given WordPress REST API route, returning the response.
	 *
	 * @since   3.5.8
	 *
	 * @param   string $route  REST API route.
	 * @param   array  $params Request parameters.
	 * @return  \WP_REST_Response
	 */
	private function dispatchRESTAPIRequest( $route, $params = [] )
	{
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}
}

<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests that ConvertKit_Resource_Landing_Pages::get_html() only fetches Legacy Landing Page URLs
 * stored by Plugin versions < 1.9.6 when they're on the same host as one of the account's
 * Legacy Landing Pages.
 *
 * @since   3.5.5
 */
class ResourceLandingPagesLegacyURLTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Holds the URLs requested.
	 *
	 * @since   3.5.5
	 *
	 * @var     array
	 */
	private $requests = [];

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
		update_option(
			\ConvertKit_Settings::SETTINGS_NAME,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);

		// Store a Legacy Landing Page on a custom domain, and a non-legacy Landing Page.
		update_option(
			'convertkit_landing_pages',
			[
				123 => [
					'id'   => 123,
					'name' => 'Legacy Landing Page',
					'url'  => 'https://pages.example.com/landing_pages/123',
				],
				456 => [
					'id'        => 456,
					'name'      => 'Landing Page',
					'embed_url' => 'https://example.kit.com/456',
				],
			]
		);
		update_option('convertkit_landing_pages_last_queried', time());

		// Record requests, returning HTML.
		add_filter('pre_http_request', array( $this, 'mockRequest' ), 10, 3);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.5.5
	 */
	public function tearDown(): void
	{
		remove_filter('pre_http_request', array( $this, 'mockRequest' ), 10);
		delete_option(\ConvertKit_Settings::SETTINGS_NAME);
		delete_option('convertkit_landing_pages');
		delete_option('convertkit_landing_pages_last_queried');

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that get_html() returns an error, without making a request, for a URL that isn't on
	 * the host of one of the account's Legacy Landing Pages.
	 *
	 * @since   3.5.5
	 */
	public function testGetHTMLWithArbitraryURLReturnsErrorWithoutRequest()
	{
		$resource = new \ConvertKit_Resource_Landing_Pages();

		foreach ( [
			'http://127.0.0.1/internal',
			'http://169.254.169.254/latest/meta-data/',
			'https://evil.example.com/landing_pages/123',
			'https://example.kit.com/456',
		] as $url ) {
			$result = $resource->get_html($url);
			$this->assertInstanceOf(\WP_Error::class, $result, $url);
			$this->assertEquals('The Landing Page URL is not a Kit Legacy Landing Page.', $result->get_error_message(), $url);
		}

		$this->assertEquals([], $this->requests);
	}

	/**
	 * Test that get_html() fetches a Legacy Landing Page URL on the host of one of the account's
	 * Legacy Landing Pages, even if the scheme differs.
	 *
	 * @since   3.5.5
	 */
	public function testGetHTMLWithLegacyLandingPageURL()
	{
		$resource = new \ConvertKit_Resource_Landing_Pages();

		foreach ( [
			'https://pages.example.com/landing_pages/123',
			'http://pages.example.com/landing_pages/123?v=6',
			'https://PAGES.example.com/landing_pages/789',
		] as $url ) {
			$result = $resource->get_html($url);
			$this->assertNotInstanceOf(\WP_Error::class, $result, $url);
			$this->assertStringContainsString('Landing Page HTML', $result, $url);
		}

		$this->assertEquals(
			[
				'https://pages.example.com/landing_pages/123',
				'http://pages.example.com/landing_pages/123?v=6',
				'https://PAGES.example.com/landing_pages/789',
			],
			$this->requests
		);
	}

	/**
	 * Test that Page takeover doesn't output anything for a Page whose Landing Page setting
	 * is a URL that isn't one of the account's Legacy Landing Pages.
	 *
	 * @since   3.5.5
	 */
	public function testPageTakeoverIgnoresArbitraryURL()
	{
		$post_id = static::factory()->post->create(
			[
				'post_type'  => 'page',
				'meta_input' => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => 'http://127.0.0.1/internal',
						'tag'              => '',
						'restrict_content' => '',
					],
				],
			]
		);
		$this->go_to(get_permalink($post_id));

		// Run Page takeover. If the URL were fetched and output, it would exit.
		ob_start();
		$output = new \ConvertKit_Output();
		$output->page_takeover();
		$this->assertEquals('', ob_get_clean());
		$this->assertEquals([], $this->requests);
	}

	/**
	 * Records the URL requested, returning Landing Page HTML.
	 *
	 * @since   3.5.5
	 *
	 * @param   false|array $response   Response.
	 * @param   array       $args       Request arguments.
	 * @param   string      $url        Request URL.
	 * @return  array
	 */
	public function mockRequest($response, $args, $url)
	{
		$this->requests[] = $url;

		return [
			'headers'  => [],
			'body'     => '<html><head></head><body>Landing Page HTML</body></html>',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
		];
	}
}

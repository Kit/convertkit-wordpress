<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for the ConvertKit_Resource_Posts class.
 *
 * @since   1.9.7.4
 */
class ResourcePostsTest extends WPTestCase
{
	use ResourceAssertionsTrait;

	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Holds the ConvertKit Settings class.
	 *
	 * @since   1.9.7.4
	 *
	 * @var     ConvertKit_Settings
	 */
	private $settings;

	/**
	 * Holds the ConvertKit Resource class.
	 *
	 * @since   1.9.7.4
	 *
	 * @var     ConvertKit_Resource_Posts
	 */
	private $resource;

	/**
	 * Performs actions before each test.
	 *
	 * @since   1.9.7.4
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin.
		activate_plugins('convertkit/wp-convertkit.php');

		// Store Credentials in Plugin's settings.
		$this->settings = new \ConvertKit_Settings();
		update_option(
			$this->settings::SETTINGS_NAME,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);

		// Initialize the resource class we want to test.
		$this->resource = new \ConvertKit_Resource_Posts();

		// Confirm initialization didn't result in an error.
		$this->assertNotInstanceOf(\WP_Error::class, $this->resource->resources);

		// Initialize the resource class, fetching resources from the API and caching them in the options table.
		$result = $this->resource->init();

		// Confirm calling init() didn't result in an error.
		$this->assertNotInstanceOf(\WP_Error::class, $result);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   1.9.6.9
	 */
	public function tearDown(): void
	{
		// Delete Credentials and Resources from Plugin's settings.
		delete_option($this->settings::SETTINGS_NAME);
		delete_option($this->resource->settings_name);
		delete_option($this->resource->settings_name . '_last_queried');

		// Clear any scheduled refresh of the Posts.
		wp_clear_scheduled_hook(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME);

		// Destroy the resource class we tested.
		unset($this->resource);

		// Deactivate Plugin.
		deactivate_plugins('convertkit/wp-convertkit.php');

		parent::tearDown();
	}

	/**
	 * Test that the refresh() function performs as expected.
	 *
	 * @since   1.9.7.4
	 */
	public function testRefresh()
	{
		// Confirm that the data is stored in the options table and includes some expected keys.
		$result = $this->resource->refresh();
		$this->assertIsArray($result);
		$this->assertArrayHasKey('id', reset($result));
		$this->assertArrayHasKey('title', reset($result));
	}

	/**
	 * Test that the expiry timestamp is set and returns the expected value.
	 *
	 * @since   1.9.7.4
	 */
	public function testExpiry()
	{
		// Define the expected expiry date based on the resource class' $cache_duration setting.
		$expectedExpiryDate = date('Y-m-d', time() + $this->resource->cache_duration);

		// Fetch the actual expiry date set when the resource class was initialized.
		$expiryDate = date('Y-m-d', $this->resource->last_queried + $this->resource->cache_duration);

		// Confirm both dates match.
		$this->assertEquals($expectedExpiryDate, $expiryDate);
	}

	/**
	 * Tests that the get() function returns resources in published descending order
	 * by default.
	 *
	 * @since   1.9.7.4
	 */
	public function testGet()
	{
		// Call resource class' get() function.
		$result = $this->resource->get();

		// Assert result is an array.
		$this->assertIsArray($result);

		// Assert top level array keys are preserved.
		$this->assertArrayHasKey(array_key_first($this->resource->resources), $result);
		$this->assertArrayHasKey(array_key_last($this->resource->resources), $result);

		// Assert resource within results has expected array keys.
		$this->assertArrayHasKey('id', reset($result));
		$this->assertArrayHasKey('title', reset($result));

		// Assert order of data matches the order_by and order properties.
		$this->assertResourcesSorted($result);
	}

	/**
	 * Tests that the get() function returns resources in alphabetical ascending order
	 * when a valid order_by and order properties are defined.
	 *
	 * @since   2.0.8
	 */
	public function testGetWithValidOrderByAndOrder()
	{
		// Define order_by and order.
		$this->resource->order_by = 'title';
		$this->resource->order    = 'asc';

		// Call resource class' get() function.
		$result = $this->resource->get();

		// Assert result is an array.
		$this->assertIsArray($result);

		// Assert top level array keys are preserved.
		$this->assertArrayHasKey(array_key_first($this->resource->resources), $result);
		$this->assertArrayHasKey(array_key_last($this->resource->resources), $result);

		// Assert resource within results has expected array keys.
		$this->assertArrayHasKey('id', reset($result));
		$this->assertArrayHasKey('title', reset($result));

		// Assert order of data matches the order_by and order properties.
		$this->assertResourcesSorted($result);
	}

	/**
	 * Tests that the get() function returns resources in their original order
	 * when populated with Forms and an invalid order_by value is specified.
	 *
	 * @since   2.0.8
	 */
	public function testGetWithInvalidOrderBy()
	{
		// Define order_by with an invalid value (i.e. an array key that does not exist).
		$this->resource->order_by = 'invalid_key';

		// Call resource class' get() function.
		$result = $this->resource->get();

		// Assert result is an array.
		$this->assertIsArray($result);

		// Assert top level array keys are preserved.
		$this->assertArrayHasKey(array_key_first($this->resource->resources), $result);
		$this->assertArrayHasKey(array_key_last($this->resource->resources), $result);

		// Assert resource within results has expected array keys.
		$this->assertArrayHasKey('id', reset($result));
		$this->assertArrayHasKey('title', reset($result));

		// Assert order of data has not changed.
		$this->assertResourcesInOriginalOrder($result);
	}

	/**
	 * Test that the get_paginated_subset() function performs as expected when requesting one item from the first page.
	 *
	 * @since   1.9.7.6
	 */
	public function testGetPaginatedSubsetFirstPage()
	{
		$this->testPagination(
			$this->resource->get_paginated_subset(1, 1), // Paginated array of resources and metadata.
			1, // Page.
			1, // Per Page.
			true, // Has a next page, as more results in the resultset exist.
			false // Does not have a previous page, as this is the first page in the resultset.
		);
	}

	/**
	 * Test that the get_paginated_subset() function performs as expected when requesting one item from a page
	 * that is not the first or last page.
	 *
	 * @since   1.9.7.6
	 */
	public function testGetPaginatedSubsetMiddlePage()
	{
		$this->testPagination(
			$this->resource->get_paginated_subset(2, 1), // Paginated array of resources and metadata.
			2, // Page.
			1, // Per Page.
			true, // Has a next page, as more results in the resultset exist.
			true // Has a previous page, as more results in the resultset exist.
		);
	}

	/**
	 * Test that the get_paginated_subset() function performs as expected when requesting one item from the last page.
	 *
	 * @since   1.9.7.6
	 */
	public function testGetPaginatedSubsetLastPage()
	{
		// Query the API to establish how many resources exist.
		$result   = $this->resource->get();
		$lastPage = count($result);

		$this->testPagination(
			$this->resource->get_paginated_subset($lastPage, 1), // Paginated array of resources and metadata.
			$lastPage, // Page.
			1, // Per Page.
			false, // Does not have a next page, as this is the last page in the resultset.
			true // Has a previous page, as more results in the resultset exist.
		);
	}

	/**
	 * Test that the count() function returns the number of resources.
	 *
	 * @since   1.9.7.6
	 */
	public function testCount()
	{
		$result = $this->resource->get();
		$this->assertEquals($this->resource->count(), count($result));
	}

	/**
	 * Shared tests for paginated resources, ensuring the response contains expected values for pagination,
	 * next/previous links etc.
	 *
	 * @since   1.9.7.6
	 *
	 * @param   array $result     Result.
	 * @param   int   $page       Page.
	 * @param   int   $perPage    Results per page.
	 * @param   bool  $hasNextPage    Response should indicate pagination is available for older resources.
	 * @param   bool  $hasPrevPage    Response should indicate pagination is available for newer resources.
	 */
	private function testPagination($result, $page, $perPage, $hasNextPage, $hasPrevPage)
	{
		$this->assertNotInstanceOf(\WP_Error::class, $result);
		$this->assertIsArray($result);
		$this->assertArrayHasKey('items', $result);
		$this->assertArrayHasKey('page', $result);
		$this->assertArrayHasKey('per_page', $result);
		$this->assertArrayHasKey('has_next_page', $result);
		$this->assertArrayHasKey('has_prev_page', $result);

		// Check posts exist.
		$this->assertIsArray($result);
		$this->assertCount($perPage, $result['items']);
		$this->assertArrayHasKey('id', reset($result['items']));
		$this->assertArrayHasKey('title', reset($result['items']));

		// Check other array values are as expected.
		$this->assertEquals($result['page'], $page);
		$this->assertEquals($result['per_page'], $perPage);
		$this->assertEquals($result['has_next_page'], $hasNextPage);
		$this->assertEquals($result['has_prev_page'], $hasPrevPage);
	}

	/**
	 * Test that the exist() function performs as expected.
	 *
	 * @since   1.9.7.4
	 */
	public function testExist()
	{
		// Confirm that the function returns true, because resources exist.
		$result = $this->resource->exist();
		$this->assertSame($result, true);
	}

	/**
	 * Test that maybe_schedule_refresh() schedules a refresh when the Posts have expired.
	 *
	 * @since   3.5.9
	 */
	public function testMaybeScheduleRefreshWhenExpired()
	{
		$resource = $this->getResourceLastQueried(time() - HOUR_IN_SECONDS - 1);
		$resource->maybe_schedule_refresh();
		$this->assertNotFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that maybe_schedule_refresh() schedules a refresh when the Posts have never been fetched.
	 *
	 * @since   3.5.9
	 */
	public function testMaybeScheduleRefreshWhenNeverQueried()
	{
		$resource = $this->getResourceLastQueried(false);
		$resource->maybe_schedule_refresh();
		$this->assertNotFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that maybe_schedule_refresh() doesn't schedule a refresh when the Posts haven't expired.
	 *
	 * @since   3.5.9
	 */
	public function testMaybeScheduleRefreshWhenNotExpired()
	{
		$resource = $this->getResourceLastQueried(time());
		$resource->maybe_schedule_refresh();
		$this->assertFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that maybe_schedule_refresh() only schedules one refresh when called more than once.
	 *
	 * @since   3.5.9
	 */
	public function testMaybeScheduleRefreshOnlySchedulesOnce()
	{
		$resource = $this->getResourceLastQueried(time() - HOUR_IN_SECONDS - 1);
		$resource->maybe_schedule_refresh();
		$resource->maybe_schedule_refresh();
		$this->assertCount(1, $this->getScheduledRefreshes());
	}

	/**
	 * Test that maybe_schedule_refresh() doesn't schedule a refresh when the Plugin isn't connected to Kit.
	 *
	 * @since   3.5.9
	 */
	public function testMaybeScheduleRefreshWhenNotConnected()
	{
		delete_option($this->settings::SETTINGS_NAME);
		$resource = $this->getResourceLastQueried(time() - HOUR_IN_SECONDS - 1);
		$resource->maybe_schedule_refresh();
		$this->assertFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that rendering the Broadcasts block or shortcode schedules a refresh when the Posts have expired.
	 *
	 * @since   3.5.9
	 */
	public function testBroadcastsRenderSchedulesRefreshWhenExpired()
	{
		update_option($this->resource->settings_name . '_last_queried', time() - HOUR_IN_SECONDS - 1);
		$block = new \ConvertKit_Block_Broadcasts();
		$block->render([]);
		$this->assertNotFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that rendering the Broadcasts block's pagination by AJAX schedules a refresh when the Posts have expired.
	 *
	 * @since   3.5.9
	 */
	public function testBroadcastsRenderAJAXSchedulesRefreshWhenExpired()
	{
		update_option($this->resource->settings_name . '_last_queried', time() - HOUR_IN_SECONDS - 1);
		$block = new \ConvertKit_Block_Broadcasts();
		$block->render_ajax(new \WP_REST_Request('GET', '/kit/v1/broadcasts'));
		$this->assertNotFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Test that rendering the Broadcasts block or shortcode doesn't schedule a refresh when the Posts haven't expired.
	 *
	 * @since   3.5.9
	 */
	public function testBroadcastsRenderDoesNotScheduleRefreshWhenNotExpired()
	{
		$block = new \ConvertKit_Block_Broadcasts();
		$block->render([]);
		$this->assertFalse(wp_next_scheduled(\ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME));
	}

	/**
	 * Returns a Posts resource class with the given last queried time.
	 *
	 * @since   3.5.9
	 *
	 * @param   int|bool $lastQueried    Last queried timestamp, or false if never queried.
	 * @return  \ConvertKit_Resource_Posts
	 */
	private function getResourceLastQueried($lastQueried)
	{
		if ($lastQueried === false) {
			delete_option($this->resource->settings_name . '_last_queried');
		} else {
			update_option($this->resource->settings_name . '_last_queried', $lastQueried);
		}

		return new \ConvertKit_Resource_Posts();
	}

	/**
	 * Returns the scheduled refresh events for the Posts.
	 *
	 * @since   3.5.9
	 *
	 * @return  array
	 */
	private function getScheduledRefreshes()
	{
		$events = [];
		foreach ( (array) _get_cron_array() as $hooks) {
			if (isset($hooks[ \ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME ])) {
				$events = array_merge($events, array_values($hooks[ \ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME ]));
			}
		}

		return $events;
	}
}

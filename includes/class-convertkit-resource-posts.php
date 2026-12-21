<?php
/**
 * ConvertKit Posts Resource class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Reads ConvertKit Posts from the options table, and refreshes
 * ConvertKit Posts data stored locally from the API.
 *
 * @since   1.9.7.4
 */
class ConvertKit_Resource_Posts extends ConvertKit_Resource_V4 {

	/**
	 * Holds the Settings Key that stores site wide ConvertKit settings
	 *
	 * @var     string
	 */
	public $settings_name = 'convertkit_posts';

	/**
	 * The type of resource
	 *
	 * @var     string
	 */
	public $type = 'posts';

	/**
	 * The number of seconds resources are valid, before they should be
	 * fetched again from the API.
	 *
	 * @var     int
	 */
	public $cache_duration = HOUR_IN_SECONDS;

	/**
	 * The key to use when alphabetically sorting resources.
	 *
	 * @since   2.0.8
	 *
	 * @var     string
	 */
	public $order_by = 'published_at';

	/**
	 * The order to return resources.
	 *
	 * @since   2.0.8
	 *
	 * @var     string
	 */
	public $order = 'desc';

	/**
	 * Constructor.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   bool|string $context    Context.
	 */
	public function __construct( $context = false ) {

		// Initialize the API if the Access Token has been defined in the Plugin Settings.
		$settings = new ConvertKit_Settings();
		if ( $settings->has_access_and_refresh_token() ) {
			$this->api = new ConvertKit_API_V4(
				CONVERTKIT_OAUTH_CLIENT_ID,
				CONVERTKIT_OAUTH_CLIENT_REDIRECT_URI,
				$settings->get_access_token(),
				$settings->get_refresh_token(),
				$settings->debug_enabled(),
				$context
			);
		}

		// Get last query time and existing resources.
		$this->last_queried = get_option( $this->settings_name . '_last_queried' );
		$this->resources    = get_option( $this->settings_name );

	}

	/**
	 * Schedules a background refresh of the Posts if they've expired, as the Broadcasts
	 * webhook only refreshes them when the Broadcasts import is enabled.
	 *
	 * @since   3.5.9
	 */
	public function maybe_schedule_refresh() {

		// Bail if the Plugin isn't connected to Kit, as the refresh would fail on every request.
		if ( ! $this->api ) {
			return;
		}

		// Bail if the Posts haven't expired.
		if ( time() <= ( (int) $this->last_queried + $this->cache_duration ) ) {
			return;
		}

		// Bail if a refresh is already scheduled.
		if ( wp_next_scheduled( ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME ) ) {
			return;
		}

		wp_schedule_single_event( time(), ConvertKit_Broadcasts_Webhook::REFRESH_POSTS_EVENT_NAME );

	}

}

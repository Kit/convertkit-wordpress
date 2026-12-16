<?php
/**
 * ConvertKit WordPress Cron functions.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Refresh the OAuth access token, triggered by WordPress' Cron.
 *
 * @since   2.8.3
 */
function convertkit_refresh_token() {

	// Get Settings and Log classes.
	$settings = new ConvertKit_Settings();

	// Bail if no existing access and refresh token exists.
	if ( ! $settings->has_access_token() ) {
		return;
	}
	if ( ! $settings->has_refresh_token() ) {
		return;
	}

	// Initialize the API.
	$api = new ConvertKit_API_V4(
		CONVERTKIT_OAUTH_CLIENT_ID,
		CONVERTKIT_OAUTH_CLIENT_REDIRECT_URI,
		$settings->get_access_token(),
		$settings->get_refresh_token(),
		$settings->debug_enabled(),
		'cron_refresh_token'
	);

	// Refresh the token.
	$result = $api->refresh_token();

	// If an error occurred, don't save the new tokens.
	// Logging is handled by the ConvertKit_API_V4 class.
	if ( is_wp_error( $result ) ) {
		return;
	}

	$settings->save(
		array(
			'access_token'  => $result['access_token'],
			'refresh_token' => $result['refresh_token'],
			'token_expires' => ( time() + $result['expires_in'] ),
		)
	);

}

// Register action to run above function; this action is created by WordPress' wp_schedule_event() function
// in update_credentials() in the ConvertKit_Settings class.
add_action( 'convertkit_refresh_token', 'convertkit_refresh_token' );

/**
 * Send a daily heartbeat to the Kit App Store app server, so it knows the site is still connected,
 * with the Plugin, WordPress and PHP versions.
 *
 * @since   3.6.0
 */
function convertkit_app_server_heartbeat() {

	// Bail if this site isn't registered with the Kit App Store app server.
	$settings = new ConvertKit_Settings();
	if ( ! $settings->has_app_server_site_secret() ) {
		return;
	}

	$result = convertkit_get_app_server()->heartbeat( $settings->get_app_server_site_secret() );

	// If the app server no longer recognises the site, forget its secret, so the creator is asked to reconnect.
	if ( is_wp_error( $result ) && 401 === ( $result->get_error_data()['status'] ?? 0 ) ) {
		$settings->save(
			array(
				'app_server_site_secret' => '',
			)
		);
	}

}

// Register action to run above function; this action is created by WordPress' wp_schedule_event() function
// in convertkit_schedule_app_server_heartbeat().
add_action( 'convertkit_app_server_heartbeat', 'convertkit_app_server_heartbeat' );

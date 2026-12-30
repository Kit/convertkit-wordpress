<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests for the ConvertKit_API class.
 *
 * @since   2.0.8
 */
class APITest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \IntegrationTester
	 */
	protected $tester;

	/**
	 * Holds the ConvertKit API class.
	 *
	 * @since   2.0.8
	 *
	 * @var     ConvertKit_API
	 */
	private $api;

	/**
	 * Performs actions before each test.
	 *
	 * @since   2.0.8
	 */
	public function setUp(): void
	{
		parent::setUp();

		// Activate Plugin, to include the Plugin's constants in tests.
		activate_plugins('convertkit/wp-convertkit.php');

		// Initialize the classes we want to test.
		$this->api = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['KIT_OAUTH_REDIRECT_URI'],
			$_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
			$_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN']
		);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   2.0.8
	 */
	public function tearDown(): void
	{
		// Destroy the classes we tested.
		unset($this->api);

		parent::tearDown();
	}

	/**
	 * Test that the Access Token is refreshed when a call is made to the API
	 * using an expired Access Token, and that the new tokens are saved in
	 * the Plugin settings.
	 *
	 * @since   2.5.0
	 */
	public function testAccessTokenRefreshedAndSavedWhenExpired()
	{
		// Confirm no Access or Refresh Token exists in the Plugin settings.
		$settings = new \ConvertKit_Settings();
		$this->assertEquals( $settings->get_access_token(), '' );
		$this->assertEquals( $settings->get_refresh_token(), '' );

		// Filter requests to mock the token expiry and refreshing the token.
		add_filter( 'pre_http_request', array( $this, 'mockAccessTokenExpiredResponse' ), 10, 3 );
		add_filter( 'pre_http_request', array( $this, 'mockTokenResponse' ), 10, 3 );

		// Run request, which will trigger the above filters as if the token expired and refreshes automatically.
		$result = $this->api->get_account();

		// Confirm no WP_Error is returned.
		$this->assertNotInstanceOf( 'WP_Error', $result );
		$this->assertIsArray( $result );

		// Confirm "new" tokens now exist in the Plugin's settings, which confirms the `convertkit_api_refresh_token` hook was called when
		// the tokens were refreshed.
		$this->assertEquals( $settings->get_access_token(), $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'] );
		$this->assertEquals( $settings->get_refresh_token(), $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'] );
	}

	/**
	 * Test that the Access Token, Refresh Token and Token Expiry are deleted from the Plugin's settings
	 * when the Access Token used is invalid.
	 *
	 * @since   3.1.0
	 */
	public function testAccessTokenDeletedWhenInvalid()
	{
		// Save an invalid access token and refresh token in the Plugin's settings.
		$settings = new \ConvertKit_Settings();
		$settings->save(
			array(
				'access_token'  => 'invalidAccessToken',
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
				'token_expires' => time() + 10000,
			)
		);

		// Confirm the tokens saved.
		$this->assertEquals( $settings->get_access_token(), 'invalidAccessToken' );
		$this->assertEquals( $settings->get_refresh_token(), $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'] );

		// Initialize the API using the invalid refresh token.
		$api = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['KIT_OAUTH_REDIRECT_URI'],
			$settings->get_access_token(),
			$settings->get_refresh_token()
		);

		// Run request.
		$result = $api->get_account();

		// Confirm a WP_Error is returned.
		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( $result->get_error_code(), 'convertkit_api_error' );
		$this->assertEquals( $result->get_error_message(), 'The access token is invalid' );

		// Confirm tokens removed from the Plugin's settings, which confirms the `convertkit_api_access_token_invalid` hook was called when the tokens were deleted.
		$this->assertEmpty( $settings->get_access_token() );
		$this->assertEmpty( $settings->get_refresh_token() );
		$this->assertEmpty( $settings->get_token_expiry() );
	}

	/**
	 * Test that credentials aren't deleted when a request using the previous access token fails
	 * with a 401, as another request has already refreshed the tokens.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsNotDeletedWhenPreviousAccessTokenInvalid()
	{
		$settings = $this->saveTokens('newAccessToken');

		convertkit_maybe_delete_credentials( $this->getInvalidAccessTokenError(), CONVERTKIT_OAUTH_CLIENT_ID, 'oldAccessToken' );

		// Confirm the tokens remain, and no notice was added.
		$this->assertEquals( 'newAccessToken', $settings->get_access_token() );
		$this->assertEquals( 'newRefreshToken', $settings->get_refresh_token() );
		$this->assertNotContains( 'authorization_failed', (array) WP_ConvertKit()->get_class( 'admin_notices' )->get() );
	}

	/**
	 * Test that credentials aren't deleted when a request using the previous access token fails
	 * with a 401, and that request's options cache still holds the previous access token.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsNotDeletedWhenPreviousAccessTokenInvalidAndOptionsCached()
	{
		global $wpdb;

		// Save the previous tokens, priming the options cache with them.
		$settings = $this->saveTokens('oldAccessToken');
		$this->assertEquals( 'oldAccessToken', $settings->get_access_token() );

		// Save the new tokens directly in the database, as another request would, leaving the options cache stale.
		$wpdb->update(
			$wpdb->options,
			[
				'option_value' => maybe_serialize(
					array_merge(
						get_option( \ConvertKit_Settings::SETTINGS_NAME ),
						[
							'access_token'  => 'newAccessToken',
							'refresh_token' => 'newRefreshToken',
						]
					)
				),
			],
			[ 'option_name' => \ConvertKit_Settings::SETTINGS_NAME ]
		);
		$this->assertEquals( 'oldAccessToken', $settings->get_access_token() );

		convertkit_maybe_delete_credentials( $this->getInvalidAccessTokenError(), CONVERTKIT_OAUTH_CLIENT_ID, 'oldAccessToken' );

		// Confirm the new tokens remain in the database.
		$stored = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", \ConvertKit_Settings::SETTINGS_NAME ) ) );
		$this->assertEquals( 'newAccessToken', $stored['access_token'] );
		$this->assertEquals( 'newRefreshToken', $stored['refresh_token'] );
	}

	/**
	 * Test that credentials are deleted, and the authorization failed notice added, when a request
	 * using the stored access token fails with a 401.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsDeletedWhenCurrentAccessTokenInvalid()
	{
		$settings = $this->saveTokens('newAccessToken');

		convertkit_maybe_delete_credentials( $this->getInvalidAccessTokenError(), CONVERTKIT_OAUTH_CLIENT_ID, 'newAccessToken' );

		// Confirm the tokens were deleted, and the notice added.
		$this->assertEmpty( $settings->get_access_token() );
		$this->assertEmpty( $settings->get_refresh_token() );
		$this->assertEmpty( $settings->get_token_expiry() );
		$this->assertContains( 'authorization_failed', (array) WP_ConvertKit()->get_class( 'admin_notices' )->get() );
	}

	/**
	 * Test that credentials are deleted when a 401 occurs and the access token used isn't known,
	 * as before the access token was passed.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsDeletedWhenAccessTokenNotSpecified()
	{
		$settings = $this->saveTokens('newAccessToken');

		convertkit_maybe_delete_credentials( $this->getInvalidAccessTokenError(), CONVERTKIT_OAUTH_CLIENT_ID );

		$this->assertEmpty( $settings->get_access_token() );
	}

	/**
	 * Saves the given access token, with a refresh token and expiry, in the Plugin's settings.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $accessToken    Access Token.
	 * @return  \ConvertKit_Settings
	 */
	private function saveTokens($accessToken)
	{
		delete_option( 'convertkit-admin-notices' );

		$settings = new \ConvertKit_Settings();
		$settings->save(
			[
				'access_token'  => $accessToken,
				'refresh_token' => 'newRefreshToken',
				'token_expires' => time() + 10000,
			]
		);

		return $settings;
	}

	/**
	 * Test that credentials aren't deleted when a Forms resource refresh fails with a 401 using the access
	 * token the resource was initialized with, and another request refreshed the tokens in between.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsNotDeletedWhenFormsRefreshUsesPreviousAccessToken()
	{
		$this->assertResourceRefreshKeepsNewTokens( \ConvertKit_Resource_Forms::class );
	}

	/**
	 * Test that credentials aren't deleted when an Account resource refresh fails with a 401 using the access
	 * token the resource was initialized with, and another request refreshed the tokens in between.
	 *
	 * @since   3.5.9
	 */
	public function testCredentialsNotDeletedWhenAccountRefreshUsesPreviousAccessToken()
	{
		$this->assertResourceRefreshKeepsNewTokens( \ConvertKit_Resource_Account::class );
	}

	/**
	 * Initializes the given resource with the previous tokens, saves new tokens as another request would,
	 * then refreshes the resource with a 401 response, asserting the new tokens are kept.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $resource_class     Resource class name.
	 */
	private function assertResourceRefreshKeepsNewTokens( $resource_class )
	{
		// Initialize the resource with the previous tokens.
		$this->saveTokens( 'oldAccessToken' );
		$resource = new $resource_class();

		// Save the new tokens, as another request would, so they're read if the resource reads the settings again.
		$settings = new \ConvertKit_Settings();
		$settings->save(
			[
				'access_token' => 'newAccessToken',
			]
		);

		// Refresh the resource, which fails with a 401 using the previous access token.
		add_filter( 'pre_http_request', array( $this, 'mockAccessTokenInvalidResponse' ), 10, 3 );
		$result = $resource->refresh();
		remove_filter( 'pre_http_request', array( $this, 'mockAccessTokenInvalidResponse' ) );
		$this->assertInstanceOf( 'WP_Error', $result );

		// Confirm the new tokens remain.
		$settings = new \ConvertKit_Settings();
		$this->assertEquals( 'newAccessToken', $settings->get_access_token() );
		$this->assertEquals( 'newRefreshToken', $settings->get_refresh_token() );
	}

	/**
	 * Mocks an API response as if the access token used is invalid.
	 *
	 * @since   3.5.9
	 *
	 * @param   mixed  $response       HTTP Response.
	 * @param   array  $parsed_args    Request arguments.
	 * @param   string $url            Request URL.
	 * @return  mixed
	 */
	public function mockAccessTokenInvalidResponse( $response, $parsed_args, $url )
	{
		// Only mock requests made to the Kit API.
		if ( strpos( $url, 'https://api.kit.com/v4/' ) === false ) {
			return $response;
		}

		return array(
			'headers'       => array(),
			'body'          => wp_json_encode(
				array(
					'errors' => array(
						'The access token is invalid',
					),
				)
			),
			'response'      => array(
				'code'    => 401,
				'message' => 'The access token is invalid',
			),
			'cookies'       => array(),
			'http_response' => null,
		);
	}

	/**
	 * Returns the error the API returns when an invalid access token is used.
	 *
	 * @since   3.5.9
	 *
	 * @return  \WP_Error
	 */
	private function getInvalidAccessTokenError()
	{
		return new \WP_Error( 'convertkit_api_error', 'The access token is invalid', 401 );
	}

	/**
	 * Test that a WordPress Cron event is created when an access token is obtained.
	 *
	 * @since   2.8.3
	 */
	public function testCronEventCreatedWhenAccessTokenObtained()
	{
		// Mock request as if the API returned an access and refresh token when a request
		// was made to refresh the token.
		add_filter( 'pre_http_request', array( $this, 'mockTokenResponse' ), 10, 3 );

		// Run request, as if the access token was obtained successfully.
		$result = $this->api->get_access_token( 'mockAuthCode' );

		// Confirm the Cron event to refresh the access token was created, and the timestamp to
		// run the refresh token call matches the expiry of the access token.
		$nextScheduledTimestamp = wp_next_scheduled( 'convertkit_refresh_token' );
		$this->assertGreaterThanOrEqual( $nextScheduledTimestamp, time() + 10000 );
	}

	/**
	 * Test that a WordPress Cron event is created when an access token is refreshed.
	 *
	 * @since   2.8.3
	 */
	public function testCronEventCreatedWhenTokenRefreshed()
	{
		// Mock request as if the API returned an access and refresh token when a request
		// was made to refresh the token.
		add_filter( 'pre_http_request', array( $this, 'mockTokenResponse' ), 10, 3 );

		// Run request, as if the token was refreshed.
		$result = $this->api->refresh_token();

		// Confirm the Cron event to refresh the access token was created, and the timestamp to
		// run the refresh token call matches the expiry of the access token.
		$nextScheduledTimestamp = wp_next_scheduled( 'convertkit_refresh_token' );
		$this->assertGreaterThanOrEqual( $nextScheduledTimestamp, time() + 10000 );
	}

	/**
	 * Test that the access token and refresh token are deleted from the Plugin's settings
	 * when the access token is revoked.
	 *
	 * @since   3.2.4
	 */
	public function testCredentialsDeletedAndInvalidWhenRevoked()
	{
		// Initialize the API without an access token or refresh token.
		$api = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['KIT_OAUTH_REDIRECT_URI']
		);

		// Generate an access token by API key and secret.
		$result = $api->get_access_token_by_api_key_and_secret(
			$_ENV['CONVERTKIT_API_KEY'],
			$_ENV['CONVERTKIT_API_SECRET'],
			wp_generate_password( 10, false ) // Random tenant name to produce a token for this request only.
		);

		// Store the access token in the Plugin's settings.
		$settings = new \ConvertKit_Settings();
		$settings->save(
			array(
				'access_token'  => $result['oauth']['access_token'],
				'refresh_token' => $result['oauth']['refresh_token'],
				'token_expires' => $result['oauth']['expires_at'],
			)
		);

		// Initialize the API with the access token and refresh token.
		$api = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['KIT_OAUTH_REDIRECT_URI'],
			$settings->get_access_token(),
			$settings->get_refresh_token()
		);

		// Confirm the token works when making an authenticated request.
		$this->assertNotInstanceOf( 'WP_Error', $api->get_account() );

		// Revoke the access and refresh tokens.
		$api->revoke_tokens();

		// Confirm the access token and refresh token are deleted from the Plugin's settings.
		$this->assertEmpty( $settings->get_access_token() );
		$this->assertEmpty( $settings->get_refresh_token() );
		$this->assertEmpty( $settings->get_token_expiry() );

		// Initialize the API with the (now revoked) access token and refresh token.
		// revoke_tokens() will have removed the access token and refresh token from the API class, so we need to provide them again
		// to test they're revoked.
		$api = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['CONVERTKIT_OAUTH_REDIRECT_URI'],
			$result['oauth']['access_token'],
			$result['oauth']['refresh_token']
		);

		// Confirm attempting to use the revoked access token no longer works.
		$this->assertInstanceOf( 'WP_Error', $api->get_account() );

		// Confirm attempting to use the revoked refresh token no longer works.
		$this->assertInstanceOf( 'WP_Error', $api->refresh_token() );
	}

	/**
	 * Mocks an API response as if the Access Token expired.
	 *
	 * @since   2.5.0
	 *
	 * @param   mixed  $response       HTTP Response.
	 * @param   array  $parsed_args    Request arguments.
	 * @param   string $url            Request URL.
	 * @return  mixed
	 */
	public function mockAccessTokenExpiredResponse( $response, $parsed_args, $url )
	{
		// Only mock requests made to the /account endpoint.
		if ( strpos( $url, 'https://api.kit.com/v4/account' ) === false ) {
			return $response;
		}

		// Remove this filter, so we don't end up in a loop when retrying the request.
		remove_filter( 'pre_http_request', array( $this, 'mockAccessTokenExpiredResponse' ) );

		// Return a 401 unauthorized response with the errors body as if the API
		// returned "The access token expired".
		return array(
			'headers'       => array(),
			'body'          => wp_json_encode(
				array(
					'errors' => array(
						'The access token expired',
					),
				)
			),
			'response'      => array(
				'code'    => 401,
				'message' => 'The access token expired',
			),
			'cookies'       => array(),
			'http_response' => null,
		);
	}

	/**
	 * Mocks an API response as if a refresh token was used to fetch new tokens.
	 *
	 * @since   2.5.0
	 *
	 * @param   mixed  $response       HTTP Response.
	 * @param   array  $parsed_args    Request arguments.
	 * @param   string $url            Request URL.
	 * @return  mixed
	 */
	public function mockTokenResponse( $response, $parsed_args, $url )
	{
		// Only mock requests made to the /token endpoint.
		if ( strpos( $url, 'https://api.kit.com/oauth/token' ) === false ) {
			return $response;
		}

		// Remove this filter, so we don't end up in a loop when retrying the request.
		remove_filter( 'pre_http_request', array( $this, 'mockTokenResponse' ) );

		// Return a mock access and refresh token for this API request, as calling
		// refresh_token results in a new access and refresh token being provided,
		// which would result in other tests breaking due to changed tokens.
		return array(
			'headers'       => array(),
			'body'          => wp_json_encode(
				array(
					'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
					'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
					'token_type'    => 'bearer',
					'created_at'    => 1735660800, // When the access token was created.
					'expires_in'    => 10000, // When the access token will expire, relative to the time the request was made.
					'scope'         => 'public',
				)
			),
			'response'      => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'       => array(),
			'http_response' => null,
		);
	}

	/**
	 * Test that the User Agent string is in the expected format and
	 * includes the Plugin's name and version number.
	 *
	 * @since   2.0.8
	 */
	public function testUserAgent()
	{
		// When an API call is made, inspect the user-agent argument.
		add_filter(
			'http_request_args',
			function($args, $url) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
				$this->assertStringContainsString(
					CONVERTKIT_PLUGIN_NAME . '/' . CONVERTKIT_PLUGIN_VERSION,
					$args['user-agent']
				);
				return $args;
			},
			10,
			2
		);

		// Perform a request.
		$result = $this->api->get_account();
	}
}

<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the Plugin's Kit App Store app server functions.
 *
 * @since   3.6.0
 */
class AppServerTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Requests made to the app server during the test.
	 *
	 * @since   3.6.0
	 *
	 * @var     array
	 */
	private $requests = [];

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.6.0
	 */
	public function setUp(): void
	{
		parent::setUp();
		activate_plugins('convertkit/wp-convertkit.php');

		// Store Credentials in Plugin's settings, connected without the app server.
		update_option(
			\ConvertKit_Settings::SETTINGS_NAME,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);

		$this->requests = [];
		wp_clear_scheduled_hook('convertkit_app_server_heartbeat');
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.6.0
	 */
	public function tearDown(): void
	{
		remove_all_filters('pre_http_request');
		wp_clear_scheduled_hook('convertkit_app_server_heartbeat');
		deactivate_plugins('convertkit/wp-convertkit.php');
		parent::tearDown();
	}

	/**
	 * Test that the OAuth URL starts connecting through the app server, continuing Kit OAuth
	 * with the app server's callback.
	 *
	 * @since   3.6.0
	 */
	public function testOAuthURLConnectsThroughAppServer()
	{
		$url = convertkit_get_oauth_url();
		$this->assertStringStartsWith(CONVERTKIT_APP_SERVER_URL . '/connect/start?authorize_url=', $url);

		parse_str( (string) wp_parse_url($url, PHP_URL_QUERY), $args);
		parse_str( (string) wp_parse_url($args['authorize_url'], PHP_URL_QUERY), $oauthArgs);
		$this->assertEquals(CONVERTKIT_OAUTH_CLIENT_ID, $oauthArgs['client_id']);
		$this->assertEquals(CONVERTKIT_APP_SERVER_URL . '/kit/api/callback', $oauthArgs['redirect_uri']);
		$this->assertEquals(get_site_url(), $oauthArgs['tenant_name']);
	}

	/**
	 * Test that registering the site stores the site secret and schedules the heartbeat.
	 *
	 * @since   3.6.0
	 */
	public function testRegisterSiteStoresSiteSecretAndSchedulesHeartbeat()
	{
		$this->mockAppServerResponse(200, [ 'site_secret' => 'siteSecret' ]);

		$this->assertTrue(convertkit_app_server_register_site($_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'], 'registrationToken'));

		// Check the request sent the access token, registration token, client ID and versions.
		$this->assertCount(1, $this->requests);
		$this->assertEquals('POST', $this->requests[0]['method']);
		$this->assertEquals(CONVERTKIT_APP_SERVER_URL . '/api/sites', $this->requests[0]['url']);
		$this->assertEquals($_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'], $this->requests[0]['body']['access_token']);
		$this->assertEquals('registrationToken', $this->requests[0]['body']['registration_token']);
		$this->assertEquals(CONVERTKIT_OAUTH_CLIENT_ID, $this->requests[0]['body']['client_id']);
		$this->assertEquals(CONVERTKIT_PLUGIN_VERSION, $this->requests[0]['body']['versions']['plugin']);

		// Check the site secret is stored, without changing the tokens.
		$settings = new \ConvertKit_Settings();
		$this->assertEquals('siteSecret', $settings->get_app_server_site_secret());
		$this->assertEquals($_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'], $settings->get_access_token());

		// Check the heartbeat is scheduled.
		$this->assertNotFalse(wp_next_scheduled('convertkit_app_server_heartbeat'));
	}

	/**
	 * Test that nothing is stored when the site can't register, e.g. the Kit app isn't installed.
	 *
	 * @since   3.6.0
	 */
	public function testRegisterSiteFailureStoresNothing()
	{
		$this->mockAppServerResponse(404, [ 'error' => 'not_installed' ]);

		$this->assertFalse(convertkit_app_server_register_site($_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'], 'registrationToken'));

		$settings = new \ConvertKit_Settings();
		$this->assertFalse($settings->has_app_server_site_secret());
		$this->assertFalse(wp_next_scheduled('convertkit_app_server_heartbeat'));
	}

	/**
	 * Test that the heartbeat sends the site secret, keeping it on success or a temporary error,
	 * and forgets it when the app server no longer recognises the site.
	 *
	 * @since   3.6.0
	 */
	public function testHeartbeat()
	{
		foreach ( [
			200 => 'siteSecret',
			500 => 'siteSecret',
			401 => '',
		] as $code => $expected ) {
			$this->setSiteSecret('siteSecret');
			$this->mockAppServerResponse($code, []);

			convertkit_app_server_heartbeat();

			$request = end($this->requests);
			$this->assertEquals(CONVERTKIT_APP_SERVER_URL . '/api/sites/heartbeat', $request['url']);
			$this->assertEquals('Bearer siteSecret', $request['authorization']);

			$settings = new \ConvertKit_Settings();
			$this->assertEquals($expected, $settings->get_app_server_site_secret(), 'HTTP ' . $code);

			remove_all_filters('pre_http_request');
		}
	}

	/**
	 * Test that the heartbeat isn't sent when the site isn't registered with the app server.
	 *
	 * @since   3.6.0
	 */
	public function testHeartbeatNotSentWhenNotRegistered()
	{
		$this->mockAppServerResponse(200, []);

		convertkit_app_server_heartbeat();

		$this->assertCount(0, $this->requests);
	}

	/**
	 * Test that deleting credentials forgets the site secret and stops the heartbeat.
	 *
	 * @since   3.6.0
	 */
	public function testDeleteCredentialsForgetsSiteSecretAndStopsHeartbeat()
	{
		$this->setSiteSecret('siteSecret');
		convertkit_schedule_app_server_heartbeat();

		$settings = new \ConvertKit_Settings();
		$settings->delete_credentials();

		$settings = new \ConvertKit_Settings();
		$this->assertFalse($settings->has_app_server_site_secret());
		$this->assertFalse(wp_next_scheduled('convertkit_app_server_heartbeat'));
	}

	/**
	 * Test that the site secret isn't exposed with the other secret settings.
	 *
	 * @since   3.6.0
	 */
	public function testSiteSecretIsSecretKey()
	{
		$settings = new \ConvertKit_Settings();
		$this->assertContains('app_server_site_secret', $settings->get_secret_keys());
	}

	/**
	 * Test that the reconnect notice is only output when connected to Kit, but not through the app server.
	 *
	 * @since   3.6.0
	 */
	public function testReconnectNotice()
	{
		wp_set_current_user(1);
		$notices = new \ConvertKit_Admin_Notices();

		// Connected without the app server.
		$this->assertStringContainsString('Kit: Reconnect your Kit account', $this->getReconnectNotice($notices));
		$this->assertStringContainsString(CONVERTKIT_APP_SERVER_URL . '/connect/start', $this->getReconnectNotice($notices));

		// Connected through the app server.
		$this->setSiteSecret('siteSecret');
		$this->assertEmpty($this->getReconnectNotice($notices));

		// Not connected.
		delete_option(\ConvertKit_Settings::SETTINGS_NAME);
		$this->assertEmpty($this->getReconnectNotice($notices));

		// Users who can't connect the Plugin.
		update_option(
			\ConvertKit_Settings::SETTINGS_NAME,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);
		wp_set_current_user(0);
		$this->assertEmpty($this->getReconnectNotice($notices));
	}

	/**
	 * Returns the reconnect notice's output.
	 *
	 * @since   3.6.0
	 *
	 * @param   \ConvertKit_Admin_Notices $notices    Admin notices class.
	 * @return  string
	 */
	private function getReconnectNotice($notices)
	{
		ob_start();
		$notices->maybe_output_reconnect_notice();
		return trim( (string) ob_get_clean());
	}

	/**
	 * Stores the app server site secret in the Plugin's settings.
	 *
	 * @since   3.6.0
	 *
	 * @param   string $siteSecret     Site secret.
	 */
	private function setSiteSecret($siteSecret)
	{
		$settings = new \ConvertKit_Settings();
		$settings->save([ 'app_server_site_secret' => $siteSecret ]);
	}

	/**
	 * Records requests to the app server, returning the given response.
	 *
	 * @since   3.6.0
	 *
	 * @param   int   $code   HTTP response code.
	 * @param   array $body   Response body.
	 */
	private function mockAppServerResponse($code, $body)
	{
		add_filter(
			'pre_http_request',
			function ($response, $parsedArgs, $url) use ($code, $body) {
				if (strpos($url, CONVERTKIT_APP_SERVER_URL) !== 0) {
					return $response;
				}

				$this->requests[] = [
					'url'           => $url,
					'method'        => $parsedArgs['method'],
					'authorization' => $parsedArgs['headers']['Authorization'] ?? '',
					'body'          => json_decode($parsedArgs['body'], true),
				];

				return [
					'headers'  => [],
					'body'     => wp_json_encode($body),
					'response' => [
						'code'    => $code,
						'message' => '',
					],
					'cookies'  => [],
					'filename' => null,
				];
			},
			10,
			3
		);
	}
}

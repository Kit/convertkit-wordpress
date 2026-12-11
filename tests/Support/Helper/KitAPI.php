<?php
namespace Tests\Support\Helper;

/**
 * Helper methods and actions related to the Kit API,
 * which are then available using $I->{yourFunctionName}.
 *
 * @since   1.9.6
 */
class KitAPI extends \Codeception\Module
{
	/**
	 * Installs the Kit API recorder mu-plugin, and clears any previously recorded
	 * requests, before each test runs.
	 *
	 * @since   3.4.1
	 *
	 * @param   \Codeception\TestInterface $test   Test.
	 */
	public function _before(\Codeception\TestInterface $test) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore, Generic.CodeAnalysis.UnusedFunctionParameter
	{
		$this->getModule('lucatume\WPBrowser\Module\WPFilesystem')->haveMuPlugin(
			'kit-api-recorder.php',
			(string) file_get_contents(__DIR__ . '/../mu-plugins/kit-api-recorder.php') // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);

		$this->getModule('lucatume\WPBrowser\Module\WPFilesystem')->haveMuPlugin(
			'kit-app-server-recorder.php',
			(string) file_get_contents(__DIR__ . '/../mu-plugins/kit-app-server-recorder.php') // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);

		$this->getModule('lucatume\WPBrowser\Module\WPDb')->haveOptionInDatabase('kit_api_log', []);
		$this->getModule('lucatume\WPBrowser\Module\WPDb')->haveOptionInDatabase('kit_app_server_log', []);
		$this->getModule('lucatume\WPBrowser\Module\WPDb')->haveOptionInDatabase('kit_app_server_redirect', '');
		$this->getModule('lucatume\WPBrowser\Module\WPDb')->haveOptionInDatabase('kit_app_server_remaining_sites', 0);
	}

	/**
	 * Returns the Kit App Store app server requests the Plugin made during this test,
	 * optionally filtered by method and path.
	 *
	 * @since   3.6.0
	 *
	 * @param   EndToEndTester $I          EndToEndTester.
	 * @param   bool|string    $method     HTTP method (GET,POST,PUT,DELETE).
	 * @param   bool|string    $path       Request path e.g. `/api/sites`.
	 * @return  array
	 */
	public function grabAppServerRequests($I, $method = false, $path = false)
	{
		$log = $I->grabOptionFromDatabase('kit_app_server_log');

		if ( ! is_array($log)) {
			return [];
		}

		return array_values(
			array_filter(
				$log,
				function ($request) use ($method, $path) {
					return ( ! $method || $request['method'] === $method ) && ( ! $path || $request['path'] === $path );
				}
			)
		);
	}

	/**
	 * Checks the given URL starts connecting to Kit through the Kit App Store app server,
	 * continuing Kit OAuth with the app server's callback, and returning to the given URL with a nonce.
	 *
	 * @since   3.6.0
	 *
	 * @param   EndToEndTester $I          EndToEndTester.
	 * @param   string         $url        Connect URL.
	 * @param   string         $returnTo   Expected start of the URL to return to once connected.
	 * @return  array                      Decoded OAuth state.
	 */
	public function seeAppServerConnectURL($I, $url, $returnTo)
	{
		// Check the URL starts connecting through the app server.
		$I->assertStringStartsWith('https://wordpress-app.kit.com/connect/start?authorize_url=', $url);
		parse_str( (string) parse_url($url, PHP_URL_QUERY), $args); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		// Check the app server continues to the OAuth auth screen, returning to the app server's callback.
		$I->assertStringStartsWith('https://app.kit.com/oauth/authorize?client_id=' . $_ENV['CONVERTKIT_OAUTH_CLIENT_ID'] . '&response_type=code&redirect_uri=', $args['authorize_url']);
		parse_str( (string) parse_url($args['authorize_url'], PHP_URL_QUERY), $oauthArgs); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$I->assertEquals('https://wordpress-app.kit.com/kit/api/callback', $oauthArgs['redirect_uri']);

		// Check the state parameter returns to the given URL, with a nonce.
		$state = $this->apiDecodeStateFromOAuthURL($args['authorize_url']);
		$I->assertEquals($_ENV['CONVERTKIT_OAUTH_CLIENT_ID'], $state['client_id']);
		$I->assertStringStartsWith($returnTo, $state['return_to']);
		$I->assertStringContainsString('nonce=', $state['return_to']);

		return $state;
	}

	/**
	 * Returns the Kit API requests the Plugin made during this test, optionally
	 * filtered by method, path and email address.
	 *
	 * @since   3.4.1
	 *
	 * @param   EndToEndTester $I              EndToEndTester.
	 * @param   string         $method         HTTP method (GET,POST,PUT,DELETE).
	 * @param   string         $path           Request path, excluding the API version e.g. `subscribers`.
	 * @param   bool|string    $emailAddress   Email address in the request body.
	 * @return  array
	 */
	public function grabKitAPIRequests($I, $method = false, $path = false, $emailAddress = false)
	{
		$log = $I->grabOptionFromDatabase('kit_api_log');

		if ( ! is_array($log)) {
			return [];
		}

		return array_values(
			array_filter(
				$log,
				function ($request) use ($method, $path, $emailAddress) {
					if ($method && $request['method'] !== $method) {
						return false;
					}
					if ($path && $request['path'] !== $path) {
						return false;
					}
					if ($emailAddress && ( ! array_key_exists('email_address', $request['body']) || $request['body']['email_address'] !== $emailAddress )) {
						return false;
					}

					return true;
				}
			)
		);
	}

	/**
	 * Returns the first Kit API request the Plugin made during this test that matches
	 * the given method, path and email address, waiting for it to be made.
	 *
	 * @since   3.4.1
	 *
	 * @param   EndToEndTester $I              EndToEndTester.
	 * @param   string         $method         HTTP method (GET,POST,PUT,DELETE).
	 * @param   string         $path           Request path, excluding the API version e.g. `subscribers`.
	 * @param   bool|string    $emailAddress   Email address in the request body.
	 * @return  bool|array
	 */
	public function grabKitAPIRequest($I, $method, $path, $emailAddress = false)
	{
		// The request is made by WordPress when the form is submitted, which may not have
		// completed when this is called e.g. when a form submits using AJAX.
		return $this->retryUntil(
			function () use ($I, $method, $path, $emailAddress) {
				$requests = $this->grabKitAPIRequests($I, $method, $path, $emailAddress);

				return count($requests) ? $requests[0] : false;
			},
			10,
			1
		);
	}

	/**
	 * Returns the decoded `state` parameter from the given OAuth authorization URL.
	 *
	 * @since   3.4.6
	 *
	 * @param   string $url    OAuth authorization URL.
	 * @return  array
	 */
	public function apiDecodeStateFromOAuthURL($url)
	{
		parse_str( (string) parse_url($url, PHP_URL_QUERY), $args); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return json_decode(base64_decode(strtr($args['state'], '-_', '+/')), true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Returns an encoded `state` parameter compatible with OAuth.
	 *
	 * @since   2.5.0
	 *
	 * @param   string $returnTo   Return URL.
	 * @param   string $clientID   OAuth Client ID.
	 * @return  string
	 */
	public function apiEncodeState($returnTo, $clientID)
	{
		$str = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			array(
				'return_to' => $returnTo,
				'client_id' => $clientID,
			)
		);

		// Encode to Base64 string.
		$str = base64_encode( $str ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

		// Convert Base64 to Base64URL by replacing “+” with “-” and “/” with “_”.
		$str = strtr( $str, '+/', '-_' );

		// Remove padding character from the end of line.
		$str = rtrim( $str, '=' );

		return $str;
	}

	/**
	 * Check the Plugin did not exchange an authorization code for an access token.
	 *
	 * @since   3.4.6
	 *
	 * @param   EndToEndTester $I  EndToEndTester.
	 */
	public function apiCheckAuthorizationCodeNotExchanged($I)
	{
		// Get any requests the Plugin made to exchange an authorization code for an access token.
		$requests = array_filter(
			$this->grabKitAPIRequests($I, 'POST', 'oauth/token'),
			function ($request) {
				return array_key_exists('grant_type', $request['body']) && $request['body']['grant_type'] === 'authorization_code';
			}
		);

		// Check the Plugin did not exchange the authorization code.
		$I->assertCount(0, $requests, 'The Plugin exchanged an authorization code for an access token.');
	}

	/**
	 * Check the given email address exists as a subscriber.
	 *
	 * The Plugin's request to create the subscriber is used to determine the subscriber ID,
	 * as querying the API by email address is subject to eventual consistency. Querying by
	 * subscriber ID returns strongly consistent results.
	 *
	 * @see     https://developers.kit.com/api-reference/eventual-consistency
	 *
	 * @param   EndToEndTester $I              EndToEndTester.
	 * @param   string         $emailAddress   Email Address.
	 * @param   string         $firstName      First Name (false = don't check name matches).
	 * @return  array                          Subscriber.
	 */
	public function apiCheckSubscriberExists($I, $emailAddress, $firstName = false)
	{
		// Get the request the Plugin made to create the subscriber.
		$request = $this->grabKitAPIRequest($I, 'POST', 'subscribers', $emailAddress);

		// Check the Plugin created the subscriber.
		$I->assertNotFalse(
			$request,
			sprintf('The Plugin did not send a request to create the subscriber %s.', $emailAddress)
		);
		$I->assertLessThan(
			300,
			$request['code'],
			sprintf('The API returned a %s response when the Plugin created the subscriber %s.', $request['code'], $emailAddress)
		);

		// Fetch the subscriber by their ID, which returns strongly consistent results.
		$results = $this->apiRequest('subscribers/' . $request['response']['subscriber']['id'], 'GET');

		// Check the subscriber matches the email address.
		$I->assertEquals($emailAddress, $results['subscriber']['email_address']);

		// If defined, check that the name matches for the subscriber.
		if ($firstName) {
			$I->assertEquals($firstName, $results['subscriber']['first_name']);
		}

		// Return subscriber.
		return $results['subscriber'];
	}

	/**
	 * Check the given subscriber ID has been assigned to the given form ID.
	 *
	 * @since   2.7.1
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $subscriberID  Subscriber ID.
	 * @param   int            $formID        Form ID.
	 * @param   string         $referrer      Referrer.
	 */
	public function apiCheckSubscriberHasForm($I, $subscriberID, $formID, $referrer = false)
	{
		// Wait for the subscriber to be assigned to the form, as list endpoints are eventually consistent.
		$subscriber = $this->retryUntil(
			function () use ($subscriberID, $formID) {
				$results = $this->apiRequest(
					'forms/' . $formID . '/subscribers',
					'GET',
					[
						// Check all subscriber states.
						'status' => 'all',
					]
				);

				// Return the subscriber only if they're assigned to the form, so
				// retryUntil() will keep trying otherwise.
				foreach ($results['subscribers'] as $subscriber) {
					if ( (int) $subscriber['id'] === (int) $subscriberID) {
						return $subscriber;
					}
				}

				return false;
			}
		);

		// Assert the subscriber has the form.
		$I->assertNotFalse(
			$subscriber,
			sprintf('Subscriber %s was not assigned to Form %s in time.', $subscriberID, $formID)
		);

		// If a referrer is specified, assert it matches the subscriber's referrer now.
		if ($referrer) {
			$I->assertEquals($subscriber['referrer'], $referrer);
		}
	}

	/**
	 * Check the given subscriber ID has been assigned to the given sequence ID.
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $subscriberID  Subscriber ID.
	 * @param   int            $sequenceID         Sequence ID.
	 */
	public function apiCheckSubscriberHasSequence($I, $subscriberID, $sequenceID)
	{
		// Wait for the subscriber to be assigned to the sequence, as list endpoints are eventually consistent.
		$subscriber = $this->retryUntil(
			function () use ($subscriberID, $sequenceID) {
				$results = $this->apiRequest(
					'sequences/' . $sequenceID . '/subscribers',
					'GET',
					[
						'status' => 'all',
					]
				);

				// Return the subscriber only if they're assigned to the sequence, so
				// retryUntil() will keep trying otherwise.
				foreach ($results['subscribers'] as $subscriber) {
					if ( (int) $subscriber['id'] === (int) $subscriberID) {
						return $subscriber;
					}
				}

				return false;
			}
		);

		// Assert the subscriber has the sequence.
		$I->assertNotFalse(
			$subscriber,
			sprintf('Subscriber %s was not assigned to Sequence %s in time.', $subscriberID, $sequenceID)
		);
	}

	/**
	 * Check the given subscriber ID has been assigned to the given tag ID.
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $subscriberID  Subscriber ID.
	 * @param   int            $tagID         Tag ID.
	 */
	public function apiCheckSubscriberHasTag($I, $subscriberID, $tagID)
	{
		// Wait for the tag to be assigned to the subscriber, as list endpoints are eventually consistent.
		$tag = $this->retryUntil(
			function () use ($subscriberID, $tagID) {
				$results = $this->apiRequest(
					'subscribers/' . $subscriberID . '/tags',
					'GET'
				);

				// Return the tag only if it's assigned to the subscriber, so
				// retryUntil() will keep trying otherwise.
				foreach ($results['tags'] as $tag) {
					if ( (int) $tag['id'] === (int) $tagID) {
						return $tag;
					}
				}

				return false;
			}
		);

		// Assert the subscriber has the tag.
		$I->assertNotFalse(
			$tag,
			sprintf('Subscriber %s was not assigned Tag %s in time.', $subscriberID, $tagID)
		);
	}

	/**
	 * Check the given subscriber ID has no tags assigned.
	 *
	 * @since   2.4.9.1
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   int            $subscriberID  Subscriber ID.
	 */
	public function apiCheckSubscriberHasNoTags($I, $subscriberID)
	{
		// Run request.
		$results = $this->apiRequest(
			'subscribers/' . $subscriberID . '/tags',
			'GET'
		);

		// Confirm no tags have been assigned to the subscriber.
		$I->assertCount(0, $results['tags']);
	}

	/**
	 * Check the given email address does not exists as a subscriber.
	 *
	 * @param   EndToEndTester $I             EndToEndTester.
	 * @param   string         $emailAddress   Email Address.
	 */
	public function apiCheckSubscriberDoesNotExist($I, $emailAddress)
	{
		// Wait for the API to update.
		$I->wait(3);

		// Run request.
		$results = $this->apiRequest(
			'subscribers',
			'GET',
			[
				'email_address'       => $emailAddress,
				'include_total_count' => true,
			]
		);

		// Check no subscribers are returned by this request.
		$I->assertEquals(0, $results['pagination']['total_count']);
	}

	/**
	 * Subscribes the given email address. Useful for
	 * creating a subscriber to use in tests.
	 *
	 * @param   string $emailAddress   Email Address.
	 * @return  int                    Subscriber ID
	 */
	public function apiSubscribe($emailAddress)
	{
		// Run request.
		$result = $this->apiRequest(
			'subscribers',
			'POST',
			[
				'email_address' => $emailAddress,
			]
		);

		// Return subscriber ID.
		return $result['subscriber']['id'];
	}

	/**
	 * Unsubscribes the given email address. Useful for clearing the API
	 * between tests.
	 *
	 * @param   string $emailAddress   Email Address.
	 */
	public function apiUnsubscribe($emailAddress)
	{
		// Run request.
		$this->apiRequest(
			'unsubscribe',
			'PUT',
			[
				'email' => $emailAddress,
			]
		);
	}

	/**
	 * Fetches the given broadcast from Kit.
	 *
	 * @since   2.4.0
	 *
	 * @param   int $broadcastID    Broadcast ID.
	 */
	public function apiGetBroadcast($broadcastID)
	{
		// Run request.
		return $this->apiRequest(
			'broadcasts/' . $broadcastID,
			'GET'
		);
	}

	/**
	 * Deletes the given broadcast from Kit.
	 *
	 * @since   2.4.0
	 *
	 * @param   int $broadcastID    Broadcast ID.
	 */
	public function apiDeleteBroadcast($broadcastID)
	{
		// Run request.
		$this->apiRequest(
			'broadcasts/' . $broadcastID,
			'DELETE'
		);
	}

	/**
	 * Sends a request to the Kit API, typically used to read an endpoint to confirm
	 * that data in an EndToEnd Test was added/edited/deleted successfully.
	 *
	 * @param   string $endpoint   Endpoint.
	 * @param   string $method     Method (GET|POST|PUT).
	 * @param   array  $params     Endpoint Parameters.
	 *
	 * @throws  \GuzzleHttp\Exception\ServerException   If a GET request still returns a server error after 3 attempts.
	 * @throws  \GuzzleHttp\Exception\ConnectException  If a GET request still can't connect after 3 attempts.
	 */
	public function apiRequest($endpoint, $method = 'GET', $params = array())
	{
		// Send request.
		$client = new \GuzzleHttp\Client();
		switch ($method) {
			case 'GET':
				// Retry on server or connection errors (e.g. 504 Gateway Timeout), as GET requests are safe to repeat.
				for ($attempt = 1; $attempt <= 3; $attempt++) {
					try {
						$result = $client->request(
							$method,
							'https://api.kit.com/v4/' . $endpoint . '?' . http_build_query($params),
							[
								'headers' => [
									'Authorization' => 'Bearer ' . $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
								],
								'timeout' => 30,
							]
						);
						break;
					} catch (\GuzzleHttp\Exception\ServerException | \GuzzleHttp\Exception\ConnectException $e) {
						if ($attempt === 3) {
							throw $e;
						}
						sleep(2 * $attempt);
					}
				}
				break;

			default:
				$result = $client->request(
					$method,
					'https://api.kit.com/v4/' . $endpoint,
					[
						'headers' => [
							'Accept'        => 'application/json',
							'Content-Type'  => 'application/json; charset=utf-8',
							'Authorization' => 'Bearer ' . $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
						],
						'timeout' => 30,
						'body'    => (string) json_encode($params), // phpcs:ignore WordPress.WP.AlternativeFunctions
					]
				);
				break;
		}

		// Return JSON decoded response.
		return json_decode($result->getBody()->getContents(), true);
	}

	/**
	 * Repeatedly invokes the given callback until it returns a truthy value, or
	 * the maximum number of attempts is reached.
	 *
	 * Use this to wrap API checks that can be flaky due to ingestion lag at
	 * Kit's end (e.g. a subscriber created via a form submission isn't always
	 * immediately queryable via the `subscribers` endpoint).
	 *
	 * @since   3.3.2
	 *
	 * @param   callable $callback   Callback to invoke. Should return the value
	 *                                to use, or false/null to indicate the
	 *                                check has not yet succeeded.
	 * @param   int      $attempts   Maximum number of attempts.
	 * @param   int      $delay      Seconds to wait between attempts.
	 * @return  mixed                The truthy value returned by $callback, or
	 *                                false if all attempts are exhausted.
	 */
	private function retryUntil(callable $callback, $attempts = 4, $delay = 3)
	{
		for ($i = 0; $i < $attempts; $i++) {
			$result = $callback();
			if ($result) {
				return $result;
			}

			// Don't sleep after the final attempt.
			if ($i < $attempts - 1) {
				sleep($delay);
			}
		}

		return false;
	}
}

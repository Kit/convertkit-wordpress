<?php

namespace Tests;

use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Tests the ConvertKit_Subscriber class.
 *
 * @since   3.4.7
 */
class SubscriberTest extends WPTestCase
{
	/**
	 * The testing implementation.
	 *
	 * @var \WpunitTester.
	 */
	protected $tester;

	/**
	 * Holds the ConvertKit Subscriber class.
	 *
	 * @since   3.4.7
	 *
	 * @var     \ConvertKit_Subscriber
	 */
	private $subscriber;

	/**
	 * Performs actions before each test.
	 *
	 * @since   3.4.7
	 */
	public function setUp(): void
	{
		parent::setUp();
		activate_plugins('convertkit/wp-convertkit.php');

		// Store Credentials in Plugin's settings.
		update_option(
			\ConvertKit_Settings::SETTINGS_NAME,
			[
				'access_token'  => $_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
				'refresh_token' => $_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN'],
			]
		);

		$this->subscriber = new \ConvertKit_Subscriber();

		// Clear the results of verifying hashed email addresses in earlier tests.
		$verified = new \ReflectionProperty(\ConvertKit_Subscriber::class, 'verified');
		$verified->setAccessible(true);
		$verified->setValue(null, []);
	}

	/**
	 * Performs actions after each test.
	 *
	 * @since   3.4.7
	 */
	public function tearDown(): void
	{
		unset($_COOKIE['ck_subscriber_id'], $_COOKIE['ck_subscriber_id_signature'], $_COOKIE['kit_pending_subscriber']);
		remove_all_filters('pre_http_request');
		remove_all_filters('convertkit_subscriber_allow_unverified_id');
		deactivate_plugins('convertkit/wp-convertkit.php');
		parent::tearDown();
	}

	/**
	 * Test that a numeric subscriber ID in the cookie is returned when it has a valid signature.
	 *
	 * @since   3.4.7
	 */
	public function testNumericSubscriberIDWithValidSignature()
	{
		$_COOKIE['ck_subscriber_id']           = '123';
		$_COOKIE['ck_subscriber_id_signature'] = hash_hmac('sha256', 'ck_subscriber_id_123', wp_salt());
		$this->assertEquals('123', $this->subscriber->get_subscriber_id());
	}

	/**
	 * Test that a numeric subscriber ID in the cookie is ignored when it has no signature.
	 *
	 * @since   3.4.7
	 */
	public function testNumericSubscriberIDWithoutSignature()
	{
		$_COOKIE['ck_subscriber_id'] = '123';
		$this->assertFalse($this->subscriber->get_subscriber_id());
	}

	/**
	 * Test that a numeric subscriber ID in the cookie is ignored when its signature is for a different subscriber ID.
	 *
	 * @since   3.4.7
	 */
	public function testNumericSubscriberIDWithInvalidSignature()
	{
		$_COOKIE['ck_subscriber_id']           = '124';
		$_COOKIE['ck_subscriber_id_signature'] = hash_hmac('sha256', 'ck_subscriber_id_123', wp_salt());
		$this->assertFalse($this->subscriber->get_subscriber_id());
	}

	/**
	 * Test that a signed subscriber ID in the cookie is returned, as it's verified by the API when used.
	 *
	 * @since   3.4.7
	 */
	public function testSignedSubscriberID()
	{
		$_COOKIE['ck_subscriber_id'] = $_ENV['CONVERTKIT_API_SIGNED_SUBSCRIBER_ID'];
		$this->assertEquals($_ENV['CONVERTKIT_API_SIGNED_SUBSCRIBER_ID'], $this->subscriber->get_subscriber_id());
	}

	/**
	 * Test that the convertkit_subscriber_allow_unverified_id filter permits a numeric subscriber ID without a signature.
	 *
	 * @since   3.4.7
	 */
	public function testAllowUnverifiedIDFilter()
	{
		add_filter('convertkit_subscriber_allow_unverified_id', '__return_true');
		$_COOKIE['ck_subscriber_id'] = '123';
		$this->assertEquals('123', $this->subscriber->get_subscriber_id());
	}

	/**
	 * Test that the subscriber's hashed email address is verified against the subscriber ID.
	 *
	 * @since   3.4.7
	 */
	public function testVerifyHashedEmail()
	{
		// Get the subscriber's email address.
		$api        = new \ConvertKit_API_V4(
			$_ENV['CONVERTKIT_OAUTH_CLIENT_ID'],
			$_ENV['KIT_OAUTH_REDIRECT_URI'],
			$_ENV['CONVERTKIT_OAUTH_ACCESS_TOKEN'],
			$_ENV['CONVERTKIT_OAUTH_REFRESH_TOKEN']
		);
		$subscriber = $api->get_subscriber( (int) $_ENV['CONVERTKIT_API_SUBSCRIBER_ID']);
		$email      = mb_strtolower(trim($subscriber['subscriber']['email_address']), 'UTF-8');

		// Call the private verify_hashed_email() method.
		$method = new \ReflectionMethod(\ConvertKit_Subscriber::class, 'verify_hashed_email');
		$method->setAccessible(true);

		$this->assertTrue($method->invoke($this->subscriber, $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], hash('sha256', $email)));
		$this->assertTrue($method->invoke($this->subscriber, $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], strtoupper(hash('sha256', $email))));
		$this->assertFalse($method->invoke($this->subscriber, $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], hash('sha256', 'not-the-subscriber@kit.com')));
		$this->assertFalse($method->invoke($this->subscriber, $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], ''));
		$this->assertFalse($method->invoke($this->subscriber, '1', hash('sha256', $email)));
	}

	/**
	 * Test that the subscriber's email address is trimmed and lowercased, including
	 * non-ASCII characters, before comparing it to the hashed email address,
	 * matching how Kit generates the `sh_kit` parameter.
	 *
	 * @since   3.4.7
	 */
	public function testVerifyHashedEmailNormalizesEmailAddress()
	{
		// Mock the API response for the subscriber.
		add_filter( 'pre_http_request', array( $this, 'mockSubscriberResponse' ), 10, 3 );

		// Call the private verify_hashed_email() method.
		$method = new \ReflectionMethod(\ConvertKit_Subscriber::class, 'verify_hashed_email');
		$method->setAccessible(true);

		// Assert the hash of the trimmed, lowercased email address is verified.
		$this->assertTrue($method->invoke($this->subscriber, '987654321', hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com')));

		// Assert hashes of the email address as stored, or only ASCII lowercased, are not verified.
		$this->assertFalse($method->invoke($this->subscriber, '987654321', hash('sha256', ' IÑTËRNÂTIÔNÀLIZÆTIØN@Kit.com ')));
		$this->assertFalse($method->invoke($this->subscriber, '987654321', hash('sha256', 'IÑTËRNÂTIÔNÀLIZÆTIØN@Kit.com')));
		$this->assertFalse($method->invoke($this->subscriber, '987654321', hash('sha256', strtolower('IÑTËRNÂTIÔNÀLIZÆTIØN@Kit.com'))));

		remove_filter( 'pre_http_request', array( $this, 'mockSubscriberResponse' ) );
	}

	/**
	 * Test that the subscriber ID in the pending cookie is returned and stored in the signed
	 * cookie when the hashed email address matches the subscriber, and the pending cookie
	 * is deleted.
	 *
	 * @since   3.5.6
	 */
	public function testPendingSubscriberIDVerified()
	{
		$requests = $this->countKitAPIRequests();
		add_filter( 'pre_http_request', array( $this, 'mockSubscriberResponse' ), 10, 3 );

		$_COOKIE['kit_pending_subscriber'] = '987654321.' . hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com');

		// Assert the subscriber ID is returned, stored in the signed cookie, and the pending cookie deleted.
		$this->assertEquals('987654321', $this->subscriber->get_subscriber_id());
		$this->assertArrayNotHasKey('kit_pending_subscriber', $_COOKIE);
		$this->assertEquals(hash_hmac('sha256', 'ck_subscriber_id_987654321', wp_salt()), $_COOKIE['ck_subscriber_id_signature']);

		// Assert later calls in the request use the signed cookie, without another API request.
		$this->assertEquals('987654321', ( new \ConvertKit_Subscriber() )->get_subscriber_id());
		$this->assertEquals(1, $requests->count);
	}

	/**
	 * Test that the subscriber ID in the pending cookie is ignored and the pending cookie deleted
	 * when the hashed email address doesn't match the subscriber.
	 *
	 * @since   3.5.6
	 */
	public function testPendingSubscriberIDWithInvalidHashedEmail()
	{
		add_filter( 'pre_http_request', array( $this, 'mockSubscriberResponse' ), 10, 3 );

		$_COOKIE['kit_pending_subscriber'] = '987654321.' . hash('sha256', 'not-the-subscriber@kit.com');

		$this->assertFalse($this->subscriber->get_subscriber_id());
		$this->assertArrayNotHasKey('kit_pending_subscriber', $_COOKIE);
		$this->assertArrayNotHasKey('ck_subscriber_id_signature', $_COOKIE);
	}

	/**
	 * Test that the subscriber ID in the pending cookie is ignored and the pending cookie deleted
	 * when Kit can't be reached.
	 *
	 * @since   3.5.6
	 */
	public function testPendingSubscriberIDWhenAPIFails()
	{
		add_filter( 'pre_http_request', array( $this, 'mockErrorResponse' ), 10, 3 );

		$_COOKIE['kit_pending_subscriber'] = '111111111.' . hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com');

		$this->assertFalse($this->subscriber->get_subscriber_id());
		$this->assertArrayNotHasKey('kit_pending_subscriber', $_COOKIE);
		$this->assertArrayNotHasKey('ck_subscriber_id_signature', $_COOKIE);
	}

	/**
	 * Test that an invalid pending cookie is ignored and deleted, without an API request.
	 *
	 * @since   3.5.6
	 */
	public function testPendingSubscriberIDWithInvalidFormat()
	{
		$requests = $this->countKitAPIRequests();
		$hash     = hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com');

		foreach ( [ 'abc.' . $hash, '987654321.abc', '987654321', $hash, '987654321.' . $hash . '.1', '-1.' . $hash ] as $value ) {
			$_COOKIE['kit_pending_subscriber'] = $value;
			$this->assertFalse($this->subscriber->get_subscriber_id(), $value);
			$this->assertArrayNotHasKey('kit_pending_subscriber', $_COOKIE, $value);
		}

		$this->assertEquals(0, $requests->count);
	}

	/**
	 * Test that the pending cookie is ignored, and not deleted, when the signed cookie
	 * identifies the subscriber.
	 *
	 * @since   3.5.6
	 */
	public function testPendingSubscriberIDIgnoredWhenSignedCookieExists()
	{
		$requests = $this->countKitAPIRequests();

		$_COOKIE['ck_subscriber_id']           = '123';
		$_COOKIE['ck_subscriber_id_signature'] = hash_hmac('sha256', 'ck_subscriber_id_123', wp_salt());
		$_COOKIE['kit_pending_subscriber']     = '987654321.' . hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com');

		$this->assertEquals('123', $this->subscriber->get_subscriber_id());
		$this->assertArrayHasKey('kit_pending_subscriber', $_COOKIE);
		$this->assertEquals(0, $requests->count);
	}

	/**
	 * Test that forget() deletes the pending cookie.
	 *
	 * @since   3.5.6
	 */
	public function testForgetDeletesPendingSubscriberID()
	{
		$_COOKIE['kit_pending_subscriber'] = '987654321.' . hash('sha256', 'iñtërnâtiônàlizætiøn@kit.com');

		$this->subscriber->forget();

		$this->assertArrayNotHasKey('kit_pending_subscriber', $_COOKIE);
	}

	/**
	 * Counts the requests made to the Kit API, returning an object whose `count` property
	 * holds the number of requests.
	 *
	 * @since   3.5.6
	 *
	 * @return  object
	 */
	private function countKitAPIRequests()
	{
		$requests = (object) [ 'count' => 0 ];
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( $requests ) {
				if ( strpos( $url, 'https://api.kit.com/' ) === 0 ) {
					++$requests->count;
				}
				return $response;
			},
			1,
			3
		);

		return $requests;
	}

	/**
	 * Mocks an error response for any Kit API request.
	 *
	 * @since   3.5.6
	 *
	 * @param   mixed  $response       HTTP Response.
	 * @param   array  $parsed_args    Request arguments.
	 * @param   string $url            Request URL.
	 * @return  mixed
	 */
	public function mockErrorResponse( $response, $parsed_args, $url )
	{
		if ( strpos( $url, 'https://api.kit.com/' ) !== 0 ) {
			return $response;
		}

		return array(
			'headers'       => array(),
			'body'          => wp_json_encode( array( 'errors' => array( 'Internal server error' ) ) ),
			'response'      => array(
				'code'    => 500,
				'message' => 'Internal Server Error',
			),
			'cookies'       => array(),
			'http_response' => null,
		);
	}

	/**
	 * Mocks the API response when fetching a subscriber, returning an email address
	 * with whitespace, uppercase and non-ASCII characters.
	 *
	 * @since   3.4.7
	 *
	 * @param   mixed  $response       HTTP Response.
	 * @param   array  $parsed_args    Request arguments.
	 * @param   string $url            Request URL.
	 * @return  mixed
	 */
	public function mockSubscriberResponse( $response, $parsed_args, $url )
	{
		// Only mock requests made to the subscriber endpoint.
		if ( strpos( $url, 'https://api.kit.com/v4/subscribers/987654321' ) === false ) {
			return $response;
		}

		return array(
			'headers'       => array(),
			'body'          => wp_json_encode(
				array(
					'subscriber' => array(
						'id'            => 987654321,
						'first_name'    => null,
						'email_address' => ' IÑTËRNÂTIÔNÀLIZÆTIØN@Kit.com ',
						'state'         => 'active',
						'created_at'    => '2026-01-01T00:00:00Z',
						'fields'        => array(),
					),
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
}

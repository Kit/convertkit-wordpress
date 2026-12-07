<?php

namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests that the ck_subscriber_id is removed from the URL by the Plugin's JS.
 *
 * @since   2.5.7
 */
class SubscriberIDURLCest
{
	/**
	 * Run common actions before running the test functions in this class.
	 *
	 * @since   2.5.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _before(EndToEndTester $I)
	{
		$I->activateKitPlugin($I);
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);
	}

	/**
	 * Test that the ck_subscriber_id parameter is removed from the URL.
	 *
	 * @since   2.5.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscriberIDRemovedFromURL(EndToEndTester $I)
	{
		// Create Page.
		$I->havePageInDatabase(
			[
				'post_name'    => 'kit-subscriber-id-url',
				'post_content' => 'Test',
			]
		);

		// Confirm that a blank ck_subscriber_id does not cause a fatal error.
		$I->amOnPage('/kit-subscriber-id-url?ck_subscriber_id=');
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that a non-numeric ck_subscriber_id does not cause a fatal error.
		$I->amOnPage('/kit-subscriber-id-url?ck_subscriber_id=abcde');
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that the ck_subscriber_id was removed.
		$I->amOnPage('/kit-subscriber-id-url?ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID']);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('#', $I->grabFromCurrentUrl());

		// Load the Page with UTM parameters at the end.
		$I->amOnPage('/kit-subscriber-id-url?ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'] . '&utm_source=email&utm_medium=email');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email&utm_medium=email', $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('#', $I->grabFromCurrentUrl());

		// Load the Page with UTM parameters at the start.
		$I->amOnPage('/kit-subscriber-id-url?utm_source=email&utm_medium=email&ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID']);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email&utm_medium=email', $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('#', $I->grabFromCurrentUrl());
	}

	/**
	 * Test that the sh_kit parameter is removed from the URL, with or without the ck_subscriber_id parameter,
	 * retaining other parameters and the hash.
	 *
	 * @since   3.5.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testHashedEmailRemovedFromURL(EndToEndTester $I)
	{
		// Create Page.
		$I->havePageInDatabase(
			[
				'post_name'    => 'kit-hashed-email-url',
				'post_content' => 'Test',
			]
		);

		$hashedEmail = hash('sha256', 'subscriber@kit.com');

		// Confirm that the ck_subscriber_id and sh_kit parameters are removed, retaining UTM parameters.
		$I->amOnPage('/kit-hashed-email-url?ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'] . '&sh_kit=' . $hashedEmail . '&utm_source=email&utm_medium=email');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id', $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('sh_kit', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email&utm_medium=email', $I->grabFromCurrentUrl());

		// Confirm that the sh_kit parameter is removed when the ck_subscriber_id parameter isn't included.
		$I->amOnPage('/kit-hashed-email-url?utm_source=email&sh_kit=' . $hashedEmail);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('sh_kit', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email', $I->grabFromCurrentUrl());

		// Confirm that the hash is retained.
		$I->amOnPage('/kit-hashed-email-url?sh_kit=' . $hashedEmail . '#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('sh_kit', $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('?', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('#hash', $I->grabFromCurrentUrl());
	}

	/**
	 * Test that the subscriber ID cookie is set as HttpOnly, so it can't be read by JavaScript.
	 *
	 * @since   3.5.3
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscriberIDCookieIsHttpOnly(EndToEndTester $I)
	{
		// Create Page with the Tag setting, so the subscriber ID is read from the request and stored in the cookie.
		$pageID = $I->havePostInDatabase(
			[
				'post_type'  => 'page',
				'post_title' => 'Kit: Subscriber ID Cookie',
				'meta_input' => [
					'_wp_convertkit_post_meta' => [
						'form'             => '0',
						'landing_page'     => '',
						'tag'              => $_ENV['CONVERTKIT_API_TAG_ID'],
						'restrict_content' => '',
					],
				],
			]
		);

		// Load the Page with a subscriber ID, so the cookie is set.
		$I->amOnPage('/?p=' . $pageID . '&ck_subscriber_id=abcde');
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm the cookie was set, but can't be read by JavaScript.
		$I->seeCookie('ck_subscriber_id');
		$I->assertStringNotContainsString('ck_subscriber_id', $I->executeJS('return document.cookie;'));
	}

	/**
	 * Test that the ck_subscriber_id parameter is removed from the URL
	 * and that a hash is retained if specified in the URL
	 *
	 * @since   2.7.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscriberIDRemovedFromURLAndHashRetainedWhenSpecified(EndToEndTester $I)
	{
		// Create Page.
		$I->havePageInDatabase(
			[
				'post_name'    => 'kit-subscriber-id-url-hash',
				'post_content' => 'Test',
			]
		);

		// Confirm that a blank ck_subscriber_id does not cause a fatal error.
		$I->amOnPage('/kit-subscriber-id-url-hash?ck_subscriber_id=#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that a non-numeric ck_subscriber_id does not cause a fatal error.
		$I->amOnPage('/kit-subscriber-id-url-hash?ck_subscriber_id=abcde#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that the ck_subscriber_id was removed.
		$I->amOnPage('/kit-subscriber-id-url-hash?ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'] . '#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringContainsString('#hash', $I->grabFromCurrentUrl());

		// Load the Page with UTM parameters at the end.
		$I->amOnPage('/kit-subscriber-id-url-hash?ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'] . '&utm_source=email&utm_medium=email#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email&utm_medium=email', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('#hash', $I->grabFromCurrentUrl());

		// Load the Page with UTM parameters at the start.
		$I->amOnPage('/kit-subscriber-id-url-hash?utm_source=email&utm_medium=email&ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'] . '#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('ck_subscriber_id=' . $_ENV['CONVERTKIT_API_SUBSCRIBER_ID'], $I->grabFromCurrentUrl());
		$I->assertStringContainsString('?utm_source=email&utm_medium=email', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('#hash', $I->grabFromCurrentUrl());
	}

	/**
	 * Test that no query separator is appended to the URL when a valid ck_subscriber_id exists.
	 *
	 * @since   2.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testQuerySeparatorNotAppendedToURLWhenCookieExists(EndToEndTester $I)
	{
		// Create Page.
		$I->havePageInDatabase(
			[
				'post_name'    => 'kit-subscriber-id-cookie',
				'post_content' => 'Test',
			]
		);

		// Set the ck_subscriber_id cookie.
		$I->setRestrictContentCookie($I, $_ENV['CONVERTKIT_API_SIGNED_SUBSCRIBER_ID']);

		// Confirm that no query parameters does not append a separator/question mark.
		$I->amOnPage('/kit-subscriber-id-url');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('?', $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('#', $I->grabFromCurrentUrl());
	}

	/**
	 * Test that no query separator is appended to the URL when a valid ck_subscriber_id exists
	 * and that a hash is retained if specified in the URL
	 *
	 * @since   2.7.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testQuerySeparatorNotAppendedToURLWhenCookieExistsAndHashRetainedWhenSpecified(EndToEndTester $I)
	{
		// Create Page.
		$I->havePageInDatabase(
			[
				'post_name'    => 'kit-subscriber-id-cookie-hash',
				'post_content' => 'Test',
			]
		);

		// Set the ck_subscriber_id cookie.
		$I->setRestrictContentCookie($I, $_ENV['CONVERTKIT_API_SIGNED_SUBSCRIBER_ID']);

		// Confirm that no query parameters does not append a separator/question mark.
		$I->amOnPage('/kit-subscriber-id-url#hash');
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->wait(2);
		$I->assertStringNotContainsString('?', $I->grabFromCurrentUrl());
		$I->assertStringContainsString('#hash', $I->grabFromCurrentUrl());
	}

	/**
	 * Deactivate and reset Plugin(s) after each test, if the test passes.
	 * We don't use _after, as this would provide a screenshot of the Plugin
	 * deactivation and not the true test error.
	 *
	 * @since   2.5.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _passed(EndToEndTester $I)
	{
		$I->clearRestrictContentCookie($I);
		$I->deactivateKitPlugin($I);
		$I->resetKitPlugin($I);
	}
}

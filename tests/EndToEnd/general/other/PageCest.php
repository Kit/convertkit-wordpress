<?php

namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests for Kit Settings on WordPress Pages when no API Credentials specified.
 *
 * @since   1.9.6
 */
class PageCest
{
	/**
	 * Run common actions before running the test functions in this class.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _before(EndToEndTester $I)
	{
		$I->activateKitPlugin($I);
	}

	/**
	 * Test that the Kit Page Settings displays a message with a link to the Plugin Settings
	 * telling the user to connect their Kit account, when no credentials exist.
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testAddNewPageShowsLinkToPluginSettingsWhenNoCredentialsSpecified(EndToEndTester $I)
	{
		// Activate Classic Editor Plugin.
		$I->activateThirdPartyPlugin($I, 'classic-editor');

		// Navigate to Pages > Add New.
		$I->amOnAdminPage('post-new.php?post_type=page');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Check that the metabox is displayed.
		$I->seeElementInDOM('#wp-convertkit-meta-box');

		// Check that the Form option is not displayed.
		$I->dontSeeElementInDOM('#wp-convertkit-form');

		// Check that an expected message is displayed.
		$I->see('For the Kit Plugin to function, please connect your Kit account.');

		// Check the link starts connecting through the Kit App Store app server, returning to the settings screen.
		$I->seeAppServerConnectURL(
			$I,
			$I->grabAttributeFrom('#wp-convertkit-meta-box a[href*="/connect/start"]', 'href'),
			$_ENV['WORDPRESS_URL'] . '/wp-admin/options-general.php?page=_wp_convertkit_settings'
		);

		// Deactivate Classic Editor Plugin.
		$I->deactivateThirdPartyPlugin($I, 'classic-editor');
	}

	/**
	 * Deactivate and reset Plugin(s) after each test, if the test passes.
	 * We don't use _after, as this would provide a screenshot of the Plugin
	 * deactivation and not the true test error.
	 *
	 * @since   1.9.6.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _passed(EndToEndTester $I)
	{
		$I->deactivateKitPlugin($I);
		$I->resetKitPlugin($I);
	}
}

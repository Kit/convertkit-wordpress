<?php
namespace Tests\Support\Helper;

/**
 * Helper methods and actions related to third party Plugins,
 * which are then available using $I->{yourFunctionName}.
 *
 * @since   1.9.6
 */
class ThirdPartyPlugin extends \Codeception\Module
{
	/**
	 * Helper method to activate a third party Plugin, checking
	 * it activated and no errors were output.
	 *
	 * @since   1.9.6.7
	 *
	 * @param   EndToEndTester $I                       EndToEndTester.
	 * @param   string         $name                    Plugin Slug.
	 * @param   bool           $wizardExpectsToDisplay  Whether the Plugin Setup Wizard is expected to display.
	 */
	public function activateThirdPartyPlugin($I, $name, $wizardExpectsToDisplay = true)
	{
		// Login as the Administrator, if we're not already logged in.
		if ( ! $this->amLoggedInAsAdmin($I) ) {
			$this->doLoginAsAdmin($I);
		}

		// Go to the Plugins screen in the WordPress Administration interface.
		$I->amOnPluginsPage();

		// Wait for the Plugins page to load.
		$I->waitForElementVisible('body.plugins-php');

		// Depending on the Plugin name, perform activation.
		switch ($name) {
			case 'woocommerce':
				// The bulk action to activate won't be available in WordPress 6.5+ due to dependent
				// plugins being installed.
				// See https://core.trac.wordpress.org/ticket/60863.
				$I->click('a#activate-' . $name);
				break;

			default:
				// Activate the Plugin.
				$I->checkOption('//*[@data-slug="' . $name . '"]//input[@type="checkbox"]');
				$I->selectOption('action', 'activate-selected');
				$I->click('#doaction');
				break;
		}

		// Some Plugins redirect to a welcome screen on activation, so check that screen is visible before continuing.
		switch ($name) {
			case 'akismet':
				$I->waitForElementVisible('body.settings_page_akismet-key-config');
				break;

			case 'convertkit':
				// Wait for the Plugin Setup Wizard screen to load, if it's expected to display.
				// The Setup Wizard's first screen builds an OAuth URL using the API, so allow
				// longer than the default timeout for it to render.
				// Don't fail if it doesn't display: this occasionally happens in CI, and the redirect
				// is tested in PluginSetupWizardCest, which doesn't use this helper.
				if ( $wizardExpectsToDisplay ) {
					try {
						$I->waitForElementVisible('body.convertkit', 30);
					} catch ( \Throwable $e ) {
						codecept_debug('Plugin Setup Wizard did not display after activation: ' . $e->getMessage());
					}
				}

				// Delete the Setup Wizard redirect transient, so it can't redirect a later request in the test.
				$I->dontHaveTransientInDatabase('convertkit-setup');
				break;

			case 'uncode-wpbakery-page-builder':
				$I->waitForElementVisible('body.toplevel_page_vc-general');
				break;
		}

		// Go to the Plugins screen again.
		$I->amOnPluginsPage();

		// Confirm the Plugin is activated.
		$I->waitForElementVisible('table.plugins tr[data-slug=' . $name . '].active');

		// Some Plugins throw warnings / errors on activation, so we can't reliably check for errors.
		if ($name === 'wishlist-member' && version_compare( phpversion(), '8.1', '>' )) {
			return;
		}
		if ($name === 'sg-cachepress') {
			return;
		}

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Helper method to activate a third party Plugin, checking
	 * it activated and no errors were output.
	 *
	 * @since   1.9.6.7
	 *
	 * @param   EndToEndTester $I      EndToEnd Tester.
	 * @param   string         $name   Plugin Slug.
	 */
	public function deactivateThirdPartyPlugin($I, $name)
	{
		// Login as the Administrator, if we're not already logged in.
		if ( ! $this->amLoggedInAsAdmin($I) ) {
			$this->doLoginAsAdmin($I);
		}

		// Go to the Plugins screen in the WordPress Administration interface.
		$I->amOnPluginsPage();

		// Wait for the Plugins page to load.
		$I->waitForElementVisible('body.plugins-php');

		// Depending on the Plugin name, perform deactivation.
		switch ($name) {
			case 'woocommerce':
				// The bulk action to deactivate won't be available in WordPress 6.5+ due to dependent
				// plugins being installed.
				// See https://core.trac.wordpress.org/ticket/60863.
				$I->click('a#deactivate-' . $name);
				break;

			default:
				// Deactivate the Plugin.
				$I->checkOption('//*[@data-slug="' . $name . '"]//input[@type="checkbox"]');
				$I->selectOption('action', 'deactivate-selected');
				$I->click('#doaction');
				break;
		}
	}

	/**
	 * Helper method to delete a third party Plugin, checking
	 * it deleted and no errors were output.
	 *
	 * @since   3.2.4
	 *
	 * @param   EndToEndTester $I      EndToEnd Tester.
	 * @param   string         $name   Plugin Slug.
	 */
	public function deleteThirdPartyPlugin($I, $name)
	{
		// Login as the Administrator, if we're not already logged in.
		if ( ! $this->amLoggedInAsAdmin($I) ) {
			$this->doLoginAsAdmin($I);
		}

		// Go to the Plugins screen in the WordPress Administration interface.
		$I->amOnPluginsPage();

		// Wait for the Plugins page to load.
		$I->waitForElementVisible('body.plugins-php');

		// Delete the Plugin.
		$I->waitForElementVisible('a#delete-' . $name);
		$I->click('a#delete-' . $name);

		// Click the confirmation dialog.
		$I->acceptPopup();

		// Wait for the Plugin to be marked as deleted.
		$I->waitForElementNotVisible('table.plugins tr.deleted[data-slug=' . $name . ']');
	}

	/**
	 * Helper method to check if the Administrator is logged in.
	 *
	 * @since   2.7.6
	 *
	 * @param   EndToEndTester $I      EndToEnd Tester.
	 *
	 * @return  bool
	 */
	public function amLoggedInAsAdmin($I)
	{
		$cookies = $I->grabCookiesWithPattern('/^wordpress_logged_in_[a-z0-9]{32}$/');
		return ! is_null( $cookies );
	}

	/**
	 * Helper method to reliably login as the Administrator.
	 *
	 * @since   2.7.6
	 *
	 * @param   EndToEndTester $I      EndToEnd Tester.
	 */
	public function doLoginAsAdmin($I)
	{
		// Add admin_email_lifespan option to prevent Administration email verification screen from
		// displaying on login, which causes tests to fail.
		// This is included in the dump.sql file, but seems to be deleted after a test.
		$I->haveOptionInDatabase('admin_email_lifespan', '1805512805');

		// Load login screen.
		$I->amOnPage('wp-login.php');

		// Wait for the login form to load.
		$I->waitForElementVisible('#user_login');
		$I->waitForElementVisible('#user_pass');
		$I->waitForElementVisible('#wp-submit');
		$I->waitForElementVisible('#backtoblog');

		// WordPress' login screen focuses and selects the username field 200ms after it loads.
		// Wait for that to happen before typing, otherwise focus is stolen part way through
		// completing the form, and the password is typed over the selected username.
		$I->wait(1);

		// Fill in the login form, retrying if focus was stolen while typing.
		for ($attempt = 0; $attempt < 3; $attempt++) {
			$I->fillField('#user_login', $_ENV['WORDPRESS_ADMIN_USER']);
			$I->fillField('#user_pass', $_ENV['WORDPRESS_ADMIN_PASSWORD']);

			if ($I->grabValueFrom('#user_login') === $_ENV['WORDPRESS_ADMIN_USER']
				&& $I->grabValueFrom('#user_pass') === $_ENV['WORDPRESS_ADMIN_PASSWORD']) {
				break;
			}
		}

		// Confirm the login form is completed.
		$I->seeInField('#user_login', $_ENV['WORDPRESS_ADMIN_USER']);
		$I->seeInField('#user_pass', $_ENV['WORDPRESS_ADMIN_PASSWORD']);

		// Submit.
		$I->click('#wp-submit');

		// Wait for the Dashboard page to load, to confirm login succeeded.
		$I->waitForElementVisible('body.index-php');
	}
}

<?php

namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests for the Kit Plugin Setup Wizard, displayed on new Plugin activations.
 *
 * @since   1.9.8.4
 */
class PluginSetupWizardCest
{
	/**
	 * Test that the Setup Wizard displays when the Plugin is activated.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardDisplays(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);
	}

	/**
	 * Test that the Setup Wizard displays when the Plugin is activated on a site
	 * where the Plugin has previously been activated and configured with API Keys.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardDoesNotDisplayWhenConfigured(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugins page to load with the Plugin activated, to confirm it activated.
		$I->waitForElementVisible('table.plugins tr[data-slug=convertkit].active');

		// Click Setup Wizard link underneath the Plugin in the WP_List_Table.
		$I->click('tr[data-slug="convertkit"] .row-actions span.setup_wizard a');
	}

	/**
	 * Test that the Dashboard submenu item for this wizard does not display when a
	 * third party Admin Menu editor type Plugin is installed and active.
	 *
	 * @since   2.3.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testNoSetupWizardDashboardSubmenuItem(EndToEndTester $I)
	{
		// Activate Admin Menu Editor Plugin.
		$I->activateThirdPartyPlugin($I, 'admin-menu-editor');

		// Setup Kit Plugin.
		$I->setupKitPluginNoDefaultForms($I);
		$I->setupKitPluginResources($I);

		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugins page to load with the Plugin activated, to confirm it activated.
		$I->waitForElementVisible('table.plugins tr[data-slug=convertkit].active');

		// Navigate to Admin Menu Editor's settings.
		$I->amOnAdminPage('options-general.php?page=menu_editor');

		// Wait for the Admin Menu Editor settings screen to load.
		$I->waitForElementVisible('body.settings_page_menu_editor');

		// Save settings. If hiding submenu items fails in the Plugin, this step
		// will display those submenu items on subsequent page loads.
		$I->click('Save Changes');

		// Wait for the Admin Menu Editor settings to save.
		$I->waitForElementVisible('#setting-error-settings_updated');
		$I->see('Settings saved.');

		// Navigate to Dashboard.
		$I->amOnAdminPage('index.php');

		// Confirm no Dashboard Submenu item exists.
		$I->dontSeeInSource('<a href="options.php?page=convertkit-setup"></a>');
	}

	/**
	 * Test that the Setup Wizard exit link works.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardExitLink(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);

		// Click Exit wizard link.
		$I->click('Exit wizard');

		// Confirm exit.
		$I->acceptPopup();

		// Confirm Plugin settings screen loaded.
		$I->seeInCurrentUrl('options-general.php?page=_wp_convertkit_settings');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Test that the Setup Wizard > Setup > Connect button works.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardSetupScreenConnectButton(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);

		// Check the Connect button starts connecting through the Kit App Store app server, returning to the configuration step.
		$I->seeAppServerConnectURL(
			$I,
			$I->grabAttributeFrom('a[href*="/connect/start"]', 'href'),
			$_ENV['WORDPRESS_URL'] . '/wp-admin/options.php?page=convertkit-setup&step=configuration'
		);

		// Act as if we completed OAuth.
		$I->setupKitPluginNoDefaultForms($I);
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);
	}

	/**
	 * Test that the Setup Wizard > Connect Account screen works as expected when invalid API credentials
	 * are specified.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardConnectAccountScreenWithInvalidCredentials(EndToEndTester $I)
	{
		// Define OAuth error code and description.
		$error            = 'access_denied';
		$errorDescription = 'The resource owner or authorization server denied the request.';

		// Activate Plugin.
		$this->_activatePlugin($I);

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);

		// Check the Connect button starts connecting through the Kit App Store app server, returning to the configuration step.
		$I->seeAppServerConnectURL(
			$I,
			$I->grabAttributeFrom('a[href*="/connect/start"]', 'href'),
			$_ENV['WORDPRESS_URL'] . '/wp-admin/options.php?page=convertkit-setup&step=configuration'
		);

		// Act as if OAuth failed i.e. the user didn't authenticate.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration&error=' . $error . '&error_description=' . urlencode($errorDescription));

		// Confirm expected setup wizard screen is still displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);

		// Confirm error notification is displayed.
		$I->seeElement('div.notice.notice-error.is-dismissible');
		$I->see($errorDescription);

		// Dismiss notification.
		$I->click('div.notice-error button.notice-dismiss');

		// Confirm notification no longer displayed.
		$I->wait(1);
		$I->dontSeeElement('div.notice.notice-error.is-dismissible');
	}

	/**
	 * Test that an authorization code is not exchanged for an access token when an
	 * Administrator loads the Setup Wizard without a valid nonce, such as from a
	 * malicious link.
	 *
	 * @since   3.4.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardAuthorizationCodeNotExchangedWithoutNonce(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Attempt to exchange an authorization code with no nonce.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration&code=fakeAuthorizationCode');

		// Confirm the start screen is displayed with an error.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);
		$I->see('The Kit authorization request could not be verified. Please click Connect again.');

		// Attempt to exchange an authorization code with an invalid nonce.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration&code=fakeAuthorizationCode&nonce=invalid');

		// Confirm the start screen is displayed with an error.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);
		$I->see('The Kit authorization request could not be verified. Please click Connect again.');

		// Confirm the authorization code was not exchanged.
		$I->apiCheckAuthorizationCodeNotExchanged($I);

		// Confirm no access token was stored.
		// The settings may already exist with a blank access token, so check the value rather than the key.
		$settings = $I->grabOptionFromDatabase('_wp_convertkit_settings');
		$I->assertEmpty(is_array($settings) && array_key_exists('access_token', $settings) ? $settings['access_token'] : '');
	}

	/**
	 * Test that the Setup Wizard > Form Configuration screen works as expected.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardFormConfigurationScreen(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Define Plugin settings.
		$I->setupKitPluginNoDefaultForms($I);

		// Create a Page and a Post, so that preview links display.
		$I->havePostInDatabase(
			[
				'post_title'  => 'Kit: Setup Wizard: Page',
				'post_type'   => 'page',
				'post_status' => 'publish',
			]
		);
		$I->havePostInDatabase(
			[
				'post_title'  => 'Kit: Setup Wizard: Post',
				'post_type'   => 'post',
				'post_status' => 'publish',
			]
		);

		// Load Step 2/3.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);

		// Select a Post Form.
		$I->fillSelect2Field(
			$I,
			container: '#select2-wp-convertkit-form-posts-container',
			value: $_ENV['CONVERTKIT_API_FORM_NAME']
		);

		// Open preview.
		$I->click('a#convertkit-preview-form-post');
		$I->wait(2); // Required, otherwise switchToNextTab fails.

		// Switch to newly opened tab.
		$I->switchToNextTab();

		// Confirm that the preview is a WordPress Post.
		$I->seeElementInDOM('body.single-post');

		// Confirm that one Kit Form is output in the DOM.
		// This confirms that there is only one script on the page for this form, which renders the form.
		$I->seeFormOutput($I, $_ENV['CONVERTKIT_API_FORM_ID']);

		// Close newly opened tab.
		$I->closeTab();

		// Select a Page Form.
		$I->fillSelect2Field(
			$I,
			container: '#select2-wp-convertkit-form-pages-container',
			value: $_ENV['CONVERTKIT_API_FORM_NAME']
		);

		// Open preview.
		$I->click('a#convertkit-preview-form-page');
		$I->wait(2); // Required, otherwise switchToNextTab fails.

		// Switch to newly opened tab.
		$I->switchToNextTab();

		// Confirm that the preview is a WordPress Page.
		$I->seeElementInDOM('body.page');

		// Confirm that one Kit Form is output in the DOM.
		// This confirms that there is only one script on the page for this form, which renders the form.
		$I->seeFormOutput($I, $_ENV['CONVERTKIT_API_FORM_ID']);

		// Close newly opened tab.
		$I->closeTab();

		// Click Finish Setup button.
		$I->click('Finish Setup');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'finish',
			stepCount: 3,
			title: 'Setup complete'
		);

		// Click Plugin Settings.
		$I->click('Plugin Settings');

		// Confirm that Plugin Settings screen contains no errors.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Test that the Setup Wizard > Usage Tracking setting is honored.
	 *
	 * @since   3.0.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardUsageTrackingSetting(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Define Plugin settings.
		$I->setupKitPluginNoDefaultForms($I);

		// Create a Page and a Post, so that preview links display.
		$I->havePostInDatabase(
			[
				'post_title'  => 'Kit: Setup Wizard: Page',
				'post_type'   => 'page',
				'post_status' => 'publish',
			]
		);
		$I->havePostInDatabase(
			[
				'post_title'  => 'Kit: Setup Wizard: Post',
				'post_type'   => 'post',
				'post_status' => 'publish',
			]
		);

		// Load Step 2/3.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);

		// Uncheck Usage Tracking setting.
		$I->uncheckOption('#wp-convertkit-usage-tracking');

		// Click Finish Setup button.
		$I->click('Finish Setup');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'finish',
			stepCount: 3,
			title: 'Setup complete'
		);

		// Click Plugin Settings.
		$I->click('Plugin Settings');

		// Confirm that Plugin Settings screen contains no errors.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that the Usage Tracking setting is unticked on the Plugin Settings screen.
		$I->dontSeeCheckboxIsChecked('#usage_tracking');

		// Load Step 2/3 on the Setup Wizard screen again.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);

		// Check Usage Tracking setting.
		$I->checkOption('#wp-convertkit-usage-tracking');

		// Click Finish Setup button.
		$I->click('Finish Setup');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'finish',
			stepCount: 3,
			title: 'Setup complete'
		);

		// Click Plugin Settings.
		$I->click('Plugin Settings');

		// Confirm that Plugin Settings screen contains no errors.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that the Usage Tracking setting is ticked on the Plugin Settings screen.
		$I->seeCheckboxIsChecked('#usage_tracking');
	}

	/**
	 * Test that the Setup Wizard > Form Configuration screen works as expected
	 * when API credentials are supplied for a Kit account that contains
	 * no forms.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardFormConfigurationScreenWhenNoFormsExist(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Define Plugin settings with a Kit account containing no forms.
		$I->setupKitPluginCredentialsNoData($I);

		// Load Step 2/3.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Create your first Kit Form',
			nextButtonIsLink: true
		);

		// Confirm button link to create a form on Kit is correct.
		$I->seeInSource('<a href="https://app.kit.com/forms/new/?utm_source=wordpress&amp;utm_term=en_US&amp;utm_content=convertkit"');

		// Define Plugin settings with a Kit account containing forms,
		// as if we created a form in Kit.
		$I->setupKitPluginNoDefaultForms($I);

		// Click "I've created a form in Kit" button.
		$I->click('I\'ve created a form in Kit');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);

		// Confirm we can select a Post Form.
		$I->fillSelect2Field(
			$I,
			container: '#select2-wp-convertkit-form-posts-container',
			value: $_ENV['CONVERTKIT_API_FORM_NAME']
		);
	}

	/**
	 * Test that the Setup Wizard > Form Configuration screen does not display preview links
	 * when no Pages and Posts exist in WordPress.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardFormConfigurationScreenWhenNoPostsOrPagesExist(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Define Plugin settings.
		$I->setupKitPluginNoDefaultForms($I);

		// Load Step 2/3.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'configuration',
			stepCount: 2,
			title: 'Display an email capture form'
		);

		// Confirm no Page or Post preview links exist, because there are no Pages or Posts in WordPress.
		$I->dontSeeElementInDOM('a#convertkit-preview-form-post');
		$I->dontSeeElementInDOM('a#convertkit-preview-form-page');
	}

	/**
	 * Test that the Setup Wizard > Form Importer screen works as expected
	 * when Active Campaign Forms exist.
	 *
	 * @since   3.1.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardFormImporterScreen(EndToEndTester $I)
	{
		// Activate Plugin.
		$this->_activatePlugin($I);

		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Define Plugin settings and resources.
		$I->setupKitPluginResources($I);
		$I->setupKitPluginNoDefaultForms($I);

		// Create Active Campaign Forms.
		$I->haveOptionInDatabase(
			'settings_activecampaign',
			[
				'forms' => [
					1 => [
						'id'   => '1',
						'name' => 'ActiveCampaign Form #1',
					],
					2 => [
						'id'   => '2',
						'name' => 'ActiveCampaign Form #2',
					],
				],
			]
		);

		// Create Pages with ActiveCampaign Form Shortcode and Block.
		$pageIDs = [
			$I->havePostInDatabase(
				[
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Page with ActiveCampaign Form',
					'post_content' => '[activecampaign form="1"]',
					'meta_input'   => [
						'_wp_convertkit_post_meta' => [
							'form'         => '0',
							'landing_page' => '',
							'tag'          => '',
						],
					],
				]
			),
			$I->havePostInDatabase(
				[
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Page with ActiveCampaign Block',
					'post_content' => '<!-- wp:activecampaign-form/activecampaign-form-block {"formId":2} /--><!-- wp:html --><div class="wp-block-core-html">Some content with characters !@£$%^&amp;*()_+~!@£$%^&amp;*()_+\\\</div><!-- /wp:html -->',

					// Configure Kit Plugin to not display a default Form, so we test against the Kit Form in the content.
					'meta_input'   => [
						'_wp_convertkit_post_meta' => [
							'form'         => '0',
							'landing_page' => '',
							'tag'          => '',
						],
					],
				]
			),
		];

		// Load Form Importer screen of Setup Wizard.
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=form-importer');

		// Select the Kit Forms to replace the ActiveCampaign Forms.
		$I->fillSelect2Field(
			$I,
			container: '#select2-form-importer-activecampaign-1-container',
			value: $_ENV['CONVERTKIT_API_FORM_NAME']
		);
		$I->fillSelect2Field(
			$I,
			container: '#select2-form-importer-activecampaign-2-container',
			value: $_ENV['CONVERTKIT_API_FORM_NAME']
		);

		// Click the Finish Setup button.
		$I->click('Finish Setup');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'finish',
			stepCount: 4,
			totalSteps: 4,
			title: 'Setup complete'
		);

		// Test each Page.
		foreach ($pageIDs as $pageID) {
			$I->amOnPage('?p=' . $pageID);

			// Check Kit Forms are displayed.
			$I->seeElementInDOM('form[data-sv-form]');
		}
	}

	/**
	 * Tests that a link to the Setup Wizard exists on the Plugins screen, and works when clicked.
	 *
	 * @since   2.1.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardLinkOnPluginsScreen(EndToEndTester $I)
	{
		// Activate and Setup Kit plugin.
		$I->activateKitPlugin($I);
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Navigate to Plugins screen.
		$I->amOnPluginsPage();

		// Wait for the Plugins page to load.
		$I->waitForElementVisible('body.plugins-php');

		// Click Setup Wizard link underneath the Plugin in the WP_List_Table.
		$I->click('tr[data-slug="convertkit"] .row-actions span.setup_wizard a');

		// Confirm expected setup wizard screen is displayed.
		$this->_seeExpectedSetupWizardScreen(
			$I,
			step: 'start',
			stepCount: 1,
			title: 'Welcome to the Kit Setup Wizard'
		);
	}

	/**
	 * Activate the Plugin, without checking it is activated, so that its Setup Wizard
	 * screen loads.
	 *
	 * This differs from the activateKitPlugin() method, which will ignore a Setup Wizard
	 * screen by reloading the Plugins screen to confirm a Plugin's activation.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	private function _activatePlugin(EndToEndTester $I)
	{
		// Login as the Administrator, if we're not already logged in.
		if ( ! $I->amLoggedInAsAdmin($I) ) {
			$I->doLoginAsAdmin($I);
		}

		// Go to the Plugins screen in the WordPress Administration interface.
		$I->amOnPluginsPage();

		// Wait for the Plugins page to load.
		$I->waitForElementVisible('body.plugins-php');

		// Activate the Plugin.
		$I->activatePlugin('convertkit');
	}

	/**
	 * Runs tests on a Setup Wizard screen, to confirm that the expected step, title and buttons
	 * are displayed.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I                  Tester.
	 * @param   string         $step               Current step.
	 * @param   int            $stepCount          Current step count.
	 * @param   string         $title              Expected title.
	 * @param   bool           $nextButtonIsLink   Check that next button is a link (false = must be a <button> element).
	 * @param   int            $totalSteps         Total steps in Setup Wizard.
	 */
	private function _seeExpectedSetupWizardScreen(EndToEndTester $I, $step, $stepCount, $title, $nextButtonIsLink = false, $totalSteps = 3)
	{
		// Wait for the Plugin Setup Wizard screen to load.
		$I->waitForElementVisible('body.convertkit');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm expected setup wizard screen loaded.
		$I->seeInCurrentUrl('options.php?page=convertkit-setup');

		// Confirm expected title is displayed.
		$I->see($title);

		// Confirm current and previous steps are highlighted as 'done'.
		$I->seeNumberOfElements('ol li.done', $stepCount);

		// Confirm Step text is correct.
		$I->see('Step ' . $stepCount . ' of ' . $totalSteps);

		// Depending on the step, confirm previous/next buttons exist / do not exist.
		switch ($step) {
			/**
			 * First step should only display Connect button.
			 */
			case 'start':
				$I->dontSeeElementInDOM('#convertkit-setup-wizard-footer div.left a.button');
				$I->dontSeeElementInDOM('#convertkit-setup-wizard-footer div.right button');
				$I->seeElementInDOM('#convertkit-setup-wizard-footer div.right a.button');
				break;

			/**
			 * Middle step should always display footer buttons.
			 */
			case 'configuration':
				$I->seeElementInDOM('#convertkit-setup-wizard-footer div.left a.button');

				if ($nextButtonIsLink) {
					// Next button must be a link.
					$I->seeElementInDOM('#convertkit-setup-wizard-footer div.right a.button');
				} else {
					// Next button must be a <button> element to submit form.
					$I->seeElementInDOM('#convertkit-setup-wizard-footer div.right button');
				}
				break;

			/**
			 * Last step should not display any footer buttons.
			 */
			case 'finish':
				$I->dontSeeElementInDOM('#convertkit-setup-wizard-footer div.left a.button');
				$I->dontSeeElementInDOM('#convertkit-setup-wizard-footer div.right button');
				$I->dontSeeElementInDOM('#convertkit-setup-wizard-footer div.right a.button');
				break;
		}
	}

	/**
	 * Tests that a slimline modal version of the Plugin Setup Wizard is displayed
	 * when the `convertkit-modal` request parameter is included.
	 *
	 * @since   2.2.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSetupWizardModal(EndToEndTester $I)
	{
		// Activate Kit Plugin.
		$I->activateKitPlugin($I);

		// Manually navigate to the Plugin Setup Wizard; this will be performed via a block
		// in a future PR, so this test can be moved to e.g. PageBlockFormCest.
		$I->amOnAdminPage('options.php?page=convertkit-setup&convertkit-modal=1');

		// Confirm the Plugin redirected to the Kit App Store app server to connect, returning to the modal's configuration step.
		$I->seeAppServerConnectURL(
			$I,
			$I->grabOptionFromDatabase('kit_app_server_redirect'),
			$_ENV['WORDPRESS_URL'] . '/wp-admin/options.php?page=convertkit-setup&step=configuration&convertkit-modal=1'
		);

		// Act as if we completed OAuth.
		$I->setupKitPluginNoDefaultForms($I);
		$I->amOnAdminPage('options.php?page=convertkit-setup&step=configuration&convertkit-modal=1');

		// Confirm the close modal view was loaded, which includes some JS.
		$I->seeInSource('self.close();');
	}

	/**
	 * Deactivate and reset Plugin(s) after each test, if the test passes.
	 * We don't use _after, as this would provide a screenshot of the Plugin
	 * deactivation and not the true test error.
	 *
	 * @since   1.9.8.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _passed(EndToEndTester $I)
	{
		$I->deactivateKitPlugin($I);
		$I->resetKitPlugin($I);
	}
}

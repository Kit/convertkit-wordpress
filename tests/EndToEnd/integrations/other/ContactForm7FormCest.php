<?php

namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests for Kit Forms integration with Contact Form 7.
 *
 * @since   1.9.6
 */
class ContactForm7FormCest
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
		$I->activateThirdPartyPlugin($I, 'contact-form-7');
	}

	/**
	 * Tests that no Contact Form 7 settings display and a 'No Forms exist on Kit'
	 * notification displays when no credentials are defined in the Plugin's settings.
	 *
	 * @since   2.2.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7WhenNoCredentials(EndToEndTester $I)
	{
		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Confirm no settings table is displayed.
		$I->dontSeeElementInDOM('table.wp-list-table');
	}

	/**
	 * Test the Contact Form 7 Form integration works and that the subscriber's state is active
	 * when a single optin Form is specified.
	 *
	 * @since   3.3.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7ToKitSingleOptinFormMapping(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			$_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME']
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Confirm that the email address was added to Kit.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);

		// Confirm that the subscriber is active, as a form was used.
		// This honors a Form's single optin setting.
		$I->assertEquals('active', $subscriber['state']);

		// Check that the subscriber has the expected form and referrer value set.
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'],
			referrer: $_ENV['WORDPRESS_URL'] . $I->grabFromCurrentUrl()
		);
	}

	/**
	 * Test the Contact Form 7 Form integration works and that the subscriber's state is inactive
	 * when a double optin Form is specified.
	 *
	 * @since   3.3.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7ToKitDoubleOptinFormMapping(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			$_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_NAME']
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Wait for the API to update.
		$I->wait(2);

		// Confirm that the email address was added to Kit.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);

		// Confirm that the subscriber is inactive, as a form was used.
		// This honors a Form's double optin setting.
		// Kit marks the subscriber as bounced if the confirmation email to the test address has already bounced.
		$I->assertContains($subscriber['state'], [ 'inactive', 'bounced' ]);

		// Check that the subscriber has the expected form and referrer value set.
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_ID'],
			referrer: $_ENV['WORDPRESS_URL'] . $I->grabFromCurrentUrl()
		);
	}

	/**
	 * Test that saving a Contact Form 7 to Kit Tag Mapping works.
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7ToKitTagMapping(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			$_ENV['CONVERTKIT_API_TAG_NAME']
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Confirm that the email address was added to Kit.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);

		// Check that the subscriber has been assigned to the tag.
		$I->apiCheckSubscriberHasTag(
			$I,
			subscriberID: $subscriber['id'],
			tagID: $_ENV['CONVERTKIT_API_TAG_ID']
		);
	}

	/**
	 * Test that saving a Contact Form 7 to Kit Sequence Mapping works.
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7ToKitSequenceMapping(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			$_ENV['CONVERTKIT_API_SEQUENCE_NAME']
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Confirm that the email address was added to Kit.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);

		// Check that the subscriber has been assigned to the sequence.
		$I->apiCheckSubscriberHasSequence(
			$I,
			subscriberID: $subscriber['id'],
			sequenceID: $_ENV['CONVERTKIT_API_SEQUENCE_ID']
		);
	}

	/**
	 * Test that setting a Contact Form 7 Form to the '(Do not subscribe)' option works.
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7DoNotSubscribeOption(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			'(Do not subscribe)'
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Confirm that the email address was not added to Kit.
		$I->apiCheckSubscriberDoesNotExist($I, $emailAddress);
	}

	/**
	 * Test that setting a Contact Form 7 Form to the 'Subscribe' option works.
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7SubscribeOption(EndToEndTester $I)
	{
		// Setup Contact form 7 Form and configuration for this test.
		$pageID = $this->_contactForm7SetupForm(
			$I,
			'Subscribe'
		);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete and submit Contact Form 7 Form.
		$this->_contactForm7CompleteAndSubmitForm(
			$I,
			pageID: $pageID,
			emailAddress: $emailAddress
		);

		// Confirm that the email address was added to Kit.
		$I->apiCheckSubscriberExists($I, $emailAddress);
	}

	/**
	 * Tests that the 'Enable Creator Network Recommendations' option on a Form's settings
	 * is not displayed when invalid credentials are specified at WPForms > Settings > Integrations > Kit.
	 *
	 * @since   2.2.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7CreatorNetworkRecommendationsOptionWhenDisabledOnKitAccount(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPluginCredentialsNoData($I);
		$I->setupKitPluginResources($I);

		// Create Contact Form 7 Form.
		$contactForm7ID = $this->_createContactForm7Form($I);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Confirm a message is displayed telling the user a paid plan is required.
		$I->seeInSource('Creator Network Recommendations requires a <a href="https://app.kit.com/account_settings/billing/?utm_source=wordpress&amp;utm_term=en_US&amp;utm_content=convertkit" target="_blank">paid Kit Plan</a>');

		// Create Page with Contact Form 7 Shortcode.
		$pageID = $I->havePageInDatabase(
			[
				'post_title'   => 'Kit: Contact Form 7: Creator Network Recommendations Disabled on Kit',
				'post_name'    => 'kit-contact-form-7-creator-network-recommendations-disabled-kit',
				'post_content' => 'Form:
[contact-form-7 id="' . $contactForm7ID . '"]',
			]
		);

		// Confirm the recommendations script was not loaded, as the credentials are invalid.
		$I->dontSeeCreatorNetworkRecommendationsScript($I, $pageID);
	}

	/**
	 * Tests that the 'Enable Creator Network Recommendations' option on a Form's settings
	 * is displayed and saves correctly when valid credentials are specified at WPForms > Settings > Integrations > Kit,
	 * and the Kit account has the Creator Network enabled.  Viewing and submitting the Form then correctly
	 * displays the Creator Network Recommendations modal.
	 *
	 * @since   2.2.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7CreatorNetworkRecommendationsWhenEnabledOnKitAccount(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Create Contact Form 7 Form.
		$contactForm7ID = $this->_createContactForm7Form($I);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Enable Creator Network Recommendations on the Contact Form 7.
		$I->checkOption('#creator_network_recommendations_' . $contactForm7ID);

		// Save.
		$I->click('Save Changes');

		// Wait for the settings to save.
		$I->waitForElementVisible('#setting-error-settings_updated');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm checkbox is checked after saving.
		$I->seeCheckboxIsChecked('#creator_network_recommendations_' . $contactForm7ID);

		// Create Page with Contact Form 7 Shortcode.
		$pageID = $I->havePageInDatabase(
			[
				'post_title'   => 'Kit: Contact Form 7: Creator Network Recommendations',
				'post_name'    => 'kit-contact-form-7-creator-network-recommendations',
				'post_content' => 'Form:
[contact-form-7 id="' . $contactForm7ID . '"]',
			]
		);

		// Confirm the recommendations script was loaded.
		$I->seeCreatorNetworkRecommendationsScript($I, $pageID);

		// Define email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Complete Name and Email.
		$I->fillField('input[name=your-name]', 'Kit Name');
		$I->fillField('input[name=your-email]', $emailAddress);
		$I->fillField('input[name=your-subject]', 'Kit Subject');

		// Submit Form.
		$I->click('Submit');

		// Confirm the form submitted without errors.
		$I->performOn(
			'form.sent',
			function($I) {
				$I->see('Thank you for your message. It has been sent.');
			}
		);

		// Wait for Creator Network Recommendations modal to display.
		$I->waitForElementVisible('.formkit-modal');
		$I->switchToIFrame('.formkit-modal iframe');
		$I->waitForElementVisible('main[data-component="Page"]', 30);

		// Switch back to main window.
		$I->switchToIFrame();
	}

	/**
	 * Creates a Contact Form 7 Form
	 *
	 * @since   1.9.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 * @return  int                     Form ID
	 */
	private function _createContactForm7Form(EndToEndTester $I)
	{
		return $I->havePostInDatabase(
			[
				'post_name'   => 'contact-form-7-form',
				'post_title'  => 'Contact Form 7 Form',
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => 'publish',
				'meta_input'  => [
					// Don't attempt to send mail, as this will fail when run through a GitHub Action.
					// @see https://contactform7.com/additional-settings/#skipping-mail.
					'_form'                => '[text* your-name] [email* your-email] [text* your-subject] [textarea your-message] [submit "Submit"]',
					'_additional_settings' => 'skip_mail: on',
				],
			]
		);
	}

	/**
	 * Tests that existing settings are automatically migrated when updating
	 * the Plugin to 2.5.2 or higher, with:
	 * - Form IDs prefixed with 'form:',
	 * - Form IDs with value `default` are changed to a blank string
	 *
	 * @since   2.5.2
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsMigratedOnUpgrade(EndToEndTester $I)
	{
		// Create settings as if they were created / edited when the Kit Plugin < 2.5.2
		// was active.
		$I->haveOptionInDatabase(
			'_wp_convertkit_integration_contactform7_settings',
			[
				'1'                                 => $_ENV['CONVERTKIT_API_FORM_ID'],
				'creator_network_recommendations_1' => '1',
				'2'                                 => '',
				'3'                                 => 'default',
			]
		);

		// Downgrade the Plugin version to simulate an upgrade.
		$I->haveOptionInDatabase('convertkit_version', '2.4.9');

		// Load admin screen.
		$I->amOnAdminPage('index.php');

		// Check settings structure has been updated.
		$settings = $I->grabOptionFromDatabase('_wp_convertkit_integration_contactform7_settings');
		$I->assertArrayHasKey('1', $settings);
		$I->assertArrayHasKey('creator_network_recommendations_1', $settings);
		$I->assertArrayHasKey('2', $settings);
		$I->assertEquals($settings['1'], 'form:' . $_ENV['CONVERTKIT_API_FORM_ID']);
		$I->assertEquals($settings['creator_network_recommendations_1'], '1');
		$I->assertEquals($settings['2'], '');
		$I->assertEquals($settings['3'], '');
	}

	/**
	 * Tests that a warning displays when a Contact Form 7 Form subscribes to Kit,
	 * and Contact Form 7 has no spam protection enabled.
	 *
	 * @since   3.4.5
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7SpamProtectionWarningDisplays(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPluginNoDefaultForms($I);
		$I->setupKitPluginResources($I);

		// Create Contact Form 7 Form.
		$contactForm7ID = $this->_createContactForm7Form($I);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Confirm no warning displays, as the Form doesn't subscribe to Kit.
		$I->waitForElementNotVisible('div.convertkit-spam-protection-warning');

		// Map the Contact Form 7 Form to a Kit Form.
		$I->selectOption('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID, $_ENV['CONVERTKIT_API_FORM_NAME']);
		$I->click('Save Changes');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm the warning displays, naming the Contact Form 7 Form.
		$I->waitForElementVisible('div.convertkit-spam-protection-warning a[href*="page=wpcf7-integration"]');
		$I->see('The following Contact Form 7 Forms subscribe email addresses to Kit, but have no spam protection:');
		$I->see('Contact Form 7 Form');
	}

	/**
	 * Tests that no warning displays when a Contact Form 7 Form subscribes to Kit,
	 * and Contact Form 7 has reCAPTCHA enabled.
	 *
	 * @since   3.4.5
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7SpamProtectionWarningDoesNotDisplayWhenRecaptchaEnabled(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPluginNoDefaultForms($I);
		$I->setupKitPluginResources($I);

		// Enable reCAPTCHA in Contact Form 7 by defining the constants its reCAPTCHA
		// service reads, so this test doesn't depend on Contact Form 7's option format.
		$I->haveMuPlugin(
			'contact-form-7-recaptcha.php',
			"<?php\ndefine( 'WPCF7_RECAPTCHA_SITEKEY', 'site-key' );\ndefine( 'WPCF7_RECAPTCHA_SECRET', 'secret-key' );"
		);

		// Create Contact Form 7 Form.
		$contactForm7ID = $this->_createContactForm7Form($I);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Map the Contact Form 7 Form to a Kit Form.
		$I->selectOption('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID, $_ENV['CONVERTKIT_API_FORM_NAME']);
		$I->click('Save Changes');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm no warning displays.
		$I->dontSeeElementInDOM('div.convertkit-spam-protection-warning');
	}

	/**
	 * Tests that no warning displays when a Contact Form 7 Form subscribes to Kit,
	 * and the Form's fields define Akismet options.
	 *
	 * @since   3.4.5
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSettingsContactForm7SpamProtectionWarningDoesNotDisplayWhenAkismetEnabled(EndToEndTester $I)
	{
		// Setup Kit Plugin.
		$I->setupKitPluginNoDefaultForms($I);
		$I->setupKitPluginResources($I);

		// Activate and configure Akismet.
		$I->haveOptionInDatabase('wordpress_api_key', 'akismet-api-key');
		$I->activateThirdPartyPlugin($I, 'akismet');

		// Create Contact Form 7 Form, with Akismet options defined on its fields.
		$contactForm7ID = $I->havePostInDatabase(
			[
				'post_name'   => 'contact-form-7-form-akismet',
				'post_title'  => 'Contact Form 7 Form Akismet',
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => 'publish',
				'meta_input'  => [
					// Don't attempt to send mail, as this will fail when run through a GitHub Action.
					// @see https://contactform7.com/additional-settings/#skipping-mail.
					'_form'                => '[text* your-name akismet:author] [email* your-email akismet:author_email] [text* your-subject] [textarea your-message] [submit "Submit"]',
					'_additional_settings' => 'skip_mail: on',
				],
			]
		);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Map the Contact Form 7 Form to a Kit Form.
		$I->selectOption('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID, $_ENV['CONVERTKIT_API_FORM_NAME']);
		$I->click('Save Changes');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm no warning displays.
		$I->dontSeeElementInDOM('div.convertkit-spam-protection-warning');

		// Deactivate Akismet.
		$I->deactivateThirdPartyPlugin($I, 'akismet');
	}

	/**
	 * Maps the given resource name to the created Contact Form 7 Form,
	 * embeds the shortcode on a new Page, returning the Page ID.
	 *
	 * @since   2.5.3
	 *
	 * @param   EndToEndTester $I             Tester.
	 * @param   string         $optionName    <select> option name.
	 * @return  int                             Page ID
	 */
	private function _contactForm7SetupForm(EndToEndTester $I, string $optionName)
	{
		// Setup Kit Plugin.
		$I->setupKitPluginNoDefaultForms($I);
		$I->setupKitPluginResources($I);

		// Create Contact Form 7 Form.
		$contactForm7ID = $this->_createContactForm7Form($I);

		// Load Contact Form 7 Plugin Settings.
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=contactform7');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Check that a Form Mapping option is displayed.
		$I->seeElementInDOM('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID);

		// Change Form to value specified in the .env file.
		$I->selectOption('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID, $optionName);

		$I->click('Save Changes');

		// Wait for the settings to save.
		$I->waitForElementVisible('#setting-error-settings_updated');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Check the value of the Form field matches the input provided.
		$I->seeOptionIsSelected('#_wp_convertkit_integration_contactform7_settings_' . $contactForm7ID, $optionName);

		// Create Page with Contact Form 7 Shortcode.
		return $I->havePageInDatabase(
			[
				'post_title'   => 'Kit: Contact Form 7 Shortcode: Form: ' . $optionName,
				'post_content' => 'Form:
[contact-form-7 id="' . $contactForm7ID . '"]',
			]
		);
	}

	/**
	 * Fills out the Contact Form 7 Form on the given WordPress Page ID,
	 * and submits it, confirming them form submitted without errors.
	 *
	 * @since   2.5.3
	 *
	 * @param   EndToEndTester $I             Tester.
	 * @param   int            $pageID        Page ID.
	 * @param   string         $emailAddress  Email Address.
	 */
	private function _contactForm7CompleteAndSubmitForm(EndToEndTester $I, int $pageID, string $emailAddress)
	{
		// Load Page.
		$I->amOnPage('?p=' . $pageID);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Complete Name and Email.
		$I->fillField('input[name=your-name]', 'Kit Name');
		$I->fillField('input[name=your-email]', $emailAddress);
		$I->fillField('input[name=your-subject]', 'Kit Subject');

		// Submit Form.
		$I->click('Submit');

		// Confirm the form submitted without errors.
		$I->performOn(
			'form.sent',
			function($I) {
				$I->see('Thank you for your message. It has been sent.');
			}
		);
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
		$I->deactivateThirdPartyPlugin($I, 'contact-form-7');
	}
}

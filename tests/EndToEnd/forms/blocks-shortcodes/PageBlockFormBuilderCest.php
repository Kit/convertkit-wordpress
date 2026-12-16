<?php

namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests for the Kit Form Builder Gutenberg Block.
 *
 * @since   3.0.0
 */
class PageBlockFormBuilderCest
{
	/**
	 * Run common actions before running the test functions in this class.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _before(EndToEndTester $I)
	{
		$I->activateKitPlugin($I);
	}

	/**
	 * Test the Form Builder block's sidebar `form_id` dropdown excludes
	 * legacy forms.
	 *
	 * @since   3.3.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockSidebarFormDropdownExcludesLegacyForms(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: No Legacy In Dropdown'
		);

		// Insert the Kit Form Builder block with no configuration. This opens
		// the block sidebar containing the Form dropdown (`form_id`).
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// The block sidebar's Form select is at #convertkit_form_builder_form_id.
		$I->waitForElementVisible('select#convertkit_form_builder_form_id');
		$I->dontSeeElementInDOM('select#convertkit_form_builder_form_id option[value="' . $_ENV['CONVERTKIT_API_LEGACY_FORM_ID'] . '"]');
		$I->dontSee($_ENV['CONVERTKIT_API_LEGACY_FORM_NAME'] . ' [inline]', '#convertkit_form_builder_form_id');

		// Save page to avoid alert box when _passed() runs to deactivate the Plugin.
		$I->publishGutenbergPage($I);
	}

	/**
	 * Test that a Page saved with a Kit Form Builder block whose form_id
	 * attribute references a legacy form continues to show that legacy form
	 * as the selected option in the sidebar dropdown.
	 *
	 * @since   3.3.7
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockPreservesSelectedLegacyForm(EndToEndTester $I)
	{
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Preseed a Page containing a Form Builder block whose form_id
		// attribute references a legacy form, simulating an install upgrading
		// from an earlier version where legacy could be selected.
		$pageID = $I->havePostInDatabase(
			[
				'post_type'    => 'page',
				'post_title'   => 'Kit: Page: Form Builder: Legacy Form Preserved',
				'post_content' => '<!-- wp:convertkit/form-builder {"form_id":"' . $_ENV['CONVERTKIT_API_LEGACY_FORM_ID'] . '"} -->
<div class="wp-block-convertkit-form-builder"><!-- wp:convertkit/form-builder-field-name {"label":"First name"} /-->

<!-- wp:convertkit/form-builder-field-email {"label":"Email address"} /-->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"convertkit-form-builder-submit-button","lock":{"move":true,"remove":true}} -->
<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link wp-element-button">Subscribe</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:convertkit/form-builder -->',
			]
		);

		// Open the page's edit screen.
		$I->amOnAdminPage('post.php?post=' . $pageID . '&action=edit');

		// Select the Form Builder block in the Document Overview sidebar.
		$I->selectGutenbergBlockInDocumentOverview($I, 'Kit Form Builder');

		// Assert the legacy form is selected.
		$I->waitForElementVisible('select#convertkit_form_builder_form_id');
		$I->seeOptionIsSelected(
			'select#convertkit_form_builder_form_id',
			$_ENV['CONVERTKIT_API_LEGACY_FORM_NAME'] . ' [inline]'
		);
	}

	/**
	 * Test the Form Builder block displays a message with a link that opens
	 * a popup window with the Plugin's Setup Wizard, when the Plugin has
	 * Not connected to Kit.
	 *
	 * @since   3.4.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWhenNoCredentials(EndToEndTester $I)
	{
		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: No Credentials'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Test that the popup window works.
		$I->testBlockNoCredentialsPopupWindow(
			$I,
			blockName: 'convertkit-form-builder'
		);

		// Save page to avoid a browser alert when _passed() runs to deactivate the Plugin.
		$I->publishGutenbergPage($I);
	}

	/**
	 * Test the Form Builder block's conditional fields work.
	 *
	 * @since   3.0.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockConditionalFields(EndToEndTester $I)
	{
		// Setup Plugin and enable debug log.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Conditional Fields'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Confirm conditional fields are not displayed.
		$I->dontSeeElementInDOM('#convertkit_form_builder_text_if_subscribed');

		// Disable 'Display form' and confirm the conditional field displays.
		$I->click("//label[normalize-space(text())='Display form']/preceding-sibling::span/input");
		$I->waitForElementVisible('#convertkit_form_builder_text_if_subscribed');

		// Enable 'Display form' to confirm the conditional field is hidden.
		$I->click("//label[normalize-space(text())='Display form']/preceding-sibling::span/input");
		$I->waitForElementNotVisible('#convertkit_form_builder_text_if_subscribed');

		// Publish Page, so no browser warnings are displayed about unsaved changes.
		$I->publishGutenbergPage($I);
	}

	/**
	 * Test the Form Builder block works when added with no changes to its configuration.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithDefaultConfiguration(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Default'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the message and form is displayed.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$I->see('Thanks for subscribing!');
		$I->seeElementInDOM('input[name="convertkit[first_name]"]');
		$I->seeElementInDOM('input[name="convertkit[email]"]');
		$I->seeElementInDOM('button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);
	}

	/**
	 * Test the Form Builder block works when added with changes made to the:
	 * - Display form option,
	 * - Thanks for subscribing text.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithTextCustomization(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Text Customization'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'Display form'       => [ 'toggle', false ],
				'text_if_subscribed' => [ 'text', 'Welcome to the newsletter!' ],
			]
		);

		// Change the labels of the form fields. These are added as inner blocks when the Form Builder block is added.
		$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder-field-name');
		$I->waitForElementVisible('.interface-interface-skeleton__sidebar[aria-label="Editor settings"]');
		$I->fillField('#convertkit_form_builder_field_name_label', 'Nafnið þitt');

		$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder-field-email');
		$I->waitForElementVisible('.interface-interface-skeleton__sidebar[aria-label="Editor settings"]');
		$I->fillField('#convertkit_form_builder_field_email_label', 'Netfangið þitt');

		// Wait for the changes to show in the editor.
		$I->wait(2);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'Nafnið þitt',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Netfangið þitt',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'Nafnið þitt',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Netfangið þitt',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Check that the form no longer displays and the message displays.
		$I->waitForText('Welcome to the newsletter!', 10, '.convertkit-form-builder.wp-block-convertkit-form-builder');
		$I->dontSeeElementInDOM('input[name="convertkit[first_name]"]');
		$I->dontSeeElementInDOM('input[name="convertkit[email]"]');

		// Confirm that the email address was added to Kit.
		$I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);
	}

	/**
	 * Test the Form Builder block works when added and that the subscriber's state
	 * is active when a single optin Form is specified.
	 *
	 * @since   3.0.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithSingleOptinFormEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Form Enabled'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'form_id' => [ 'select', $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME'] ],
			]
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the subscriber is active, as a form was used.
		// This honors a Form's single optin setting.
		$I->assertEquals('active', $subscriber['state']);

		// Confirm that the subscriber has the form, excluding the subscribed query parameter from the referrer.
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'],
			referrer: $_ENV['WORDPRESS_URL'] . strtok($I->grabFromCurrentUrl(), '?')
		);
	}

	/**
	 * Test the Form Builder block works when added and that the subscriber's state
	 * is inactive when a double optin Form is specified.
	 *
	 * @since   3.0.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithDoubleOptinFormEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Form Enabled'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'form_id' => [ 'select', $_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_NAME'] ],
			]
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$I->wait(3);
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the subscriber is inactive, as a form was used.
		// This honors a Form's double optin setting.
		// Kit marks the subscriber as bounced if the confirmation email to the test address has already bounced.
		$I->assertContains($subscriber['state'], [ 'inactive', 'bounced' ]);

		// Confirm that the subscriber has the form, excluding the subscribed query parameter from the referrer.
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_ID'],
			referrer: $_ENV['WORDPRESS_URL'] . strtok($I->grabFromCurrentUrl(), '?')
		);
	}

	/**
	 * Test the Form Builder block works when added and a Tag is specified
	 * to subscribe the subscriber to.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithTaggingEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Tagging Enabled'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'tag_id' => [ 'select', $_ENV['CONVERTKIT_API_TAG_NAME'] ],
			]
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the subscriber is active, as no Form was specified.
		$I->assertEquals('active', $subscriber['state']);

		// Confirm that the subscriber has the tag.
		$I->apiCheckSubscriberHasTag(
			$I,
			subscriberID: $subscriber['id'],
			tagID: $_ENV['CONVERTKIT_API_TAG_ID']
		);
	}

	/**
	 * Test the Form Builder block works when added and a Sequence is specified
	 * to subscribe the subscriber to.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithSequenceEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Sequence Enabled'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'sequence_id' => [ 'select', $_ENV['CONVERTKIT_API_SEQUENCE_NAME'] ],
			]
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the subscriber is active, as no Form was specified.
		$I->assertEquals('active', $subscriber['state']);

		// Confirm that the subscriber has the sequence.
		$I->apiCheckSubscriberHasSequence(
			$I,
			subscriberID: $subscriber['id'],
			sequenceID: $_ENV['CONVERTKIT_API_SEQUENCE_ID']
		);
	}

	/**
	 * Test the Form Builder block works when custom fields are added.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithCustomField(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Custom Field'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Define custom fields to add to the form.
		$customFields = [
			'last_name'    => [
				'label' => 'Last Name',
				'type'  => 'text',
				'value' => 'Last',
			],
			'phone_number' => [
				'label' => 'Phone Number',
				'type'  => 'number',
				'value' => '1234567890',
			],
			'notes'        => [
				'label' => 'Notes',
				'type'  => 'textarea',
				'value' => 'Notes',
			],
			'url'          => [
				'label' => 'URL',
				'type'  => 'url',
				'value' => 'https://kit.com',
			],
		];

		foreach ( $customFields as $field ) {
			// Focus on an inner block, so the Form Builder field blocks are available in the inserter.
			$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder-field-name');

			// Add custom field block, mapping its data to the Last Name field in Kit.
			$I->addGutenbergBlock(
				$I,
				blockName: 'Kit Form Builder: Custom Field',
				blockProgrammaticName: 'convertkit-form-builder-field-custom',
				blockConfiguration: [
					'label'        => [ 'input', $field['label'] ],
					'type'         => [ 'select', $field['type'] ],
					'custom_field' => [ 'select', $field['label'] ],
				]
			);
		}

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		foreach ( $customFields as $key => $field ) {
			$this->seeFormBuilderField(
				$I,
				fieldType: $field['type'],
				fieldName: 'custom_fields][' . $key,
				fieldID: 'custom_fields_' . $key,
				label: $field['label'],
				container: 'div.wp-block-convertkit-form-builder',
				isFrontend: true
			);
		}

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		foreach ( $customFields as $key => $field ) {
			$I->fillField('[name="convertkit[custom_fields][' . $key . ']"]', $field['value']);
		}
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the custom fields were added to the subscriber.
		foreach ( $customFields as $key => $field ) {
			$I->assertEquals($field['value'], $subscriber['fields'][ $key ]);
		}
	}

	/**
	 * Test the Form Builder block works when the redirect URL is set.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithRedirectOption(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Redirect URL'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page, setting the Form setting to the value specified in the .env file.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'redirect' => [ 'text', $_ENV['WORDPRESS_URL'] ],
			]
		);

		// Confirm the block template was used as the default.
		$this->seeFormBuilderBlock($I);
		$this->seeFormBuilderButtonBlock($I);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div[data-type="convertkit/form-builder"]'
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div[data-type="convertkit/form-builder"]'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm that the Form is output in the DOM.
		$this->seeFormBuilderField(
			$I,
			fieldType: 'text',
			fieldName: 'first_name',
			fieldID: 'first_name',
			label: 'First name',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);
		$this->seeFormBuilderField(
			$I,
			fieldType: 'email',
			fieldName: 'email',
			fieldID: 'email',
			label: 'Email address',
			container: 'div.wp-block-convertkit-form-builder',
			isFrontend: true
		);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Check we are on the redirect URL i.e. the home page.
		$I->waitForElementVisible('body.home');

		// Confirm that the email address was added to Kit.
		$I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);
	}

	/**
	 * Test the Form Builder block supports various styling options
	 * provided by the block editor.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderSupportsStyles(EndToEndTester $I)
	{
		// Setup Plugin and enable debug log.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Create a Page as if it were create in Gutenberg with the Form Builder block
		// and various styling options.
		$pageID = $I->havePostInDatabase(
			[
				'post_type'    => 'page',
				'post_title'   => 'Kit: Page: Form Builder: Block: Styles',
				'post_content' => '<!-- wp:convertkit/form-builder {"align":"left","style":{"spacing":{"padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30","left":"var:preset|spacing|30","right":"var:preset|spacing|30"},"margin":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30","left":"var:preset|spacing|30","right":"var:preset|spacing|30"}}},"backgroundColor":"accent-5","fontSize":"small"} -->
<div class="wp-block-convertkit-form-builder alignleft has-accent-5-background-color has-background has-small-font-size" style="padding: var(--wp--preset--spacing--30); margin: var(--wp--preset--spacing--30);"><!-- wp:convertkit/form-builder-field-name {"label":"First name"} /-->

<!-- wp:convertkit/form-builder-field-email {"label":"Email address"} /-->

<!-- wp:button {"lock":{"move":true,"remove":true},"className":"convertkit-form-builder-submit-button"} -->
<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link wp-element-button">Subscribe</a></div>
<!-- /wp:button --></div>
<!-- /wp:convertkit/form-builder -->',
				'meta_input'   => [
					// Configure Kit Plugin to not display a default Form.
					'_wp_convertkit_post_meta' => [
						'form'         => '0',
						'landing_page' => '',
						'tag'          => '',
					],
				],
			]
		);

		// Load the Page on the frontend site.
		$I->amOnPage('?p=' . $pageID);

		// Wait for frontend web site to load.
		$I->waitForElementVisible('body.page-template-default');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm that the chosen styles are applied.
		$I->seeInSource('<div class="wp-block-convertkit-form-builder alignleft has-accent-5-background-color has-background has-small-font-size" style="padding: var(--wp--preset--spacing--30); margin: var(--wp--preset--spacing--30);">');
	}

	/**
	 * Test the Form Builder Fields (Name, Email etc.) can only be inserted to the Kit Form Builder
	 * block, and not another block in the editor.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderFieldsCanOnlyBeInsertedToFormBuilderBlock(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Form Fields'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Confirm the Form Field blocks cannot be added, as we are not within the Form Builder block.
		$I->dontSeeGutenbergBlockAvailable($I, 'Kit Form Field Name', 'convertkit-form-builder-field-name');
		$I->dontSeeGutenbergBlockAvailable($I, 'Kit Form Field Email', 'convertkit-form-builder-field-email');
		$I->dontSeeGutenbergBlockAvailable($I, 'Kit Form Field Custom', 'convertkit-form-builder-field-custom');

		// Add the Form Builder block.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Click an inner block within the Form Builder block.
		$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder');
		$I->waitForElementVisible('.interface-interface-skeleton__sidebar[aria-label="Editor settings"]');

		// Confirm the Form Field blocks can be added to the Form Builder block.
		$I->seeGutenbergBlockAvailable($I, 'Kit Form Field Name', 'convertkit-form-builder-field-name');
		$I->seeGutenbergBlockAvailable($I, 'Kit Form Field Email', 'convertkit-form-builder-field-email');
		$I->seeGutenbergBlockAvailable($I, 'Kit Form Field Custom', 'convertkit-form-builder-field-custom');

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);
	}

	/**
	 * Test the Form Builder block supports the core blocks.
	 * - Paragraph
	 * - Heading
	 * - List
	 * - Image
	 * - Button
	 * - Spacer
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderSupportsCoreBlocks(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Core Blocks'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add the Form Builder block.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Click an inner block within the Form Builder block.
		$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder');
		$I->waitForElementVisible('.interface-interface-skeleton__sidebar[aria-label="Editor settings"]');

		// Confirm some core blocks can be added to the Form Builder block.
		$I->seeGutenbergBlockAvailable($I, 'Paragraph', 'paragraph/paragraph');
		$I->seeGutenbergBlockAvailable($I, 'Heading', 'heading/heading');
		$I->seeGutenbergBlockAvailable($I, 'List', 'list');
		$I->seeGutenbergBlockAvailable($I, 'Image', 'image');
		$I->seeGutenbergBlockAvailable($I, 'Spacer', 'spacer');

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);
	}

	/**
	 * Test the Form Builder block works when reCAPTCHA is enabled.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithRecaptchaEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin(
			$I,
			[
				'recaptcha_site_key'      => $_ENV['CONVERTKIT_API_RECAPTCHA_SITE_KEY'],
				'recaptcha_secret_key'    => $_ENV['CONVERTKIT_API_RECAPTCHA_SECRET_KEY'],
				'recaptcha_minimum_score' => '0.01', // Set a low score to ensure reCAPTCHA passes the subscriber.
			]
		);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Recaptcha'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm the button includes the g-recaptcha class, and the script is enqueued.
		$I->seeElementInDOM('div.wp-block-convertkit-form-builder button[type="submit"][class*="g-recaptcha"]');
		$I->seeInSource('<script src="https://www.google.com/recaptcha/api.js');

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);
	}

	/**
	 * Test the Form Builder block works when reCAPTCHA is enabled, and the minimum score is set to 0.99.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithRecaptchaEnabledAndHighMinimumScore(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin(
			$I,
			[
				'recaptcha_site_key'      => $_ENV['CONVERTKIT_API_RECAPTCHA_SITE_KEY'],
				'recaptcha_secret_key'    => $_ENV['CONVERTKIT_API_RECAPTCHA_SECRET_KEY'],
				'recaptcha_minimum_score' => '0.99', // Set a high score to ensure reCAPTCHA blocks the subscriber.
			]
		);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Recaptcha High Min Score'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm the button includes the g-recaptcha class, and the script is enqueued.
		$I->seeElementInDOM('div.wp-block-convertkit-form-builder button[type="submit"][class*="g-recaptcha"]');
		$I->seeInSource('<script src="https://www.google.com/recaptcha/api.js');

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm an error notice is displayed and focused, as the error isn't specific to a field.
		$I->waitForElementVisible('div.convertkit-form-builder-notice-error[role="alert"]');
		$I->see('Google reCAPTCHA failed');
		$I->assertEquals(
			'convertkit-form-builder-error-1',
			$I->executeJS('return document.activeElement.getAttribute("id");')
		);

		// Confirm the subscribed message is not displayed.
		$I->dontSeeElementInDOM('div.convertkit-form-builder-subscribed-message');

		// Confirm that the email address was not added to Kit, as reCAPTCHA score failed.
		$I->apiCheckSubscriberDoesNotExist($I, $emailAddress);
	}

	/**
	 * Test that the reCAPTCHA callback submits the form whose submit button was clicked,
	 * when a Page contains multiple forms using reCAPTCHA.
	 *
	 * @since   3.4.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithRecaptchaEnabledSubmitsClickedForm(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin(
			$I,
			[
				'recaptcha_site_key'   => $_ENV['CONVERTKIT_API_RECAPTCHA_SITE_KEY'],
				'recaptcha_secret_key' => $_ENV['CONVERTKIT_API_RECAPTCHA_SECRET_KEY'],
			]
		);
		$I->setupKitPluginResources($I);

		// Create a Page with two Form Builder blocks.
		$block  = '<!-- wp:convertkit/form-builder -->
<div class="wp-block-convertkit-form-builder"><!-- wp:convertkit/form-builder-field-email {"label":"Email address"} /-->

<!-- wp:button {"lock":{"move":true,"remove":true},"className":"convertkit-form-builder-submit-button"} -->
<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link wp-element-button">Subscribe</a></div>
<!-- /wp:button --></div>
<!-- /wp:convertkit/form-builder -->';
		$pageID = $I->havePostInDatabase(
			[
				'post_type'    => 'page',
				'post_title'   => 'Kit: Page: Form Builder: Block: Recaptcha: Multiple Forms',
				'post_content' => $block . "\n\n" . $block,
				'meta_input'   => [
					// Configure Kit Plugin to not display a default Form.
					'_wp_convertkit_post_meta' => [
						'form'         => '0',
						'landing_page' => '',
						'tag'          => '',
					],
				],
			]
		);

		// Load the Page on the frontend site.
		$I->amOnPage('?p=' . $pageID);

		// Wait for frontend web site to load.
		$I->waitForElementVisible('body.page-template-default');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm both forms' submit buttons use reCAPTCHA.
		$I->seeNumberOfElements('div.wp-block-convertkit-form-builder button[data-callback="convertKitRecaptchaFormSubmit"]', 2);

		// Complete the email field in both forms.
		$I->fillField('(//div[contains(@class, "wp-block-convertkit-form-builder")]//input[@name="convertkit[email]"])[1]', $I->generateEmailAddress());
		$I->fillField('(//div[contains(@class, "wp-block-convertkit-form-builder")]//input[@name="convertkit[email]"])[2]', $I->generateEmailAddress());

		// Record which form is submitted, without submitting it.
		$I->executeJS('document.querySelectorAll("div.wp-block-convertkit-form-builder form").forEach(function(form, index) { form.addEventListener("submit", function(e) { e.preventDefault(); window.convertKitTestSubmittedForm = index; }); });');

		// Click the second form's submit button.
		$I->click('(//div[contains(@class, "wp-block-convertkit-form-builder")]//button[@type="submit"])[2]');

		// Run the reCAPTCHA callback, as reCAPTCHA would once it has generated a token.
		$I->executeJS('window.convertKitTestSubmittedForm = null; window.convertKitRecaptchaFormSubmit("token");');

		// Confirm the second form was submitted.
		$I->assertEquals(1, $I->executeJS('return window.convertKitTestSubmittedForm;'));
	}

	/**
	 * Test the Form Builder block submits with one click when Cloudflare Turnstile is enabled.
	 *
	 * @since   3.5.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithCloudflareTurnstileEnabled(EndToEndTester $I)
	{
		$this->_testFormBuilderWithCloudflareTurnstile($I, 'Kit: Page: Form Builder: Block: Cloudflare Turnstile');
	}

	/**
	 * Test the Form Builder block submits with one click when Cloudflare Turnstile is enabled,
	 * and the Plugin's frontend JS is delayed until after the page loads, as performance
	 * Plugins such as Perfmatters do.
	 *
	 * @since   3.5.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithCloudflareTurnstileEnabledAndScriptsDelayed(EndToEndTester $I)
	{
		// Delay the Plugin's frontend JS until two seconds after the page loads, so Cloudflare Turnstile
		// renders its widget before the Plugin's Turnstile callback is defined.
		$I->haveMuPlugin(
			'delay-convertkit-js.php',
			"<?php\n" .
			"add_filter( 'script_loader_tag', function ( \$tag, \$handle ) { return \$handle === 'convertkit-js' ? str_replace( '<script ', '<script type=\"text/delayed\" ', \$tag ) : \$tag; }, 10, 2 );\n" .
			"add_action( 'wp_footer', function () { echo \"<script>window.addEventListener('load',function(){setTimeout(function(){document.querySelectorAll('script[type=\\\"text/delayed\\\"]').forEach(function(o){var s=document.createElement('script');s.src=o.src;document.body.appendChild(s);});},2000);});</script>\"; }, 999 );"
		);

		$this->_testFormBuilderWithCloudflareTurnstile($I, 'Kit: Page: Form Builder: Block: Cloudflare Turnstile: Delayed JS');
	}

	/**
	 * Adds the Form Builder block to a Page with Cloudflare Turnstile enabled, and confirms
	 * the form subscribes after clicking the submit button once.
	 *
	 * @since   3.5.6
	 *
	 * @param   EndToEndTester $I      Tester.
	 * @param   string         $title  Page title.
	 */
	private function _testFormBuilderWithCloudflareTurnstile(EndToEndTester $I, $title)
	{
		// Setup Plugin and Resources, using Cloudflare's test keys that always pass.
		$I->setupKitPlugin(
			$I,
			[
				'spam_protection_provider'        => 'cloudflare_turnstile',
				'cloudflare_turnstile_site_key'   => '1x00000000000000000000AA',
				'cloudflare_turnstile_secret_key' => '1x0000000000000000000000000000000AA',
			]
		);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: $title
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Confirm the Turnstile widget is output, and wait for the Plugin's frontend JS to load.
		$I->seeElementInDOM('div.wp-block-convertkit-form-builder div.cf-turnstile[data-callback="convertKitTurnstileFormSubmit"]');
		$I->wait(4);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form, clicking the button once.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message', 15);
		$I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);
	}

	/**
	 * Test the Form Builder block works when the Store Entries option is enabled,
	 * with custom fields, tag and sequence settings defined.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderWithStoreEntriesEnabled(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Store Entries'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'Store form submissions' => [ 'toggle', true ],
				'sequence_id'            => [ 'select', $_ENV['CONVERTKIT_API_SEQUENCE_ID'] ],
				'tag_id'                 => [ 'select', $_ENV['CONVERTKIT_API_TAG_ID'] ],
			]
		);

		// Focus on an inner block, so the Form Builder field blocks are available in the inserter.
		$I->selectGutenbergBlockInEditor($I, 'convertkit/form-builder-field-name');

		// Add custom field block, mapping its data to the Last Name field in Kit.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder: Custom Field',
			blockProgrammaticName: 'convertkit-form-builder-field-custom',
			blockConfiguration: [
				'label'        => [ 'input', 'Last Name' ],
				'type'         => [ 'select', 'text' ],
				'custom_field' => [ 'select', 'last_name' ],
			]
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Generate email address for this test.
		$emailAddress = $I->generateEmailAddress();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[custom_fields][last_name]"]', 'Last');
		$I->fillField('input[name="convertkit[email]"]', $emailAddress);
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Confirm that the email address was added to Kit.
		$I->waitForElementVisible('.convertkit-form-builder-subscribed-message');
		$subscriber = $I->apiCheckSubscriberExists(
			$I,
			emailAddress: $emailAddress,
			firstName: 'First'
		);

		// Confirm that the custom field was added to the subscriber.
		$I->assertEquals('Last', $subscriber['fields']['last_name']);

		// Confirm that the subscriber has the tag.
		$I->apiCheckSubscriberHasTag(
			$I,
			subscriberID: $subscriber['id'],
			tagID: $_ENV['CONVERTKIT_API_TAG_ID']
		);

		// Confirm that the subscriber has the sequence.
		$I->apiCheckSubscriberHasSequence(
			$I,
			subscriberID: $subscriber['id'],
			sequenceID: $_ENV['CONVERTKIT_API_SEQUENCE_ID']
		);

		// Confirm that the entry was stored in the database.
		$I->seeInDatabase(
			'wp_kit_form_entries',
			[
				'email'         => $emailAddress,
				'first_name'    => 'First',
				'custom_fields' => '{"last_name":"Last"}',
				'tag_id'        => $_ENV['CONVERTKIT_API_TAG_ID'],
				'sequence_id'   => $_ENV['CONVERTKIT_API_SEQUENCE_ID'],
				'api_result'    => 'success',
			]
		);
	}

	/**
	 * Test the Form Builder block displays an error when an invalid email address
	 * is submitted, bypassing the browser's own validation.
	 *
	 * @since   3.4.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithInvalidEmailAddress(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: Invalid Email'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page, storing form submissions so we can confirm the invalid
		// email address isn't stored.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder',
			blockConfiguration: [
				'Store form submissions' => [ 'toggle', true ],
			]
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Change the email field to a text field, to bypass the browser's own validation
		// and test the Plugin's server side validation.
		$I->executeJS('document.querySelector(\'input[name="convertkit[email]"]\').setAttribute("type", "text");');

		// Submit form with an invalid email address.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', 'not-an-email-address');
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm an error notice is displayed, and the form is still displayed.
		$I->waitForElementVisible('div.convertkit-form-builder-notice-error[role="alert"]');
		$I->see('Please enter a valid email address.');
		$I->seeElementInDOM('input[name="convertkit[email]"]');

		// Confirm the email field is flagged as invalid, described by the notice and focused.
		$I->seeElementInDOM('input[name="convertkit[email]"][aria-invalid="true"]');
		$I->seeElementInDOM('input[name="convertkit[email]"][aria-describedby="convertkit-form-builder-error-1"]');
		$I->assertEquals(
			'convertkit[email]',
			$I->executeJS('return document.activeElement.getAttribute("name");')
		);

		// Confirm the subscribed message is not displayed.
		$I->dontSeeElementInDOM('div.convertkit-form-builder-subscribed-message');

		// Confirm the entry was not stored in the database.
		$I->dontSeeInDatabase(
			'wp_kit_form_entries',
			[
				'email' => 'not-an-email-address',
			]
		);
	}

	/**
	 * Test that when a Page contains multiple Form Builder blocks, an invalid email address
	 * submitted in the second block displays the error notice and focuses the email field
	 * in the second block only.
	 *
	 * @since   3.4.6
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockWithInvalidEmailAddressInSecondBlock(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Create a Page with two Form Builder blocks.
		$block  = '<!-- wp:convertkit/form-builder -->
<div class="wp-block-convertkit-form-builder"><!-- wp:convertkit/form-builder-field-email {"label":"Email address"} /-->

<!-- wp:button {"lock":{"move":true,"remove":true},"className":"convertkit-form-builder-submit-button"} -->
<div class="wp-block-button convertkit-form-builder-submit-button"><a class="wp-block-button__link wp-element-button">Subscribe</a></div>
<!-- /wp:button --></div>
<!-- /wp:convertkit/form-builder -->';
		$pageID = $I->havePostInDatabase(
			[
				'post_type'    => 'page',
				'post_title'   => 'Kit: Page: Form Builder: Block: Multiple Forms: Invalid Email',
				'post_content' => $block . "\n\n" . $block,
				'meta_input'   => [
					// Configure Kit Plugin to not display a default Form.
					'_wp_convertkit_post_meta' => [
						'form'         => '0',
						'landing_page' => '',
						'tag'          => '',
					],
				],
			]
		);

		// Load the Page on the frontend site.
		$I->amOnPage('?p=' . $pageID);

		// Wait for frontend web site to load.
		$I->waitForElementVisible('body.page-template-default');

		// Confirm each block's email field has a unique ID, with a matching label.
		$I->seeNumberOfElements('input#kit-form-builder-email', 1);
		$I->seeNumberOfElements('input#kit-form-builder-email-2', 1);
		$I->seeElementInDOM('label[for="kit-form-builder-email"]');
		$I->seeElementInDOM('label[for="kit-form-builder-email-2"]');

		// Change the email fields to text fields, to bypass the browser's own validation
		// and test the Plugin's server side validation.
		$I->executeJS('document.querySelectorAll(\'input[name="convertkit[email]"]\').forEach(function(field) { field.setAttribute("type", "text"); });');

		// Submit the second form with an invalid email address.
		$I->fillField('(//div[contains(@class, "wp-block-convertkit-form-builder")]//input[@name="convertkit[email]"])[2]', 'not-an-email-address');
		$I->click('(//div[contains(@class, "wp-block-convertkit-form-builder")]//button[@type="submit"])[2]');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm the error notice is only displayed in the second form.
		$I->waitForElementVisible('div.convertkit-form-builder-notice-error[role="alert"]');
		$I->seeNumberOfElements('div.convertkit-form-builder-notice-error', 1);
		$I->assertTrue(
			$I->executeJS('return document.querySelectorAll("div.wp-block-convertkit-form-builder form")[1].querySelector("#convertkit-form-builder-error-2") !== null;')
		);

		// Confirm only the second form's email field is flagged as invalid, and is focused.
		$I->seeNumberOfElements('input[name="convertkit[email]"][aria-invalid="true"]', 1);
		$I->seeElementInDOM('input[name="convertkit[email]"][aria-describedby="convertkit-form-builder-error-2"]');
		$I->assertTrue(
			$I->executeJS('return document.activeElement === document.querySelectorAll(\'input[name="convertkit[email]"]\')[1];')
		);
	}

	/**
	 * Test the Form Builder block displays an error when the Plugin has no credentials.
	 *
	 * @since   3.4.4
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testFormBuilderBlockDisplaysErrorWhenNoCredentials(EndToEndTester $I)
	{
		// Setup Plugin and Resources.
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);

		// Add a Page using the Gutenberg editor.
		$I->addGutenbergPage(
			$I,
			title: 'Kit: Page: Form Builder: Block: No Credentials Error'
		);

		// Configure metabox's Form setting = None, ensuring we only test the block in Gutenberg.
		$I->configurePluginSidebarSettings(
			$I,
			form: 'None'
		);

		// Add block to Page.
		$I->addGutenbergBlock(
			$I,
			blockName: 'Kit Form Builder',
			blockProgrammaticName: 'convertkit-form-builder'
		);

		// Publish and view the Page on the frontend site.
		$I->publishAndViewGutenbergPage($I);

		// Remove the Plugin's credentials, as if the Access Token were revoked.
		$I->resetKitPlugin($I);
		$I->reloadPage();

		// Submit form.
		$I->fillField('input[name="convertkit[first_name]"]', 'First');
		$I->fillField('input[name="convertkit[email]"]', $I->generateEmailAddress());
		$I->click('div.wp-block-convertkit-form-builder button[type="submit"]');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Confirm an error notice is displayed and focused, as the error isn't specific to a field.
		$I->waitForElementVisible('div.convertkit-form-builder-notice-error[role="alert"]');
		$I->see('Sorry, we were unable to subscribe you. Please try again later.');
		$I->assertEquals(
			'convertkit-form-builder-error-1',
			$I->executeJS('return document.activeElement.getAttribute("id");')
		);
	}

	/**
	 * Deactivate and reset Plugin(s) after each test, if the test passes.
	 * We don't use _after, as this would provide a screenshot of the Plugin
	 * deactivation and not the true test error.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _passed(EndToEndTester $I)
	{
		$I->deactivateKitPlugin($I);
		$I->resetKitPlugin($I);
	}

	/**
	 * Helper method to confirm that the Form Builder block is output in the DOM.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	private function seeFormBuilderBlock(EndToEndTester $I)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		$I->seeElementInDOM('div[data-type="convertkit/form-builder"]');

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to confirm that the Form Builder button block is output in the DOM.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	private function seeFormBuilderButtonBlock(EndToEndTester $I)
	{
		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		$I->seeElementInDOM('div[data-type="convertkit/form-builder"] div[data-type="core/button"]');

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to confirm that the Form Builder field is output in the DOM.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I  Tester.
	 * @param   string         $fieldType  Field type.
	 * @param   string         $fieldName  Field name.
	 * @param   string         $fieldID    Field ID.
	 * @param   string         $label      Field label.
	 * @param   bool           $required   Whether the field should be marked `required`.
	 * @param   string         $container  The container the field should be in.
	 * @param   bool           $isFrontend Whether the field is being tested in the frontend.
	 */
	private function seeFormBuilderField(EndToEndTester $I, $fieldType, $fieldName, $fieldID, $label, $required = true, $container = 'div', $isFrontend = false)
	{
		// Field IDs are prefixed to avoid clashing with other elements on the page.
		$fieldID = 'kit-form-builder-' . $fieldID;

		// Switch to the Gutenberg IFrame.
		if ( ! $isFrontend && $I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Check field exists with correct attributes.
		switch ( $fieldType ) {
			case 'textarea':
				$I->seeElementInDOM($container . ' textarea[name="convertkit[' . $fieldName . ']"][id="' . $fieldID . '"]' . ( $required ? '[required]' : '' ) );
				break;
			default:
				$I->seeElementInDOM($container . ' input[name="convertkit[' . $fieldName . ']"][type="' . $fieldType . '"][id="' . $fieldID . '"]' . ( $required ? '[required]' : '' ) );
		}

		// Check label exists with correct text.
		$I->seeElementInDOM($container . ' label[for="' . $fieldID . '"]');
		$I->assertEquals($label . ( $required ? ' *' : '' ), $I->grabTextFrom($container . ' label[for="' . $fieldID . '"]'));

		// Check the required asterisk is displayed.
		if ($required) {
			$I->seeElementInDOM($container . ' label[for="' . $fieldID . '"] span.convertkit-form-builder-field-required');
		}

		// Switch back to main window.
		if ( ! $isFrontend && $I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}
	}

	/**
	 * Helper method to confirm that the Form Builder submit button is output in the DOM.
	 *
	 * @since   3.0.0
	 *
	 * @param   EndToEndTester $I     Tester.
	 * @param   string         $text  The text to check for in the submit button.
	 */
	private function seeFormBuilderSubmitButton(EndToEndTester $I, $text)
	{
		$I->seeElementInDOM('button[type="submit"]');
		$I->assertEquals($text, $I->grabTextFrom('button[type="submit"]'));
	}
}

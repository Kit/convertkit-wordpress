<?php
namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests for the Settings > Kit > Comments screen.
 *
 * @since   3.5.9
 */
class PluginSettingsCommentsCest
{
	/**
	 * Run common actions before running the test functions in this class.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _before(EndToEndTester $I)
	{
		// Activate and Setup Kit plugin.
		$I->activateKitPlugin($I);
		$I->setupKitPlugin($I);
		$I->setupKitPluginResources($I);
	}

	/**
	 * Test that the Comments screen loads with its default settings.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testDefaultSettings(EndToEndTester $I)
	{
		$I->loadKitSettingsCommentsScreen($I);

		// Confirm the Subscribe setting is a select2 field, defaulting to not subscribing commenters.
		$I->seeElementInDOM('#select2-subscribe-container');
		$I->seeInField('_wp_convertkit_settings_comments[subscribe]', '(Do not subscribe)');

		// Confirm the label and checked by default settings.
		$I->seeInField('_wp_convertkit_settings_comments[label]', 'Subscribe to my newsletter');
		$I->dontSeeCheckboxIsChecked('#checked_by_default');
	}

	/**
	 * Test that the Subscribe setting lists forms, sequences and tags.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribeSettingOptions(EndToEndTester $I)
	{
		$I->loadKitSettingsCommentsScreen($I);

		$I->seeElementInDOM('#subscribe option[value="subscribe"]');
		$I->seeElementInDOM('#subscribe optgroup#convertkit-forms option[value="form:' . $_ENV['CONVERTKIT_API_FORM_ID'] . '"]');
		$I->seeElementInDOM('#subscribe optgroup#convertkit-sequences option[value="sequence:' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] . '"]');
		$I->seeElementInDOM('#subscribe optgroup#convertkit-tags option[value="tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] . '"]');
	}

	/**
	 * Test that saving a form, label and checked by default persists.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSaveFormLabelAndCheckedByDefault(EndToEndTester $I)
	{
		$I->loadKitSettingsCommentsScreen($I);

		// Complete fields.
		$I->fillSelect2Field(
			$I,
			container: '#select2-subscribe-container',
			value: $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME']
		);
		$I->fillField('_wp_convertkit_settings_comments[label]', 'Join my newsletter');
		$I->checkOption('#checked_by_default');

		// Save.
		$this->saveSettings($I);

		// Confirm the settings saved.
		$I->seeInField('_wp_convertkit_settings_comments[subscribe]', $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME']);
		$I->seeInField('_wp_convertkit_settings_comments[label]', 'Join my newsletter');
		$I->seeCheckboxIsChecked('#checked_by_default');
	}

	/**
	 * Test that saving a sequence persists.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSaveSequence(EndToEndTester $I)
	{
		$I->loadKitSettingsCommentsScreen($I);

		$I->fillSelect2Field(
			$I,
			container: '#select2-subscribe-container',
			value: $_ENV['CONVERTKIT_API_SEQUENCE_NAME']
		);
		$this->saveSettings($I);

		$I->seeInField('_wp_convertkit_settings_comments[subscribe]', $_ENV['CONVERTKIT_API_SEQUENCE_NAME']);
	}

	/**
	 * Test that saving Subscribe, then (Do not subscribe), persists.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSaveSubscribeThenDoNotSubscribe(EndToEndTester $I)
	{
		$I->loadKitSettingsCommentsScreen($I);

		// Select using select2's API, as searching for "Subscribe" also matches "(Do not subscribe)".
		$I->executeJS("jQuery('#subscribe').val('subscribe').trigger('change');");
		$this->saveSettings($I);
		$I->seeInField('_wp_convertkit_settings_comments[subscribe]', 'Subscribe');

		$I->executeJS("jQuery('#subscribe').val('').trigger('change');");
		$this->saveSettings($I);
		$I->seeInField('_wp_convertkit_settings_comments[subscribe]', '(Do not subscribe)');
	}

	/**
	 * Test that saving a blank label saves the default label.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSaveBlankLabel(EndToEndTester $I)
	{
		$I->setupKitPluginComments(
			$I,
			[
				'label' => 'Join my newsletter',
			]
		);
		$I->loadKitSettingsCommentsScreen($I);

		$I->fillField('_wp_convertkit_settings_comments[label]', '');
		$this->saveSettings($I);

		$I->seeInField('_wp_convertkit_settings_comments[label]', 'Subscribe to my newsletter');
	}

	/**
	 * Clicks Save Changes, and waits for the settings to save.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	private function saveSettings(EndToEndTester $I)
	{
		$I->click('Save Changes');
		$I->waitForElementVisible('#setting-error-settings_updated');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Deactivate and reset Plugin(s) after each test, if the test passes.
	 * We don't use _after, as this would provide a screenshot of the Plugin
	 * deactivation and not the true test error.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function _passed(EndToEndTester $I)
	{
		$I->deactivateKitPlugin($I);
		$I->resetKitPlugin($I);
	}
}

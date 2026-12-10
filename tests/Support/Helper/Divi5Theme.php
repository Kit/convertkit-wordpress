<?php
namespace Tests\Support\Helper;

/**
 * Helper methods and actions related to Divi 5 Theme,
 * which are then available using $I->{yourFunctionName}.
 *
 * @since   3.2.1
 */
class Divi5Theme extends \Codeception\Module
{
	/**
	 * The browser's capabilities before useEagerPageLoadStrategy() changed them,
	 * so they can be restored after the test.
	 *
	 * @since   3.5.7
	 *
	 * @var     null|array
	 */
	private $originalCapabilities = null;

	/**
	 * Restarts the browser so page loads don't wait for external resources (such as Divi's
	 * Google Fonts), which can delay each page load by Chrome's 5 minute timeout in CI.
	 * Divi tests wait for the elements they use, so they don't need the full page to load.
	 *
	 * Restarting logs out, so call this before logging in.
	 *
	 * @since   3.5.7
	 */
	public function useEagerPageLoadStrategy()
	{
		$webDriver                  = $this->getModule('lucatume\WPBrowser\Module\WPWebDriver');
		$this->originalCapabilities = $webDriver->_getConfig('capabilities');
		$webDriver->_restart(
			[
				'capabilities' => array_merge(
					$this->originalCapabilities,
					[
						'pageLoadStrategy' => 'eager',
					]
				),
			]
		);
	}

	/**
	 * Restores the browser's capabilities after a test that called useEagerPageLoadStrategy(),
	 * so later tests wait for pages to fully load.
	 *
	 * @since   3.5.7
	 *
	 * @param   \Codeception\TestInterface $test   Test.
	 */
	public function _after(\Codeception\TestInterface $test)
	{
		if ($this->originalCapabilities === null) {
			return;
		}

		$this->getModule('lucatume\WPBrowser\Module\WPWebDriver')->_restart(
			[
				'capabilities' => $this->originalCapabilities,
			]
		);
		$this->originalCapabilities = null;
	}

	/**
	 * Helper method to create a Divi Page in the WordPress Administration interface.
	 *
	 * @since   3.2.1
	 *
	 * @param   EndToEndTester $I                 EndToEnd Tester.
	 * @param   string         $title             Page Title.
	 */
	public function createDivi5Page($I, $title)
	{
		// Create a Page.
		$pageID = $I->havePostInDatabase(
			[
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => '',
				'meta_input'   => [
					// Configure Kit Plugin to not display a default Form.
					'_wp_convertkit_post_meta' => [
						'form'         => '0',
						'landing_page' => '',
						'tag'          => '',
					],
					'_et_pb_use_builder'       => 'on',
				],
			]
		);

		// Edit Page.
		// Chrome waits for the load event before returning, which external resources on the
		// editor screen (such as Divi's Google Fonts stylesheet) can delay indefinitely.
		try {
			$I->amOnPage('/wp-admin/post.php?post=' . $pageID . '&action=edit');
		} catch (\Facebook\WebDriver\Exception\TimeoutException $e) {
			// Stop loading the outstanding resources, as the editor has rendered by this point.
			$I->executeJS('window.stop();');
		}

		// Switch to the Gutenberg IFrame.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToGutenbergIFrameEditor($I);
		}

		// Click "Use The Divi Builder" button.
		$I->waitForElementVisible('#et-switch-to-divi');
		$I->click('#et-switch-to-divi');

		// Switch back to main window.
		if ($I->isGutenbergIFrameEditorEnabled()) {
			$I->switchToIFrame();
		}

		// Wait for Divi Builder to load.
		$I->waitForElementVisible('body.et_pb_pagebuilder_layout');
	}

	/**
	 * Helper method to insert a given Divi module in to a page edited with Divi 5.
	 *
	 * @since   3.2.1
	 *
	 * @param   EndToEndTester $I                 EndToEnd Tester.
	 * @param   string         $name              Module Name.
	 * @param   string         $programmaticName  Programmatic Module Name.
	 * @param   bool|string    $fieldName         Field Name.
	 * @param   bool|string    $fieldValue        Field Value.
	 * @param   string         $fieldType         Field Type.
	 */
	public function insertDivi5RowWithModule($I, $name, $programmaticName, $fieldName = false, $fieldValue = false, $fieldType = 'text')
	{
		// Switch to editor iframe.
		$I->switchToIFrame('iframe[id="et-vb-app-frame"]');

		// Insert row.
		$I->waitForElementVisible('button.et-vb-add-module');
		$I->click('button.et-vb-add-module');

		// Switch back to main window.
		$I->switchToIFrame();

		// Select 1 column layout.
		$I->waitForElementVisible('button[value="equal-columns_1"]');
		$I->click('button[value="equal-columns_1"]');

		// Search for module.
		$I->waitForElementVisible('input[name="et-vb-field-input-text-filter-option"]');
		$I->fillField('et-vb-field-input-text-filter-option', $name);

		// Insert module.
		$I->waitForElementVisible('button[value="divi/shortcode-module/' . $programmaticName . '"]');
		$I->click('button[value="divi/shortcode-module/' . $programmaticName . '"]');

		// Switch to editor iframe.
		$I->switchToIFrame('iframe[id="et-vb-app-frame"]');

		// Wait for module to load.
		$I->waitForElementVisible('div.et_pb_shortcode_module_inner div.' . $programmaticName);

		// Switch to main window.
		$I->switchToIFrame();

		// Select field value.
		if ($fieldName && $fieldValue) {
			switch ($fieldType) {
				case 'select':
					$I->click('div#et-vb-' . $fieldName);
					$I->waitForElementVisible('#et-vb-' . $fieldName . ' li[data-value="' . $fieldValue . '"]');
					$I->click('#et-vb-' . $fieldName . ' li[data-value="' . $fieldValue . '"]');
					break;

				default:
					$I->waitForElementVisible('input[name="et-vb-field-input-text-' . $fieldName . '"]');
					$I->fillField('input[name="et-vb-field-input-text-' . $fieldName . '"]', $fieldValue);
					break;
			}
		}
	}

	/**
	 * Helper method to save a page created using Divi 5, and view
	 * it on the frontend site.
	 *
	 * @since   3.2.1
	 *
	 * @param   EndToEndTester $I      EndToEnd Tester.
	 */
	public function saveDivi5PageAndViewOnFrontend($I)
	{
		// Save page.
		$I->waitForElementVisible('.et-vb-page-bar-dropdown-button.et-vb-page-bar-dropdown-button--fill');
		$I->click('.et-vb-page-bar-dropdown-button.et-vb-page-bar-dropdown-button--fill button.et-vb-page-bar-action-button');
		$I->waitForElementNotVisible('.et-vb-page-bar-dropdown-button--saving');

		// View page.
		$url = $_ENV['WORDPRESS_URL'] . wp_parse_url($I->grabFromCurrentUrl(), PHP_URL_PATH);
		$I->amOnUrl($url);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}
}

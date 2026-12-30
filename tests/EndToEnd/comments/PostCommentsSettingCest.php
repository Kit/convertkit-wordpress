<?php
namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests the per-Post Comments setting, defined in the Kit meta box and block editor sidebar,
 * which overrides Settings > Kit > Comments.
 *
 * @since   3.5.9
 */
class PostCommentsSettingCest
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

		// Approve comments when posted, and open comments on new Posts.
		$I->setupCommentsDiscussionSettings($I);
		$I->haveOptionInDatabase('default_comment_status', 'open');

		// Delete existing comments, so WordPress doesn't treat new comments as a flood.
		$I->dontHaveCommentInDatabase([ 'comment_type' => 'comment' ]);
	}

	/**
	 * Test that the Comments setting in the classic editor's Kit meta box subscribes commenters,
	 * when Settings > Kit > Comments doesn't.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testClassicEditorMetaBoxSetting(EndToEndTester $I)
	{
		// Add a Post using the classic editor, setting Comments to a form.
		$I->addClassicEditorPage($I, 'post', 'Kit: Comments: Classic Editor');
		$I->configureMetaboxSettings(
			$I,
			metabox: 'wp-convertkit-meta-box',
			configuration: [
				'comments' => [ 'select2', $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME'] ],
			]
		);
		$I->publishClassicEditorPage($I);

		// Confirm the setting saved.
		$I->seeInField('wp-convertkit[comments]', $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME']);

		// Deactivate the Classic Editor, so later tests use the block editor.
		$I->deactivateThirdPartyPlugin($I, 'classic-editor');

		// Wait for deactivation to complete, so the logout below isn't interrupted by the form submission.
		$I->waitForElementVisible('#message');

		// Comment as a logged out visitor, and confirm they were subscribed to the Post's form.
		$this->commentAndSeeSubscribedToForm($I, $this->grabPostID($I, 'Kit: Comments: Classic Editor'));
	}

	/**
	 * Test that the Comments setting in the block editor's Kit sidebar subscribes commenters,
	 * when Settings > Kit > Comments doesn't.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testBlockEditorSidebarSetting(EndToEndTester $I)
	{
		// Add a Post using the block editor, setting Comments to a form.
		$I->addGutenbergPage($I, 'post', 'Kit: Comments: Block Editor');
		$I->openPluginSidebarSettings($I);
		$field = '//div[contains(@class,"interface-complementary-area")]//label[text()="Comments"]/following::select[1]';
		$I->waitForElementVisible($field);
		$I->selectOption($field, $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_NAME']);
		$I->closePluginSidebarSettings($I);
		$I->publishGutenbergPage($I);

		// Confirm the setting saved.
		$postID = $this->grabPostID($I, 'Kit: Comments: Block Editor');
		$meta   = $this->grabKitPostMeta($I, $postID);
		$I->assertEquals('form:' . $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'], $meta['comments']);

		// Comment as a logged out visitor, and confirm they were subscribed to the Post's form.
		$this->commentAndSeeSubscribedToForm($I, $postID);
	}

	/**
	 * Test that the block editor's Kit sidebar displays Default for the Comments setting
	 * on an existing Post whose Kit settings were saved before the Comments setting existed.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testBlockEditorSidebarSettingDefaultForExistingPost(EndToEndTester $I)
	{
		// Create a Post with Kit settings that don't include the Comments setting.
		$postID = $I->havePostInDatabase(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'post_title'     => 'Kit: Comments: Existing Post',
				'post_content'   => '<p>Post content.</p>',
				'comment_status' => 'open',
				'meta_input'     => [
					'_wp_convertkit_post_meta' => [
						'form'             => '-1',
						'landing_page'     => '0',
						'tag'              => '0',
						'restrict_content' => '0',
					],
				],
			]
		);

		// Edit the Post, confirming the Comments setting displays Default.
		$I->amOnAdminPage('post.php?post=' . $postID . '&action=edit');
		$I->openPluginSidebarSettings($I);
		$field = '//div[contains(@class,"interface-complementary-area")]//label[text()="Comments"]/following::select[1]';
		$I->waitForElementVisible($field);
		$I->seeOptionIsSelected($field, 'Default');

		// Change the Form setting, so the block editor sends the Kit settings when saving.
		$I->selectOption('//div[contains(@class,"interface-complementary-area")]//label[text()="Form"]/following::select[1]', 'None');
		$I->closePluginSidebarSettings($I);
		$I->saveGutenbergPage($I);

		// Confirm the Comments setting saved as Default.
		$meta = $this->grabKitPostMeta($I, $postID);
		$I->assertEquals('0', $meta['form']);
		$I->assertEquals('-1', $meta['comments']);
	}

	/**
	 * Test that the checkbox isn't displayed on a Post set to (Do not subscribe), when
	 * Settings > Kit > Comments subscribes commenters.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testCheckboxNotDisplayedWhenPostSetToNone(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'subscribe' ]);
		$postID = $this->createPost($I, 'Kit: Comments: Post None', '0');

		$I->logOut();
		$I->amOnPage('/?p=' . $postID);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->waitForElementVisible('#commentform');
		$I->dontSeeElementInDOM('#convertkit_comments_subscribe');
	}

	/**
	 * Test that the Post's setting is used instead of Settings > Kit > Comments.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testPostSettingUsedInsteadOfSettings(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] ]);
		$postID = $this->createPost($I, 'Kit: Comments: Post Override', 'form:' . $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID']);

		$subscriber = $this->commentAndSeeSubscribedToForm($I, $postID);

		// Confirm the commenter wasn't tagged using Settings > Kit > Comments.
		$I->apiCheckSubscriberHasNoTags($I, $subscriber['id']);
	}

	/**
	 * Comments on the given Post as a logged out visitor, confirming they were subscribed to the
	 * single opt-in form, and returning the subscriber.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I       Tester.
	 * @param   int            $postID  Post ID.
	 * @return  array
	 */
	private function commentAndSeeSubscribedToForm(EndToEndTester $I, $postID)
	{
		$I->logOut();
		$emailAddress = $I->generateEmailAddress();
		$url          = $I->submitComment($I, $postID, $emailAddress);

		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);
		$I->assertEquals('active', $subscriber['state']);
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'],
			referrer: $url
		);

		return $subscriber;
	}

	/**
	 * Creates a Post with comments open and the given Comments setting, returning its ID.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I          Tester.
	 * @param   string         $title      Post title.
	 * @param   string         $comments   Comments setting.
	 * @return  int
	 */
	private function createPost(EndToEndTester $I, $title, $comments)
	{
		return $I->havePostInDatabase(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'post_title'     => $title,
				'post_content'   => '<p>Post content.</p>',
				'comment_status' => 'open',
				'meta_input'     => [
					'_wp_convertkit_post_meta' => [
						'form'             => '-1',
						'landing_page'     => '0',
						'tag'              => '0',
						'restrict_content' => '0',
						'comments'         => $comments,
					],
				],
			]
		);
	}

	/**
	 * Returns the Post's Kit settings.
	 * grabPostMetaFromDatabase() isn't used, as it fails on arrays with string keys.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I       Tester.
	 * @param   int            $postID  Post ID.
	 * @return  array
	 */
	private function grabKitPostMeta(EndToEndTester $I, $postID)
	{
		return unserialize(
			$I->grabFromDatabase(
				$I->grabPrefixedTableNameFor('postmeta'),
				'meta_value',
				[
					'post_id'  => $postID,
					'meta_key' => '_wp_convertkit_post_meta',
				]
			)
		);
	}

	/**
	 * Returns the ID of the published Post with the given title.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I       Tester.
	 * @param   string         $title   Post title.
	 * @return  int
	 */
	private function grabPostID(EndToEndTester $I, $title)
	{
		return (int) $I->grabFromDatabase(
			$I->grabPrefixedTableNameFor('posts'),
			'ID',
			[
				'post_title'  => $title,
				'post_status' => 'publish',
			]
		);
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

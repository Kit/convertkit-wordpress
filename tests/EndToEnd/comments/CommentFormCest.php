<?php
namespace Tests\EndToEnd;

use Tests\Support\EndToEndTester;

/**
 * Tests the comment form subscribe checkbox, and that commenters are subscribed
 * to Kit when their comment is approved.
 *
 * @since   3.5.9
 */
class CommentFormCest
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

		// Approve comments when posted.
		$I->setupCommentsDiscussionSettings($I);

		// Delete existing comments, so WordPress doesn't treat new comments as a flood.
		$I->dontHaveCommentInDatabase([ 'comment_type' => 'comment' ]);

		// Comment as a logged out visitor.
		$I->logOut();
	}

	/**
	 * Test that the checkbox isn't displayed when the Comments settings don't subscribe commenters.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testCheckboxNotDisplayedWhenDisabled(EndToEndTester $I)
	{
		$postID = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Disabled');

		$I->amOnPage('/?p=' . $postID);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->waitForElementVisible('#commentform');
		$I->dontSeeElementInDOM('#convertkit_comments_subscribe');
	}

	/**
	 * Test that the checkbox is displayed before the submit button, unchecked, with the label.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testCheckboxDisplayed(EndToEndTester $I)
	{
		$I->setupKitPluginComments(
			$I,
			[
				'subscribe' => 'subscribe',
				'label'     => 'Join my newsletter',
			]
		);
		$postID = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Displayed');

		$I->amOnPage('/?p=' . $postID);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->waitForElementVisible('#commentform');
		$I->seeElementInDOM('#commentform .comment-form-convertkit-subscribe + .form-submit');
		$I->see('Join my newsletter', 'label[for="convertkit_comments_subscribe"]');
		$I->dontSeeCheckboxIsChecked('#convertkit_comments_subscribe');
	}

	/**
	 * Test that the checkbox is checked when Checked by Default is enabled.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testCheckboxCheckedByDefault(EndToEndTester $I)
	{
		$I->setupKitPluginComments(
			$I,
			[
				'subscribe'          => 'subscribe',
				'checked_by_default' => 'on',
			]
		);
		$postID = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Checked by Default');

		$I->amOnPage('/?p=' . $postID);
		$I->waitForElementVisible('#commentform');
		$I->seeCheckboxIsChecked('#convertkit_comments_subscribe');
	}

	/**
	 * Test that the checkbox is displayed to logged in users.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testCheckboxDisplayedWhenLoggedIn(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'subscribe' ]);
		$postID = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Logged In');

		$I->loginAsAdmin();
		$I->amOnPage('/?p=' . $postID);
		$I->checkNoWarningsAndNoticesOnScreen($I);
		$I->waitForElementVisible('#commentform');
		$I->seeElementInDOM('#convertkit_comments_subscribe');
	}

	/**
	 * Test that a commenter is subscribed to a single opt-in form, with the Post as the referrer.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribedToSingleOptinForm(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'form:' . $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'] ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Single Optin Form');
		$emailAddress = $I->generateEmailAddress();

		$url = $I->submitComment($I, $postID, $emailAddress);

		// Confirm the commenter was subscribed to the form, and is active.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress, 'Jane');
		$I->assertEquals('active', $subscriber['state']);
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_SINGLE_OPTIN_ID'],
			referrer: $url
		);
	}

	/**
	 * Test that a commenter subscribed to a double opt-in form is inactive, honoring the form's double opt-in setting.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribedToDoubleOptinForm(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'form:' . $_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_ID'] ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Double Optin Form');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		// Wait for the API to update.
		$I->wait(2);

		// Confirm the commenter is inactive.
		// Kit marks the subscriber as bounced if the confirmation email to the test address has already bounced.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);
		$I->assertContains($subscriber['state'], [ 'inactive', 'bounced' ]);
		$I->apiCheckSubscriberHasForm(
			$I,
			subscriberID: $subscriber['id'],
			formID: $_ENV['CONVERTKIT_API_FORM_DOUBLE_OPTIN_ID']
		);
	}

	/**
	 * Test that a commenter is tagged.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribedToTag(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Tag');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);
		$I->apiCheckSubscriberHasTag($I, $subscriber['id'], $_ENV['CONVERTKIT_API_TAG_ID']);
	}

	/**
	 * Test that a commenter is added to a sequence.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribedToSequence(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'sequence:' . $_ENV['CONVERTKIT_API_SEQUENCE_ID'] ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Sequence');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);
		$I->apiCheckSubscriberHasSequence($I, $subscriber['id'], $_ENV['CONVERTKIT_API_SEQUENCE_ID']);
	}

	/**
	 * Test that a commenter is subscribed, without a form, tag or sequence, when the setting is Subscribe.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribed(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'subscribe' ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Subscribe');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress, 'Jane');
		$I->assertEquals('active', $subscriber['state']);
		$I->apiCheckSubscriberHasNoTags($I, $subscriber['id']);
	}

	/**
	 * Test that a commenter isn't subscribed when they don't check the checkbox.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testNotSubscribedWhenCheckboxNotChecked(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'subscribe' ]);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Not Checked');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress, false);

		// Wait for the API to update.
		$I->wait(2);

		$I->apiCheckSubscriberDoesNotExist($I, $emailAddress);
	}

	/**
	 * Test that a commenter isn't subscribed while their comment is pending, and is subscribed
	 * once it's approved.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testSubscribedWhenPendingCommentApproved(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'tag:' . $_ENV['CONVERTKIT_API_TAG_ID'] ]);
		$I->setupCommentsDiscussionSettings($I, true);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Pending');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		// Confirm the commenter wasn't subscribed while the comment is pending.
		$I->wait(2);
		$I->apiCheckSubscriberDoesNotExist($I, $emailAddress);

		// Approve the comment.
		$I->loginAsAdmin();
		$I->changeCommentStatus($I, $I->grabCommentIDByEmailAddress($I, $emailAddress), 'approved');

		// Confirm the commenter was subscribed.
		$subscriber = $I->apiCheckSubscriberExists($I, $emailAddress);
		$I->apiCheckSubscriberHasTag($I, $subscriber['id'], $_ENV['CONVERTKIT_API_TAG_ID']);
	}

	/**
	 * Test that a commenter isn't subscribed when their comment is marked as spam.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I  Tester.
	 */
	public function testNotSubscribedWhenCommentMarkedAsSpam(EndToEndTester $I)
	{
		$I->setupKitPluginComments($I, [ 'subscribe' => 'subscribe' ]);
		$I->setupCommentsDiscussionSettings($I, true);
		$postID       = $I->createPostWithCommentsOpen($I, 'Kit: Comments: Spam');
		$emailAddress = $I->generateEmailAddress();

		$I->submitComment($I, $postID, $emailAddress);

		// Mark the comment as spam.
		$I->loginAsAdmin();
		$I->changeCommentStatus($I, $I->grabCommentIDByEmailAddress($I, $emailAddress), 'spam');

		// Confirm the commenter wasn't subscribed.
		$I->wait(2);
		$I->apiCheckSubscriberDoesNotExist($I, $emailAddress);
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

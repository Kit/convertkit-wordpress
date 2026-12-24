<?php
namespace Tests\Support\Helper;

/**
 * Helper methods and actions related to the Kit Plugin's comment form subscribe checkbox,
 * which are then available using $I->{yourFunctionName}.
 *
 * @since   3.5.9
 */
class KitComments extends \Codeception\Module
{
	/**
	 * Helper method to programmatically setup the Plugin's Comments settings.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I          EndToEndTester.
	 * @param   array          $settings   Array of key/value settings.
	 */
	public function setupKitPluginComments($I, $settings = array())
	{
		$I->haveOptionInDatabase(
			'_wp_convertkit_settings_comments',
			array_merge(
				[
					'subscribe'          => '',
					'label'              => 'Subscribe to my newsletter',
					'checked_by_default' => '',
				],
				$settings
			)
		);
	}

	/**
	 * Helper method to load the Plugin's Settings > Comments screen.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I     EndToEndTester.
	 */
	public function loadKitSettingsCommentsScreen($I)
	{
		$I->amOnAdminPage('options-general.php?page=_wp_convertkit_settings&tab=comments');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}

	/**
	 * Helper method to define WordPress' Discussion settings, so comments are approved
	 * when posted, or held for moderation.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I            EndToEndTester.
	 * @param   bool           $moderation   Hold comments for moderation.
	 */
	public function setupCommentsDiscussionSettings($I, $moderation = false)
	{
		$I->haveOptionInDatabase('comment_moderation', $moderation ? '1' : '0');
		$I->haveOptionInDatabase('comment_previously_approved', '0');
		$I->haveOptionInDatabase('require_name_email', '1');
		$I->haveOptionInDatabase('comment_registration', '0');
	}

	/**
	 * Helper method to create a Post with comments open, returning its ID.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I       EndToEndTester.
	 * @param   string         $title   Post title.
	 * @return  int
	 */
	public function createPostWithCommentsOpen($I, $title)
	{
		return $I->havePostInDatabase(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'post_title'     => $title,
				'post_content'   => '<p>Post content.</p>',
				'comment_status' => 'open',
			]
		);
	}

	/**
	 * Helper method to submit a comment on the given Post as a logged out visitor.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I                EndToEndTester.
	 * @param   int            $postID           Post ID.
	 * @param   string         $emailAddress     Commenter's email address.
	 * @param   bool           $checkSubscribe   Check the subscribe checkbox.
	 * @return  string                            Post URL, used as the subscriber's referrer.
	 */
	public function submitComment($I, $postID, $emailAddress, $checkSubscribe = true)
	{
		$I->amOnPage('/?p=' . $postID);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// Store the Post's URL, as WordPress redirects to the Post's permalink.
		$url = $_ENV['WORDPRESS_URL'] . $I->grabFromCurrentUrl();

		// Complete the comment form.
		$I->waitForElementVisible('#commentform');
		$I->fillField('#comment', 'Comment from ' . $emailAddress);
		$I->fillField('#author', 'Jane Commenter');
		$I->fillField('#email', $emailAddress);

		// Check or uncheck the subscribe checkbox.
		if ( $checkSubscribe ) {
			$I->checkOption('#convertkit_comments_subscribe');
		} else {
			$I->uncheckOption('#convertkit_comments_subscribe');
		}

		// Submit the comment.
		$I->click('#submit');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		return $url;
	}

	/**
	 * Helper method to return the ID of the comment made with the given email address.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I                EndToEndTester.
	 * @param   string         $emailAddress     Commenter's email address.
	 * @return  int
	 */
	public function grabCommentIDByEmailAddress($I, $emailAddress)
	{
		return (int) $I->grabFromDatabase(
			$I->grabPrefixedTableNameFor('comments'),
			'comment_ID',
			[
				'comment_author_email' => $emailAddress,
			]
		);
	}

	/**
	 * Helper method to change a comment's status using the WordPress Edit Comment screen,
	 * so WordPress' comment status hooks run.
	 *
	 * @since   3.5.9
	 *
	 * @param   EndToEndTester $I            EndToEndTester.
	 * @param   int            $commentID    Comment ID.
	 * @param   string         $status       Status (approved|pending|spam).
	 */
	public function changeCommentStatus($I, $commentID, $status)
	{
		$I->amOnAdminPage('comment.php?action=editcomment&c=' . $commentID);

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);

		// The status radio buttons have no IDs, so select by value.
		$values = [
			'approved' => '1',
			'pending'  => '0',
			'spam'     => 'spam',
		];
		$I->checkOption('input[name="comment_status"][value="' . $values[ $status ] . '"]');
		$I->click('#save');

		// Check that no PHP warnings or notices were output.
		$I->checkNoWarningsAndNoticesOnScreen($I);
	}
}

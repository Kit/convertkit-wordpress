<?php
/**
 * ConvertKit Comments class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Displays a checkbox on the comment form, subscribing commenters who check it
 * once their comment is approved.
 *
 * @since   3.5.9
 */
class ConvertKit_Comments {

	/**
	 * The name of the comment form's checkbox.
	 *
	 * @since   3.5.9
	 *
	 * @var     string
	 */
	const FIELD_NAME = 'convertkit_comments_subscribe';

	/**
	 * The comment meta key storing what to subscribe the commenter to once their comment is approved.
	 *
	 * @since   3.5.9
	 *
	 * @var     string
	 */
	const META_KEY = '_convertkit_comments_subscribe';

	/**
	 * Constructor.
	 *
	 * @since   3.5.9
	 */
	public function __construct() {

		add_filter( 'comment_form_submit_field', array( $this, 'output_checkbox' ), 10, 2 );
		add_action( 'comment_post', array( $this, 'comment_posted' ), 10, 3 );
		add_action( 'transition_comment_status', array( $this, 'comment_status_changed' ), 10, 3 );

	}

	/**
	 * Outputs the subscribe checkbox before the comment form's submit button.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $submit_field   Submit field HTML.
	 * @param   array  $args           Comment form arguments.
	 * @return  string
	 */
	public function output_checkbox( $submit_field, $args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		// Bail if commenters to this Post aren't subscribed.
		if ( ! $this->get_subscribe_setting( get_the_ID() ) ) {
			return $submit_field;
		}

		$settings = new ConvertKit_Settings_Comments();

		$checkbox = sprintf(
			'<p class="comment-form-convertkit-subscribe"><input id="%1$s" name="%1$s" type="checkbox" value="1"%2$s /> <label for="%1$s">%3$s</label></p>',
			esc_attr( self::FIELD_NAME ),
			checked( $settings->checked_by_default(), true, false ),
			esc_html( $settings->label() )
		);

		return $checkbox . $submit_field;

	}

	/**
	 * Stores what to subscribe the commenter to if they checked the checkbox, subscribing
	 * them now if the comment is approved.
	 *
	 * @since   3.5.9
	 *
	 * @param   int        $comment_id         Comment ID.
	 * @param   int|string $comment_approved   1 if approved, 0 if not, 'spam' or 'trash'.
	 * @param   array      $commentdata        Comment data.
	 */
	public function comment_posted( $comment_id, $comment_approved, $commentdata ) {

		// Bail if the commenter didn't check the checkbox.
		if ( empty( $_POST[ self::FIELD_NAME ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		// Bail if commenters to this Post aren't subscribed.
		$subscribe = $this->get_subscribe_setting( absint( $commentdata['comment_post_ID'] ) );
		if ( ! $subscribe ) {
			return;
		}

		// Store the setting, so the commenter is subscribed to it once the comment is approved.
		update_comment_meta( $comment_id, self::META_KEY, $subscribe );

		// Subscribe now if the comment is approved.
		if ( 1 === (int) $comment_approved ) {
			$this->maybe_subscribe( get_comment( $comment_id ) );
		}

	}

	/**
	 * Subscribes the commenter when their comment is approved.
	 *
	 * @since   3.5.9
	 *
	 * @param   string     $new_status     New comment status.
	 * @param   string     $old_status     Old comment status.
	 * @param   WP_Comment $comment        Comment.
	 */
	public function comment_status_changed( $new_status, $old_status, $comment ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		if ( $new_status !== 'approved' ) {
			return;
		}

		$this->maybe_subscribe( $comment );

	}

	/**
	 * Subscribes the comment's author if they checked the checkbox and haven't yet been subscribed.
	 *
	 * @since   3.5.9
	 *
	 * @param   WP_Comment|null $comment    Comment.
	 * @return  bool|WP_Error
	 */
	public function maybe_subscribe( $comment ) {

		if ( ! $comment instanceof WP_Comment ) {
			return false;
		}

		// Bail if the commenter didn't check the checkbox, or has already been subscribed.
		$subscribe = get_comment_meta( (int) $comment->comment_ID, self::META_KEY, true );
		if ( ! $subscribe ) {
			return false;
		}

		// Bail if the comment has no valid email address.
		$email = sanitize_email( $comment->comment_author_email );
		if ( ! is_email( $email ) ) {
			return false;
		}

		// Bail if the API hasn't been configured.
		$settings = new ConvertKit_Settings();
		if ( ! $settings->has_access_and_refresh_token() ) {
			return false;
		}

		// Remove the setting first, so the commenter is only subscribed once.
		delete_comment_meta( (int) $comment->comment_ID, self::META_KEY );

		$api = new ConvertKit_API_V4(
			CONVERTKIT_OAUTH_CLIENT_ID,
			CONVERTKIT_OAUTH_CLIENT_REDIRECT_URI,
			$settings->get_access_token(),
			$settings->get_refresh_token(),
			$settings->debug_enabled(),
			'comments'
		);

		// Use the first word of the comment author's name as their first name.
		$name       = explode( ' ', trim( $comment->comment_author ) );
		$first_name = sanitize_text_field( $name[0] );

		// Create the subscriber, without adding them to a resource.
		if ( $subscribe === 'subscribe' ) {
			return $this->get_result( $api->create_subscriber( $email, $first_name ) );
		}

		list( $resource_type, $resource_id ) = explode( ':', $subscribe );
		$resource_id                         = absint( $resource_id );

		switch ( $resource_type ) {
			case 'form':
				// Create the subscriber as inactive, so the form's double opt-in setting is honored.
				$subscriber = $api->create_subscriber( $email, $first_name, 'inactive' );
				if ( is_wp_error( $subscriber ) ) {
					return $subscriber;
				}

				// Legacy forms use a different endpoint. Forms might not be cached, so check they exist first.
				$forms = new ConvertKit_Resource_Forms();
				if ( $forms->exist() && $forms->is_legacy( $resource_id ) ) {
					return $this->get_result( $api->add_subscriber_to_legacy_form( $resource_id, $subscriber['subscriber']['id'] ) );
				}

				return $this->get_result( $api->add_subscriber_to_form( $resource_id, $subscriber['subscriber']['id'], (string) get_permalink( (int) $comment->comment_post_ID ) ) );

			case 'sequence':
				$subscriber = $api->create_subscriber( $email, $first_name );
				if ( is_wp_error( $subscriber ) ) {
					return $subscriber;
				}

				return $this->get_result( $api->add_subscriber_to_sequence( $resource_id, $subscriber['subscriber']['id'] ) );

			case 'tag':
				$subscriber = $api->create_subscriber( $email, $first_name );
				if ( is_wp_error( $subscriber ) ) {
					return $subscriber;
				}

				return $this->get_result( $api->tag_subscriber( $resource_id, $subscriber['subscriber']['id'] ) );
		}

		return false;

	}

	/**
	 * Returns what commenters to the given Post are subscribed to: the Post's setting, or
	 * the Comments settings if the Post uses the default. Returns an empty string if they
	 * aren't subscribed.
	 *
	 * @since   3.5.9
	 *
	 * @param   int $post_id    Post ID.
	 * @return  string
	 */
	public function get_subscribe_setting( $post_id ) {

		$subscribe = '-1';
		if ( $post_id ) {
			$post      = new ConvertKit_Post( $post_id );
			$subscribe = $post->get_comments();
		}

		// Use the Comments settings if the Post uses the default.
		if ( $subscribe === '-1' ) {
			$settings  = new ConvertKit_Settings_Comments();
			$subscribe = $settings->subscribe();
		}

		// Only permit 'subscribe', or a form, tag or sequence.
		if ( $subscribe !== 'subscribe' && ! preg_match( '/^(form|tag|sequence):\d+$/', $subscribe ) ) {
			return '';
		}

		return $subscribe;

	}

	/**
	 * Returns true if the API request succeeded, or the WP_Error if it failed.
	 *
	 * @since   3.5.9
	 *
	 * @param   mixed $result     API result.
	 * @return  bool|WP_Error
	 */
	private function get_result( $result ) {

		return is_wp_error( $result ) ? $result : true;

	}

}

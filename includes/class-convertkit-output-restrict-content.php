<?php
/**
 * ConvertKit Output Restrict Content class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Restricts (or displays) a single Page, Post or Custom Post Type's content
 * based on the Post's "Restrict Content" configuration.
 *
 * @since   2.1.0
 */
class ConvertKit_Output_Restrict_Content {

	/**
	 * Holds the WP_Error object if an API call / authentication failed,
	 * to display on screen as a notification.
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|WP_Error
	 */
	public $error = false;

	/**
	 * Holds the ConvertKit Plugin Settings class
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|ConvertKit_Settings
	 */
	public $settings = false;

	/**
	 * Holds the ConvertKit Restrict Content Settings class
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|ConvertKit_Settings_Restrict_Content
	 */
	public $restrict_content_settings = false;

	/**
	 * Holds the ConvertKit Post Settings class
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|ConvertKit_Post
	 */
	public $post_settings = false;

	/**
	 * Holds the Resource Type (product|tag) that must be subscribed to in order
	 * to grant access to the Post.
	 *
	 * @since   2.3.8
	 *
	 * @var     bool|string
	 */
	public $resource_type = false;

	/**
	 * Holds the Resource ID that must be subscribed to in order
	 * to grant access to the Post.
	 *
	 * @since   2.3.8
	 *
	 * @var     bool|int
	 */
	public $resource_id = false;

	/**
	 * Holds the Post ID
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|int
	 */
	public $post_id = false;

	/**
	 * Holds the ConvertKit API class
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|ConvertKit_API_V4
	 */
	public $api = false;

	/**
	 * Holds the token returned from calling the subscriber_authentication_send_code API endpoint.
	 *
	 * @since   2.1.0
	 *
	 * @var     bool|string
	 */
	public $token = false;

	/**
	 * Whether the login modal has been output.
	 *
	 * @since   3.4.2
	 *
	 * @var     bool
	 */
	public $login_modal_output = false;

	/**
	 * Holds the subscriber profiles fetched from the API in this request, keyed by signed subscriber ID.
	 *
	 * @since   3.4.7
	 *
	 * @var     array
	 */
	private $profiles = array();

	/**
	 * Holds the content previews of restricted Posts displayed by the Latest Posts block being rendered,
	 * keyed by Post ID. False when a Latest Posts block isn't being rendered.
	 *
	 * @since   3.5.3
	 *
	 * @var     bool|array
	 */
	private $latest_posts_previews = false;

	/**
	 * Constructor. Registers actions and filters to possibly limit output of a Page/Post/CPT's
	 * content on the frontend site.
	 *
	 * @since   2.1.0
	 */
	public function __construct() {

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_content_filters' ) );
		add_filter( 'the_content_feed', array( $this, 'maybe_restrict_content_preview' ) );
		add_filter( 'the_excerpt_rss', array( $this, 'maybe_restrict_feed_excerpt' ) );
		add_filter( 'rss_enclosure', array( $this, 'maybe_restrict_feed_enclosure' ) );
		add_filter( 'atom_enclosure', array( $this, 'maybe_restrict_feed_enclosure' ) );
		add_action( 'init', array( $this, 'initialize_classes' ), 2 );
		add_action( 'init', array( $this, 'maybe_run_subscriber_authentication' ), 3 );
		add_action( 'wp', array( $this, 'maybe_run_subscriber_logout' ), 3 );
		add_action( 'wp', array( $this, 'maybe_run_subscriber_verification' ), 4 );
		add_action( 'wp', array( $this, 'register_content_filter' ), 5 );
		add_action( 'admin_init', array( $this, 'register_ajax_content_filter' ) );
		add_action( 'template_redirect', array( $this, 'maybe_restrict_attachment' ), 1 );
		add_filter( 'oembed_response_data', array( $this, 'maybe_restrict_oembed_attachment' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'maybe_exclude_restricted_search_results' ) );
		add_action( 'pre_get_posts', array( $this, 'maybe_exclude_restricted_attachments' ) );
		add_filter( 'posts_where', array( $this, 'maybe_exclude_restricted_attachments_where' ), 10, 2 );
		add_filter( 'render_block_data', array( $this, 'maybe_restrict_latest_posts_block' ) );
		add_filter( 'posts_where', array( $this, 'maybe_exclude_restricted_search_results_where' ), 10, 2 );
		add_filter( 'get_previous_post_where', array( $this, 'maybe_change_previous_post_where_clause' ), 10, 5 );
		add_filter( 'get_next_post_where', array( $this, 'maybe_change_next_post_where_clause' ), 10, 5 );
		add_filter( 'get_previous_post_sort', array( $this, 'maybe_change_previous_next_post_order_by_clause' ), 10, 3 );
		add_filter( 'get_next_post_sort', array( $this, 'maybe_change_previous_next_post_order_by_clause' ), 10, 3 );

	}

	/**
	 * Register REST API routes.
	 *
	 * @since   3.1.0
	 */
	public function register_routes() {

		// Register route to run subscriber authentication.
		register_rest_route(
			'kit/v1',
			'/restrict-content/subscriber-authentication',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'args'                => array(
					// Email: Validate email is included in the request, is a valid email address
					// and sanitize the email address.
					'convertkit_email'         => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {

							return is_string( $param ) && is_email( $param );

						},
						'sanitize_callback' => 'sanitize_email',
					),

					// Post ID: Validate post ID is included in the request and is an integer.
					'convertkit_post_id'       => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {

							return is_numeric( $param );

						},
						'sanitize_callback' => 'absint',
					),

					// Resource Type: Validate resource type is a string, if included in the request.
					// It's not included when logging in using the Member Content Login block.
					'convertkit_resource_type' => array(
						'required'          => false,
						'validate_callback' => function ( $param ) {

							return is_string( $param );

						},
						'sanitize_callback' => 'sanitize_key',
					),

					// Resource ID: Validate resource ID is an integer, if included in the request.
					// It's not included when logging in using the Member Content Login block.
					'convertkit_resource_id'   => array(
						'required'          => false,
						'validate_callback' => function ( $param ) {

							return is_numeric( $param );

						},
						'sanitize_callback' => 'absint',
					),

					// Spam protection response, if a spam protection provider is enabled.
					'spam_protection_response' => array(
						'required'          => false,
						'validate_callback' => function ( $param ) {

							return is_string( $param );

						},
						'sanitize_callback' => 'sanitize_text_field',
					),

					// Whether to display the heading above the login form.
					// It's not displayed by the Member Content Login block, as it refers to
					// reading the Member Content the subscriber is logging in to view.
					'display_heading'          => array(
						'required'          => false,
						'default'           => true,
						'validate_callback' => function ( $param ) {

							return is_bool( $param );

						},
					),
				),
				'callback'            => function ( $request ) {

					// Initialize classes that will be used.
					$output_restrict_content = WP_ConvertKit()->get_class( 'output_restrict_content' );
					$output_restrict_content->initialize_classes();

					// Fetch Post ID, Resource Type and Resource ID for the view.
					$email         = $request->get_param( 'convertkit_email' );
					$post_id       = $request->get_param( 'convertkit_post_id' );
					$resource_type = $request->get_param( 'convertkit_resource_type' );
					$resource_id   = $request->get_param( 'convertkit_resource_id' );

					// Check spam protection (reCAPTCHA or Cloudflare Turnstile, depending on Plugin settings).
					$result = $output_restrict_content->verify_spam_protection( $request->get_param( 'spam_protection_response' ) );

					// If spam protection failed, build the email form view with the error message.
					if ( is_wp_error( $result ) ) {
						$output_restrict_content->error = $result;

						ob_start();
						include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/' . ( $request->get_param( 'display_heading' ) ? 'login-modal-content-email.php' : 'login-email.php' );
						$output = trim( ob_get_clean() );
						return rest_ensure_response(
							array(
								'success' => false,
								'data'    => $output,
							)
						);
					}

					// Run subscriber authentication.
					$result = $output_restrict_content->subscriber_authentication_send_code(
						$email,
						$post_id
					);

					// If an error occurred, build the email form view with the error message.
					if ( is_wp_error( $result ) ) {
						// Set error to display on screen.
						$output_restrict_content->error = $result;

						// Build email form view to return for output with error message.
						ob_start();
						include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/' . ( $request->get_param( 'display_heading' ) ? 'login-modal-content-email.php' : 'login-email.php' );
						$output = trim( ob_get_clean() );
						return rest_ensure_response(
							array(
								'success' => false,
								'data'    => $output,
							)
						);
					}

					// Set token and Post ID for authentication code view.
					$output_restrict_content->token = $result;
					$output_restrict_content->post_id = $post_id;

					// Build authentication code view to return for output.
					ob_start();
					include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/login-modal-content-code.php';
					$output = trim( ob_get_clean() );
					return rest_ensure_response(
						array(
							'success' => true,
							'data'    => $output,
						)
					);
				},

				// No authentication required, as this is on the frontend site.
				'permission_callback' => '__return_true',
			)
		);

		// Register route to run subscriber verification.
		register_rest_route(
			'kit/v1',
			'/restrict-content/subscriber-verification',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'args'                => array(
					// Post ID: Validate post ID is an integer if included in the request.
					'convertkit_post_id' => array(
						'required'          => false,
						'validate_callback' => function ( $param ) {

							return is_numeric( $param );

						},
						'sanitize_callback' => 'absint',
					),

					// Token: Validate token is included in the request and is a string.
					'token'              => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {

							return is_string( $param );

						},
						'sanitize_callback' => 'sanitize_key',
					),

					// Subscriber Code: Validate subscriber code is included in the request and is a string.
					'subscriber_code'    => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {

							return is_string( $param );

						},
						'sanitize_callback' => 'sanitize_key',
					),
				),
				'callback'            => function ( $request ) {

					// Initialize classes that will be used.
					$output_restrict_content = WP_ConvertKit()->get_class( 'output_restrict_content' );
					$output_restrict_content->initialize_classes();

					// Fetch Post ID, Resource Type and Resource ID for the view.
					$post_id       = $request->get_param( 'convertkit_post_id' );
					$token         = $request->get_param( 'token' );
					$subscriber_code = $request->get_param( 'subscriber_code' );

					// Run subscriber authentication.
					$result = $output_restrict_content->subscriber_authentication_verify( $post_id, $token, $subscriber_code );

					// If an error occurred, build the code form view with the error message.
					if ( is_wp_error( $result ) ) {
						// Set error to display on screen.
						$output_restrict_content->error = $result;

						// Set token and post ID for authentication code view.
						$output_restrict_content->token = $token;
						$output_restrict_content->post_id = $post_id;

						// Build code form view to return for output with error message.
						ob_start();
						include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/login-modal-content-code.php';
						$output = trim( ob_get_clean() );
						return rest_ensure_response(
							array(
								'success' => false,
								'data'    => $output,
							)
						);
					}

					// Return success with the URL to the Post, including the `ck-cache-bust` parameter.
					return rest_ensure_response(
						array(
							'success' => true,
							'url'     => $output_restrict_content->get_url( $post_id, true ),
						)
					);
				},

				// No authentication required, as this is on the frontend site.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Initialize classes that will be used.
	 *
	 * @since   3.1.0
	 */
	public function initialize_classes() {

		$this->settings                  = new ConvertKit_Settings();
		$this->restrict_content_settings = new ConvertKit_Settings_Restrict_Content();
		$this->api                       = new ConvertKit_API_V4(
			CONVERTKIT_OAUTH_CLIENT_ID,
			CONVERTKIT_OAUTH_CLIENT_REDIRECT_URI,
			$this->settings->get_access_token(),
			$this->settings->get_refresh_token(),
			$this->settings->debug_enabled(),
			'restrict_content'
		);

	}

	/**
	 * If the user isn't using JavaScript, or the Plugin's Disable JS is enabled, checks if the request is a Restrict Content request with an email address.
	 * If so, calls the API depending on the Restrict Content resource that's required:
	 * - tag: subscribes the email address to the tag, and calls the API to send the subscriber a magic link by email containing a code.
	 * - form + product: calls the API to send the subscriber a magic link by email containing a code.
	 *
	 * See maybe_run_subscriber_verification() for logic once they click the link in the email or enter the code on screen.
	 *
	 * @since   2.1.0
	 */
	public function maybe_run_subscriber_authentication() {

		// Bail if no nonce was specified via form submission.
		if ( ! array_key_exists( '_wpnonce', $_REQUEST ) ) {
			return;
		}

		// Bail if the request is a form submission and the nonce failed validation.
		if ( ! wp_verify_nonce( sanitize_key( $_REQUEST['_wpnonce'] ), 'convertkit_restrict_content_login' ) ) {
			return;
		}

		// Bail if the expected email or Post ID are missing from the request.
		if ( ! array_key_exists( 'convertkit_email', $_REQUEST ) ) {
			return;
		}
		if ( ! array_key_exists( 'convertkit_post_id', $_REQUEST ) ) {
			return;
		}

		// If the Plugin Access Token has not been configured, we can't get this subscriber's ID by email.
		if ( ! $this->settings->has_access_and_refresh_token() ) {
			return;
		}

		// Sanitize inputs.
		$email         = sanitize_email( wp_unslash( $_REQUEST['convertkit_email'] ) );
		$this->post_id = absint( $_REQUEST['convertkit_post_id'] );

		// Get the resource type and ID from the Post's settings, not the request, so the subscriber
		// can only be tagged with the Tag the Post is restricted to.
		$this->resource_type = $this->get_resource_type();
		$this->resource_id   = $this->get_resource_id();

		// If Restrict Content is by tag, create the subscriber as inactive if they don't exist, so the code can be sent.
		// They're activated and tagged once they verify their email address in subscriber_authentication_verify().
		if ( $this->resource_type === 'tag' ) {
			// Check spam protection (reCAPTCHA or Cloudflare Turnstile, depending on Plugin settings).
			$spam_protection = new ConvertKit_Spam_Protection();
			$spam_check      = $spam_protection->verify( 'convertkit_restrict_content_tag' );

			// Bail if spam protection failed.
			if ( is_wp_error( $spam_check ) ) {
				$this->error = $spam_check;
				return;
			}

			// Create subscriber as inactive, if they don't exist.
			$result = $this->maybe_create_inactive_subscriber( $email );

			// Bail if an error occurred.
			if ( is_wp_error( $result ) ) {
				$this->error = $result;
				return;
			}
		} else {
			// Check spam protection (reCAPTCHA or Cloudflare Turnstile, depending on Plugin settings).
			$spam_check = $this->verify_spam_protection();

			// Bail if spam protection failed.
			if ( is_wp_error( $spam_check ) ) {
				$this->error = $spam_check;
				return;
			}
		}

		// Run subscriber authentication.
		$result = $this->subscriber_authentication_send_code( $email, $this->post_id );

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			$this->error = $result;
			return;
		}

		// Store the token so it's included in the subscriber code form.
		$this->token = $result;

	}

	/**
	 * If the user isn't using JavaScript, or the Plugin's Disable JS is enabled, checks if the request contains a token and subscriber_code,
	 * which happens when the subscriber either:
	 * - clicked the link in the email sent by run_subscriber_authentication(), or
	 * - entered the code from the email on the screen
	 *
	 * This calls the API to verify the token and subscriber code, which tells us that the email
	 * address supplied truly belongs to the user, and that we can safely trust their subscriber ID
	 * to be valid.
	 *
	 * @since   2.1.0
	 */
	public function maybe_run_subscriber_verification() {

		// Bail if the expected token and subscriber code is missing.
		if ( ! array_key_exists( 'token', $_REQUEST ) ) {
			return;
		}
		if ( ! array_key_exists( 'subscriber_code', $_REQUEST ) ) {
			return;
		}

		// If a nonce was specified, validate it now.
		// It won't be provided if clicking the link in the magic link email.
		if ( array_key_exists( '_wpnonce', $_REQUEST ) && ! is_null( $_REQUEST['_wpnonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_key( $_REQUEST['_wpnonce'] ), 'convertkit_restrict_content_subscriber_code' ) ) {
				return;
			}
		}

		// If the Plugin Access Token has not been configured, we can't get this subscriber's ID by email.
		if ( ! $this->settings->has_access_and_refresh_token() ) {
			return;
		}

		// Store the token so it's included in the subscriber code form if verification fails.
		$this->token = sanitize_key( wp_unslash( $_REQUEST['token'] ) );

		// Store the post ID if this is an AJAX request.
		// This won't be included if clicking the link in the magic link email, so fall back to using
		// get_the_ID() to get the post ID.
		if ( array_key_exists( 'convertkit_post_id', $_REQUEST ) ) {
			$this->post_id = absint( wp_unslash( $_REQUEST['convertkit_post_id'] ) );
		} else {
			$this->post_id = get_the_ID();
		}

		// Run subscriber verification.
		$subscriber_id = $this->subscriber_authentication_verify( $this->post_id, $this->token, sanitize_key( wp_unslash( $_REQUEST['subscriber_code'] ) ) );

		// Bail if an error occurred.
		if ( is_wp_error( $subscriber_id ) ) {
			$this->error = $subscriber_id;
			return;
		}

		// Redirect now to reload the Post.
		$this->redirect( $this->post_id );

	}

	/**
	 * Logs the subscriber out by deleting their subscriber ID cookie, when the
	 * log out button is clicked in the Member Content Login block.
	 *
	 * @since   3.4.2
	 */
	public function maybe_run_subscriber_logout() {

		// Bail if no logout request was made.
		if ( ! array_key_exists( 'convertkit_logout', $_REQUEST ) ) {
			return;
		}

		// Bail if no nonce was specified.
		if ( ! array_key_exists( '_wpnonce', $_REQUEST ) ) {
			return;
		}

		// Bail if the nonce failed validation.
		if ( ! wp_verify_nonce( sanitize_key( $_REQUEST['_wpnonce'] ), 'convertkit_member_content_logout' ) ) {
			return;
		}

		// Delete the subscriber ID cookie.
		$subscriber = new ConvertKit_Subscriber();
		$subscriber->forget();

		// Reload the Post, so the login form displays.
		wp_safe_redirect( $this->get_url( get_the_ID(), true ) );
		exit();

	}

	/**
	 * Verifies the spam protection response for the login form, using the spam
	 * protection provider enabled in the Plugin's settings.
	 *
	 * @since   3.4.2
	 *
	 * @param   bool|string $response   Spam protection response, if supplied by a REST API request.
	 * @return  bool|WP_Error
	 */
	public function verify_spam_protection( $response = false ) {

		$spam_protection = new ConvertKit_Spam_Protection();
		$provider        = $spam_protection->get_active_provider();

		// Return true if no spam protection provider is enabled.
		if ( $provider === false ) {
			return true;
		}

		// Verify the response included in the REST API request.
		if ( ! empty( $response ) ) {
			return $provider->verify( $response, 'convertkit_member_content_login' );
		}

		// Verify the response included in the form submission.
		return $spam_protection->verify( 'convertkit_member_content_login' );

	}

	/**
	 * Enqueues the CSS and JS required by the login form and modal.
	 *
	 * @since   3.4.2
	 */
	public function enqueue_scripts_and_styles() {

		// Only load styles if the Disable CSS option is off.
		if ( ! $this->settings->css_disabled() ) {
			convertkit_enqueue_frontend_css();
		}

		// Bail if scripts are disabled.
		if ( $this->settings->scripts_disabled() ) {
			return;
		}

		// Enqueue scripts.
		convertkit_enqueue_frontend_js();

		// Define variables.
		wp_localize_script(
			'convertkit-js',
			'convertkit_restrict_content',
			array(
				'nonce'                         => wp_create_nonce( 'wp_rest' ),
				'subscriber_authentication_url' => rest_url( 'kit/v1/restrict-content/subscriber-authentication' ),
				'subscriber_verification_url'   => rest_url( 'kit/v1/restrict-content/subscriber-verification' ),
				'debug'                         => $this->settings->debug_enabled(),
			)
		);

		// Enqueue the active spam protection provider's client-side script, used by the login form.
		$spam_protection = new ConvertKit_Spam_Protection();
		$spam_provider   = $spam_protection->get_active_provider();
		if ( $spam_provider !== false ) {
			$spam_provider->enqueue_scripts();
		}

	}

	/**
	 * Outputs the login modal in the footer, ensuring it is only output once
	 * when a Post contains multiple Member Content Login blocks.
	 *
	 * @since   3.4.2
	 *
	 * @param   int         $post_id         Post ID.
	 * @param   bool|int    $resource_id     Resource ID.
	 * @param   bool|string $resource_type   Resource Type.
	 */
	public function output_login_modal( $post_id, $resource_id = 0, $resource_type = '' ) {

		if ( $this->login_modal_output ) {
			return;
		}

		$this->login_modal_output = true;

		add_action(
			'wp_footer',
			function () use ( $post_id, $resource_id, $resource_type ) {

				include_once CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/login-modal.php';

			}
		);

	}

	/**
	 * Returns whether Member Content is configured on this site, meaning at least one published
	 * Page, Post or Custom Post Type is restricted by a Kit Form, Tag or Product.
	 *
	 * Subscribers can only log in when this is true, so sites without Member Content can't be used
	 * to send login codes to, or verify codes for, a creator's subscribers.
	 *
	 * @since   3.5.6
	 *
	 * @return  bool
	 */
	public function member_content_enabled() {

		$enabled = true;

		$restrict_content_cache = WP_ConvertKit()->get_class( 'restrict_content_cache' );
		if ( $restrict_content_cache ) {
			$enabled = count( $restrict_content_cache->get_post_ids() ) > 0;

			// If no restricted Posts are cached, rebuild the cache at most once an hour, in case Posts were
			// restricted without the cache being updated e.g. by a database import.
			if ( ! $enabled && get_transient( 'convertkit_restrict_content_cache_rebuilt' ) === false ) {
				set_transient( 'convertkit_restrict_content_cache_rebuilt', 1, HOUR_IN_SECONDS );
				$enabled = count( $restrict_content_cache->rebuild() ) > 0;
			}
		}

		/**
		 * Whether Member Content is configured on this site, permitting subscribers to log in.
		 *
		 * Return true if Posts are restricted programmatically e.g. using the
		 * `convertkit_output_restrict_content_get_resource_type` filter.
		 *
		 * @since   3.5.6
		 *
		 * @param   bool    $enabled    Member Content is configured.
		 */
		return (bool) apply_filters( 'convertkit_restrict_content_enabled', $enabled );

	}

	/**
	 * Returns the error when a subscriber tries to log in on a site without Member Content.
	 *
	 * @since   3.5.6
	 *
	 * @return  WP_Error
	 */
	private function member_content_not_enabled_error() {

		return new WP_Error(
			'convertkit_restrict_content_not_enabled',
			__( 'Member Content is not available on this site.', 'convertkit' )
		);

	}

	/**
	 * Sends an email to the subscriber with a code and link to authenticate they have access to the email address submitted.
	 *
	 * @since   3.1.0
	 *
	 * @param   string $email         Email address.
	 * @param   int    $post_id       Post ID.
	 *
	 * @return WP_Error|string        Error or Token.
	 */
	public function subscriber_authentication_send_code( $email, $post_id ) {

		// Bail if Member Content isn't configured on this site, so the login can't be used to send codes.
		if ( ! $this->member_content_enabled() ) {
			return $this->member_content_not_enabled_error();
		}

		// Limit how many codes can be requested for this email address.
		$limits     = $this->get_rate_limits();
		$rate_limit = new ConvertKit_Rate_Limit( 'restrict_content_send_code', strtolower( trim( $email ) ), $limits['codes_per_email'], $limits['codes_per_email_window'] );
		if ( $rate_limit->exceeded() ) {
			return new WP_Error(
				'convertkit_restrict_content_rate_limited',
				sprintf(
					/* translators: Number of minutes */
					__( 'Too many log in codes have been requested for this email address. Please try again in %s minutes.', 'convertkit' ),
					ceil( $limits['codes_per_email_window'] / MINUTE_IN_SECONDS )
				)
			);
		}
		$rate_limit->hit();

		// Send email to subscriber with a link to authenticate they have access to the email address submitted.
		$token = $this->api->subscriber_authentication_send_code(
			$email,
			$this->get_url( $post_id )
		);

		// If the email address isn't a subscriber, return a random token instead of an error, so the site
		// responds the same way whether or not the email address is subscribed. Verifying a code with
		// this token fails, as it would for an incorrect code.
		if ( is_wp_error( $token ) && (int) $token->get_error_data() === 404 ) {
			$token = wp_generate_password( 32, false );
		}

		// Bail if an error occurred.
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		// Clear any existing subscriber ID cookie, as the authentication flow has started by sending the email.
		$subscriber = new ConvertKit_Subscriber();
		$subscriber->forget();

		// Return the token.
		return $token;

	}

	/**
	 * Verifies the token and subscriber code, which tells us that the email
	 * address supplied truly belongs to the user, and that we can safely
	 * trust their subscriber ID to be valid.
	 *
	 * @since   3.1.0
	 *
	 * @param   int    $post_id         Post ID.
	 * @param   string $token           Token.
	 * @param   string $subscriber_code Subscriber code.
	 *
	 * @return WP_Error|string          Error or Signed Subscriber ID.
	 */
	public function subscriber_authentication_verify( $post_id, $token, $subscriber_code ) {

		// Bail if Member Content isn't configured on this site, so the login can't be used to verify codes.
		if ( ! $this->member_content_enabled() ) {
			return $this->member_content_not_enabled_error();
		}

		// Stop checking codes for this token once too many incorrect codes have been entered.
		$limits     = $this->get_rate_limits();
		$rate_limit = new ConvertKit_Rate_Limit( 'restrict_content_verify', $token, $limits['verify_attempts_per_token'], $limits['verify_attempts_window'] );
		if ( $rate_limit->exceeded() ) {
			return new WP_Error(
				'convertkit_restrict_content_rate_limited',
				__( 'Too many incorrect codes have been entered. Please request a new code.', 'convertkit' )
			);
		}

		// Verify the token and subscriber code.
		$subscriber_id = $this->api->subscriber_authentication_verify( $token, $subscriber_code );

		// Record the failed attempt and bail if an error occurred.
		if ( is_wp_error( $subscriber_id ) ) {
			$rate_limit->hit();
			return $subscriber_id;
		}

		// Reset the failed attempts for this token.
		$rate_limit->reset();

		// Store subscriber ID in cookie.
		$this->store_subscriber_id_in_cookie( $subscriber_id );

		// If Restrict Content is by tag, tag the subscriber now their email address is verified.
		$result = $this->maybe_tag_verified_subscriber( $post_id, $subscriber_id );

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Return signed subscriber ID.
		return $subscriber_id;

	}

	/**
	 * Returns the rate limits for Member Content logins.
	 *
	 * @since   3.5.6
	 *
	 * @return  array
	 */
	private function get_rate_limits() {

		$defaults = array(
			'verify_attempts_per_token' => 5,
			'verify_attempts_window'    => 12 * HOUR_IN_SECONDS,
			'codes_per_email'           => 3,
			'codes_per_email_window'    => 15 * MINUTE_IN_SECONDS,
		);

		/**
		 * Define the rate limits for Member Content logins.
		 *
		 * @since   3.5.6
		 *
		 * @param   array   $limits     Rate limits.
		 */
		$limits = apply_filters( 'convertkit_restrict_content_rate_limits', $defaults );

		return wp_parse_args( $limits, $defaults );

	}

	/**
	 * Tags the verified subscriber with the Post's Tag, if the Post is restricted by Tag.
	 *
	 * @since   3.5.5
	 *
	 * @param   int    $post_id                Post ID.
	 * @param   string $signed_subscriber_id   Signed Subscriber ID.
	 * @return  bool|WP_Error
	 */
	private function maybe_tag_verified_subscriber( $post_id, $signed_subscriber_id ) {

		// Bail if the Post isn't public, so a non-public Post's Tag (e.g. a Contributor's draft) can't be applied.
		if ( ! $this->is_post_public( $post_id ) ) {
			return false;
		}

		// Get the resource type and ID from the Post's settings.
		$this->post_id       = absint( $post_id );
		$this->resource_type = $this->get_resource_type();
		$this->resource_id   = $this->get_resource_id();

		// Bail if the Post isn't restricted by Tag.
		if ( $this->resource_type !== 'tag' || ! $this->resource_id ) {
			return false;
		}

		// Get the subscriber ID from the signed subscriber ID.
		$profile = $this->get_profile( $signed_subscriber_id );

		// Bail if an error occurred.
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}

		// Activate the subscriber if they're inactive, now their email address is verified.
		$result = $this->maybe_activate_subscriber( absint( $profile['id'] ) );

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Tag subscriber.
		$result = $this->api->tag_subscriber( absint( $this->resource_id ), absint( $profile['id'] ) );

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Clear the cached profile, as it doesn't include the Tag.
		unset( $this->profiles[ $signed_subscriber_id ] );

		return true;

	}

	/**
	 * Creates the subscriber as inactive if they don't exist in Kit, so Kit can send them a code
	 * without adding an active subscriber before they verify their email address.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $email  Email address.
	 * @return  bool|WP_Error
	 */
	private function maybe_create_inactive_subscriber( $email ) {

		// Find the subscriber in any state.
		$subscribers = $this->api->get_subscribers( 'all', $email );

		// Bail if an error occurred.
		if ( is_wp_error( $subscribers ) ) {
			return $subscribers;
		}

		// Bail if the subscriber exists, so their state isn't changed.
		if ( ! empty( $subscribers['subscribers'] ) ) {
			return false;
		}

		// Create subscriber.
		$result = $this->api->create_subscriber( $email, '', 'inactive' );

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;

	}

	/**
	 * Activates the subscriber if they're inactive, once they've verified their email address.
	 *
	 * @since   3.5.9
	 *
	 * @param   int $subscriber_id  Subscriber ID.
	 * @return  bool|WP_Error
	 */
	private function maybe_activate_subscriber( $subscriber_id ) {

		// Get the subscriber.
		$subscriber = $this->api->get_subscriber( $subscriber_id );

		// Bail if an error occurred.
		if ( is_wp_error( $subscriber ) ) {
			return $subscriber;
		}

		// Bail if the subscriber isn't inactive, so unsubscribed, bounced and complained subscribers aren't made active.
		if ( $subscriber['subscriber']['state'] !== 'inactive' ) {
			return false;
		}

		// Activate subscriber.
		$result = $this->api->create_subscribers(
			array(
				array(
					'email_address' => $subscriber['subscriber']['email_address'],
					'state'         => 'active',
				),
			)
		);

		// Bail if an error occurred.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Bail if Kit refused to activate the subscriber, as Kit returns a 200 listing them in failures.
		if ( ! empty( $result['failures'] ) ) {
			$errors = isset( $result['failures'][0]['errors'] ) ? (array) $result['failures'][0]['errors'] : array();
			return new WP_Error(
				'convertkit_restrict_content_activate_subscriber',
				count( $errors ) ? implode( ' ', $errors ) : __( 'The subscriber could not be activated.', 'convertkit' )
			);
		}

		return true;

	}

	/**
	 * Registers the applicable content filter for maybe restricting content, depending
	 * on the Theme or Page Builder used.
	 *
	 * @since   2.7.7
	 */
	public function register_content_filter() {

		// Use the standard `the_content` filter, which works for most Themes
		// and Page Builders.
		add_filter( 'the_content', array( $this, 'maybe_restrict_content' ) );

		/**
		 * Allow specific Themes and Page Builders to use a different filter
		 * for Restrict Content functionality.
		 *
		 * @since   2.7.7
		 */
		do_action( 'convertkit_restrict_content_register_content_filter' );

	}

	/**
	 * Registers the content filter for AJAX requests, as the `wp` action doesn't run in them,
	 * so content output by Themes and Plugins using AJAX e.g. "load more" buttons is restricted.
	 *
	 * @since   3.5.1
	 */
	public function register_ajax_content_filter() {

		// Bail if this isn't an AJAX request.
		if ( ! wp_doing_ajax() ) {
			return;
		}

		add_filter( 'the_content', array( $this, 'maybe_restrict_content' ) );

	}

	/**
	 * Registers filters to restrict content in REST API responses for Post Types
	 * supporting Member Content.
	 *
	 * @since   3.4.8
	 */
	public function register_rest_content_filters() {

		foreach ( convertkit_get_supported_restrict_content_post_types() as $post_type ) {
			add_filter( 'rest_prepare_' . $post_type, array( $this, 'maybe_restrict_rest_content' ), 10, 2 );
		}

		add_filter( 'rest_prepare_attachment', array( $this, 'maybe_restrict_rest_attachment' ), 10, 2 );

	}

	/**
	 * Replaces the rendered content and excerpt in a REST API response with the content preview,
	 * if the Post is restricted and the visitor cannot view it.
	 *
	 * @since   3.4.8
	 *
	 * @param   WP_REST_Response $response   REST API Response.
	 * @param   WP_Post          $post       Post.
	 * @return  WP_REST_Response
	 */
	public function maybe_restrict_rest_content( $response, $post ) {

		// Bail if the response doesn't include the rendered content or excerpt e.g. the _fields parameter was used.
		if ( ! isset( $response->data['content']['rendered'] ) && ! isset( $response->data['excerpt']['rendered'] ) ) {
			return $response;
		}

		// Bail if the user can edit the Post, so the block editor and other tools can access its content.
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}

		// Bail if the visitor can view the Post.
		if ( $this->can_view_post( $post->ID ) ) {
			return $response;
		}

		// Use the rendered content if included in the response, otherwise render the Post's content.
		$content = isset( $response->data['content']['rendered'] ) ? $response->data['content']['rendered'] : apply_filters( 'the_content', $post->post_content );

		/**
		 * Define the output for the content preview when the visitor is not
		 * an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $content_preview    Content preview.
		 * @param   int     $post_id            Post ID.
		 */
		$content_preview = apply_filters( 'convertkit_output_restrict_content_content_preview', $this->get_content_preview( $content ), $post->ID );

		// Replace the rendered content with the content preview.
		if ( isset( $response->data['content']['rendered'] ) ) {
			$response->data['content']['rendered'] = $content_preview;
		}

		// Replace the generated excerpt with one built from the content preview, as WordPress builds it from the full content.
		if ( isset( $response->data['excerpt']['rendered'] ) && ! has_excerpt( $post ) ) {
			$response->data['excerpt']['rendered'] = wpautop( $this->get_excerpt_from_content_preview( $content_preview ) );
		}

		return $response;

	}

	/**
	 * Removes an attachment's details from a REST API response, if it's attached to a Post
	 * that is restricted and the visitor cannot view it, so its file URL isn't disclosed.
	 *
	 * @since   3.5.1
	 *
	 * @param   WP_REST_Response $response   REST API Response.
	 * @param   WP_Post          $post       Attachment.
	 * @return  WP_REST_Response
	 */
	public function maybe_restrict_rest_attachment( $response, $post ) {

		// Bail if the visitor can view the attachment.
		if ( $this->can_view_attachment( $post ) ) {
			return $response;
		}

		// Only return the attachment's ID.
		return rest_ensure_response( array( 'id' => $post->ID ) );

	}

	/**
	 * Displays a 404 for an attachment's page, if it's attached to a Post that is restricted
	 * and the visitor cannot view it, so its file URL isn't disclosed.
	 *
	 * Runs before WordPress redirects attachment pages to the file, when attachment pages are disabled.
	 *
	 * @since   3.5.1
	 */
	public function maybe_restrict_attachment() {

		global $wp_query;

		// Bail if this isn't an attachment's page.
		if ( ! is_attachment() ) {
			return;
		}

		// Bail if the visitor can view the attachment.
		if ( $this->can_view_attachment( get_post( get_queried_object_id() ) ) ) {
			return;
		}

		// Display a 404.
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();

		// Remove the attachment, and stop a feed or embed template from rendering it, as set_404() keeps the feed flag.
		$wp_query->posts           = array();
		$wp_query->post_count      = 0;
		$wp_query->post            = null;
		$wp_query->is_feed         = false;
		$wp_query->is_comment_feed = false;
		$wp_query->is_embed        = false;
		$GLOBALS['post']           = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		// Stop WordPress redirecting the request to the attachment's permalink or file (e.g. for ?attachment_id=),
		// which would disclose its file name.
		remove_action( 'template_redirect', 'redirect_canonical' );

	}

	/**
	 * Excludes attachments of Posts restricted by Member Content that the visitor cannot view from
	 * REST API and frontend attachment queries, so their file name, type or upload date can't be
	 * discovered using the query's filters (e.g. /wp-json/wp/v2/media?parent=&search=).
	 *
	 * @since   3.5.8
	 *
	 * @param   WP_Query $query  Query.
	 */
	public function maybe_exclude_restricted_attachments( $query ) {

		// Bail if this isn't a REST API request or the frontend's main query, so e.g. galleries in a
		// restricted Post's preview still display their images.
		$is_rest_request = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() );
		if ( ! $is_rest_request && ( is_admin() || ! $query->is_main_query() ) ) {
			return;
		}

		// Bail if this is a single attachment's page, as maybe_restrict_attachment() displays a 404 for it.
		if ( $query->is_singular() ) {
			return;
		}

		// Bail if the query doesn't include attachments.
		$post_types = (array) $query->get( 'post_type' );
		if ( ! in_array( 'attachment', $post_types, true ) && ! in_array( 'any', $post_types, true ) ) {
			return;
		}

		// Initialize classes, if this query runs before the init hook.
		if ( ! $this->restrict_content_settings ) {
			$this->initialize_classes();
		}

		// Bail if no restricted Posts need their attachments excluded.
		$post_ids = $this->get_restricted_post_ids();
		if ( empty( $post_ids ) ) {
			return;
		}

		// Store the restricted Posts, so maybe_exclude_restricted_attachments_where() excludes their attachments,
		// as WordPress ignores post_parent__not_in when post_parent__in (e.g. the REST API's parent parameter) is used.
		$query->set( 'convertkit_restrict_content_excluded_parent_ids', $post_ids );

		// Also exclude using post_parent__not_in, for queries that suppress filters and therefore don't run posts_where.
		$query->set( 'post_parent__not_in', array_merge( (array) $query->get( 'post_parent__not_in' ), $post_ids ) );

	}

	/**
	 * Adds a WHERE clause excluding the attachments of Posts restricted by Member Content that the visitor
	 * cannot view, as defined by maybe_exclude_restricted_attachments().
	 *
	 * @since   3.5.8
	 *
	 * @param   string   $where  WHERE clause.
	 * @param   WP_Query $query  Query.
	 * @return  string
	 */
	public function maybe_exclude_restricted_attachments_where( $where, $query ) {

		global $wpdb;

		// Bail if no attachments need to be excluded.
		$excluded_parent_ids = $query->get( 'convertkit_restrict_content_excluded_parent_ids' );
		if ( empty( $excluded_parent_ids ) ) {
			return $where;
		}

		return $where . ' AND ' . $wpdb->posts . '.post_parent NOT IN (' . implode( ',', array_map( 'absint', $excluded_parent_ids ) ) . ')';

	}

	/**
	 * Returns the IDs of Posts restricted by Member Content that the visitor cannot view.
	 *
	 * @since   3.5.8
	 *
	 * @return  array
	 */
	private function get_restricted_post_ids() {

		// Find Posts that have the Member Content setting defined.
		$post_ids = get_posts(
			array(
				'post_type'      => convertkit_get_supported_restrict_content_post_types(),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_wp_convertkit_post_meta',
						'value'   => 's:16:"restrict_content";s:0:""',
						'compare' => 'NOT LIKE',
					),
				),
			)
		);

		// Load Post meta in a single query, as each Post's Member Content setting is checked below.
		update_meta_cache( 'post', $post_ids );

		// Keep the Post being checked by can_view_post(), as the checks below change it.
		$post_id       = $this->post_id;
		$post_settings = $this->post_settings;
		$resource_id   = $this->resource_id;

		$restricted_post_ids = array();
		foreach ( $post_ids as $id ) {
			// Skip if the user can edit or the visitor can view the Post.
			if ( current_user_can( 'edit_post', $id ) || $this->can_view_post( $id ) ) {
				continue;
			}

			$restricted_post_ids[] = $id;
		}

		$this->post_id       = $post_id;
		$this->post_settings = $post_settings;
		$this->resource_id   = $resource_id;

		return $restricted_post_ids;

	}

	/**
	 * Removes an attachment's oEmbed response, if it's attached to a Post that is restricted
	 * and the visitor cannot view it, so its file URL isn't disclosed.
	 *
	 * @since   3.5.4
	 *
	 * @param   array|false $data   oEmbed response data.
	 * @param   WP_Post     $post   Post.
	 * @return  array|false
	 */
	public function maybe_restrict_oembed_attachment( $data, $post ) {

		// Bail if this isn't an attachment, or the visitor can view it.
		if ( 'attachment' !== $post->post_type || $this->can_view_attachment( $post ) ) {
			return $data;
		}

		// Return no data, so WordPress returns a 404.
		return false;

	}

	/**
	 * Excludes Posts from search results that the visitor cannot view, if the search terms
	 * only match the Post's restricted content, so searches can't be used to discover it.
	 *
	 * @since   3.5.1
	 *
	 * @param   WP_Query $query  Query.
	 */
	public function maybe_exclude_restricted_search_results( $query ) {

		// Bail if there's no search term, or this is the query below finding Posts matching the search.
		// The search term is checked instead of is_search(), which is false when e.g. the `p` parameter is also used.
		if ( ! strlen( (string) $query->get( 's' ) ) || $query->get( 'convertkit_restrict_content_search' ) ) {
			return;
		}

		// Initialize classes, if this query runs before the init hook.
		if ( ! $this->restrict_content_settings ) {
			$this->initialize_classes();
		}

		// Find Posts matching the search that have the Member Content setting defined.
		$post_ids = get_posts(
			array(
				'convertkit_restrict_content_search' => true,
				's'                                  => $query->get( 's' ),
				'post_type'                          => $query->get( 'post_type' ) ? $query->get( 'post_type' ) : 'any',
				'post_status'                        => 'publish',
				'fields'                             => 'ids',
				'posts_per_page'                     => -1,
				'meta_query'                         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_wp_convertkit_post_meta',
						'value'   => 's:16:"restrict_content";s:0:""',
						'compare' => 'NOT LIKE',
					),
				),
			)
		);

		// Load Post meta in a single query, as each Post's Member Content setting is checked below.
		update_meta_cache( 'post', $post_ids );

		$excluded_post_ids = array();
		foreach ( $post_ids as $post_id ) {
			// Skip if the user can edit or the visitor can view the Post.
			if ( current_user_can( 'edit_post', $post_id ) || $this->can_view_post( $post_id ) ) {
				continue;
			}

			// Skip if all search terms match the content the visitor can see.
			if ( $this->search_terms_match_visible_content( get_post( $post_id ), $query->get( 's' ) ) ) {
				continue;
			}

			$excluded_post_ids[] = $post_id;
		}

		// Bail if no Posts need to be excluded.
		if ( empty( $excluded_post_ids ) ) {
			return;
		}

		// Store the excluded Posts, so maybe_exclude_restricted_search_results_where() excludes them, as WordPress
		// ignores post__not_in when post__in (e.g. the REST API's include parameter) or p is used.
		$query->set( 'convertkit_restrict_content_excluded_post_ids', $excluded_post_ids );

		// Also exclude using post__not_in, for queries that suppress filters and therefore don't run posts_where.
		$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), $excluded_post_ids ) );

	}

	/**
	 * Excludes Posts from search results that maybe_exclude_restricted_search_results() determined
	 * the visitor cannot view, using the query's WHERE clause so it can't be overridden by
	 * query parameters such as post__in or p.
	 *
	 * @since   3.5.2
	 *
	 * @param   string   $where  WHERE clause.
	 * @param   WP_Query $query  Query.
	 * @return  string
	 */
	public function maybe_exclude_restricted_search_results_where( $where, $query ) {

		global $wpdb;

		// Bail if no Posts need to be excluded.
		$excluded_post_ids = $query->get( 'convertkit_restrict_content_excluded_post_ids' );
		if ( empty( $excluded_post_ids ) ) {
			return $where;
		}

		return $where . ' AND ' . $wpdb->posts . '.ID NOT IN (' . implode( ',', array_map( 'absint', $excluded_post_ids ) ) . ')';

	}

	/**
	 * Determines if all search terms match the content of a restricted Post that the visitor can see:
	 * its title, excerpt and content preview.
	 *
	 * @since   3.5.1
	 *
	 * @param   WP_Post $post       Post.
	 * @param   string  $search     Search string.
	 * @return  bool
	 */
	private function search_terms_match_visible_content( $post, $search ) {

		// Build the content the visitor can see, using the same preview that's displayed to visitors.
		$visible_content = wp_strip_all_tags( $post->post_title . ' ' . $post->post_excerpt . ' ' . $this->get_search_content_preview( $post ) );

		// Split the search into terms, removing quotes, as WordPress does.
		preg_match_all( '/".*?("|$)|((?<=[\t ",+])|^)[^\t ",+]+/', $search, $matches );
		foreach ( $matches[0] as $search_term ) {
			if ( stripos( $visible_content, trim( $search_term, "\"' \n\r" ) ) === false ) {
				return false;
			}
		}

		return true;

	}

	/**
	 * Returns the content preview displayed to visitors who can't view the given restricted Post,
	 * matching get_content_preview(), so search results can't reveal any other restricted content.
	 *
	 * The Post's content isn't rendered, as this runs before the search query.
	 *
	 * @since   3.5.3
	 *
	 * @param   WP_Post $post   Post.
	 * @return  string
	 */
	private function get_search_content_preview( $post ) {

		// Only the first page of a paginated Post is previewed.
		$content           = explode( '<!--nextpage-->', $post->post_content )[0];
		$content_breakdown = get_extended( $content );

		if ( ! empty( $content_breakdown['extended'] ) ) {
			// The content before the Read More tag is the preview, unless the teaser is hidden.
			$preview = ( strpos( $content, '<!--noteaser-->' ) !== false ) ? '' : $content_breakdown['main'];
		} elseif ( has_excerpt( $post ) ) {
			// The manual excerpt is the preview, which is already included in the visible content.
			$preview = '';
		} else {
			// The excerpt WordPress generates from the content is the preview, built as wp_trim_excerpt() does.
			$preview = excerpt_remove_blocks( strip_shortcodes( $content ) );
			if ( function_exists( 'excerpt_remove_footnotes' ) ) {
				$preview = excerpt_remove_footnotes( $preview );
			}
			$preview = wp_trim_words( $preview, (int) apply_filters( 'excerpt_length', 55 ), '' );
		}

		/**
		 * Define the output for the content preview when the visitor is not
		 * an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $preview    Content preview.
		 * @param   int     $post_id    Post ID.
		 */
		return apply_filters( 'convertkit_output_restrict_content_content_preview', $preview, $post->ID );

	}

	/**
	 * Restricts the content of restricted Posts displayed by the Latest Posts block, which WordPress
	 * displays without the_content filter.
	 *
	 * @since   3.5.3
	 *
	 * @param   array $parsed_block   Block.
	 * @return  array
	 */
	public function maybe_restrict_latest_posts_block( $parsed_block ) {

		// Bail if this isn't a Latest Posts block displaying the content or excerpt of Posts.
		if ( 'core/latest-posts' !== $parsed_block['blockName'] || empty( $parsed_block['attrs']['displayPostContent'] ) ) {
			return $parsed_block;
		}

		// Replace the content of restricted Posts the block queries until the block is rendered.
		$this->latest_posts_previews = array();
		add_action( 'pre_get_posts', array( $this, 'latest_posts_disable_cache' ) );
		add_filter( 'the_posts', array( $this, 'restrict_latest_posts' ) );
		add_filter( 'pre_render_block', array( $this, 'restrict_latest_posts_full_content' ), 10, 3 );
		add_filter( 'render_block', array( $this, 'latest_posts_block_rendered' ), 10, 2 );

		return $parsed_block;

	}

	/**
	 * Disables caching of the Posts queried by the Latest Posts block, as restricted Posts' content
	 * is replaced with the content preview.
	 *
	 * @since   3.5.3
	 *
	 * @param   WP_Query $query  Query.
	 */
	public function latest_posts_disable_cache( $query ) {

		remove_action( 'pre_get_posts', array( $this, 'latest_posts_disable_cache' ) );
		$query->set( 'cache_results', false );

	}

	/**
	 * Replaces the content of restricted Posts queried by the Latest Posts block with the content preview,
	 * if the visitor can't view them.
	 *
	 * @since   3.5.3
	 *
	 * @param   WP_Post[] $posts  Posts.
	 * @return  WP_Post[]
	 */
	public function restrict_latest_posts( $posts ) {

		remove_filter( 'the_posts', array( $this, 'restrict_latest_posts' ) );

		foreach ( $posts as $index => $post ) {
			// Skip Posts the visitor can view.
			if ( $this->can_view_post( $post->ID ) ) {
				continue;
			}

			// Use a copy of the Post, so the content preview isn't used elsewhere.
			$this->latest_posts_previews[ $post->ID ] = $this->get_post_content_preview( $post );
			$posts[ $index ]                          = clone $post;
			$posts[ $index ]->post_content            = $this->latest_posts_previews[ $post->ID ];
		}

		return $posts;

	}

	/**
	 * Outputs the content preview in place of a restricted Post's full content in the Latest Posts block,
	 * as WordPress 7.1 and later fetch the Post's content again to render its blocks.
	 *
	 * @since   3.5.3
	 *
	 * @param   string|null   $pre_render     Block output.
	 * @param   array         $parsed_block   Block.
	 * @param   WP_Block|null $parent_block   Parent block.
	 * @return  string|null
	 */
	public function restrict_latest_posts_full_content( $pre_render, $parsed_block, $parent_block = null ) {

		// Bail if this isn't a top level block of a restricted Post's content.
		$post_id = get_the_ID();
		if ( ! is_null( $parent_block ) || ! isset( $this->latest_posts_previews[ $post_id ] ) ) {
			return $pre_render;
		}

		// Output the content preview in place of the first block, and nothing for the remaining blocks.
		$preview                                 = $this->latest_posts_previews[ $post_id ];
		$this->latest_posts_previews[ $post_id ] = '';
		return $preview;

	}

	/**
	 * Stops restricting Posts queried by the Latest Posts block once it's rendered.
	 *
	 * @since   3.5.3
	 *
	 * @param   string $block_content  Block output.
	 * @param   array  $parsed_block   Block.
	 * @return  string
	 */
	public function latest_posts_block_rendered( $block_content, $parsed_block ) {

		// Bail if this isn't the Latest Posts block.
		if ( 'core/latest-posts' !== $parsed_block['blockName'] ) {
			return $block_content;
		}

		remove_action( 'pre_get_posts', array( $this, 'latest_posts_disable_cache' ) );
		remove_filter( 'the_posts', array( $this, 'restrict_latest_posts' ) );
		remove_filter( 'pre_render_block', array( $this, 'restrict_latest_posts_full_content' ) );
		remove_filter( 'render_block', array( $this, 'latest_posts_block_rendered' ) );
		$this->latest_posts_previews = false;

		return $block_content;

	}

	/**
	 * Returns the content preview displayed to visitors who can't view the given restricted Post,
	 * without using the_content filter.
	 *
	 * @since   3.5.3
	 *
	 * @param   WP_Post $post   Post.
	 * @return  string
	 */
	private function get_post_content_preview( $post ) {

		// Only the first page of a paginated Post is previewed.
		$content           = explode( '<!--nextpage-->', $post->post_content )[0];
		$content_breakdown = get_extended( $content );

		if ( ! empty( $content_breakdown['extended'] ) ) {
			// The content before the Read More tag is the preview, unless the teaser is hidden.
			$preview = ( strpos( $content, '<!--noteaser-->' ) !== false ) ? '' : do_shortcode( has_blocks( $content_breakdown['main'] ) ? do_blocks( $content_breakdown['main'] ) : wpautop( $content_breakdown['main'] ) );
		} else {
			// The excerpt is the preview.
			$preview = $this->get_excerpt( $post->ID );
		}

		/**
		 * Define the output for the content preview when the visitor is not
		 * an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $preview    Content preview.
		 * @param   int     $post_id    Post ID.
		 */
		return apply_filters( 'convertkit_output_restrict_content_content_preview', $preview, $post->ID );

	}

	/**
	 * Determines if the visitor can view the given attachment, based on the Member Content
	 * setting of the Post it's attached to.
	 *
	 * @since   3.5.1
	 *
	 * @param   WP_Post|null $attachment     Attachment.
	 * @return  bool
	 */
	private function can_view_attachment( $attachment ) {

		// Bail if the attachment doesn't exist or isn't attached to a Post.
		if ( ! $attachment || ! $attachment->post_parent ) {
			return true;
		}

		// Bail if the user can edit the Post the attachment is attached to.
		if ( current_user_can( 'edit_post', $attachment->post_parent ) ) {
			return true;
		}

		return $this->can_view_post( $attachment->post_parent );

	}

	/**
	 * Replaces a Post's content in RSS and Atom feeds and archives with the content
	 * preview, if the Post is restricted and the visitor cannot view it.
	 *
	 * @since   3.4.8
	 *
	 * @param   string $content    Post Content.
	 * @return  string
	 */
	public function maybe_restrict_content_preview( $content ) {

		// Bail if the visitor can view the Post.
		if ( $this->can_view_post( get_the_ID() ) ) {
			return $content;
		}

		/**
		 * Define the output for the content preview when the visitor is not
		 * an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $content_preview    Content preview.
		 * @param   int     $post_id            Post ID.
		 */
		return apply_filters( 'convertkit_output_restrict_content_content_preview', $this->get_content_preview( $content ), get_the_ID() );

	}

	/**
	 * Replaces a Post's generated excerpt in RSS and Atom feeds with one built from the
	 * content preview, if the Post is restricted and the visitor cannot view it.
	 *
	 * Feeds generate the excerpt from the full content, which would include restricted
	 * content after a Read More tag.
	 *
	 * @since   3.4.8
	 *
	 * @param   string $excerpt    Post Excerpt.
	 * @return  string
	 */
	public function maybe_restrict_feed_excerpt( $excerpt ) {

		// Bail if the Post has a manually defined excerpt.
		if ( has_excerpt() ) {
			return $excerpt;
		}

		// Bail if the visitor can view the Post.
		if ( $this->can_view_post( get_the_ID() ) ) {
			return $excerpt;
		}

		// Build the excerpt from the content preview.
		return $this->get_excerpt_from_content_preview( $this->maybe_restrict_content_preview( apply_filters( 'the_content', get_the_content() ) ) );

	}

	/**
	 * Removes a Post's enclosures (audio and video file URLs) from RSS and Atom feeds,
	 * if the Post is restricted and the visitor cannot view it.
	 *
	 * @since   3.5.5
	 *
	 * @param   string $html   Enclosure HTML.
	 * @return  string
	 */
	public function maybe_restrict_feed_enclosure( $html ) {

		// Bail if the visitor can view the Post.
		if ( $this->can_view_post( get_the_ID() ) ) {
			return $html;
		}

		return '';

	}

	/**
	 * Builds an excerpt from the given content preview, using the same length and more text as WordPress.
	 *
	 * @since   3.5.1
	 *
	 * @param   string $content_preview    Content preview.
	 * @return  string
	 */
	private function get_excerpt_from_content_preview( $content_preview ) {

		return wp_trim_words(
			$content_preview,
			apply_filters( 'excerpt_length', 55 ),
			apply_filters( 'excerpt_more', ' [&hellip;]' )
		);

	}

	/**
	 * Displays (or hides) content on a singular Page, Post or Custom Post Type's Content,
	 * depending on whether the visitor is an authenticated ConvertKit subscriber and has
	 * subscribed to the ConvertKit Product or Tag.
	 *
	 * @since   2.1.0
	 *
	 * @param   string $content    Post Content.
	 * @return  string              Post Content with content restricted/not restricted
	 */
	public function maybe_restrict_content( $content ) {

		// Bail if rendering the Latest Posts block, as restricted Posts' content is already the content preview.
		if ( false !== $this->latest_posts_previews ) {
			return $content;
		}

		// Restrict content in archives, such as the blog, categories and search results.
		// Feeds are handled by maybe_restrict_content_preview().
		if ( ! is_singular() && ! is_feed() ) {
			return $this->maybe_restrict_archive_content( $content );
		}

		// Bail if the Restrict Content setting is not enabled on this Page.
		if ( ! $this->is_restricted_content() ) {
			return $content;
		}

		// Show the full Post Content if the visitor can view it.
		if ( $this->can_view_post( $this->post_id ) ) {
			return $content;
		}

		return $this->restrict_content( $content );

	}

	/**
	 * Replaces a Post's content in archives, such as the blog, categories and search results,
	 * with the content preview, if the Post is restricted and the visitor cannot view it.
	 *
	 * @since   3.4.8
	 *
	 * @param   string $content    Post Content.
	 * @return  string
	 */
	private function maybe_restrict_archive_content( $content ) {

		global $more;

		// Bail if no Post is being output.
		$post = get_post();
		if ( ! $post ) {
			return $content;
		}

		// Bail if WordPress is only outputting the content before the Read More tag.
		// WordPress only splits on a Read More tag on the first page of a paginated Post.
		if ( ! $more && strpos( explode( '<!--nextpage-->', $post->post_content )[0], '<!--more' ) !== false ) {
			return $content;
		}

		return $this->maybe_restrict_content_preview( $content );

	}

	/**
	 * Determines if the visitor can view the given Post, based on its Member Content setting.
	 *
	 * Also used by integrations, such as WooCommerce, to hide elements that aren't output
	 * through the Post's content.
	 *
	 * @since   3.4.7
	 *
	 * @param   int $post_id    Post ID.
	 * @return  bool
	 */
	public function can_view_post( $post_id ) {

		// Bail if the Restrict Content setting is not enabled on this Post.
		$this->post_id       = $post_id;
		$this->post_settings = new ConvertKit_Post( $this->post_id );
		if ( ! $this->post_settings->restrict_content_enabled() ) {
			return true;
		}

		// Bail if the Post is being edited in a frontend Page Builder / Editor by a logged
		// in WordPress user who has the capability to edit the Post.
		// This ensures the User can view all content to edit it, instead of seeing the Restrict Content
		// view.
		if ( current_user_can( 'edit_post', $this->post_id ) && WP_ConvertKit()->is_admin_or_frontend_editor() ) {
			return true;
		}

		// Get resource type (Product or Tag) that the visitor must be subscribed against to access this content.
		$this->resource_type = $this->get_resource_type();

		// Bail if the Resource Type is false.
		if ( ! $this->resource_type ) {
			return true;
		}

		// Get resource ID (Product ID or Tag ID) that the visitor must be subscribed against to access this content.
		$this->resource_id = $this->get_resource_id();

		// Bail if the Resource ID is false, as this means no restrict content setting has been defined for this Post.
		if ( ! $this->resource_id ) {
			return true;
		}

		// Bail if the request is from a crawler.
		if ( $this->restrict_content_settings->permit_crawlers() && $this->is_crawler() ) {
			return true;
		}

		// The visitor cannot view the content if the Plugin isn't connected to Kit e.g. the access token was revoked,
		// as we can't determine whether they have access.
		if ( ! $this->settings->has_access_and_refresh_token() ) {
			return false;
		}

		// Bail if the resource no longer exists in Kit e.g. a Tag or Product has been deleted,
		// but the Post still references it under the 'Member Content' setting.
		if ( ! $this->resource_exists() ) {
			return true;
		}

		// The visitor cannot view the content if this request is after they entered their email address,
		// which means we're going through the authentication flow.
		if ( $this->in_authentication_flow() ) {
			return false;
		}

		// Get the subscriber ID, either from the request or an existing cookie.
		$subscriber_id = $this->get_subscriber_id_from_request();

		// If no subscriber ID exists, the visitor cannot view the content.
		if ( ! $subscriber_id ) {
			return false;
		}

		// If the subscriber is subscribed to the resource, they can view the content.
		if ( $this->subscriber_has_access( $subscriber_id ) ) {
			return true;
		}

		// Show an error before the call to action, to tell the subscriber why they still cannot
		// view the content.
		$this->error = new WP_Error(
			'convertkit_restrict_content_subscriber_no_access',
			esc_html( $this->get_no_access_text() )
		);

		return false;

	}

	/**
	 * Returns the message to show a subscriber who doesn't have access to the Post's resource.
	 *
	 * @since   3.4.7
	 *
	 * @return  string
	 */
	private function get_no_access_text() {

		switch ( $this->resource_type ) {
			case 'form':
				return $this->restrict_content_settings->get_by_key( 'no_access_text_form' );

			case 'tag':
				return $this->restrict_content_settings->get_by_key( 'no_access_text_tag' );

			case 'product':
			default:
				return $this->restrict_content_settings->get_by_key( 'no_access_text' );
		}

	}

	/**
	 * Changes how WordPress' get_adjacent_post() function queries Pages, to determine what
	 * the previous Page link is when using the Previous navigation block on a Page that
	 * has the Restrict Content setting defined.
	 *
	 * By default, get_adjacent_post() will query by post_date, which we change to menu_order.
	 *
	 * @since   2.1.0
	 *
	 * @param   string  $where          The `WHERE` clause in the SQL.
	 * @param   bool    $in_same_term   Whether post should be in a same taxonomy term.
	 * @param   array   $excluded_terms Array of excluded term IDs.
	 * @param   string  $taxonomy       Taxonomy. Used to identify the term used when `$in_same_term` is true.
	 * @param   WP_Post $post           WP_Post object.
	 * @return  string                  Modified `WHERE` clause
	 */
	public function maybe_change_previous_post_where_clause( $where, $in_same_term, $excluded_terms, $taxonomy, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		// Bail if the Restrict Content setting is not enabled on this Page.
		if ( ! $this->is_restricted_content() ) {
			return $where;
		}

		// Bail if the Page doesn't match the current Page being viewed, or has no parent Page.
		if ( ! $this->has_parent_page( $post ) ) {
			return $where;
		}

		// Build replacement where statement.
		$new_where = 'p.post_parent = ' . $post->post_parent . ' AND p.menu_order < ' . $post->menu_order;

		// Replace existing where statement with new statement.
		$where = 'WHERE ' . $new_where . ' ' . substr( $where, strpos( $where, 'AND p.post_type = \'' . $post->post_type . '\' ' ) );

		// Return.
		return $where;

	}

	/**
	 * Changes how WordPress' get_adjacent_post() function queries Pages, to determine what
	 * the next Page link is when using the Previous navigation block on a Page that
	 * has the Restrict Content setting defined.
	 *
	 * By default, get_adjacent_post() will query by post_date, which we change to menu_order.
	 *
	 * @since   2.1.0
	 *
	 * @param   string  $where          The `WHERE` clause in the SQL.
	 * @param   bool    $in_same_term   Whether post should be in a same taxonomy term.
	 * @param   array   $excluded_terms Array of excluded term IDs.
	 * @param   string  $taxonomy       Taxonomy. Used to identify the term used when `$in_same_term` is true.
	 * @param   WP_Post $post           WP_Post object.
	 * @return  string                  Modified `WHERE` clause
	 */
	public function maybe_change_next_post_where_clause( $where, $in_same_term, $excluded_terms, $taxonomy, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		// Bail if the Restrict Content setting is not enabled on this Page.
		if ( ! $this->is_restricted_content() ) {
			return $where;
		}

		// Bail if the Page doesn't match the current Page being viewed, or has no parent Page.
		if ( ! $this->has_parent_page( $post ) ) {
			return $where;
		}

		// Build replacement where statement.
		$new_where = 'p.post_parent = ' . $post->post_parent . ' AND p.menu_order > ' . $post->menu_order;

		// Replace existing where statement with new statement.
		$where = 'WHERE ' . $new_where . ' ' . substr( $where, strpos( $where, 'AND p.post_type = \'' . $post->post_type . '\' ' ) );

		// Return.
		return $where;

	}

	/**
	 * Changes how WordPress' get_adjacent_post() function orders Pages, to determine what
	 * the next and previous Page links are when using Previous / Next navigation blocks
	 * on a Page that has the Restrict Content setting defined.
	 *
	 * By default, get_adjacent_post() will sort by Post Date, which we change to Page Order
	 * (called menu_order in WordPress).
	 *
	 * @since   2.1.0
	 *
	 * @param   string  $order_by   SQL ORDER BY statement.
	 * @param   WP_Post $post       WordPress Post.
	 * @param   string  $order      Order.
	 * @return  string              Modified SQL ORDER BY statement.
	 */
	public function maybe_change_previous_next_post_order_by_clause( $order_by, $post, $order ) {

		// Bail if the Restrict Content setting is not enabled on this Page.
		if ( ! $this->is_restricted_content() ) {
			return $order_by;
		}

		// Bail if the Page doesn't match the current Page being viewed, or has no parent Page.
		if ( ! $this->has_parent_page( $post ) ) {
			return $order_by;
		}

		// Order by Page order (menu_order), highest to lowest, instead of post_date.
		return 'ORDER BY p.menu_order ' . $order . ' LIMIT 1';

	}

	/**
	 * Stores the given subscriber ID in the ck_subscriber_id cookie.
	 *
	 * @since   2.3.7
	 *
	 * @param   string|int $subscriber_id  Subscriber ID (int if restrict by tag, signed subscriber id string if restrict by product).
	 */
	private function store_subscriber_id_in_cookie( $subscriber_id ) {

		// Store subscriber ID in cookie.
		// We don't need to use validate_and_store_subscriber_id() as we just validated the subscriber via authentication above.
		$subscriber = new ConvertKit_Subscriber();
		$subscriber->set( $subscriber_id );

	}

	/**
	 * Redirects to the current URL, removing any query parameters (such as tokens), and appending
	 * a ck-cache-bust query parameter to beat caching plugins.
	 *
	 * @since   2.3.7
	 *
	 * @param   int $post_id      Post ID.
	 */
	private function redirect( $post_id ) {

		// Redirect to the Post, appending a query parameter to the URL to prevent caching plugins and
		// aggressive cache hosting configurations from serving a cached page, which would
		// result in maybe_restrict_content() not showing an error message or permitting
		// access to the content.
		wp_safe_redirect( $this->get_url( $post_id, true ) );
		exit;

	}

	/**
	 * Returns the URL for the current request, excluding any query parameters.
	 *
	 * @since   2.1.0
	 *
	 * @param   int  $post_id        Post ID.
	 * @param   bool $cache_bust     Include `ck-cache-bust` parameter in URL.
	 * @return  string                 URL.
	 */
	public function get_url( $post_id, $cache_bust = false ) {

		// Get URL of Post, falling back to the home URL if the Post isn't public, so the
		// permalink of a draft, pending, scheduled or private Post isn't disclosed.
		$url = $this->is_post_public( $post_id ) ? get_permalink( $post_id ) : home_url( '/' );

		// If no cache busting required, return the URL now.
		if ( ! $cache_bust ) {
			return $url;
		}

		// Append a query parameter to the URL to prevent caching plugins and
		// aggressive cache hosting configurations from serving a cached page, which would
		// result in maybe_restrict_content() not showing an error message or permitting
		// access to the content.
		return add_query_arg(
			array(
				'ck-cache-bust' => microtime(),
			),
			$url
		);

	}

	/**
	 * Determines if the given Post is published and its Post Type is publicly viewable.
	 *
	 * @since   3.5.5
	 *
	 * @param   int $post_id    Post ID.
	 * @return  bool
	 */
	private function is_post_public( $post_id ) {

		// Don't use get_post() with no Post ID, as it returns the global Post.
		$post = absint( $post_id ) ? get_post( absint( $post_id ) ) : null;

		// Bail if the Post doesn't exist.
		if ( ! $post ) {
			return false;
		}

		return $post->post_status === 'publish' && is_post_type_viewable( $post->post_type );

	}

	/**
	 * Determines if the request is for a WordPress Page that has the Restrict Content
	 * setting defined.
	 *
	 * @since   2.1.0
	 *
	 * @return  bool
	 */
	private function is_restricted_content() {

		// Bail if not a singular Post Type.
		if ( ! is_singular() ) {
			return false;
		}

		// Get Post ID.
		$this->post_id = get_the_ID();

		// Initialize Settings and Post Setting classes.
		$this->post_settings = new ConvertKit_Post( $this->post_id );

		// Return whether the Post's settings are set to restrict content.
		return $this->post_settings->restrict_content_enabled();

	}

	/**
	 * Determines if the user entered a valid email address, and need to be prompted
	 * to enter a code sent to their email address.
	 *
	 * @since   2.1.0
	 *
	 * @return  bool
	 */
	private function in_authentication_flow() {

		return ( $this->token !== false );

	}

	/**
	 * Checks if the given WordPress Page matches the Page ID viewed, and has a parent.
	 *
	 * @since   2.1.0
	 *
	 * @param   WP_Post $post   WordPress Post.
	 * @return  bool                Has parent page
	 */
	private function has_parent_page( $post ) {

		// Bail if the Page doesn't match the current Page being viewed.
		// This prevents us accidentally interfering with other previous / next link queries, which shouldn't happen
		// as we check if we're viewing a restricted content page above.
		if ( $post->ID !== $this->post_id ) {
			return false;
		}

		// Bail if the Page doesn't have a parent Page.
		// We don't want to modify the default sort behaviour in this instance.
		if ( $post->post_parent === 0 ) {
			return false;
		}

		return true;

	}

	/**
	 * Get the Post's Restricted Content resource type.
	 *
	 * @since   2.1.0
	 *
	 * @return  bool|string     Resource Type (product).
	 */
	private function get_resource_type() {

		// Initialize Post Setting classes.
		$this->post_settings = new ConvertKit_Post( $this->post_id );

		// Get resource type.
		$resource_type = $this->post_settings->get_restrict_content_type();

		/**
		 * Define the ConvertKit Resource Type that the visitor must be subscribed against
		 * to access this content, overriding the Post setting.
		 *
		 * Return false or an empty string to not restrict content.
		 *
		 * @since   2.1.0
		 *
		 * @param   string $resource_type   Resource Type (product)
		 * @param   int    $post_id         Post ID
		 */
		$resource_type = apply_filters( 'convertkit_output_restrict_content_get_resource_type', $resource_type, $this->post_id );

		// If resource type is blank, set it to false.
		if ( empty( $resource_type ) ) {
			$resource_type = false;
		}

		// Return.
		return $resource_type;

	}

	/**
	 * Get the Post's Restricted Content resource ID.
	 *
	 * @since   2.1.0
	 *
	 * @return  int             Resource ID (product ID).
	 */
	private function get_resource_id() {

		// Initialize Post Setting classes.
		$this->post_settings = new ConvertKit_Post( $this->post_id );

		// Get resource ID.
		$resource_id = $this->post_settings->get_restrict_content_id();

		/**
		 * Define the ConvertKit Resource ID that the visitor must be subscribed against
		 * to access this content, overriding the Post setting.
		 *
		 * Return 0 to not restrict content.
		 *
		 * @since   2.1.0
		 *
		 * @param   int    $resource_id     Resource ID
		 * @param   int    $post_id         Post ID
		 */
		$resource_id = apply_filters( 'convertkit_output_restrict_content_get_resource_id', $resource_id, $this->post_id );

		// Return.
		return $resource_id;

	}

	/**
	 * Queries the API to confirm whether the resource exists.
	 *
	 * @since   2.3.3
	 *
	 * @return  bool
	 */
	private function resource_exists() {

		switch ( $this->resource_type ) {
			case 'product':
				$resources = new ConvertKit_Resource_Products( 'restrict_content' );
				break;

			case 'form':
				$resources = new ConvertKit_Resource_Forms( 'restrict_content' );
				break;

			case 'tag':
				$resources = new ConvertKit_Resource_Tags( 'restrict_content' );
				break;

			default:
				return false;
		}

		// Assume the resource exists if resources couldn't be fetched from Kit e.g. an API error,
		// so content remains restricted instead of being displayed to everyone.
		if ( ! is_array( $resources->resources ) ) {
			return true;
		}

		// Return whether the resource exists in Kit.
		return (bool) $resources->get_by_id( $this->resource_id );

	}

	/**
	 * Determines if the given subscriber has an active subscription to
	 * the given resource and its ID.
	 *
	 * @since   2.1.0
	 *
	 * @param   string|int $subscriber_id  Signed Subscriber ID or Subscriber ID.
	 * @return  bool                        Can view restricted content
	 */
	private function subscriber_has_access( $subscriber_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		switch ( $this->resource_type ) {
			case 'product':
				return $this->subscriber_has_access_to_product_by_signed_subscriber_id( $subscriber_id, absint( $this->resource_id ) );

			case 'form':
				return $this->subscriber_has_access_to_form_by_signed_subscriber_id( $subscriber_id, absint( $this->resource_id ) );

			case 'tag':
				return $this->subscriber_has_access_to_tag_by_signed_subscriber_id( $subscriber_id, absint( $this->resource_id ) );

		}

		// If here, the subscriber does not have access.
		return false;

	}

	/**
	 * Determines if the given signed subscriber ID has an active subscription to
	 * the given product.
	 *
	 * @since   2.7.1
	 *
	 * @param   string $signed_subscriber_id   Signed Subscriber ID.
	 * @param   int    $product_id             Product ID.
	 * @return  bool                            Has access to product
	 */
	private function subscriber_has_access_to_product_by_signed_subscriber_id( $signed_subscriber_id, $product_id ) {

		// Get products that the subscriber has access to.
		$result = $this->get_profile( $signed_subscriber_id );

		// If an error occurred, the subscriber ID is invalid.
		if ( is_wp_error( $result ) ) {
			return false;
		}

		// If no products exist, there's no access.
		if ( ! $result['products'] || ! count( $result['products'] ) ) {
			return false;
		}

		// Return if the subscriber is subscribed to the product or not.
		return in_array( $product_id, $result['products'], true );

	}

	/**
	 * Determines if the given signed subscriber ID has an active subscription to
	 * the given form.
	 *
	 * @since   2.7.3
	 *
	 * @param   string $signed_subscriber_id   Signed Subscriber ID.
	 * @param   int    $form_id                Form ID.
	 * @return  bool                           Has access to form
	 */
	private function subscriber_has_access_to_form_by_signed_subscriber_id( $signed_subscriber_id, $form_id ) {

		// Get products that the subscriber has access to.
		$result = $this->get_profile( $signed_subscriber_id );

		// If an error occurred, the subscriber ID is invalid.
		if ( is_wp_error( $result ) ) {
			return false;
		}

		// If no forms exist, there's no access.
		if ( ! $result['forms'] || ! count( $result['forms'] ) ) {
			return false;
		}

		// Return if the subscriber is subscribed to the form or not.
		return in_array( $form_id, $result['forms'], true );

	}

	/**
	 * Determines if the given signed subscriber ID has an active subscription to
	 * the given tag.
	 *
	 * @since   2.7.1
	 *
	 * @param   string $signed_subscriber_id   Signed Subscriber ID.
	 * @param   int    $tag_id                 Tag ID.
	 * @return  bool                            Has access to tag
	 */
	private function subscriber_has_access_to_tag_by_signed_subscriber_id( $signed_subscriber_id, $tag_id ) {

		// Get products that the subscriber has access to.
		$result = $this->get_profile( $signed_subscriber_id );

		// If an error occurred, the subscriber ID is invalid.
		if ( is_wp_error( $result ) ) {
			return false;
		}

		// If no tags exist, there's no access.
		if ( ! $result['tags'] || ! count( $result['tags'] ) ) {
			return false;
		}

		// Return if the subscriber is subscribed to the tag or not.
		return in_array( $tag_id, $result['tags'], true );

	}

	/**
	 * Returns the subscriber's profile from the API, fetching it once per request.
	 *
	 * @since   3.4.7
	 *
	 * @param   string $signed_subscriber_id   Signed Subscriber ID.
	 * @return  WP_Error|array
	 */
	private function get_profile( $signed_subscriber_id ) {

		if ( ! array_key_exists( $signed_subscriber_id, $this->profiles ) ) {
			$this->profiles[ $signed_subscriber_id ] = $this->api->profile( $signed_subscriber_id );
		}

		return $this->profiles[ $signed_subscriber_id ];

	}

	/**
	 * Gets the subscriber ID from the request (either the cookie or the URL).
	 *
	 * @since   2.1.0
	 *
	 * @return  int|string   Subscriber ID or Signed ID
	 */
	public function get_subscriber_id_from_request() {

		// Use ConvertKit_Subscriber class to fetch and validate the subscriber ID.
		$subscriber    = new ConvertKit_Subscriber();
		$subscriber_id = $subscriber->get_subscriber_id();

		// If an error occurred, the subscriber ID in the request/cookie is not a valid subscriber.
		if ( is_wp_error( $subscriber_id ) ) {
			return 0;
		}

		return $subscriber_id;

	}

	/**
	 * Restrict the given Post Content by showing a preview of the content, and appending
	 * the call to action to subscribe or authenticate.
	 *
	 * @since   2.1.0
	 *
	 * @param   string $content        Post Content.
	 * @return  string                 Post Content preview with call to action
	 */
	private function restrict_content( $content ) {

		// Fetch the content preview.
		$content_preview = $this->get_content_preview( $content );

		/**
		 * Define the output for the content preview when the visitor is not
		 * an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $content_preview    Content preview.
		 * @param   int     $post_id            Post ID.
		 */
		$content_preview = apply_filters( 'convertkit_output_restrict_content_content_preview', $content_preview, $this->post_id );

		// Fetch the call to action.
		$call_to_action = $this->get_call_to_action( $this->post_id );

		/**
		 * Define the output for the call to action, displayed below the content preview,
		 * when the visitor is not an authenticated subscriber.
		 *
		 * @since   2.4.1
		 *
		 * @param   string  $call_to_action     Call to Action.
		 * @param   int     $post_id            Post ID.
		 */
		$call_to_action = apply_filters( 'convertkit_output_restrict_content_call_to_action', $call_to_action, $this->post_id );

		// Fetch container CSS classes.
		$container_css_classes = explode( ' ', $this->restrict_content_settings->get_by_key( 'container_css_classes' ) );

		/**
		 * Define the container CSS classes to wrap the content preview and call to action within.
		 *
		 * @since   3.1.4
		 *
		 * @param   array  $container_css_classes    Container CSS classes.
		 * @param   int    $post_id                  Post ID.
		 */
		$container_css_classes = apply_filters( 'convertkit_output_restrict_content_container_css_classes', $container_css_classes, $this->post_id );

		// Remove empty CSS classes.
		$container_css_classes = array_filter( $container_css_classes );

		// If container CSS classes are set, return the content preview and call to action wrapped in the container.
		if ( count( $container_css_classes ) ) {
			return '<div class="' . trim( implode( ' ', map_deep( $container_css_classes, 'sanitize_html_class' ) ) ) . '">' . $content_preview . $call_to_action . '</div>';
		}

		// Return the content preview and its call to action.
		return $content_preview . $call_to_action;

	}

	/**
	 * Returns a preview of the given content for visitors that don't have access to restricted content.
	 *
	 * The preview is determined by:
	 * - A single <!--more--> tag being placed between WordPress paragraphs when using the Classic Editor.
	 * Content before the tag will be returned as the preview, unless 'noteaser' is enabled.
	 * - A single 'Read More' block being placed between WordPress blocks when using the Gutenberg Editor.
	 * Content before the Read More block will be returned as the preview, unless 'Hide the excerpt
	 * on the full content page' is enabled.
	 *
	 * If no more tag or Read More block is present, returns the Post's excerpt.
	 *
	 * @since   2.1.0
	 *
	 * @param   string $content    Post Content.
	 * @return  string              Post Content Preview.
	 */
	private function get_content_preview( $content ) {

		global $post, $page;

		// Don't display a preview on the second and later pages of a paginated Post, as their content is restricted.
		if ( $page > 1 ) {
			return '';
		}

		// Check if the content contains a <!--more--> tag, which the editor might have placed
		// in the content through WordPress' Classic Editor.
		$content_breakdown = get_extended( $content );

		// If the <!-- more --> tag exists, the 'extended' key will contain the restricted content.
		if ( ! empty( $content_breakdown['extended'] ) ) {
			// Return the preview content.
			return $content_breakdown['main'];
		}

		// Check if the content contains a 'Read More' block, which the editor might have placed
		// in the content through the Gutenberg Editor.
		$block_editor_tag = '<span id="more-' . $post->ID . '"></span>';
		if ( strpos( $content, $block_editor_tag ) !== false ) {
			// Split content into an array by the tag.
			$content_breakdown = explode( $block_editor_tag, $content );

			// Return the content before the tag.
			// If noteaser is enabled, this will correctly be blank.
			return $content_breakdown[0];
		}

		// If here, there is no preview content available. Use the Post's excerpt.
		return $this->get_excerpt( $post->ID );

	}

	/**
	 * Returns the excerpt for the given Post.
	 *
	 * If no excerpt is defined, generates one from the Post's content.
	 *
	 * @since   2.3.7
	 *
	 * @param   int $post_id    Post ID.
	 * @return  string              Post excerpt.
	 */
	private function get_excerpt( $post_id ) {

		// Remove 'the_content' filter, as if the Post contains no defined excerpt, WordPress
		// will invoke the Post's content to build an excerpt, resulting in an infinite loop.
		$filter_removed = remove_filter( 'the_content', array( $this, 'maybe_restrict_content' ) );

		// Remove excerpt lengths set by blocks, such as Latest Posts and Post Excerpt, so the preview is never longer than on the Post.
		$removed_excerpt_lengths = array();
		foreach ( array( 'block_core_latest_posts_get_excerpt_length', 'block_core_post_excerpt_excerpt_length' ) as $callback ) {
			$priority = has_filter( 'excerpt_length', $callback );
			if ( false !== $priority ) {
				remove_filter( 'excerpt_length', $callback, $priority );
				$removed_excerpt_lengths[ $callback ] = $priority;
			}
		}

		// Generate the Post's excerpt.
		$excerpt = get_the_excerpt( $post_id );

		// Restore the excerpt lengths set by blocks.
		foreach ( $removed_excerpt_lengths as $callback => $priority ) {
			add_filter( 'excerpt_length', $callback, $priority );
		}

		// Restore the filter if it was registered e.g. not in a REST API request, so other functions and Plugins aren't affected.
		if ( $filter_removed ) {
			add_filter( 'the_content', array( $this, 'maybe_restrict_content' ) );
		}

		// Return the excerpt.
		return wpautop( $excerpt );

	}

	/**
	 * Returns the HTML output for the call to action for visitors not subscribed to the required
	 * resource type and ID.
	 *
	 * @since   2.1.0
	 *
	 * @param   int $post_id        Post ID.
	 * @return  string                  HTML
	 */
	private function get_call_to_action( $post_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		// Enqueue CSS and JS.
		$this->enqueue_scripts_and_styles();

		// Output code form if this request is after the user entered their email address,
		// which means we're going through the authentication flow.
		if ( $this->in_authentication_flow() ) {
			ob_start();
			include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/code.php';
			return trim( ob_get_clean() );
		}

		// Get resource type and id.
		$resource_type = $this->resource_type;
		$resource_id   = $this->resource_id;

		// This is deliberately a switch statement, because we will likely add in support
		// for restrict by tag and form later.
		switch ( $resource_type ) {
			case 'product':
				// Get header and text from settings for Products.
				$heading = $this->restrict_content_settings->get_by_key( 'subscribe_heading' );
				$text    = $this->restrict_content_settings->get_by_key( 'subscribe_text' );

				// Output product restricted message and email form.
				$products = new ConvertKit_Resource_Products( 'restrict_content' );

				// Get commerce.js URL and enqueue.
				$url = $products->get_commerce_js_url();
				if ( $url ) {
					wp_enqueue_script( 'convertkit-commerce', $url, array(), CONVERTKIT_PLUGIN_VERSION, true );
				}

				// If scripts are enabled, output the email login form in a modal, which will be displayed
				// when the 'log in' link is clicked.
				if ( ! $this->settings->scripts_disabled() ) {
					$this->output_login_modal( $post_id, $resource_id, $resource_type );
				}

				// Get the Product button, if Products could be fetched from Kit.
				$button = '';
				if ( $products->exist() ) {
					$button = $products->get_html(
						$resource_id,
						$this->restrict_content_settings->get_by_key( 'subscribe_button_label' ),
						array(
							'css_classes' => array( 'wp-block-button__link', 'wp-element-button' ),
						)
					);
				}

				// Don't output the Product button if it couldn't be generated e.g. the Product doesn't exist.
				if ( is_wp_error( $button ) ) {
					$button = '';
				}

				// Output.
				ob_start();
				include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/product.php';
				return trim( ob_get_clean() );

			case 'form':
				// Display the Form.
				$forms = new ConvertKit_Resource_Forms( 'restrict_content' );
				$form  = $forms->get_html( $resource_id, $post_id );

				// Don't output the Form if it couldn't be generated e.g. Forms couldn't be fetched from Kit.
				if ( is_wp_error( $form ) ) {
					$form = '';
				}

				// If scripts are enabled, output the email login form in a modal, which will be displayed
				// when the 'log in' link is clicked.
				if ( ! $this->settings->scripts_disabled() ) {
					$this->output_login_modal( $post_id, $resource_id, $resource_type );
				}

				// Output.
				ob_start();
				include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/form.php';
				return trim( ob_get_clean() );

			case 'tag':
				// Get header and text from settings for Tags.
				$heading = $this->restrict_content_settings->get_by_key( 'subscribe_heading_tag' );
				$text    = $this->restrict_content_settings->get_by_key( 'subscribe_text_tag' );

				// If scripts are enabled, output the email login form in a modal, which will be displayed
				// when the 'log in' link is clicked.
				if ( ! $this->settings->scripts_disabled() ) {
					$this->output_login_modal( $post_id, $resource_id, $resource_type );
				}

				// Output.
				ob_start();
				include CONVERTKIT_PLUGIN_PATH . '/views/frontend/restrict-content/tag.php';
				return trim( ob_get_clean() );

			default:
				return '';

		}

	}

	/**
	 * Whether this request is from a search engine crawler.
	 *
	 * @since   2.4.2
	 *
	 * @return  bool
	 */
	private function is_crawler() {

		// Define permitted user agent crawlers and their IP addresses.
		$permitted_user_agent_ip_ranges = array(
			// Google.
			// https://developers.google.com/static/search/apis/ipranges/googlebot.json.
			'Googlebot'     => array(
				'192.178.5.0/27',
				'34.100.182.96/28',
				'34.101.50.144/28',
				'34.118.254.0/28',
				'34.118.66.0/28',
				'34.126.178.96/28',
				'34.146.150.144/28',
				'34.147.110.144/28',
				'34.151.74.144/28',
				'34.152.50.64/28',
				'34.154.114.144/28',
				'34.155.98.32/28',
				'34.165.18.176/28',
				'34.175.160.64/28',
				'34.176.130.16/28',
				'34.22.85.0/27',
				'34.64.82.64/28',
				'34.65.242.112/28',
				'34.80.50.80/28',
				'34.88.194.0/28',
				'34.89.10.80/28',
				'34.89.198.80/28',
				'34.96.162.48/28',
				'35.247.243.240/28',
				'66.249.64.0/27',
				'66.249.64.128/27',
				'66.249.64.160/27',
				'66.249.64.192/27',
				'66.249.64.224/27',
				'66.249.64.32/27',
				'66.249.64.64/27',
				'66.249.64.96/27',
				'66.249.65.0/27',
				'66.249.65.160/27',
				'66.249.65.192/27',
				'66.249.65.224/27',
				'66.249.65.32/27',
				'66.249.65.64/27',
				'66.249.65.96/27',
				'66.249.66.0/27',
				'66.249.66.128/27',
				'66.249.66.160/27',
				'66.249.66.192/27',
				'66.249.66.32/27',
				'66.249.66.64/27',
				'66.249.66.96/27',
				'66.249.68.0/27',
				'66.249.68.32/27',
				'66.249.68.64/27',
				'66.249.69.0/27',
				'66.249.69.128/27',
				'66.249.69.160/27',
				'66.249.69.192/27',
				'66.249.69.224/27',
				'66.249.69.32/27',
				'66.249.69.64/27',
				'66.249.69.96/27',
				'66.249.70.0/27',
				'66.249.70.128/27',
				'66.249.70.160/27',
				'66.249.70.192/27',
				'66.249.70.224/27',
				'66.249.70.32/27',
				'66.249.70.64/27',
				'66.249.70.96/27',
				'66.249.71.0/27',
				'66.249.71.128/27',
				'66.249.71.160/27',
				'66.249.71.192/27',
				'66.249.71.224/27',
				'66.249.71.32/27',
				'66.249.71.64/27',
				'66.249.71.96/27',
				'66.249.72.0/27',
				'66.249.72.128/27',
				'66.249.72.160/27',
				'66.249.72.192/27',
				'66.249.72.224/27',
				'66.249.72.32/27',
				'66.249.72.64/27',
				'66.249.72.96/27',
				'66.249.73.0/27',
				'66.249.73.128/27',
				'66.249.73.160/27',
				'66.249.73.192/27',
				'66.249.73.224/27',
				'66.249.73.32/27',
				'66.249.73.64/27',
				'66.249.73.96/27',
				'66.249.74.0/27',
				'66.249.74.128/27',
				'66.249.74.32/27',
				'66.249.74.64/27',
				'66.249.74.96/27',
				'66.249.75.0/27',
				'66.249.75.128/27',
				'66.249.75.160/27',
				'66.249.75.192/27',
				'66.249.75.224/27',
				'66.249.75.32/27',
				'66.249.75.64/27',
				'66.249.75.96/27',
				'66.249.76.0/27',
				'66.249.76.128/27',
				'66.249.76.160/27',
				'66.249.76.192/27',
				'66.249.76.224/27',
				'66.249.76.32/27',
				'66.249.76.64/27',
				'66.249.76.96/27',
				'66.249.77.0/27',
				'66.249.77.128/27',
				'66.249.77.160/27',
				'66.249.77.192/27',
				'66.249.77.224/27',
				'66.249.77.32/27',
				'66.249.77.64/27',
				'66.249.77.96/27',
				'66.249.78.0/27',
				'66.249.78.32/27',
				'66.249.79.0/27',
				'66.249.79.128/27',
				'66.249.79.160/27',
				'66.249.79.192/27',
				'66.249.79.224/27',
				'66.249.79.32/27',
				'66.249.79.64/27',
				'66.249.79.96/27',
			),

			// Applebot.
			// http://search.developer.apple.com/applebot.json.
			'Applebot'      => array(
				'17.241.208.160/27',
				'17.241.193.160/27',
				'17.241.200.160/27',
				'17.22.237.0/24',
				'17.22.245.0/24',
				'17.22.253.0/24',
				'17.241.75.0/24',
				'17.241.219.0/24',
				'17.241.227.0/24',
				'17.246.15.0/24',
				'17.246.19.0/24',
				'17.246.23.0/24',
			),

			// Bing.
			// https://www.bing.com/toolbox/bingbot.json.
			'Bingbot'       => array(
				'157.55.39.0/24',
				'207.46.13.0/24',
				'40.77.167.0/24',
				'13.66.139.0/24',
				'13.66.144.0/24',
				'52.167.144.0/24',
				'13.67.10.16/28',
				'13.69.66.240/28',
				'13.71.172.224/28',
				'139.217.52.0/28',
				'191.233.204.224/28',
				'20.36.108.32/28',
				'20.43.120.16/28',
				'40.79.131.208/28',
				'40.79.186.176/28',
				'52.231.148.0/28',
				'20.79.107.240/28',
				'51.105.67.0/28',
				'20.125.163.80/28',
				'40.77.188.0/22',
				'65.55.210.0/24',
				'199.30.24.0/23',
				'40.77.202.0/24',
				'40.77.139.0/25',
				'20.74.197.0/28',
				'20.15.133.160/27',
				'40.77.177.0/24',
				'40.77.178.0/23',
			),

			// DuckDuckGo.
			// https://duckduckgo.com/duckduckgo-help-pages/results/duckduckbot.
			'DuckDuckBot'   => array(
				'57.152.72.128/32',
				'51.8.253.152/32',
				'40.80.242.63/32',
				'20.12.141.99/32',
				'20.49.136.28/32',
				'51.116.131.221/32',
				'51.107.40.209/32',
				'20.40.133.240/32',
				'20.50.168.91/32',
				'51.120.48.122/32',
				'20.193.45.113/32',
				'40.76.173.151/32',
				'40.76.163.7/32',
				'20.185.79.47/32',
				'52.142.26.175/32',
				'20.185.79.15/32',
				'52.142.24.149/32',
				'40.76.162.208/32',
				'40.76.163.23/32',
				'40.76.162.191/32',
				'40.76.162.247/32',
				'40.88.21.235/32',
				'20.191.45.212/32',
				'52.146.59.12/32',
				'52.146.59.156/32',
				'52.146.59.154/32',
				'52.146.58.236/32',
				'20.62.224.44/32',
				'51.104.180.53/32',
				'51.104.180.47/32',
				'51.104.180.26/32',
				'51.104.146.225/32',
				'51.104.146.235/32',
				'20.73.202.147/32',
				'20.73.132.240/32',
				'20.71.12.143/32',
				'20.56.197.58/32',
				'20.56.197.63/32',
				'20.43.150.93/32',
				'20.43.150.85/32',
				'20.44.222.1/32',
				'40.89.243.175/32',
				'13.89.106.77/32',
				'52.143.242.6/32',
				'52.143.241.111/32',
				'52.154.60.82/32',
				'20.197.209.11/32',
				'20.197.209.27/32',
				'20.226.133.105/32',
				'191.234.216.4/32',
				'191.234.216.178/32',
				'20.53.92.211/32',
				'20.53.91.2/32',
				'20.207.99.197/32',
				'20.207.97.190/32',
				'40.81.250.205/32',
				'40.64.106.11/32',
				'40.64.105.247/32',
				'20.72.242.93/32',
				'20.99.255.235/32',
				'20.113.3.121/32',
				'52.224.16.221/32',
				'52.224.21.53/32',
				'52.224.20.204/32',
				'52.224.21.19/32',
				'52.224.20.249/32',
				'52.224.20.203/32',
				'52.224.20.190/32',
				'52.224.16.229/32',
				'52.224.21.20/32',
				'52.146.63.80/32',
				'52.224.20.227/32',
				'52.224.20.193/32',
				'52.190.37.160/32',
				'52.224.21.23/32',
				'52.224.20.223/32',
				'52.224.20.181/32',
				'52.224.21.49/32',
				'52.224.21.55/32',
				'52.224.21.61/32',
				'52.224.19.152/32',
				'52.224.20.186/32',
				'52.224.21.27/32',
				'52.224.21.51/32',
				'52.224.20.174/32',
				'52.224.21.4/32',
				'51.104.164.109/32',
				'51.104.167.71/32',
				'51.104.160.177/32',
				'51.104.162.149/32',
				'51.104.167.95/32',
				'51.104.167.54/32',
				'51.104.166.111/32',
				'51.104.167.88/32',
				'51.104.161.32/32',
				'51.104.163.250/32',
				'51.104.164.189/32',
				'51.104.167.19/32',
				'51.104.160.167/32',
				'51.104.167.110/32',
				'20.191.44.119/32',
				'51.104.167.104/32',
				'20.191.44.234/32',
				'51.104.164.215/32',
				'51.104.167.52/32',
				'20.191.44.22/32',
				'51.104.167.87/32',
				'51.104.167.96/32',
				'20.191.44.16/32',
				'51.104.167.61/32',
				'51.104.164.147/32',
				'20.50.48.159/32',
				'40.114.182.172/32',
				'20.50.50.130/32',
				'20.50.50.163/32',
				'20.50.50.46/32',
				'40.114.182.153/32',
				'20.50.50.118/32',
				'20.50.49.55/32',
				'20.50.49.25/32',
				'40.114.183.251/32',
				'20.50.50.123/32',
				'20.50.49.237/32',
				'20.50.48.192/32',
				'20.50.50.134/32',
				'51.138.90.233/32',
				'40.114.183.196/32',
				'20.50.50.146/32',
				'40.114.183.88/32',
				'20.50.50.145/32',
				'20.50.50.121/32',
				'20.50.49.40/32',
				'51.138.90.206/32',
				'40.114.182.45/32',
				'51.138.90.161/32',
				'20.50.49.0/32',
				'40.119.232.215/32',
				'104.43.55.167/32',
				'40.119.232.251/32',
				'40.119.232.50/32',
				'40.119.232.146/32',
				'40.119.232.218/32',
				'104.43.54.127/32',
				'104.43.55.117/32',
				'104.43.55.116/32',
				'104.43.55.166/32',
				'52.154.169.50/32',
				'52.154.171.70/32',
				'52.154.170.229/32',
				'52.154.170.113/32',
				'52.154.171.44/32',
				'52.154.172.2/32',
				'52.143.244.81/32',
				'52.154.171.87/32',
				'52.154.171.250/32',
				'52.154.170.28/32',
				'52.154.170.122/32',
				'52.143.243.117/32',
				'52.143.247.235/32',
				'52.154.171.235/32',
				'52.154.171.196/32',
				'52.154.171.0/32',
				'52.154.170.243/32',
				'52.154.170.26/32',
				'52.154.169.200/32',
				'52.154.170.96/32',
				'52.154.170.88/32',
				'52.154.171.150/32',
				'52.154.171.205/32',
				'52.154.170.117/32',
				'52.154.170.209/32',
				'191.235.202.48/32',
				'191.233.3.202/32',
				'191.235.201.214/32',
				'191.233.3.197/32',
				'191.235.202.38/32',
				'20.53.78.144/32',
				'20.193.24.10/32',
				'20.53.78.236/32',
				'20.53.78.138/32',
				'20.53.78.123/32',
				'20.53.78.106/32',
				'20.193.27.215/32',
				'20.193.25.197/32',
				'20.193.12.126/32',
				'20.193.24.251/32',
				'20.204.242.101/32',
				'20.207.72.113/32',
				'20.204.242.19/32',
				'20.219.45.67/32',
				'20.207.72.11/32',
				'20.219.45.190/32',
				'20.204.243.55/32',
				'20.204.241.148/32',
				'20.207.72.110/32',
				'20.204.240.172/32',
				'20.207.72.21/32',
				'20.204.246.81/32',
				'20.207.107.181/32',
				'20.204.246.254/32',
				'20.219.43.246/32',
				'52.149.25.43/32',
				'52.149.61.51/32',
				'52.149.58.139/32',
				'52.149.60.38/32',
				'52.148.165.38/32',
				'52.143.95.162/32',
				'52.149.56.151/32',
				'52.149.30.45/32',
				'52.149.58.173/32',
				'52.143.95.204/32',
				'52.149.28.83/32',
				'52.149.58.69/32',
				'52.148.161.87/32',
				'52.149.58.27/32',
				'52.149.28.18/32',
				'20.79.226.26/32',
				'20.79.239.66/32',
				'20.79.238.198/32',
				'20.113.14.159/32',
				'20.75.144.152/32',
				'20.43.172.120/32',
				'20.53.134.160/32',
				'20.201.15.208/32',
				'20.93.28.24/32',
				'20.61.34.40/32',
				'52.242.224.168/32',
				'20.80.129.80/32',
				'20.195.108.47/32',
				'4.195.133.120/32',
				'4.228.76.163/32',
				'4.182.131.108/32',
				'4.209.224.56/32',
				'108.141.83.74/32',
				'4.213.46.14/32',
				'172.169.17.165/32',
				'51.8.71.117/32',
				'20.3.1.178/32',
			),

			// OpenAI Search Bot.
			// https://platform.openai.com/docs/bots/overview-of-openai-crawlers.
			// https://openai.com/searchbot.json.
			'OAI-SearchBot' => array(
				'20.42.10.176/28',
				'172.203.190.128/28',
				'104.210.140.128/28',
				'51.8.102.0/24',
				'135.234.64.0/24',
			),

			// Perplexity Search Bot.
			// https://www.perplexity.com/perplexitybot.json.
			'PerplexityBot' => array(
				'107.20.236.150/32',
				'3.224.62.45/32',
				'18.210.92.235/32',
				'3.222.232.239/32',
				'3.211.124.183/32',
				'3.231.139.107/32',
				'18.97.1.228/30',
				'18.97.9.96/29',
			),

			// YandexBot.
			// https://yandex.com/support/webmaster/en/robot-workings/check-yandex-robots.html.
			'YandexBot'     => array(
				'5.45.192.0/18',
				'5.255.192.0/18',
				'37.9.64.0/18',
				'37.140.128.0/18',
				'77.88.0.0/18',
				'84.252.160.0/19',
				'87.250.224.0/19',
				'90.156.176.0/22',
				'93.158.128.0/18',
				'95.108.128.0/17',
				'141.8.128.0/18',
				'178.154.128.0/18',
				'213.180.192.0/19',
				'185.32.187.0/24',
			),

		);

		/**
		 * Define the permitted user agents and their IP address ranges that can bypass
		 * Restrict Content to index content for search engines.
		 *
		 * @since   2.4.2
		 *
		 * @param   array   $permitted  Permitted user agent and IP address ranges.
		 */
		$permitted_user_agent_ip_ranges = apply_filters( 'convertkit_output_restrict_content_is_crawler_permitted_user_agent_ip_ranges', $permitted_user_agent_ip_ranges );

		// Not a crawler if no user agent defined or client IP address defined.
		if ( ! array_key_exists( 'HTTP_USER_AGENT', $_SERVER ) || ! array_key_exists( 'REMOTE_ADDR', $_SERVER ) ) {
			return false;
		}

		// Iterate through permitted crawler IP addresses.
		foreach ( $permitted_user_agent_ip_ranges as $permitted_user_agent => $permitted_ip_addresses ) {
			// Skip this user agent's IP addresses if the client user agent doesn't contain this user agent.
			if ( stripos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), $permitted_user_agent ) === false ) {
				continue;
			}

			// Check IP address.
			foreach ( $permitted_ip_addresses as $permitted_ip_range ) {
				if ( ! $this->ip_in_range( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), $permitted_ip_range ) ) {
					continue;
				}

				// The client user agent and IP address match a known crawler and its IP address.
				// This is a crawler.
				return true;
			}
		}

		// If here, the client IP address isn't from a crawler.
		return false;

	}

	/**
	 * Determines if the given IP address falls within the given CIDR range.
	 *
	 * @since   2.4.2
	 *
	 * @param   string $ip     Client IP Address (e.g. 127.0.0.1).
	 * @param   string $range  IP Address and bits (e.g. 127.0.0.1/27).
	 * @return  bool           Client IP Address matches range.
	 */
	public function ip_in_range( $ip, $range ) {

		// Return false if the IP address isn't valid.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		// Return false if the range doesn't include the CIDR.
		if ( strpos( $range, '/' ) === false ) {
			return false;
		}

		// Get subnet and bits from range.
		list( $subnet, $bits ) = explode( '/', $range );

		// Return false if the CIDR isn't numerical.
		if ( ! is_numeric( $bits ) ) {
			return false;
		}

		// Cast CIDR to integer.
		$bits = (int) $bits;

		// Return false if the CIDR is not wihtin the permitted range.
		if ( $bits < 0 || $bits > 32 ) {
			return false;
		}

		// Convert to long representation.
		$ip     = ip2long( $ip );
		$subnet = ip2long( $subnet );
		$mask   = -1 << ( 32 - $bits );

		// If the supplied subnet wasn't correctly aligned.
		$subnet &= $mask;

		return ( $ip & $mask ) === $subnet;

	}

}

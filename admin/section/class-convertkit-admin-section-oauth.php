<?php
/**
 * ConvertKit Settings OAuth class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Registers OAuth integration that is be accessed at Settings > Kit, when the Plugin
 * has no Access Token specified.
 *
 * @package ConvertKit
 * @author ConvertKit
 */
class ConvertKit_Admin_Section_OAuth extends ConvertKit_Admin_Section_Base {

	/**
	 * Constructor
	 *
	 * @since   2.2.0
	 */
	public function __construct() {

		// Define the class that reads/writes settings.
		$this->settings = new ConvertKit_Settings();

		// Define the settings key.
		$this->settings_key = $this->settings::SETTINGS_NAME;

		$this->name     = 'oauth';
		$this->title    = __( 'OAuth', 'convertkit' );
		$this->tab_text = __( 'OAuth', 'convertkit' );

		// Maybe output notices for this settings screen, and the Intercom messenger.
		if ( $this->on_settings_screen( 'general' ) ) {
			add_action( 'convertkit_settings_base_render_before', array( $this, 'maybe_output_notices' ) );

			// OAuth is a special case, as it'll register as the 'general' screen - so the Intercom
			// call in ConvertKit_Admin_Section_Base's construct won't work.
			add_action( 'admin_footer', array( $this, 'output_intercom' ) );
		}

		parent::__construct();

		$this->maybe_get_and_store_access_token();
		$this->maybe_connect_via_app_server();
	}

	/**
	 * Requests an access token via OAuth, if an authorization code and verifier are included in the request.
	 *
	 * @since   2.2.0
	 */
	private function maybe_get_and_store_access_token() {

		// Bail if we're not on the settings screen.
		if ( ! $this->on_settings_screen( 'general' ) ) {
			return;
		}

		// Bail if no authorization code is included in the request, as this isn't an OAuth callback.
		if ( ! filter_has_var( INPUT_GET, 'code' ) ) {
			return;
		}

		// Bail if the user is not permitted to connect the Plugin to a Kit account.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Redirect with an error if the nonce is missing or invalid.
		$nonce = filter_input( INPUT_GET, 'nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! $nonce || ! wp_verify_nonce( sanitize_key( $nonce ), CONVERTKIT_NONCE_ACTION_OAUTH_CONNECT ) ) {
			wp_safe_redirect(
				convertkit_get_settings_link(
					array(
						'error_description' => __( 'The Kit authorization request could not be verified. Please click Connect again.', 'convertkit' ),
					)
				)
			);
			exit();
		}

		// Sanitize token.
		$authorization_code = filter_input( INPUT_GET, 'code', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// Exchange the authorization code and verifier for an access token.
		$api    = new ConvertKit_API_V4( CONVERTKIT_OAUTH_CLIENT_ID, CONVERTKIT_OAUTH_CLIENT_REDIRECT_URI );
		$result = $api->get_access_token( $authorization_code );

		// Redirect with an error if we could not fetch the access token.
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'              => '_wp_convertkit_settings',
						'error_description' => $result->get_error_message(),
					),
					'options-general.php'
				)
			);
			exit();
		}

		// Store Access Token, Refresh Token and expiry.
		$this->settings->save(
			array(
				'access_token'  => $result['access_token'],
				'refresh_token' => $result['refresh_token'],
				'token_expires' => ( time() + $result['expires_in'] ),
			)
		);

		// Register this site with the Kit App Store app server using the registration token sent with the code.
		$registration_token = filter_has_var( INPUT_GET, 'registration_token' ) ? sanitize_text_field( filter_input( INPUT_GET, 'registration_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) : '';
		convertkit_app_server_register_site( $result['access_token'], $registration_token );

		// Return to the app server to complete the Kit App Store install, which then
		// returns to the Plugin's settings.
		wp_safe_redirect( convertkit_get_app_server()->get_complete_url() );
		exit();

	}

	/**
	 * Begins OAuth if the Kit App Store app server requests it, when the Kit app
	 * was installed from the Kit App Store.
	 *
	 * @since   3.6.0
	 */
	private function maybe_connect_via_app_server() {

		// Bail if we're not on the settings screen.
		if ( ! $this->on_settings_screen( 'general' ) ) {
			return;
		}

		// Bail if the app server didn't request a connection.
		if ( ! filter_has_var( INPUT_GET, 'kit_app_connect' ) ) {
			return;
		}

		// Bail if the user is not permitted to connect the Plugin to a Kit account.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Begin OAuth, which the app server continues with Kit.
		wp_safe_redirect( convertkit_get_oauth_url() );
		exit();

	}

	/**
	 * Outputs the OAuth screen.
	 *
	 * @since   2.2.0
	 */
	public function render() {

		// Determine the OAuth URL to begin the authorization process.
		$oauth_url = convertkit_get_oauth_url();

		/**
		 * Performs actions prior to rendering the settings form.
		 *
		 * @since   2.0.0
		 */
		do_action( 'convertkit_settings_base_render_before' );

		// Output view.
		require_once CONVERTKIT_PLUGIN_PATH . '/views/backend/settings/oauth.php';

		/**
		 * Performs actions after rendering of the settings form.
		 *
		 * @since   2.0.0
		 */
		do_action( 'convertkit_settings_base_render_after' );

	}

	/**
	 * Prints help info for this section
	 *
	 * @since   2.2.0
	 */
	public function print_section_info() {
	}

	/**
	 * Returns the URL for the ConvertKit documentation for this setting section.
	 *
	 * @since   2.2.0
	 *
	 * @return  string  Documentation URL.
	 */
	public function documentation_url() {

		return 'https://help.kit.com/en/articles/2502591-how-to-set-up-the-kit-plugin-on-your-wordpress-website';

	}

}

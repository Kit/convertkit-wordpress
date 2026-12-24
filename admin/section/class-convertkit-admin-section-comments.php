<?php
/**
 * ConvertKit Settings Comments class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Registers Comments Settings that can be edited at Settings > Kit > Comments.
 *
 * @package ConvertKit
 * @author ConvertKit
 */
class ConvertKit_Admin_Section_Comments extends ConvertKit_Admin_Section_Base {

	/**
	 * Constructor.
	 *
	 * @since   3.5.9
	 */
	public function __construct() {

		// Define the class that reads/writes settings.
		$this->settings = new ConvertKit_Settings_Comments();

		// Define the settings key.
		$this->settings_key = $this->settings::SETTINGS_NAME;

		// Define the programmatic name, Title and Tab Text.
		$this->name     = $this->settings->get_name();
		$this->title    = $this->settings->get_title();
		$this->tab_text = __( 'Comments', 'convertkit' );

		// Define settings sections.
		$this->settings_sections = array(
			'general' => array(
				'title'    => $this->title,
				'callback' => array( $this, 'print_section_info' ),
				'wrap'     => true,
			),
		);

		// Enqueue scripts and CSS.
		add_action( 'convertkit_admin_settings_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'convertkit_admin_settings_enqueue_styles', array( $this, 'enqueue_styles' ) );

		parent::__construct();

	}

	/**
	 * Enqueues scripts for the Settings > Comments screen.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $section    Settings section / tab.
	 */
	public function enqueue_scripts( $section ) {

		// Bail if we're not on the comments section.
		if ( $section !== $this->name ) {
			return;
		}

		// Enqueue Select2 JS.
		convertkit_select2_enqueue_scripts();

	}

	/**
	 * Enqueues styles for the Settings > Comments screen.
	 *
	 * @since   3.5.9
	 *
	 * @param   string $section    Settings section / tab.
	 */
	public function enqueue_styles( $section ) {

		// Bail if we're not on the comments section.
		if ( $section !== $this->name ) {
			return;
		}

		// Enqueue Select2 CSS.
		convertkit_select2_enqueue_styles();

	}

	/**
	 * Registers settings fields for this section.
	 *
	 * @since   3.5.9
	 */
	public function register_fields() {

		add_settings_field(
			'subscribe',
			__( 'Subscribe', 'convertkit' ),
			array( $this, 'subscribe_callback' ),
			$this->settings_key,
			$this->name,
			array(
				'label_for'   => 'subscribe',
				'description' => array(
					__( 'Displays a checkbox on the comment form. Commenters who check it are subscribed when their comment is approved.', 'convertkit' ),
					__( 'Choose a form with double opt-in enabled, so commenters confirm their email address before receiving emails.', 'convertkit' ),
					__( 'Can be changed for each Post in the Kit settings when editing the Post.', 'convertkit' ),
				),
			)
		);

		add_settings_field(
			'label',
			__( 'Checkbox Label', 'convertkit' ),
			array( $this, 'label_callback' ),
			$this->settings_key,
			$this->name,
			array(
				'label_for'   => 'label',
				'description' => __( 'The label displayed next to the checkbox.', 'convertkit' ),
			)
		);

		add_settings_field(
			'checked_by_default',
			__( 'Checked by Default', 'convertkit' ),
			array( $this, 'checked_by_default_callback' ),
			$this->settings_key,
			$this->name,
			array(
				'label_for'   => 'checked_by_default',
				'label'       => __( 'Check the checkbox by default.', 'convertkit' ),
				'description' => __( 'Depending on your location, privacy laws may require the checkbox to be unchecked by default.', 'convertkit' ),
			)
		);

	}

	/**
	 * Prints help info for this section.
	 *
	 * @since   3.5.9
	 */
	public function print_section_info() {

		?>
		<p class="description"><?php esc_html_e( 'Defines whether to display a checkbox on the comment form, permitting commenters to subscribe.', 'convertkit' ); ?></p>
		<?php

	}

	/**
	 * Returns the URL for the Kit documentation for this setting section.
	 *
	 * @since   3.5.9
	 *
	 * @return  string  Documentation URL.
	 */
	public function documentation_url() {

		return 'https://help.kit.com/en/articles/2502591-the-convertkit-wordpress-plugin';

	}

	/**
	 * Renders the input for the Subscribe setting.
	 *
	 * @since   3.5.9
	 *
	 * @param   array $args   Setting field arguments.
	 */
	public function subscribe_callback( $args ) {

		echo '<div class="convertkit-select2-container">';
		echo convertkit_get_subscription_dropdown_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$this->settings_key . '[subscribe]',
			$this->settings->subscribe(),
			'subscribe',
			'convertkit-select2',
			'settings'
		);
		echo $this->get_description( $args['description'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

	}

	/**
	 * Renders the input for the Checkbox Label setting.
	 *
	 * @since   3.5.9
	 *
	 * @param   array $args   Setting field arguments.
	 */
	public function label_callback( $args ) {

		$this->output_text_field(
			'label',
			esc_attr( $this->settings->label() ),
			$args['description']
		);

	}

	/**
	 * Renders the input for the Checked by Default setting.
	 *
	 * @since   3.5.9
	 *
	 * @param   array $args   Setting field arguments.
	 */
	public function checked_by_default_callback( $args ) {

		$this->output_checkbox_field(
			'checked_by_default',
			'on',
			$this->settings->checked_by_default(),
			$args['label'],
			$args['description']
		);

	}

	/**
	 * Sanitizes the settings before saving.
	 *
	 * @since   3.5.9
	 *
	 * @param   array $settings   Submitted settings.
	 * @return  array
	 */
	public function sanitize_settings( $settings ) {

		$settings = (array) $settings;

		// Only permit an empty value, 'subscribe', or a form, tag or sequence.
		$subscribe             = isset( $settings['subscribe'] ) ? sanitize_text_field( $settings['subscribe'] ) : '';
		$settings['subscribe'] = ( $subscribe === 'subscribe' || preg_match( '/^(form|tag|sequence):\d+$/', $subscribe ) ) ? $subscribe : '';

		// Fall back to the default label if none is entered.
		$settings['label'] = isset( $settings['label'] ) ? sanitize_text_field( $settings['label'] ) : '';
		if ( $settings['label'] === '' ) {
			unset( $settings['label'] );
		}

		$settings['checked_by_default'] = ( isset( $settings['checked_by_default'] ) && $settings['checked_by_default'] === 'on' ) ? 'on' : '';

		return parent::sanitize_settings( $settings );

	}

}

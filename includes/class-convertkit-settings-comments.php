<?php
/**
 * ConvertKit Comments Settings class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Class to read Comments settings from the options table.
 *
 * @since   3.5.9
 */
class ConvertKit_Settings_Comments {

	/**
	 * Holds the Settings Key that stores Comments settings.
	 *
	 * @var     string
	 */
	const SETTINGS_NAME = '_wp_convertkit_settings_comments';

	/**
	 * Holds the Settings
	 *
	 * @var     array
	 */
	private $settings = array();

	/**
	 * Constructor. Reads settings from options table, falling back to defaults
	 * if no settings exist.
	 *
	 * @since   3.5.9
	 */
	public function __construct() {

		// Get Settings.
		$settings = get_option( self::SETTINGS_NAME );

		// If no Settings exist, fallback to default settings.
		if ( ! $settings ) {
			$this->settings = $this->get_defaults();
		} else {
			$this->settings = array_merge( $this->get_defaults(), $settings );
		}

	}

	/**
	 * Returns Comments settings.
	 *
	 * @since   3.5.9
	 *
	 * @return  array
	 */
	public function get() {

		return $this->settings;

	}

	/**
	 * Returns what commenters who opt in are subscribed to: an empty string (disabled),
	 * 'subscribe', or a form, tag or sequence e.g. form:123.
	 *
	 * @since   3.5.9
	 *
	 * @return  string
	 */
	public function subscribe() {

		return (string) $this->settings['subscribe'];

	}

	/**
	 * Returns the opt in checkbox's label.
	 *
	 * @since   3.5.9
	 *
	 * @return  string
	 */
	public function label() {

		return (string) $this->settings['label'];

	}

	/**
	 * Returns whether the opt in checkbox is checked by default.
	 *
	 * @since   3.5.9
	 *
	 * @return  bool
	 */
	public function checked_by_default() {

		return ( $this->settings['checked_by_default'] === 'on' );

	}

	/**
	 * Returns the programmatic name of this settings group.
	 *
	 * @since   3.5.9
	 *
	 * @return  string
	 */
	public function get_name() {

		return 'comments';

	}

	/**
	 * Returns the title of this settings group.
	 *
	 * @since   3.5.9
	 *
	 * @return  string
	 */
	public function get_title() {

		return __( 'Comments Settings', 'convertkit' );

	}

	/**
	 * The default settings, used when Comments settings haven't been saved.
	 *
	 * @since   3.5.9
	 *
	 * @return  array
	 */
	public function get_defaults() {

		$defaults = array(
			'subscribe'          => '',
			'label'              => __( 'Subscribe to my newsletter', 'convertkit' ),
			'checked_by_default' => '',
		);

		/**
		 * The default settings, used when Comments settings haven't been saved.
		 *
		 * @since   3.5.9
		 *
		 * @param   array   $defaults   Default Settings.
		 */
		$defaults = apply_filters( 'convertkit_settings_comments_get_defaults', $defaults );

		return $defaults;

	}

}

<?php
/**
 * Kit Rate Limit class.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

/**
 * Counts attempts for an identifier (such as an email address or token)
 * within a fixed window, using a transient.
 *
 * @package ConvertKit
 * @author ConvertKit
 */
class ConvertKit_Rate_Limit {

	/**
	 * Holds the transient key.
	 *
	 * @since   3.5.6
	 *
	 * @var     string
	 */
	private $key;

	/**
	 * Holds the maximum number of attempts permitted within the window.
	 *
	 * @since   3.5.6
	 *
	 * @var     int
	 */
	private $limit;

	/**
	 * Holds the window length, in seconds.
	 *
	 * @since   3.5.6
	 *
	 * @var     int
	 */
	private $window;

	/**
	 * Constructor.
	 *
	 * @since   3.5.6
	 *
	 * @param   string $name       Name of the action being limited (e.g. form_builder).
	 * @param   string $identifier Identifier to limit (e.g. an email address or token).
	 * @param   int    $limit      Maximum number of attempts permitted within the window.
	 * @param   int    $window     Window length, in seconds.
	 */
	public function __construct( $name, $identifier, $limit, $window ) {

		$this->key    = 'convertkit_rate_limit_' . $name . '_' . md5( (string) $identifier );
		$this->limit  = absint( $limit );
		$this->window = absint( $window );

	}

	/**
	 * Returns whether the number of attempts within the current window has reached the limit.
	 *
	 * @since   3.5.6
	 *
	 * @return  bool
	 */
	public function exceeded() {

		return $this->attempts() >= $this->limit;

	}

	/**
	 * Returns the number of attempts within the current window.
	 *
	 * @since   3.5.6
	 *
	 * @return  int
	 */
	public function attempts() {

		$attempts = get_transient( $this->key );

		// No attempts if none are stored or the window has expired.
		if ( ! is_array( $attempts ) || $attempts['expires'] <= time() ) {
			return 0;
		}

		return absint( $attempts['count'] );

	}

	/**
	 * Records an attempt, starting a new window if none exists or the previous one has expired.
	 *
	 * @since   3.5.6
	 */
	public function hit() {

		$attempts = get_transient( $this->key );

		// Start a new window if none exists or the previous one has expired.
		if ( ! is_array( $attempts ) || $attempts['expires'] <= time() ) {
			$attempts = array(
				'count'   => 0,
				'expires' => time() + $this->window,
			);
		}

		++$attempts['count'];
		set_transient( $this->key, $attempts, max( 1, $attempts['expires'] - time() ) );

	}

	/**
	 * Clears all attempts.
	 *
	 * @since   3.5.6
	 */
	public function reset() {

		delete_transient( $this->key );

	}

}

<?php
/**
 * Plugin Name: Kit App Server Recorder
 * Description: Records requests and redirects to the Kit App Store app server in options, returning successful responses, for end to end tests to assert against.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

// Record requests to the app server, instead of sending them, as the app server can't reach this test site.
add_filter(
	'pre_http_request',
	function ( $response, $parsed_args, $url ) {

		// Bail if this isn't a request to the app server's API.
		if ( strpos( $url, 'https://wordpress-app.kit.com/api/' ) !== 0 ) {
			return $response;
		}

		$method = isset( $parsed_args['method'] ) ? $parsed_args['method'] : 'GET';
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );

		// Fetch the existing log.
		$log = get_option( 'kit_app_server_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		// Append this request to the log.
		$log[] = array(
			'method'        => $method,
			'path'          => $path,
			'authorization' => isset( $parsed_args['headers']['Authorization'] ) ? $parsed_args['headers']['Authorization'] : '',
			'body'          => is_string( $parsed_args['body'] ) ? json_decode( $parsed_args['body'], true ) : array(),
		);

		update_option( 'kit_app_server_log', $log, false );

		// Return the app server's response for the request.
		switch ( $method . ' ' . $path ) {
			case 'POST /api/sites':
				$body = array( 'site_secret' => 'testAppServerSiteSecret' );
				break;

			case 'DELETE /api/sites':
				$body = array( 'remaining_sites' => (int) get_option( 'kit_app_server_remaining_sites', 0 ) );
				break;

			default:
				$body = array();
				break;
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

// Record redirects to the app server, instead of following them, as the app server can't reach this test site.
add_filter(
	'wp_redirect',
	function ( $location ) {

		// Bail if this isn't a redirect to the app server.
		if ( strpos( (string) $location, 'https://wordpress-app.kit.com/' ) !== 0 ) {
			return $location;
		}

		update_option( 'kit_app_server_redirect', $location, false );

		return false;
	}
);

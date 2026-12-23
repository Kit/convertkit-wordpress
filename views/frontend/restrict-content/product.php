<?php
/**
 * Outputs the restricted content message,
 * and a form for the subscriber to enter their
 * email address if they've already subscribed
 * to the Kit Product.
 *
 * @package ConvertKit
 * @author ConvertKit
 */

?>

<div id="convertkit-restrict-content">
	<?php
	require __DIR__ . '/header.php';

	// Output product button, if specified.
	if ( isset( $button ) ) {
		echo wp_kses( $button, convertkit_kses_allowed_html() );
	}

	// Output a login link or form.
	require __DIR__ . '/login.php';

	// Output notices.
	require __DIR__ . '/notices.php';
	?>
</div>

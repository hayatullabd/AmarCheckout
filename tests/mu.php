<?php
// Only on the test site: mails are written to a file instead of being sent.
add_filter( 'pre_wp_mail', function ( $x, $mail ) {
	file_put_contents( WP_CONTENT_DIR . '/mails.txt', '=== ' . implode( ',', (array) $mail['to'] ) . "\n" . wp_strip_all_tags( $mail['message'] ) . "\n", FILE_APPEND );
	return true;
}, 10, 2 );

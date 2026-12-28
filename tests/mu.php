<?php
// Only on the test site: mails are written to a file instead of being sent.
add_filter( 'pre_wp_mail', function ( $x, $mail ) {
	file_put_contents( WP_CONTENT_DIR . '/mails.txt', '=== ' . implode( ',', (array) $mail['to'] ) . "\n" . wp_strip_all_tags( $mail['message'] ) . "\n", FILE_APPEND );
	return true;
}, 10, 2 );

// Nothing reaches Meta: what the server would send is written to a file. A token with "bad" in it is refused.
add_filter( 'pre_http_request', function ( $x, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://graph.facebook.com/' ) ) {
		return $x;
	}
	$bad = false !== strpos( $args['body']['access_token'], 'bad' );
	foreach ( $bad ? array() : json_decode( $args['body']['data'], true ) as $e ) {
		file_put_contents( WP_CONTENT_DIR . '/meta.txt', wp_json_encode( $e ) . "\n", FILE_APPEND );
	}
	return array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $bad ? 400 : 200, 'message' => '' ), 'body' => $bad ? '{"error":{"message":"Invalid token"}}' : '{"events_received":1}' );
}, 10, 3 );

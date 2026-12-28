<?php
// Front controller for PHP's own web server.
$root = getenv( 'WP_DIR' );
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $path && is_file( $root . $path ) ) {
	return false;
}
if ( 0 === strpos( $path, '/wp-content/' ) || 0 === strpos( $path, '/wp-includes/' ) ) {
	http_response_code( 404 );
	return;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir( $root );
require $root . '/index.php';

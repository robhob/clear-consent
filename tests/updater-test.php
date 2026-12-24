<?php
/** Updates: only a finished release from this repository may be offered. */

$parse = new ReflectionMethod( 'CLRC_Updater', 'parse' );
if ( PHP_VERSION_ID < 80100 ) {
	$parse->setAccessible( true );
}
$read = static function ( $data ) use ( $parse ) {
	return $parse->invoke( null, $data );
};
$url  = 'https://github.com/robhob/clear-consent/releases/download/v9.1.0/clear-consent.zip';
$good = array(
	'tag_name'     => 'v9.1.0',
	'draft'        => false,
	'prerelease'   => false,
	'body'         => 'Notes',
	'published_at' => '2026-01-01T00:00:00Z',
	'assets'       => array( array( 'browser_download_url' => $url ) ),
);
$release = $read( $good );
check( 'a normal release is accepted', is_array( $release ) && '9.1.0' === $release['version'] && $url === $release['package'] );

foreach ( array(
	'nothing'                => null,
	'an error message'       => array( 'message' => 'Not Found' ),
	'a draft'                => array( 'draft' => true ) + $good,
	'a pre-release'          => array( 'prerelease' => true ) + $good,
	'an odd version'         => array( 'tag_name' => 'v9.1.0;x' ) + $good,
	'a version with a break' => array( 'tag_name' => "v9.1.0\n" ) + $good,
	'no zip'                 => array( 'assets' => array() ) + $good,
	'a zip from elsewhere'   => array( 'assets' => array( array( 'browser_download_url' => 'https://evil.test/clear-consent.zip' ) ) ) + $good,
	'a zip from another tag' => array( 'assets' => array( array( 'browser_download_url' => str_replace( 'v9.1.0', 'v1.0.0', $url ) ) ) ) + $good,
) as $name => $data ) {
	check( "update refused: $name", null === $read( $data ) );
}

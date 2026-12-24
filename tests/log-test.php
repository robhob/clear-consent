<?php
/** The consent log endpoint, which anyone can call. */

settings( array( 'policy_version' => 2 ) );
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';

function record( array $change = array() ): array {
	static $n = 0;
	return array_merge(
		array(
			'id'     => sprintf( '11111111-1111-4111-8111-%012d', ++$n ),
			'v'      => 2,
			'action' => 'accept_all',
			'c'      => array( 'preferences' => true, 'statistics' => true, 'marketing' => true ),
			'url'    => '/contact/',
		),
		$change
	);
}
function send( $data ): int {
	$result = CLRC_Log::handle( new WP_REST_Request( $data ) );
	return $result instanceof WP_Error ? $result->data['status'] : $result->status;
}
function fresh(): CLRC_Fake_DB {
	$GLOBALS['clrc_transients'] = array();
	unset( $GLOBALS['clrc_options']['clrc_log_last_error'] );
	$GLOBALS['wpdb'] = new CLRC_Fake_DB();
	return $GLOBALS['wpdb'];
}

$db = fresh();
check( 'a normal choice is saved', 204 === send( record() ) && 1 === count( $db->rows ) && 'accept_all' === $db->rows[0]['action'] );
check( 'no IP address is stored', false === strpos( (string) json_encode( $db->rows ), '192.0.2.1' ) );

$db = fresh();
$id = '22222222-2222-4222-8222-222222222222';
foreach ( array(
	'not an object'      => null,
	'SQL in the ID'      => record( array( 'id' => "' OR 1=1 --" ) ),
	'line break in ID'   => record( array( 'id' => $id . "\n" ) ),
	'unknown action'     => record( array( 'action' => 'x' ) ),
	'choices not a list' => record( array( 'c' => 'x' ) ),
	'choice not boolean' => record( array( 'c' => array( 'marketing' => 'yes' ) ) ),
	'future version'     => record( array( 'v' => 3 ) ),
	'version zero'       => record( array( 'v' => 0 ) ),
	'version as text'    => record( array( 'v' => '2' ) ),
) as $name => $data ) {
	check( "log refuses: $name", 400 === send( $data ) );
}
check( 'refused records leave no trace', array() === $db->rows && ! get_option( 'clrc_log_last_error' ) );

send( record( array( 'url' => 'https://x.test/a/<b>c</b>?q=1#z' ) ) );
send( record( array( 'url' => '/' . str_repeat( 'a', 253 ) . 'éé' ) ) );
send( record( array( 'url' => '=HYPERLINK(1)' ) ) );
check( 'only the path is kept', '/a/c' === $db->rows[0]['url'], $db->rows[0]['url'] );
check( 'long and accented paths fit', strlen( $db->rows[1]['url'] ) <= 255 && 1 === preg_match( '/^[\x20-\x7E]+$/D', $db->rows[1]['url'] ) );
check( 'a path cannot be a spreadsheet formula', '/' === $db->rows[2]['url'][0] );

$db = fresh();
send( record( array( 'c' => array( 'statistics' => true ) ) ) );
check( 'a label that contradicts the choices becomes custom', 'custom' === $db->rows[0]['action'] );

$db   = fresh();
$same = record();
send( $same );
check( 'an exact repeat is not saved twice', 204 === send( $same ) && 1 === count( $db->rows ) );

$db     = fresh();
$minute = gmdate( 'YmdHi' );
$codes  = array();
for ( $i = 0; $i < 45; $i++ ) {
	$codes[] = send( record() );
}
// The limit is per clock minute, so allow for the minute turning mid-test.
$most = gmdate( 'YmdHi' ) === $minute ? 20 : 40;
check( 'one visitor cannot flood the log', in_array( 429, $codes, true ) && count( $db->rows ) <= $most );

$db       = fresh();
$db->fail = true;
check( 'a failed save is reported', 500 === send( record() ) && (int) get_option( 'clrc_log_last_error' ) > 0 );

$db = fresh();
settings( array( 'log_enabled' => 0 ) );
check( 'nothing is saved when the log is off', 204 === send( record( array( 'v' => 1 ) ) ) && array() === $db->rows );
settings( array( 'cat_marketing' => 0 ) );
send( record( array( 'v' => 1 ) ) );
check( 'a category that is not offered is never recorded as allowed', false === json_decode( $db->rows[0]['choices'], true )['marketing'] );
settings();

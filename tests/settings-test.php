<?php
/** Settings: cleaning, export and import. */

settings( array( 'policy_version' => 4, 'policy_url' => 'https://a.test/privacy', 'text_title' => 'Site "A"' ) );

$hostile = CLRC_Settings::sanitize(
	array(
		'_form'          => 1,
		'text_title'     => '<script>alert(1)</script>Hi',
		'color_bg'       => 'red;}',
		'position'       => '"><x',
		'cookie_days'    => 99999,
		'policy_url'     => 'javascript:alert(1)',
		'float_style'    => '"x',
		'text_accept'    => array( 'a' ),
		'policy_version' => 99,
	)
);
check( 'markup is stripped', false === strpos( $hostile['text_title'], '<' ), $hostile['text_title'] );
check( 'bad colour falls back', '#ffffff' === $hostile['color_bg'] );
check( 'bad position falls back', 'bar' === $hostile['position'] );
check( 'bad button style falls back', 'icon' === $hostile['float_style'] );
check( 'lifetime is capped', 395 === $hostile['cookie_days'] );
check( 'unsafe address is dropped', '' === $hostile['policy_url'] );
check( 'array in place of text falls back', 'Accept all' === $hostile['text_accept'] );
check( 'the form cannot change the policy version', 4 === $hostile['policy_version'] );
check( 'unticked boxes are off', 0 === $hostile['enabled'] );
check( 'cleaning twice gives the same result', CLRC_Settings::sanitize( $hostile ) === $hostile );

$partial = CLRC_Settings::sanitize( array( 'policy_version' => 5 ) );
check( 'a partial save keeps everything else', 5 === $partial['policy_version'] && 1 === $partial['enabled'] && 'Site "A"' === $partial['text_title'] );

// The privacy policy address.
foreach ( array(
	'https://a.test/privacy/' => 'https://a.test/privacy/',
	'/privacy/'               => '/privacy/',
	' privacy/ '              => '/privacy/',
	'privacy'                 => '/privacy',
	'legal/privacy.v2/'       => '/legal/privacy.v2/',
	'privacy.html'            => '/privacy.html',
	'?page_id=3'              => '/?page_id=3',
	'www.a.test/privacy/'     => 'http://www.a.test/privacy/',
	'javascript:alert(1)'     => '',
	'JavaScript:alert(1)//.php' => '',
	'data:text/html,x.php'    => '',
	''                        => '',
) as $typed => $saved ) {
	$clean = CLRC_Settings::sanitize( array( 'policy_url' => $typed ) );
	check( "policy address \"$typed\"", $saved === $clean['policy_url'], $clean['policy_url'] );
	check( "policy address \"$typed\" saved again", CLRC_Settings::sanitize( $clean )['policy_url'] === $saved );
}

// The cookie list.
$clean = CLRC_Settings::sanitize( array( 'cookie_list' => "_ga|Statistics|Google|Counts <b>visits</b>|2 years\r\n\r\n | marketing | no name\n_x | typo" ) );
check( 'cookie list is tidied', "_ga | statistics | Google | Counts visits | 2 years\n_x | marketing |  |  | " === $clean['cookie_list'], $clean['cookie_list'] );
check( 'tidying the cookie list twice changes nothing', CLRC_Settings::sanitize( $clean )['cookie_list'] === $clean['cookie_list'] );
check( 'cookie list has a limit', 200 === count( CLRC_Settings::parse_cookies( str_repeat( "a|marketing\n", 500 ) ) ) );
settings( array( 'cookie_days' => 90, 'cat_marketing' => 0, 'cookie_list' => "c|necessary|Us|Keeps|{days} days\n_fbp|marketing" ) );
$cookies = CLRC_Settings::cookies();
check( 'visitors see only offered categories, with the real lifetime', 1 === count( $cookies ) && '90 days' === $cookies[0]['duration'] );
settings( array( 'cookie_list' => '' ) );
check( 'the cookie list can be empty', array() === CLRC_Settings::cookies() );
settings( array( 'policy_version' => 4, 'policy_url' => 'https://a.test/privacy', 'text_title' => 'Site "A"' ) );

$portable = CLRC_Settings::portable();
check( 'export leaves out site-only settings', ! isset( $portable['policy_version'] ) && ! isset( $portable['policy_url'] ) );
check( 'export covers every other setting', count( CLRC_Settings::defaults() ) - 2 === count( $portable ) );

$file = static function ( $settings, $plugin = 'clear-consent', $format = 1 ) {
	return (string) json_encode( array( 'plugin' => $plugin, 'format' => $format, 'settings' => $settings ) );
};
check( 'export can be read back', CLRC_Settings::parse_export( $file( $portable ) ) === $portable );
check( 'import ignores unknown, site-only and nested values', array( 'enabled' => 0 ) === CLRC_Settings::parse_export( $file( array( 'enabled' => 0, 'policy_version' => 9, 'policy_url' => 'x', 'bogus' => 1, 'text_title' => array( 'a' ) ) ) ) );
foreach ( array(
	'not JSON'        => 'hello',
	'another plugin'  => $file( array( 'enabled' => 0 ), 'other' ),
	'another format'  => $file( array( 'enabled' => 0 ), 'clear-consent', 2 ),
	'no settings'     => $file( array() ),
	'settings a word' => $file( 'x' ),
) as $name => $json ) {
	check( "import refused: $name", null === CLRC_Settings::parse_export( $json ) );
}
settings();

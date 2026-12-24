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

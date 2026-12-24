<?php
/**
 * Runs every test. No other software is needed:
 *
 *     php tests/run.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

require __DIR__ . '/bootstrap.php';

// Each file gets its own scope, so their variables cannot collide.
$run = static function () {
	require func_get_arg( 0 );
};

foreach ( glob( __DIR__ . '/*-test.php' ) as $file ) {
	$before = $GLOBALS['clrc_count'];
	$run( $file );
	printf( "%-20s %d checks\n", basename( $file, '-test.php' ), $GLOBALS['clrc_count'] - $before );
}

printf( "\nPHP %s: %d checks, %d failed\n", PHP_VERSION, $GLOBALS['clrc_count'], $GLOBALS['clrc_failed'] );
exit( $GLOBALS['clrc_failed'] ? 1 : 0 );

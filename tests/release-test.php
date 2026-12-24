<?php
/** The version must match everywhere, or updates misbehave. */

$main   = (string) file_get_contents( CLRC_FILE );
$readme = (string) file_get_contents( CLRC_DIR . 'readme.txt' );
preg_match( '/^ \* Version:\s+(\S+)$/m', $main, $header );
preg_match( "/define\( 'CLRC_VERSION', '([^']+)' \)/", $main, $constant );
preg_match( '/^Stable tag: (\S+)$/m', $readme, $stable );
$version = $header[1] ?? '';

check( 'plugin header has a version', 1 === preg_match( '/^\d+\.\d+\.\d+$/D', $version ), $version );
check( 'CLRC_VERSION matches the header', ( $constant[1] ?? '' ) === $version );
check( 'readme stable tag matches the header', ( $stable[1] ?? '' ) === $version );
check( 'changelog has an entry for this version', false !== strpos( $readme, "= $version =" ) );
check( 'Update URI points at the repository the updater uses', false !== strpos( $main, 'https://github.com/' . CLRC_Updater::REPO . "\n" ) );

<?php
/**
 * Just enough of WordPress to load the plugin's classes without a site.
 * Nothing here touches a database or the network.
 */

error_reporting( E_ALL );
set_error_handler(
	static function ( $level, $message, $file, $line ) {
		throw new ErrorException( $message, 0, $level, $file, $line );
	}
);

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'CLRC_DIR', dirname( __DIR__ ) . '/' );
define( 'CLRC_FILE', CLRC_DIR . 'clear-consent.php' );
define( 'CLRC_URL', 'https://site.test/wp-content/plugins/clear-consent/' );
define( 'CLRC_VERSION', '0.0.0' );

$GLOBALS['clrc_options']    = array();
$GLOBALS['clrc_transients'] = array();

function __( $text ) { return $text; }
function esc_html__( $text ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false ); }
function apply_filters( $hook, $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return $value; }
function wp_salt() { return 'salt'; }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function get_option( $key, $default = false ) { return $GLOBALS['clrc_options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['clrc_options'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['clrc_transients'][ $key ] ?? false; }
function set_transient( $key, $value ) { $GLOBALS['clrc_transients'][ $key ] = $value; return true; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function get_site_transient( $key ) { return $GLOBALS['clrc_transients'][ $key ] ?? false; }
function delete_site_transient( $key ) { unset( $GLOBALS['clrc_transients'][ $key ] ); return true; }
function current_user_can( $capability ) { return in_array( $capability, $GLOBALS['clrc_can'] ?? array(), true ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( $text ) ); }
function sanitize_text_field( $text ) { return trim( preg_replace( array( '/%[a-f0-9]{2}/i', '/[\r\n\t ]+/' ), array( '', ' ' ), strip_tags( $text ) ) ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#([a-f0-9]{3}){1,2}$/iD', $color ) ? $color : null; }
function esc_url_raw( $url ) {
	// Like WordPress: something without a scheme is taken for a domain name.
	if ( '' !== $url && false === strpos( $url, ':' ) && ! in_array( $url[0], array( '/', '#', '?' ), true ) ) {
		$url = 'http://' . $url;
	}
	return preg_match( '%^(https?://|[/#?])%i', $url ) ? $url : '';
}

class WP_Error {
	public $code;
	public $data;
	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code = $code;
		$this->data = $data;
	}
}

class WP_REST_Response {
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->status = $status;
	}
}

class WP_REST_Request {
	private $json;
	public function __construct( $json ) {
		$this->json = $json;
	}
	public function get_json_params() {
		return $this->json;
	}
}

/** Keeps inserted rows in memory. */
class CLRC_Fake_DB {
	public $prefix = 'wp_';
	public $rows   = array();
	public $fail   = false;
	private $id    = '';
	public function prepare( $sql, $id ) {
		$this->id = $id;
		return $sql;
	}
	public function get_row() {
		foreach ( array_reverse( $this->rows ) as $row ) {
			if ( $row['consent_id'] === $this->id ) {
				return $row;
			}
		}
		return null;
	}
	public function insert( $table, $row ) {
		if ( $this->fail ) {
			return false;
		}
		$this->rows[] = $row;
		return 1;
	}
}

$GLOBALS['wpdb'] = new CLRC_Fake_DB();

require CLRC_DIR . 'includes/class-clrc-settings.php';
require CLRC_DIR . 'includes/class-clrc-blocker.php';
require CLRC_DIR . 'includes/class-clrc-log.php';
require CLRC_DIR . 'includes/class-clrc-updater.php';

/* ---------- helpers ---------- */

$GLOBALS['clrc_count']  = 0;
$GLOBALS['clrc_failed'] = 0;

function check( string $name, bool $passed, string $got = '' ): void {
	++$GLOBALS['clrc_count'];
	if ( ! $passed ) {
		++$GLOBALS['clrc_failed'];
		echo "FAIL  $name", '' !== $got ? "\n      got: " . substr( $got, 0, 300 ) : '', "\n";
	}
}

/** Use these settings, on top of the defaults, from here on. */
function settings( array $settings = array() ): void {
	$GLOBALS['clrc_options'][ CLRC_Settings::OPTION ] = $settings;
	CLRC_Settings::flush();
}

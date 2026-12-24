<?php
/**
 * Plugin Name:       Clear Consent
 * Description:       Lightweight cookie consent for GDPR and POPIA: opt-in banner, script and embed blocking, Google Consent Mode v2, WP Consent API support and a consent log.
 * Version:           1.4.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clear-consent
 * Update URI:        https://github.com/robhob/clear-consent
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

define( 'CLRC_VERSION', '1.4.0' );
define( 'CLRC_FILE', __FILE__ );
define( 'CLRC_DIR', plugin_dir_path( __FILE__ ) );
define( 'CLRC_URL', plugin_dir_url( __FILE__ ) );

require_once CLRC_DIR . 'includes/class-clrc-settings.php';
require_once CLRC_DIR . 'includes/class-clrc-blocker.php';
require_once CLRC_DIR . 'includes/class-clrc-log.php';
require_once CLRC_DIR . 'includes/class-clrc-frontend.php';
require_once CLRC_DIR . 'includes/class-clrc-admin.php';
require_once CLRC_DIR . 'includes/class-clrc-updater.php';

register_activation_hook( __FILE__, array( 'CLRC_Log', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CLRC_Log', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		CLRC_Log::init();
		CLRC_Blocker::init();
		CLRC_Frontend::init();
		CLRC_Updater::init();
		if ( is_admin() ) {
			CLRC_Admin::init();
		}
	}
);

/**
 * Whether the current request is a normal front-end page view that the
 * banner and blocker should act on. Editors, previews and non-HTML
 * requests are left alone so page builders keep working.
 */
function clrc_is_frontend_request(): bool {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() ) {
		return false;
	}
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
		return false;
	}
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
		return false;
	}
	// Page-builder editing and preview frames. Only for users who can edit
	// content, so nobody else can switch blocking off by adding one of these
	// to the URL.
	if ( current_user_can( 'edit_posts' ) ) {
		$builder_params = array( 'elementor-preview', 'et_fb', 'et_pb_preview', 'fl_builder', 'ct_builder', 'bricks', 'vc_editable', 'tve', 'breakdance', 'breakdance_iframe' );
		foreach ( $builder_params as $param ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET[ $param ] ) ) {
				return false;
			}
		}
	}
	return (bool) apply_filters( 'clrc_is_frontend_request', true );
}

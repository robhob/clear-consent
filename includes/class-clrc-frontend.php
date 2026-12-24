<?php
/**
 * Front-end output: Consent Mode defaults, banner assets, WP Consent API
 * registration and shortcodes.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Frontend {

	public static function init(): void {
		add_shortcode( 'clear_consent_settings', array( __CLASS__, 'shortcode_settings' ) );
		add_shortcode( 'clear_consent_id', array( __CLASS__, 'shortcode_id' ) );

		if ( ! CLRC_Settings::get( 'enabled' ) ) {
			return;
		}

		// WP Consent API: declare this plugin as a consent manager using opt-in.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( CLRC_FILE ), '__return_true' );
		add_filter(
			'wp_get_consent_type',
			static function () {
				return 'optin';
			}
		);

		// Must print before any Google tag, so run ahead of everything else in the head.
		add_action( 'wp_head', array( __CLASS__, 'consent_mode_defaults' ), -9999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 1 );
	}

	/**
	 * Google Consent Mode v2 defaults. Reads the consent cookie in the browser
	 * so returning visitors start with their saved choices, and the HTML stays
	 * identical for everyone (cache safe).
	 */
	public static function consent_mode_defaults(): void {
		if ( ! CLRC_Settings::get( 'consent_mode' ) || ! clrc_is_frontend_request() ) {
			return;
		}
		$version = (int) CLRC_Settings::get( 'policy_version' );

		// A category the site does not offer is always "denied", whatever an
		// old cookie says. Only the boolean true grants anything.
		$enabled = CLRC_Settings::categories();
		$signal  = static function ( string $cat ) use ( $enabled ): string {
			return in_array( $cat, $enabled, true ) ? 'g("' . $cat . '")' : '"denied"';
		};
		$redact  = in_array( 'marketing', $enabled, true ) ? 'k.marketing!==true' : 'true';

		$js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
			. '(function(){var c=null;try{var m=document.cookie.match(/(?:^|; )clrc_consent=([^;]*)/);'
			. 'if(m){c=JSON.parse(decodeURIComponent(m[1]));}}catch(e){}'
			. 'var k=c&&typeof c==="object"&&c.v===' . $version . '&&c.c&&typeof c.c==="object"?c.c:{};'
			. 'function g(x){return k[x]===true?"granted":"denied";}'
			. 'gtag("consent","default",{ad_storage:' . $signal( 'marketing' ) . ',ad_user_data:' . $signal( 'marketing' ) . ','
			. 'ad_personalization:' . $signal( 'marketing' ) . ',analytics_storage:' . $signal( 'statistics' ) . ','
			. 'functionality_storage:' . $signal( 'preferences' ) . ',personalization_storage:' . $signal( 'preferences' ) . ','
			. 'security_storage:"granted",wait_for_update:500});'
			. 'gtag("set","ads_data_redaction",' . $redact . ');})();';

		wp_print_inline_script_tag( $js, array( 'data-cc-ignore' => '1' ) );
	}

	public static function enqueue(): void {
		if ( ! clrc_is_frontend_request() ) {
			return;
		}

		wp_enqueue_style( 'clear-consent', CLRC_URL . 'assets/consent.css', array(), CLRC_VERSION );
		wp_enqueue_script(
			'clear-consent',
			CLRC_URL . 'assets/consent.js',
			array(),
			CLRC_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => false,
			)
		);
		wp_add_inline_script( 'clear-consent', 'window.clrcConfig=' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	public static function config(): array {
		$s = CLRC_Settings::all();

		$categories = array(
			array(
				'id'     => 'necessary',
				'title'  => $s['text_necessary_title'],
				'desc'   => $s['text_necessary_desc'],
				'locked' => true,
			),
		);
		foreach ( CLRC_Settings::categories() as $cat ) {
			$categories[] = array(
				'id'     => $cat,
				'title'  => $s[ 'text_' . $cat . '_title' ],
				'desc'   => $s[ 'text_' . $cat . '_desc' ],
				'locked' => false,
			);
		}

		$config = array(
			'version'     => (int) $s['policy_version'],
			'cookieDays'  => (int) $s['cookie_days'],
			'consentMode' => (bool) $s['consent_mode'],
			'logUrl'      => $s['log_enabled'] ? esc_url_raw( rest_url( 'clear-consent/v1/log' ) ) : '',
			'policyUrl'   => CLRC_Settings::policy_url(),
			'position'    => $s['position'],
			'showFloat'   => (bool) $s['show_float'],
			'floatStyle'  => $s['float_style'],
			'colors'      => array(
				'bg'          => $s['color_bg'],
				'text'        => $s['color_text'],
				'primary'     => $s['color_primary'],
				'primaryText' => $s['color_primary_text'],
			),
			'categories'  => $categories,
			'text'        => array(
				'title'        => $s['text_title'],
				'message'      => $s['text_message'],
				'accept'       => $s['text_accept'],
				'reject'       => $s['text_reject'],
				'customise'    => $s['text_customise'],
				'save'         => $s['text_save'],
				'modalTitle'   => $s['text_modal_title'],
				'modalIntro'   => $s['text_modal_intro'],
				'policyLabel'  => $s['text_policy_label'],
				'alwaysOn'     => $s['text_always_on'],
				'iframe'       => $s['text_iframe'],
				'iframeButton' => $s['text_iframe_button'],
				'floatLabel'   => $s['text_float_label'],
				'close'        => __( 'Close', 'clear-consent' ),
				'consentId'    => __( 'Consent ID', 'clear-consent' ),
			),
		);

		return (array) apply_filters( 'clrc_config', $config );
	}

	/** [clear_consent_settings label="Cookie settings"] */
	public static function shortcode_settings( $atts ): string {
		$atts = shortcode_atts( array( 'label' => CLRC_Settings::get( 'text_float_label' ) ), $atts, 'clear_consent_settings' );
		return '<a href="#cookie-settings" class="clrc-open-settings" role="button">' . esc_html( $atts['label'] ) . '</a>';
	}

	/** [clear_consent_id] shows the visitor's own consent ID, for data requests. */
	public static function shortcode_id(): string {
		return '<span class="clrc-consent-id" data-cc-id>&ndash;</span>';
	}
}

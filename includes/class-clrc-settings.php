<?php
/**
 * Settings storage, defaults and sanitisation.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Settings {

	const OPTION = 'clrc_settings';

	/** Optional consent categories, in display order. */
	const CATEGORIES = array( 'preferences', 'statistics', 'marketing' );

	/** @var array|null */
	private static $cache = null;

	public static function checkboxes(): array {
		return array( 'enabled', 'log_enabled', 'consent_mode', 'google_advanced', 'auto_block', 'block_iframes', 'cat_preferences', 'cat_statistics', 'cat_marketing', 'show_float' );
	}

	public static function text_fields(): array {
		return array(
			'text_title',
			'text_accept',
			'text_reject',
			'text_customise',
			'text_save',
			'text_modal_title',
			'text_policy_label',
			'text_always_on',
			'text_necessary_title',
			'text_preferences_title',
			'text_statistics_title',
			'text_marketing_title',
			'text_iframe_button',
			'text_float_label',
			'text_close',
			'text_consent_id',
			'text_cookies',
			'text_cookie_name',
			'text_cookie_category',
			'text_cookie_provider',
			'text_cookie_purpose',
			'text_cookie_duration',
		);
	}

	public static function textarea_fields(): array {
		return array(
			'text_message',
			'text_modal_intro',
			'text_necessary_desc',
			'text_preferences_desc',
			'text_statistics_desc',
			'text_marketing_desc',
			'text_iframe',
			'patterns_preferences',
			'patterns_statistics',
			'patterns_marketing',
			'iframe_patterns',
			'cookie_list',
		);
	}

	public static function defaults(): array {
		return array(
			'enabled'              => 1,
			'policy_version'       => 1,
			'policy_url'           => '',
			'cookie_days'          => 180,
			'log_enabled'          => 1,
			'log_retention_months' => 24,
			'consent_mode'         => 1,
			'google_advanced'      => 0,
			'auto_block'           => 1,
			'block_iframes'        => 1,
			'cat_preferences'      => 1,
			'cat_statistics'       => 1,
			'cat_marketing'        => 1,
			'show_float'           => 1,
			'float_style'          => 'icon',
			'position'             => 'bar',
			'color_bg'             => '#ffffff',
			'color_text'           => '#1d2327',
			'color_primary'        => '#1d2327',
			'color_primary_text'   => '#ffffff',

			'patterns_preferences' => '',
			'patterns_statistics'  => implode(
				"\n",
				array(
					'google-analytics.com',
					'googletagmanager.com/gtag/js',
					'gtag(',
					'GoogleAnalyticsObject',
					'clarity.ms',
					'hotjar.com',
					'matomo.js',
					'piwik.js',
					'_paq.push',
					'mc.yandex.ru',
					'cdn.heapanalytics.com',
					'cdn.segment.com',
					'cdn.mxpnl.com',
					'fullstory.com',
					'plausible.io/js',
				)
			),
			'patterns_marketing'   => implode(
				"\n",
				array(
					'googletagmanager.com/gtm.js',
					'googletagmanager.com/ns.html',
					'connect.facebook.net',
					'facebook.com/tr',
					'fbq(',
					'googleadservices.com',
					'doubleclick.net',
					'googlesyndication.com',
					'snap.licdn.com',
					'_linkedin_partner_id',
					'analytics.tiktok.com',
					'static.ads-twitter.com',
					'platform.twitter.com',
					's.pinimg.com/ct',
					'sc-static.net',
					'bat.bing.com',
					'js.hs-scripts.com',
					'js.hs-analytics.net',
					'static.klaviyo.com',
					'chimpstatic.com',
				)
			),
			'iframe_patterns'      => implode(
				"\n",
				array(
					'youtube.com/embed',
					'youtube-nocookie.com/embed',
					'player.vimeo.com',
					'google.com/maps',
					'maps.google.',
					'open.spotify.com/embed',
					'w.soundcloud.com',
					'facebook.com/plugins',
					'instagram.com',
					'tiktok.com/embed',
				)
			),

			'text_title'             => __( 'We value your privacy', 'clear-consent' ),
			'text_message'           => __( 'We use cookies to make this site work and, with your permission, to measure usage and support marketing. You can accept all, reject non-essential cookies, or choose which categories to allow.', 'clear-consent' ),
			'text_accept'            => __( 'Accept all', 'clear-consent' ),
			'text_reject'            => __( 'Reject all', 'clear-consent' ),
			'text_customise'         => __( 'Customise', 'clear-consent' ),
			'text_save'              => __( 'Save choices', 'clear-consent' ),
			'text_modal_title'       => __( 'Cookie preferences', 'clear-consent' ),
			'text_modal_intro'       => __( 'Choose which cookies this site may use. You can change your choices at any time.', 'clear-consent' ),
			'text_policy_label'      => __( 'Privacy policy', 'clear-consent' ),
			'text_always_on'         => __( 'Always on', 'clear-consent' ),
			'text_necessary_title'   => __( 'Strictly necessary', 'clear-consent' ),
			'text_necessary_desc'    => __( 'Required for the site to function, for example security, the shopping cart and remembering this choice. These cannot be switched off.', 'clear-consent' ),
			'text_preferences_title' => __( 'Preferences', 'clear-consent' ),
			'text_preferences_desc'  => __( 'Remember choices you make, such as language or region.', 'clear-consent' ),
			'text_statistics_title'  => __( 'Statistics', 'clear-consent' ),
			'text_statistics_desc'   => __( 'Help us understand how visitors use the site so we can improve it.', 'clear-consent' ),
			'text_marketing_title'   => __( 'Marketing', 'clear-consent' ),
			'text_marketing_desc'    => __( 'Used for advertising and for embedded third-party content such as video and maps.', 'clear-consent' ),
			'text_iframe'            => __( 'This content is hosted by a third party and may set cookies.', 'clear-consent' ),
			'text_iframe_button'     => __( 'Load content', 'clear-consent' ),
			'text_float_label'       => __( 'Cookie settings', 'clear-consent' ),
			'text_close'             => __( 'Close', 'clear-consent' ),
			'text_consent_id'        => __( 'Consent ID', 'clear-consent' ),
			'text_cookies'           => __( 'Cookies used', 'clear-consent' ),
			'text_cookie_name'       => __( 'Name', 'clear-consent' ),
			'text_cookie_category'   => __( 'Category', 'clear-consent' ),
			'text_cookie_provider'   => __( 'Set by', 'clear-consent' ),
			'text_cookie_purpose'    => __( 'Purpose', 'clear-consent' ),
			'text_cookie_duration'   => __( 'Lasts', 'clear-consent' ),

			// One cookie per line: name | category | set by | purpose | lasts.
			'cookie_list'            => __( 'clrc_consent | necessary | This site | Remembers your cookie choices. | {days} days', 'clear-consent' ),
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/** Enabled optional categories. */
	public static function categories(): array {
		$out = array();
		foreach ( self::CATEGORIES as $cat ) {
			if ( self::get( 'cat_' . $cat ) ) {
				$out[] = $cat;
			}
		}
		return $out;
	}

	/** Lines of a pattern textarea as a clean array. */
	public static function patterns( string $key ): array {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( $key ) );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * The cookies to tell visitors about, in the categories this site offers.
	 *
	 * @return array<int, array{name: string, category: string, provider: string, purpose: string, duration: string}>
	 */
	public static function cookies(): array {
		$offered = array_merge( array( 'necessary' ), self::categories() );
		$out     = array();
		foreach ( self::parse_cookies( (string) self::get( 'cookie_list' ) ) as $cookie ) {
			if ( in_array( $cookie['category'], $offered, true ) ) {
				$cookie['duration'] = str_replace( '{days}', (string) self::get( 'cookie_days' ), $cookie['duration'] );
				$out[]              = $cookie;
			}
		}
		return $out;
	}

	/** Read the cookie list, one cookie per line. Lines without a name are skipped. */
	public static function parse_cookies( string $list ): array {
		$out = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $list ) as $line ) {
			$parts = array_pad( array_map( 'trim', explode( '|', $line, 5 ) ), 5, '' );
			if ( '' === $parts[0] ) {
				continue;
			}
			$category = strtolower( $parts[1] );
			$out[]    = array(
				'name'     => $parts[0],
				// Never list a cookie as necessary by mistake.
				'category' => 'necessary' === $category || in_array( $category, self::CATEGORIES, true ) ? $category : 'marketing',
				'provider' => $parts[2],
				'purpose'  => $parts[3],
				'duration' => str_replace( '|', '/', $parts[4] ),
			);
			if ( count( $out ) >= 200 ) {
				break;
			}
		}
		return $out;
	}

	/** The cookie list as it is stored, one tidy line per cookie. */
	private static function format_cookies( string $list ): string {
		$lines = array();
		foreach ( self::parse_cookies( $list ) as $cookie ) {
			$lines[] = implode( ' | ', $cookie );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A full address, or a path on this site such as /privacy/. WordPress reads
	 * "privacy/" as a domain name, so a missing first slash is added.
	 */
	private static function clean_page_url( string $url ): string {
		$url   = trim( $url );
		$first = (string) strtok( $url, '/?#' );
		$page  = false === strpbrk( $first, '.:' ) || preg_match( '/^[^:]+\.(html?|php)$/iD', $first );
		if ( '' !== $url && $page && ! in_array( $url[0], array( '/', '#' ), true ) ) {
			$url = '/' . $url;
		}
		return esc_url_raw( $url );
	}

	public static function policy_url(): string {
		$url = (string) self::get( 'policy_url' );
		if ( '' === $url && function_exists( 'get_privacy_policy_url' ) ) {
			$url = (string) get_privacy_policy_url();
		}
		return $url;
	}

	/**
	 * Settings that belong to one site, so they are neither exported nor
	 * imported: its policy version and its privacy policy address.
	 */
	const SITE_ONLY = array( 'policy_version', 'policy_url' );

	/** Settings that can be copied to another site. */
	public static function portable(): array {
		return array_diff_key( array_intersect_key( self::all(), self::defaults() ), array_flip( self::SITE_ONLY ) );
	}

	/**
	 * Read an export file. Returns the known settings in it, or null when it
	 * is not a Clear Consent export. Values are sanitised on save.
	 */
	public static function parse_export( string $json ): ?array {
		$data = json_decode( $json, true, 5 );
		if ( ! is_array( $data ) || 'clear-consent' !== ( $data['plugin'] ?? '' ) || 1 !== ( $data['format'] ?? 0 ) || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return null;
		}
		$known    = array_diff_key( self::defaults(), array_flip( self::SITE_ONLY ) );
		$settings = array_filter( array_intersect_key( $data['settings'], $known ), 'is_scalar' );
		return $settings ? $settings : null;
	}

	/**
	 * Sanitise the settings form. The policy version is never taken from
	 * the form; it only changes through the "ask everyone again" action.
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$current  = wp_parse_args( (array) get_option( self::OPTION, array() ), $defaults );
		$out      = $current;

		// Checkboxes are only "unticked by absence" when the whole form was
		// posted. Every other value is sanitised whenever it is present, so
		// the callback is safe to run on any input and gives the same result
		// when WordPress runs it a second time on its own output.
		$from_form = ! empty( $input['_form'] );

		foreach ( self::checkboxes() as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			} elseif ( $from_form ) {
				$out[ $key ] = 0;
			}
		}
		foreach ( self::text_fields() as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$value       = is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
				$out[ $key ] = '' === $value ? $defaults[ $key ] : $value;
			}
		}
		foreach ( self::textarea_fields() as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$value = is_scalar( $input[ $key ] ) ? sanitize_textarea_field( (string) $input[ $key ] ) : '';
				// Texts fall back to the default when emptied; pattern lists may be empty.
				if ( '' === $value && 0 === strpos( $key, 'text_' ) ) {
					$value = $defaults[ $key ];
				}
				$out[ $key ] = 'cookie_list' === $key ? self::format_cookies( $value ) : $value;
			}
		}
		foreach ( array( 'color_bg', 'color_text', 'color_primary', 'color_primary_text' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$color       = is_string( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
				$out[ $key ] = $color ? $color : $defaults[ $key ];
			}
		}
		if ( array_key_exists( 'policy_url', $input ) ) {
			$out['policy_url'] = is_string( $input['policy_url'] ) ? self::clean_page_url( $input['policy_url'] ) : '';
		}
		if ( array_key_exists( 'cookie_days', $input ) ) {
			$out['cookie_days'] = min( 395, max( 1, absint( $input['cookie_days'] ) ) );
		}
		if ( array_key_exists( 'log_retention_months', $input ) ) {
			$out['log_retention_months'] = min( 120, max( 1, absint( $input['log_retention_months'] ) ) );
		}
		if ( array_key_exists( 'position', $input ) ) {
			$out['position'] = in_array( $input['position'], array( 'bar', 'box-left', 'box-right' ), true ) ? $input['position'] : 'bar';
		}
		if ( array_key_exists( 'float_style', $input ) ) {
			$out['float_style'] = 'text' === $input['float_style'] ? 'text' : 'icon';
		}
		// The settings form never carries the policy version; it only changes
		// through the "ask everyone again" action.
		if ( ! $from_form && array_key_exists( 'policy_version', $input ) ) {
			$out['policy_version'] = absint( $input['policy_version'] );
		}

		$out['policy_version'] = max( 1, absint( $out['policy_version'] ) );
		unset( $out['_form'] );

		self::$cache = null;
		return $out;
	}
}

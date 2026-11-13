<?php
/**
 * Server-side blocking of tracking scripts and third-party embeds.
 *
 * The page HTML is rewritten the same way for every visitor (scripts become
 * type="text/plain", iframes lose their src), and the banner script restores
 * them in the browser once the visitor has consented. Because the output does
 * not depend on the visitor, it is safe to store in a page cache.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Blocker {

	/** Patterns that Google's own tags match; exempt in advanced consent mode. */
	const GOOGLE_NEEDLES = array( 'googletagmanager', 'google-analytics', 'gtag(', 'googleanalyticsobject', 'googleadservices' );

	/** @var array<string,string[]>|null */
	private static $patterns = null;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 0 );
	}

	public static function start(): void {
		if ( ! CLRC_Settings::get( 'enabled' ) || ! clrc_is_frontend_request() ) {
			return;
		}
		if ( ! CLRC_Settings::get( 'auto_block' ) && ! CLRC_Settings::get( 'block_iframes' ) ) {
			return;
		}
		ob_start( array( __CLASS__, 'filter' ) );
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Full page output.
	 */
	public static function filter( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<html' ) ) {
			return $html;
		}

		if ( CLRC_Settings::get( 'auto_block' ) ) {
			$out = preg_replace_callback( '#<script\b([^>]*)>(.*?)</script>#is', array( __CLASS__, 'rewrite_script' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
			$out = preg_replace_callback( '#<noscript\b[^>]*>(.*?)</noscript>#is', array( __CLASS__, 'rewrite_noscript' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
		}

		if ( CLRC_Settings::get( 'block_iframes' ) && in_array( 'marketing', CLRC_Settings::categories(), true ) ) {
			$out = preg_replace_callback( '#<iframe\b([^>]*)>#i', array( __CLASS__, 'rewrite_iframe' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
		}

		return $html;
	}

	/** Category patterns for enabled categories only. */
	private static function patterns(): array {
		if ( null === self::$patterns ) {
			self::$patterns = array();
			foreach ( CLRC_Settings::categories() as $cat ) {
				self::$patterns[ $cat ] = CLRC_Settings::patterns( 'patterns_' . $cat );
			}
			self::$patterns = (array) apply_filters( 'clrc_block_patterns', self::$patterns );
		}
		return self::$patterns;
	}

	/** Find the consent category a piece of markup belongs to, or ''. */
	private static function match_category( string $haystack ): string {
		if ( '' === trim( $haystack ) ) {
			return '';
		}
		$advanced = CLRC_Settings::get( 'consent_mode' ) && CLRC_Settings::get( 'google_advanced' );
		foreach ( self::patterns() as $cat => $needles ) {
			foreach ( $needles as $needle ) {
				if ( false === stripos( $haystack, $needle ) ) {
					continue;
				}
				if ( $advanced && self::is_google( $needle ) ) {
					continue;
				}
				return $cat;
			}
		}
		return '';
	}

	private static function is_google( string $needle ): bool {
		$needle = strtolower( $needle );
		foreach ( self::GOOGLE_NEEDLES as $google ) {
			if ( false !== strpos( $needle, $google ) ) {
				return true;
			}
		}
		return false;
	}

	/** Read one attribute from a tag's attribute string. Returns null when absent. */
	private static function attr( string $attrs, string $name ): ?string {
		if ( preg_match( '#(?<![\w-])' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $attrs, $m ) ) {
			$value = $m[1] ?? '';
			if ( '' === $value && isset( $m[2] ) ) {
				$value = $m[2];
			}
			if ( '' === $value && isset( $m[3] ) ) {
				$value = $m[3];
			}
			return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 );
		}
		return null;
	}

	private static function strip_attr( string $attrs, string $name ): string {
		return (string) preg_replace( '#\s*(?<![\w-])' . preg_quote( $name, '#' ) . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)#i', '', $attrs );
	}

	public static function rewrite_script( array $m ): string {
		list( $full, $attrs, $body ) = $m;

		// Already handled, or explicitly exempt.
		if ( false !== stripos( $attrs, 'data-cc-ignore' ) || false !== stripos( $attrs, 'data-consent' ) ) {
			return $full;
		}
		$id = self::attr( $attrs, 'id' );
		if ( null !== $id && 0 === strpos( $id, 'clear-consent' ) ) {
			return $full;
		}

		// Only real JavaScript; leave JSON-LD, templates, import maps and so on.
		$type = self::attr( $attrs, 'type' );
		$type = null === $type ? '' : strtolower( trim( $type ) );
		if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
			return $full;
		}

		$src = self::attr( $attrs, 'src' );
		$cat = self::match_category( null !== $src && '' !== $src ? $src : $body );
		if ( '' === $cat ) {
			return $full;
		}

		$attrs = self::strip_attr( $attrs, 'type' );
		$extra = ' type="text/plain" data-consent="' . esc_attr( $cat ) . '"';
		if ( 'module' === $type ) {
			$extra .= ' data-cc-type="module"';
		}
		return '<script' . $extra . $attrs . '>' . $body . '</script>';
	}

	/** Drop no-JavaScript tracking pixels; they cannot ask for consent. */
	public static function rewrite_noscript( array $m ): string {
		return '' === self::match_category( $m[1] ) ? $m[0] : '';
	}

	public static function rewrite_iframe( array $m ): string {
		list( $full, $attrs ) = $m;

		if ( false !== stripos( $attrs, 'data-cc-ignore' ) || false !== stripos( $attrs, 'data-consent' ) ) {
			return $full;
		}
		$src = self::attr( $attrs, 'src' );
		if ( null === $src || '' === $src ) {
			return $full;
		}
		$matched = false;
		foreach ( CLRC_Settings::patterns( 'iframe_patterns' ) as $needle ) {
			if ( false !== stripos( $src, $needle ) ) {
				$matched = true;
				break;
			}
		}
		if ( ! $matched ) {
			return $full;
		}

		$attrs = self::strip_attr( $attrs, 'src' );
		return '<iframe data-consent="marketing" data-cc-src="' . esc_attr( $src ) . '"' . $attrs . '>';
	}
}

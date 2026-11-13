<?php
/**
 * Server-side blocking of tracking scripts and third-party embeds.
 *
 * The page HTML is rewritten the same way for every visitor (scripts become
 * type="text/plain", iframes lose their src), and the banner script restores
 * them in the browser once the visitor has consented. Because the output does
 * not depend on the visitor, it is safe to store in a page cache.
 *
 * Blocking is independent of which categories are offered to visitors: a
 * script that matches a category the site has switched off stays blocked,
 * because nobody can consent to it.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Blocker {

	/** Patterns that Google's own tags match; exempt in advanced consent mode. */
	const GOOGLE_NEEDLES = array( 'googletagmanager', 'google-analytics', 'gtag(', 'googleanalyticsobject', 'googleadservices' );

	/**
	 * Attribute list of a tag: anything up to the closing ">", where a ">"
	 * inside a quoted value does not end the tag. Possessive, so it cannot
	 * backtrack on long attribute strings.
	 */
	const ATTRS = '((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)';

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
			$out = preg_replace_callback( '#<script\b' . self::ATTRS . '>(.*?)</script\s*>#is', array( __CLASS__, 'rewrite_script' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
			$out = preg_replace_callback( '#<noscript\b' . self::ATTRS . '>(.*?)</noscript\s*>#is', array( __CLASS__, 'rewrite_noscript' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
		}

		if ( CLRC_Settings::get( 'block_iframes' ) ) {
			$out = preg_replace_callback( '#<iframe\b' . self::ATTRS . '>#i', array( __CLASS__, 'rewrite_iframe' ), $html );
			if ( is_string( $out ) ) {
				$html = $out;
			}
		}

		return $html;
	}

	/** Patterns for every category, whether or not it is offered to visitors. */
	private static function patterns(): array {
		if ( null === self::$patterns ) {
			self::$patterns = array();
			foreach ( CLRC_Settings::CATEGORIES as $cat ) {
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

	/**
	 * Parse a tag's attribute string into a name => value map. Names are
	 * lower-cased; an attribute without a value maps to ''. The first
	 * occurrence of a name wins, as it does in browsers.
	 *
	 * @return array<string,string>
	 */
	private static function parse_attrs( string $attrs ): array {
		$out = array();
		if ( preg_match_all( '#([^\s"\'=<>/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?#', $attrs, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$name = strtolower( $m[1] );
				if ( isset( $out[ $name ] ) ) {
					continue;
				}
				$value = '';
				foreach ( array( 2, 3, 4 ) as $i ) {
					if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
						$value = $m[ $i ];
						break;
					}
				}
				$out[ $name ] = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 );
			}
		}
		return $out;
	}

	/**
	 * Remove one attribute, by exact name, from an attribute string. Walks
	 * the string attribute by attribute, so text inside another attribute's
	 * quoted value is never touched.
	 */
	private static function strip_attr( string $attrs, string $name ): string {
		$out = preg_replace_callback(
			'#([^\s"\'=<>/]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?#',
			static function ( array $m ) use ( $name ) {
				return strtolower( $m[1] ) === $name ? '' : $m[0];
			},
			$attrs
		);
		return is_string( $out ) ? $out : $attrs;
	}

	private static function valid_category( string $cat ): string {
		$cat = strtolower( trim( $cat ) );
		return in_array( $cat, CLRC_Settings::CATEGORIES, true ) ? $cat : '';
	}

	public static function rewrite_script( array $m ): string {
		list( $full, $attrs, $body ) = $m;
		$map = self::parse_attrs( $attrs );

		if ( isset( $map['data-cc-ignore'] ) ) {
			return $full;
		}
		if ( isset( $map['id'] ) && 0 === strpos( $map['id'], 'clear-consent' ) ) {
			return $full;
		}

		// Only real JavaScript; leave JSON-LD, templates, import maps and
		// scripts that are already inert (type="text/plain").
		$type = isset( $map['type'] ) ? strtolower( trim( $map['type'] ) ) : '';
		if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
			return $full;
		}

		// A data-consent attribute on a live script is a request to gate it,
		// not proof that it is gated.
		$cat = isset( $map['data-consent'] ) ? self::valid_category( $map['data-consent'] ) : '';
		if ( '' === $cat ) {
			$src = $map['src'] ?? '';
			$cat = self::match_category( '' !== $src ? $src : $body );
		}
		if ( '' === $cat ) {
			return $full;
		}

		$attrs = self::strip_attr( $attrs, 'type' );
		$attrs = self::strip_attr( $attrs, 'data-consent' );
		$attrs = self::strip_attr( $attrs, 'data-cc-type' );
		$extra = ' type="text/plain" data-consent="' . esc_attr( $cat ) . '"';
		if ( 'module' === $type ) {
			$extra .= ' data-cc-type="module"';
		}
		$attrs = rtrim( $attrs );
		return '<script' . $extra . ( '' === $attrs ? '' : ' ' . ltrim( $attrs ) ) . '>' . $body . '</script>';
	}

	/** Drop no-JavaScript tracking pixels; they cannot ask for consent. */
	public static function rewrite_noscript( array $m ): string {
		return '' === self::match_category( $m[2] ) ? $m[0] : '';
	}

	public static function rewrite_iframe( array $m ): string {
		list( $full, $attrs ) = $m;
		$map = self::parse_attrs( $attrs );

		if ( isset( $map['data-cc-ignore'] ) ) {
			return $full;
		}
		$src = $map['src'] ?? '';
		if ( '' === $src ) {
			// No live address: nothing loads, so nothing to block.
			return $full;
		}

		$matched = isset( $map['data-consent'] );
		if ( ! $matched ) {
			foreach ( CLRC_Settings::patterns( 'iframe_patterns' ) as $needle ) {
				if ( false !== stripos( $src, $needle ) ) {
					$matched = true;
					break;
				}
			}
		}
		if ( ! $matched ) {
			return $full;
		}

		$attrs = self::strip_attr( $attrs, 'src' );
		$attrs = self::strip_attr( $attrs, 'data-consent' );
		$attrs = self::strip_attr( $attrs, 'data-cc-src' );
		$attrs = rtrim( $attrs );
		return '<iframe data-consent="marketing" data-cc-src="' . esc_attr( $src ) . '"' . ( '' === $attrs ? '' : ' ' . ltrim( $attrs ) ) . '>';
	}
}

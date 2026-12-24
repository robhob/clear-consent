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

	/** Every type a browser runs as classic JavaScript (WHATWG MIME Sniffing), plus modules. */
	const SCRIPT_TYPES = array(
		'module',
		'application/ecmascript',
		'application/javascript',
		'application/x-ecmascript',
		'application/x-javascript',
		'text/ecmascript',
		'text/javascript',
		'text/javascript1.0',
		'text/javascript1.1',
		'text/javascript1.2',
		'text/javascript1.3',
		'text/javascript1.4',
		'text/javascript1.5',
		'text/jscript',
		'text/livescript',
		'text/x-ecmascript',
		'text/x-javascript',
	);

	/**
	 * Addresses of image tracking pixels, on top of the patterns in the
	 * settings. Kept here so that sites with a saved list are covered too.
	 */
	const PIXELS = array(
		'statistics' => array(
			'google-analytics.com/collect',
			'google-analytics.com/__utm.gif',
			'matomo.php?',
			'piwik.php?',
			'mc.yandex.ru/watch',
			'c.clarity.ms/c.gif',
			'pixel.wp.com/g.gif',
			'scorecardresearch.com',
			'pixel.quantserve.com',
		),
		'marketing'  => array(
			'facebook.com/tr?',
			'facebook.com/tr/',
			'px.ads.linkedin.com',
			'dc.ads.linkedin.com',
			'doubleclick.net',
			'googleadservices.com/pagead',
			'google.com/pagead',
			'bat.bing.com',
			'analytics.twitter.com',
			't.co/i/adsct',
			'ct.pinterest.com',
			'tr.snapchat.com',
			'analytics.tiktok.com',
			'q.quora.com',
			'alb.reddit.com',
			'track.hubspot.com',
		),
	);

	/** Elements whose content is plain text to a browser, never markup. */
	const RAW_TEXT = array( 'style', 'textarea', 'title', 'xmp' );

	/**
	 * One attribute, read the way browsers read it: quotes only group a value
	 * straight after "=". Captures the name, then the value as double-quoted,
	 * single-quoted or unquoted. Possessive, so it cannot backtrack.
	 */
	const ATTR = '(=[^\s/>=]*+|[^\s/>=]++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\'][^\s>]*+))?+)?+';

	/** A whole start tag at the current position: name, then attribute list. */
	const TAG = '~\G<([a-z][^\s/>]*+)((?:[\s/]++|(?:=[^\s/>=]*+|[^\s/>=]++)(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+)?+)?+)*+)>~i';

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

		return self::scan( $html, (bool) CLRC_Settings::get( 'auto_block' ), (bool) CLRC_Settings::get( 'block_iframes' ) );
	}

	/**
	 * Walk the markup tag by tag and rewrite the start tags that need it.
	 * Text inside attribute values, scripts, styles and form fields is never
	 * mistaken for a tag; see gate_embedded() for embed code stored there.
	 * Each step matches a single tag, so the size of the
	 * page or of an inline script does not matter.
	 */
	private static function scan( string $html, bool $scripts, bool $iframes ): string {
		$lower = strtolower( $html );
		$out   = '';
		$done  = 0; // Everything before this offset is already in $out.
		$pos   = 0;

		while ( false !== ( $pos = strpos( $html, '<', $pos ) ) ) {
			if ( 0 === substr_compare( $html, '<!--', $pos, 4 ) ) {
				$end = self::comment_end( $html, $pos );
				if ( null === $end ) {
					$pos += 4;
					continue;
				}
				// Inert for now, but some optimisers reveal commented markup
				// later, so complete tags inside are gated as well.
				$inner = substr( $html, $pos + 4, $end - $pos - 4 );
				$out  .= substr( $html, $done, $pos + 4 - $done ) . self::scan( $inner, $scripts, $iframes );
				$done  = $end;
				$pos   = $end;
				continue;
			}

			if ( ! preg_match( self::TAG, $html, $m, 0, $pos ) ) {
				++$pos;
				continue;
			}
			$name  = strtolower( $m[1] );
			$start = $pos;
			$after = $pos + strlen( $m[0] );
			$pos   = $after;

			if ( 'iframe' === $name ) {
				if ( $iframes ) {
					$out .= substr( $html, $done, $start - $done ) . self::rewrite_iframe( $m[0], $m[2] );
					$done = $after;
				}
				continue;
			}

			if ( $iframes && false !== stripos( $m[2], '<iframe' ) ) {
				$out .= substr( $html, $done, $start - $done ) . self::gate_embedded( $m[0] );
				$done = $after;
			}

			if ( 'img' === $name ) {
				if ( $scripts && $done <= $start ) {
					$out .= substr( $html, $done, $start - $done ) . self::rewrite_image( $m[0], $m[2] );
					$done = $after;
				}
				continue;
			}

			$raw = in_array( $name, self::RAW_TEXT, true );
			if ( ! $raw && 'script' !== $name && 'noscript' !== $name ) {
				continue;
			}
			if ( $raw && '/' === substr( $m[2], -1 ) ) {
				continue; // Self-closed, as in an inline SVG.
			}
			$close = self::close_tag( $lower, $name, $after );
			if ( null === $close ) {
				continue;
			}

			if ( 'script' === $name ) {
				$body = substr( $html, $after, $close - $after );
				if ( $scripts && $done <= $start ) {
					$out .= substr( $html, $done, $start - $done ) . self::rewrite_script( $m[0], $m[2], $body );
					$done = $after;
				}
				if ( $iframes && false !== stripos( $body, '<iframe' ) ) {
					$out .= substr( $html, $done, $after - $done ) . self::gate_embedded( $body );
					$done = $close;
				}
			} elseif ( 'noscript' === $name ) {
				$body = substr( $html, $after, $close - $after );
				$gt   = strpos( $html, '>', $close );
				if ( $scripts && $done <= $start && false !== $gt && '' !== self::match_pixel( $body ) ) {
					// Drop no-JavaScript tracking pixels; they cannot ask for consent.
					$out .= substr( $html, $done, $start - $done );
					$done = $gt + 1;
					$pos  = $done;
					continue;
				}
				$out .= substr( $html, $done, $after - $done ) . self::scan( $body, $scripts, $iframes );
				$done = $close;
			}
			$pos = $close;
		}

		return $out . substr( $html, $done );
	}

	/**
	 * Gate embed code held as text inside a script or an attribute value, for
	 * page code to insert later. Only the attribute name changes and no quotes
	 * are added, so the surrounding string or attribute stays intact.
	 */
	private static function gate_embedded( string $text ): string {
		$out = preg_replace_callback(
			'~(<iframe\s(?:[^<>]*?\s)??)src(\s*=\s*["\']?)([^"\'\s<>]+)~i',
			static function ( array $m ) {
				if ( false !== stripos( $m[1], 'data-cc-ignore' ) || ! self::is_blocked_embed( html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5 ) ) ) {
					return $m[0];
				}
				return $m[1] . 'data-consent=marketing data-cc-src' . $m[2] . $m[3];
			},
			$text
		);
		return is_string( $out ) ? $out : $text;
	}

	private static function is_blocked_embed( string $src ): bool {
		foreach ( CLRC_Settings::patterns( 'iframe_patterns' ) as $needle ) {
			if ( false !== stripos( $src, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/** Offset of the "-->" (or "--!>") that ends the comment at $pos, or null. */
	private static function comment_end( string $html, int $pos ): ?int {
		// "<!-->" and "<!--->" are complete, empty comments.
		if ( preg_match( '~\G<!--(?=-?>)~', $html, $m, 0, $pos ) ) {
			return $pos + 4;
		}
		$ends = array_filter(
			array( strpos( $html, '-->', $pos + 4 ), strpos( $html, '--!>', $pos + 4 ) ),
			'is_int'
		);
		return $ends ? min( $ends ) : null;
	}

	/** Offset of the next closing tag for $name in lower-cased markup, or null. */
	private static function close_tag( string $lower, string $name, int $pos ): ?int {
		$needle = '</' . $name;
		while ( false !== ( $pos = strpos( $lower, $needle, $pos ) ) ) {
			$next = $lower[ $pos + strlen( $needle ) ] ?? '';
			if ( '' !== $next && false !== strpos( " \t\n\r\f/>", $next ) ) {
				return $pos;
			}
			$pos += strlen( $needle );
		}
		return null;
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
		return self::match( $haystack, self::patterns() );
	}

	/** As match_category(), for images: also knows the addresses of pixels. */
	private static function match_pixel( string $haystack ): string {
		$cat = self::match_category( $haystack );
		return '' !== $cat ? $cat : self::match( $haystack, self::PIXELS );
	}

	/** @param array<string,string[]> $patterns Category => texts to look for. */
	private static function match( string $haystack, array $patterns ): string {
		if ( '' === trim( $haystack ) ) {
			return '';
		}
		$advanced = CLRC_Settings::get( 'consent_mode' ) && CLRC_Settings::get( 'google_advanced' );
		foreach ( $patterns as $cat => $needles ) {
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
		if ( preg_match_all( '~' . self::ATTR . '~', $attrs, $matches, PREG_SET_ORDER ) ) {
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
			'~' . self::ATTR . '~',
			static function ( array $m ) use ( $name ) {
				return strtolower( $m[1] ) === $name ? '' : $m[0];
			},
			$attrs
		);
		return is_string( $out ) ? $out : $attrs;
	}

	/** An address as the browser will request it: tabs and line breaks are ignored. */
	private static function clean_url( string $url ): string {
		return trim( str_replace( array( "\t", "\n", "\r" ), '', $url ) );
	}

	private static function valid_category( string $cat ): string {
		$cat = strtolower( trim( $cat ) );
		return in_array( $cat, CLRC_Settings::CATEGORIES, true ) ? $cat : '';
	}

	/** The start tag to output for a script: gated, or unchanged. */
	private static function rewrite_script( string $full, string $attrs, string $body ): string {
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
		if ( '' !== $type && ! in_array( $type, self::SCRIPT_TYPES, true ) ) {
			return $full;
		}

		// A data-consent attribute on a live script is a request to gate it,
		// not proof that it is gated.
		$cat = isset( $map['data-consent'] ) ? self::valid_category( $map['data-consent'] ) : '';
		if ( '' === $cat ) {
			$src = self::clean_url( $map['src'] ?? '' );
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
		return '<script' . $extra . ( '' === $attrs ? '' : ' ' . ltrim( $attrs ) ) . '>';
	}

	/** The start tag to output for an image: gated when it is a tracking pixel. */
	private static function rewrite_image( string $full, string $attrs ): string {
		$map = self::parse_attrs( $attrs );
		$src = self::clean_url( $map['src'] ?? '' );
		// Images built into the page make no request, whatever their data says.
		if ( isset( $map['data-cc-ignore'] ) || '' === $src || 0 === stripos( $src, 'data:' ) ) {
			return $full;
		}
		$cat = isset( $map['data-consent'] ) ? self::valid_category( $map['data-consent'] ) : '';
		if ( '' === $cat ) {
			$cat = self::match_pixel( $src );
		}
		if ( '' === $cat ) {
			return $full;
		}
		foreach ( array( 'src', 'srcset', 'data-consent', 'data-cc-src' ) as $name ) {
			$attrs = self::strip_attr( $attrs, $name );
		}
		$attrs = trim( $attrs );
		return '<img data-consent="' . esc_attr( $cat ) . '" data-cc-src="' . esc_attr( $src ) . '"' . ( '' === $attrs ? '' : ' ' . $attrs ) . '>';
	}

	/** The start tag to output for an iframe: gated, or unchanged. */
	private static function rewrite_iframe( string $full, string $attrs ): string {
		$map = self::parse_attrs( $attrs );

		if ( isset( $map['data-cc-ignore'] ) ) {
			return $full;
		}
		$src = self::clean_url( $map['src'] ?? '' );
		if ( '' === $src ) {
			// No live address: nothing loads, so nothing to block.
			return $full;
		}

		if ( ! isset( $map['data-consent'] ) && ! self::is_blocked_embed( $src ) ) {
			return $full;
		}

		$attrs = self::strip_attr( $attrs, 'src' );
		$attrs = self::strip_attr( $attrs, 'data-consent' );
		$attrs = self::strip_attr( $attrs, 'data-cc-src' );
		$attrs = rtrim( $attrs );
		return '<iframe data-consent="marketing" data-cc-src="' . esc_attr( $src ) . '"' . ( '' === $attrs ? '' : ' ' . ltrim( $attrs ) ) . '>';
	}
}

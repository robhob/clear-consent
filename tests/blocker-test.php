<?php
/** The blocker: what is held back, and what is left alone. */

settings();
$ga    = 'https://www.googletagmanager.com/gtag/js?id=G-TEST';
$video = 'https://player.vimeo.com/video/1';

function page( string $html ): string {
	return substr( CLRC_Blocker::filter( '<html>' . $html . '</html>' ), 6, -7 );
}
function gated( string $name, string $html ): void {
	$out = page( $html );
	check( "blocked: $name", false !== strpos( $out, '<script type="text/plain" data-consent="' ), $out );
}
function untouched( string $name, string $html ): void {
	$out = page( $html );
	check( "left alone: $name", $out === $html, $out );
}
function outputs( string $name, string $html, string $expected ): void {
	$out = page( $html );
	check( $name, $out === $expected, $out );
}

// Ordinary trackers.
gated( 'script by address', "<script src='$ga'></script>" );
gated( 'inline code', '<script>gtag("config","G-TEST")</script>' );
gated( 'upper case tag', "<SCRIPT SRC=\"$ga\"></SCRIPT >" );
gated( 'unquoted address', "<script async src=$ga></script>" );
gated( 'live script marked data-consent', '<script data-consent="marketing">x()</script>' );
outputs( 'module type is kept for later', "<script type=module src=$ga></script>", "<script type=\"text/plain\" data-consent=\"statistics\" data-cc-type=\"module\" src=$ga></script>" );

// Every type a browser runs. Listed here rather than read from the plugin, so
// that removing one from the plugin fails.
$types = array( '', ' TEXT/JavaScript ', 'module', 'application/javascript', 'application/ecmascript', 'application/x-javascript', 'application/x-ecmascript', 'text/ecmascript', 'text/jscript', 'text/livescript', 'text/x-javascript', 'text/x-ecmascript' );
foreach ( array( '', '1.0', '1.1', '1.2', '1.3', '1.4', '1.5' ) as $suffix ) {
	$types[] = 'text/javascript' . $suffix;
}
foreach ( $types as $type ) {
	gated( "type \"$type\"", "<script type=\"$type\" src=\"$ga\"></script>" );
}
foreach ( array( 'application/ld+json', 'text/template', 'importmap', 'speculationrules', 'text/plain' ) as $type ) {
	untouched( "type \"$type\"", "<script type=\"$type\">gtag(</script>" );
}

// Trackers in awkward markup.
gated( 'line break in the address', "<script src=\"https://www.googletag\nmanager.com/gtag/js\"></script>" );
gated( 'entity in the address', '<script src="https://www.googletagmanager&#46;com/gtag/js"></script>' );
gated( 'inside a comment', "<!-- <script src=$ga></script> -->" );
gated( 'after an empty comment', "<!--><script src=$ga></script>-->" );
gated( 'after a short empty comment', "<!---><script src=$ga></script>-->" );
gated( 'after a comment closed with --!>', "<!-- a --!><script src=$ga></script><!-- -->" );
gated( 'after an unclosed comment', "<!-- a <script src=$ga></script>" );
gated( 'after a stray quote', "<a href=\"x\"\">t</a><script src=\"$ga\"></script>" );
gated( 'after an apostrophe in an attribute', "<p title=it's>x</p><script src=\"$ga\"></script>" );
gated( '">" inside an attribute', "<script data-a=\"a>b\" src=\"$ga\"></script>" );
gated( 'after a loose "<"', "a < b <3 <script src=\"$ga\"></script>" );
gated( 'after self-closed SVG elements', "<svg><title/><style/></svg><script src=\"$ga\"></script><title>x</title>" );
gated( 'after an unclosed textarea', "<textarea><script src=\"$ga\"></script>" );
gated( 'after "<script>" in the title', "<title>a <script> b</title><script src=\"$ga\"></script>" );
gated( 'after "<!--" in a style', "<style>a:after{content:'<!--'}</style><script src=\"$ga\"></script>" );
outputs(
	'an unclosed script in a comment hides nothing',
	"<!-- old <script> --><script src=\"$ga\"></script>",
	"<!-- old <script> --><script type=\"text/plain\" data-consent=\"statistics\" src=\"$ga\"></script>"
);

// Things that only look like trackers.
untouched( 'data-cc-ignore', "<script data-cc-ignore src=\"$ga\"></script>" );
untouched( "the plugin's own script", '<script id="clear-consent-js-before">gtag(</script>' );
untouched( 'ordinary script', '<script data-x="type=text/javascript">hello()</script>' );
untouched( 'script in a textarea', "<textarea><script src=\"$ga\"></script></textarea>" );
untouched( 'script in an attribute', "<div data-a='<script src=\"$ga\"></script>'>x</div>" );
untouched( 'script tag in a JavaScript string', '<script>var a="<script src=x>";</script>' );
untouched( 'script that never closes', "<script src=\"$ga\">" );
untouched( 'harmless noscript', '<p>hi</p><noscript><img src=/a.png></noscript>' );
check( 'a response that is not a page is untouched', '{"a":"gtag("}' === CLRC_Blocker::filter( '{"a":"gtag("}' ) );

// No-JavaScript pixels.
outputs( 'noscript pixel is removed', 'a<noscript><img src="https://www.facebook.com/tr?id=1"></noscript>b', 'ab' );

// Image pixels.
outputs( 'image pixel', '<img height="1" src="https://www.facebook.com/tr?id=1&amp;ev=PageView" alt="">', '<img data-consent="marketing" data-cc-src="https://www.facebook.com/tr?id=1&amp;ev=PageView" height="1"  alt="">' );
foreach ( array(
	'marketing'  => array( 'https://px.ads.linkedin.com/collect/?pid=1', 'https://ct.pinterest.com/v3/?tid=1', 'https://alb.reddit.com/snoo.gif', 'https://t.co/i/adsct?x=1', 'https://bat.bing.com/action/0?ti=1', '//ad.doubleclick.net/x' ),
	'statistics' => array( 'https://www.google-analytics.com/collect?v=1', 'https://stats.test/matomo.php?idsite=1' ),
) as $cat => $urls ) {
	foreach ( $urls as $url ) {
		$out = page( "<IMG src='$url'/>" );
		check( "pixel $url", false !== strpos( $out, "data-consent=\"$cat\"" ) && false === strpos( $out, ' src=' ), $out );
		$out = page( "a<noscript><img src=\"$url\"></noscript>b" );
		check( "noscript pixel $url", 'ab' === $out, $out );
	}
}
$out = page( '<img src=https://www.facebook.com/tr?id=1 srcset="https://www.facebook.com/tr?id=1 2x">' );
check( 'pixel loses its srcset too', false === strpos( $out, 'srcset' ) && false === strpos( $out, ' src=' ), $out );
$out = page( '<img data-consent="statistics" src="https://a.test/p.gif">' );
check( 'image marked by hand', false !== strpos( $out, 'data-consent="statistics" data-cc-src="https://a.test/p.gif"' ), $out );
untouched( 'ordinary image', '<img src="/logo.png" srcset="/logo2.png 2x" alt="a > b">' );
untouched( 'image built into the page', '<img src="data:image/gif;base64,facebook.com/tr?">' );
untouched( 'image with data-cc-ignore', '<img data-cc-ignore src="https://www.facebook.com/tr?id=1">' );
untouched( 'image that only mentions a tracker', '<img src="/a.png" alt="facebook.com/tr?">' );
untouched( 'image in a JavaScript string', '<script>var a="<img src=\'https://px.ads.linkedin.com/collect/\'>";</script>' );

// Embeds.
$out = page( "<iframe width=\"1\" src=\"$video\" title=\"a\"></iframe>" );
check( 'embed loses its address', false === strpos( $out, ' src=' ) && false !== strpos( $out, "data-cc-src=\"$video\"" ) && false !== strpos( $out, 'title="a"' ), $out );
$out = page( "<noscript><iframe src=\"$video\"></iframe></noscript>" );
check( 'embed in noscript', false !== strpos( $out, 'data-cc-src' ), $out );
untouched( "the site's own iframe", '<iframe src="/form"></iframe>' );
untouched( 'embed with data-cc-ignore', "<iframe data-cc-ignore src=\"$video\"></iframe>" );
outputs( 'embed in a double-quoted string', "<script>var h=\"<iframe src='$video'></iframe>\";</script>", "<script>var h=\"<iframe data-consent=marketing data-cc-src='$video'></iframe>\";</script>" );
outputs( 'embed in a single-quoted string', "<script>var h='<iframe src=\"$video\"></iframe>';</script>", "<script>var h='<iframe data-consent=marketing data-cc-src=\"$video\"></iframe>';</script>" );
outputs( 'embed in an attribute', "<div data-h=\"<iframe src='$video'></iframe>\">x</div>", "<div data-h=\"<iframe data-consent=marketing data-cc-src='$video'></iframe>\">x</div>" );
$out = page( "<script type=\"text/template\"><iframe src=\"$video\"></iframe></script>" );
check( 'embed in a template', false !== strpos( $out, 'data-cc-src' ), $out );
$out = page( "<script data-h=\"<iframe src='$video'>\">gtag(1);var a=\"<iframe src='$video'>\"</script><p>z</p>" );
check( 'nothing is duplicated', 1 === substr_count( $out, 'gtag(1)' ) && 1 === substr_count( $out, '<p>z</p>' ), $out );

// Size must never switch blocking off.
foreach ( array( 1200000, 5000000 ) as $size ) {
	$out = page( "<script src=$ga></script><script>/*" . str_repeat( 'a', $size ) . '*/</script><script>gtag(1)</script>' );
	check( "page with a $size byte script", 2 === substr_count( $out, 'text/plain' ) );
}
$out = page( '<script ' . str_repeat( 'data-a="b" ', 50000 ) . "src=$ga></script>" );
check( 'script with 50,000 attributes', false !== strpos( $out, 'text/plain' ) );
$out = page( '<img src="data:' . str_repeat( 'A', 3000000 ) . "\"><script src=$ga></script>" );
check( 'after a 3 MB data image', false !== strpos( $out, 'text/plain' ) );

// Running twice changes nothing more.
$once = page( "<script src=\"$ga\"></script><iframe src=\"$video\"></iframe><img src=\"https://www.facebook.com/tr?id=1\">" );
untouched( 'already processed page', $once );

// Settings.
settings( array( 'cat_statistics' => 0 ) );
gated( 'category that is not offered', "<script src=\"$ga\"></script>" );
settings( array( 'auto_block' => 0 ) );
untouched( 'pixels when blocking is off', '<img src="https://www.facebook.com/tr?id=1">' );
untouched( 'scripts when script blocking is off', "<script src=\"$ga\"></script>" );
settings( array( 'block_iframes' => 0 ) );
untouched( 'embeds when embed blocking is off', "<iframe src=\"$video\"></iframe>" );
settings( array( 'google_advanced' => 1 ) );
untouched( 'Google tag in advanced mode', "<script src=\"$ga\"></script>" );
gated( 'other trackers in advanced mode', '<script src="https://static.hotjar.com/c/hotjar.com/x.js"></script>' );
settings();

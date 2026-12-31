<?php
/**
 * Updates from GitHub Releases, shown and installed like any other plugin
 * update on the Plugins and Updates screens.
 *
 * WordPress runs this for the host named in the plugin's Update URI header.
 * The request carries no site address or other site data.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Updater {

	const REPO  = 'robhob/clear-consent';
	const SLUG  = 'clear-consent';
	const ASSET = 'clear-consent.zip';
	const CACHE = 'clrc_release';

	public static function init(): void {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		// When WordPress forgets what it knows about updates, look afresh too.
		add_action( 'delete_site_transient_update_plugins', array( __CLASS__, 'forget' ) );
		// Before WordPress's own check on the Updates screen, which runs at 10.
		add_action( 'load-update-core.php', array( __CLASS__, 'check_again' ), 5 );
	}

	/**
	 * "Check again" on the Updates screen: ask GitHub now, not when the saved
	 * answer runs out. WordPress skips plugins it checked in the last minute,
	 * so its own answer is cleared as well.
	 */
	public static function check_again(): void {
		if ( empty( $_GET['force-check'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		delete_site_transient( 'update_plugins' );
		self::forget();
	}

	public static function forget(): void {
		delete_site_transient( self::CACHE );
	}

	/**
	 * Report the latest release. WordPress compares the versions itself.
	 *
	 * @param array|false $update      Update data from an earlier filter.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin file, relative to the plugins folder.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( CLRC_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::release();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'slug'    => self::SLUG,
			'version' => $release['version'],
			'url'     => 'https://github.com/' . self::REPO,
			'package' => $release['package'],
			// Shown on the Updates screen, from this site's own copy.
			'icons'   => array( 'default' => CLRC_URL . 'assets/icon.png' ),
		);
	}

	/**
	 * The "View details" window. Without this, WordPress would look the slug
	 * up on WordPress.org and could show an unrelated plugin.
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::release();
		if ( ! $release ) {
			return new WP_Error( 'clrc_no_release', __( 'Release details could not be loaded from GitHub. Please try again later.', 'clear-consent' ) );
		}
		return (object) array(
			'name'          => 'Clear Consent',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'homepage'      => 'https://github.com/' . self::REPO,
			'download_link' => $release['package'],
			'last_updated'  => $release['date'],
			'external'      => true,
			'sections'      => array(
				'changelog' => '' !== $release['notes'] ? wpautop( esc_html( $release['notes'] ) ) : esc_html__( 'No release notes.', 'clear-consent' ),
			),
		);
	}

	/**
	 * The latest published release, cached for six hours (a failure for one).
	 *
	 * @return array{version: string, package: string, notes: string, date: string}|null
	 */
	private static function release(): ?array {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout'    => 8,
				// WordPress would otherwise send this site's address.
				'user-agent' => 'Clear-Consent/' . CLRC_VERSION,
				'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		$release  = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$release = self::parse( json_decode( wp_remote_retrieve_body( $response ), true ) );
		}

		set_site_transient( self::CACHE, $release ? $release : array(), $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release;
	}

	/** Accept only a finished release whose zip comes from this repository. */
	private static function parse( $data ): ?array {
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}
		$tag = isset( $data['tag_name'] ) && is_string( $data['tag_name'] ) ? $data['tag_name'] : '';
		if ( ! preg_match( '/^v?(\d+\.\d+\.\d+)$/D', $tag, $m ) || ! isset( $data['assets'] ) || ! is_array( $data['assets'] ) ) {
			return null;
		}
		$expected = 'https://github.com/' . self::REPO . '/releases/download/' . $tag . '/' . self::ASSET;
		foreach ( $data['assets'] as $asset ) {
			if ( is_array( $asset ) && ( $asset['browser_download_url'] ?? '' ) === $expected ) {
				return array(
					'version' => $m[1],
					'package' => $expected,
					'notes'   => isset( $data['body'] ) && is_string( $data['body'] ) ? $data['body'] : '',
					'date'    => isset( $data['published_at'] ) && is_string( $data['published_at'] ) ? $data['published_at'] : '',
				);
			}
		}
		return null;
	}
}

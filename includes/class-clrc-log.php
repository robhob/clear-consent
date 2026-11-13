<?php
/**
 * Consent log: storage, REST endpoint, retention and CSV export.
 *
 * Each record holds a random consent ID (also stored in the visitor's
 * cookie), the choices made, the policy version and a timestamp. No IP
 * address or user agent is stored.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Log {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'clrc_prune_log';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'clrc_consent_log';
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'prune' ) );
		add_action( 'admin_post_clrc_export_log', array( __CLASS__, 'export' ) );

		if ( get_option( 'clrc_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function activate(): void {
		self::install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				consent_id char(36) NOT NULL,
				action varchar(20) NOT NULL,
				choices varchar(255) NOT NULL,
				policy_version int(10) unsigned NOT NULL DEFAULT 1,
				url varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY consent_id (consent_id),
				KEY created_at (created_at)
			) {$charset};"
		);

		update_option( 'clrc_db_version', self::DB_VERSION, false );
	}

	public static function register_route(): void {
		register_rest_route(
			'clear-consent/v1',
			'/log',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				// Public by design: anonymous visitors record their own choice,
				// and cached pages cannot carry a fresh nonce.
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle( WP_REST_Request $request ) {
		global $wpdb;

		if ( ! CLRC_Settings::get( 'enabled' ) || ! CLRC_Settings::get( 'log_enabled' ) ) {
			return new WP_REST_Response( null, 204 );
		}

		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'clrc_bad_request', 'Invalid body.', array( 'status' => 400 ) );
		}

		$id     = isset( $data['id'] ) ? strtolower( (string) $data['id'] ) : '';
		$action = isset( $data['action'] ) ? (string) $data['action'] : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id )
			|| ! in_array( $action, array( 'accept_all', 'reject_all', 'custom' ), true )
			|| ! isset( $data['c'] ) || ! is_array( $data['c'] ) ) {
			return new WP_Error( 'clrc_bad_request', 'Invalid consent record.', array( 'status' => 400 ) );
		}

		// Site-wide flood guard. Not per IP, so it works behind proxies and stores no address.
		$limit  = (int) apply_filters( 'clrc_log_rate_limit', 240 );
		$bucket = 'clrc_rl_' . gmdate( 'YmdHi' );
		$count  = (int) get_transient( $bucket );
		if ( $count >= $limit ) {
			return new WP_Error( 'clrc_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}
		set_transient( $bucket, $count + 1, 2 * MINUTE_IN_SECONDS );

		$choices = array();
		foreach ( CLRC_Settings::CATEGORIES as $cat ) {
			$choices[ $cat ] = ! empty( $data['c'][ $cat ] ) && in_array( $cat, CLRC_Settings::categories(), true );
		}

		$url = isset( $data['url'] ) ? (string) $data['url'] : '';
		$url = '/' . ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$url = substr( sanitize_text_field( $url ), 0, 255 );

		$wpdb->insert(
			self::table(),
			array(
				'consent_id'     => $id,
				'action'         => $action,
				'choices'        => wp_json_encode( $choices ),
				// The server's current version, not the client's claim.
				'policy_version' => (int) CLRC_Settings::get( 'policy_version' ),
				'url'            => $url,
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		return new WP_REST_Response( null, 204 );
	}

	public static function prune(): void {
		global $wpdb;
		$months = max( 1, (int) CLRC_Settings::get( 'log_retention_months' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$months} months" ) );
		$table  = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Fetch log rows, newest first.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function query( string $search = '', int $page = 1, int $per_page = 50 ): array {
		global $wpdb;
		$table  = self::table();
		$where  = '1=1';
		$args   = array();
		$search = trim( $search );
		if ( '' !== $search ) {
			$where .= ' AND consent_id LIKE %s';
			$args[] = $wpdb->esc_like( strtolower( $search ) ) . '%';
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );

		$args[] = $per_page;
		$args[] = max( 0, ( $page - 1 ) * $per_page );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	public static function export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clear-consent' ), 403 );
		}
		check_admin_referer( 'clrc_export_log' );

		global $wpdb;
		$table = self::table();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'consent_id', 'action', 'preferences', 'statistics', 'marketing', 'policy_version', 'url', 'created_at_utc' ), ',', '"', '\\' );

		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 1000", $last ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$last    = (int) $row['id'];
				$choices = json_decode( $row['choices'], true );
				$choices = is_array( $choices ) ? $choices : array();
				fputcsv(
					$out,
					array(
						$row['consent_id'],
						$row['action'],
						empty( $choices['preferences'] ) ? 'no' : 'yes',
						empty( $choices['statistics'] ) ? 'no' : 'yes',
						empty( $choices['marketing'] ) ? 'no' : 'yes',
						$row['policy_version'],
						// Always starts with "/", so it cannot be read as a spreadsheet formula.
						$row['url'],
						$row['created_at'],
					),
					',',
					'"',
					'\\'
				);
			}
		} while ( ! empty( $rows ) );

		fclose( $out );
		exit;
	}
}

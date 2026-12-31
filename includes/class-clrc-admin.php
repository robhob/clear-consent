<?php
/**
 * Admin: settings screen, consent log viewer and the "ask everyone again" action.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Admin {

	const PAGE     = 'clear-consent';
	const PER_PAGE = 50;

	/** Largest settings file accepted, in bytes. */
	const MAX_IMPORT = 262144;

	/** @var int Counter for unique tooltip ids. */
	private static $tip_count = 0;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_clrc_bump_version', array( __CLASS__, 'bump_version' ) );
		add_action( 'admin_post_clrc_delete_log', array( __CLASS__, 'delete_log' ) );
		add_action( 'admin_post_clrc_export_settings', array( __CLASS__, 'export_settings' ) );
		add_action( 'admin_post_clrc_import_settings', array( __CLASS__, 'import_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'after_update' ) );
		add_action( 'update_option_' . CLRC_Settings::OPTION, array( __CLASS__, 'purge_caches' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CLRC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		add_options_page(
			__( 'Clear Consent', 'clear-consent' ),
			__( 'Clear Consent', 'clear-consent' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register(): void {
		register_setting(
			'clrc',
			CLRC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'CLRC_Settings', 'sanitize' ),
			)
		);
	}

	public static function assets( string $hook ): void {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'clear-consent-admin', CLRC_URL . 'assets/admin.css', array(), CLRC_VERSION );
		wp_enqueue_script( 'clear-consent-admin', CLRC_URL . 'assets/admin.js', array(), CLRC_VERSION, true );
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'clear-consent' ) . '</a>' );
		return $links;
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/** Raise the policy version so every visitor is asked again. */
	public static function bump_version(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clear-consent' ), 403 );
		}
		check_admin_referer( 'clrc_bump_version' );

		$version = (int) CLRC_Settings::get( 'policy_version' ) + 1;
		update_option( CLRC_Settings::OPTION, array( 'policy_version' => $version ) );
		CLRC_Settings::flush();

		wp_safe_redirect( self::url( array( 'clrc_bumped' => 1 ) ) );
		exit;
	}

	/** Delete every log record for one consent ID. */
	public static function delete_log(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clear-consent' ), 403 );
		}
		$consent_id = isset( $_POST['consent_id'] ) ? sanitize_text_field( wp_unslash( $_POST['consent_id'] ) ) : '';
		check_admin_referer( 'clrc_delete_log_' . $consent_id );

		$deleted = CLRC_Log::delete_by_consent_id( $consent_id );

		wp_safe_redirect(
			self::url(
				array(
					'tab'          => 'log',
					'clrc_deleted' => $deleted,
				)
			)
		);
		exit;
	}

	/** Download this site's settings as a file for another site. */
	public static function export_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clear-consent' ), 403 );
		}
		check_admin_referer( 'clrc_export_settings' );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="clear-consent-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		echo wp_json_encode(
			array(
				'plugin'   => 'clear-consent',
				'format'   => 1,
				'version'  => CLRC_VERSION,
				'settings' => CLRC_Settings::portable(),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/** Replace this site's settings with those in an export file. */
	public static function import_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clear-consent' ), 403 );
		}
		check_admin_referer( 'clrc_import_settings' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- checked here; contents are validated below.
		$file = isset( $_FILES['clrc_file'] ) && is_array( $_FILES['clrc_file'] ) ? $_FILES['clrc_file'] : array();
		// phpcs:enable
		$tmp      = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$settings = null;
		if ( '' !== $tmp && UPLOAD_ERR_OK === ( $file['error'] ?? null ) && is_uploaded_file( $tmp ) && filesize( $tmp ) <= self::MAX_IMPORT ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.
			$settings = CLRC_Settings::parse_export( (string) file_get_contents( $tmp ) );
		}
		if ( null !== $settings ) {
			// Saving runs the same sanitiser as the settings form.
			update_option( CLRC_Settings::OPTION, $settings );
			CLRC_Settings::flush();
		}

		wp_safe_redirect( self::url( array( 'clrc_import' => null === $settings ? 'failed' : 'done' ) ) . '#clrc-sec-transfer' );
		exit;
	}

	/** Cached pages were built by the previous version, so clear them once. */
	public static function after_update(): void {
		if ( get_option( 'clrc_version' ) === CLRC_VERSION ) {
			return;
		}
		update_option( 'clrc_version', CLRC_VERSION, false );
		self::purge_caches();
	}

	/**
	 * The banner configuration is part of the page HTML, so cached pages
	 * need clearing when settings change. Covers the common cache plugins.
	 */
	public static function purge_caches(): void {
		CLRC_Settings::flush();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'wpfc_clear_all_cache' );
		do_action( 'clrc_purge_caches' );
	}

	/* ---------- page shell ---------- */

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) && 'log' === $_GET['tab'] ? 'log' : 'settings';
		$bumped  = isset( $_GET['clrc_bumped'] );
		$deleted = isset( $_GET['clrc_deleted'] ) ? absint( $_GET['clrc_deleted'] ) : null;
		$import  = isset( $_GET['clrc_import'] ) ? sanitize_key( wp_unslash( $_GET['clrc_import'] ) ) : '';
		// phpcs:enable
		$enabled = (bool) CLRC_Settings::get( 'enabled' );
		?>
		<div class="wrap clrc-admin">
			<div class="clrc-header">
				<h1><?php esc_html_e( 'Clear Consent', 'clear-consent' ); ?></h1>
				<span class="clrc-status <?php echo $enabled ? 'is-on' : 'is-off'; ?>">
					<?php echo $enabled ? esc_html__( 'Banner active', 'clear-consent' ) : esc_html__( 'Banner off', 'clear-consent' ); ?>
				</span>
				<span class="clrc-version">
					<?php
					/* translators: 1: plugin version, 2: policy version */
					printf( esc_html__( 'Version %1$s · Policy version %2$d', 'clear-consent' ), esc_html( CLRC_VERSION ), (int) CLRC_Settings::get( 'policy_version' ) );
					?>
				</span>
			</div>

			<?php if ( $bumped ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Policy version raised. Every visitor will be asked for consent again. If a page cache or CDN is in use, clear it now.', 'clear-consent' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'done' === $import ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings imported. Check them, then clear any page cache or CDN.', 'clear-consent' ); ?></p></div>
			<?php elseif ( 'failed' === $import ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Nothing was imported. Choose a settings file exported from Clear Consent.', 'clear-consent' ); ?></p></div>
			<?php endif; ?>
			<?php if ( null !== $deleted ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %s: number of records */
					printf( esc_html( _n( '%s consent record deleted.', '%s consent records deleted.', $deleted, 'clear-consent' ) ), esc_html( number_format_i18n( $deleted ) ) );
					?>
				</p></div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<a class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Settings', 'clear-consent' ); ?></a>
				<a class="nav-tab <?php echo 'log' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => 'log' ) ) ); ?>"><?php esc_html_e( 'Consent log', 'clear-consent' ); ?></a>
			</h2>
			<?php
			if ( 'log' === $tab ) {
				self::render_log();
			} else {
				self::render_settings();
			}
			?>
		</div>
		<?php
	}

	/* ---------- field helpers ---------- */

	private static function name( string $key ): string {
		return CLRC_Settings::OPTION . '[' . $key . ']';
	}

	private static function id( string $key ): string {
		return 'clrc-' . str_replace( '_', '-', $key );
	}

	/**
	 * A help button with a tooltip. The text is tied to the button with
	 * aria-describedby, so screen readers read it on focus.
	 */
	private static function tip( string $text ): string {
		if ( '' === $text ) {
			return '';
		}
		$id = 'clrc-tip-' . ( ++self::$tip_count );
		return sprintf(
			'<span class="clrc-tip"><button type="button" class="clrc-tip-btn" aria-label="%1$s" aria-describedby="%2$s" aria-expanded="false"><span aria-hidden="true">?</span></button><span class="clrc-tip-text" role="tooltip" id="%2$s">%3$s</span></span>',
			esc_attr__( 'More information', 'clear-consent' ),
			esc_attr( $id ),
			esc_html( $text )
		);
	}

	private static function card_open( string $slug, string $title, string $intro = '' ): void {
		printf( '<section class="clrc-card" id="clrc-sec-%1$s" data-section="%1$s"><h2 class="clrc-card-title">%2$s</h2>', esc_attr( $slug ), esc_html( $title ) );
		if ( $intro ) {
			printf( '<p class="clrc-card-intro">%s</p>', esc_html( $intro ) );
		}
	}

	private static function card_close(): void {
		echo '</section>';
	}

	/** Open a labelled row. Pass $for to tie the label to a single control. */
	private static function field_open( string $label, string $tip = '', string $for = '' ): void {
		echo '<div class="clrc-field"><div class="clrc-field-label">';
		if ( $for ) {
			printf( '<label for="%s">%s</label>', esc_attr( self::id( $for ) ), esc_html( $label ) );
		} else {
			printf( '<span class="clrc-label-text">%s</span>', esc_html( $label ) );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in tip().
		echo self::tip( $tip );
		echo '</div><div class="clrc-field-control">';
	}

	private static function field_close(): void {
		echo '</div></div>';
	}

	private static function toggle( string $key, string $label, string $tip = '' ): void {
		printf(
			'<div class="clrc-toggle-row"><label class="clrc-toggle" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s><span class="clrc-toggle-ui" aria-hidden="true"></span><span class="clrc-toggle-text">%4$s</span></label>%5$s</div>',
			esc_attr( self::id( $key ) ),
			esc_attr( self::name( $key ) ),
			checked( (bool) CLRC_Settings::get( $key ), true, false ),
			esc_html( $label ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in tip().
			self::tip( $tip )
		);
	}

	private static function text( string $key, string $type = 'text', string $class = 'regular-text', array $extra = array() ): void {
		$attrs = '';
		foreach ( $extra as $k => $v ) {
			$attrs .= sprintf( ' %s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}
		printf(
			'<input type="%s" class="%s" id="%s" name="%s" value="%s"%s>',
			esc_attr( $type ),
			esc_attr( $class ),
			esc_attr( self::id( $key ) ),
			esc_attr( self::name( $key ) ),
			esc_attr( (string) CLRC_Settings::get( $key ) ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			$attrs
		);
	}

	private static function textarea( string $key, int $rows = 3, string $class = 'large-text' ): void {
		printf(
			'<textarea class="%s" rows="%d" id="%s" name="%s">%s</textarea>',
			esc_attr( $class ),
			(int) $rows,
			esc_attr( self::id( $key ) ),
			esc_attr( self::name( $key ) ),
			esc_textarea( (string) CLRC_Settings::get( $key ) )
		);
	}

	private static function hint( string $text ): void {
		printf( '<p class="clrc-hint">%s</p>', wp_kses( $text, array( 'code' => array() ) ) );
	}

	/* ---------- settings ---------- */

	private static function render_settings(): void {
		$sections = array(
			'general'    => __( 'General', 'clear-consent' ),
			'blocking'   => __( 'Blocking', 'clear-consent' ),
			'google'     => __( 'Google & integrations', 'clear-consent' ),
			'cookies'    => __( 'Cookie list', 'clear-consent' ),
			'records'    => __( 'Consent records', 'clear-consent' ),
			'appearance' => __( 'Appearance', 'clear-consent' ),
			'wording'    => __( 'Wording', 'clear-consent' ),
			'transfer'   => __( 'Export & import', 'clear-consent' ),
		);
		?>
		<div class="clrc-layout">
			<nav class="clrc-sections" aria-label="<?php esc_attr_e( 'Settings sections', 'clear-consent' ); ?>">
				<?php foreach ( $sections as $slug => $label ) : ?>
					<a href="#clrc-sec-<?php echo esc_attr( $slug ); ?>" data-section="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="clrc-panels">
				<form method="post" action="options.php" id="clrc-settings-form">
					<?php settings_fields( 'clrc' ); ?>
					<input type="hidden" name="<?php echo esc_attr( self::name( '_form' ) ); ?>" value="1">
					<?php
					self::section_general();
					self::section_blocking();
					self::section_google();
					self::section_cookies();
					self::section_records();
					self::section_appearance();
					self::section_wording();
					?>
					<div class="clrc-savebar">
						<?php submit_button( __( 'Save changes', 'clear-consent' ), 'primary', 'submit', false ); ?>
						<span class="clrc-savebar-note"><?php esc_html_e( 'Clear any page cache or CDN after saving.', 'clear-consent' ); ?></span>
					</div>
				</form>

				<section class="clrc-card clrc-card-action" data-section="general">
					<h2 class="clrc-card-title">
						<?php esc_html_e( 'Ask everyone again', 'clear-consent' ); ?>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo self::tip( __( 'Raise the policy version after adding a new tracker or changing what a category covers. Every saved choice stops counting and the banner reappears for all visitors.', 'clear-consent' ) );
						?>
					</h2>
					<p class="clrc-card-intro">
						<?php
						/* translators: %d: current policy version */
						printf( esc_html__( 'Current policy version: %d.', 'clear-consent' ), (int) CLRC_Settings::get( 'policy_version' ) );
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="clrc_bump_version">
						<?php wp_nonce_field( 'clrc_bump_version' ); ?>
						<?php submit_button( __( 'Raise policy version', 'clear-consent' ), 'secondary', 'submit', false ); ?>
					</form>
				</section>
				<?php self::section_transfer(); ?>
			</div>
		</div>
		<?php
	}

	private static function section_transfer(): void {
		self::card_open( 'transfer', __( 'Export & import', 'clear-consent' ), __( 'Copy these settings to another site. The privacy policy URL, the policy version and the consent log always stay with their own site.', 'clear-consent' ) );

		self::field_open( __( 'Export', 'clear-consent' ), __( 'Downloads the saved settings as a file. Save any changes first.', 'clear-consent' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="clrc_export_settings">
			<?php wp_nonce_field( 'clrc_export_settings', '_wpnonce', true ); ?>
			<?php submit_button( __( 'Download settings', 'clear-consent' ), 'secondary', 'submit', false, array( 'id' => 'clrc-export-settings' ) ); ?>
		</form>
		<?php
		self::field_close();

		self::field_open( __( 'Import', 'clear-consent' ), __( 'Replaces the settings on this site with those in the file. To be able to go back, download the current settings first.', 'clear-consent' ), 'file' );
		?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm( <?php echo esc_attr( wp_json_encode( __( 'Replace the settings on this site with those in the file?', 'clear-consent' ) ) ); ?> );">
			<input type="hidden" name="action" value="clrc_import_settings">
			<?php wp_nonce_field( 'clrc_import_settings', '_wpnonce', true ); ?>
			<p><input type="file" id="clrc-file" name="clrc_file" accept=".json,application/json" required></p>
			<?php submit_button( __( 'Import settings', 'clear-consent' ), 'secondary', 'submit', false, array( 'id' => 'clrc-import-settings' ) ); ?>
		</form>
		<?php
		self::field_close();

		self::card_close();
	}

	private static function section_general(): void {
		self::card_open( 'general', __( 'General', 'clear-consent' ), __( 'Switch the banner on and choose what visitors can consent to.', 'clear-consent' ) );

		self::field_open( __( 'Status', 'clear-consent' ) );
		self::toggle( 'enabled', __( 'Show the banner and block scripts until consent', 'clear-consent' ), __( 'The master switch. When off, the banner disappears and every script on the site runs as if the plugin were not installed.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'Categories', 'clear-consent' ), __( 'The optional groups a visitor can allow. Only offer the ones this site really uses. Strictly necessary is always on and is not listed.', 'clear-consent' ) );
		self::toggle( 'cat_preferences', __( 'Preferences', 'clear-consent' ), __( 'Things that remember a visitor\'s choices, such as language or currency.', 'clear-consent' ) );
		self::toggle( 'cat_statistics', __( 'Statistics', 'clear-consent' ), __( 'Analytics that measure how the site is used, such as Google Analytics, Matomo, Clarity or Hotjar.', 'clear-consent' ) );
		self::toggle( 'cat_marketing', __( 'Marketing', 'clear-consent' ), __( 'Advertising and tracking pixels, plus third-party embeds such as YouTube and Google Maps.', 'clear-consent' ) );
		self::hint( __( 'Turning a category off hides it from visitors. Anything matching its patterns stays blocked for everyone, because nobody can consent to it.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'Privacy policy URL', 'clear-consent' ), __( 'The page linked from the banner and the preferences dialog. Use a full address or a path on this site, such as /privacy/. Leave empty to use the page chosen under Settings → Privacy.', 'clear-consent' ), 'policy_url' );
		self::text( 'policy_url', 'text', 'regular-text', array( 'inputmode' => 'url', 'placeholder' => (string) get_privacy_policy_url() ) );
		self::field_close();

		self::field_open( __( 'Consent lifetime', 'clear-consent' ), __( 'How many days a choice is remembered before the banner asks again. 180 days (six months) is a common regulator recommendation. The maximum is 395.', 'clear-consent' ), 'cookie_days' );
		self::text( 'cookie_days', 'number', 'small-text', array( 'min' => 1, 'max' => 395 ) );
		echo ' <span class="clrc-unit">' . esc_html__( 'days', 'clear-consent' ) . '</span>';
		self::field_close();

		self::card_close();
	}

	private static function section_blocking(): void {
		self::card_open( 'blocking', __( 'Blocking', 'clear-consent' ), __( 'Decide which scripts and embeds are held back until a visitor allows them.', 'clear-consent' ) );

		self::field_open( __( 'Automatic blocking', 'clear-consent' ) );
		self::toggle( 'auto_block', __( 'Block matching scripts and tracking pixels until consent', 'clear-consent' ), __( 'Rewrites matching scripts and tracking images so the browser will not load them until the visitor allows their category. The usual pixel addresses, such as Meta and LinkedIn, are built in. Turn off only if you gate every script by hand.', 'clear-consent' ) );
		self::toggle( 'block_iframes', __( 'Block matching embeds until consent', 'clear-consent' ), __( 'Replaces matching iframes with a placeholder and a "Load content" button, so video and map providers set no cookies until the visitor agrees.', 'clear-consent' ) );
		self::field_close();

		$pattern_tip = __( 'One per line. A script is held back when its address, or its inline code, contains the text; an image, when its address does. Use a distinctive part of the address, for example "clarity.ms".', 'clear-consent' );

		self::field_open( __( 'Preferences patterns', 'clear-consent' ), $pattern_tip, 'patterns_preferences' );
		self::textarea( 'patterns_preferences', 3, 'large-text code' );
		self::field_close();

		self::field_open( __( 'Statistics patterns', 'clear-consent' ), $pattern_tip, 'patterns_statistics' );
		self::textarea( 'patterns_statistics', 8, 'large-text code' );
		self::field_close();

		self::field_open( __( 'Marketing patterns', 'clear-consent' ), $pattern_tip, 'patterns_marketing' );
		self::textarea( 'patterns_marketing', 8, 'large-text code' );
		self::hint( __( 'Google Tag Manager is listed here because a container can load any kind of tag. Move its two lines to Statistics only if the container holds analytics alone.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'Embed patterns', 'clear-consent' ), __( 'One per line. An iframe is blocked when its address contains the text. Blocked embeds belong to the Marketing category.', 'clear-consent' ), 'iframe_patterns' );
		self::textarea( 'iframe_patterns', 6, 'large-text code' );
		self::field_close();

		self::field_open( __( 'By hand', 'clear-consent' ), __( 'For scripts you add yourself. The first form keeps a script inert until its category is allowed; the second tells the blocker to leave a script alone.', 'clear-consent' ) );
		self::hint( __( 'Gate a script: <code>&lt;script type="text/plain" data-consent="statistics"&gt;</code>', 'clear-consent' ) );
		self::hint( __( 'Never block a script: add the attribute <code>data-cc-ignore</code>', 'clear-consent' ) );
		self::field_close();

		self::card_close();
	}

	private static function section_google(): void {
		self::card_open( 'google', __( 'Google & integrations', 'clear-consent' ), __( 'Pass each visitor\'s choice on to Google tags and to other plugins.', 'clear-consent' ) );

		self::field_open( __( 'Google Consent Mode v2', 'clear-consent' ) );
		self::toggle( 'consent_mode', __( 'Send consent signals to Google tags', 'clear-consent' ), __( 'Tells Google Analytics, Ads and Tag Manager what the visitor allowed. Everything starts as "denied" and is updated when they choose. Google needs this for its services to work properly with EU and UK visitors.', 'clear-consent' ) );
		self::toggle( 'google_advanced', __( 'Advanced mode: load Google tags before consent', 'clear-consent' ), __( 'Off (basic): Google tags do not load at all until consent. On (advanced): they load straight away and send cookieless pings until consent, which lets Google estimate conversions. Basic is the stricter choice.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'WP Consent API', 'clear-consent' ), __( 'A free plugin from WordPress.org that lets other plugins ask what the visitor allowed. Clear Consent reports to it automatically when it is installed; there is nothing to configure.', 'clear-consent' ) );
		if ( function_exists( 'wp_has_consent' ) ) {
			echo '<span class="clrc-pill is-on">' . esc_html__( 'Detected', 'clear-consent' ) . '</span> ' . esc_html__( 'Choices are passed on to plugins that support it.', 'clear-consent' );
		} else {
			echo '<span class="clrc-pill">' . esc_html__( 'Not installed', 'clear-consent' ) . '</span> ' . esc_html__( 'Optional. Install it if other plugins on this site set their own cookies.', 'clear-consent' );
		}
		self::field_close();

		self::card_close();
	}

	/**
	 * The cookie list is one text field, a line per cookie. admin.js lays a
	 * table over it; without JavaScript the text can be edited directly.
	 */
	private static function section_cookies(): void {
		self::card_open( 'cookies', __( 'Cookie list', 'clear-consent' ), __( 'Tell visitors which cookies this site uses. The list appears under each category in the preferences dialog. It is information only: it does not block anything.', 'clear-consent' ) );

		$columns = array(
			'name'     => __( 'Name', 'clear-consent' ),
			'category' => __( 'Category', 'clear-consent' ),
			'provider' => __( 'Set by', 'clear-consent' ),
			'purpose'  => __( 'Purpose', 'clear-consent' ),
			'duration' => __( 'Lasts', 'clear-consent' ),
		);
		$presets = array(
			__( 'Add Google Analytics', 'clear-consent' ) => array(
				array( '_ga', 'statistics', 'Google', __( 'Tells visitors apart to count them.', 'clear-consent' ), __( '2 years', 'clear-consent' ) ),
				array( '_ga_*', 'statistics', 'Google', __( 'Keeps track of the current visit.', 'clear-consent' ), __( '2 years', 'clear-consent' ) ),
			),
			__( 'Add Meta Pixel', 'clear-consent' ) => array(
				array( '_fbp', 'marketing', 'Meta', __( 'Tells browsers apart to measure and target adverts.', 'clear-consent' ), __( '3 months', 'clear-consent' ) ),
			),
		);
		?>
		<div class="clrc-cookie-editor" hidden>
			<div class="clrc-table-scroll">
			<table class="widefat">
				<thead><tr>
					<?php foreach ( $columns as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'clear-consent' ); ?></span></th>
				</tr></thead>
				<tbody></tbody>
			</table>
			</div>
			<template>
				<tr>
					<?php foreach ( $columns as $key => $label ) : ?>
						<td data-label="<?php echo esc_attr( $label ); ?>">
						<?php if ( 'category' === $key ) : ?>
							<select aria-label="<?php echo esc_attr( $label ); ?>">
								<option value="necessary"><?php esc_html_e( 'Necessary', 'clear-consent' ); ?></option>
								<option value="preferences"><?php esc_html_e( 'Preferences', 'clear-consent' ); ?></option>
								<option value="statistics"><?php esc_html_e( 'Statistics', 'clear-consent' ); ?></option>
								<option value="marketing"><?php esc_html_e( 'Marketing', 'clear-consent' ); ?></option>
							</select>
						<?php else : ?>
							<input type="text" aria-label="<?php echo esc_attr( $label ); ?>">
						<?php endif; ?>
						</td>
					<?php endforeach; ?>
					<td><button type="button" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'clear-consent' ); ?></button></td>
				</tr>
			</template>
			<p class="clrc-cookie-buttons">
				<button type="button" class="button" data-rows="<?php echo esc_attr( wp_json_encode( array( array( '', 'statistics', '', '', '' ) ) ) ); ?>"><?php esc_html_e( 'Add a cookie', 'clear-consent' ); ?></button>
				<?php foreach ( $presets as $label => $rows ) : ?>
					<button type="button" class="button" data-rows="<?php echo esc_attr( wp_json_encode( $rows ) ); ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</p>
		</div>
		<div class="clrc-cookie-text">
			<label for="<?php echo esc_attr( self::id( 'cookie_list' ) ); ?>"><?php esc_html_e( 'One cookie per line: name | category | set by | purpose | lasts', 'clear-consent' ); ?></label>
			<?php self::textarea( 'cookie_list', 6, 'large-text code' ); ?>
		</div>
		<?php
		self::hint( __( 'Put <code>[clear_consent_cookies]</code> in your privacy policy to show the same list there as a table.', 'clear-consent' ) );
		self::hint( __( '<code>{days}</code> becomes the consent lifetime. Cookies in a category that is switched off are not shown. Check the lifetimes against each provider\'s own documentation.', 'clear-consent' ) );
		self::card_close();
	}

	private static function section_records(): void {
		self::card_open( 'records', __( 'Consent records', 'clear-consent' ), __( 'Keep evidence of the choices visitors make.', 'clear-consent' ) );

		self::field_open( __( 'Record of consent', 'clear-consent' ) );
		self::toggle( 'log_enabled', __( 'Keep a record of each choice', 'clear-consent' ), __( 'Stores a random consent ID, what was allowed, the policy version and the time. No IP address is written to the log; a scrambled copy is held for about two minutes to stop flooding. GDPR and POPIA both expect you to be able to show that consent was given.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'Keep records for', 'clear-consent' ), __( 'Older records are deleted automatically each day. Keep them at least as long as the consent lifetime. 24 months is a reasonable default; state the period in your privacy policy.', 'clear-consent' ), 'log_retention_months' );
		self::text( 'log_retention_months', 'number', 'small-text', array( 'min' => 1, 'max' => 120 ) );
		echo ' <span class="clrc-unit">' . esc_html__( 'months', 'clear-consent' ) . '</span>';
		self::field_close();

		self::card_close();
	}

	private static function section_appearance(): void {
		$s = CLRC_Settings::all();
		self::card_open( 'appearance', __( 'Appearance', 'clear-consent' ), __( 'Match the banner to the site. It uses the site\'s own fonts.', 'clear-consent' ) );

		self::field_open( __( 'Position', 'clear-consent' ), __( 'Where the banner sits. The bar spans the bottom of the screen; the boxes float in a corner. On phones every option becomes a box at the bottom.', 'clear-consent' ), 'position' );
		$positions = array(
			'bar'       => __( 'Bar across the bottom', 'clear-consent' ),
			'box-left'  => __( 'Box, bottom left', 'clear-consent' ),
			'box-right' => __( 'Box, bottom right', 'clear-consent' ),
		);
		echo '<select id="' . esc_attr( self::id( 'position' ) ) . '" name="' . esc_attr( self::name( 'position' ) ) . '">';
		foreach ( $positions as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['position'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::field_close();

		self::field_open( __( 'Colours', 'clear-consent' ), __( 'Choose strong contrast between background and text, and between button and button text, so the banner is readable for everyone. Accept and Reject always share the same button style.', 'clear-consent' ) );
		$colors = array(
			'color_bg'           => __( 'Background', 'clear-consent' ),
			'color_text'         => __( 'Text', 'clear-consent' ),
			'color_primary'      => __( 'Button', 'clear-consent' ),
			'color_primary_text' => __( 'Button text', 'clear-consent' ),
		);
		echo '<div class="clrc-colors">';
		foreach ( $colors as $key => $label ) {
			echo '<label class="clrc-color" for="' . esc_attr( self::id( $key ) ) . '">';
			self::text( $key, 'color', '' );
			echo '<span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</div>';
		self::field_close();

		self::field_open( __( 'Preview', 'clear-consent' ), __( 'A sketch of the banner using the colours and wording on this screen. It updates as you type; nothing changes on the site until you save.', 'clear-consent' ) );
		?>
		<div class="clrc-preview" id="clrc-preview" aria-hidden="true">
			<div class="clrc-preview-body">
				<p class="clrc-preview-title" data-preview="text_title"><?php echo esc_html( $s['text_title'] ); ?></p>
				<p class="clrc-preview-text" data-preview="text_message"><?php echo esc_html( $s['text_message'] ); ?></p>
			</div>
			<div class="clrc-preview-actions">
				<span class="clrc-preview-btn is-secondary" data-preview="text_customise"><?php echo esc_html( $s['text_customise'] ); ?></span>
				<span class="clrc-preview-btn" data-preview="text_reject"><?php echo esc_html( $s['text_reject'] ); ?></span>
				<span class="clrc-preview-btn" data-preview="text_accept"><?php echo esc_html( $s['text_accept'] ); ?></span>
			</div>
		</div>
		<?php
		self::field_close();

		self::field_open( __( 'Settings button', 'clear-consent' ) );
		self::toggle( 'show_float', __( 'Show a "Cookie settings" button after a choice is made', 'clear-consent' ), __( 'Visitors must be able to change their mind at any time. This adds a small button in the bottom-left corner that reopens the choices.', 'clear-consent' ) );
		self::field_close();

		self::field_open( __( 'Button style', 'clear-consent' ), __( 'The icon is a small round cookie that covers less of the page. Its label appears on hover and keyboard focus, and screen readers always read it. With the icon, a text link in the footer as well is good practice.', 'clear-consent' ), 'float_style' );
		$styles = array(
			'icon' => __( 'Cookie icon', 'clear-consent' ),
			'text' => __( 'Text button', 'clear-consent' ),
		);
		echo '<select id="' . esc_attr( self::id( 'float_style' ) ) . '" name="' . esc_attr( self::name( 'float_style' ) ) . '">';
		foreach ( $styles as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['float_style'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::hint( __( 'Put the shortcode <code>[clear_consent_settings]</code> in the footer for a text link. If you turn the button off, that link is required.', 'clear-consent' ) );
		self::field_close();

		self::card_close();
	}

	private static function section_wording(): void {
		self::card_open( 'wording', __( 'Wording', 'clear-consent' ), __( 'Every piece of text visitors see. Empty a field and save to restore its default.', 'clear-consent' ) );

		$groups = array(
			array(
				'title'  => __( 'Banner', 'clear-consent' ),
				'tip'    => __( 'The first thing a new visitor sees. Say plainly what cookies are used for; avoid wording that pushes people towards Accept.', 'clear-consent' ),
				'fields' => array(
					'text_title'        => array( __( 'Title', 'clear-consent' ), 'text' ),
					'text_message'      => array( __( 'Message', 'clear-consent' ), 'area' ),
					'text_accept'       => array( __( 'Accept button', 'clear-consent' ), 'text' ),
					'text_reject'       => array( __( 'Reject button', 'clear-consent' ), 'text' ),
					'text_customise'    => array( __( 'Customise button', 'clear-consent' ), 'text' ),
					'text_policy_label' => array( __( 'Policy link text', 'clear-consent' ), 'text' ),
				),
			),
			array(
				'title'  => __( 'Preferences dialog', 'clear-consent' ),
				'tip'    => __( 'Opens from Customise and from the Cookie settings button. It lists each category with a switch.', 'clear-consent' ),
				'fields' => array(
					'text_modal_title' => array( __( 'Title', 'clear-consent' ), 'text' ),
					'text_modal_intro' => array( __( 'Introduction', 'clear-consent' ), 'area' ),
					'text_save'        => array( __( 'Save button', 'clear-consent' ), 'text' ),
					'text_always_on'   => array( __( '"Always on" label', 'clear-consent' ), 'text' ),
				),
			),
			array(
				'title'  => __( 'Categories', 'clear-consent' ),
				'tip'    => __( 'The name and description shown beside each switch. Describe what this site actually uses each category for.', 'clear-consent' ),
				'fields' => array(
					'text_necessary_title'   => array( __( 'Necessary: title', 'clear-consent' ), 'text' ),
					'text_necessary_desc'    => array( __( 'Necessary: description', 'clear-consent' ), 'area' ),
					'text_preferences_title' => array( __( 'Preferences: title', 'clear-consent' ), 'text' ),
					'text_preferences_desc'  => array( __( 'Preferences: description', 'clear-consent' ), 'area' ),
					'text_statistics_title'  => array( __( 'Statistics: title', 'clear-consent' ), 'text' ),
					'text_statistics_desc'   => array( __( 'Statistics: description', 'clear-consent' ), 'area' ),
					'text_marketing_title'   => array( __( 'Marketing: title', 'clear-consent' ), 'text' ),
					'text_marketing_desc'    => array( __( 'Marketing: description', 'clear-consent' ), 'area' ),
				),
			),
			array(
				'title'  => __( 'Embeds and settings button', 'clear-consent' ),
				'tip'    => __( 'Shown in place of a blocked video or map, and on the button that reopens the choices.', 'clear-consent' ),
				'fields' => array(
					'text_iframe'        => array( __( 'Blocked embed message', 'clear-consent' ), 'area' ),
					'text_iframe_button' => array( __( 'Blocked embed button', 'clear-consent' ), 'text' ),
					'text_float_label'   => array( __( 'Settings button label', 'clear-consent' ), 'text' ),
				),
			),
			array(
				'title'  => __( 'Small labels', 'clear-consent' ),
				'tip'    => __( 'Short labels in the preferences dialog and in the cookie table. Change them if the site is not in English.', 'clear-consent' ),
				'fields' => array(
					'text_close'           => array( __( 'Close button', 'clear-consent' ), 'text' ),
					'text_consent_id'      => array( __( 'Consent ID', 'clear-consent' ), 'text' ),
					'text_cookies'         => array( __( 'Cookie list heading', 'clear-consent' ), 'text' ),
					'text_cookie_name'     => array( __( 'Cookie table: name', 'clear-consent' ), 'text' ),
					'text_cookie_category' => array( __( 'Cookie table: category', 'clear-consent' ), 'text' ),
					'text_cookie_provider' => array( __( 'Cookie table: set by', 'clear-consent' ), 'text' ),
					'text_cookie_purpose'  => array( __( 'Cookie table: purpose', 'clear-consent' ), 'text' ),
					'text_cookie_duration' => array( __( 'Cookie table: lasts', 'clear-consent' ), 'text' ),
				),
			),
		);

		foreach ( $groups as $group ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip() escapes.
			echo '<h3 class="clrc-group-title">' . esc_html( $group['title'] ) . self::tip( $group['tip'] ) . '</h3>';
			echo '<div class="clrc-word-grid">';
			foreach ( $group['fields'] as $key => $field ) {
				printf( '<div class="clrc-word %s"><label for="%s">%s</label>', 'area' === $field[1] ? 'is-wide' : '', esc_attr( self::id( $key ) ), esc_html( $field[0] ) );
				if ( 'area' === $field[1] ) {
					self::textarea( $key, 2 );
				} else {
					self::text( $key, 'text', 'large-text' );
				}
				echo '</div>';
			}
			echo '</div>';
		}

		self::card_close();
	}

	/* ---------- consent log ---------- */

	private static function pagination( int $page, int $pages, int $total ): void {
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo '<span class="displaying-num">';
		/* translators: %s: number of records */
		printf( esc_html( _n( '%s record', '%s records', $total, 'clear-consent' ) ), esc_html( number_format_i18n( $total ) ) );
		echo '</span>';
		if ( $pages > 1 ) {
			echo '<span class="pagination-links clrc-pagination">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', remove_query_arg( array( 'clrc_deleted', 'paged' ) ) ),
						'format'    => '',
						'current'   => $page,
						'total'     => $pages,
						'prev_text' => '&lsaquo;',
						'next_text' => '&rsaquo;',
						'mid_size'  => 2,
					)
				)
			);
			echo '</span>';
		}
		echo '</div></div>';
	}

	private static function render_log(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$result = CLRC_Log::query( $search, $page, self::PER_PAGE );
		$pages  = max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) );
		if ( $page > $pages ) {
			// Past the end, for example after deleting the last rows of the final page.
			$page   = $pages;
			$result = CLRC_Log::query( $search, $page, self::PER_PAGE );
		}

		$failed = (int) get_option( 'clrc_log_last_error', 0 );
		if ( $failed && $failed > time() - WEEK_IN_SECONDS ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: date and time */
						__( 'At least one consent record could not be saved. Last failure: %s UTC. Check the database and the site error log.', 'clear-consent' ),
						gmdate( 'Y-m-d H:i', $failed )
					)
				)
			);
		}

		$labels = array(
			'accept_all' => __( 'Accepted all', 'clear-consent' ),
			'reject_all' => __( 'Rejected all', 'clear-consent' ),
			'custom'     => __( 'Custom choice', 'clear-consent' ),
		);
		?>
		<div class="clrc-card clrc-log">
			<form method="get" class="clrc-log-tools">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="log">
				<label class="screen-reader-text" for="clrc-search"><?php esc_html_e( 'Search by consent ID', 'clear-consent' ); ?></label>
				<input type="search" id="clrc-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by consent ID', 'clear-consent' ); ?>" class="regular-text">
				<?php submit_button( __( 'Search', 'clear-consent' ), 'secondary', '', false ); ?>
				<?php if ( '' !== $search ) : ?>
					<a class="button-link" href="<?php echo esc_url( self::url( array( 'tab' => 'log' ) ) ); ?>"><?php esc_html_e( 'Clear search', 'clear-consent' ); ?></a>
				<?php endif; ?>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo self::tip( __( 'Visitors can find their consent ID at the bottom of the preferences dialog. Search for it to answer an access or erasure request. Typing the first few characters is enough.', 'clear-consent' ) );
				?>
				<a class="button clrc-export" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clrc_export_log' ), 'clrc_export_log' ) ); ?>"><?php esc_html_e( 'Export CSV', 'clear-consent' ); ?></a>
			</form>

			<?php self::pagination( $page, $pages, $result['total'] ); ?>

			<div class="clrc-table-scroll">
			<table class="widefat striped clrc-log-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date (UTC)', 'clear-consent' ); ?></th>
						<th><?php esc_html_e( 'Consent ID', 'clear-consent' ); ?></th>
						<th><?php esc_html_e( 'Action', 'clear-consent' ); ?></th>
						<th><?php esc_html_e( 'Allowed', 'clear-consent' ); ?></th>
						<th><?php esc_html_e( 'Policy version', 'clear-consent' ); ?></th>
						<th><?php esc_html_e( 'Page', 'clear-consent' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'clear-consent' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $result['rows'] ) ) : ?>
					<tr><td colspan="7"><?php echo '' !== $search ? esc_html__( 'No records match that consent ID.', 'clear-consent' ) : esc_html__( 'No consent records yet.', 'clear-consent' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php
					$choices = json_decode( $row['choices'], true );
					$allowed = array_keys( array_filter( is_array( $choices ) ? $choices : array() ) );
					?>
					<tr>
						<td><?php echo esc_html( $row['created_at'] ); ?></td>
						<td><code><?php echo esc_html( $row['consent_id'] ); ?></code></td>
						<td><span class="clrc-pill clrc-action-<?php echo esc_attr( $row['action'] ); ?>"><?php echo esc_html( $labels[ $row['action'] ] ?? $row['action'] ); ?></span></td>
						<td><?php echo esc_html( $allowed ? implode( ', ', $allowed ) : __( 'Necessary only', 'clear-consent' ) ); ?></td>
						<td><?php echo esc_html( $row['policy_version'] ); ?></td>
						<td><?php echo esc_html( $row['url'] ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm( <?php echo esc_attr( wp_json_encode( __( 'Permanently delete every record for this consent ID? This cannot be undone.', 'clear-consent' ) ) ); ?> );">
								<input type="hidden" name="action" value="clrc_delete_log">
								<input type="hidden" name="consent_id" value="<?php echo esc_attr( $row['consent_id'] ); ?>">
								<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'clrc_delete_log_' . $row['consent_id'] ) ); ?>">
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete all for this ID', 'clear-consent' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>

			<?php self::pagination( $page, $pages, $result['total'] ); ?>
		</div>
		<?php
	}
}

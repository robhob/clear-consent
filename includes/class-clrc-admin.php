<?php
/**
 * Admin: settings screen, consent log viewer and the "ask everyone again" action.
 *
 * @package ClearConsent
 */

defined( 'ABSPATH' ) || exit;

class CLRC_Admin {

	const PAGE = 'clear-consent';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_clrc_bump_version', array( __CLASS__, 'bump_version' ) );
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

	/* ---------- rendering ---------- */

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) && 'log' === $_GET['tab'] ? 'log' : 'settings';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Clear Consent', 'clear-consent' ); ?></h1>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( isset( $_GET['clrc_bumped'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Policy version raised. Every visitor will be asked for consent again. If a page cache or CDN is in use, clear it now.', 'clear-consent' ); ?></p></div>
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

	private static function name( string $key ): string {
		return CLRC_Settings::OPTION . '[' . $key . ']';
	}

	private static function checkbox( string $key, string $label, string $help = '' ): void {
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s> %s</label>',
			esc_attr( self::name( $key ) ),
			checked( (bool) CLRC_Settings::get( $key ), true, false ),
			esc_html( $label )
		);
		if ( $help ) {
			printf( '<p class="description">%s</p>', esc_html( $help ) );
		}
	}

	private static function text( string $key, string $type = 'text', string $class = 'regular-text', array $extra = array() ): void {
		$attrs = '';
		foreach ( $extra as $k => $v ) {
			$attrs .= sprintf( ' %s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		printf( '<input type="%s" class="%s" name="%s" value="%s"%s>', esc_attr( $type ), esc_attr( $class ), esc_attr( self::name( $key ) ), esc_attr( (string) CLRC_Settings::get( $key ) ), $attrs );
	}

	private static function textarea( string $key, int $rows = 3, string $class = 'large-text' ): void {
		printf( '<textarea class="%s" rows="%d" name="%s">%s</textarea>', esc_attr( $class ), (int) $rows, esc_attr( self::name( $key ) ), esc_textarea( (string) CLRC_Settings::get( $key ) ) );
	}

	private static function row_open( string $label ): void {
		printf( '<tr><th scope="row">%s</th><td>', esc_html( $label ) );
	}

	private static function row_close(): void {
		echo '</td></tr>';
	}

	private static function render_settings(): void {
		$consent_api = function_exists( 'wp_has_consent' );
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'clrc' ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::name( '_form' ) ); ?>" value="1">

			<h2><?php esc_html_e( 'General', 'clear-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				self::row_open( __( 'Status', 'clear-consent' ) );
				self::checkbox( 'enabled', __( 'Show the consent banner and block scripts until consent', 'clear-consent' ) );
				self::row_close();

				self::row_open( __( 'Categories', 'clear-consent' ) );
				echo '<fieldset>';
				self::checkbox( 'cat_preferences', __( 'Preferences', 'clear-consent' ) );
				echo '<br>';
				self::checkbox( 'cat_statistics', __( 'Statistics', 'clear-consent' ) );
				echo '<br>';
				self::checkbox( 'cat_marketing', __( 'Marketing', 'clear-consent' ) );
				echo '<p class="description">' . esc_html__( 'Only offer categories the site actually uses. Strictly necessary is always on. Unticking a category hides it from visitors; anything matching its patterns below stays blocked for everyone, because nobody can consent to it.', 'clear-consent' ) . '</p></fieldset>';
				self::row_close();

				self::row_open( __( 'Privacy policy URL', 'clear-consent' ) );
				self::text( 'policy_url', 'url', 'regular-text', array( 'placeholder' => (string) get_privacy_policy_url() ) );
				echo '<p class="description">' . esc_html__( 'Leave empty to use the privacy policy page set under Settings → Privacy.', 'clear-consent' ) . '</p>';
				self::row_close();

				self::row_open( __( 'Consent lifetime (days)', 'clear-consent' ) );
				self::text( 'cookie_days', 'number', 'small-text', array( 'min' => 1, 'max' => 395 ) );
				echo '<p class="description">' . esc_html__( 'How long a choice is remembered before asking again. 180 days is a common regulator recommendation.', 'clear-consent' ) . '</p>';
				self::row_close();
				?>
			</table>

			<h2><?php esc_html_e( 'Blocking', 'clear-consent' ); ?></h2>
			<p><?php esc_html_e( 'Scripts whose address or inline code contains one of these patterns are held back until the visitor allows that category. One pattern per line.', 'clear-consent' ); ?></p>
			<table class="form-table" role="presentation">
				<?php
				self::row_open( __( 'Automatic blocking', 'clear-consent' ) );
				self::checkbox( 'auto_block', __( 'Block matching scripts until consent', 'clear-consent' ) );
				echo '<br>';
				self::checkbox( 'block_iframes', __( 'Block matching embeds (video, maps) until consent', 'clear-consent' ) );
				self::row_close();

				self::row_open( __( 'Preferences patterns', 'clear-consent' ) );
				self::textarea( 'patterns_preferences', 3, 'large-text code' );
				self::row_close();

				self::row_open( __( 'Statistics patterns', 'clear-consent' ) );
				self::textarea( 'patterns_statistics', 8, 'large-text code' );
				self::row_close();

				self::row_open( __( 'Marketing patterns', 'clear-consent' ) );
				self::textarea( 'patterns_marketing', 8, 'large-text code' );
				echo '<p class="description">' . esc_html__( 'Google Tag Manager is listed under Marketing because a container can load any kind of tag. Move its two lines to Statistics only if the container holds analytics alone.', 'clear-consent' ) . '</p>';
				self::row_close();

				self::row_open( __( 'Embed patterns', 'clear-consent' ) );
				self::textarea( 'iframe_patterns', 6, 'large-text code' );
				echo '<p class="description">' . esc_html__( 'Matching iframes show a placeholder with a "Load content" button until Marketing is allowed.', 'clear-consent' ) . '</p>';
				self::row_close();
				?>
			</table>
			<p class="description">
				<?php
				echo wp_kses(
					__( 'To gate a script by hand, write it as <code>&lt;script type="text/plain" data-consent="statistics"&gt;</code>. To exempt a script from blocking, add the attribute <code>data-cc-ignore</code>.', 'clear-consent' ),
					array( 'code' => array() )
				);
				?>
			</p>

			<h2><?php esc_html_e( 'Google Consent Mode v2', 'clear-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				self::row_open( __( 'Consent Mode', 'clear-consent' ) );
				self::checkbox( 'consent_mode', __( 'Send consent signals to Google tags', 'clear-consent' ), __( 'Sets every signal to "denied" by default and updates it when the visitor chooses.', 'clear-consent' ) );
				echo '<br>';
				self::checkbox( 'google_advanced', __( 'Advanced mode: let Google tags load before consent', 'clear-consent' ), __( 'Google tags then load straight away and send cookieless pings until consent is given. Leave off for the stricter basic mode, where Google tags do not load at all before consent.', 'clear-consent' ) );
				self::row_close();

				self::row_open( __( 'WP Consent API', 'clear-consent' ) );
				echo $consent_api
					? '<span class="dashicons dashicons-yes-alt" style="color:#008a20"></span> ' . esc_html__( 'Detected. Choices are passed on to plugins that support it.', 'clear-consent' )
					: esc_html__( 'Not installed. Optional: install the "WP Consent API" plugin so compatible plugins can read the visitor\'s choices directly.', 'clear-consent' );
				self::row_close();
				?>
			</table>

			<h2><?php esc_html_e( 'Consent log', 'clear-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				self::row_open( __( 'Record of consent', 'clear-consent' ) );
				self::checkbox( 'log_enabled', __( 'Keep a record of each choice', 'clear-consent' ), __( 'Stores a random consent ID, the choices, the policy version and the time. No IP address is stored in the log; a scrambled copy is held for about two minutes to stop flooding.', 'clear-consent' ) );
				self::row_close();

				self::row_open( __( 'Keep records for (months)', 'clear-consent' ) );
				self::text( 'log_retention_months', 'number', 'small-text', array( 'min' => 1, 'max' => 120 ) );
				self::row_close();
				?>
			</table>

			<h2><?php esc_html_e( 'Appearance', 'clear-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				self::row_open( __( 'Position', 'clear-consent' ) );
				$positions = array(
					'bar'       => __( 'Bar across the bottom', 'clear-consent' ),
					'box-left'  => __( 'Box, bottom left', 'clear-consent' ),
					'box-right' => __( 'Box, bottom right', 'clear-consent' ),
				);
				echo '<select name="' . esc_attr( self::name( 'position' ) ) . '">';
				foreach ( $positions as $value => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( CLRC_Settings::get( 'position' ), $value, false ), esc_html( $label ) );
				}
				echo '</select>';
				self::row_close();

				self::row_open( __( 'Colours', 'clear-consent' ) );
				$colors = array(
					'color_bg'           => __( 'Background', 'clear-consent' ),
					'color_text'         => __( 'Text', 'clear-consent' ),
					'color_primary'      => __( 'Button', 'clear-consent' ),
					'color_primary_text' => __( 'Button text', 'clear-consent' ),
				);
				foreach ( $colors as $key => $label ) {
					echo '<label style="display:inline-flex;align-items:center;gap:6px;margin-right:16px">';
					self::text( $key, 'color', '' );
					echo esc_html( $label ) . '</label>';
				}
				self::row_close();

				self::row_open( __( 'Settings button', 'clear-consent' ) );
				self::checkbox( 'show_float', __( 'Show a small "Cookie settings" button after a choice is made', 'clear-consent' ) );
				echo '<p class="description">' . wp_kses( __( 'Visitors must be able to change their mind. If you turn this off, put the shortcode <code>[clear_consent_settings]</code> in the footer instead.', 'clear-consent' ), array( 'code' => array() ) ) . '</p>';
				self::row_close();
				?>
			</table>

			<h2><?php esc_html_e( 'Wording', 'clear-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				$fields = array(
					'text_title'             => array( __( 'Banner title', 'clear-consent' ), 'text' ),
					'text_message'           => array( __( 'Banner message', 'clear-consent' ), 'area' ),
					'text_accept'            => array( __( 'Accept button', 'clear-consent' ), 'text' ),
					'text_reject'            => array( __( 'Reject button', 'clear-consent' ), 'text' ),
					'text_customise'         => array( __( 'Customise button', 'clear-consent' ), 'text' ),
					'text_save'              => array( __( 'Save button', 'clear-consent' ), 'text' ),
					'text_policy_label'      => array( __( 'Policy link text', 'clear-consent' ), 'text' ),
					'text_modal_title'       => array( __( 'Dialog title', 'clear-consent' ), 'text' ),
					'text_modal_intro'       => array( __( 'Dialog introduction', 'clear-consent' ), 'area' ),
					'text_always_on'         => array( __( '"Always on" label', 'clear-consent' ), 'text' ),
					'text_necessary_title'   => array( __( 'Necessary: title', 'clear-consent' ), 'text' ),
					'text_necessary_desc'    => array( __( 'Necessary: description', 'clear-consent' ), 'area' ),
					'text_preferences_title' => array( __( 'Preferences: title', 'clear-consent' ), 'text' ),
					'text_preferences_desc'  => array( __( 'Preferences: description', 'clear-consent' ), 'area' ),
					'text_statistics_title'  => array( __( 'Statistics: title', 'clear-consent' ), 'text' ),
					'text_statistics_desc'   => array( __( 'Statistics: description', 'clear-consent' ), 'area' ),
					'text_marketing_title'   => array( __( 'Marketing: title', 'clear-consent' ), 'text' ),
					'text_marketing_desc'    => array( __( 'Marketing: description', 'clear-consent' ), 'area' ),
					'text_iframe'            => array( __( 'Blocked embed message', 'clear-consent' ), 'area' ),
					'text_iframe_button'     => array( __( 'Blocked embed button', 'clear-consent' ), 'text' ),
					'text_float_label'       => array( __( 'Settings button label', 'clear-consent' ), 'text' ),
				);
				foreach ( $fields as $key => $field ) {
					self::row_open( $field[0] );
					if ( 'area' === $field[1] ) {
						self::textarea( $key, 2 );
					} else {
						self::text( $key );
					}
					self::row_close();
				}
				?>
			</table>

			<?php submit_button(); ?>
		</form>

		<hr>
		<h2><?php esc_html_e( 'Ask everyone again', 'clear-consent' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %d: current policy version */
				esc_html__( 'Current policy version: %d. Raise it after adding a new tracker or changing what a category covers, so existing visitors are asked for consent again.', 'clear-consent' ),
				(int) CLRC_Settings::get( 'policy_version' )
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="clrc_bump_version">
			<?php wp_nonce_field( 'clrc_bump_version' ); ?>
			<?php submit_button( __( 'Raise policy version', 'clear-consent' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	private static function render_log(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per_page = 50;
		$result   = CLRC_Log::query( $search, $page, $per_page );
		$pages    = (int) ceil( $result['total'] / $per_page );
		$failed   = (int) get_option( 'clrc_log_last_error', 0 );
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
		$labels   = array(
			'accept_all' => __( 'Accepted all', 'clear-consent' ),
			'reject_all' => __( 'Rejected all', 'clear-consent' ),
			'custom'     => __( 'Custom choice', 'clear-consent' ),
		);
		?>
		<form method="get" style="margin:16px 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<input type="hidden" name="tab" value="log">
			<label class="screen-reader-text" for="clrc-search"><?php esc_html_e( 'Search by consent ID', 'clear-consent' ); ?></label>
			<input type="search" id="clrc-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Consent ID', 'clear-consent' ); ?>" class="regular-text">
			<?php submit_button( __( 'Search', 'clear-consent' ), 'secondary', '', false ); ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clrc_export_log' ), 'clrc_export_log' ) ); ?>"><?php esc_html_e( 'Export CSV', 'clear-consent' ); ?></a>
			<span style="margin-left:auto">
				<?php
				/* translators: %s: number of records */
				printf( esc_html( _n( '%s record', '%s records', $result['total'], 'clear-consent' ) ), esc_html( number_format_i18n( $result['total'] ) ) );
				?>
			</span>
		</form>

		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date (UTC)', 'clear-consent' ); ?></th>
					<th><?php esc_html_e( 'Consent ID', 'clear-consent' ); ?></th>
					<th><?php esc_html_e( 'Action', 'clear-consent' ); ?></th>
					<th><?php esc_html_e( 'Allowed', 'clear-consent' ); ?></th>
					<th><?php esc_html_e( 'Policy version', 'clear-consent' ); ?></th>
					<th><?php esc_html_e( 'Page', 'clear-consent' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $result['rows'] ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No consent records yet.', 'clear-consent' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $result['rows'] as $row ) : ?>
				<?php
				$choices = json_decode( $row['choices'], true );
				$allowed = array_keys( array_filter( is_array( $choices ) ? $choices : array() ) );
				?>
				<tr>
					<td><?php echo esc_html( $row['created_at'] ); ?></td>
					<td><code><?php echo esc_html( $row['consent_id'] ); ?></code></td>
					<td><?php echo esc_html( $labels[ $row['action'] ] ?? $row['action'] ); ?></td>
					<td><?php echo esc_html( $allowed ? implode( ', ', $allowed ) : __( 'Necessary only', 'clear-consent' ) ); ?></td>
					<td><?php echo esc_html( $row['policy_version'] ); ?></td>
					<td><?php echo esc_html( $row['url'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $page,
							'total'   => $pages,
						)
					)
				);
				?>
			</div></div>
		<?php endif; ?>
		<?php
	}
}

<?php
/**
 * Settings page: WooCommerce → SMS (Gateway, Notifications, Logs).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
class ParsiSMS_Admin {

	const SLUG = 'parsisms';
	const CAP  = 'manage_woocommerce';

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Notice to show after saving.
	 *
	 * @var string
	 */
	private static $notice = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'privacy_content' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_parsisms_balance', array( __CLASS__, 'ajax_balance' ) );
		add_action( 'wp_ajax_parsisms_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_parsisms_log_detail', array( __CLASS__, 'ajax_log_detail' ) );
		add_action( 'wp_ajax_parsisms_templates', array( __CLASS__, 'ajax_templates' ) );
	}

	/**
	 * Submenu under WooCommerce.
	 */
	public static function menu() {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'ParsiSMS', 'parsisms' ),
			__( 'ParsiSMS', 'parsisms' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( 'load-' . self::$hook, array( __CLASS__, 'handle_post' ) );
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy).
	 */
	public static function privacy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'ParsiSMS', 'parsisms' ),
			wp_kses_post(
				wpautop(
					__( 'When you place an order, your mobile number and the order details used in the SMS (such as your name, order number, total and tracking code) are sent to our SMS provider, Kavenegar (kavenegar.com), to deliver order notifications. A log of sent messages, including the mobile number, is kept on this site for 90 days.', 'parsisms' )
				)
			)
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $tab, array( 'gateway', 'notifications', 'logs' ), true ) ) {
			return $tab;
		}
		return ParsiSMS_Gateway::active()->is_configured() ? 'notifications' : 'gateway';
	}

	/**
	 * Tab URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	private static function url( $tab, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Enqueue assets on our page only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'parsisms-admin', PARSISMS_URL . 'assets/admin.css', array(), PARSISMS_VERSION );
		wp_add_inline_style( 'parsisms-admin', ':root{--parsisms-accent:' . esc_attr( self::accent() ) . ';}' );
		wp_enqueue_script( 'parsisms-admin', PARSISMS_URL . 'assets/admin.js', array(), PARSISMS_VERSION, true );
		wp_localize_script(
			'parsisms-admin',
			'parsismsAdmin',
			array(
				'ajax'       => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'parsisms_admin' ),
				'configured' => ParsiSMS_Gateway::active()->is_configured(),
				'i18n'       => array(
					'checking'    => __( 'Checking…', 'parsisms' ),
					'connected'   => __( 'Connected', 'parsisms' ),
					'notConnected'=> __( 'Not connected', 'parsisms' ),
					/* translators: %s: balance amount */
					'balance'     => __( 'Balance: %s Toman', 'parsisms' ),
					'sending'     => __( 'Sending…', 'parsisms' ),
					'error'       => __( 'Request failed.', 'parsisms' ),
					'loading'     => __( 'Loading…', 'parsisms' ),
					'confirmClear'=> __( 'Delete all SMS logs?', 'parsisms' ),
					'notSet'      => __( 'No template', 'parsisms' ),
					'messageId'   => __( 'Message ID', 'parsisms' ),
					'attempts'    => __( 'Attempts', 'parsisms' ),
					'values'      => __( 'Sent values', 'parsisms' ),
					'request'     => __( 'Request', 'parsisms' ),
					'response'    => __( 'Response', 'parsisms' ),
				),
			)
		);
	}

	/**
	 * Accent colour from the user's admin colour scheme.
	 *
	 * @return string
	 */
	private static function accent() {
		global $_wp_admin_css_colors;
		$scheme = get_user_option( 'admin_color' );
		$scheme = $scheme ? $scheme : 'fresh';
		if ( isset( $_wp_admin_css_colors[ $scheme ]->colors[2] ) ) {
			return $_wp_admin_css_colors[ $scheme ]->colors[2];
		}
		return '#2271b1';
	}

	/**
	 * Save forms.
	 */
	public static function handle_post() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) || empty( $_POST['parsisms_action'] ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['parsisms_action'] ) );
		check_admin_referer( 'parsisms_' . $action );

		if ( 'gateway' === $action ) {
			$key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
			if ( '' !== $key ) {
				ParsiSMS_Settings::update( array( 'api_key' => $key ) );
			}
			delete_transient( 'parsisms_balance' );
			delete_transient( 'parsisms_templates_' . ParsiSMS_Gateway::active()->id() );

			// Check the key right away so the result shows next to the form.
			$balance = ParsiSMS_Gateway::active()->balance();
			if ( $balance['ok'] ) {
				set_transient( 'parsisms_balance', $balance, 10 * MINUTE_IN_SECONDS );
				self::flash(
					'success',
					/* translators: %s: balance */
					sprintf( __( 'Connected to Kavenegar. Balance: %s Toman.', 'parsisms' ), number_format_i18n( $balance['amount'] ) ),
					true
				);
			} else {
				/* translators: %s: error message */
				self::flash( 'error', sprintf( __( 'Key saved, but the connection failed: %s', 'parsisms' ), $balance['error'] ) );
			}
			wp_safe_redirect( self::url( 'gateway' ) );
			exit;
		}

		if ( 'notifications' === $action ) {
			$posted = isset( $_POST['events'] ) && is_array( $_POST['events'] ) ? map_deep( wp_unslash( $_POST['events'] ), 'sanitize_text_field' ) : array();
			$events = array();
			foreach ( ParsiSMS_Settings::event_definitions() as $key => $def ) {
				$in              = isset( $posted[ $key ] ) && is_array( $posted[ $key ] ) ? $posted[ $key ] : array();
				$events[ $key ] = array(
					'enabled'  => ! empty( $in['enabled'] ),
					'template' => mb_substr( sanitize_text_field( $in['template'] ?? '' ), 0, 100 ),
					'tokens'   => self::sanitize_tokens( $in['tokens'] ?? array(), $def['context'] ),
				);
			}
			ParsiSMS_Settings::update(
				array(
					'events'       => $events,
					'admin_phones' => sanitize_text_field( wp_unslash( $_POST['admin_phones'] ?? '' ) ),
				)
			);
			self::redirect( 'notifications' );
		}

		if ( 'clear_logs' === $action ) {
			ParsiSMS_Logger::clear();
			self::redirect( 'logs' );
		}
	}

	/**
	 * Keep only valid slot → variable pairs.
	 *
	 * @param mixed  $tokens  Posted tokens.
	 * @param string $context order|product.
	 * @return array
	 */
	private static function sanitize_tokens( $tokens, $context ) {
		$slots = ParsiSMS_Gateway::active()->slots();
		$vars  = ParsiSMS_Variables::for_context( $context );
		$out   = array();
		foreach ( $slots as $slot => $info ) {
			$var = isset( $tokens[ $slot ] ) ? sanitize_key( $tokens[ $slot ] ) : '';
			if ( '' === $var || ! isset( $vars[ $var ] ) ) {
				continue;
			}
			$out[ $slot ] = $var;
		}
		return $out;
	}

	/**
	 * Store a one-time notice for the current user.
	 *
	 * @param string $type      success|error.
	 * @param string $message   Text.
	 * @param bool   $next_step Add a link to the Notifications tab.
	 */
	private static function flash( $type, $message, $next_step = false ) {
		set_transient(
			'parsisms_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
				'next'    => $next_step,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Redirect after save.
	 *
	 * @param string $tab Tab.
	 */
	private static function redirect( $tab ) {
		wp_safe_redirect( self::url( $tab, array( 'saved' => 1 ) ) );
		exit;
	}

	/**
	 * Page markup.
	 */
	public static function render() {
		$tab  = self::tab();
		$tabs = array(
			'gateway'       => __( 'Gateway', 'parsisms' ),
			'notifications' => __( 'Notifications', 'parsisms' ),
			'logs'          => __( 'Logs', 'parsisms' ),
		);
		?>
		<div class="wrap parsisms">
			<h1 class="parsisms-title"><?php esc_html_e( 'ParsiSMS', 'parsisms' ); ?></h1>
			<?php // Other plugins' notices are moved here by WordPress, above our tabs and away from our layout. ?>
			<hr class="wp-header-end">

			<nav class="parsisms-tabs">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $id ) ); ?>" class="<?php echo $id === $tab ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<button type="button" class="parsisms-pill" data-parsisms-status title="<?php esc_attr_e( 'Check again', 'parsisms' ); ?>"><?php echo ParsiSMS_Gateway::active()->is_configured() ? esc_html__( 'Checking…', 'parsisms' ) : esc_html__( 'Not connected', 'parsisms' ); ?></button>
			</nav>

			<?php
			$flash = get_transient( 'parsisms_notice_' . get_current_user_id() );
			if ( is_array( $flash ) ) :
				delete_transient( 'parsisms_notice_' . get_current_user_id() );
				?>
				<div class="notice notice-<?php echo 'error' === $flash['type'] ? 'error' : 'success'; ?> inline parsisms-saved"><p>
					<?php echo esc_html( $flash['message'] ); ?>
					<?php if ( ! empty( $flash['next'] ) ) : ?>
						<a href="<?php echo esc_url( self::url( 'notifications' ) ); ?>"><?php esc_html_e( 'Next: set up notifications →', 'parsisms' ); ?></a>
					<?php endif; ?>
				</p></div>
			<?php elseif ( ! empty( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<?php // "inline" keeps WordPress from moving this notice; it belongs under the tabs. ?>
				<div class="notice notice-success inline is-dismissible parsisms-saved"><p><?php esc_html_e( 'Settings saved.', 'parsisms' ); ?></p></div>
			<?php endif; ?>

			<?php
			if ( 'gateway' === $tab ) {
				self::render_gateway();
			} elseif ( 'notifications' === $tab ) {
				self::render_notifications();
			} else {
				self::render_logs();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Gateway tab.
	 */
	private static function render_gateway() {
		$gateway = ParsiSMS_Gateway::active();
		$key     = (string) ParsiSMS_Settings::get( 'api_key' );
		$hint    = '' !== $key ? '••••••' . substr( $key, -4 ) : '';
		?>
		<?php if ( ! $gateway->is_configured() ) : ?>
			<div class="parsisms-card parsisms-steps">
				<h2><?php esc_html_e( 'Get started in three steps', 'parsisms' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Copy your API key from the Kavenegar panel and save it below.', 'parsisms' ); ?></li>
					<li><?php esc_html_e( 'In Notifications, turn on the messages you need and pick a template for each.', 'parsisms' ); ?></li>
					<li><?php esc_html_e( 'Use "Test with latest order" on each message to see it on your phone.', 'parsisms' ); ?></li>
				</ol>
			</div>
		<?php endif; ?>

		<form method="post" class="parsisms-card" autocomplete="off">
			<?php wp_nonce_field( 'parsisms_gateway' ); ?>
			<input type="hidden" name="parsisms_action" value="gateway">
			<h2><?php echo esc_html( $gateway->name() ); ?></h2>
			<div class="parsisms-field">
				<label for="parsisms-api-key"><?php esc_html_e( 'API key', 'parsisms' ); ?></label>
				<?php // A text field (not password) so browsers never autofill a saved login password into it. ?>
				<input type="text" id="parsisms-api-key" name="api_key" class="regular-text" dir="ltr"
					autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore
					placeholder="<?php echo esc_attr( $hint ? $hint : __( 'Paste your API key', 'parsisms' ) ); ?>">
				<p class="description">
					<?php
					echo $hint
						? esc_html__( 'A key is saved. To change it, paste the new key.', 'parsisms' )
						: esc_html__( 'Kavenegar panel → Account settings → API key.', 'parsisms' );
					?>
				</p>
			</div>
			<p class="parsisms-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'parsisms' ); ?></button>
			</p>
		</form>

		<?php
	}

	/**
	 * Notifications tab.
	 */
	private static function render_notifications() {
		$defs      = ParsiSMS_Settings::event_definitions();
		$gateway   = ParsiSMS_Gateway::active();
		$templates = $gateway->cached_templates();
		$groups    = array(
			'customer' => __( 'Customer', 'parsisms' ),
			'admin'    => __( 'Store manager', 'parsisms' ),
		);
		$order     = self::sample_object( 'order' );
		$product   = self::sample_object( 'product' );
		$data      = array(
			'templates' => is_array( $templates ) ? $templates : null,
			'slots'     => $gateway->slots(),
			'labels'    => wp_list_pluck( ParsiSMS_Variables::definitions(), 'label' ),
			'samples'   => array(
				'order'   => $order ? ParsiSMS_Variables::values( $order ) : null,
				'product' => $product ? ParsiSMS_Variables::values( $product ) : null,
			),
		);
		?>
		<script type="application/json" id="parsisms-data"><?php echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<?php if ( ! ParsiSMS_Gateway::active()->is_configured() ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Messages will not be sent until the gateway is set up.', 'parsisms' ); ?>
				<a href="<?php echo esc_url( self::url( 'gateway' ) ); ?>"><?php esc_html_e( 'Set up gateway', 'parsisms' ); ?></a>
			</p></div>
		<?php elseif ( is_array( $templates ) ) : ?>
			<div class="parsisms-tplbar">
				<span>
					<?php
					/* translators: %d: number of templates */
					echo esc_html( sprintf( _n( '%d template loaded from your Kavenegar account.', '%d templates loaded from your Kavenegar account.', count( $templates ), 'parsisms' ), count( $templates ) ) );
					?>
				</span>
				<button type="button" class="button-link" data-parsisms-refresh><?php esc_html_e( 'Refresh list', 'parsisms' ); ?></button>
			</div>
		<?php else : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Could not load templates from Kavenegar. You can type template names instead.', 'parsisms' ); ?>
				<button type="button" class="button-link" data-parsisms-refresh><?php esc_html_e( 'Try again', 'parsisms' ); ?></button>
			</p></div>
		<?php endif; ?>

		<form method="post" class="parsisms-events">
			<?php wp_nonce_field( 'parsisms_notifications' ); ?>
			<input type="hidden" name="parsisms_action" value="notifications">

			<?php foreach ( $groups as $group => $title ) : ?>
				<section class="parsisms-card parsisms-group">
					<h2><?php echo esc_html( $title ); ?></h2>

					<?php if ( 'admin' === $group ) : ?>
						<div class="parsisms-field">
							<label for="parsisms-admin-phones"><?php esc_html_e( 'Manager mobile numbers', 'parsisms' ); ?></label>
							<input type="text" id="parsisms-admin-phones" name="admin_phones" class="large-text" dir="ltr"
								value="<?php echo esc_attr( (string) ParsiSMS_Settings::get( 'admin_phones' ) ); ?>" placeholder="09121234567, 09351234567">
							<p class="description"><?php esc_html_e( 'Separate numbers with commas.', 'parsisms' ); ?></p>
						</div>
					<?php endif; ?>

					<?php
					foreach ( $defs as $key => $def ) {
						if ( $group === $def['group'] ) {
							self::render_event_row( $key, $def, $templates );
						}
					}
					?>
				</section>
			<?php endforeach; ?>

			<div class="parsisms-savebar">
				<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save changes', 'parsisms' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * One event row.
	 *
	 * @param string     $key       Event key.
	 * @param array      $def       Definition.
	 * @param array|null $templates Account templates, or null when they could not be listed.
	 */
	private static function render_event_row( $key, array $def, $templates ) {
		$config = ParsiSMS_Settings::event( $key );
		$slots  = ParsiSMS_Gateway::active()->slots();
		$vars   = ParsiSMS_Variables::for_context( $def['context'] );
		$name   = 'events[' . $key . ']';
		$id     = 'parsisms-ev-' . $key;
		?>
		<div class="parsisms-event<?php echo $config['enabled'] ? ' is-on' : ''; ?>" data-event="<?php echo esc_attr( $key ); ?>" data-context="<?php echo esc_attr( $def['context'] ); ?>">
			<div class="parsisms-event__head">
				<label class="parsisms-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $config['enabled'] ); ?>
						aria-label="<?php /* translators: %s: message name */ echo esc_attr( sprintf( __( 'Send: %s', 'parsisms' ), $def['label'] ) ); ?>">
					<span class="parsisms-switch__ui" aria-hidden="true"></span>
				</label>
				<button type="button" class="parsisms-event__toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>">
					<span class="parsisms-event__label"><?php echo esc_html( $def['label'] ); ?></span>
					<span class="parsisms-event__summary" dir="ltr"><?php echo $config['template'] ? esc_html( $config['template'] ) : esc_html__( 'No template', 'parsisms' ); ?></span>
					<span class="parsisms-event__chevron" aria-hidden="true"></span>
				</button>
			</div>

			<div class="parsisms-event__body" id="<?php echo esc_attr( $id ); ?>" hidden>
				<div class="parsisms-field">
					<label for="<?php echo esc_attr( $id ); ?>-tpl"><?php esc_html_e( 'Template', 'parsisms' ); ?></label>
					<?php if ( is_array( $templates ) ) : ?>
						<select id="<?php echo esc_attr( $id ); ?>-tpl" name="<?php echo esc_attr( $name ); ?>[template]" dir="ltr" data-template>
							<option value=""><?php esc_html_e( '— Choose a template —', 'parsisms' ); ?></option>
							<?php
							$found = false;
							foreach ( $templates as $tpl_name => $tpl ) {
								if ( 'Approved' !== $tpl['status'] && $tpl_name !== $config['template'] ) {
									continue;
								}
								$found = $found || $tpl_name === $config['template'];
								printf( '<option value="%1$s" %2$s>%1$s</option>', esc_attr( $tpl_name ), selected( $config['template'], $tpl_name, false ) );
							}
							if ( ! $found && '' !== $config['template'] ) {
								printf(
									'<option value="%1$s" selected>%1$s %2$s</option>',
									esc_attr( $config['template'] ),
									esc_html__( '(not found in account)', 'parsisms' )
								);
							}
							?>
						</select>
					<?php else : ?>
						<input type="text" id="<?php echo esc_attr( $id ); ?>-tpl" name="<?php echo esc_attr( $name ); ?>[template]" dir="ltr" data-template
							value="<?php echo esc_attr( $config['template'] ); ?>" placeholder="<?php esc_attr_e( 'Template name', 'parsisms' ); ?>">
					<?php endif; ?>
				</div>

				<div class="parsisms-slots">
					<?php foreach ( $slots as $slot => $info ) : ?>
						<div class="parsisms-slot" data-slot-row="<?php echo esc_attr( $slot ); ?>">
							<code dir="ltr"><?php echo esc_html( $info['label'] ); ?></code>
							<select name="<?php echo esc_attr( $name ); ?>[tokens][<?php echo esc_attr( $slot ); ?>]" data-slot="<?php echo esc_attr( $slot ); ?>" aria-label="<?php echo esc_attr( $info['label'] ); ?>">
								<option value="">—</option>
								<?php
								foreach ( $vars as $var => $v ) {
									printf(
										'<option value="%s" %s>%s</option>',
										esc_attr( $var ),
										selected( isset( $config['tokens'][ $slot ] ) ? $config['tokens'][ $slot ] : '', $var, false ),
										esc_html( $v['label'] )
									);
								}
								?>
							</select>
						</div>
					<?php endforeach; ?>
					<p class="description parsisms-slots__note" data-space-note>
						<?php esc_html_e( 'Spaces are sent as half-spaces (ZWNJ) in', 'parsisms' ); ?>
						<code dir="ltr">%token</code> <code dir="ltr">%token2</code> <code dir="ltr">%token3</code>
						<?php esc_html_e( '(Kavenegar does not allow spaces there).', 'parsisms' ); ?>
					</p>
				</div>

				<div class="parsisms-preview" data-preview-box hidden>
					<div class="parsisms-preview__head">
						<?php echo 'product' === $def['context'] ? esc_html__( 'Preview with your latest product', 'parsisms' ) : esc_html__( 'Preview with your latest order', 'parsisms' ); ?>
					</div>
					<div class="parsisms-preview__text" data-preview></div>
					<p class="parsisms-preview__warn" data-preview-warn hidden><?php esc_html_e( 'Choose a value for every token used in the template, or the gateway will reject the message.', 'parsisms' ); ?></p>
				</div>

				<div class="parsisms-test-row">
					<input type="text" dir="ltr" placeholder="09xxxxxxxxx" data-test-phone value="<?php echo esc_attr( (string) current( ParsiSMS_Settings::admin_phones() ) ); ?>" aria-label="<?php esc_attr_e( 'Mobile', 'parsisms' ); ?>">
					<button type="button" class="button" data-parsisms-test="event">
						<?php echo 'product' === $def['context'] ? esc_html__( 'Test with latest product', 'parsisms' ) : esc_html__( 'Test with latest order', 'parsisms' ); ?>
					</button>
					<span class="parsisms-result" role="status" aria-live="polite"></span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Logs tab.
	 */
	private static function render_logs() {
		// phpcs:disable WordPress.Security.NonceVerification
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$event  = isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$per_page = 30;
		$result   = ParsiSMS_Logger::query(
			array(
				'status'   => $status,
				'event'    => $event,
				'search'   => $search,
				'page'     => $paged,
				'per_page' => $per_page,
			)
		);
		$pages    = (int) ceil( $result['total'] / $per_page );
		$defs     = ParsiSMS_Settings::event_definitions();
		$statuses = self::status_labels();
		?>
		<div class="parsisms-card">
			<form method="get" class="parsisms-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="tab" value="logs">
				<select name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'parsisms' ); ?></option>
					<?php foreach ( $statuses as $id => $label ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $status, $id ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="event">
					<option value=""><?php esc_html_e( 'All messages', 'parsisms' ); ?></option>
					<?php foreach ( $defs as $id => $def ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $event, $id ); ?>><?php echo esc_html( $def['label'] ); ?></option>
					<?php endforeach; ?>
					<option value="test" <?php selected( $event, 'test' ); ?>><?php esc_html_e( 'Test', 'parsisms' ); ?></option>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Mobile or order number', 'parsisms' ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'parsisms' ); ?></button>
			</form>

			<?php if ( ! $result['rows'] ) : ?>
				<p class="parsisms-empty"><?php esc_html_e( 'No messages yet.', 'parsisms' ); ?></p>
			<?php else : ?>
				<table class="parsisms-log widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'parsisms' ); ?></th>
							<th><?php esc_html_e( 'Recipient', 'parsisms' ); ?></th>
							<th><?php esc_html_e( 'Message', 'parsisms' ); ?></th>
							<th><?php esc_html_e( 'Order', 'parsisms' ); ?></th>
							<th><?php esc_html_e( 'Status', 'parsisms' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $result['rows'] as $row ) : ?>
							<?php
							$label = isset( $defs[ $row['event'] ] ) ? $defs[ $row['event'] ]['label'] : ( 'test' === $row['event'] ? __( 'Test', 'parsisms' ) : $row['event'] );
							$order = $row['order_id'] ? wc_get_order( (int) $row['order_id'] ) : null;
							?>
							<tr class="parsisms-log__row" data-log="<?php echo esc_attr( $row['id'] ); ?>" tabindex="0">
								<td dir="ltr"><?php echo esc_html( ParsiSMS_Jalali::format( strtotime( $row['created_at'] . ' UTC' ), true ) ); ?></td>
								<td dir="ltr"><?php echo esc_html( $row['recipient'] ); ?></td>
								<td><?php echo esc_html( $label ); ?> <code dir="ltr"><?php echo esc_html( $row['template'] ); ?></code></td>
								<td>
									<?php if ( $order ) : ?>
										<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
									<?php else : ?>
										—
									<?php endif; ?>
								</td>
								<td>
									<span class="parsisms-status parsisms-status--<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $statuses[ $row['status'] ] ?? $row['status'] ); ?></span>
									<?php if ( $row['error'] && 'sent' !== $row['status'] ) : ?>
										<div class="parsisms-log__error"><?php echo esc_html( $row['error'] ); ?></div>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $pages > 1 ) : ?>
					<div class="parsisms-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $paged,
									'total'   => $pages,
								)
							)
						);
						?>
					</div>
				<?php endif; ?>

				<form method="post" class="parsisms-clear">
					<?php wp_nonce_field( 'parsisms_clear_logs' ); ?>
					<input type="hidden" name="parsisms_action" value="clear_logs">
					<button type="submit" class="button-link button-link-delete" data-confirm><?php esc_html_e( 'Delete all logs', 'parsisms' ); ?></button>
					<span class="description"><?php esc_html_e( 'Logs older than 90 days are deleted automatically.', 'parsisms' ); ?></span>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	private static function status_labels() {
		return array(
			'queued'  => __( 'Queued', 'parsisms' ),
			'sending' => __( 'Sending', 'parsisms' ),
			'sent'    => __( 'Sent', 'parsisms' ),
			'failed'  => __( 'Failed', 'parsisms' ),
			'skipped' => __( 'Skipped', 'parsisms' ),
		);
	}

	/**
	 * Ajax permission check.
	 */
	private static function ajax_guard() {
		check_ajax_referer( 'parsisms_admin', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'parsisms' ) ), 403 );
		}
	}

	/**
	 * Balance / connection check (cached 10 minutes unless forced).
	 */
	public static function ajax_balance() {
		self::ajax_guard();
		$force  = ! empty( $_POST['force'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$cached = $force ? false : get_transient( 'parsisms_balance' );
		if ( false === $cached ) {
			$cached = ParsiSMS_Gateway::active()->balance();
			if ( $cached['ok'] ) {
				set_transient( 'parsisms_balance', $cached, 10 * MINUTE_IN_SECONDS );
			}
		}
		if ( ! $cached['ok'] ) {
			wp_send_json_error( array( 'message' => $cached['error'] ) );
		}
		wp_send_json_success( array( 'amount' => number_format_i18n( $cached['amount'] ) ) );
	}

	/**
	 * Test send with a row's current (unsaved) settings and the latest order/product.
	 */
	public static function ajax_test() {
		self::ajax_guard();
		// phpcs:disable WordPress.Security.NonceVerification
		$phone    = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
		$template = sanitize_text_field( wp_unslash( $_POST['template'] ?? '' ) );
		// phpcs:enable

		if ( '' === $template ) {
			wp_send_json_error( array( 'message' => __( 'Choose a template first.', 'parsisms' ) ) );
		}
		$normal = ParsiSMS_Phone::normalize( $phone );
		if ( ! $normal ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid mobile number.', 'parsisms' ) ) );
		}

		$event = sanitize_key( wp_unslash( $_POST['event'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$defs  = ParsiSMS_Settings::event_definitions();
		if ( ! isset( $defs[ $event ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown message.', 'parsisms' ) ) );
		}
		$tokens = self::sanitize_tokens( isset( $_POST['tokens'] ) && is_array( $_POST['tokens'] ) ? map_deep( wp_unslash( $_POST['tokens'] ), 'sanitize_key' ) : array(), $defs[ $event ]['context'] ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in ajax_guard().
		$object = self::sample_object( $defs[ $event ]['context'] );
		if ( ! $object ) {
			wp_send_json_error( array( 'message' => 'product' === $defs[ $event ]['context'] ? __( 'No product found to test with.', 'parsisms' ) : __( 'No order found to test with.', 'parsisms' ) ) );
		}
		$values = ParsiSMS_Sender::build_values( $object, $tokens );

		$log_id = ParsiSMS_Logger::insert(
			array(
				'event'     => 'test',
				'recipient' => $normal,
				'template'  => $template,
				'status'    => 'queued',
				'params'    => array( 'values' => $values ),
			)
		);
		$row = ParsiSMS_Sender::process( $log_id );

		if ( $row && 'sent' === $row['status'] ) {
			delete_transient( 'parsisms_balance' );
			wp_send_json_success( array( 'message' => __( 'Sent. Check the phone.', 'parsisms' ) ) );
		}
		/* translators: %s: error message */
		wp_send_json_error( array( 'message' => sprintf( __( 'Failed: %s', 'parsisms' ), $row ? $row['error'] : '' ) ) );
	}

	/**
	 * Latest order or product to fill test values.
	 *
	 * @param string $context order|product.
	 * @return WC_Order|WC_Product|null
	 */
	private static function sample_object( $context ) {
		if ( 'product' === $context ) {
			$products = wc_get_products(
				array(
					'limit'   => 1,
					'orderby' => 'date',
					'order'   => 'DESC',
					'status'  => 'publish',
				)
			);
			return $products ? $products[0] : null;
		}
		$orders = wc_get_orders(
			array(
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'type'    => 'shop_order',
			)
		);
		return $orders ? $orders[0] : null;
	}

	/**
	 * Reload templates from the gateway.
	 */
	public static function ajax_templates() {
		self::ajax_guard();
		$gateway   = ParsiSMS_Gateway::active();
		$templates = $gateway->templates();
		if ( is_wp_error( $templates ) ) {
			delete_transient( 'parsisms_templates_' . $gateway->id() );
			wp_send_json_error( array( 'message' => $templates->get_error_message() ) );
		}
		set_transient( 'parsisms_templates_' . $gateway->id(), $templates, 12 * HOUR_IN_SECONDS );
		wp_send_json_success( array( 'count' => count( $templates ) ) );
	}

	/**
	 * Raw request/response of one log row.
	 */
	public static function ajax_log_detail() {
		self::ajax_guard();
		$row = ParsiSMS_Logger::get( absint( $_POST['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Not found.', 'parsisms' ) ) );
		}
		$pretty = static function ( $value ) {
			if ( is_string( $value ) ) {
				$decoded = json_decode( $value, true );
				$value   = null === $decoded ? $value : $decoded;
			}
			return null === $value || '' === $value ? '—' : wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		};
		wp_send_json_success(
			array(
				'values'     => $pretty( $row['params']['values'] ?? null ),
				'request'    => $pretty( $row['request'] ),
				'response'   => $pretty( $row['response'] ),
				'message_id' => $row['message_id'] ? $row['message_id'] : '—',
				'attempts'   => (int) $row['attempts'],
			)
		);
	}
}

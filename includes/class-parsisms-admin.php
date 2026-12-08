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
		add_action( 'wp_ajax_parsisms_create_template', array( __CLASS__, 'ajax_create_template' ) );
		add_action( 'wp_ajax_parsisms_templates_status', array( __CLASS__, 'ajax_templates_status' ) );
		add_action( 'wp_ajax_parsisms_delete_template', array( __CLASS__, 'ajax_delete_template' ) );
		add_action( 'wp_ajax_parsisms_template_lookup', array( __CLASS__, 'ajax_template_lookup' ) );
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
					/* translators: %s: SMS provider name */
					sprintf( __( 'When you place an order, your mobile number and the order details used in the SMS (such as your name, order number, total and tracking code) are sent to our SMS provider, %s, to deliver order notifications. A log of sent messages, including the mobile number, is kept on this site for 90 days.', 'parsisms' ), ParsiSMS_Gateway::active()->name() )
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
		wp_enqueue_style( 'parsisms-admin', PARSISMS_URL . 'assets/admin.css', array(), parsisms_asset_version( 'admin.css' ) );
		wp_add_inline_style( 'parsisms-admin', ':root{--parsisms-accent:' . esc_attr( self::accent() ) . ';}' );
		wp_enqueue_script( 'parsisms-admin', PARSISMS_URL . 'assets/admin.js', array(), parsisms_asset_version( 'admin.js' ), true );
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
					'sending'     => __( 'Sending…', 'parsisms' ),
					'error'       => __( 'Request failed.', 'parsisms' ),
					'loading'     => __( 'Loading…', 'parsisms' ),
					/* translators: %s: template title and id */
					'confirmDel'  => __( 'Delete the rejected template “%s” from your SMS panel? This cannot be undone.', 'parsisms' ),
					/* translators: %d: number of other messages */
					'confirmDelUsed' => __( '%d other messages use it too and will be left without a template.', 'parsisms' ),
					'edNew'       => __( 'New template for the panel', 'parsisms' ),
					/* translators: %s: template title and id */
					'edEdit'      => __( 'Edit template: %s', 'parsisms' ),
					/* translators: 1: number of characters, 2: number of SMS parts */
					'count'       => __( '%1$s characters, %2$s SMS (before values are filled in)', 'parsisms' ),
					'fetching'    => __( 'Fetching…', 'parsisms' ),
					'deleting'    => __( 'Deleting…', 'parsisms' ),
					'confirmClear'=> __( 'Delete all SMS logs?', 'parsisms' ),
					'notSet'      => __( 'No template', 'parsisms' ),
					'waiting'     => __( '(waiting for approval)', 'parsisms' ),
					'rejected'    => __( '(rejected)', 'parsisms' ),
					'stateWait'   => __( 'Waiting for the panel to approve this template. This page checks again every minute.', 'parsisms' ),
					/* translators: %s: reason from the panel */
					'stateNo'     => __( 'The panel rejected this template: %s', 'parsisms' ),
					'stateFix'    => __( 'Fix it with “Edit this template” below and submit it again.', 'parsisms' ),
					'stateRej'    => __( 'The panel rejected this template.', 'parsisms' ),
					'stateNoBare' => __( 'The panel rejected this template. Edit it or choose another one.', 'parsisms' ),
					'stateOk'     => __( 'Approved by the panel. Messages can be sent with this template.', 'parsisms' ),
					'sumWait'     => __( 'waiting for approval', 'parsisms' ),
					'sumNo'       => __( 'rejected', 'parsisms' ),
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
			$id       = isset( $_POST['gateway'] ) ? sanitize_key( wp_unslash( $_POST['gateway'] ) ) : '';
			$gateways = ParsiSMS_Gateway::available();
			if ( ! isset( $gateways[ $id ] ) ) {
				$id = 'kavenegar';
			}
			$gateway = ParsiSMS_Gateway::get( $id );
			$posted  = isset( $_POST['credentials'][ $id ] ) && is_array( $_POST['credentials'][ $id ] ) ? map_deep( wp_unslash( $_POST['credentials'][ $id ] ), 'sanitize_text_field' ) : array();

			// Secrets are never printed back, so an empty secret field means "keep the saved one".
			$saved = ParsiSMS_Settings::credentials( $id );
			foreach ( $gateway->fields() as $key => $field ) {
				$value = isset( $posted[ $key ] ) ? trim( (string) $posted[ $key ] ) : '';
				if ( 'secret' === $field['type'] && '' === $value ) {
					continue;
				}
				$saved[ $key ] = $value;
			}
			$all        = ParsiSMS_Settings::get( 'credentials', array() );
			$all[ $id ] = $saved;
			ParsiSMS_Settings::update(
				array(
					'gateway'     => $id,
					'credentials' => $all,
				)
			);

			delete_transient( 'parsisms_balance' );
			delete_transient( $gateway->template_cache_key() );

			// Check the credentials right away so the result shows next to the form.
			if ( ! $gateway->is_configured() ) {
				self::flash( 'error', __( 'Saved. Fill in all fields to connect.', 'parsisms' ) );
			} else {
				$balance = $gateway->balance();
				if ( $balance['ok'] ) {
					set_transient( 'parsisms_balance', $balance, 10 * MINUTE_IN_SECONDS );
					/* translators: 1: gateway name, 2: balance text */
					self::flash( 'success', sprintf( __( 'Connected to %1$s. %2$s', 'parsisms' ), $gateway->name(), self::balance_label( $balance ) ), true );
				} else {
					/* translators: %s: error message */
					self::flash( 'error', sprintf( __( 'Saved, but the connection failed: %s', 'parsisms' ), $balance['error'] ) );
				}
			}
			wp_safe_redirect( self::url( 'gateway' ) );
			exit;
		}

		if ( 'notifications' === $action ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
			$posted = isset( $_POST['events'] ) && is_array( $_POST['events'] ) ? wp_unslash( $_POST['events'] ) : array();
			// phpcs:enable
			$events = array();
			foreach ( ParsiSMS_Settings::event_definitions() as $key => $def ) {
				$in             = isset( $posted[ $key ] ) && is_array( $posted[ $key ] ) ? $posted[ $key ] : array();
				$events[ $key ] = array(
					'enabled'  => ! empty( $in['enabled'] ),
					'template' => mb_substr( sanitize_text_field( isset( $in['template'] ) ? (string) $in['template'] : '' ), 0, 100 ),
					'text'     => mb_substr( sanitize_textarea_field( isset( $in['text'] ) ? (string) $in['text'] : '' ), 0, 1000 ),
					'tokens'   => self::sanitize_tokens( isset( $in['tokens'] ) ? $in['tokens'] : array(), $def['context'] ),
				);
			}
			ParsiSMS_Settings::set_events( ParsiSMS_Gateway::active()->id(), $events );
			ParsiSMS_Settings::update( array( 'admin_phones' => sanitize_text_field( wp_unslash( $_POST['admin_phones'] ?? '' ) ) ) );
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
	 * @param mixed  $tokens  Posted tokens (slot => variable).
	 * @param string $context order|product.
	 * @return array
	 */
	private static function sanitize_tokens( $tokens, $context ) {
		$vars = ParsiSMS_Variables::for_context( $context );
		$out  = array();
		if ( ! is_array( $tokens ) ) {
			return $out;
		}
		foreach ( $tokens as $slot => $var ) {
			$slot = (string) $slot;
			$var  = sanitize_key( (string) $var );
			if ( ! preg_match( '/^[A-Za-z0-9_]{1,40}$/', $slot ) || '' === $var || ! isset( $vars[ $var ] ) ) {
				continue;
			}
			$out[ $slot ] = $var;
		}
		return $out;
	}

	/**
	 * Balance as text, with the unit when the gateway reports one.
	 *
	 * @param array $balance balance() result.
	 * @return string
	 */
	private static function balance_label( array $balance ) {
		$amount = number_format_i18n( $balance['amount'], floor( $balance['amount'] ) == $balance['amount'] ? 0 : 2 ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
		$unit = isset( $balance['unit'] ) ? $balance['unit'] : '';
		if ( 'sms' === $unit ) {
			// Whole messages only: a fraction of a message cannot be sent.
			/* translators: %s: number of messages */
			return sprintf( __( 'Balance: %s SMS', 'parsisms' ), number_format_i18n( floor( $balance['amount'] ) ) );
		}
		if ( 'toman' === $unit ) {
			/* translators: %s: amount */
			return sprintf( __( 'Balance: %s Toman', 'parsisms' ), $amount );
		}
		if ( 'rial' === $unit ) {
			/* translators: %s: amount */
			return sprintf( __( 'Balance: %s Rial', 'parsisms' ), number_format_i18n( floor( $balance['amount'] ) ) );
		}
		/* translators: %s: amount */
		return sprintf( __( 'Balance: %s', 'parsisms' ), $amount );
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
		$active   = ParsiSMS_Gateway::active();
		$gateways = ParsiSMS_Gateway::available();
		?>
		<?php if ( ! $active->is_configured() ) : ?>
			<div class="parsisms-card parsisms-steps">
				<h2><?php esc_html_e( 'Get started in three steps', 'parsisms' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Choose your SMS panel and enter its connection details below.', 'parsisms' ); ?></li>
					<li><?php esc_html_e( 'In Notifications, turn on the messages you need and pick a template for each.', 'parsisms' ); ?></li>
					<li><?php esc_html_e( 'Use "Test with latest order" on each message to see it on your phone.', 'parsisms' ); ?></li>
				</ol>
			</div>
		<?php endif; ?>

		<form method="post" class="parsisms-card" autocomplete="off" data-gateway-form>
			<?php wp_nonce_field( 'parsisms_gateway' ); ?>
			<input type="hidden" name="parsisms_action" value="gateway">

			<h2><?php esc_html_e( 'SMS panel', 'parsisms' ); ?></h2>
			<div class="parsisms-gateways" role="radiogroup" aria-label="<?php esc_attr_e( 'SMS panel', 'parsisms' ); ?>">
				<?php foreach ( array_keys( $gateways ) as $id ) : ?>
					<?php $gw = ParsiSMS_Gateway::get( $id ); ?>
					<label class="parsisms-gateway">
						<input type="radio" name="gateway" value="<?php echo esc_attr( $id ); ?>" <?php checked( $id, $active->id() ); ?>>
						<span><?php echo esc_html( $gw->name() ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>

			<?php foreach ( array_keys( $gateways ) as $id ) : ?>
				<?php $gw = ParsiSMS_Gateway::get( $id ); ?>
				<div class="parsisms-gateway-fields" data-gateway-fields="<?php echo esc_attr( $id ); ?>" <?php echo $id === $active->id() ? '' : 'hidden'; ?>>
					<?php
					foreach ( $gw->fields() as $key => $field ) :
						$field_id = 'parsisms-' . $id . '-' . $key;
						$value    = $gw->credential( $key );
						$secret   = 'secret' === $field['type'];
						// Long API keys show their last 4 characters to tell them apart; short secrets (passwords) show nothing.
						$hint = $secret && '' !== $value ? '••••••' . ( strlen( $value ) >= 16 ? substr( $value, -4 ) : '' ) : '';
						?>
						<div class="parsisms-field">
							<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
							<?php // Secrets use a text field (not password) so browsers never autofill a login password into it, and are never printed back. ?>
							<input type="text" id="<?php echo esc_attr( $field_id ); ?>" name="credentials[<?php echo esc_attr( $id ); ?>][<?php echo esc_attr( $key ); ?>]"
								class="regular-text" dir="ltr" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore
								value="<?php echo $secret ? '' : esc_attr( $value ); ?>"
								placeholder="<?php echo esc_attr( $hint ? $hint : $field['placeholder'] ); ?>">
							<?php if ( $hint ) : ?>
								<p class="description"><?php esc_html_e( 'Saved. To change it, enter a new value.', 'parsisms' ); ?></p>
							<?php elseif ( '' !== $field['help'] ) : ?>
								<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>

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
		$vars      = array();
		foreach ( array( 'order', 'product' ) as $context ) {
			$vars[ $context ] = wp_list_pluck( ParsiSMS_Variables::for_context( $context ), 'label' );
		}
		$data = array(
			'gateway'   => $gateway->ui_config(),
			'templates' => is_array( $templates ) ? $templates : null,
			'vars'      => $vars,
			'labels'    => wp_list_pluck( ParsiSMS_Variables::definitions(), 'label' ),
			'samples'   => array(
				'order'   => $order ? ParsiSMS_Variables::values( $order ) : null,
				'product' => $product ? ParsiSMS_Variables::values( $product ) : null,
			),
		);
		?>
		<script type="application/json" id="parsisms-data"><?php echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<?php if ( ! $gateway->is_configured() ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Messages will not be sent until the gateway is set up.', 'parsisms' ); ?>
				<a href="<?php echo esc_url( self::url( 'gateway' ) ); ?>"><?php esc_html_e( 'Set up gateway', 'parsisms' ); ?></a>
			</p></div>
		<?php elseif ( is_array( $templates ) ) : ?>
			<div class="parsisms-tplbar">
				<span>
					<?php
					/* translators: 1: number of templates, 2: gateway name */
					echo esc_html( sprintf( _n( '%1$d template loaded from your %2$s account.', '%1$d templates loaded from your %2$s account.', count( $templates ), 'parsisms' ), count( $templates ), $gateway->name() ) );
					?>
				</span>
				<button type="button" class="button-link" data-parsisms-refresh><?php esc_html_e( 'Refresh list', 'parsisms' ); ?></button>
			</div>
		<?php elseif ( $gateway->lists_templates() ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				/* translators: %s: gateway name */
				echo esc_html( sprintf( __( 'Could not load templates from %s. You can enter them by hand instead.', 'parsisms' ), $gateway->name() ) );
				?>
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
							self::render_event_row( $key, $def, $gateway, $templates );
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
	 * One event row. Token fields are built in the browser from the template text.
	 *
	 * @param string           $key       Event key.
	 * @param array            $def       Definition.
	 * @param ParsiSMS_Gateway $gateway   Active gateway.
	 * @param array|null       $templates Account templates, or null when they are not listed.
	 */
	private static function render_event_row( $key, array $def, ParsiSMS_Gateway $gateway, $templates ) {
		$config = ParsiSMS_Settings::event( $key );
		$name   = 'events[' . $key . ']';
		$id     = 'parsisms-ev-' . $key;
		$syntax = $gateway->template_syntax();
		?>
		<div class="parsisms-event<?php echo $config['enabled'] ? ' is-on' : ''; ?>" data-event="<?php echo esc_attr( $key ); ?>" data-context="<?php echo esc_attr( $def['context'] ); ?>"
			data-name="<?php echo esc_attr( $name ); ?>" data-tokens="<?php echo esc_attr( wp_json_encode( (object) $config['tokens'] ) ); ?>">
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
					<label for="<?php echo esc_attr( $id ); ?>-tpl"><?php echo esc_html( $gateway->template_label() ); ?></label>
					<?php if ( is_array( $templates ) ) : ?>
						<select id="<?php echo esc_attr( $id ); ?>-tpl" name="<?php echo esc_attr( $name ); ?>[template]" dir="ltr" data-template>
							<option value=""><?php esc_html_e( '— Choose a template —', 'parsisms' ); ?></option>
							<?php
							$found = false;
							foreach ( $templates as $tpl_name => $tpl ) {
								$tpl_name = (string) $tpl_name; // Numeric ids (SMS.ir) come back as integer keys.
								$state    = isset( $tpl['state'] ) ? $tpl['state'] : ( empty( $tpl['approved'] ) ? '' : 'approved' );
								// Approved and waiting templates can be chosen. Rejected ones can be chosen where the
								// plugin can edit them, so they can be fixed; elsewhere they are listed only to show the reason.
								if ( empty( $tpl['approved'] ) && ! in_array( $state, array( 'pending', 'rejected' ), true ) && $tpl_name !== $config['template'] ) {
									continue;
								}
								$found = $found || $tpl_name === $config['template'];
								// Show the title too when the panel has one (SMS.ir templates are numeric ids).
								$label = ! empty( $tpl['title'] ) ? $tpl['title'] . ' — ' . $tpl_name : $tpl_name;
								if ( 'pending' === $state ) {
									$label .= ' ' . __( '(waiting for approval)', 'parsisms' );
								} elseif ( 'rejected' === $state ) {
									$label .= ' ' . __( '(rejected)', 'parsisms' );
								}
								printf(
									'<option value="%1$s" %2$s %3$s title="%4$s">%5$s</option>',
									esc_attr( $tpl_name ),
									selected( $config['template'], $tpl_name, false ),
									disabled( 'rejected' === $state && ! $gateway->edits_templates() && $tpl_name !== $config['template'], true, false ),
									esc_attr( isset( $tpl['reason'] ) ? $tpl['reason'] : '' ),
									esc_html( $label )
								);
							}
							if ( ! $found && '' !== $config['template'] ) {
								printf(
									'<option value="%1$s" selected>%1$s %2$s</option>',
									esc_attr( $config['template'] ),
									esc_html__( '(not found in account)', 'parsisms' )
								);
							}
							if ( $gateway->looks_up_templates() ) {
								printf( '<option value="__lookup">%s</option>', esc_html__( 'Not in the list? Enter a pattern code…', 'parsisms' ) );
							}
							?>
						</select>
						<?php if ( $gateway->looks_up_templates() ) : ?>
							<div class="parsisms-lookup" data-lookup hidden>
								<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-lookup"><?php esc_html_e( 'Pattern code', 'parsisms' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-lookup" dir="ltr" inputmode="numeric" placeholder="<?php esc_attr_e( 'Pattern code', 'parsisms' ); ?>" data-lookup-code>
								<button type="button" class="button" data-lookup-go><?php esc_html_e( 'Fetch pattern', 'parsisms' ); ?></button>
								<button type="button" class="button-link" data-lookup-cancel><?php esc_html_e( 'Cancel', 'parsisms' ); ?></button>
								<p class="description"><?php esc_html_e( 'The panel lists only its newest patterns. Enter the code of an older one to use it.', 'parsisms' ); ?></p>
								<p class="parsisms-result" data-lookup-result role="status"></p>
							</div>
						<?php endif; ?>
						<p class="parsisms-tplstate" data-tpl-state role="status" aria-live="polite" hidden></p>
					<?php else : ?>
						<input type="text" id="<?php echo esc_attr( $id ); ?>-tpl" name="<?php echo esc_attr( $name ); ?>[template]" dir="ltr" data-template
							value="<?php echo esc_attr( $config['template'] ); ?>">
					<?php endif; ?>
				</div>

				<?php
				if ( is_array( $templates ) && ( $gateway->creates_templates() || $gateway->edits_templates() ) && ! empty( $def['draft'] ) ) :
					$draft = $gateway->render_draft( $def['draft'] );
					?>
					<div class="parsisms-create" data-create data-draft-title="<?php echo esc_attr( $gateway->draft_title( $key, $def['label'] ) ); ?>" data-draft-text="<?php echo esc_attr( $draft['text'] ); ?>" data-kind="<?php echo esc_attr( 'admin' === $def['group'] ? 'notice' : 'order' ); ?>"
						data-draft-tokens="<?php echo esc_attr( wp_json_encode( (object) $draft['tokens'] ) ); ?>">
						<div class="parsisms-tools">
							<?php if ( $gateway->edits_templates() ) : ?>
								<button type="button" class="button-link" data-edit-open aria-expanded="false" hidden><?php esc_html_e( 'Edit this template', 'parsisms' ); ?></button>
							<?php endif; ?>
							<?php if ( $gateway->deletes_templates() ) : ?>
								<button type="button" class="button-link button-link-delete" data-delete-open hidden><?php esc_html_e( 'Delete this template', 'parsisms' ); ?></button>
							<?php endif; ?>
							<?php if ( $gateway->creates_templates() ) : ?>
								<button type="button" class="button-link parsisms-tools__new" data-create-open aria-expanded="false"><?php esc_html_e( '+ Create a new template in the panel', 'parsisms' ); ?></button>
							<?php endif; ?>
						</div>
						<?php if ( $gateway->deletes_templates() ) : ?>
							<p class="parsisms-tools__result parsisms-result" data-delete-result role="status"></p>
						<?php endif; ?>

						<div class="parsisms-editor" data-create-box hidden>
							<div class="parsisms-editor__head" data-editor-heading></div>
							<div class="parsisms-field">
								<?php $title_rules = $gateway->title_rules(); ?>
								<label for="<?php echo esc_attr( $id ); ?>-new-title"><?php echo esc_html( $title_rules['label'] ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-new-title" maxlength="32" data-create-title<?php echo $title_rules['ltr'] ? ' dir="ltr"' : ''; ?> value="<?php echo esc_attr( $gateway->draft_title( $key, $def['label'] ) ); ?>">
								<?php if ( '' !== $title_rules['help'] ) : ?>
									<p class="description"><?php echo esc_html( $title_rules['help'] ); ?></p>
								<?php endif; ?>
							</div>
							<div class="parsisms-field">
								<label for="<?php echo esc_attr( $id ); ?>-new-text"><?php esc_html_e( 'Template text', 'parsisms' ); ?></label>
								<div class="parsisms-editor__text<?php echo '' !== $gateway->template_footer() ? ' has-fixed' : ''; ?>">
									<textarea id="<?php echo esc_attr( $id ); ?>-new-text" rows="4" class="large-text" data-create-text></textarea>
									<?php if ( '' !== $gateway->template_footer() ) : ?>
										<div class="parsisms-editor__fixed">
											<span dir="ltr"><?php echo esc_html( $gateway->template_footer() ); ?></span>
											<small><?php esc_html_e( 'Fixed last line, added automatically', 'parsisms' ); ?></small>
										</div>
									<?php endif; ?>
								</div>
								<div class="parsisms-editor__meta">
									<span data-create-help><?php echo esc_html( $gateway->create_help() ); ?></span>
									<span class="parsisms-editor__count" data-create-count dir="rtl"></span>
								</div>
								<p class="parsisms-create__warn" data-edit-note hidden><?php esc_html_e( 'After an edit the panel reviews the template again, and no SMS can be sent with it until it is approved.', 'parsisms' ); ?></p>
							</div>
							<div class="parsisms-actions">
								<button type="button" class="button button-primary" data-create-submit
									data-label-create="<?php esc_attr_e( 'Submit to the panel', 'parsisms' ); ?>"
									data-label-edit="<?php esc_attr_e( 'Save template in the panel', 'parsisms' ); ?>"><?php esc_html_e( 'Submit to the panel', 'parsisms' ); ?></button>
								<button type="button" class="button" data-create-cancel
									data-label-cancel="<?php esc_attr_e( 'Cancel', 'parsisms' ); ?>"
									data-label-close="<?php esc_attr_e( 'Close', 'parsisms' ); ?>"><?php esc_html_e( 'Cancel', 'parsisms' ); ?></button>
							</div>
							<p class="parsisms-result" data-create-result role="status" aria-live="polite"></p>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( ! is_array( $templates ) ) : ?>
					<div class="parsisms-field">
						<label for="<?php echo esc_attr( $id ); ?>-text"><?php esc_html_e( 'Template text', 'parsisms' ); ?></label>
						<textarea id="<?php echo esc_attr( $id ); ?>-text" name="<?php echo esc_attr( $name ); ?>[text]" rows="3" class="large-text" data-text
							placeholder="<?php echo esc_attr( self::text_example( $gateway ) ); ?>"><?php echo esc_textarea( $config['text'] ); ?></textarea>
						<p class="description">
							<?php
							/* translators: %s: how a value is written, e.g. {0} or %name% */
							echo esc_html( sprintf( __( 'Paste the text exactly as it is in your panel. Values written like %s are found automatically.', 'parsisms' ), str_replace( '{s}', 'x', $syntax['label'] ) ) );
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="parsisms-mapping" data-mapping>
				<p class="parsisms-slots__title" data-slots-title hidden><?php esc_html_e( 'Value of each variable', 'parsisms' ); ?></p>
				<div class="parsisms-slots" data-slots></div>
				<?php if ( 'kavenegar' === $gateway->id() ) : ?>
					<p class="description parsisms-slots__note" data-space-note hidden>
						<?php esc_html_e( 'Spaces are sent as half-spaces (ZWNJ) in', 'parsisms' ); ?>
						<bdi><code dir="ltr">%token</code></bdi>، <bdi><code dir="ltr">%token2</code></bdi>، <bdi><code dir="ltr">%token3</code></bdi>
						<?php esc_html_e( '(Kavenegar does not allow spaces there).', 'parsisms' ); ?>
					</p>
				<?php endif; ?>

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
		</div>
		<?php
	}

	/**
	 * Example template text in the gateway's own syntax.
	 *
	 * @param ParsiSMS_Gateway $gateway Gateway.
	 * @return string
	 */
	private static function text_example( ParsiSMS_Gateway $gateway ) {
		$syntax = $gateway->template_syntax();
		if ( ! empty( $syntax['numeric'] ) ) {
			$a = '0';
			$b = '1';
		} elseif ( 'kavenegar' === $gateway->id() ) {
			$a = 'token10';
			$b = 'token';
		} else {
			$a = 'name';
			$b = 'order';
		}
		/* translators: 1: placeholder for customer name, 2: placeholder for order number. Keep both. */
		return sprintf( __( '%1$s, your order %2$s has been shipped.', 'parsisms' ), $gateway->slot_label( $a ), $gateway->slot_label( $b ) );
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
		wp_send_json_success( array( 'label' => self::balance_label( $cached ) ) );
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
		$text   = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$log_id = ParsiSMS_Sender::create( 'test', $object, $normal, $template, $tokens, $text );
		if ( ! $log_id ) {
			wp_send_json_error( array( 'message' => __( 'Not sent: check the mobile number and template. Details are in the SMS log.', 'parsisms' ) ) );
		}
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
			delete_transient( $gateway->template_cache_key() );
			wp_send_json_error( array( 'message' => $templates->get_error_message() ) );
		}
		$gateway->cache_templates( $templates );
		wp_send_json_success( array( 'count' => count( $templates ) ) );
	}

	/**
	 * Fetch one template by code (for panels whose list leaves older ones out) and keep it in the list.
	 */
	public static function ajax_template_lookup() {
		self::ajax_guard();
		$gateway = ParsiSMS_Gateway::active();
		$code    = trim( ParsiSMS_Phone::latin_digits( sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $gateway->looks_up_templates() || '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Enter the pattern code.', 'parsisms' ) ) );
		}
		$template = $gateway->template_lookup( $code );
		if ( is_wp_error( $template ) ) {
			wp_send_json_error( array( 'message' => $template->get_error_message() ) );
		}
		$code      = preg_replace( '/\D+/', '', $code );
		$templates = $gateway->cached_templates();
		$templates = is_array( $templates ) ? $templates : array();
		$templates[ $code ] = $template;
		$gateway->cache_templates( $templates );

		$label = ( ! empty( $template['title'] ) ? $template['title'] . ' — ' : '' ) . $code;
		if ( 'pending' === $template['state'] ) {
			$label .= ' ' . __( '(waiting for approval)', 'parsisms' );
		} elseif ( 'rejected' === $template['state'] ) {
			$label .= ' ' . __( '(rejected)', 'parsisms' );
		}
		wp_send_json_success(
			array(
				'id'       => $code,
				'template' => $template,
				'label'    => $label,
			)
		);
	}

	/**
	 * Delete a rejected template in the panel and clear it from the messages that use it.
	 */
	public static function ajax_delete_template() {
		self::ajax_guard();
		$gateway = ParsiSMS_Gateway::active();
		$id      = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $gateway->deletes_templates() || '' === $id ) {
			wp_send_json_error( array( 'message' => __( 'This SMS panel does not support deleting templates.', 'parsisms' ) ) );
		}

		// Check the current state in the panel, not the page: only rejected templates are deleted.
		$templates = $gateway->templates();
		if ( is_wp_error( $templates ) ) {
			/* translators: %s: error message */
			wp_send_json_error( array( 'message' => sprintf( __( 'Failed: %s', 'parsisms' ), $templates->get_error_message() ) ) );
		}
		if ( ! isset( $templates[ $id ] ) || 'rejected' !== ( $templates[ $id ]['state'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only templates the panel rejected can be deleted here. Delete other templates in your panel.', 'parsisms' ) ) );
		}

		$deleted = $gateway->delete_template( $id );
		if ( is_wp_error( $deleted ) ) {
			/* translators: %s: error message */
			wp_send_json_error( array( 'message' => sprintf( __( 'Failed: %s', 'parsisms' ), $deleted->get_error_message() ) ) );
		}

		unset( $templates[ $id ] );
		$gateway->cache_templates( $templates );

		// Messages that pointed at it no longer have a template.
		$events  = ParsiSMS_Settings::get( 'events' );
		$mine    = isset( $events[ $gateway->id() ] ) && is_array( $events[ $gateway->id() ] ) ? $events[ $gateway->id() ] : array();
		$cleared = array();
		foreach ( $mine as $key => $event ) {
			if ( isset( $event['template'] ) && (string) $event['template'] === $id ) {
				$mine[ $key ]['template'] = '';
				$mine[ $key ]['tokens']   = array();
				$cleared[]                = $key;
			}
		}
		if ( $cleared ) {
			ParsiSMS_Settings::set_events( $gateway->id(), $mine );
		}

		wp_send_json_success(
			array(
				'id'      => $id,
				'cleared' => $cleared,
				'message' => __( 'The template was deleted from the panel.', 'parsisms' ),
			)
		);
	}

	/**
	 * Fresh template list, polled by the Notifications tab while templates wait for review.
	 */
	public static function ajax_templates_status() {
		self::ajax_guard();
		$gateway   = ParsiSMS_Gateway::active();
		$templates = $gateway->lists_templates() ? $gateway->templates() : new WP_Error( 'parsisms_templates', '' );
		if ( is_wp_error( $templates ) ) {
			wp_send_json_error( array( 'message' => $templates->get_error_message() ) );
		}
		$gateway->cache_templates( $templates );
		wp_send_json_success( array( 'templates' => (object) $templates ) );
	}

	/**
	 * Create a template in the panel for one message.
	 */
	public static function ajax_create_template() {
		self::ajax_guard();
		$gateway = ParsiSMS_Gateway::active();
		// phpcs:disable WordPress.Security.NonceVerification -- checked in ajax_guard().
		$event = sanitize_key( wp_unslash( $_POST['event'] ?? '' ) );
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$text  = str_replace( array( "\r\n", "\r" ), "\n", sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) );
		// phpcs:enable
		$defs = ParsiSMS_Settings::event_definitions();

		$edit_id = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$editing = '' !== $edit_id;

		if ( ! isset( $defs[ $event ] ) || ( $editing ? ! $gateway->edits_templates() : ! $gateway->creates_templates() ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown message.', 'parsisms' ) ) );
		}
		if ( '' === trim( $title ) || '' === trim( $text ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a title and the template text.', 'parsisms' ) ) );
		}

		$rules = $gateway->title_rules();
		if ( $editing && ! $rules['renames'] ) {
			$title = $edit_id; // This panel sends by name, so the name stays.
		}
		if ( '' !== $rules['pattern'] && ! preg_match( '/' . $rules['pattern'] . '/', $title ) ) {
			wp_send_json_error( array( 'message' => $rules['help'] ) );
		}

		$kind = 'admin' === $defs[ $event ]['group'] ? 'notice' : 'order';
		$text = $gateway->add_footer( $gateway->clean_text( $text ) );
		$id   = $editing ? $gateway->update_template( $edit_id, $title, $text, $kind ) : $gateway->create_template( $title, $text, $kind );
		if ( is_wp_error( $id ) ) {
			/* translators: %s: error message */
			wp_send_json_error( array( 'message' => sprintf( __( 'Failed: %s', 'parsisms' ), $id->get_error_message() ) ) );
		}
		if ( $editing ) {
			$id = $edit_id; // An edit keeps the template's id.
		}

		// Refresh the list so the new template shows with the panel's own data.
		$templates = $gateway->cached_templates( true );
		$slots     = $gateway->slots_in( $text );
		$template  = is_array( $templates ) && isset( $templates[ $id ] ) ? $templates[ $id ] : array(
			'text'     => $text,
			'approved' => false,
			'state'    => 'pending',
			'slots'    => $slots,
			'title'    => $title === $id ? '' : $title,
		);

		// Values the plugin wrote itself are matched exactly; anything the user added is guessed in the browser.
		// An edit keeps the user's current choices, so no map is sent back.
		$draft  = ! $editing && ! empty( $defs[ $event ]['draft'] ) ? $gateway->render_draft( $defs[ $event ]['draft'] ) : array( 'tokens' => array() );
		$tokens = array_intersect_key( $draft['tokens'], array_flip( $slots ) );

		wp_send_json_success(
			array(
				'id'       => (string) $id,
				'template' => $template,
				'tokens'   => (object) $tokens,
				'label'    => ( ! empty( $template['title'] ) ? $template['title'] . ' — ' : '' ) . $id . ' ' . __( '(waiting for approval)', 'parsisms' ),
				'edited'   => $editing,
				'message'  => $editing
					? __( 'Template updated in the panel. It can be used again once the panel approves it.', 'parsisms' )
					: __( 'Template sent to the panel. It can be used once the panel approves it. Save changes to keep this choice.', 'parsisms' ),
			)
		);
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

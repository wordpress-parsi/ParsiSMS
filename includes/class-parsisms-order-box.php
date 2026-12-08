<?php
/**
 * Order screen box: tracking code and manual send.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order box.
 */
class ParsiSMS_Order_Box {

	const META_TRACKING = '_parsisms_tracking_code';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_parsisms_order_tracking', array( __CLASS__, 'ajax_tracking' ) );
		add_action( 'wp_ajax_parsisms_order_manual', array( __CLASS__, 'ajax_manual' ) );
	}

	/**
	 * Order screen ids (HPOS and legacy).
	 *
	 * @return string[]
	 */
	private static function screens() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		return array_unique( $screens );
	}

	/**
	 * Add the box.
	 */
	public static function add_box() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		foreach ( self::screens() as $screen ) {
			add_meta_box( 'parsisms-order', __( 'SMS', 'parsisms' ), array( __CLASS__, 'render' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * Enqueue on order screens only.
	 */
	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::screens(), true ) ) {
			return;
		}
		wp_enqueue_style( 'parsisms-order', PARSISMS_URL . 'assets/order.css', array(), parsisms_asset_version( 'order.css' ) );
		wp_enqueue_script( 'parsisms-order', PARSISMS_URL . 'assets/order.js', array(), parsisms_asset_version( 'order.js' ), true );
		wp_localize_script(
			'parsisms-order',
			'parsismsOrder',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'parsisms_order' ),
				'i18n'  => array(
					'sending' => __( 'Sending…', 'parsisms' ),
					'error'   => __( 'Request failed.', 'parsisms' ),
				),
			)
		);
	}

	/**
	 * Box markup.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function render( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		$tracking = (string) $order->get_meta( self::META_TRACKING );
		$phone    = ParsiSMS_Phone::normalize( ParsiSMS_Events::customer_phone( $order ) );
		$events   = array();
		foreach ( ParsiSMS_Settings::event_definitions() as $key => $def ) {
			if ( 'customer' === $def['group'] && '' !== ParsiSMS_Settings::event( $key )['template'] ) {
				$events[ $key ] = $def['label'];
			}
		}
		$tracking_ready = '' !== ParsiSMS_Settings::event( 'tracking' )['template'];
		?>
		<div class="parsisms-box" data-order="<?php echo esc_attr( $order->get_id() ); ?>">
			<p class="parsisms-box__phone">
				<?php esc_html_e( 'Customer mobile:', 'parsisms' ); ?>
				<strong dir="ltr"><?php echo $phone ? esc_html( $phone ) : esc_html__( 'none', 'parsisms' ); ?></strong>
			</p>

			<label for="parsisms-tracking"><?php esc_html_e( 'Postal tracking code', 'parsisms' ); ?></label>
			<input type="text" id="parsisms-tracking" class="widefat" dir="ltr" value="<?php echo esc_attr( $tracking ); ?>" autocomplete="off">
			<div class="parsisms-box__actions">
				<button type="button" class="button" data-action="tracking-save"><?php esc_html_e( 'Save', 'parsisms' ); ?></button>
				<button type="button" class="button button-primary" data-action="tracking-send" <?php disabled( ! $tracking_ready || ! $phone ); ?>><?php esc_html_e( 'Save & send', 'parsisms' ); ?></button>
			</div>
			<?php if ( ! $tracking_ready ) : ?>
				<p class="description"><?php esc_html_e( 'Set a template for the tracking-code message in SMS settings to send it.', 'parsisms' ); ?></p>
			<?php endif; ?>

			<?php if ( $events && $phone ) : ?>
				<hr>
				<label for="parsisms-manual"><?php esc_html_e( 'Send a message now', 'parsisms' ); ?></label>
				<select id="parsisms-manual" class="widefat">
					<?php foreach ( $events as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<div class="parsisms-box__actions">
					<button type="button" class="button" data-action="manual"><?php esc_html_e( 'Send', 'parsisms' ); ?></button>
				</div>
			<?php endif; ?>

			<p class="parsisms-box__result" role="status" aria-live="polite"></p>
		</div>
		<?php
	}

	/**
	 * Save tracking code, optionally send.
	 */
	public static function ajax_tracking() {
		$order = self::ajax_order();
		$code  = sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in ajax_order().
		$code  = ParsiSMS_Phone::latin_digits( $code );

		$order->update_meta_data( self::META_TRACKING, $code );
		$order->save();

		if ( empty( $_POST['send'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json_success( array( 'message' => __( 'Tracking code saved.', 'parsisms' ) ) );
		}
		if ( '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Enter a tracking code first.', 'parsisms' ) ) );
		}

		self::respond( ParsiSMS_Events::send_tracking( $order, false ) );
	}

	/**
	 * Manual send of a configured customer message.
	 */
	public static function ajax_manual() {
		$order = self::ajax_order();
		$event = sanitize_key( wp_unslash( $_POST['event'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$defs  = ParsiSMS_Settings::event_definitions();
		if ( ! isset( $defs[ $event ] ) || 'customer' !== $defs[ $event ]['group'] ) {
			wp_send_json_error( array( 'message' => __( 'Unknown message.', 'parsisms' ) ) );
		}
		self::respond( ParsiSMS_Sender::queue_event( $event, $order, ParsiSMS_Events::customer_phone( $order ), false ) );
	}

	/**
	 * Validate the request and load the order.
	 *
	 * @return WC_Order
	 */
	private static function ajax_order() {
		check_ajax_referer( 'parsisms_order', 'nonce' );
		$order = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( ! $order || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'parsisms' ) ), 403 );
		}
		return $order;
	}

	/**
	 * Send the queued row right away (admin is waiting) and report the outcome.
	 *
	 * @param int $log_id Log id (0 = skipped).
	 */
	private static function respond( $log_id ) {
		if ( ! $log_id ) {
			wp_send_json_error( array( 'message' => __( 'Not sent: check the mobile number and template. Details are in the SMS log.', 'parsisms' ) ) );
		}
		$row = ParsiSMS_Sender::process( $log_id );
		if ( $row && 'sent' === $row['status'] ) {
			wp_send_json_success( array( 'message' => __( 'SMS sent.', 'parsisms' ) ) );
		}
		if ( $row && 'queued' === $row['status'] ) {
			wp_send_json_success( array( 'message' => __( 'Gateway did not answer; it will be retried automatically.', 'parsisms' ) ) );
		}
		/* translators: %s: error message */
		wp_send_json_error( array( 'message' => sprintf( __( 'Failed: %s', 'parsisms' ), $row ? $row['error'] : '' ) ) );
	}
}

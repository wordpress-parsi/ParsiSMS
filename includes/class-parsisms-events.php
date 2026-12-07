<?php
/**
 * WooCommerce hooks that trigger messages.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Events.
 */
class ParsiSMS_Events {

	const META_SENT = '_parsisms_sent';

	/**
	 * In-request guard against hooks firing twice.
	 *
	 * @var array
	 */
	private static $fired = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_low_stock', array( __CLASS__, 'low_stock' ) );
		add_action( 'woocommerce_no_stock', array( __CLASS__, 'no_stock' ) );
	}

	/**
	 * Order status changed.
	 *
	 * @param int      $order_id Order id.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$event = 'status_' . $to;
		if ( ParsiSMS_Settings::event( $event )['enabled'] && self::claim( $order, $event ) ) {
			ParsiSMS_Sender::queue_event( $event, $order, self::customer_phone( $order ) );
		}

		/**
		 * Statuses that count as "a new order was placed" for the admin message.
		 *
		 * @param string[] $statuses Status slugs without wc- prefix.
		 */
		$new_statuses = apply_filters( 'parsisms_new_order_statuses', array( 'processing', 'on-hold', 'completed' ) );
		if ( in_array( $to, $new_statuses, true ) && ParsiSMS_Settings::event( 'admin_new_order' )['enabled'] && self::claim( $order, 'admin_new_order' ) ) {
			foreach ( ParsiSMS_Settings::admin_phones() as $phone ) {
				ParsiSMS_Sender::queue_event( 'admin_new_order', $order, $phone );
			}
		}
	}

	/**
	 * Low stock reached (WooCommerce threshold).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function low_stock( $product ) {
		self::stock_event( 'admin_low_stock', $product );
	}

	/**
	 * Out of stock.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function no_stock( $product ) {
		self::stock_event( 'admin_out_of_stock', $product );
	}

	/**
	 * Send a stock message to admins, at most once per product per hour.
	 *
	 * @param string     $event   Event key.
	 * @param WC_Product $product Product.
	 */
	private static function stock_event( $event, $product ) {
		if ( ! $product instanceof WC_Product || ! ParsiSMS_Settings::event( $event )['enabled'] ) {
			return;
		}
		$lock = 'parsisms_' . $event . '_' . $product->get_id();
		if ( isset( self::$fired[ $lock ] ) || get_transient( $lock ) ) {
			return;
		}
		self::$fired[ $lock ] = true;
		set_transient( $lock, 1, HOUR_IN_SECONDS );

		foreach ( ParsiSMS_Settings::admin_phones() as $phone ) {
			ParsiSMS_Sender::queue_event( $event, $product, $phone );
		}
	}

	/**
	 * Send the tracking-code message (always sends; used by the order screen).
	 *
	 * @param WC_Order $order    Order.
	 * @param bool     $schedule Queue in Action Scheduler (false = caller sends now).
	 * @return int Log id.
	 */
	public static function send_tracking( WC_Order $order, $schedule = true ) {
		return ParsiSMS_Sender::queue_event( 'tracking', $order, self::customer_phone( $order ), $schedule );
	}

	/**
	 * Customer mobile: billing phone, then shipping phone.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function customer_phone( WC_Order $order ) {
		$phone = $order->get_billing_phone();
		if ( ! ParsiSMS_Phone::normalize( $phone ) && method_exists( $order, 'get_shipping_phone' ) && $order->get_shipping_phone() ) {
			$phone = $order->get_shipping_phone();
		}
		return (string) apply_filters( 'parsisms_customer_phone', $phone, $order );
	}

	/**
	 * Mark an event as sent for an order. Returns false if it was already sent,
	 * which prevents duplicate messages when a hook fires twice.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $event Event key.
	 * @return bool
	 */
	private static function claim( WC_Order $order, $event ) {
		$key = $order->get_id() . ':' . $event;
		if ( isset( self::$fired[ $key ] ) ) {
			return false;
		}
		self::$fired[ $key ] = true;

		$sent = $order->get_meta( self::META_SENT );
		$sent = is_array( $sent ) ? $sent : array();
		if ( isset( $sent[ $event ] ) ) {
			return false;
		}
		$sent[ $event ] = time();
		$order->update_meta_data( self::META_SENT, $sent );
		$order->save_meta_data();
		return true;
	}
}

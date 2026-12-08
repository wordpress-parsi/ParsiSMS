<?php
/**
 * Settings storage and event definitions.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads/writes the single settings option and describes the available events.
 */
class ParsiSMS_Settings {

	const OPTION = 'parsisms_settings';

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Get all settings merged with defaults.
	 *
	 * Structure: gateway (id), credentials (gateway id => field => value),
	 * events (gateway id => event key => config), admin_phones.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = self::migrate(
				wp_parse_args(
					is_array( $saved ) ? $saved : array(),
					array(
						'gateway'      => 'kavenegar',
						'credentials'  => array(),
						'admin_phones' => '',
						'events'       => array(),
					)
				)
			);
		}
		return self::$cache;
	}

	/**
	 * Convert 1.0.x settings (one Kavenegar key, flat events) to the per-gateway layout.
	 *
	 * @param array $all Settings.
	 * @return array
	 */
	private static function migrate( array $all ) {
		$changed = false;

		if ( isset( $all['api_key'] ) ) {
			if ( '' !== $all['api_key'] && empty( $all['credentials']['kavenegar']['api_key'] ) ) {
				$all['credentials']['kavenegar']['api_key'] = $all['api_key'];
			}
			unset( $all['api_key'] );
			$changed = true;
		}

		// Flat events (1.0.x) had event keys at the top level.
		foreach ( $all['events'] as $key => $config ) {
			if ( is_array( $config ) && array_key_exists( 'template', $config ) ) {
				$all['events']['kavenegar'][ $key ] = $config;
				unset( $all['events'][ $key ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( self::OPTION, $all, true );
		}
		return $all;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Merge and persist settings.
	 *
	 * @param array $values Values to merge.
	 */
	public static function update( array $values ) {
		$all         = array_merge( self::all(), $values );
		self::$cache = $all;
		update_option( self::OPTION, $all, true );
	}

	/**
	 * Saved credentials of one gateway.
	 *
	 * @param string $gateway Gateway id.
	 * @return array
	 */
	public static function credentials( $gateway ) {
		$all = self::get( 'credentials', array() );
		return isset( $all[ $gateway ] ) && is_array( $all[ $gateway ] ) ? $all[ $gateway ] : array();
	}

	/**
	 * Admin phone numbers, normalized and de-duplicated.
	 *
	 * @return string[]
	 */
	public static function admin_phones() {
		$raw    = preg_split( '/[\s,،;]+/u', (string) self::get( 'admin_phones' ) );
		$phones = array();
		foreach ( $raw as $p ) {
			$n = ParsiSMS_Phone::normalize( $p );
			if ( $n ) {
				$phones[ $n ] = $n;
			}
		}
		return array_values( $phones );
	}

	/**
	 * Saved configuration of one event for a gateway (the active one by default).
	 *
	 * @param string      $key     Event key.
	 * @param string|null $gateway Gateway id.
	 * @return array{enabled:bool,template:string,text:string,tokens:array}
	 */
	public static function event( $key, $gateway = null ) {
		$gateway = $gateway ? $gateway : ParsiSMS_Gateway::active()->id();
		$events  = self::get( 'events', array() );
		$saved   = isset( $events[ $gateway ][ $key ] ) && is_array( $events[ $gateway ][ $key ] ) ? $events[ $gateway ][ $key ] : null;

		if ( null === $saved ) {
			// Kavenegar tokens have fixed names, so a sensible starting map exists only there.
			$defs = self::event_definitions();
			return array(
				'enabled'  => false,
				'template' => '',
				'text'     => '',
				'tokens'   => 'kavenegar' === $gateway && isset( $defs[ $key ] ) ? $defs[ $key ]['tokens'] : array(),
			);
		}

		return array(
			'enabled'  => ! empty( $saved['enabled'] ),
			'template' => isset( $saved['template'] ) ? (string) $saved['template'] : '',
			'text'     => isset( $saved['text'] ) ? (string) $saved['text'] : '',
			'tokens'   => isset( $saved['tokens'] ) && is_array( $saved['tokens'] ) ? $saved['tokens'] : array(),
		);
	}

	/**
	 * Replace the events of one gateway.
	 *
	 * @param string $gateway Gateway id.
	 * @param array  $events  Event key => config.
	 */
	public static function set_events( $gateway, array $events ) {
		$all             = self::get( 'events', array() );
		$all[ $gateway ] = $events;
		self::update( array( 'events' => $all ) );
	}

	/**
	 * All events the plugin can send.
	 *
	 * Each event: group (customer|admin), label, context (order|product),
	 * tokens (default slot => variable map), draft (suggested template text with
	 * {variable} placeholders, used to create templates from the plugin).
	 *
	 * @return array
	 */
	public static function event_definitions() {
		static $defs = null;
		if ( null !== $defs ) {
			return $defs;
		}

		$defs = array();

		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$slug = 'wc-' === substr( $slug, 0, 3 ) ? substr( $slug, 3 ) : $slug;
			if ( 'checkout-draft' === $slug ) {
				continue;
			}
			$defs[ 'status_' . $slug ] = array(
				'group'      => 'customer',
				/* translators: %s: order status name */
				'label'      => sprintf( __( 'Order status: %s', 'parsisms' ), $label ),
				'context'    => 'order',
				'tokens'     => array(
					'token'   => 'order_number',
					'token10' => 'full_name',
				),
				/* translators: %s: order status name. Keep the {…} placeholders as they are. */
				'draft'      => sprintf( __( "Dear {full_name},\nyour order {order_number} is now \"%s\".\n{site_name}", 'parsisms' ), $label ),
			);
		}

		$defs['tracking'] = array(
			'group'      => 'customer',
			'label'      => __( 'Postal tracking code', 'parsisms' ),
			'context'    => 'order',
			'tokens'     => array(
				'token'   => 'order_number',
				'token2'  => 'tracking_code',
				'token10' => 'full_name',
			),
			/* translators: Keep the {…} placeholders as they are. */
			'draft'      => __( "Dear {full_name},\nyour order {order_number} has been shipped.\nTracking code: {tracking_code}\n{site_name}", 'parsisms' ),
		);

		$defs['admin_new_order'] = array(
			'group'      => 'admin',
			'label'      => __( 'New order', 'parsisms' ),
			'context'    => 'order',
			'tokens'     => array(
				'token'   => 'order_number',
				'token2'  => 'order_total',
				'token10' => 'full_name',
			),
			/* translators: Keep the {…} placeholders as they are. */
			'draft'      => __( "New order {order_number}\nCustomer: {full_name}\nTotal: {order_total}\n{site_name}", 'parsisms' ),
		);

		$defs['admin_low_stock'] = array(
			'group'      => 'admin',
			'label'      => __( 'Low stock', 'parsisms' ),
			'context'    => 'product',
			'tokens'     => array(
				'token'   => 'stock',
				'token10' => 'product_name',
			),
			/* translators: Keep the {…} placeholders as they are. */
			'draft'      => __( "Low stock: {product_name}\nRemaining: {stock}\n{site_name}", 'parsisms' ),
		);

		$defs['admin_out_of_stock'] = array(
			'group'      => 'admin',
			'label'      => __( 'Out of stock', 'parsisms' ),
			'context'    => 'product',
			'tokens'     => array(
				'token10' => 'product_name',
			),
			/* translators: Keep the {…} placeholders as they are. */
			'draft'      => __( "Out of stock: {product_name}\n{site_name}", 'parsisms' ),
		);

		/**
		 * Filter the list of SMS events.
		 *
		 * @param array $defs Event definitions.
		 */
		$defs = apply_filters( 'parsisms_events', $defs );
		return $defs;
	}
}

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
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args(
				is_array( $saved ) ? $saved : array(),
				array(
					'gateway'      => 'kavenegar',
					'api_key'      => '',
					'admin_phones' => '',
					'events'       => array(),
				)
			);
		}
		return self::$cache;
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
	 * Saved configuration of one event, merged with its defaults.
	 *
	 * @param string $key Event key.
	 * @return array{enabled:bool,template:string,tokens:array}
	 */
	public static function event( $key ) {
		$defs   = self::event_definitions();
		$events = self::get( 'events', array() );
		$saved  = isset( $events[ $key ] ) && is_array( $events[ $key ] ) ? $events[ $key ] : null;
		$def    = isset( $defs[ $key ] ) ? $defs[ $key ] : array( 'tokens' => array() );

		if ( null === $saved ) {
			return array(
				'enabled'  => false,
				'template' => '',
				'tokens'   => $def['tokens'],
			);
		}

		return array(
			'enabled'  => ! empty( $saved['enabled'] ),
			'template' => isset( $saved['template'] ) ? (string) $saved['template'] : '',
			'tokens'   => isset( $saved['tokens'] ) && is_array( $saved['tokens'] ) ? $saved['tokens'] : array(),
		);
	}

	/**
	 * All events the plugin can send.
	 *
	 * Each event: group (customer|admin), label, context (order|product),
	 * tokens (default slot => variable map).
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
		);

		$defs['admin_low_stock'] = array(
			'group'      => 'admin',
			'label'      => __( 'Low stock', 'parsisms' ),
			'context'    => 'product',
			'tokens'     => array(
				'token'   => 'stock',
				'token10' => 'product_name',
			),
		);

		$defs['admin_out_of_stock'] = array(
			'group'      => 'admin',
			'label'      => __( 'Out of stock', 'parsisms' ),
			'context'    => 'product',
			'tokens'     => array(
				'token10' => 'product_name',
			),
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

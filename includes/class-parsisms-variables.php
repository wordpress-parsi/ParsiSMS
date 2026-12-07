<?php
/**
 * Message variables (order and product data).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists variables and resolves their values.
 */
class ParsiSMS_Variables {

	/**
	 * Variables: key => [ label, context (order|product|any), spaces (bool: value may contain spaces) ].
	 *
	 * @return array
	 */
	public static function definitions() {
		$vars = array(
			'order_number'  => array( __( 'Order number', 'parsisms' ), 'order', false ),
			'first_name'    => array( __( 'Customer first name', 'parsisms' ), 'order', true ),
			'last_name'     => array( __( 'Customer last name', 'parsisms' ), 'order', true ),
			'full_name'     => array( __( 'Customer full name', 'parsisms' ), 'order', true ),
			'order_total'   => array( __( 'Order total', 'parsisms' ), 'order', false ),
			'currency'      => array( __( 'Currency', 'parsisms' ), 'order', true ),
			'order_date'    => array( __( 'Order date (Solar)', 'parsisms' ), 'order', false ),
			'order_status'  => array( __( 'Order status', 'parsisms' ), 'order', true ),
			'tracking_code' => array( __( 'Tracking code', 'parsisms' ), 'order', false ),
			'product_name'  => array( __( 'Product name', 'parsisms' ), 'product', true ),
			'stock'         => array( __( 'Stock quantity', 'parsisms' ), 'product', false ),
			'sku'           => array( __( 'SKU', 'parsisms' ), 'product', false ),
			'site_name'     => array( __( 'Site name', 'parsisms' ), 'any', true ),
		);

		$out = array();
		foreach ( $vars as $key => $v ) {
			$out[ $key ] = array(
				'label'   => $v[0],
				'context' => $v[1],
				'spaces'  => $v[2],
			);
		}

		/**
		 * Filter available variables. Add a value with the parsisms_variable_values filter.
		 *
		 * @param array $out Variables.
		 */
		return apply_filters( 'parsisms_variables', $out );
	}

	/**
	 * Variables usable in a context.
	 *
	 * @param string $context order|product.
	 * @return array
	 */
	public static function for_context( $context ) {
		return array_filter(
			self::definitions(),
			static function ( $v ) use ( $context ) {
				return 'any' === $v['context'] || $context === $v['context'];
			}
		);
	}

	/**
	 * Resolve all variable values for an order or product.
	 *
	 * @param WC_Order|WC_Product $object Source object.
	 * @return array key => value
	 */
	public static function values( $object ) {
		$values = array(
			'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		if ( $object instanceof WC_Order ) {
			$first = $object->get_billing_first_name() ? $object->get_billing_first_name() : $object->get_shipping_first_name();
			$last  = $object->get_billing_last_name() ? $object->get_billing_last_name() : $object->get_shipping_last_name();
			$date  = $object->get_date_created();

			$values += array(
				'order_number'  => (string) $object->get_order_number(),
				'first_name'    => $first,
				'last_name'     => $last,
				'full_name'     => trim( $first . ' ' . $last ),
				'order_total'   => number_format( (float) $object->get_total(), wc_get_price_decimals(), '.', ',' ),
				'currency'      => trim( wp_strip_all_tags( html_entity_decode( get_woocommerce_currency_symbol( $object->get_currency() ), ENT_QUOTES, 'UTF-8' ) ) ),
				'order_date'    => $date ? ParsiSMS_Jalali::format( $date->getTimestamp() ) : '',
				'order_status'  => wc_get_order_status_name( $object->get_status() ),
				'tracking_code' => (string) $object->get_meta( ParsiSMS_Order_Box::META_TRACKING ),
			);
		} elseif ( $object instanceof WC_Product ) {
			$values += array(
				'product_name' => wp_strip_all_tags( $object->get_name() ),
				'stock'        => (string) (int) $object->get_stock_quantity(),
				'sku'          => (string) $object->get_sku(),
			);
		}

		/**
		 * Filter resolved variable values.
		 *
		 * @param array               $values Values.
		 * @param WC_Order|WC_Product $object Source.
		 */
		return apply_filters( 'parsisms_variable_values', $values, $object );
	}
}

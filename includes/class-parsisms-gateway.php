<?php
/**
 * Gateway base class.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every SMS gateway extends this class.
 *
 * A gateway sends pattern (template) messages. It describes its pattern
 * parameters as "slots" so the admin UI can build the mapping fields.
 */
abstract class ParsiSMS_Gateway {

	/**
	 * Unique id, e.g. "kavenegar".
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * Pattern slots: slot key => [ 'label' => string, 'spaces' => int max spaces, -1 = unlimited ].
	 *
	 * @return array
	 */
	abstract public function slots();

	/**
	 * Send one pattern message.
	 *
	 * @param string $phone    Normalized recipient.
	 * @param string $template Template name / pattern code.
	 * @param array  $values   Slot key => value (already prepared).
	 * @return array{ok:bool,message_id:string,error:string,retry:bool,request:array,response:mixed}
	 */
	abstract public function send_pattern( $phone, $template, array $values );

	/**
	 * Account balance.
	 *
	 * @return array{ok:bool,amount:float,error:string}
	 */
	abstract public function balance();

	/**
	 * Templates stored in the gateway account, if the gateway can list them.
	 *
	 * @return array|WP_Error name => [ 'text' => string, 'status' => string, 'slots' => string[] ]
	 */
	public function templates() {
		return new WP_Error( 'parsisms_unsupported', '' );
	}

	/**
	 * Cached templates (12 hours). Returns null when the gateway cannot list them or the request failed.
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return array|null
	 */
	public function cached_templates( $refresh = false ) {
		$key = 'parsisms_templates_' . $this->id();
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		if ( ! $this->is_configured() ) {
			return null;
		}
		$templates = $this->templates();
		if ( is_wp_error( $templates ) ) {
			return null;
		}
		set_transient( $key, $templates, 12 * HOUR_IN_SECONDS );
		return $templates;
	}

	/**
	 * Whether credentials are entered.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== trim( (string) ParsiSMS_Settings::get( 'api_key' ) );
	}

	/**
	 * Fit a value into a slot: flatten newlines and replace spaces beyond the
	 * slot's limit with ZWNJ so the gateway does not reject the message.
	 *
	 * @param string $slot  Slot key.
	 * @param string $value Raw value.
	 * @return string
	 */
	public function prepare_value( $slot, $value ) {
		$slots = $this->slots();
		$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
		if ( '' === $value ) {
			return '-';
		}
		$limit = isset( $slots[ $slot ]['spaces'] ) ? (int) $slots[ $slot ]['spaces'] : -1;
		if ( $limit < 0 ) {
			return $value;
		}
		$parts = explode( ' ', $value );
		if ( count( $parts ) - 1 <= $limit ) {
			return $value;
		}
		$kept = array_slice( $parts, 0, $limit );
		$rest = implode( "\u{200C}", array_slice( $parts, $limit ) );
		return trim( implode( ' ', $kept ) . ' ' . $rest );
	}

	/**
	 * Active gateway instance.
	 *
	 * @return ParsiSMS_Gateway
	 */
	public static function active() {
		static $instances = array();
		$gateways = self::available();
		$id       = (string) ParsiSMS_Settings::get( 'gateway', 'kavenegar' );
		if ( ! isset( $gateways[ $id ] ) ) {
			$id = 'kavenegar';
		}
		if ( ! isset( $instances[ $id ] ) ) {
			$class            = $gateways[ $id ];
			$instances[ $id ] = new $class();
		}
		return $instances[ $id ];
	}

	/**
	 * Registered gateways: id => class name.
	 *
	 * @return array
	 */
	public static function available() {
		/**
		 * Register SMS gateways. Classes must extend ParsiSMS_Gateway.
		 *
		 * @param array $gateways id => class name.
		 */
		$gateways = apply_filters( 'parsisms_gateways', array( 'kavenegar' => 'ParsiSMS_Kavenegar' ) );
		return array_filter(
			$gateways,
			static function ( $class ) {
				return is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, 'ParsiSMS_Gateway' );
			}
		);
	}
}

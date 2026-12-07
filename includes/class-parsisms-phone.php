<?php
/**
 * Phone number normalization.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes Iranian mobile numbers to 09XXXXXXXXX.
 */
class ParsiSMS_Phone {

	/**
	 * Convert Persian/Arabic digits to Latin.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function latin_digits( $value ) {
		return strtr(
			(string) $value,
			array(
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
				'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
				'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			)
		);
	}

	/**
	 * Normalize a phone number. Returns '' if it is not a valid Iranian mobile.
	 *
	 * Accepts 09xx, 9xx, +989xx, 00989xx, 989xx with any separators.
	 *
	 * @param string $phone Raw phone.
	 * @return string
	 */
	public static function normalize( $phone ) {
		$digits = preg_replace( '/\D+/', '', self::latin_digits( $phone ) );
		if ( '' === $digits ) {
			return '';
		}

		if ( 0 === strpos( $digits, '0098' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( 0 === strpos( $digits, '98' ) && strlen( $digits ) === 12 ) {
			$digits = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			$digits = substr( $digits, 1 );
		}

		$normalized = preg_match( '/^9\d{9}$/', $digits ) ? '0' . $digits : '';

		/**
		 * Filter the normalized phone number.
		 *
		 * @param string $normalized Normalized number or ''.
		 * @param string $phone      Raw input.
		 */
		return (string) apply_filters( 'parsisms_normalize_phone', $normalized, $phone );
	}
}

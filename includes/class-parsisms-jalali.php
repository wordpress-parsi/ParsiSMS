<?php
/**
 * Gregorian to Solar Hijri (Jalali) conversion.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimal, dependency-free Jalali helper.
 */
class ParsiSMS_Jalali {

	/**
	 * Convert a Gregorian date to Jalali.
	 *
	 * @param int $gy Year.
	 * @param int $gm Month.
	 * @param int $gd Day.
	 * @return int[] [year, month, day]
	 */
	public static function from_gregorian( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/**
	 * Format a Unix timestamp as a Jalali date in the site timezone.
	 *
	 * @param int  $timestamp Unix timestamp (UTC).
	 * @param bool $with_time Append H:i.
	 * @return string e.g. 1405/09/06 or 1405/09/06 14:30
	 */
	public static function format( $timestamp, $with_time = false ) {
		$dt = new DateTime( '@' . (int) $timestamp );
		$dt->setTimezone( wp_timezone() );
		list( $y, $m, $d ) = self::from_gregorian( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		$out = sprintf( '%04d/%02d/%02d', $y, $m, $d );
		if ( $with_time ) {
			$out .= ' ' . $dt->format( 'H:i' );
		}
		return $out;
	}
}

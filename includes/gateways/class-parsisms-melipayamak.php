<?php
/**
 * MeliPayamak gateway (shared service line, BaseServiceNumber).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * MeliPayamak.
 *
 * Pattern values are positional ({0}, {1}, …) and sent in one "text" field separated by ";".
 */
class ParsiSMS_Melipayamak extends ParsiSMS_Gateway {

	const API = 'https://rest.payamak-panel.com/api/SendSMS/';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'melipayamak';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'MeliPayamak', 'parsisms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'username' => array(
				'label'       => __( 'Panel username', 'parsisms' ),
				'type'        => 'text',
				'help'        => '',
				'placeholder' => '',
				'required'    => true,
			),
			'password' => array(
				'label'       => __( 'Password or API key', 'parsisms' ),
				'type'        => 'secret',
				'help'        => __( 'Your panel password, or the API key from Developers → Web service settings (used with the username).', 'parsisms' ),
				'placeholder' => '',
				'required'    => true,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_label() {
		return __( 'Pattern code (bodyId)', 'parsisms' );
	}

	/**
	 * Values are written {0}, {1}, … in the pattern.
	 *
	 * @return array
	 */
	public function template_syntax() {
		return array(
			'regex'   => '\{(\d+)\}',
			'label'   => '{{s}}',
			'numeric' => true,
		);
	}

	/**
	 * ";" separates values, so it cannot appear inside one.
	 *
	 * @param string $slot  Slot key.
	 * @param string $value Raw value.
	 * @return string
	 */
	public function prepare_value( $slot, $value ) {
		return str_replace( ';', '،', parent::prepare_value( $slot, $value ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_pattern( $phone, $template, array $values ) {
		// Values go in position order; gaps are filled so later values keep their place.
		$args = array();
		if ( $values ) {
			$max = max( array_map( 'intval', array_keys( $values ) ) );
			for ( $i = 0; $i <= $max; $i++ ) {
				$value  = isset( $values[ (string) $i ] ) ? (string) $values[ (string) $i ] : '-';
				$args[] = str_replace( ';', '،', $value ); // ";" separates values.
			}
		}

		$body = array(
			'username' => $this->credential( 'username' ),
			'password' => $this->credential( 'password' ),
			'text'     => implode( ';', $args ),
			'to'       => $phone,
			'bodyId'   => preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( $template ) ),
		);

		$result = $this->call( 'BaseServiceNumber', $body );
		if ( $result['ok'] ) {
			$result['message_id'] = (string) $result['data']['Value'];
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function balance() {
		$result = $this->call(
			'GetCredit',
			array(
				'username' => $this->credential( 'username' ),
				'password' => $this->credential( 'password' ),
			),
			false
		);
		if ( ! $result['ok'] ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'unit'   => '',
				'error'  => $result['error'],
			);
		}
		return array(
			'ok'     => true,
			'amount' => (float) $result['data']['Value'],
			'unit'   => '',
			'error'  => '',
		);
	}

	/**
	 * Call the REST API.
	 *
	 * @param string $method       BaseServiceNumber or GetCredit.
	 * @param array  $body         Form fields.
	 * @param bool   $expect_recid Success needs a long numeric message id in Value.
	 * @return array
	 */
	private function call( $method, array $body, $expect_recid = true ) {
		$request = array(
			'url'  => self::API . $method,
			'body' => array_merge( $body, array( 'password' => '***' ) ),
		);

		if ( ! $this->is_configured() ) {
			$result          = $this->result( $request );
			$result['error'] = __( 'Username or password is not set.', 'parsisms' );
			return $result;
		}

		$result = $this->http( 'POST', self::API . $method, array( 'body' => $body ), $request );
		if ( ! $result['code'] ) {
			return $result;
		}

		$data   = $result['data'];
		$value  = isset( $data['Value'] ) ? (string) $data['Value'] : '';
		$status = isset( $data['RetStatus'] ) ? (int) $data['RetStatus'] : 0;

		// A successful send returns a long numeric recId; short numbers are error codes.
		$ok = 1 === $status && ( $expect_recid ? ( ctype_digit( $value ) && strlen( $value ) > 10 ) : is_numeric( $value ) );

		if ( $ok ) {
			$result['ok'] = true;
			return $result;
		}

		$result['error'] = self::error_message( $value, isset( $data['StrRetStatus'] ) ? (string) $data['StrRetStatus'] : '', $result['code'] );
		return $result;
	}

	/**
	 * Error text from MeliPayamak's result code. The code is shown as is, so it can be looked up in their docs.
	 *
	 * @param string $value  Value field.
	 * @param string $status StrRetStatus field.
	 * @param int    $http   HTTP code.
	 * @return string
	 */
	private static function error_message( $value, $status, $http ) {
		if ( '' !== $value || '' !== $status ) {
			/* translators: 1: result code, 2: status text from the gateway */
			return trim( sprintf( __( 'Error code %1$s: %2$s', 'parsisms' ), $value, $status ) );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $http );
	}
}

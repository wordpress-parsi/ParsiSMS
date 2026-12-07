<?php
/**
 * Kavenegar gateway (verify/lookup pattern API).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kavenegar.
 */
class ParsiSMS_Kavenegar extends ParsiSMS_Gateway {

	const API = 'https://api.kavenegar.com/v1/';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'kavenegar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'Kavenegar', 'parsisms' );
	}

	/**
	 * Kavenegar lookup tokens. token/token2/token3 accept no spaces,
	 * token10 up to 4 and token20 up to 8.
	 *
	 * @return array
	 */
	public function slots() {
		return array(
			'token'   => array(
				'label'  => '%token',
				'spaces' => 0,
			),
			'token2'  => array(
				'label'  => '%token2',
				'spaces' => 0,
			),
			'token3'  => array(
				'label'  => '%token3',
				'spaces' => 0,
			),
			'token10' => array(
				'label'  => '%token10',
				'spaces' => 4,
			),
			'token20' => array(
				'label'  => '%token20',
				'spaces' => 8,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_pattern( $phone, $template, array $values ) {
		$body = array(
			'receptor' => $phone,
			'template' => $template,
		);
		foreach ( array_keys( $this->slots() ) as $slot ) {
			if ( isset( $values[ $slot ] ) ) {
				$body[ $slot ] = $values[ $slot ];
			}
		}
		// Tokens the template uses but that have no value would make Kavenegar reject the message.
		$cached = get_transient( 'parsisms_templates_' . $this->id() );
		if ( is_array( $cached ) && isset( $cached[ $template ]['slots'] ) ) {
			foreach ( $cached[ $template ]['slots'] as $slot ) {
				if ( ! isset( $body[ $slot ] ) ) {
					$body[ $slot ] = '-';
				}
			}
		}
		if ( ! isset( $body['token'] ) ) {
			$body['token'] = '-';
		}

		$result = $this->request( 'verify/lookup.json', $body );

		if ( $result['ok'] ) {
			$entry                = isset( $result['data']['entries'][0] ) ? $result['data']['entries'][0] : array();
			$result['message_id'] = isset( $entry['messageid'] ) ? (string) $entry['messageid'] : '';
		}

		unset( $result['data'] );
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function balance() {
		$result = $this->request( 'account/info.json', array() );
		if ( ! $result['ok'] ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'error'  => $result['error'],
			);
		}
		$rial = isset( $result['data']['entries']['remaincredit'] ) ? (float) $result['data']['entries']['remaincredit'] : 0;
		return array(
			'ok'     => true,
			'amount' => $rial / 10, // Toman.
			'error'  => '',
		);
	}

	/**
	 * Templates from the account (verify/templatelist).
	 *
	 * @return array|WP_Error name => [ text, status, slots ]
	 */
	public function templates() {
		$out  = array();
		$page = 1;
		do {
			$result = $this->request( 'verify/templatelist.json', $page > 1 ? array( 'page' => $page ) : array(), 'GET' );
			if ( ! $result['ok'] ) {
				return new WP_Error( 'parsisms_templates', $result['error'] );
			}
			$entries = isset( $result['data']['entries'] ) && is_array( $result['data']['entries'] ) ? $result['data']['entries'] : array();
			$added   = 0;
			foreach ( $entries as $entry ) {
				$name = isset( $entry['name'] ) ? (string) $entry['name'] : '';
				if ( '' === $name || isset( $out[ $name ] ) ) {
					continue;
				}
				$text         = str_replace( array( "\r\n", "\r" ), "\n", isset( $entry['smsmessage'] ) ? (string) $entry['smsmessage'] : '' );
				$out[ $name ] = array(
					'text'   => $text,
					'status' => isset( $entry['approvalstatus'] ) ? (string) $entry['approvalstatus'] : '',
					'slots'  => $this->slots_in( $text ),
				);
				++$added;
			}
			$pages = isset( $result['data']['metadata']['totalpages'] ) ? (int) $result['data']['metadata']['totalpages'] : 1;
			++$page;
		} while ( $added > 0 && $page <= min( $pages, 10 ) );

		return $out;
	}

	/**
	 * Slots used in a template text, in slot order.
	 *
	 * @param string $text Template text.
	 * @return string[]
	 */
	public function slots_in( $text ) {
		preg_match_all( '/%(token(?:20|10|2|3)?)(?![0-9A-Za-z_])/', (string) $text, $m );
		$found = array_unique( $m[1] );
		return array_values( array_intersect( array_keys( $this->slots() ), $found ) );
	}

	/**
	 * Call the API.
	 *
	 * @param string $method Path like "verify/lookup.json".
	 * @param array  $body   Fields.
	 * @param string $http   POST or GET.
	 * @return array{ok:bool,message_id:string,error:string,retry:bool,request:array,response:mixed,data:array}
	 */
	private function request( $method, array $body, $http = 'POST' ) {
		$key     = trim( (string) ParsiSMS_Settings::get( 'api_key' ) );
		$request = array(
			'url'  => self::API . '{API_KEY}/' . $method,
			'body' => $body,
		);
		$result  = array(
			'ok'         => false,
			'message_id' => '',
			'error'      => '',
			'retry'      => false,
			'request'    => $request,
			'response'   => null,
			'data'       => array(),
		);

		if ( '' === $key ) {
			$result['error'] = __( 'API key is not set.', 'parsisms' );
			return $result;
		}

		$url      = self::API . rawurlencode( $key ) . '/' . $method;
		$response = 'GET' === $http
			? wp_remote_get( add_query_arg( array_map( 'rawurlencode', $body ), $url ), array( 'timeout' => 15 ) )
			: wp_remote_post(
				$url,
				array(
					'timeout' => 15,
					'body'    => $body,
				)
			);

		if ( is_wp_error( $response ) ) {
			$result['error']    = $response->get_error_message();
			$result['retry']    = true;
			$result['response'] = array( 'wp_error' => $response->get_error_message() );
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		$result['response'] = is_array( $data ) ? $data : array(
			'http' => $code,
			'body' => mb_substr( $raw, 0, 1000 ),
		);

		$status = isset( $data['return']['status'] ) ? (int) $data['return']['status'] : $code;

		if ( 200 === $status ) {
			$result['ok']   = true;
			$result['data'] = $data;
			return $result;
		}

		$result['error'] = isset( $data['return']['message'] ) && '' !== $data['return']['message']
			? sprintf( '%d: %s', $status, $data['return']['message'] )
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $code );
		$result['retry'] = $code >= 500 || 0 === $code;

		return $result;
	}
}

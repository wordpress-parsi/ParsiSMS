<?php
/**
 * Faraz SMS gateway (https://api.iranpayamak.com).
 *
 * Authentication is the case-sensitive Api-Key header. Pattern messages are
 * the path the plugin uses; simple SMS is available on the same account.
 * Variables are written %name% in pattern text.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Faraz SMS.
 */
class ParsiSMS_Farazsms extends ParsiSMS_Gateway {

	const API = 'https://api.iranpayamak.com/ws/v1/';

	/**
	 * Shared line used when the account does not set one of its own.
	 */
	const DEFAULT_LINE = '90008361';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'farazsms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'Faraz SMS', 'parsisms' );
	}

	/**
	 * API key, and an optional sender line.
	 *
	 * @return array
	 */
	public function fields() {
		$fields                    = parent::fields();
		$fields['api_key']['help'] = __( 'Faraz SMS panel → Web service → Access keys.', 'parsisms' );
		$fields['line_number']     = array(
			'label'       => __( 'Sender line (optional)', 'parsisms' ),
			'type'        => 'text',
			'help'        => __( 'Leave empty to send from 90008361. Fill it only to send from a line of your own.', 'parsisms' ),
			'placeholder' => self::DEFAULT_LINE,
			'required'    => false,
		);
		return $fields;
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_label() {
		return __( 'Pattern code', 'parsisms' );
	}

	/**
	 * Values are written %name% in Faraz SMS patterns.
	 *
	 * @return array
	 */
	public function template_syntax() {
		return array(
			'regex'   => '%([A-Za-z0-9_]+)%',
			'label'   => '%{s}%',
			'numeric' => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function lists_templates() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function looks_up_templates() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function creates_templates() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function edits_templates() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function deletes_templates() {
		return true;
	}

	/**
	 * Variables named after what they hold: %full_name%, %order_number%, …
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		return preg_replace( '/[^a-z0-9_]/', '_', strtolower( $variable ) );
	}

	/**
	 * The store is named in the text, not as a variable.
	 *
	 * @param string $variable Variable key.
	 * @return string|null
	 */
	public function draft_literal( $variable ) {
		if ( 'site_name' !== $variable ) {
			return null;
		}
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_help() {
		return __( 'Faraz SMS reviews every new pattern before it can be used. Your store name must be in the text, not as a variable, and it must not be advertising.', 'parsisms' );
	}

	/**
	 * Patterns from the account (GET /ws/v1/patterns, paginated).
	 *
	 * @return array|WP_Error
	 */
	public function templates() {
		$out  = array();
		$page = 1;
		do {
			$result = $this->call( 'GET', 'patterns?page=' . $page . '&limit=100' );
			if ( ! $result['ok'] ) {
				return new WP_Error( 'parsisms_templates', $result['error'] );
			}
			$items = $this->pattern_rows( $result['data'] );
			foreach ( $items as $item ) {
				$entry = $this->normalize_pattern( $item );
				if ( $entry ) {
					$out[ $entry[0] ] = $entry[1];
				}
			}
			$last = $this->last_page( $result['data'] );
			++$page;
		} while ( $items && $page <= min( $last, 10 ) );

		return $out;
	}

	/**
	 * GET /ws/v1/patterns/{code}.
	 *
	 * @param string $code Pattern code.
	 * @return array|WP_Error
	 */
	public function template_lookup( $code ) {
		$code = trim( (string) $code );
		if ( '' === $code ) {
			return new WP_Error( 'parsisms_template', __( 'Enter the pattern code.', 'parsisms' ) );
		}
		$result = $this->call( 'GET', 'patterns/' . rawurlencode( $code ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		$item = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
		if ( isset( $item['data'] ) && is_array( $item['data'] ) && empty( $item['code'] ) ) {
			$item = $item['data'];
		}
		if ( empty( $item['code'] ) ) {
			$item['code'] = $code;
		}
		$entry = $this->normalize_pattern( $item );
		return $entry ? $entry[1] : new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
	}

	/**
	 * POST /ws/v1/patterns.
	 *
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @param string $kind  order or notice.
	 * @return string|WP_Error Pattern code.
	 */
	public function create_template( $title, $text, $kind = 'order' ) {
		$result = $this->call( 'POST', 'patterns', $this->pattern_body( $title, $text, $kind, true ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		$code = $this->pattern_code_from( $result['data'] );
		return '' !== $code ? $code : new WP_Error( 'parsisms_template', __( 'The panel did not return the new pattern code.', 'parsisms' ) );
	}

	/**
	 * PUT /ws/v1/patterns/{code}. The code stays the same.
	 *
	 * @param string $id    Pattern code.
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @param string $kind  order or notice.
	 * @return string|WP_Error Pattern code.
	 */
	public function update_template( $id, $title, $text, $kind = 'order' ) {
		$id = trim( (string) $id );
		if ( '' === $id ) {
			return new WP_Error( 'parsisms_template', __( 'Unknown template.', 'parsisms' ) );
		}
		$result = $this->call( 'PUT', 'patterns/' . rawurlencode( $id ), $this->pattern_body( $title, $text, $kind, false ) );
		return $result['ok'] ? $id : new WP_Error( 'parsisms_template', $result['error'] );
	}

	/**
	 * DELETE /ws/v1/patterns/{code}.
	 *
	 * @param string $id Pattern code.
	 * @return true|WP_Error
	 */
	public function delete_template( $id ) {
		$id = trim( (string) $id );
		if ( '' === $id ) {
			return new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
		}
		$result = $this->call( 'DELETE', 'patterns/' . rawurlencode( $id ) );
		return $result['ok'] ? true : new WP_Error( 'parsisms_template', $result['error'] );
	}

	/**
	 * POST /ws/v1/sms/pattern. One recipient per request.
	 *
	 * @param string $phone    Mobile, 09xxxxxxxxx.
	 * @param string $template Pattern code.
	 * @param array  $values   Slot => value.
	 * @return array
	 */
	public function send_pattern( $phone, $template, array $values ) {
		$template = trim( (string) $template );
		$attrs    = array();
		foreach ( $values as $slot => $value ) {
			$attrs[ (string) $slot ] = (string) $value;
		}

		// Every variable the pattern declares must be present; a missing key is rejected.
		$cached = $this->cached_templates();
		$slots  = is_array( $cached ) && isset( $cached[ $template ]['slots'] ) ? (array) $cached[ $template ]['slots'] : array();
		$limits = is_array( $cached ) && isset( $cached[ $template ]['limits'] ) ? (array) $cached[ $template ]['limits'] : array();
		foreach ( $slots as $slot ) {
			if ( ! isset( $attrs[ $slot ] ) ) {
				$attrs[ $slot ] = '-';
			}
		}
		foreach ( $attrs as $slot => $value ) {
			$max = isset( $limits[ $slot ] ) ? (int) $limits[ $slot ] : 0;
			if ( $max > 1 && mb_strlen( $value ) > $max ) {
				$attrs[ $slot ] = rtrim( mb_substr( $value, 0, $max - 1 ) ) . '…';
			}
		}

		$result = $this->call(
			'POST',
			'sms/pattern',
			array(
				'code'          => $template,
				'recipient'     => $phone,
				'attributes'    => (object) $attrs,
				'line_number'   => $this->sender_line(),
				'number_format' => 'english',
			)
		);
		if ( $result['ok'] ) {
			$result['message_id'] = $this->message_id( $result['data'] );
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * POST /ws/v1/sms/simple. Used when a free-text message is needed.
	 *
	 * @param string          $text   Message text.
	 * @param string|string[] $phones One number or a list, 09xxxxxxxxx.
	 * @return array
	 */
	public function send_simple( $text, $phones ) {
		$recipients = array();
		foreach ( (array) $phones as $phone ) {
			$normal = ParsiSMS_Phone::normalize( $phone );
			if ( $normal ) {
				$recipients[] = $normal;
			}
		}

		$request = array(
			'text'          => (string) $text,
			'recipients'    => $recipients,
			'line_number'   => $this->sender_line(),
			'number_format' => 'english',
		);
		if ( ! $recipients ) {
			$result          = $this->result( $request );
			$result['error'] = __( 'No valid mobile number.', 'parsisms' );
			return $result;
		}

		$result = $this->call( 'POST', 'sms/simple', $request );
		if ( $result['ok'] ) {
			$result['message_id'] = $this->message_id( $result['data'] );
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * GET /ws/v1/account/balance, in Toman.
	 *
	 * @return array
	 */
	public function balance() {
		$result = $this->call( 'GET', 'account/balance' );
		if ( ! $result['ok'] ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'unit'   => '',
				'error'  => $result['error'],
			);
		}

		$data   = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
		$amount = null;
		foreach ( array( 'balanceAmount', 'balance_amount', 'amount' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ) {
				$amount = (float) $data[ $key ];
				break;
			}
		}
		if ( null === $amount ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'unit'   => '',
				'error'  => __( 'Unexpected response from gateway.', 'parsisms' ),
			);
		}

		return array(
			'ok'     => true,
			'amount' => $amount,
			'unit'   => 'toman',
			'error'  => '',
		);
	}

	/**
	 * Call the Faraz SMS API.
	 *
	 * @param string     $http GET, POST, PUT or DELETE.
	 * @param string     $path Path under /ws/v1/.
	 * @param array|null $body JSON body.
	 * @return array
	 */
	private function call( $http, $path, $body = null ) {
		$url     = self::API . $path;
		$request = array(
			'url'  => $url,
			'body' => $body,
		);
		if ( '' === $this->credential( 'api_key' ) ) {
			$result          = $this->result( $request );
			$result['error'] = __( 'API key is not set.', 'parsisms' );
			return $result;
		}

		$args = array(
			'headers' => array(
				'Api-Key'      => $this->credential( 'api_key' ),
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}

		$result = $this->http( $http, $url, $args, $request );
		if ( ! $result['code'] ) {
			return $result;
		}

		if ( 429 === $result['code'] ) {
			$result['retry'] = true;
		}

		$status = isset( $result['data']['status'] ) ? strtolower( (string) $result['data']['status'] ) : '';
		if ( $result['code'] < 300 && 'error' !== $status && ( '' === $status || 'success' === $status ) ) {
			$result['ok'] = true;
			return $result;
		}

		if ( 401 === $result['code'] ) {
			$result['error'] = __( 'The API key was not accepted.', 'parsisms' );
			return $result;
		}

		$message         = $this->error_text( $result['data'] );
		$result['error'] = '' !== $message
			? $message
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $result['code'] );
		return $result;
	}

	/**
	 * The line messages are sent from.
	 *
	 * @return string
	 */
	private function sender_line() {
		$line = preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( $this->credential( 'line_number' ) ) );
		return '' !== $line ? $line : self::DEFAULT_LINE;
	}

	/**
	 * Body for create and edit.
	 *
	 * @param string $title  Title.
	 * @param string $text   Pattern text.
	 * @param string $kind   order or notice.
	 * @param bool   $create Whether this is a new pattern.
	 * @return array
	 */
	private function pattern_body( $title, $text, $kind, $create ) {
		$vars = array();
		foreach ( $this->slots_in( $text ) as $slot ) {
			$vars[] = array(
				'var'    => $slot,
				'length' => $this->slot_length( $slot ),
				'type'   => 'str',
			);
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$body = array(
			'text'        => (string) $text,
			'description' => (string) $title,
			'share'       => 0,
			'website'     => $host ? $host : home_url( '/' ),
			'vars'        => $vars,
		);
		if ( $create ) {
			$body['category'] = 'order' === $kind ? 3 : 255;
		}
		return $body;
	}

	/**
	 * Declared length of a pattern variable. Values longer than this wait for a person to approve the send.
	 *
	 * @param string $slot Slot key.
	 * @return int
	 */
	private function slot_length( $slot ) {
		$lengths = array(
			'order_number'  => 20,
			'order_total'   => 20,
			'stock'         => 12,
			'tracking_code' => 40,
			'order_date'    => 20,
			'sku'           => 40,
		);
		return isset( $lengths[ $slot ] ) ? $lengths[ $slot ] : 40;
	}

	/**
	 * Pattern rows from a list response (plain array or Laravel paginator).
	 *
	 * @param array $payload Decoded JSON.
	 * @return array
	 */
	private function pattern_rows( array $payload ) {
		$data = isset( $payload['data'] ) ? $payload['data'] : array();
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$data = $data['data'];
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Last page of a paginated list, or 1 when the API does not page.
	 *
	 * @param array $payload Decoded JSON.
	 * @return int
	 */
	private function last_page( array $payload ) {
		$data = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();
		if ( isset( $data['last_page'] ) ) {
			return max( 1, (int) $data['last_page'] );
		}
		return 1;
	}

	/**
	 * A pattern from the API as [code, entry], or null when it has no code.
	 *
	 * @param mixed $item Pattern from the API.
	 * @return array|null
	 */
	private function normalize_pattern( $item ) {
		$item = is_array( $item ) ? $item : array();
		$code = isset( $item['code'] ) ? (string) $item['code'] : '';
		if ( '' === $code ) {
			return null;
		}

		$text = '';
		foreach ( array( 'text', 'pattern', 'message' ) as $key ) {
			if ( ! empty( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
				$text = $item[ $key ];
				break;
			}
		}
		$text  = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$slots = $this->slots_in( $text );
		$limits = array();
		$vars   = array();
		foreach ( array( 'vars', 'attributes' ) as $list ) {
			if ( ! empty( $item[ $list ] ) && is_array( $item[ $list ] ) ) {
				$vars = $item[ $list ];
				break;
			}
		}
		foreach ( $vars as $var ) {
			$var = (array) $var;
			$key = '';
			foreach ( array( 'var', 'name', 'key' ) as $field ) {
				if ( ! empty( $var[ $field ] ) ) {
					$key = (string) $var[ $field ];
					break;
				}
			}
			if ( '' === $key ) {
				continue;
			}
			if ( ! in_array( $key, $slots, true ) ) {
				$slots[] = $key;
			}
			if ( ! empty( $var['length'] ) ) {
				$limits[ $key ] = (int) $var['length'];
			}
		}

		$state  = $this->pattern_state( isset( $item['status'] ) ? (string) $item['status'] : '' );
		$reason = '';
		if ( 'rejected' === $state ) {
			foreach ( array( 'reject_text', 'reason', 'comment', 'description' ) as $field ) {
				if ( ! empty( $item[ $field ] ) && is_string( $item[ $field ] ) ) {
					$reason = trim( $item[ $field ] );
					break;
				}
			}
		}

		return array(
			$code,
			array(
				'text'     => $text,
				'approved' => 'approved' === $state,
				'state'    => $state,
				'reason'   => $reason,
				'slots'    => $slots,
				'title'    => isset( $item['description'] ) ? (string) $item['description'] : ( isset( $item['title'] ) ? (string) $item['title'] : '' ),
				'limits'   => $limits,
			),
		);
	}

	/**
	 * Review state: active is approved, rejected stays rejected, anything else is waiting.
	 *
	 * @param string $status Status from the API.
	 * @return string approved|pending|rejected
	 */
	private function pattern_state( $status ) {
		$status = strtolower( $status );
		if ( in_array( $status, array( 'active', 'approved' ), true ) ) {
			return 'approved';
		}
		if ( false !== strpos( $status, 'reject' ) ) {
			return 'rejected';
		}
		return 'pending';
	}

	/**
	 * Pattern code from a create response. The API may return the code as a string or inside an object.
	 *
	 * @param array $payload Decoded JSON.
	 * @return string
	 */
	private function pattern_code_from( array $payload ) {
		$data = isset( $payload['data'] ) ? $payload['data'] : '';
		if ( is_string( $data ) || is_numeric( $data ) ) {
			return trim( (string) $data );
		}
		if ( is_array( $data ) ) {
			foreach ( array( 'code', 'pattern_code', 'id' ) as $key ) {
				if ( ! empty( $data[ $key ] ) ) {
					return (string) $data[ $key ];
				}
			}
		}
		return '';
	}

	/**
	 * Send-request id from a send response.
	 *
	 * @param array $payload Decoded JSON.
	 * @return string
	 */
	private function message_id( array $payload ) {
		$data = isset( $payload['data'] ) ? $payload['data'] : '';
		if ( is_numeric( $data ) || ( is_string( $data ) && '' !== $data ) ) {
			return (string) $data;
		}
		if ( is_array( $data ) ) {
			foreach ( array( 'id', 'send_request_id', 'message_id' ) as $key ) {
				if ( isset( $data[ $key ] ) && '' !== (string) $data[ $key ] ) {
					return (string) $data[ $key ];
				}
			}
		}
		return '';
	}

	/**
	 * Human-readable error from the API envelope. Validation failures put a field bag in message.
	 *
	 * @param array $payload Decoded JSON.
	 * @return string
	 */
	private function error_text( array $payload ) {
		foreach ( array( 'message', 'messages', 'errors' ) as $key ) {
			if ( ! isset( $payload[ $key ] ) ) {
				continue;
			}
			$text = $this->flatten_error( $payload[ $key ] );
			if ( '' !== $text ) {
				return $text;
			}
		}
		return '';
	}

	/**
	 * Flatten a string, list or field => reasons bag into one line.
	 *
	 * @param mixed $value Error value.
	 * @param int   $depth Recursion guard.
	 * @return string
	 */
	private function flatten_error( $value, $depth = 0 ) {
		if ( is_string( $value ) ) {
			return trim( $value );
		}
		if ( is_numeric( $value ) ) {
			return (string) $value;
		}
		if ( $depth > 4 || ! is_array( $value ) ) {
			return '';
		}
		$parts = array();
		foreach ( $value as $field => $reason ) {
			$text = $this->flatten_error( $reason, $depth + 1 );
			if ( '' === $text ) {
				continue;
			}
			$parts[] = is_string( $field ) && ! is_numeric( $field ) ? $field . ': ' . $text : $text;
		}
		return implode( ' | ', $parts );
	}
}

<?php
/**
 * Mediana gateway (https://api.mediana.ir).
 *
 * Mediana has its own API, separate from IPPanel's Edge API. A pattern can be
 * sent from a chosen line (sendingNumber) or, with no line, by message type
 * (type: Informational), which uses Mediana's shared service line.
 *
 * Patterns are listed and created through Mediana's plugin API (plugins/v1),
 * found by logging the requests of Mediana's official plugin; values are
 * written {{name}} and each has a length limit (20 characters by default).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mediana.
 */
class ParsiSMS_Mediana extends ParsiSMS_Gateway {

	const API = 'https://api.mediana.ir/';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'mediana';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'Mediana', 'parsisms' );
	}

	/**
	 * API key, and an optional sender line.
	 *
	 * @return array
	 */
	public function fields() {
		$fields                    = parent::fields();
		$fields['api_key']['help'] = __( 'Mediana panel → Developers → API keys.', 'parsisms' );
		$fields['sending_number']  = array(
			'label'       => __( 'Sender line (optional)', 'parsisms' ),
			'type'        => 'text',
			'help'        => __( 'Leave empty to send from Mediana’s shared service line. Fill it only to send from a line of your own.', 'parsisms' ),
			'placeholder' => '',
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
	 * Values are written {{name}} in Mediana patterns, e.g. {{token1}} or {{order_id}}.
	 *
	 * @return array
	 */
	public function template_syntax() {
		return array(
			'regex'   => '\{\{([A-Za-z0-9_]+)\}\}',
			'label'   => '{{{s}}}',
			'numeric' => false,
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Patterns: list (GET plugins/v1/patterns) and create
	 * (POST plugins/v1/patterns/custom). No edit or delete in the API.
	 * ------------------------------------------------------------------
	 */

	/**
	 * {@inheritDoc}
	 */
	public function lists_templates() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function creates_templates() {
		return true;
	}

	/**
	 * Patterns of the account, keyed by code. The approved version (thePattern) is
	 * what Mediana sends; while a newer version waits for review (lastPattern),
	 * the pattern shows as waiting.
	 *
	 * @return array|WP_Error
	 */
	public function templates() {
		// The API returns a page at a time, newest first, and may cap the page size
		// (10) whatever is asked. So the next page starts after what has arrived so
		// far, in both paging styles (skip/take and pageNumber/pageSize), until a
		// page brings nothing new.
		$items = array();
		$seen  = array();
		$size  = 50;
		for ( $page = 0; $page < 50; $page++ ) {
			$got    = count( $items );
			$query  = array(
				'skip'       => $got,
				'take'       => $size,
				'pageNumber' => intdiv( $got, $size ) + 1,
				'pageSize'   => $size,
				// Other common names, in case one of them is the one this endpoint reads.
				'page'       => intdiv( $got, $size ) + 1,
				'limit'      => $size,
				'offset'     => $got,
				'size'       => $size,
			);
			$result = $this->call( 'GET', 'plugins/v1/patterns?' . http_build_query( $query ) );
			if ( ! $result['ok'] ) {
				if ( 0 === $page ) {
					return new WP_Error( 'parsisms_templates', $result['error'] );
				}
				break;
			}
			$batch = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
			$new   = 0;
			foreach ( $batch as $item ) {
				$key = isset( $item['code'] ) ? (string) $item['code'] : '';
				if ( '' !== $key && ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$items[]      = $item;
					++$new;
				}
			}
			$total = isset( $result['data']['pagination']['total'] ) ? (int) $result['data']['pagination']['total'] : 0;
			if ( ! $new || ( $total && count( $items ) >= $total ) ) {
				break;
			}
			if ( 0 === $page && count( $batch ) < $size ) {
				$size = count( $batch ); // The server's own page size.
			}
		}

		$out = array();
		foreach ( $items as $item ) {
			$entry = $this->normalize( $item );
			if ( $entry ) {
				$out[ $entry[0] ] = $entry[1];
			}
		}

		// The list holds only the newest patterns: fetch the chosen ones it left out.
		$events = ParsiSMS_Settings::get( 'events' );
		$chosen = isset( $events[ $this->id() ] ) && is_array( $events[ $this->id() ] ) ? $events[ $this->id() ] : array();
		$asked  = 0;
		foreach ( $chosen as $event ) {
			$code = isset( $event['template'] ) ? trim( (string) $event['template'] ) : '';
			if ( '' === $code || isset( $out[ $code ] ) || $asked >= 20 ) {
				continue;
			}
			++$asked;
			$found = $this->template_lookup( $code );
			if ( ! is_wp_error( $found ) ) {
				$out[ $code ] = $found;
			}
		}
		return $out;
	}

	/**
	 * A pattern from the API as [code, entry], or null to leave it out (OTP, inactive).
	 *
	 * @param array $item Pattern from the API.
	 * @return array|null
	 */
	private function normalize( array $item ) {
		$code = isset( $item['code'] ) ? (string) $item['code'] : '';
		if ( '' === $code || ( isset( $item['type'] ) && 'OTP' === $item['type'] ) || ( isset( $item['isActive'] ) && false === $item['isActive'] ) ) {
			return null;
		}
		$current = isset( $item['thePattern'] ) && is_array( $item['thePattern'] ) ? $item['thePattern'] : null;
		$last    = isset( $item['lastPattern'] ) && is_array( $item['lastPattern'] ) ? $item['lastPattern'] : $current;
		$version = $current && 'Approved' === ( $current['status'] ?? '' ) ? $current : $last;
		if ( ! $version ) {
			return null;
		}
		// get/pattern/{code} may give the status and reason next to thePattern.
		$status = (string) ( $version['status'] ?? $item['status'] ?? ( $current ? 'Approved' : '' ) );
		$reason = (string) ( $version['approvalDescription'] ?? $item['approvalDescription'] ?? '' );
		$state  = self::state( $status );
		$text   = str_replace( array( "\r\n", "\r", "\u{00A0}" ), array( "\n", "\n", ' ' ), (string) ( $version['pattern'] ?? '' ) );
		$params = array();
		foreach ( array( 'params', 'fields' ) as $list ) {
			if ( ! empty( $version[ $list ] ) && is_array( $version[ $list ] ) ) {
				$params = $version[ $list ];
				break;
			}
		}
		$slots  = $this->slots_in( $text );
		$limits = array();
		foreach ( $params as $param ) {
			$key = (string) ( $param['paramKey'] ?? $param['fieldKey'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			if ( ! in_array( $key, $slots, true ) && ! $this->slots_in( $text ) ) {
				$slots[] = $key;
			}
			if ( ! empty( $param['maxCharacters'] ) ) {
				$limits[ $key ] = (int) $param['maxCharacters'];
			}
		}
		return array(
			$code,
			array(
				'text'     => $text,
				'approved' => 'approved' === $state,
				'state'    => $state,
				'reason'   => 'rejected' === $state ? trim( $reason ) : '',
				'slots'    => $slots,
				'title'    => isset( $item['title'] ) ? (string) $item['title'] : '',
				'limits'   => $limits,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function looks_up_templates() {
		return true;
	}

	/**
	 * GET sms/v1/get/pattern/{code}.
	 *
	 * @param string $code Pattern code.
	 * @return array|WP_Error
	 */
	public function template_lookup( $code ) {
		$code = preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( (string) $code ) );
		if ( '' === $code ) {
			return new WP_Error( 'parsisms_template', __( 'Enter the pattern code.', 'parsisms' ) );
		}
		$result = $this->call( 'GET', 'sms/v1/get/pattern/' . $code );
		if ( ! $result['ok'] || empty( $result['data']['data'] ) || ! is_array( $result['data']['data'] ) ) {
			return new WP_Error( 'parsisms_template', $result['ok'] ? __( 'Template not found.', 'parsisms' ) : $result['error'] );
		}
		$item = $result['data']['data'];
		if ( empty( $item['code'] ) ) {
			$item['code'] = $code;
		}
		$entry = $this->normalize( $item );
		return $entry ? $entry[1] : new WP_Error( 'parsisms_template', __( 'This pattern cannot be used for order messages.', 'parsisms' ) );
	}

	/**
	 * Review state from Mediana's status: Approved, PendingApproval, Rejected, …
	 *
	 * @param string $status Status.
	 * @return string approved|pending|rejected
	 */
	private static function state( $status ) {
		$status = strtolower( $status );
		if ( 'approved' === $status ) {
			return 'approved';
		}
		if ( false !== strpos( $status, 'reject' ) || false !== strpos( $status, 'disapprov' ) ) {
			return 'rejected';
		}
		return 'pending';
	}

	/**
	 * Values are named after what they hold, as in Mediana's own plugin
	 * ({{order_id}}, {{b_first_name}}): {{full_name}}, {{order_number}}, …
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		return preg_replace( '/[^a-z0-9_]/', '_', strtolower( $variable ) );
	}

	/**
	 * The store is named in the fixed last line, not as a variable.
	 *
	 * @param string $variable Variable key.
	 * @return string|null
	 */
	public function draft_literal( $variable ) {
		return 'site_name' === $variable ? '' : null;
	}

	/**
	 * Fixed last line «Store name [example.com]», as in the patterns Mediana's own
	 * plugin creates. The domain is the one in the address bar (with www if used).
	 *
	 * @return string
	 */
	public function template_footer() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$name = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		if ( '' === $host ) {
			return $name;
		}
		return '' !== $name ? $name . ' [' . $host . ']' : $host;
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_help() {
		return __( 'Mediana reviews every new pattern before it can be used. Your store name and address must be in the text, not as variables.', 'parsisms' );
	}

	/**
	 * POST plugins/v1/patterns/custom.
	 *
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @param string $kind  Unused.
	 * @return string|WP_Error Pattern code.
	 */
	public function create_template( $title, $text, $kind = 'order' ) {
		$result = $this->call(
			'POST',
			'plugins/v1/patterns/custom',
			array(
				'title'       => $title,
				'pattern'     => $text,
				'type'        => 'General',
				'description' => $title,
				'website'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		$code = isset( $result['data']['data']['patternCode'] ) ? (string) $result['data']['data']['patternCode'] : '';
		return '' !== $code ? $code : new WP_Error( 'parsisms_template', __( 'The panel did not return the new pattern code.', 'parsisms' ) );
	}

	/**
	 * Mobile as 09xxxxxxxxx, as in Mediana's examples.
	 *
	 * @param string $number Number.
	 * @return string
	 */
	private static function mobile( $number ) {
		$digits = preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( (string) $number ) );
		if ( 0 === strpos( $digits, '0098' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( 0 === strpos( $digits, '98' ) && strlen( $digits ) > 10 ) {
			$digits = substr( $digits, 2 );
		}
		return '0' . ltrim( $digits, '0' );
	}

	/**
	 * POST send/pattern. One recipient per request.
	 *
	 * @param string $phone    Mobile.
	 * @param string $template Pattern code.
	 * @param array  $values   slot => value.
	 * @return array
	 */
	public function send_pattern( $phone, $template, array $values ) {
		// Each value has a length limit in the pattern (20 characters by default).
		$templates = $this->cached_templates();
		$limits    = is_array( $templates ) && isset( $templates[ trim( (string) $template ) ]['limits'] ) ? $templates[ trim( (string) $template ) ]['limits'] : array();
		$params    = array();
		foreach ( $values as $slot => $value ) {
			$value = (string) $value;
			$max   = isset( $limits[ (string) $slot ] ) ? (int) $limits[ (string) $slot ] : 20;
			if ( $max > 1 && mb_strlen( $value ) > $max ) {
				$value = rtrim( mb_substr( $value, 0, $max - 1 ) ) . '…';
			}
			$params[ (string) $slot ] = $value;
		}

		$body = array(
			'recipients'  => array( self::mobile( $phone ) ),
			'patternCode' => trim( (string) $template ),
			'parameters'  => (object) $params,
		);
		$line = preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( $this->credential( 'sending_number' ) ) );
		if ( '' !== $line ) {
			$body = array( 'sendingNumber' => $line ) + $body;
		} else {
			$body = array( 'type' => 'Informational' ) + $body; // Mediana's shared service line.
		}

		$result = $this->call( 'POST', 'sms/v1/send/pattern', $body );
		if ( $result['ok'] ) {
			$data                 = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
			$result['message_id'] = (string) ( $data['requestCode'] ?? $data['requestId'] ?? $data['id'] ?? '' );
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * GET account/balance, in Rial.
	 *
	 * @return array
	 */
	public function balance() {
		$result = $this->call( 'GET', 'sms/v1/account/balance' );
		if ( ! $result['ok'] || ! isset( $result['data']['data']['balance'] ) ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'unit'   => '',
				'error'  => $result['ok'] ? __( 'Unexpected response from gateway.', 'parsisms' ) : $result['error'],
			);
		}
		return array(
			'ok'     => true,
			'amount' => (float) $result['data']['data']['balance'],
			'unit'   => 'rial',
			'error'  => '',
		);
	}

	/**
	 * Request to the Mediana API.
	 *
	 * @param string     $http Method.
	 * @param string     $path Path under https://api.mediana.ir/.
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

		// Mediana's own plugin: the sms/v1 send endpoints take a Bearer token, the
		// account/* endpoints take X-API-KEY.
		$auth = 0 === strpos( $path, 'sms/v1/account/' )
			? array( 'X-API-KEY' => $this->credential( 'api_key' ) )
			: array( 'Authorization' => 'Bearer ' . $this->credential( 'api_key' ) );
		$args = array(
			'headers' => $auth + array( 'Accept' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}

		$result = $this->http( $http, $url, $args, $request );
		if ( ! $result['code'] ) {
			return $result;
		}

		$meta = isset( $result['data']['meta'] ) && is_array( $result['data']['meta'] ) ? $result['data']['meta'] : array();
		$code = isset( $meta['code'] ) ? (string) $meta['code'] : '';
		$fail = isset( $result['data']['data']['succeed'] ) && false === $result['data']['data']['succeed'];
		if ( $result['code'] < 300 && ( '' === $code || 'OK' === strtoupper( $code ) ) && ! $fail ) {
			$result['ok'] = true;
			return $result;
		}

		if ( 401 === $result['code'] ) {
			$result['error'] = __( 'The API key was not accepted.', 'parsisms' );
			return $result;
		}
		$message = '';
		foreach ( array( $meta['errorMessage'] ?? '', $meta['message'] ?? '', $result['data']['data']['message'] ?? '', $result['data']['message'] ?? '' ) as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				$message = trim( $candidate );
				break;
			}
		}
		if ( '' === $message && ! empty( $meta['errors'] ) ) {
			$message = is_array( $meta['errors'] ) ? implode( ' ', array_map( 'wp_json_encode', $meta['errors'] ) ) : (string) $meta['errors'];
		}
		$result['error'] = '' !== $message
			? trim( ( '' !== $code ? $code . ': ' : '' ) . $message )
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $result['code'] );
		return $result;
	}
}

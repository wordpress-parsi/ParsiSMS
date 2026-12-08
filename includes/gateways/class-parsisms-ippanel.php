<?php
/**
 * IPPanel gateway (Edge API). Also serves panels built on IPPanel.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * IPPanel.
 */
class ParsiSMS_IPPanel extends ParsiSMS_Gateway {

	const API = 'https://edge.ippanel.com/v1/api/';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'ippanel';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'IPPanel', 'parsisms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		$fields                    = parent::fields();
		$fields['api_key']['help'] = __( 'IPPanel panel → Developers → API key (Edge).', 'parsisms' );
		$fields['from_number']     = array(
			'label'       => __( 'Sender line (optional)', 'parsisms' ),
			'type'        => 'text',
			'help'        => __( 'Leave empty to send from IPPanel’s shared pattern line (3000505). Fill it only to send from a line of your own.', 'parsisms' ),
			'placeholder' => '3000505',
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
	 * Variables are written %name% in IPPanel patterns.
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
	 * Numbers in E.164 (+98…), as the API expects.
	 *
	 * @param string $number Phone or line number.
	 * @return string
	 */
	private static function e164( $number ) {
		$digits = preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( $number ) );
		if ( 0 === strpos( $digits, '0098' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( 0 === strpos( $digits, '98' ) ) {
			$digits = substr( $digits, 2 );
		}
		return '+98' . ltrim( $digits, '0' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_pattern( $phone, $template, array $values ) {
		$params = array();
		foreach ( $values as $slot => $value ) {
			$params[ (string) $slot ] = (string) $value;
		}

		$result = $this->call(
			'POST',
			'send',
			array(
				'sending_type' => 'pattern',
				'from_number'  => self::e164( $this->sender_line() ),
				'code'         => trim( (string) $template ),
				'recipients'   => array( self::e164( $phone ) ),
				'params'       => (object) $params,
			)
		);
		if ( $result['ok'] ) {
			$ids                  = isset( $result['data']['data']['message_outbox_ids'] ) ? (array) $result['data']['data']['message_outbox_ids'] : array();
			$result['message_id'] = $ids ? (string) reset( $ids ) : '';
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function balance() {
		$result = $this->call( 'GET', 'payment/credit/mine' );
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
			'amount' => isset( $result['data']['data']['credit'] ) ? floor( (float) $result['data']['data']['credit'] ) : 0,
			'unit'   => 'rial', // IPPanel's credit is in Rial (with a fraction).
			'error'  => '',
		);
	}

	/**
	 * Patterns from the account (GET /patterns, 100 per page).
	 *
	 * @return array|WP_Error
	 */
	public function templates() {
		$out  = array();
		$page = 1;
		do {
			$result = $this->call( 'GET', 'patterns?page=' . $page . '&per_page=100' );
			if ( ! $result['ok'] ) {
				return new WP_Error( 'parsisms_templates', $result['error'] );
			}
			$items = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
			foreach ( $items as $item ) {
				$code = isset( $item['pattern_code'] ) ? (string) $item['pattern_code'] : '';
				if ( '' === $code || ( isset( $item['type'] ) && 'sms' !== $item['type'] ) ) {
					continue;
				}
				$text  = str_replace( array( "\r\n", "\r" ), "\n", isset( $item['pattern_message'] ) ? (string) $item['pattern_message'] : '' );
				$slots = $this->slots_in( $text );
				if ( ! $slots && ! empty( $item['variable'] ) && is_array( $item['variable'] ) ) {
					$slots = array_values( array_filter( wp_list_pluck( $item['variable'], 'name' ) ) );
				}
				$state        = self::state( $item );
				$reason       = '';
				if ( 'rejected' === $state ) {
					$reason = trim( (string) ( ! empty( $item['reject_text'] ) ? $item['reject_text'] : ( $item['admin_comment'] ?? '' ) ) );
				}
				$out[ $code ] = array(
					'text'     => $text,
					'approved' => 'approved' === $state,
					'state'    => $state,
					'reason'   => $reason,
					'slots'    => $slots,
					'title'    => isset( $item['title'] ) ? (string) $item['title'] : '',
				);
			}
			$last = isset( $result['data']['meta']['last_page'] ) ? (int) $result['data']['meta']['last_page'] : 1;
			++$page;
		} while ( $items && $page <= min( $last, 10 ) );

		return $out;
	}

	/**
	 * Call the Edge API.
	 *
	 * @param string     $http GET or POST.
	 * @param string     $path Path under /v1/api/.
	 * @param array|null $body JSON body.
	 * @return array
	 */
	private function call( $http, $path, $body = null ) {
		$request = array(
			'url'  => self::API . $path,
			'body' => $body,
		);
		if ( '' === $this->credential( 'api_key' ) ) {
			$result          = $this->result( $request );
			$result['error'] = __( 'API key is not set.', 'parsisms' );
			return $result;
		}

		$args = array(
			'headers' => array(
				'Authorization' => $this->credential( 'api_key' ),
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}

		$result = $this->http( $http, self::API . $path, $args, $request );
		if ( ! $result['code'] ) {
			return $result;
		}

		$meta = isset( $result['data']['meta'] ) ? $result['data']['meta'] : array();
		if ( $result['code'] < 300 && ! empty( $meta['status'] ) ) {
			$result['ok'] = true;
			return $result;
		}

		$message = isset( $meta['message'] ) ? (string) $meta['message'] : '';
		if ( ! empty( $meta['errors'] ) && is_array( $meta['errors'] ) ) {
			$details = array();
			foreach ( $meta['errors'] as $field => $errors ) {
				$details[] = $field . ': ' . implode( ' ', (array) $errors );
			}
			$message = trim( $message . ' (' . implode( '; ', $details ) . ')' );
		}
		$result['error'] = '' !== $message
			? trim( ( isset( $meta['message_code'] ) ? $meta['message_code'] . ': ' : '' ) . $message )
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $result['code'] );
		return $result;
	}

	/**
	 * Review state of a pattern: active (status id 1) is approved, inactive (id 2,
	 * shown as «رد شده») is rejected, anything else is still waiting.
	 *
	 * @param array $item Pattern from the API.
	 * @return string approved|pending|rejected
	 */
	private static function state( array $item ) {
		$status = isset( $item['pattern_status'] ) ? strtolower( (string) $item['pattern_status'] ) : '';
		$id     = isset( $item['pattern_status_id'] ) ? (int) $item['pattern_status_id'] : 0;
		if ( 'active' === $status || 1 === $id ) {
			return 'approved';
		}
		if ( in_array( $status, array( 'inactive', 'rejected', 'reject' ), true ) || 2 === $id ) {
			return 'rejected';
		}
		return 'pending';
	}

	/*
	 * ------------------------------------------------------------------
	 * Patterns: create (POST patterns/normal), edit (PUT patterns/normal/{code})
	 * and delete (DELETE patterns/normal/{code}).
	 * ------------------------------------------------------------------
	 */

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
	 * {@inheritDoc}
	 */
	public function create_help() {
		return __( 'The panel reviews every new pattern before it can be used. Your store name and address must be in the text, not as variables, and it must not be advertising.', 'parsisms' );
	}

	/**
	 * The store name is written as text in suggested patterns, not as a variable.
	 *
	 * @param string $variable Variable key.
	 * @return string|null
	 */
	public function draft_literal( $variable ) {
		return 'site_name' === $variable ? '' : null; // The store is named in the fixed last line.
	}

	/**
	 * Fixed last line «Store name [example.com]», as Mediana's plugin writes it for
	 * IPPanel patterns: the store and its address as text, never as variables.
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
	 * Variables named after what they hold: %full_name%, %order_number%, …
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		return preg_replace( '/[^a-z0-9_]/', '_', strtolower( $variable ) );
	}

	/**
	 * Body for create and edit.
	 *
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @return array
	 */
	private function pattern_body( $title, $text ) {
		$vars = array();
		foreach ( $this->slots_in( $text ) as $slot ) {
			$vars[] = array(
				'name' => $slot,
				'type' => 'string', // Values such as names and amounts with separators are not plain integers.
			);
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return array(
			'title'       => $title,
			'description' => trim( $title . ( '' !== $site ? ' — ' . $site : '' ) ),
			'is_share'    => false,
			'message'     => $text,
			'website'     => home_url( '/' ),
			'variable'    => $vars,
		);
	}

	/**
	 * POST patterns/normal.
	 *
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @param string $kind  Unused.
	 * @return string|WP_Error Pattern code.
	 */
	public function create_template( $title, $text, $kind = 'order' ) {
		$result = $this->call( 'POST', 'patterns/normal', $this->pattern_body( $title, $text ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		$code = isset( $result['data']['data']['pattern_code'] ) ? (string) $result['data']['data']['pattern_code'] : '';
		return '' !== $code ? $code : new WP_Error( 'parsisms_template', __( 'The panel did not return the new pattern code.', 'parsisms' ) );
	}

	/**
	 * PUT patterns/normal/{code}. The code stays the same.
	 *
	 * @param string $id    Pattern code.
	 * @param string $title Title.
	 * @param string $text  Pattern text.
	 * @param string $kind  Unused.
	 * @return string|WP_Error Pattern code.
	 */
	public function update_template( $id, $title, $text, $kind = 'order' ) {
		$result = $this->call( 'PUT', 'patterns/normal/' . rawurlencode( trim( (string) $id ) ), $this->pattern_body( $title, $text ) );
		return $result['ok'] ? (string) $id : new WP_Error( 'parsisms_template', $result['error'] );
	}

	/**
	 * DELETE patterns/normal/{code}.
	 *
	 * @param string $id Pattern code.
	 * @return true|WP_Error
	 */
	public function delete_template( $id ) {
		$result = $this->call( 'DELETE', 'patterns/normal/' . rawurlencode( trim( (string) $id ) ) );
		return $result['ok'] ? true : new WP_Error( 'parsisms_template', $result['error'] );
	}

	/**
	 * IPPanel's shared pattern line, used when no line of the user's own is set
	 * (Mediana's Edge plugin uses the same default).
	 */
	const SHARED_LINE = '3000505';

	/**
	 * The line patterns are sent from.
	 *
	 * @return string
	 */
	private function sender_line() {
		$line = trim( (string) $this->credential( 'from_number' ) );
		return '' !== $line ? $line : self::SHARED_LINE;
	}
}

<?php
/**
 * SMS.ir gateway (REST API v1, verify/template send).
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * SMS.ir.
 */
class ParsiSMS_SMSir extends ParsiSMS_Gateway {

	const API = 'https://api.sms.ir/v1/';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'smsir';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return __( 'SMS.ir', 'parsisms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		$fields                    = parent::fields();
		$fields['api_key']['help'] = __( 'SMS.ir panel → Developers → API keys.', 'parsisms' );
		return $fields;
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_label() {
		return __( 'Template ID', 'parsisms' );
	}

	/**
	 * Parameters are written #NAME# in SMS.ir templates.
	 *
	 * @return array
	 */
	public function template_syntax() {
		return array(
			'regex'   => '#([A-Za-z0-9_]+)#',
			'label'   => '#{s}#',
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
	 * Templates from the account (GET /v1/templates). Status 2 means approved.
	 *
	 * @return array|WP_Error id => [ text, approved, slots, title ]
	 */
	public function templates() {
		$out  = array();
		$size = 100;
		for ( $page = 1; $page <= 10; $page++ ) {
			$result = $this->call( 'GET', 'templates?pageNumber=' . $page . '&pageSize=' . $size );
			if ( ! $result['ok'] ) {
				return new WP_Error( 'parsisms_templates', $result['error'] );
			}
			$items = isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ? $result['data']['data'] : array();
			if ( isset( $items['items'] ) && is_array( $items['items'] ) ) {
				$items = $items['items'];
			}
			foreach ( $items as $item ) {
				$item = array_change_key_case( (array) $item, CASE_LOWER );
				$id   = isset( $item['id'] ) ? (string) $item['id'] : '';
				if ( '' === $id ) {
					continue;
				}
				$text  = str_replace( array( "\r\n", "\r" ), "\n", isset( $item['templatetext'] ) ? (string) $item['templatetext'] : '' );
				$slots = $this->slots_in( $text );
				if ( ! $slots && ! empty( $item['parameters'] ) && is_array( $item['parameters'] ) ) {
					foreach ( $item['parameters'] as $param ) {
						$param = array_change_key_case( (array) $param, CASE_LOWER );
						if ( ! empty( $param['name'] ) ) {
							$slots[] = (string) $param['name'];
						}
					}
				}
				$status     = isset( $item['status'] ) ? (int) $item['status'] : 0;
				$states     = array(
					1 => 'pending',
					2 => 'approved',
					3 => 'rejected',
				);
				$out[ $id ] = array(
					'text'     => $text,
					'approved' => 2 === $status,
					'state'    => isset( $states[ $status ] ) ? $states[ $status ] : '',
					'reason'   => isset( $item['rejectionreason'] ) ? (string) $item['rejectionreason'] : '',
					'slots'    => $slots,
					'title'    => isset( $item['title'] ) ? (string) $item['title'] : '',
				);
			}
			if ( count( $items ) < $size ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 */
	public function creates_templates() {
		return true;
	}

	/**
	 * Create a template (POST /v1/templates).
	 *
	 * @param string $title Title (SMS.ir allows 32 characters).
	 * @param string $text  Template text with #PARAMETER# values.
	 * @param string $kind  order or notice.
	 * @return string|WP_Error New template id.
	 */
	public function create_template( $title, $text, $kind ) {
		return $this->save_template( 'POST', 'templates', $title, $text, $kind );
	}

	/**
	 * {@inheritDoc}
	 */
	public function edits_templates() {
		return true;
	}

	/**
	 * Edit a template (PUT /v1/templates/{id}). SMS.ir refuses edits while a template is in review,
	 * and puts the template back into review afterwards.
	 *
	 * @param string $id    Template id.
	 * @param string $title Title.
	 * @param string $text  Template text.
	 * @param string $kind  order or notice.
	 * @return string|WP_Error Template id.
	 */
	public function update_template( $id, $title, $text, $kind ) {
		$id = preg_replace( '/\D+/', '', (string) $id );
		if ( '' === $id ) {
			return new WP_Error( 'parsisms_template', __( 'Unknown template.', 'parsisms' ) );
		}
		return $this->save_template( 'PUT', 'templates/' . $id, $title, $text, $kind );
	}

	/**
	 * Names from SMS.ir's own list of suggested variables, so reviewers recognise them.
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		$names = array(
			'full_name'    => 'FULLNAME',
			'order_number' => 'ORDER_NUMBER',
			'order_total'  => 'AMOUNT',
			'order_date'   => 'DATE',
			'order_status' => 'STATUS',
		);
		return isset( $names[ $variable ] ) ? $names[ $variable ] : parent::draft_slot( $variable );
	}

	/**
	 * Send a template to SMS.ir (create or edit).
	 *
	 * Parameter descriptions are filled from the plugin's variable names, which helps the panel's review.
	 *
	 * @param string $http  POST or PUT.
	 * @param string $path  API path.
	 * @param string $title Title.
	 * @param string $text  Template text.
	 * @param string $kind  order (type 3, order status) or notice (type 2, notification).
	 * @return string|WP_Error Template id.
	 */
	private function save_template( $http, $path, $title, $text, $kind ) {
		$slots = $this->slots_in( $text );
		if ( ! $slots ) {
			return new WP_Error( 'parsisms_template', __( 'The template needs at least one value like #NAME#.', 'parsisms' ) );
		}

		$labels = array();
		foreach ( ParsiSMS_Variables::definitions() as $key => $var ) {
			$labels[ $this->draft_slot( $key ) ] = $var['label'];
		}
		$parameters = array();
		foreach ( $slots as $slot ) {
			if ( isset( $labels[ $slot ] ) ) {
				$parameters[] = array(
					'name'        => $slot,
					'description' => $labels[ $slot ],
				);
			}
		}

		$body = array(
			'title'        => mb_substr( trim( (string) $title ), 0, 32 ),
			'templateText' => (string) $text,
		);
		// The category is set when creating; an edit keeps whatever the template already has.
		if ( 'POST' === $http ) {
			$body['type'] = 'order' === $kind ? 3 : 2;
		}
		if ( $parameters ) {
			$body['parameters'] = $parameters;
		}

		$result = $this->call( $http, $path, $body );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		$id = isset( $result['data']['data'] ) ? (string) $result['data']['data'] : '';
		return '' !== $id ? $id : new WP_Error( 'parsisms_template', __( 'The panel did not return a template id.', 'parsisms' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_pattern( $phone, $template, array $values ) {
		$parameters = array();
		foreach ( $values as $slot => $value ) {
			$parameters[] = array(
				'name'  => (string) $slot,
				'value' => (string) $value,
			);
		}

		$result = $this->call(
			'POST',
			'send/verify',
			array(
				// SMS.ir examples use the number without the leading zero (9120000000).
				'mobile'     => substr( $phone, 1 ),
				'templateId' => (int) preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( $template ) ),
				'parameters' => $parameters,
			)
		);
		if ( $result['ok'] ) {
			$result['message_id'] = isset( $result['data']['data']['messageId'] ) ? (string) $result['data']['data']['messageId'] : '';
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function balance() {
		$result = $this->call( 'GET', 'credit' );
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
			'amount' => isset( $result['data']['data'] ) && is_numeric( $result['data']['data'] ) ? (float) $result['data']['data'] : 0,
			'unit'   => 'sms', // SMS.ir reports credit as a number of messages, not money.
			'error'  => '',
		);
	}

	/**
	 * Call the API.
	 *
	 * @param string     $http GET or POST.
	 * @param string     $path Path under /v1/.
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
				'x-api-key'    => $this->credential( 'api_key' ),
				'Content-Type' => 'application/json',
				'Accept'       => 'text/plain',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}

		$result = $this->http( $http, self::API . $path, $args, $request );
		if ( ! $result['code'] ) {
			return $result;
		}

		$status = isset( $result['data']['status'] ) ? (int) $result['data']['status'] : 0;
		if ( 1 === $status ) {
			$result['ok'] = true;
			return $result;
		}

		$message         = isset( $result['data']['message'] ) ? (string) $result['data']['message'] : '';
		$result['error'] = '' !== $message
			? sprintf( '%d: %s', $status, $message )
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $result['code'] );
		return $result;
	}

	/**
	 * SMS.ir only approves templates that carry the website address as plain text.
	 *
	 * @return string
	 */
	public function template_footer() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host ? preg_replace( '/^www\./i', '', $host ) : '';
	}

	/**
	 * Help under the new-template form.
	 *
	 * @return string
	 */
	public function create_help() {
		return __( 'SMS.ir reviews every new template before it can be used. A variable for the site such as #SITE# is not accepted.', 'parsisms' );
	}

	/**
	 * SMS.ir does not approve a variable for the site; the address is a fixed last line instead.
	 *
	 * @param string $variable Variable key.
	 * @return string|null
	 */
	public function draft_literal( $variable ) {
		return 'site_name' === $variable ? '' : null;
	}

	/**
	 * Site variables SMS.ir rejects in templates.
	 *
	 * @return string[]
	 */
	public function refused_slots() {
		return array( 'SITE', 'SITE_NAME', 'SITENAME', 'SITE_URL', 'SITEURL', 'WEBSITE', 'URL', 'LINK' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function deletes_templates() {
		return true;
	}

	/**
	 * DELETE /v1/templates/{id}. Earlier reports stay; the id can no longer be sent with.
	 *
	 * @param string $id Template id.
	 * @return true|WP_Error
	 */
	public function delete_template( $id ) {
		$id = (int) preg_replace( '/\D+/', '', ParsiSMS_Phone::latin_digits( (string) $id ) );
		if ( ! $id ) {
			return new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
		}
		$result = $this->call( 'DELETE', 'templates/' . $id );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		if ( isset( $result['data']['data'] ) && false === $result['data']['data'] ) {
			return new WP_Error( 'parsisms_template', __( 'The panel did not delete the template.', 'parsisms' ) );
		}
		return true;
	}
}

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
	 * {@inheritDoc}
	 */
	public function fields() {
		$fields                    = parent::fields();
		$fields['api_key']['help'] = __( 'Kavenegar panel → Account settings → API key.', 'parsisms' );
		return $fields;
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_label() {
		return __( 'Template name', 'parsisms' );
	}

	/**
	 * Kavenegar tokens: %token, %token2, %token3, %token10, %token20.
	 *
	 * @return array
	 */
	public function template_syntax() {
		return array(
			'regex'   => '%(token(?:20|10|2|3)?)(?![0-9A-Za-z_])',
			'label'   => '%{s}',
			'numeric' => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function fixed_slots() {
		return array( 'token', 'token2', 'token3', 'token10', 'token20' );
	}

	/**
	 * token/token2/token3 accept no spaces, token10 up to 4 and token20 up to 8.
	 *
	 * @param string $slot Slot key.
	 * @return int
	 */
	public function slot_spaces( $slot ) {
		$limits = array(
			'token'   => 0,
			'token2'  => 0,
			'token3'  => 0,
			'token10' => 4,
			'token20' => 8,
		);
		return isset( $limits[ $slot ] ) ? $limits[ $slot ] : 0;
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
	public function send_pattern( $phone, $template, array $values ) {
		$body = array(
			'receptor' => $phone,
			'template' => $template,
		);
		foreach ( $this->fixed_slots() as $slot ) {
			if ( isset( $values[ $slot ] ) ) {
				$body[ $slot ] = $values[ $slot ];
			}
		}
		if ( ! isset( $body['token'] ) ) {
			$body['token'] = '-';
		}

		$result = $this->call( 'verify/lookup.json', $body );
		if ( $result['ok'] ) {
			$entry                = isset( $result['data']['entries'][0] ) ? $result['data']['entries'][0] : array();
			$result['message_id'] = isset( $entry['messageid'] ) ? (string) $entry['messageid'] : '';
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function balance() {
		$result = $this->call( 'account/info.json', array() );
		if ( ! $result['ok'] ) {
			return array(
				'ok'     => false,
				'amount' => 0,
				'unit'   => '',
				'error'  => $result['error'],
			);
		}
		$rial = isset( $result['data']['entries']['remaincredit'] ) ? (float) $result['data']['entries']['remaincredit'] : 0;
		return array(
			'ok'     => true,
			'amount' => $rial / 10,
			'unit'   => 'toman',
			'error'  => '',
		);
	}

	/**
	 * Templates from the account (verify/templatelist).
	 *
	 * @return array|WP_Error
	 */
	public function templates() {
		$out  = array();
		$page = 1;
		do {
			$result = $this->call( 'verify/templatelist.json', $page > 1 ? array( 'page' => $page ) : array(), 'GET' );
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
					'pid'      => isset( $entry['id'] ) ? (int) $entry['id'] : 0,
					'text'     => $text,
					'approved' => isset( $entry['approvalstatus'] ) && 'Approved' === $entry['approvalstatus'],
					'state'    => isset( $entry['approvalstatus'] ) ? strtr( $entry['approvalstatus'], array( 'Approved' => 'approved', 'PendingReview' => 'pending', 'Rejected' => 'rejected' ) ) : '',
					'slots'    => $this->slots_in( $text ),
				);
				++$added;
			}
			$pages = isset( $result['data']['metadata']['totalpages'] ) ? (int) $result['data']['metadata']['totalpages'] : 1;
			++$page;
		} while ( $added > 0 && $page <= min( $pages, 10 ) );

		return $out;
	}

	/**
	 * Call the API.
	 *
	 * @param string $method Path like "verify/lookup.json".
	 * @param array  $body   Fields.
	 * @param string $http   POST or GET.
	 * @return array
	 */
	private function call( $method, array $body, $http = 'POST' ) {
		$key     = $this->credential( 'api_key' );
		$request = array(
			'url'  => self::API . '{API_KEY}/' . $method,
			'body' => $body,
		);

		if ( '' === $key ) {
			$result          = $this->result( $request );
			$result['error'] = __( 'API key is not set.', 'parsisms' );
			return $result;
		}

		$url    = self::API . rawurlencode( $key ) . '/' . $method;
		$result = 'GET' === $http
			? $this->http( 'GET', add_query_arg( array_map( 'rawurlencode', $body ), $url ), array(), $request )
			: $this->http( 'POST', $url, array( 'body' => $body ), $request );

		if ( $result['code'] ) {
			$data   = $result['data'];
			$status = isset( $data['return']['status'] ) ? (int) $data['return']['status'] : $result['code'];
			if ( 200 === $status ) {
				$result['ok'] = true;
			} else {
				$result['error'] = isset( $data['return']['message'] ) && '' !== $data['return']['message']
					? sprintf( '%d: %s', $status, $data['return']['message'] )
					/* translators: %d: HTTP status code */
					: sprintf( __( 'Unexpected response from gateway (HTTP %d).', 'parsisms' ), $result['code'] );
			}
		}
		return $result;
	}

	/*
	 * ------------------------------------------------------------------
	 * Templates: create, edit and delete (verify/addtemplate, updatetemplate,
	 * deletetemplate). Kavenegar sends by template name, so the name is the
	 * template's key in the plugin and is not changed by an edit.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Slots handed out by render_draft(), in order.
	 *
	 * @var string[]
	 */
	private $draft_free = array();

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
	 * Names are English letters and digits only (no spaces or underscores).
	 *
	 * @return array
	 */
	public function title_rules() {
		return array(
			'label'   => __( 'Template name', 'parsisms' ),
			'pattern' => '^[A-Za-z0-9]+$',
			'help'    => __( 'English letters and digits only, without spaces or underscores. It cannot be changed later.', 'parsisms' ),
			'ltr'     => true,
			'renames' => false,
		);
	}

	/**
	 * Name from the message, e.g. status_on-hold → OrderOnHold, admin_new_order → AdminNewOrder.
	 *
	 * @param string $event Event key.
	 * @param string $label Event label.
	 * @return string
	 */
	public function draft_title( $event, $label ) {
		$event = preg_replace( '/^status_/', 'order_', $event );
		if ( 'tracking' === $event ) {
			$event = 'order_tracking';
		}
		$parts = preg_split( '/[^A-Za-z0-9]+/', $event, -1, PREG_SPLIT_NO_EMPTY );
		return substr( implode( '', array_map( 'ucfirst', array_map( 'strtolower', $parts ) ) ), 0, 32 );
	}

	/**
	 * Approved Kavenegar templates carry the site address as plain text, so every
	 * template gets it as a fixed last line, as on SMS.ir.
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
		return __( 'Kavenegar reviews every new template before it can be used. It must be in Persian, name your store and must not be advertising.', 'parsisms' );
	}

	/**
	 * The store name is written as text; values the customer sees change, the store does not.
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
	 * Hand out token slots: values without spaces get token, token2, token3 (which
	 * take no spaces); names and other text with spaces get token10 and token20.
	 *
	 * @param string $draft Draft text.
	 * @return array
	 */
	public function render_draft( $draft ) {
		$this->draft_free = array(
			'plain'  => array( 'token', 'token2', 'token3' ),
			'spaced' => array( 'token10', 'token20' ),
		);
		$out = parent::render_draft( $draft );

		// Kavenegar needs %token in every template: when only token10/20 were used, the first becomes %token.
		if ( $out['tokens'] && ! isset( $out['tokens']['token'] ) ) {
			$first          = array_key_first( $out['tokens'] );
			$out['text']    = preg_replace( '/%' . preg_quote( $first, '/' ) . '(?![0-9A-Za-z_])/', '%token', $out['text'] );
			$tokens         = array( 'token' => $out['tokens'][ $first ] );
			unset( $out['tokens'][ $first ] );
			$out['tokens'] = $tokens + $out['tokens'];
		}
		return $out;
	}

	/**
	 * Next free token for a variable.
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		$defs   = ParsiSMS_Variables::definitions();
		$spaced = ! empty( $defs[ $variable ]['spaces'] );
		$first  = $spaced ? 'spaced' : 'plain';
		$second = $spaced ? 'plain' : 'spaced';
		if ( ! empty( $this->draft_free[ $first ] ) ) {
			return array_shift( $this->draft_free[ $first ] );
		}
		if ( ! empty( $this->draft_free[ $second ] ) ) {
			return array_shift( $this->draft_free[ $second ] );
		}
		return 'token20';
	}

	/**
	 * Fields every add/update sends: a website template, sent by SMS, no voice fallback.
	 *
	 * @param string $name Template name.
	 * @param string $text Template text.
	 * @return array|WP_Error
	 */
	private function template_body( $name, $text ) {
		if ( ! preg_match( '/%token(?![0-9A-Za-z_])/', $text ) ) {
			return new WP_Error( 'parsisms_template', __( 'Kavenegar templates must contain %token.', 'parsisms' ) );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return array(
			'name'           => $name,
			'sourceType'     => 0,
			'sendMethod'     => 1,
			'fallBackMethod' => 3,
			'sourceUrl'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ), // As the panel asks: www.example.com, no https://.
			'sourceName'     => '' !== $site ? $site : (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'textMessage'    => $text,
		);
	}

	/**
	 * Kavenegar's numeric id of a template, by name.
	 *
	 * @param string $name Template name.
	 * @return int
	 */
	private function template_pid( $name ) {
		$templates = $this->templates();
		return ! is_wp_error( $templates ) && isset( $templates[ $name ]['pid'] ) ? (int) $templates[ $name ]['pid'] : 0;
	}

	/**
	 * POST verify/addtemplate.json.
	 *
	 * @param string $title Template name.
	 * @param string $text  Template text.
	 * @param string $kind  Unused.
	 * @return string|WP_Error Template name.
	 */
	public function create_template( $title, $text, $kind = 'order' ) {
		$body = $this->template_body( $title, $text );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$result = $this->call( 'verify/addtemplate.json', $body );
		if ( ! $result['ok'] ) {
			return new WP_Error( 'parsisms_template', $result['error'] );
		}
		return isset( $result['data']['entries']['name'] ) && '' !== $result['data']['entries']['name'] ? (string) $result['data']['entries']['name'] : $title;
	}

	/**
	 * POST verify/updatetemplate.json. The name stays the same.
	 *
	 * @param string $id    Template name.
	 * @param string $title Unused; the name cannot change.
	 * @param string $text  Template text.
	 * @param string $kind  Unused.
	 * @return string|WP_Error Template name.
	 */
	public function update_template( $id, $title, $text, $kind = 'order' ) {
		$pid = $this->template_pid( $id );
		if ( ! $pid ) {
			return new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
		}
		$body = $this->template_body( $id, $text );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$result = $this->call( 'verify/updatetemplate.json', array( 'templateId' => $pid ) + $body );
		return $result['ok'] ? $id : new WP_Error( 'parsisms_template', $result['error'] );
	}

	/**
	 * POST verify/deletetemplate.json.
	 *
	 * @param string $id Template name.
	 * @return true|WP_Error
	 */
	public function delete_template( $id ) {
		$pid = $this->template_pid( $id );
		if ( ! $pid ) {
			return new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
		}
		$result = $this->call( 'verify/deletetemplate.json', array( 'id' => $pid ) );
		return $result['ok'] ? true : new WP_Error( 'parsisms_template', $result['error'] );
	}
}

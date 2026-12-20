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
 * A gateway sends pattern (template) messages. Each panel marks the values in
 * its template text differently (%token, %name%, {0}, #NAME#); a gateway
 * describes that with template_syntax() and the plugin builds the token
 * fields, preview and validation from it.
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
	 * Send one pattern message.
	 *
	 * @param string $phone    Recipient, normalized to 09xxxxxxxxx.
	 * @param string $template Template name / pattern code / id.
	 * @param array  $values   Slot => value (already prepared).
	 * @return array{ok:bool,message_id:string,error:string,retry:bool,request:array,response:mixed}
	 */
	abstract public function send_pattern( $phone, $template, array $values );

	/**
	 * Account balance.
	 *
	 * @return array{ok:bool,amount:float,unit:string,error:string} unit: toman, rial, sms (number of messages) or '' when the API does not say.
	 */
	abstract public function balance();

	/**
	 * How values are marked in template text.
	 *
	 * regex: pattern source (no delimiters) whose first group is the slot key,
	 * label: how to show a slot, with {s} for the key,
	 * numeric: slots are positions (0, 1, 2…) and are ordered by number.
	 *
	 * @return array{regex:string,label:string,numeric:bool}
	 */
	abstract public function template_syntax();

	/**
	 * Credential fields: key => [ label, type (text|secret), help, placeholder, required ].
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'api_key' => array(
				'label'       => __( 'API key', 'parsisms' ),
				'type'        => 'secret',
				'help'        => '',
				'placeholder' => __( 'Paste your API key', 'parsisms' ),
				'required'    => true,
			),
		);
	}

	/**
	 * What the template identifier is called in this panel (template name, pattern code, …).
	 *
	 * @return string
	 */
	public function template_label() {
		return __( 'Template', 'parsisms' );
	}

	/**
	 * Slots to show when the template text is unknown (only gateways with fixed slot names have them).
	 *
	 * @return string[]
	 */
	public function fixed_slots() {
		return array();
	}

	/**
	 * Maximum spaces a slot accepts; -1 means no limit.
	 *
	 * @param string $slot Slot key.
	 * @return int
	 */
	public function slot_spaces( $slot ) {
		unset( $slot );
		return -1;
	}

	/**
	 * Templates stored in the account, if the API can list them.
	 *
	 * @return array|WP_Error name => [ 'text' => string, 'approved' => bool, 'slots' => string[],
	 *                        optional 'title', 'state' (approved|pending|rejected), 'reason' ]
	 */
	public function templates() {
		return new WP_Error( 'parsisms_unsupported', '' );
	}

	/**
	 * Whether templates can be created from the plugin. Gateways opt in one by one.
	 *
	 * @return bool
	 */
	public function creates_templates() {
		return false;
	}

	/**
	 * Create a template in the panel. New templates usually wait for the panel's review.
	 *
	 * @param string $title Title shown in the panel.
	 * @param string $text  Template text in this gateway's syntax.
	 * @param string $kind  order (order updates for customers) or notice (manager notices).
	 * @return string|WP_Error New template identifier.
	 */
	public function create_template( $title, $text, $kind ) {
		unset( $title, $text, $kind );
		return new WP_Error( 'parsisms_unsupported', __( 'This SMS panel does not support creating templates from the plugin.', 'parsisms' ) );
	}

	/**
	 * Whether existing templates can be edited from the plugin.
	 *
	 * @return bool
	 */
	public function edits_templates() {
		return false;
	}

	/**
	 * Change an existing template. Edited templates usually go back to review.
	 *
	 * @param string $id    Template identifier.
	 * @param string $title Title.
	 * @param string $text  Template text.
	 * @param string $kind  order or notice.
	 * @return string|WP_Error Template identifier.
	 */
	public function update_template( $id, $title, $text, $kind ) {
		unset( $id, $title, $text, $kind );
		return new WP_Error( 'parsisms_unsupported', __( 'This SMS panel does not support editing templates from the plugin.', 'parsisms' ) );
	}

	/**
	 * Slot name used for a variable when the plugin writes a template.
	 *
	 * @param string $variable Variable key.
	 * @return string
	 */
	public function draft_slot( $variable ) {
		$names = array(
			'full_name'     => 'NAME',
			'first_name'    => 'FIRSTNAME',
			'last_name'     => 'LASTNAME',
			'order_number'  => 'ORDER',
			'order_total'   => 'TOTAL',
			'currency'      => 'CURRENCY',
			'order_date'    => 'DATE',
			'order_status'  => 'STATUS',
			'tracking_code' => 'TRACKING',
			'product_name'  => 'PRODUCT',
			'stock'         => 'STOCK',
			'sku'           => 'SKU',
			'site_name'     => 'SITE',
		);
		return isset( $names[ $variable ] ) ? $names[ $variable ] : strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $variable ) );
	}

	/**
	 * Turn a draft with {variable} placeholders into this gateway's template text.
	 *
	 * @param string $draft Draft text.
	 * @return array{text:string,tokens:array} tokens: slot => variable.
	 */
	public function render_draft( $draft ) {
		$tokens = array();
		$text   = preg_replace_callback(
			'/\{([a-z_]+)\}/',
			function ( $m ) use ( &$tokens ) {
				$literal = $this->draft_literal( $m[1] );
				if ( null !== $literal ) {
					return $literal;
				}
				$slot            = $this->draft_slot( $m[1] );
				$tokens[ $slot ] = $m[1];
				return $this->slot_label( $slot );
			},
			(string) $draft
		);
		return array(
			'text'   => $this->add_footer( $this->clean_text( $text ) ),
			'tokens' => $tokens,
		);
	}

	/**
	 * Suggested title (or name) of a new template for one message.
	 *
	 * @param string $event Event key.
	 * @param string $label Event label.
	 * @return string
	 */
	public function draft_title( $event, $label ) {
		return mb_substr( $label, 0, 32 );
	}

	/**
	 * How the panel names templates in the create form.
	 *
	 * @return array{label:string,pattern:string,help:string,ltr:bool,renames:bool}
	 *         pattern: JS/PHP regex without delimiters the title must match ('' for any);
	 *         renames: whether an edit may change it.
	 */
	public function title_rules() {
		return array(
			'label'   => __( 'Title in the panel', 'parsisms' ),
			'pattern' => '',
			'help'    => '',
			'ltr'     => false,
			'renames' => true,
		);
	}

	/**
	 * Whether rejected templates can be deleted from the plugin.
	 * Approved templates are never deleted here: the same panel account may use them elsewhere.
	 *
	 * @return bool
	 */
	public function deletes_templates() {
		return false;
	}

	/**
	 * Delete a template in the panel.
	 *
	 * @param string $id Template id.
	 * @return true|WP_Error
	 */
	public function delete_template( $id ) {
		return new WP_Error( 'parsisms_template', __( 'This SMS panel does not support deleting templates.', 'parsisms' ) );
	}

	/**
	 * Fixed text to write in a suggested template instead of a variable, for
	 * variables the panel does not accept. Null keeps the variable.
	 *
	 * @param string $variable Variable key.
	 * @return string|null
	 */
	public function draft_literal( $variable ) {
		return null;
	}

	/**
	 * Slots the panel refuses in new templates; they are removed before submitting.
	 *
	 * @return string[]
	 */
	public function refused_slots() {
		return array();
	}

	/**
	 * Remove refused slots and the empty lines they leave behind.
	 *
	 * @param string $text Template text.
	 * @return string
	 */
	public function clean_text( $text ) {
		$syntax = $this->template_syntax();
		foreach ( $this->refused_slots() as $slot ) {
			$text = str_ireplace( str_replace( '{s}', $slot, $syntax['label'] ), '', $text );
		}
		$lines = array_map( 'rtrim', explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) ) );
		$text  = preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) );
		return trim( preg_replace( "/[ \t]+\n/", "\n", $text ) );
	}

	/**
	 * Fixed text the panel wants at the end of every new template, such as the
	 * website address. Empty when the panel has no such rule.
	 *
	 * @return string
	 */
	public function template_footer() {
		return '';
	}

	/**
	 * Add the footer to a template text when it is missing.
	 *
	 * @param string $text Template text.
	 * @return string
	 */
	public function add_footer( $text ) {
		$footer = $this->template_footer();
		if ( '' === $footer || false !== stripos( $text, $footer ) ) {
			return $text;
		}
		return rtrim( $text ) . "\n" . $footer;
	}

	/**
	 * Help under the new-template form.
	 *
	 * @return string
	 */
	public function create_help() {
		return __( 'The panel reviews every new template before it can be used; avoid links and advertising.', 'parsisms' );
	}

	/**
	 * Whether this gateway can list templates.
	 *
	 * @return bool
	 */
	public function lists_templates() {
		return false;
	}

	/**
	 * Whether one template can be fetched by its code, for templates the list
	 * does not include (Mediana lists only the newest few).
	 *
	 * @return bool
	 */
	public function looks_up_templates() {
		return false;
	}

	/**
	 * One template by code, in the same shape as templates() entries.
	 *
	 * @param string $code Template code.
	 * @return array|WP_Error
	 */
	public function template_lookup( $code ) {
		return new WP_Error( 'parsisms_template', __( 'Template not found.', 'parsisms' ) );
	}

	/**
	 * A saved credential.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	public function credential( $key ) {
		$saved = ParsiSMS_Settings::credentials( $this->id() );
		return isset( $saved[ $key ] ) ? trim( (string) $saved[ $key ] ) : '';
	}

	/**
	 * Whether all required credentials are entered.
	 *
	 * @return bool
	 */
	public function is_configured() {
		foreach ( $this->fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === $this->credential( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Slots used in a template text, in send order.
	 *
	 * @param string $text Template text.
	 * @return string[]
	 */
	public function slots_in( $text ) {
		$syntax = $this->template_syntax();
		if ( ! preg_match_all( '/' . str_replace( '/', '\/', $syntax['regex'] ) . '/u', (string) $text, $m ) ) {
			return array();
		}
		$slots = array_values( array_unique( $m[1] ) );
		if ( ! empty( $syntax['numeric'] ) ) {
			sort( $slots, SORT_NUMERIC );
		}
		return $slots;
	}

	/**
	 * Slots a template needs, from its saved text or the account's template list.
	 *
	 * @param string $template Template identifier.
	 * @param string $text     Template text entered by the user, if any.
	 * @return string[]
	 */
	public function required_slots( $template, $text = '' ) {
		if ( '' !== trim( (string) $text ) ) {
			return $this->slots_in( $text );
		}
		$cached = get_transient( $this->template_cache_key() );
		if ( is_array( $cached ) && isset( $cached[ $template ]['slots'] ) ) {
			return (array) $cached[ $template ]['slots'];
		}
		return array();
	}

	/**
	 * Show a slot the way it is written in the template.
	 *
	 * @param string $slot Slot key.
	 * @return string
	 */
	public function slot_label( $slot ) {
		$syntax = $this->template_syntax();
		return str_replace( '{s}', $slot, $syntax['label'] );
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
		$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
		if ( '' === $value ) {
			return '-';
		}
		$limit = $this->slot_spaces( $slot );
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
	 * Settings the admin screen needs to build token fields in the browser.
	 *
	 * @return array
	 */
	public function ui_config() {
		$spaces = array();
		foreach ( $this->fixed_slots() as $slot ) {
			$spaces[ $slot ] = $this->slot_spaces( $slot );
		}
		return array(
			'id'     => $this->id(),
			'syntax' => $this->template_syntax(),
			'fixed'  => $this->fixed_slots(),
			'spaces' => (object) $spaces,
			'listed' => $this->lists_templates(),
			'edits'  => $this->edits_templates(),
			'footer' => $this->template_footer(),
			'refuse' => $this->refused_slots(),
			'deletes'=> $this->deletes_templates(),
			'lookup' => $this->looks_up_templates(),
			'title'  => $this->title_rules(),
		);
	}

	/**
	 * Transient key of the template list.
	 *
	 * @return string
	 */
	public function template_cache_key() {
		return 'parsisms_tpl2_' . $this->id();
	}

	/**
	 * Cached templates (12 hours). Returns null when the gateway cannot list them or the request failed.
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return array|null
	 */
	public function cached_templates( $refresh = false ) {
		if ( ! $this->lists_templates() ) {
			return null;
		}
		$key = $this->template_cache_key();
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
		$this->cache_templates( $templates );
		return $templates;
	}

	/**
	 * Store the template list. While a template waits for the panel's review the
	 * list is kept only 5 minutes, so its new status shows up soon.
	 *
	 * @param array $templates Templates.
	 */
	public function cache_templates( array $templates ) {
		$waiting = false;
		foreach ( $templates as $tpl ) {
			if ( isset( $tpl['state'] ) && 'pending' === $tpl['state'] ) {
				$waiting = true;
				break;
			}
		}
		set_transient( $this->template_cache_key(), $templates, $waiting ? 5 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Empty result used by the HTTP helpers.
	 *
	 * @param array $request Request description for the log (credentials removed).
	 * @return array
	 */
	protected function result( array $request ) {
		return array(
			'ok'         => false,
			'message_id' => '',
			'error'      => '',
			'retry'      => false,
			'request'    => $request,
			'response'   => null,
			'data'       => array(),
		);
	}

	/**
	 * Send an HTTP request and decode JSON. Credentials never reach the log.
	 *
	 * @param string $method  GET or POST.
	 * @param string $url     URL.
	 * @param array  $args    wp_remote_request() args (body, headers).
	 * @param array  $request What to store in the log as the request.
	 * @return array result() plus 'code' and decoded 'data'.
	 */
	protected function http( $method, $url, array $args, array $request ) {
		$result = $this->result( $this->redact( $request ) );
		$args   = array_merge( array( 'timeout' => 15 ), $args, array( 'method' => $method ) );

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$result['error']    = $response->get_error_message();
			$result['retry']    = true;
			$result['response'] = array( 'wp_error' => $response->get_error_message() );
			$result['code']     = 0;
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		$result['code']     = $code;
		$result['data']     = is_array( $data ) ? $data : array();
		$result['response'] = is_array( $data ) ? $this->redact( $data ) : array(
			'http' => $code,
			'body' => mb_substr( $raw, 0, 1000 ),
		);
		$result['retry']    = $code >= 500;
		return $result;
	}

	/**
	 * Remove saved credentials from anything that goes into the log.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public function redact( $value ) {
		$secrets = array();
		foreach ( array_keys( $this->fields() ) as $key ) {
			$secret = $this->credential( $key );
			if ( strlen( $secret ) >= 4 && 'secret' === $this->fields()[ $key ]['type'] ) {
				$secrets[] = $secret;
			}
		}
		if ( ! $secrets ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = $this->redact( $v );
			}
			return $value;
		}
		return is_string( $value ) ? str_replace( $secrets, '***', $value ) : $value;
	}

	/**
	 * Active gateway instance.
	 *
	 * @return ParsiSMS_Gateway
	 */
	public static function active() {
		return self::get( (string) ParsiSMS_Settings::get( 'gateway', 'kavenegar' ) );
	}

	/**
	 * Gateway instance by id (Kavenegar if unknown).
	 *
	 * @param string $id Gateway id.
	 * @return ParsiSMS_Gateway
	 */
	public static function get( $id ) {
		static $instances = array();
		$gateways = self::available();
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
		$gateways = apply_filters(
			'parsisms_gateways',
			array(
				'kavenegar'   => 'ParsiSMS_Kavenegar',
				'melipayamak' => 'ParsiSMS_Melipayamak',
				'ippanel'     => 'ParsiSMS_IPPanel',
				'mediana'     => 'ParsiSMS_Mediana',
				'smsir'       => 'ParsiSMS_SMSir',
				'farazsms'    => 'ParsiSMS_Farazsms',
			)
		);
		return array_filter(
			$gateways,
			static function ( $class ) {
				return is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, 'ParsiSMS_Gateway' );
			}
		);
	}
}

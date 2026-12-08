<?php
/**
 * Queues and sends messages through Action Scheduler.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sender.
 */
class ParsiSMS_Sender {

	const ACTION       = 'parsisms_send';
	const GROUP        = 'parsisms';
	const MAX_ATTEMPTS = 3;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::ACTION, array( __CLASS__, 'process' ) );
	}

	/**
	 * Queue a message for an event using its saved configuration.
	 *
	 * @param string              $event  Event key.
	 * @param WC_Order|WC_Product $object Source object.
	 * @param string              $phone    Raw recipient.
	 * @param bool                $schedule Hand to Action Scheduler (false = caller processes it).
	 * @return int Log id (0 if skipped).
	 */
	public static function queue_event( $event, $object, $phone, $schedule = true ) {
		$config = ParsiSMS_Settings::event( $event );
		$id     = self::create( $event, $object, $phone, $config['template'], $config['tokens'], $config['text'] );
		if ( $id && $schedule ) {
			self::schedule( $id );
		}
		return $id;
	}

	/**
	 * Create a log row with the final parameters. Invalid input is logged as skipped.
	 *
	 * @param string              $event    Event key.
	 * @param WC_Order|WC_Product $object   Source object.
	 * @param string              $phone    Raw recipient.
	 * @param string              $template Template name.
	 * @param array               $tokens   Slot => variable key.
	 * @param string              $text     Template text entered by the user (gateways that cannot list templates).
	 * @return int Log id; 0 when the row was skipped.
	 */
	public static function create( $event, $object, $phone, $template, array $tokens, $text = '' ) {
		$order_id = $object instanceof WC_Order ? $object->get_id() : 0;
		$template = trim( (string) $template );
		$normal   = ParsiSMS_Phone::normalize( $phone );
		$base     = array(
			'event'     => $event,
			'recipient' => $normal ? $normal : mb_substr( (string) $phone, 0, 20 ),
			'order_id'  => $order_id,
			'template'  => $template,
		);

		if ( ! $normal ) {
			ParsiSMS_Logger::insert( $base + array( 'status' => 'skipped', 'error' => __( 'No valid mobile number.', 'parsisms' ) ) );
			return 0;
		}
		if ( '' === $template ) {
			ParsiSMS_Logger::insert( $base + array( 'status' => 'skipped', 'error' => __( 'Template name is not set.', 'parsisms' ) ) );
			return 0;
		}

		$gateway = ParsiSMS_Gateway::active();
		$values  = self::build_values( $object, $tokens );

		// Every value the template uses must be sent, or the gateway rejects the message.
		foreach ( $gateway->required_slots( $template, $text ) as $slot ) {
			if ( ! isset( $values[ $slot ] ) ) {
				$values[ $slot ] = '-';
			}
		}

		return ParsiSMS_Logger::insert(
			$base + array(
				'status' => 'queued',
				'params' => array(
					'gateway' => $gateway->id(),
					'values'  => $values,
				),
			)
		);
	}

	/**
	 * Map slots to prepared variable values.
	 *
	 * @param WC_Order|WC_Product $object Source object.
	 * @param array               $tokens Slot => variable key.
	 * @return array Slot => value.
	 */
	public static function build_values( $object, array $tokens ) {
		$gateway = ParsiSMS_Gateway::active();
		$values  = ParsiSMS_Variables::values( $object );
		$out     = array();
		foreach ( $tokens as $slot => $var ) {
			if ( '' === (string) $var || ! preg_match( '/^[A-Za-z0-9_]{1,40}$/', (string) $slot ) ) {
				continue;
			}
			$out[ $slot ] = $gateway->prepare_value( $slot, isset( $values[ $var ] ) ? $values[ $var ] : '' );
		}
		return $out;
	}

	/**
	 * Hand a queued row to Action Scheduler (or send now if unavailable).
	 *
	 * @param int $log_id Log id.
	 * @param int $delay  Seconds.
	 */
	public static function schedule( $log_id, $delay = 0 ) {
		if ( $delay > 0 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay, self::ACTION, array( (int) $log_id ), self::GROUP );
		} elseif ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array( (int) $log_id ), self::GROUP );
		} else {
			self::process( $log_id );
		}
	}

	/**
	 * Send one queued row. Runs inside Action Scheduler, or directly for tests.
	 *
	 * @param int $log_id Log id.
	 * @return array|null Updated row.
	 */
	public static function process( $log_id ) {
		$row = ParsiSMS_Logger::get( (int) $log_id );
		if ( ! $row || 'queued' !== $row['status'] || ! ParsiSMS_Logger::claim( $row['id'] ) ) {
			return $row;
		}

		$attempts = (int) $row['attempts'] + 1;
		$values   = isset( $row['params']['values'] ) && is_array( $row['params']['values'] ) ? $row['params']['values'] : array();
		// Send through the gateway the row was prepared for, even if the active one changed since.
		$gateway  = isset( $row['params']['gateway'] ) ? ParsiSMS_Gateway::get( (string) $row['params']['gateway'] ) : ParsiSMS_Gateway::active();
		$result   = $gateway->send_pattern( $row['recipient'], $row['template'], $values );

		$update = array(
			'attempts'   => $attempts,
			'request'    => $result['request'],
			'response'   => $result['response'],
			'message_id' => $result['message_id'],
			'error'      => $result['error'],
		);

		if ( $result['ok'] ) {
			$update['status'] = 'sent';
		} elseif ( $result['retry'] && $attempts < self::MAX_ATTEMPTS ) {
			$update['status'] = 'queued';
			ParsiSMS_Logger::update( $row['id'], $update );
			self::schedule( $row['id'], 60 * $attempts );
			return ParsiSMS_Logger::get( $row['id'] );
		} else {
			$update['status'] = 'failed';
		}

		ParsiSMS_Logger::update( $row['id'], $update );
		self::add_order_note( $row, $update );

		return ParsiSMS_Logger::get( $row['id'] );
	}

	/**
	 * Private order note with the outcome.
	 *
	 * @param array $row    Log row.
	 * @param array $update Final columns.
	 */
	private static function add_order_note( array $row, array $update ) {
		if ( empty( $row['order_id'] ) || 'test' === $row['event'] ) {
			return;
		}
		$order = wc_get_order( (int) $row['order_id'] );
		if ( ! $order ) {
			return;
		}
		$defs  = ParsiSMS_Settings::event_definitions();
		$label = isset( $defs[ $row['event'] ] ) ? $defs[ $row['event'] ]['label'] : __( 'Manual message', 'parsisms' );

		if ( 'sent' === $update['status'] ) {
			/* translators: 1: event name, 2: phone number */
			$note = sprintf( __( 'SMS sent (%1$s) to %2$s.', 'parsisms' ), $label, $row['recipient'] );
		} else {
			/* translators: 1: event name, 2: phone number, 3: error */
			$note = sprintf( __( 'SMS failed (%1$s) to %2$s: %3$s', 'parsisms' ), $label, $row['recipient'], $update['error'] );
		}
		$order->add_order_note( $note );
	}
}

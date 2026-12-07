<?php
/**
 * SMS log table: every message (queued, sent, failed, skipped) with raw request/response.
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Log storage.
 */
class ParsiSMS_Logger {

	const DB_VERSION   = '1';
	const PURGE_HOOK   = 'parsisms_purge_logs';
	const STATUSES     = array( 'queued', 'sending', 'sent', 'failed', 'skipped' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'parsisms_log';
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::PURGE_HOOK, array( __CLASS__, 'purge' ) );
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				event varchar(64) NOT NULL DEFAULT '',
				recipient varchar(20) NOT NULL DEFAULT '',
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				template varchar(100) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'queued',
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				message_id varchar(64) NOT NULL DEFAULT '',
				error text NULL,
				params longtext NULL,
				request longtext NULL,
				response longtext NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY order_id (order_id),
				KEY status (status),
				KEY recipient (recipient)
			) ENGINE=InnoDB {$charset};"
		);

		update_option( 'parsisms_db_version', self::DB_VERSION, false );
	}

	/**
	 * Install the table if the plugin was updated without activation.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'parsisms_db_version' ) !== self::DB_VERSION ) {
			self::install();
			self::schedule_purge();
		}
	}

	/**
	 * Schedule daily log purge.
	 */
	public static function schedule_purge() {
		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE_HOOK );
		}
	}

	/**
	 * Remove purge schedule.
	 */
	public static function unschedule_purge() {
		wp_clear_scheduled_hook( self::PURGE_HOOK );
	}

	/**
	 * Delete logs older than the retention period.
	 */
	public static function purge() {
		global $wpdb;
		/**
		 * Number of days to keep SMS logs.
		 *
		 * @param int $days Days.
		 */
		$days = (int) apply_filters( 'parsisms_log_retention_days', 90 );
		if ( $days <= 0 ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
	}

	/**
	 * Delete all logs.
	 */
	public static function clear() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
	}

	/**
	 * Insert a row.
	 *
	 * @param array $data Columns.
	 * @return int Row id.
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$data = array_merge(
			array(
				'created_at' => $now,
				'updated_at' => $now,
				'status'     => 'queued',
			),
			self::encode( $data )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( self::table(), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Row id.
	 * @param array $data Columns.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::table(), self::encode( $data ), array( 'id' => (int) $id ) );
	}

	/**
	 * Atomically move a row from queued to sending, so it is sent only once
	 * even if two workers pick it up.
	 *
	 * @param int $id Row id.
	 * @return bool True if this caller owns the row.
	 */
	public static function claim( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'sending', updated_at = %s WHERE id = %d AND status = 'queued'", self::table(), current_time( 'mysql', true ), $id ) );
		return 1 === (int) $done;
	}

	/**
	 * Get one row.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['params'] = $row['params'] ? json_decode( $row['params'], true ) : array();
		return $row;
	}

	/**
	 * Paged query for the log screen.
	 *
	 * @param array $args status, event, search, page, per_page.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$per_page = max( 1, (int) ( $args['per_page'] ?? 30 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$status   = ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ? $args['status'] : '';
		$event    = ! empty( $args['event'] ) ? (string) $args['event'] : '';
		$phone    = '';
		$digits   = '';
		$text     = '';

		if ( ! empty( $args['search'] ) ) {
			$search = trim( ParsiSMS_Phone::latin_digits( $args['search'] ) );
			$phone  = ParsiSMS_Phone::normalize( $search );
			if ( ! $phone ) {
				if ( ctype_digit( $search ) ) {
					$digits = $search; // Order id or gateway message id.
				} else {
					$text = $search;
				}
			}
		}
		$like = '' === $text ? '' : '%' . $wpdb->esc_like( $text ) . '%';

		// Static queries: each filter is skipped when its value is empty.
		$params = array( $status, $status, $event, $event, $phone, $phone, $digits, (int) $digits, $digits, $like, $like );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR event = %s ) AND ( %s = \'\' OR recipient = %s ) AND ( %s = \'\' OR order_id = %d OR message_id = %s ) AND ( %s = \'\' OR template LIKE %s )',
				array_merge( array( self::table() ), $params )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, created_at, event, recipient, order_id, template, status, attempts, message_id, error FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR event = %s ) AND ( %s = \'\' OR recipient = %s ) AND ( %s = \'\' OR order_id = %d OR message_id = %s ) AND ( %s = \'\' OR template LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d',
				array_merge( array( self::table() ), $params, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * JSON-encode array columns.
	 *
	 * @param array $data Columns.
	 * @return array
	 */
	private static function encode( array $data ) {
		foreach ( array( 'params', 'request', 'response' ) as $col ) {
			if ( isset( $data[ $col ] ) && ! is_string( $data[ $col ] ) ) {
				$data[ $col ] = wp_json_encode( $data[ $col ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
			}
		}
		if ( isset( $data['error'] ) ) {
			$data['error'] = mb_substr( (string) $data['error'], 0, 2000 );
		}
		return $data;
	}
}

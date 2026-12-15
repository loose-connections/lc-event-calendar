<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-off importer for sites moving onto this plugin from an older
 * ACF-based build of the same "What's On" system - Sunshine International
 * Arts' WPCode snippets being the first. Run from Settings > Integrations >
 * "Import from ACF fields".
 *
 * Why an importer rather than remapping field names at read time: since
 * 2.0.0 this plugin stores everything as its own post meta (lc_*) and edits
 * it through its own tabbed edit screen, not ACF. ACF stores some of the
 * same values in different shapes (a repeater as a row count plus one meta
 * row per sub-field, checkbox values as strings), so reading ACF's keys in
 * place would mean converting formats at every read site and the edit
 * screen would still save in the plugin's own format. Copying once into the
 * plugin's own keys keeps every other part of the plugin unchanged.
 *
 * Non-destructive: the original ACF meta is left exactly where it is, so
 * the old snippets keep working until they're switched off, and the import
 * can be re-run. A post that already has its own lc_schedule_mode (i.e. it
 * has been saved through this plugin's edit screen, or imported before) is
 * skipped unless "overwrite" is ticked, so a re-run never undoes edits made
 * since.
 *
 * The source field names default to S.i.A.'s (un-prefixed) ACF names and
 * can be changed with the 'lc_event_calendar_import_field_map' filter
 * (source name keyed by the plugin's own logical key).
 */
class LC_Event_Calendar_ACF_Import {

	const IMPORTED_META = '_lc_event_calendar_imported_from_acf';

	/**
	 * Logical key => source (ACF) field name.
	 */
	public static function field_map() {
		$defaults = array(
			'event_start_date'           => 'event_start_date',
			'event_end_date'             => 'event_end_date',
			'event_short_description'    => 'event_short_description',
			'workshop_short_description' => 'workshop_short_description',
			'schedule_type'              => 'schedule_type',
			'workshop_sessions'          => 'workshop_sessions',
			'session_start'              => 'session_start',
			'session_end'                => 'session_end',
			'recur_days'                 => 'recur_days',
			'recur_month_week'           => 'recur_month_week',
			'recur_month_day'            => 'recur_month_day',
			'recur_start_time'           => 'recur_start_time',
			'recur_end_time'             => 'recur_end_time',
			'recur_start_date'           => 'recur_start_date',
			'recur_end_date'             => 'recur_end_date',
		);

		$map = apply_filters( 'lc_event_calendar_import_field_map', $defaults );

		return is_array( $map ) ? wp_parse_args( array_filter( $map ), $defaults ) : $defaults;
	}

	/**
	 * Imports every post of the given event types.
	 *
	 * @return array { imported, skipped_existing, skipped_empty }
	 */
	public static function run( array $post_types, $overwrite = false ) {
		$result = array(
			'imported'         => 0,
			'skipped_existing' => 0,
			'skipped_empty'    => 0,
		);

		$post_types = array_values( array_filter( $post_types, array( 'LC_Event_Calendar_Event_Types', 'type_exists' ) ) );

		if ( empty( $post_types ) ) {
			return $result;
		}

		$ids = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $ids as $post_id ) {
			$status = self::import_post( $post_id, $overwrite );
			$result[ $status ]++;
		}

		return $result;
	}

	/**
	 * @return string 'imported' | 'skipped_existing' | 'skipped_empty'
	 */
	public static function import_post( $post_id, $overwrite = false ) {
		if ( ! $overwrite && '' !== (string) get_post_meta( $post_id, 'lc_schedule_mode', true ) ) {
			return 'skipped_existing';
		}

		$map           = self::field_map();
		$schedule_type = (string) get_post_meta( $post_id, $map['schedule_type'], true );
		$start         = self::clean_datetime( get_post_meta( $post_id, $map['event_start_date'], true ) );

		if ( in_array( $schedule_type, array( 'dates', 'recurring_weekly', 'recurring_monthly' ), true ) ) {
			self::import_recurring( $post_id, $map, $schedule_type );
		} elseif ( $start ) {
			self::import_one_time( $post_id, $map, $start );
		} else {
			return 'skipped_empty';
		}

		update_post_meta( $post_id, self::IMPORTED_META, current_time( 'mysql' ) );

		return 'imported';
	}

	private static function import_one_time( $post_id, array $map, $start ) {
		update_post_meta( $post_id, 'lc_schedule_mode', LC_Event_Calendar_Event_Types::MODE_ONE_TIME );
		update_post_meta( $post_id, 'lc_event_start_date', $start );

		$end = self::clean_datetime( get_post_meta( $post_id, $map['event_end_date'], true ) );
		if ( $end ) {
			update_post_meta( $post_id, 'lc_event_end_date', $end );
		} else {
			delete_post_meta( $post_id, 'lc_event_end_date' );
		}

		$desc = get_post_meta( $post_id, $map['event_short_description'], true );
		if ( '' === (string) $desc ) {
			$desc = get_post_meta( $post_id, $map['workshop_short_description'], true );
		}
		update_post_meta( $post_id, 'lc_event_short_description', sanitize_textarea_field( (string) $desc ) );
	}

	private static function import_recurring( $post_id, array $map, $schedule_type ) {
		update_post_meta( $post_id, 'lc_schedule_mode', LC_Event_Calendar_Event_Types::MODE_RECURRING );
		update_post_meta( $post_id, 'lc_schedule_type', $schedule_type );

		update_post_meta( $post_id, 'lc_workshop_sessions', self::read_sessions( $post_id, $map ) );

		// ACF checkboxes store their values as strings; the plugin stores
		// weekday numbers as integers (Monday = 1 ... Sunday = 7).
		$days = get_post_meta( $post_id, $map['recur_days'], true );
		$days = array_values( array_intersect( array_map( 'intval', (array) maybe_unserialize( $days ) ), range( 1, 7 ) ) );
		update_post_meta( $post_id, 'lc_recur_days', $days );

		update_post_meta( $post_id, 'lc_recur_month_week', sanitize_text_field( (string) get_post_meta( $post_id, $map['recur_month_week'], true ) ) );
		update_post_meta( $post_id, 'lc_recur_month_day', sanitize_text_field( (string) get_post_meta( $post_id, $map['recur_month_day'], true ) ) );

		update_post_meta( $post_id, 'lc_recur_start_time', self::clean_time( get_post_meta( $post_id, $map['recur_start_time'], true ) ) );
		update_post_meta( $post_id, 'lc_recur_end_time', self::clean_time( get_post_meta( $post_id, $map['recur_end_time'], true ) ) );

		// ACF date pickers store "Ymd", the same format the plugin uses.
		update_post_meta( $post_id, 'lc_recur_start_date', self::clean_ymd( get_post_meta( $post_id, $map['recur_start_date'], true ) ) );
		update_post_meta( $post_id, 'lc_recur_end_date', self::clean_ymd( get_post_meta( $post_id, $map['recur_end_date'], true ) ) );

		$desc = get_post_meta( $post_id, $map['workshop_short_description'], true );
		if ( '' === (string) $desc ) {
			$desc = get_post_meta( $post_id, $map['event_short_description'], true );
		}
		update_post_meta( $post_id, 'lc_workshop_short_description', sanitize_textarea_field( (string) $desc ) );
	}

	/**
	 * ACF stores a repeater as a row count under the field's own name, plus
	 * one meta row per sub-field: {repeater}_{index}_{sub_field}. The plugin
	 * stores the whole list as one array of { start, end } rows.
	 */
	private static function read_sessions( $post_id, array $map ) {
		$raw      = get_post_meta( $post_id, $map['workshop_sessions'], true );
		$sessions = array();

		if ( is_array( $raw ) ) {
			// Already a list of rows (some other export format).
			foreach ( $raw as $row ) {
				$row   = (array) $row;
				$start = self::clean_datetime( $row[ $map['session_start'] ] ?? ( $row['start'] ?? '' ) );
				if ( $start ) {
					$sessions[] = array(
						'start' => $start,
						'end'   => self::clean_datetime( $row[ $map['session_end'] ] ?? ( $row['end'] ?? '' ) ),
					);
				}
			}
			return $sessions;
		}

		$count = (int) $raw;

		for ( $i = 0; $i < $count; $i++ ) {
			$prefix = $map['workshop_sessions'] . '_' . $i . '_';
			$start  = self::clean_datetime( get_post_meta( $post_id, $prefix . $map['session_start'], true ) );

			if ( ! $start ) {
				continue;
			}

			$sessions[] = array(
				'start' => $start,
				'end'   => self::clean_datetime( get_post_meta( $post_id, $prefix . $map['session_end'], true ) ),
			);
		}

		usort(
			$sessions,
			static function ( $a, $b ) {
				return strcmp( $a['start'], $b['start'] );
			}
		);

		return $sessions;
	}

	/**
	 * "Y-m-d H:i:s" (ACF's raw date_time_picker value) or "" if unusable.
	 */
	private static function clean_datetime( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Ymd' ) as $format ) {
			$date = DateTime::createFromFormat( '!' . $format, $value );
			if ( $date && $date->format( $format ) === $value ) {
				return $date->format( 'Y-m-d H:i:s' );
			}
		}

		return '';
	}

	private static function clean_time( $value ) {
		$value = trim( (string) $value );

		if ( preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m ) ) {
			return sprintf( '%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0 );
		}

		return '';
	}

	private static function clean_ymd( $value ) {
		$value = preg_replace( '/[^0-9]/', '', (string) $value );

		return 8 === strlen( $value ) ? $value : '';
	}

	/**
	 * How many posts of each event type have ACF data waiting to import,
	 * for the summary shown above the Import button.
	 */
	public static function summary( array $post_types ) {
		$map     = self::field_map();
		$summary = array();

		foreach ( $post_types as $post_type ) {
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);

			$with_acf = 0;
			$imported = 0;

			foreach ( $ids as $post_id ) {
				if ( '' !== (string) get_post_meta( $post_id, $map['schedule_type'], true ) || '' !== (string) get_post_meta( $post_id, $map['event_start_date'], true ) ) {
					$with_acf++;
				}
				if ( '' !== (string) get_post_meta( $post_id, 'lc_schedule_mode', true ) ) {
					$imported++;
				}
			}

			$summary[ $post_type ] = array(
				'total'     => count( $ids ),
				'with_acf'  => $with_acf,
				'has_lc'    => $imported,
			);
		}

		return $summary;
	}
}

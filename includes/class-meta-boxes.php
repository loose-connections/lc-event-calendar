<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native WordPress meta boxes for every user-created event type (see
 * class-event-types.php) - no ACF dependency, and no post types hardcoded
 * here either.
 *
 * As of 2.2.9.2, every event type's posts get the same Schedule meta box,
 * with a One-time/Recurring choice made on each individual post (not on
 * the event type any more - the same type can freely mix one-time and
 * recurring posts):
 *
 *   - One-time  - a single Start Date / End Date pair (the old "Event"
 *                 behaviour).
 *   - Recurring - a Schedule Type choice (specific dates / weekly /
 *                 monthly), same as the old "Workshop" behaviour.
 *
 * Which set of fields is showing is purely a JS show/hide (both are
 * always present in the form), matching the pattern already used for the
 * Schedule Type sub-sections below and the Tickets meta box's own
 * enable/disable toggle. Every value is stored as plain post meta under
 * the same 'lc_' meta keys used since the ACF-free rewrite, so switching
 * a post's mode later doesn't lose whichever fields are shared, and the
 * post's chosen mode itself is stored as 'lc_schedule_mode' - see
 * LC_Event_Calendar_Event_Types::get_schedule_mode() for how a post's
 * mode is resolved (including for posts saved before this was a
 * per-post setting).
 *
 * Day-of-week convention is unchanged: Monday = 1 ... Sunday = 7.
 */
class LC_Event_Calendar_Meta_Boxes {

	const NONCE_ACTION = 'lc_event_calendar_save_meta';
	const NONCE_FIELD  = 'lc_event_calendar_nonce';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! LC_Event_Calendar_Event_Types::type_exists( $screen->post_type ) ) {
			return;
		}

		wp_enqueue_style(
			'lc-event-calendar-admin',
			LC_EVENT_CALENDAR_URL . 'assets/css/admin-meta-boxes.css',
			array(),
			LC_EVENT_CALENDAR_VERSION
		);

		wp_enqueue_script(
			'lc-event-calendar-admin',
			LC_EVENT_CALENDAR_URL . 'assets/js/admin-meta-boxes.js',
			array(),
			LC_EVENT_CALENDAR_VERSION,
			true
		);
	}

	/**
	 * As of 2.2.9.9, this class's own "Details" and "Schedule" boxes are no
	 * longer registered as separate native meta boxes - their render
	 * methods below are instead called directly from inside the unified
	 * tabbed edit screen's own single meta box (see
	 * class-event-editor.php's Short Description and Schedule tabs), so
	 * they appear as tabs there rather than as two boxes of their own. The
	 * render/save methods themselves are unchanged; only where they're
	 * displayed has moved, so save() below keeps working exactly as it did
	 * regardless of where its nonce field ends up being rendered.
	 */
	public static function register() {}

	// ---- rendering helpers ----

	private static function day_choices() {
		return array(
			1 => __( 'Monday', 'lc-event-calendar' ),
			2 => __( 'Tuesday', 'lc-event-calendar' ),
			3 => __( 'Wednesday', 'lc-event-calendar' ),
			4 => __( 'Thursday', 'lc-event-calendar' ),
			5 => __( 'Friday', 'lc-event-calendar' ),
			6 => __( 'Saturday', 'lc-event-calendar' ),
			7 => __( 'Sunday', 'lc-event-calendar' ),
		);
	}

	private static function week_choices() {
		return array(
			1  => __( 'First', 'lc-event-calendar' ),
			2  => __( 'Second', 'lc-event-calendar' ),
			3  => __( 'Third', 'lc-event-calendar' ),
			4  => __( 'Fourth', 'lc-event-calendar' ),
			-1 => __( 'Last', 'lc-event-calendar' ),
		);
	}

	/**
	 * Splits a stored "Y-m-d H:i:s" value into ['date' => 'Y-m-d', 'time' => 'H:i']
	 * for the two separate HTML date/time inputs. Native date/time inputs are
	 * used instead of a single datetime-local input because browser support
	 * and formatting for datetime-local is inconsistent; two plain inputs
	 * are simpler and more reliable.
	 */
	private static function split_datetime( $value ) {
		if ( ! $value ) {
			return array(
				'date' => '',
				'time' => '',
			);
		}

		$dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $value );
		if ( ! $dt ) {
			return array(
				'date' => '',
				'time' => '',
			);
		}

		return array(
			'date' => $dt->format( 'Y-m-d' ),
			'time' => $dt->format( 'H:i' ),
		);
	}

	private static function combine_datetime( $date, $time ) {
		$date = sanitize_text_field( $date );
		$time = sanitize_text_field( $time );

		if ( ! $date ) {
			return '';
		}

		if ( ! $time ) {
			$time = '00:00';
		}

		// Normalise "H:i" to "H:i:s".
		if ( 2 === substr_count( $time, ':' ) ) {
			$time_with_seconds = $time;
		} else {
			$time_with_seconds = $time . ':00';
		}

		$dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' ' . $time_with_seconds );

		return $dt ? $dt->format( 'Y-m-d H:i:s' ) : '';
	}

	/**
	 * "Details" box - just the short description, whichever mode the post
	 * is currently in. Which of the two legacy meta keys it reads from/
	 * saves to depends on the post's current Schedule mode (see save()) -
	 * since 2.3.11 every post uses lc_event_short_description, whatever its
	 * schedule (see LC_Event_Calendar_Event_Types::short_description()).
	 */
	public static function render_details_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$desc = LC_Event_Calendar_Event_Types::short_description( $post->ID );
		?>
		<table class="form-table lc-meta-table">
			<tr>
				<th><label for="lc_short_description"><?php esc_html_e( 'Short Description', 'lc-event-calendar' ); ?></label></th>
				<td>
					<textarea id="lc_short_description" name="lc_short_description" rows="3" class="large-text"><?php echo esc_textarea( $desc ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Used in the calendar hover tooltip. Keep this to around 140 characters.', 'lc-event-calendar' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * "Schedule" box - a One-time/Recurring choice for this individual
	 * post, then either the one-time date fields or the recurring
	 * Schedule Type fields underneath, whichever applies. Both sections
	 * are always in the form; only one is visible at a time (JS, see
	 * admin-meta-boxes.js), same pattern as the Schedule Type sub-sections
	 * further down and the Tickets meta box's own toggle.
	 */
	public static function render_schedule_box( $post ) {
		$mode         = LC_Event_Calendar_Event_Types::get_schedule_mode( $post->ID );
		$is_recurring = LC_Event_Calendar_Event_Types::MODE_RECURRING === $mode;
		?>
		<p>
			<label><input type="radio" name="lc_schedule_mode" value="one_time" class="lc-schedule-mode-radio" <?php checked( ! $is_recurring ); ?> /> <?php esc_html_e( 'One-time (a single start/end date)', 'lc-event-calendar' ); ?></label><br />
			<label><input type="radio" name="lc_schedule_mode" value="recurring" class="lc-schedule-mode-radio" <?php checked( $is_recurring ); ?> /> <?php esc_html_e( 'Recurring (specific dates, weekly, or monthly)', 'lc-event-calendar' ); ?></label>
		</p>
		<p>
			<label><input type="checkbox" name="lc_show_time" value="1" <?php checked( LC_Event_Calendar_Shortcodes::shows_time( $post->ID ) ); ?> /> <?php esc_html_e( 'Show times', 'lc-event-calendar' ); ?></label><br />
			<span class="description"><?php esc_html_e( 'Untick to show this event\'s dates without times, in the date shortcodes and on the calendar. Times entered below are still kept and still decide the order.', 'lc-event-calendar' ); ?></span>
		</p>

		<div id="lc-one-time-section" <?php echo $is_recurring ? 'hidden' : ''; ?>>
			<?php self::render_one_time_fields( $post ); ?>
		</div>

		<div id="lc-recurring-section" <?php echo $is_recurring ? '' : 'hidden'; ?>>
			<?php self::render_recurring_schedule_fields( $post ); ?>
		</div>
		<?php
	}

	private static function render_one_time_fields( $post ) {
		$start = self::split_datetime( get_post_meta( $post->ID, 'lc_event_start_date', true ) );
		$end   = self::split_datetime( get_post_meta( $post->ID, 'lc_event_end_date', true ) );
		?>
		<table class="form-table lc-meta-table">
			<tr>
				<th><label><?php esc_html_e( 'Start Date', 'lc-event-calendar' ); ?></label></th>
				<td>
					<input type="date" name="lc_event_start_date_date" value="<?php echo esc_attr( $start['date'] ); ?>" />
					<input type="time" name="lc_event_start_date_time" value="<?php echo esc_attr( $start['time'] ); ?>" />
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'End Date', 'lc-event-calendar' ); ?></label></th>
				<td>
					<input type="date" name="lc_event_end_date_date" value="<?php echo esc_attr( $end['date'] ); ?>" />
					<input type="time" name="lc_event_end_date_time" value="<?php echo esc_attr( $end['time'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Optional.', 'lc-event-calendar' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	private static function render_recurring_schedule_fields( $post ) {
		$schedule_type = get_post_meta( $post->ID, 'lc_schedule_type', true );
		if ( ! $schedule_type ) {
			$schedule_type = 'dates';
		}

		$sessions = get_post_meta( $post->ID, 'lc_workshop_sessions', true );
		if ( ! is_array( $sessions ) ) {
			$sessions = array();
		}

		$recur_days       = get_post_meta( $post->ID, 'lc_recur_days', true );
		$recur_days       = is_array( $recur_days ) ? array_map( 'intval', $recur_days ) : array();
		$recur_month_week = get_post_meta( $post->ID, 'lc_recur_month_week', true );
		$recur_month_day  = get_post_meta( $post->ID, 'lc_recur_month_day', true );
		$recur_start_time = get_post_meta( $post->ID, 'lc_recur_start_time', true );
		$recur_end_time   = get_post_meta( $post->ID, 'lc_recur_end_time', true );

		$recur_start_date_raw = get_post_meta( $post->ID, 'lc_recur_start_date', true );
		$recur_end_date_raw   = get_post_meta( $post->ID, 'lc_recur_end_date', true );
		$recur_start_date     = $recur_start_date_raw ? self::ymd_to_dashes( $recur_start_date_raw ) : '';
		$recur_end_date       = $recur_end_date_raw ? self::ymd_to_dashes( $recur_end_date_raw ) : '';
		?>
		<p>
			<label for="lc_schedule_type"><strong><?php esc_html_e( 'Schedule Type', 'lc-event-calendar' ); ?></strong></label><br />
			<select id="lc_schedule_type" name="lc_schedule_type" class="lc-schedule-type-select">
				<option value="dates" <?php selected( $schedule_type, 'dates' ); ?>><?php esc_html_e( 'Specific dates', 'lc-event-calendar' ); ?></option>
				<option value="recurring_weekly" <?php selected( $schedule_type, 'recurring_weekly' ); ?>><?php esc_html_e( 'Repeats weekly', 'lc-event-calendar' ); ?></option>
				<option value="recurring_monthly" <?php selected( $schedule_type, 'recurring_monthly' ); ?>><?php esc_html_e( 'Repeats monthly', 'lc-event-calendar' ); ?></option>
			</select>
		</p>

		<div class="lc-schedule-section" data-schedule="dates">
			<h4><?php esc_html_e( 'Session Dates', 'lc-event-calendar' ); ?></h4>
			<p class="description"><?php esc_html_e( 'Add one row per date this runs.', 'lc-event-calendar' ); ?></p>
			<div class="lc-session-rows">
				<?php foreach ( $sessions as $session ) :
					$row_start = self::split_datetime( $session['start'] ?? '' );
					$row_end   = self::split_datetime( $session['end'] ?? '' );
					?>
					<div class="lc-session-row">
						<label><?php esc_html_e( 'Start', 'lc-event-calendar' ); ?>
							<input type="date" name="lc_session_start_date[]" value="<?php echo esc_attr( $row_start['date'] ); ?>" />
							<input type="time" name="lc_session_start_time[]" value="<?php echo esc_attr( $row_start['time'] ); ?>" />
						</label>
						<label><?php esc_html_e( 'End', 'lc-event-calendar' ); ?>
							<input type="date" name="lc_session_end_date[]" value="<?php echo esc_attr( $row_end['date'] ); ?>" />
							<input type="time" name="lc_session_end_time[]" value="<?php echo esc_attr( $row_end['time'] ); ?>" />
						</label>
						<button type="button" class="button lc-remove-row"><?php esc_html_e( 'Remove', 'lc-event-calendar' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="button" class="button lc-add-session-row"><?php esc_html_e( 'Add Date', 'lc-event-calendar' ); ?></button>

			<template id="lc-session-row-template">
				<div class="lc-session-row">
					<label><?php esc_html_e( 'Start', 'lc-event-calendar' ); ?>
						<input type="date" name="lc_session_start_date[]" value="" />
						<input type="time" name="lc_session_start_time[]" value="" />
					</label>
					<label><?php esc_html_e( 'End', 'lc-event-calendar' ); ?>
						<input type="date" name="lc_session_end_date[]" value="" />
						<input type="time" name="lc_session_end_time[]" value="" />
					</label>
					<button type="button" class="button lc-remove-row"><?php esc_html_e( 'Remove', 'lc-event-calendar' ); ?></button>
				</div>
			</template>
		</div>

		<div class="lc-schedule-section" data-schedule="recurring_weekly">
			<h4><?php esc_html_e( 'Days of the Week', 'lc-event-calendar' ); ?></h4>
			<p class="description"><?php esc_html_e( 'Select every day this runs on.', 'lc-event-calendar' ); ?></p>
			<?php foreach ( self::day_choices() as $value => $label ) : ?>
				<label class="lc-checkbox-label">
					<input type="checkbox" name="lc_recur_days[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $recur_days, true ) ); ?> />
					<?php echo esc_html( $label ); ?>
				</label><br />
			<?php endforeach; ?>
		</div>

		<div class="lc-schedule-section" data-schedule="recurring_monthly">
			<h4><?php esc_html_e( 'Monthly Pattern', 'lc-event-calendar' ); ?></h4>
			<p>
				<label><?php esc_html_e( 'Which Week', 'lc-event-calendar' ); ?><br />
					<select name="lc_recur_month_week">
						<option value=""><?php esc_html_e( '- Select -', 'lc-event-calendar' ); ?></option>
						<?php foreach ( self::week_choices() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $recur_month_week, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</p>
			<p>
				<label><?php esc_html_e( 'Which Day', 'lc-event-calendar' ); ?><br />
					<select name="lc_recur_month_day">
						<option value=""><?php esc_html_e( '- Select -', 'lc-event-calendar' ); ?></option>
						<?php foreach ( self::day_choices() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $recur_month_day, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</p>
		</div>

		<div class="lc-schedule-section" data-schedule="recurring_weekly recurring_monthly">
			<h4><?php esc_html_e( 'Time & Date Range', 'lc-event-calendar' ); ?></h4>
			<p>
				<label><?php esc_html_e( 'Start Time', 'lc-event-calendar' ); ?>
					<input type="time" name="lc_recur_start_time" value="<?php echo esc_attr( $recur_start_time ); ?>" />
				</label>
				<label><?php esc_html_e( 'End Time', 'lc-event-calendar' ); ?>
					<input type="time" name="lc_recur_end_time" value="<?php echo esc_attr( $recur_end_time ); ?>" />
				</label>
			</p>
			<p>
				<label><?php esc_html_e( 'Recurring From', 'lc-event-calendar' ); ?>
					<input type="date" name="lc_recur_start_date" value="<?php echo esc_attr( $recur_start_date ); ?>" />
				</label>
				<label><?php esc_html_e( 'Recurring Until (optional)', 'lc-event-calendar' ); ?>
					<input type="date" name="lc_recur_end_date" value="<?php echo esc_attr( $recur_end_date ); ?>" />
				</label>
				<p class="description"><?php esc_html_e( 'Leave "Recurring Until" blank if this repeats indefinitely.', 'lc-event-calendar' ); ?></p>
			</p>
		</div>
		<?php
	}

	private static function ymd_to_dashes( $ymd ) {
		$date = DateTime::createFromFormat( 'Ymd', $ymd );
		return $date ? $date->format( 'Y-m-d' ) : '';
	}

	private static function dashes_to_ymd( $dashes ) {
		$dashes = sanitize_text_field( $dashes );
		if ( ! $dashes ) {
			return '';
		}
		$date = DateTime::createFromFormat( 'Y-m-d', $dashes );
		return $date ? $date->format( 'Ymd' ) : '';
	}

	// ---- saving ----

	private static function verify_save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( wp_unslash( $_POST[ self::NONCE_FIELD ] ), self::NONCE_ACTION ) ) {
			return false;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Single save_post handler for every event type: looks up the post's
	 * type in the registry to confirm it's actually one of ours, then
	 * saves the per-post Schedule mode (2.2.9.2 onward - see
	 * LC_Event_Calendar_Event_Types::get_schedule_mode()) and whichever
	 * set of fields that mode uses, rather than relying on a
	 * save_post_{post_type} hook per type (which would need
	 * re-registering every time a type is created).
	 */
	public static function save( $post_id, $post ) {
		$type = LC_Event_Calendar_Event_Types::get_type( $post->post_type );

		if ( ! $type ) {
			return;
		}

		if ( ! self::verify_save( $post_id ) ) {
			return;
		}

		$mode = ( 'recurring' === ( $_POST['lc_schedule_mode'] ?? '' ) ) ? LC_Event_Calendar_Event_Types::MODE_RECURRING : LC_Event_Calendar_Event_Types::MODE_ONE_TIME;
		update_post_meta( $post_id, 'lc_schedule_mode', $mode );
		update_post_meta( $post_id, 'lc_show_time', empty( $_POST['lc_show_time'] ) ? '0' : '1' );

		$description = sanitize_textarea_field( wp_unslash( $_POST['lc_short_description'] ?? '' ) );

		// One short description field for every post (since 2.3.11), one-time
		// or recurring. The old recurring-only field is removed on save so a
		// description cleared here can't reappear from it.
		update_post_meta( $post_id, 'lc_event_short_description', $description );
		delete_post_meta( $post_id, 'lc_workshop_short_description' );

		if ( LC_Event_Calendar_Event_Types::MODE_RECURRING === $mode ) {
			self::save_recurring( $post_id );
		} else {
			self::save_one_time( $post_id );
		}
	}

	private static function save_one_time( $post_id ) {
		$start = self::combine_datetime( $_POST['lc_event_start_date_date'] ?? '', $_POST['lc_event_start_date_time'] ?? '' );
		$end   = self::combine_datetime( $_POST['lc_event_end_date_date'] ?? '', $_POST['lc_event_end_date_time'] ?? '' );

		if ( $start ) {
			update_post_meta( $post_id, 'lc_event_start_date', $start );
		} else {
			delete_post_meta( $post_id, 'lc_event_start_date' );
		}

		if ( $end ) {
			update_post_meta( $post_id, 'lc_event_end_date', $end );
		} else {
			delete_post_meta( $post_id, 'lc_event_end_date' );
		}
	}

	private static function save_recurring( $post_id ) {
		$schedule_type = sanitize_text_field( $_POST['lc_schedule_type'] ?? 'dates' );
		if ( ! in_array( $schedule_type, array( 'dates', 'recurring_weekly', 'recurring_monthly' ), true ) ) {
			$schedule_type = 'dates';
		}
		update_post_meta( $post_id, 'lc_schedule_type', $schedule_type );

		// Specific dates: zip the parallel start/end date+time arrays into rows.
		$starts_date = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_session_start_date'] ?? array() ) ) );
		$starts_time = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_session_start_time'] ?? array() ) ) );
		$ends_date   = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_session_end_date'] ?? array() ) ) );
		$ends_time   = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_session_end_time'] ?? array() ) ) );

		$sessions = array();
		foreach ( $starts_date as $index => $date_value ) {
			$start = self::combine_datetime( $date_value, $starts_time[ $index ] ?? '' );
			if ( ! $start ) {
				continue;
			}
			$end = self::combine_datetime( $ends_date[ $index ] ?? '', $ends_time[ $index ] ?? '' );
			$sessions[] = array(
				'start' => $start,
				'end'   => $end ?: '',
			);
		}
		update_post_meta( $post_id, 'lc_workshop_sessions', $sessions );

		// Repeats weekly.
		$recur_days = array_map( 'intval', (array) ( $_POST['lc_recur_days'] ?? array() ) );
		$recur_days = array_values( array_intersect( $recur_days, range( 1, 7 ) ) );
		update_post_meta( $post_id, 'lc_recur_days', $recur_days );

		// Repeats monthly.
		$recur_month_week = sanitize_text_field( $_POST['lc_recur_month_week'] ?? '' );
		$recur_month_day  = sanitize_text_field( $_POST['lc_recur_month_day'] ?? '' );
		update_post_meta( $post_id, 'lc_recur_month_week', $recur_month_week );
		update_post_meta( $post_id, 'lc_recur_month_day', $recur_month_day );

		// Shared between weekly/monthly.
		$start_time = sanitize_text_field( $_POST['lc_recur_start_time'] ?? '' );
		$end_time   = sanitize_text_field( $_POST['lc_recur_end_time'] ?? '' );
		update_post_meta( $post_id, 'lc_recur_start_time', $start_time ? $start_time . ( 2 === substr_count( $start_time, ':' ) ? '' : ':00' ) : '' );
		update_post_meta( $post_id, 'lc_recur_end_time', $end_time ? $end_time . ( 2 === substr_count( $end_time, ':' ) ? '' : ':00' ) : '' );

		update_post_meta( $post_id, 'lc_recur_start_date', self::dashes_to_ymd( $_POST['lc_recur_start_date'] ?? '' ) );
		update_post_meta( $post_id, 'lc_recur_end_date', self::dashes_to_ymd( $_POST['lc_recur_end_date'] ?? '' ) );
	}
}

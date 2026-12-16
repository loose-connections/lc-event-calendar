<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four shortcodes for use on an individual event/workshop's own page (via
 * a shortcode block or widget, on a shared single template or on
 * individual posts). All default to the current post if no post_id
 * attribute is given.
 */
class LC_Event_Calendar_Shortcodes {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_shortcode( 'lc_schedule_rule', array( __CLASS__, 'schedule_rule' ) );
		add_shortcode( 'lc_next_date', array( __CLASS__, 'next_date' ) );
		add_shortcode( 'lc_upcoming_dates', array( __CLASS__, 'upcoming_dates' ) );
		add_shortcode( 'lc_upcoming_events', array( __CLASS__, 'upcoming_dates' ) );
		add_shortcode( 'lc_location', array( __CLASS__, 'location' ) );
		add_shortcode( 'lc_calendar_variables', array( __CLASS__, 'calendar_variables' ) );
	}

	public static function enqueue_assets() {
		wp_enqueue_style(
			'lc-event-calendar-shortcodes',
			LC_EVENT_CALENDAR_URL . 'assets/css/shortcodes.css',
			array(),
			LC_EVENT_CALENDAR_VERSION
		);

		// Calendar Customizer > Date & Time > "Match the surrounding text":
		// the same inherit rules shortcodes.css applies inside Elementor
		// widgets, applied everywhere.
		$settings = LC_Event_Calendar_Customizer::get_settings();
		if ( 'inherit' === ( $settings['shortcode_style'] ?? 'plugin' ) ) {
			wp_add_inline_style(
				'lc-event-calendar-shortcodes',
				':is(.lc-next-date-block, .lc-schedule-summary) { margin: 0; }'
				. ':is(.lc-next-date-block, .lc-schedule-summary) :is(.lc-day-line, .lc-time-line, .lc-range) { color: inherit; font-family: inherit; font-size: inherit; font-weight: inherit; letter-spacing: inherit; text-transform: inherit; line-height: inherit; }'
				. ':is(.lc-next-date-block, .lc-schedule-summary) :is(.lc-time-line, .lc-range) { font-size: 0.85em; opacity: 0.85; }'
			);
		}
	}

	/**
	 * [lc_location] - the post's Location tab, as plain text that takes on
	 * the styling of whatever it sits in (e.g. an Elementor icon box title
	 * via the Shortcode dynamic tag).
	 *
	 *   show="all"     (default) venue, then address on the next line
	 *   show="venue"   the venue name ("Online" for an online event)
	 *   show="address" the address (nothing for an online event)
	 *   show="website" the venue website, as a link
	 *   show="link"    an online event's meeting link, as a link
	 *
	 * Outputs nothing when the chosen part is empty.
	 */
	public static function location( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
				'show'    => 'all',
				'text'    => '',
			),
			$atts
		);

		$post_id = (int) $atts['post_id'];

		if ( ! $post_id ) {
			return '';
		}

		$type    = (string) get_post_meta( $post_id, 'lc_event_location_type', true );
		$venue   = trim( (string) get_post_meta( $post_id, 'lc_event_location_venue', true ) );
		$address = trim( (string) get_post_meta( $post_id, 'lc_event_location_address', true ) );

		// No location type ever saved: physical if a venue or address is
		// filled in (e.g. imported), otherwise there's no location to show.
		if ( '' === $type ) {
			if ( '' === $venue && '' === $address ) {
				return '';
			}
			$type = 'physical';
		}

		$online = 'physical' !== $type;

		switch ( $atts['show'] ) {
			case 'venue':
				$text = $online ? __( 'Online', 'lc-event-calendar' ) : $venue;
				return '' === $text ? '' : '<span class="lc-location lc-location--venue">' . esc_html( $text ) . '</span>';

			case 'address':
				return ( $online || '' === $address ) ? '' : '<span class="lc-location lc-location--address">' . nl2br( esc_html( $address ) ) . '</span>';

			case 'website':
			case 'link':
				$key = 'website' === $atts['show'] ? 'lc_event_location_venue_website' : 'lc_event_location_meeting_link';
				$url = (string) get_post_meta( $post_id, $key, true );
				if ( '' === $url || ( 'link' === $atts['show'] && ! $online ) ) {
					return '';
				}
				$label = '' !== $atts['text'] ? $atts['text'] : ( 'link' === $atts['show'] ? __( 'Join online', 'lc-event-calendar' ) : preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $url ) ) );
				return '<a class="lc-location lc-location--' . esc_attr( $atts['show'] ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';

			default:
				if ( $online ) {
					return '<span class="lc-location">' . esc_html__( 'Online', 'lc-event-calendar' ) . '</span>';
				}
				$parts = array_filter( array( esc_html( $venue ), nl2br( esc_html( $address ) ) ) );
				return $parts ? '<span class="lc-location">' . implode( '<br />', $parts ) . '</span>' : '';
		}
	}

	/**
	 * Whether a post's dates are shown with their times ("Show times" on
	 * its Schedule tab, lc_show_time). On unless explicitly switched off,
	 * so every post saved before this option existed keeps its times.
	 */
	public static function shows_time( $post_id ) {
		return '0' !== (string) get_post_meta( $post_id, 'lc_show_time', true );
	}

	/**
	 * [lc_schedule_rule] — the recurrence RULE only, e.g.
	 * "Every Tuesday" / "2:00PM - 4:00PM" / "Running from 1 September 2026 to 31 December 2026"
	 * Only produces output for workshops set to Repeats weekly or Repeats
	 * monthly. Events and Specific-dates workshops don't have a "rule", so
	 * this returns nothing for them.
	 */
	public static function schedule_rule( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
			),
			$atts
		);

		$post_id = (int) $atts['post_id'];

		if ( ! $post_id ) {
			return '';
		}

		$summary = self::get_schedule_summary( $post_id );

		if ( ! $summary ) {
			return '';
		}

		// A <span> (shown as a block by shortcodes.css), not a <div>: a <div>
		// can't sit inside a paragraph, so inside e.g. an Elementor icon box
		// description the browser would push it outside and the widget's
		// own colour and font wouldn't apply.
		$html  = '<span class="lc-schedule-summary"><span class="lc-day-line">' . esc_html( $summary['pattern'] ) . '</span>';
		if ( $summary['time'] && self::shows_time( $post_id ) ) {
			$html .= '<span class="lc-time-line">' . esc_html( $summary['time'] ) . '</span>';
		}
		if ( $summary['range'] ) {
			$html .= '<span class="lc-range">' . esc_html( $summary['range'] ) . '</span>';
		}
		$html .= '</span>';

		return $html;
	}

	/**
	 * [lc_next_date] — just the SINGLE next upcoming date, plain text,
	 * styled like the schedule rule (no box/background).
	 */
	public static function next_date( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
				// 'both' (default): the whole date, as a range if it ends on
				// another day. 'start' / 'end': just that one date and time,
				// so start and end can be placed and styled separately.
				'show'    => 'both',
				// 'lines': time on its own line under the date. 'inline':
				// "date, time" on one line. Blank: Calendar Customizer >
				// Date & Time > "Date and time layout".
				'layout'  => '',
				// 'date': just the date, no time. 'time': just the time (or
				// nothing, if the post's "Show times" is unticked). Blank:
				// both, laid out as 'layout' says.
				'only'    => '',
			),
			$atts
		);

		$post_id = (int) $atts['post_id'];

		if ( ! $post_id ) {
			return '';
		}

		$sessions = self::get_upcoming_sessions( $post_id, 1 );

		if ( empty( $sessions ) ) {
			return '<p class="lc-next-date-empty">' . esc_html__( 'No upcoming dates at the moment.', 'lc-event-calendar' ) . '</p>';
		}

		$show = in_array( $atts['show'], array( 'start', 'end' ), true ) ? $atts['show'] : 'both';

		if ( 'end' === $show && ! $sessions[0]['end'] ) {
			return '';
		}

		list( $date_label, $time_label ) = self::session_labels( $sessions[0]['start'], $sessions[0]['end'], $show );

		$layout = in_array( $atts['layout'], array( 'lines', 'inline' ), true ) ? $atts['layout'] : ( LC_Event_Calendar_Customizer::get_settings()['date_time_layout'] ?? 'lines' );
		$class  = 'both' === $show ? 'lc-next-date-block' : 'lc-next-date-block lc-next-date-block--' . $show;

		if ( 'date' === $atts['only'] ) {
			return '<span class="' . esc_attr( $class . ' lc-next-date-block--date-only' ) . '"><span class="lc-day-line">' . esc_html( $date_label ) . '</span></span>';
		}

		if ( 'time' === $atts['only'] ) {
			if ( ! self::shows_time( $post_id ) || '' === $time_label ) {
				return '';
			}
			// Shown as the main line, so it takes the same styling a date would.
			return '<span class="' . esc_attr( $class . ' lc-next-date-block--time-only' ) . '"><span class="lc-day-line">' . esc_html( $time_label ) . '</span></span>';
		}

		if ( 'inline' === $layout && self::shows_time( $post_id ) && '' !== $time_label ) {
			$date_label .= ', ' . $time_label;
			$time_html   = '';
		} else {
			$time_html = self::shows_time( $post_id ) ? '<span class="lc-time-line">' . esc_html( $time_label ) . '</span>' : '';
		}


		// <span>, not <div>: see schedule_rule().
		return '<span class="' . esc_attr( $class ) . '"><span class="lc-day-line">' . esc_html( $date_label ) . '</span>' . $time_html . '</span>';
	}

	/**
	 * Date and time labels for one session.
	 *   'both':  "Tuesday, 1 June 2027" + "7:00PM - 10:00PM", or, when it
	 *            ends on a later day, "Tuesday, 1 June 2027 - Thursday,
	 *            3 June 2027" + the same time range.
	 *   'start': the start date + start time only.
	 *   'end':   the end date + end time only.
	 *
	 * @return array { date label, time label }
	 */
	private static function session_labels( DateTime $start, $end, $show = 'both' ) {
		$date_format = LC_Event_Calendar_Customizer::date_format();

		if ( 'start' === $show || ! $end ) {
			$time = self::format_time( $start->format( 'H:i:s' ) );
			if ( 'both' === $show && $end ) {
				$time .= ' - ' . self::format_time( $end->format( 'H:i:s' ) );
			}
			return array( $start->format( $date_format ), $time );
		}

		if ( 'end' === $show ) {
			return array( $end->format( $date_format ), self::format_time( $end->format( 'H:i:s' ) ) );
		}

		$date = $start->format( $date_format );
		if ( $end->format( 'Y-m-d' ) !== $start->format( 'Y-m-d' ) ) {
			$date .= ' - ' . $end->format( $date_format );
		}

		return array( $date, self::format_time( $start->format( 'H:i:s' ) ) . ' - ' . self::format_time( $end->format( 'H:i:s' ) ) );
	}

	/**
	 * [lc_upcoming_dates] / [lc_upcoming_events] — every ACTUAL upcoming
	 * date, one by one, in a boxed list. The two shortcode tags are
	 * functionally identical, so they can be used independently wherever
	 * a list of dates is needed.
	 */
	public static function upcoming_dates( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
				'limit'   => 6,
			),
			$atts
		);

		$post_id = (int) $atts['post_id'];
		$limit   = (int) $atts['limit'];

		if ( ! $post_id ) {
			return '';
		}

		$sessions = self::get_upcoming_sessions( $post_id, $limit );

		if ( empty( $sessions ) ) {
			return '<p class="lc-upcoming-dates-empty">' . esc_html__( 'No upcoming dates at the moment.', 'lc-event-calendar' ) . '</p>';
		}

		$type_class = self::is_recurring_post( $post_id ) ? 'lc-upcoming-dates--workshop' : 'lc-upcoming-dates--event';

		$html      = '<ul class="lc-upcoming-dates ' . esc_attr( $type_class ) . '">';
		$show_time = self::shows_time( $post_id );

		foreach ( $sessions as $session ) {
			list( $date_label, $time_label ) = self::session_labels( $session['start'], $session['end'] );

			$html .= '<li><span class="lc-date">' . esc_html( $date_label ) . '</span>' . ( $show_time ? '<span class="lc-time">' . esc_html( $time_label ) . '</span>' : '' ) . '</li>';
		}

		$html .= '</ul>';

		return $html;
	}

	/**
	 * [lc_calendar_variables] - a self-documenting reference table of
	 * every shortcode, its attributes, the current event types, the CSS
	 * custom properties a theme can hook into, and the post meta keys
	 * this plugin reads/writes. The same markup is also used by the LC
	 * Calendar > Reference admin page (render_reference()), so both stay
	 * in sync automatically.
	 */
	public static function calendar_variables( $atts ) {
		return self::render_reference();
	}

	/**
	 * Builds the reference markup described above. Self-contained (its
	 * own <style> block) so it looks right wherever it's echoed - a
	 * front-end page via the shortcode, or the wp-admin Reference page -
	 * without depending on which stylesheets happen to be loaded there.
	 */
	public static function render_reference() {
		$settings = LC_Event_Calendar_Customizer::get_settings();
		$types    = LC_Event_Calendar_Event_Types::get_types();

		$font_scale_map = array( 'small' => '0.85', 'medium' => '1', 'large' => '1.15' );
		$font_scale     = $font_scale_map[ $settings['font_size'] ?? 'medium' ] ?? '1';

		ob_start();
		?>
		<div class="lc-calendar-reference">
			<style>
				.lc-calendar-reference { font-family: inherit; }
				.lc-calendar-reference h3 { margin: 1.6em 0 0.6em; }
				.lc-calendar-reference h3:first-child { margin-top: 0; }
				.lc-calendar-reference table { width: 100%; border-collapse: collapse; margin-bottom: 0.5em; }
				.lc-calendar-reference th, .lc-calendar-reference td { text-align: left; padding: 8px 10px; border: 1px solid #E5E7EB; font-size: 0.9em; vertical-align: top; }
				.lc-calendar-reference th { background: #F3F4F6; font-weight: 700; }
				.lc-calendar-reference code { background: #F3F4F6; padding: 1px 5px; border-radius: 4px; }
				.lc-calendar-reference .lc-ref-swatch { display: inline-block; width: 14px; height: 14px; border-radius: 3px; vertical-align: middle; margin-right: 6px; border: 1px solid rgba(0,0,0,0.15); }
			</style>

			<h3><?php esc_html_e( 'Shortcodes', 'lc-event-calendar' ); ?></h3>
			<table>
				<thead>
					<tr>
						<th><?php esc_html_e( 'Shortcode', 'lc-event-calendar' ); ?></th>
						<th><?php esc_html_e( 'Attributes', 'lc-event-calendar' ); ?></th>
						<th><?php esc_html_e( 'What it shows', 'lc-event-calendar' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr><td><code>[lc_calendar]</code></td><td>&#8212;</td><td><?php esc_html_e( 'The full calendar (month grid + list view) combining every event type, plus the colour-coded legend.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_schedule_rule]</code></td><td><code>post_id</code></td><td><?php esc_html_e( 'Plain-text recurrence rule (e.g. "Every Tuesday"). Only outputs anything for a recurring type set to Repeats weekly/monthly.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_next_date]</code></td><td><code>post_id</code>, <code>show</code> (<code>both</code> / <code>start</code> / <code>end</code>), <code>only</code> (<code>date</code> / <code>time</code>), <code>layout</code> (<code>lines</code> / <code>inline</code>)</td><td><?php esc_html_e( 'Just the single next upcoming date. An event ending on a later day shows as a range. show="start" or show="end" gives only the start or end date and time, to place them separately.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_upcoming_dates]</code></td><td><code>post_id</code>, <code>limit</code> (default 6)</td><td><?php esc_html_e( 'A full boxed list of upcoming dates.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_upcoming_events]</code></td><td><code>post_id</code>, <code>limit</code> (default 6)</td><td><?php esc_html_e( 'Identical to lc_upcoming_dates - a separate tag name so it can be used independently.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_location]</code></td><td><code>post_id</code>, <code>show</code> (<code>all</code> / <code>venue</code> / <code>address</code> / <code>website</code> / <code>link</code>), <code>text</code></td><td><?php esc_html_e( 'The event\'s Location tab as plain text: venue and address by default, or one part with show="...". Online events show "Online"; show="link" gives the meeting link.', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>[lc_calendar_variables]</code></td><td>&#8212;</td><td><?php esc_html_e( 'This reference table.', 'lc-event-calendar' ); ?></td></tr>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'post_id defaults to whichever post the shortcode sits on.', 'lc-event-calendar' ); ?></p>

			<h3><?php esc_html_e( 'Your event types', 'lc-event-calendar' ); ?></h3>
			<p class="description"><?php esc_html_e( 'One-time vs recurring is set per post (on that post\'s own Schedule box), not per event type - the same type can mix both.', 'lc-event-calendar' ); ?></p>
			<?php if ( empty( $types ) ) : ?>
				<p><?php esc_html_e( 'No event types created yet.', 'lc-event-calendar' ); ?></p>
			<?php else : ?>
				<table>
					<thead>
						<tr>
							<th><?php esc_html_e( 'Display Name', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Slug (post type)', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Colour', 'lc-event-calendar' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $types as $post_type => $type ) : ?>
							<tr>
								<td><?php echo esc_html( $type['label'] ?? $post_type ); ?></td>
								<td><code><?php echo esc_html( $post_type ); ?></code></td>
								<td><span class="lc-ref-swatch" style="background:<?php echo esc_attr( $type['color'] ?? '#2563EB' ); ?>;"></span><code><?php echo esc_html( $type['color'] ?? '#2563EB' ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h3><?php esc_html_e( 'CSS custom properties (front end)', 'lc-event-calendar' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Set on the calendar via the Calendar Customizer admin page; a theme\'s own CSS can read these with var(...) if needed. Current values shown.', 'lc-event-calendar' ); ?></p>
			<table>
				<thead><tr><th><?php esc_html_e( 'Variable', 'lc-event-calendar' ); ?></th><th><?php esc_html_e( 'Current value', 'lc-event-calendar' ); ?></th><th><?php esc_html_e( 'Used for', 'lc-event-calendar' ); ?></th></tr></thead>
				<tbody>
					<tr><td><code>--lc-text-color</code></td><td><code><?php echo esc_html( $settings['text_color'] ); ?></code></td><td><?php esc_html_e( 'Body/heading text, weekday header background', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-light-bg</code></td><td><code><?php echo esc_html( $settings['light_bg'] ); ?></code></td><td><?php esc_html_e( 'Card/list-item backgrounds', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-border-color</code></td><td><code><?php echo esc_html( $settings['border_color'] ); ?></code></td><td><?php esc_html_e( 'Grid borders', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-hover-color</code></td><td><code><?php echo esc_html( $settings['hover_color'] ); ?></code></td><td><?php esc_html_e( 'Toolbar button hover state', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-accent-color</code></td><td><code><?php echo esc_html( $settings['accent_color'] ); ?></code></td><td><?php esc_html_e( 'Today\'s date, active Calendar/List toggle', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-today-tint</code></td><td><code><?php echo esc_html( $settings['today_tint'] ); ?></code></td><td><?php esc_html_e( 'Today\'s cell background wash', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>--lc-font-scale</code></td><td><code><?php echo esc_html( $font_scale ); ?></code></td><td><?php esc_html_e( 'Font-size multiplier from the Sizes tab (0.85 / 1 / 1.15)', 'lc-event-calendar' ); ?></td></tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Post meta keys (for developers)', 'lc-event-calendar' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Every event type post stores its details as plain post meta, whatever the type\'s slug - useful if you ever need to query or export this data directly.', 'lc-event-calendar' ); ?></p>
			<table>
				<thead><tr><th><?php esc_html_e( 'Meta key', 'lc-event-calendar' ); ?></th><th><?php esc_html_e( 'Used by', 'lc-event-calendar' ); ?></th><th><?php esc_html_e( 'Holds', 'lc-event-calendar' ); ?></th></tr></thead>
				<tbody>
					<tr><td><code>lc_show_time</code></td><td><?php esc_html_e( 'Every post', 'lc-event-calendar' ); ?></td><td><code>1</code> | <code>0</code> - <?php esc_html_e( '"Show times" on that post\'s Schedule tab; 0 hides times in the date shortcodes and on the calendar (missing = shown)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_schedule_mode</code></td><td><?php esc_html_e( 'Every post', 'lc-event-calendar' ); ?></td><td><code>one_time</code> | <code>recurring</code> - <?php esc_html_e( 'set on that post\'s own Schedule box', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_start_date</code></td><td><?php esc_html_e( 'One-time posts', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Start date/time, "Y-m-d H:i:s"', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_end_date</code></td><td><?php esc_html_e( 'One-time posts', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'End date/time, "Y-m-d H:i:s"', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_short_description</code></td><td><?php esc_html_e( 'Every post (one-time and recurring, since 2.3.11)', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Short description, also the calendar tooltip text', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_schedule_type</code></td><td><?php esc_html_e( 'Recurring posts', 'lc-event-calendar' ); ?></td><td><code>dates</code> | <code>recurring_weekly</code> | <code>recurring_monthly</code></td></tr>
					<tr><td><code>lc_workshop_sessions</code></td><td><?php esc_html_e( 'Schedule Type: Specific dates', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Array of {start, end} rows, "Y-m-d H:i:s" each', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_recur_days</code></td><td><?php esc_html_e( 'Schedule Type: Repeats weekly', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Array of weekday numbers, Monday=1..Sunday=7', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_recur_month_week</code> / <code>lc_recur_month_day</code></td><td><?php esc_html_e( 'Schedule Type: Repeats monthly', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Which week (1-4 or -1 for last) and which weekday (1-7)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_recur_start_time</code> / <code>lc_recur_end_time</code></td><td><?php esc_html_e( 'Repeats weekly/monthly', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Time of day, "H:i"', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_recur_start_date</code> / <code>lc_recur_end_date</code></td><td><?php esc_html_e( 'Repeats weekly/monthly', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Recurrence window, "Ymd" (end optional = runs indefinitely)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>_lc_event_calendar_payment_mode</code></td><td><?php esc_html_e( 'Every post, Payment tab', 'lc-event-calendar' ); ?></td><td><code>free</code> | <code>pay_later</code> | <code>online</code> - <?php esc_html_e( 'since 2.2.9.9, decides the front-end booking button', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_gallery</code></td><td><?php esc_html_e( 'Every post, Gallery tab', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Array of items, add order - {type:image, id} or {type:video, url, video_id} (since 2.3.1; a bare attachment ID is the pre-2.3.1 format, still read as an image)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_organizer_name</code> / <code>_email</code> / <code>_phone</code> / <code>_website</code> / <code>_bio</code></td><td><?php esc_html_e( 'Every post, Organizer tab', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'All plain text/optional', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_organizer_image</code></td><td><?php esc_html_e( 'Every post, Organizer tab', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Attachment ID, optional (since 2.3.1)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_location_type</code></td><td><?php esc_html_e( 'Every post, Location tab', 'lc-event-calendar' ); ?></td><td><code>online</code> | <code>physical</code></td></tr>
					<tr><td><code>lc_event_location_meeting_link</code></td><td><?php esc_html_e( 'Location tab, when Online', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'URL, optional (since 2.3.1)', 'lc-event-calendar' ); ?></td></tr>
					<tr><td><code>lc_event_location_address</code> / <code>_venue</code> / <code>_venue_website</code></td><td><?php esc_html_e( 'Location tab, when Physical', 'lc-event-calendar' ); ?></td><td><?php esc_html_e( 'Address (optional), venue name, venue website', 'lc-event-calendar' ); ?></td></tr>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'The Description tab (since 2.2.9.9) is the one exception - it\'s saved as this post\'s ordinary post_content, not a meta key, so any theme code already using the_content() displays it unchanged.', 'lc-event-calendar' ); ?></p>
		</div>
		<?php
		return ob_get_clean();
	}

	// ---- shared helpers ----

	/**
	 * Whether a post is currently set to "recurring" (specific dates /
	 * weekly / monthly), as opposed to "one_time" with a single start/end
	 * date. As of 2.2.9.2 this is a per-post choice (see
	 * LC_Event_Calendar_Event_Types::get_schedule_mode()), not a
	 * type-wide one - used instead of the old hardcoded
	 * 'workshop' === $post_type checks, since post types are now created
	 * by staff rather than fixed in code.
	 */
	private static function is_recurring_post( $post_id ) {
		return LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id );
	}

	private static function get_schedule_summary( $post_id ) {
		if ( ! self::is_recurring_post( $post_id ) ) {
			return null;
		}

		$schedule = get_post_meta( $post_id, 'lc_schedule_type', true );

		if ( 'recurring_weekly' === $schedule ) {
			$days       = get_post_meta( $post_id, 'lc_recur_days', true );
			$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
			$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
			$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
			$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

			if ( ! $days || ! $start_time ) {
				return null;
			}

			$day_names  = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );
			$day_labels = array_filter(
				array_map(
					function ( $d ) use ( $day_names ) {
						return $day_names[ (int) $d ] ?? '';
					},
					$days
				)
			);

			$day_pattern  = 'Every ' . implode( ' and ', $day_labels );
			$time_pattern = self::format_time( $start_time );
			if ( $end_time ) {
				$time_pattern .= ' - ' . self::format_time( $end_time );
			}

			return array(
				'pattern' => $day_pattern,
				'time'    => $time_pattern,
				'range'   => self::format_range( $recur_from, $recur_to ),
			);
		}

		if ( 'recurring_monthly' === $schedule ) {
			$week_num   = get_post_meta( $post_id, 'lc_recur_month_week', true );
			$day_num    = get_post_meta( $post_id, 'lc_recur_month_day', true );
			$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
			$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
			$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
			$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

			if ( ! $week_num || ! $day_num || ! $start_time ) {
				return null;
			}

			$day_names  = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );
			$week_names = array( 1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', -1 => 'Last' );

			$day_pattern = trim( ( $week_names[ (int) $week_num ] ?? '' ) . ' ' . ( $day_names[ (int) $day_num ] ?? '' ) ) . ' of the month';

			$time_pattern = self::format_time( $start_time );
			if ( $end_time ) {
				$time_pattern .= ' - ' . self::format_time( $end_time );
			}

			return array(
				'pattern' => $day_pattern,
				'time'    => $time_pattern,
				'range'   => self::format_range( $recur_from, $recur_to ),
			);
		}

		return null;
	}

	private static function format_time( $time_24h ) {
		$t = DateTime::createFromFormat( 'H:i:s', $time_24h );
		return $t ? $t->format( LC_Event_Calendar_Customizer::time_format() ) : $time_24h;
	}

	private static function format_range( $from_ymd, $to_ymd ) {
		$from = $from_ymd ? DateTime::createFromFormat( 'Ymd', $from_ymd ) : null;
		$to   = $to_ymd ? DateTime::createFromFormat( 'Ymd', $to_ymd ) : null;

		if ( $from && $to ) {
			return 'Running from ' . $from->format( 'j F Y' ) . ' to ' . $to->format( 'j F Y' );
		}
		if ( $from ) {
			return 'Running from ' . $from->format( 'j F Y' );
		}
		return null;
	}

	/**
	 * Turns a raw stored date/time value into a DateTime, trying the exact
	 * format the meta boxes save first ("Y-m-d H:i:s"), then falling back
	 * to a couple of other shapes just in case, so a single unexpected
	 * value never silently drops a whole date.
	 */
	private static function parse_datetime( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';

		if ( ! $raw ) {
			return null;
		}

		$formats = array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'd/m/Y H:i:s', 'd/m/Y H:i' );

		foreach ( $formats as $format ) {
			$dt = DateTime::createFromFormat( $format, $raw );
			if ( $dt instanceof DateTime ) {
				return $dt;
			}
		}

		$timestamp = strtotime( $raw );
		return $timestamp ? ( new DateTime() )->setTimestamp( $timestamp ) : null;
	}

	/**
	 * A post's own upcoming dates, nearest first: the single start/end pair
	 * for a one-time post, or up to $limit computed occurrences for a
	 * recurring one (specific dates / weekly / monthly). Public since
	 * 2.2.9.3, so the ticketing admin screens can reuse the exact same
	 * dates a post's own page and the calendar already show, rather than
	 * staff being able to pick a date the event doesn't actually run on.
	 */
	public static function get_upcoming_sessions( $post_id, $limit = 6 ) {
		$now      = new DateTime( 'now' );
		$sessions = array();

		// --- One-time posts: single date pair ---
		if ( ! self::is_recurring_post( $post_id ) ) {
			$start_raw = get_post_meta( $post_id, 'lc_event_start_date', true );
			$end_raw   = get_post_meta( $post_id, 'lc_event_end_date', true );

			$start = self::parse_datetime( $start_raw );
			$end   = $end_raw ? self::parse_datetime( $end_raw ) : null;

			if ( $start ) {
				$sessions[] = array(
					'start' => $start,
					'end'   => $end,
				);
			}

			return $sessions;
		}

		// --- Workshops: three possible schedule types ---
		$schedule = get_post_meta( $post_id, 'lc_schedule_type', true );

		if ( 'dates' === $schedule ) {
			$rows = get_post_meta( $post_id, 'lc_workshop_sessions', true );

			if ( $rows && is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$start_raw = $row['start'] ?? null;
					$end_raw   = $row['end'] ?? null;

					$start = self::parse_datetime( $start_raw );

					if ( ! $start ) {
						continue;
					}

					$end = $end_raw ? self::parse_datetime( $end_raw ) : null;

					if ( $start >= $now ) {
						$sessions[] = array(
							'start' => $start,
							'end'   => $end,
						);
					}
				}
			}

			usort(
				$sessions,
				function ( $a, $b ) {
					return $a['start'] <=> $b['start'];
				}
			);

			return array_slice( $sessions, 0, $limit );
		}

		if ( 'recurring_weekly' === $schedule ) {
			$days       = get_post_meta( $post_id, 'lc_recur_days', true );
			$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
			$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
			$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
			$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

			if ( ! $days || ! $start_time ) {
				return array();
			}

			$from_date    = $recur_from ? DateTime::createFromFormat( 'Ymd', $recur_from ) : null;
			$window_start = ( $from_date && $from_date > $now ) ? $from_date : $now;
			$window_end   = $recur_to ? DateTime::createFromFormat( 'Ymd', $recur_to ) : ( clone $now )->modify( '+12 months' );

			// field choices use Monday=1..Sunday=7, same as PHP's 'N' format
			$target_days = array_map( 'intval', $days );

			$cursor = clone $window_start;
			$cursor->setTime( 0, 0 );

			while ( $cursor <= $window_end && count( $sessions ) < $limit ) {
				if ( in_array( (int) $cursor->format( 'N' ), $target_days, true ) ) {
					list( $h, $m ) = array_map( 'intval', explode( ':', $start_time ) );
					$start = ( clone $cursor )->setTime( $h, $m );

					if ( $start >= $now ) {
						$end = null;
						if ( $end_time ) {
							list( $eh, $em ) = array_map( 'intval', explode( ':', $end_time ) );
							$end = ( clone $cursor )->setTime( $eh, $em );
						}
						$sessions[] = array(
							'start' => $start,
							'end'   => $end,
						);
					}
				}
				$cursor->modify( '+1 day' );
			}

			return $sessions;
		}

		if ( 'recurring_monthly' === $schedule ) {
			$week_num   = get_post_meta( $post_id, 'lc_recur_month_week', true );
			$day_num    = get_post_meta( $post_id, 'lc_recur_month_day', true );
			$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
			$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
			$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
			$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

			if ( ! $week_num || ! $day_num || ! $start_time ) {
				return array();
			}

			$day_names  = array( 1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday' );
			$week_names = array( 1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', -1 => 'last' );

			$week_label = $week_names[ (int) $week_num ] ?? null;
			$day_label  = $day_names[ (int) $day_num ] ?? null;

			if ( ! $week_label || ! $day_label ) {
				return array();
			}

			$from_date    = $recur_from ? DateTime::createFromFormat( 'Ymd', $recur_from ) : null;
			$window_start = ( $from_date && $from_date > $now ) ? $from_date : $now;
			$window_end   = $recur_to ? DateTime::createFromFormat( 'Ymd', $recur_to ) : ( clone $now )->modify( '+18 months' );

			$cursor = new DateTime( $window_start->format( 'Y-m-01' ) );

			while ( $cursor <= $window_end && count( $sessions ) < $limit ) {
				$month_label = $cursor->format( 'F Y' );
				$occurrence  = strtotime( "{$week_label} {$day_label} of {$month_label}" );

				if ( false !== $occurrence ) {
					$occurrence_date = ( new DateTime() )->setTimestamp( $occurrence );

					if ( $occurrence_date >= $window_start && $occurrence_date <= $window_end && $occurrence_date >= $now ) {
						list( $h, $m ) = array_map( 'intval', explode( ':', $start_time ) );
						$start = ( clone $occurrence_date )->setTime( $h, $m );

						$end = null;
						if ( $end_time ) {
							list( $eh, $em ) = array_map( 'intval', explode( ':', $end_time ) );
							$end = ( clone $occurrence_date )->setTime( $eh, $em );
						}

						$sessions[] = array(
							'start' => $start,
							'end'   => $end,
						);
					}
				}

				$cursor->modify( '+1 month' );
			}

			return $sessions;
		}

		return array();
	}
}

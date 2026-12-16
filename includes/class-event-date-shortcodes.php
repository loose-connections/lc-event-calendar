<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [lc_event_start_date] / [lc_event_end_date] - just the DATE part (no
 * time) of a one-time post's start/end date, uppercase with letter spacing,
 * in the date style chosen under Calendar Customizer > Date & Time (the
 * same style the calendar and the other shortcodes use).
 *
 * Attributes:
 *   post_id - defaults to the current post, so it works inside a shared
 *             single template applied across every post of a type
 *   day     - optional 'none' / 'full' / 'short' to override the day name
 *             setting for this one shortcode
 *   format  - optional PHP date() format for a one-off override; left out,
 *             the Calendar Customizer's date style is used
 *
 * Only one-time posts have a single start/end pair; on a recurring post
 * [lc_event_start_date] shows its next upcoming session's date instead,
 * and [lc_event_end_date] outputs nothing. Colours come from Calendar
 * Customizer > Colours ("Start date shortcode" / "End date shortcode").
 */
class LC_Event_Calendar_Event_Date_Shortcodes {

	private static $style_printed = false;

	public static function init() {
		add_shortcode( 'lc_event_start_date', array( __CLASS__, 'start_date' ) );
		add_shortcode( 'lc_event_end_date', array( __CLASS__, 'end_date' ) );
	}

	public static function start_date( $atts ) {
		return self::render( $atts, 'start' );
	}

	public static function end_date( $atts ) {
		return self::render( $atts, 'end' );
	}

	private static function render( $atts, $which ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
				'format'  => '',
				'day'     => '',
			),
			$atts
		);

		$post_id = (int) $atts['post_id'];

		if ( ! $post_id || ! LC_Event_Calendar_Event_Types::type_exists( get_post_type( $post_id ) ) ) {
			return '';
		}

		$date = null;

		if ( LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id ) ) {
			if ( 'start' === $which ) {
				$next = LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, 1 );
				$date = $next ? $next[0]['start'] : null;
			}
		} else {
			$raw  = get_post_meta( $post_id, 'start' === $which ? 'lc_event_start_date' : 'lc_event_end_date', true );
			$date = $raw ? DateTime::createFromFormat( 'Y-m-d H:i:s', trim( $raw ) ) : null;
		}

		if ( ! $date instanceof DateTimeInterface ) {
			return '';
		}

		$format = '' !== trim( (string) $atts['format'] ) ? (string) $atts['format'] : LC_Event_Calendar_Customizer::date_only_format( '' !== $atts['day'] ? sanitize_key( $atts['day'] ) : null );
		$label  = date_i18n( $format, (int) strtotime( $date->format( 'Y-m-d H:i:s' ) ) );

		return self::style() . '<span class="lc-event-date lc-event-' . esc_attr( $which ) . '-date">' . esc_html( $label ) . '</span>';
	}

	/**
	 * One small inline <style> per page, the first time either shortcode
	 * renders, using the Customizer's two colours.
	 */
	private static function style() {
		if ( self::$style_printed ) {
			return '';
		}

		self::$style_printed = true;
		$settings            = LC_Event_Calendar_Customizer::get_settings();

		return sprintf(
			'<style>.lc-event-date{font-size:14px;letter-spacing:1px;text-transform:uppercase;line-height:1;}.lc-event-start-date{color:%1$s;}.lc-event-end-date{color:%2$s;}</style>',
			esc_attr( $settings['date_start_color'] ),
			esc_attr( $settings['date_end_color'] )
		);
	}
}

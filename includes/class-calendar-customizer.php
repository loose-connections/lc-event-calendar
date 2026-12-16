<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the calendar's general appearance and behaviour settings, edited
 * from the "Calendar Customizer" admin page rather than a functions.php
 * filter snippet. Per-type accent colours live on the event type itself
 * (see class-event-types.php); everything here is the shared calendar
 * chrome: text/background/border/hover colours, the tooltip's image,
 * hover date, and excerpt length toggles, the calendar's font-size preset,
 * and the site-wide date/time display style.
 */
class LC_Event_Calendar_Customizer {

	const OPTION_KEY = 'lc_event_calendar_customizer';

	const FONT_SIZES = array( 'small', 'medium', 'large' );

	/**
	 * Date styles available from the Date & Time tab, as plain PHP
	 * date() format strings (no weekday name - that's added separately
	 * by date_format() for the shortcodes, which always show it). Keyed
	 * so the stored setting survives new styles being added/reordered.
	 */
	const DATE_STYLES = array(
		'd_month_y'     => 'j F Y',   // 14 September 2026
		'd_month_y_ord' => 'jS F Y',  // 14th September 2026
		'month_d_y'     => 'F j, Y',  // September 14, 2026
		'short_month'   => 'j M Y',   // 14 Sep 2026
		'dmy_slash'     => 'd/m/Y',   // 14/09/2026
		'mdy_slash'     => 'm/d/Y',   // 09/14/2026
		'ymd_dash'      => 'Y-m-d',   // 2026-09-14
	);

	/**
	 * Time styles available from the Date & Time tab.
	 */
	const TIME_STYLES = array(
		'12h'       => 'g:iA',  // 2:00PM
		'12h_space' => 'g:i A', // 2:00 PM
		'24h'       => 'H:i',   // 14:00
	);

	/**
	 * Day name prefixes combined with every DATE_STYLES entry to build the
	 * list of structures offered for the date-only shortcodes
	 * ([lc_event_start_date] / [lc_event_end_date]).
	 */
	const DAY_NAME_PREFIXES = array( '', 'l, ', 'D, ' );

	/**
	 * Every structure offered for the date-only shortcodes: each date style
	 * on its own, then with the full and short day name in front.
	 */
	public static function date_only_choices() {
		$choices = array();

		foreach ( self::DAY_NAME_PREFIXES as $prefix ) {
			foreach ( self::DATE_STYLES as $format ) {
				$choices[] = $prefix . $format;
			}
		}

		return array_values( array_unique( $choices ) );
	}

	public static function defaults() {
		return array(
			'text_color'      => '#111827',
			'light_bg'        => '#F3F4F6',
			'border_color'    => '#E5E7EB',
			'hover_color'     => '#1D4ED8',
			'accent_color'    => '#F97316',
			'today_tint'      => 'rgba(249, 115, 22, 0.08)',
			'date_start_color' => '#6B7280',
			'date_end_color'   => '#374151',
			'show_image'      => true,
			'show_hover_date' => true,
			'excerpt_lines'   => 3,
			'font_size'       => 'medium',
			'date_style'      => 'd_month_y',
			'time_style'      => '12h',
			'date_only_format' => '',     // '' = same as date_style
		);
	}

	/**
	 * Current settings, defaults filled in for anything not yet saved.
	 * Still filterable from code ('lc_event_calendar_customizer_settings')
	 * for developers who prefer that over the admin page.
	 */
	public static function get_settings() {
		$stored   = get_option( self::OPTION_KEY, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$settings = wp_parse_args( $stored, self::defaults() );

		return apply_filters( 'lc_event_calendar_customizer_settings', $settings );
	}

	public static function save_settings( array $data ) {
		$defaults = self::defaults();
		$settings = array();

		foreach ( array( 'text_color', 'light_bg', 'border_color', 'hover_color', 'accent_color', 'date_start_color', 'date_end_color' ) as $key ) {
			$settings[ $key ] = self::sanitize_color_value( $data[ $key ] ?? $defaults[ $key ], $defaults[ $key ] );
		}

		// The today-highlight tint is edited as a plain colour picker plus
		// an opacity slider (rather than typed rgba() text), then combined
		// into a single rgba() string for storage/use in CSS.
		$tint_hex           = self::sanitize_color_value( $data['today_tint_color'] ?? '', '#F97316' );
		$tint_opacity       = isset( $data['today_tint_opacity'] ) ? max( 0, min( 100, (int) $data['today_tint_opacity'] ) ) : 8;
		$settings['today_tint'] = self::hex_and_opacity_to_rgba( $tint_hex, $tint_opacity );

		$settings['show_image']      = ! empty( $data['show_image'] );
		$settings['show_hover_date'] = ! empty( $data['show_hover_date'] );

		$lines                     = isset( $data['excerpt_lines'] ) ? (int) $data['excerpt_lines'] : $defaults['excerpt_lines'];
		$settings['excerpt_lines'] = max( 1, min( 10, $lines ) );

		$font_size              = sanitize_key( $data['font_size'] ?? $defaults['font_size'] );
		$settings['font_size']  = in_array( $font_size, self::FONT_SIZES, true ) ? $font_size : $defaults['font_size'];

		$date_style              = sanitize_key( $data['date_style'] ?? $defaults['date_style'] );
		$settings['date_style']  = array_key_exists( $date_style, self::DATE_STYLES ) ? $date_style : $defaults['date_style'];

		$time_style              = sanitize_key( $data['time_style'] ?? $defaults['time_style'] );
		$settings['time_style']  = array_key_exists( $time_style, self::TIME_STYLES ) ? $time_style : $defaults['time_style'];

		// '' (same as the date style), one of date_only_choices(), or a
		// custom PHP date() format typed in by hand.
		$date_only = sanitize_text_field( (string) ( $data['date_only_format'] ?? '' ) );
		if ( 'custom' === $date_only ) {
			$date_only = sanitize_text_field( (string) ( $data['date_only_custom'] ?? '' ) );
		}
		$settings['date_only_format'] = $date_only;

		update_option( self::OPTION_KEY, $settings );

		return $settings;
	}

	/**
	 * The PHP date() format string matching the chosen date_style,
	 * weekday name included (used for shortcodes on a post's own page -
	 * the calendar's own hover tooltip formats dates itself in JS, see
	 * calendar.js, but reads the same date_style/time_style settings).
	 */
	public static function date_format() {
		return 'l, ' . self::date_only_format();
	}

	/**
	 * The PHP date() format for [lc_event_start_date] / [lc_event_end_date]:
	 * the structure chosen for them on the Date & Time tab, or (left on its
	 * default) the main date style without the weekday date_format() adds.
	 */
	public static function date_only_format() {
		$settings = self::get_settings();

		if ( '' !== trim( (string) $settings['date_only_format'] ) ) {
			return $settings['date_only_format'];
		}

		return self::DATE_STYLES[ $settings['date_style'] ] ?? self::DATE_STYLES['d_month_y'];
	}

	/**
	 * The PHP date() format string matching the chosen time_style.
	 */
	public static function time_format() {
		$settings = self::get_settings();

		return self::TIME_STYLES[ $settings['time_style'] ] ?? self::TIME_STYLES['12h'];
	}

	/**
	 * Splits the stored today_tint rgba() string back into a hex colour
	 * and a 0-100 opacity percentage, so the admin page's colour picker
	 * and opacity slider can be pre-filled with the current value.
	 */
	public static function today_tint_parts() {
		$settings = self::get_settings();
		$value    = $settings['today_tint'];

		if ( preg_match( '/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)$/', $value, $m ) ) {
			$hex     = sprintf( '#%02X%02X%02X', (int) $m[1], (int) $m[2], (int) $m[3] );
			$opacity = isset( $m[4] ) ? (int) round( (float) $m[4] * 100 ) : 100;

			return array( $hex, max( 0, min( 100, $opacity ) ) );
		}

		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
			return array( $value, 100 );
		}

		return array( '#F97316', 8 );
	}

	private static function hex_and_opacity_to_rgba( $hex, $opacity_percent ) {
		$hex = ltrim( $hex, '#' );

		if ( 6 !== strlen( $hex ) ) {
			$hex = 'F97316';
		}

		$r     = hexdec( substr( $hex, 0, 2 ) );
		$g     = hexdec( substr( $hex, 2, 2 ) );
		$b     = hexdec( substr( $hex, 4, 2 ) );
		$alpha = round( $opacity_percent / 100, 2 );

		return "rgba({$r}, {$g}, {$b}, {$alpha})";
	}

	/**
	 * Accepts a hex colour (#rrggbb) only - used for every colour field
	 * now that the today-highlight tint has its own hex+opacity handling
	 * above rather than accepting raw rgba() text.
	 */
	private static function sanitize_color_value( $value, $fallback ) {
		$value = sanitize_text_field( $value );

		return preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? $value : $fallback;
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads FullCalendar v6 from CDN (the "global" bundle, which includes both
 * month grid and list view, no separate plugins needed), enqueues this
 * plugin's own CSS/JS on top of it, and registers the [lc_calendar]
 * shortcode.
 *
 * The calendar's general appearance (text/background/border/hover/accent
 * colours) and tooltip behaviour (image, hover date, excerpt length) come
 * from the Calendar Customizer admin page (class-calendar-customizer.php)
 * rather than a functions.php filter snippet. Each event's own colour
 * comes from its event type instead (class-event-types.php) and travels
 * through the REST endpoint per-event, so it isn't set here at all.
 */
class LC_Event_Calendar_Calendar {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_shortcode( 'lc_calendar', array( __CLASS__, 'render_shortcode' ) );
	}

	public static function enqueue_assets() {
		wp_enqueue_style( 'fullcalendar-css', 'https://cdn.jsdelivr.net/npm/fullcalendar@6/index.global.min.css', array(), null );
		wp_enqueue_script( 'fullcalendar-js', 'https://cdn.jsdelivr.net/npm/fullcalendar@6/index.global.min.js', array(), null, true );

		wp_enqueue_style(
			'lc-event-calendar',
			LC_EVENT_CALENDAR_URL . 'assets/css/calendar.css',
			array( 'fullcalendar-css' ),
			LC_EVENT_CALENDAR_VERSION
		);

		$settings = LC_Event_Calendar_Customizer::get_settings();

		$font_scale_map = array(
			'small'  => '0.85',
			'medium' => '1',
			'large'  => '1.15',
		);
		$font_scale = $font_scale_map[ $settings['font_size'] ?? 'medium' ] ?? '1';

		// The CSS file itself is a static asset with no PHP inside it; the
		// only per-site values injected are these CSS custom properties,
		// which the stylesheet above reads with var(...).
		$color_css = sprintf(
			':root, #lc-calendar { --lc-text-color: %1$s; --lc-light-bg: %2$s; --lc-border-color: %3$s; --lc-hover-color: %4$s; --lc-accent-color: %5$s; --lc-today-tint: %6$s; --lc-font-scale: %7$s; }',
			esc_html( $settings['text_color'] ),
			esc_html( $settings['light_bg'] ),
			esc_html( $settings['border_color'] ),
			esc_html( $settings['hover_color'] ),
			esc_html( $settings['accent_color'] ),
			esc_html( $settings['today_tint'] ),
			esc_html( $font_scale )
		);
		wp_add_inline_style( 'lc-event-calendar', $color_css );

		wp_enqueue_script(
			'lc-event-calendar',
			LC_EVENT_CALENDAR_URL . 'assets/js/calendar.js',
			array( 'fullcalendar-js' ),
			LC_EVENT_CALENDAR_VERSION,
			true
		);

		// Everything the static JS file needs from PHP goes through this
		// localized object rather than being written into the script
		// itself, so calendar.js never has to interpolate PHP values.
		wp_localize_script(
			'lc-event-calendar',
			'lcEventCalendar',
			array(
				'restUrl'       => esc_url_raw( rest_url( 'lc/v1/events' ) ),
				'accentColor'   => $settings['accent_color'],
				'showImage'     => (bool) $settings['show_image'],
				'showHoverDate' => (bool) $settings['show_hover_date'],
				'excerptLines'  => (int) $settings['excerpt_lines'],
				'dateStyle'     => $settings['date_style'],
				'timeStyle'     => $settings['time_style'],
			)
		);
	}

	public static function render_shortcode() {
		return '<div id="lc-calendar"></div>' . self::render_legend();
	}

	/**
	 * A small colour key under the calendar, one entry per event type,
	 * so visitors can tell what each colour on the calendar means.
	 */
	private static function render_legend() {
		$types = LC_Event_Calendar_Event_Types::get_types();

		if ( empty( $types ) ) {
			return '';
		}

		$items = '';
		foreach ( $types as $type ) {
			$items .= sprintf(
				'<span class="lc-legend-item"><span class="lc-legend-swatch" style="background:%1$s"></span>%2$s</span>',
				esc_attr( $type['color'] ?? '#2563EB' ),
				esc_html( $type['label'] ?? '' )
			);
		}

		return '<div class="lc-calendar-legend">' . $items . '</div>';
	}
}

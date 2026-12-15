<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage for the Settings > Integrations tab: everything a site needs to
 * hook this plugin into its own theme/page-builder setup without a code
 * snippet. Brought in for Sunshine International Arts (S.i.A.), whose old
 * snippets-based "What's On" build this plugin replaces, but kept generic
 * so any site can use the same options.
 *
 * Covers:
 *   - Elementor Query IDs to sort by event start date
 *     (see class-elementor-order.php)
 *   - "Upcoming" taxonomy auto-tagging: off, this plugin's own taxonomy,
 *     or a taxonomy/term that already exists on the site
 *     (see class-event-status.php)
 *   - A per-event-type override for where a calendar entry links to
 *     (e.g. every Workshop entry going to one shared listing page)
 *
 * Every saved value is applied through a filter, so a developer can still
 * do the same thing in code and the two compose rather than conflict:
 *   'lc_event_calendar_order_query_ids'           array of Query IDs
 *   'lc_event_calendar_event_status'              array( enabled, taxonomy, term, register )
 *   'lc_event_calendar_event_url'                 ( $url, $post_id, $post_type )
 *
 * The one-off "Import from ACF" tool lives on the same tab but has no
 * stored settings of its own (see class-acf-import.php).
 */
class LC_Event_Calendar_Integrations {

	const OPTION_KEY = 'lc_event_calendar_integrations';

	const STATUS_OFF      = 'off';
	const STATUS_OWN      = 'own';
	const STATUS_EXISTING = 'existing';

	public static function init() {
		add_filter( 'lc_event_calendar_order_query_ids', array( __CLASS__, 'filter_query_ids' ), 5 );
		add_filter( 'lc_event_calendar_event_status', array( __CLASS__, 'filter_event_status' ), 5 );
		add_filter( 'lc_event_calendar_event_url', array( __CLASS__, 'filter_event_url' ), 5, 3 );
	}

	public static function defaults() {
		return array(
			'query_ids'             => '',
			'event_status_mode'     => self::STATUS_OFF,
			'event_status_taxonomy' => '',
			'event_status_term'     => '',
			'calendar_urls'         => array(),
		);
	}

	public static function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$settings                  = wp_parse_args( $stored, self::defaults() );
		$settings['calendar_urls'] = is_array( $settings['calendar_urls'] ) ? $settings['calendar_urls'] : array();

		return $settings;
	}

	/**
	 * Every field is sanitised against the default shape, so an unexpected
	 * key can never widen what gets stored.
	 */
	public static function save_settings( array $data ) {
		$settings = self::defaults();

		$settings['query_ids'] = sanitize_textarea_field( $data['query_ids'] ?? '' );

		$mode = sanitize_key( $data['event_status_mode'] ?? self::STATUS_OFF );
		$settings['event_status_mode'] = in_array( $mode, array( self::STATUS_OFF, self::STATUS_OWN, self::STATUS_EXISTING ), true ) ? $mode : self::STATUS_OFF;

		$settings['event_status_taxonomy'] = sanitize_key( $data['event_status_taxonomy'] ?? '' );
		$settings['event_status_term']     = sanitize_title( $data['event_status_term'] ?? '' );

		$urls = isset( $data['calendar_urls'] ) && is_array( $data['calendar_urls'] ) ? $data['calendar_urls'] : array();
		foreach ( $urls as $post_type => $url ) {
			$post_type = sanitize_key( $post_type );
			$url       = esc_url_raw( trim( (string) $url ) );

			if ( '' !== $url && LC_Event_Calendar_Event_Types::type_exists( $post_type ) ) {
				$settings['calendar_urls'][ $post_type ] = $url;
			}
		}

		update_option( self::OPTION_KEY, $settings );

		return $settings;
	}

	// --- Filter callbacks (priority 5, so a developer's own filter at the
	// --- default priority 10 runs afterwards and has the final say). -----

	public static function filter_query_ids( $ids ) {
		$ids = is_array( $ids ) ? $ids : array();
		$raw = trim( (string) self::get_settings()['query_ids'] );

		if ( '' === $raw ) {
			return $ids;
		}

		foreach ( preg_split( '/[,\r\n]+/', $raw ) as $part ) {
			// A leading "#" is a CSS-selector habit; Elementor's Query ID
			// never has one, so strip it rather than silently never matching.
			$part = ltrim( trim( $part ), '#' );
			if ( '' !== $part ) {
				$ids[] = $part;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	public static function filter_event_status( $status ) {
		$settings = self::get_settings();
		$status   = is_array( $status ) ? $status : array();

		if ( self::STATUS_OWN === $settings['event_status_mode'] ) {
			$status['enabled']  = true;
			$status['register'] = true;
		} elseif ( self::STATUS_EXISTING === $settings['event_status_mode'] && '' !== $settings['event_status_taxonomy'] ) {
			$status['enabled']  = true;
			$status['register'] = false;
			$status['taxonomy'] = $settings['event_status_taxonomy'];

			if ( '' !== $settings['event_status_term'] ) {
				$status['term'] = $settings['event_status_term'];
			}
		}

		return $status;
	}

	public static function filter_event_url( $url, $post_id, $post_type ) {
		$urls = self::get_settings()['calendar_urls'];

		if ( ! empty( $urls[ $post_type ] ) ) {
			return $urls[ $post_type ];
		}

		return $url;
	}
}

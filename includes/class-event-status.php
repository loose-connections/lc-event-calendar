<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Upcoming" taxonomy auto-tagging. When switched on (Settings >
 * Integrations, or the 'lc_event_calendar_event_status' filter), every post
 * of every event type is tagged with an "upcoming" term while it still has
 * a date to come, and untagged once it doesn't. That lets a site build an
 * "Upcoming" / "Past" listing anywhere - typically an Elementor Loop
 * Grid/Carousel filtered by this taxonomy term - with no manual tagging.
 *
 * What counts as "upcoming" follows the post's own schedule mode:
 *   - One-time: still upcoming for the whole of its end date (or its
 *     start date if there's no end date), so it drops off the day after.
 *   - Recurring: upcoming while it has at least one future session, using
 *     the same LC_Event_Calendar_Shortcodes::get_upcoming_sessions() the
 *     calendar and [lc_next_date] already rely on.
 *
 * Off by default, so no site gets an extra taxonomy it didn't ask for.
 * Two ways to switch it on:
 *   - 'own': registers this plugin's own taxonomy (slug 'lc_event_status')
 *     on every event type, with a single term 'upcoming'.
 *   - 'existing': points at a taxonomy/term the site already has (S.i.A.'s
 *     'event-status' / 'upcoming' from its old snippets build), and
 *     registers nothing new.
 *
 * Kept in sync three ways: whenever a post is saved, a daily cron for
 * posts that quietly roll into the past, and a full resync whenever the
 * settings are saved (see resync_all()). resync_all() is public, so a
 * one-off data import can call it too.
 */
class LC_Event_Calendar_Event_Status {

	const CRON_HOOK        = 'lc_event_calendar_daily_event_status_check';
	const DEFAULT_TAXONOMY = 'lc_event_status';
	const DEFAULT_TERM     = 'upcoming';

	public static function init() {
		// Priority 6: after LC_Event_Calendar_Event_Types registers the post
		// types on 5, so the taxonomy can be attached to all of them.
		add_action( 'init', array( __CLASS__, 'maybe_register_taxonomy' ), 6 );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_cron' ), 20 );

		// Priority 30: after class-meta-boxes.php (10) and
		// class-event-editor.php (20) have written the post's dates.
		add_action( 'save_post', array( __CLASS__, 'handle_save' ), 30, 2 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'resync_all' ) );
	}

	/**
	 * enabled  - whether tagging runs at all
	 * register - whether this plugin registers the taxonomy itself
	 * taxonomy - taxonomy slug
	 * term     - term slug
	 */
	public static function settings() {
		$defaults = array(
			'enabled'  => false,
			'register' => true,
			'taxonomy' => self::DEFAULT_TAXONOMY,
			'term'     => self::DEFAULT_TERM,
		);

		$settings = wp_parse_args( (array) apply_filters( 'lc_event_calendar_event_status', array() ), $defaults );

		$settings['enabled']  = (bool) $settings['enabled'];
		$settings['register'] = (bool) $settings['register'];
		$settings['taxonomy'] = sanitize_key( $settings['taxonomy'] );
		$settings['term']     = sanitize_title( $settings['term'] );

		return $settings;
	}

	private static function event_post_types() {
		return array_keys( LC_Event_Calendar_Event_Types::get_types() );
	}

	public static function maybe_register_taxonomy() {
		$settings = self::settings();

		if ( ! $settings['enabled'] || ! $settings['register'] || '' === $settings['taxonomy'] ) {
			return;
		}

		if ( taxonomy_exists( $settings['taxonomy'] ) ) {
			foreach ( self::event_post_types() as $post_type ) {
				register_taxonomy_for_object_type( $settings['taxonomy'], $post_type );
			}
			return;
		}

		register_taxonomy(
			$settings['taxonomy'],
			self::event_post_types(),
			array(
				'labels'            => array(
					'name'          => __( 'Event Status', 'lc-event-calendar' ),
					'singular_name' => __( 'Event Status', 'lc-event-calendar' ),
				),
				'public'            => false,
				'publicly_queryable' => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => false,
			)
		);
	}

	public static function maybe_schedule_cron() {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( self::settings()['enabled'] ) {
			if ( ! $scheduled ) {
				wp_schedule_event( strtotime( 'tomorrow 00:05' ), 'daily', self::CRON_HOOK );
			}
		} elseif ( $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	private static function ensure_term_exists( array $settings ) {
		if ( ! term_exists( $settings['term'], $settings['taxonomy'] ) ) {
			wp_insert_term( $settings['term'], $settings['taxonomy'], array( 'slug' => $settings['term'] ) );
		}
	}

	public static function is_upcoming( $post_id ) {
		if ( LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id ) ) {
			return ! empty( LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, 1 ) );
		}

		$end_raw   = get_post_meta( $post_id, 'lc_event_end_date', true );
		$start_raw = get_post_meta( $post_id, 'lc_event_start_date', true );
		$reference = $end_raw ? $end_raw : $start_raw;

		if ( ! $reference ) {
			return true; // No date yet, treat as upcoming rather than hide it.
		}

		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', trim( $reference ), wp_timezone() );

		if ( ! $date ) {
			return true;
		}

		return $date->format( 'Y-m-d' ) >= current_time( 'Y-m-d' );
	}

	/**
	 * Add or remove the term for one post. Returns true if the post was
	 * eligible (an event type post, with tagging switched on).
	 */
	public static function sync( $post_id ) {
		$settings = self::settings();

		if ( ! $settings['enabled'] || ! LC_Event_Calendar_Event_Types::type_exists( get_post_type( $post_id ) ) ) {
			return false;
		}

		if ( ! taxonomy_exists( $settings['taxonomy'] ) ) {
			return false;
		}

		self::ensure_term_exists( $settings );

		if ( self::is_upcoming( $post_id ) ) {
			wp_set_object_terms( $post_id, $settings['term'], $settings['taxonomy'], true );
		} else {
			wp_remove_object_terms( $post_id, $settings['term'], $settings['taxonomy'] );
		}

		return true;
	}

	public static function handle_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}

		self::sync( $post_id );
	}

	/**
	 * Re-checks every published post of every event type. Run by the daily
	 * or a one-off data import calls it, so switching this on tags the whole site
	 * or an ACF import finishes, so switching this on tags the whole site
	 * immediately rather than one post at a time as they're edited.
	 */
	public static function resync_all() {
		$post_types = self::event_post_types();

		if ( empty( $post_types ) || ! self::settings()['enabled'] ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$count = 0;
		foreach ( $ids as $post_id ) {
			if ( self::sync( $post_id ) ) {
				$count++;
			}
		}

		return $count;
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}

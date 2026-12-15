<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets chosen Elementor Loop Grid/Carousel widgets sort by an event's real
 * start date instead of its WordPress publish date, using Elementor's own
 * "Query ID" feature (a plain text field in the widget's Query panel, not
 * the unrelated "CSS ID" field under Advanced).
 *
 * Elementor's built-in "Date" ordering only ever means the publish date.
 * For each Query ID listed on Settings > Integrations (or added with the
 * 'lc_event_calendar_order_query_ids' filter), this hooks the
 * 'elementor/query/{id}' action Elementor fires for a widget carrying that
 * ID. No IDs are wired up by default.
 *
 * Sorts on lc_event_start_date, the one-time start date. Recurring posts
 * have no single start date; rather than silently dropping them from the
 * widget (which a plain meta_key + orderby would do, since WP_Query then
 * requires the key to exist), a named EXISTS / NOT EXISTS meta clause keeps
 * them in, sorted after every dated post.
 */
class LC_Event_Calendar_Elementor_Order {

	const META_KEY = 'lc_event_start_date';

	public static function init() {
		// 'init' rather than plugin load, so the IDs (from the settings page
		// or a theme's own filter) are all available by then.
		add_action( 'init', array( __CLASS__, 'register_query_hooks' ), 20 );
	}

	public static function register_query_hooks() {
		$query_ids = apply_filters( 'lc_event_calendar_order_query_ids', array() );

		if ( ! is_array( $query_ids ) ) {
			return;
		}

		foreach ( array_unique( $query_ids ) as $query_id ) {
			$query_id = sanitize_key( ltrim( trim( (string) $query_id ), '#' ) );

			if ( '' !== $query_id ) {
				add_action( "elementor/query/{$query_id}", array( __CLASS__, 'order_by_start_date' ) );
			}
		}
	}

	/**
	 * @param WP_Query $query The widget's query, before it runs.
	 */
	public static function order_by_start_date( $query ) {
		$clause = array(
			'relation'      => 'OR',
			'lc_start_date' => array(
				'key'     => self::META_KEY,
				'compare' => 'EXISTS',
				'type'    => 'DATETIME',
			),
			array(
				'key'     => self::META_KEY,
				'compare' => 'NOT EXISTS',
			),
		);

		$existing = $query->get( 'meta_query' );

		if ( ! empty( $existing ) && is_array( $existing ) ) {
			$query->set( 'meta_query', array( 'relation' => 'AND', $existing, $clause ) );
		} else {
			$query->set( 'meta_query', $clause );
		}

		// Undated (recurring) posts sort last, then by start date, earliest
		// first; title as a stable tie-break.
		add_filter( 'posts_orderby', array( __CLASS__, 'nulls_last' ), 10, 2 );
		$query->set( 'orderby', array( 'lc_start_date' => 'ASC', 'title' => 'ASC' ) );
		$query->set( 'lc_event_calendar_start_order', true );
	}

	/**
	 * MySQL sorts NULL first in ASC order, which would put every recurring
	 * post ahead of the dated ones. Prefix an IS NULL check so they go last.
	 * Only touches queries this class marked, then unhooks itself.
	 */
	public static function nulls_last( $orderby, $query ) {
		if ( ! $query->get( 'lc_event_calendar_start_order' ) ) {
			return $orderby;
		}

		remove_filter( 'posts_orderby', array( __CLASS__, 'nulls_last' ), 10 );

		$clauses = $query->meta_query instanceof WP_Meta_Query ? $query->meta_query->get_clauses() : array();

		if ( empty( $clauses['lc_start_date']['alias'] ) ) {
			return $orderby;
		}

		$alias = $clauses['lc_start_date']['alias'];

		return "{$alias}.meta_value IS NULL ASC, " . $orderby;
	}
}

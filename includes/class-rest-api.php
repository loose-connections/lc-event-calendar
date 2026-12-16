<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers GET /wp-json/lc/v1/events, which the calendar's JavaScript
 * fetches. Loops over every user-created event type (see
 * class-event-types.php) rather than two hardcoded post types, and - as
 * of 2.2.9.2 - checks each individual POST's own Schedule mode (see
 * LC_Event_Calendar_Event_Types::get_schedule_mode()) rather than a
 * type-wide setting, since the same event type can now mix one-time and
 * recurring posts: a single date/time pair for a one-time post, or one of
 * three schedule sub-types (specific dates, weekly, monthly) for a
 * recurring one. Recurring events are expressed as FullCalendar
 * recurring-event objects, which FullCalendar expands itself with no
 * extra JS needed. Each event carries its type's colour so the frontend
 * can style it without hardcoded CSS classes.
 */
class LC_Event_Calendar_REST {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'lc/v1',
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_events' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'lc/v1',
			'/stripe-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_stripe_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Stripe webhook endpoint (since 2.3.1) - a second, more reliable way
	 * (alongside the customer's own return to the site - see
	 * class-tickets-frontend.php::maybe_handle_stripe_return()) for a
	 * booking to end up marked paid, since a customer who pays but never
	 * makes it back to this site (closed tab, connection drop) would
	 * otherwise leave their booking stuck as 'pending' forever. Paste this
	 * endpoint's URL into Stripe's dashboard (Developers > Webhooks) along
	 * with a "checkout.session.completed" subscription, then paste the
	 * signing secret Stripe gives you into Settings > Payment.
	 *
	 * The request's authenticity is verified the same way Stripe's own PHP
	 * library does it - by recomputing the HMAC-SHA256 signature over the
	 * raw request body using the webhook signing secret, and comparing it
	 * (constant-time) against the one in the Stripe-Signature header -
	 * rather than by requiring a WordPress nonce/capability, since Stripe's
	 * own servers are what call this, not a logged-in user.
	 */
	public static function handle_stripe_webhook( WP_REST_Request $request ) {
		$settings = LC_Event_Calendar_Tickets::get_stripe_settings();
		$secret   = $settings['webhook_secret'];

		$payload    = $request->get_body();
		$sig_header = $request->get_header( 'stripe-signature' );

		if ( '' === $secret || ! $sig_header ) {
			return new WP_REST_Response( array( 'error' => 'not_configured' ), 400 );
		}

		if ( ! self::verify_stripe_signature( $payload, $sig_header, $secret ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid_signature' ), 400 );
		}

		$event = json_decode( $payload, true );

		if ( empty( $event['type'] ) ) {
			return new WP_REST_Response( array( 'received' => true ) );
		}

		if ( 'checkout.session.completed' === $event['type'] ) {
			$session    = $event['data']['object'] ?? array();
			$booking_id = (int) ( $session['metadata']['lc_booking_id'] ?? 0 );

			if ( $booking_id && 'paid' === ( $session['payment_status'] ?? '' ) ) {
				LC_Event_Calendar_Tickets::update_payment_status( $booking_id, 'paid' );
				LC_Event_Calendar_Mailer::send_payment_confirmation( $booking_id );
			}
		}

		return new WP_REST_Response( array( 'received' => true ) );
	}

	/**
	 * Stripe-Signature header format: "t=<timestamp>,v1=<signature>[,v0=...]" -
	 * the signed payload is "<timestamp>.<raw body>", HMAC-SHA256'd with the
	 * webhook signing secret. hash_equals() is used rather than === so the
	 * comparison itself can't leak timing information about the secret.
	 */
	private static function verify_stripe_signature( $payload, $sig_header, $secret ) {
		$parts = array();

		foreach ( explode( ',', $sig_header ) as $pair ) {
			$pair = explode( '=', $pair, 2 );
			if ( 2 === count( $pair ) ) {
				$parts[ $pair[0] ] = $pair[1];
			}
		}

		if ( empty( $parts['t'] ) || empty( $parts['v1'] ) ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $parts['t'] . '.' . $payload, $secret );

		return hash_equals( $expected, $parts['v1'] );
	}

	public static function get_events() {
		$events = array();

		foreach ( LC_Event_Calendar_Event_Types::get_types() as $post_type => $type ) {
			$first = count( $events );
			self::add_type_events( $events, $post_type, $type );

			// Lets the calendar's click popup word its button to match:
			// "View event page", or "Find out more" for a type whose
			// individual pages are switched off (class-single-pages.php).
			$has_page = LC_Event_Calendar_Single_Pages::has_pages( $post_type );
			for ( $i = $first, $n = count( $events ); $i < $n; $i++ ) {
				$events[ $i ]['hasPage'] = $has_page;
				// "Show times" on the post's Schedule tab: the hover
				// tooltip leaves the time out when this is false.
				$events[ $i ]['showTime'] = empty( $events[ $i ]['postId'] ) || LC_Event_Calendar_Shortcodes::shows_time( $events[ $i ]['postId'] );
			}
		}

		return rest_ensure_response( $events );
	}

	/**
	 * get_the_title() runs the 'the_title' filter, which includes
	 * wptexturize() - that turns a straight apostrophe into the HTML
	 * entity &#8217; as literal text inside the string (not a decoded
	 * character). Sent to the browser as-is and set via textContent,
	 * that shows up as the literal characters "&#8217;" instead of an
	 * apostrophe. Decoding entities here, once, keeps every consumer of
	 * this endpoint (the calendar tooltip, any future use) simple.
	 */
	private static function clean_text( $text ) {
		if ( ! $text ) {
			return $text;
		}

		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A post's edit link, but only for the current visitor if they're
	 * actually allowed to edit that specific post - null otherwise, so
	 * the calendar's click popup only ever offers an "Edit" option to
	 * someone who can use it. This relies on WordPress's normal cookie
	 * authentication, which already identifies the logged-in visitor for
	 * any request (REST included) once their auth cookie is valid, so no
	 * extra login step is needed here.
	 */
	private static function edit_url( $post_id ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}

		return get_edit_post_link( $post_id, 'raw' );
	}

	/**
	 * One event type's posts, branching PER POST (not per type, as of
	 * 2.2.9.2 - see LC_Event_Calendar_Event_Types::get_schedule_mode())
	 * between a single start/end date pair (one-time, the old "Event"
	 * behaviour) and one of three schedule sub-types (recurring, the old
	 * "Workshop" behaviour).
	 */
	private static function add_type_events( array &$events, $post_type, array $type ) {
		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);

		$color = $type['color'] ?? '#2563EB';

		foreach ( $query->posts as $post ) {
			if ( LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post->ID ) ) {
				self::add_recurring_post_events( $events, $post, $post_type, $color );
			} else {
				self::add_one_time_post_event( $events, $post, $post_type, $color );
			}
		}
	}

	/**
	 * Where clicking this post on the calendar goes. Its own page by
	 * default; a site can send every post of a type somewhere else (e.g. a
	 * shared Workshops listing page) from Settings > Integrations, or in
	 * code with the 'lc_event_calendar_event_url' filter.
	 */
	private static function calendar_url( $post, $post_type ) {
		$permalink = get_permalink( $post );
		$url       = apply_filters( 'lc_event_calendar_event_url', $permalink, $post->ID, $post_type );

		return is_string( $url ) && '' !== $url ? $url : $permalink;
	}

	/**
	 * One-time post: a single start/end date pair, same as the old
	 * "Event" post type behaved.
	 */
	private static function add_one_time_post_event( array &$events, $post, $post_type, $color ) {
		$start_raw = get_post_meta( $post->ID, 'lc_event_start_date', true );
		$end_raw   = get_post_meta( $post->ID, 'lc_event_end_date', true );

		if ( ! $start_raw ) {
			return;
		}

		$events[] = array(
			'id'          => $post->ID,
			'postId'      => $post->ID,
			'title'       => self::clean_text( get_the_title( $post ) ),
			'start'       => str_replace( ' ', 'T', $start_raw ),
			'end'         => $end_raw ? str_replace( ' ', 'T', $end_raw ) : null,
			'url'         => self::calendar_url( $post, $post_type ),
			'editUrl'     => self::edit_url( $post->ID ),
			'type'        => $post_type,
			'color'       => $color,
			'description' => self::clean_text( get_post_meta( $post->ID, 'lc_event_short_description', true ) ),
			'image'       => get_the_post_thumbnail_url( $post->ID, 'medium' ) ?: null,
		);
	}

	/**
	 * Recurring post: picks one of three schedule sub-types.
	 */
	private static function add_recurring_post_events( array &$events, $post, $post_type, $color ) {
		$title       = self::clean_text( get_the_title( $post ) );
		$url         = self::calendar_url( $post, $post_type );
		$edit_url    = self::edit_url( $post->ID );
		$schedule    = get_post_meta( $post->ID, 'lc_schedule_type', true );
		$description = self::clean_text( get_post_meta( $post->ID, 'lc_workshop_short_description', true ) );
		$image       = get_the_post_thumbnail_url( $post->ID, 'medium' ) ?: null;

		if ( 'dates' === $schedule ) {
			self::add_specific_dates( $events, $post->ID, $post_type, $title, $url, $edit_url, $description, $image, $color );
			return;
		}

		if ( 'recurring_weekly' === $schedule ) {
			self::add_recurring_weekly( $events, $post->ID, $post_type, $title, $url, $edit_url, $description, $image, $color );
			return;
		}

		if ( 'recurring_monthly' === $schedule ) {
			self::add_recurring_monthly( $events, $post->ID, $post_type, $title, $url, $edit_url, $description, $image, $color );
			return;
		}
	}

	/**
	 * Specific dates: one calendar entry per session row. Sessions are
	 * stored as a plain array of ['start' => 'Y-m-d H:i:s', 'end' => ...]
	 * by the custom meta box (see class-meta-boxes.php) - no third-party
	 * repeater field involved.
	 */
	private static function add_specific_dates( array &$events, $post_id, $post_type, $title, $url, $edit_url, $description, $image, $color ) {
		$sessions = get_post_meta( $post_id, 'lc_workshop_sessions', true );

		if ( ! $sessions || ! is_array( $sessions ) ) {
			return;
		}

		foreach ( $sessions as $row ) {
			$start_raw = $row['start'] ?? null;
			$end_raw   = $row['end'] ?? null;

			if ( ! $start_raw ) {
				continue;
			}

			$events[] = array(
				'id'          => $post_id . '-' . md5( $start_raw ),
				'postId'      => $post_id,
				'title'       => $title,
				'start'       => str_replace( ' ', 'T', $start_raw ),
				'end'         => $end_raw ? str_replace( ' ', 'T', $end_raw ) : null,
				'url'         => $url,
				'editUrl'     => $edit_url,
				'type'        => $post_type,
				'color'       => $color,
				'description' => $description,
				'image'       => $image,
			);
		}
	}

	/**
	 * Repeats weekly: one recurring definition, FullCalendar expands it itself.
	 */
	private static function add_recurring_weekly( array &$events, $post_id, $post_type, $title, $url, $edit_url, $description, $image, $color ) {
		$days       = get_post_meta( $post_id, 'lc_recur_days', true );
		$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
		$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
		$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
		$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

		if ( ! $days || ! is_array( $days ) || ! $start_time ) {
			return;
		}

		// convert Monday=1..Sunday=7 into FullCalendar's Sunday=0..Saturday=6
		$fc_days = array_map(
			function ( $d ) {
				return (int) $d % 7;
			},
			$days
		);

		$events[] = array(
			'id'          => $post_id . '-weekly',
			'postId'      => $post_id,
			'title'       => $title,
			'daysOfWeek'  => $fc_days,
			'startTime'   => $start_time,
			'endTime'     => $end_time ?: null,
			'startRecur'  => $recur_from ? self::ymd_to_dashes( $recur_from ) : null,
			'endRecur'    => $recur_to ? self::ymd_to_dashes( $recur_to ) : null,
			'url'         => $url,
			'editUrl'     => $edit_url,
			'type'        => $post_type,
			'color'       => $color,
			'description' => $description,
			'image'       => $image,
		);
	}

	/**
	 * Repeats monthly: work out the actual matching dates ourselves, from
	 * three months in the past to twelve months ahead (or the recurrence's
	 * own from/to range if narrower).
	 */
	private static function add_recurring_monthly( array &$events, $post_id, $post_type, $title, $url, $edit_url, $description, $image, $color ) {
		$week_num   = get_post_meta( $post_id, 'lc_recur_month_week', true );
		$day_num    = get_post_meta( $post_id, 'lc_recur_month_day', true );
		$start_time = get_post_meta( $post_id, 'lc_recur_start_time', true );
		$end_time   = get_post_meta( $post_id, 'lc_recur_end_time', true );
		$recur_from = get_post_meta( $post_id, 'lc_recur_start_date', true );
		$recur_to   = get_post_meta( $post_id, 'lc_recur_end_date', true );

		if ( ! $week_num || ! $day_num || ! $start_time ) {
			return;
		}

		$day_names  = array( 1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday' );
		$week_names = array( 1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', -1 => 'last' );

		$today         = new DateTime( 'today' );
		$horizon_start = ( clone $today )->modify( '-3 months' );
		$horizon_end   = ( clone $today )->modify( '+12 months' );

		$window_start = $horizon_start;
		if ( $recur_from ) {
			$from_date = DateTime::createFromFormat( 'Ymd', $recur_from );
			if ( $from_date && $from_date > $window_start ) {
				$window_start = $from_date;
			}
		}

		$window_end = $horizon_end;
		if ( $recur_to ) {
			$to_date = DateTime::createFromFormat( 'Ymd', $recur_to );
			if ( $to_date && $to_date < $window_end ) {
				$window_end = $to_date;
			}
		}

		$week_label = $week_names[ (int) $week_num ] ?? null;
		$day_label  = $day_names[ (int) $day_num ] ?? null;

		if ( ! $week_label || ! $day_label ) {
			return;
		}

		$cursor = new DateTime( $window_start->format( 'Y-m-01' ) );

		while ( $cursor <= $window_end ) {
			$month_label = $cursor->format( 'F Y' );
			$occurrence  = strtotime( "{$week_label} {$day_label} of {$month_label}" );

			if ( false !== $occurrence ) {
				$occurrence_date = ( new DateTime() )->setTimestamp( $occurrence );

				if ( $occurrence_date >= $window_start && $occurrence_date <= $window_end ) {
					$start_dt = $occurrence_date->format( 'Y-m-d' ) . 'T' . $start_time;
					$end_dt   = $end_time ? $occurrence_date->format( 'Y-m-d' ) . 'T' . $end_time : null;

					$events[] = array(
						'id'          => $post_id . '-' . $occurrence_date->format( 'Ymd' ),
						'postId'      => $post_id,
						'title'       => $title,
						'start'       => $start_dt,
						'end'         => $end_dt,
						'url'         => $url,
						'editUrl'     => $edit_url,
						'type'        => $post_type,
						'color'       => $color,
						'description' => $description,
						'image'       => $image,
					);
				}
			}

			$cursor->modify( '+1 month' );
		}
	}

	private static function ymd_to_dashes( $ymd ) {
		$date = DateTime::createFromFormat( 'Ymd', $ymd );
		return $date ? $date->format( 'Y-m-d' ) : null;
	}
}

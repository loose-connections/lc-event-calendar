<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ticketing - phase 2: the public, front-end side of booking. A single
 * shortcode, [lc_ticket_booking], for a ticketed post's own page - visitors
 * pick a ticket type (and, for a recurring post, which of its own dates),
 * fill in whichever fields Settings > Booking Form is currently asking for
 * (see class-tickets.php's get_booking_form_settings()), and submit.
 *
 * Card payment (Stripe) isn't built yet - that's phase 3. Until it is:
 *   - A free (£0) ticket type books straight away, same as an admin
 *     booking, just made by the visitor themselves.
 *   - A paid ticket type only offers "Reserve now, pay later" - the
 *     booking is recorded with payment_status 'pending' so staff can see
 *     at a glance, in the Sold Tickets report, that money is still owed.
 *     The "Pay now with card" button is shown but disabled, with a note,
 *     so visitors aren't left wondering why there's no online payment yet.
 *
 * Every booking made here shares LC_Event_Calendar_Tickets::create_booking()
 * with the admin's own Add Booking form, so capacity checking, the event
 * date resolution and the ticket_code generation are identical either way -
 * this class only has to gather and validate what the visitor typed before
 * handing it over.
 */
class LC_Event_Calendar_Tickets_Frontend {

	const NONCE_ACTION = 'lc_event_calendar_frontend_booking';
	const NONCE_FIELD   = 'lc_event_calendar_frontend_booking_nonce';

	public static function init() {
		add_shortcode( 'lc_ticket_booking', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'init', array( __CLASS__, 'maybe_handle_booking' ) );
		add_action( 'init', array( __CLASS__, 'maybe_handle_stripe_return' ) );
	}

	public static function enqueue_assets() {
		wp_enqueue_style(
			'lc-event-calendar-tickets-frontend',
			LC_EVENT_CALENDAR_URL . 'assets/css/tickets-frontend.css',
			array(),
			LC_EVENT_CALENDAR_VERSION
		);

		wp_enqueue_script(
			'lc-event-calendar-tickets-frontend',
			LC_EVENT_CALENDAR_URL . 'assets/js/tickets-frontend.js',
			array(),
			LC_EVENT_CALENDAR_VERSION,
			true
		);
	}

	/**
	 * [lc_ticket_booking post_id="123"] - defaults to the current post.
	 * Renders nothing at all for a post that doesn't sell tickets (or has
	 * no active ticket types), rather than an empty box or an error, so it
	 * can safely be left in a template used by every post of a type.
	 */
	public static function render_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'post_id' => get_the_ID() ), $atts );
		$post_id = (int) $atts['post_id'];

		if ( ! $post_id || ! LC_Event_Calendar_Tickets::tickets_enabled( $post_id ) ) {
			return '';
		}

		$ticket_types = LC_Event_Calendar_Tickets::get_ticket_types( $post_id, true );

		if ( empty( $ticket_types ) ) {
			return '';
		}

		$is_recurring = LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id );

		$dates = array();
		if ( $is_recurring ) {
			foreach ( LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, 30 ) as $session ) {
				if ( empty( $session['start'] ) ) {
					continue;
				}
				$dates[] = array(
					'value' => $session['start']->format( 'Y-m-d' ),
					'label' => $session['start']->format( LC_Event_Calendar_Customizer::date_format() . ', ' . LC_Event_Calendar_Customizer::time_format() ),
				);
			}
		}

		$settings     = LC_Event_Calendar_Tickets::get_booking_form_settings();
		$payment_mode = LC_Event_Calendar_Tickets::get_payment_mode( $post_id );

		ob_start();
		self::render_notice( $post_id );
		?>
		<form method="post" class="lc-ticket-booking-form" id="lc-ticket-booking-form-<?php echo esc_attr( $post_id ); ?>">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
			<input type="hidden" name="lc_event_calendar_frontend_booking" value="1" />
			<input type="hidden" name="lc_booking_post_id" value="<?php echo esc_attr( $post_id ); ?>" />

			<p class="lc-ticket-field">
				<label for="lc-tb-ticket-type-<?php echo esc_attr( $post_id ); ?>"><?php esc_html_e( 'Ticket Type', 'lc-event-calendar' ); ?></label>
				<select id="lc-tb-ticket-type-<?php echo esc_attr( $post_id ); ?>" name="lc_booking_ticket_type_id" class="lc-tb-ticket-type" required>
					<?php foreach ( $ticket_types as $ticket_type ) : ?>
						<?php $remaining = LC_Event_Calendar_Tickets::remaining_capacity( $ticket_type ); ?>
						<?php if ( null !== $remaining && $remaining < 1 ) : ?>
							<option value="<?php echo esc_attr( $ticket_type['id'] ); ?>" data-price="<?php echo esc_attr( $ticket_type['price'] ); ?>" disabled><?php echo esc_html( $ticket_type['name'] . ' - ' . __( 'Sold out', 'lc-event-calendar' ) ); ?></option>
						<?php else : ?>
							<option value="<?php echo esc_attr( $ticket_type['id'] ); ?>" data-price="<?php echo esc_attr( $ticket_type['price'] ); ?>">
								<?php echo esc_html( self::ticket_type_label( $ticket_type ) ); ?>
							</option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</p>

			<?php if ( $is_recurring ) : ?>
				<p class="lc-ticket-field">
					<label for="lc-tb-date-<?php echo esc_attr( $post_id ); ?>"><?php esc_html_e( 'Date', 'lc-event-calendar' ); ?></label>
					<select id="lc-tb-date-<?php echo esc_attr( $post_id ); ?>" name="lc_booking_event_date" required>
						<option value=""><?php esc_html_e( '- Select -', 'lc-event-calendar' ); ?></option>
						<?php foreach ( $dates as $date ) : ?>
							<option value="<?php echo esc_attr( $date['value'] ); ?>"><?php echo esc_html( $date['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>

			<p class="lc-ticket-field">
				<label for="lc-tb-name-<?php echo esc_attr( $post_id ); ?>"><?php esc_html_e( 'Name', 'lc-event-calendar' ); ?></label>
				<input type="text" id="lc-tb-name-<?php echo esc_attr( $post_id ); ?>" name="lc_attendee_name" required />
			</p>
			<p class="lc-ticket-field">
				<label for="lc-tb-email-<?php echo esc_attr( $post_id ); ?>"><?php esc_html_e( 'Email', 'lc-event-calendar' ); ?></label>
				<input type="email" id="lc-tb-email-<?php echo esc_attr( $post_id ); ?>" name="lc_attendee_email" required />
			</p>

			<?php foreach ( LC_Event_Calendar_Tickets::OPTIONAL_FIELDS as $field_key ) : ?>
				<?php if ( 'off' === $settings['fields'][ $field_key ] ) : continue; endif; ?>
				<?php self::render_builtin_field( $post_id, $field_key, 'required' === $settings['fields'][ $field_key ] ); ?>
			<?php endforeach; ?>

			<?php foreach ( $settings['custom'] as $custom_field ) : ?>
				<?php self::render_custom_field( $post_id, $custom_field ); ?>
			<?php endforeach; ?>

			<div class="lc-ticket-booking-actions">
				<?php if ( LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE === $payment_mode ) : ?>
					<button type="submit" name="lc_booking_action" value="book" class="lc-ticket-booking-submit"><?php esc_html_e( 'Book Now - Free', 'lc-event-calendar' ); ?></button>
				<?php elseif ( LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE === $payment_mode ) : ?>
					<?php if ( LC_Event_Calendar_Tickets::stripe_configured() ) : ?>
						<button type="submit" name="lc_booking_action" value="pay" class="lc-ticket-booking-submit"><?php esc_html_e( 'Pay Now with Card', 'lc-event-calendar' ); ?></button>
						<p class="lc-ticket-booking-note"><?php esc_html_e( 'You\'ll be taken to a secure Stripe payment page to finish booking.', 'lc-event-calendar' ); ?></p>
					<?php else : ?>
						<button type="button" class="lc-ticket-booking-submit lc-ticket-booking-submit--disabled" disabled title="<?php esc_attr_e( 'Online card payment isn\'t set up on this site yet.', 'lc-event-calendar' ); ?>"><?php esc_html_e( 'Pay Now with Card', 'lc-event-calendar' ); ?></button>
						<p class="lc-ticket-booking-note"><?php esc_html_e( 'Card payment isn\'t available on this site yet.', 'lc-event-calendar' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<button type="submit" name="lc_booking_action" value="reserve" class="lc-ticket-booking-submit"><?php esc_html_e( 'Reserve Now - Pay Later', 'lc-event-calendar' ); ?></button>
				<?php endif; ?>
			</div>
		</form>
		<?php
		return ob_get_clean();
	}

	private static function ticket_type_label( array $ticket_type ) {
		$remaining = LC_Event_Calendar_Tickets::remaining_capacity( $ticket_type );
		$price     = ( (float) $ticket_type['price'] > 0 ) ? '£' . number_format( (float) $ticket_type['price'], 2 ) : __( 'Free', 'lc-event-calendar' );
		$label     = $ticket_type['name'] . ' (' . $price . ')';

		if ( null !== $remaining ) {
			/* translators: %d: number of places left */
			$label .= ' - ' . sprintf( __( '%d left', 'lc-event-calendar' ), $remaining );
		}

		return $label;
	}

	private static function render_builtin_field( $post_id, $field_key, $required ) {
		$id = 'lc-tb-' . $field_key . '-' . $post_id;

		$labels = array(
			'phone'   => __( 'Phone', 'lc-event-calendar' ),
			'dob'     => __( 'Date of Birth', 'lc-event-calendar' ),
			'address' => __( 'Address', 'lc-event-calendar' ),
		);

		$label = $labels[ $field_key ] ?? ucfirst( $field_key );
		?>
		<p class="lc-ticket-field">
			<label for="<?php echo esc_attr( $id ); ?>">
				<?php echo esc_html( $label ); ?>
				<?php if ( ! $required ) : ?>
					<span class="lc-ticket-field-optional"><?php esc_html_e( '(optional)', 'lc-event-calendar' ); ?></span>
				<?php endif; ?>
			</label>
			<?php if ( 'address' === $field_key ) : ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="lc_attendee_address" rows="3" <?php echo $required ? 'required' : ''; ?>></textarea>
			<?php elseif ( 'dob' === $field_key ) : ?>
				<input type="date" id="<?php echo esc_attr( $id ); ?>" name="lc_attendee_dob" <?php echo $required ? 'required' : ''; ?> />
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="lc_attendee_phone" <?php echo $required ? 'required' : ''; ?> />
			<?php endif; ?>
		</p>
		<?php
	}

	private static function render_custom_field( $post_id, array $field ) {
		$id   = 'lc-tb-cf-' . $field['key'] . '-' . $post_id;
		$name = 'lc_cf_' . $field['key'];
		?>
		<p class="lc-ticket-field">
			<?php if ( 'checkbox' !== $field['type'] ) : ?>
				<label for="<?php echo esc_attr( $id ); ?>">
					<?php echo esc_html( $field['label'] ); ?>
					<?php if ( empty( $field['required'] ) ) : ?>
						<span class="lc-ticket-field-optional"><?php esc_html_e( '(optional)', 'lc-event-calendar' ); ?></span>
					<?php endif; ?>
				</label>
			<?php endif; ?>

			<?php if ( 'textarea' === $field['type'] ) : ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?>></textarea>
			<?php elseif ( 'select' === $field['type'] ) : ?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?>>
					<option value=""><?php esc_html_e( '- Select -', 'lc-event-calendar' ); ?></option>
					<?php foreach ( array_map( 'trim', explode( ',', (string) $field['options'] ) ) as $option ) : ?>
						<?php if ( '' === $option ) : continue; endif; ?>
						<option value="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $option ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( 'checkbox' === $field['type'] ) : ?>
				<label class="lc-ticket-checkbox-label">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?> />
					<?php echo esc_html( $field['label'] ); ?>
				</label>
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?> />
			<?php endif; ?>
		</p>
		<?php
	}

	private static function render_notice( $post_id ) {
		if ( empty( $_GET['lc_booking_status'] ) || (int) ( $_GET['lc_booking_post_id'] ?? 0 ) !== $post_id ) {
			return;
		}

		$status = sanitize_text_field( wp_unslash( $_GET['lc_booking_status'] ) );

		if ( 'success' === $status ) {
			echo '<p class="lc-ticket-booking-notice lc-ticket-booking-notice--success">' . esc_html__( 'Thanks - your booking is confirmed.', 'lc-event-calendar' ) . '</p>';
			return;
		}

		$reason = isset( $_GET['lc_booking_reason'] ) ? sanitize_text_field( wp_unslash( $_GET['lc_booking_reason'] ) ) : '';

		$messages = array(
			'missing_fields'   => __( 'Please fill in all the required fields.', 'lc-event-calendar' ),
			'lc_event_calendar_unknown_ticket_type' => __( 'That ticket type is no longer available.', 'lc-event-calendar' ),
			'lc_event_calendar_ticket_type_full'    => __( 'Sorry, that ticket type has just sold out.', 'lc-event-calendar' ),
			'lc_event_calendar_missing_attendee_name' => __( 'Please enter your name.', 'lc-event-calendar' ),
			'lc_event_calendar_missing_event_date'    => __( 'Please choose which date you\'re booking for.', 'lc-event-calendar' ),
			'lc_event_calendar_payment_cancelled'      => __( 'Payment was cancelled - your place is reserved, but not yet paid for. You can try paying again any time.', 'lc-event-calendar' ),
			'lc_event_calendar_payment_not_confirmed'  => __( 'We couldn\'t confirm that payment went through. Your place is still reserved - please try again, or get in touch.', 'lc-event-calendar' ),
			'lc_event_calendar_stripe_error'           => __( 'Sorry, card payment couldn\'t be started. Your place is reserved - please try again, or get in touch.', 'lc-event-calendar' ),
		);

		$message = $messages[ $reason ] ?? __( 'Sorry, that booking couldn\'t be completed. Please try again.', 'lc-event-calendar' );

		echo '<p class="lc-ticket-booking-notice lc-ticket-booking-notice--error">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Handles the form above's submission. Hooked on 'init' (not
	 * 'admin_init', since this runs on the front end) so the redirect can
	 * happen before any output has started.
	 */
	public static function maybe_handle_booking() {
		if ( empty( $_POST['lc_event_calendar_frontend_booking'] ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( wp_unslash( $_POST[ self::NONCE_FIELD ] ), self::NONCE_ACTION ) ) {
			return;
		}

		$post_id = (int) ( $_POST['lc_booking_post_id'] ?? 0 );
		$redirect_base = $post_id ? get_permalink( $post_id ) : home_url( '/' );

		if ( ! $post_id || ! LC_Event_Calendar_Tickets::tickets_enabled( $post_id ) ) {
			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'lc_event_calendar_unknown_ticket_type' ) );
			exit;
		}

		$ticket_type_id = (int) ( $_POST['lc_booking_ticket_type_id'] ?? 0 );
		$ticket_type    = $ticket_type_id ? LC_Event_Calendar_Tickets::get_ticket_type( $ticket_type_id ) : null;

		$settings = LC_Event_Calendar_Tickets::get_booking_form_settings();

		$attendee = array(
			'name'    => wp_unslash( $_POST['lc_attendee_name'] ?? '' ),
			'email'   => wp_unslash( $_POST['lc_attendee_email'] ?? '' ),
			'phone'   => wp_unslash( $_POST['lc_attendee_phone'] ?? '' ),
			'dob'     => wp_unslash( $_POST['lc_attendee_dob'] ?? '' ),
			'address' => wp_unslash( $_POST['lc_attendee_address'] ?? '' ),
		);

		if ( '' === trim( (string) $attendee['name'] ) || ! is_email( $attendee['email'] ) ) {
			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'missing_fields' ) );
			exit;
		}

		foreach ( LC_Event_Calendar_Tickets::OPTIONAL_FIELDS as $field_key ) {
			if ( 'required' === $settings['fields'][ $field_key ] && '' === trim( (string) $attendee[ $field_key ] ) ) {
				wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'missing_fields' ) );
				exit;
			}
		}

		$custom_fields = array();
		foreach ( $settings['custom'] as $field ) {
			$raw = wp_unslash( $_POST[ 'lc_cf_' . $field['key'] ] ?? '' );

			if ( ! empty( $field['required'] ) && '' === trim( (string) $raw ) ) {
				wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'missing_fields' ) );
				exit;
			}

			$custom_fields[ $field['key'] ] = $raw;
		}

		$event_date = sanitize_text_field( wp_unslash( $_POST['lc_booking_event_date'] ?? '' ) );

		// Since 2.2.9.9, this is the event's own Payment mode (Free/Pay
		// Later/Online Payment - set on its Payment tab), not whether the
		// chosen ticket type happens to be priced.
		$payment_mode   = LC_Event_Calendar_Tickets::get_payment_mode( $post_id );
		$payment_status = ( LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE === $payment_mode ) ? 'paid' : 'pending';

		$result = LC_Event_Calendar_Tickets::create_booking( $post_id, $ticket_type_id, $attendee, 'public', null, $event_date, $payment_status, $custom_fields );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, $result->get_error_code() ) );
			exit;
		}

		// Only a Free booking is created already Paid here - Pay Later and
		// Online Payment are both 'pending' at this point (Online only
		// becomes Paid once Stripe actually confirms it - see
		// maybe_handle_stripe_return() below, which sends Payment
		// Confirmation itself once that happens).
		if ( 'paid' === $payment_status ) {
			LC_Event_Calendar_Mailer::send_booking_confirmation( $result );
			LC_Event_Calendar_Mailer::send_payment_confirmation( $result );
		}

		// The "Pay Now with Card" submit (only ever shown once Stripe is
		// configured - see render_shortcode()) sends the visitor straight to
		// Stripe's own hosted checkout instead of the usual success message.
		// The booking above is already recorded (as 'pending'), so a
		// visitor who abandons Stripe's page keeps their place, just unpaid -
		// maybe_handle_stripe_return() is what marks it paid once Stripe
		// confirms the payment actually went through.
		$action = sanitize_text_field( wp_unslash( $_POST['lc_booking_action'] ?? '' ) );

		if ( 'pay' === $action && LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE === $payment_mode && LC_Event_Calendar_Tickets::stripe_configured() ) {
			$anchor      = '#lc-ticket-booking-form-' . $post_id;
			$success_url = add_query_arg( array( 'lc_stripe' => 'success', 'booking' => $result, 'session_id' => '{CHECKOUT_SESSION_ID}' ), $redirect_base ) . $anchor;
			$cancel_url  = add_query_arg( array( 'lc_stripe' => 'cancel', 'booking' => $result ), $redirect_base ) . $anchor;

			$session = LC_Event_Calendar_Tickets::create_stripe_checkout_session( $result, $success_url, $cancel_url );

			if ( ! is_wp_error( $session ) ) {
				wp_redirect( $session['url'] ); // phpcs:ignore -- deliberate off-site redirect to Stripe's own checkout page.
				exit;
			}

			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'lc_event_calendar_stripe_error' ) );
			exit;
		}

		wp_safe_redirect( self::status_url( $redirect_base, 'success', $post_id ) );
		exit;
	}

	/**
	 * Handles the visitor's return from Stripe's own checkout page -
	 * "lc_stripe=success" (with the real session id Stripe substituted in
	 * place of the "{CHECKOUT_SESSION_ID}" placeholder above) or
	 * "lc_stripe=cancel". A booking is never marked paid from the redirect's
	 * query string alone - success re-fetches the session straight from
	 * Stripe's own API (retrieve_stripe_checkout_session()) and only marks
	 * it paid if Stripe itself says 'payment_status' is 'paid'.
	 */
	public static function maybe_handle_stripe_return() {
		if ( empty( $_GET['lc_stripe'] ) ) {
			return;
		}

		$status     = sanitize_text_field( wp_unslash( $_GET['lc_stripe'] ) );
		$booking_id = isset( $_GET['booking'] ) ? (int) $_GET['booking'] : 0;

		if ( ! $booking_id ) {
			return;
		}

		$booking = LC_Event_Calendar_Tickets::get_booking( $booking_id );

		if ( ! $booking ) {
			return;
		}

		$post_id       = (int) $booking['post_id'];
		$redirect_base = get_permalink( $post_id );

		if ( 'success' === $status && ! empty( $_GET['session_id'] ) ) {
			$session_id = sanitize_text_field( wp_unslash( $_GET['session_id'] ) );
			$session    = LC_Event_Calendar_Tickets::retrieve_stripe_checkout_session( $session_id );

			if ( ! is_wp_error( $session ) && 'paid' === ( $session['payment_status'] ?? '' ) ) {
				LC_Event_Calendar_Tickets::update_payment_status( $booking_id, 'paid' );
				LC_Event_Calendar_Mailer::send_payment_confirmation( $booking_id );
				wp_safe_redirect( self::status_url( $redirect_base, 'success', $post_id ) );
				exit;
			}

			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'lc_event_calendar_payment_not_confirmed' ) );
			exit;
		}

		if ( 'cancel' === $status ) {
			wp_safe_redirect( self::status_url( $redirect_base, 'error', $post_id, 'lc_event_calendar_payment_cancelled' ) );
			exit;
		}
	}

	private static function status_url( $base_url, $status, $post_id, $reason = '' ) {
		$args = array(
			'lc_booking_status'  => $status,
			'lc_booking_post_id' => $post_id,
		);

		if ( $reason ) {
			$args['lc_booking_reason'] = $reason;
		}

		return add_query_arg( $args, $base_url ) . '#lc-ticket-booking-form-' . $post_id;
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email, since 2.3.1 - two separate concerns:
 *
 *   1. Delivery (Settings > Email) - a Type select decides how wp_mail()
 *      actually sends: Default (the server's own local mail() function,
 *      unchanged), SMTP (hooking phpmailer_init and setting properties
 *      directly on the same PHPMailer instance WordPress core already
 *      bundles), or, since 2.3.2, a direct API call to a transactional
 *      email provider (SendGrid, Mailgun, Brevo, Postmark, SMTP2Go) via
 *      wp_remote_post() - no bundled SDK for any of them, the same
 *      "talk to the REST API directly" approach class-updater.php uses
 *      for GitHub and class-tickets.php uses for Stripe. The API path
 *      hooks core's pre_wp_mail filter (WP 5.7+) to short-circuit
 *      wp_mail() entirely, bypassing PHPMailer/SMTP altogether, since an
 *      HTTP API call isn't an SMTP connection at all.
 *
 *   2. Three editable templates (Settings > Email, each its own
 *      collapsible section since 2.3.3) - Payment Request (sent when
 *      staff choose "Send a payment request" on Add Booking, or click
 *      "Send again" on Sold Tickets; {payment_block} is filled in with a
 *      real Stripe Checkout link for an Online Payment event, or this
 *      site's bank transfer details for a Pay Later event, so staff
 *      never has to write two different emails), Booking Confirmation
 *      (sent the moment a booking is created already fully paid), and
 *      Payment Confirmation (sent any time a booking's payment_status
 *      becomes 'paid'). All three are WYSIWYG (wp_editor()) since 2.3.3,
 *      so every email this plugin sends is HTML - see send_html_email().
 */
class LC_Event_Calendar_Mailer {

	const TEST_EMAIL_ACTION = 'lc_event_calendar_send_test_email';

	/** Types handled via a direct provider API call rather than SMTP/PHPMailer. */
	const API_TYPES = array( 'sendgrid', 'mailgun', 'brevo', 'postmark', 'smtp2go' );

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_smtp' ) );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'maybe_send_via_api' ), 10, 2 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'filter_from_email' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ) );
	}

	// ------------------------------------------------------------------
	// Shared From identity - applied to every email that goes through
	// wp_mail() normally (Default and SMTP), so staff can set a From
	// Name/Email without necessarily turning SMTP on. The API-provider
	// path never reaches these filters (pre_wp_mail short-circuits
	// before they'd fire) - each send_via_*() method below sets the
	// sender directly from the same settings instead.
	// ------------------------------------------------------------------

	public static function filter_from_email( $email ) {
		$settings = LC_Event_Calendar_Tickets::get_email_settings();
		return '' !== $settings['from_email'] ? $settings['from_email'] : $email;
	}

	public static function filter_from_name( $name ) {
		$settings = LC_Event_Calendar_Tickets::get_email_settings();
		return '' !== $settings['from_name'] ? $settings['from_name'] : $name;
	}

	// ------------------------------------------------------------------
	// SMTP
	// ------------------------------------------------------------------

	public static function configure_smtp( $phpmailer ) {
		$settings = LC_Event_Calendar_Tickets::get_email_settings();

		if ( 'smtp' !== $settings['type'] || '' === $settings['host'] ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host = $settings['host'];
		$phpmailer->Port = $settings['port'];

		if ( 'none' === $settings['encryption'] ) {
			$phpmailer->SMTPSecure  = '';
			$phpmailer->SMTPAutoTLS = false;
		} else {
			$phpmailer->SMTPSecure = $settings['encryption']; // 'ssl' or 'tls'.
		}

		if ( '' !== $settings['username'] ) {
			$phpmailer->SMTPAuth   = true;
			$phpmailer->Username   = $settings['username'];
			$phpmailer->Password   = $settings['password'];
		}
	}

	// ------------------------------------------------------------------
	// API-based providers (since 2.3.2)
	// ------------------------------------------------------------------

	/**
	 * Hooked to core's pre_wp_mail filter. Returning anything other than
	 * null short-circuits wp_mail() with that as its own return value, so
	 * this only touches anything when an API provider is the configured
	 * Type - Default/SMTP pass straight through untouched (returning the
	 * $return it was given, still null at that point) and wp_mail()
	 * carries on exactly as it always has.
	 */
	public static function maybe_send_via_api( $return, $atts ) {
		$settings = LC_Event_Calendar_Tickets::get_email_settings();

		if ( ! in_array( $settings['type'], self::API_TYPES, true ) ) {
			return $return;
		}

		$to      = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : (string) $atts['to'];
		$subject = (string) $atts['subject'];
		$message = (string) $atts['message'];
		$is_html = self::headers_are_html( $atts['headers'] ?? '' );

		$from_name  = '' !== $settings['from_name'] ? $settings['from_name'] : get_bloginfo( 'name' );
		$from_email = '' !== $settings['from_email'] ? $settings['from_email'] : get_option( 'admin_email' );

		switch ( $settings['type'] ) {
			case 'sendgrid':
				$sent = self::send_via_sendgrid( $settings, $to, $subject, $message, $from_name, $from_email, $is_html );
				break;
			case 'mailgun':
				$sent = self::send_via_mailgun( $settings, $to, $subject, $message, $from_name, $from_email, $is_html );
				break;
			case 'brevo':
				$sent = self::send_via_brevo( $settings, $to, $subject, $message, $from_name, $from_email, $is_html );
				break;
			case 'postmark':
				$sent = self::send_via_postmark( $settings, $to, $subject, $message, $from_name, $from_email, $is_html );
				break;
			case 'smtp2go':
				$sent = self::send_via_smtp2go( $settings, $to, $subject, $message, $from_name, $from_email, $is_html );
				break;
			default:
				$sent = false;
		}

		return (bool) $sent;
	}

	/**
	 * True if the wp_mail() $headers passed through (array or raw string)
	 * declare Content-Type: text/html - this plugin's own three templates
	 * always do now (see send_html_email()), a plain wp_mail() call
	 * elsewhere on the site (or the Send Test Email button) doesn't, so
	 * each provider below is told which field/content-type to use rather
	 * than assuming.
	 */
	private static function headers_are_html( $headers ) {
		$headers_string = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		return false !== stripos( $headers_string, 'text/html' );
	}

	private static function send_via_sendgrid( array $settings, $to, $subject, $message, $from_name, $from_email, $is_html ) {
		if ( '' === $settings['sendgrid_api_key'] ) {
			return false;
		}

		$response = wp_remote_post(
			'https://api.sendgrid.com/v3/mail/send',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $settings['sendgrid_api_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'personalizations' => array( array( 'to' => array( array( 'email' => $to ) ) ) ),
						'from'             => array(
							'email' => $from_email,
							'name'  => $from_name,
						),
						'subject'          => $subject,
						'content'          => array( array( 'type' => $is_html ? 'text/html' : 'text/plain', 'value' => $message ) ),
					)
				),
				'timeout' => 15,
			)
		);

		return self::response_ok( $response, array( 200, 201, 202 ) );
	}

	private static function send_via_mailgun( array $settings, $to, $subject, $message, $from_name, $from_email, $is_html ) {
		if ( '' === $settings['mailgun_api_key'] || '' === $settings['mailgun_domain'] ) {
			return false;
		}

		$base = 'eu' === $settings['mailgun_region'] ? 'https://api.eu.mailgun.net/v3/' : 'https://api.mailgun.net/v3/';

		$body = array(
			'from'    => $from_name . ' <' . $from_email . '>',
			'to'      => $to,
			'subject' => $subject,
		);
		$body[ $is_html ? 'html' : 'text' ] = $message;

		$response = wp_remote_post(
			$base . rawurlencode( $settings['mailgun_domain'] ) . '/messages',
			array(
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( 'api:' . $settings['mailgun_api_key'] ),
				),
				'body'    => $body,
				'timeout' => 15,
			)
		);

		return self::response_ok( $response, array( 200 ) );
	}

	private static function send_via_brevo( array $settings, $to, $subject, $message, $from_name, $from_email, $is_html ) {
		if ( '' === $settings['brevo_api_key'] ) {
			return false;
		}

		$payload = array(
			'sender'  => array(
				'name'  => $from_name,
				'email' => $from_email,
			),
			'to'      => array( array( 'email' => $to ) ),
			'subject' => $subject,
		);
		$payload[ $is_html ? 'htmlContent' : 'textContent' ] = $message;

		$response = wp_remote_post(
			'https://api.brevo.com/v3/smtp/email',
			array(
				'headers' => array(
					'api-key'      => $settings['brevo_api_key'],
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			)
		);

		return self::response_ok( $response, array( 200, 201 ) );
	}

	private static function send_via_postmark( array $settings, $to, $subject, $message, $from_name, $from_email, $is_html ) {
		if ( '' === $settings['postmark_api_key'] ) {
			return false;
		}

		$payload = array(
			'From'    => $from_name . ' <' . $from_email . '>',
			'To'      => $to,
			'Subject' => $subject,
		);
		$payload[ $is_html ? 'HtmlBody' : 'TextBody' ] = $message;

		$response = wp_remote_post(
			'https://api.postmarkapp.com/email',
			array(
				'headers' => array(
					'X-Postmark-Server-Token' => $settings['postmark_api_key'],
					'Content-Type'            => 'application/json',
					'Accept'                  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			)
		);

		return self::response_ok( $response, array( 200 ) );
	}

	private static function send_via_smtp2go( array $settings, $to, $subject, $message, $from_name, $from_email, $is_html ) {
		if ( '' === $settings['smtp2go_api_key'] ) {
			return false;
		}

		$payload = array(
			'api_key' => $settings['smtp2go_api_key'],
			'to'      => array( $to ),
			'sender'  => $from_name . ' <' . $from_email . '>',
			'subject' => $subject,
		);
		$payload[ $is_html ? 'html_body' : 'text_body' ] = $message;

		$response = wp_remote_post(
			'https://api.smtp2go.com/v3/email/send',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			)
		);

		return self::response_ok( $response, array( 200 ) );
	}

	/** True only if the HTTP request itself succeeded and came back with one of the given status codes. */
	private static function response_ok( $response, array $ok_codes ) {
		if ( is_wp_error( $response ) ) {
			return false;
		}

		return in_array( (int) wp_remote_retrieve_response_code( $response ), $ok_codes, true );
	}

	/**
	 * Settings > Email's "Send Test Email" button - a plain wp_mail() to
	 * whoever is logged in, through whichever Type is currently
	 * configured (Default, SMTP, or an API provider), so staff can
	 * confirm it actually works before relying on it for real
	 * payment-request emails.
	 */
	public static function send_test_email( $to ) {
		$subject = __( 'LC Event Calendar - test email', 'lc-event-calendar' );
		$body    = __( 'If you\'re reading this, email sending is working correctly on this site.', 'lc-event-calendar' );

		$sent = wp_mail( $to, $subject, $body );

		return $sent ? true : new WP_Error( 'lc_event_calendar_email_failed', __( 'The test email could not be sent - double check your SMTP details.', 'lc-event-calendar' ) );
	}

	// ------------------------------------------------------------------
	// Shared merge tags and HTML sending - every {tag} available across
	// all three templates except {payment_block}, which only makes sense
	// on the payment-request email (see send_payment_request() below).
	// ------------------------------------------------------------------

	private static function build_merge_tags( array $booking, $post_id ) {
		$address      = get_post_meta( $post_id, 'lc_event_location_address', true );
		$meeting_link = get_post_meta( $post_id, 'lc_event_location_meeting_link', true );

		return array(
			'{event_name}'     => esc_html( get_the_title( $post_id ) ),
			'{event_date}'     => ! empty( $booking['event_date'] ) ? esc_html( date_i18n( LC_Event_Calendar_Customizer::date_format(), strtotime( $booking['event_date'] ) ) ) : '',
			'{ticket_type}'    => esc_html( $booking['ticket_type_name'] ?? '' ),
			'{amount}'         => '£' . number_format( (float) $booking['total'], 2 ),
			'{customer_name}'  => esc_html( trim( ( $booking['buyer_name'] ?? '' ) . ' ' . ( $booking['attendee_surname'] ?? '' ) ) ),
			'{first_name}'     => esc_html( $booking['attendee_name'] ?? ( $booking['buyer_name'] ?? '' ) ),
			'{last_name}'      => esc_html( $booking['attendee_surname'] ?? '' ),
			'{email}'          => esc_html( $booking['buyer_email'] ?? '' ),
			'{phone}'          => esc_html( $booking['buyer_phone'] ?? '' ),
			'{venue_name}'     => esc_html( get_post_meta( $post_id, 'lc_event_location_venue', true ) ),
			'{venue_address}'  => $address ? nl2br( esc_html( $address ) ) : '',
			'{meeting_link}'   => $meeting_link ? '<a href="' . esc_url( $meeting_link ) . '">' . esc_html( $meeting_link ) . '</a>' : '',
			'{organizer_name}' => esc_html( get_post_meta( $post_id, 'lc_event_organizer_name', true ) ),
			'{ticket_code}'    => esc_html( $booking['ticket_code'] ?? '' ),
			'{site_name}'      => esc_html( get_bloginfo( 'name' ) ),
		);
	}

	/** Every email this plugin sends is HTML, since all three templates are edited as WYSIWYG (since 2.3.3) - this is what tells both the normal wp_mail()/PHPMailer path and, via headers_are_html() above, each API provider to treat the body that way rather than as plain text. */
	private static function send_html_email( $to, $subject, $body ) {
		return wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	// ------------------------------------------------------------------
	// Payment request email
	// ------------------------------------------------------------------

	/**
	 * Sends (or re-sends) the payment-request email for one booking.
	 * Builds a fresh Stripe Checkout link every time it's called, rather
	 * than reusing an old one - Stripe's own sessions expire (24 hours by
	 * default), so "Send again" always needs a new one anyway. Returns
	 * true, or a WP_Error (no email on the booking, Stripe failed to
	 * return a link, or wp_mail() itself failed).
	 */
	public static function send_payment_request( $booking_id ) {
		$booking = LC_Event_Calendar_Tickets::get_booking( $booking_id );

		if ( ! $booking ) {
			return new WP_Error( 'lc_event_calendar_unknown_booking', __( 'That booking no longer exists.', 'lc-event-calendar' ) );
		}

		if ( empty( $booking['buyer_email'] ) || ! is_email( $booking['buyer_email'] ) ) {
			return new WP_Error( 'lc_event_calendar_no_email', __( 'This booking has no email address to send a payment request to.', 'lc-event-calendar' ) );
		}

		$post_id       = (int) $booking['post_id'];
		$payment_mode  = LC_Event_Calendar_Tickets::get_payment_mode( $post_id );
		$bank_settings = LC_Event_Calendar_Tickets::get_payment_request_settings();
		$template      = LC_Event_Calendar_Tickets::get_email_templates()['payment_request'];

		if ( LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE === $payment_mode && LC_Event_Calendar_Tickets::stripe_configured() ) {
			$payment_block = self::stripe_payment_block( $booking_id, $post_id );

			if ( is_wp_error( $payment_block ) ) {
				return $payment_block;
			}
		} else {
			$payment_block = self::bank_transfer_block( $bank_settings );
		}

		$replacements                    = self::build_merge_tags( $booking, $post_id );
		$replacements['{payment_block}'] = $payment_block;

		$subject = strtr( $template['subject'], $replacements );
		$body    = strtr( $template['body'], $replacements );

		$sent = self::send_html_email( $booking['buyer_email'], $subject, $body );

		return $sent ? true : new WP_Error( 'lc_event_calendar_email_failed', __( 'The payment request email could not be sent - check the Settings > Email details.', 'lc-event-calendar' ) );
	}

	private static function stripe_payment_block( $booking_id, $post_id ) {
		$permalink = get_permalink( $post_id );

		$success_url = add_query_arg(
			array(
				'lc_stripe'  => 'success',
				'booking'    => $booking_id,
				'session_id' => '{CHECKOUT_SESSION_ID}',
			),
			$permalink
		);
		$cancel_url = add_query_arg(
			array(
				'lc_stripe' => 'cancel',
				'booking'   => $booking_id,
			),
			$permalink
		);

		$session = LC_Event_Calendar_Tickets::create_stripe_checkout_session( $booking_id, $success_url, $cancel_url );

		if ( is_wp_error( $session ) ) {
			return $session;
		}

		return '<a href="' . esc_url( $session['url'] ) . '">' . esc_html__( 'Pay online now', 'lc-event-calendar' ) . '</a>';
	}

	private static function bank_transfer_block( array $settings ) {
		$lines = array();

		if ( '' !== $settings['bank_account_name'] ) {
			$lines[] = esc_html__( 'Account name: ', 'lc-event-calendar' ) . esc_html( $settings['bank_account_name'] );
		}
		if ( '' !== $settings['bank_sort_code'] ) {
			$lines[] = esc_html__( 'Sort code: ', 'lc-event-calendar' ) . esc_html( $settings['bank_sort_code'] );
		}
		if ( '' !== $settings['bank_account_number'] ) {
			$lines[] = esc_html__( 'Account number: ', 'lc-event-calendar' ) . esc_html( $settings['bank_account_number'] );
		}
		if ( '' !== $settings['bank_reference_note'] ) {
			$lines[] = esc_html( $settings['bank_reference_note'] );
		}

		return $lines ? implode( '<br>', $lines ) : esc_html__( 'Please get in touch to arrange payment.', 'lc-event-calendar' );
	}

	// ------------------------------------------------------------------
	// Booking Confirmation and Payment Confirmation emails (since 2.3.3)
	// ------------------------------------------------------------------

	/**
	 * Sent the moment a booking is created already fully paid (a Free
	 * booking, or an Add Booking entry marked "Already paid") - never for
	 * one that's still Pending or Payment Requested, since those haven't
	 * been paid yet. See create_booking()'s callers in
	 * class-tickets-admin.php/class-tickets-frontend.php.
	 */
	public static function send_booking_confirmation( $booking_id ) {
		return self::send_template( $booking_id, 'booking_confirmation' );
	}

	/**
	 * Sent any time a booking's payment_status actually becomes 'paid' -
	 * a successful Stripe payment (the customer's return to the site, or
	 * the webhook), or staff marking a booking "Already paid". For a
	 * booking that was already paid the moment it was created (Free, or
	 * Add Booking's own "Already paid" choice), this fires alongside
	 * Booking Confirmation above, not instead of it - two distinct
	 * emails, one confirming the booking and one confirming the payment,
	 * even when both happen at the same moment.
	 */
	public static function send_payment_confirmation( $booking_id ) {
		return self::send_template( $booking_id, 'payment_confirmation' );
	}

	private static function send_template( $booking_id, $template_key ) {
		$booking = LC_Event_Calendar_Tickets::get_booking( $booking_id );

		if ( ! $booking ) {
			return new WP_Error( 'lc_event_calendar_unknown_booking', __( 'That booking no longer exists.', 'lc-event-calendar' ) );
		}

		if ( empty( $booking['buyer_email'] ) || ! is_email( $booking['buyer_email'] ) ) {
			return new WP_Error( 'lc_event_calendar_no_email', __( 'This booking has no email address.', 'lc-event-calendar' ) );
		}

		$post_id  = (int) $booking['post_id'];
		$template = LC_Event_Calendar_Tickets::get_email_templates()[ $template_key ];

		$replacements = self::build_merge_tags( $booking, $post_id );

		$subject = strtr( $template['subject'], $replacements );
		$body    = strtr( $template['body'], $replacements );

		$sent = self::send_html_email( $booking['buyer_email'], $subject, $body );

		return $sent ? true : new WP_Error( 'lc_event_calendar_email_failed', __( 'The email could not be sent - check the Settings > Email details.', 'lc-event-calendar' ) );
	}
}

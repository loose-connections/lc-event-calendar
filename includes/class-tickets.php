<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ticketing - phase 1 of several. This phase covers: turning tickets on for
 * an individual event post, defining ticket types on that post (name, price,
 * limited/unlimited capacity), and staff adding bookings manually from
 * wp-admin. Deliberately NOT yet in this phase: a public front-end booking
 * form, online payment, group tickets, season/multi-visit passes, QR codes
 * and check-in - each of those is its own later build, per the plan agreed
 * with Paddy, so this can be tested end to end before anything more is
 * layered on top.
 *
 * Bookings and attendees are real database tables (not post meta), since
 * they're transactional records with their own relationships, not content -
 * this is what makes the reporting page fast and filterable. See install()
 * for the schema.
 */
class LC_Event_Calendar_Tickets {

	const DB_VERSION      = '1.2';
	const DB_VERSION_OPT  = 'lc_event_calendar_tickets_db_version';
	const ENABLED_META    = '_lc_event_calendar_tickets_enabled';
	const BOOKING_FORM_OPTION = 'lc_event_calendar_booking_form';
	const STRIPE_OPTION       = 'lc_event_calendar_stripe_settings';
	const EMAIL_OPTION            = 'lc_event_calendar_email_settings';
	const PAYMENT_REQUEST_OPTION  = 'lc_event_calendar_payment_request_settings';
	const EMAIL_TEMPLATES_OPTION  = 'lc_event_calendar_email_templates';
	const STRIPE_API_BASE         = 'https://api.stripe.com/v1';

	/** Every valid Settings > Email template key (each its own collapsible section since 2.3.3). */
	const EMAIL_TEMPLATE_KEYS = array( 'payment_request', 'booking_confirmation', 'payment_confirmation' );

	/** Built-in optional fields the booking-form customizer can turn off/optional/required. Name and email are always collected and aren't part of this list. */
	const OPTIONAL_FIELDS = array( 'phone', 'dob', 'address' );

	/** Field types available for a custom field added in the booking-form customizer. */
	const CUSTOM_FIELD_TYPES = array( 'text', 'textarea', 'checkbox', 'select' );

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
	}

	// ------------------------------------------------------------------
	// Schema
	// ------------------------------------------------------------------

	private static function types_table() {
		global $wpdb;
		return $wpdb->prefix . 'lc_ticket_types';
	}

	private static function bookings_table() {
		global $wpdb;
		return $wpdb->prefix . 'lc_ticket_bookings';
	}

	private static function tickets_table() {
		global $wpdb;
		return $wpdb->prefix . 'lc_tickets';
	}

	/**
	 * Creates or upgrades the three ticketing tables via dbDelta, which is
	 * idempotent (safe to call on every plugin load) and handles adding
	 * columns later without a separate migration system - later phases
	 * (scope, groups, payment, check-in) will bump DB_VERSION and add the
	 * columns they need here.
	 */
	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPT ) === self::DB_VERSION ) {
			return;
		}

		self::install();
	}

	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$types_table    = self::types_table();
		$bookings_table = self::bookings_table();
		$tickets_table  = self::tickets_table();

		$sql = "CREATE TABLE {$types_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(191) NOT NULL DEFAULT '',
			price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			capacity INT UNSIGNED NULL DEFAULT NULL,
			sort_order INT UNSIGNED NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id)
		) {$charset_collate};

		CREATE TABLE {$bookings_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT UNSIGNED NOT NULL,
			buyer_name VARCHAR(191) NOT NULL DEFAULT '',
			buyer_email VARCHAR(191) NOT NULL DEFAULT '',
			buyer_phone VARCHAR(50) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
			payment_status VARCHAR(20) NOT NULL DEFAULT 'paid',
			source VARCHAR(20) NOT NULL DEFAULT 'admin',
			total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			event_date DATE NULL DEFAULT NULL,
			created_by BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY created_at (created_at),
			KEY event_date (event_date)
		) {$charset_collate};

		CREATE TABLE {$tickets_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			ticket_type_id BIGINT UNSIGNED NOT NULL,
			attendee_name VARCHAR(191) NOT NULL DEFAULT '',
			attendee_surname VARCHAR(191) NOT NULL DEFAULT '',
			attendee_email VARCHAR(191) NOT NULL DEFAULT '',
			attendee_phone VARCHAR(50) NOT NULL DEFAULT '',
			attendee_dob DATE NULL DEFAULT NULL,
			attendee_address TEXT NULL,
			custom_fields LONGTEXT NULL,
			ticket_code VARCHAR(64) NOT NULL DEFAULT '',
			checked_in_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY booking_id (booking_id),
			KEY ticket_type_id (ticket_type_id),
			UNIQUE KEY ticket_code (ticket_code)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( self::DB_VERSION_OPT, self::DB_VERSION );
	}

	// ------------------------------------------------------------------
	// Per-post "has tickets" toggle
	// ------------------------------------------------------------------

	public static function tickets_enabled( $post_id ) {
		return (bool) get_post_meta( $post_id, self::ENABLED_META, true );
	}

	public static function set_tickets_enabled( $post_id, $enabled ) {
		update_post_meta( $post_id, self::ENABLED_META, $enabled ? '1' : '' );
	}

	// ------------------------------------------------------------------
	// Booking-form customizer (Settings > Booking Form) - which of the
	// built-in optional fields the front-end booking form asks for, and
	// any extra custom fields staff have added. Site-wide, not per post -
	// every event's front-end booking form uses the same field set.
	// ------------------------------------------------------------------

	/**
	 * Merged defaults + stored settings. 'fields' maps each of
	 * OPTIONAL_FIELDS to 'off' | 'optional' | 'required'. 'custom' is an
	 * ordered list of { key, label, type (one of CUSTOM_FIELD_TYPES),
	 * required, options (comma-separated, 'select' only) }. Name and email
	 * aren't in here at all - they're always collected and always required,
	 * on both the admin and front-end booking forms.
	 */
	public static function get_booking_form_settings() {
		$defaults = array(
			'fields' => array(
				'phone'   => 'optional',
				'dob'     => 'off',
				'address' => 'off',
			),
			'custom' => array(),
		);

		$stored = get_option( self::BOOKING_FORM_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$fields = $defaults['fields'];
		if ( ! empty( $stored['fields'] ) && is_array( $stored['fields'] ) ) {
			foreach ( self::OPTIONAL_FIELDS as $key ) {
				if ( isset( $stored['fields'][ $key ] ) && in_array( $stored['fields'][ $key ], array( 'off', 'optional', 'required' ), true ) ) {
					$fields[ $key ] = $stored['fields'][ $key ];
				}
			}
		}

		$custom = ( ! empty( $stored['custom'] ) && is_array( $stored['custom'] ) ) ? $stored['custom'] : array();

		return array(
			'fields' => $fields,
			'custom' => $custom,
		);
	}

	/**
	 * Sanitises and stores the booking-form customizer settings. $raw_fields
	 * is [ field_key => 'off'|'optional'|'required' ]. $raw_custom is a list
	 * of [ 'label' => ..., 'type' => ..., 'required' => bool-ish, 'options' => '' ] -
	 * a blank label drops the row (how a removed row is recognised), and
	 * each kept row gets a stable 'key' (its original key if it already had
	 * one and the label still matches closely enough, otherwise a fresh one
	 * derived from the label) so existing answers stored against it under
	 * that key aren't orphaned by a save that doesn't rename anything.
	 */
	public static function save_booking_form_settings( array $raw_fields, array $raw_custom ) {
		$fields = array();
		foreach ( self::OPTIONAL_FIELDS as $key ) {
			$value = $raw_fields[ $key ] ?? 'off';
			$fields[ $key ] = in_array( $value, array( 'off', 'optional', 'required' ), true ) ? $value : 'off';
		}

		$custom = array();
		$used_keys = array();

		foreach ( $raw_custom as $row ) {
			$label = sanitize_text_field( $row['label'] ?? '' );

			if ( '' === $label ) {
				continue;
			}

			$type = in_array( $row['type'] ?? '', self::CUSTOM_FIELD_TYPES, true ) ? $row['type'] : 'text';

			$key = sanitize_key( $row['key'] ?? '' );
			if ( '' === $key || in_array( $key, $used_keys, true ) ) {
				$key = sanitize_key( 'cf_' . $label . '_' . wp_generate_password( 4, false, false ) );
			}
			$used_keys[] = $key;

			$custom[] = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'required' => ! empty( $row['required'] ),
				'options'  => 'select' === $type ? sanitize_text_field( $row['options'] ?? '' ) : '',
			);
		}

		update_option(
			self::BOOKING_FORM_OPTION,
			array(
				'fields' => $fields,
				'custom' => $custom,
			)
		);

		return array(
			'fields' => $fields,
			'custom' => $custom,
		);
	}

	// ------------------------------------------------------------------
	// Stripe settings (Settings > Payment) - each site running this plugin
	// is its own client with its own Stripe account, so these keys are a
	// site-wide setting entered by whoever manages that site, not anything
	// this plugin ships with or shares across sites. Storing them here is
	// this build's whole scope - nothing yet reads them to actually take a
	// payment; that's the Stripe checkout build itself (Phase 3), still to
	// come. The secret key is never echoed back into a rendered page once
	// saved - only whether one is currently saved is exposed to the admin
	// screen - so a page source view can't leak it.
	// ------------------------------------------------------------------

	public static function get_stripe_settings() {
		$defaults = array(
			'publishable_key' => '',
			'secret_key'      => '',
			'webhook_secret'  => '',
		);

		$stored = get_option( self::STRIPE_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		return array(
			'publishable_key' => isset( $stored['publishable_key'] ) ? (string) $stored['publishable_key'] : '',
			'secret_key'      => isset( $stored['secret_key'] ) ? (string) $stored['secret_key'] : '',
			'webhook_secret'  => isset( $stored['webhook_secret'] ) ? (string) $stored['webhook_secret'] : '',
		);
	}

	/**
	 * $secret_key === '' means "leave the currently saved secret key
	 * alone" (same rule for $webhook_secret) - the admin screen never has
	 * either real secret to redisplay (see render_settings_payment_tab()),
	 * so a blank submission can only ever mean the field was left
	 * untouched, never a deliberate clear.
	 */
	public static function save_stripe_settings( $publishable_key, $secret_key, $webhook_secret = '' ) {
		$current = self::get_stripe_settings();

		update_option(
			self::STRIPE_OPTION,
			array(
				'publishable_key' => sanitize_text_field( $publishable_key ),
				'secret_key'      => ( '' !== $secret_key ) ? sanitize_text_field( $secret_key ) : $current['secret_key'],
				'webhook_secret'  => ( '' !== $webhook_secret ) ? sanitize_text_field( $webhook_secret ) : $current['webhook_secret'],
			)
		);
	}

	/** Whether both keys are currently saved - this is what gates real Stripe Checkout (since 2.3.1): a "Pay Now with Card" button only ever becomes live, and Add Booking's "Send a payment request" only ever includes a real payment link, once this is true. */
	public static function stripe_configured() {
		$settings = self::get_stripe_settings();
		return '' !== $settings['publishable_key'] && '' !== $settings['secret_key'];
	}

	// ------------------------------------------------------------------
	// Stripe Checkout (since 2.3.1) - real, in-plugin card payment. Every
	// call here talks to Stripe's REST API directly via wp_remote_*
	// (matching class-updater.php's own no-bundled-library approach for
	// GitHub) rather than pulling in Stripe's PHP SDK, so this plugin still
	// has no Composer dependency of its own. Currency is hardcoded to GBP,
	// matching every price shown elsewhere in this plugin.
	// ------------------------------------------------------------------

	/**
	 * Creates a Stripe Checkout Session for a single existing booking's
	 * outstanding amount (its 'total', recorded at the time the booking was
	 * made) and returns ['id' => ..., 'url' => ...] - $url is where the
	 * customer is sent to actually pay. $success_url/$cancel_url are full
	 * URLs on this site; Stripe substitutes its own session id into any
	 * literal "{CHECKOUT_SESSION_ID}" placeholder in $success_url before
	 * redirecting the customer back, so a caller can verify the session
	 * (see retrieve_stripe_checkout_session()) without trusting the
	 * redirect's query string alone. The booking id travels in the
	 * session's own metadata, which is also what the webhook handler
	 * (class-rest-api.php) reads to know which booking to mark paid.
	 */
	public static function create_stripe_checkout_session( $booking_id, $success_url, $cancel_url ) {
		$booking = self::get_booking( $booking_id );

		if ( ! $booking ) {
			return new WP_Error( 'lc_event_calendar_unknown_booking', __( 'That booking no longer exists.', 'lc-event-calendar' ) );
		}

		$settings = self::get_stripe_settings();

		if ( '' === $settings['secret_key'] ) {
			return new WP_Error( 'lc_event_calendar_stripe_not_configured', __( 'Stripe isn\'t set up on this site yet.', 'lc-event-calendar' ) );
		}

		$amount = (float) $booking['total'];

		if ( $amount <= 0 ) {
			return new WP_Error( 'lc_event_calendar_nothing_to_charge', __( 'There\'s nothing to charge for this booking.', 'lc-event-calendar' ) );
		}

		$product_name = get_the_title( (int) $booking['post_id'] );
		if ( ! empty( $booking['ticket_type_name'] ) ) {
			$product_name .= ' - ' . $booking['ticket_type_name'];
		}

		$body = array(
			'mode'        => 'payment',
			'success_url' => $success_url,
			'cancel_url'  => $cancel_url,
			'line_items'  => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => 'gbp',
						'unit_amount'  => (int) round( $amount * 100 ),
						'product_data' => array(
							'name' => $product_name,
						),
					),
				),
			),
			'metadata'    => array(
				'lc_booking_id' => $booking_id,
			),
		);

		if ( ! empty( $booking['buyer_email'] ) && is_email( $booking['buyer_email'] ) ) {
			$body['customer_email'] = $booking['buyer_email'];
		}

		$response = wp_remote_post(
			self::STRIPE_API_BASE . '/checkout/sessions',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $settings['secret_key'],
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== (int) $code || empty( $data['url'] ) ) {
			$message = $data['error']['message'] ?? __( 'Stripe did not return a checkout link.', 'lc-event-calendar' );
			return new WP_Error( 'lc_event_calendar_stripe_error', $message );
		}

		return array(
			'id'  => $data['id'],
			'url' => $data['url'],
		);
	}

	/**
	 * Looks a Checkout Session back up on Stripe's own servers - used on the
	 * customer's return to this site (never trusting the redirect's own
	 * query string alone) to confirm 'payment_status' really is 'paid'
	 * before a booking is marked paid.
	 */
	public static function retrieve_stripe_checkout_session( $session_id ) {
		$settings = self::get_stripe_settings();

		if ( '' === $settings['secret_key'] ) {
			return new WP_Error( 'lc_event_calendar_stripe_not_configured', __( 'Stripe isn\'t set up on this site.', 'lc-event-calendar' ) );
		}

		$response = wp_remote_get(
			self::STRIPE_API_BASE . '/checkout/sessions/' . rawurlencode( $session_id ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $settings['secret_key'],
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || empty( $data['id'] ) ) {
			return new WP_Error( 'lc_event_calendar_stripe_error', __( 'Could not verify the Stripe payment.', 'lc-event-calendar' ) );
		}

		return $data;
	}

	/**
	 * Updates a booking's payment_status directly - used once a Stripe
	 * payment is confirmed (either the customer's own return to the site,
	 * or the webhook - see class-rest-api.php), and by the admin's
	 * "Already paid"/"Send again" actions.
	 */
	public static function update_payment_status( $booking_id, $status ) {
		global $wpdb;

		$status = in_array( $status, array( 'paid', 'pending', 'requested' ), true ) ? $status : 'paid';

		$wpdb->update(
			self::bookings_table(),
			array( 'payment_status' => $status ),
			array( 'id' => $booking_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * One booking with its (single, phase-1) attendee/ticket type attached -
	 * everything send_payment_request() and create_stripe_checkout_session()
	 * need about a single booking.
	 */
	public static function get_booking( $booking_id ) {
		global $wpdb;

		$bookings_table = self::bookings_table();
		$tickets_table  = self::tickets_table();
		$types_table    = self::types_table();

		$sql = "SELECT b.*, t.attendee_name, t.attendee_surname, t.attendee_email, t.attendee_phone, t.ticket_code, tt.name AS ticket_type_name
			FROM {$bookings_table} b
			INNER JOIN {$tickets_table} t ON t.booking_id = b.id
			LEFT JOIN {$types_table} tt ON tt.id = t.ticket_type_id
			WHERE b.id = %d
			LIMIT 1";

		return $wpdb->get_row( $wpdb->prepare( $sql, $booking_id ), ARRAY_A );
	}

	// ------------------------------------------------------------------
	// Email settings (Settings > Email, since 2.3.1; a Type select
	// replacing the old "Use SMTP" checkbox since 2.3.2) - decides how
	// wp_mail() actually sends: the server's own local mail() function
	// (Default), a real SMTP server (hooking phpmailer_init - see
	// class-mailer.php::configure_smtp()), or, since 2.3.2, a direct API
	// call to a transactional email provider (hooking core's pre_wp_mail
	// filter - see class-mailer.php::maybe_send_via_api()), so payment
	// request emails (and anything else the site sends) actually arrive
	// instead of relying on whatever the host's local mail() does.
	// ------------------------------------------------------------------

	/** Every valid Settings > Email "Type" value. */
	const EMAIL_TYPES = array( 'default', 'smtp', 'sendgrid', 'mailgun', 'brevo', 'postmark', 'smtp2go' );

	public static function get_email_settings() {
		$defaults = array(
			'type'             => 'default',
			'host'             => '',
			'port'             => 587,
			'encryption'       => 'tls',
			'username'         => '',
			'password'         => '',
			'sendgrid_api_key' => '',
			'mailgun_api_key'  => '',
			'mailgun_domain'   => '',
			'mailgun_region'   => 'us',
			'brevo_api_key'    => '',
			'postmark_api_key' => '',
			'smtp2go_api_key'  => '',
			'from_name'        => get_bloginfo( 'name' ),
			'from_email'       => get_option( 'admin_email' ),
		);

		$stored = get_option( self::EMAIL_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		// Pre-2.3.2 installs only ever stored a boolean "smtp_enabled"
		// flag, never a "type" - translate that into the new Type select
		// once, on read, so an existing SMTP setup keeps working exactly
		// as it did without staff needing to revisit this tab.
		$type = $stored['type'] ?? ( ! empty( $stored['smtp_enabled'] ) ? 'smtp' : 'default' );
		if ( ! in_array( $type, self::EMAIL_TYPES, true ) ) {
			$type = 'default';
		}

		return array(
			'type'             => $type,
			'host'             => isset( $stored['host'] ) ? (string) $stored['host'] : $defaults['host'],
			'port'             => isset( $stored['port'] ) ? (int) $stored['port'] : $defaults['port'],
			'encryption'       => in_array( $stored['encryption'] ?? '', array( 'none', 'ssl', 'tls' ), true ) ? $stored['encryption'] : $defaults['encryption'],
			'username'         => isset( $stored['username'] ) ? (string) $stored['username'] : '',
			'password'         => isset( $stored['password'] ) ? (string) $stored['password'] : '',
			'sendgrid_api_key' => isset( $stored['sendgrid_api_key'] ) ? (string) $stored['sendgrid_api_key'] : '',
			'mailgun_api_key'  => isset( $stored['mailgun_api_key'] ) ? (string) $stored['mailgun_api_key'] : '',
			'mailgun_domain'   => isset( $stored['mailgun_domain'] ) ? (string) $stored['mailgun_domain'] : '',
			'mailgun_region'   => in_array( $stored['mailgun_region'] ?? '', array( 'us', 'eu' ), true ) ? $stored['mailgun_region'] : 'us',
			'brevo_api_key'    => isset( $stored['brevo_api_key'] ) ? (string) $stored['brevo_api_key'] : '',
			'postmark_api_key' => isset( $stored['postmark_api_key'] ) ? (string) $stored['postmark_api_key'] : '',
			'smtp2go_api_key'  => isset( $stored['smtp2go_api_key'] ) ? (string) $stored['smtp2go_api_key'] : '',
			'from_name'        => isset( $stored['from_name'] ) && '' !== $stored['from_name'] ? (string) $stored['from_name'] : $defaults['from_name'],
			'from_email'       => isset( $stored['from_email'] ) && '' !== $stored['from_email'] ? (string) $stored['from_email'] : $defaults['from_email'],
		);
	}

	/** A blank password or API key field means "leave the currently saved value alone" - same never-redisplay rule as the Stripe secret key. */
	public static function save_email_settings( array $data ) {
		$current = self::get_email_settings();
		$type    = in_array( $data['type'] ?? '', self::EMAIL_TYPES, true ) ? $data['type'] : 'default';

		update_option(
			self::EMAIL_OPTION,
			array(
				'type'             => $type,
				'host'             => sanitize_text_field( $data['host'] ?? '' ),
				'port'             => max( 1, (int) ( $data['port'] ?? 587 ) ),
				'encryption'       => in_array( $data['encryption'] ?? '', array( 'none', 'ssl', 'tls' ), true ) ? $data['encryption'] : 'tls',
				'username'         => sanitize_text_field( $data['username'] ?? '' ),
				'password'         => ( '' !== ( $data['password'] ?? '' ) ) ? sanitize_text_field( $data['password'] ) : $current['password'],
				'sendgrid_api_key' => ( '' !== ( $data['sendgrid_api_key'] ?? '' ) ) ? sanitize_text_field( $data['sendgrid_api_key'] ) : $current['sendgrid_api_key'],
				'mailgun_api_key'  => ( '' !== ( $data['mailgun_api_key'] ?? '' ) ) ? sanitize_text_field( $data['mailgun_api_key'] ) : $current['mailgun_api_key'],
				'mailgun_domain'   => sanitize_text_field( $data['mailgun_domain'] ?? '' ),
				'mailgun_region'   => in_array( $data['mailgun_region'] ?? '', array( 'us', 'eu' ), true ) ? $data['mailgun_region'] : 'us',
				'brevo_api_key'    => ( '' !== ( $data['brevo_api_key'] ?? '' ) ) ? sanitize_text_field( $data['brevo_api_key'] ) : $current['brevo_api_key'],
				'postmark_api_key' => ( '' !== ( $data['postmark_api_key'] ?? '' ) ) ? sanitize_text_field( $data['postmark_api_key'] ) : $current['postmark_api_key'],
				'smtp2go_api_key'  => ( '' !== ( $data['smtp2go_api_key'] ?? '' ) ) ? sanitize_text_field( $data['smtp2go_api_key'] ) : $current['smtp2go_api_key'],
				'from_name'        => sanitize_text_field( $data['from_name'] ?? '' ),
				'from_email'       => sanitize_email( $data['from_email'] ?? '' ),
			)
		);
	}

	// ------------------------------------------------------------------
	// Bank transfer details (Settings > Payment, since 2.3.1; moved out of
	// the old standalone "Payment Requests" tab and into Payment when that
	// tab was folded into it in 2.3.3) - the {payment_block} a
	// payment-request email falls back to for a Pay Later event, once
	// Stripe isn't the payment method in play. The email template itself
	// (subject/body) is a separate concern - see get_email_templates()
	// below - since 2.3.3 it's edited from Settings > Email instead.
	// ------------------------------------------------------------------

	public static function get_payment_request_settings() {
		$defaults = array(
			'bank_account_name'   => '',
			'bank_sort_code'      => '',
			'bank_account_number' => '',
			'bank_reference_note' => __( 'Please use your name as the payment reference.', 'lc-event-calendar' ),
		);

		$stored = get_option( self::PAYMENT_REQUEST_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$settings = $defaults;
		foreach ( $defaults as $key => $default_value ) {
			if ( isset( $stored[ $key ] ) && '' !== $stored[ $key ] ) {
				$settings[ $key ] = (string) $stored[ $key ];
			}
		}

		return $settings;
	}

	public static function save_payment_request_settings( array $data ) {
		update_option(
			self::PAYMENT_REQUEST_OPTION,
			array(
				'bank_account_name'   => sanitize_text_field( $data['bank_account_name'] ?? '' ),
				'bank_sort_code'      => sanitize_text_field( $data['bank_sort_code'] ?? '' ),
				'bank_account_number' => sanitize_text_field( $data['bank_account_number'] ?? '' ),
				'bank_reference_note' => sanitize_textarea_field( $data['bank_reference_note'] ?? '' ),
			)
		);
	}

	// ------------------------------------------------------------------
	// Email templates (Settings > Email, since 2.3.3) - three collapsible
	// sections, each its own Subject + WYSIWYG Body: Payment Request (what
	// "Send a payment request"/"Send again" sends - {payment_block}
	// resolves to a Stripe link or the bank details above), Booking
	// Confirmation (sent the moment a booking is created already fully
	// paid - a Free booking, or an Add Booking entry marked "Already
	// paid" - never for one that's still Pending/Requested), and Payment
	// Confirmation (sent any time a booking's payment_status actually
	// becomes 'paid' - a successful Stripe payment, or staff marking one
	// "Already paid"). See class-mailer.php for what sends each one and
	// the full set of merge tags each body supports.
	// ------------------------------------------------------------------

	public static function email_template_defaults() {
		return array(
			'payment_request'      => array(
				'subject' => __( 'Payment request for {event_name}', 'lc-event-calendar' ),
				'body'    => __( '<p>Hi {first_name},</p><p>Thanks for booking onto <strong>{event_name}</strong> on {event_date}.</p><p>{ticket_type} - {amount} owed.</p><p>{payment_block}</p><p>Thanks,<br>{site_name}</p>', 'lc-event-calendar' ),
			),
			'booking_confirmation'  => array(
				'subject' => __( 'Your booking for {event_name} is confirmed', 'lc-event-calendar' ),
				'body'    => __( '<p>Hi {first_name},</p><p>Thanks - your booking onto <strong>{event_name}</strong> on {event_date} is confirmed.</p><p>Ticket: {ticket_type}<br>Venue: {venue_name} {venue_address}<br>Meeting link: {meeting_link}</p><p>Your ticket code: {ticket_code}</p><p>See you there,<br>{site_name}</p>', 'lc-event-calendar' ),
			),
			'payment_confirmation' => array(
				'subject' => __( 'Payment received for {event_name}', 'lc-event-calendar' ),
				'body'    => __( '<p>Hi {first_name},</p><p>We\'ve received your payment of {amount} for <strong>{event_name}</strong> on {event_date}.</p><p>Ticket: {ticket_type}<br>Your ticket code: {ticket_code}</p><p>Thanks,<br>{site_name}</p>', 'lc-event-calendar' ),
			),
		);
	}

	/** Every template, subject + body, with defaults filled in for anything never saved. */
	public static function get_email_templates() {
		$defaults = self::email_template_defaults();
		$stored   = get_option( self::EMAIL_TEMPLATES_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		// A site that customised its payment-request email before 2.3.3
		// had that subject/body saved on the old PAYMENT_REQUEST_OPTION
		// instead - carried over here once, on read, rather than lost.
		// wpautop() turns the old plain-text body's blank lines into real
		// <p> tags, since the body is edited as rich text (WYSIWYG) from
		// this version on.
		if ( empty( $stored['payment_request'] ) ) {
			$legacy = get_option( self::PAYMENT_REQUEST_OPTION, array() );
			if ( is_array( $legacy ) && ! empty( $legacy['subject'] ) && ! empty( $legacy['body'] ) ) {
				$defaults['payment_request'] = array(
					'subject' => (string) $legacy['subject'],
					'body'    => wpautop( (string) $legacy['body'] ),
				);
			}
		}

		$templates = array();

		foreach ( self::EMAIL_TEMPLATE_KEYS as $key ) {
			$templates[ $key ] = $defaults[ $key ];

			if ( ! empty( $stored[ $key ]['subject'] ) ) {
				$templates[ $key ]['subject'] = (string) $stored[ $key ]['subject'];
			}
			if ( ! empty( $stored[ $key ]['body'] ) ) {
				$templates[ $key ]['body'] = (string) $stored[ $key ]['body'];
			}
		}

		return $templates;
	}

	/** Saves just one template (the section that was actually submitted), leaving the other two untouched. */
	public static function save_email_template( $key, array $data ) {
		if ( ! in_array( $key, self::EMAIL_TEMPLATE_KEYS, true ) ) {
			return;
		}

		$stored = get_option( self::EMAIL_TEMPLATES_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$stored[ $key ] = array(
			'subject' => sanitize_text_field( $data['subject'] ?? '' ),
			'body'    => wp_kses_post( $data['body'] ?? '' ),
		);

		update_option( self::EMAIL_TEMPLATES_OPTION, $stored );
	}

	// ------------------------------------------------------------------
	// Per-event Payment mode (since 2.2.9.9) - replaces the old behaviour
	// of automatically deciding an event's booking buttons from whether
	// its ticket types happened to be priced. Staff now choose explicitly,
	// per event, on that event's own Payment tab:
	//   - 'free'      - only a "Book Now - Free" button; every booking is
	//                   recorded as already paid.
	//   - 'pay_later' - only a "Reserve Now - Pay Later" button; bookings
	//                   are recorded as payment owed (payment_status
	//                   'pending'), exactly like the old default behaviour
	//                   for a priced ticket type.
	//   - 'online'    - only a "Pay Now with Card" button, still disabled
	//                   until Stripe checkout itself is built (Phase 3) -
	//                   the site-wide keys under Settings > Payment are
	//                   what that button will use once it exists.
	// ------------------------------------------------------------------

	const PAYMENT_MODE_META      = '_lc_event_calendar_payment_mode';
	const PAYMENT_MODE_FREE      = 'free';
	const PAYMENT_MODE_PAY_LATER = 'pay_later';
	const PAYMENT_MODE_ONLINE    = 'online';

	/** Every event with tickets already turned on before this version existed had a priced ticket type behave like 'pay_later' (reserve now, pay later) - so that's the fallback for anything that's never had this explicitly saved, rather than silently switching existing events over to "Free". */
	public static function get_payment_mode( $post_id ) {
		$mode = get_post_meta( $post_id, self::PAYMENT_MODE_META, true );

		if ( in_array( $mode, array( self::PAYMENT_MODE_FREE, self::PAYMENT_MODE_PAY_LATER, self::PAYMENT_MODE_ONLINE ), true ) ) {
			return $mode;
		}

		return self::PAYMENT_MODE_PAY_LATER;
	}

	public static function set_payment_mode( $post_id, $mode ) {
		if ( ! in_array( $mode, array( self::PAYMENT_MODE_FREE, self::PAYMENT_MODE_PAY_LATER, self::PAYMENT_MODE_ONLINE ), true ) ) {
			$mode = self::PAYMENT_MODE_PAY_LATER;
		}

		update_post_meta( $post_id, self::PAYMENT_MODE_META, $mode );
	}

	// ------------------------------------------------------------------
	// Ticket types
	// ------------------------------------------------------------------

	/**
	 * A post's ticket types, cheapest-configured-first order preserved via
	 * sort_order. $active_only excludes types that were removed from the
	 * repeater but couldn't be hard-deleted because bookings already exist
	 * against them (see save_ticket_types()).
	 */
	public static function get_ticket_types( $post_id, $active_only = false ) {
		global $wpdb;

		$table = self::types_table();
		$sql   = "SELECT * FROM {$table} WHERE post_id = %d";
		if ( $active_only ) {
			$sql .= ' AND is_active = 1';
		}
		$sql .= ' ORDER BY sort_order ASC, id ASC';

		return $wpdb->get_results( $wpdb->prepare( $sql, $post_id ), ARRAY_A );
	}

	public static function get_ticket_type( $id ) {
		global $wpdb;
		$table = self::types_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Replaces a post's ticket types with $rows (each: id [blank for new],
	 * name, price, capacity [null/blank = unlimited]). Rows with an id are
	 * updated in place so existing bookings' ticket_type_id references stay
	 * valid; rows without one are inserted. A previously-saved type that's
	 * no longer in $rows is hard-deleted only if nothing has been booked
	 * against it yet - otherwise it's kept but marked inactive, so its
	 * history stays intact and it simply stops being offered.
	 */
	public static function save_ticket_types( $post_id, array $rows ) {
		global $wpdb;

		$table    = self::types_table();
		$kept_ids = array();
		$order    = 0;

		foreach ( $rows as $row ) {
			$name = sanitize_text_field( $row['name'] ?? '' );

			if ( '' === $name ) {
				continue;
			}

			$price    = max( 0, (float) ( $row['price'] ?? 0 ) );
			$capacity = ( isset( $row['capacity'] ) && '' !== $row['capacity'] ) ? max( 0, (int) $row['capacity'] ) : null;
			$id       = ! empty( $row['id'] ) ? (int) $row['id'] : 0;

			if ( $id && self::type_belongs_to_post( $id, $post_id ) ) {
				$wpdb->update(
					$table,
					array(
						'name'       => $name,
						'price'      => $price,
						'capacity'   => $capacity,
						'sort_order' => $order,
						'is_active'  => 1,
					),
					array( 'id' => $id ),
					array( '%s', '%f', '%d', '%d', '%d' ),
					array( '%d' )
				);
				$kept_ids[] = $id;
			} else {
				$wpdb->insert(
					$table,
					array(
						'post_id'    => $post_id,
						'name'       => $name,
						'price'      => $price,
						'capacity'   => $capacity,
						'sort_order' => $order,
						'is_active'  => 1,
						'created_at' => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%f', '%d', '%d', '%d', '%s' )
				);
				$kept_ids[] = (int) $wpdb->insert_id;
			}

			++$order;
		}

		$existing = self::get_ticket_types( $post_id );

		foreach ( $existing as $existing_row ) {
			$existing_id = (int) $existing_row['id'];

			if ( in_array( $existing_id, $kept_ids, true ) ) {
				continue;
			}

			if ( self::sold_count( $existing_id ) > 0 ) {
				$wpdb->update( $table, array( 'is_active' => 0 ), array( 'id' => $existing_id ), array( '%d' ), array( '%d' ) );
			} else {
				$wpdb->delete( $table, array( 'id' => $existing_id ), array( '%d' ) );
			}
		}
	}

	private static function type_belongs_to_post( $id, $post_id ) {
		global $wpdb;
		$table = self::types_table();
		$owner = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE id = %d", $id ) );
		return (int) $owner === (int) $post_id;
	}

	/**
	 * Forces every one of a post's ticket types (active or not) to £0.00 -
	 * called whenever that post's Payment mode is set to Free (see
	 * class-event-editor.php), since a Free event has nothing to collect
	 * regardless of whatever a ticket type's own Price field happens to
	 * say. The Payment tab's own JS already disables (so never submits)
	 * the Price input while Free is selected, which has the same effect
	 * for a normal save - this is the server-side guarantee behind that,
	 * so the price can never end up non-zero some other way (an old
	 * saved value, a submission with JS disabled, and so on).
	 */
	public static function zero_out_prices( $post_id ) {
		global $wpdb;

		$wpdb->update(
			self::types_table(),
			array( 'price' => 0.00 ),
			array( 'post_id' => $post_id ),
			array( '%f' ),
			array( '%d' )
		);
	}

	/**
	 * How many tickets have been sold against a type so far (every ticket
	 * row, since phase 1 has no cancellation status to exclude yet).
	 */
	public static function sold_count( $ticket_type_id ) {
		global $wpdb;
		$table = self::tickets_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ticket_type_id = %d", $ticket_type_id ) );
	}

	/**
	 * Total tickets sold across every one of a post's ticket types
	 * (active or not, so a removed-but-sold type's history still counts) -
	 * the "Attendees" column on the event types' own admin post list
	 * (class-event-types.php::render_admin_column()).
	 */
	public static function total_sold_for_post( $post_id ) {
		global $wpdb;

		$tickets_table = self::tickets_table();
		$types_table   = self::types_table();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$tickets_table} t INNER JOIN {$types_table} tt ON tt.id = t.ticket_type_id WHERE tt.post_id = %d",
				$post_id
			)
		);
	}

	/**
	 * "Free", a single price, or a "£x - £y" range across a post's active
	 * ticket types - the "Price" column on the admin post list. Empty
	 * string if the post has no active ticket types at all (tickets may
	 * still be turned on with nothing configured yet).
	 */
	public static function price_summary_for_post( $post_id ) {
		$types = self::get_ticket_types( $post_id, true );

		if ( empty( $types ) ) {
			return '';
		}

		$prices = array_map(
			function ( $row ) {
				return (float) $row['price'];
			},
			$types
		);

		$min = min( $prices );
		$max = max( $prices );

		if ( 0.0 === $min && 0.0 === $max ) {
			return __( 'Free', 'lc-event-calendar' );
		}

		if ( $min === $max ) {
			return '£' . number_format( $min, 2 );
		}

		return '£' . number_format( $min, 2 ) . ' - £' . number_format( $max, 2 );
	}

	/**
	 * Places left on a type, or null if it's unlimited.
	 */
	public static function remaining_capacity( array $ticket_type ) {
		if ( null === $ticket_type['capacity'] || '' === $ticket_type['capacity'] ) {
			return null;
		}

		return max( 0, (int) $ticket_type['capacity'] - self::sold_count( (int) $ticket_type['id'] ) );
	}

	// ------------------------------------------------------------------
	// Bookings
	// ------------------------------------------------------------------

	/**
	 * Creates one booking with a single attendee/ticket (phase 1 keeps this
	 * to one ticket per booking - multiple attendees in one purchase is
	 * part of the group-tickets phase). Returns the new booking's id, or a
	 * WP_Error if the ticket type is full or invalid.
	 *
	 * $event_date ('Y-m-d') is which of the event's own dates this booking
	 * is for - it's the event's date, never the date the booking itself was
	 * made (that's $created_at, shown as "Booked" in the report). Recurring
	 * posts have more than one date to choose from, so a valid one is
	 * required here; one-time posts have only ever the one date, so
	 * whatever's passed is ignored and the post's own single date is used
	 * automatically instead - see LC_Event_Calendar_Shortcodes::get_upcoming_sessions()
	 * for where both come from.
	 *
	 * $payment_status is 'paid' (nothing outstanding - a free ticket, or an
	 * admin-entered booking, which is assumed already settled) or 'pending'
	 * (a front-end "reserve now, pay later" booking for a paid ticket type -
	 * see class-tickets-frontend.php). $custom_fields is a flat key => value
	 * array matching whichever custom fields the booking-form customizer
	 * (Settings > Booking Form) currently has configured; it's stored as-is
	 * per ticket, so an answer to a field that's since been renamed or
	 * removed from the customizer still isn't lost.
	 */
	public static function create_booking( $post_id, $ticket_type_id, array $attendee, $source = 'admin', $created_by = null, $event_date = '', $payment_status = 'paid', array $custom_fields = array() ) {
		global $wpdb;

		$type = self::get_ticket_type( $ticket_type_id );

		if ( ! $type || (int) $type['post_id'] !== (int) $post_id || ! $type['is_active'] ) {
			return new WP_Error( 'lc_event_calendar_unknown_ticket_type', __( 'That ticket type no longer exists for this event.', 'lc-event-calendar' ) );
		}

		$remaining = self::remaining_capacity( $type );
		if ( null !== $remaining && $remaining < 1 ) {
			return new WP_Error( 'lc_event_calendar_ticket_type_full', __( 'That ticket type is fully booked.', 'lc-event-calendar' ) );
		}

		$name = sanitize_text_field( $attendee['name'] ?? '' );

		if ( '' === $name ) {
			return new WP_Error( 'lc_event_calendar_missing_attendee_name', __( 'Please enter the attendee\'s name.', 'lc-event-calendar' ) );
		}

		$resolved_event_date = self::resolve_event_date( $post_id, $event_date );

		if ( is_wp_error( $resolved_event_date ) ) {
			return $resolved_event_date;
		}

		$bookings_table = self::bookings_table();
		$tickets_table  = self::tickets_table();
		$now            = current_time( 'mysql' );
		$email          = sanitize_email( $attendee['email'] ?? '' );
		$phone          = sanitize_text_field( $attendee['phone'] ?? '' );
		// 'requested' (since 2.3.0) is an admin-only Add Booking choice -
		// "Send a payment request" - distinct from 'pending' ("will pay
		// later", also the status a front-end Pay Later/Online booking
		// gets automatically). Both mean money is still owed; 'requested'
		// just also records that staff have already asked for it.
		$payment_status = in_array( $payment_status, array( 'paid', 'pending', 'requested' ), true ) ? $payment_status : 'paid';

		$wpdb->insert(
			$bookings_table,
			array(
				'post_id'    => $post_id,
				'buyer_name' => $name,
				'buyer_email' => $email,
				'buyer_phone' => $phone,
				'status'     => 'confirmed',
				'payment_status' => $payment_status,
				'source'     => in_array( $source, array( 'admin', 'public' ), true ) ? $source : 'admin',
				'total'      => (float) $type['price'],
				'event_date' => $resolved_event_date,
				'created_by' => $created_by ? (int) $created_by : null,
				'created_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%d', '%s' )
		);

		$booking_id = (int) $wpdb->insert_id;

		$dob = sanitize_text_field( $attendee['dob'] ?? '' );
		$dob_date = DateTime::createFromFormat( 'Y-m-d', $dob );

		$clean_custom = array();
		foreach ( $custom_fields as $key => $value ) {
			$clean_custom[ sanitize_key( $key ) ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_textarea_field( (string) $value );
		}

		$wpdb->insert(
			$tickets_table,
			array(
				'booking_id'       => $booking_id,
				'ticket_type_id'   => (int) $type['id'],
				'attendee_name'    => $name,
				'attendee_surname' => sanitize_text_field( $attendee['surname'] ?? '' ),
				'attendee_email'   => $email,
				'attendee_phone'   => $phone,
				'attendee_dob'     => $dob_date ? $dob_date->format( 'Y-m-d' ) : null,
				'attendee_address' => sanitize_textarea_field( $attendee['address'] ?? '' ),
				'custom_fields'    => $clean_custom ? wp_json_encode( $clean_custom ) : null,
				'ticket_code'      => self::generate_ticket_code(),
				'created_at'       => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $booking_id;
	}

	/**
	 * Works out the 'Y-m-d' event_date to store for a booking, or a WP_Error
	 * if a recurring post's booking didn't supply a valid one. One-time
	 * posts never need staff to pick anything - their own single date is
	 * read straight off the post itself, via the exact same session-lookup
	 * logic the calendar/shortcodes already use, so the two can never
	 * disagree about what a post's "one date" actually is.
	 */
	private static function resolve_event_date( $post_id, $event_date ) {
		$is_recurring = LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id );

		if ( ! $is_recurring ) {
			$sessions = LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, 1 );

			return ! empty( $sessions[0]['start'] ) ? $sessions[0]['start']->format( 'Y-m-d' ) : null;
		}

		$event_date = is_string( $event_date ) ? trim( $event_date ) : '';
		$parsed     = $event_date ? DateTime::createFromFormat( 'Y-m-d', $event_date ) : false;

		if ( ! $parsed ) {
			return new WP_Error( 'lc_event_calendar_missing_event_date', __( 'Please choose which date this booking is for.', 'lc-event-calendar' ) );
		}

		return $parsed->format( 'Y-m-d' );
	}

	private static function generate_ticket_code() {
		global $wpdb;
		$table = self::tickets_table();

		do {
			$code = strtoupper( wp_generate_password( 10, false, false ) );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ticket_code = %s", $code ) );
		} while ( $exists );

		return $code;
	}

	/**
	 * Bookings for the report page, newest first, each with its ticket
	 * row(s) attached. $args: post_id (0 = every post of a type - pass the
	 * type's post IDs in separately), post_ids (array), date_from,
	 * date_to (both 'Y-m-d', matching created_at - when the booking was
	 * made), event_date ('Y-m-d', exact match - which of the event's own
	 * dates the booking is for; a different thing entirely, see
	 * create_booking()).
	 */
	public static function get_bookings( array $args = array() ) {
		global $wpdb;

		$bookings_table = self::bookings_table();
		$tickets_table  = self::tickets_table();
		$types_table    = self::types_table();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['post_ids'] ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $args['post_ids'] ), '%d' ) );
			$where[]      = "b.post_id IN ({$placeholders})";
			array_push( $params, ...array_map( 'intval', $args['post_ids'] ) );
		}

		if ( ! empty( $args['post_id'] ) ) {
			$where[]  = 'b.post_id = %d';
			$params[] = (int) $args['post_id'];
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'b.created_at >= %s';
			$params[] = $args['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'b.created_at <= %s';
			$params[] = $args['date_to'] . ' 23:59:59';
		}

		if ( ! empty( $args['event_date'] ) ) {
			$where[]  = 'b.event_date = %s';
			$params[] = $args['event_date'];
		}

		$sql = "SELECT b.*, t.attendee_name, t.attendee_surname, t.attendee_email, t.attendee_phone, t.ticket_code, t.checked_in_at, tt.name AS ticket_type_name
			FROM {$bookings_table} b
			INNER JOIN {$tickets_table} t ON t.booking_id = b.id
			LEFT JOIN {$types_table} tt ON tt.id = t.ticket_type_id
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY b.created_at DESC';

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		return $wpdb->get_results( $sql, ARRAY_A );
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "LC Calendar" wp-admin menu: pages that turn what used to be
 * code-only configuration (hardcoded post types, a functions.php colour
 * filter) into something staff can manage themselves. Event Types is the
 * default/first page; Settings sits at the bottom of the list.
 *
 *   - Event Types         create/edit/delete event types (name, accent
 *                         colour) - also the page the top-level
 *                         "LC Calendar" menu click opens. One-time vs
 *                         recurring is chosen per post, on that post's
 *                         own Schedule box (class-meta-boxes.php), not
 *                         here - the same type can mix both.
 *   - Calendar Customizer general calendar colours + tooltip behaviour
 *   - View Calendar       a live preview of the [lc_calendar] shortcode
 *   - Reference           every shortcode, event type, CSS variable and
 *                         post meta key this plugin uses (same content
 *                         as the [lc_calendar_variables] shortcode)
 *   - Settings            tabbed; currently one tab, Updates - version
 *                         info + a manual "Check for updates" button
 */
class LC_Event_Calendar_Admin_Pages {

	const CAPABILITY = 'manage_options';
	const MENU_SLUG   = 'lc-event-calendar';

	const TYPES_NONCE      = 'lc_event_calendar_types';
	const CUSTOMIZER_NONCE = 'lc_event_calendar_customizer_save';
	const BOOKING_FORM_NONCE = 'lc_event_calendar_booking_form_save';
	const PAYMENT_NONCE = 'lc_event_calendar_payment_save';
	const EMAIL_NONCE = 'lc_event_calendar_email_save';
	const EMAIL_TEMPLATE_NONCE = 'lc_event_calendar_email_template_save';
	const TEST_EMAIL_NONCE = 'lc_event_calendar_test_email';
	const INTEGRATIONS_NONCE = 'lc_event_calendar_integrations_save';

	private static $preview_hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_preview_assets' ) );
	}

	public static function register_menu() {
		add_menu_page(
			__( 'LC Calendar', 'lc-event-calendar' ),
			__( 'LC Calendar', 'lc-event-calendar' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_types_page' ),
			'dashicons-calendar-alt',
			30
		);

		// Registration order is menu order: Event Types is now the
		// default page (bare MENU_SLUG, same as the top-level click),
		// and Settings (formerly "Updates") is registered last so it
		// sits at the bottom of the list.
		add_submenu_page( self::MENU_SLUG, __( 'Event Types', 'lc-event-calendar' ), __( 'Event Types', 'lc-event-calendar' ), self::CAPABILITY, self::MENU_SLUG, array( __CLASS__, 'render_types_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Calendar Customizer', 'lc-event-calendar' ), __( 'Calendar Customizer', 'lc-event-calendar' ), self::CAPABILITY, self::MENU_SLUG . '-customizer', array( __CLASS__, 'render_customizer_page' ) );
		self::$preview_hook = add_submenu_page( self::MENU_SLUG, __( 'View Calendar', 'lc-event-calendar' ), __( 'View Calendar', 'lc-event-calendar' ), self::CAPABILITY, self::MENU_SLUG . '-preview', array( __CLASS__, 'render_preview_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Reference', 'lc-event-calendar' ), __( 'Reference', 'lc-event-calendar' ), self::CAPABILITY, self::MENU_SLUG . '-reference', array( __CLASS__, 'render_reference_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Settings', 'lc-event-calendar' ), __( 'Settings', 'lc-event-calendar' ), self::CAPABILITY, self::MENU_SLUG . '-settings', array( __CLASS__, 'render_settings_page' ) );
	}

	/**
	 * The View Calendar page needs the same assets the front-end shortcode
	 * uses (FullCalendar from CDN, calendar.css/js), which normally only
	 * load on 'wp_enqueue_scripts' (front-end). Loading them here too,
	 * scoped to just this one admin screen, keeps the preview identical to
	 * what visitors see without loading FullCalendar on every wp-admin page.
	 */
	public static function enqueue_preview_assets( $hook ) {
		if ( $hook !== self::$preview_hook ) {
			return;
		}

		LC_Event_Calendar_Calendar::enqueue_assets();
	}

	// ------------------------------------------------------------------
	// Form handling
	// ------------------------------------------------------------------

	public static function handle_actions() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		if ( isset( $_POST['lc_event_calendar_action'] ) ) {
			self::handle_types_post();
		}

		if ( isset( $_POST['lc_event_calendar_customizer_submit'] ) ) {
			self::handle_customizer_post();
		}

		if ( isset( $_POST['lc_event_calendar_booking_form_submit'] ) ) {
			self::handle_booking_form_post();
		}

		if ( isset( $_POST['lc_event_calendar_payment_submit'] ) ) {
			self::handle_payment_post();
		}

		if ( isset( $_POST['lc_event_calendar_email_submit'] ) ) {
			self::handle_email_post();
		}

		if ( isset( $_POST['lc_event_calendar_email_template_submit'] ) ) {
			self::handle_email_template_post();
		}

		if ( isset( $_POST['lc_event_calendar_integrations_submit'] ) ) {
			self::handle_integrations_post();
		}

		if ( isset( $_GET['lc_send_test_email'] ) ) {
			self::handle_test_email();
		}
	}

	private static function handle_types_post() {
		check_admin_referer( self::TYPES_NONCE, self::TYPES_NONCE . '_nonce' );

		$action = sanitize_text_field( wp_unslash( $_POST['lc_event_calendar_action'] ) );
		$notice = '';

		if ( 'create' === $action ) {
			$result = LC_Event_Calendar_Event_Types::create_type(
				array(
					'label' => wp_unslash( $_POST['label'] ?? '' ),
					'slug'  => wp_unslash( $_POST['slug'] ?? '' ),
					'color' => wp_unslash( $_POST['color'] ?? '' ),
					'single_pages'    => ! empty( $_POST['single_pages'] ),
					'single_redirect' => wp_unslash( $_POST['single_redirect'] ?? '' ),
				)
			);

			$notice = is_wp_error( $result ) ? 'error_' . $result->get_error_code() : 'created';
		} elseif ( 'update' === $action && ! empty( $_POST['post_type'] ) ) {
			$result = LC_Event_Calendar_Event_Types::update_type(
				sanitize_key( wp_unslash( $_POST['post_type'] ) ),
				array(
					'label' => wp_unslash( $_POST['label'] ?? '' ),
					'color' => wp_unslash( $_POST['color'] ?? '' ),
					'single_pages'    => ! empty( $_POST['single_pages'] ),
					'single_redirect' => wp_unslash( $_POST['single_redirect'] ?? '' ),
				)
			);

			$notice = is_wp_error( $result ) ? 'error_' . $result->get_error_code() : 'updated';
		} elseif ( 'delete' === $action && ! empty( $_POST['post_type'] ) ) {
			LC_Event_Calendar_Event_Types::delete_type(
				sanitize_key( wp_unslash( $_POST['post_type'] ) ),
				! empty( $_POST['delete_posts'] )
			);

			$notice = 'deleted';
		}

		wp_safe_redirect(
			add_query_arg( 'lc_notice', $notice, admin_url( 'admin.php?page=' . self::MENU_SLUG ) )
		);
		exit;
	}

	private static function handle_customizer_post() {
		check_admin_referer( self::CUSTOMIZER_NONCE, self::CUSTOMIZER_NONCE . '_nonce' );

		LC_Event_Calendar_Customizer::save_settings(
			array(
				'text_color'         => wp_unslash( $_POST['text_color'] ?? '' ),
				'light_bg'           => wp_unslash( $_POST['light_bg'] ?? '' ),
				'border_color'       => wp_unslash( $_POST['border_color'] ?? '' ),
				'hover_color'        => wp_unslash( $_POST['hover_color'] ?? '' ),
				'accent_color'       => wp_unslash( $_POST['accent_color'] ?? '' ),
				'date_start_color'   => wp_unslash( $_POST['date_start_color'] ?? '' ),
				'date_end_color'     => wp_unslash( $_POST['date_end_color'] ?? '' ),
				'today_tint_color'   => wp_unslash( $_POST['today_tint_color'] ?? '' ),
				'today_tint_opacity' => wp_unslash( $_POST['today_tint_opacity'] ?? 8 ),
				'show_image'         => ! empty( $_POST['show_image'] ),
				'show_hover_date'    => ! empty( $_POST['show_hover_date'] ),
				'excerpt_lines'      => wp_unslash( $_POST['excerpt_lines'] ?? 3 ),
				'font_size'          => wp_unslash( $_POST['font_size'] ?? 'medium' ),
				'date_style'         => wp_unslash( $_POST['date_style'] ?? 'd_month_y' ),
				'time_style'         => wp_unslash( $_POST['time_style'] ?? '12h' ),
				'date_only_format'   => wp_unslash( $_POST['date_only_format'] ?? '' ),
				'date_only_custom'   => wp_unslash( $_POST['date_only_custom'] ?? '' ),
			)
		);

		wp_safe_redirect(
			add_query_arg( 'lc_notice', 'customizer_saved', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-customizer' ) )
		);
		exit;
	}

	/**
	 * Saves Settings > Booking Form. The built-in fields (phone/dob/address)
	 * come in as three radios each (lc_field_{key}); custom fields come in
	 * as several parallel arrays (one entry per row, same index across all
	 * of them) - LC_Event_Calendar_Tickets::save_booking_form_settings()
	 * is what actually validates and stores this.
	 */
	private static function handle_booking_form_post() {
		check_admin_referer( self::BOOKING_FORM_NONCE, self::BOOKING_FORM_NONCE . '_nonce' );

		$fields = array();
		foreach ( LC_Event_Calendar_Tickets::OPTIONAL_FIELDS as $field_key ) {
			$fields[ $field_key ] = sanitize_key( wp_unslash( $_POST[ 'lc_field_' . $field_key ] ?? 'off' ) );
		}

		$keys      = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['lc_custom_key'] ?? array() ) ) );
		$labels    = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_custom_label'] ?? array() ) ) );
		$types     = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['lc_custom_type'] ?? array() ) ) );
		$options   = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_custom_options'] ?? array() ) ) );
		$required  = wp_unslash( (array) ( $_POST['lc_custom_required'] ?? array() ) );

		$custom = array();
		foreach ( $labels as $index => $label ) {
			$custom[] = array(
				'key'      => $keys[ $index ] ?? '',
				'label'    => $label,
				'type'     => $types[ $index ] ?? 'text',
				'options'  => $options[ $index ] ?? '',
				'required' => ! empty( $required[ $index ] ),
			);
		}

		LC_Event_Calendar_Tickets::save_booking_form_settings( $fields, $custom );

		wp_safe_redirect(
			add_query_arg( 'lc_notice', 'booking_form_saved', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) )
		);
		exit;
	}

	/**
	 * Saves Settings > Payment - Stripe's own keys, plus (since 2.3.3,
	 * folded in from the old standalone "Payment Requests" tab) the bank
	 * transfer details a Pay Later event's payment-request email falls
	 * back to. The secret key and webhook secret fields are always
	 * submitted blank when there's nothing new to save (see
	 * render_settings_payment_tab() - the real saved values are never
	 * echoed back into the page), so a blank submission here always means
	 * "leave it as it is", never "clear it" - save_stripe_settings()
	 * carries that same rule through to storage.
	 */
	private static function handle_payment_post() {
		check_admin_referer( self::PAYMENT_NONCE, self::PAYMENT_NONCE . '_nonce' );

		LC_Event_Calendar_Tickets::save_stripe_settings(
			wp_unslash( $_POST['lc_stripe_publishable_key'] ?? '' ),
			wp_unslash( $_POST['lc_stripe_secret_key'] ?? '' ),
			wp_unslash( $_POST['lc_stripe_webhook_secret'] ?? '' )
		);

		LC_Event_Calendar_Tickets::save_payment_request_settings(
			array(
				'bank_account_name'   => wp_unslash( $_POST['lc_pr_bank_account_name'] ?? '' ),
				'bank_sort_code'      => wp_unslash( $_POST['lc_pr_bank_sort_code'] ?? '' ),
				'bank_account_number' => wp_unslash( $_POST['lc_pr_bank_account_number'] ?? '' ),
				'bank_reference_note' => wp_unslash( $_POST['lc_pr_bank_reference_note'] ?? '' ),
			)
		);

		wp_safe_redirect(
			add_query_arg( 'lc_notice', 'payment_saved', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) )
		);
		exit;
	}

	/**
	 * Saves one of Settings > Email's three collapsible templates
	 * (Payment Request / Booking Confirmation / Payment Confirmation) -
	 * each is its own small <form> inside its own toggle section (see
	 * render_settings_email_tab()), submitting only the template it
	 * belongs to. The body comes from a WYSIWYG (wp_editor()), so it's
	 * sanitised as post-like HTML (wp_kses_post(), inside
	 * save_email_template()) rather than as plain text.
	 */
	private static function handle_email_template_post() {
		check_admin_referer( self::EMAIL_TEMPLATE_NONCE, self::EMAIL_TEMPLATE_NONCE . '_nonce' );

		$key = sanitize_key( wp_unslash( $_POST['lc_email_template_key'] ?? '' ) );

		LC_Event_Calendar_Tickets::save_email_template(
			$key,
			array(
				'subject' => wp_unslash( $_POST[ 'lc_template_subject_' . $key ] ?? '' ),
				'body'    => wp_unslash( $_POST[ 'lc_template_body_' . $key ] ?? '' ),
			)
		);

		wp_safe_redirect(
			add_query_arg( 'lc_notice', 'email_template_saved', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) )
		);
		exit;
	}

	/**
	 * Saves Settings > Email. The password and every provider API key
	 * field follow the same never-redisplay rule as the Stripe secret key
	 * - see LC_Event_Calendar_Tickets::save_email_settings().
	 */
	private static function handle_email_post() {
		check_admin_referer( self::EMAIL_NONCE, self::EMAIL_NONCE . '_nonce' );

		LC_Event_Calendar_Tickets::save_email_settings(
			array(
				'type'             => wp_unslash( $_POST['lc_email_type'] ?? 'default' ),
				'host'             => wp_unslash( $_POST['lc_email_host'] ?? '' ),
				'port'             => wp_unslash( $_POST['lc_email_port'] ?? 587 ),
				'encryption'       => wp_unslash( $_POST['lc_email_encryption'] ?? 'tls' ),
				'username'         => wp_unslash( $_POST['lc_email_username'] ?? '' ),
				'password'         => wp_unslash( $_POST['lc_email_password'] ?? '' ),
				'sendgrid_api_key' => wp_unslash( $_POST['lc_email_sendgrid_api_key'] ?? '' ),
				'mailgun_api_key'  => wp_unslash( $_POST['lc_email_mailgun_api_key'] ?? '' ),
				'mailgun_domain'   => wp_unslash( $_POST['lc_email_mailgun_domain'] ?? '' ),
				'mailgun_region'   => wp_unslash( $_POST['lc_email_mailgun_region'] ?? 'us' ),
				'brevo_api_key'    => wp_unslash( $_POST['lc_email_brevo_api_key'] ?? '' ),
				'postmark_api_key' => wp_unslash( $_POST['lc_email_postmark_api_key'] ?? '' ),
				'smtp2go_api_key'  => wp_unslash( $_POST['lc_email_smtp2go_api_key'] ?? '' ),
				'from_name'        => wp_unslash( $_POST['lc_email_from_name'] ?? '' ),
				'from_email'       => wp_unslash( $_POST['lc_email_from_email'] ?? '' ),
			)
		);

		wp_safe_redirect(
			add_query_arg( 'lc_notice', 'email_saved', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) )
		);
		exit;
	}

	/** Settings > Email's "Send Test Email" button - sends to the current user's own account email. */
	/**
	 * Saves Settings > Integrations, then re-tags every event straight away
	 * if "Upcoming" tagging is on, so switching it on (or pointing it at a
	 * different taxonomy) takes effect site-wide immediately rather than
	 * one post at a time as they're next edited.
	 */
	private static function handle_integrations_post() {
		check_admin_referer( self::INTEGRATIONS_NONCE, self::INTEGRATIONS_NONCE . '_nonce' );

		LC_Event_Calendar_Integrations::save_settings(
			array(
				'query_ids'             => wp_unslash( $_POST['lc_int_query_ids'] ?? '' ),
				'event_status_mode'     => wp_unslash( $_POST['lc_int_event_status_mode'] ?? '' ),
				'event_status_taxonomy' => wp_unslash( $_POST['lc_int_event_status_taxonomy'] ?? '' ),
				'event_status_term'     => wp_unslash( $_POST['lc_int_event_status_term'] ?? '' ),
				'calendar_urls'         => (array) wp_unslash( $_POST['lc_int_calendar_urls'] ?? array() ),
			)
		);

		// The taxonomy was registered (or not) on 'init' under the previous
		// settings; register it now under the new ones before resyncing.
		LC_Event_Calendar_Event_Status::maybe_register_taxonomy();
		LC_Event_Calendar_Event_Status::maybe_schedule_cron();
		LC_Event_Calendar_Event_Status::resync_all();

		wp_safe_redirect(
			add_query_arg(
				array(
					'lc_notice' => 'integrations_saved',
					'lc_tab'    => 'integrations',
				),
				admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' )
			)
		);
		exit;
	}

	private static function handle_test_email() {
		check_admin_referer( self::TEST_EMAIL_NONCE );

		$user = wp_get_current_user();
		$sent = LC_Event_Calendar_Mailer::send_test_email( $user->user_email );

		wp_safe_redirect(
			add_query_arg( 'lc_notice', is_wp_error( $sent ) ? 'error_test_email_failed' : 'test_email_sent', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) )
		);
		exit;
	}

	private static function render_notice() {
		if ( empty( $_GET['lc_notice'] ) ) {
			return;
		}

		$notice = sanitize_text_field( wp_unslash( $_GET['lc_notice'] ) );

		$messages = array(
			'created'          => array( 'success', __( 'Event type created.', 'lc-event-calendar' ) ),
			'updated'          => array( 'success', __( 'Event type updated.', 'lc-event-calendar' ) ),
			'deleted'          => array( 'success', __( 'Event type deleted.', 'lc-event-calendar' ) ),
			'customizer_saved' => array( 'success', __( 'Calendar settings saved.', 'lc-event-calendar' ) ),
			'booking_form_saved' => array( 'success', __( 'Booking form settings saved.', 'lc-event-calendar' ) ),
			'payment_saved'       => array( 'success', __( 'Payment settings saved.', 'lc-event-calendar' ) ),
			'email_saved'         => array( 'success', __( 'Email settings saved.', 'lc-event-calendar' ) ),
			'email_template_saved' => array( 'success', __( 'Email template saved.', 'lc-event-calendar' ) ),
			'integrations_saved'  => array( 'success', __( 'Integration settings saved.', 'lc-event-calendar' ) ),
			'test_email_sent'     => array( 'success', __( 'Test email sent - check the inbox for your account.', 'lc-event-calendar' ) ),
			'error_test_email_failed' => array( 'error', __( 'The test email could not be sent - double check your SMTP details.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_name'   => array( 'error', __( 'Please enter a display name for the event type.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_unknown_type'   => array( 'error', __( 'That event type no longer exists.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_slug'   => array( 'error', __( 'Please enter a slug.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_slug_too_long'  => array( 'error', __( 'Slug must be 20 characters or fewer - this is a WordPress limit on post type names.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_slug_reserved'  => array( 'error', __( 'That slug is reserved or already in use. Please choose another.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_slug_taken'     => array( 'error', __( 'That slug is already used by another event type.', 'lc-event-calendar' ) ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		list( $type, $text ) = $messages[ $notice ];

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}

	// ------------------------------------------------------------------
	// Event Types page
	// ------------------------------------------------------------------

	public static function render_types_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$confirming_delete = '';
		if ( isset( $_GET['action'], $_GET['type'] ) && 'confirm_delete' === $_GET['action'] ) {
			$confirming_delete = sanitize_key( wp_unslash( $_GET['type'] ) );
		}

		$editing = '';
		if ( isset( $_GET['action'], $_GET['type'] ) && 'edit' === $_GET['action'] ) {
			$editing = sanitize_key( wp_unslash( $_GET['type'] ) );
		}

		$types = LC_Event_Calendar_Event_Types::get_types();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LC Calendar - Event Types', 'lc-event-calendar' ); ?></h1>
			<style>input:disabled, select:disabled, textarea:disabled, input[readonly] { background-color: #f6f7f7; }</style>
			<?php self::render_notice(); ?>

			<?php if ( $confirming_delete && isset( $types[ $confirming_delete ] ) ) : ?>
				<?php self::render_delete_confirmation( $confirming_delete, $types[ $confirming_delete ] ); ?>
			<?php endif; ?>

			<?php if ( empty( $types ) ) : ?>
				<p><?php esc_html_e( 'No event types yet. Create your first one below - for example "Event" or "Workshop". Whether a post under it is one-time or recurring is chosen on that post itself.', 'lc-event-calendar' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Display Name', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Slug', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Colour', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Individual pages', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Posts', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'lc-event-calendar' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $types as $post_type => $type ) : ?>
							<?php if ( $editing === $post_type ) : ?>
								<tr>
									<td colspan="6"><?php self::render_type_form( $post_type, $type ); ?></td>
								</tr>
							<?php else : ?>
								<tr>
									<td><strong><?php echo esc_html( $type['label'] ?? $post_type ); ?></strong></td>
									<td><code><?php echo esc_html( $post_type ); ?></code></td>
									<td><span style="display:inline-block;width:20px;height:20px;border-radius:4px;border:1px solid #ccc;background:<?php echo esc_attr( $type['color'] ?? '#2563EB' ); ?>;vertical-align:middle;"></span></td>
									<td>
										<?php if ( LC_Event_Calendar_Single_Pages::has_pages( $post_type ) ) : ?>
											<?php esc_html_e( 'Yes', 'lc-event-calendar' ); ?>
										<?php else : ?>
											<?php esc_html_e( 'No, redirects to', 'lc-event-calendar' ); ?><br /><code><?php echo esc_html( LC_Event_Calendar_Single_Pages::redirect_url( $post_type ) ); ?></code>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( LC_Event_Calendar_Event_Types::count_posts( $post_type ) ); ?></td>
									<td>
										<a href="<?php echo esc_url( add_query_arg( array( 'action' => 'edit', 'type' => $post_type ) ) ); ?>"><?php esc_html_e( 'Edit', 'lc-event-calendar' ); ?></a>
										|
										<a href="<?php echo esc_url( add_query_arg( array( 'action' => 'confirm_delete', 'type' => $post_type ) ) ); ?>" style="color:#b32d2e;"><?php esc_html_e( 'Delete', 'lc-event-calendar' ); ?></a>
									</td>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Add New Event Type', 'lc-event-calendar' ); ?></h2>
			<?php self::render_type_form(); ?>
		</div>
		<?php
	}

	private static function render_delete_confirmation( $post_type, array $type ) {
		$count = LC_Event_Calendar_Event_Types::count_posts( $post_type );
		?>
		<div class="notice notice-warning">
			<form method="post">
				<?php wp_nonce_field( self::TYPES_NONCE, self::TYPES_NONCE . '_nonce' ); ?>
				<input type="hidden" name="lc_event_calendar_action" value="delete" />
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<p>
					<?php
					printf(
						/* translators: 1: event type name, 2: number of posts */
						esc_html__( 'Delete the event type "%1$s"? It currently has %2$d post(s).', 'lc-event-calendar' ),
						esc_html( $type['label'] ?? $post_type ),
						(int) $count
					);
					?>
				</p>
				<p>
					<label>
						<input type="checkbox" name="delete_posts" value="1" />
						<?php esc_html_e( 'Also permanently delete all posts of this type, along with any images attached to them (cannot be undone).', 'lc-event-calendar' ); ?>
					</label>
				</p>
				<p>
					<button type="submit" class="button button-primary" style="background:#b32d2e;border-color:#b32d2e;"><?php esc_html_e( 'Delete Permanently', 'lc-event-calendar' ); ?></button>
					<a href="<?php echo esc_url( remove_query_arg( array( 'action', 'type' ) ) ); ?>" class="button"><?php esc_html_e( 'Cancel', 'lc-event-calendar' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	private static function render_type_form( $post_type = '', array $type = array() ) {
		$is_edit  = '' !== $post_type;
		$label    = $type['label'] ?? '';
		$color    = $type['color'] ?? '#2563EB';
		$pages    = ! isset( $type['single_pages'] ) || (bool) $type['single_pages'];
		$redirect = $type['single_redirect'] ?? '';
		$form_id  = $is_edit ? 'lc-type-form-' . $post_type : 'lc-type-form-new';
		?>
		<form method="post" id="<?php echo esc_attr( $form_id ); ?>">
			<?php wp_nonce_field( self::TYPES_NONCE, self::TYPES_NONCE . '_nonce' ); ?>
			<input type="hidden" name="lc_event_calendar_action" value="<?php echo $is_edit ? 'update' : 'create'; ?>" />
			<?php if ( $is_edit ) : ?>
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $form_id ); ?>-label"><?php esc_html_e( 'Display Name', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr( $form_id ); ?>-label" name="label" value="<?php echo esc_attr( $label ); ?>" class="regular-text" required />
						<p class="description"><?php esc_html_e( 'What staff see, e.g. "Workshop" or "Carnival".', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $form_id ); ?>-slug"><?php esc_html_e( 'Slug', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr( $form_id ); ?>-slug" name="slug" value="<?php echo esc_attr( $post_type ); ?>" class="regular-text" maxlength="20" required <?php disabled( $is_edit ); ?> />
						<?php if ( $is_edit ) : ?>
							<p class="description"><?php esc_html_e( 'Can\'t be changed once created - this avoids silently changing existing URLs. Delete and recreate the type to use a different slug.', 'lc-event-calendar' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Lower-case letters, numbers and underscores only, 20 characters or fewer. This becomes the type\'s web address, e.g. a "workshops" slug gives yoursite.com/workshops/event-name/.', 'lc-event-calendar' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label><?php esc_html_e( 'Colour', 'lc-event-calendar' ); ?></label></th>
					<td><input type="color" name="color" value="<?php echo esc_attr( $color ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Individual pages', 'lc-event-calendar' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="single_pages" value="1" class="lc-type-single-pages" <?php checked( $pages ); ?> />
							<?php esc_html_e( 'Each post of this type has its own page', 'lc-event-calendar' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Untick this if these posts are only ever shown together on one page. Every address under this type\'s slug (each post\'s own page, anything after it, and the type\'s archive) then redirects to the address below, and the type is left out of site search and sitemaps.', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $form_id ); ?>-redirect"><?php esc_html_e( 'Redirect to', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="url" id="<?php echo esc_attr( $form_id ); ?>-redirect" name="single_redirect" value="<?php echo esc_attr( $redirect ); ?>" class="regular-text lc-type-single-redirect" placeholder="<?php echo esc_attr( home_url( '/workshops/' ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Where visitors go instead, e.g. your shared Workshops page. Calendar entries link here too. Left blank, the Calendar links address from Settings > Integrations is used, or else the home page.', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
			</table>
			<script>
			(function () {
				var form = document.getElementById(<?php echo wp_json_encode( $form_id ); ?>);
				if (!form) { return; }
				var box = form.querySelector('.lc-type-single-pages');
				var url = form.querySelector('.lc-type-single-redirect');
				function sync() { url.readOnly = box.checked; }
				box.addEventListener('change', sync);
				sync();
			})();
			</script>
			<p>
				<button type="submit" class="button button-primary"><?php echo $is_edit ? esc_html__( 'Save Changes', 'lc-event-calendar' ) : esc_html__( 'Create Event Type', 'lc-event-calendar' ); ?></button>
				<?php if ( $is_edit ) : ?>
					<a href="<?php echo esc_url( remove_query_arg( array( 'action', 'type' ) ) ); ?>" class="button"><?php esc_html_e( 'Cancel', 'lc-event-calendar' ); ?></a>
				<?php endif; ?>
			</p>
		</form>
		<?php if ( ! $is_edit ) : ?>
			<script>
			(function () {
				var form = document.getElementById(<?php echo wp_json_encode( $form_id ); ?>);
				if (!form) { return; }
				var labelEl = form.querySelector('[name="label"]');
				var slugEl = form.querySelector('[name="slug"]');
				var slugEdited = false;
				slugEl.addEventListener('input', function () { slugEdited = true; });
				labelEl.addEventListener('input', function () {
					if (slugEdited) { return; }
					slugEl.value = labelEl.value
						.toLowerCase()
						.replace(/[^a-z0-9]+/g, '_')
						.replace(/^_+|_+$/g, '')
						.substring(0, 20);
				});
			})();
			</script>
		<?php endif; ?>
		<?php
	}

	// ------------------------------------------------------------------
	// Calendar Customizer page
	// ------------------------------------------------------------------

	public static function render_customizer_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$settings          = LC_Event_Calendar_Customizer::get_settings();
		list( $tint_hex, $tint_opacity ) = LC_Event_Calendar_Customizer::today_tint_parts();
		$example_ts        = current_time( 'timestamp' );
		$tabs     = array(
			'colours' => __( 'Colours', 'lc-event-calendar' ),
			'tooltip' => __( 'Hover Tooltip', 'lc-event-calendar' ),
			'sizes'   => __( 'Sizes', 'lc-event-calendar' ),
			'dates'   => __( 'Date & Time', 'lc-event-calendar' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LC Calendar - Calendar Customizer', 'lc-event-calendar' ); ?></h1>
			<?php self::render_notice(); ?>

			<h2 class="nav-tab-wrapper lc-customizer-tabs">
				<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
					<a href="#" class="nav-tab" data-lc-tab="<?php echo esc_attr( $tab_id ); ?>"><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</h2>

			<form method="post">
				<?php wp_nonce_field( self::CUSTOMIZER_NONCE, self::CUSTOMIZER_NONCE . '_nonce' ); ?>

				<div class="lc-customizer-panel" data-lc-panel="colours">
					<p class="description"><?php esc_html_e( 'These are the calendar\'s general colours - text, backgrounds, buttons. Each event type has its own colour, set on the Event Types page.', 'lc-event-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="text_color"><?php esc_html_e( 'Text colour', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="text_color" name="text_color" value="<?php echo esc_attr( $settings['text_color'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="light_bg"><?php esc_html_e( 'Light background', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="light_bg" name="light_bg" value="<?php echo esc_attr( $settings['light_bg'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="border_color"><?php esc_html_e( 'Border colour', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="border_color" name="border_color" value="<?php echo esc_attr( $settings['border_color'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="hover_color"><?php esc_html_e( 'Button hover colour', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="hover_color" name="hover_color" value="<?php echo esc_attr( $settings['hover_color'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="accent_color"><?php esc_html_e( 'Accent colour', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="accent_color" name="accent_color" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used for today\'s date and the active Calendar/List toggle.', 'lc-event-calendar' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="today_tint_color"><?php esc_html_e( 'Today highlight tint', 'lc-event-calendar' ); ?></label></th>
							<td>
								<input type="color" id="today_tint_color" name="today_tint_color" value="<?php echo esc_attr( $tint_hex ); ?>" />
								<input type="range" id="today_tint_opacity" name="today_tint_opacity" min="0" max="100" value="<?php echo esc_attr( $tint_opacity ); ?>" style="vertical-align:middle;width:160px;margin-left:10px;" />
								<span id="lc-today-tint-opacity-value"><?php echo esc_html( $tint_opacity ); ?>%</span>
								<span id="lc-today-tint-swatch" style="display:inline-block;width:24px;height:24px;border-radius:4px;border:1px solid #ccc;vertical-align:middle;margin-left:10px;"></span>
								<p class="description"><?php esc_html_e( 'Pick a colour, then use the slider for how strong the wash on today\'s date should be.', 'lc-event-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="date_start_color"><?php esc_html_e( 'Start date shortcode', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="date_start_color" name="date_start_color" value="<?php echo esc_attr( $settings['date_start_color'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Text colour for [lc_event_start_date] on an event\'s own page.', 'lc-event-calendar' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="date_end_color"><?php esc_html_e( 'End date shortcode', 'lc-event-calendar' ); ?></label></th>
							<td><input type="color" id="date_end_color" name="date_end_color" value="<?php echo esc_attr( $settings['date_end_color'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Text colour for [lc_event_end_date] on an event\'s own page.', 'lc-event-calendar' ); ?></p></td>
						</tr>
					</table>
				</div>

				<div class="lc-customizer-panel" data-lc-panel="tooltip" hidden>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Featured image', 'lc-event-calendar' ); ?></th>
							<td><label><input type="checkbox" name="show_image" value="1" <?php checked( $settings['show_image'] ); ?> /> <?php esc_html_e( 'Show the featured image in the hover tooltip', 'lc-event-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Date & time', 'lc-event-calendar' ); ?></th>
							<td><label><input type="checkbox" name="show_hover_date" value="1" <?php checked( $settings['show_hover_date'] ); ?> /> <?php esc_html_e( 'Show the date and time in the hover tooltip', 'lc-event-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="excerpt_lines"><?php esc_html_e( 'Description length', 'lc-event-calendar' ); ?></label></th>
							<td>
								<input type="number" id="excerpt_lines" name="excerpt_lines" min="1" max="10" value="<?php echo esc_attr( $settings['excerpt_lines'] ); ?>" style="width:70px;" /> <?php esc_html_e( 'lines', 'lc-event-calendar' ); ?>
								<p class="description"><?php esc_html_e( 'The short description is clamped to this many lines in the tooltip, however long the field actually is.', 'lc-event-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="lc-customizer-panel" data-lc-panel="sizes" hidden>
					<p class="description"><?php esc_html_e( 'Scales the text and events on the calendar itself and its hover tooltip. This is a front-end setting only - it changes the [lc_calendar] shortcode on your site, not the size of anything in wp-admin (including the preview below, which is just a mock-up so you can see the effect).', 'lc-event-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Calendar font size', 'lc-event-calendar' ); ?></th>
							<td>
								<label><input type="radio" name="font_size" value="small" data-lc-scale="0.85" <?php checked( $settings['font_size'], 'small' ); ?> /> <?php esc_html_e( 'Small', 'lc-event-calendar' ); ?></label><br />
								<label><input type="radio" name="font_size" value="medium" data-lc-scale="1" <?php checked( $settings['font_size'], 'medium' ); ?> /> <?php esc_html_e( 'Medium', 'lc-event-calendar' ); ?></label><br />
								<label><input type="radio" name="font_size" value="large" data-lc-scale="1.15" <?php checked( $settings['font_size'], 'large' ); ?> /> <?php esc_html_e( 'Large', 'lc-event-calendar' ); ?></label>
							</td>
						</tr>
					</table>

					<p><strong><?php esc_html_e( 'Preview', 'lc-event-calendar' ); ?></strong></p>
					<div class="lc-size-preview" id="lc-size-preview">
						<div class="lc-size-preview-toolbar"><?php echo esc_html( date_i18n( 'F Y', $example_ts ) ); ?></div>
						<div class="lc-size-preview-header">
							<span><?php esc_html_e( 'Mon', 'lc-event-calendar' ); ?></span>
							<span><?php esc_html_e( 'Tue', 'lc-event-calendar' ); ?></span>
							<span><?php esc_html_e( 'Wed', 'lc-event-calendar' ); ?></span>
						</div>
						<div class="lc-size-preview-row">
							<span class="lc-size-preview-day">14</span>
							<span class="lc-size-preview-day">15</span>
							<span class="lc-size-preview-day">16</span>
						</div>
						<span class="lc-size-preview-event"><?php esc_html_e( 'Workshop', 'lc-event-calendar' ); ?></span>
					</div>
				</div>

				<div class="lc-customizer-panel" data-lc-panel="dates" hidden>
					<p class="description"><?php esc_html_e( 'How dates and times are shown across the calendar, its hover tooltip, and the date shortcodes on individual event/workshop pages. Each option shows how today\'s date/time actually looks in that style.', 'lc-event-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Date style', 'lc-event-calendar' ); ?></th>
							<td>
								<?php foreach ( LC_Event_Calendar_Customizer::DATE_STYLES as $style_key => $php_format ) : ?>
									<label><input type="radio" name="date_style" value="<?php echo esc_attr( $style_key ); ?>" <?php checked( $settings['date_style'], $style_key ); ?> /> <?php echo esc_html( date_i18n( $php_format, $example_ts ) ); ?> <code style="color:#787c82;">(<?php echo esc_html( $php_format ); ?>)</code></label><br />
								<?php endforeach; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Time style', 'lc-event-calendar' ); ?></th>
							<td>
								<?php foreach ( LC_Event_Calendar_Customizer::TIME_STYLES as $style_key => $php_format ) : ?>
									<label><input type="radio" name="time_style" value="<?php echo esc_attr( $style_key ); ?>" <?php checked( $settings['time_style'], $style_key ); ?> /> <?php echo esc_html( date_i18n( $php_format, $example_ts ) ); ?> <code style="color:#787c82;">(<?php echo esc_html( $php_format ); ?>)</code></label><br />
								<?php endforeach; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Date-only shortcodes', 'lc-event-calendar' ); ?></th>
							<td>
								<?php
								$date_only_current = (string) $settings['date_only_format'];
								$date_only_choices = LC_Event_Calendar_Customizer::date_only_choices();
								$is_custom         = '' !== $date_only_current && ! in_array( $date_only_current, $date_only_choices, true );
								?>
								<p class="description" style="margin-bottom:8px;"><?php esc_html_e( 'How [lc_event_start_date] and [lc_event_end_date] show a date on an event\'s own page. Choose any structure below.', 'lc-event-calendar' ); ?></p>
								<label><input type="radio" name="date_only_format" value="" <?php checked( '' === $date_only_current ); ?> /> <?php esc_html_e( 'Same as the date style above', 'lc-event-calendar' ); ?></label><br />
								<div style="columns:3 260px;margin:6px 0;">
									<?php foreach ( $date_only_choices as $choice ) : ?>
										<label style="display:block;break-inside:avoid;margin-bottom:4px;"><input type="radio" name="date_only_format" value="<?php echo esc_attr( $choice ); ?>" <?php checked( $date_only_current, $choice ); ?> /> <?php echo esc_html( date_i18n( $choice, $example_ts ) ); ?> <code style="color:#787c82;">(<?php echo esc_html( $choice ); ?>)</code></label>
									<?php endforeach; ?>
								</div>
								<label><input type="radio" name="date_only_format" value="custom" class="lc-date-only-custom-radio" <?php checked( $is_custom ); ?> /> <?php esc_html_e( 'Custom PHP date format:', 'lc-event-calendar' ); ?></label>
								<input type="text" name="date_only_custom" class="lc-date-only-custom" value="<?php echo esc_attr( $is_custom ? $date_only_current : '' ); ?>" placeholder="l jS F Y" style="width:12em;" />
								<p class="description"><?php esc_html_e( 'Custom uses PHP date() letters, e.g. "l jS F Y" gives "Tuesday 1st June 2027". One shortcode can also use its own format with format="...".', 'lc-event-calendar' ); ?></p>
								<script>
								(function () {
									var input = document.querySelector('.lc-date-only-custom');
									var radio = document.querySelector('.lc-date-only-custom-radio');
									if (input && radio) { input.addEventListener('focus', function () { radio.checked = true; }); }
								})();
								</script>
							</td>
						</tr>
					</table>
					<p class="description"><?php esc_html_e( 'These formats use standard PHP date() letters if you\'d rather adjust one via code (the lc_event_calendar_customizer_settings filter) - e.g. j F Y is "14 September 2026".', 'lc-event-calendar' ); ?></p>
				</div>

				<p><button type="submit" name="lc_event_calendar_customizer_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save Settings', 'lc-event-calendar' ); ?></button></p>
			</form>
		</div>
		<style>
			.lc-customizer-panel { background: #fff; border: 1px solid #dcdcde; border-top: none; padding: 4px 20px 1px; }
			.lc-customizer-panel input:disabled, .lc-customizer-panel select:disabled, .lc-customizer-panel textarea:disabled, .lc-customizer-panel button:disabled, .lc-customizer-panel input[readonly] { background-color: #f6f7f7; }

			/* Sizes tab live preview - a self-contained mock-up, not the
			   real calendar, so it never needs FullCalendar's own assets
			   loaded on this admin page. */
			.lc-size-preview { --lc-preview-scale: 1; max-width: 280px; border: 1px solid #dcdcde; border-radius: 8px; overflow: hidden; background: #fff; margin-bottom: 20px; }
			.lc-size-preview-toolbar { padding: 8px 10px; font-weight: 700; font-size: calc(1rem * var(--lc-preview-scale)); border-bottom: 1px solid #dcdcde; }
			.lc-size-preview-header { display: flex; background: #111827; }
			.lc-size-preview-header span { flex: 1; text-align: center; color: #fff; padding: 6px 0; font-size: calc(0.7rem * var(--lc-preview-scale)); text-transform: uppercase; font-weight: 600; }
			.lc-size-preview-row { display: flex; border-top: 1px solid #eee; }
			.lc-size-preview-day { flex: 1; text-align: center; padding: 8px 0; font-size: calc(0.9rem * var(--lc-preview-scale)); font-weight: 600; color: #111827; }
			.lc-size-preview-event { display: inline-block; margin: 8px; padding: 3px 8px; border-radius: 6px; background: #2563EB; color: #fff; font-size: calc(0.75rem * var(--lc-preview-scale)); font-weight: 600; }
		</style>
		<script>
		(function () {
			var tabs = document.querySelectorAll('.lc-customizer-tabs [data-lc-tab]');
			var panels = document.querySelectorAll('[data-lc-panel]');

			function activate(tabId) {
				tabs.forEach(function (tab) {
					tab.classList.toggle('nav-tab-active', tab.getAttribute('data-lc-tab') === tabId);
				});
				panels.forEach(function (panel) {
					panel.hidden = panel.getAttribute('data-lc-panel') !== tabId;
				});
			}

			tabs.forEach(function (tab) {
				tab.addEventListener('click', function (e) {
					e.preventDefault();
					activate(tab.getAttribute('data-lc-tab'));
				});
			});

			if (tabs.length) {
				activate(tabs[0].getAttribute('data-lc-tab'));
			}

			// Today-tint opacity slider: live % label and swatch preview.
			var tintColor = document.getElementById('today_tint_color');
			var tintOpacity = document.getElementById('today_tint_opacity');
			var tintValueLabel = document.getElementById('lc-today-tint-opacity-value');
			var tintSwatch = document.getElementById('lc-today-tint-swatch');

			function updateTintSwatch() {
				if (!tintColor || !tintOpacity || !tintSwatch) { return; }
				var hex = tintColor.value.replace('#', '');
				var r = parseInt(hex.substring(0, 2), 16);
				var g = parseInt(hex.substring(2, 4), 16);
				var b = parseInt(hex.substring(4, 6), 16);
				var alpha = tintOpacity.value / 100;
				tintSwatch.style.background = 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
				if (tintValueLabel) {
					tintValueLabel.textContent = tintOpacity.value + '%';
				}
			}

			if (tintColor && tintOpacity) {
				tintColor.addEventListener('input', updateTintSwatch);
				tintOpacity.addEventListener('input', updateTintSwatch);
				updateTintSwatch();
			}

			// Sizes tab: rescale the mock preview instantly when a
			// font-size option is picked, before the settings are even
			// saved.
			var sizeRadios = document.querySelectorAll('input[name="font_size"]');
			var sizePreview = document.getElementById('lc-size-preview');

			function updateSizePreview() {
				if (!sizePreview) { return; }
				var checked = document.querySelector('input[name="font_size"]:checked');
				if (checked) {
					sizePreview.style.setProperty('--lc-preview-scale', checked.getAttribute('data-lc-scale') || '1');
				}
			}

			sizeRadios.forEach(function (radio) {
				radio.addEventListener('change', updateSizePreview);
			});
			updateSizePreview();
		})();
		</script>
		<?php
	}

	// ------------------------------------------------------------------
	// View Calendar page
	// ------------------------------------------------------------------

	public static function render_preview_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LC Calendar - View Calendar', 'lc-event-calendar' ); ?></h1>
			<p class="description"><?php esc_html_e( 'A live preview of the [lc_calendar] shortcode, using your current event types and Calendar Customizer settings.', 'lc-event-calendar' ); ?></p>
			<div style="max-width:900px;background:#fff;padding:20px;border:1px solid #dcdcde;border-radius:8px;">
				<?php echo LC_Event_Calendar_Calendar::render_shortcode(); ?>
			</div>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// Reference page
	// ------------------------------------------------------------------

	public static function render_reference_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LC Calendar - Reference', 'lc-event-calendar' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Every shortcode, event type, CSS custom property and post meta key this plugin uses. The same table is available on the front end via the [lc_calendar_variables] shortcode.', 'lc-event-calendar' ); ?></p>
			<div style="max-width:900px;background:#fff;padding:20px;border:1px solid #dcdcde;border-radius:8px;">
				<?php echo LC_Event_Calendar_Shortcodes::render_reference(); ?>
			</div>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// Settings page
	// ------------------------------------------------------------------

	/**
	 * Tabbed shell at the bottom of the LC Calendar menu. Updates is the
	 * first (currently only) tab, carrying over everything the old
	 * standalone "Updates" page showed - future settings can be added
	 * here as further tabs without another menu restructure.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tabs = array(
			'updates'         => __( 'Updates', 'lc-event-calendar' ),
			'booking_form'    => __( 'Booking Form', 'lc-event-calendar' ),
			'payment'         => __( 'Payment', 'lc-event-calendar' ),
			'email'           => __( 'Email', 'lc-event-calendar' ),
			'integrations'    => __( 'Integrations', 'lc-event-calendar' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LC Calendar - Settings', 'lc-event-calendar' ); ?></h1>
			<?php self::render_notice(); ?>

			<h2 class="nav-tab-wrapper lc-customizer-tabs">
				<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
					<a href="#" class="nav-tab" data-lc-tab="<?php echo esc_attr( $tab_id ); ?>"><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</h2>

			<div class="lc-customizer-panel" data-lc-panel="updates">
				<?php self::render_settings_updates_tab(); ?>
			</div>
			<div class="lc-customizer-panel" data-lc-panel="booking_form">
				<?php self::render_settings_booking_form_tab(); ?>
			</div>
			<div class="lc-customizer-panel" data-lc-panel="payment">
				<?php self::render_settings_payment_tab(); ?>
			</div>
			<div class="lc-customizer-panel" data-lc-panel="email">
				<?php self::render_settings_email_tab(); ?>
			</div>
			<div class="lc-customizer-panel" data-lc-panel="integrations">
				<?php self::render_settings_integrations_tab(); ?>
			</div>
		</div>
		<style>
			.lc-customizer-panel { background: #fff; border: 1px solid #dcdcde; border-top: none; padding: 4px 20px 1px; }
			.lc-customizer-panel input:disabled, .lc-customizer-panel select:disabled, .lc-customizer-panel textarea:disabled, .lc-customizer-panel button:disabled, .lc-customizer-panel input[readonly] { background-color: #f6f7f7; }
		</style>
		<script>
		(function () {
			var tabs = document.querySelectorAll('.lc-customizer-tabs [data-lc-tab]');
			var panels = document.querySelectorAll('[data-lc-panel]');

			function activate(tabId) {
				tabs.forEach(function (tab) {
					tab.classList.toggle('nav-tab-active', tab.getAttribute('data-lc-tab') === tabId);
				});
				panels.forEach(function (panel) {
					panel.hidden = panel.getAttribute('data-lc-panel') !== tabId;
				});
			}

			tabs.forEach(function (tab) {
				tab.addEventListener('click', function (e) {
					e.preventDefault();
					activate(tab.getAttribute('data-lc-tab'));
				});
			});

			if (tabs.length) {
				var requested = <?php echo wp_json_encode( isset( $_GET['lc_tab'] ) ? sanitize_key( wp_unslash( $_GET['lc_tab'] ) ) : '' ); ?>;
				var match = requested ? document.querySelector('.lc-customizer-tabs [data-lc-tab="' + requested + '"]') : null;
				activate(match ? requested : tabs[0].getAttribute('data-lc-tab'));
			}
		})();
		</script>
		<?php
	}

	/**
	 * The Updates tab's content. Simplified in 2.2.9.8, at Paddy's request,
	 * down to just what's actually needed day to day: installed version,
	 * latest version + its release date, a direct download link for that
	 * latest zip, "Check for updates now", and when it was last checked.
	 * The one-click "Update now" direct installer and the diagnostic
	 * Troubleshooting panel (both from the 2.2.6-2.2.9 saga chasing
	 * WordPress's own update-cache mechanism) are gone - the download link
	 * below is the whole update path now: download the zip, then install
	 * it the normal way via Plugins > Add New > Upload Plugin.
	 */
	private static function render_settings_updates_tab() {
		$last_checked = get_option( 'lc_event_calendar_last_checked' );
		$check_url    = wp_nonce_url(
			add_query_arg( LC_Event_Calendar_Updater::CHECK_ACTION, '1', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) ),
			LC_Event_Calendar_Updater::CHECK_ACTION
		);

		// Clicking "Check for updates now" clears the cache and redirects
		// back here (see class-updater.php::maybe_handle_check_update()),
		// so this read is always a fresh GitHub call right after that
		// button is used, not a stale cached one.
		$release_info = LC_Event_Calendar_Updater::get_latest_release_info();
		$download_url = LC_Event_Calendar_Updater::get_latest_download_url();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Installed version', 'lc-event-calendar' ); ?></th>
				<td><?php echo esc_html( LC_EVENT_CALENDAR_VERSION ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Latest version on GitHub', 'lc-event-calendar' ); ?></th>
				<td>
					<?php if ( $release_info['found'] ) : ?>
						<a href="<?php echo esc_url( $release_info['html_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $release_info['version'] ); ?></a>
						<?php if ( version_compare( $release_info['version'], LC_EVENT_CALENDAR_VERSION, '>' ) ) : ?>
							<strong style="color:#b32d2e;"> &#8212; <?php esc_html_e( 'newer than what\'s installed', 'lc-event-calendar' ); ?></strong>
						<?php elseif ( version_compare( $release_info['version'], LC_EVENT_CALENDAR_VERSION, '<' ) ) : ?>
							<strong style="color:#996800;"> &#8212; <?php esc_html_e( 'older than what\'s installed (this site is ahead of GitHub)', 'lc-event-calendar' ); ?></strong>
						<?php else : ?>
							<strong style="color:#1a7d33;"> &#8212; <?php esc_html_e( 'you\'re up to date', 'lc-event-calendar' ); ?></strong>
						<?php endif; ?>
					<?php else : ?>
						<?php esc_html_e( 'Not available.', 'lc-event-calendar' ); ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Released', 'lc-event-calendar' ); ?></th>
				<td>
					<?php if ( $release_info['found'] && $release_info['published_at'] ) : ?>
						<?php $release_ts = strtotime( $release_info['published_at'] ); ?>
						<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $release_ts ) ); ?>
						<?php
						printf(
							/* translators: %s: human-readable time since release, e.g. "3 days" */
							' (' . esc_html__( '%s ago', 'lc-event-calendar' ) . ')',
							esc_html( human_time_diff( $release_ts, time() ) )
						);
						?>
					<?php else : ?>
						&#8212;
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Last checked', 'lc-event-calendar' ); ?></th>
				<td>
					<?php
					if ( $last_checked ) {
						printf(
							/* translators: %s: human-readable time since last check, e.g. "3 hours" */
							esc_html__( '%s ago', 'lc-event-calendar' ),
							esc_html( human_time_diff( (int) $last_checked, time() ) )
						);
					} else {
						esc_html_e( 'Not checked yet.', 'lc-event-calendar' );
					}
					?>
				</td>
			</tr>
		</table>

		<?php if ( ! $release_info['found'] && $release_info['error'] ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $release_info['error'] ); ?></p></div>
		<?php endif; ?>

		<p>
			<?php if ( $download_url ) : ?>
				<a href="<?php echo esc_url( $download_url ); ?>" class="button button-primary"><?php esc_html_e( 'Download Latest Version', 'lc-event-calendar' ); ?></a>
			<?php else : ?>
				<button type="button" class="button button-primary" disabled="disabled"><?php esc_html_e( 'Download Latest Version', 'lc-event-calendar' ); ?></button>
			<?php endif; ?>
			<a href="<?php echo esc_url( $check_url ); ?>" class="button"><?php esc_html_e( 'Check for updates now', 'lc-event-calendar' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Settings > Booking Form: which fields the [lc_ticket_booking]
	 * front-end form asks for. Name and email are always collected and
	 * aren't shown here as a setting; phone/date of birth/address can each
	 * be off, optional or required, and any number of custom fields can be
	 * added on top of those. A live preview on the right re-renders as
	 * every control changes, so it's obvious what the public form will
	 * actually look like before saving - reusing the same add/remove-row
	 * repeater pattern already used for ticket types and session dates.
	 */
	private static function render_settings_booking_form_tab() {
		$settings = LC_Event_Calendar_Tickets::get_booking_form_settings();

		$field_labels = array(
			'phone'   => __( 'Phone', 'lc-event-calendar' ),
			'dob'     => __( 'Date of Birth', 'lc-event-calendar' ),
			'address' => __( 'Address', 'lc-event-calendar' ),
		);

		$type_labels = array(
			'text'     => __( 'Text', 'lc-event-calendar' ),
			'textarea' => __( 'Paragraph', 'lc-event-calendar' ),
			'checkbox' => __( 'Checkbox', 'lc-event-calendar' ),
			'select'   => __( 'Dropdown', 'lc-event-calendar' ),
		);
		?>
		<p class="description"><?php esc_html_e( 'Controls what the public booking form (the [lc_ticket_booking] shortcode, placed on an event\'s own page) asks a visitor for. This applies everywhere the shortcode is used - it isn\'t set per event.', 'lc-event-calendar' ); ?></p>

		<div class="lc-booking-form-customizer">
			<form method="post" id="lc-booking-form-settings-form">
				<?php wp_nonce_field( self::BOOKING_FORM_NONCE, self::BOOKING_FORM_NONCE . '_nonce' ); ?>
				<input type="hidden" name="lc_event_calendar_booking_form_submit" value="1" />

				<h3><?php esc_html_e( 'Built-in fields', 'lc-event-calendar' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Name and Email are always collected, so they\'re not listed here.', 'lc-event-calendar' ); ?></p>
				<table class="form-table lc-booking-form-fields-table" role="presentation">
					<?php foreach ( $field_labels as $field_key => $field_label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $field_label ); ?></th>
							<td class="lc-field-state-group" data-lc-field="<?php echo esc_attr( $field_key ); ?>">
								<?php foreach ( array( 'off' => __( 'Off', 'lc-event-calendar' ), 'optional' => __( 'Optional', 'lc-event-calendar' ), 'required' => __( 'Required', 'lc-event-calendar' ) ) as $state => $state_label ) : ?>
									<label class="lc-field-state-option">
										<input type="radio" name="lc_field_<?php echo esc_attr( $field_key ); ?>" value="<?php echo esc_attr( $state ); ?>" class="lc-booking-preview-input" <?php checked( $settings['fields'][ $field_key ], $state ); ?> />
										<?php echo esc_html( $state_label ); ?>
									</label>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h3><?php esc_html_e( 'Custom fields', 'lc-event-calendar' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Anything extra you want to ask, e.g. "Dietary requirements" or "Emergency contact".', 'lc-event-calendar' ); ?></p>
				<div class="lc-custom-field-rows">
					<?php foreach ( $settings['custom'] as $custom_field ) : ?>
						<?php self::render_custom_field_row( $custom_field, $type_labels ); ?>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button lc-add-custom-field-row"><?php esc_html_e( 'Add Field', 'lc-event-calendar' ); ?></button>
				<template id="lc-custom-field-row-template">
					<?php self::render_custom_field_row( array(), $type_labels ); ?>
				</template>

				<p style="margin-top:20px;"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Booking Form Settings', 'lc-event-calendar' ); ?></button></p>
			</form>

			<div class="lc-booking-form-preview">
				<h3><?php esc_html_e( 'Preview', 'lc-event-calendar' ); ?></h3>
				<p class="description"><?php esc_html_e( 'What a visitor will see. Ticket Type and Date are always part of the form (Date only shows for a recurring event) - this preview focuses on the fields below them, which is what this page controls.', 'lc-event-calendar' ); ?></p>
				<div id="lc-booking-form-preview-body"></div>
			</div>
		</div>

		<style>
			.lc-booking-form-customizer { display: flex; gap: 32px; align-items: flex-start; flex-wrap: wrap; margin-top: 12px; }
			.lc-booking-form-customizer form { flex: 1 1 420px; min-width: 320px; }
			.lc-field-state-group { display: flex; gap: 16px; }
			.lc-field-state-option { display: inline-flex; align-items: center; gap: 4px; font-weight: normal; }
			.lc-custom-field-row { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; padding: 10px; margin-bottom: 8px; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 4px; }
			.lc-custom-field-row label { display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 12px; }
			.lc-custom-field-row .lc-checkbox-label { display: inline-flex; flex-direction: row; align-items: center; gap: 6px; font-weight: normal; margin-top: 18px; }
			.lc-custom-field-options { display: none; }
			.lc-custom-field-row[data-lc-type="select"] .lc-custom-field-options { display: flex; }
			.lc-booking-form-preview { flex: 1 1 340px; min-width: 300px; max-width: 460px; background: #f3f4f6; border-radius: 8px; padding: 20px; position: sticky; top: 40px; }
			.lc-booking-form-preview h3 { margin-top: 0; }
			.lc-bfp-field { margin-bottom: 14px; }
			.lc-bfp-field label { display: block; font-weight: 700; font-size: 13px; margin-bottom: 4px; color: #111827; }
			.lc-bfp-field .lc-bfp-optional { font-weight: 400; color: #6b7280; }
			.lc-bfp-field input, .lc-bfp-field select, .lc-bfp-field textarea { width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 4px; background: #fff; }
			.lc-bfp-empty { color: #6b7280; font-style: italic; }
			/* A site's own theme/admin CSS can style every <select> with its own
			   background-image "arrow", and if that CSS doesn't also set
			   background-repeat: no-repeat, an unusually tall select (or, on some
			   Windows setups, even a normal one) tiles that arrow repeatedly
			   instead of showing one. Forcing our own single arrow here, the same
			   way the calendar's weekday header was made theme-proof in 2.2.2,
			   makes every select this tab renders immune to that regardless of
			   what the site's own theme does. */
			.lc-bfp-field select,
			.lc-custom-field-row select {
				appearance: none !important;
				-webkit-appearance: none !important;
				-moz-appearance: none !important;
				background-color: #fff !important;
				background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%23646970' d='M0 0l6 8 6-8z'/%3E%3C/svg%3E") !important;
				background-repeat: no-repeat !important;
				background-position: right 10px center !important;
				background-size: 12px 8px !important;
				padding-right: 30px !important;
			}
			.lc-bfp-field select:disabled {
				background-color: #f6f7f7 !important;
			}
		</style>

		<script>
		(function () {
			var form = document.getElementById('lc-booking-form-settings-form');
			var rowsContainer = document.querySelector('.lc-custom-field-rows');
			var addButton = document.querySelector('.lc-add-custom-field-row');
			var template = document.getElementById('lc-custom-field-row-template');
			var previewBody = document.getElementById('lc-booking-form-preview-body');

			if (!form || !previewBody) {
				return;
			}

			function updateRowType( row ) {
				var typeSelect = row.querySelector('.lc-custom-field-type');
				if (typeSelect) {
					row.setAttribute('data-lc-type', typeSelect.value);
				}
			}

			if (addButton && rowsContainer && template) {
				addButton.addEventListener('click', function () {
					var clone = template.content ? template.content.cloneNode(true) : null;
					if (clone) {
						rowsContainer.appendChild(clone);
						renderPreview();
					}
				});
			}

			if (rowsContainer) {
				rowsContainer.addEventListener('click', function (event) {
					if (event.target && event.target.classList.contains('lc-remove-row')) {
						var row = event.target.closest('.lc-custom-field-row');
						if (row) {
							row.remove();
							renderPreview();
						}
					}
				});
				rowsContainer.querySelectorAll('.lc-custom-field-row').forEach(updateRowType);
			}

			function fieldStateFor( key ) {
				var checked = form.querySelector('input[name="lc_field_' + key + '"]:checked');
				return checked ? checked.value : 'off';
			}

			function escapeHtml( text ) {
				var div = document.createElement('div');
				div.textContent = text || '';
				return div.innerHTML;
			}

			function renderPreview() {
				var html = '';
				var labels = <?php echo wp_json_encode( $field_labels ); ?>;

				['phone', 'dob', 'address'].forEach(function (key) {
					var state = fieldStateFor(key);
					if ('off' === state) {
						return;
					}
					var optionalTag = ('optional' === state) ? ' <span class="lc-bfp-optional">(<?php echo esc_js( __( 'optional', 'lc-event-calendar' ) ); ?>)</span>' : '';
					var inputHtml = 'address' === key ? '<textarea rows="2" disabled></textarea>' : ('dob' === key ? '<input type="date" disabled />' : '<input type="text" disabled />');
					html += '<div class="lc-bfp-field"><label>' + escapeHtml(labels[key]) + optionalTag + '</label>' + inputHtml + '</div>';
				});

				var rows = rowsContainer ? rowsContainer.querySelectorAll('.lc-custom-field-row') : [];
				rows.forEach(function (row) {
					var label = (row.querySelector('.lc-custom-field-label') || {}).value || '';
					if (!label) {
						return;
					}
					var type = (row.querySelector('.lc-custom-field-type') || {}).value || 'text';
					var required = !!(row.querySelector('.lc-custom-field-required') || {}).checked;
					var optionalTag = !required ? ' <span class="lc-bfp-optional">(<?php echo esc_js( __( 'optional', 'lc-event-calendar' ) ); ?>)</span>' : '';
					var inputHtml;

					if ('textarea' === type) {
						inputHtml = '<textarea rows="2" disabled></textarea>';
					} else if ('select' === type) {
						inputHtml = '<select disabled><option><?php echo esc_js( __( '- Select -', 'lc-event-calendar' ) ); ?></option></select>';
					} else if ('checkbox' === type) {
						inputHtml = '<label style="flex-direction:row;align-items:center;gap:6px;font-weight:400;"><input type="checkbox" disabled /> ' + escapeHtml(label) + '</label>';
						html += '<div class="lc-bfp-field">' + inputHtml + '</div>';
						return;
					} else {
						inputHtml = '<input type="text" disabled />';
					}

					html += '<div class="lc-bfp-field"><label>' + escapeHtml(label) + optionalTag + '</label>' + inputHtml + '</div>';
				});

				previewBody.innerHTML = html || '<p class="lc-bfp-empty"><?php echo esc_js( __( 'No extra fields - just Name and Email.', 'lc-event-calendar' ) ); ?></p>';
			}

			form.addEventListener('change', function ( event ) {
				if (event.target.classList.contains('lc-custom-field-type')) {
					updateRowType(event.target.closest('.lc-custom-field-row'));
				}
				renderPreview();
			});
			form.addEventListener('input', renderPreview);

			renderPreview();
		})();
		</script>
		<?php
	}

	private static function render_custom_field_row( array $field, array $type_labels ) {
		$key      = $field['key'] ?? '';
		$label    = $field['label'] ?? '';
		$type     = $field['type'] ?? 'text';
		$options  = $field['options'] ?? '';
		$required = ! empty( $field['required'] );
		?>
		<div class="lc-custom-field-row" data-lc-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="lc_custom_key[]" value="<?php echo esc_attr( $key ); ?>" />
			<label><?php esc_html_e( 'Label', 'lc-event-calendar' ); ?>
				<input type="text" name="lc_custom_label[]" class="lc-custom-field-label" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php esc_attr_e( 'e.g. Dietary requirements', 'lc-event-calendar' ); ?>" />
			</label>
			<label><?php esc_html_e( 'Type', 'lc-event-calendar' ); ?>
				<select name="lc_custom_type[]" class="lc-custom-field-type">
					<?php foreach ( $type_labels as $type_key => $type_label ) : ?>
						<option value="<?php echo esc_attr( $type_key ); ?>" <?php selected( $type, $type_key ); ?>><?php echo esc_html( $type_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="lc-custom-field-options"><?php esc_html_e( 'Options (comma separated)', 'lc-event-calendar' ); ?>
				<input type="text" name="lc_custom_options[]" value="<?php echo esc_attr( $options ); ?>" placeholder="<?php esc_attr_e( 'e.g. Yes, No', 'lc-event-calendar' ); ?>" />
			</label>
			<label class="lc-checkbox-label">
				<input type="checkbox" name="lc_custom_required[]" value="1" class="lc-custom-field-required" <?php checked( $required ); ?> />
				<?php esc_html_e( 'Required', 'lc-event-calendar' ); ?>
			</label>
			<button type="button" class="button lc-remove-row"><?php esc_html_e( 'Remove', 'lc-event-calendar' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Settings > Payment: this site's own Stripe keys, plus (folded in
	 * from the old standalone "Payment Requests" tab in 2.3.3) the bank
	 * transfer details a Pay Later event's payment-request email falls
	 * back to. Each site running this plugin is its own client with its
	 * own Stripe account, so the keys are a site-wide setting entered
	 * here, never something this plugin ships with or shares between
	 * sites. Since 2.3.1, saving both keys here is what actually switches
	 * on real card payment - see
	 * LC_Event_Calendar_Tickets::create_stripe_checkout_session() and
	 * stripe_configured(). The payment-request email's own subject/body
	 * are edited from Settings > Email instead (since 2.3.3) - see
	 * render_settings_email_tab().
	 */
	private static function render_settings_payment_tab() {
		$stripe      = LC_Event_Calendar_Tickets::get_stripe_settings();
		$has_secret  = '' !== $stripe['secret_key'];
		$has_webhook = '' !== $stripe['webhook_secret'];
		$webhook_url = rest_url( 'lc/v1/stripe-webhook' );
		$bank        = LC_Event_Calendar_Tickets::get_payment_request_settings();
		?>
		<p class="description"><?php esc_html_e( 'Your own Stripe account\'s API keys, so card payments on this site\'s ticket bookings go straight to your own Stripe balance. Each site running this plugin uses its own keys here - nothing is shared between sites.', 'lc-event-calendar' ); ?></p>
		<div class="notice notice-info inline" style="margin: 12px 0;">
			<p><?php esc_html_e( 'A paid ticket type\'s "Pay Now with Card" button (and an Online Payment event\'s "Send a payment request" email) starts working automatically on this site as soon as both the Publishable Key and Secret Key below are saved, with nothing else to switch on.', 'lc-event-calendar' ); ?></p>
		</div>
		<form method="post">
			<?php wp_nonce_field( self::PAYMENT_NONCE, self::PAYMENT_NONCE . '_nonce' ); ?>
			<input type="hidden" name="lc_event_calendar_payment_submit" value="1" />

			<h3><?php esc_html_e( 'Stripe', 'lc-event-calendar' ); ?></h3>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lc-stripe-publishable-key"><?php esc_html_e( 'Publishable Key', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="text" id="lc-stripe-publishable-key" name="lc_stripe_publishable_key" value="<?php echo esc_attr( $stripe['publishable_key'] ); ?>" class="regular-text" autocomplete="off" placeholder="pk_live_..." />
						<p class="description"><?php esc_html_e( 'Starts with pk_ - safe to show on screen, this is the key Stripe itself is designed to expose.', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-stripe-secret-key"><?php esc_html_e( 'Secret Key', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="password" id="lc-stripe-secret-key" name="lc_stripe_secret_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $has_secret ? __( 'Saved - leave blank to keep it', 'lc-event-calendar' ) : 'sk_live_...' ); ?>" />
						<p class="description">
							<?php if ( $has_secret ) : ?>
								<?php esc_html_e( 'A secret key is currently saved. It\'s never shown again once saved - leave this blank to keep it, or enter a new one to replace it.', 'lc-event-calendar' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'Starts with sk_ - keep this private. Once saved, it won\'t be shown on screen again.', 'lc-event-calendar' ); ?>
							<?php endif; ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-stripe-webhook-secret"><?php esc_html_e( 'Webhook Signing Secret', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="password" id="lc-stripe-webhook-secret" name="lc_stripe_webhook_secret" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $has_webhook ? __( 'Saved - leave blank to keep it', 'lc-event-calendar' ) : 'whsec_...' ); ?>" />
						<p class="description">
							<?php
							printf(
								/* translators: %s: the webhook URL to paste into Stripe */
								esc_html__( 'Optional, but recommended - makes sure a booking still gets marked paid even if the customer closes their browser before returning to this site. In Stripe\'s dashboard, add a webhook endpoint pointed at %s listening for the "checkout.session.completed" event, then paste the signing secret Stripe gives you here.', 'lc-event-calendar' ),
								'<code>' . esc_html( $webhook_url ) . '</code>'
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<h3><?php esc_html_e( 'Bank transfer details', 'lc-event-calendar' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Shown in the payment-request email for a Pay Later event (edit that email itself from Settings > Email). Leave blank to only show your reference note below.', 'lc-event-calendar' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lc-pr-bank-account-name"><?php esc_html_e( 'Account Name', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-pr-bank-account-name" name="lc_pr_bank_account_name" value="<?php echo esc_attr( $bank['bank_account_name'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-pr-bank-sort-code"><?php esc_html_e( 'Sort Code', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-pr-bank-sort-code" name="lc_pr_bank_sort_code" value="<?php echo esc_attr( $bank['bank_sort_code'] ); ?>" class="regular-text" placeholder="00-00-00" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-pr-bank-account-number"><?php esc_html_e( 'Account Number', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-pr-bank-account-number" name="lc_pr_bank_account_number" value="<?php echo esc_attr( $bank['bank_account_number'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-pr-bank-reference-note"><?php esc_html_e( 'Reference Note', 'lc-event-calendar' ); ?></label></th>
					<td><textarea id="lc-pr-bank-reference-note" name="lc_pr_bank_reference_note" rows="2" class="large-text"><?php echo esc_textarea( $bank['bank_reference_note'] ); ?></textarea></td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Payment Settings', 'lc-event-calendar' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Settings > Integrations: hooks this plugin into a site's own theme /
	 * page-builder setup with no code snippet, e.g. for a site moving off
	 * an older snippets-based build of this calendar. Every option is
	 * blank/off by default, so nothing changes on a site until
	 * someone fills it in. Stored by LC_Event_Calendar_Integrations.
	 */
	private static function render_settings_integrations_tab() {
		$settings = LC_Event_Calendar_Integrations::get_settings();
		$types    = LC_Event_Calendar_Event_Types::get_types();
		$status   = LC_Event_Calendar_Event_Status::settings();
		$mode     = $settings['event_status_mode'];
		?>
		<form method="post">
			<?php wp_nonce_field( self::INTEGRATIONS_NONCE, self::INTEGRATIONS_NONCE . '_nonce' ); ?>

			<h2><?php esc_html_e( 'Elementor date ordering', 'lc-event-calendar' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Elementor\'s own "Date" order on a Loop Grid or Loop Carousel only ever means the publish date. List a Query ID here to sort that widget by each event\'s real start date instead, earliest first. Recurring events have no single start date, so they stay in the list but sort after the dated ones.', 'lc-event-calendar' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lc_int_query_ids"><?php esc_html_e( 'Query ID(s)', 'lc-event-calendar' ); ?></label></th>
					<td>
						<textarea id="lc_int_query_ids" name="lc_int_query_ids" rows="3" class="regular-text" placeholder="start-date-order"><?php echo esc_textarea( $settings['query_ids'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line, or comma-separated. Then in Elementor, edit the widget, open its Query section and type the same text into Query ID (not the CSS ID field under Advanced, and without a "#").', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( '"Upcoming" tag', 'lc-event-calendar' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Automatically tags every event with an "upcoming" term while it still has a date to come, and removes the tag once it has passed. Use it to filter a Loop Grid or Carousel to upcoming or past events. Re-checked when an event is saved, once a day, and for the whole site whenever these settings are saved.', 'lc-event-calendar' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Tagging', 'lc-event-calendar' ); ?></th>
					<td>
						<p><label><input type="radio" class="lc-int-status-mode" name="lc_int_event_status_mode" value="off" <?php checked( $mode, 'off' ); ?> /> <?php esc_html_e( 'Off (default)', 'lc-event-calendar' ); ?></label></p>
						<p><label><input type="radio" class="lc-int-status-mode" name="lc_int_event_status_mode" value="own" <?php checked( $mode, 'own' ); ?> /> <?php esc_html_e( 'On, using this plugin\'s own "Event Status" taxonomy', 'lc-event-calendar' ); ?></label></p>
						<p><label><input type="radio" class="lc-int-status-mode" name="lc_int_event_status_mode" value="existing" <?php checked( $mode, 'existing' ); ?> /> <?php esc_html_e( 'On, using a taxonomy and term that already exist on this site', 'lc-event-calendar' ); ?></label></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lc_int_event_status_taxonomy"><?php esc_html_e( 'Existing taxonomy slug', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc_int_event_status_taxonomy" class="lc-int-existing-field" name="lc_int_event_status_taxonomy" value="<?php echo esc_attr( $settings['event_status_taxonomy'] ); ?>" placeholder="event-status" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lc_int_event_status_term"><?php esc_html_e( 'Existing term slug', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc_int_event_status_term" class="lc-int-existing-field" name="lc_int_event_status_term" value="<?php echo esc_attr( $settings['event_status_term'] ); ?>" placeholder="upcoming" /></td>
				</tr>
				<?php if ( $status['enabled'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Currently tagging with', 'lc-event-calendar' ); ?></th>
						<td>
							<code><?php echo esc_html( $status['taxonomy'] ); ?></code> / <code><?php echo esc_html( $status['term'] ); ?></code>
							<?php if ( ! taxonomy_exists( $status['taxonomy'] ) ) : ?>
								<p class="description" style="color:#b32d2e;"><?php esc_html_e( 'This taxonomy is not registered on this site, so nothing is being tagged. Check the slug.', 'lc-event-calendar' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endif; ?>
			</table>

			<h2><?php esc_html_e( 'Calendar links', 'lc-event-calendar' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Clicking an entry on the calendar opens that event\'s own page. To send every entry of one event type somewhere else instead, such as a shared Workshops page, enter that address here. Leave blank to keep each event\'s own page.', 'lc-event-calendar' ); ?></p>
			<table class="form-table" role="presentation">
				<?php if ( empty( $types ) ) : ?>
					<tr><td><?php esc_html_e( 'Create an event type first.', 'lc-event-calendar' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $types as $post_type => $type ) : ?>
					<tr>
						<th scope="row"><label for="lc_int_calendar_url_<?php echo esc_attr( $post_type ); ?>"><?php echo esc_html( $type['label'] ?? $post_type ); ?></label></th>
						<td><input type="url" class="regular-text" id="lc_int_calendar_url_<?php echo esc_attr( $post_type ); ?>" name="lc_int_calendar_urls[<?php echo esc_attr( $post_type ); ?>]" value="<?php echo esc_attr( $settings['calendar_urls'][ $post_type ] ?? '' ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" /></td>
					</tr>
				<?php endforeach; ?>
			</table>

			<p class="submit"><button type="submit" name="lc_event_calendar_integrations_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save Integration Settings', 'lc-event-calendar' ); ?></button></p>
		</form>

		<script>
		(function () {
			var radios = document.querySelectorAll('.lc-int-status-mode');
			var fields = document.querySelectorAll('.lc-int-existing-field');

			function sync() {
				var checked = document.querySelector('.lc-int-status-mode:checked');
				var existing = checked && 'existing' === checked.value;
				fields.forEach(function (field) { field.readOnly = ! existing; });
			}

			radios.forEach(function (radio) { radio.addEventListener('change', sync); });
			sync();
		})();
		</script>
		<?php
	}

	/**
	 * Settings > Email (since 2.3.1; a Type select replacing the old
	 * single "Use SMTP" checkbox since 2.3.2) - how this site's emails
	 * (payment requests included) actually get sent, instead of relying
	 * on the server's own local mail function, which many hosts block or
	 * land straight in spam: the server default, a real SMTP server, or a
	 * direct API connection to one of a handful of transactional email
	 * providers. See LC_Event_Calendar_Mailer::configure_smtp() (SMTP)
	 * and ::maybe_send_via_api() (the API providers).
	 */
	private static function render_settings_email_tab() {
		$settings     = LC_Event_Calendar_Tickets::get_email_settings();
		$has_password = '' !== $settings['password'];
		$test_url     = wp_nonce_url(
			add_query_arg( 'lc_send_test_email', '1', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' ) ),
			self::TEST_EMAIL_NONCE
		);

		$types = array(
			'default'  => __( 'Default (server mail function)', 'lc-event-calendar' ),
			'smtp'     => __( 'Other SMTP', 'lc-event-calendar' ),
			'sendgrid' => __( 'SendGrid', 'lc-event-calendar' ),
			'mailgun'  => __( 'Mailgun', 'lc-event-calendar' ),
			'brevo'    => __( 'Brevo', 'lc-event-calendar' ),
			'postmark' => __( 'Postmark', 'lc-event-calendar' ),
			'smtp2go'  => __( 'SMTP2GO', 'lc-event-calendar' ),
		);

		$key_placeholder = static function ( $has_value ) {
			return $has_value ? __( 'Saved - leave blank to keep it', 'lc-event-calendar' ) : '';
		};
		?>
		<p class="description"><?php esc_html_e( 'Choose how this site sends email. Each provider talks directly to its own API using an API key rather than an SMTP connection - only pick "Other SMTP" if your provider isn\'t listed here.', 'lc-event-calendar' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( self::EMAIL_NONCE, self::EMAIL_NONCE . '_nonce' ); ?>
			<input type="hidden" name="lc_event_calendar_email_submit" value="1" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lc-email-type"><?php esc_html_e( 'Type', 'lc-event-calendar' ); ?></label></th>
					<td>
						<select id="lc-email-type" name="lc_email_type">
							<?php foreach ( $types as $type_value => $type_label ) : ?>
								<option value="<?php echo esc_attr( $type_value ); ?>" <?php selected( $settings['type'], $type_value ); ?>><?php echo esc_html( $type_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>

				<tr data-lc-email-group="smtp">
					<th scope="row"><label for="lc-email-host"><?php esc_html_e( 'SMTP Host', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-email-host" name="lc_email_host" value="<?php echo esc_attr( $settings['host'] ); ?>" class="regular-text" placeholder="smtp.example.com" /></td>
				</tr>
				<tr data-lc-email-group="smtp">
					<th scope="row"><label for="lc-email-port"><?php esc_html_e( 'Port', 'lc-event-calendar' ); ?></label></th>
					<td><input type="number" id="lc-email-port" name="lc_email_port" value="<?php echo esc_attr( $settings['port'] ); ?>" min="1" style="width:90px;" /></td>
				</tr>
				<tr data-lc-email-group="smtp">
					<th scope="row"><label for="lc-email-encryption"><?php esc_html_e( 'Encryption', 'lc-event-calendar' ); ?></label></th>
					<td>
						<select id="lc-email-encryption" name="lc_email_encryption">
							<option value="tls" <?php selected( $settings['encryption'], 'tls' ); ?>>TLS</option>
							<option value="ssl" <?php selected( $settings['encryption'], 'ssl' ); ?>>SSL</option>
							<option value="none" <?php selected( $settings['encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'lc-event-calendar' ); ?></option>
						</select>
					</td>
				</tr>
				<tr data-lc-email-group="smtp">
					<th scope="row"><label for="lc-email-username"><?php esc_html_e( 'Username', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-email-username" name="lc_email_username" value="<?php echo esc_attr( $settings['username'] ); ?>" class="regular-text" autocomplete="off" /></td>
				</tr>
				<tr data-lc-email-group="smtp">
					<th scope="row"><label for="lc-email-password"><?php esc_html_e( 'Password', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-password" name="lc_email_password" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( $has_password ) ); ?>" /></td>
				</tr>

				<tr data-lc-email-group="sendgrid">
					<th scope="row"><label for="lc-email-sendgrid-key"><?php esc_html_e( 'SendGrid API Key', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-sendgrid-key" name="lc_email_sendgrid_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( '' !== $settings['sendgrid_api_key'] ) ); ?>" /></td>
				</tr>

				<tr data-lc-email-group="mailgun">
					<th scope="row"><label for="lc-email-mailgun-key"><?php esc_html_e( 'Mailgun API Key', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-mailgun-key" name="lc_email_mailgun_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( '' !== $settings['mailgun_api_key'] ) ); ?>" /></td>
				</tr>
				<tr data-lc-email-group="mailgun">
					<th scope="row"><label for="lc-email-mailgun-domain"><?php esc_html_e( 'Mailgun Domain', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-email-mailgun-domain" name="lc_email_mailgun_domain" value="<?php echo esc_attr( $settings['mailgun_domain'] ); ?>" class="regular-text" placeholder="mg.example.com" /></td>
				</tr>
				<tr data-lc-email-group="mailgun">
					<th scope="row"><label for="lc-email-mailgun-region"><?php esc_html_e( 'Mailgun Region', 'lc-event-calendar' ); ?></label></th>
					<td>
						<select id="lc-email-mailgun-region" name="lc_email_mailgun_region">
							<option value="us" <?php selected( $settings['mailgun_region'], 'us' ); ?>><?php esc_html_e( 'US', 'lc-event-calendar' ); ?></option>
							<option value="eu" <?php selected( $settings['mailgun_region'], 'eu' ); ?>><?php esc_html_e( 'EU', 'lc-event-calendar' ); ?></option>
						</select>
					</td>
				</tr>

				<tr data-lc-email-group="brevo">
					<th scope="row"><label for="lc-email-brevo-key"><?php esc_html_e( 'Brevo API Key', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-brevo-key" name="lc_email_brevo_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( '' !== $settings['brevo_api_key'] ) ); ?>" /></td>
				</tr>

				<tr data-lc-email-group="postmark">
					<th scope="row"><label for="lc-email-postmark-key"><?php esc_html_e( 'Postmark Server API Token', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-postmark-key" name="lc_email_postmark_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( '' !== $settings['postmark_api_key'] ) ); ?>" /></td>
				</tr>

				<tr data-lc-email-group="smtp2go">
					<th scope="row"><label for="lc-email-smtp2go-key"><?php esc_html_e( 'SMTP2GO API Key', 'lc-event-calendar' ); ?></label></th>
					<td><input type="password" id="lc-email-smtp2go-key" name="lc_email_smtp2go_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $key_placeholder( '' !== $settings['smtp2go_api_key'] ) ); ?>" /></td>
				</tr>

				<tr>
					<th scope="row"><label for="lc-email-from-name"><?php esc_html_e( 'From Name', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc-email-from-name" name="lc_email_from_name" value="<?php echo esc_attr( $settings['from_name'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lc-email-from-email"><?php esc_html_e( 'From Email', 'lc-event-calendar' ); ?></label></th>
					<td><input type="email" id="lc-email-from-email" name="lc_email_from_email" value="<?php echo esc_attr( $settings['from_email'] ); ?>" class="regular-text" /></td>
				</tr>
			</table>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Email Settings', 'lc-event-calendar' ); ?></button>
				<a href="<?php echo esc_url( $test_url ); ?>" class="button"><?php esc_html_e( 'Send Test Email', 'lc-event-calendar' ); ?></a>
			</p>
		</form>
		<script>
		(function () {
			var typeSelect = document.getElementById('lc-email-type');
			var groups = document.querySelectorAll('[data-lc-email-group]');

			function updateEmailType() {
				if (!typeSelect) { return; }
				groups.forEach(function (row) {
					row.hidden = row.getAttribute('data-lc-email-group') !== typeSelect.value;
				});
			}

			if (typeSelect) {
				updateEmailType();
				typeSelect.addEventListener('change', updateEmailType);
			}
		})();
		</script>

		<h2 style="margin-top:24px;"><?php esc_html_e( 'Email templates', 'lc-event-calendar' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Click a template below to open it. Click a variable to insert it wherever your cursor last was, in the Subject field or the body.', 'lc-event-calendar' ); ?></p>

		<?php
		self::render_email_template_section(
			'payment_request',
			__( 'Payment Request', 'lc-event-calendar' ),
			__( 'Sent when staff choose "Send a payment request" on Add Booking, or "Send again" on Sold Tickets.', 'lc-event-calendar' ),
			true
		);
		self::render_email_template_section(
			'booking_confirmation',
			__( 'Booking Confirmation', 'lc-event-calendar' ),
			__( 'Sent the moment a booking is created already fully paid - a Free booking, or an Add Booking entry marked "Already paid". Never sent for one that\'s still Pending or Payment Requested.', 'lc-event-calendar' )
		);
		self::render_email_template_section(
			'payment_confirmation',
			__( 'Payment Confirmation', 'lc-event-calendar' ),
			__( 'Sent any time a booking\'s payment actually goes through - a successful Stripe payment, or staff marking a booking "Already paid".', 'lc-event-calendar' )
		);
		?>

		<style>
		.lc-email-template { border: 1px solid #dcdcde; border-radius: 4px; margin-bottom: 12px; background: #fff; }
		.lc-email-template-toggle { display: flex; justify-content: space-between; align-items: center; width: 100%; text-align: left; background: #f6f7f7; border: none; padding: 12px 16px; font-size: 14px; font-weight: 600; cursor: pointer; }
		.lc-email-template-toggle:after { content: '+'; font-weight: 400; font-size: 18px; }
		.lc-email-template-toggle[aria-expanded="true"]:after { content: '\2212'; }
		.lc-email-template-panel { padding: 16px; border-top: 1px solid #dcdcde; }
		.lc-email-template-vars { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 14px; }
		.lc-email-template-vars button { font-size: 12px; }
		.lc-email-template-vars button code { margin-left: 2px; }
		</style>
		<script>
		(function () {
			function insertAtInputCursor(el, text) {
				var start = (el.selectionStart !== undefined) ? el.selectionStart : el.value.length;
				var end = (el.selectionEnd !== undefined) ? el.selectionEnd : el.value.length;
				el.value = el.value.slice(0, start) + text + el.value.slice(end);
				var pos = start + text.length;
				el.focus();
				if (el.setSelectionRange) { el.setSelectionRange(pos, pos); }
			}

			function whenEditorReady(id, cb, tries) {
				tries = tries || 0;
				if (window.tinymce && tinymce.get(id)) {
					cb(tinymce.get(id));
				} else if (tries < 20) {
					setTimeout(function () { whenEditorReady(id, cb, tries + 1); }, 250);
				}
			}

			document.querySelectorAll('.lc-email-template').forEach(function (section) {
				var key          = section.getAttribute('data-lc-template');
				var toggle       = section.querySelector('.lc-email-template-toggle');
				var panel        = section.querySelector('.lc-email-template-panel');
				var subjectInput = section.querySelector('.lc-email-template-subject');
				var editorId     = 'lc_template_body_' + key;
				var state        = { lastFocused: 'body' };

				if (toggle && panel) {
					toggle.addEventListener('click', function () {
						var isOpen = 'true' === toggle.getAttribute('aria-expanded');
						toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
						panel.hidden = isOpen;
					});
				}

				if (subjectInput) {
					subjectInput.addEventListener('focus', function () { state.lastFocused = 'subject'; });
				}

				var bodyTextarea = document.getElementById(editorId);
				if (bodyTextarea) {
					bodyTextarea.addEventListener('focus', function () { state.lastFocused = 'body'; });
				}
				whenEditorReady(editorId, function (editor) {
					editor.on('focus', function () { state.lastFocused = 'body'; });
				});

				section.querySelectorAll('.lc-email-template-vars button').forEach(function (btn) {
					btn.addEventListener('click', function (event) {
						event.preventDefault();
						var tag = btn.getAttribute('data-lc-tag');

						if ('subject' === state.lastFocused && subjectInput) {
							insertAtInputCursor(subjectInput, tag);
							return;
						}

						if (window.tinymce && tinymce.get(editorId) && ! tinymce.get(editorId).isHidden()) {
							tinymce.get(editorId).execCommand('mceInsertContent', false, tag);
							return;
						}

						if (bodyTextarea) {
							insertAtInputCursor(bodyTextarea, tag);
						}
					});
				});
			});
		})();
		</script>
		<?php
	}

	/**
	 * One collapsible Settings > Email template section (Payment Request /
	 * Booking Confirmation / Payment Confirmation) - its own small <form>,
	 * Subject field, clickable merge-tag buttons, and a WYSIWYG Body
	 * (wp_editor()). See LC_Event_Calendar_Tickets::get_email_templates()/
	 * save_email_template() and class-mailer.php for what actually sends
	 * each one and what every tag resolves to.
	 */
	private static function render_email_template_section( $key, $title, $description, $include_payment_block = false ) {
		$templates = LC_Event_Calendar_Tickets::get_email_templates();
		$template  = $templates[ $key ];
		$editor_id = 'lc_template_body_' . $key;

		$tags = array(
			'event_name'     => __( 'Event name', 'lc-event-calendar' ),
			'event_date'     => __( 'Event date', 'lc-event-calendar' ),
			'ticket_type'    => __( 'Ticket type', 'lc-event-calendar' ),
			'amount'         => __( 'Amount', 'lc-event-calendar' ),
			'customer_name'  => __( 'Full name', 'lc-event-calendar' ),
			'first_name'     => __( 'First name', 'lc-event-calendar' ),
			'last_name'      => __( 'Last name', 'lc-event-calendar' ),
			'email'          => __( 'Email', 'lc-event-calendar' ),
			'phone'          => __( 'Phone number', 'lc-event-calendar' ),
			'venue_name'     => __( 'Venue name', 'lc-event-calendar' ),
			'venue_address'  => __( 'Venue address', 'lc-event-calendar' ),
			'meeting_link'   => __( 'Online meeting link', 'lc-event-calendar' ),
			'organizer_name' => __( 'Organizer name', 'lc-event-calendar' ),
			'ticket_code'    => __( 'Ticket code', 'lc-event-calendar' ),
			'site_name'      => __( 'Site name', 'lc-event-calendar' ),
		);

		if ( $include_payment_block ) {
			$tags['payment_block'] = __( 'Payment link / bank details', 'lc-event-calendar' );
		}
		?>
		<div class="lc-email-template" data-lc-template="<?php echo esc_attr( $key ); ?>">
			<button type="button" class="lc-email-template-toggle" aria-expanded="false">
				<span><?php echo esc_html( $title ); ?></span>
			</button>
			<div class="lc-email-template-panel" hidden>
				<p class="description"><?php echo esc_html( $description ); ?></p>
				<div class="lc-email-template-vars">
					<?php foreach ( $tags as $tag => $tag_label ) : ?>
						<button type="button" class="button button-small" data-lc-tag="{<?php echo esc_attr( $tag ); ?>}"><?php echo esc_html( $tag_label ); ?> <code>{<?php echo esc_html( $tag ); ?>}</code></button>
					<?php endforeach; ?>
				</div>
				<form method="post">
					<?php wp_nonce_field( self::EMAIL_TEMPLATE_NONCE, self::EMAIL_TEMPLATE_NONCE . '_nonce' ); ?>
					<input type="hidden" name="lc_event_calendar_email_template_submit" value="1" />
					<input type="hidden" name="lc_email_template_key" value="<?php echo esc_attr( $key ); ?>" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="lc-template-subject-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Subject', 'lc-event-calendar' ); ?></label></th>
							<td><input type="text" id="lc-template-subject-<?php echo esc_attr( $key ); ?>" name="lc_template_subject_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $template['subject'] ); ?>" class="large-text lc-email-template-subject" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $editor_id ); ?>"><?php esc_html_e( 'Body', 'lc-event-calendar' ); ?></label></th>
							<td>
								<?php
								wp_editor(
									$template['body'],
									$editor_id,
									array(
										'textarea_name' => 'lc_template_body_' . $key,
										'textarea_rows' => 12,
										'media_buttons' => false,
										'tinymce'       => true,
										'quicktags'     => true,
									)
								);
								?>
							</td>
						</tr>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Template', 'lc-event-calendar' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php
	}

}

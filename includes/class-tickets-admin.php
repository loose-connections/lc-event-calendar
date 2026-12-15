<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ticketing admin UI - phase 1: the "Tickets" meta box on an event's own
 * edit screen (turn tickets on, define ticket types, see a quick summary),
 * and a "Sold Tickets" page nested under each ticketed event type's own
 * wp-admin menu (every event type gets one, alongside "All Workshops"/
 * "Add New") for staff to add bookings manually and see everyone who's
 * booked, filterable by date and by which event.
 */
class LC_Event_Calendar_Tickets_Admin {

	const NONCE_ACTION  = 'lc_event_calendar_save_tickets';
	const NONCE_FIELD   = 'lc_event_calendar_tickets_nonce';
	const BOOKING_NONCE = 'lc_event_calendar_add_booking';
	const CAPABILITY    = 'manage_options';

	const RESEND_NONCE = 'lc_resend_payment_request';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_add_booking' ) );
		add_action( 'admin_post_' . self::RESEND_NONCE, array( __CLASS__, 'handle_resend_payment_request' ) );
	}

	// ------------------------------------------------------------------
	// Meta box on the event's own edit screen
	// ------------------------------------------------------------------

	/**
	 * As of 2.2.9.9, the Tickets box is no longer registered as a native
	 * meta box of its own - render_meta_box() below is instead called
	 * directly from inside the unified tabbed edit screen's Payment tab
	 * (see class-event-editor.php), alongside that tab's own per-event
	 * Payment mode setting. save_meta_box() is unchanged and keeps working
	 * from wherever its nonce field ends up being rendered.
	 */
	public static function register_meta_box() {}

	public static function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$enabled      = LC_Event_Calendar_Tickets::tickets_enabled( $post->ID );
		$ticket_types = LC_Event_Calendar_Tickets::get_ticket_types( $post->ID, true );
		$post_type    = $post->post_type;
		?>
		<p>
			<label>
				<input type="checkbox" name="lc_tickets_enabled" value="1" id="lc-tickets-enabled" <?php checked( $enabled ); ?> />
				<?php esc_html_e( 'This event has tickets', 'lc-event-calendar' ); ?>
			</label>
		</p>

		<div id="lc-tickets-section" <?php echo $enabled ? '' : 'hidden'; ?>>
			<h4><?php esc_html_e( 'Ticket Types', 'lc-event-calendar' ); ?></h4>
			<p class="description"><?php esc_html_e( 'Leave the price at 0.00 for a free ticket. Leave capacity blank for unlimited.', 'lc-event-calendar' ); ?></p>

			<div class="lc-ticket-type-rows">
				<?php foreach ( $ticket_types as $ticket_type ) : ?>
					<?php self::render_ticket_type_row( $ticket_type ); ?>
				<?php endforeach; ?>
			</div>
			<button type="button" class="button lc-add-ticket-type-row"><?php esc_html_e( 'Add Ticket Type', 'lc-event-calendar' ); ?></button>

			<template id="lc-ticket-type-row-template">
				<?php self::render_ticket_type_row( array() ); ?>
			</template>

			<?php if ( $post->ID && $enabled && ! empty( $ticket_types ) ) : ?>
				<p style="margin-top:16px;">
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => $post_type . '-tickets', 'action' => 'add', 'post_id' => $post->ID ), admin_url( 'edit.php?post_type=' . $post_type ) ) ); ?>" class="button">
						<?php esc_html_e( 'Add a Booking for This Event', 'lc-event-calendar' ); ?>
					</a>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => $post_type . '-tickets', 'post_id' => $post->ID ), admin_url( 'edit.php?post_type=' . $post_type ) ) ); ?>" class="button">
						<?php esc_html_e( 'View Sold Tickets for This Event', 'lc-event-calendar' ); ?>
					</a>
				</p>
			<?php elseif ( $post->ID ) : ?>
				<p class="description"><?php esc_html_e( 'Add at least one ticket type above and save the event before bookings can be added.', 'lc-event-calendar' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_ticket_type_row( array $ticket_type ) {
		$id       = $ticket_type['id'] ?? '';
		$name     = $ticket_type['name'] ?? '';
		$price    = isset( $ticket_type['price'] ) ? number_format( (float) $ticket_type['price'], 2, '.', '' ) : '0.00';
		$capacity = $ticket_type['capacity'] ?? '';
		$sold     = $id ? LC_Event_Calendar_Tickets::sold_count( $id ) : 0;
		?>
		<div class="lc-ticket-type-row">
			<input type="hidden" name="lc_ticket_type_id[]" value="<?php echo esc_attr( $id ); ?>" />
			<label><?php esc_html_e( 'Name', 'lc-event-calendar' ); ?>
				<input type="text" name="lc_ticket_type_name[]" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( 'e.g. Adult, Child, Standard', 'lc-event-calendar' ); ?>" />
			</label>
			<label><?php esc_html_e( 'Price (£)', 'lc-event-calendar' ); ?>
				<input type="number" name="lc_ticket_type_price[]" value="<?php echo esc_attr( $price ); ?>" step="0.01" min="0" style="width:90px;" />
			</label>
			<label><?php esc_html_e( 'Capacity (blank = unlimited)', 'lc-event-calendar' ); ?>
				<input type="number" name="lc_ticket_type_capacity[]" value="<?php echo esc_attr( $capacity ); ?>" min="0" style="width:90px;" />
			</label>
			<?php if ( $id ) : ?>
				<span class="description"><?php echo esc_html( sprintf( /* translators: %d: number sold */ __( '%d sold', 'lc-event-calendar' ), $sold ) ); ?></span>
			<?php endif; ?>
			<button type="button" class="button lc-remove-row"><?php esc_html_e( 'Remove', 'lc-event-calendar' ); ?></button>
		</div>
		<?php
	}

	public static function save_meta_box( $post_id, $post ) {
		if ( ! LC_Event_Calendar_Event_Types::type_exists( $post->post_type ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( wp_unslash( $_POST[ self::NONCE_FIELD ] ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		LC_Event_Calendar_Tickets::set_tickets_enabled( $post_id, ! empty( $_POST['lc_tickets_enabled'] ) );

		$ids       = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_ticket_type_id'] ?? array() ) ) );
		$names     = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_ticket_type_name'] ?? array() ) ) );
		$prices    = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_ticket_type_price'] ?? array() ) ) );
		$capacities = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['lc_ticket_type_capacity'] ?? array() ) ) );

		$rows = array();
		foreach ( $names as $index => $name ) {
			$rows[] = array(
				'id'       => $ids[ $index ] ?? '',
				'name'     => $name,
				'price'    => $prices[ $index ] ?? 0,
				'capacity' => $capacities[ $index ] ?? '',
			);
		}

		LC_Event_Calendar_Tickets::save_ticket_types( $post_id, $rows );
	}

	// ------------------------------------------------------------------
	// Per event type "Tickets" admin page
	// ------------------------------------------------------------------

	public static function register_menus() {
		foreach ( LC_Event_Calendar_Event_Types::get_types() as $post_type => $type ) {
			add_submenu_page(
				'edit.php?post_type=' . $post_type,
				__( 'Sold Tickets', 'lc-event-calendar' ),
				__( 'Sold Tickets', 'lc-event-calendar' ),
				self::CAPABILITY,
				$post_type . '-tickets',
				array( __CLASS__, 'render_tickets_page' )
			);
		}
	}

	public static function render_tickets_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$post_type = self::current_post_type_from_page();

		if ( ! $post_type ) {
			return;
		}

		if ( isset( $_GET['action'] ) && 'add' === $_GET['action'] ) {
			self::render_add_booking_form( $post_type );
		} else {
			self::render_bookings_report( $post_type );
		}
	}

	/**
	 * add_submenu_page()'s callback has no reliable argument telling it
	 * which post type's "-tickets" page it's rendering, so this works it
	 * back out of the page slug in the query string (page=workshops-tickets
	 * -> 'workshops').
	 */
	private static function current_post_type_from_page() {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( ! $page || '-tickets' !== substr( $page, -8 ) ) {
			return '';
		}

		$post_type = substr( $page, 0, -8 );

		return LC_Event_Calendar_Event_Types::type_exists( $post_type ) ? $post_type : '';
	}

	private static function render_notice() {
		if ( empty( $_GET['lc_tickets_notice'] ) ) {
			return;
		}

		$notice = sanitize_text_field( wp_unslash( $_GET['lc_tickets_notice'] ) );

		$messages = array(
			'booking_added' => array( 'success', __( 'Booking added.', 'lc-event-calendar' ) ),
			'booking_added_email_failed' => array( 'warning', __( 'Booking added, but the payment request email could not be sent - check the Settings > Email SMTP details, then use "Send again" from this list.', 'lc-event-calendar' ) ),
			'payment_request_resent' => array( 'success', __( 'Payment request email sent.', 'lc-event-calendar' ) ),
			'error_email_failed' => array( 'error', __( 'The payment request email could not be sent - check the Settings > Email SMTP details.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_unknown_ticket_type' => array( 'error', __( 'That ticket type no longer exists for this event.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_ticket_type_full'    => array( 'error', __( 'That ticket type is fully booked.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_attendee_name' => array( 'error', __( 'Please enter the attendee\'s name.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_event'       => array( 'error', __( 'Please choose which event this booking is for.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_ticket_type' => array( 'error', __( 'Please choose a ticket type.', 'lc-event-calendar' ) ),
			'error_lc_event_calendar_missing_event_date'  => array( 'error', __( 'Please choose which date this booking is for.', 'lc-event-calendar' ) ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		list( $type, $text ) = $messages[ $notice ];

		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	private static function events_of_type( $post_type ) {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Same as events_of_type(), narrowed to posts that actually sell
	 * tickets - tickets turned on, with at least one active ticket type.
	 * This is the list staff pick a new booking against, since anything
	 * else can never take a booking anyway.
	 */
	private static function ticketed_events_of_type( $post_type ) {
		return array_values(
			array_filter(
				self::events_of_type( $post_type ),
				function ( $event ) {
					return LC_Event_Calendar_Tickets::tickets_enabled( $event->ID )
						&& ! empty( LC_Event_Calendar_Tickets::get_ticket_types( $event->ID, true ) );
				}
			)
		);
	}

	/**
	 * The per-event data the Add Booking form's JS needs once staff have
	 * picked an event from the search box: whether it's recurring (and so
	 * needs a date picked) and, if so, its own upcoming dates - reusing the
	 * exact same date logic the calendar and a post's own page already use,
	 * so staff can only ever pick a date the event genuinely runs on - plus
	 * its current ticket types.
	 */
	private static function booking_form_events_data( array $events ) {
		$data = array();

		foreach ( $events as $event ) {
			$is_recurring = LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $event->ID );

			$dates = array();
			if ( $is_recurring ) {
				foreach ( LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $event->ID, 30 ) as $session ) {
					if ( empty( $session['start'] ) ) {
						continue;
					}
					$dates[] = array(
						'value' => $session['start']->format( 'Y-m-d' ),
						'label' => $session['start']->format( LC_Event_Calendar_Customizer::date_format() . ', ' . LC_Event_Calendar_Customizer::time_format() ),
					);
				}
			}

			$rows = LC_Event_Calendar_Tickets::get_ticket_types( $event->ID, true );

			$data[ $event->ID ] = array(
				'label'       => $event->post_title,
				'isRecurring' => $is_recurring,
				'paymentMode' => LC_Event_Calendar_Tickets::get_payment_mode( $event->ID ),
				'dates'       => $dates,
				'ticketTypes' => array_map(
					function ( $row ) {
						$remaining = LC_Event_Calendar_Tickets::remaining_capacity( $row );
						return array(
							'id'    => (int) $row['id'],
							'label' => self::ticket_type_option_label( $row, $remaining ),
							'full'  => ( null !== $remaining && $remaining < 1 ),
						);
					},
					$rows
				),
			);
		}

		return $data;
	}

	private static function render_add_booking_form( $post_type ) {
		$type_label = LC_Event_Calendar_Event_Types::get_type( $post_type )['label'] ?? $post_type;
		$events     = self::ticketed_events_of_type( $post_type );
		$selected_post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
		$selected_event    = $selected_post_id ? wp_filter_object_list( $events, array( 'ID' => $selected_post_id ) ) : array();
		$selected_label    = $selected_event ? reset( $selected_event )->post_title : '';

		$events_data = self::booking_form_events_data( $events );
		?>
		<div class="wrap">
			<h1>
				<?php
				printf(
					/* translators: %s: event type name, e.g. "Workshop" */
					esc_html__( '%s Sold Tickets - Add a Booking', 'lc-event-calendar' ),
					esc_html( $type_label )
				);
				?>
			</h1>
			<?php self::render_notice(); ?>

			<a href="<?php echo esc_url( remove_query_arg( array( 'action', 'post_id' ) ) ); ?>" class="button" style="margin-bottom:16px;"><?php esc_html_e( 'Back to Sold Tickets', 'lc-event-calendar' ); ?></a>

			<?php if ( empty( $events ) ) : ?>
				<p><?php esc_html_e( 'No events of this type currently sell tickets. Turn tickets on for an event from its own edit screen first.', 'lc-event-calendar' ); ?></p>
			<?php else : ?>
				<style>
					.lc-booking-event-search-wrap { position: relative; max-width: 400px; }
					.lc-booking-event-results { position: absolute; z-index: 10; top: 100%; left: 0; right: 0; margin-top: 2px; max-height: 240px; overflow-y: auto; background: #fff; border: 1px solid #dcdcde; border-radius: 4px; box-shadow: 0 2px 6px rgba(0,0,0,.1); }
					.lc-booking-event-results div { padding: 8px 10px; cursor: pointer; }
					.lc-booking-event-results div:hover, .lc-booking-event-results div.lc-active { background: #f0f0f1; }
					.lc-booking-event-results p { margin: 0; padding: 8px 10px; color: #646970; }
					.form-table input:disabled, .form-table select:disabled, .form-table textarea:disabled, .form-table input[readonly], .form-table option:disabled { background-color: #f6f7f7; }
				</style>
				<form method="post">
					<?php wp_nonce_field( self::BOOKING_NONCE, self::BOOKING_NONCE . '_nonce' ); ?>
					<input type="hidden" name="lc_event_calendar_add_booking_post_type" value="<?php echo esc_attr( $post_type ); ?>" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="lc-booking-event-search"><?php esc_html_e( 'Event', 'lc-event-calendar' ); ?></label></th>
							<td>
								<div class="lc-booking-event-search-wrap">
									<input type="text" id="lc-booking-event-search" class="regular-text" autocomplete="off" value="<?php echo esc_attr( $selected_label ); ?>" placeholder="<?php esc_attr_e( 'Start typing an event name...', 'lc-event-calendar' ); ?>" />
									<input type="hidden" id="lc-booking-event" name="lc_booking_post_id" value="<?php echo esc_attr( $selected_post_id ?: '' ); ?>" />
									<div id="lc-booking-event-results" class="lc-booking-event-results" hidden></div>
								</div>
								<p class="description"><?php esc_html_e( 'Only events with ticket sales turned on are listed here.', 'lc-event-calendar' ); ?></p>
							</td>
						</tr>
						<tr id="lc-booking-date-row" hidden>
							<th scope="row"><label for="lc-booking-event-date"><?php esc_html_e( 'Date', 'lc-event-calendar' ); ?></label></th>
							<td>
								<select id="lc-booking-event-date" name="lc_booking_event_date">
									<option value=""><?php esc_html_e( '- Select -', 'lc-event-calendar' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Which of this event\'s own dates the booking is for - this is the event date, not the date the booking is being made.', 'lc-event-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-booking-ticket-type"><?php esc_html_e( 'Ticket Type', 'lc-event-calendar' ); ?></label></th>
							<td>
								<select id="lc-booking-ticket-type" name="lc_booking_ticket_type_id">
									<option value=""><?php esc_html_e( '- Select an event first -', 'lc-event-calendar' ); ?></option>
								</select>
							</td>
						</tr>
						<tr id="lc-booking-payment-row" hidden>
							<th scope="row"><label for="lc-booking-payment-status"><?php esc_html_e( 'Payment', 'lc-event-calendar' ); ?></label></th>
							<td>
								<select id="lc-booking-payment-status" name="lc_booking_payment_status">
									<option value="requested"><?php esc_html_e( 'Send a payment request', 'lc-event-calendar' ); ?></option>
									<option value="pending"><?php esc_html_e( 'Will pay later', 'lc-event-calendar' ); ?></option>
									<option value="paid"><?php esc_html_e( 'Already paid', 'lc-event-calendar' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Only shown for a Pay Later or Online Payment event - a Free event has nothing to collect.', 'lc-event-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-name"><?php esc_html_e( 'First Name', 'lc-event-calendar' ); ?></label></th>
							<td><input type="text" id="lc-attendee-name" name="lc_attendee_name" class="regular-text" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-surname"><?php esc_html_e( 'Surname', 'lc-event-calendar' ); ?></label></th>
							<td><input type="text" id="lc-attendee-surname" name="lc_attendee_surname" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-email"><?php esc_html_e( 'Email', 'lc-event-calendar' ); ?></label></th>
							<td><input type="email" id="lc-attendee-email" name="lc_attendee_email" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-phone"><?php esc_html_e( 'Phone', 'lc-event-calendar' ); ?></label></th>
							<td><input type="text" id="lc-attendee-phone" name="lc_attendee_phone" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-dob"><?php esc_html_e( 'Date of Birth', 'lc-event-calendar' ); ?></label></th>
							<td><input type="date" id="lc-attendee-dob" name="lc_attendee_dob" /> <span class="description"><?php esc_html_e( 'Optional.', 'lc-event-calendar' ); ?></span></td>
						</tr>
						<tr>
							<th scope="row"><label for="lc-attendee-address"><?php esc_html_e( 'Address', 'lc-event-calendar' ); ?></label></th>
							<td><textarea id="lc-attendee-address" name="lc_attendee_address" rows="3" class="large-text"></textarea> <span class="description"><?php esc_html_e( 'Optional.', 'lc-event-calendar' ); ?></span></td>
						</tr>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add Booking', 'lc-event-calendar' ); ?></button></p>
				</form>

				<script>
				(function () {
					var eventsData = <?php echo wp_json_encode( $events_data ); ?>;
					var noTypesLabel = <?php echo wp_json_encode( __( 'No ticket types on this event yet', 'lc-event-calendar' ) ); ?>;
					var noMatchLabel = <?php echo wp_json_encode( __( 'No matching events', 'lc-event-calendar' ) ); ?>;

					var searchInput  = document.getElementById('lc-booking-event-search');
					var eventInput   = document.getElementById('lc-booking-event');
					var resultsBox   = document.getElementById('lc-booking-event-results');
					var dateRow      = document.getElementById('lc-booking-date-row');
					var dateSelect   = document.getElementById('lc-booking-event-date');
					var typeSelect   = document.getElementById('lc-booking-ticket-type');
					var paymentRow   = document.getElementById('lc-booking-payment-row');

					if (!searchInput || !eventInput || !resultsBox || !dateRow || !dateSelect || !typeSelect) {
						return;
					}

					var eventIds = Object.keys(eventsData);

					function populateTypes() {
						var rows = (eventsData[eventInput.value] || {}).ticketTypes || [];
						typeSelect.innerHTML = '';

						if (!rows.length) {
							var opt = document.createElement('option');
							opt.value = '';
							opt.textContent = noTypesLabel;
							typeSelect.appendChild(opt);
							return;
						}

						rows.forEach(function (row) {
							var opt = document.createElement('option');
							opt.value = row.id;
							opt.textContent = row.label;
							opt.disabled = row.full;
							typeSelect.appendChild(opt);
						});
					}

					function populateDate() {
						var event = eventsData[eventInput.value];
						dateSelect.innerHTML = '<option value=""><?php echo esc_js( __( '- Select -', 'lc-event-calendar' ) ); ?></option>';

						if (!event || !event.isRecurring) {
							dateRow.hidden = true;
							dateSelect.required = false;
							return;
						}

						event.dates.forEach(function (date) {
							var opt = document.createElement('option');
							opt.value = date.value;
							opt.textContent = date.label;
							dateSelect.appendChild(opt);
						});

						dateRow.hidden = false;
						dateSelect.required = true;
					}

					// A "Payment" choice only makes sense for a Pay Later or
					// Online Payment event - a Free event has nothing to
					// collect, so the row (and the field itself, via
					// .disabled) is hidden entirely for those.
					function populatePayment() {
						if (!paymentRow) {
							return;
						}
						var event = eventsData[eventInput.value];
						var needsPayment = !!event && 'free' !== event.paymentMode;

						paymentRow.hidden = !needsPayment;

						var paymentSelect = document.getElementById('lc-booking-payment-status');
						if (paymentSelect) {
							paymentSelect.disabled = !needsPayment;
						}
					}

					function selectEvent( id ) {
						var event = eventsData[id];
						if (!event) {
							return;
						}
						eventInput.value = id;
						searchInput.value = event.label;
						closeResults();
						populateDate();
						populateTypes();
						populatePayment();
					}

					function closeResults() {
						resultsBox.hidden = true;
						resultsBox.innerHTML = '';
					}

					function showResults( filter ) {
						var term = (filter || '').toLowerCase();
						var matches = eventIds.filter(function (id) {
							return eventsData[id].label.toLowerCase().indexOf(term) !== -1;
						});

						resultsBox.innerHTML = '';

						if (!matches.length) {
							var empty = document.createElement('p');
							empty.textContent = noMatchLabel;
							resultsBox.appendChild(empty);
							resultsBox.hidden = false;
							return;
						}

						matches.forEach(function (id, index) {
							var row = document.createElement('div');
							row.textContent = eventsData[id].label;
							row.tabIndex = -1;
							if (0 === index) {
								row.className = 'lc-active';
							}
							row.addEventListener('mousedown', function (event) {
								event.preventDefault();
								selectEvent(id);
							});
							resultsBox.appendChild(row);
						});

						resultsBox.hidden = false;
					}

					searchInput.addEventListener('focus', function () {
						showResults(searchInput.value === (eventsData[eventInput.value] || {}).label ? '' : searchInput.value);
					});

					searchInput.addEventListener('input', function () {
						eventInput.value = '';
						populateDate();
						populateTypes();
						populatePayment();
						showResults(searchInput.value);
					});

					searchInput.addEventListener('keydown', function (event) {
						if (resultsBox.hidden) {
							return;
						}
						var rows = resultsBox.querySelectorAll('div');
						if (!rows.length) {
							return;
						}
						var active = resultsBox.querySelector('.lc-active');
						var index = active ? Array.prototype.indexOf.call(rows, active) : -1;

						if ('ArrowDown' === event.key) {
							event.preventDefault();
							index = (index + 1) % rows.length;
						} else if ('ArrowUp' === event.key) {
							event.preventDefault();
							index = (index - 1 + rows.length) % rows.length;
						} else if ('Enter' === event.key) {
							event.preventDefault();
							if (active) {
								active.dispatchEvent(new MouseEvent('mousedown'));
							}
							return;
						} else if ('Escape' === event.key) {
							closeResults();
							return;
						} else {
							return;
						}

						if (active) {
							active.className = '';
						}
						rows[index].className = 'lc-active';
					});

					document.addEventListener('click', function (event) {
						if (event.target !== searchInput) {
							closeResults();
						}
					});

					if (eventInput.value) {
						populateDate();
						populateTypes();
						populatePayment();
					}
				})();
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function ticket_type_option_label( array $row, $remaining ) {
		$price_label = ( (float) $row['price'] > 0 )
			? '£' . number_format( (float) $row['price'], 2 )
			: __( 'Free', 'lc-event-calendar' );

		$label = $row['name'] . ' (' . $price_label . ')';

		if ( null === $remaining ) {
			return $label;
		}

		if ( $remaining < 1 ) {
			return $label . ' - ' . __( 'Sold out', 'lc-event-calendar' );
		}

		/* translators: %d: number of places left */
		return $label . ' - ' . sprintf( __( '%d left', 'lc-event-calendar' ), $remaining );
	}

	public static function maybe_handle_add_booking() {
		if ( empty( $_POST['lc_event_calendar_add_booking_post_type'] ) ) {
			return;
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		check_admin_referer( self::BOOKING_NONCE, self::BOOKING_NONCE . '_nonce' );

		$post_type = sanitize_text_field( wp_unslash( $_POST['lc_event_calendar_add_booking_post_type'] ) );

		if ( ! LC_Event_Calendar_Event_Types::type_exists( $post_type ) ) {
			return;
		}

		$redirect_base = admin_url( 'edit.php?post_type=' . $post_type . '&page=' . $post_type . '-tickets&action=add' );

		$post_id        = ! empty( $_POST['lc_booking_post_id'] ) ? (int) $_POST['lc_booking_post_id'] : 0;
		$ticket_type_id = ! empty( $_POST['lc_booking_ticket_type_id'] ) ? (int) $_POST['lc_booking_ticket_type_id'] : 0;

		if ( ! $post_id ) {
			wp_safe_redirect( add_query_arg( 'lc_tickets_notice', 'error_lc_event_calendar_missing_event', $redirect_base ) );
			exit;
		}

		if ( ! $ticket_type_id ) {
			wp_safe_redirect( add_query_arg( array( 'lc_tickets_notice' => 'error_lc_event_calendar_missing_ticket_type', 'post_id' => $post_id ), $redirect_base ) );
			exit;
		}

		$attendee = array(
			'name'    => wp_unslash( $_POST['lc_attendee_name'] ?? '' ),
			'surname' => wp_unslash( $_POST['lc_attendee_surname'] ?? '' ),
			'email'   => wp_unslash( $_POST['lc_attendee_email'] ?? '' ),
			'phone'   => wp_unslash( $_POST['lc_attendee_phone'] ?? '' ),
			'dob'     => wp_unslash( $_POST['lc_attendee_dob'] ?? '' ),
			'address' => wp_unslash( $_POST['lc_attendee_address'] ?? '' ),
		);

		$event_date = sanitize_text_field( wp_unslash( $_POST['lc_booking_event_date'] ?? '' ) );

		// The Payment select is only shown (and only meaningful) for a Pay
		// Later or Online Payment event - a Free event has nothing to
		// collect, so it's always recorded Paid regardless of what, if
		// anything, was submitted for a hidden/disabled field.
		$payment_mode = LC_Event_Calendar_Tickets::get_payment_mode( $post_id );
		if ( LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE === $payment_mode ) {
			$payment_status = 'paid';
		} else {
			$payment_status = sanitize_text_field( wp_unslash( $_POST['lc_booking_payment_status'] ?? '' ) );
			if ( ! in_array( $payment_status, array( 'requested', 'pending', 'paid' ), true ) ) {
				$payment_status = 'pending';
			}
		}

		$result = LC_Event_Calendar_Tickets::create_booking( $post_id, $ticket_type_id, $attendee, 'admin', get_current_user_id(), $event_date, $payment_status );

		$list_url = admin_url( 'edit.php?post_type=' . $post_type . '&page=' . $post_type . '-tickets' );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'lc_tickets_notice' => 'error_' . $result->get_error_code(),
						'action'            => 'add',
						'post_id'           => $post_id,
					),
					$redirect_base
				)
			);
			exit;
		}

		// "Send a payment request" doesn't just record the choice - it sends
		// the email straight away, there and then. "Send again" (see
		// handle_resend_payment_request() below) is only for resending the
		// same thing later. A booking entered already Paid (a Free event,
		// or "Already paid" chosen here) instead gets both the Booking
		// Confirmation and Payment Confirmation emails - see class-mailer.php.
		$notice = 'booking_added';
		if ( 'requested' === $payment_status ) {
			$sent = LC_Event_Calendar_Mailer::send_payment_request( $result );
			if ( is_wp_error( $sent ) ) {
				$notice = 'booking_added_email_failed';
			}
		} elseif ( 'paid' === $payment_status ) {
			$confirmation_sent = LC_Event_Calendar_Mailer::send_booking_confirmation( $result );
			$payment_sent      = LC_Event_Calendar_Mailer::send_payment_confirmation( $result );
			if ( is_wp_error( $confirmation_sent ) || is_wp_error( $payment_sent ) ) {
				$notice = 'booking_added_email_failed';
			}
		}

		wp_safe_redirect( add_query_arg( array( 'lc_tickets_notice' => $notice, 'post_id' => $post_id ), $list_url ) );
		exit;
	}

	/**
	 * Sold Tickets report's "Send again" link, next to a Payment Requested
	 * badge - resends the exact same payment-request email on demand
	 * (a fresh Stripe link if the event's Online Payment, since Stripe's
	 * own links expire; the same bank details either way).
	 */
	public static function handle_resend_payment_request() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'lc-event-calendar' ) );
		}

		check_admin_referer( self::RESEND_NONCE );

		$booking_id = isset( $_GET['booking_id'] ) ? (int) $_GET['booking_id'] : 0;
		$redirect   = wp_get_referer() ? wp_get_referer() : admin_url();

		if ( $booking_id ) {
			$sent   = LC_Event_Calendar_Mailer::send_payment_request( $booking_id );
			$notice = is_wp_error( $sent ) ? 'error_email_failed' : 'payment_request_resent';
			$redirect = add_query_arg( 'lc_tickets_notice', $notice, remove_query_arg( 'lc_tickets_notice', $redirect ) );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	private static function render_bookings_report( $post_type ) {
		$type_label = LC_Event_Calendar_Event_Types::get_type( $post_type )['label'] ?? $post_type;
		$events     = self::events_of_type( $post_type );
		$search_events = self::ticketed_events_of_type( $post_type );

		$filter_post_id   = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
		$filter_event_date = isset( $_GET['event_date'] ) ? sanitize_text_field( wp_unslash( $_GET['event_date'] ) ) : '';
		$filter_from      = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$filter_to        = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';

		// Whether the event currently picked in the search box (if any) is a
		// recurring one - worked out directly from the post itself (not from
		// $events_data below, which is narrowed to events still selling
		// tickets) so this stays correct even for a past event whose tickets
		// have since been turned off. Two things key off this, since 2.2.9.9:
		// the Event Date column only makes sense - and so is only shown - when
		// looking at one specific recurring event (a one-time event only ever
		// has the one date, already visible via the event itself); and the
		// "Booked from"/"Booked to" range + Filter/Clear are only useful for a
		// recurring event too, so they're disabled whenever a specific
		// one-time event is the one selected (they stay active when no event
		// is selected, or when a recurring event is selected).
		$filter_is_recurring = $filter_post_id && ( LC_Event_Calendar_Event_Types::MODE_RECURRING === LC_Event_Calendar_Event_Types::get_schedule_mode( $filter_post_id ) );
		$show_event_date_column = $filter_post_id && $filter_is_recurring;
		$date_range_disabled    = $filter_post_id && ! $filter_is_recurring;

		// The filtered event might no longer be in $search_events (tickets
		// since turned off) but its bookings still exist - look its title
		// up from the full list so the search box can still show it.
		$filter_titles = wp_list_pluck( $events, 'post_title', 'ID' );
		$filter_label  = $filter_post_id ? ( $filter_titles[ $filter_post_id ] ?? '' ) : '';

		$args = array( 'post_ids' => wp_list_pluck( $events, 'ID' ) );
		if ( $filter_post_id ) {
			$args = array( 'post_id' => $filter_post_id );
		}
		if ( $filter_event_date ) {
			$args['event_date'] = $filter_event_date;
		}
		if ( $filter_from ) {
			$args['date_from'] = $filter_from;
		}
		if ( $filter_to ) {
			$args['date_to'] = $filter_to;
		}

		$bookings = empty( $events ) ? array() : LC_Event_Calendar_Tickets::get_bookings( $args );
		$titles_by_id = $filter_titles;
		$events_data  = self::booking_form_events_data( $search_events );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">
				<?php
				printf(
					/* translators: %s: event type name, e.g. "Workshop" */
					esc_html__( '%s Sold Tickets', 'lc-event-calendar' ),
					esc_html( $type_label )
				);
				?>
			</h1>
			<a href="<?php echo esc_url( add_query_arg( 'action', 'add', remove_query_arg( array( 'post_id', 'event_date', 'date_from', 'date_to', 'lc_tickets_notice' ) ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Booking', 'lc-event-calendar' ); ?></a>
			<hr class="wp-header-end" />

			<?php self::render_notice(); ?>

			<style>
				.lc-filter-event-search-wrap { position: relative; display: inline-block; width: 220px; vertical-align: middle; }
				.lc-filter-event-results { position: absolute; z-index: 10; top: 100%; left: 0; right: 0; margin-top: 2px; max-height: 240px; overflow-y: auto; background: #fff; border: 1px solid #dcdcde; border-radius: 4px; box-shadow: 0 2px 6px rgba(0,0,0,.1); }
				.lc-filter-event-results div { padding: 8px 10px; cursor: pointer; }
				.lc-filter-event-results div:hover, .lc-filter-event-results div.lc-active { background: #f0f0f1; }
				.lc-filter-event-results p { margin: 0; padding: 8px 10px; color: #646970; }
				input:disabled, select:disabled, textarea:disabled, input[readonly], option:disabled { background-color: #f6f7f7; }
				.button.disabled { background-color: #f6f7f7; color: #a7aaad; border-color: #dcdcde; pointer-events: none; cursor: default; }
				.lc-payment-status { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; }
				.lc-payment-status--paid { background: #edfaef; color: #007017; }
				.lc-payment-status--pending { background: #fcf0e0; color: #8a5a00; }
				.lc-payment-status--requested { background: #e6f1fb; color: #0a5a8a; }
				.lc-resend-payment-link { margin-left: 6px; font-size: 12px; }
			</style>
			<form method="get" style="margin:16px 0;">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<input type="hidden" name="page" value="<?php echo esc_attr( $post_type . '-tickets' ); ?>" />
				<span class="lc-filter-event-search-wrap">
					<input type="text" id="lc-filter-event-search" autocomplete="off" value="<?php echo esc_attr( $filter_label ); ?>" placeholder="<?php esc_attr_e( 'All events', 'lc-event-calendar' ); ?>" />
					<input type="hidden" id="lc-filter-event" name="post_id" value="<?php echo esc_attr( $filter_post_id ?: '' ); ?>" />
					<div id="lc-filter-event-results" class="lc-filter-event-results" hidden></div>
				</span>
				<label id="lc-filter-event-date-label" <?php echo ( $filter_post_id && ! empty( $events_data[ $filter_post_id ]['isRecurring'] ) ) ? '' : 'hidden'; ?>>
					<?php esc_html_e( 'Date', 'lc-event-calendar' ); ?>
					<select id="lc-filter-event-date" name="event_date">
						<option value=""><?php esc_html_e( 'Any date', 'lc-event-calendar' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'Booked from', 'lc-event-calendar' ); ?> <input type="date" id="lc-filter-date-from" name="date_from" value="<?php echo esc_attr( $filter_from ); ?>" <?php disabled( $date_range_disabled ); ?> /></label>
				<label><?php esc_html_e( 'to', 'lc-event-calendar' ); ?> <input type="date" id="lc-filter-date-to" name="date_to" value="<?php echo esc_attr( $filter_to ); ?>" <?php disabled( $date_range_disabled ); ?> /></label>
				<button type="submit" id="lc-filter-submit" class="button" <?php disabled( $date_range_disabled ); ?>><?php esc_html_e( 'Filter', 'lc-event-calendar' ); ?></button>
				<?php if ( $filter_post_id || $filter_event_date || $filter_from || $filter_to ) : ?>
					<a href="<?php echo esc_url( remove_query_arg( array( 'post_id', 'event_date', 'date_from', 'date_to' ) ) ); ?>" id="lc-filter-clear" class="button<?php echo $date_range_disabled ? ' disabled' : ''; ?>" <?php echo $date_range_disabled ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php esc_html_e( 'Clear', 'lc-event-calendar' ); ?></a>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'The "Booked from"/"Booked to" range and the Filter/Clear buttons are only useful for a recurring event (its dates can differ) - they\'re disabled whenever a one-time event is selected above, since it only ever has the one date, already shown via that event itself. The event search only lists events with ticket sales currently turned on.', 'lc-event-calendar' ); ?></p>
			</form>

			<script>
			(function () {
				var eventsData = <?php echo wp_json_encode( $events_data ); ?>;
				var selectedDate = <?php echo wp_json_encode( $filter_event_date ); ?>;

				var searchInput = document.getElementById('lc-filter-event-search');
				var eventInput  = document.getElementById('lc-filter-event');
				var resultsBox  = document.getElementById('lc-filter-event-results');
				var dateLabel   = document.getElementById('lc-filter-event-date-label');
				var dateSelect  = document.getElementById('lc-filter-event-date');
				var dateFrom    = document.getElementById('lc-filter-date-from');
				var dateTo      = document.getElementById('lc-filter-date-to');
				var filterSubmit = document.getElementById('lc-filter-submit');
				var filterClear  = document.getElementById('lc-filter-clear');

				if (!searchInput || !eventInput || !resultsBox || !dateLabel || !dateSelect) {
					return;
				}

				var eventIds = Object.keys(eventsData);

				// "Booked from"/"Booked to" + Filter/Clear only make sense for
				// a recurring event (see the PHP-rendered initial state and
				// the description text above the form) - kept in sync here as
				// staff change which event is selected, without needing a
				// full page reload.
				function updateDateRangeState() {
					var event = eventInput.value ? eventsData[eventInput.value] : null;
					var oneTimeSelected = !!eventInput.value && !(event && event.isRecurring);

					if (dateFrom) { dateFrom.disabled = oneTimeSelected; }
					if (dateTo) { dateTo.disabled = oneTimeSelected; }
					if (filterSubmit) { filterSubmit.disabled = oneTimeSelected; }
					if (filterClear) {
						filterClear.classList.toggle('disabled', oneTimeSelected);
						if (oneTimeSelected) {
							filterClear.setAttribute('aria-disabled', 'true');
							filterClear.setAttribute('tabindex', '-1');
						} else {
							filterClear.removeAttribute('aria-disabled');
							filterClear.removeAttribute('tabindex');
						}
					}
				}

				function populateDate() {
					var event = eventsData[eventInput.value];
					dateSelect.innerHTML = '<option value=""><?php echo esc_js( __( 'Any date', 'lc-event-calendar' ) ); ?></option>';

					updateDateRangeState();

					if (!event || !event.isRecurring) {
						dateLabel.hidden = true;
						return;
					}

					event.dates.forEach(function (date) {
						var opt = document.createElement('option');
						opt.value = date.value;
						opt.textContent = date.label;
						if (date.value === selectedDate) {
							opt.selected = true;
						}
						dateSelect.appendChild(opt);
					});

					dateLabel.hidden = false;
				}

				function closeResults() {
					resultsBox.hidden = true;
					resultsBox.innerHTML = '';
				}

				function selectEvent( id ) {
					var event = eventsData[id];
					eventInput.value = id;
					searchInput.value = event ? event.label : '';
					closeResults();
					populateDate();
				}

				function showResults( filter ) {
					var term = (filter || '').toLowerCase();
					var matches = eventIds.filter(function (id) {
						return eventsData[id].label.toLowerCase().indexOf(term) !== -1;
					});

					resultsBox.innerHTML = '';

					var allOption = document.createElement('div');
					allOption.textContent = <?php echo wp_json_encode( __( 'All events', 'lc-event-calendar' ) ); ?>;
					allOption.addEventListener('mousedown', function (event) {
						event.preventDefault();
						eventInput.value = '';
						searchInput.value = '';
						closeResults();
						populateDate();
					});
					resultsBox.appendChild(allOption);

					matches.forEach(function (id) {
						var row = document.createElement('div');
						row.textContent = eventsData[id].label;
						row.addEventListener('mousedown', function (event) {
							event.preventDefault();
							selectEvent(id);
						});
						resultsBox.appendChild(row);
					});

					resultsBox.hidden = false;
				}

				searchInput.addEventListener('focus', function () {
					showResults(searchInput.value === (eventsData[eventInput.value] || {}).label ? '' : searchInput.value);
				});

				searchInput.addEventListener('input', function () {
					eventInput.value = '';
					populateDate();
					showResults(searchInput.value);
				});

				searchInput.addEventListener('keydown', function (event) {
					if ('Escape' === event.key) {
						closeResults();
					}
				});

				document.addEventListener('click', function (event) {
					if (event.target !== searchInput) {
						closeResults();
					}
				});

				if (eventInput.value) {
					populateDate();
				}
			})();
			</script>

			<?php if ( empty( $bookings ) ) : ?>
				<p><?php esc_html_e( 'No bookings found.', 'lc-event-calendar' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Event', 'lc-event-calendar' ); ?></th>
							<?php if ( $show_event_date_column ) : ?>
								<th><?php esc_html_e( 'Event Date', 'lc-event-calendar' ); ?></th>
							<?php endif; ?>
							<th><?php esc_html_e( 'Ticket Type', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Attendee', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Email', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Phone', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Price', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Payment', 'lc-event-calendar' ); ?></th>
							<th><?php esc_html_e( 'Booked', 'lc-event-calendar' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bookings as $booking ) : ?>
							<?php $payment_status = ! empty( $booking['payment_status'] ) ? $booking['payment_status'] : 'paid'; ?>
							<tr>
								<td><?php echo esc_html( $titles_by_id[ $booking['post_id'] ] ?? '' ); ?></td>
								<?php if ( $show_event_date_column ) : ?>
									<td><?php echo esc_html( ! empty( $booking['event_date'] ) ? date_i18n( LC_Event_Calendar_Customizer::date_format(), strtotime( $booking['event_date'] ) ) : '-' ); ?></td>
								<?php endif; ?>
								<td><?php echo esc_html( $booking['ticket_type_name'] ?? '' ); ?></td>
								<td><?php echo esc_html( trim( $booking['attendee_name'] . ' ' . $booking['attendee_surname'] ) ); ?></td>
								<td><?php echo esc_html( $booking['attendee_email'] ); ?></td>
								<td><?php echo esc_html( $booking['attendee_phone'] ); ?></td>
								<td><?php echo esc_html( (float) $booking['total'] > 0 ? '£' . number_format( (float) $booking['total'], 2 ) : __( 'Free', 'lc-event-calendar' ) ); ?></td>
								<td>
									<?php
									$payment_labels = array(
										'pending'   => __( 'Pending', 'lc-event-calendar' ),
										'requested' => __( 'Payment Requested', 'lc-event-calendar' ),
										'paid'      => __( 'Paid', 'lc-event-calendar' ),
									);
									?>
									<span class="lc-payment-status lc-payment-status--<?php echo esc_attr( $payment_status ); ?>">
										<?php echo esc_html( $payment_labels[ $payment_status ] ?? $payment_labels['paid'] ); ?>
									</span>
									<?php if ( 'requested' === $payment_status && ! empty( $booking['attendee_email'] ) ) : ?>
										<a class="lc-resend-payment-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RESEND_NONCE . '&booking_id=' . $booking['id'] ), self::RESEND_NONCE ) ); ?>"><?php esc_html_e( 'Send again', 'lc-event-calendar' ); ?> &rsaquo;</a>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $booking['created_at'] ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The unified, tabbed event edit screen - since 2.2.9.9, replacing both
 * Gutenberg (switched off entirely for every event type, see
 * class-event-types.php) and the several separate meta boxes this plugin
 * used to show underneath it. Everything now lives in one meta box, in the
 * 'normal'/'high' position right under the title, split into tabs:
 *
 *   Payment      - per-event Payment mode, plus the existing Tickets box
 *                  (turn tickets on, define ticket types).
 *   Schedule     - unchanged, see class-meta-boxes.php.
 *   Description  - the Short Description field (unchanged, see
 *                  class-meta-boxes.php - since 2.3.1 shown here rather
 *                  than its own tab), just above the long description,
 *                  which replaces what used to be typed into Gutenberg's
 *                  own content area. Still stored as ordinary post_content
 *                  underneath, so a theme's own the_content() call on a
 *                  single event page keeps working exactly as before.
 *   Gallery      - an ordered list of uploaded images and/or pasted
 *                  YouTube video links (since 2.3.1).
 *   Organizer    - an optional photo (since 2.3.1), plus name/email/phone/
 *                  website/bio for whoever's running the event.
 *   Location     - Online (with an optional meeting link, since 2.3.1), or
 *                  Physical with an address, venue name and venue website.
 *
 * The Schedule, Short Description and Tickets tabs don't duplicate any
 * logic - they call straight into class-meta-boxes.php's and
 * class-tickets-admin.php's own render methods (each of which still saves
 * itself exactly as before, via its own save_post hook and its own nonce
 * field - see those classes for why register()/register_meta_box() are now
 * no-ops there). Only the fields below (Payment mode, Description, Gallery,
 * Organizer, Location) are this class's own to save.
 */
class LC_Event_Calendar_Event_Editor {

	const NONCE_ACTION = 'lc_event_calendar_save_editor';
	const NONCE_FIELD  = 'lc_event_calendar_editor_nonce';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		// Priority 20: after class-meta-boxes.php's and
		// class-tickets-admin.php's own save_post handlers (both still at
		// the default 10), so the ticket types this event has are already
		// saved by the time this runs - not load-bearing for anything
		// below, just tidy ordering.
		add_action( 'save_post', array( __CLASS__, 'save' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! LC_Event_Calendar_Event_Types::type_exists( $screen->post_type ) ) {
			return;
		}

		// For the Gallery tab's "Add Images" button below.
		wp_enqueue_media();

		wp_enqueue_style(
			'lc-event-calendar-event-editor',
			LC_EVENT_CALENDAR_URL . 'assets/css/event-editor.css',
			array(),
			LC_EVENT_CALENDAR_VERSION
		);

		wp_enqueue_script(
			'lc-event-calendar-event-editor',
			LC_EVENT_CALENDAR_URL . 'assets/js/event-editor.js',
			array(),
			LC_EVENT_CALENDAR_VERSION,
			true
		);
	}

	public static function register() {
		foreach ( LC_Event_Calendar_Event_Types::get_types() as $post_type => $type ) {
			add_meta_box(
				'lc_event_editor',
				__( 'Event Details', 'lc-event-calendar' ),
				array( __CLASS__, 'render_editor_box' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	// ------------------------------------------------------------------
	// Rendering
	// ------------------------------------------------------------------

	public static function render_editor_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$payment_mode      = LC_Event_Calendar_Tickets::get_payment_mode( $post->ID );
		$stripe_configured = LC_Event_Calendar_Tickets::stripe_configured();

		$gallery_items = self::get_gallery_items( $post->ID );

		$location_type = get_post_meta( $post->ID, 'lc_event_location_type', true );
		$location_type = ( 'physical' === $location_type ) ? 'physical' : 'online';

		$tabs = array(
			'payment'     => __( 'Payment', 'lc-event-calendar' ),
			'schedule'    => __( 'Schedule', 'lc-event-calendar' ),
			'description' => __( 'Description', 'lc-event-calendar' ),
			'gallery'     => __( 'Gallery', 'lc-event-calendar' ),
			'organizer'   => __( 'Organizer', 'lc-event-calendar' ),
			'location'    => __( 'Location', 'lc-event-calendar' ),
		);
		?>
		<div class="lc-event-editor">
			<h2 class="nav-tab-wrapper lc-customizer-tabs">
				<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
					<a href="#" class="nav-tab" data-lc-tab="<?php echo esc_attr( $tab_id ); ?>"><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</h2>

			<div class="lc-customizer-panel" data-lc-panel="payment">
				<p class="lc-event-payment-mode">
					<strong><?php esc_html_e( 'Payment', 'lc-event-calendar' ); ?></strong><br />
					<label><input type="radio" name="lc_event_payment_mode" class="lc-payment-mode-radio" value="<?php echo esc_attr( LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE ); ?>" <?php checked( $payment_mode, LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE ); ?> /> <?php esc_html_e( 'Free', 'lc-event-calendar' ); ?></label>
					<label><input type="radio" name="lc_event_payment_mode" class="lc-payment-mode-radio" value="<?php echo esc_attr( LC_Event_Calendar_Tickets::PAYMENT_MODE_PAY_LATER ); ?>" <?php checked( $payment_mode, LC_Event_Calendar_Tickets::PAYMENT_MODE_PAY_LATER ); ?> /> <?php esc_html_e( 'Pay Later', 'lc-event-calendar' ); ?></label>
					<label><input type="radio" name="lc_event_payment_mode" class="lc-payment-mode-radio" value="<?php echo esc_attr( LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE ); ?>" <?php checked( $payment_mode, LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE ); ?> /> <?php esc_html_e( 'Online Payment', 'lc-event-calendar' ); ?></label>
				</p>
				<p class="description"><?php esc_html_e( 'Which booking button visitors see on this event\'s own front-end booking form. "Online Payment" shows a Pay Now with Card button - it stays disabled on every event until online payment itself is switched on site-wide (Settings > Payment). A Free event\'s ticket types can only ever be £0.00 - the Price field is disabled while Free is selected.', 'lc-event-calendar' ); ?></p>
				<p id="lc-online-payment-warning" class="notice notice-warning inline" data-stripe-configured="<?php echo $stripe_configured ? '1' : '0'; ?>" <?php echo ( LC_Event_Calendar_Tickets::PAYMENT_MODE_ONLINE === $payment_mode && ! $stripe_configured ) ? '' : 'hidden'; ?> style="padding:8px 12px;">
					<?php
					printf(
						/* translators: %s: link to the Settings > Payment tab */
						esc_html__( 'Stripe isn\'t set up on this site yet, so the Pay Now with Card button will stay disabled for this event until you add your keys on %s.', 'lc-event-calendar' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=' . LC_Event_Calendar_Admin_Pages::MENU_SLUG . '-settings' ) ) . '">' . esc_html__( 'Settings > Payment', 'lc-event-calendar' ) . '</a>'
					);
					?>
				</p>
				<hr />
				<?php LC_Event_Calendar_Tickets_Admin::render_meta_box( $post ); ?>
			</div>

			<div class="lc-customizer-panel" data-lc-panel="schedule" hidden>
				<?php LC_Event_Calendar_Meta_Boxes::render_schedule_box( $post ); ?>
			</div>

			<div class="lc-customizer-panel" data-lc-panel="description" hidden>
				<?php LC_Event_Calendar_Meta_Boxes::render_details_box( $post ); ?>
				<hr />
				<p class="description"><?php esc_html_e( 'The full description for this event.', 'lc-event-calendar' ); ?></p>
				<?php
				wp_editor(
					$post->post_content,
					'lc_event_description',
					array(
						'textarea_name' => 'lc_event_description',
						'media_buttons' => true,
						'textarea_rows' => 15,
						'teeny'         => false,
					)
				);
				?>
			</div>

			<div class="lc-customizer-panel" data-lc-panel="gallery" hidden>
				<?php self::render_gallery_tab( $gallery_items ); ?>
			</div>

			<div class="lc-customizer-panel" data-lc-panel="organizer" hidden>
				<?php self::render_organizer_tab( $post ); ?>
			</div>

			<div class="lc-customizer-panel" data-lc-panel="location" hidden>
				<?php self::render_location_tab( $post, $location_type ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * A post's gallery items, normalised to a list of
	 * ['type' => 'image', 'id' => N] or ['type' => 'video', 'url' => ..., 'video_id' => ...].
	 * Before 2.3.1 'lc_event_gallery' stored a plain flat array of
	 * attachment IDs (images only) - a bare number in the stored array is
	 * read as an old-format image entry, so nothing already saved is lost
	 * by this format changing.
	 */
	private static function get_gallery_items( $post_id ) {
		$raw = get_post_meta( $post_id, 'lc_event_gallery', true );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$items = array();

		foreach ( $raw as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['type'] ) ) {
				if ( 'video' === $entry['type'] && ! empty( $entry['url'] ) ) {
					$items[] = array(
						'type'     => 'video',
						'url'      => $entry['url'],
						'video_id' => $entry['video_id'] ?? self::youtube_id_from_url( $entry['url'] ),
					);
				} elseif ( 'image' === $entry['type'] && ! empty( $entry['id'] ) ) {
					$items[] = array( 'type' => 'image', 'id' => (int) $entry['id'] );
				}
				continue;
			}

			if ( is_numeric( $entry ) ) {
				$items[] = array( 'type' => 'image', 'id' => (int) $entry );
			}
		}

		return $items;
	}

	/** Pulls the video id out of any common YouTube URL shape (watch?v=, youtu.be/, embed/, shorts/) - used for the admin thumbnail preview. */
	private static function youtube_id_from_url( $url ) {
		if ( preg_match( '#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})#', (string) $url, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Images and videos, in the order added, each with a remove button.
	 * Images use the Media Library's own multi-select picker; a video is
	 * added by pasting a YouTube link (no upload - it stays hosted on
	 * YouTube, just embedded). No reordering or captions, by design,
	 * matching the images-only behaviour this already had.
	 */
	private static function render_gallery_tab( array $items ) {
		?>
		<p class="description"><?php esc_html_e( 'Add images or videos for this event - they show in the order you add them here. Paste a YouTube link to add a video.', 'lc-event-calendar' ); ?></p>
		<div class="lc-event-gallery" id="lc-event-gallery">
			<input type="hidden" name="lc_event_gallery" id="lc-event-gallery-ids" value="<?php echo esc_attr( wp_json_encode( $items ) ); ?>" />
			<div class="lc-event-gallery-grid" id="lc-event-gallery-grid">
				<?php foreach ( $items as $item ) : ?>
					<?php if ( 'video' === $item['type'] ) : ?>
						<div class="lc-event-gallery-item lc-event-gallery-item--video" data-type="video" data-url="<?php echo esc_attr( $item['url'] ); ?>">
							<?php if ( ! empty( $item['video_id'] ) ) : ?>
								<img src="<?php echo esc_url( 'https://img.youtube.com/vi/' . rawurlencode( $item['video_id'] ) . '/mqdefault.jpg' ); ?>" alt="" />
							<?php endif; ?>
							<span class="lc-event-gallery-play" aria-hidden="true">&#9658;</span>
							<button type="button" class="lc-event-gallery-remove" aria-label="<?php esc_attr_e( 'Remove video', 'lc-event-calendar' ); ?>">&times;</button>
						</div>
					<?php else : ?>
						<?php $thumb = wp_get_attachment_image_url( $item['id'], 'thumbnail' ); ?>
						<?php if ( ! $thumb ) : continue; endif; ?>
						<div class="lc-event-gallery-item" data-type="image" data-id="<?php echo esc_attr( $item['id'] ); ?>">
							<img src="<?php echo esc_url( $thumb ); ?>" alt="" />
							<button type="button" class="lc-event-gallery-remove" aria-label="<?php esc_attr_e( 'Remove image', 'lc-event-calendar' ); ?>">&times;</button>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<p class="lc-event-gallery-controls">
				<button type="button" class="button" id="lc-event-gallery-add"><?php esc_html_e( 'Add Images', 'lc-event-calendar' ); ?></button>
				<span class="lc-event-gallery-video-add">
					<input type="url" id="lc-event-gallery-video-url" placeholder="<?php esc_attr_e( 'Paste a YouTube link', 'lc-event-calendar' ); ?>" />
					<button type="button" class="button" id="lc-event-gallery-add-video"><?php esc_html_e( 'Add Video', 'lc-event-calendar' ); ?></button>
				</span>
			</p>
		</div>
		<?php
	}

	private static function render_organizer_tab( $post ) {
		$name     = get_post_meta( $post->ID, 'lc_event_organizer_name', true );
		$email    = get_post_meta( $post->ID, 'lc_event_organizer_email', true );
		$phone    = get_post_meta( $post->ID, 'lc_event_organizer_phone', true );
		$website  = get_post_meta( $post->ID, 'lc_event_organizer_website', true );
		$bio      = get_post_meta( $post->ID, 'lc_event_organizer_bio', true );
		$image_id = (int) get_post_meta( $post->ID, 'lc_event_organizer_image', true );
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		?>
		<table class="form-table lc-meta-table">
			<tr>
				<th><label for="lc-event-organizer-image-button"><?php esc_html_e( 'Photo', 'lc-event-calendar' ); ?></label></th>
				<td>
					<div class="lc-event-organizer-image" id="lc-event-organizer-image">
						<input type="hidden" name="lc_event_organizer_image" id="lc-event-organizer-image-id" value="<?php echo esc_attr( $image_id ?: '' ); ?>" />
						<div class="lc-event-organizer-image-preview" id="lc-event-organizer-image-preview" <?php echo $image_url ? '' : 'hidden'; ?>>
							<?php if ( $image_url ) : ?>
								<img src="<?php echo esc_url( $image_url ); ?>" alt="" />
							<?php endif; ?>
							<button type="button" class="lc-event-organizer-image-remove" aria-label="<?php esc_attr_e( 'Remove photo', 'lc-event-calendar' ); ?>">&times;</button>
						</div>
						<button type="button" class="button" id="lc-event-organizer-image-button"><?php esc_html_e( 'Choose Image', 'lc-event-calendar' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Optional.', 'lc-event-calendar' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="lc_event_organizer_name"><?php esc_html_e( 'Name', 'lc-event-calendar' ); ?></label></th>
				<td><input type="text" id="lc_event_organizer_name" name="lc_event_organizer_name" class="regular-text" value="<?php echo esc_attr( $name ); ?>" /></td>
			</tr>
			<tr>
				<th><label for="lc_event_organizer_email"><?php esc_html_e( 'Email', 'lc-event-calendar' ); ?></label></th>
				<td><input type="email" id="lc_event_organizer_email" name="lc_event_organizer_email" class="regular-text" value="<?php echo esc_attr( $email ); ?>" /></td>
			</tr>
			<tr>
				<th><label for="lc_event_organizer_phone"><?php esc_html_e( 'Phone', 'lc-event-calendar' ); ?></label></th>
				<td><input type="text" id="lc_event_organizer_phone" name="lc_event_organizer_phone" class="regular-text" value="<?php echo esc_attr( $phone ); ?>" /></td>
			</tr>
			<tr>
				<th><label for="lc_event_organizer_website"><?php esc_html_e( 'Website', 'lc-event-calendar' ); ?></label></th>
				<td><input type="url" id="lc_event_organizer_website" name="lc_event_organizer_website" class="regular-text" value="<?php echo esc_attr( $website ); ?>" placeholder="https://" /></td>
			</tr>
			<tr>
				<th><label for="lc_event_organizer_bio"><?php esc_html_e( 'Bio', 'lc-event-calendar' ); ?></label></th>
				<td><textarea id="lc_event_organizer_bio" name="lc_event_organizer_bio" rows="4" class="large-text"><?php echo esc_textarea( $bio ); ?></textarea></td>
			</tr>
		</table>
		<p class="description"><?php esc_html_e( 'All optional - shown for whoever\'s running this event, wherever entered.', 'lc-event-calendar' ); ?></p>
		<?php
	}

	private static function render_location_tab( $post, $location_type ) {
		$address       = get_post_meta( $post->ID, 'lc_event_location_address', true );
		$venue         = get_post_meta( $post->ID, 'lc_event_location_venue', true );
		$venue_website = get_post_meta( $post->ID, 'lc_event_location_venue_website', true );
		$meeting_link  = get_post_meta( $post->ID, 'lc_event_location_meeting_link', true );
		?>
		<p>
			<label><input type="radio" name="lc_event_location_type" value="online" class="lc-location-type-radio" <?php checked( 'online', $location_type ); ?> /> <?php esc_html_e( 'Online', 'lc-event-calendar' ); ?></label>
			<label><input type="radio" name="lc_event_location_type" value="physical" class="lc-location-type-radio" <?php checked( 'physical', $location_type ); ?> /> <?php esc_html_e( 'Physical', 'lc-event-calendar' ); ?></label>
		</p>
		<div id="lc-location-online-fields" <?php echo ( 'online' === $location_type ) ? '' : 'hidden'; ?>>
			<table class="form-table lc-meta-table">
				<tr>
					<th><label for="lc_event_location_meeting_link"><?php esc_html_e( 'Meeting Link', 'lc-event-calendar' ); ?></label></th>
					<td>
						<input type="url" id="lc_event_location_meeting_link" name="lc_event_location_meeting_link" class="regular-text" value="<?php echo esc_attr( $meeting_link ); ?>" placeholder="https://" />
						<p class="description"><?php esc_html_e( 'Zoom, Teams, Google Meet - wherever this event actually happens. Optional.', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<div id="lc-location-physical-fields" <?php echo ( 'physical' === $location_type ) ? '' : 'hidden'; ?>>
			<table class="form-table lc-meta-table">
				<tr>
					<th><label for="lc_event_location_venue"><?php esc_html_e( 'Venue Name', 'lc-event-calendar' ); ?></label></th>
					<td><input type="text" id="lc_event_location_venue" name="lc_event_location_venue" class="regular-text" value="<?php echo esc_attr( $venue ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="lc_event_location_address"><?php esc_html_e( 'Address', 'lc-event-calendar' ); ?></label></th>
					<td>
						<textarea id="lc_event_location_address" name="lc_event_location_address" rows="3" class="large-text"><?php echo esc_textarea( $address ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Optional.', 'lc-event-calendar' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="lc_event_location_venue_website"><?php esc_html_e( 'Venue Website', 'lc-event-calendar' ); ?></label></th>
					<td><input type="url" id="lc_event_location_venue_website" name="lc_event_location_venue_website" class="regular-text" value="<?php echo esc_attr( $venue_website ); ?>" placeholder="https://" /></td>
				</tr>
			</table>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// Saving
	// ------------------------------------------------------------------

	public static function save( $post_id, $post ) {
		$type = LC_Event_Calendar_Event_Types::get_type( $post->post_type );

		if ( ! $type ) {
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

		$payment_mode = sanitize_text_field( wp_unslash( $_POST['lc_event_payment_mode'] ?? '' ) );
		LC_Event_Calendar_Tickets::set_payment_mode( $post_id, $payment_mode );

		// Free means nothing is ever collected, so every ticket type's
		// price is forced back to £0.00 regardless of what was submitted -
		// see zero_out_prices()'s own docblock for why this is needed even
		// though the Price field is also disabled client-side while Free
		// is selected. This runs after class-tickets-admin.php's own
		// save_meta_box() (priority 10, this class is 20), so it's the
		// last word on this post's ticket type prices for this request.
		if ( LC_Event_Calendar_Tickets::PAYMENT_MODE_FREE === LC_Event_Calendar_Tickets::get_payment_mode( $post_id ) ) {
			LC_Event_Calendar_Tickets::zero_out_prices( $post_id );
		}

		self::save_description( $post_id );
		self::save_gallery( $post_id );
		self::save_organizer( $post_id );
		self::save_location( $post_id );
	}

	/**
	 * The Description tab's wp_editor() saves into post_content, same as
	 * Gutenberg used to, so it's stored via wp_update_post() rather than a
	 * meta key - this method un-hooks and re-hooks this exact save_post
	 * callback around that call so it can't recurse into itself.
	 */
	private static function save_description( $post_id ) {
		if ( ! isset( $_POST['lc_event_description'] ) ) {
			return;
		}

		$content = wp_kses_post( wp_unslash( $_POST['lc_event_description'] ) );

		remove_action( 'save_post', array( __CLASS__, 'save' ), 20 );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $content,
			)
		);
		add_action( 'save_post', array( __CLASS__, 'save' ), 20, 2 );
	}

	/**
	 * Decodes the gallery tab's hidden JSON field (kept in sync by
	 * event-editor.js as images/videos are added or removed) back into the
	 * same normalised item shape get_gallery_items() reads - so what's
	 * stored is always already in the current (since 2.3.1) format, with
	 * no legacy plain-ID rows re-appearing after a save.
	 */
	private static function save_gallery( $post_id ) {
		$raw     = wp_unslash( $_POST['lc_event_gallery'] ?? '' );
		$decoded = json_decode( $raw, true );
		$items   = array();

		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
					continue;
				}

				if ( 'video' === $entry['type'] && ! empty( $entry['url'] ) ) {
					$url = esc_url_raw( $entry['url'] );
					if ( $url ) {
						$items[] = array(
							'type'     => 'video',
							'url'      => $url,
							'video_id' => sanitize_text_field( $entry['video_id'] ?? '' ),
						);
					}
				} elseif ( 'image' === $entry['type'] && ! empty( $entry['id'] ) ) {
					$items[] = array( 'type' => 'image', 'id' => (int) $entry['id'] );
				}
			}
		}

		if ( $items ) {
			update_post_meta( $post_id, 'lc_event_gallery', $items );
		} else {
			delete_post_meta( $post_id, 'lc_event_gallery' );
		}
	}

	private static function save_organizer( $post_id ) {
		update_post_meta( $post_id, 'lc_event_organizer_name', sanitize_text_field( wp_unslash( $_POST['lc_event_organizer_name'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_organizer_email', sanitize_email( wp_unslash( $_POST['lc_event_organizer_email'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_organizer_phone', sanitize_text_field( wp_unslash( $_POST['lc_event_organizer_phone'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_organizer_website', esc_url_raw( wp_unslash( $_POST['lc_event_organizer_website'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_organizer_bio', sanitize_textarea_field( wp_unslash( $_POST['lc_event_organizer_bio'] ?? '' ) ) );

		$image_id = absint( wp_unslash( $_POST['lc_event_organizer_image'] ?? 0 ) );
		if ( $image_id ) {
			update_post_meta( $post_id, 'lc_event_organizer_image', $image_id );
		} else {
			delete_post_meta( $post_id, 'lc_event_organizer_image' );
		}
	}

	private static function save_location( $post_id ) {
		$location_type = ( 'physical' === ( $_POST['lc_event_location_type'] ?? '' ) ) ? 'physical' : 'online';

		update_post_meta( $post_id, 'lc_event_location_type', $location_type );
		update_post_meta( $post_id, 'lc_event_location_meeting_link', esc_url_raw( wp_unslash( $_POST['lc_event_location_meeting_link'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_location_address', sanitize_textarea_field( wp_unslash( $_POST['lc_event_location_address'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_location_venue', sanitize_text_field( wp_unslash( $_POST['lc_event_location_venue'] ?? '' ) ) );
		update_post_meta( $post_id, 'lc_event_location_venue_website', esc_url_raw( wp_unslash( $_POST['lc_event_location_venue_website'] ?? '' ) ) );
	}
}

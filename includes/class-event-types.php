<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User-defined event types. Instead of the plugin shipping two fixed post
 * types (Event, Workshop), site staff create their own from the Event
 * Types admin page - each one becomes a real WordPress post type,
 * registered dynamically from a stored definition rather than hardcoded
 * in PHP.
 *
 * Each type definition is:
 *   array(
 *       'label' => 'Carnival',  // what staff called it
 *       'mode'  => 'one_time',  // legacy only, see note below
 *       'color' => '#2563EB',   // its calendar accent colour
 *       'single_pages'    => true, // (since 2.3.7) whether each post has its own page
 *       'single_redirect' => '',   // (since 2.3.7) where visitors go when it doesn't
 *       'archive_slug'    => '',   // (since 2.3.7) optional listing page address
 *                                  // override, set in code only; see listing_slug()
 *   )
 * The last two are handled by class-single-pages.php.
 * keyed by its own staff-chosen slug (a plain, top-level post type name -
 * e.g. 'workshops', with no plugin prefix), all stored together under one
 * option so there is a single source of truth the admin pages, meta
 * boxes and REST endpoint all read from.
 *
 * As of 2.2.9.2, one-time vs recurring is chosen per POST (on that post's
 * own Schedule meta box - see class-meta-boxes.php), not per event type -
 * the same event type can freely mix one-time and recurring posts. The
 * 'mode' field above is kept only so a post saved before this change,
 * which has no explicit per-post choice recorded yet, keeps behaving
 * exactly as it did - see get_schedule_mode() below. It's no longer shown
 * or editable on the Event Types admin page, and every newly created type
 * simply defaults it to 'one_time' (unused for any post going forward).
 */
class LC_Event_Calendar_Event_Types {

	const OPTION_KEY     = 'lc_event_calendar_event_types';
	const MODE_ONE_TIME  = 'one_time';
	const MODE_RECURRING = 'recurring';

	/**
	 * Names WordPress core reserves for query vars, template tags and its
	 * own internals - register_post_type() silently refuses (or breaks
	 * things) if a post type is given one of these, so it's checked here
	 * first to give a clear error instead. This is the same list core
	 * itself checks against in wp-includes/post.php.
	 */
	const RESERVED_SLUGS = array(
		'action', 'attachment', 'author', 'author_name', 'calendar', 'cat', 'category',
		'category__and', 'category__in', 'category__not_in', 'category_name',
		'comments_per_page', 'comments_popup', 'custom', 'customize_messenger_channel',
		'customized', 'cpage', 'day', 'debug', 'embed', 'error', 'exact', 'feed', 'fields',
		'hour', 'link_category', 'm', 'minute', 'monthnum', 'name', 'nav_menu', 'nav_menu_item',
		'nonce', 'nopaging', 'offset', 'order', 'orderby', 'p', 'page', 'page_id', 'paged',
		'pagename', 'pb', 'perm', 'post', 'post__in', 'post__not_in', 'post_format',
		'post_mime_type', 'post_status', 'post_tag', 'post_type', 'posts',
		'posts_per_archive_page', 'posts_per_page', 'preview', 'revision', 'robots', 's',
		'search', 'second', 'sentence', 'showposts', 'static', 'status', 'subpost',
		'subpost_id', 'tag', 'tag__and', 'tag__in', 'tag__not_in', 'tag_id', 'tag_slug__and',
		'tag_slug__in', 'taxonomy', 'tb', 'template', 'theme', 'title', 'type', 'types', 'w',
		'withcomments', 'withoutcomments', 'year',
	);

	public static function init() {
		// Priority 5: run before anything else on 'init' that expects
		// these post types to already exist.
		add_action( 'init', array( __CLASS__, 'register_post_types' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_merge_short_descriptions' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'disable_block_editor' ), 10, 2 );
		add_filter( 'manage_posts_columns', array( __CLASS__, 'add_admin_columns' ), 10, 2 );
		add_action( 'manage_posts_custom_column', array( __CLASS__, 'render_admin_column' ), 10, 2 );
		// Elementor Pro's Theme Builder, take 1 (since 2.3.5) - a low-cost
		// extra measure, kept alongside the more reliable take 2 below since
		// it's a harmless no-op filter on any request that never reads it.
		// See add_to_elementor_pro_post_types()'s own docblock.
		add_filter( 'elementor_pro/utils/get_public_post_types', array( __CLASS__, 'add_to_elementor_pro_post_types' ) );
		// Elementor Pro's Theme Builder, take 2 and the one that actually
		// matters (since 2.3.6) - see register_elementor_conditions()'s own
		// docblock for the full story of why take 1 wasn't reliable and this
		// is Elementor's own documented way to do it properly.
		add_action( 'elementor/theme/register_conditions', array( __CLASS__, 'register_elementor_conditions' ) );
	}

	/**
	 * Take 1 at getting event types into Elementor Pro's Theme Builder
	 * (since 2.3.5, superseded as the primary fix by
	 * register_elementor_conditions() below in 2.3.6): this filter name was
	 * reported in a handful of user forum threads as a way to add a post
	 * type to Theme Builder's own post type list, but isn't part of
	 * Elementor's own developer documentation and didn't reliably work in
	 * practice. It's left in place since it costs nothing - this filter
	 * simply never fires on a site whose Elementor Pro version doesn't read
	 * it - not because it's confirmed to do anything.
	 */
	public static function add_to_elementor_pro_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			$post_types = array();
		}

		foreach ( self::get_types() as $post_type => $type ) {
			$post_types[ $post_type ] = self::pluralize( $type['label'] ?? __( 'Event', 'lc-event-calendar' ) );
		}

		return $post_types;
	}

	/**
	 * Take 2 (since 2.3.6), and the one Elementor's own developer docs
	 * (developers.elementor.com/docs/theme-conditions/) actually describe:
	 * a post type doesn't get its own category in Theme Builder's Display
	 * Conditions ("Where do you want to display your Template?") just by
	 * being registered, or by anything ticked in Elementor's settings - it
	 * has to be registered as a proper condition class extending Elementor
	 * Pro's own Condition_Base, via this action, the same mechanism
	 * Elementor uses internally for its own built-in Post/Page/Media
	 * entries. One LC_Event_Calendar_Elementor_Condition instance
	 * (class-elementor-condition.php - deliberately not loaded until this
	 * point, see that file's own docblock for why) is registered per stored
	 * event type, so each shows up as its own separately labelled entry.
	 *
	 * This action only ever fires from inside Elementor Pro's own code, so
	 * by the time this callback runs, Condition_Base is guaranteed to exist
	 * - there's nothing here that needs an is_plugin_active() check of its
	 * own on top of that.
	 *
	 * Wrapped in try/catch (since 2.3.6) as a safety net against an
	 * Elementor Pro version whose Condition_Base contract has changed in a
	 * way that isn't compatible with class-elementor-condition.php (a
	 * signature mismatch throws a PHP Error, not an Exception, hence
	 * catching \Throwable rather than just \Exception) - failing to add
	 * event types to this one screen should never be able to take down
	 * Theme Builder, or the wider wp-admin, for every other post type too.
	 */
	public static function register_elementor_conditions( $conditions_manager ) {
		if ( ! is_object( $conditions_manager ) || ! method_exists( $conditions_manager, 'get_condition' ) ) {
			return;
		}

		try {
			$singular = $conditions_manager->get_condition( 'singular' );
			if ( ! $singular || ! method_exists( $singular, 'register_sub_condition' ) ) {
				return;
			}

			if ( ! class_exists( 'LC_Event_Calendar_Elementor_Condition' ) ) {
				require_once LC_EVENT_CALENDAR_PATH . 'includes/class-elementor-condition.php';
			}

			foreach ( self::get_types() as $post_type => $type ) {
				$label     = self::pluralize( $type['label'] ?? __( 'Event', 'lc-event-calendar' ) );
				$condition = new LC_Event_Calendar_Elementor_Condition();
				$condition->set_post_type( $post_type, $label );
				$singular->register_sub_condition( $condition );
			}
		} catch ( \Throwable $e ) {
			// Deliberate: this is the only trace of a Condition_Base contract
			// mismatch that would otherwise fail completely silently (see
			// docblock above) - check the PHP error log (not necessarily
			// visible on-screen) if event types still aren't appearing in
			// Theme Builder after installing a version with this fix.
			error_log( 'LC Event Calendar: Elementor Pro Theme Builder condition registration failed - ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	// ------------------------------------------------------------------
	// Admin post-list columns (since 2.3.1) - Nearest Date, Schedule
	// (Recurring/One-time), Location, Organizer, Price and Attendees on
	// every event type's own "All <Type>" list, so staff can see the
	// state of their events at a glance without opening each one. Uses
	// the generic manage_posts_columns/manage_posts_custom_column hooks
	// (rather than the per-post-type manage_{$post_type}_posts_columns
	// variant) so a type created after this file's init() has already run
	// still gets these columns with no extra wiring - type_exists() bails
	// out immediately for every other post type's own list.
	// ------------------------------------------------------------------

	public static function add_admin_columns( $columns, $post_type ) {
		if ( ! self::type_exists( $post_type ) ) {
			return $columns;
		}

		$new_columns = array(
			'lc_nearest_date' => __( 'Nearest Date', 'lc-event-calendar' ),
			'lc_schedule'     => __( 'Schedule', 'lc-event-calendar' ),
			'lc_location'     => __( 'Location', 'lc-event-calendar' ),
			'lc_organizer'    => __( 'Organizer', 'lc-event-calendar' ),
			'lc_price'        => __( 'Price', 'lc-event-calendar' ),
			'lc_attendees'    => __( 'Attendees', 'lc-event-calendar' ),
		);

		// Inserted just before the built-in "Date" column, if there is one,
		// so the list still ends with when the post itself was
		// published/modified - otherwise (a "Date" column removed by
		// another plugin) simply appended.
		if ( isset( $columns['date'] ) ) {
			$date = $columns['date'];
			unset( $columns['date'] );
			$columns = array_merge( $columns, $new_columns );
			$columns['date'] = $date;
			return $columns;
		}

		return array_merge( $columns, $new_columns );
	}

	public static function render_admin_column( $column, $post_id ) {
		if ( ! self::type_exists( get_post_type( $post_id ) ) ) {
			return;
		}

		// A plain, static placeholder - not user input, so no escaping
		// function is needed around it, same as the rest of this plugin's
		// admin screens use a bare "-" or "&#8212;" for "nothing here".
		$dash = '—';

		switch ( $column ) {
			case 'lc_nearest_date':
				$sessions = LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, 1 );
				echo ! empty( $sessions[0]['start'] ) ? esc_html( $sessions[0]['start']->format( LC_Event_Calendar_Customizer::date_format() ) ) : esc_html( $dash );
				break;

			case 'lc_schedule':
				echo self::MODE_RECURRING === self::get_schedule_mode( $post_id ) ? esc_html__( 'Recurring', 'lc-event-calendar' ) : esc_html__( 'One-time', 'lc-event-calendar' );
				break;

			case 'lc_location':
				$location_type = get_post_meta( $post_id, 'lc_event_location_type', true );
				echo 'physical' === $location_type ? esc_html__( 'Physical', 'lc-event-calendar' ) : esc_html__( 'Online', 'lc-event-calendar' );
				break;

			case 'lc_organizer':
				$organizer = get_post_meta( $post_id, 'lc_event_organizer_name', true );
				echo $organizer ? esc_html( $organizer ) : esc_html( $dash );
				break;

			case 'lc_price':
				if ( ! LC_Event_Calendar_Tickets::tickets_enabled( $post_id ) ) {
					echo esc_html( $dash );
					break;
				}
				$summary = LC_Event_Calendar_Tickets::price_summary_for_post( $post_id );
				echo $summary ? esc_html( $summary ) : esc_html( $dash );
				break;

			case 'lc_attendees':
				echo LC_Event_Calendar_Tickets::tickets_enabled( $post_id ) ? esc_html( LC_Event_Calendar_Tickets::total_sold_for_post( $post_id ) ) : esc_html( $dash );
				break;
		}
	}

	/**
	 * Gutenberg is switched off entirely for every event type (since
	 * 2.2.9.9) - the post edit screen's own "editor" support is already
	 * removed below (build_post_type_args()), which is enough on its own
	 * for WordPress to skip the block editor, but this filter makes that
	 * explicit rather than relying on it as a side effect. The whole
	 * "long description" that used to live in Gutenberg's content area is
	 * now the Description tab on the plugin's own tabbed edit screen (see
	 * class-event-editor.php), stored in post_content exactly as before so
	 * themes calling the_content() on a single event page keep working
	 * unchanged.
	 */
	public static function disable_block_editor( $use_block_editor, $post_type ) {
		if ( self::type_exists( $post_type ) ) {
			return false;
		}

		return $use_block_editor;
	}

	/**
	 * All stored event types, keyed by post type slug.
	 */
	public static function get_types() {
		$types = get_option( self::OPTION_KEY, array() );
		return is_array( $types ) ? $types : array();
	}

	public static function get_type( $post_type ) {
		$types = self::get_types();
		return $types[ $post_type ] ?? null;
	}

	public static function type_exists( $post_type ) {
		return null !== self::get_type( $post_type );
	}

	public static function register_post_types() {
		foreach ( self::get_types() as $post_type => $type ) {
			if ( post_type_exists( $post_type ) ) {
				continue;
			}
			register_post_type( $post_type, self::build_post_type_args( $type, $post_type ) );
		}
	}

	private static function build_post_type_args( array $type, $post_type ) {
		$name   = $type['label'] ?? __( 'Event', 'lc-event-calendar' );
		$plural = self::pluralize( $name );

		return array(
			'labels'       => array(
				'name'          => $plural,
				'singular_name' => $name,
				'add_new_item'  => sprintf( /* translators: %s: event type name */ __( 'Add New %s', 'lc-event-calendar' ), $name ),
				'edit_item'     => sprintf( /* translators: %s: event type name */ __( 'Edit %s', 'lc-event-calendar' ), $name ),
				'all_items'     => $plural,
				'search_items'  => sprintf( /* translators: %s: plural event type name */ __( 'Search %s', 'lc-event-calendar' ), $plural ),
				'not_found'     => sprintf( /* translators: %s: plural event type name, lowercased */ __( 'No %s found', 'lc-event-calendar' ), strtolower( $plural ) ),
			),
			'public'       => true,
			// A type with individual pages switched off is kept out of the
			// site's own search; its addresses redirect (class-single-pages.php).
			'exclude_from_search' => isset( $type['single_pages'] ) && ! $type['single_pages'],
			// The type's listing page ("archive"), at the type's own slug
			// (/workshop/) - or, for a type with individual pages switched
			// off, automatically at the plural (/workshops/), see listing_slug().
			'has_archive'  => self::listing_slug( $post_type, $type ) ?: true,
			'show_in_rest' => true,
			'rest_base'    => $post_type,
			'menu_icon'    => 'dashicons-calendar-alt',
			// No 'editor' support (since 2.2.9.9, alongside the Gutenberg
			// removal above) - WordPress then renders no content editor box
			// of its own at all, native or block, leaving the tabbed edit
			// screen's own Description tab (class-event-editor.php) as the
			// only way to edit this content. It's still stored as ordinary
			// post_content underneath, so this has no effect on anything
			// that reads it, including a theme's own the_content() call.
			// No 'excerpt' support either (since 2.3.1) - the Description
			// tab's own Short Description field already covers that need,
			// so WordPress's native Excerpt box is never shown at all.
			// 'elementor' (since 2.3.4) - this is Elementor's own documented
			// support flag (see developers.elementor.com/custom-post-type-support),
			// separate from any of WordPress's native ones above. Without it,
			// a newly created event type is invisible to Elementor until a
			// site admin manually ticks it on Elementor > Settings > General
			// > Post Types - a step easy to miss, especially since every
			// event type is created dynamically from this plugin's own admin
			// screen rather than declared once in code. Declaring it here
			// instead means "Edit with Elementor" and Theme Builder display
			// conditions pick up every event type automatically, with no
			// extra step in Elementor's settings. It has no effect on this
			// plugin's own tabbed edit screen (class-event-editor.php) - that
			// still renders as normal metaboxes underneath, and staff can
			// switch back to it at any time via Elementor's own "Back to
			// WordPress Editor" link.
			'supports'     => array( 'title', 'thumbnail', 'elementor' ),
			// The post type's own slug is now a plain, top-level name (no
			// "lc_" prefix), so its public URLs read straight off it too -
			// e.g. a "workshops" type gives /workshops/event-name/.
			'rewrite'      => array( 'slug' => $post_type ),
		);
	}

	/**
	 * Deliberately simple English pluralisation (staff-entered names are
	 * short, everyday words) rather than a full inflector library.
	 */
	private static function pluralize( $name ) {
		$lower = strtolower( $name );

		if ( '' === $lower ) {
			return $name;
		}

		if ( 's' === substr( $lower, -1 ) ) {
			return $name;
		}

		if ( 'y' === substr( $lower, -1 ) && strlen( $lower ) > 1 && ! in_array( substr( $lower, -2, 1 ), array( 'a', 'e', 'i', 'o', 'u' ), true ) ) {
			return substr( $name, 0, -1 ) . 'ies';
		}

		return $name . 's';
	}

	/**
	 * Validates a staff-entered slug: lower-cased/underscored via
	 * sanitize_key(), checked against WordPress's 20-character post type
	 * limit, its reserved-word list, and any slug already in use (by
	 * another event type, or by WordPress/another plugin's own post
	 * type). $ignore_type lets an update skip the "already in use" check
	 * against the type's own existing slug.
	 */
	public static function validate_slug( $slug, $ignore_type = '' ) {
		$slug = sanitize_key( $slug );

		if ( '' === $slug ) {
			return new WP_Error( 'lc_event_calendar_missing_slug', __( 'Please enter a slug.', 'lc-event-calendar' ) );
		}

		if ( strlen( $slug ) > 20 ) {
			return new WP_Error( 'lc_event_calendar_slug_too_long', __( 'Slug must be 20 characters or fewer - this is a WordPress limit on post type names.', 'lc-event-calendar' ) );
		}

		if ( in_array( $slug, self::RESERVED_SLUGS, true ) ) {
			return new WP_Error(
				'lc_event_calendar_slug_reserved',
				sprintf( /* translators: %s: the slug that was entered */ __( '"%s" is a name WordPress reserves for its own use and can\'t be used as a slug. Please choose another.', 'lc-event-calendar' ), $slug )
			);
		}

		$existing = self::get_types();

		if ( isset( $existing[ $slug ] ) && $slug !== $ignore_type ) {
			return new WP_Error( 'lc_event_calendar_slug_taken', __( 'That slug is already used by another event type.', 'lc-event-calendar' ) );
		}

		if ( $slug !== $ignore_type && ! isset( $existing[ $slug ] ) && post_type_exists( $slug ) ) {
			return new WP_Error( 'lc_event_calendar_slug_reserved', __( 'That slug is already used by WordPress or another plugin. Please choose another.', 'lc-event-calendar' ) );
		}

		return $slug;
	}

	/**
	 * Creates a new event type and immediately registers + flushes rewrite
	 * rules for it, so it's usable (including its archive URL) the moment
	 * the admin page redirects back.
	 */
	public static function create_type( array $data ) {
		$name = sanitize_text_field( $data['label'] ?? '' );

		if ( ! $name ) {
			return new WP_Error( 'lc_event_calendar_missing_name', __( 'Please enter a display name for the event type.', 'lc-event-calendar' ) );
		}

		$slug = self::validate_slug( $data['slug'] ?? '' );

		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		// 'mode' is no longer configured per type (see the class docblock) -
		// every new type stores this as a harmless, unused default.
		$mode  = self::MODE_ONE_TIME;
		$color = self::sanitize_color( $data['color'] ?? '', '#2563EB' );

		$types          = self::get_types();
		$types[ $slug ] = array(
			'label' => $name,
			'mode'  => $mode,
			'color' => $color,
			'single_pages'    => ! isset( $data['single_pages'] ) || (bool) $data['single_pages'],
			'single_redirect' => esc_url_raw( trim( (string) ( $data['single_redirect'] ?? '' ) ) ),
			'archive_slug'    => self::sanitize_archive_slug( $data['archive_slug'] ?? '', $slug ),
		);
		update_option( self::OPTION_KEY, $types );

		self::register_post_types();
		flush_rewrite_rules();

		return $slug;
	}

	/**
	 * Updates a type's label/colour. The slug itself never changes once
	 * created, so existing posts and URLs are never orphaned by an edit -
	 * the slug field is shown read-only on the edit form. 'mode' is no
	 * longer editable here (see the class docblock) - whatever value the
	 * type already has stays untouched, as a read-only fallback for any of
	 * its posts saved before scheduling became a per-post setting.
	 */
	public static function update_type( $post_type, array $data ) {
		$types = self::get_types();

		if ( ! isset( $types[ $post_type ] ) ) {
			return new WP_Error( 'lc_event_calendar_unknown_type', __( 'That event type no longer exists.', 'lc-event-calendar' ) );
		}

		$old_archive = self::listing_slug( $post_type, $types[ $post_type ] );

		if ( ! empty( $data['label'] ) ) {
			$types[ $post_type ]['label'] = sanitize_text_field( $data['label'] );
		}

		if ( isset( $data['color'] ) ) {
			$types[ $post_type ]['color'] = self::sanitize_color( $data['color'], $types[ $post_type ]['color'] ?? '#2563EB' );
		}

		if ( isset( $data['single_pages'] ) ) {
			$types[ $post_type ]['single_pages'] = (bool) $data['single_pages'];
		}

		if ( isset( $data['single_redirect'] ) ) {
			$types[ $post_type ]['single_redirect'] = esc_url_raw( trim( (string) $data['single_redirect'] ) );
		}

		if ( isset( $data['archive_slug'] ) ) {
			$types[ $post_type ]['archive_slug'] = self::sanitize_archive_slug( $data['archive_slug'], $post_type );
		}

		update_option( self::OPTION_KEY, $types );

		// A new listing page address needs new rewrite rules. The post type
		// was registered with the old address earlier in this request, so
		// register it again with the new one before flushing.
		if ( self::listing_slug( $post_type, $types[ $post_type ] ) !== $old_archive ) {
			if ( post_type_exists( $post_type ) ) {
				unregister_post_type( $post_type ); // also drops its old rewrite rules
			}
			register_post_type( $post_type, self::build_post_type_args( $types[ $post_type ], $post_type ) );
			flush_rewrite_rules();
		}

		return true;
	}

	/**
	 * Removes a type. If $delete_posts is true, every post of that type is
	 * permanently deleted first (bypassing Trash), along with any images
	 * attached to those posts (featured image and any media uploaded
	 * directly to them), so nothing orphaned - post or image - is left
	 * behind in the database; otherwise the posts simply stay in the
	 * database, inaccessible through wp-admin until a type with the same
	 * slug exists again.
	 *
	 * The post type is also unregistered immediately (not just removed
	 * from the stored option) so post_type_exists()/count_posts() reflect
	 * the deletion right away, within the same request.
	 */
	public static function delete_type( $post_type, $delete_posts = false ) {
		$types = self::get_types();

		if ( ! isset( $types[ $post_type ] ) ) {
			return;
		}

		if ( $delete_posts ) {
			$post_ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			foreach ( $post_ids as $post_id ) {
				self::delete_attached_media( $post_id );
				wp_delete_post( $post_id, true );
			}
		}

		unset( $types[ $post_type ] );
		update_option( self::OPTION_KEY, $types );

		if ( post_type_exists( $post_type ) ) {
			unregister_post_type( $post_type );
		}

		flush_rewrite_rules();
	}

	/**
	 * Deletes every image attached to a post before the post itself goes:
	 * its featured image (which may or may not have post_parent set to
	 * the post, depending on how it was uploaded) and any other media
	 * library item uploaded directly to it. wp_delete_post() alone does
	 * NOT do this - attachments are left behind as orphaned rows and
	 * files unless removed explicitly, which is what this does.
	 */
	private static function delete_attached_media( $post_id ) {
		$thumbnail_id = get_post_thumbnail_id( $post_id );
		if ( $thumbnail_id ) {
			wp_delete_attachment( $thumbnail_id, true );
		}

		$attachment_ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $post_id,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * How many posts (any status other than auto-draft) currently exist
	 * under a type, shown on the Event Types page so staff know what a
	 * deletion would affect. Queries the database directly rather than
	 * going through wp_count_posts()'s cache, so a type that's just been
	 * emptied - or a new type that happens to reuse a slug - never shows
	 * a stale number left over from before.
	 */
	public static function count_posts( $post_type ) {
		global $wpdb;

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'auto-draft'",
				$post_type
			)
		);

		return (int) $count;
	}

	/**
	 * Whether a given POST is currently one-time or recurring - the
	 * per-post setting introduced in 2.2.9.2 (see class-meta-boxes.php's
	 * Schedule meta box), not the type-level 'mode' field above.
	 *
	 * Resolution order:
	 *   1. The post's own 'lc_schedule_mode' meta, if it's ever been saved
	 *      through the Schedule meta box - this is the normal case for
	 *      anything created or re-saved from 2.2.9.2 onward.
	 *   2. A brand new, never-yet-saved post (WordPress's own 'auto-draft'
	 *      status) has no per-post choice yet and no existing content to
	 *      preserve, so it simply starts as one-time.
	 *   3. Anything else - a real post saved before this became a
	 *      per-post setting - falls back to its event type's old 'mode',
	 *      so nothing already on the site changes behaviour until that
	 *      post is next saved (which then records lc_schedule_mode
	 *      explicitly, and this fallback stops applying to it).
	 */
	public static function get_schedule_mode( $post_id ) {
		$mode = get_post_meta( $post_id, 'lc_schedule_mode', true );

		if ( self::MODE_RECURRING === $mode || self::MODE_ONE_TIME === $mode ) {
			return $mode;
		}

		if ( 'auto-draft' === get_post_status( $post_id ) ) {
			return self::MODE_ONE_TIME;
		}

		$type = self::get_type( get_post_type( $post_id ) );

		if ( $type && self::MODE_RECURRING === ( $type['mode'] ?? '' ) ) {
			return self::MODE_RECURRING;
		}

		return self::MODE_ONE_TIME;
	}

	/**
	 * A post's short description. One field for every post since 2.3.11:
	 * lc_event_short_description, whether the post is one-time or
	 * recurring. Recurring posts used to keep theirs in
	 * lc_workshop_short_description, which is still read as a fallback for
	 * any post not yet moved over (see maybe_merge_short_descriptions()).
	 */
	public static function short_description( $post_id ) {
		$desc = (string) get_post_meta( $post_id, 'lc_event_short_description', true );

		if ( '' === trim( $desc ) ) {
			$desc = (string) get_post_meta( $post_id, 'lc_workshop_short_description', true );
		}

		return $desc;
	}

	/**
	 * One-off, the first time wp-admin loads after updating to 2.3.11:
	 * copies every recurring post's old lc_workshop_short_description into
	 * lc_event_short_description (where that's still empty), so Elementor
	 * or anything else reading the one field finds every description. The
	 * old value is left in place; saving the post removes it.
	 */
	public static function maybe_merge_short_descriptions() {
		if ( get_option( 'lc_event_calendar_short_descriptions_merged' ) ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'      => array_keys( self::get_types() ) ?: 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => 'lc_workshop_short_description', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);

		foreach ( $ids as $post_id ) {
			$old = (string) get_post_meta( $post_id, 'lc_workshop_short_description', true );

			if ( '' !== trim( $old ) && '' === trim( (string) get_post_meta( $post_id, 'lc_event_short_description', true ) ) ) {
				update_post_meta( $post_id, 'lc_event_short_description', $old );
			}
		}

		update_option( 'lc_event_calendar_short_descriptions_merged', 1, false );
	}

	/**
	 * Where a type's listing (archive) page lives, as a single URL segment,
	 * or '' for WordPress's default (the type's own slug, /workshop/).
	 *
	 * A type with individual pages switched off gets its listing at the
	 * plural automatically ('workshop' gives /workshops/), with nothing to
	 * set up: that's where an ACF post type's archive usually lived, so an
	 * existing Elementor "[Type] archive" template keeps showing at the
	 * same address. A slug already ending in "s" stays as it is. An
	 * 'archive_slug' stored on the type overrides this.
	 */
	public static function listing_slug( $post_type, array $type = null ) {
		$type = null === $type ? self::get_type( $post_type ) : $type;

		if ( ! empty( $type['archive_slug'] ) ) {
			return $type['archive_slug'];
		}

		if ( ! isset( $type['single_pages'] ) || $type['single_pages'] ) {
			return '';
		}

		if ( 's' === substr( $post_type, -1 ) ) {
			return '';
		}

		return 'y' === substr( $post_type, -1 ) && ! in_array( substr( $post_type, -2, 1 ), array( 'a', 'e', 'i', 'o', 'u' ), true )
			? substr( $post_type, 0, -1 ) . 'ies'
			: $post_type . 's';
	}

	/**
	 * A listing page address is a single URL segment ('workshops'). Blank,
	 * or the same as the type's own slug, means "use the default".
	 */
	private static function sanitize_archive_slug( $value, $post_type ) {
		$value = sanitize_title( trim( (string) $value, " /\t\n\r\0\x0B" ) );

		return $value === $post_type ? '' : $value;
	}

	private static function sanitize_color( $color, $fallback ) {
		$color = sanitize_text_field( $color );

		return preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ? $color : $fallback;
	}
}

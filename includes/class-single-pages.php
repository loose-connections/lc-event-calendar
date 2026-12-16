<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-event-type "Individual pages" switch (LC Calendar > Event Types).
 *
 * On by default: every post of a type has its own page, as it always has.
 * Switched off, for a type whose posts are only ever listed together (e.g.
 * Workshops that all live on one shared /workshops page):
 *
 *   - Any front-end address under the type's slug past the slug itself -
 *     /workshop/name/, /workshop/name/anything/, an old or deleted post's
 *     address, and the type's own archive at /workshop/ - is sent to the
 *     type's "Redirect to" address with a permanent (301) redirect.
 *     The exception is the type's listing page, which moves automatically
 *     to the plural address (/workshops/, see
 *     LC_Event_Calendar_Event_Types::listing_slug()): that's where the
 *     posts are listed, so it's left alone, shows every post (no paging),
 *     and is the default redirect target.
 *   - The type is left out of WordPress's own search, and out of the core,
 *     Yoast and Rank Math XML sitemaps.
 *   - Calendar entries link straight to the redirect address (unless
 *     Settings > Integrations > Calendar links sets a different one), and
 *     the click popup's button reads "Find out more" instead of "View
 *     event page".
 *
 * The post type itself stays public, so wp-admin, the REST API, Elementor's
 * editor and previews all keep working; logged-in previews and Elementor's
 * editor preview are never redirected.
 *
 * Stored on each event type as 'single_pages' (bool, default true) and
 * 'single_redirect' (optional URL). If no redirect address is set, the
 * type's listing page is used.
 */
class LC_Event_Calendar_Single_Pages {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_action( 'pre_get_posts', array( __CLASS__, 'show_all_on_listing' ) );
		add_filter( 'lc_event_calendar_event_url', array( __CLASS__, 'filter_event_url' ), 4, 3 );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'filter_core_sitemap' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( __CLASS__, 'filter_exclude_post_type' ), 10, 2 );
		add_filter( 'rank_math/sitemap/exclude_post_type', array( __CLASS__, 'filter_exclude_post_type' ), 10, 2 );
	}

	public static function has_pages( $post_type ) {
		$type = LC_Event_Calendar_Event_Types::get_type( $post_type );

		return ! $type || ! isset( $type['single_pages'] ) || (bool) $type['single_pages'];
	}

	/**
	 * Where a type with individual pages switched off sends visitors.
	 */
	public static function redirect_url( $post_type ) {
		$type = LC_Event_Calendar_Event_Types::get_type( $post_type );

		if ( ! empty( $type['single_redirect'] ) ) {
			return $type['single_redirect'];
		}

		$listing = get_post_type_archive_link( $post_type );
		if ( $listing ) {
			return $listing;
		}

		if ( class_exists( 'LC_Event_Calendar_Integrations' ) ) {
			$urls = LC_Event_Calendar_Integrations::get_settings()['calendar_urls'];
			if ( ! empty( $urls[ $post_type ] ) ) {
				return $urls[ $post_type ];
			}
		}

		return home_url( '/' );
	}

	private static function types_without_pages() {
		$types = array();

		foreach ( array_keys( LC_Event_Calendar_Event_Types::get_types() ) as $post_type ) {
			if ( ! self::has_pages( $post_type ) ) {
				$types[] = $post_type;
			}
		}

		return $types;
	}

	public static function maybe_redirect() {
		if ( is_admin() ) {
			return;
		}

		// Staff previewing a post, or editing it in Elementor, still see it.
		// Only someone who can edit posts gets this; adding ?preview=true to
		// an address doesn't get a visitor past the redirect.
		if ( current_user_can( 'edit_posts' ) && ( is_preview() || isset( $_GET['preview'] ) || isset( $_GET['elementor-preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$post_types = self::types_without_pages();

		if ( empty( $post_types ) ) {
			return;
		}

		// The request's path relative to the site's own home path, so this
		// works the same for a site installed in a subfolder.
		$request   = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path      = trim( (string) $request, '/' );
		$home_path = trim( $home_path, '/' );

		if ( '' !== $home_path && 0 === strpos( $path . '/', $home_path . '/' ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		$first = strtok( $path, '/' );

		foreach ( $post_types as $post_type ) {
			$by_path  = ( false !== $first && rawurldecode( $first ) === $post_type );
			// A listing page with its own address (e.g. /workshops/) stays.
			if ( is_post_type_archive( $post_type ) && self::has_own_listing( $post_type ) ) {
				continue;
			}

			$by_query = is_singular( $post_type ) || is_post_type_archive( $post_type );

			if ( ! $by_path && ! $by_query ) {
				continue;
			}

			$target = self::redirect_url( $post_type );

			// Never redirect a page to itself (e.g. a redirect address that
			// happens to sit under the same slug).
			$target_path = trim( (string) wp_parse_url( $target, PHP_URL_PATH ), '/' );
			if ( $target_path === trim( (string) $request, '/' ) ) {
				return;
			}

			wp_redirect( $target, 301, 'LC Event Calendar' ); // phpcs:ignore WordPress.Security.SafeRedirect - a staff-entered address, may be off-site.
			exit;
		}
	}

	public static function has_own_listing( $post_type ) {
		$type = LC_Event_Calendar_Event_Types::get_type( $post_type );

		return true; // with pages off, the listing is always kept (see listing_slug())
	}

	/**
	 * With no individual pages, the listing page is the only place a type's
	 * posts appear, so it lists all of them rather than WordPress's default
	 * of 10 per page (S.i.A. has 12 workshops on one page).
	 */
	public static function show_all_on_listing( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		foreach ( self::types_without_pages() as $post_type ) {
			if ( $query->is_post_type_archive( $post_type ) && self::has_own_listing( $post_type ) ) {
				$query->set( 'posts_per_page', -1 );
				return;
			}
		}
	}

	public static function filter_event_url( $url, $post_id, $post_type ) {
		return self::has_pages( $post_type ) ? $url : self::redirect_url( $post_type );
	}

	public static function filter_core_sitemap( $post_types ) {
		foreach ( self::types_without_pages() as $post_type ) {
			unset( $post_types[ $post_type ] );
		}

		return $post_types;
	}

	public static function filter_exclude_post_type( $exclude, $post_type ) {
		return in_array( $post_type, self::types_without_pages(), true ) ? true : $exclude;
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-hosted auto-updates via GitHub Releases, using WordPress's native
 * "Update URI" plugin header mechanism (built into WP core since 5.8 -
 * no bundled third-party library needed). Once this is set up, a new
 * release shows up as a normal "Update available" notice on the Plugins
 * page with a one-click update, exactly like a WordPress.org plugin.
 *
 * SETUP (see README.md "Auto-updates" for the full walkthrough):
 *   1. Push this plugin to a GitHub repo. self::repo_slug() below is
 *      already set to 'loose-connections/lc-event-calendar' - change it
 *      only if this build is ever pushed to a different repo.
 *   2. Install this build on a site once, as normal (manually).
 *   3. For every release after that: bump the Version header in
 *      lc-event-calendar.php, commit, then create a GitHub Release
 *      whose tag matches the version (e.g. "1.0.2"), and attach the
 *      built lc-event-calendar.zip to it as a release asset. Sites
 *      pick up the update within the cache window below (or
 *      immediately via the "Check for updates" link/button).
 *
 * If the GitHub repo is private, set a fine-grained personal access
 * token (read-only, contents) via the 'lc_event_calendar_github_token'
 * filter - do this per site (e.g. in a small mu-plugin), never by
 * committing the token into this plugin's own repo.
 */
class LC_Event_Calendar_Updater {

	const CACHE_KEY = 'lc_event_calendar_update_check';

	const CHECK_ACTION = 'lc_event_calendar_check_update';

	const INSTALL_ACTION = 'lc_event_calendar_install_update';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check_for_update' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );

		// Runs last, after anything else hooked into WordPress's own
		// update_plugins cache (e.g. Advanced Custom Fields' updater,
		// which has been found to rebuild that cache in a way that drops
		// other plugins' entries) - see ensure_own_entry_survives() below.
		// Kept as a fallback for WordPress's own Plugins-page update
		// notice, which has no other way to work - the Settings page
		// itself no longer has an install button at all, since 2.2.9.8
		// (see get_latest_download_url() below).
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'ensure_own_entry_survives' ), PHP_INT_MAX );

		add_filter( 'plugin_action_links_' . plugin_basename( LC_EVENT_CALENDAR_FILE ), array( __CLASS__, 'add_check_update_link' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_check_update' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_install_update' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_checked_notice' ) );
	}

	/**
	 * Adds a "Check for updates" link to this plugin's row on the Plugins
	 * page, alongside "Deactivate" etc. Lets Paddy force a fresh look at
	 * GitHub without waiting out the cache window or going via Dashboard
	 * -> Updates.
	 */
	public static function add_check_update_link( $links ) {
		$url = wp_nonce_url(
			add_query_arg( self::CHECK_ACTION, '1', admin_url( 'plugins.php' ) ),
			self::CHECK_ACTION
		);

		$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'lc-event-calendar' ) . '</a>';

		return $links;
	}

	/**
	 * Handles a click on the link above: clears both our own cache and
	 * WordPress core's update_plugins transient, then asks core to
	 * recheck immediately (which runs our check_for_update() filter
	 * right away rather than waiting for the next scheduled check).
	 */
	public static function maybe_handle_check_update() {
		if ( empty( $_GET[ self::CHECK_ACTION ] ) || ! is_admin() ) {
			return;
		}

		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		check_admin_referer( self::CHECK_ACTION );

		self::clear_cache();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		update_option( 'lc_event_calendar_last_checked', time() );

		// Redirect back to wherever the button was clicked from (the
		// Plugins page, or the LC Calendar > Updates admin page), falling
		// back to the Plugins page if the referer isn't available.
		$redirect = wp_get_referer() ?: admin_url( 'plugins.php' );

		wp_safe_redirect(
			add_query_arg( 'lc_event_calendar_checked', '1', remove_query_arg( array( self::CHECK_ACTION, '_wpnonce' ), $redirect ) )
		);
		exit;
	}

	/**
	 * Settings > Updates > "Update now": installs the latest GitHub release
	 * straight from wp-admin, with no download. Uses WordPress core's own
	 * Plugin_Upgrader, the same code that runs when a plugin zip is
	 * uploaded over an installed plugin (Plugins > Add New > Upload,
	 * "Replace current with uploaded"), so it doesn't depend on WordPress's
	 * update_plugins cache at all. The plugin is reactivated afterwards if
	 * it was active.
	 */
	public static function maybe_handle_install_update() {
		if ( empty( $_GET[ self::INSTALL_ACTION ] ) || ! is_admin() ) {
			return;
		}

		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		check_admin_referer( self::INSTALL_ACTION );

		$redirect = wp_get_referer() ?: admin_url( 'plugins.php' );
		$redirect = remove_query_arg( array( self::INSTALL_ACTION, '_wpnonce', 'lc_event_calendar_installed', 'lc_event_calendar_install_error', 'lc_event_calendar_checked' ), $redirect );

		self::clear_cache();
		$release = self::get_latest_release();
		$version = $release && ! empty( $release['tag_name'] ) ? ltrim( $release['tag_name'], 'v' ) : '';
		$package = $release ? self::get_package_url( $release ) : '';

		if ( ! $version || ! $package ) {
			wp_safe_redirect( add_query_arg( 'lc_event_calendar_install_error', rawurlencode( __( 'No release with a zip was found on GitHub.', 'lc-event-calendar' ) ), $redirect ) );
			exit;
		}

		if ( ! version_compare( $version, LC_EVENT_CALENDAR_VERSION, '>' ) ) {
			wp_safe_redirect( add_query_arg( 'lc_event_calendar_installed', rawurlencode( LC_EVENT_CALENDAR_VERSION ), $redirect ) );
			exit;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$plugin_file = plugin_basename( LC_EVENT_CALENDAR_FILE );
		$was_active  = is_plugin_active( $plugin_file );
		$network     = is_multisite() && is_plugin_active_for_network( $plugin_file );

		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $package, array( 'overwrite_package' => true ) );

		if ( true !== $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : '';
			if ( '' === $message && is_wp_error( $skin->result ) ) {
				$message = $skin->result->get_error_message();
			}
			if ( '' === $message ) {
				$message = __( 'WordPress could not install the update. Check that the plugins folder is writable, or update from the Plugins page instead.', 'lc-event-calendar' );
			}
			wp_safe_redirect( add_query_arg( 'lc_event_calendar_install_error', rawurlencode( $message ), $redirect ) );
			exit;
		}

		if ( $was_active && ! is_plugin_active( $plugin_file ) ) {
			activate_plugin( $plugin_file, '', $network, true );
		}

		self::clear_cache();
		delete_site_transient( 'update_plugins' );

		wp_safe_redirect( add_query_arg( 'lc_event_calendar_installed', rawurlencode( $version ), $redirect ) );
		exit;
	}

	public static function maybe_show_checked_notice() {
		if ( ! empty( $_GET['lc_event_calendar_installed'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %s: version number */
					__( 'LC Event Calendar is now on version %s.', 'lc-event-calendar' ),
					sanitize_text_field( wp_unslash( $_GET['lc_event_calendar_installed'] ) )
				)
			) . '</p></div>';
		}

		if ( ! empty( $_GET['lc_event_calendar_install_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'LC Event Calendar update failed:', 'lc-event-calendar' ) . ' ' . esc_html( sanitize_text_field( wp_unslash( $_GET['lc_event_calendar_install_error'] ) ) ) . '</p></div>';
		}

		if ( empty( $_GET['lc_event_calendar_checked'] ) ) {
			return;
		}

		echo '<div class="notice notice-success is-dismissible"><p>' .
			esc_html__( 'LC Event Calendar: checked GitHub for a new version.', 'lc-event-calendar' ) .
			'</p></div>';
	}

	/**
	 * "owner/repo" on GitHub. This is Loose Connections' own repo for this
	 * plugin - only change this default if the plugin is ever pushed to a
	 * different repo entirely. A single site can still point at a
	 * different repo without editing this file, via the
	 * 'lc_event_calendar_github_repo' filter. Public so the Updates admin
	 * page can show which repo it's actually checking.
	 */
	public static function repo_slug() {
		return apply_filters( 'lc_event_calendar_github_repo', 'loose-connections/lc-event-calendar' );
	}

	private static function github_token() {
		return apply_filters( 'lc_event_calendar_github_token', '' );
	}

	public static function check_for_update( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( LC_EVENT_CALENDAR_FILE ) !== $plugin_file ) {
			return $update;
		}

		$release = self::get_latest_release();

		if ( ! $release || empty( $release['tag_name'] ) ) {
			return $update;
		}

		$remote_version = ltrim( $release['tag_name'], 'v' );

		if ( ! version_compare( $remote_version, $plugin_data['Version'], '>' ) ) {
			return $update;
		}

		$package = self::get_package_url( $release );

		if ( ! $package ) {
			return $update;
		}

		return array(
			'id'          => 'github.com/' . self::repo_slug(),
			'slug'        => dirname( $plugin_file ),
			'plugin'      => $plugin_file,
			// WordPress core's Update URI handling (wp_update_plugins())
			// skips any answer without 'version'; 'new_version' alone only
			// worked thanks to ensure_own_entry_survives() below.
			'version'     => $remote_version,
			'new_version' => $remote_version,
			'url'         => 'https://github.com/' . self::repo_slug(),
			'package'     => $package,
		);
	}

	/**
	 * Looks for a .zip file attached to the release as an asset (the same
	 * built zip you'd otherwise upload by hand) - its top-level folder is
	 * already named "lc-event-calendar", so WordPress can install it
	 * directly with no further work. If a release has no attached zip,
	 * no update is offered (rather than guessing at GitHub's auto-generated
	 * source archive, whose folder name would need renaming mid-install).
	 */
	private static function get_package_url( $release ) {
		if ( empty( $release['assets'] ) || ! is_array( $release['assets'] ) ) {
			return null;
		}

		foreach ( $release['assets'] as $asset ) {
			$name = $asset['name'] ?? '';
			if ( ! empty( $asset['browser_download_url'] ) && preg_match( '/\.zip$/i', $name ) ) {
				return $asset['browser_download_url'];
			}
		}

		return null;
	}

	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'lc-event-calendar' !== $args->slug ) {
			return $result;
		}

		$release = self::get_latest_release();

		if ( ! $release ) {
			return $result;
		}

		return (object) array(
			'name'          => 'LC Event Calendar',
			'slug'          => 'lc-event-calendar',
			'version'       => ltrim( $release['tag_name'] ?? '', 'v' ),
			'author'        => '<a href="https://www.looseconnections.uk">Loose Connections</a>',
			'homepage'      => 'https://github.com/' . self::repo_slug(),
			'sections'      => array(
				'description' => 'A combined Events and Workshops "What\'s On" calendar.',
				'changelog'   => wpautop( wp_kses_post( $release['body'] ?? '' ) ),
			),
			'download_link' => self::get_package_url( $release ),
		);
	}

	/**
	 * Actually calls the GitHub API for the latest release, once. Returns
	 * a structured result (not just the raw body) so a failed or empty
	 * check can be told apart from "nothing newer than what's installed" -
	 * both the update-check logic (check_for_update()) and the Updates
	 * admin page's diagnostic display read from this same fetch/cache.
	 */
	private static function fetch_latest_release() {
		$args = array(
			'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			'timeout' => 10,
		);

		$token = self::github_token();
		if ( $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::repo_slug() . '/releases/latest',
			$args
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'body'  => null,
				'error' => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			$error = 404 === $code
				? sprintf( /* translators: %s: "owner/repo" */ __( 'GitHub found no published release for %s (HTTP 404). Either nothing has been published as a Release yet, or the repository name is wrong.', 'lc-event-calendar' ), self::repo_slug() )
				: sprintf( /* translators: %d: HTTP status code */ __( 'GitHub returned HTTP %d.', 'lc-event-calendar' ), $code );

			return array(
				'body'  => null,
				'error' => $error,
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return array(
				'body'  => null,
				'error' => __( 'GitHub returned a response that could not be understood.', 'lc-event-calendar' ),
			);
		}

		return array(
			'body'  => $body,
			'error' => null,
		);
	}

	/**
	 * The fetch above, cached: 12 hours on success, briefly (1 hour) on
	 * failure so a misconfigured repo slug or a rate limit doesn't get
	 * hit on every admin page load. clear_cache() (called by "Check for
	 * updates now") empties this, so the next read here does a fresh
	 * GitHub call.
	 */
	private static function get_release_data() {
		$cached = get_site_transient( self::CACHE_KEY );

		if ( is_array( $cached ) && array_key_exists( 'body', $cached ) ) {
			return $cached;
		}

		$data = self::fetch_latest_release();

		set_site_transient( self::CACHE_KEY, $data, $data['error'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );

		return $data;
	}

	private static function get_latest_release() {
		return self::get_release_data()['body'];
	}

	/**
	 * What GitHub actually has for this repo right now, in plain terms:
	 * the latest published version, when it was released, a link to it,
	 * and - if the check failed or found nothing - why. Used by the
	 * Updates admin page so "no update available" can be told apart from
	 * "GitHub couldn't be reached" or "nothing has been released yet".
	 */
	public static function get_latest_release_info() {
		$data    = self::get_release_data();
		$release = $data['body'];

		if ( ! $release || empty( $release['tag_name'] ) ) {
			return array(
				'found'        => false,
				'version'      => null,
				'published_at' => null,
				'html_url'     => 'https://github.com/' . self::repo_slug() . '/releases',
				'error'        => $data['error'],
			);
		}

		return array(
			'found'        => true,
			'version'      => ltrim( $release['tag_name'], 'v' ),
			'published_at' => $release['published_at'] ?? ( $release['created_at'] ?? null ),
			'html_url'     => $release['html_url'] ?? ( 'https://github.com/' . self::repo_slug() . '/releases' ),
			'error'        => null,
		);
	}

	/**
	 * WordPress's update_plugins cache is read through this same filter
	 * every time anything asks for it - the Plugins page, "Update now",
	 * even this plugin's own Settings page. That means anything else
	 * hooked into it earlier can strip or rewrite entries before they're
	 * ever actually seen, even if wp_update_plugins() itself correctly
	 * wrote one moments before. This has been confirmed to happen with
	 * Advanced Custom Fields' own updater (ACF\Updater::modify_plugins_transient),
	 * which rebuilds the whole cache rather than only touching its own
	 * plugin's entry, silently dropping this plugin's.
	 *
	 * Hooked at PHP_INT_MAX so this runs last, after anything else. If
	 * this plugin's entry didn't survive whatever ran before it, this
	 * recomputes and reinserts it directly - the same verdict WordPress
	 * core's own per-plugin loop would have recorded - so "Update now"
	 * and the Plugins page work correctly regardless of what else on the
	 * site is touching this cache.
	 */
	public static function ensure_own_entry_survives( $value ) {
		if ( ! is_object( $value ) ) {
			return $value;
		}

		$plugin_file = plugin_basename( LC_EVENT_CALENDAR_FILE );

		// Something already recorded a verdict for this plugin in this
		// copy of the cache - leave it alone.
		if ( isset( $value->response[ $plugin_file ] ) || isset( $value->no_update[ $plugin_file ] ) ) {
			return $value;
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_data = get_plugin_data( LC_EVENT_CALENDAR_FILE, false, false );
		$update      = self::check_for_update( false, $plugin_data, $plugin_file );

		if ( is_array( $update ) ) {
			if ( ! isset( $update['id'] ) ) {
				$update['id'] = 'update_plugins_github.com::' . $plugin_file;
			}

			$value->response[ $plugin_file ] = (object) $update;
			unset( $value->no_update[ $plugin_file ] );
		} else {
			$value->no_update[ $plugin_file ] = (object) array(
				'id'            => 'update_plugins_github.com::' . $plugin_file,
				'slug'          => dirname( $plugin_file ),
				'plugin'        => $plugin_file,
				'new_version'   => $plugin_data['Version'],
				'url'           => '',
				'package'       => '',
				'icons'         => array(),
				'banners'       => array(),
				'banners_rtl'   => array(),
				'tested'        => '',
				'requires_php'  => '',
				'compatibility' => new stdClass(),
			);
		}

		return $value;
	}

	/**
	 * The direct link to the latest release's plugin zip (the same file
	 * "Update now" used to install automatically, up to 2.2.9.7) - for the
	 * Settings page's "Download Latest Version" button, since 2.2.9.8. Null
	 * if there's no release, or its release has no zip attached.
	 */
	public static function get_latest_download_url() {
		return self::get_package_url( self::get_latest_release() );
	}

	public static function clear_cache() {
		delete_site_transient( self::CACHE_KEY );
	}
}

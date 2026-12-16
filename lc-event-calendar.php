<?php
/**
 * Plugin Name: LC Event Calendar
 * Plugin URI: https://www.looseconnections.uk
 * Description: A combined "What's On" calendar built around your own event types (month grid and list view), each with its own colour and either a one-time date or a recurring schedule. Built by Loose Connections.
 * Version: 2.3.7
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Author: Loose Connections
 * Author URI: https://www.looseconnections.uk
 * Text Domain: lc-event-calendar
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://github.com/your-org/lc-event-calendar
 *
 * The "Update URI" line above is what makes this plugin check GitHub for
 * updates instead of WordPress.org. Its host (github.com) just needs to
 * stay a real github.com URL; the actual repo it checks is set in
 * includes/class-updater.php. See README.md "Auto-updates" before
 * relying on this on a live site.
 *
 * LC Event Calendar has no plugin dependencies. Event types, and every
 * event/workshop's details, are entered through native WordPress admin
 * screens - nothing is hardcoded into the plugin's code. For shortcode
 * placement, it works well with Elementor Pro, though the shortcodes
 * can be dropped into any theme or page builder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LC_EVENT_CALENDAR_VERSION', '2.3.7' );
define( 'LC_EVENT_CALENDAR_FILE', __FILE__ );
define( 'LC_EVENT_CALENDAR_PATH', plugin_dir_path( __FILE__ ) );
define( 'LC_EVENT_CALENDAR_URL', plugin_dir_url( __FILE__ ) );

require_once LC_EVENT_CALENDAR_PATH . 'includes/class-event-types.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-meta-boxes.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-event-editor.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-rest-api.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-calendar-customizer.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-calendar.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-shortcodes.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-updater.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-admin-pages.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-tickets.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-mailer.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-tickets-admin.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-tickets-frontend.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-integrations.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-event-status.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-elementor-order.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-event-date-shortcodes.php';
require_once LC_EVENT_CALENDAR_PATH . 'includes/class-single-pages.php';

/**
 * Main plugin bootstrap. Kept as a single class with static methods so
 * nothing here collides with other plugins or the active theme.
 */
final class LC_Event_Calendar {

	/**
	 * Wire up every sub-module. Each include file only registers its own
	 * hooks here; none of them run any logic just by being loaded.
	 */
	public static function init() {
		LC_Event_Calendar_Event_Types::init();
		LC_Event_Calendar_Meta_Boxes::init();
		LC_Event_Calendar_Event_Editor::init();
		LC_Event_Calendar_REST::init();
		LC_Event_Calendar_Calendar::init();
		LC_Event_Calendar_Shortcodes::init();
		LC_Event_Calendar_Updater::init();
		LC_Event_Calendar_Admin_Pages::init();
		LC_Event_Calendar_Tickets::init();
		LC_Event_Calendar_Mailer::init();
		LC_Event_Calendar_Tickets_Admin::init();
		LC_Event_Calendar_Tickets_Frontend::init();
		LC_Event_Calendar_Integrations::init();
		LC_Event_Calendar_Event_Status::init();
		LC_Event_Calendar_Elementor_Order::init();
		LC_Event_Calendar_Event_Date_Shortcodes::init();
		LC_Event_Calendar_Single_Pages::init();
	}

	/**
	 * Any event types already stored (e.g. carried over from a previous
	 * activation) need to be registered before flushing rewrite rules on
	 * activation, so we register them directly here rather than waiting
	 * for the 'init' hook to fire on its own. The ticketing tables are
	 * also created here so they exist immediately on a fresh install -
	 * LC_Event_Calendar_Tickets::maybe_install() (hooked to 'plugins_loaded')
	 * is what handles an existing install picking this feature up after an
	 * update, since updating a plugin never re-fires its activation hook.
	 */
	public static function activate() {
		LC_Event_Calendar_Event_Types::register_post_types();
		LC_Event_Calendar_Tickets::install();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		LC_Event_Calendar_Event_Status::deactivate();
		flush_rewrite_rules();
	}
}

LC_Event_Calendar::init();

register_activation_hook( __FILE__, array( 'LC_Event_Calendar', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LC_Event_Calendar', 'deactivate' ) );

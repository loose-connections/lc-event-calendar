<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A single Elementor Pro Theme Builder "singular" display condition for one
 * event type (since 2.3.6) - see class-event-types.php::register_elementor_conditions()
 * for the full story of why this exists. In short: neither the 'elementor'
 * post type support flag (2.3.4, which only ever affected the plain
 * "Edit with Elementor" link on an individual post) nor the
 * elementor_pro/utils/get_public_post_types filter (2.3.5, an unofficial,
 * unreliable filter reported in a handful of user forum threads) actually
 * made an event type appear as its own category in Theme Builder's
 * "Where do you want to display your Template?" condition screen. Elementor
 * Pro's own developer documentation (developers.elementor.com/docs/theme-conditions/)
 * describes the real, supported mechanism instead: registering a proper
 * condition class, extending Elementor Pro's own Condition_Base, via the
 * elementor/theme/register_conditions action - the same mechanism Elementor
 * itself uses internally for its built-in Post/Page/Media entries.
 *
 * This class's `extends` clause references a class that only exists when
 * Elementor Pro is active, which is why - unlike every other includes/*.php
 * file in this plugin - it is never require_once'd unconditionally from the
 * main plugin file. It is loaded lazily, only from inside the
 * elementor/theme/register_conditions callback, which itself only ever runs
 * if Elementor Pro fired that action in the first place. Loading it
 * unconditionally would be a fatal "class not found" error on every page
 * of a site that doesn't have Elementor Pro installed.
 *
 * One instance is created per stored event type (not hardcoded to a single
 * type), each configured via set_post_type() with that type's own slug and
 * plural label - a site with both an "Events" and a "Workshops" event type
 * gets two separate, correctly labelled entries in Elementor's own
 * condition dropdown, staying in sync automatically as types are added or
 * renamed on the Event Types admin page.
 */
class LC_Event_Calendar_Elementor_Condition extends \ElementorPro\Modules\ThemeBuilder\Conditions\Condition_Base {

	private $post_type    = '';
	private $plural_label = '';

	public function set_post_type( $post_type, $plural_label ) {
		$this->post_type    = $post_type;
		$this->plural_label = $plural_label;
		return $this;
	}

	// Every method below carries the exact same return type declaration
	// shown in Elementor's own "Simple Example" developer doc
	// (developers.elementor.com/docs/theme-conditions/simple-example/) -
	// :string / :string / :string / :bool. Condition_Base declares these as
	// abstract methods with those same return types, so a subclass leaving
	// a return type off (as an earlier draft of this file did) fails with a
	// PHP fatal error the first time Elementor tries to use it ("Declaration
	// ... must be compatible with Condition_Base::..."), which stays
	// completely invisible on a site with display_errors off - the
	// condition list just silently never gets this far. Don't drop these.

	public static function get_type(): string {
		return 'singular';
	}

	public function get_name(): string {
		// Prefixed with the plugin's own namespace so this can never collide
		// with a condition name Elementor itself (or another plugin) already
		// registers, and so it stays stable even if a type's Display Name is
		// later edited (only the slug - which never changes once a type is
		// created, see class-event-types.php's own Known Gotchas note -
		// feeds this).
		return 'lc_event_type_' . $this->post_type;
	}

	public function get_label(): string {
		return $this->plural_label;
	}

	/**
	 * Elementor calls this once per relevant request to decide whether the
	 * current page matches this condition. $args['id'] is the post ID being
	 * checked - true here means "yes, this is a singular view of one of our
	 * event type's own posts".
	 */
	public function check( $args ): bool {
		$post_id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		return $post_id > 0 && $this->post_type === get_post_type( $post_id );
	}
}

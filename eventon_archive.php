<?php
/**
 * Plugin Name:       EventON Archive
 * Plugin URI:        https://github.com/renatobo/eventon_archive
 * Description:       Builds a cached, crawlable archive of every EventON event, grouped by year and month. Exists so past events are reachable by search engines: EventON's calendars hide them behind AJAX, a rolling WP_Query window, and a hide-past setting, which leaves hundreds of event pages orphaned.
 * Version:           1.11.0
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            Renato Bonomini
 * Author URI:        https://github.com/renatobo
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eventon_archive
 *
 * GitHub Plugin URI: https://github.com/renatobo/eventon_archive
 * GitHub Branch:     main
 * Primary Branch:    main
 *
 * @package EventON_Archive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EVENTON_ARCHIVE_VERSION', '1.11.0' );
define( 'EVENTON_ARCHIVE_FILE', __FILE__ );
define( 'EVENTON_ARCHIVE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EVENTON_ARCHIVE_URL', plugin_dir_url( __FILE__ ) );

/** Option holding the rendered HTML, keyed by shortcode signature. Not autoloaded. */
define( 'EVENTON_ARCHIVE_CACHE_OPTION', 'eventon_archive_cache' );

/** Daily cron hook that discards the cache and re-warms the default view. */
define( 'EVENTON_ARCHIVE_CRON_HOOK', 'eventon_archive_rebuild' );

/** Debounced rebuild fired a few minutes after an event is edited. */
define( 'EVENTON_ARCHIVE_CRON_SOON', 'eventon_archive_rebuild_soon' );

require_once EVENTON_ARCHIVE_DIR . 'includes/class-eventon-archive-builder.php';
require_once EVENTON_ARCHIVE_DIR . 'includes/class-eventon-archive-admin.php';

/**
 * EventON is a hard dependency: the archive is built entirely from its
 * `ajde_events` posts and their `evcal_srow` / `repeat_intervals` meta.
 *
 * A runtime check rather than a `Requires Plugins` header, because EventON
 * installs into a directory named `eventON` and core drops any dependency slug
 * that is not lowercase-and-hyphens, so it can never be declared there. It also
 * catches EventON being deactivated after this plugin was already running,
 * which the header would not.
 */
function eventon_archive_has_eventon() {
	return class_exists( 'EventON' ) && function_exists( 'EVO' );
}

/**
 * Dependency notice.
 *
 * A missing EventON is not fatal here: the shortcode still renders, it just
 * renders an empty archive, and the cached copy of the last good build stays on
 * the page until something rebuilds it. That reads as the plugin being broken,
 * so say what it actually is.
 */
function eventon_archive_dependency_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	if ( eventon_archive_has_eventon() ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'EventON Archive needs EventON to be active. Until it is, there are no events to collect and a rebuild will empty the archive.', 'eventon_archive' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'eventon_archive_dependency_notice' );

/**
 * Boot the plugin.
 */
function eventon_archive_init() {
	add_shortcode( 'eventon_archive', array( 'EventON_Archive_Builder', 'shortcode' ) );

	// One figure, for use inline in a sentence: "DROC has run
	// [eventon_archive_count family="Bike Night"] bike nights since 2018."
	add_shortcode( 'eventon_archive_count', array( 'EventON_Archive_Builder', 'count_shortcode' ) );

	// Registered up front so block.json can reference the handle as its style,
	// and so every enqueue path below can pass the handle alone.
	wp_register_style(
		'eventon-archive',
		EVENTON_ARCHIVE_URL . 'assets/eventon-archive.css',
		array(),
		EVENTON_ARCHIVE_VERSION
	);

	// Enqueued from the builder only when the counters option is on, and only in
	// the footer: it is progressive enhancement over numbers already in the HTML.
	wp_register_script(
		'eventon-archive-counters',
		EVENTON_ARCHIVE_URL . 'assets/eventon-archive-counters.js',
		array(),
		EVENTON_ARCHIVE_VERSION,
		true
	);

	eventon_archive_register_block();

	add_action( EVENTON_ARCHIVE_CRON_HOOK, 'eventon_archive_cron_rebuild' );
	add_action( EVENTON_ARCHIVE_CRON_SOON, 'eventon_archive_cron_rebuild' );

	// Any change to an event drops the cached HTML at once, so nothing that just
	// became private stays public, and queues one rebuild. The rebuild is
	// debounced, because a bulk edit or an import would otherwise run once per post.
	foreach ( array( 'added', 'updated', 'deleted' ) as $operation ) {
		add_action( $operation . '_post_meta', 'eventon_archive_access_changed', 10, 3 );
		// ARMember keeps term rules in its own table under the `arm_term` meta
		// type, so its writes fire *_arm_term_meta and never *_term_meta.
		add_action( $operation . '_term_meta', 'eventon_archive_access_changed', 10, 3 );
		add_action( $operation . '_arm_term_meta', 'eventon_archive_access_changed', 10, 3 );
	}
	// ARMember's Access Rules screen writes with direct SQL, which fires no
	// metadata hook at all. Premium announces a finished save; Lite does not,
	// so the AJAX request itself is watched as well.
	add_action( 'arm_update_access_rules_from_outside', 'eventon_archive_access_rules_saved' );
	add_action( 'wp_ajax_arm_update_access_rules', 'eventon_archive_on_access_rules_save', 0, 0 );
	add_action( 'set_object_terms', 'eventon_archive_object_terms_set', 10, 6 );
	add_action( 'deleted_term_relationships', 'eventon_archive_terms_changed' );
	// After save_post, where ARMember inserts an event's own rules with direct
	// SQL, and after the status, password and EventON flags have been written.
	add_action( 'wp_after_insert_post', 'eventon_archive_on_event_saved', 10, 2 );
	add_action( 'deleted_post', 'eventon_archive_on_deleted_post', 10, 2 );
	add_action( 'trashed_post', 'eventon_archive_on_trashed_post' );

	// Enqueue early when the queried page uses the shortcode, so the stylesheet
	// lands in wp_head. Under a block theme the shortcode is expanded from inside
	// the core/post-content block, long after wp_enqueue_scripts has run, and a
	// style enqueued at that point is deferred to the footer.
	add_action( 'wp_enqueue_scripts', 'eventon_archive_maybe_enqueue_early' );

	// Hand the editor the real event-family list. Deliberately on this hook and
	// not at init: EventON registers its event_type taxonomies on init too, and
	// nothing guarantees it runs before this plugin, so reading them at init is a
	// race. By the time block editor assets are enqueued they always exist.
	add_action( 'enqueue_block_editor_assets', 'eventon_archive_editor_data' );

	if ( is_admin() ) {
		EventON_Archive_Admin::init();
	}
}

/**
 * Enqueue the stylesheet up front if this request will render the archive.
 *
 * Checks the queried object's own content. That covers the normal case, a page
 * holding the shortcode, in both classic and block themes. The builder enqueues
 * again as a fallback for anywhere else the shortcode might be run from, and
 * wp_enqueue_style is idempotent so the double call is harmless.
 */
function eventon_archive_maybe_enqueue_early() {
	if ( is_admin() || ! is_singular() ) {
		return;
	}

	$post = get_queried_object();

	if ( ! $post instanceof WP_Post ) {
		return;
	}

	// The block registers its own style through block.json, so only the
	// shortcode path needs this.
	if ( ! has_shortcode( $post->post_content, 'eventon_archive' ) ) {
		return;
	}

	/** This filter is documented in includes/class-eventon-archive-builder.php */
	if ( ! apply_filters( 'eventon_archive_load_styles', true ) ) {
		return;
	}

	wp_enqueue_style( 'eventon-archive' );
}
add_action( 'init', 'eventon_archive_init' );

/**
 * Expose the event families to the block editor as `window.eventonArchiveFamilies`.
 *
 * A plain inline script rather than a REST route: it is a handful of label/value
 * pairs that never change mid-session, and `editor.js` is ES5 with no build step,
 * so a synchronous global costs nothing and an async fetch would need state
 * handling. Nothing here is sensitive; taxonomy display names are public.
 *
 * The list comes from `event_taxonomies()`, the same map the counters strip and
 * the `category` option already print, so the editor names and the rendered names
 * cannot drift. It carries the short form ("Bike Night"), not EventON's longer
 * "Bike Night Categories" label.
 */
function eventon_archive_editor_data() {
	$registry = WP_Block_Type_Registry::get_instance();
	$block    = $registry ? $registry->get_registered( 'eventon-archive/archive' ) : null;

	if ( ! $block || empty( $block->editor_script_handles ) ) {
		// No handle to attach to. The editor falls back to "All families", which
		// is the shipped behaviour, so this degrades rather than breaking.
		return;
	}

	$families = array();

	foreach ( EventON_Archive_Builder::event_taxonomies() as $slug => $label ) {
		$families[] = array(
			'value' => $slug,
			'label' => $label,
		);
	}

	$venues = array();

	foreach ( EventON_Archive_Builder::venue_options() as $slug => $name ) {
		$venues[] = array(
			'value' => $slug,
			'label' => $name,
		);
	}

	wp_add_inline_script(
		(string) reset( $block->editor_script_handles ),
		'window.eventonArchiveFamilies = ' . wp_json_encode( $families ) . ';'
			. "\n" . 'window.eventonArchiveVenues = ' . wp_json_encode( $venues ) . ';',
		'before'
	);
}

/**
 * Register the editor block.
 *
 * The block and the shortcode are two front doors onto the same renderer. The
 * block exists because a shortcode never appears in the inserter, and because
 * `core/shortcode` is not expanded inside Site Editor templates or template
 * parts, where a real block is.
 */
function eventon_archive_register_block() {
	if ( ! function_exists( 'register_block_type_from_metadata' ) ) {
		return;
	}

	register_block_type_from_metadata(
		EVENTON_ARCHIVE_DIR . 'blocks/archive',
		array( 'render_callback' => 'eventon_archive_render_block' )
	);
}

/**
 * Server render for the block.
 *
 * @param array $attributes Block attributes.
 * @return string HTML.
 */
function eventon_archive_render_block( $attributes ) {
	$html = EventON_Archive_Builder::render( is_array( $attributes ) ? $attributes : array() );

	// Outer wrapper carries alignment and spacing classes from block supports.
	return sprintf(
		'<div %s>%s</div>',
		function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '',
		$html
	);
}

/** Drop the public HTML now and queue one rebuild. */
function eventon_archive_invalidate() {
	EventON_Archive_Builder::flush_cache();
	eventon_archive_schedule_soon();
}

/** Remove public HTML immediately when a membership rule or an exclusion flag changes. */
function eventon_archive_access_changed( $meta_id, $object_id, $key ) {
	if ( str_ends_with( current_filter(), '_post_meta' ) ) {
		if ( in_array( $key, array( 'arm_access_plan', 'arm_protection', '_onlyloggedin', 'evo_exclude_ev' ), true ) ) {
			eventon_archive_terms_changed( $object_id );
		}
	} elseif ( in_array( $key, array( 'arm_protection', 'arm_access_plan' ), true ) ) {
		// Term rules, from either meta type. Which events a term covers is not
		// worth working out here; a rule change is rare.
		eventon_archive_invalidate();
	}
}

/**
 * ARMember's Access Rules screen is saving.
 *
 * Its handler writes with direct SQL and then exits, so nothing can run after
 * it except shutdown. Flushing here instead would leave a gap in which a
 * visitor rebuilds the archive from the rules that are about to change.
 */
function eventon_archive_on_access_rules_save() {
	if ( current_user_can( 'arm_manage_access_rules' ) || current_user_can( 'manage_options' ) ) {
		add_action( 'shutdown', 'eventon_archive_access_rules_saved', 0, 0 );
	}
}

/**
 * ARMember's Access Rules screen saved something.
 *
 * Direct SQL clears no cache either, so a persistent object cache would hand
 * the rebuild the rules as they were. The posted `form_data` is keyed by the
 * post or term IDs it touched; their cached meta is dropped before the flush.
 *
 * @param mixed $posted Posted rule data, when ARMember Premium's hook supplies it.
 */
function eventon_archive_access_rules_saved( $posted = null ) {
	$form_data = is_array( $posted ) && isset( $posted['form_data'] ) ? $posted['form_data'] : null;

	if ( null === $form_data && isset( $_POST['form_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ARMember verified its own nonce; nothing is saved from this.
		$form_data = wp_unslash( $_POST['form_data'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the numeric keys are used.
	}

	$rules = is_string( $form_data ) ? json_decode( $form_data, true ) : null;

	foreach ( is_array( $rules ) ? array_keys( $rules ) : array() as $id ) {
		if ( absint( $id ) ) {
			wp_cache_delete( absint( $id ), 'post_meta' );
			wp_cache_delete( absint( $id ), 'arm_term_meta' );
		}
	}

	eventon_archive_invalidate();
}

/** An event can inherit protection from its term assignments. */
function eventon_archive_terms_changed( $object_id ) {
	if ( 'ajde_events' === get_post_type( $object_id ) ) {
		eventon_archive_invalidate();
	}
}

/**
 * Core fires set_object_terms on every save, changed or not.
 *
 * @param int   $object_id  Object ID.
 * @param array $terms      Terms as passed in.
 * @param array $tt_ids     Term taxonomy IDs now assigned.
 * @param string $taxonomy  Taxonomy.
 * @param bool  $append     Whether terms were appended.
 * @param array $old_tt_ids Term taxonomy IDs assigned before.
 */
function eventon_archive_object_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
	$now    = array_map( 'intval', (array) $tt_ids );
	$before = array_map( 'intval', (array) $old_tt_ids );
	if ( $append ) {
		$now = array_unique( array_merge( $before, $now ) );
	}
	sort( $now );
	sort( $before );

	if ( $now !== $before ) {
		eventon_archive_terms_changed( $object_id );
	}
}

/**
 * An event was created or updated.
 *
 * Covers what no metadata hook reports: a status change away from publish, a
 * new password, and ARMember's per-event rules, which it inserts with direct
 * SQL while the post is being saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 */
function eventon_archive_on_event_saved( $post_id, $post ) {
	if ( $post instanceof WP_Post && 'ajde_events' === $post->post_type ) {
		// Rows inserted behind WordPress's back are missing from a meta cache
		// primed earlier in this save, and a persistent cache would keep it.
		wp_cache_delete( $post_id, 'post_meta' );
		eventon_archive_invalidate();
	}
}

/**
 * Rebuild the cache from cron.
 *
 * `rebuild_now()` builds the replacement before discarding the old variants, so a
 * cron run killed by a timeout leaves the previous archive serving rather than an
 * empty option. Warming the default view here means the first visitor after the
 * run does not pay for the query.
 */
function eventon_archive_cron_rebuild() {
	EventON_Archive_Builder::rebuild_now();
}

/**
 * Queue a rebuild a few minutes out, collapsing a burst of edits into one run.
 */
function eventon_archive_schedule_soon() {
	if ( wp_next_scheduled( EVENTON_ARCHIVE_CRON_SOON ) ) {
		return;
	}

	/**
	 * Filters how long to wait after an event edit before rebuilding.
	 *
	 * @param int $delay Seconds.
	 */
	$delay = (int) apply_filters( 'eventon_archive_rebuild_delay', 5 * MINUTE_IN_SECONDS );

	wp_schedule_single_event( time() + max( 60, $delay ), EVENTON_ARCHIVE_CRON_SOON );
}

/**
 * Rebuild when an event is deleted outright.
 *
 * @param int          $post_id Deleted post ID.
 * @param WP_Post|null $post    Deleted post object, when WordPress passes one.
 */
function eventon_archive_on_deleted_post( $post_id, $post = null ) {
	$post_type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );

	if ( 'ajde_events' === $post_type ) {
		eventon_archive_invalidate();
	}
}

/**
 * Rebuild when an event is trashed. Trashing is a post update, so
 * eventon_archive_on_event_saved() has already dropped the cache.
 *
 * @param int $post_id Trashed post ID.
 */
function eventon_archive_on_trashed_post( $post_id ) {
	if ( 'ajde_events' === get_post_type( $post_id ) ) {
		eventon_archive_schedule_soon();
	}
}

/**
 * Schedule the daily rebuild on activation.
 *
 * Fired at 03:20 site time rather than on the hour, to stay clear of whatever
 * else the host runs at midnight.
 */
function eventon_archive_activate() {
	if ( ! wp_next_scheduled( EVENTON_ARCHIVE_CRON_HOOK ) ) {
		// WP-Cron wants a real timestamp, so the wall-clock time is read in the
		// site timezone. current_time( 'timestamp' ) would schedule 03:20 UTC.
		$first = ( new DateTimeImmutable( 'tomorrow 03:20', wp_timezone() ) )->getTimestamp();
		wp_schedule_event( $first, 'daily', EVENTON_ARCHIVE_CRON_HOOK );
	}
}
register_activation_hook( __FILE__, 'eventon_archive_activate' );

/**
 * Clear the schedule and the cache on deactivation. Leaves no orphan cron rows.
 */
function eventon_archive_deactivate() {
	wp_clear_scheduled_hook( EVENTON_ARCHIVE_CRON_HOOK );
	wp_clear_scheduled_hook( EVENTON_ARCHIVE_CRON_SOON );
	delete_option( EVENTON_ARCHIVE_CACHE_OPTION );
}
register_deactivation_hook( __FILE__, 'eventon_archive_deactivate' );

<?php
// wp eval-file tests/archive-integration.php on an empty disposable WordPress site.
defined( 'WP_CLI' ) || exit;
global $wpdb;
if ( ! post_type_exists( 'ajde_events' ) ) {
	register_post_type( 'ajde_events', array( 'public' => true ) );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
};
$previous = $wpdb->suppress_errors();
$wpdb->query( 'START TRANSACTION' );
try {
	$fixtures = array();
	for ( $i = 0; $i < 201; ++$i ) {
		$check( $wpdb->insert( $wpdb->posts, array(
			'post_type' => 'ajde_events', 'post_status' => 'publish', 'post_content' => '',
			'post_title' => "Fixture $i", 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '',
		) ), $wpdb->last_error );
		$id = $wpdb->insert_id;
		$fixtures[] = $id;
		$check( $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => 'evcal_srow', 'meta_value' => time() ) ), $wpdb->last_error );
	}
	add_filter( 'eventon_archive_query_args', static function ( $args ) use ( $fixtures ) {
		$args['post__in'] = $fixtures;
		return $args;
	} );
	$count = EventON_Archive_Builder::rebuild_now();
	$check( 201 === $count, "batch count $count" );
	$cache = get_option( EVENTON_ARCHIVE_CACHE_OPTION );
	$queries = 0;
	$fail = static function ( $sql ) use ( &$queries ) {
		if ( str_contains( $sql, 'ajde_events' ) && str_contains( $sql, 'LIMIT' ) && 2 === ++$queries ) {
			return 'SELECT * FROM missing_archive_fixture';
		}
		return $sql;
	};
	add_filter( 'query', $fail );
	$result = EventON_Archive_Builder::rebuild_now();
	remove_filter( 'query', $fail );
	$check( -1 === $result && $cache === get_option( EVENTON_ARCHIVE_CACHE_OPTION ), "failed rebuild $result" );
	foreach ( array( '_onlyloggedin' => 'yes', 'arm_access_plan' => '1' ) as $key => $value ) {
		update_post_meta( $id, $key, $value );
		$check( false === get_option( EVENTON_ARCHIVE_CACHE_OPTION ), "flush $key" );
		$check( 200 === EventON_Archive_Builder::rebuild_now(), "hide $key" );
		delete_post_meta( $id, $key );
		$check( false === get_option( EVENTON_ARCHIVE_CACHE_OPTION ), "remove $key" );
		$check( 201 === EventON_Archive_Builder::rebuild_now(), "restore $key" );
	}
	do_action( 'updated_term_meta', 1, 1, 'arm_protection', 1 );
	$check( false === get_option( EVENTON_ARCHIVE_CACHE_OPTION ), 'term protection' );

	$cached   = static fn() => false !== get_option( EVENTON_ARCHIVE_CACHE_OPTION );
	$listed   = static fn() => EventON_Archive_Builder::rebuild_now();
	$is_admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$check( ! empty( $is_admin ), 'the site needs an administrator' );

	// ARMember's own term-meta type, and the three ways its rule screens report a save.
	foreach ( array( 'added_arm_term_meta', 'updated_arm_term_meta', 'deleted_arm_term_meta' ) as $hook ) {
		foreach ( array( 'arm_protection', 'arm_access_plan' ) as $key ) {
			$check( 201 === $listed() && $cached(), "warm before $hook" );
			do_action( $hook, 1, 1, $key, 1 );
			$check( ! $cached(), "$hook $key" );
		}
	}
	$listed();
	do_action( 'updated_arm_term_meta', 1, 1, 'unrelated_key', 1 );
	$check( $cached(), 'unrelated term meta keeps the cache' );
	do_action( 'arm_update_access_rules_from_outside', array() );
	$check( ! $cached(), 'premium access rules save' );

	$listed();
	// Called directly: with ARMember active, firing the AJAX action runs its real handler, which exits.
	$check( 0 === has_action( 'wp_ajax_arm_update_access_rules', 'eventon_archive_on_access_rules_save' ), 'hooked ahead of ARMember on its rules save' );
	wp_set_current_user( 0 );
	eventon_archive_on_access_rules_save();
	$check( false === has_action( 'shutdown', 'eventon_archive_access_rules_saved' ), 'a visitor cannot queue a flush' );
	wp_set_current_user( (int) $is_admin[0] );
	eventon_archive_on_access_rules_save();
	$check( 0 === has_action( 'shutdown', 'eventon_archive_access_rules_saved' ) && $cached(), 'rules save flushes at shutdown, not before the write' );
	remove_action( 'shutdown', 'eventon_archive_access_rules_saved', 0 );

	// The rules screen writes with direct SQL and clears no cache. A persistent object cache would keep the old rule.
	if ( ! function_exists( 'droc_noindex_is_arm_restricted' ) ) {
		$check( array() === get_post_meta( $id, 'arm_access_plan' ), 'event starts public, and the meta cache says so' );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => 'arm_access_plan', 'meta_value' => '3' ) );
		$_POST['form_data'] = wp_slash( wp_json_encode( array( $id => array( 'protection' => '1' ) ) ) );
		eventon_archive_access_rules_saved();
		unset( $_POST['form_data'] );
		$check( ! $cached(), 'shutdown flush' );
		$check( 200 === $listed(), 'a rule written by the rules screen hides the event' );
		delete_post_meta( $id, 'arm_access_plan' );
	}
	$check( 201 === $listed(), 'rule removed again' );

	// What no metadata hook reports: status, password, and rules ARMember inserts with direct SQL during save_post.
	$check( 201 === $listed(), 'warm before status' );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	$check( ! $cached(), 'unpublishing flushes' );
	$check( 200 === $listed(), 'draft is not listed' );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	$check( ! $cached() && 201 === $listed(), 'republishing flushes' );
	wp_update_post( array( 'ID' => $id, 'post_password' => 'secret' ) );
	$check( ! $cached(), 'a new password flushes' );
	$check( 200 === $listed(), 'password protected is not listed' );
	wp_update_post( array( 'ID' => $id, 'post_password' => '' ) );
	$check( 201 === $listed(), 'password removed' );

	update_post_meta( $id, 'evo_exclude_ev', 'yes' );
	$check( ! $cached(), 'exclude flag flushes' );
	$check( 200 === $listed(), 'excluded is not listed' );
	delete_post_meta( $id, 'evo_exclude_ev' );
	$check( ! $cached() && 201 === $listed(), 'exclude flag removed' );

	$direct = static function ( $post_id ) use ( $wpdb, $id ) {
		if ( (int) $post_id === $id ) {
			get_post_meta( $post_id ); // Another save_post callback primed the meta cache first.
			$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => 'arm_access_plan', 'meta_value' => '2' ) );
		}
	};
	add_action( 'save_post', $direct, 20 );
	wp_update_post( array( 'ID' => $id, 'post_title' => 'Fixture now members only' ) );
	remove_action( 'save_post', $direct, 20 );
	$check( ! $cached(), 'a rule written with direct SQL during the save flushes' );
	$check( 200 === $listed(), 'a rule written with direct SQL hides the event' );
	delete_post_meta( $id, 'arm_access_plan' );
	$check( 201 === $listed(), 'rule removed' );

	// Core fires set_object_terms on every save; only a real change may flush.
	register_taxonomy( 'event_type', 'ajde_events', array( 'hierarchical' => true ) );
	$term = wp_insert_term( 'Archive fixture term', 'event_type' );
	$check( ! is_wp_error( $term ), 'fixture term' );
	wp_set_object_terms( $id, array( (int) $term['term_id'] ), 'event_type' );
	$check( ! $cached() && 201 === $listed(), 'assigning a term flushes' );
	wp_set_object_terms( $id, array( (int) $term['term_id'] ), 'event_type' );
	$check( $cached(), 'setting the same terms keeps the cache' );
	wp_set_object_terms( $id, array(), 'event_type' );
	$check( ! $cached() && 201 === $listed(), 'removing a term flushes' );

	// With ARMember present and no DROC Noindex Restricted: a protected parent term covers events in its children.
	if ( function_exists( 'get_arm_term_meta' ) && ! function_exists( 'droc_noindex_is_arm_restricted' ) ) {
		$child = wp_insert_term( 'Archive fixture child', 'event_type', array( 'parent' => (int) $term['term_id'] ) );
		$check( ! is_wp_error( $child ), 'fixture child term' );
		wp_set_object_terms( $id, array( (int) $child['term_id'] ), 'event_type' );
		$check( 201 === $listed() && $cached(), 'warm before parent rule' );
		update_metadata( 'arm_term', (int) $term['term_id'], 'arm_protection', '1' );
		$check( ! $cached(), 'a term rule saved through ARMember flushes' );
		$check( 200 === $listed(), 'an event in a child of a protected term is not listed' );
		update_metadata( 'arm_term', (int) $term['term_id'], 'arm_protection', '0' );
		$check( 201 === $listed(), 'parent rule removed' );
		echo "parent-term protection checked with ARMember\n";
	}

	wp_trash_post( $id );
	$check( ! $cached(), 'trashing flushes' );
	$check( 200 === $listed(), 'trashed is not listed' );

	$gone = $fixtures[0];
	$check( 200 === $listed() && $cached(), 'warm before delete' );
	wp_delete_post( $gone, true );
	$check( ! $cached(), 'deleting flushes' );
	$check( 199 === $listed(), 'deleted is not listed' );

	// One query per batch, not per event.
	wp_cache_flush();
	$before = $wpdb->num_queries;
	$check( 199 === $listed(), 'cold rebuild' );
	$queries = $wpdb->num_queries - $before;
	$check( $queries < 40, "cold rebuild of 199 events took $queries queries" );

	// The daily rebuild is scheduled at 03:20 site time.
	$zone = static fn() => 'America/Los_Angeles';
	add_filter( 'pre_option_timezone_string', $zone );
	$scheduled = wp_next_scheduled( EVENTON_ARCHIVE_CRON_HOOK );
	wp_clear_scheduled_hook( EVENTON_ARCHIVE_CRON_HOOK );
	eventon_archive_activate();
	$first = wp_next_scheduled( EVENTON_ARCHIVE_CRON_HOOK );
	$check( '03:20' === wp_date( 'H:i', $first ) && $first > time() && $first <= time() + 2 * DAY_IN_SECONDS, 'daily rebuild at 03:20 site time, got ' . wp_date( 'c', $first ) );
	remove_filter( 'pre_option_timezone_string', $zone );
	wp_clear_scheduled_hook( EVENTON_ARCHIVE_CRON_HOOK );
	if ( $scheduled ) {
		wp_schedule_event( $scheduled, 'daily', EVENTON_ARCHIVE_CRON_HOOK );
	}
	echo "cold rebuild of 199 events: $queries queries\n";
	echo "PASS archive integration\n";
} finally {
	$wpdb->query( 'ROLLBACK' );
	$wpdb->suppress_errors( $previous );
}

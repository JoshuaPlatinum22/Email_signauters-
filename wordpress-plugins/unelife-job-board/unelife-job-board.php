<?php
/**
 * Plugin Name:       UNE Life Job Board
 * Description:       Post and manage UNE Life job vacancies. Show the board with [unelife_jobs] and let staff send in jobs with [unelife_job_submit].
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            UNE Life IT
 * License:           GPL-2.0-or-later
 * Text Domain:       unelife-job-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ULJ_VERSION', '1.2.0' );
define( 'ULJ_FILE', __FILE__ );
define( 'ULJ_DIR', plugin_dir_path( __FILE__ ) );
define( 'ULJ_URL', plugin_dir_url( __FILE__ ) );

require_once ULJ_DIR . 'includes/helpers.php';
require_once ULJ_DIR . 'includes/post-types.php';
require_once ULJ_DIR . 'includes/admin.php';
require_once ULJ_DIR . 'includes/frontend.php';
require_once ULJ_DIR . 'includes/advert-reader.php';
require_once ULJ_DIR . 'includes/submit.php';

register_activation_hook( __FILE__, 'ulj_activate' );
register_deactivation_hook( __FILE__, 'ulj_deactivate' );

/*
 * Each site sets itself up the first time the plugin runs there. This covers single sites,
 * network activation on multisite (where the activation hook only runs for the main site)
 * and sites added to the network later.
 */
add_action( 'init', 'ulj_maybe_setup', 20 );

function ulj_maybe_setup() {
	if ( get_option( 'ulj_setup_version' ) === ULJ_VERSION ) {
		return;
	}
	ulj_seed_terms();
	flush_rewrite_rules( false );
	update_option( 'ulj_setup_version', ULJ_VERSION );
}

function ulj_activate() {
	ulj_register_types();
	delete_option( 'ulj_setup_version' );
	ulj_maybe_setup();
}

function ulj_deactivate() {
	delete_option( 'ulj_setup_version' );
	flush_rewrite_rules();
}

/**
 * Add the standard UNE Life areas and job types (skips any that already exist).
 */
function ulj_seed_terms() {
	$departments = array(
		'Events & Catering',
		'Café Life',
		'The Bistro',
		'Sport UNE',
		'The Shop',
		'Sleek',
		'TuneFM',
		'Clubs & Societies',
		'Advocacy & Welfare',
		'Healthcare Centre',
		'Safety & Security',
		'Booloominbah Collection',
		'UNE Life Administration',
	);
	foreach ( $departments as $name ) {
		if ( ! term_exists( $name, 'ulj_department' ) ) {
			wp_insert_term( $name, 'ulj_department' );
		}
	}

	$types = array( 'Casual', 'Part-time', 'Full-time', 'Fixed-term contract', 'Volunteer' );
	foreach ( $types as $name ) {
		if ( ! term_exists( $name, 'ulj_type' ) ) {
			wp_insert_term( $name, 'ulj_type' );
		}
	}
}

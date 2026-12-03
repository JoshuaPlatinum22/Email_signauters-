<?php
/**
 * Plugin Name:       UNE Life Job Board
 * Description:       Post and manage UNE Life job vacancies. Show the board on any page with the shortcode [unelife_jobs].
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            UNE Life IT
 * License:           GPL-2.0-or-later
 * Text Domain:       unelife-job-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ULJ_VERSION', '1.0.0' );
define( 'ULJ_FILE', __FILE__ );
define( 'ULJ_DIR', plugin_dir_path( __FILE__ ) );
define( 'ULJ_URL', plugin_dir_url( __FILE__ ) );

require_once ULJ_DIR . 'includes/helpers.php';
require_once ULJ_DIR . 'includes/post-types.php';
require_once ULJ_DIR . 'includes/admin.php';
require_once ULJ_DIR . 'includes/frontend.php';

register_activation_hook( __FILE__, 'ulj_activate' );
register_deactivation_hook( __FILE__, 'ulj_deactivate' );

/**
 * Register content types, add the standard UNE Life areas and job types, and refresh permalinks.
 */
function ulj_activate() {
	ulj_register_types();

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

	flush_rewrite_rules();
}

function ulj_deactivate() {
	flush_rewrite_rules();
}

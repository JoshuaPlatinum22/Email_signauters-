<?php
/**
 * The Job content type and its Area and Job type categories.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'ulj_register_types' );

function ulj_register_types() {
	register_post_type(
		'ulj_job',
		array(
			'labels'          => array(
				'name'               => __( 'Jobs', 'unelife-job-board' ),
				'singular_name'      => __( 'Job', 'unelife-job-board' ),
				'menu_name'          => __( 'Jobs', 'unelife-job-board' ),
				'add_new'            => __( 'Add job', 'unelife-job-board' ),
				'add_new_item'       => __( 'Add new job', 'unelife-job-board' ),
				'edit_item'          => __( 'Edit job', 'unelife-job-board' ),
				'new_item'           => __( 'New job', 'unelife-job-board' ),
				'view_item'          => __( 'View job', 'unelife-job-board' ),
				'search_items'       => __( 'Search jobs', 'unelife-job-board' ),
				'not_found'          => __( 'No jobs found', 'unelife-job-board' ),
				'not_found_in_trash' => __( 'No jobs in the bin', 'unelife-job-board' ),
				'all_items'          => __( 'All jobs', 'unelife-job-board' ),
			),
			'public'          => true,
			'has_archive'     => false, // The board lives on a normal page via [unelife_jobs].
			'rewrite'         => array( 'slug' => 'jobs', 'with_front' => false ),
			'menu_icon'       => 'dashicons-id-alt',
			'menu_position'   => 21,
			'supports'        => array( 'title', 'editor', 'excerpt', 'revisions' ),
			'show_in_rest'    => true,
			'capability_type' => 'post',
		)
	);

	register_taxonomy(
		'ulj_department',
		'ulj_job',
		array(
			'labels'            => array(
				'name'          => __( 'Areas', 'unelife-job-board' ),
				'singular_name' => __( 'Area', 'unelife-job-board' ),
				'menu_name'     => __( 'Areas', 'unelife-job-board' ),
				'all_items'     => __( 'All areas', 'unelife-job-board' ),
				'add_new_item'  => __( 'Add new area', 'unelife-job-board' ),
			),
			'hierarchical'      => true,
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => false,
		)
	);

	register_taxonomy(
		'ulj_type',
		'ulj_job',
		array(
			'labels'            => array(
				'name'          => __( 'Job types', 'unelife-job-board' ),
				'singular_name' => __( 'Job type', 'unelife-job-board' ),
				'menu_name'     => __( 'Job types', 'unelife-job-board' ),
				'all_items'     => __( 'All job types', 'unelife-job-board' ),
				'add_new_item'  => __( 'Add new job type', 'unelife-job-board' ),
			),
			'hierarchical'      => true,
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => false,
		)
	);
}

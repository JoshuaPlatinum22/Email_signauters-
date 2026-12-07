<?php
/**
 * Shared helpers: job fields, open/closed logic and settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every custom field a job can have: key => [label, type, help text].
 */
function ulj_fields() {
	return array(
		'location'      => array( __( 'Location', 'unelife-job-board' ), 'text', __( 'e.g. Armidale campus, The Bistro', 'unelife-job-board' ) ),
		'pay'           => array( __( 'Pay', 'unelife-job-board' ), 'text', __( 'e.g. $32.50 per hour + super', 'unelife-job-board' ) ),
		'hours'         => array( __( 'Hours', 'unelife-job-board' ), 'text', __( 'e.g. 15–20 hours per week, including weekends', 'unelife-job-board' ) ),
		'start_date'    => array( __( 'Start date', 'unelife-job-board' ), 'text', __( 'e.g. ASAP, or February 2027', 'unelife-job-board' ) ),
		'closing_date'  => array( __( 'Applications close', 'unelife-job-board' ), 'date', __( 'The job is hidden from the board after 11:59 pm on this day. Leave empty to keep it open until you remove it.', 'unelife-job-board' ) ),
		'apply_url'     => array( __( 'Apply online link', 'unelife-job-board' ), 'url', __( 'Link to an online application form (e.g. Microsoft Forms). Takes priority over the email below.', 'unelife-job-board' ) ),
		'apply_email'   => array( __( 'Apply by email', 'unelife-job-board' ), 'email', __( 'Where applications should be emailed. Leave empty to use the default from Jobs → Settings.', 'unelife-job-board' ) ),
		'apply_to'      => array( __( 'Address applications to', 'unelife-job-board' ), 'text', __( 'Name and title applicants should address their application to, e.g. Sam Taylor, Café Life Manager. Leave empty to use the contact name below.', 'unelife-job-board' ) ),
		'pd_url'        => array( __( 'Position description', 'unelife-job-board' ), 'file', __( 'Upload or choose a PDF from the Media Library.', 'unelife-job-board' ) ),
		'advert_url'    => array( __( 'Job advert', 'unelife-job-board' ), 'file', __( 'A finished advert (PDF, Word or image). Shown as a "View job advert" button on the job page.', 'unelife-job-board' ) ),
		'contact_name'  => array( __( 'Contact name', 'unelife-job-board' ), 'text', __( 'Person applicants can ask about the role.', 'unelife-job-board' ) ),
		'contact_email' => array( __( 'Contact email', 'unelife-job-board' ), 'email', '' ),
		'contact_phone' => array( __( 'Contact phone', 'unelife-job-board' ), 'text', '' ),
		'featured'      => array( __( 'Feature this job', 'unelife-job-board' ), 'checkbox', __( 'Show it at the top of the board with a highlight.', 'unelife-job-board' ) ),
	);
}

/**
 * All fields for one job, with empty strings for anything not set.
 */
function ulj_get_job( $post_id ) {
	$job = array();
	foreach ( array_keys( ulj_fields() ) as $key ) {
		$job[ $key ] = (string) get_post_meta( $post_id, '_ulj_' . $key, true );
	}
	return $job;
}

/**
 * Closing moment (end of the closing day, in the site's time zone), or null when there is none.
 */
function ulj_closing_datetime( $post_id ) {
	$date = get_post_meta( $post_id, '_ulj_closing_date', true );
	if ( ! $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return null;
	}
	try {
		return new DateTimeImmutable( $date . ' 23:59:59', wp_timezone() );
	} catch ( Exception $e ) {
		return null;
	}
}

function ulj_is_open( $post_id ) {
	$close = ulj_closing_datetime( $post_id );
	return ! $close || $close >= new DateTimeImmutable( 'now', wp_timezone() );
}

/**
 * Whole days left until the closing date (0 = closes today), or null when there is no closing date.
 */
function ulj_days_left( $post_id ) {
	$close = ulj_closing_datetime( $post_id );
	if ( ! $close ) {
		return null;
	}
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$day   = $close->setTime( 0, 0 );
	return (int) $today->diff( $day )->format( '%r%a' );
}

function ulj_format_date( $post_id ) {
	$close = ulj_closing_datetime( $post_id );
	return $close ? wp_date( 'l j F Y', $close->getTimestamp() ) : '';
}

/**
 * Clean one submitted field value according to its type from ulj_fields().
 */
function ulj_sanitize_field( $type, $raw ) {
	$raw = is_string( $raw ) ? $raw : '';
	switch ( $type ) {
		case 'checkbox':
			return $raw ? '1' : '';
		case 'url':
		case 'file':
			return esc_url_raw( trim( $raw ) );
		case 'email':
			return sanitize_email( $raw );
		case 'date':
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
		default:
			return sanitize_text_field( $raw );
	}
}

/**
 * Where "new job submitted" emails go.
 */
function ulj_notify_email() {
	$email = ulj_settings()['notify_email'];
	return ( $email && is_email( $email ) ) ? $email : get_option( 'admin_email' );
}

/**
 * Plugin settings, merged with defaults.
 */
function ulj_settings() {
	$defaults = array(
		'jobs_page'     => 0,
		'default_email' => '',
		'footer_note'   => __( 'UNE Life is an equal opportunity employer. We welcome applications from Aboriginal and Torres Strait Islander people, people with disability, and people of all backgrounds, genders and ages.', 'unelife-job-board' ),
		'empty_message' => __( 'There are no vacancies right now. Please check back soon.', 'unelife-job-board' ),
		'notify_email'  => '',
		'submit_code'   => '',
	);
	return wp_parse_args( (array) get_option( 'ulj_settings', array() ), $defaults );
}

/**
 * How to apply for a job, or null when no method is set.
 *
 * Returns [ 'type' => 'url'|'email', 'href' => link (url only), 'email', 'to', 'subject', 'label' ].
 */
function ulj_apply_target( $post_id ) {
	$job = ulj_get_job( $post_id );
	if ( $job['apply_url'] ) {
		return array(
			'type'  => 'url',
			'href'  => $job['apply_url'],
			'label' => __( 'Apply online', 'unelife-job-board' ),
		);
	}
	$email = $job['apply_email'] ? $job['apply_email'] : ulj_settings()['default_email'];
	if ( $email && is_email( $email ) ) {
		$to = $job['apply_to'] ? $job['apply_to'] : $job['contact_name'];
		return array(
			'type'    => 'email',
			'email'   => $email,
			'to'      => $to ? $to : __( 'The Hiring Manager', 'unelife-job-board' ),
			/* translators: %s: job title */
			'subject' => sprintf( __( 'Application: %s', 'unelife-job-board' ), get_the_title( $post_id ) ),
			'label'   => __( 'Apply by email', 'unelife-job-board' ),
		);
	}
	return null;
}

/**
 * Names of the terms a job has in one taxonomy.
 */
function ulj_term_names( $post_id, $taxonomy ) {
	$terms = get_the_terms( $post_id, $taxonomy );
	return ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : array();
}

function ulj_term_slugs( $post_id, $taxonomy ) {
	$terms = get_the_terms( $post_id, $taxonomy );
	return ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'slug' ) : array();
}

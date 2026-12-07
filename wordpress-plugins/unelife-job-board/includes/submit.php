<?php
/**
 * [unelife_job_submit]: staff send in a job by filling out the template or uploading a finished advert.
 * Every submission is saved as a Pending job for someone to check and publish.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'unelife_job_submit', 'ulj_render_submit_form' );
add_action( 'template_redirect', 'ulj_handle_submission' );

/** Largest file staff can upload, in bytes. */
const ULJ_MAX_UPLOAD = 10485760; // 10 MB.

/**
 * File types staff can upload.
 */
function ulj_upload_mimes( $images = true ) {
	$mimes = array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	);
	if ( $images ) {
		$mimes['jpg|jpeg|jpe'] = 'image/jpeg';
		$mimes['png']          = 'image/png';
	}
	return $mimes;
}

/**
 * Who may submit: 'user' (logged in with posting rights), 'code' (needs the staff passcode) or 'none'.
 */
function ulj_submit_access() {
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return 'user';
	}
	return '' !== (string) ulj_settings()['submit_code'] ? 'code' : 'none';
}

/**
 * The text fields on the form: key => [label, type, required for 'template' / 'upload' / 'both' / ''].
 */
function ulj_submit_fields() {
	return array(
		'title'         => array( __( 'Job title', 'unelife-job-board' ), 'text', 'both' ),
		'location'      => array( __( 'Location', 'unelife-job-board' ), 'text', '' ),
		'closing_date'  => array( __( 'Applications close', 'unelife-job-board' ), 'date', '' ),
		'summary'       => array( __( 'Short summary', 'unelife-job-board' ), 'textarea', '' ),
		'pay'           => array( __( 'Pay', 'unelife-job-board' ), 'text', '' ),
		'hours'         => array( __( 'Hours', 'unelife-job-board' ), 'text', '' ),
		'start_date'    => array( __( 'Start date', 'unelife-job-board' ), 'text', '' ),
		'about'         => array( __( 'About the role', 'unelife-job-board' ), 'textarea', 'template' ),
		'duties'        => array( __( 'Key responsibilities', 'unelife-job-board' ), 'textarea', '' ),
		'about_you'     => array( __( 'About you (skills and experience)', 'unelife-job-board' ), 'textarea', '' ),
		'offer'         => array( __( 'What we offer', 'unelife-job-board' ), 'textarea', '' ),
		'apply_email'   => array( __( 'Applications go to (email)', 'unelife-job-board' ), 'email', '' ),
		'apply_to'      => array( __( 'Address applications to', 'unelife-job-board' ), 'text', '' ),
		'apply_url'     => array( __( 'Or an online application form link', 'unelife-job-board' ), 'url', '' ),
		'contact_name'  => array( __( 'Contact name', 'unelife-job-board' ), 'text', '' ),
		'contact_email' => array( __( 'Contact email', 'unelife-job-board' ), 'email', '' ),
		'contact_phone' => array( __( 'Contact phone', 'unelife-job-board' ), 'text', '' ),
		'your_name'     => array( __( 'Your name', 'unelife-job-board' ), 'text', 'both' ),
		'your_email'    => array( __( 'Your email', 'unelife-job-board' ), 'email', 'both' ),
		'notes'         => array( __( 'Notes for the person publishing it', 'unelife-job-board' ), 'textarea', '' ),
	);
}

/* ------------------------------------------------------------------ */
/* Handling a submission                                               */
/* ------------------------------------------------------------------ */

function ulj_handle_submission() {
	if ( empty( $_POST['ulj_submit_job'] ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
		return;
	}
	$errors = array();
	$values = array();
	$post   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- nonce checked below, each value sanitised.

	$mode = ( isset( $post['ulj_mode'] ) && 'upload' === $post['ulj_mode'] ) ? 'upload' : 'template';

	foreach ( ulj_submit_fields() as $key => $field ) {
		$raw = isset( $post[ 'ulj_' . $key ] ) && is_string( $post[ 'ulj_' . $key ] ) ? $post[ 'ulj_' . $key ] : '';
		$values[ $key ] = 'textarea' === $field[1] ? sanitize_textarea_field( $raw ) : ulj_sanitize_field( $field[1], $raw );
	}
	$values['mode'] = $mode;
	$values['area'] = isset( $post['ulj_area'] ) ? absint( $post['ulj_area'] ) : 0;
	$values['type'] = isset( $post['ulj_type'] ) ? absint( $post['ulj_type'] ) : 0;

	// Leave the form's own state for redisplay whatever happens next.
	$GLOBALS['ulj_submit_state'] = array( 'values' => $values, 'errors' => &$errors );

	if ( ! isset( $post['ulj_submit_nonce'] ) || ! wp_verify_nonce( $post['ulj_submit_nonce'], 'ulj_submit_job' ) ) {
		$errors[] = __( 'This page had been open for too long. Please check your details and click Send for review again.', 'unelife-job-board' );
		return;
	}

	// Spam trap: real people never see or fill this field.
	if ( ! empty( $post['ulj_website'] ) ) {
		ulj_submission_done();
	}

	$access = ulj_submit_access();
	if ( 'none' === $access ) {
		$errors[] = __( 'Please log in to the website to send in a job.', 'unelife-job-board' );
		return;
	}
	if ( 'code' === $access ) {
		$code = isset( $post['ulj_code'] ) && is_string( $post['ulj_code'] ) ? trim( $post['ulj_code'] ) : '';
		if ( ! hash_equals( (string) ulj_settings()['submit_code'], $code ) ) {
			$errors[] = __( 'The staff passcode is not right. Check it with your manager or the web team.', 'unelife-job-board' );
		}
	}

	$ip_key = 'ulj_sub_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	if ( (int) get_transient( $ip_key ) >= 10 ) {
		$errors[] = __( 'Too many jobs have been sent from this connection in the last hour. Please try again later.', 'unelife-job-board' );
		return;
	}

	// Required fields.
	foreach ( ulj_submit_fields() as $key => $field ) {
		if ( ( 'both' === $field[2] || $mode === $field[2] ) && '' === $values[ $key ] ) {
			/* translators: %s: field name */
			$errors[] = sprintf( __( 'Please fill in "%s".', 'unelife-job-board' ), $field[0] );
		}
	}
	if ( ! ulj_valid_term( $values['area'], 'ulj_department' ) ) {
		$errors[] = __( 'Please choose the area the job is in.', 'unelife-job-board' );
	}
	if ( ! ulj_valid_term( $values['type'], 'ulj_type' ) ) {
		$errors[] = __( 'Please choose the job type.', 'unelife-job-board' );
	}

	// Typed fields that were filled in but are not valid.
	foreach ( array( 'your_email', 'apply_email', 'contact_email' ) as $key ) {
		$raw = isset( $post[ 'ulj_' . $key ] ) && is_string( $post[ 'ulj_' . $key ] ) ? trim( $post[ 'ulj_' . $key ] ) : '';
		if ( '' !== $raw && ! is_email( $raw ) ) {
			/* translators: %s: field name */
			$errors[] = sprintf( __( '"%s" is not a valid email address.', 'unelife-job-board' ), ulj_submit_fields()[ $key ][0] );
		}
	}
	if ( isset( $post['ulj_apply_url'] ) && '' !== trim( (string) $post['ulj_apply_url'] ) && ! wp_http_validate_url( $values['apply_url'] ) ) {
		$errors[] = __( 'The online application form link should be a full web address starting with https://', 'unelife-job-board' );
	}
	if ( $values['closing_date'] && $values['closing_date'] < wp_date( 'Y-m-d' ) ) {
		$errors[] = __( 'The closing date has already passed.', 'unelife-job-board' );
	}

	// Files.
	$before = count( $errors );
	$advert = ulj_check_upload( 'ulj_advert', true, $errors, __( 'Job advert', 'unelife-job-board' ) );
	if ( 'upload' === $mode && ! $advert && count( $errors ) === $before ) {
		$errors[] = __( 'Please choose the job advert file to upload.', 'unelife-job-board' );
	}
	$pd = ulj_check_upload( 'ulj_pd', false, $errors, __( 'Position description', 'unelife-job-board' ) );
	if ( 'upload' !== $mode ) {
		$advert = false; // The template was chosen, so any advert picked earlier is ignored.
	}

	if ( $errors ) {
		return;
	}

	// Save the job as Pending.
	$job_id = wp_insert_post( array(
		'post_type'    => 'ulj_job',
		'post_status'  => 'pending',
		'post_title'   => $values['title'],
		'post_content' => 'template' === $mode ? ulj_template_content( $values ) : ( $values['summary'] ? esc_html( $values['summary'] ) : '' ),
		'post_excerpt' => $values['summary'],
		'post_author'  => get_current_user_id(),
	), true );
	if ( is_wp_error( $job_id ) || ! $job_id ) {
		$errors[] = __( 'Sorry, the job could not be saved. Please try again, or email it to the web team.', 'unelife-job-board' );
		return;
	}
	wp_set_object_terms( $job_id, array( $values['area'] ), 'ulj_department' );
	wp_set_object_terms( $job_id, array( $values['type'] ), 'ulj_type' );

	$fields = ulj_fields();
	foreach ( array( 'location', 'pay', 'hours', 'start_date', 'closing_date', 'apply_url', 'apply_email', 'apply_to', 'contact_name', 'contact_email', 'contact_phone' ) as $key ) {
		if ( 'upload' === $mode && in_array( $key, array( 'pay', 'hours', 'start_date' ), true ) ) {
			continue; // Not on the upload form.
		}
		$value = ulj_sanitize_field( $fields[ $key ][1], $values[ $key ] );
		if ( '' !== $value ) {
			update_post_meta( $job_id, '_ulj_' . $key, $value );
		}
	}

	foreach ( array( 'advert_url' => $advert ? 'ulj_advert' : '', 'pd_url' => $pd ? 'ulj_pd' : '' ) as $meta => $input ) {
		if ( ! $input ) {
			continue;
		}
		$attachment = ulj_store_upload( $input, $job_id );
		$url        = $attachment ? (string) wp_get_attachment_url( $attachment ) : '';
		if ( ! $url ) {
			wp_delete_post( $job_id, true );
			$errors[] = __( 'Sorry, the file could not be uploaded. Please try again, or try saving it as a PDF.', 'unelife-job-board' );
			return;
		}
		update_post_meta( $job_id, '_ulj_' . $meta, $url );
		if ( 'advert_url' === $meta && preg_match( '/\.(jpe?g|png)$/i', $url ) ) {
			// Show an image advert on the job page itself.
			wp_update_post( array(
				'ID'           => $job_id,
				'post_content' => ( $values['summary'] ? '<p>' . esc_html( $values['summary'] ) . '</p>' : '' ) . '<p><img src="' . esc_url( $url ) . '" alt="' . esc_attr( sprintf( /* translators: %s: job title */ __( 'Job advert: %s', 'unelife-job-board' ), $values['title'] ) ) . '" style="max-width:100%;height:auto"></p>',
			) );
		} elseif ( 'advert_url' === $meta ) {
			// Fill in the job from the advert's text (details typed on the form are kept).
			$imported = ulj_import_advert( $job_id, get_attached_file( $attachment ), true );
		}
	}

	update_post_meta( $job_id, '_ulj_submitted_by', array(
		'name'     => $values['your_name'],
		'email'    => $values['your_email'],
		'notes'    => $values['notes'],
		'mode'     => $mode,
		'time'     => time(),
		'imported' => isset( $imported ) ? $imported : null,
	) );

	set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, HOUR_IN_SECONDS );
	$values['imported'] = isset( $imported ) ? $imported : null;
	ulj_notify_submission( $job_id, $values );
	ulj_submission_done();
}

/**
 * True when $id is a term in $taxonomy.
 */
function ulj_valid_term( $id, $taxonomy ) {
	if ( ! $id ) {
		return false;
	}
	$term = get_term( $id, $taxonomy );
	return $term && ! is_wp_error( $term );
}

/**
 * Send the visitor to the thank-you message (and stop resubmits on refresh).
 */
function ulj_submission_done() {
	$page = get_queried_object_id();
	$url  = $page ? get_permalink( $page ) : home_url( '/' );
	wp_safe_redirect( add_query_arg( 'ulj_submitted', '1', $url ) . '#ulj-submit' );
	exit;
}

/**
 * Check one uploaded file. Returns true when a good file was chosen, false when none was (or it was rejected).
 */
function ulj_check_upload( $input, $images, &$errors, $label ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- nonce checked by the caller.
	if ( empty( $_FILES[ $input ] ) || ! isset( $_FILES[ $input ]['error'] ) || UPLOAD_ERR_NO_FILE === $_FILES[ $input ]['error'] ) {
		return false;
	}
	$file = $_FILES[ $input ]; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] > ULJ_MAX_UPLOAD ) {
		/* translators: %s: file field name */
		$errors[] = sprintf( __( '"%s" could not be uploaded. Files must be smaller than 10 MB.', 'unelife-job-board' ), $label );
		return false;
	}
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], ulj_upload_mimes( $images ) );
	if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
		$errors[] = $images
			/* translators: %s: file field name */
			? sprintf( __( '"%s" must be a PDF, Word document, JPG or PNG.', 'unelife-job-board' ), $label )
			/* translators: %s: file field name */
			: sprintf( __( '"%s" must be a PDF or Word document.', 'unelife-job-board' ), $label );
		return false;
	}
	return true;
}

/**
 * Put an uploaded file in the Media Library, attached to the job. Returns its URL or ''.
 */
function ulj_store_upload( $input, $job_id ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$attachment = media_handle_upload( $input, $job_id, array(), array(
		'test_form' => false,
		'mimes'     => ulj_upload_mimes( 'ulj_advert' === $input ),
	) );
	return is_wp_error( $attachment ) ? 0 : (int) $attachment;
}

/**
 * Turn the template's boxes into the job description.
 */
function ulj_template_content( $v ) {
	$html = '';
	if ( $v['about'] ) {
		$html .= esc_html( $v['about'] ) . "\n\n";
	}
	$lists = array(
		'duties'    => __( 'Key responsibilities', 'unelife-job-board' ),
		'about_you' => __( 'About you', 'unelife-job-board' ),
		'offer'     => __( 'What we offer', 'unelife-job-board' ),
	);
	foreach ( $lists as $key => $heading ) {
		$lines = array_filter( array_map( function ( $line ) {
			return trim( preg_replace( '/^\s*(?:[-*•–]|\d+[.)])\s*/u', '', $line ) );
		}, explode( "\n", $v[ $key ] ) ) );
		if ( ! $lines ) {
			continue;
		}
		$html .= '<h3>' . esc_html( $heading ) . "</h3>\n<ul>\n";
		foreach ( $lines as $line ) {
			$html .= '<li>' . esc_html( $line ) . "</li>\n";
		}
		$html .= "</ul>\n\n";
	}
	return trim( $html );
}

/**
 * Email whoever reviews jobs.
 */
function ulj_notify_submission( $job_id, $v ) {
	$area = get_term( $v['area'], 'ulj_department' );
	$lines = array(
		__( 'A new job has been sent in for the UNE Life job board and is waiting for review.', 'unelife-job-board' ),
		'',
		/* translators: %s: job title */
		sprintf( __( 'Job: %s', 'unelife-job-board' ), $v['title'] ),
		/* translators: %s: area */
		sprintf( __( 'Area: %s', 'unelife-job-board' ), ( $area && ! is_wp_error( $area ) ) ? $area->name : '' ),
		/* translators: 1: name, 2: email */
		sprintf( __( 'Sent in by: %1$s (%2$s)', 'unelife-job-board' ), $v['your_name'], $v['your_email'] ),
		/* translators: %s: how the job was sent in */
		sprintf( __( 'Sent as: %s', 'unelife-job-board' ), 'upload' === $v['mode'] ? __( 'Uploaded job advert', 'unelife-job-board' ) : __( 'Filled-out template', 'unelife-job-board' ) ),
	);
	if ( is_array( $v['imported'] ?? null ) ) {
		$lines[] = $v['imported']
			/* translators: %s: list of details */
			? sprintf( __( 'Read from the advert: %s', 'unelife-job-board' ), implode( ', ', $v['imported'] ) )
			: __( 'The advert could not be read automatically (it may be a scan or picture). Please type the details into the job.', 'unelife-job-board' );
	}
	if ( $v['notes'] ) {
		/* translators: %s: notes */
		$lines[] = sprintf( __( 'Notes: %s', 'unelife-job-board' ), $v['notes'] );
	}
	$lines[] = '';
	$lines[] = __( 'Check it and click Publish to put it on the job board:', 'unelife-job-board' );
	$lines[] = admin_url( 'post.php?post=' . (int) $job_id . '&action=edit' );

	$headers = array();
	if ( is_email( $v['your_email'] ) ) {
		$headers[] = 'Reply-To: ' . $v['your_email'];
	}
	/* translators: %s: job title */
	wp_mail( ulj_notify_email(), sprintf( __( 'Job waiting for review: %s', 'unelife-job-board' ), $v['title'] ), implode( "\n", $lines ), $headers );
}

/* ------------------------------------------------------------------ */
/* The form                                                            */
/* ------------------------------------------------------------------ */

function ulj_render_submit_form() {
	wp_enqueue_script( 'ulj-board' );
	$out = ulj_styles() . '<div class="ulj ulj-submit" id="ulj-submit">';

	// phpcs:ignore WordPress.Security.NonceVerification -- display only.
	if ( isset( $_GET['ulj_submitted'] ) && empty( $GLOBALS['ulj_submit_state'] ) ) {
		$out .= '<div class="ulj-done" role="status"><h2>' . esc_html__( 'Thanks, your job has been sent for review', 'unelife-job-board' ) . '</h2>';
		$out .= '<p>' . esc_html__( 'Someone will check the details and publish it on the job board. If anything needs changing, they will contact you.', 'unelife-job-board' ) . '</p>';
		$out .= '<div class="ulj-actions"><a class="ulj-btn ulj-btn--primary" href="' . esc_url( remove_query_arg( 'ulj_submitted' ) ) . '#ulj-submit">' . esc_html__( 'Send in another job', 'unelife-job-board' ) . '</a></div></div>';
		return $out . '</div>';
	}

	$access = ulj_submit_access();
	if ( 'none' === $access ) {
		$out .= '<div class="ulj-done"><h2>' . esc_html__( 'Please log in to send in a job', 'unelife-job-board' ) . '</h2>';
		$out .= '<p>' . esc_html__( 'This form is for UNE Life staff. Log in to the website, then come back to this page.', 'unelife-job-board' ) . '</p>';
		$out .= '<div class="ulj-actions"><a class="ulj-btn ulj-btn--primary" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'unelife-job-board' ) . '</a></div></div>';
		return $out . '</div>';
	}

	$state  = isset( $GLOBALS['ulj_submit_state'] ) ? $GLOBALS['ulj_submit_state'] : array();
	$v      = isset( $state['values'] ) ? $state['values'] : array();
	$errors = isset( $state['errors'] ) ? $state['errors'] : array();
	if ( ! $v && is_user_logged_in() ) {
		$user = wp_get_current_user();
		$v['your_name']  = $user->display_name;
		$v['your_email'] = $user->user_email;
	}
	$mode = isset( $v['mode'] ) && 'upload' === $v['mode'] ? 'upload' : 'template';
	$val  = function ( $key ) use ( $v ) {
		return isset( $v[ $key ] ) ? (string) $v[ $key ] : '';
	};

	if ( $errors ) {
		$out .= '<div class="ulj-errors" role="alert" tabindex="-1"><h2>' . esc_html__( 'Please fix the following', 'unelife-job-board' ) . '</h2><ul>';
		foreach ( $errors as $error ) {
			$out .= '<li>' . esc_html( $error ) . '</li>';
		}
		$out .= '</ul>';
		if ( 'upload' === $mode || ! empty( $_FILES['ulj_pd']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$out .= '<p>' . esc_html__( 'For security, files have to be chosen again after a mistake.', 'unelife-job-board' ) . '</p>';
		}
		$out .= '</div>';
	}

	$out .= '<form class="ulj-form" method="post" enctype="multipart/form-data" action="' . esc_url( get_permalink() ) . '#ulj-submit">';
	$out .= wp_nonce_field( 'ulj_submit_job', 'ulj_submit_nonce', false, false );
	$out .= '<input type="hidden" name="ulj_submit_job" value="1">';
	$out .= '<div class="ulj-hp" aria-hidden="true"><label>Website <input type="text" name="ulj_website" tabindex="-1" autocomplete="off"></label></div>';

	// Step 1: how.
	$template_url = ULJ_URL . 'assets/job-advert-template.docx';
	$out .= '<fieldset class="ulj-step"><legend><span class="ulj-step__n">1</span>' . esc_html__( 'How would you like to send in the job?', 'unelife-job-board' ) . '</legend>';
	$out .= '<div class="ulj-modes">';
	$modes = array(
		'template' => array( __( 'Fill out the template', 'unelife-job-board' ), __( 'Type the details into this form. Best for most jobs.', 'unelife-job-board' ) ),
		'upload'   => array( __( 'Upload a job advert', 'unelife-job-board' ), __( 'Already have a finished advert? Upload the PDF, Word file or image.', 'unelife-job-board' ) ),
	);
	foreach ( $modes as $key => $m ) {
		$out .= '<label class="ulj-mode"><input type="radio" name="ulj_mode" value="' . esc_attr( $key ) . '"' . checked( $mode, $key, false ) . '><span class="ulj-mode__body"><strong>' . esc_html( $m[0] ) . '</strong><span>' . esc_html( $m[1] ) . '</span></span></label>';
	}
	$out .= '</div>';
	$out .= '<p class="ulj-hint">' . wp_kses_post( sprintf(
		/* translators: %s: template download link */
		__( 'Prefer Word? <a href="%s" download>Download the job advert template (.docx)</a>, fill it out, then choose <strong>Upload a job advert</strong>.', 'unelife-job-board' ),
		esc_url( $template_url )
	) ) . '</p></fieldset>';

	// Step 2: the job.
	$out .= '<fieldset class="ulj-step"><legend><span class="ulj-step__n">2</span>' . esc_html__( 'The job', 'unelife-job-board' ) . '</legend><div class="ulj-grid">';
	$out .= ulj_form_field( 'title', $val( 'title' ), array( 'wide' => true, 'placeholder' => __( 'e.g. Barista – Café Life', 'unelife-job-board' ) ) );
	$out .= ulj_form_select( 'area', 'ulj_department', __( 'Area', 'unelife-job-board' ), (int) $val( 'area' ) );
	$out .= ulj_form_select( 'type', 'ulj_type', __( 'Job type', 'unelife-job-board' ), (int) $val( 'type' ) );
	$out .= ulj_form_field( 'location', $val( 'location' ), array( 'placeholder' => __( 'e.g. Armidale campus', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'closing_date', $val( 'closing_date' ), array( 'help' => __( 'Leave empty to keep it open until filled.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'summary', $val( 'summary' ), array( 'wide' => true, 'rows' => 2, 'help' => __( 'One or two sentences shown on the job board.', 'unelife-job-board' ) ) );
	$out .= '</div></fieldset>';

	// Step 3a: the template.
	$out .= '<fieldset class="ulj-step" data-ulj-mode="template"><legend><span class="ulj-step__n">3</span>' . esc_html__( 'Job details', 'unelife-job-board' ) . '</legend><div class="ulj-grid ulj-grid--3">';
	$out .= ulj_form_field( 'pay', $val( 'pay' ), array( 'placeholder' => __( 'e.g. $31.20/hr + super', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'hours', $val( 'hours' ), array( 'placeholder' => __( 'e.g. 15–20 hrs per week', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'start_date', $val( 'start_date' ), array( 'placeholder' => __( 'e.g. ASAP', 'unelife-job-board' ) ) );
	$out .= '</div><div class="ulj-grid">';
	$out .= ulj_form_field( 'about', $val( 'about' ), array( 'wide' => true, 'rows' => 5, 'help' => __( 'What the job is and the team it is in.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'duties', $val( 'duties' ), array( 'wide' => true, 'rows' => 4, 'help' => __( 'One per line. Each line becomes a bullet point.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'about_you', $val( 'about_you' ), array( 'wide' => true, 'rows' => 4, 'help' => __( 'One per line, e.g. RSA certificate, weekend availability.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'offer', $val( 'offer' ), array( 'wide' => true, 'rows' => 3, 'help' => __( 'One per line, e.g. staff discounts, flexible shifts.', 'unelife-job-board' ) ) );
	$out .= '<div class="ulj-f ulj-f--wide"><label for="ulj_pd">' . esc_html__( 'Position description (optional)', 'unelife-job-board' ) . '</label><input type="file" id="ulj_pd" name="ulj_pd" accept=".pdf,.doc,.docx"><small>' . esc_html__( 'PDF or Word, up to 10 MB.', 'unelife-job-board' ) . '</small></div>';
	$out .= '</div></fieldset>';

	// Step 3b: the upload.
	$out .= '<fieldset class="ulj-step" data-ulj-mode="upload"><legend><span class="ulj-step__n">3</span>' . esc_html__( 'Upload the job advert', 'unelife-job-board' ) . '</legend>';
	$out .= '<div class="ulj-f ulj-f--wide"><label for="ulj_advert">' . esc_html__( 'Job advert', 'unelife-job-board' ) . ' <span class="ulj-req" aria-hidden="true">*</span></label><input type="file" id="ulj_advert" name="ulj_advert" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small>' . esc_html__( 'PDF, Word, JPG or PNG, up to 10 MB. The details in a PDF or Word advert (pay, hours, description and so on) are read and added to the job automatically. Anything you type on this form is used instead.', 'unelife-job-board' ) . '</small></div>';
	$out .= '</fieldset>';

	// Step 4: applying.
	$out .= '<fieldset class="ulj-step"><legend><span class="ulj-step__n">4</span>' . esc_html__( 'How people apply', 'unelife-job-board' ) . '</legend><div class="ulj-grid">';
	$out .= ulj_form_field( 'apply_email', $val( 'apply_email' ), array( 'placeholder' => 'jobs@unelife.com.au' ) );
	$out .= ulj_form_field( 'apply_to', $val( 'apply_to' ), array( 'placeholder' => __( 'e.g. Sam Taylor, Café Life Manager', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'apply_url', $val( 'apply_url' ), array( 'wide' => true, 'placeholder' => 'https://', 'help' => __( 'Only if applicants should use an online form (e.g. Microsoft Forms) instead of email.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'contact_name', $val( 'contact_name' ), array( 'help' => __( 'Who applicants can ask about the role.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'contact_email', $val( 'contact_email' ) );
	$out .= ulj_form_field( 'contact_phone', $val( 'contact_phone' ) );
	$out .= '</div></fieldset>';

	// Step 5: who is sending it.
	$out .= '<fieldset class="ulj-step"><legend><span class="ulj-step__n">5</span>' . esc_html__( 'Your details', 'unelife-job-board' ) . '</legend><div class="ulj-grid">';
	$out .= ulj_form_field( 'your_name', $val( 'your_name' ) );
	$out .= ulj_form_field( 'your_email', $val( 'your_email' ), array( 'help' => __( 'In case there are questions about the job.', 'unelife-job-board' ) ) );
	$out .= ulj_form_field( 'notes', $val( 'notes' ), array( 'wide' => true, 'rows' => 2, 'help' => __( 'Optional, e.g. "Please feature this one" or "Post on Monday".', 'unelife-job-board' ) ) );
	if ( 'code' === $access ) {
		$out .= '<div class="ulj-f"><label for="ulj_code">' . esc_html__( 'Staff passcode', 'unelife-job-board' ) . ' <span class="ulj-req" aria-hidden="true">*</span></label><input type="password" id="ulj_code" name="ulj_code" required autocomplete="off"><small>' . esc_html__( 'Ask your manager or the web team if you do not have it.', 'unelife-job-board' ) . '</small></div>';
	}
	$out .= '</div></fieldset>';

	$out .= '<div class="ulj-actions ulj-form__submit"><button type="submit" class="ulj-btn ulj-btn--primary ulj-btn--big" data-busy="' . esc_attr__( 'Sending…', 'unelife-job-board' ) . '">' . esc_html__( 'Send for review', 'unelife-job-board' ) . '</button><span>' . esc_html__( 'The job is checked before it goes on the website.', 'unelife-job-board' ) . '</span></div>';
	$out .= '</form>' . ulj_submit_inline_script() . '</div>';
	return $out;
}

/**
 * One labelled input or textarea.
 */
function ulj_form_field( $key, $value, $opts = array() ) {
	list( $label, $type, $required ) = ulj_submit_fields()[ $key ];
	$id    = 'ulj_' . $key;
	$class = 'ulj-f' . ( ! empty( $opts['wide'] ) ? ' ulj-f--wide' : '' );
	$req   = '';
	$attrs = '';
	if ( 'both' === $required ) {
		$attrs = ' required';
		$req   = ' <span class="ulj-req" aria-hidden="true">*</span>';
	} elseif ( 'template' === $required ) {
		$req   = ' <span class="ulj-req" aria-hidden="true">*</span>';
	}
	if ( ! empty( $opts['placeholder'] ) ) {
		$attrs .= ' placeholder="' . esc_attr( $opts['placeholder'] ) . '"';
	}
	$html = '<div class="' . esc_attr( $class ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . $req . '</label>';
	if ( 'textarea' === $type ) {
		$html .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" rows="' . (int) ( $opts['rows'] ?? 3 ) . '"' . $attrs . '>' . esc_textarea( $value ) . '</textarea>';
	} else {
		$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '"' . $attrs . '>';
	}
	if ( ! empty( $opts['help'] ) ) {
		$html .= '<small>' . esc_html( $opts['help'] ) . '</small>';
	}
	return $html . '</div>';
}

/**
 * A required dropdown of Areas or Job types.
 */
function ulj_form_select( $key, $taxonomy, $label, $selected ) {
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
	$id    = 'ulj_' . $key;
	$html  = '<div class="ulj-f"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ' <span class="ulj-req" aria-hidden="true">*</span></label>';
	$html .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" required><option value="">' . esc_html__( 'Choose…', 'unelife-job-board' ) . '</option>';
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$html .= '<option value="' . (int) $term->term_id . '"' . selected( $selected, (int) $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
	}
	return $html . '</select></div>';
}

/**
 * The template/upload switch, printed with the form so it works even when a theme, cache or
 * optimisation plugin blocks or delays the plugin's script file. CSS (:has) also does the switch.
 */
function ulj_submit_inline_script() {
	return '<script>(function(){var f=document.currentScript&&document.currentScript.previousElementSibling;if(!f||!f.classList.contains("ulj-form")||f.uljReady)return;f.uljReady=1;'
		. 'var r=f.querySelectorAll(\'input[name="ulj_mode"]\'),p=f.querySelectorAll("[data-ulj-mode]");'
		. 'function s(){var m="template";r.forEach(function(x){if(x.checked)m=x.value;});p.forEach(function(x){var on=x.getAttribute("data-ulj-mode")===m;x.style.display=on?"":"none";x.disabled=!on;});}'
		. 'r.forEach(function(x){x.addEventListener("change",s);x.addEventListener("click",s);});s();'
		. 'f.addEventListener("submit",function(){var b=f.querySelector(\'button[type="submit"]\');if(b){setTimeout(function(){b.disabled=true;b.textContent=b.getAttribute("data-busy")||b.textContent;},0);}});'
		. 'var e=f.parentNode.querySelector(".ulj-errors");if(e){e.focus();}'
		. '})();</script>';
}

<?php
/**
 * Public side: the [unelife_jobs] board, the single job page and structured data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_enqueue_scripts', function () {
	wp_register_script( 'ulj-board', ULJ_URL . 'assets/board.js', array(), ULJ_VERSION, true );
} );

/**
 * Styles are printed inline next to the markup, once per page. Enqueuing from inside a shortcode
 * is too late for some themes and caching plugins, which then drop the stylesheet.
 */
function ulj_styles() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	$css     = file_get_contents( ULJ_DIR . 'assets/board.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local plugin file.
	return '<style id="ulj-css">' . $css . '</style>';
}

function ulj_icon( $name ) {
	$paths = array(
		'pin'      => 'M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z',
		'pay'      => 'M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4Z',
		'clock'    => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16Zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67V7Z',
		'calendar' => 'M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 16H5V10h14v10Zm0-12H5V6h14v2Z',
		'start'    => 'M8 5v14l11-7L8 5Z',
	);
	return '<svg class="ulj-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="' . $paths[ $name ] . '"/></svg>';
}

/**
 * "Closes in 3 days" style text, plus whether it is soon.
 */
function ulj_closing_text( $post_id ) {
	if ( ! ulj_is_open( $post_id ) ) {
		/* translators: %s: closing date */
		return array( sprintf( __( 'Closed %s', 'unelife-job-board' ), ulj_format_date( $post_id ) ), 'closed' );
	}
	$days = ulj_days_left( $post_id );
	if ( null === $days ) {
		return array( __( 'Open until filled', 'unelife-job-board' ), '' );
	}
	if ( 0 === $days ) {
		return array( __( 'Closes today', 'unelife-job-board' ), 'soon' );
	}
	if ( 1 === $days ) {
		return array( __( 'Closes tomorrow', 'unelife-job-board' ), 'soon' );
	}
	$close = ulj_closing_datetime( $post_id );
	/* translators: 1: date, 2: number of days */
	$text = sprintf( _n( 'Closes %1$s (%2$d day left)', 'Closes %1$s (%2$d days left)', $days, 'unelife-job-board' ), wp_date( 'D j M', $close->getTimestamp() ), $days );
	return array( $text, $days <= 3 ? 'soon' : '' );
}

/* ------------------------------------------------------------------ */
/* [unelife_jobs]                                                      */
/* ------------------------------------------------------------------ */

add_shortcode( 'unelife_jobs', 'ulj_render_board' );

function ulj_render_board( $atts ) {
	$atts = shortcode_atts(
		array(
			'area'        => '',
			'type'        => '',
			'limit'       => -1,
			'filters'     => 'yes',
			'show_closed' => 'no',
		),
		$atts,
		'unelife_jobs'
	);

	$args = array(
		'post_type'      => 'ulj_job',
		'post_status'    => 'publish',
		'posts_per_page' => 200,
		'no_found_rows'  => true,
	);
	$tax_query = array();
	foreach ( array( 'area' => 'ulj_department', 'type' => 'ulj_type' ) as $att => $tax ) {
		if ( $atts[ $att ] ) {
			$tax_query[] = array(
				'taxonomy' => $tax,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', $atts[ $att ] ) ),
			);
		}
	}
	if ( $tax_query ) {
		$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	$show_closed = 'yes' === strtolower( $atts['show_closed'] );
	$jobs        = array_filter(
		get_posts( $args ),
		function ( $p ) use ( $show_closed ) {
			return $show_closed || ulj_is_open( $p->ID );
		}
	);

	// Featured first, then open before closed, then closing soonest, then newest.
	usort( $jobs, function ( $a, $b ) {
		$fa = (int) get_post_meta( $a->ID, '_ulj_featured', true );
		$fb = (int) get_post_meta( $b->ID, '_ulj_featured', true );
		if ( $fa !== $fb ) {
			return $fb - $fa;
		}
		$oa = (int) ulj_is_open( $a->ID );
		$ob = (int) ulj_is_open( $b->ID );
		if ( $oa !== $ob ) {
			return $ob - $oa;
		}
		$ca = ulj_closing_datetime( $a->ID );
		$cb = ulj_closing_datetime( $b->ID );
		if ( $ca && $cb && $ca != $cb ) { // phpcs:ignore Universal.Operators.StrictComparisons -- DateTime value compare.
			return $ca < $cb ? -1 : 1;
		}
		if ( (bool) $ca !== (bool) $cb ) {
			return $ca ? -1 : 1;
		}
		return strcmp( $b->post_date, $a->post_date );
	} );

	$limit = (int) $atts['limit'];
	if ( $limit > 0 ) {
		$jobs = array_slice( $jobs, 0, $limit );
	}

	$out = ulj_styles() . '<div class="ulj ulj-board">';

	if ( ! $jobs ) {
		$out .= '<p class="ulj-empty">' . esc_html( ulj_settings()['empty_message'] ) . '</p></div>';
		return $out;
	}

	// Filter options only list areas/types that have a job on the board.
	$areas = array();
	$types = array();
	foreach ( $jobs as $p ) {
		foreach ( (array) get_the_terms( $p->ID, 'ulj_department' ) as $t ) {
			if ( $t instanceof WP_Term ) {
				$areas[ $t->slug ] = $t->name;
			}
		}
		foreach ( (array) get_the_terms( $p->ID, 'ulj_type' ) as $t ) {
			if ( $t instanceof WP_Term ) {
				$types[ $t->slug ] = $t->name;
			}
		}
	}
	asort( $areas );
	asort( $types );

	$show_filters = 'no' !== strtolower( $atts['filters'] ) && count( $jobs ) > 1;
	if ( $show_filters ) {
		wp_enqueue_script( 'ulj-board' );
		$uid  = wp_unique_id( 'ulj-' );
		$out .= '<div class="ulj-filters" role="search">';
		$out .= '<div class="ulj-field ulj-field--search"><label for="' . esc_attr( $uid ) . '-q">' . esc_html__( 'Search', 'unelife-job-board' ) . '</label>';
		$out .= '<input type="search" id="' . esc_attr( $uid ) . '-q" data-ulj-filter="q" placeholder="' . esc_attr__( 'e.g. barista, events, weekend', 'unelife-job-board' ) . '"></div>';
		if ( count( $areas ) > 1 ) {
			$out .= '<div class="ulj-field"><label for="' . esc_attr( $uid ) . '-area">' . esc_html__( 'Area', 'unelife-job-board' ) . '</label><select id="' . esc_attr( $uid ) . '-area" data-ulj-filter="area"><option value="">' . esc_html__( 'All areas', 'unelife-job-board' ) . '</option>';
			foreach ( $areas as $slug => $name ) {
				$out .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $name ) . '</option>';
			}
			$out .= '</select></div>';
		}
		if ( count( $types ) > 1 ) {
			$out .= '<div class="ulj-field"><label for="' . esc_attr( $uid ) . '-type">' . esc_html__( 'Job type', 'unelife-job-board' ) . '</label><select id="' . esc_attr( $uid ) . '-type" data-ulj-filter="type"><option value="">' . esc_html__( 'All types', 'unelife-job-board' ) . '</option>';
			foreach ( $types as $slug => $name ) {
				$out .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $name ) . '</option>';
			}
			$out .= '</select></div>';
		}
		$out .= '</div>';
		/* translators: %d: number of jobs */
		$out .= '<p class="ulj-count" aria-live="polite" data-ulj-count data-one="' . esc_attr__( '1 role', 'unelife-job-board' ) . '" data-many="' . esc_attr__( '%d roles', 'unelife-job-board' ) . '">' . esc_html( sprintf( _n( '%d role', '%d roles', count( $jobs ), 'unelife-job-board' ), count( $jobs ) ) ) . '</p>';
	}

	$out .= '<div class="ulj-list">';
	foreach ( $jobs as $p ) {
		$out .= ulj_render_card( $p );
	}
	$out .= '</div>';
	if ( $show_filters ) {
		$out .= '<p class="ulj-empty" data-ulj-none hidden>' . esc_html__( 'No roles match your search. Try clearing the filters.', 'unelife-job-board' ) . ' <button type="button" class="ulj-linkbtn" data-ulj-reset>' . esc_html__( 'Clear filters', 'unelife-job-board' ) . '</button></p>';
	}
	$out .= '</div>';

	return $out;
}

function ulj_render_card( $p ) {
	$job      = ulj_get_job( $p->ID );
	$open     = ulj_is_open( $p->ID );
	$areas    = ulj_term_names( $p->ID, 'ulj_department' );
	$types    = ulj_term_names( $p->ID, 'ulj_type' );
	$excerpt  = has_excerpt( $p ) ? $p->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 28 );
	$search   = strtolower( implode( ' ', array_merge( array( $p->post_title, $excerpt, $job['location'], $job['hours'] ), $areas, $types ) ) );
	list( $closing, $closing_class ) = ulj_closing_text( $p->ID );

	$classes = 'ulj-card' . ( $job['featured'] ? ' is-featured' : '' ) . ( $open ? '' : ' is-closed' );
	$out     = '<article class="' . esc_attr( $classes ) . '" data-area="' . esc_attr( implode( ' ', ulj_term_slugs( $p->ID, 'ulj_department' ) ) ) . '" data-type="' . esc_attr( implode( ' ', ulj_term_slugs( $p->ID, 'ulj_type' ) ) ) . '" data-text="' . esc_attr( $search ) . '">';

	$out .= '<div class="ulj-tags">';
	if ( $job['featured'] ) {
		$out .= '<span class="ulj-tag ulj-tag--featured">' . esc_html__( 'Featured', 'unelife-job-board' ) . '</span>';
	}
	foreach ( $areas as $name ) {
		$out .= '<span class="ulj-tag ulj-tag--area">' . esc_html( $name ) . '</span>';
	}
	foreach ( $types as $name ) {
		$out .= '<span class="ulj-tag">' . esc_html( $name ) . '</span>';
	}
	$out .= '</div>';

	$out .= '<h3 class="ulj-card__title"><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></h3>';

	$facts = array_filter( array(
		'pin'   => $job['location'],
		'pay'   => $job['pay'],
		'clock' => $job['hours'],
	) );
	if ( $facts ) {
		$out .= '<ul class="ulj-facts">';
		foreach ( $facts as $icon => $text ) {
			$out .= '<li>' . ulj_icon( $icon ) . '<span>' . esc_html( $text ) . '</span></li>';
		}
		$out .= '</ul>';
	}
	if ( $excerpt ) {
		$out .= '<p class="ulj-card__excerpt">' . esc_html( $excerpt ) . '</p>';
	}
	$out .= '<div class="ulj-card__foot"><span class="ulj-closing' . ( $closing_class ? ' is-' . esc_attr( $closing_class ) : '' ) . '">' . ulj_icon( 'calendar' ) . esc_html( $closing ) . '</span>';
	/* translators: %s: job title */
	$out .= '<a class="ulj-btn" href="' . esc_url( get_permalink( $p ) ) . '" aria-label="' . esc_attr( sprintf( __( 'View role: %s', 'unelife-job-board' ), get_the_title( $p ) ) ) . '">' . esc_html__( 'View role', 'unelife-job-board' ) . ' <span aria-hidden="true">&rarr;</span></a></div>';
	$out .= '</article>';
	return $out;
}

/* ------------------------------------------------------------------ */
/* Single job page                                                     */
/* ------------------------------------------------------------------ */

add_filter( 'the_content', 'ulj_single_content', 20 );

function ulj_single_content( $content ) {
	static $running = false;
	if ( $running || ! is_singular( 'ulj_job' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	$running = true;

	$id    = get_the_ID();
	$job   = ulj_get_job( $id );
	$open  = ulj_is_open( $id );
	$areas = ulj_term_names( $id, 'ulj_department' );
	$types = ulj_term_names( $id, 'ulj_type' );
	list( $closing, $closing_class ) = ulj_closing_text( $id );

	// Summary panel above the description.
	$top = ulj_styles() . '<div class="ulj ulj-single">';
	$jobs_page = (int) ulj_settings()['jobs_page'];
	if ( $jobs_page && get_post_status( $jobs_page ) === 'publish' ) {
		$top .= '<p class="ulj-back"><a href="' . esc_url( get_permalink( $jobs_page ) ) . '"><span aria-hidden="true">&larr;</span> ' . esc_html__( 'All jobs', 'unelife-job-board' ) . '</a></p>';
	}
	$top .= '<div class="ulj-summary' . ( $open ? '' : ' is-closed' ) . '">';
	if ( $areas || $types ) {
		$top .= '<div class="ulj-tags">';
		foreach ( $areas as $name ) {
			$top .= '<span class="ulj-tag ulj-tag--area">' . esc_html( $name ) . '</span>';
		}
		foreach ( $types as $name ) {
			$top .= '<span class="ulj-tag">' . esc_html( $name ) . '</span>';
		}
		$top .= '</div>';
	}
	$rows = array(
		array( 'pin', __( 'Location', 'unelife-job-board' ), $job['location'] ),
		array( 'pay', __( 'Pay', 'unelife-job-board' ), $job['pay'] ),
		array( 'clock', __( 'Hours', 'unelife-job-board' ), $job['hours'] ),
		array( 'start', __( 'Start date', 'unelife-job-board' ), $job['start_date'] ),
		array( 'calendar', __( 'Applications', 'unelife-job-board' ), $closing ),
	);
	$top .= '<dl class="ulj-summary__grid">';
	foreach ( $rows as $row ) {
		if ( '' === $row[2] ) {
			continue;
		}
		$extra = ( 'calendar' === $row[0] && $closing_class ) ? ' class="is-' . esc_attr( $closing_class ) . '"' : '';
		$top  .= '<div><dt>' . ulj_icon( $row[0] ) . esc_html( $row[1] ) . '</dt><dd' . $extra . '>' . esc_html( $row[2] ) . '</dd></div>';
	}
	$top .= '</dl>';
	$top .= ulj_apply_buttons( $id, $open, $job );
	$top .= '</div></div>';

	// Apply panel and contact below the description.
	$bottom  = '<div class="ulj ulj-single"><section class="ulj-apply" aria-labelledby="ulj-apply-title">';
	$bottom .= '<h2 id="ulj-apply-title">' . ( $open ? esc_html__( 'How to apply', 'unelife-job-board' ) : esc_html__( 'Applications closed', 'unelife-job-board' ) ) . '</h2>';
	if ( $open ) {
		$target = ulj_apply_target( $id );
		if ( $target ) {
			if ( 'email' === $target['type'] ) {
				$bottom .= '<p>' . wp_kses_post( sprintf(
					/* translators: 1: email address, 2: person to address it to, 3: subject line */
					__( 'Email your resume and a short cover letter to %1$s, addressed to %2$s, with the subject line &ldquo;%3$s&rdquo;.', 'unelife-job-board' ),
					'<strong>' . esc_html( $target['email'] ) . '</strong>',
					'<strong>' . esc_html( $target['to'] ) . '</strong>',
					esc_html( $target['subject'] )
				) ) . '</p>';
			} else {
				$bottom .= '<p>' . esc_html__( 'Apply online using the button below.', 'unelife-job-board' ) . '</p>';
			}
			if ( ulj_closing_datetime( $id ) ) {
				/* translators: %s: closing date */
				$bottom .= '<p><strong>' . esc_html( sprintf( __( 'Applications close 11:59 pm, %s.', 'unelife-job-board' ), ulj_format_date( $id ) ) ) . '</strong></p>';
			}
		} else {
			$bottom .= '<p>' . esc_html__( 'Please contact us below to apply for this role.', 'unelife-job-board' ) . '</p>';
		}
		$bottom .= ulj_apply_buttons( $id, $open, $job );
	} else {
		/* translators: %s: closing date */
		$bottom .= '<p>' . esc_html( sprintf( __( 'Applications for this role closed on %s. Thank you for your interest.', 'unelife-job-board' ), ulj_format_date( $id ) ) ) . '</p>';
	}

	if ( $job['contact_name'] || $job['contact_email'] || $job['contact_phone'] ) {
		$bottom .= '<div class="ulj-contact"><h3>' . esc_html__( 'Questions about the role?', 'unelife-job-board' ) . '</h3><p>';
		$bits = array();
		if ( $job['contact_name'] ) {
			$bits[] = '<strong>' . esc_html( $job['contact_name'] ) . '</strong>';
		}
		if ( $job['contact_email'] ) {
			$bits[] = '<a href="mailto:' . esc_attr( $job['contact_email'] ) . '">' . esc_html( $job['contact_email'] ) . '</a>';
		}
		if ( $job['contact_phone'] ) {
			$bits[] = '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $job['contact_phone'] ) ) . '">' . esc_html( $job['contact_phone'] ) . '</a>';
		}
		$bottom .= implode( ' &middot; ', $bits ) . '</p></div>';
	}

	$note = ulj_settings()['footer_note'];
	if ( $note ) {
		$bottom .= '<p class="ulj-note">' . esc_html( $note ) . '</p>';
	}
	$bottom .= '</section>' . ulj_apply_dialog( $id, $open ) . '</div>';

	wp_enqueue_script( 'ulj-board' );
	$running = false;
	return $top . $content . $bottom;
}

function ulj_apply_buttons( $id, $open, $job ) {
	$out    = '';
	$target = $open ? ulj_apply_target( $id ) : null;
	if ( $target && 'email' === $target['type'] ) {
		// Opens the "Apply by email" popup. Without JavaScript it jumps to the How to apply section.
		$out .= '<a class="ulj-btn ulj-btn--primary" href="#ulj-apply-title" data-ulj-dialog="ulj-apply-dialog" aria-haspopup="dialog">' . esc_html( $target['label'] ) . '</a>';
	} elseif ( $target ) {
		$out .= '<a class="ulj-btn ulj-btn--primary" href="' . esc_url( $target['href'] ) . '" target="_blank" rel="noopener">' . esc_html( $target['label'] ) . '</a>';
	}
	if ( $job['pd_url'] ) {
		$out .= '<a class="ulj-btn" href="' . esc_url( $job['pd_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Position description', 'unelife-job-board' ) . '</a>';
	}
	if ( $job['advert_url'] ) {
		$out .= '<a class="ulj-btn" href="' . esc_url( $job['advert_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View job advert', 'unelife-job-board' ) . '</a>';
	}
	return $out ? '<div class="ulj-actions">' . $out . '</div>' : '';
}

/**
 * The "Apply by email" popup: who to send to, who to address it to and the subject line, each copyable.
 */
function ulj_apply_dialog( $id, $open ) {
	$target = $open ? ulj_apply_target( $id ) : null;
	if ( ! $target || 'email' !== $target['type'] ) {
		return '';
	}
	$copy = esc_attr__( 'Copy', 'unelife-job-board' );
	$done = esc_attr__( 'Copied', 'unelife-job-board' );
	$row  = function ( $label, $value, $copyable = true ) use ( $copy, $done ) {
		$btn = $copyable ? '<button type="button" class="ulj-copy" data-ulj-copy="' . esc_attr( $value ) . '" data-done="' . $done . '">' . $copy . '</button>' : '';
		return '<div class="ulj-copyrow"><dt>' . esc_html( $label ) . '</dt><dd><span class="ulj-copyrow__value">' . esc_html( $value ) . '</span>' . $btn . '</dd></div>';
	};

	$out  = '<dialog class="ulj-dialog" id="ulj-apply-dialog" aria-labelledby="ulj-dialog-title">';
	$out .= '<div class="ulj-dialog__inner">';
	$out .= '<button type="button" class="ulj-dialog__close" data-ulj-close aria-label="' . esc_attr__( 'Close', 'unelife-job-board' ) . '">&times;</button>';
	$out .= '<h2 id="ulj-dialog-title">' . esc_html__( 'Apply by email', 'unelife-job-board' ) . '</h2>';
	/* translators: %s: job title */
	$out .= '<p class="ulj-dialog__lead">' . esc_html( sprintf( __( 'To apply for %s, send an email with these details from your own email account.', 'unelife-job-board' ), get_the_title( $id ) ) ) . '</p>';
	$out .= '<dl class="ulj-copylist">';
	$out .= $row( __( 'Send your application to', 'unelife-job-board' ), $target['email'] );
	$out .= $row( __( 'Address it to', 'unelife-job-board' ), $target['to'] );
	$out .= $row( __( 'Subject line', 'unelife-job-board' ), $target['subject'] );
	$out .= '</dl>';
	$out .= '<p class="ulj-dialog__include"><strong>' . esc_html__( 'Attach:', 'unelife-job-board' ) . '</strong> ' . esc_html__( 'your resume and a short cover letter explaining why you are interested in the role.', 'unelife-job-board' ) . '</p>';
	if ( ulj_closing_datetime( $id ) ) {
		/* translators: %s: closing date */
		$out .= '<p class="ulj-dialog__closing">' . ulj_icon( 'calendar' ) . esc_html( sprintf( __( 'Applications close 11:59 pm, %s.', 'unelife-job-board' ), ulj_format_date( $id ) ) ) . '</p>';
	}
	$out .= '<div class="ulj-actions"><button type="button" class="ulj-btn ulj-btn--primary" data-ulj-close>' . esc_html__( 'Done', 'unelife-job-board' ) . '</button></div>';
	$out .= '</div></dialog>';
	return $out;
}

/* ------------------------------------------------------------------ */
/* Google for Jobs structured data                                     */
/* ------------------------------------------------------------------ */

add_action( 'wp_head', function () {
	if ( ! is_singular( 'ulj_job' ) ) {
		return;
	}
	$id = get_queried_object_id();
	if ( ! ulj_is_open( $id ) ) {
		return;
	}
	$job = ulj_get_job( $id );

	$map   = array(
		'full-time'           => 'FULL_TIME',
		'part-time'           => 'PART_TIME',
		'casual'              => 'PART_TIME',
		'fixed-term-contract' => 'TEMPORARY',
		'volunteer'           => 'VOLUNTEER',
	);
	$types = array();
	foreach ( ulj_term_slugs( $id, 'ulj_type' ) as $slug ) {
		$types[] = isset( $map[ $slug ] ) ? $map[ $slug ] : 'OTHER';
	}

	$post = get_post( $id );
	$data = array(
		'@context'           => 'https://schema.org/',
		'@type'              => 'JobPosting',
		'title'              => get_the_title( $id ),
		'description'        => wpautop( wp_kses_post( $post->post_content ) ),
		'datePosted'         => get_the_date( 'c', $id ),
		'hiringOrganization' => array(
			'@type'  => 'Organization',
			'name'   => 'UNE Life',
			'sameAs' => 'https://www.unelife.com.au',
		),
		'jobLocation'        => array(
			'@type'   => 'Place',
			'address' => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => 'UNE Life Student HQ, Union Road',
				'addressLocality' => 'Armidale',
				'addressRegion'   => 'NSW',
				'postalCode'      => '2351',
				'addressCountry'  => 'AU',
			),
		),
	);
	$close = ulj_closing_datetime( $id );
	if ( $close ) {
		$data['validThrough'] = $close->format( 'c' );
	}
	if ( $types ) {
		$data['employmentType'] = array_values( array_unique( $types ) );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
} );

/* ------------------------------------------------------------------ */
/* Hide the theme's "Author: …" line on job pages                      */
/* ------------------------------------------------------------------ */

/**
 * Jobs are posted by UNE Life, not a person, so blank the author name the theme prints.
 */
function ulj_hide_author_name( $name ) {
	if ( ! is_admin() && 'ulj_job' === get_post_type() ) {
		return '';
	}
	return $name;
}
add_filter( 'the_author', 'ulj_hide_author_name', 99 );
add_filter( 'get_the_author_display_name', 'ulj_hide_author_name', 99 );

add_action( 'wp_head', function () {
	if ( ! is_singular( 'ulj_job' ) ) {
		return;
	}
	// Common author/byline markup used by WordPress themes.
	echo '<style id="ulj-hide-author">.single-ulj_job .byline,.single-ulj_job .posted-by,.single-ulj_job .entry-author,.single-ulj_job .post-author,.single-ulj_job .meta-author,.single-ulj_job .author-meta,.single-ulj_job .entry-meta .author,.single-ulj_job .post-meta .author,.single-ulj_job .author-box,.single-ulj_job .about-author,.single-ulj_job .author-bio,.single-ulj_job .wp-block-post-author,.single-ulj_job .wp-block-post-author-name,.single-ulj_job .wp-block-post-author-biography{display:none!important}</style>' . "\n";
}, 99 );

add_action( 'wp_footer', function () {
	if ( ! is_singular( 'ulj_job' ) ) {
		return;
	}
	// Catch-all for other themes: hide the short line that holds a link to an author archive.
	?>
<script id="ulj-hide-author-js">
(function () {
	document.querySelectorAll('a[rel~="author"], a[href*="/author/"]').forEach(function (a) {
		if (a.closest('.ulj, .ulj-single, .ulj-dialog')) return;
		var el = a;
		while (el.parentElement && el.parentElement !== document.body &&
			el.parentElement.textContent.trim().length <= 60) {
			el = el.parentElement;
		}
		el.style.display = 'none';
	});
})();
</script>
	<?php
}, 99 );

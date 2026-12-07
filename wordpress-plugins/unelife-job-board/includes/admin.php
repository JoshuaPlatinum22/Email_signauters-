<?php
/**
 * Admin screens: job details box, list columns and the settings page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ */
/* Job details box                                                     */
/* ------------------------------------------------------------------ */

add_action( 'add_meta_boxes_ulj_job', function () {
	add_meta_box( 'ulj_details', __( 'Job details', 'unelife-job-board' ), 'ulj_render_details_box', 'ulj_job', 'normal', 'high' );
} );

function ulj_render_details_box( $post ) {
	wp_nonce_field( 'ulj_save_job', 'ulj_nonce' );
	$job = ulj_get_job( $post->ID );
	if ( '' === $job['location'] && 'auto-draft' === $post->post_status ) {
		$job['location'] = 'Armidale, NSW';
	}

	$by = get_post_meta( $post->ID, '_ulj_submitted_by', true );
	if ( is_array( $by ) && ! empty( $by['name'] ) ) {
		echo '<div class="notice notice-info inline" style="margin:4px 0 14px"><p>';
		/* translators: 1: name, 2: email, 3: date */
		echo esc_html( sprintf( __( 'Sent in by %1$s (%2$s) on %3$s using the staff submission form.', 'unelife-job-board' ), $by['name'], $by['email'], wp_date( 'j F Y, g:i a', (int) $by['time'] ) ) );
		if ( ! empty( $by['notes'] ) ) {
			echo '<br><strong>' . esc_html__( 'Notes:', 'unelife-job-board' ) . '</strong> ' . esc_html( $by['notes'] );
		}
		if ( isset( $by['imported'] ) && is_array( $by['imported'] ) ) {
			echo '<br>' . ( $by['imported']
				/* translators: %s: list of details */
				? esc_html( sprintf( __( 'Read from their job advert: %s. Please check these before publishing.', 'unelife-job-board' ), implode( ', ', $by['imported'] ) ) )
				: esc_html__( 'Their job advert could not be read automatically (it may be a scan or picture), so please type the details in.', 'unelife-job-board' ) );
		}
		echo '</p></div>';
	}

	$advert = (string) get_post_meta( $post->ID, '_ulj_advert_url', true );
	if ( $advert && preg_match( '/\.(pdf|docx)$/i', wp_parse_url( $advert, PHP_URL_PATH ) ) ) {
		$link = wp_nonce_url( admin_url( 'admin-post.php?action=ulj_read_advert&post=' . $post->ID ), 'ulj_read_advert_' . $post->ID );
		echo '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 14px;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px">';
		echo '<a class="button button-secondary" href="' . esc_url( $link ) . '" onclick="return confirm(\'' . esc_js( __( 'Fill in the empty job details from the advert and replace the description with the advert\'s text? Save any changes first.', 'unelife-job-board' ) ) . '\')">' . esc_html__( 'Read details from the job advert', 'unelife-job-board' ) . '</a>';
		echo '<span class="description">' . esc_html__( 'Fills in empty details (pay, hours, contacts…) and replaces the description with the text of the attached advert.', 'unelife-job-board' ) . '</span></div>';
	}
	echo '<p class="description" style="margin-bottom:12px">' . esc_html__( 'Write the role description in the main editor above. Choose the Area and Job type in the sidebar.', 'unelife-job-board' ) . '</p>';
	echo '<table class="form-table ulj-fields" role="presentation"><tbody>';

	$section_headings = array(
		'location'     => __( 'Role', 'unelife-job-board' ),
		'apply_url'    => __( 'How to apply', 'unelife-job-board' ),
		'contact_name' => __( 'Enquiries', 'unelife-job-board' ),
		'featured'     => __( 'Display', 'unelife-job-board' ),
	);

	foreach ( ulj_fields() as $key => $field ) {
		list( $label, $type, $help ) = $field;
		$id    = 'ulj_' . $key;
		$value = $job[ $key ];

		if ( isset( $section_headings[ $key ] ) ) {
			echo '<tr><th colspan="2" style="padding-bottom:0"><h3 style="margin:8px 0 0">' . esc_html( $section_headings[ $key ] ) . '</h3></th></tr>';
		}

		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="1"' . checked( $value, '1', false ) . '> ' . esc_html( $help ) . '</label>';
				$help = '';
				break;
			case 'file':
				echo '<input type="url" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '"> ';
				echo '<button type="button" class="button ulj-media" data-target="' . esc_attr( $id ) . '">' . esc_html__( 'Choose file', 'unelife-job-board' ) . '</button>';
				break;
			case 'date':
				echo '<input type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '">';
				break;
			default:
				$input_type = in_array( $type, array( 'url', 'email' ), true ) ? $type : 'text';
				echo '<input type="' . esc_attr( $input_type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '">';
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

add_action( 'save_post_ulj_job', function ( $post_id ) {
	if ( ! isset( $_POST['ulj_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ulj_nonce'] ) ), 'ulj_save_job' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	foreach ( ulj_fields() as $key => $field ) {
		$type  = $field[1];
		$raw   = isset( $_POST[ 'ulj_' . $key ] ) ? wp_unslash( $_POST[ 'ulj_' . $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per type below.
		$value = ulj_sanitize_field( $type, $raw );
		if ( '' === $value ) {
			delete_post_meta( $post_id, '_ulj_' . $key );
		} else {
			update_post_meta( $post_id, '_ulj_' . $key, $value );
		}
	}
} );

/* "Read details from the job advert" button. */
add_action( 'admin_post_ulj_read_advert', function () {
	$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	check_admin_referer( 'ulj_read_advert_' . $id );
	if ( ! $id || 'ulj_job' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'Sorry, you cannot edit this job.', 'unelife-job-board' ) );
	}
	$url  = (string) get_post_meta( $id, '_ulj_advert_url', true );
	$file = '';
	$att  = $url ? attachment_url_to_postid( $url ) : 0;
	if ( $att ) {
		$file = get_attached_file( $att );
	} elseif ( $url ) {
		$uploads = wp_get_upload_dir();
		if ( 0 === strpos( $url, $uploads['baseurl'] ) ) {
			$file = $uploads['basedir'] . substr( $url, strlen( $uploads['baseurl'] ) );
		}
	}
	$filled = ( $file && false === strpos( $file, '..' ) ) ? ulj_import_advert( $id, $file, true ) : array();
	set_transient( 'ulj_read_' . get_current_user_id(), $filled, 120 );
	wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit&ulj_read=1' ) );
	exit;
} );

add_action( 'admin_notices', function () {
	if ( empty( $_GET['ulj_read'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$filled = get_transient( 'ulj_read_' . get_current_user_id() );
	delete_transient( 'ulj_read_' . get_current_user_id() );
	if ( $filled ) {
		/* translators: %s: list of details */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Read from the job advert: %s. Please check them.', 'unelife-job-board' ), implode( ', ', $filled ) ) ) . '</p></div>';
	} else {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Nothing new could be read from the job advert. It may be a scanned picture, or the details may already be filled in.', 'unelife-job-board' ) . '</p></div>';
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || 'ulj_job' !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'ulj-admin', ULJ_URL . 'assets/admin.js', array( 'jquery' ), ULJ_VERSION, true );
} );

/* Warn when a job has no way to apply. */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'ulj_job' !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	global $post;
	if ( $post && 'auto-draft' !== $post->post_status && ! ulj_apply_target( $post->ID ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'This job has no application method, so no Apply button will show. Add an "Apply online link" or "Apply by email" below, or set a default email under Jobs → Settings.', 'unelife-job-board' ) . '</p></div>';
	}
} );

/* Tell editors when staff have sent in jobs that need checking. */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-ulj_job' !== $screen->id || ! current_user_can( 'publish_posts' ) ) {
		return;
	}
	$pending = (int) wp_count_posts( 'ulj_job' )->pending;
	if ( $pending && ( ! isset( $_GET['post_status'] ) || 'pending' !== $_GET['post_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-info"><p>' . wp_kses_post( sprintf(
			/* translators: 1: number of jobs, 2: link */
			_n( '%1$d job sent in by staff is waiting for review. <a href="%2$s">Review it</a>, check the details, then click Publish.', '%1$d jobs sent in by staff are waiting for review. <a href="%2$s">Review them</a>, check the details, then click Publish.', $pending, 'unelife-job-board' ),
			$pending,
			esc_url( admin_url( 'edit.php?post_type=ulj_job&post_status=pending' ) )
		) ) . '</p></div>';
	}
} );

/* ------------------------------------------------------------------ */
/* Jobs list columns                                                   */
/* ------------------------------------------------------------------ */

add_filter( 'manage_ulj_job_posts_columns', function ( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['ulj_status'] = __( 'Status', 'unelife-job-board' );
			$new['ulj_closes'] = __( 'Applications close', 'unelife-job-board' );
		}
	}
	return $new;
} );

add_action( 'manage_ulj_job_posts_custom_column', function ( $column, $post_id ) {
	if ( 'ulj_status' === $column ) {
		$open     = ulj_is_open( $post_id );
		$featured = get_post_meta( $post_id, '_ulj_featured', true );
		printf(
			'<span style="display:inline-block;padding:2px 8px;border-radius:10px;font-weight:600;background:%s;color:%s">%s</span>%s',
			$open ? '#e3f0cc' : '#eee',
			$open ? '#3d5a12' : '#666',
			$open ? esc_html__( 'Open', 'unelife-job-board' ) : esc_html__( 'Closed', 'unelife-job-board' ),
			$featured ? ' <span title="' . esc_attr__( 'Featured', 'unelife-job-board' ) . '">★</span>' : ''
		);
	}
	if ( 'ulj_closes' === $column ) {
		$date = ulj_format_date( $post_id );
		echo $date ? esc_html( $date ) : '<span style="color:#888">' . esc_html__( 'No closing date', 'unelife-job-board' ) . '</span>';
	}
}, 10, 2 );

add_filter( 'manage_edit-ulj_job_sortable_columns', function ( $columns ) {
	$columns['ulj_closes'] = 'ulj_closes';
	return $columns;
} );

add_action( 'pre_get_posts', function ( $query ) {
	if ( is_admin() && $query->is_main_query() && 'ulj_closes' === $query->get( 'orderby' ) ) {
		$query->set( 'meta_key', '_ulj_closing_date' );
		$query->set( 'orderby', 'meta_value' );
	}
} );

/* ------------------------------------------------------------------ */
/* Settings page                                                       */
/* ------------------------------------------------------------------ */

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=ulj_job', __( 'Job board settings', 'unelife-job-board' ), __( 'Settings', 'unelife-job-board' ), 'manage_options', 'ulj-settings', 'ulj_render_settings_page' );
	add_submenu_page( 'edit.php?post_type=ulj_job', __( 'How to use the job board', 'unelife-job-board' ), __( 'How to use', 'unelife-job-board' ), 'edit_posts', 'ulj-help', 'ulj_render_help_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'ulj_settings', 'ulj_settings', array(
		'type'              => 'array',
		'sanitize_callback' => function ( $input ) {
			$input = (array) $input;
			return array(
				'jobs_page'     => isset( $input['jobs_page'] ) ? absint( $input['jobs_page'] ) : 0,
				'default_email' => isset( $input['default_email'] ) ? sanitize_email( $input['default_email'] ) : '',
				'footer_note'   => isset( $input['footer_note'] ) ? sanitize_textarea_field( $input['footer_note'] ) : '',
				'empty_message' => isset( $input['empty_message'] ) ? sanitize_text_field( $input['empty_message'] ) : '',
				'notify_email'  => isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '',
				'submit_code'   => isset( $input['submit_code'] ) ? trim( sanitize_text_field( $input['submit_code'] ) ) : '',
			);
		},
	) );
} );

function ulj_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = ulj_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Job board settings', 'unelife-job-board' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'ulj_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ulj_jobs_page"><?php esc_html_e( 'Job board page', 'unelife-job-board' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages( array(
							'name'              => 'ulj_settings[jobs_page]',
							'id'                => 'ulj_jobs_page',
							'selected'          => (int) $s['jobs_page'],
							'show_option_none'  => __( '— Select the page with [unelife_jobs] —', 'unelife-job-board' ),
							'option_none_value' => 0,
						) );
						?>
						<p class="description"><?php esc_html_e( 'Used for the "Back to all jobs" link on each job.', 'unelife-job-board' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ulj_default_email"><?php esc_html_e( 'Default application email', 'unelife-job-board' ); ?></label></th>
					<td>
						<input type="email" class="regular-text" id="ulj_default_email" name="ulj_settings[default_email]" value="<?php echo esc_attr( $s['default_email'] ); ?>">
						<p class="description"><?php esc_html_e( 'Used when a job has no apply link or email of its own.', 'unelife-job-board' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ulj_empty_message"><?php esc_html_e( 'Message when there are no jobs', 'unelife-job-board' ); ?></label></th>
					<td><input type="text" class="large-text" id="ulj_empty_message" name="ulj_settings[empty_message]" value="<?php echo esc_attr( $s['empty_message'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ulj_footer_note"><?php esc_html_e( 'Note under every job', 'unelife-job-board' ); ?></label></th>
					<td>
						<textarea class="large-text" rows="3" id="ulj_footer_note" name="ulj_settings[footer_note]"><?php echo esc_textarea( $s['footer_note'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown under the Apply button. Leave empty to hide it.', 'unelife-job-board' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Staff job submissions', 'unelife-job-board' ); ?></h2>
			<p><?php echo wp_kses_post( __( 'Put <code>[unelife_job_submit]</code> on a page so staff can send in a job by filling out the template or uploading a finished advert. Submitted jobs wait under <strong>Jobs → Pending</strong> until someone publishes them.', 'unelife-job-board' ) ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ulj_notify_email"><?php esc_html_e( 'Email new submissions to', 'unelife-job-board' ); ?></label></th>
					<td>
						<input type="email" class="regular-text" id="ulj_notify_email" name="ulj_settings[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Who should be told when a job is waiting for review. Leave empty to use the site admin email.', 'unelife-job-board' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ulj_submit_code"><?php esc_html_e( 'Staff passcode', 'unelife-job-board' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="ulj_submit_code" name="ulj_settings[submit_code]" value="<?php echo esc_attr( $s['submit_code'] ); ?>" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Staff who are logged in to this website can always submit. To let staff without a website login submit too, set a passcode and share it with them. Leave empty to allow logged-in staff only.', 'unelife-job-board' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

function ulj_render_help_page() {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'How to use the job board', 'unelife-job-board' ); ?></h1>
		<h2><?php esc_html_e( 'Set up (once)', 'unelife-job-board' ); ?></h2>
		<ol>
			<li><?php echo wp_kses_post( __( 'Create a page called <strong>Jobs</strong> (Pages → Add New).', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Add a <strong>Shortcode</strong> block containing <code>[unelife_jobs]</code> and publish.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Go to <strong>Jobs → Settings</strong>, choose that page, and add a default application email.', 'unelife-job-board' ) ); ?></li>
		</ol>
		<h2><?php esc_html_e( 'Post a job', 'unelife-job-board' ); ?></h2>
		<ol>
			<li><?php echo wp_kses_post( __( 'Go to <strong>Jobs → Add job</strong>. Type the job title and the role description.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'In the sidebar, tick the <strong>Area</strong> (e.g. The Bistro) and <strong>Job type</strong> (e.g. Casual).', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Fill in <strong>Job details</strong> under the editor: pay, hours, closing date, how to apply and who to contact.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Optional: write a one-or-two sentence <strong>Excerpt</strong>; it is shown on the job board card.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Click <strong>Publish</strong>. The job appears on the board straight away and disappears automatically after the closing date.', 'unelife-job-board' ) ); ?></li>
		</ol>
		<h2><?php esc_html_e( 'Let staff send in jobs', 'unelife-job-board' ); ?></h2>
		<ol>
			<li><?php echo wp_kses_post( __( 'Create a page (e.g. <strong>Submit a job</strong>), add a Shortcode block with <code>[unelife_job_submit]</code> and publish it.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Under <strong>Jobs → Settings</strong>, choose who gets an email for new submissions, and optionally set a staff passcode for staff without a website login.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Staff either <strong>fill out the template</strong> on the page or <strong>upload a finished job advert</strong> (PDF, Word or image). A Word version of the template is available to download from the page. Details in an uploaded PDF or Word advert are read and filled in automatically; use <strong>Read details from the job advert</strong> in a job\'s Job details box to do it again.', 'unelife-job-board' ) ); ?></li>
			<li><?php echo wp_kses_post( __( 'Each submission is saved as <strong>Pending</strong>. Open it from <strong>Jobs → All jobs → Pending</strong>, check it, then click <strong>Publish</strong>.', 'unelife-job-board' ) ); ?></li>
		</ol>
		<h2><?php esc_html_e( 'Shortcode options', 'unelife-job-board' ); ?></h2>
		<table class="widefat striped" style="max-width:860px">
			<thead><tr><th><?php esc_html_e( 'Example', 'unelife-job-board' ); ?></th><th><?php esc_html_e( 'What it does', 'unelife-job-board' ); ?></th></tr></thead>
			<tbody>
				<tr><td><code>[unelife_jobs]</code></td><td><?php esc_html_e( 'All open jobs, with search and filters.', 'unelife-job-board' ); ?></td></tr>
				<tr><td><code>[unelife_jobs area="the-bistro"]</code></td><td><?php esc_html_e( 'Only jobs in one area (use the area slug from Jobs → Areas). Separate several with commas.', 'unelife-job-board' ); ?></td></tr>
				<tr><td><code>[unelife_jobs type="casual"]</code></td><td><?php esc_html_e( 'Only one job type.', 'unelife-job-board' ); ?></td></tr>
				<tr><td><code>[unelife_jobs limit="3" filters="no"]</code></td><td><?php esc_html_e( 'The 3 newest jobs without the search bar, e.g. for a home page.', 'unelife-job-board' ); ?></td></tr>
				<tr><td><code>[unelife_jobs show_closed="yes"]</code></td><td><?php esc_html_e( 'Also list jobs whose closing date has passed (marked Closed).', 'unelife-job-board' ); ?></td></tr>
				<tr><td><code>[unelife_job_submit]</code></td><td><?php esc_html_e( 'The staff form for sending in a job (template or uploaded advert).', 'unelife-job-board' ); ?></td></tr>
			</tbody>
		</table>
	</div>
	<?php
}

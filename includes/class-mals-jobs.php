<?php
/**
 * Job lifecycle for Malvyn AI Lip Sync.
 *
 * Local job records live in a private custom post type (`mals_job`).
 * Submission goes through AJAX to the generation service; WP-Cron
 * polls pending jobs every two minutes. Completed clips are sideloaded
 * into the site's own Media Library; failed jobs record the automatic
 * full refund reported by the service.
 *
 * @package Malvyn_AI_Lip_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job submission, polling, import, and the admin Jobs list.
 */
class Mals_Jobs {

	const POST_TYPE = 'mals_job';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_jobs_menu' ), 11 );
		add_action( 'wp_ajax_mals_submit_job', array( __CLASS__, 'ajax_submit_job' ) );
		add_action( 'wp_ajax_mals_job_status', array( __CLASS__, 'ajax_job_status' ) );
		add_action( MALS_CRON_HOOK, array( __CLASS__, 'poll_pending_jobs' ) );
	}

	/**
	 * The private job post type. Not public, no rewrite, no own UI —
	 * the Jobs list under the plugin menu is rendered by this class.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Malvyn AI Lip Sync Jobs', 'malvyn-ai-lip-sync' ),
					'singular_name' => __( 'Malvyn AI Lip Sync Job', 'malvyn-ai-lip-sync' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Jobs submenu under the plugin's top-level menu.
	 */
	public static function register_jobs_menu() {
		add_submenu_page(
			'malvyn-ai-lip-sync',
			__( 'Malvyn AI Lip Sync Jobs', 'malvyn-ai-lip-sync' ),
			__( 'Jobs', 'malvyn-ai-lip-sync' ),
			'manage_options',
			'malvyn-ai-lip-sync-jobs',
			array( __CLASS__, 'render_jobs_page' )
		);
	}

	// -----------------------------------------------------------------
	// Submission (AJAX)
	// -----------------------------------------------------------------

	/**
	 * AJAX: validate + submit a lip sync job to the service, then store
	 * the local job record. A 402 from the service creates NO job; the
	 * balance and required amounts are returned to the UI instead.
	 */
	public static function ajax_submit_job() {
		if ( ! Mals_Admin::current_user_can_generate() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to lip sync.', 'malvyn-ai-lip-sync' ) ), 403 );
		}
		check_ajax_referer( 'mals_widget_nonce', 'nonce' );

		$source_url = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';
		$audio_url  = isset( $_POST['audio_url'] ) ? esc_url_raw( wp_unslash( $_POST['audio_url'] ) ) : '';
		if ( '' === $source_url || '' === $audio_url ) {
			wp_send_json_error( array( 'message' => __( 'Please provide both a source video URL and an audio URL.', 'malvyn-ai-lip-sync' ) ) );
		}

		$body = array(
			'service'    => 'lipsync',
			'source_url' => $source_url,
			'audio_url'  => $audio_url,
		);
		/* translators: %s: source video URL. */
		$title = sprintf( __( 'Lip Sync — %s', 'malvyn-ai-lip-sync' ), $source_url );

		$result = Mals_API::submit_job( $body );

		if ( is_wp_error( $result ) ) {
			if ( 'mals_insufficient_credits' === $result->get_error_code() ) {
				$data = $result->get_error_data();
				wp_send_json_error(
					array(
						'code'     => 'insufficient_credits',
						'message'  => $result->get_error_message(),
						'balance'  => is_array( $data ) && isset( $data['balance'] ) ? (int) $data['balance'] : 0,
						'required' => is_array( $data ) && isset( $data['required'] ) ? (int) $data['required'] : 0,
					)
				);
			}
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
				'post_title'  => wp_trim_words( $title, 12, '…' ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The job was accepted by the service but could not be recorded locally. Please check the Jobs list shortly.', 'malvyn-ai-lip-sync' ) ) );
		}

		update_post_meta( $post_id, '_mals_job_id', isset( $result['job_id'] ) ? sanitize_text_field( (string) $result['job_id'] ) : '' );
		update_post_meta( $post_id, '_mals_service', 'lipsync' );
		update_post_meta( $post_id, '_mals_source_url', $source_url );
		update_post_meta( $post_id, '_mals_audio_url', $audio_url );
		update_post_meta( $post_id, '_mals_credits_charged', isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0 );
		update_post_meta( $post_id, '_mals_credits_refunded', 0 );
		update_post_meta( $post_id, '_mals_status', isset( $result['status'] ) ? sanitize_key( (string) $result['status'] ) : 'queued' );
		update_post_meta( $post_id, '_mals_attachment_id', 0 );
		update_post_meta( $post_id, '_mals_import_attempts', 0 );
		update_post_meta( $post_id, '_mals_error', '' );

		// Fresh balance for the UI after a successful charge.
		delete_transient( Mals_Admin::ACCOUNT_TRANSIENT );

		wp_send_json_success(
			array(
				'local_id'        => $post_id,
				'job_id'          => isset( $result['job_id'] ) ? (string) $result['job_id'] : '',
				'status'          => isset( $result['status'] ) ? (string) $result['status'] : 'queued',
				'credits_charged' => isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0,
				'html'            => Mals_Widget::render_job_item( get_post( $post_id ) ),
			)
		);
	}

	/**
	 * AJAX: local status for a set of the current user's jobs. The
	 * front end polls this; the actual service polling happens in
	 * WP-Cron, so this endpoint only reads local records.
	 */
	public static function ajax_job_status() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in.', 'malvyn-ai-lip-sync' ) ), 401 );
		}
		check_ajax_referer( 'mals_widget_nonce', 'nonce' );

		$ids = array();
		if ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cast to int below.
			$ids = array_map( 'absint', wp_unslash( $_POST['ids'] ) );
		}
		$ids = array_slice( array_filter( $ids ), 0, 25 );

		$out = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				continue;
			}
			if ( (int) $post->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
				continue;
			}
			$out[] = self::job_payload( $post );
		}
		wp_send_json_success( array( 'jobs' => $out ) );
	}

	/**
	 * Normalized payload for one local job record (shared by AJAX
	 * responses and the widget renderer).
	 *
	 * @param WP_Post $post Job post.
	 * @return array
	 */
	public static function job_payload( $post ) {
		$attachment_id = (int) get_post_meta( $post->ID, '_mals_attachment_id', true );
		$media_url     = $attachment_id ? (string) wp_get_attachment_url( $attachment_id ) : '';
		return array(
			'local_id'         => $post->ID,
			'title'            => $post->post_title,
			'service'          => (string) get_post_meta( $post->ID, '_mals_service', true ),
			'status'           => (string) get_post_meta( $post->ID, '_mals_status', true ),
			'credits_charged'  => (int) get_post_meta( $post->ID, '_mals_credits_charged', true ),
			'credits_refunded' => (int) get_post_meta( $post->ID, '_mals_credits_refunded', true ),
			'attachment_id'    => $attachment_id,
			'media_url'        => $media_url,
			'error'            => (string) get_post_meta( $post->ID, '_mals_error', true ),
			'date'             => get_the_date( '', $post ),
		);
	}

	// -----------------------------------------------------------------
	// Cron polling + import
	// -----------------------------------------------------------------

	/**
	 * WP-Cron: poll every locally pending job once.
	 */
	public static function poll_pending_jobs() {
		if ( ! Mals_API::is_connected() ) {
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_mals_status',
						'value'   => array( 'queued', 'running', 'completed' ),
						'compare' => 'IN',
					),
				),
				'no_found_rows'  => true,
			)
		);
		foreach ( $query->posts as $post ) {
			try {
				self::poll_one_job( $post );
			} catch ( Throwable $e ) {
				// One job's failure must never abort the whole run:
				// log it and continue with the remaining jobs.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( 'Malvyn AI Lip Sync: poll failed for job %d: %s', $post->ID, $e->getMessage() ) );
			}
		}
		wp_reset_postdata();
	}

	/**
	 * Poll one job against the service and apply the result locally.
	 *
	 * @param WP_Post $post Job post.
	 */
	protected static function poll_one_job( $post ) {
		$job_id = (string) get_post_meta( $post->ID, '_mals_job_id', true );
		if ( '' === $job_id ) {
			update_post_meta( $post->ID, '_mals_status', 'failed' );
			update_post_meta( $post->ID, '_mals_error', __( 'Missing service job reference.', 'malvyn-ai-lip-sync' ) );
			return;
		}

		$local_status = (string) get_post_meta( $post->ID, '_mals_status', true );

		// Locally "completed" here means the clip is ready but the
		// Media Library import has not succeeded yet — retry the import
		// without asking the service again.
		if ( 'completed' === $local_status ) {
			$result_url = (string) get_post_meta( $post->ID, '_mals_result_url', true );
			if ( '' !== $result_url ) {
				self::import_result( $post, $result_url );
			}
			return;
		}

		$remote = Mals_API::get_job( $job_id );
		if ( is_wp_error( $remote ) ) {
			// Transient service problem: leave the job pending and let
			// the next cron run try again.
			return;
		}

		$status = isset( $remote['status'] ) ? sanitize_key( (string) $remote['status'] ) : $local_status;
		update_post_meta( $post->ID, '_mals_credits_charged', isset( $remote['credits_charged'] ) ? (int) $remote['credits_charged'] : (int) get_post_meta( $post->ID, '_mals_credits_charged', true ) );
		update_post_meta( $post->ID, '_mals_credits_refunded', isset( $remote['credits_refunded'] ) ? (int) $remote['credits_refunded'] : 0 );

		if ( 'failed' === $status ) {
			update_post_meta( $post->ID, '_mals_status', 'failed' );
			update_post_meta(
				$post->ID,
				'_mals_error',
				isset( $remote['error'] ) && $remote['error'] ? sanitize_text_field( (string) $remote['error'] ) : __( 'The lip sync failed.', 'malvyn-ai-lip-sync' )
			);
			delete_transient( Mals_Admin::ACCOUNT_TRANSIENT );
			return;
		}

		if ( 'completed' === $status ) {
			$result_url = isset( $remote['result_url'] ) && $remote['result_url'] ? esc_url_raw( (string) $remote['result_url'] ) : '';
			if ( '' === $result_url ) {
				update_post_meta( $post->ID, '_mals_status', 'failed' );
				update_post_meta( $post->ID, '_mals_error', __( 'The lip sync completed but no file was returned.', 'malvyn-ai-lip-sync' ) );
				return;
			}
			update_post_meta( $post->ID, '_mals_result_url', $result_url );
			self::import_result( $post, $result_url );
			return;
		}

		// queued / running — record progress and wait for the next run.
		update_post_meta( $post->ID, '_mals_status', $status );
	}

	/**
	 * Download a finished clip and sideload it into the Media Library.
	 * Bounded retries: after five failed attempts the job is marked
	 * import_failed so it stops consuming cron runs.
	 *
	 * @param WP_Post $post       Job post.
	 * @param string  $result_url Download URL from the service.
	 */
	protected static function import_result( $post, $result_url ) {
		$attempts = (int) get_post_meta( $post->ID, '_mals_import_attempts', true );
		if ( $attempts >= 5 ) {
			update_post_meta( $post->ID, '_mals_status', 'import_failed' );
			update_post_meta( $post->ID, '_mals_error', __( 'The finished clip could not be imported into the Media Library after several attempts.', 'malvyn-ai-lip-sync' ) );
			return;
		}
		update_post_meta( $post->ID, '_mals_import_attempts', $attempts + 1 );

		// wp_tempnam() and media_handle_sideload() live in wp-admin
		// includes, which WP-Cron never loads — require them up front,
		// before anything uses them. (Under wp-cron.php the download
		// below previously died on the undefined wp_tempnam() call.)
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$response = wp_remote_get(
			$result_url,
			array(
				'timeout'  => 120,
				'stream'   => true,
				'filename' => wp_tempnam( $result_url ),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: download error message from WordPress. */
			self::record_import_error( $post, sprintf( __( 'Download failed: %s', 'malvyn-ai-lip-sync' ), $response->get_error_message() ) );
			return; // Try again on the next cron run.
		}
		$tmp = isset( $response['filename'] ) ? $response['filename'] : '';
		if ( ! $tmp || ! file_exists( $tmp ) ) {
			self::record_import_error( $post, __( 'The downloaded clip could not be found on disk.', 'malvyn-ai-lip-sync' ) );
			return;
		}

		$ext  = pathinfo( wp_parse_url( $result_url, PHP_URL_PATH ), PATHINFO_EXTENSION );
		$ext  = $ext ? strtolower( $ext ) : 'mp4';
		$file = array(
			'name'     => sanitize_file_name( 'malvyn-ai-lip-sync-' . $post->ID . '.' . $ext ),
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file, $post->ID, $post->post_title );
		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp ) ) {
				// media_handle_sideload normally removes the temp file;
				// make sure we never leak one.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				unlink( $tmp );
			}
			/* translators: %s: import error message from WordPress. */
			self::record_import_error( $post, sprintf( __( 'Media Library import failed: %s', 'malvyn-ai-lip-sync' ), $attachment_id->get_error_message() ) );
			return; // Retry on the next cron run, up to the attempt cap.
		}

		update_post_meta( $post->ID, '_mals_attachment_id', (int) $attachment_id );
		update_post_meta( $post->ID, '_mals_status', 'imported' );
		update_post_meta( $post->ID, '_mals_error', '' );
	}

	/**
	 * Record why an import attempt failed — in the job record, so the
	 * failure is diagnosable from the Jobs list, and in the PHP error
	 * log. The job stays in its pending-import state; the attempt cap
	 * in import_result() still ends retries as import_failed.
	 *
	 * @param WP_Post $post    Job post.
	 * @param string  $message Failure reason.
	 */
	protected static function record_import_error( $post, $message ) {
		update_post_meta( $post->ID, '_mals_error', $message );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( 'Malvyn AI Lip Sync: import failed for job %d: %s', $post->ID, $message ) );
	}

	// -----------------------------------------------------------------
	// Admin Jobs list
	// -----------------------------------------------------------------

	/**
	 * Simple Jobs list under the plugin menu: status + refund state
	 * for every job on the site (administrators only).
	 */
	public static function render_jobs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-ai-lip-sync' ) );
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		?>
		<div class="wrap mals-jobs-page">
			<h1><?php esc_html_e( 'Malvyn AI Lip Sync — Jobs', 'malvyn-ai-lip-sync' ); ?></h1>
			<p><?php esc_html_e( 'Lip sync jobs submitted from this site. Failed jobs are refunded in full, automatically — the refund column shows what the service returned.', 'malvyn-ai-lip-sync' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job', 'malvyn-ai-lip-sync' ); ?></th>
						<th><?php esc_html_e( 'Status', 'malvyn-ai-lip-sync' ); ?></th>
						<th><?php esc_html_e( 'Charged', 'malvyn-ai-lip-sync' ); ?></th>
						<th><?php esc_html_e( 'Refunded', 'malvyn-ai-lip-sync' ); ?></th>
						<th><?php esc_html_e( 'Submitted by', 'malvyn-ai-lip-sync' ); ?></th>
						<th><?php esc_html_e( 'Date', 'malvyn-ai-lip-sync' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $query->have_posts() ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No jobs yet.', 'malvyn-ai-lip-sync' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $query->posts as $post ) :
					$payload = self::job_payload( $post );
					$author  = get_userdata( (int) $post->post_author );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $payload['title'] ); ?></strong>
							<?php if ( $payload['media_url'] ) : ?>
								<br /><a href="<?php echo esc_url( $payload['media_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View clip', 'malvyn-ai-lip-sync' ); ?></a>
							<?php endif; ?>
							<?php if ( $payload['error'] ) : ?>
								<br /><span class="mals-job-error"><?php echo esc_html( $payload['error'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $payload['status'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_charged'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_refunded'] ); ?></td>
						<td><?php echo esc_html( $author ? $author->display_name : '' ); ?></td>
						<td><?php echo esc_html( $payload['date'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		wp_reset_postdata();
	}
}

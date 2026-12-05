<?php
/**
 * Front-end lip sync widget for Malvyn AI Lip Sync.
 *
 * One renderer serves both the [malvyn_ai_lip_sync] shortcode and the
 * Gutenberg block. Layout: a left-hand column carries the plain-
 * English guidance (what makes a good source clip, the 60-second
 * cap, the exact cost rule); beside it sits the dual-source form —
 * each source (video, audio) can be uploaded, picked from the
 * Media Library, or given as a URL, and every route converges on
 * the same URL-based submit; below, the signed-in user's job list
 * with live status. All appearance choices come from the plugin's
 * design settings (accent colour, layout, button label).
 *
 * @package Malvyn_AI_Lip_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lip sync UI renderer.
 */
class Mals_Widget {

	/**
	 * Whether assets have been enqueued for this request already.
	 *
	 * @var bool
	 */
	protected static $assets_enqueued = false;

	/**
	 * Number of widgets rendered in this request (for unique ids).
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Register the shortcode and the block.
	 */
	public static function init() {
		add_shortcode( 'malvyn_ai_lip_sync', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the Gutenberg block from block.json, rendering on the
	 * server through the same code path as the shortcode.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			MALS_PLUGIN_DIR . 'block',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes (unused in v1).
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		return self::render();
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes (unused in v1).
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render();
	}

	/**
	 * Enqueue the widget's CSS/JS once per request.
	 */
	protected static function enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		wp_enqueue_style(
			'mals-widget',
			MALS_PLUGIN_URL . 'assets/css/widget.css',
			array(),
			MALS_VERSION
		);
		wp_enqueue_script(
			'mals-widget',
			MALS_PLUGIN_URL . 'assets/js/widget.js',
			array(),
			MALS_VERSION,
			true
		);
		// The media modal powers the form's upload / Media Library
		// pick buttons. Only users who may upload get the stack —
		// everyone else keeps the paste-a-URL route on its own.
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$account = Mals_API::is_connected() ? Mals_Admin::get_account_cached() : null;
		$rate    = 2;
		if ( is_array( $account ) && isset( $account['rates']['lipsync_per_10s'] ) ) {
			$rate = (int) $account['rates']['lipsync_per_10s'];
		}

		wp_localize_script(
			'mals-widget',
			'malsWidget',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'mals_widget_nonce' ),
				'lipsyncRate'  => $rate,
				'pollInterval' => 15000,
				'strings'      => array(
					'working'      => __( 'Working…', 'malvyn-ai-lip-sync' ),
					'submitting'   => __( 'Submitting…', 'malvyn-ai-lip-sync' ),
					'queued'       => __( 'Queued', 'malvyn-ai-lip-sync' ),
					'running'      => __( 'Syncing…', 'malvyn-ai-lip-sync' ),
					'completed'    => __( 'Importing…', 'malvyn-ai-lip-sync' ),
					'imported'     => __( 'Ready', 'malvyn-ai-lip-sync' ),
					'failed'       => __( 'Failed', 'malvyn-ai-lip-sync' ),
					'importFailed' => __( 'Import failed', 'malvyn-ai-lip-sync' ),
					/* translators: %d: number of credits refunded. */
					'refunded'     => __( 'Refunded in full: %d credits.', 'malvyn-ai-lip-sync' ),
					'needUrls'     => __( 'Please provide both a source video and an audio track.', 'malvyn-ai-lip-sync' ),
					'networkError' => __( 'Something went wrong. Please try again.', 'malvyn-ai-lip-sync' ),
					'pickVideoTitle'  => __( 'Choose a source video', 'malvyn-ai-lip-sync' ),
					'pickAudioTitle'  => __( 'Choose an audio track', 'malvyn-ai-lip-sync' ),
					'pickVideoButton' => __( 'Use this video', 'malvyn-ai-lip-sync' ),
					'pickAudioButton' => __( 'Use this audio', 'malvyn-ai-lip-sync' ),
				),
			)
		);
	}

	/**
	 * Render the lip sync widget.
	 *
	 * @return string HTML.
	 */
	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<div class="mals-widget mals-notice"><p>' . esc_html__( 'Please sign in to use Malvyn AI Lip Sync.', 'malvyn-ai-lip-sync' ) . '</p></div>';
		}
		if ( ! Mals_Admin::current_user_can_generate() ) {
			return '<div class="mals-widget mals-notice"><p>' . esc_html__( 'Your account does not have access to lip sync. Please ask a site administrator if you need access.', 'malvyn-ai-lip-sync' ) . '</p></div>';
		}
		if ( ! Mals_API::is_connected() ) {
			$message = current_user_can( 'manage_options' )
				? __( 'Malvyn AI Lip Sync is not connected yet. Add your API key in the plugin settings to start lip syncing.', 'malvyn-ai-lip-sync' )
				: __( 'Malvyn AI Lip Sync is not available right now. Please check back shortly.', 'malvyn-ai-lip-sync' );
			return '<div class="mals-widget mals-notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		self::enqueue_assets();
		self::$instance_count++;

		$options = Mals_Admin::get_options();
		$accent  = sanitize_hex_color( $options['accent_color'] );
		if ( ! $accent ) {
			$accent = Mals_Admin::default_options()['accent_color'];
		}

		ob_start();
		?>
		<div class="mals-widget mals-layout-<?php echo esc_attr( $options['layout'] ); ?>" style="--mals-accent: <?php echo esc_attr( $accent ); ?>;">
			<div class="mals-columns">
				<aside class="mals-guide" aria-label="<?php esc_attr_e( 'How lip sync works', 'malvyn-ai-lip-sync' ); ?>">
					<h3 class="mals-guide-heading"><?php esc_html_e( 'Record once, sell in every language', 'malvyn-ai-lip-sync' ); ?></h3>
					<p><?php esc_html_e( 'Give it a video of one person talking, plus the audio you want them to say — a new voice, or a whole new language. You get back the same video, lips matched to the new audio.', 'malvyn-ai-lip-sync' ); ?></p>
					<p><strong><?php esc_html_e( 'For the best result:', 'malvyn-ai-lip-sync' ); ?></strong></p>
					<ul class="mals-guide-list">
						<li><?php esc_html_e( 'The speaker\'s face is visible, looking at the camera', 'malvyn-ai-lip-sync' ); ?></li>
						<li><?php esc_html_e( 'Front-on, not in profile', 'malvyn-ai-lip-sync' ); ?></li>
						<li><?php esc_html_e( 'Steady, even light — no harsh shadows on the face', 'malvyn-ai-lip-sync' ); ?></li>
					</ul>
					<p><?php esc_html_e( 'Clips up to 60 seconds. Cost: 2 credits per 10 seconds of audio, measured exactly by the service — you see the exact charge when the job is accepted.', 'malvyn-ai-lip-sync' ); ?></p>
					<p><?php esc_html_e( 'If a job fails, its credits come back in full, automatically.', 'malvyn-ai-lip-sync' ); ?></p>
				</aside>

				<div class="mals-main">
					<form class="mals-form mals-form-lipsync" novalidate>
						<?php $can_upload = current_user_can( 'upload_files' ); ?>
						<label class="mals-field-label" for="<?php echo esc_attr( self::uid( 'source' ) ); ?>"><?php esc_html_e( 'Source video', 'malvyn-ai-lip-sync' ); ?></label>
						<div class="mals-field-row">
							<input type="url" class="mals-source-url" id="<?php echo esc_attr( self::uid( 'source' ) ); ?>" placeholder="https://…" />
							<?php if ( $can_upload ) : ?>
								<button type="button" class="mals-pick-button" data-mals-pick="video"><?php esc_html_e( 'Upload or pick', 'malvyn-ai-lip-sync' ); ?></button>
							<?php endif; ?>
						</div>
						<label class="mals-field-label" for="<?php echo esc_attr( self::uid( 'audio' ) ); ?>"><?php esc_html_e( 'Audio', 'malvyn-ai-lip-sync' ); ?></label>
						<div class="mals-field-row">
							<input type="url" class="mals-audio-url" id="<?php echo esc_attr( self::uid( 'audio' ) ); ?>" placeholder="https://…" />
							<?php if ( $can_upload ) : ?>
								<button type="button" class="mals-pick-button" data-mals-pick="audio"><?php esc_html_e( 'Upload or pick', 'malvyn-ai-lip-sync' ); ?></button>
							<?php endif; ?>
						</div>
						<?php if ( $can_upload ) : ?>
							<p class="mals-form-note"><?php esc_html_e( 'Upload a file, pick one from your Media Library, or paste a URL — whichever suits you.', 'malvyn-ai-lip-sync' ); ?></p>
						<?php endif; ?>
						<p class="mals-form-note"><?php esc_html_e( 'The audio sets the length: up to 60 seconds, charged at 2 credits per 10 seconds (a full 60-second clip costs 12 credits).', 'malvyn-ai-lip-sync' ); ?></p>
						<button type="submit" class="mals-submit"><?php echo esc_html( $options['button_label'] ); ?></button>
					</form>

					<div class="mals-message" role="status" aria-live="polite"></div>

					<div class="mals-jobs">
						<h3 class="mals-jobs-heading"><?php esc_html_e( 'Your lip syncs', 'malvyn-ai-lip-sync' ); ?></h3>
						<ul class="mals-job-list">
							<?php
							$jobs = self::current_user_jobs();
							if ( ! $jobs ) {
								echo '<li class="mals-job-empty">' . esc_html__( 'Nothing yet — your finished clips will appear here and in your Media Library.', 'malvyn-ai-lip-sync' ) . '</li>';
							}
							foreach ( $jobs as $job ) {
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_job_item escapes all dynamic values.
								echo self::render_job_item( $job );
							}
							?>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Unique-ish element id suffix per widget instance, so multiple
	 * widgets on one page keep their labels valid.
	 *
	 * @param string $part Element name.
	 * @return string
	 */
	protected static function uid( $part ) {
		return 'mals-' . $part . '-' . max( 1, self::$instance_count );
	}

	/**
	 * The current user's most recent jobs.
	 *
	 * @param int $limit Max jobs to return.
	 * @return WP_Post[]
	 */
	public static function current_user_jobs( $limit = 10 ) {
		$query = new WP_Query(
			array(
				'post_type'      => Mals_Jobs::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => get_current_user_id(),
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		return $query->posts;
	}

	/**
	 * Render one job list item. Used by the widget, and returned by the
	 * submit AJAX handler so the new job appears without a page reload.
	 *
	 * @param WP_Post $post Job post.
	 * @return string HTML.
	 */
	public static function render_job_item( $post ) {
		$payload = Mals_Jobs::job_payload( $post );
		$status  = $payload['status'];
		$labels  = array(
			'queued'        => __( 'Queued', 'malvyn-ai-lip-sync' ),
			'running'       => __( 'Syncing…', 'malvyn-ai-lip-sync' ),
			'completed'     => __( 'Importing…', 'malvyn-ai-lip-sync' ),
			'imported'      => __( 'Ready', 'malvyn-ai-lip-sync' ),
			'failed'        => __( 'Failed', 'malvyn-ai-lip-sync' ),
			'import_failed' => __( 'Import failed', 'malvyn-ai-lip-sync' ),
		);
		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;

		ob_start();
		?>
		<li class="mals-job mals-job-<?php echo esc_attr( $status ); ?>" data-local-id="<?php echo esc_attr( (string) $payload['local_id'] ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
			<div class="mals-job-head">
				<span class="mals-job-title"><?php echo esc_html( $payload['title'] ); ?></span>
				<span class="mals-job-status"><?php echo esc_html( $label ); ?></span>
			</div>
			<div class="mals-job-meta">
				<?php esc_html_e( 'Lip Sync', 'malvyn-ai-lip-sync' ); ?>
				· <?php echo esc_html( $payload['date'] ); ?>
				<?php if ( $payload['credits_charged'] ) : ?>
					· <?php
					printf(
						/* translators: %d: credits charged. */
						esc_html__( '%d credit(s)', 'malvyn-ai-lip-sync' ),
						(int) $payload['credits_charged']
					);
					?>
				<?php endif; ?>
			</div>
			<?php if ( 'failed' === $status ) : ?>
				<p class="mals-job-refund">
					<?php
					printf(
						/* translators: %d: credits refunded. */
						esc_html__( 'This lip sync failed and was refunded in full: %d credit(s) back on your account.', 'malvyn-ai-lip-sync' ),
						(int) $payload['credits_refunded']
					);
					?>
				</p>
				<?php if ( $payload['error'] ) : ?>
					<p class="mals-job-error"><?php echo esc_html( $payload['error'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( 'imported' === $status && $payload['media_url'] ) : ?>
				<video class="mals-job-video" controls preload="metadata" src="<?php echo esc_url( $payload['media_url'] ); ?>"></video>
			<?php endif; ?>
		</li>
		<?php
		return ob_get_clean();
	}
}

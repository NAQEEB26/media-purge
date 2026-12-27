<?php
/**
 * REST API endpoints.
 *
 * @package WP_Media_Purge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPMP_REST_API
 */
class WPMP_REST_API {

	/**
	 * Initialize REST API.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/scan/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_scan_status' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/scan/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_scan' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/scan/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cancel_scan' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/(?P<status>unused|used)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_unused_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 30,
						'sanitize_callback' => 'absint',
					),
					'type'     => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/storage/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_storage_stats' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/storage/largest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_largest_files' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'limit' => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/settings',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_settings' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/trashed',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_trashed_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/trash',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'trash_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'ids' => array(
						'required'          => true,
						'type'              => 'array',
						'items'             => array( 'type' => 'integer' ),
						'sanitize_callback' => array( $this, 'sanitize_id_array' ),
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'ids' => array(
						'required'          => true,
						'type'              => 'array',
						'items'             => array( 'type' => 'integer' ),
						'sanitize_callback' => array( $this, 'sanitize_id_array' ),
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/whitelist',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'whitelist_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'ids' => array(
						'required'          => true,
						'type'              => 'array',
						'items'             => array( 'type' => 'integer' ),
						'sanitize_callback' => array( $this, 'sanitize_id_array' ),
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/duplicates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_duplicates' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/media/delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'delete_media' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'ids' => array(
						'required'          => true,
						'type'              => 'array',
						'items'             => array( 'type' => 'integer' ),
						'sanitize_callback' => array( $this, 'sanitize_id_array' ),
					),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'update_settings' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'recent_upload_days'   => array( 'sanitize_callback' => 'absint' ),
					'trash_retention_days' => array( 'sanitize_callback' => 'absint' ),
					'batch_size'           => array( 'sanitize_callback' => 'absint' ),
					'scan_woocommerce'     => array( 'type' => 'boolean' ),
					'skip_recent'          => array( 'type' => 'boolean' ),
					'exclude_file_types'   => array( 'type' => 'array' ),
				),
			)
		);

		register_rest_route(
			WPMP_REST_NAMESPACE,
			'/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_health' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * Sanitize array of IDs.
	 *
	 * @param array $ids Raw IDs.
	 * @return int[]
	 */
	public function sanitize_id_array( $ids ) {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Enrich raw used_in JSON with post titles and edit links.
	 *
	 * @param string|null $used_in_json Raw JSON from DB.
	 * @return array
	 */
	private function enrich_used_in( $used_in_json ) {
		if ( empty( $used_in_json ) ) {
			return array();
		}

		$locations = json_decode( $used_in_json, true );
		if ( ! is_array( $locations ) ) {
			return array();
		}

		$enriched = array();
		foreach ( $locations as $loc ) {
			if ( ! is_array( $loc ) ) {
				continue;
			}
			// Add post title and edit URL when we have a post_id.
			if ( ! empty( $loc['post_id'] ) ) {
				$post_id = (int) $loc['post_id'];
				if ( empty( $loc['post_title'] ) ) {
					$loc['post_title'] = get_the_title( $post_id );
				}
				$loc['edit_url'] = esc_url_raw( get_edit_post_link( $post_id, 'raw' ) );
				$loc['post_url'] = esc_url_raw( (string) get_permalink( $post_id ) );
			}
			$enriched[] = $loc;
		}

		return $enriched;
	}

	/**
	 * Check admin permission.
	 *
	 * @return bool
	 */
	public function check_admin_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Get scan status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_scan_status( $request ) {
		$this->release_orphaned_scan_lock();

		$last_run = get_option( 'wpmp_scan_last_run', null );
		$running  = get_transient( 'wpmp_scan_running' );
		$spawned  = (int) get_transient( 'wpmp_scan_spawned' );

		// A background scan that has not picked up its token within a minute is not
		// going to start (the loopback request was blocked or failed). Release the
		// lock so the UI does not sit at 0% until the transient expires.
		if ( $running && $spawned && ( time() - $spawned ) > MINUTE_IN_SECONDS ) {
			delete_transient( 'wpmp_scan_running' );
			delete_transient( 'wpmp_scan_progress' );
			delete_transient( 'wpmp_scan_token' );
			delete_transient( 'wpmp_scan_spawned' );

			return new WP_REST_Response(
				array(
					'running'  => false,
					'last_run' => $last_run,
					'coverage' => $this->get_scan_coverage(),
					'progress' => 0,
					'phase'    => '',
					'error'    => __( 'The background scan could not start. Your server may be blocking requests to itself (loopback requests). Please check Tools > Site Health or ask your host.', 'media-purge' ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'running'  => (bool) $running,
				'last_run' => $last_run,
				'coverage' => $this->get_scan_coverage(),
				'progress' => $running ? (int) get_transient( 'wpmp_scan_progress' ) : 100,
				'phase'    => $running ? (string) get_transient( 'wpmp_scan_phase' ) : 'done',
			),
			200
		);
	}

	/**
	 * Current scanner configuration, not a guarantee of complete detection.
	 * This uses the same builder detector and WooCommerce setting as the scan.
	 *
	 * @return array
	 */
	private function get_scan_coverage() {
		require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-pagebuilder-scanner.php';

		$builder_names = array(
			'elementor' => 'Elementor',
			'divi'      => 'Divi',
			'wpbakery'  => 'WPBakery',
			'beaver'    => 'Beaver Builder',
		);
		$builders = array();
		foreach ( WPMP_PageBuilder_Scanner::detect_active_builders() as $builder ) {
			if ( isset( $builder_names[ $builder ] ) ) {
				$builders[] = $builder_names[ $builder ];
			}
		}

		return array(
			'builders'             => $builders,
			'woocommerce_active'    => class_exists( 'WooCommerce' ),
			'woocommerce_galleries' => (bool) WPMP_Settings::get( 'scan_woocommerce', true ),
			'skip_recent'          => (bool) WPMP_Settings::get( 'skip_recent', true ),
			'recent_upload_days'    => (int) WPMP_Settings::get( 'recent_upload_days', 30 ),
			'excluded_file_types'   => array_values( array_map( 'strval', (array) WPMP_Settings::get( 'exclude_file_types', array() ) ) ),
		);
	}

	/**
	 * Start scan.
	 * Spawns async for large sites (300+ attachments) to avoid timeouts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function start_scan( $request ) {
		$this->release_orphaned_scan_lock();

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'A scan is already running.', 'media-purge' ),
				),
				400
			);
		}

		global $wpdb;
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
				'attachment'
			)
		);

		if ( $total > 300 ) {
			$token = wp_generate_password( 32, false );
			set_transient( 'wpmp_scan_token', $token, 120 );
			set_transient( 'wpmp_scan_spawned', time(), 120 );
			set_transient( 'wpmp_scan_running', true, 3600 );
			set_transient( 'wpmp_scan_progress', 0, 3600 );
			delete_transient( 'wpmp_scan_phase' );

			$url = add_query_arg(
				array(
					'action' => 'wpmp_run_scan',
					'token'  => $token,
				),
				admin_url( 'admin-ajax.php' )
			);

			wp_remote_post(
				$url,
				array(
					'timeout'   => 0.01,
					'blocking'  => false,
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ),
				)
			);

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Scan started in background (large library).', 'media-purge' ),
				),
				200
			);
		}

		do_action( 'wpmp_start_scan' );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Scan started.', 'media-purge' ),
			),
			200
		);
	}

	/**
	 * Release a scan lock that no scan owns.
	 *
	 * A scan that is really running always has a phase set, and a background scan
	 * that is still waiting to start has the spawned marker. A lock with neither
	 * was left behind by a background request that never ran, for example one
	 * started by version 1.4.7 or earlier, which did not set the spawned marker.
	 * Without this the scan button stays blocked until the lock expires an hour later.
	 */
	private function release_orphaned_scan_lock() {
		if ( ! get_transient( 'wpmp_scan_running' ) || get_transient( 'wpmp_scan_spawned' ) ) {
			return;
		}

		if ( '' !== (string) get_transient( 'wpmp_scan_phase' ) ) {
			return;
		}

		delete_transient( 'wpmp_scan_running' );
		delete_transient( 'wpmp_scan_progress' );
		delete_transient( 'wpmp_scan_token' );
	}

	/**
	 * Force-cancel a running scan by removing the lock transient.
	 * Useful when a scan crashes mid-way and the UI is stuck in "Scanning…" state.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function cancel_scan( $request ) {
		delete_transient( 'wpmp_scan_running' );
		delete_transient( 'wpmp_scan_progress' );
		delete_transient( 'wpmp_scan_token' );
		delete_transient( 'wpmp_scan_spawned' );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Scan cancelled.', 'media-purge' ),
			),
			200
		);
	}

	/**
	 * Get unused media.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_unused_media( $request ) {
		global $wpdb;

		// Clamp page to minimum 1 to prevent negative OFFSET.
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( 100, max( 1, $request->get_param( 'per_page' ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$type     = sanitize_key( $request->get_param( 'type' ) );
		$table    = $wpdb->prefix . 'wpmp_scan_results';

		// Build a fully parameterised query using wpdb::prepare().
		// All LIKE patterns come from a hardcoded allowlist — never from user input.
		$status    = 'used' === $request->get_param( 'status' ) ? 'used' : 'unused';
		$where_sql = 'WHERE status = %s';
		$args      = array( $status );

		if ( $type ) {
			if ( 'image' === $type ) {
				$where_sql .= ' AND mime_type LIKE %s';
				$args[]     = 'image/%';
			} elseif ( 'video' === $type ) {
				$where_sql .= ' AND mime_type LIKE %s';
				$args[]     = 'video/%';
			} elseif ( 'document' === $type ) {
				$where_sql .= ' AND (
					mime_type LIKE %s OR
					mime_type LIKE %s OR
					mime_type LIKE %s OR
					mime_type LIKE %s OR
					mime_type LIKE %s
				)';
				$args[]     = 'application/pdf';
				$args[]     = 'application/msword';
				$args[]     = 'text/plain';
				$args[]     = 'application/vnd.ms-excel';
				$args[]     = 'application/vnd.openxmlformats-officedocument%';
			} elseif ( 'other' === $type ) {
				$where_sql .= ' AND mime_type NOT LIKE %s AND mime_type NOT LIKE %s AND mime_type NOT LIKE %s';
				$args[]     = 'image/%';
				$args[]     = 'video/%';
				$args[]     = 'application/pdf';
			}
		}

		// Build COUNT query.
		if ( $args ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} {$where_sql}", $args ) );
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where_sql}" );
		}

		// Build results query — LIMIT and OFFSET are safe integers, never user strings.
		$args[]  = $per_page;
		$args[]  = $offset;
		$results = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} {$where_sql} ORDER BY file_size DESC, attachment_id DESC LIMIT %d OFFSET %d", $args ),
			ARRAY_A
		);

		foreach ( $results as &$row ) {
			$att_id                = (int) $row['attachment_id'];
			$row['thumbnail_url']  = wp_get_attachment_image_url( $att_id, 'thumbnail' );
			$row['attachment_url'] = wp_get_attachment_url( $att_id );
			$row['preview_url']    = wp_get_original_image_url( $att_id ) ?: $row['attachment_url'];
			$row['filename']       = basename( $row['file_path'] );

			// Decode and enrich "Used In" data with post titles/edit links.
			$row['used_in_data'] = $this->enrich_used_in( $row['used_in'] );
			unset( $row['used_in'] ); // Don't expose raw JSON.
		}

		return new WP_REST_Response(
			array(
				'items'       => $results,
				'total'       => $total,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
			),
			200
		);
	}

	/**
	 * Get trashed media (for recovery).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_trashed_media( $request ) {
		global $wpdb;

		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( 100, max( 1, $request->get_param( 'per_page' ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = $wpdb->prefix . 'wpmp_scan_results';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.attachment_id WHERE r.status = %s AND p.post_type = 'attachment' AND p.post_status = 'trash'",
				'trashed'
			)
		);

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.* FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.attachment_id WHERE r.status = 'trashed' AND p.post_type = 'attachment' AND p.post_status = 'trash' ORDER BY r.trashed_date DESC, r.attachment_id DESC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		foreach ( $results as &$row ) {
			$att_id                = (int) $row['attachment_id'];
			$row['thumbnail_url']  = wp_get_attachment_image_url( $att_id, 'thumbnail' );
			$row['attachment_url'] = wp_get_attachment_url( $att_id );
			$row['preview_url']    = wp_get_original_image_url( $att_id ) ?: $row['attachment_url'];
			$row['filename']       = basename( $row['file_path'] );
			$row['used_in_data']   = $this->enrich_used_in( $row['used_in'] );
			unset( $row['used_in'] );
		}

		return new WP_REST_Response(
			array(
				'items'       => $results,
				'total'       => $total,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
			),
			200
		);
	}

	/**
	 * Move media to trash.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function trash_media( $request ) {
		global $wpdb;

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return new WP_Error( 'wpmp_scan_running', __( 'Wait for the scan to finish before changing media.', 'media-purge' ), array( 'status' => 409 ) );
		}

		// WordPress would delete the post immediately instead of trashing it.
		if ( ! EMPTY_TRASH_DAYS ) {
			return new WP_Error( 'wpmp_trash_disabled', __( 'WordPress trash is disabled. Enable trash before cleaning media so files remain recoverable.', 'media-purge' ), array( 'status' => 409 ) );
		}

		$params = $request->get_json_params();
		$ids    = ! empty( $params['ids'] ) ? $this->sanitize_id_array( $params['ids'] ) : $this->sanitize_id_array( (array) $request->get_param( 'ids' ) );
		$table  = $wpdb->prefix . 'wpmp_scan_results';

		if ( empty( $ids ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'No files selected.', 'media-purge' ),
				),
				400
			);
		}

		$trashed_ids = array();
		$potential   = 0;

		foreach ( $ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( ! $attachment_id ) {
				continue;
			}

			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE attachment_id = %d AND status = 'unused'",
					$attachment_id
				),
				ARRAY_A
			);

			$post = get_post( $attachment_id );
			if ( ! $row || ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'delete_post', $attachment_id ) ) {
				continue;
			}

			// Protect against older duplicate rows or a keep action after the scan.
			$protected = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE attachment_id = %d AND status IN ('whitelisted','used','trashed') LIMIT 1", $attachment_id ) );
			if ( $protected || WPMP_Scanner::shares_attached_path( $attachment_id ) ) {
				continue;
			}

			$trash_result = wp_trash_post( $attachment_id );
			if ( ! $trash_result || is_wp_error( $trash_result ) || 'trash' !== get_post_status( $attachment_id ) ) {
				continue;
			}

			$trashed_ids[] = $attachment_id;
			$potential    += (int) $row['file_size'];

			$wpdb->update(
				$table,
				array(
					'status'       => 'trashed',
					'trashed_date' => current_time( 'mysql' ),
				),
				array( 'attachment_id' => $attachment_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}

		$trashed = count( $trashed_ids );
		if ( $trashed >= 1 ) {
			/**
			 * Fires after at least one attachment was moved to trash without an error.
			 *
			 * Restores and permanent deletes do not fire this hook.
			 *
			 * @param int $succeeded Number of attachments trashed successfully.
			 */
			do_action( 'wpmp_cleanup_succeeded', $trashed );
		}

		return new WP_REST_Response(
			array(
				'success'          => $trashed > 0,
				'trashed'          => $trashed,
				'trashed_ids'      => $trashed_ids,
				'skipped'          => count( $ids ) - $trashed,
				'saved'            => 0,
				'potential_savings' => $potential,
				'message'          => $trashed > 0
					? sprintf(
						/* translators: 1: number of files, 2: potential size to reclaim */
						__( '%1$d file(s) moved to trash. %2$s may be reclaimed after permanent deletion.', 'media-purge' ),
						$trashed,
						size_format( $potential )
					)
					: __( 'No files were moved to trash. Review the current scan results and try again.', 'media-purge' ),
			),
			$trashed > 0 ? 200 : 409
		);
	}

	/**
	 * Restore trashed media.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function restore_media( $request ) {
		global $wpdb;

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return new WP_Error( 'wpmp_scan_running', __( 'Wait for the scan to finish before changing media.', 'media-purge' ), array( 'status' => 409 ) );
		}

		$params = $request->get_json_params();
		$ids    = ! empty( $params['ids'] ) ? $this->sanitize_id_array( $params['ids'] ) : $this->sanitize_id_array( (array) $request->get_param( 'ids' ) );
		$table  = $wpdb->prefix . 'wpmp_scan_results';

		if ( empty( $ids ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'No files selected.', 'media-purge' ),
				),
				400
			);
		}

		$restored = 0;

		foreach ( $ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( ! $attachment_id ) {
				continue;
			}

			$post = get_post( $attachment_id );
			$tracked = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE attachment_id = %d AND status = 'trashed' LIMIT 1", $attachment_id ) );
			if ( ! $tracked || ! $post || 'attachment' !== $post->post_type || 'trash' !== $post->post_status || ! current_user_can( 'delete_post', $attachment_id ) ) {
				continue;
			}

			$result = wp_untrash_post( $attachment_id );
			$restored_post = get_post( $attachment_id );
			if ( ! $result || is_wp_error( $result ) || ! $restored_post || 'trash' === $restored_post->post_status ) {
				continue;
			}

			++$restored;
			// A restored attachment needs a new scan before it is a candidate again.
			$wpdb->delete( $table, array( 'attachment_id' => $attachment_id, 'status' => 'trashed' ), array( '%d', '%s' ) );
		}

		return new WP_REST_Response(
			array(
				'success'  => $restored > 0,
				'restored' => $restored,
				'skipped'  => count( $ids ) - $restored,
				'message'  => $restored > 0
					? sprintf(
						/* translators: %d: number of files */
						__( '%d file(s) restored. Rescan before cleaning again.', 'media-purge' ),
						$restored
					)
					: __( 'No files were restored. They may no longer be in trash, or restoration was blocked.', 'media-purge' ),
			),
			$restored > 0 ? 200 : 409
		);
	}

	/**
	 * Permanently delete trashed media.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function delete_media( $request ) {
		global $wpdb;

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return new WP_Error( 'wpmp_scan_running', __( 'Wait for the scan to finish before changing media.', 'media-purge' ), array( 'status' => 409 ) );
		}

		$params = $request->get_json_params();
		$ids    = ! empty( $params['ids'] ) ? $this->sanitize_id_array( $params['ids'] ) : $this->sanitize_id_array( (array) $request->get_param( 'ids' ) );
		$table  = $wpdb->prefix . 'wpmp_scan_results';

		if ( empty( $ids ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'No files selected.', 'media-purge' ),
				),
				400
			);
		}

		$deleted = 0;
		$freed   = 0;

		foreach ( $ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( ! $attachment_id ) {
				continue;
			}

			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT file_size FROM {$table} WHERE attachment_id = %d AND status = 'trashed'",
					$attachment_id
				),
				ARRAY_A
			);

			$post = get_post( $attachment_id );
			if ( ! $row || ! $post || 'attachment' !== $post->post_type || 'trash' !== $post->post_status || ! current_user_can( 'delete_post', $attachment_id ) ) {
				continue;
			}

			if ( WPMP_Scanner::shares_attached_path( $attachment_id ) ) {
				continue;
			}

			$file = get_attached_file( $attachment_id );
			$size = $file && is_file( $file ) ? (int) filesize( $file ) : 0;
			$result = wp_delete_attachment( $attachment_id, true );
			if ( ! $result || is_wp_error( $result ) || get_post( $attachment_id ) ) {
				continue;
			}
			clearstatcache( true, (string) $file );
			if ( $size > 0 && ! is_file( $file ) ) {
				$freed += $size;
			}
			++$deleted;

			$wpdb->delete( $table, array( 'attachment_id' => $attachment_id ), array( '%d' ) );
		}

		return new WP_REST_Response(
			array(
				'success' => $deleted > 0,
				'deleted' => $deleted,
				'skipped' => count( $ids ) - $deleted,
				'freed'   => $freed,
				'message' => $deleted > 0
					? sprintf(
						/* translators: %d: number of attachments */
						__( '%d attachment(s) permanently deleted.', 'media-purge' ),
						$deleted
					)
					: __( 'No attachments were permanently deleted. Check their current trash status.', 'media-purge' ),
			),
			$deleted > 0 ? 200 : 409
		);
	}

	/**
	 * Whitelist media (exclude from future scans).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function whitelist_media( $request ) {
		global $wpdb;

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return new WP_Error( 'wpmp_scan_running', __( 'Wait for the scan to finish before changing media.', 'media-purge' ), array( 'status' => 409 ) );
		}

		$params = $request->get_json_params();
		$ids    = ! empty( $params['ids'] ) ? $this->sanitize_id_array( $params['ids'] ) : $this->sanitize_id_array( (array) $request->get_param( 'ids' ) );
		$table  = $wpdb->prefix . 'wpmp_scan_results';

		if ( empty( $ids ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'No files selected.', 'media-purge' ),
				),
				400
			);
		}

		$whitelisted = 0;

		foreach ( $ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( ! $attachment_id ) {
				continue;
			}

			$post = get_post( $attachment_id );
			if ( ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE attachment_id = %d LIMIT 1", $attachment_id ) );
			if ( $existing ) {
				$updated = $wpdb->update(
					$table,
					array( 'status' => 'whitelisted', 'trashed_date' => null ),
					array( 'attachment_id' => $attachment_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				if ( false !== $updated ) {
					++$whitelisted;
				}
			} else {
				$inserted = $wpdb->insert(
					$table,
					array(
						'attachment_id' => $attachment_id,
						'file_path'     => get_attached_file( $attachment_id ),
						'file_size'     => 0,
						'status'        => 'whitelisted',
					),
					array( '%d', '%s', '%d', '%s' )
				);
				if ( false !== $inserted ) {
					++$whitelisted;
				}
			}
		}

		return new WP_REST_Response(
			array(
				'success'     => $whitelisted > 0,
				'whitelisted' => $whitelisted,
				'skipped'     => count( $ids ) - $whitelisted,
				'message'     => sprintf(
				 /* translators: %d: number of files */
					__( '%d file(s) whitelisted.', 'media-purge' ),
					$whitelisted
				),
			),
			$whitelisted > 0 ? 200 : 409
		);
	}

	/**
	 * Get storage statistics with type breakdown.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_storage_stats( $request ) {
		global $wpdb;

		$table = $wpdb->prefix . 'wpmp_scan_results';

		$total_size     = (int) $wpdb->get_var( "SELECT COALESCE(SUM(file_size), 0) FROM {$table}" );
		$recorded_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		// The current Media Library and scan result population are different: scan
		// results omit excluded types and unavailable originals, but may retain trash.
		$library_count  = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != %s", 'attachment', 'trash' )
		);
		$total_count   = $recorded_count;
		$unused_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'unused'" );
		$unused_size   = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(file_size), 0) FROM {$table} WHERE status = %s", 'unused' )
		);

		// Preserve the legacy total_count response for existing API consumers.
		if ( 0 === $total_count ) {
			$total_count = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'attachment' )
			);
		}

		// Recorded file sizes remain on disk while attachments are in recoverable trash.
		// Keep the same population in totals and the type breakdown.
		$type_rows = $wpdb->get_results(
			"SELECT
				CASE
					WHEN mime_type LIKE 'image/%' THEN 'image'
					WHEN mime_type LIKE 'video/%' THEN 'video'
					WHEN mime_type LIKE 'audio/%' THEN 'audio'
					WHEN mime_type IN ('application/pdf','application/msword','text/plain','application/vnd.ms-excel') OR mime_type LIKE 'application/vnd.openxmlformats%' THEN 'document'
					ELSE 'other'
				END AS type_group,
				COUNT(*) AS cnt,
				COALESCE(SUM(file_size), 0) AS total_size
			 FROM {$table}
			 GROUP BY type_group",
			ARRAY_A
		);

		$by_type = array();
		foreach ( (array) $type_rows as $row ) {
			$by_type[ $row['type_group'] ] = array(
				'count' => (int) $row['cnt'],
				'size'  => (int) $row['total_size'],
			);
		}

		return new WP_REST_Response(
			array(
				'total_size'     => $total_size,
				'total_count'    => $total_count,
				'library_count'  => $library_count,
				'recorded_count' => $recorded_count,
				'unused_count'   => $unused_count,
				'unused_size'    => $unused_size,
				'by_type'        => $by_type,
				'last_scan'      => get_option( 'wpmp_scan_last_run', null ),
			),
			200
		);
	}

	/**
	 * Get top N largest files.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_largest_files( $request ) {
		global $wpdb;

		$limit = min( 50, max( 5, (int) $request->get_param( 'limit' ) ) );
		$table = $wpdb->prefix . 'wpmp_scan_results';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT attachment_id, file_path, file_size, mime_type, status
				FROM {$table}
				WHERE status IN ('used','unused')
				ORDER BY file_size DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$att_id                = (int) $row['attachment_id'];
			$row['thumbnail_url']  = wp_get_attachment_image_url( $att_id, 'thumbnail' );
			$row['attachment_url'] = wp_get_attachment_url( $att_id );
			$row['preview_url']    = wp_get_original_image_url( $att_id ) ?: $row['attachment_url'];
			$row['filename']       = basename( $row['file_path'] );
		}

		return new WP_REST_Response( array( 'items' => $rows ), 200 );
	}

	/**
	 * Get settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_settings( $request ) {
		return new WP_REST_Response( WPMP_Settings::get_all(), 200 );
	}

	/**
	 * Update settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( $request ) {
		$json_params = $request->get_json_params();
		$params      = ! empty( $json_params ) ? $json_params : $request->get_params();
		$allowed     = array( 'recent_upload_days', 'trash_retention_days', 'batch_size', 'scan_woocommerce', 'skip_recent', 'exclude_file_types', 'wizard_seen' );
		$update      = array();

		foreach ( $allowed as $key ) {
			if ( ! isset( $params[ $key ] ) ) {
				continue;
			}
			if ( 'recent_upload_days' === $key ) {
				$update[ $key ] = min( 90, max( 0, absint( $params[ $key ] ) ) );
			} elseif ( 'trash_retention_days' === $key ) {
				$update[ $key ] = 0 === (int) $params[ $key ] ? 0 : min( 364, max( 7, absint( $params[ $key ] ) ) );
			} elseif ( 'batch_size' === $key ) {
				$update[ $key ] = min( 500, max( 50, absint( $params[ $key ] ) ) );
			} elseif ( 'scan_woocommerce' === $key || 'skip_recent' === $key || 'wizard_seen' === $key ) {
				$update[ $key ] = (bool) $params[ $key ];
			} elseif ( 'exclude_file_types' === $key && is_array( $params[ $key ] ) ) {
				$update[ $key ] = array_values( array_map( 'sanitize_key', $params[ $key ] ) );
			}
		}

		if ( ! empty( $update ) ) {
			WPMP_Settings::update( $update );
		}

		return new WP_REST_Response( WPMP_Settings::get_all(), 200 );
	}

	/**
	 * Get duplicate files (by file_hash).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_duplicates( $request ) {
		global $wpdb;

		$table    = $wpdb->prefix . 'wpmp_scan_results';
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( 100, max( 1, (int) ( $request->get_param( 'per_page' ) ?: 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		// The scan's recorded hashes are a review aid, not deletion authority.
		$where = "FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.attachment_id
			WHERE r.file_hash != '' AND r.status IN ('used','unused','whitelisted')
			AND p.post_type = 'attachment' AND p.post_status != 'trash'";
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM (SELECT r.file_hash {$where} GROUP BY r.file_hash
			HAVING COUNT(DISTINCT r.attachment_id) > 1) groups_count"
		);
		$groups = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT r.file_hash {$where} GROUP BY r.file_hash
				HAVING COUNT(DISTINCT r.attachment_id) > 1
				ORDER BY SUM(r.file_size) DESC, r.file_hash ASC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);

		$result = array();
		foreach ( $groups as $hash ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.attachment_id, r.file_path, r.file_size, r.status {$where}
					AND r.file_hash = %s ORDER BY r.attachment_id ASC, r.id DESC",
					$hash
				),
				ARRAY_A
			);
			$items = array();
			$paths = array();
			foreach ( $rows as $row ) {
				$id = (int) $row['attachment_id'];
				if ( isset( $items[ $id ] ) ) {
					// A duplicate record must not inflate the group. Preserve a
					// protective status if an older database contains conflicts.
					if ( 'unused' !== $row['status'] ) {
						$items[ $id ]['status'] = $row['status'];
					}
					continue;
				}
				$url = wp_get_attachment_url( $id );
				$path = wp_normalize_path( (string) $row['file_path'] );
				$size = (int) $row['file_size'];
				$paths[ $path ] = $size;
				$items[ $id ] = array(
					'attachment_id'  => $id,
					'thumbnail_url'  => wp_get_attachment_image_url( $id, 'thumbnail' ),
					'attachment_url' => $url,
					'preview_url'    => wp_get_original_image_url( $id ) ?: $url,
					'filename'       => basename( $row['file_path'] ),
					'file_size'      => $size,
					'status'         => $row['status'],
				);
			}
			if ( count( $items ) < 2 ) {
				continue;
			}
			$total_size = array_sum( $paths );
			$result[] = array(
				'file_hash'       => $hash,
				'count'           => count( $items ),
				'total_size'      => $total_size,
				'savings'         => max( 0, $total_size - max( $paths ) ),
				'shared_path'     => count( $paths ) < count( $items ),
				'items'           => array_values( $items ),
			);
		}

		return new WP_REST_Response(
			array(
				'groups'       => $result,
				'total_groups' => $total,
				'page'         => $page,
				'total_pages'  => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
			),
			200
		);
	}

	/**
	 * System health check endpoint.
	 * Returns an array of checks so the Status tab can display them.
	 *
	 * @return WP_REST_Response
	 */
	public function get_health() {
		global $wpdb;

		$checks = array();

		// 1. REST API — if we reached here, it's working.
		$checks['rest_api'] = array(
			'label'  => 'REST API',
			'status' => 'ok',
			'note'   => 'REST API is accessible. The plugin can communicate with WordPress correctly.',
		);

		// 2. Database tables.
		$tables_needed = array(
			$wpdb->prefix . 'wpmp_scan_results',
			$wpdb->prefix . 'wpmp_scan_log',
		);
		$missing       = array();
		foreach ( $tables_needed as $table ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( ! $exists ) {
				$missing[] = str_replace( $wpdb->prefix, '', $table );
			}
		}
		$checks['db_tables'] = array(
			'label'  => 'Database Tables',
			'status' => empty( $missing ) ? 'ok' : 'error',
			'note'   => empty( $missing )
				? 'All plugin database tables are present.'
				: 'Missing tables: ' . implode( ', ', $missing ) . '. Try deactivating and reactivating the plugin to recreate them.',
		);

		// 3. PHP version.
		$php_version           = phpversion();
		$php_ok                = version_compare( $php_version, '7.4', '>=' );
		$checks['php_version'] = array(
			'label'  => 'PHP Version',
			'status' => $php_ok ? 'ok' : 'error',
			'note'   => 'PHP ' . $php_version . ( $php_ok ? ' — meets the PHP 7.4+ requirement.' : ' — PHP 7.4 or higher is required. Please upgrade PHP.' ),
		);

		// 4. WordPress version.
		$wp_version           = get_bloginfo( 'version' );
		$wp_ok                = version_compare( $wp_version, '5.8', '>=' );
		$checks['wp_version'] = array(
			'label'  => 'WordPress Version',
			'status' => $wp_ok ? 'ok' : 'error',
			'note'   => 'WordPress ' . $wp_version . ( $wp_ok ? ' — meets the WP 5.8+ requirement.' : ' — WordPress 5.8 or higher is required.' ),
		);

		// 5. PHP set_time_limit.
		$checks['set_time_limit'] = array(
			'label'  => 'PHP Execution Time',
			'status' => function_exists( 'set_time_limit' ) ? 'ok' : 'warning',
			'note'   => function_exists( 'set_time_limit' )
				? 'PHP execution time can be extended. Hosting limits can still interrupt large scans.'
				: 'set_time_limit() is disabled on your server. Large scans may time out. Contact your hosting provider.',
		);

		// 6. Upload directory writable.
		$upload_dir           = wp_upload_dir();
		$writable             = wp_is_writable( $upload_dir['basedir'] );
		$checks['upload_dir'] = array(
			'label'  => 'Upload Directory',
			'status' => $writable ? 'ok' : 'error',
			'note'   => $writable
				? 'Upload directory is writable (' . $upload_dir['basedir'] . ').'
				: 'Upload directory is not writable. The plugin cannot trash or manage files. Check folder permissions.',
		);

		// 7. WP Cron jobs.
		$cron_hooks = array(
			'wpmp_purge_old_trash' => 'Auto-purge trash',
		);
		$cron_notes   = array();
		$cron_missing = array();
		foreach ( $cron_hooks as $hook => $label ) {
			$next = wp_next_scheduled( $hook );
			if ( $next ) {
				$cron_notes[] = $label . ': scheduled';
			} else {
				$cron_missing[] = $label;
				$cron_notes[]   = $label . ': not scheduled';
			}
		}
		$checks['cron'] = array(
			'label'  => 'WP Cron Jobs',
			'status' => empty( $cron_missing ) ? 'ok' : 'warning',
			'note'   => implode( '; ', $cron_notes ) . ( ! empty( $cron_missing ) ? '. If WP Cron is disabled on your server, automatic trash cleanup will not run.' : '' ),
		);

		// 8. PHP memory limit.
		$memory_limit     = ini_get( 'memory_limit' );
		$memory_bytes     = wp_convert_hr_to_bytes( $memory_limit );
		$mem_ok           = ( $memory_bytes >= 134217728 || '-1' === $memory_limit ); // 128MB
		$checks['memory'] = array(
			'label'  => 'PHP Memory Limit',
			'status' => $mem_ok ? 'ok' : 'warning',
			'note'   => 'Memory limit: ' . $memory_limit . ( $mem_ok ? ' — adequate for scanning large libraries.' : ' — 128MB or more recommended. Large libraries may fail to scan.' ),
		);

		// 9. WooCommerce.
		$woo_active            = class_exists( 'WooCommerce' );
		$checks['woocommerce'] = array(
			'label'  => 'WooCommerce',
			'status' => $woo_active ? 'ok' : 'info',
			'note'   => $woo_active
				? ( WPMP_Settings::get( 'scan_woocommerce', true ) ? 'WooCommerce detected — product gallery scanning is enabled.' : 'WooCommerce detected — product gallery scanning is disabled.' )
				: 'WooCommerce not active. Product gallery scanning is not needed.',
		);

		// 10. Last scan summary.
		$last_run            = get_option( 'wpmp_scan_last_run', null );
		$scan_count          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpmp_scan_results" );
		$checks['last_scan'] = array(
			'label'  => 'Last Scan',
			'status' => $last_run ? 'ok' : 'info',
			'note'   => $last_run
				? 'Last run: ' . $last_run . ' — ' . $scan_count . ' file(s) in results database.'
				: 'No scan has been run yet. Go to the Scanner tab to start your first scan.',
		);

		return new WP_REST_Response( array( 'checks' => $checks ), 200 );
	}
}

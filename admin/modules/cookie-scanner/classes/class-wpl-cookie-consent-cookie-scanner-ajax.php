<?php
/**
 * The cookie scanning functionality of the plugin.
 *
 * @link       https://club.wpeka.com/
 * @since      3.0.0
 *
 * @package    Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * The admin-specific ajax functionality for cookie scanner.
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/admin/modules
 * @author     wpeka <https://club.wpeka.com>
 */
class Gdpr_Cookie_Consent_Cookie_Scanner_Ajax extends Gdpr_Cookie_Consent_Cookie_Scanner {

	/**
	 * GDPR Cookie Consent Settings.
	 *
	 * @since 3.8.1
	 * @access public
	 * @var string $plan settings of GDPR Cookie Consent.
	 */
	public $settings;

	/**
	 * The user's purchased plan.
	 *
	 * @since 3.8.1
	 * @access public
	 * @var string $plan Purchased plan of user.
	 */
	public $plan = '';

	/**
	 * Gdpr_Cookie_Consent_Cookie_Scanner_Ajax constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_wpl_cookie_scanner', array( $this, 'ajax_cookie_scanner' ) );
		add_action( 'wp_ajax_wpl_cookie_start_scanning', array( $this, 'start_cookie_scanning' ) );
		add_action( 'gdpr_check_scan_results_event', array($this, 'gdpr_check_scan_results' ) );
		add_action( 'wp_ajax_wpl_cookie_check_scan_status', array( $this, 'ajax_check_scan_status' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_run_overdue_scan_check' ) );
		add_action('wp_ajax_wpl_check_gcm_status', array($this, 'ajax_check_gcm_status'));
		add_action('wp_ajax_wpl_get_gcm_status', array($this, 'ajax_get_gcm_status'));
		add_action( 'wp_ajax_wpl_cookies_deletion', array( $this, 'ajax_cookies_deletion' ) );

		// Require the class file for gdpr cookie consent api framework settings.
		require_once GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'includes/settings/class-gdpr-cookie-consent-settings.php';
		$this->settings = GDPR_Cookie_Consent_Settings::get_instance();
		$this->plan = $this->settings->get_plan(); //Get user's plan.
	}

	public function ajax_check_gcm_status(){

		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( ! current_user_can( 'manage_options' )) {
			wp_die( esc_attr__( 'You do not have sufficient permission to perform this operation', 'gdpr-cookie-consent' ) );
		}
		$wpl_api_url = GDPR_APP_URL . '/wp-json/wplcookies/v2/';
		$site_url      = site_url();
		$response_url   = get_rest_url(null, 'gdpr/v2/update_gcm_status');
		$response      = wpl_signed_gcm_status_request( $wpl_api_url, $site_url, $response_url );
		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 === $response_code ) {
			$body = wp_remote_retrieve_body( $response );
			return $body;
		} else {
			return false;
		}
	}

	public function ajax_get_gcm_status() {
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_attr__( 'You do not have sufficient permission to perform this operation', 'gdpr-cookie-consent' ) );
		}
		$data = get_option(GDPR_COOKIE_CONSENT_SETTINGS_FIELD);
		if ( isset($data['wpl_gcm_latest_scan_result']) && $data['wpl_gcm_latest_scan_result'] !== '' ) {
			$getting_data = json_decode($data['wpl_gcm_latest_scan_result']);
			$this->settings = new GDPR_Cookie_Consent_Settings();
			$api_user_email         = $this->settings->get_email();
			$response_gcm_status_mail = wp_remote_post(
				GDPR_API_URL . 'send_gcm_status_mail',
				array(
					'body' => array(
						'gcm_scan_data'			  => $data['wpl_gcm_latest_scan_result'],
						'site_admin_mail'		  => $api_user_email
					),
					'timeout' => 60, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				)
			);
			$data['wpl_gcm_latest_scan_result'] = '';
			update_option(GDPR_COOKIE_CONSENT_SETTINGS_FIELD, $data);
			wp_send_json_success($getting_data);

		} else {
			wp_send_json_error(['message' => 'not_ready']);
		}

			
	}

	/**
	 * Main ajax hook for processing request.
	 */
	public function ajax_cookie_scanner() {
		$out = array(
			'response' => false,
			'message'  => __( 'Unable to handle your request.', 'gdpr-cookie-consent' ),
		);
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( ! current_user_can( 'manage_options' )){
			wp_die( esc_attr__( 'You do not have sufficient permission to perform this operation', 'gdpr-cookie-consent' ) );
		}
		if ( 'free' === $this->plan ) {
			$scan_limit     = get_transient( 'gdpr_monthly_scan_limit_exhausted' );
			$scan_limit_int = (int) $scan_limit;
			if ( $scan_limit_int > 5 ) {
				exit();
			}
		}

		if ( isset( $_POST['wpl_scanner_action'] ) ) {
			$wpl_scan_action = sanitize_text_field( wp_unslash( $_POST['wpl_scanner_action'] ) );
			$allowed_actions = array( 'get_pages', 'scan_pages', 'stop_scan', 'check_api', 'scan_cookie_list', 'update_scan_cookie', 'get_post_scan_cookies', 'get_scanned_cookies_list' );
			if ( in_array( $wpl_scan_action, $allowed_actions, true ) && method_exists( $this, $wpl_scan_action ) ) {
				$out = $this->{$wpl_scan_action}();
			}
		}
		echo wp_json_encode( $out );
		exit();
	}

	public function start_cookie_scanning(){
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( ! current_user_can( 'manage_options' )) {
			wp_die( esc_attr__( 'You do not have sufficient permission to perform this operation', 'gdpr-cookie-consent' ) );
		}

		$response = $this->gdpr_start_cookie_scanning(-1);

		$out = array(
			'success' => $response['status'] === 'success' ? true : false,
			'data'    => array(
				'status'  => $response['status'],
				'message' => $response['message'],
			),
		);

		if ( isset( $response['error'] ) ) {
			$out['data']['error'] = $response['error'];
		}

		if ( isset( $response['server_response'] ) ) {
			$out['data']['server_response'] = $response['server_response'];
		}

		wp_send_json(
			$out,
			$response['code']
		);
	}

	/**
	 * Folder slugs of the active plugins (site and network-wide) and of the
	 * active theme and its parent, e.g. "wordfence/wordfence.php" => "wordfence".
	 *
	 * @return array
	 */
	private function gdpr_get_active_plugin_slugs() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$slugs = array();
		foreach ( $plugins as $plugin ) {
			// Plugins in a folder are identified by the folder, single-file plugins by the file name.
			$slugs[] = false !== strpos( $plugin, '/' ) ? dirname( $plugin ) : basename( $plugin, '.php' );
		}
		$slugs[] = get_stylesheet();
		$slugs[] = get_template();

		return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $slugs ) ) ) );
	}

	/**
	 * Start a cookie scan on the scanner server.
	 *
	 * @param int  $maxLen       Maximum number of pages to scan, -1 for all.
	 * @param bool $is_scheduled Whether the scan was started by the scan schedule
	 *                           rather than by the user clicking Scan Now.
	 * @return array
	 */
	public function gdpr_start_cookie_scanning( $maxLen, $is_scheduled = false ) {
		// A scan past its 60 minute window that no check has closed yet (WP-Cron
		// late or not running): save its results or mark it failed, so it does
		// not block new scans.
		if ( get_option( 'gdpr_scanning_action_hash' ) && false === get_transient( 'gdpr_scan_in_progress_ttl' ) ) {
			$this->gdpr_check_scan_results();
		}
		if(get_option('gdpr_scanning_action_hash')){
			return array(
				'status'  => 'error',
				'message' => __( 'Scanning already in progress.', 'gdpr-cookie-consent' ),
				'code'    => 400,
			);
			// wp_send_json_error( array(
			// 	'message' => 'Scanning already in progress',
			// ) );
		}
		global $wpdb;
		$post_table = $wpdb->prefix . 'posts';
		$post_types = get_post_types(
						array(
							'public'   => true,
							'_builtin' => true,
						)
					);
		unset( $post_types['attachment'] );
		$post_types = array_values( array_map( 'sanitize_text_field', $post_types ) );

		$the_options    = get_option( GDPR_COOKIE_CONSENT_SETTINGS_FIELD );
		$restrict_posts = isset( $the_options['restrict_posts'] ) ? array_map( 'absint', $the_options['restrict_posts'] ) : [];

		if ( empty( $restrict_posts ) ) {
			$sql = $wpdb->prepare(
				"SELECT post_name, post_title, post_type, ID FROM %i WHERE post_type IN (" . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ") AND post_status = 'publish'",
				array_merge( array( $post_table ), $post_types )
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT post_name, post_title, post_type, ID FROM %i WHERE post_type IN (" . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ") AND post_status = 'publish' AND ID NOT IN (" . implode( ',', array_fill( 0, count( $restrict_posts ), '%d' ) ) . ')',
				array_merge( array( $post_table ), $post_types, $restrict_posts )
			);
		}
		/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared */
		$data = $wpdb->get_results( $sql, ARRAY_A );
		$pages_array = [];
		if ( ! empty( $data ) ) {
			foreach ( $data as $value ) {
				$permalink = get_permalink( $value['ID'] );
				if ( $this->filter_url( $permalink ) ) {
					array_push($pages_array, $permalink);
				} 
			}
		}
		if($maxLen !== -1) $pages_array = array_slice($pages_array, 0, $maxLen);
		array_push($pages_array, get_home_url());

		$scan_limit     = get_transient( 'gdpr_monthly_scan_limit_exhausted' );
		$scan_limit_int = (int) $scan_limit; 
		if(false === $scan_limit){
			$scan_limit_int = 0;
		}
		$gdpr_pages_scanned 			 = get_option('gdpr_no_of_page_scan', 0);
		$settings = new GDPR_Cookie_Consent_Settings();
		$account_details = $this->settings->get();

		$instance_id = get_option( 'wc_am_client_gdpr_cookie_consent_instance' );
		$hash		 = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : substr( strtolower( base_convert( wp_rand(), 10, 36 ) ), 0, 10 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling AJAX handler.
		$body = array(
			'site_url'            => rawurlencode( get_site_url() ),
			'user_email' 	      => $maxLen === -1 ? $this->settings->get_email() : '', 
			'pages'               => $pages_array,
			'scan_limit'          => $scan_limit_int,
			'gdpr_pages_scanned'  => $gdpr_pages_scanned,
			'instance_id'         => $instance_id,
			'account_details'     => $account_details,
			'hash'				  => $hash,
			'callback_url'        => get_rest_url( null, 'gdpr/v2/scan_complete' ),
			// Lets the server add cookies of installed plugins/themes that the page scan cannot trigger (e.g. Wordfence login cookies).
			'active_plugins'      => $this->gdpr_get_active_plugin_slugs(),
		);

		$response = wp_remote_post(
			GDPR_APP_URL . '/wp-json/wplcookies/v2/start_scan',
			array(
				'method'      => 'POST',
				'timeout'     => 20, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Scanner server needs more than 15s to respond.
				'headers'     => array(
					'Content-Type' => 'application/json',
				),
				'body'        => wp_json_encode($body),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status'  => 'error',
				'message' => __( 'Failed to contact scanner server.', 'gdpr-cookie-consent' ),
				'code'    => 400,
				'error'   => $response->get_error_message(),
			);
			// wp_send_json_error( array(
			// 	'message' => 'Failed to contact scanner server.',
			// 	'error'   => $response->get_error_message(),
			// ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if(isset($data['account_details'])){
			update_option( 'wpeka_api_framework_app_settings', $data['account_details'] );
		}
		if ( isset($data['status']) && $data['status'] === 'scanning' ) {
			update_option( 'gdpr_scanning_action_hash', $hash );
			// Read back by gdpr_check_scan_results() to pick the completion mail.
			update_option( 'gdpr_scanning_is_scheduled', $is_scheduled ? 1 : 0 );
			// Read back when the results are checked over AJAX, where there are no cron args.
			update_option( 'gdpr_scanning_total_pages', count( $pages_array ) );
			set_transient( 'gdpr_scan_in_progress_ttl', 1, 60 * 60 ); //set transient expiry for 60 minutes
			if ( ! wp_next_scheduled( 'gdpr_check_scan_results_event' ) ) {
				add_filter( 'cron_schedules', function( $schedules ) {
					$schedules['every_15_seconds'] = array(
						'interval' => 15,
						'display'  => __( 'Every 15 Seconds', 'gdpr-cookie-consent' ),
					);
					return $schedules;
				});
				wp_schedule_event( time() + 15, 'every_15_seconds', 'gdpr_check_scan_results_event', array( count($pages_array) )  );
			}
			return array(
				'status'          => 'success',
				'message'         => __( 'Scan started successfully.', 'gdpr-cookie-consent' ),
				'code'            => 200,
				'server_response' => $data,
			);
			// wp_send_json_success( array(
			// 	'message' => 'Scan started successfully.',
			// 	'server_response' => $data,
			// ) );
			
		} else {
			return array(
				'status'          => 'error',
				'message'         => __( 'Unexpected response from scanner server.', 'gdpr-cookie-consent' ),
				'code'            => 400,
				'server_response' => $data,
			);
			// wp_send_json_error( array(
			// 	'message' => 'Unexpected response from scanner server.',
			// 	'server_response' => $data,
			// ) );
		}

	}

	public static function maybe_run_overdue_scan_check() {
		if ( wp_doing_ajax() || wp_doing_cron() || ! get_option( 'gdpr_scanning_action_hash' ) ) {
			return;
		}
		$next = wp_next_scheduled( 'gdpr_check_scan_results_event', array( (int) get_option( 'gdpr_scanning_total_pages', 0 ) ) );
		if ( false !== $next && $next < time() - MINUTE_IN_SECONDS ) {
			spawn_cron();
		}
	}

	public function ajax_check_scan_status() {
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have sufficient permission to perform this operation', 'gdpr-cookie-consent' ) ), 403 );
		}

		if ( get_option( 'gdpr_scanning_action_hash' ) ) {
			$this->gdpr_check_scan_results();
			// WP-Cron or the app's notification may have saved the results while this request waited for the
			// scanner. Options are cached per request, so without this the finished scan still looks running.
			wp_cache_delete( 'gdpr_scanning_action_hash', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}

		$in_progress = (bool) get_option( 'gdpr_scanning_action_hash' );
		$last_scan   = $this->get_last_scan();

		wp_send_json_success(
			array(
				'in_progress'      => $in_progress,
				// How the latest recorded scan ended: 2 is completed, anything else is not.
				'last_scan_id'     => (int) ( $last_scan['id_wpl_cookie_scan'] ?? 0 ),
				'last_scan_status' => (int) ( $last_scan['status'] ?? 0 ),
			)
		);
	}

	/**
	 * Record the running scan as not completed and stop polling for it.
	 *
	 * @param int $total_pages Pages sent to the scanner.
	 */
	private function mark_scan_timed_out( $total_pages ) {
		// Claim the scan: only the request that deletes the hash records it.
		if ( ! delete_option( 'gdpr_scanning_action_hash' ) ) {
			return;
		}
		// not completed status in the table --> status => 1
		global $wpdb;
		$scan_table = $wpdb->prefix . 'wpl_cookie_scan';
		$data_arr   = array(
			'created_at'    => time(),
			'total_url'     => $total_pages,
			'total_cookies' => 0,
			'total_category'=> 0,
			'status'        => 1,
		);
		$wpdb->insert( $scan_table, $data_arr ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin table.

		delete_option( 'gdpr_scanning_is_scheduled' );
		delete_option( 'gdpr_scanning_total_pages' );
		wp_unschedule_hook( 'gdpr_check_scan_results_event' );
	}

	/**
	 * Check the scanner server for results and save them. Runs from WP-Cron,
	 * the scanner page's polling and the app's results endpoint, so it can run
	 * twice at once: only the request that deletes the hash option saves.
	 *
	 * @param int|null $total_pages Pages sent to the scanner; read from the
	 *                              stored option when not given (no cron args).
	 */
	public function gdpr_check_scan_results( $total_pages = null ) {
		if ( null === $total_pages ) {
			$total_pages = (int) get_option( 'gdpr_scanning_total_pages', 0 );
		}
		$hash = get_option( 'gdpr_scanning_action_hash' );

		if ( empty( $hash ) ) {
			wp_unschedule_hook( 'gdpr_check_scan_results_event' );
			return; // Nothing to do
		}

		if ( ! function_exists( 'post_exists' ) ) {
			require_once( ABSPATH . 'wp-admin/includes/post.php' );
		}

		// Past the 60 minute window: still ask the scanner once, so results that
		// are ready are saved even when this check ran late (slow WP-Cron).
		$timed_out = false === get_transient( 'gdpr_scan_in_progress_ttl' );

		$response = wp_safe_remote_get( GDPR_APP_URL . '/wp-json/wplcookies/v2/get_post_cookie_details?hash=' . rawurlencode( $hash ),
				array(
					'timeout' => 30, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Scanner server can take longer than 3s to return results.
				) );

		$data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}

		if ( ! is_array( $data ) || ! ( array_key_exists( 'cookies', $data ) || array_key_exists( 'policies', $data ) ) ) {
			if ( $timed_out ) {
				$this->mark_scan_timed_out( $total_pages );
			}
			return;
		}

		// If results are available, clean up and save
		else {
			// Claim the results: delete_option() is true only for the request
			// whose DELETE removed the row, so a concurrent check stops here.
			if ( ! delete_option( 'gdpr_scanning_action_hash' ) ) {
				return;
			}
			Gdpr_Cookie_Consent_Cookie_Inventory::maybe_migrate( true );
			$policies_arr = isset( $data['policies'] ) ? $data['policies'] : '';
			$cookies_arr = isset($data['cookies']) ? $data['cookies'] : '';
			// add new policy data.
			if ( isset( $policies_arr ) && ! empty( $policies_arr ) ) {
				foreach ( $policies_arr as $domain => $policy ) {
					$p_data = array();
					if ( ! empty( $policy ) ) {
						$p_data['company'] = isset( $policy->company ) ? $policy->company : '';
						$p_data['purpose'] = isset( $policy->purpose ) ? $policy->purpose : '';
						$p_data['links']   = isset( $policy->links ) ? $policy->links : '';
						$post_exists_id    = post_exists( $p_data['company'], '', '', GDPR_POLICY_DATA_POST_TYPE );
						// update existing posts.
						if ( $post_exists_id ) {
							$post_data = get_post( $post_exists_id );
							if ( isset( $post_data ) && ! empty( $post_data ) ) {
								$post_data->post_title   = $p_data['company'];
								$post_data->post_content = $p_data['purpose'];
							}
							$post_id = wp_update_post( $post_data );
						} else {
							$post_data = array(
								'post_title'   => $p_data['company'],
								'post_content' => $p_data['purpose'],
								'post_status'  => 'publish',
								'post_parent'  => 0,
								'post_type'    => GDPR_POLICY_DATA_POST_TYPE,
							);
							$post_id   = wp_insert_post( $post_data, true );
						}

						if ( $post_id ) {
							update_post_meta( $post_id, '_gdpr_policies_links_editor', $p_data['links'] );
							update_post_meta( $post_id, '_gdpr_policies_domain', $domain );
						}
					}
				}
			}
			$unique_categories = array();
		
			// Loop through the 'data' sub-array.
			foreach ( $cookies_arr as $cookie ) {
				$category = $cookie['category'];
		
				// Check if the category is not already in the $uniqueCategories array.
				if ( ! in_array( $category, $unique_categories ) ) {
					// If it's not in the array, add it.
					$unique_categories[] = $category;
				}
			}
		
			// Count the number of unique categories.
			$categories = count( $unique_categories );
			global $wpdb;
			$scan_table = $wpdb->prefix . 'wpl_cookie_scan';
			$data_arr   = array(
				'created_at'    => time(),
				'total_url'     => $total_pages,
				'total_cookies' => count($cookies_arr),
				'total_category'=> $categories,
				'status'        => 2,
			);
			$scan_id = 1;
			if ( $wpdb->insert( $scan_table, $data_arr ) ) {
				$scan_id = $wpdb->insert_id;
			}
			$cookie_table_name = $wpdb->prefix . 'wpl_cookie_scan_cookies';
			$scan_date = $data_arr['created_at'];
			// Cookies not stored by any earlier scan.
			$new_cookies_count = 0;
			$save_errors       = array();

			if ( isset( $cookies_arr ) && is_array( $cookies_arr ) ) {

				
				$id_wpl_cookie_scan_url = 1; // or dynamic, based on which URL was scanned

				foreach ( $cookies_arr as $cookie ) {

					$name     = isset( $cookie['name'] ) ? sanitize_text_field( $cookie['name'] ) : '';
					$domain   = isset( $cookie['domain'] ) ? sanitize_text_field( $cookie['domain'] ) : '';
					$duration = isset( $cookie['duration'] ) ? sanitize_text_field( $cookie['duration'] ) : '';
					$type     = isset( $cookie['type'] ) ? sanitize_text_field( $cookie['type'] ) : '';
					$category = isset( $cookie['category_slug'] ) ? sanitize_text_field( $cookie['category_slug'] ) : 'unclassified';

					if ( empty( $name ) ) {
						continue; // skip malformed cookie objects
					}

					$existing_id = $wpdb->get_var(
						$wpdb->prepare(
							'SELECT id_wpl_cookie_scan_cookies FROM %i WHERE name = %s AND domain = %s ORDER BY id_wpl_cookie_scan_cookies DESC LIMIT 1',
							$cookie_table_name,
							$name,
							$domain
						)
					);

					if ( $existing_id ) {
						// Already stored: attach it to this scan so the inventory (the
						// latest scan's cookies) keeps it. The admin's category stays.
						$wpdb->query(
							$wpdb->prepare(
								'UPDATE IGNORE %i SET id_wpl_cookie_scan = %d WHERE id_wpl_cookie_scan_cookies = %d',
								$cookie_table_name,
								$scan_id,
								$existing_id
							)
						);
						continue;
					}

					// Falls back to Unclassified, adding it if this site's table lacks it.
					$category_id = Gdpr_Cookie_Consent_Cookie_Inventory::category_id_for( $category );
					if ( ! $category_id ) {
						$save_errors[] = $name . ': no category "' . $category . '" or "unclassified" in the categories table';
						continue;
					}
					// Use REPLACE to avoid duplicate (based on UNIQUE constraint)
					$saved = $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, write.
						$cookie_table_name,
						[
							'id_wpl_cookie_scan'     => $scan_id,
							'id_wpl_cookie_scan_url' => $id_wpl_cookie_scan_url,
							'name'                   => $name,
							'domain'                 => $domain,
							'duration'               => $duration,
							'type'                   => $type,
							'category'               => $category,
							'category_id'            => $category_id,
							'pattern'                => Gdpr_Cookie_Consent_Cookie_Inventory::pattern_for( $name ),
						],
						[
							'%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s'
						]
					);
					if ( false === $saved ) {
						$save_errors[] = $name . ': ' . $wpdb->last_error;
						continue;
					}
					$new_cookies_count++;
				}
			}
			
			if ( $save_errors ) {
				// Never fail silently: the scan found cookies the database refused.
				update_option( 'gdpr_scan_last_save_error', array( 'time' => time(), 'scan_id' => $scan_id, 'failed' => count( $save_errors ), 'error' => $save_errors[0] ), false );
			} else {
				delete_option( 'gdpr_scan_last_save_error' );
			}
			$total_cookies = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id_wpl_cookie_scan = %d', $cookie_table_name, $scan_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fresh count right after the writes above.
			$wpdb->update( $scan_table, array( 'total_cookies' => $total_cookies ), array( 'id_wpl_cookie_scan' => $scan_id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, no cache to clear.
			wp_unschedule_hook( 'gdpr_check_scan_results_event' );
			delete_option( 'gdpr_scanning_action_hash' );
			delete_option( 'gdpr_scanning_total_pages' );
			delete_transient( 'gdpr_scan_in_progress_ttl' );

			$scan_limit     = get_transient( 'gdpr_monthly_scan_limit_exhausted' );
			if ( false === $scan_limit ) {
				set_transient( 'gdpr_monthly_scan_limit_exhausted', 1, MONTH_IN_SECONDS );
			} else {
				global $wpdb;
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->options}
						SET option_value = option_value + 1
						WHERE option_name = %s
						AND option_value REGEXP '^[0-9]+$'",
						'_transient_gdpr_monthly_scan_limit_exhausted'
					)
				);
			}
			$gdpr_pages_scanned 			 = get_option('gdpr_no_of_page_scan', 0);
			update_option('gdpr_no_of_page_scan', $gdpr_pages_scanned + $total_pages);
			do_action( 'gdpr_cookie_consent_scan_data_changed' );
			$api_user_email         = $this->settings->get_email();
			$is_scheduled_scan      = (int) get_option( 'gdpr_scanning_is_scheduled', 0 );
			delete_option( 'gdpr_scanning_is_scheduled' );
			$response_gcm_status_mail = wp_remote_post(
				GDPR_API_URL . 'send_scanning_completion_mail',
				array(
					'body' => array(
						'site_address'			  => get_home_url(),
						'site_admin_mail'		  => $api_user_email,
						'cookies_found'			  => $total_cookies,
						'total_urls'       		  => $total_pages,
						'total_categories'		  => $categories,
						'scan_date'                => $scan_date,
						// Scheduled scans only mail when new cookies turned up.
						'is_scheduled_scan'        => $is_scheduled_scan,
						'new_cookies_found'        => $new_cookies_count,
					),
					'timeout' => 60, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				)
			);
		}
	}


	public function ajax_cookies_deletion(){
		global $wpdb;
		
		if ( ! isset( $_REQUEST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['security'] ) ), 'gdpr_cookie_custom' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'gdpr-cookie-consent' ) ), 403 );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'gdpr-cookie-consent' ) ), 403 );
			wp_die();
		}

		$scan_table    = $wpdb->prefix . 'wpl_cookie_scan_cookies';
		$result     = $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $scan_table ) );
		do_action( 'gdpr_cookie_consent_scan_data_changed' );
		if ( 'free' === $this->plan ) {
			set_transient( 'gdpr_clear_cookies_action', 1 );
		}
		return $result !== false;
	}
	/**
	 * Returns scanned cookies list.
	 *
	 * @return array
	 */
	public function get_post_scan_cookies() {
		global $wpdb;
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		$out_log    = array();
		$mxdata     = $this->scan_page_maxdata;
		$offset     = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$scan_id    = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
		$total      = isset( $_POST['total'] ) ? absint( wp_unslash( $_POST['total'] ) ) : 0;
		$hash       = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
		$new_offset = $offset + $mxdata;
		$out        = array(
			'log'           => array(),
			'offset'        => $offset,
			'scan_id'       => $scan_id,
			'total'         => $total,
			'total_scanned' => 0,
			'total_cookies' => 0,
			'response'      => true,
			'continue'      => true,
			'hash'          => $hash,
		);
		$data_arr   = array(
			'current_action' => 'get_post_scan_cookies',
		);
		$data = $wpdb->get_results( $wpdb->prepare( 'SELECT id_wpl_cookie_scan_url,url FROM ' . $wpdb->prefix . 'wpl_cookie_scan_url WHERE id_wpl_cookie_scan=%d ORDER BY id_wpl_cookie_scan_url ASC LIMIT %d,%d', array( $scan_id, $offset, $mxdata ) ), ARRAY_A ); // db call ok; no-cache ok.
		if ( ! empty( $data ) ) {
			$data_for_api = array(); // data for API request.
			$data_for_db  = array(); // data for insert into db.
			$url_id_arr   = array();
			foreach ( $data as $v ) {
				$data_for_api[]           = $v['url'];
				$data_for_db[ $v['url'] ] = $v['id_wpl_cookie_scan_url'];
				$url_id_arr[]             = $v['id_wpl_cookie_scan_url'];
			}
		}
		// Cookie serve API.
		include plugin_dir_path( __FILE__ ) . 'class-wpl-cookie-consent-cookie-serve-api.php';
		$cookie_serve_api = new Gdpr_Cookie_Consent_Cookie_Serve_Api();

		// Loop through the chunks becuase cookieserve only accept maximum 5 per request.
		$cookies_arr  = $cookie_serve_api->get_post_cookies( $hash );
		$cookies_arr  = json_decode( $cookies_arr );
		$policies_arr = isset( $cookies_arr->policies ) ? $cookies_arr->policies : '';
		// add new policy data.
		if ( isset( $policies_arr ) && ! empty( $policies_arr ) ) {
			foreach ( $policies_arr as $domain => $policy ) {
				$p_data = array();
				if ( ! empty( $policy ) ) {
					$p_data['company'] = isset( $policy->company ) ? $policy->company : '';
					$p_data['purpose'] = isset( $policy->purpose ) ? $policy->purpose : '';
					$p_data['links']   = isset( $policy->links ) ? $policy->links : '';
					$post_exists_id    = post_exists( $p_data['company'], '', '', GDPR_POLICY_DATA_POST_TYPE );
					// update existing posts.
					if ( $post_exists_id ) {
						$post_data = get_post( $post_exists_id );
						if ( isset( $post_data ) && ! empty( $post_data ) ) {
							$post_data->post_title   = $p_data['company'];
							$post_data->post_content = $p_data['purpose'];
						}
						$post_id = wp_update_post( $post_data );
					} else {
						$post_data = array(
							'post_title'   => $p_data['company'],
							'post_content' => $p_data['purpose'],
							'post_status'  => 'publish',
							'post_parent'  => 0,
							'post_type'    => GDPR_POLICY_DATA_POST_TYPE,
						);
						$post_id   = wp_insert_post( $post_data, true );
					}

					if ( $post_id ) {
						update_post_meta( $post_id, '_gdpr_policies_links_editor', $p_data['links'] );
						update_post_meta( $post_id, '_gdpr_policies_domain', $domain );
					}
				}
			}
		}
		$cookies_arr = isset( $cookies_arr->cookies ) ? $cookies_arr->cookies : '';
		if ( is_array( $cookies_arr ) ) {
			$out['response'] = true;
			$out['offset']   = $new_offset;
			if ( $new_offset >= $total ) {
				$out['continue'] = false;
			}
			$out['total_scanned'] = count( $data );
			foreach ( $cookies_arr as $cookies ) {
				$out_log = $this->insert_cookies( $scan_id, $url_id_arr[0], $data_for_api[0], $cookies, $out_log );
			}
			delete_transient( 'wpl_scan_bypass_script_blocker' );
		} else {
			$out['response'] = false;
		}
		// just give list of cookies.
		$cookies_list         = $this->get_scan_cookies( $scan_id, 0, 1 );
		$out['total_cookies'] = $cookies_list['total'];
		return $out;
	}

	/**
	 * Ajax processing for update scanned cookies.
	 *
	 * @since 3.0.0
	 * @return array
	 */
	public function update_scan_cookie() {
		$out = array(
			'response' => false,
			'message'  => __( 'Unable to update cookies', 'gdpr-cookie-consent' ),
		);
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		if ( isset( $_POST['cookie_arr'] ) ) {
			$cookie_arr = array();
			// The contents of $_POST['cookie_arr'] are being sanitised in the foreach loop.
			foreach ( wp_unslash( $_POST['cookie_arr'] ) as $arr ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				array_push( $cookie_arr, array_map( 'sanitize_text_field', wp_unslash( $arr ) ) );
			}
			$flag = 0;
			foreach ( $cookie_arr as $cookie ) {
				$cid       = isset( $cookie['cid'] ) ? sanitize_text_field( wp_unslash( $cookie['cid'] ) ) : '';
				$ccategory = isset( $cookie['ccategory'] ) ? sanitize_text_field( wp_unslash( $cookie['ccategory'] ) ) : '';
				$cdesc     = isset( $cookie['cdesc'] ) ? sanitize_text_field( wp_unslash( $cookie['cdesc'] ) ) : '';
				global $wpdb;
				$cat_data_arr = $wpdb->get_row( $wpdb->prepare( 'SELECT gdpr_cookie_category_name FROM `' . $wpdb->prefix . 'gdpr_cookie_scan_categories` WHERE id_gdpr_cookie_category=%d', array( $ccategory ) ), ARRAY_A ); // db call ok; no-cache ok.
				if ( $cat_data_arr ) {
					$ccategoryname = $cat_data_arr['gdpr_cookie_category_name'];
				}
				$cookies_table = $wpdb->prefix . $this->cookies_table;
				$data_arr      = array();
				if ( ! empty( $ccategoryname ) ) {
					$data_arr['category'] = $ccategoryname;
				}
				if ( ! empty( $ccategory ) ) {
					$data_arr['category_id'] = $ccategory;
				}
				$data_arr['description'] = $cdesc; // can be empty string
				$update_status = $wpdb->update( $cookies_table, $data_arr, array( 'id_wpl_cookie_scan_cookies' => $cid ) ); // db call ok; no-cache ok.
				if ( $update_status >= 1 ) {
					$flag            = 1;
					$out['response'] = true;
					$out['message']  = __( 'Cookies updated successfully', 'gdpr-cookie-consent' );
				} elseif ( 0 === $update_status ) {
					$out['message'] = __( 'No data was modified on the form.', 'gdpr-cookie-consent' );
				}
			}
			if ( 1 === $flag ) {
				$out['response'] = true;
				$out['message']  = __( 'Cookies updated successfully', 'gdpr-cookie-consent' );
			}
		}
		return $out;
	}

	/**
	 * Ajax processing for scanned cookie list.
	 *
	 * @since 3.0.0
	 * @return array
	 */
	public function scan_cookie_list() {
		$out              = array(
			'response' => false,
		);
		$scan_cookie_list = $this->get_scan_cookie_list();
		$view             = plugin_dir_path( GDPR_COOKIE_CONSENT_PLUGIN_FILENAME ) . 'admin/modules/cookie-scanner/views/scan-cookie-list.php';
		ob_start();
		include $view;
		$contents = ob_get_clean();
		ob_get_flush();
		$out['response'] = true;
		$out['message']  = __( 'Success', 'gdpr-cookie-consent' );
		$out['content']  = $contents;
		return $out;
	}

	/**
	 * Function to return list of scanned cookies
	 */
	public function get_scanned_cookies_list() {
		$out = array(
			'response' => false,
		);
		check_admin_referer( 'wpl_cookie_scanner', 'security' );
		$scan_cookie_list = $this->get_scan_cookie_list();

		if ( 'free' === $this->plan ) {
			$scan_limit = get_transient( 'gdpr_monthly_scan_limit_exhausted' );
			// Transient Doesn't Exist.
			if ( false === $scan_limit ) {
				set_transient( 'gdpr_monthly_scan_limit_exhausted', 1, MONTH_IN_SECONDS );
			} else {
				$action = (int) get_transient( 'gdpr_clear_cookies_action' );
				if ( $action ) {
					delete_transient( 'gdpr_clear_cookies_action' );
				} else {
					global $wpdb;
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->options}
							SET option_value = option_value + 1
							WHERE option_name = %s
							AND option_value REGEXP '^[0-9]+$'",
							'_transient_gdpr_monthly_scan_limit_exhausted'
						)
					);
				}
			}
		}

		$out['response']  = true;
		$out['message']   = __( 'Success', 'gdpr-cookie-consent' );
		$out['total']     = $scan_cookie_list['total'];
		$out['data']      = $scan_cookie_list['data'];
		return $out;
	}

	/**
	 * Checks whether cookie serve api is available or not.
	 *
	 * @return array
	 */
	public function check_api() {
		$error_head = '<h3 style="color:#333333;">' . __( 'Oops! ', 'gdpr-cookie-consent' ) . '</h3>';

		$out = array(
			'message'  => $error_head . __( 'Your plugin version is outdated. Please update the plugin to scan.', 'gdpr-cookie-consent' ),
			'response' => false,
		);
		// Cookie serve API.
		include plugin_dir_path( __FILE__ ) . 'class-wpl-cookie-consent-cookie-serve-api.php';
		$cookie_serve_api = new Gdpr_Cookie_Consent_Cookie_Serve_Api();
		$response         = $cookie_serve_api->check_server();
		if ( $response ) {
			if ( 500 === $response ) {
				$out['response'] = false;
				$out['message']  = $error_head . __( 'Cookie Scanner API is not available now. Please try again later.', 'gdpr-cookie-consent' );
			}
			if ( 200 === $response ) {
				$out['response'] = true;
				$out['message']  = __( 'Success', 'gdpr-cookie-consent' );
			}
		}
		return $out;
	}

	/**
	 * Ajax processing for stop scanning.
	 *
	 * @since 3.0.0
	 * @return array
	 */
	public function stop_scan() {
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		$scan_id  = isset( $_POST['scan_id'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['scan_id'] ) ) : 0;
		$data_arr = array( 'status' => 3 ); // updating scan status to stopped.
		$this->update_scan_entry( $data_arr, $scan_id );
		$cookies = $this->get_scan_cookies( $scan_id, 0, 1 ); // we just need total so `limit` argument is set as one.
		$out     = array(
			'log'     => array(),
			'scan_id' => $scan_id,
			'total'   => $cookies['total'],
		);
		delete_transient( 'wpl_scan_bypass_script_blocker' );
		return $out;
	}

	/**
	 * Ajax processing for scanning pages.
	 *
	 * @since 3.0.0
	 * @return array
	 */
	public function scan_pages() {
		global $wpdb;
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		$mxdata     = $this->scan_page_maxdata;
		$offset     = isset( $_POST['offset'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['offset'] ) ) : 0;
		$scan_id    = isset( $_POST['scan_id'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['scan_id'] ) ) : 0;
		$total      = isset( $_POST['total'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['total'] ) ) : 0;
		$hash       = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
		$new_offset = $offset + $mxdata;
		$out        = array(
			'log'           => array(),
			'offset'        => $new_offset,
			'scan_id'       => $scan_id,
			'total'         => $total,
			'total_scanned' => 0,
			'total_cookies' => 0,
			'response'      => true,
			'continue'      => true,
			'message'       => '',
		);
		$data_arr   = array(
			'current_action' => 'scan_pages',
			'current_offset' => $offset,
		);
		if ( $new_offset >= $total ) {
			$out['continue']    = false;
			$data_arr['status'] = 2; // setting finished status.
		} else {
			$data_arr['status'] = 1; // status uncompleted.
		}
		$this->update_scan_entry( $data_arr, $scan_id );
		$out = $this->scan_urls( $scan_id, $offset, $mxdata, $out, $hash );    
		// just give list of cookies.
		$cookies_list         = $this->get_scan_cookies( $scan_id, 0, 1 );
		$out['total_cookies'] = $cookies_list['total'];	
		return $out;
	}

	/**
	 * Ajax processing for get pages.
	 *
	 * @since 3.0.0
	 * @return array
	 */
	public function get_pages() {
		global $wpdb;
		check_ajax_referer( 'wpl_cookie_scanner', 'security' );
		$post_table = $wpdb->prefix . 'posts';
		$mxdata     = $this->fetch_page_maxdata;
		// Taking query params.
		$offset  = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$scan_id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
		$total   = isset( $_POST['total'] ) ? absint( wp_unslash( $_POST['total'] ) ) : 0;
		$out     = array(
			'log'      => array(),
			'total'    => $total,
			'offset'   => $offset,
			'limit'    => $mxdata,
			'scan_id'  => $scan_id,
			'response' => true,
		);
		// Taking post types.
		$post_types = get_post_types(
			array(
				'public'   => true,
				'_builtin' => true,
			)
		);
		unset( $post_types['attachment'] );
		$post_types = array_values( array_map( 'sanitize_text_field', $post_types ) );

		$the_options    = get_option( GDPR_COOKIE_CONSENT_SETTINGS_FIELD );
		$restrict_posts = isset( $the_options['restrict_posts'] ) ? array_map( 'absint', (array) $the_options['restrict_posts'] ) : array();

		if ( empty( $post_types ) ) {
			return $out;
		}

		$post_type_placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$restrict_placeholders  = empty( $restrict_posts ) ? '' : implode( ',', array_fill( 0, count( $restrict_posts ), '%d' ) );

		if ( 0 === $total ) {
			if ( empty( $restrict_posts ) ) {
				$total_rows = $wpdb->get_row(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder list are generated internally, all values are bound.
						"SELECT COUNT(*) as ttnum FROM ( SELECT 1 FROM $post_table WHERE post_type IN ($post_type_placeholders) AND post_status = 'publish' LIMIT %d, %d ) AS T",
						...array_merge( $post_types, array( $offset, $mxdata ) )
					),
					ARRAY_A
				); // db call ok; no-cache ok.
			} else {
				$total_rows = $wpdb->get_row(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder lists are generated internally, all values are bound.
						"SELECT COUNT(*) as ttnum FROM ( SELECT 1 FROM $post_table WHERE post_type IN ($post_type_placeholders) AND post_status = 'publish' AND ID NOT IN ($restrict_placeholders) LIMIT %d, %d ) AS T",
						...array_merge( $post_types, $restrict_posts, array( $offset, $mxdata ) )
					),
					ARRAY_A
				); // db call ok; no-cache ok.
			}
			$total        = $total_rows ? $total_rows['ttnum'] + 1 : 1; // always add 1 because home url is there.
			$out['total'] = $total;
		}
		if ( 0 === $scan_id ) {
			$scan_id        = $this->create_scan_entry( $total );
			$out['scan_id'] = $scan_id;
			$out['log'][]   = get_home_url();
			$this->insert_url( $scan_id, get_home_url() );
		}

		// Creating sql for fetching data.
		if ( empty( $restrict_posts ) ) {
			$data = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder list are generated internally, all values are bound.
					"SELECT post_name, post_title, post_type, ID FROM $post_table WHERE post_type IN ($post_type_placeholders) AND post_status = 'publish'",
					...$post_types
				),
				ARRAY_A
			); // db call ok; no-cache ok.
		} else {
			$data = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder lists are generated internally, all values are bound.
					"SELECT post_name, post_title, post_type, ID FROM $post_table WHERE post_type IN ($post_type_placeholders) AND post_status = 'publish' AND ID NOT IN ($restrict_placeholders)",
					...array_merge( $post_types, $restrict_posts )
				),
				ARRAY_A
			); // db call ok; no-cache ok.
		}
		if ( ! empty( $data ) ) {
			foreach ( $data as $value ) {
				$permalink = get_permalink( $value['ID'] );
				if ( $this->filter_url( $permalink ) ) {
					$out['log'][] = $permalink;
					$this->insert_url( $scan_id, $permalink );
				} else {
					$out['total'] = $out['total'] - 1;
				}
			}
		}
		return $out;
	}

	/**
	 * Filters non-html URLs.
	 *
	 * @since 3.0.0
	 * @param string $permalink URL.
	 *
	 * @return bool
	 */
	private function filter_url( $permalink ) {
		$url_arr = explode( '/', $permalink );
		$end     = trim( end( $url_arr ) );
		if ( '' !== $end ) {
			$url_end_arr = explode( '.', $end );
			if ( count( $url_end_arr ) > 1 ) {
				$end_end = trim( end( $url_end_arr ) );
				if ( '' !== $end_end ) {
					$allowed = array( 'html', 'htm', 'shtml', 'php' );
					if ( ! in_array( $end_end, $allowed, true ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/**
	 * Ajax processing for scanning URLs.
	 *
	 * @since 3.0.0
	 * @param int    $scan_id Scan ID.
	 * @param int    $offset Offset.
	 * @param int    $limit Limit.
	 * @param array  $out Response array.
	 * @param string $hash Hash.
	 *
	 * @return mixed
	 */
	private function scan_urls( $scan_id, $offset, $limit, $out, $hash ) {
		// Pages stay unblocked for the scanner, for at most 15 minutes even if the
		// scan is abandoned.
		set_transient( 'wpl_scan_bypass_script_blocker', 1, 15 * MINUTE_IN_SECONDS );
		global $wpdb;
		$out_log = array();
		$data    = $wpdb->get_results( $wpdb->prepare( 'SELECT id_wpl_cookie_scan_url,url FROM ' . $wpdb->prefix . 'wpl_cookie_scan_url WHERE id_wpl_cookie_scan=%d ORDER BY id_wpl_cookie_scan_url ASC LIMIT %d,%d', array( $scan_id, $offset, $limit ) ), ARRAY_A ); // db call ok; no-cache ok.
		if ( ! empty( $data ) ) {
			$data_for_api = array(); // data for API request.
			$data_for_db  = array(); // data for insert into db.
			$url_id_arr   = array();
			foreach ( $data as $v ) {
				$data_for_api[]           = $v['url'];
				$data_for_db[ $v['url'] ] = $v['id_wpl_cookie_scan_url'];
				$url_id_arr[]             = $v['id_wpl_cookie_scan_url'];
			}
			$api_data_chunks = array_chunk( $data_for_api, $this->scan_page_maxdata ); // !important do not give value more than 5
			// Cookie serve API.
			include plugin_dir_path( __FILE__ ) . 'class-wpl-cookie-consent-cookie-serve-api.php';
			$cookie_serve_api = new Gdpr_Cookie_Consent_Cookie_Serve_Api();

			// Loop through the chunks becuase cookieserve only accept maximum 5 per request.
			foreach ( $api_data_chunks as $value ) {
				$response = $cookie_serve_api->get_cookies( $value, $hash );
				if ( 'false' !== $response ) {
					$out['response'] = true;
				} else {
					$out['response'] = false;
					$out['message']  = __( 'Cookie Scanner API is not available now. Please try again later.', 'gdpr-cookie-consent' );
				}
			}
			$out['total_scanned'] = count( $data );
		}
		$out['log'] = $out_log;
		return $out;
	}
}
new Gdpr_Cookie_Consent_Cookie_Scanner_Ajax();

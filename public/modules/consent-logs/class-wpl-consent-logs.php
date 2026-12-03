<?php
/**
 * Consent Logs Reports Table Class
 *
 * @package Gdpr_Cookie_Consent
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load WP_List_Table if not loaded.
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The frontend-specific functionality for consent log.
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/public/modules
 * @author     wpeka <https://club.wpeka.com>
 */
class WPL_Consent_Logs extends WP_List_Table {

	/**
	 * Query arg holding this table's current page (kept separate from other tables on the same page).
	 *
	 * @var string
	 */
	const PAGED_ARG = 'wpl_cl_paged';

	/**
	 * Page number used instead of the query arg once it is known to be past the last page.
	 *
	 * @var int|null
	 */
	private $clamped_paged = null;

	const LIST_ID = 'consent_logs';

	/**
	 * Whether the current request (search, paging, sorting, bulk action) targets this table.
	 *
	 * @return bool
	 */
	private function is_current_list() {
		return isset( $_GET['wpl_list'] ) && self::LIST_ID === $_GET['wpl_list']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Tag this table's pagination / sort links with its LIST_ID, and keep another
	 * table's search, paging and sorting out of them.
	 *
	 * @return void
	 */
	public function display() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$list_uri = $uri;
		if ( ! $this->is_current_list() ) {
			$list_uri = remove_query_arg( array( 's', 'paged', 'orderby', 'order' ), $uri );
			unset( $_GET['orderby'], $_GET['order'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Drops another table's sort args only; $_GET is restored below.
		}
		$_SERVER['REQUEST_URI'] = add_query_arg( 'wpl_list', self::LIST_ID, $list_uri );
		parent::display();
		$_SERVER['REQUEST_URI'] = $uri;
		$_GET                   = $get;
	}


	/**
	 * Number of items per page.
	 *
	 * @var int
	 * @since 3.0.0
	 */
	public $per_page = 10;

	/**
	 * Number of results found.
	 *
	 * @var int
	 * @since 3.0.0
	 */
	public $count = 0;

	/**
	 * options for month  filter
	 *
	 * @var int
	 * @since 2.16.0
	 */
	public $options = [];

	/**
	 * Total results.
	 *
	 * @var int
	 * @since 3.0.0
	 */
	public $total = 0;

	/**
	 * The arguments for the data set.
	 *
	 * @var array
	 * @since  3.0.0
	 */
	public $args = array();

	/**
	 * Get things started.
	 *
	 * @since 3.0.0
	 * @see   WP_List_Table::__construct()
	 */
	public function __construct() {
		global $status, $page;
		// Set parent defaults.
		parent::__construct(
			array(
				'singular' => __( 'User', 'gdpr-cookie-consent' ),
				'plural'   => __( 'Users', 'gdpr-cookie-consent' ),
				'ajax'     => false,
			)
		);
	}

	/**
	 * Show the search field.
	 *
	 * @param string $text     Label for the search box.
	 * @param string $input_id ID of the search box.
	 *
	 * @return void
	 * @since 3.0.0
	 */
	public function search_box( $text, $input_id ) {
		$input_id = $input_id . '-search-input';
		echo '<input type="hidden" name="wpl_list" value="' . esc_attr( self::LIST_ID ) . '" />';
	
		$order_by = $this->is_current_list() && isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.

		if ( '' !== $order_by && array_key_exists( $order_by, $this->get_sortable_columns() ) ) {
			echo '<input type="hidden" name="orderby" value="' . esc_attr( $order_by ) . '" />';
		}
		
		$order = $this->is_current_list() && isset( $_REQUEST['order'] ) ? strtolower( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.

		if ( in_array( $order, array( 'asc', 'desc' ), true ) ) {
			echo '<input type="hidden" name="order" value="' . esc_attr( $order ) . '" />';
		}
		$search = $this->get_search();
		?>
	
		<div class="search-and-export-container">
			<div class="search-box">
				<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>">
					<?php echo esc_html( $text ); ?>:
				</label>
				<input placeholder="Search Consent Logs using IP address" type="search" id="<?php echo esc_attr( $input_id ); ?>" name="wpl_cl_s" value="<?php echo esc_attr( $search ); ?>"/>
				<img id="search-logo-consent-log" v-on:click="submitConsentLogSearch" src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/vector.png'; ?>" alt="Search Logo">
			</div>
			<?php
				submit_button(
					$text,
					'button',
					false,
					false,
					array( 'ID' => 'search-submit-consent-log' )
				);
			?>
		</div>
		<?php
	}

	/**
	 * Gets the name of the primary column.
	 *
	 * @return string Name of the primary column.
	 * @since  3.0.0
	 * @access protected
	 */
	protected function get_primary_column_name() {
		return 'name';
	}

	/**
	 * This function renders most of the columns in the list table.
	 *
	 * @param array  $item Contains all the data of the customers.
	 * @param string $column_name The name of the column.
	 *
	 * @return string Column Name
	 * @since 3.0.0
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'resolved':
				$value = $item['resolved'] ? __( 'Resolved', 'gdpr-cookie-consent' ) : __( 'Open', 'gdpr-cookie-consent' );
				break;
			case 'wplconsentlogsip':
			case 'wplconsentlogsdates':
			case 'wplconsentlogscountry':
				$value = isset( $item[ $column_name ] ) ? gdpr_cookie_consent_esc_vue( $item[ $column_name ] ) : null;
				break;
			default:
				$value = isset( $item[ $column_name ] ) ? $item[ $column_name ] : null;
				break;
		}
		return apply_filters( 'wpl_dnsmpd_column_' . $column_name, $value, $item['ID'] );
	}

	/**
	 * Column name
	 *
	 * @param array $item Contains all the data of the customers.
	 *
	 * @return string
	 */
	public function column_name( $item ) {
		$name    = '#' . $item['ID'] . ' ';
		$name   .= ! empty( $item['name'] ) ? $item['name'] : '<em>' . __( 'Unnamed user', 'gdpr-cookie-consent' ) . '</em>';
		$actions = array(
			'resolve' => '<a href="' . admin_url( 'admin.php?page=gdpr-cookie-consent&action=resolve&id=' . $item['ID'] ) . '">' . __( 'Resolve', 'gdpr-cookie-consent' ) . '</a>',
			'delete'  => '<a href="' . admin_url( 'admin.php?page=gdpr-cookie-consent&action=delete&id=' . $item['ID'] ) . '">' . __( 'Delete', 'gdpr-cookie-consent' ) . '</a>',
		);

		return $name . $this->row_actions( $actions );
	}

	/**
	 * Retrieve the table columns
	 *
	 * @return array $columns Array of all the list table columns
	 * @since 3.0.0
	 */
	public function get_columns() {
		$columns = array(
			'cb'                    => '<input class="consent-log-cb" type="checkbox"/>',
			'wplconsentlogsip'      => __( 'IP Address', 'gdpr-cookie-consent' ),
			'wplconsentlogsdates'   => __( 'Visited Date', 'gdpr-cookie-consent' ),
			'wplconsentlogscountry' => __( 'Country', 'gdpr-cookie-consent' ),
			'wplconsentlogstatus'   => __( 'Consent Status', 'gdpr-cookie-consent' ),
		);
		if ( is_multisite() ) {
			$columns['wplconsentlogsforwarded'] = __( 'Forwarded From ', 'gdpr-cookie-consent' );
		}
		$columns['wplconsentlogspdf'] = __( 'Proof Of Consent', 'gdpr-cookie-consent' );
		return apply_filters( 'wpl_report_customer_columns', $columns );
	}
	/**
	 * Column name
	 *
	 * @param array $item Contains all the data of the customers.
	 *
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="consent-log-rep-%1$s_id-%2$s">Select Log</label><input id="consent-log-rep-%1$s_id-%2$s" type="checkbox" name="%1$s_id[]" value="%2$s" />',
			esc_attr( $this->_args['singular'] ),
			esc_attr( $item['ID'] )
		);
	}

	/**
	 * Get the sortable columns
	 *
	 * @return array Array of all the sortable columns
	 * @since 3.0.0
	 */
	public function get_sortable_columns() {
		return array(
			'request_date'            => array( 'request_date', true ),
			'wplconsentlogsip'        => array( 'wplconsentlogsip', true ),
			'region'                  => array( 'region', true ),
			'wplconsentlogsdates'     => array( 'wplconsentlogsdates', true ),
			'wplconsentlogscountry'   => array( 'wplconsentlogscountry', true ),
			'wplconsentlogstatus'     => array( 'wplconsentlogstatus', true ),
			'wplconsentlogsforwarded' => array( 'wplconsentlogsforwarded', true ),
			'wplconsentlogspdf'       => array( 'wplconsentlogspdf', true ),
		);
	}

	/**
	 * Outputs the reporting views
	 *
	 * @param string $which The context of the bulk actions. Default empty.
	 * @return void
	 * @since 3.0.0
	 */
	public function get_bulk_actions( $which = '' ) {

		$actions = array(
			'delete' => __( 'Delete', 'gdpr-cookie-consent' ),
		);
		// no user generated data is getting from the function.
		echo  $this->resolved_select();  // phpcs:ignore 
		return $actions; 
	}

	/**
	 * Process bulk actions
	 *
	 * @access      private
	 * @since       3.0.0
	 * @return      void
	 */
	public function process_bulk_action() {

		if ( ! $this->is_current_list() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$ids = isset( $_GET['user_id'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_GET['user_id'] ) ) ) : array();

		$action = $this->current_action();
		if ( ! $action ) {
			// If no action was found, check for action2 (bottom dropdown)
			$action2 = isset( $_GET['action2'] ) ? sanitize_text_field( wp_unslash( $_GET['action2'] ) ) : '';
			$action  = ( '' !== $action2 && '-1' !== $action2 ) ? $action2 : false;
		}
		if ( ! $action || ! $ids ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		if ( ! is_array( $ids ) ) {
			$ids = array( $ids );
		}

		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				$id = absint( $id );

				// Never touch anything outside this table's own post type.
				if ( ! $id || 'wplconsentlogs' !== get_post_type( $id ) ) {
					continue;
				}

				wp_delete_post( $id, true );

				$paged = isset( $_GET[ self::PAGED_ARG ] ) ? self::PAGED_ARG . '=' . intval( $_GET[ self::PAGED_ARG ] ) : '';
			}
		}
	}

	/**
	 * Retrieve the current page number
	 *
	 * @return int Current page number
	 * @since 3.0.0
	 */
	public function get_paged() {
		if ( null !== $this->clamped_paged ) {
			return $this->clamped_paged;
		}
		return isset( $_GET[ self::PAGED_ARG ] ) ? max( 1, absint( $_GET[ self::PAGED_ARG ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination arg, cast with absint().
	}

	/**
	 * Current page number for WP_List_Table, read from this table's own query arg.
	 *
	 * The Consent Logs table shares an admin page with other list tables, so it
	 * cannot use the core 'paged' arg without changing their page too.
	 *
	 * @return int
	 */
	public function get_pagenum() {
		$pagenum = $this->get_paged();
		if ( isset( $this->_pagination_args['total_pages'] ) && $pagenum > $this->_pagination_args['total_pages'] ) {
			$pagenum = $this->_pagination_args['total_pages'];
		}
		return max( 1, (int) $pagenum );
	}

	/**
	 * Store the pagination args before core validates them, so get_pagenum() can clamp an
	 * out-of-range page itself. Core would otherwise redirect using the 'paged' arg,
	 * which this table ignores, and loop.
	 *
	 * @param array $args Pagination args.
	 */
	protected function set_pagination_args( $args ) {
		$this->_pagination_args = $args;
		parent::set_pagination_args( $args );
	}

	/**
	 * Render core pagination, rewritten to use this table's own page query arg.
	 *
	 * @param string $which 'top' or 'bottom'.
	 */
	protected function pagination( $which ) {
		// Core builds the links from REQUEST_URI; drop our arg so the first-page link really goes to page 1.
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_SERVER['REQUEST_URI'] = remove_query_arg( self::PAGED_ARG, $request_uri );
		ob_start();
		parent::pagination( $which );
		$html                   = ob_get_clean();
		$_SERVER['REQUEST_URI'] = $request_uri;

		$html = preg_replace( '/([?&;])paged=/', '$1' . self::PAGED_ARG . '=', $html );
		echo preg_replace( '/name=([\'"])paged\\1/', 'name="' . self::PAGED_ARG . '"', $html ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup escaped by core.
	}

	/**
	 * Retrieves the search query string
	 *
	 * @return mixed string If search is present, false otherwise
	 * @since 3.0.0
	 */
	public function get_search() {
		return $this->is_current_list() && ! empty( $_GET['wpl_cl_s'] ) ? sanitize_text_field( wp_unslash( $_GET['wpl_cl_s'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter, sanitized; output escaped and queries prepared.
	}

	/**
	 * Generates a dropdown select for filtering by resolved dates.
	 *
	 * @return void
	 * @since 3.0.0
	 */
	public function resolved_select() {

		$options = $this->options;
		$months = [
			1 => 'January',
			2 => 'February',
			3 => 'March',
			4 => 'April',
			5 => 'May',
			6 => 'June',
			7 => 'July',
			8 => 'August',
			9 => 'September',
			10 => 'October',
			11 => 'November',
			12 => 'December'
		];
		// Loop through each post to extract creation dates and populate the options array
		foreach ( $options as $index => $option ) {
			if($option != "ALL Dates"){
				list($month, $year) = explode(' ', $option);
				$month = $months[(int)$month];
				$options[$index] = $month." ".$year;
			}
		}

		$selected = 0;
		if ( isset( $_GET['wpl_resolved_select'] ) ) {
			$selected = intval( $_GET['wpl_resolved_select'] );
		}

		?>
		<!-- submit the form on change  -->
		<script>
			document.addEventListener('DOMContentLoaded', function() {
				var resolvedSelect = document.getElementById('wpl_resolved_select_consent_log');
				if (resolvedSelect) {
					resolvedSelect.addEventListener('change', function() {
						document.getElementById('wpl-dnsmpd-filter-consent-log').submit();
					});
				}
			});
		</script>

		<?php

		echo '<select name="wpl_resolved_select" id="wpl_resolved_select_consent_log" class="wpl_resolved_select_filter">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . ( $selected == $value ? 'selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Build all the reports data
	 *
	 * @return array $reports_data All the data for customer reports.
	 * @global object $wpdb Used to query the database using the WordPress.
	 *                      Database API
	 * @since 3.0.0
	 */
	public function reports_data() {

		$data    = array();
		$paged   = $this->get_paged();
		$offset  = $this->per_page * ( $paged - 1 );
		$search  = $this->get_search();
		$order   = $this->is_current_list() && isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
		$orderby = $this->is_current_list() && isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'id'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.

		$args = array(
			'number'  => $this->per_page,
			'offset'  => $offset,
			'order'   => $order,
			'orderby' => $orderby,
			'search'  => $search,
		);

		if ( is_email( $search ) ) {
			$args['email'] = $search;
		} else {
			$args['name'] = $search;
		}

		$options = array();

		global $wpdb;
		$post_type = 'wplconsentlogs';

		$months = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT YEAR( post_date ) AS year, MONTH( post_date ) AS month
					FROM $wpdb->posts
					WHERE post_type = %s
					ORDER BY post_date DESC",
					$post_type
				)
			);
		foreach ( $months as $month ) {
			$options[] = "{$month->month} {$month->year}";
		}

		// Add an 'ALL Dates' option at the beginning of the array
		array_unshift( $options, __( 'ALL Dates', 'gdpr-cookie-consent' ) );

		$resolved_select = isset( $_GET['wpl_resolved_select'] ) ? sanitize_text_field( wp_unslash( $_GET['wpl_resolved_select'] ) ) : '';

		if ( '' !== $resolved_select && isset( $options[ $resolved_select ] ) ) {
			$args['month'] = $options[ $resolved_select ];
		}
		$this->options = $options;

		$this->args = $args;

		$requests = $this->get_requests( $args );
		
		if ( $requests ) {
			foreach ( $requests as $request ) {
				$data[] = array(
					'ID'                      => $request['ID'],
					'wplconsentlogsip'        => $request['wplconsentlogsip'],
					'wplconsentlogsdates'     => $request['wplconsentlogsdates'],
					'wplconsentlogscountry'   => $request['wplconsentlogscountry'],
					'wplconsentlogstatus'     => $request['wplconsentlogstatus'],
					'wplconsentlogsforwarded' => $request['wplconsentlogsforwarded'] ?? null,
					'wplconsentlogspdf'       => $request['wplconsentlogspdf'],
				);
			}
		}
		return apply_filters( 'wpl_datarequest_data', $data );
	}

	/**
	 * Prepare items for the table
	 *
	 * @return void
	 */
	public function prepare_items() {
		$columns  = $this->get_columns();
		$hidden   = array(); // No hidden columns .
		$sortable = $this->get_sortable_columns();
		$this->process_bulk_action();
		$this->_column_headers = array( $columns, $hidden, $sortable );
		$this->items           = $this->reports_data();
		$this->total           = $this->count_requests();
		$total_pages           = $this->per_page ? ceil( (int) $this->total / (int) $this->per_page ) : 1;
		// An out-of-range page (e.g. a stale link after deletions) shows the last page, not an empty one.
		if ( $total_pages > 0 && $this->get_paged() > $total_pages ) {
			$this->clamped_paged = (int) $total_pages;
			$this->items         = $this->reports_data();
		}
		$this->set_pagination_args(
			array(
				'total_items' => $this->total,
				'per_page'    => $this->per_page,
				'total_pages' => $total_pages,
			)
		);
	}

	/**
	 * Count the number of users.
	 *
	 * @return int
	 */
	public function count_requests() {
		$args = array(
			'post_type'      => 'wplconsentlogs',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 1,
		);

		$search = $this->get_search();
		if ( $search ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_wplconsentlogs_ip',
					'value'   => $search,
					'compare' => 'LIKE',
				),
			);
		}

		$month_year = isset( $this->args['month'] ) ? $this->args['month'] : '';
		if ( '' !== $month_year ) {
			$parts = explode( ' ', $month_year );
			if ( 2 === count( $parts ) && (int) $parts[0] >= 1 && (int) $parts[0] <= 12 ) {
				$args['date_query'] = array(
					array(
						'month' => (int) $parts[0],
						'year'  => (int) $parts[1],
					),
				);
			}
		}

		$query = new WP_Query( $args );
		return (int) $query->found_posts;
	}
	/**
	 * Decode a stored wpl_user_preference value into a clean {key:"yes"|"no"} JSON string.
	 * Strips anything not on the allowlist.
	 *
	 * @param string $raw Stored preference value.
	 * @return string JSON object string, e.g. {"necessary":"yes"} or {}.
	 */
	private function wplcl_clean_preferences( $raw ) {
		$raw = (string) $raw;

		// Fully decode HTML entities (handles single- and double-encoding).
		$prev = null;
		while ( $raw !== $prev ) {
			$prev = $raw;
			$raw  = html_entity_decode( $raw, ENT_QUOTES );
		}

		$arr = json_decode( $raw, true );
		if ( ! is_array( $arr ) ) {
			$arr = array();
		}

		// Allowlist + normalize to yes/no only.
		$allowed = array( 'necessary', 'analytics', 'marketing', 'preferences', 'unclassified' );
		$clean   = array();
		foreach ( $allowed as $key ) {
			if ( isset( $arr[ $key ] ) ) {
				$clean[ $key ] = ( 'yes' === $arr[ $key ] ) ? 'yes' : 'no';
			}
		}

		return wp_json_encode( (object) $clean ); // Always valid JSON, never empty-string.
	}
	/**
	 * Get users.
	 *
	 * @param array $args {
	 *     Optional. Array of parameters for retrieving requests.
	 *
	 *     @type int    $number Number of requests to retrieve. Default is 10.
	 *     @type int    $offset Offset for pagination. Default is 0.
	 *     @type string $search Search term for filtering requests. Default is an empty string.
	 *     @type int    $month  Month for filtering requests. Default is 0 (no specific month).
	 * }
	 * @return array Array of requests.
	 */
	public function get_requests( $args ) {
		global $post;
		$number = isset( $args['number'] ) ? intval( $args['number'] ) : 10;
		$offset = isset( $args['offset'] ) ? intval( $args['offset'] ) : 0;
		$search = isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '';
		$month_year  = isset( $args['month'] ) ? $args['month'] : '0 0000';
		list($month, $year) = explode(' ', $month_year);
		$month = (int)$month;
		$year = (int)$year;
		$tcString = '';
		$acString = '';
		$the_options         = Gdpr_Cookie_Consent::gdpr_get_settings();
		
		$post_args = array(
			'post_type'      => 'wplconsentlogs',
			'posts_per_page' => $number,
			'offset'         => $offset,
			'post_status'    => 'publish', // Retrieve all posts.
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'meta_query'     => array(),
		);
		// search on the basis of IP.
		if ( ! empty( $search ) ) {
			$post_args['meta_query'][] = array(
				'key'     => '_wplconsentlogs_ip',
				'value'   => $search,
				'compare' => 'LIKE',
			);
		}

		if ( $month >= 1 && $month <= 12 ) {
			$post_args['date_query'] = array(
				array(
					'month' => $month,
					'year'  => $year
				),
			);
		}

		$custom_posts     = get_posts( $post_args );
		$all_consent_data = array(); // Initialize the $data array.

		// consent forwarding.

		if ( ! is_multisite() ) {
			foreach ( $custom_posts as $custom_post ) {

				setup_postdata( $custom_post ); // Setup post data for each post.

				$post_id = $custom_post->ID;

				// Fetch specific values from post meta using keys.
				$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip', true );

				$wplconsentlogs_country = get_post_meta( $post_id, '_wplconsentlogs_country', true );

				if ( empty( $wplconsentlogs_country ) ) {
					$wplconsentlogs_country = 'Unknown';
				}

				// date.
				$content_post = get_post( $post_id );

				$time_utc      = $content_post->post_date_gmt;
				$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
				$tz_string     = wp_timezone_string();
				$timezone      = new DateTimeZone( $tz_string );
				$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
				$wplconsentlogstatus = '';
				$consent_status = '';
				$preferencesDecoded = '';
				if ( $content_post ) {
					$wplconsentlogs_dates = $local_time;
				}

				// consent status.

				$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details', true );

				if ( $wplconsentlogs_details ) {
					$cookies = $wplconsentlogs_details;
					$new_consent_status =false;
					$wpl_viewed_cookie   = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';
					$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? $cookies['wpl_user_preference'] : '';
					$wpl_optout_cookie   = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

					if ( $wpl_user_preference ) {

						$decodedText               = html_entity_decode( $wpl_user_preference );
						$wpl_user_preference_array = json_decode( $decodedText, true );

						$allYes = true; // Initialize a flag variable.

						if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

							foreach ( $wpl_user_preference_array as $value ) {
								if ( $value === 'no' ) {
									$allYes = false; // If any element is 'no', set the flag to false.
									break;
								}
							}
						}
						$new_consent_status = $allYes ? true : false;
					}
					if($wpl_viewed_cookie == 'unset'){
						$wplconsentlogstatus =  '<div style="color: #B8B491;font-weight:500;">' . esc_html('Bypassed', 'gdpr-cookie-consent') . '</div>';
					}
					else if ( $wpl_optout_cookie == 'yes' || $wpl_viewed_cookie == 'no' ) {
						$wplconsentlogstatus = '<div style="color: #B42318;font-weight:500;">' . esc_html( 'Rejected', 'gdpr-cookie-consent' ) . '</div>';
					} elseif ( $new_consent_status || $wpl_optout_cookie == 'no' ) {
						$wplconsentlogstatus = '<div style="color: #15803D;font-weight:500;">' . esc_html( 'Approved', 'gdpr-cookie-consent' ) . '</div>';
					} else {
						$wplconsentlogstatus = '<div style="color: #DB6200;font-weight:500;">' . esc_html( 'Partially Accepted', 'gdpr-cookie-consent' ) . '</div>';
					}
				}
				$siteaddress = null;
				// pdfs.

				$custom       = get_post_custom( $post_id );
				$content_post = get_post( $post_id );
				if ( $content_post ) {
					$time_utc      = $content_post->post_date_gmt;
					$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
					$tz_string     = wp_timezone_string();
					$timezone      = new DateTimeZone( $tz_string );
					$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
				}

				if ( isset( $custom['_wplconsentlogs_ip'][0] ) ) {
					$cookies    = unserialize( $custom['_wplconsentlogs_details'][0] );
					$ip_address = $custom['_wplconsentlogs_ip'][0];

					$viewed_cookie = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';

					$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? json_decode( $cookies['wpl_user_preference'] ) : '';
					$optout_cookie = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';
					$tcString      = isset($cookies['wpl_tc_string']) ?  $cookies['wpl_tc_string'] : '';
					$acString	   = isset($cookies['Additional_Consent_String']) ?  $cookies['Additional_Consent_String'] : '';
					$consent_status            = 'Unknown';
					// Decode HTML entities BEFORE json_decode — json_decode fails on &quot; etc.
					$raw_preference            = isset( $cookies['wpl_user_preference'] ) ? (string) $cookies['wpl_user_preference'] : '';					
					$preferencesDecoded = $this->wplcl_clean_preferences($raw_preference);
					$wpl_user_preference_array = json_decode( $preferencesDecoded, true );
					if ( ! is_array( $wpl_user_preference_array ) ) {
						$wpl_user_preference_array = array();
					}
					

					$allYes = true; // Initialize a flag variable.

					if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

						foreach ( $wpl_user_preference_array as $value ) {
							if ( $value === 'no' ) {
								$allYes = false; // If any element is 'no', set the flag to false.
								break;
							}
						}
					}
					$new_consent_status = $allYes ? true : false;

					if($viewed_cookie == 'unset'){
						$consent_status = 'Bypassed';
					}
					else if ( $optout_cookie == 'yes' || $viewed_cookie == 'no' ) {
						$consent_status = 'Rejected';
					} else {
						if ( $optout_cookie == 'no' ){
							$consent_status = 'Approved';
						} else {
							$consent_status = $allYes ? 'Approved' : 'Partially Accepted';
						}
					}
				}

				$scanner          = new Gdpr_Cookie_Consent_Cookie_Scanner();
				$scan_cookie_list = $scanner->get_scan_cookie_list();
				$custom_cookies = ( new Gdpr_Cookie_Consent_Cookie_Custom() )->get_post_cookie_list( 0, 0 );
				$scan_cookie_list['data'] = array_merge( $scan_cookie_list['data'], $custom_cookies['data'] );

				ob_start();
				?>
				<div class="download-pdf-button">
					<a href="#compliance_records#consent_logs" onclick="generatePDF(
					'<?php echo esc_js( addslashes( $local_time ) ); ?>',
					'<?php echo esc_js( isset( $custom['_wplconsentlogs_ip'][0] ) ? esc_attr( $custom['_wplconsentlogs_ip'][0] ) : 'Unknown' ); ?>',
					'<?php echo esc_js( isset( $wplconsentlogs_country ) ? esc_attr( $wplconsentlogs_country ) : 'Unknown' ); ?>',
					'<?php echo esc_js( $consent_status ); ?>',
					'<?php echo esc_js( $tcString ); ?>',
					'<?php echo esc_js( $acString ); ?>',
					'<?php echo esc_js( $siteaddress ); ?>',
					'<?php echo esc_js( $preferencesDecoded ); ?>',
					'<?php echo esc_js( wp_json_encode( $scan_cookie_list ) ); ?>'
					)">Download</a>
				</div>
				<?php

				$wplconsentlogspdf = ob_get_clean();

				// all data for table.
				$all_consent_data[] = array(
					'ID'                    => $post_id,
					'wplconsentlogsip'      => $wplconsentlogs_ip,
					'wplconsentlogsdates'   => $wplconsentlogs_dates,
					'wplconsentlogscountry' => $wplconsentlogs_country,
					'wplconsentlogstatus'   => $wplconsentlogstatus,
					'wplconsentlogspdf'     => $wplconsentlogspdf,
				);
			}
		} else {
			foreach ( $custom_posts as $custom_post ) {
				$curentid            = get_current_blog_id();
				$custom              = get_post_custom();
				$siteurl             = site_url();
				$siteurl             = trailingslashit( $siteurl );
				$forwarded_site_url  = isset( $custom['_wplconsentlogs_siteurl_cf'][0] ) ? $custom['_wplconsentlogs_siteurl_cf'][0] : '';
				$is_consent_status   = isset( $custom['_wplconsentlogs_consent_forward_cf'][0] ) ? $custom['_wplconsentlogs_consent_forward_cf'][0] : '';
				$forwarded_site_url1 = isset( $custom['_wplconsentlogs_siteurl'][0] ) ? $custom['_wplconsentlogs_siteurl'][0] : '';
				$is_consent_status1  = isset( $custom['_wplconsentlogs_consent_forward'][0] ) ? $custom['_wplconsentlogs_consent_forward'][0] : '';

				setup_postdata( $custom_post ); // Setup post data for each post.
				$post_id = $custom_post->ID;

				if ( $siteurl == $forwarded_site_url1 && $is_consent_status1 != true ) {
					// Fetch specific values from post meta using keys.
					$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip', true );

					$wplconsentlogs_country = get_post_meta( $post_id, '_wplconsentlogs_country', true );

					if ( empty( $wplconsentlogs_country ) ) {
						$wplconsentlogs_country = 'Unknown';
					}

					// date.
					$content_post = get_post( $post_id );

					$time_utc      = $content_post->post_date_gmt;
					$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
					$tz_string     = wp_timezone_string();
					$timezone      = new DateTimeZone( $tz_string );
					$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );

					if ( $content_post ) {
						$wplconsentlogs_dates = $local_time;
					}

					// consent status.

					$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details', true );

					if ( $wplconsentlogs_details ) {
						$cookies = $wplconsentlogs_details;

						$wpl_viewed_cookie   = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';
						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? $cookies['wpl_user_preference'] : '';
						$wpl_optout_cookie   = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						if ( $wpl_user_preference ) {

							$decodedText               = html_entity_decode( $wpl_user_preference );
							$wpl_user_preference_array = json_decode( $decodedText, true );

							$allYes = true; // Initialize a flag variable.

							if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

								foreach ( $wpl_user_preference_array as $value ) {
									if ( $value === 'no' ) {
										$allYes = false; // If any element is 'no', set the flag to false.
										break;
									}
								}
							}
							$new_consent_status = $allYes ? true : false;
						}

						if($wpl_viewed_cookie == 'unset'){
							$wplconsentlogstatus =  '<div style="color: #B8B491;font-weight:500;">' . esc_html('Bypassed', 'gdpr-cookie-consent') . '</div>';
						}
						else if ( $wpl_optout_cookie == 'yes' || $wpl_viewed_cookie == 'no' ) {
							$wplconsentlogstatus = '<div style="color: #B42318;font-weight:500;">' . esc_html( 'Rejected', 'gdpr-cookie-consent' ) . '</div>';
						} elseif ( $new_consent_status ) {

							$wplconsentlogstatus = '<div style="color: #15803D;font-weight:500;">' . esc_html( 'Approved', 'gdpr-cookie-consent' ) . '</div>';
						} else {
							$wplconsentlogstatus = '<div style="color: #DB6200;font-weight:500;">' . esc_html( 'Partially Accepted', 'gdpr-cookie-consent' ) . '</div>';
						}
					}
					if ( $siteurl == $forwarded_site_url1 ) {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $siteurl ) . '</div>';
					} else {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $forwarded_site_url1 ) . '</div>';
					}
					if ( $siteurl !== $forwarded_site_url1 ) {
						$siteaddress = $forwarded_site_url1;
					} else {
						$siteaddress = $siteurl;
					}
					// pdfs.

					$custom       = get_post_custom( $post_id );
					$content_post = get_post( $post_id );
					if ( $content_post ) {
						$time_utc      = $content_post->post_date_gmt;
						$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
						$tz_string     = wp_timezone_string();
						$timezone      = new DateTimeZone( $tz_string );
						$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
					}

					if ( isset( $custom['_wplconsentlogs_ip'][0] ) ) {
						$cookies    = unserialize( $custom['_wplconsentlogs_details'][0] );
						$ip_address = $custom['_wplconsentlogs_ip'][0];

						$viewed_cookie = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';

						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? json_decode( $cookies['wpl_user_preference'] ) : '';

						$optout_cookie = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						$consent_status            = 'Unknown';
						$preferencesDecoded        = ''; // Initialize with an empty string or an appropriate default value.
						// Decode HTML entities BEFORE json_decode — json_decode fails on &quot; etc.
						$raw_preference            = isset( $cookies['wpl_user_preference'] ) ? (string) $cookies['wpl_user_preference'] : '';					
						$preferencesDecoded = $this->wplcl_clean_preferences($raw_preference);
						$wpl_user_preference_array = json_decode( $preferencesDecoded, true );
						if ( ! is_array( $wpl_user_preference_array ) ) {
							$wpl_user_preference_array = array();
						}

						$allYes = true; // Initialize a flag variable.

						if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

							foreach ( $wpl_user_preference_array as $value ) {
								if ( $value === 'no' ) {
									$allYes = false; // If any element is 'no', set the flag to false.
									break;
								}
							}
						}
						$new_consent_status = $allYes ? true : false;

						if($viewed_cookie == 'unset'){
							$consent_status = 'Bypassed';
						}
						else if ( $optout_cookie == 'yes' || $viewed_cookie == 'no' ) {
							$consent_status = 'Rejected';
						} else {
							$consent_status = $allYes ? 'Approved' : 'Partially Accepted';
						}
					}

					ob_start();
					?>
					<div class="download-pdf-button">
						<a href="#compliance_records#consent_logs" onclick="generatePDF(
							'<?php echo esc_js( addslashes( $local_time ) ); ?>',
							'<?php echo esc_js( isset( $custom['_wplconsentlogs_ip'][0] ) ? esc_attr( $custom['_wplconsentlogs_ip'][0] ) : 'Unknown' ); ?>',
							'<?php echo esc_js( isset( $wplconsentlogs_country ) ? esc_attr( $wplconsentlogs_country ) : 'Unknown' ); ?>',
							'<?php echo esc_js( $consent_status ); ?>',
							'<?php echo esc_js( $tcString ); ?>',
							'<?php echo esc_js( $acString ); ?>',
							'<?php echo esc_js( $siteaddress ); ?>',
							'<?php echo esc_js( $preferencesDecoded ); ?>',
							)">Download</a>
					</div>
					<?php

					$wplconsentlogspdf = ob_get_clean();

					// all data for table.
					$all_consent_data[] = array(
						'ID'                      => $post_id,
						'wplconsentlogsip'        => $wplconsentlogs_ip,
						'wplconsentlogsdates'     => $wplconsentlogs_dates,
						'wplconsentlogscountry'   => $wplconsentlogs_country,
						'wplconsentlogstatus'     => $wplconsentlogstatus,
						'wplconsentlogsforwarded' => $wplconsentlogsforwarded,
						'wplconsentlogspdf'       => $wplconsentlogspdf,
					);
				} elseif ( $siteurl !== $forwarded_site_url && $is_consent_status == true ) {
					// Fetch specific values from post meta using keys.
					$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip_cf', true );

					$wplconsentlogs_country = get_post_meta( $post_id, '_wplconsentlogs_country_cf', true );

					if ( empty( $wplconsentlogs_country ) ) {
						$wplconsentlogs_country = 'Unknown';
					}

					// date.
					$content_post = get_post( $post_id );

					$time_utc      = $content_post->post_date_gmt;
					$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
					$tz_string     = wp_timezone_string();
					$timezone      = new DateTimeZone( $tz_string );
					$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );

					if ( $content_post ) {
						$wplconsentlogs_dates = $local_time;
					}

					// consent status.

					$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details_cf', true );

					if ( $wplconsentlogs_details ) {
						$cookies = $wplconsentlogs_details;

						$wpl_viewed_cookie   = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';
						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? $cookies['wpl_user_preference'] : '';
						$wpl_optout_cookie   = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						if ( $wpl_user_preference ) {

							$decodedText               = html_entity_decode( $wpl_user_preference );
							$wpl_user_preference_array = json_decode( $decodedText, true );

							$allYes = true; // Initialize a flag variable.

							if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

								foreach ( $wpl_user_preference_array as $value ) {
									if ( $value === 'no' ) {
										$allYes = false; // If any element is 'no', set the flag to false.
										break;
									}
								}
							}
							$new_consent_status = $allYes ? true : false;
						}

						if($wpl_viewed_cookie == 'unset'){
							$wplconsentlogstatus =  '<div style="color: #B8B491;font-weight:500;">' . esc_html('Bypassed', 'gdpr-cookie-consent') . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>'.'</div>';
						}
						else if ( $wpl_optout_cookie == 'yes' || $wpl_viewed_cookie == 'no' ) {
							$wplconsentlogstatus = '<div style="color: #B42318;font-weight:500;">' . esc_html( 'Rejected', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						} elseif ( $new_consent_status ) {

							$wplconsentlogstatus = '<div style="color: #15803D;font-weight:500;">' . esc_html( 'Approved', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						} else {
							$wplconsentlogstatus = '<div style="color: #DB6200;font-weight:500; ">' . esc_html( 'Partially Accepted', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						}
					}
					if ( $siteurl == $forwarded_site_url ) {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $siteurl ) . '</div>';
					} else {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $forwarded_site_url ) . '</div>';
					}
					if ( $siteurl !== $forwarded_site_url ) {
						$siteaddress = $forwarded_site_url;
					} else {
						$siteaddress = $siteurl;
					}
					// pdfs.

					$custom       = get_post_custom( $post_id );
					$content_post = get_post( $post_id );
					if ( $content_post ) {
						$time_utc      = $content_post->post_date_gmt;
						$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
						$tz_string     = wp_timezone_string();
						$timezone      = new DateTimeZone( $tz_string );
						$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
					}

					if ( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ) {
						$cookies    = unserialize( $custom['_wplconsentlogs_details_cf'][0] );
						$ip_address = $custom['_wplconsentlogs_ip_cf'][0];

						$viewed_cookie = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';

						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? json_decode( $cookies['wpl_user_preference'] ) : '';

						$optout_cookie = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						$consent_status            = 'Unknown';
						$preferencesDecoded        = ''; // Initialize with an empty string or an appropriate default value.
						// Decode HTML entities BEFORE json_decode — json_decode fails on &quot; etc.
						$raw_preference            = isset( $cookies['wpl_user_preference'] ) ? (string) $cookies['wpl_user_preference'] : '';					
						$preferencesDecoded = $this->wplcl_clean_preferences($raw_preference);
						$wpl_user_preference_array = json_decode( $preferencesDecoded, true );
						if ( ! is_array( $wpl_user_preference_array ) ) {
							$wpl_user_preference_array = array();
						}

						$allYes = true; // Initialize a flag variable.

						if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

							foreach ( $wpl_user_preference_array as $value ) {
								if ( $value === 'no' ) {
									$allYes = false; // If any element is 'no', set the flag to false.
									break;
								}
							}
						}
						$new_consent_status = $allYes ? true : false;

						if($viewed_cookie == 'unset'){
							$consent_status = 'Bypassed ( Forwarded )';
						}
						else if ( $optout_cookie == 'yes' || $viewed_cookie == 'no' ) {
							$consent_status = 'Rejected ( Forwarded ) ';
						} else {
							$consent_status = $allYes ? 'Approved ( Forwarded ) ' : 'Partially Accepted ( Forwarded ) ';
						}
					}

					ob_start();
					?>
					<div class="download-pdf-button">
						<a href="#compliance_records#consent_logs" onclick="generatePDF(
						'<?php echo esc_js( addslashes( $local_time ) ); ?>',
						'<?php echo esc_js( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ? esc_attr( $custom['_wplconsentlogs_ip_cf'][0] ) : 'Unknown' ); ?>',
						'<?php echo esc_js( isset( $wplconsentlogs_country ) ? esc_attr( $wplconsentlogs_country ) : 'Unknown' ); ?>',
						'<?php echo esc_js( $consent_status ); ?>',
						'<?php echo esc_js( $tcString ); ?>',
						'<?php echo esc_js( $acString ); ?>',
						'<?php echo esc_js( $siteaddress ); ?>',
						'<?php echo esc_js( $preferencesDecoded ); ?>',
						)">Download</a>
					</div>
					<?php

					$wplconsentlogspdf = ob_get_clean();

					// all data for table.
					$all_consent_data[] = array(
						'ID'                      => $post_id,
						'wplconsentlogsip'        => $wplconsentlogs_ip,
						'wplconsentlogsdates'     => $wplconsentlogs_dates,
						'wplconsentlogscountry'   => $wplconsentlogs_country,
						'wplconsentlogstatus'     => $wplconsentlogstatus,
						'wplconsentlogsforwarded' => $wplconsentlogsforwarded,
						'wplconsentlogspdf'       => $wplconsentlogspdf,
					);
				} elseif ( $siteurl == $forwarded_site_url && $is_consent_status == true ) {
					// Fetch specific values from post meta using keys.
					$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip_cf', true );

					$wplconsentlogs_country = get_post_meta( $post_id, '_wplconsentlogs_country_cf', true );

					if ( empty( $wplconsentlogs_country ) ) {
						$wplconsentlogs_country = 'Unknown';
					}

					// date.
					$content_post = get_post( $post_id );

					$time_utc      = $content_post->post_date_gmt;
					$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
					$tz_string     = wp_timezone_string();
					$timezone      = new DateTimeZone( $tz_string );
					$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );

					if ( $content_post ) {
						$wplconsentlogs_dates = $local_time;
					}

					// consent status.

					$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details_cf', true );

					if ( $wplconsentlogs_details ) {
						$cookies = $wplconsentlogs_details;

						$wpl_viewed_cookie   = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';
						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? $cookies['wpl_user_preference'] : '';
						$wpl_optout_cookie   = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						if ( $wpl_user_preference ) {

							$decodedText               = html_entity_decode( $wpl_user_preference );
							$wpl_user_preference_array = json_decode( $decodedText, true );

							$allYes = true; // Initialize a flag variable.

							if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

								foreach ( $wpl_user_preference_array as $value ) {
									if ( $value === 'no' ) {
										$allYes = false; // If any element is 'no', set the flag to false.
										break;
									}
								}
							}
							$new_consent_status = $allYes ? true : false;
						}

						if($wpl_viewed_cookie == 'unset'){
							$wplconsentlogstatus =  '<div style="color: #B8B491;font-weight:500;">' . esc_html('Bypassed', 'gdpr-cookie-consent') . '</div>';
						}
						else if ( $wpl_optout_cookie == 'yes' || $wpl_viewed_cookie == 'no' ) {
							$wplconsentlogstatus = '<div style="color:#B42318;font-weight:500;">' . esc_html( 'Rejected', 'gdpr-cookie-consent' ) . '</div>';
						} elseif ( $new_consent_status ) {

							$wplconsentlogstatus = '<div style="color: #15803D;font-weight:500;">' . esc_html( 'Approved', 'gdpr-cookie-consent' ) . '</div>';
						} else {
							$wplconsentlogstatus = '<div style="color: #DB6200;font-weight:500;">' . esc_html( 'Partially Accepted', 'gdpr-cookie-consent' ) . '</div>';
						}
					}
					if ( $siteurl == $forwarded_site_url ) {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $siteurl ) . '</div>';
					} else {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $forwarded_site_url ) . '</div>';
					}
					if ( $siteurl !== $forwarded_site_url ) {
						$siteaddress = $forwarded_site_url;
					} else {
						$siteaddress = $siteurl;
					}

					// pdfs.
					$custom       = get_post_custom( $post_id );
					$content_post = get_post( $post_id );
					if ( $content_post ) {
						$time_utc      = $content_post->post_date_gmt;
						$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
						$tz_string     = wp_timezone_string();
						$timezone      = new DateTimeZone( $tz_string );
						$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
					}

					if ( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ) {
						$cookies    = unserialize( $custom['_wplconsentlogs_details_cf'][0] );
						$ip_address = $custom['_wplconsentlogs_ip_cf'][0];

						$viewed_cookie = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';

						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? json_decode( $cookies['wpl_user_preference'] ) : '';

						$optout_cookie = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						$consent_status            = 'Unknown';
						// Decode HTML entities BEFORE json_decode — json_decode fails on &quot; etc.
						$raw_preference            = isset( $cookies['wpl_user_preference'] ) ? (string) $cookies['wpl_user_preference'] : '';					
						$preferencesDecoded = $this->wplcl_clean_preferences($raw_preference);
						$wpl_user_preference_array = json_decode( $preferencesDecoded, true );
						if ( ! is_array( $wpl_user_preference_array ) ) {
							$wpl_user_preference_array = array();
						}

						$allYes = true; // Initialize a flag variable.

						if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

							foreach ( $wpl_user_preference_array as $value ) {
								if ( $value === 'no' ) {
									$allYes = false; // If any element is 'no', set the flag to false.
									break;
								}
							}
						}
						$new_consent_status = $allYes ? true : false;

						if($viewed_cookie == 'unset'){
							$consent_status = 'Bypassed';
						}
						else if ( $optout_cookie == 'yes' || $viewed_cookie == 'no' ) {
							$consent_status = 'Rejected';
						} else {
							$consent_status = $allYes ? 'Approved' : 'Partially Accepted';
						}
					}

					ob_start();
					?>
					<div class="download-pdf-button">
						<a href="#compliance_records#consent_logs" onclick="generatePDF(
							'<?php echo esc_js( addslashes( $local_time ) ); ?>',
							'<?php echo esc_js( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ? esc_attr( $custom['_wplconsentlogs_ip_cf'][0] ) : 'Unknown' ); ?>',
							'<?php echo esc_js( isset( $wplconsentlogs_country ) ? esc_attr( $wplconsentlogs_country ) : 'Unknown' ); ?>',
							'<?php echo esc_js( $consent_status ); ?>',
							'<?php echo esc_js( $tcString ); ?>',
							'<?php echo esc_js( $acString ); ?>',
							'<?php echo esc_js( $siteaddress ); ?>',
							'<?php echo esc_js( $preferencesDecoded ); ?>',
							)">Download</a>
					</div>
					<?php

					$wplconsentlogspdf = ob_get_clean();

					// all data for table.
					$all_consent_data[] = array(
						'ID'                      => $post_id,
						'wplconsentlogsip'        => $wplconsentlogs_ip,
						'wplconsentlogsdates'     => $wplconsentlogs_dates,
						'wplconsentlogscountry'   => $wplconsentlogs_country,
						'wplconsentlogstatus'     => $wplconsentlogstatus,
						'wplconsentlogsforwarded' => $wplconsentlogsforwarded,
						'wplconsentlogspdf'       => $wplconsentlogspdf,
					);
				} else {
					// Fetch specific values from post meta using keys.
					$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip_cf', true );

					$wplconsentlogs_country = get_post_meta( $post_id, '_wplconsentlogs_country_cf', true );

					if ( empty( $wplconsentlogs_country ) ) {
						$wplconsentlogs_country = 'Unknown';
					}

					// date.
					$content_post = get_post( $post_id );

					$time_utc      = $content_post->post_date_gmt;
					$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
					$tz_string     = wp_timezone_string();
					$timezone      = new DateTimeZone( $tz_string );
					$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );

					if ( $content_post ) {
						$wplconsentlogs_dates = $local_time;
					}

					// consent status.

					$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details_cf', true );

					if ( $wplconsentlogs_details ) {
						$cookies = $wplconsentlogs_details;

						$wpl_viewed_cookie   = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';
						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? $cookies['wpl_user_preference'] : '';
						$wpl_optout_cookie   = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						if ( $wpl_user_preference ) {

							$decodedText               = html_entity_decode( $wpl_user_preference );
							$wpl_user_preference_array = json_decode( $decodedText, true );

							$allYes = true; // Initialize a flag variable.

							if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

								foreach ( $wpl_user_preference_array as $value ) {
									if ( $value === 'no' ) {
										$allYes = false; // If any element is 'no', set the flag to false.
										break;
									}
								}
							}
							$new_consent_status = $allYes ? true : false;
						}

						if($wpl_viewed_cookie == 'unset'){
							$wplconsentlogstatus =  '<div style="color: #B8B491;font-weight:500;">' . esc_html('Bypassed', 'gdpr-cookie-consent') . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>'.'</div>';
						}
						else if ( $wpl_optout_cookie == 'yes' || $wpl_viewed_cookie == 'no' ) {
							$wplconsentlogstatus = '<div style="color: #B42318;font-weight:500;">' . esc_html( 'Rejected', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						} elseif ( $new_consent_status ) {

							$wplconsentlogstatus = '<div style="color: #15803D;font-weight:500;">' . esc_html( 'Approved', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						} else {
							$wplconsentlogstatus = '<div style="color: #DB6200;font-weight:500;">' . esc_html( 'Partially Accepted', 'gdpr-cookie-consent' ) . '<div style="color: orange;">' . esc_html( '( Forwarded )', 'gdpr-cookie-consent' ) . '</div>' . '</div>';
						}
					}
					if ( $siteurl == $forwarded_site_url ) {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $siteurl ) . '</div>';
					} else {
						$wplconsentlogsforwarded = '<div style="color:#0073AA;">' . esc_html( $forwarded_site_url ) . '</div>';
					}
					if ( $siteurl !== $forwarded_site_url ) {
						$siteaddress = $forwarded_site_url;
					} else {
						$siteaddress = $siteurl;
					}
					// pdfs.

					$custom       = get_post_custom( $post_id );
					$content_post = get_post( $post_id );
					if ( $content_post ) {
						$time_utc      = $content_post->post_date_gmt;
						$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
						$tz_string     = wp_timezone_string();
						$timezone      = new DateTimeZone( $tz_string );
						$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
					}

					if ( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ) {
						$cookies    = unserialize( $custom['_wplconsentlogs_details_cf'][0] );
						$ip_address = $custom['_wplconsentlogs_ip_cf'][0];

						$viewed_cookie = isset( $cookies['wpl_viewed_cookie'] ) ? $cookies['wpl_viewed_cookie'] : '';

						$wpl_user_preference = isset( $cookies['wpl_user_preference'] ) ? json_decode( $cookies['wpl_user_preference'] ) : '';

						$optout_cookie = isset( $cookies['wpl_optout_cookie'] ) ? $cookies['wpl_optout_cookie'] : '';

						$consent_status            = 'Unknown';
						// Decode HTML entities BEFORE json_decode — json_decode fails on &quot; etc.
						$raw_preference            = isset( $cookies['wpl_user_preference'] ) ? (string) $cookies['wpl_user_preference'] : '';					
						$preferencesDecoded = $this->wplcl_clean_preferences($raw_preference);
						$wpl_user_preference_array = json_decode( $preferencesDecoded, true );
						if ( ! is_array( $wpl_user_preference_array ) ) {
							$wpl_user_preference_array = array();
						}

						$allYes = true; // Initialize a flag variable.

						if ( ! is_null( $wpl_user_preference_array ) && is_array( $wpl_user_preference_array ) && count( $wpl_user_preference_array ) > 0 ) {

							foreach ( $wpl_user_preference_array as $value ) {
								if ( $value === 'no' ) {
									$allYes = false; // If any element is 'no', set the flag to false.
									break;
								}
							}
						}
						$new_consent_status = $allYes ? true : false;

						if($viewed_cookie == 'unset'){
							$consent_status = 'Bypassed ( Forwarded ) ';
						}
						else if ( $optout_cookie == 'yes' || $viewed_cookie == 'no' ) {
							$consent_status = 'Rejected ( Forwarded ) ';
						} else {
							$consent_status = $allYes ? 'Approved ( Forwarded ) ' : 'Partially Accepted ( Forwarded ) ';
						}
					}

					ob_start();
					?>
					<div class="download-pdf-button" >
						<a href="#compliance_records#consent_logs" onclick="generatePDF(
						'<?php echo esc_js( addslashes( $local_time ) ); ?>',
						'<?php echo esc_js( isset( $custom['_wplconsentlogs_ip_cf'][0] ) ? esc_attr( $custom['_wplconsentlogs_ip_cf'][0] ) : 'Unknown' ); ?>',
						'<?php echo esc_js( isset( $wplconsentlogs_country ) ? esc_attr( $wplconsentlogs_country ) : 'Unknown' ); ?>',
						'<?php echo esc_js( $consent_status ); ?>',
						'<?php echo esc_js( $tcString ); ?>',
						'<?php echo esc_js( $acString ); ?>',
						'<?php echo esc_js( $siteaddress ); ?>',
						'<?php echo esc_js( $preferencesDecoded ); ?>',
						)">Download</a>
					</div>
					<?php

					$wplconsentlogspdf = ob_get_clean();

					// all data for table.
					$all_consent_data[] = array(
						'ID'                      => $post_id,
						'wplconsentlogsip'        => $wplconsentlogs_ip,
						'wplconsentlogsdates'     => $wplconsentlogs_dates,
						'wplconsentlogscountry'   => $wplconsentlogs_country,
						'wplconsentlogstatus'     => $wplconsentlogstatus,
						'wplconsentlogsforwarded' => $wplconsentlogsforwarded,
						'wplconsentlogspdf'       => $wplconsentlogspdf,
					);
				}
			}
		}

		return $all_consent_data;
	}
	/**
	 * Custom sprintf function with additional checks for translation errors.
	 *
	 * @return string Formatted string or a string with a translation error message.
	 */
	public function wpl_sprintf() {

		$args       = func_get_args();
		$count      = substr_count( $args[0], '%s' );
		$args_count = count( $args ) - 1;
		if ( $args_count === $count ) {
			return call_user_func_array( 'sprintf', $args );
		} else {
			$output = $args[0];
			if ( is_admin() ) {
				$output .= 'Translation error';
			}
			return $output;
		}
	}
}
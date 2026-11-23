<?php
/**
 * Data Request Reports Table Class
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load WP_List_Table if not loaded
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class WPL_Data_Req_Table extends WP_List_Table {

	/**
	 * Query arg holding this table's current page (kept separate from other tables on the same page).
	 *
	 * @var string
	 */
	const PAGED_ARG = 'wpl_dr_paged';

	/**
	 * Page number used instead of the query arg once it is known to be past the last page.
	 *
	 * @var int|null
	 */
	private $clamped_paged = null;

	const LIST_ID = 'data_request';

	/**
	 * Whether the current request (search, paging, sorting, bulk action) targets this table.
	 *
	 * @return bool
	 */
	private function is_current_list() {
		return isset( $_GET['wpl_list'] ) && self::LIST_ID === $_GET['wpl_list']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Current page number, ignoring another table's `paged`.
	 *
	 * @return int
	 */
	public function get_pagenum() {
		return $this->is_current_list() ? parent::get_pagenum() : 1;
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
		if ( ! $this->is_current_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( array( 's', 'paged', 'orderby', 'order' ), $uri );
			unset( $_GET['orderby'], $_GET['order'] );
		}
		$_SERVER['REQUEST_URI'] = add_query_arg( 'wpl_list', self::LIST_ID, $_SERVER['REQUEST_URI'] );
		parent::display();
		$_SERVER['REQUEST_URI'] = $uri;
		$_GET                   = $get;
	}

	/**
	 * Number of items per page
	 *
	 * @var int
	 * @since  3.0.0
	 */
	public $per_page = 10;

	/**
	 * Number of results found
	 *
	 * @var int
	 * @since  3.0.0
	 */
	public $count = 0;

	/**
	 * Total results
	 *
	 * @var int
	 * @since  3.0.0
	 */
	public $total = 0;

	/**
	 * The arguments for the data set
	 *
	 * @var array
	 * @since   3.0.0
	 */
	public $args = array();

	/**
	 * Get things started
	 *
	 * @since  3.0.0
	 * @see   WP_List_Table::__construct()
	 */
	public function __construct() {
		global $status, $page;

		// Set parent defaults
		parent::__construct(
			array(
				'singular' => __( 'User', 'gdpr-cookie-consent' ),
				'plural'   => __( 'Users', 'gdpr-cookie-consent' ),
				'ajax'     => false,
			)
		);
	}

	/**
	 * Show the search field
	 *
	 * @param string $text     Label for the search box
	 * @param string $input_id ID of the search box
	 *
	 * @return void
	 * @since  3.0.0
	 */
	public function search_box( $text, $input_id ) {
		$input_id = $input_id . '-search-input-data-request';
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
				<input placeholder="Search Requests" type="search" id="<?php echo esc_attr( $input_id ); ?>" name="wpl_dr_s" value="<?php echo esc_attr( $search ); ?>"/>
				<img id="search-logo-data-request" v-on:click="submitDataRequestSearch" src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/vector.png'; ?>" alt="Search Logo">
			</div>
			<?php
				submit_button(
					$text,
					'button',
					false,
					false,
					array( 'ID' => 'search-submit-data-request' )
				);
			?>
		</div>
					<?php

			$this->resolved_select();

			?>
		<?php
	}

	/**
	 * Gets the name of the primary column.
	 *
	 * @return string Name of the primary column.
	 * @since   3.0.0
	 * @access protected
	 */
	protected function get_primary_column_name() {
		return 'name';
	}

	/**
	 * This function renders most of the columns in the list table.
	 *
	 * @param array  $item        Contains all the data of the customers
	 * @param string $column_name The name of the column
	 *
	 * @return string Column Name
	 * @since  3.0.0
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'resolved':
				$value = $item['resolved'] ? __( 'Resolved', 'gdpr-cookie-consent' ) : __( 'Open', 'gdpr-cookie-consent' );
				break;
			case 'datarequest':
				// Built from the fixed request-type list, contains a link.
				$value = isset( $item[ $column_name ] ) ? $item[ $column_name ] : null;
				break;
			default:
				$value = isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : null;
				break;
		}
		return apply_filters( 'wpl_dnsmpd_column_' . $column_name, $value, $item['ID'] );
	}

	/**
	 * Column name
	 *
	 * @param array $item
	 *
	 * @return string
	 */
	public function column_name( $item ) {
		$name  = '#' . esc_html( $item['ID'] ) . ' ';
		$name .= ! empty( $item['name'] ) ? esc_html( $item['name'] ) : '<em>' . esc_html__( 'Unnamed user', 'gdpr-cookie-consent' ) . '</em>';
		return $name;
	}

	/**
	 * Column name actions
	 *
	 * @param array $item
	 *
	 * @return string
	 */
	public function column_actions_resolve_delete( $item ) {
		$actions = array();

		// Show Resolve action if not resolved
		if ( empty( $item['resolved'] ) || intval( $item['resolved'] ) === 0 ) {
			$resolve_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=gdpr_resolve&id=' . $item['ID'] ),
				'wpl_resolve_request'
			);
			$actions['resolve'] = '<a href="' . esc_url( $resolve_url ) . '">' .
				__( 'Resolve', 'gdpr-cookie-consent' ) .
			'</a>';
		}
		$delete_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=gdpr_delete&id=' . $item['ID'] ),
			'wpl_delete_request'
		);
		$actions['delete'] = '<a href="' . esc_url( $delete_url ) . '">' . __( 'Delete', 'gdpr-cookie-consent' ) . '</a>';
		return $this->row_actions( $actions );
	}
	/**
	 * Retrieve the table columns
	 *
	 * @return array $columns Array of all the list table columns
	 * @since  3.0.0
	 */
	public function get_columns() {
		$columns = array(
			'cb'                     => '<label class="screen-reader-text" for="data-req-checkbox">Data Request report Log</label><input id="data-req-checkbox" type="checkbox"/>',
			'name'                   => __( 'Name', 'gdpr-cookie-consent' ),
			'email'                  => __( 'Email', 'gdpr-cookie-consent' ),
			'resolved'               => __( 'Status', 'gdpr-cookie-consent' ),
			'datarequest'            => __( 'Data request', 'gdpr-cookie-consent' ),
			'date'                   => __( 'Date', 'gdpr-cookie-consent' ),
			'actions_resolve_delete' => __( 'Actions', 'gdpr-cookie-consent' ),
		);

		return apply_filters( 'wpl_report_customer_columns', $columns );
	}

	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="%1$s_id[]" value="%2$s" />',
			esc_attr( $this->_args['singular'] ),
			esc_attr( $item['ID'] )
		);
	}

	/**
	 * Get the sortable columns
	 *
	 * @return array Array of all the sortable columns
	 * @since  3.0.0
	 */
	public function get_sortable_columns() {
		return array(
			'request_date'           => array( 'request_date', true ),
			'name'                   => array( 'name', true ),
			'region'                 => array( 'region', true ),
			'email'                  => array( 'email', true ),
			'resolved'               => array( 'resolved', true ),
			'date'                   => array( 'date', true ),
			'datarequest'            => array( 'datarequest', true ),
			'actions_resolve_delete' => array( 'actions_resolve_delete', true ),
		);
	}

	/**
	 * Outputs the reporting views
	 *
	 * @return void
	 * @since  3.0.0
	 */
	public function get_bulk_actions( $which = '' ) {

		$actions      = array(
			'delete'  => __( 'Delete', 'gdpr-cookie-consent' ),
			'reslove' => __( 'Resolve', 'gdpr-cookie-consent' ),
		);
		// echo $this->resolved_select();
		return $actions;
	}

	/**
	 * Process bulk actions
	 *
	 * @access      private
	 * @since        3.0.0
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
		if ( !$action || ! $ids ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );
		
		if ( ! is_array( $ids ) ) {
			$ids = array( $ids );
		}

		global $wpdb;
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				$wpdb->delete( $wpdb->prefix . 'wpl_data_req', array( 'ID' => intval( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table; admin action, nothing to cache.
			} elseif ( 'reslove' === $action ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table; admin action, nothing to cache.
					$wpdb->prefix . 'wpl_data_req',
					array(
						'resolved' => 1,
					),
					array( 'ID' => intval( $id ) )
				);
			}
		}
		$paged = isset( $_GET[ self::PAGED_ARG ] ) ? self::PAGED_ARG . '=' . absint( $_GET[ self::PAGED_ARG ] ) : '';
		$redirect_url = admin_url( 'admin.php?page=gdpr-cookie-consent&wpl_list=' . self::LIST_ID . ( $paged ? '&' . $paged : '' ) . '#compliance_records#data_request' );
		if ( ! headers_sent() ) {
			wp_safe_redirect( $redirect_url );
			exit;
		}
		echo '<script>window.location.replace(' . wp_json_encode( esc_url_raw( $redirect_url ) ) . ');</script>';
		exit;
	}

	/**
	 * Retrieve the current page number
	 *
	 * @return int Current page number
	 * @since  3.0.0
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
	 * The Data Requests table shares an admin page with other list tables, so it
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
	 * @since  3.0.0
	 */
	public function get_search() {
		return $this->is_current_list() && ! empty( $_GET['wpl_dr_s'] ) ? sanitize_text_field( wp_unslash( $_GET['wpl_dr_s'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter, sanitized; output escaped and queries prepared.
	}


	public function resolved_select() {
		// Option Select
		$options  = array(
			0 => __( 'ALL', 'gdpr-cookie-consent' ),
			1 => __( 'Resolved', 'gdpr-cookie-consent' ),
			2 => __( 'Unresolved', 'gdpr-cookie-consent' ),
		);
		$selected = 0;

		if ( isset( $_GET['wpl_resolved_select2'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
			$selected = intval( $_GET['wpl_resolved_select2'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
		}
		// Generate a unique identifier for the select element
		$unique_id = uniqid( 'wpl_resolved_select_' );

		?>
		<!-- submit the form on change  -->
		<script>
			
			document.addEventListener('DOMContentLoaded', function () {
				var resolvedSelect = document.getElementById('<?php echo esc_js( $unique_id ); ?>');
				if (resolvedSelect) {
					resolvedSelect.addEventListener('change', function () {
						document.getElementById('wpl-dnsmpd-filter-datarequest').submit();
					});
				}
			});
		</script>
	
		<?php
		// Use the unique identifier in the select element's id attribute
		echo '<select name="wpl_resolved_select2" id="' . esc_js( $unique_id ) . '" class="wpl_resolved_select_filter">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . ( $selected == $value ? 'selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Build all the reports data
	 *
	 * @return array $reports_data All the data for customer reports
	 * @global object $wpdb Used to query the database using the WordPress
	 *                      Database API
	 * @since  3.0.0
	 */
	public function reports_data() {

		$data    = array();
		$paged   = $this->get_paged();
		$offset  = $this->per_page * ( $paged - 1 );
		$search  = $this->get_search();
		$order   = $this->is_current_list() && isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
		$orderby = $this->is_current_list() && isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.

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

		if ( isset( $_GET['wpl_resolved_select2'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
			$args['resolved'] = intval( $_GET['wpl_resolved_select2'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view arg, sanitized.
		}

		$this->args = $args;
		$requests   = $this->get_requests( $args );
		if ( $requests ) {
			foreach ( $requests as $request ) {
				$datarequest = '';

				$options = Gdpr_Cookie_Consent_Admin::wpl_data_reqs_options();
				foreach ( $options as $fieldname => $label ) {
					if ( $request->{$fieldname} == 1 ) {
						$datarequest = '<a href="https://wplegalpages.com/' . $label['slug'] . '" target="_blank">' . $label['short'] . '</a>';
					}
				}
				$time = gmdate( get_option( 'time_format' ), $request->request_date );
				$date = $this->wpl_localize_date( $request->request_date );

				// Translators: Placeholder %1$s represents the date, %2$s represents the time.
				$date_time_format = __( '%1$s at %2$s', 'gdpr-cookie-consent' );

				$date = sprintf( $date_time_format, $date, $time );

				$data[] = array(
					'ID'          => $request->ID,
					'name'        => $request->name,
					'email'       => $request->email,
					'resolved'    => $request->resolved,
					'datarequest' => $datarequest,
					'date'        => $date,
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
		$hidden   = array(); // No hidden columns
		$sortable = $this->get_sortable_columns();
		$this->process_bulk_action();
		$this->_column_headers = array( $columns, $hidden, $sortable );
		$this->items           = $this->reports_data();
		$this->total           = $this->count_requests( $this->args );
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
	 * Count number of users
	 *
	 * @param $args
	 *
	 * @return int
	 */
	public function count_requests( $args ) {
		unset( $args['number'] );
		$users = $this->get_requests( $args );
		return count( $users );
	}

	/**
	 * Get users
	 *
	 * @param array $args
	 *
	 * @return array
	 */
	public function get_requests( $args ) {

		global $wpdb;
		$table_name = $wpdb->prefix . 'wpl_data_req';
		
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) !== $table_name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table; schema check.
			// Table doesn't exist yet, return empty result set or handle as needed
			return array();
		}
		$sql = "SELECT * from {$wpdb->prefix}wpl_data_req WHERE 1=1 ";
		if ( isset( $args['email'] ) && ! empty( $args['email'] ) && is_email( $args['email'] ) ) {
			$sql .= $wpdb->prepare( " AND email LIKE %s", '%' . $wpdb->esc_like( sanitize_email( $args['email'] ) ) . '%' );
		}

		if ( isset( $args['name'] ) && ! empty( $args['name'] ) ) {
			$sql .= $wpdb->prepare(" AND name LIKE %s", '%' . $wpdb->esc_like( $args['name'] ) . '%');
		}

		if ( isset( $args['resolved'] ) ) {

			if ( intval( $args['resolved'] ) == 1 ) {

				$sql .= ' AND resolved = ' . intval( $args['resolved'] );

			} elseif ( intval( $args['resolved'] ) == 2 ) {

				$args['resolved'] = 0;
				$sql             .= ' AND resolved = ' . intval( $args['resolved'] );
			}
		}

		// ORDER BY cannot be a placeholder, so only known columns and directions get in.
		// Sortable columns without a database column of their own sort by date or ID.
		$columns = array(
			'id'           => 'ID',
			'name'         => 'name',
			'email'        => 'email',
			'resolved'     => 'resolved',
			'request_date' => 'request_date',
			'date'         => 'request_date',
		);
		$orderby = isset( $args['orderby'] ) ? strtolower( (string) $args['orderby'] ) : 'id';
		$orderby = isset( $columns[ $orderby ] ) ? $columns[ $orderby ] : 'ID';
		$order   = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$sql    .= ' ORDER BY ' . $orderby . ' ' . $order;
		if ( isset( $args['number'] ) ) {
			$sql .= ' LIMIT ' . intval( $args['number'] ) . ' OFFSET ' . intval( $args['offset'] );
		}
		// as no data is inserting into the table so no $wpdb->prepare() is needed;
		return $wpdb->get_results( $sql ); // phpcs:ignore
	}

	public function wpl_localize_date( $unix_time ) {

		$formatted_date    = gmdate( get_option( 'date_format' ), $unix_time );
		$month             = gmdate( 'F', $unix_time );
		$month_localized   = date_i18n( 'F', $unix_time );
		$date              = str_replace( $month, $month_localized, $formatted_date );
		$weekday           = gmdate( 'l', $unix_time );
		$weekday_localized = date_i18n( 'l', $unix_time );
		$date              = str_replace( $weekday, $weekday_localized, $date );
		return $date;
	}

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

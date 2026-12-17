<?php
/**
 * The CSV functionality for consent logs of the plugin.
 *
 * @link       https://club.wpeka.com/
 * @since      3.0.0
 *
 * @package    Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded by Gdpr_Cookie_Consent_Policy_Data::gdpr_handle_consent_logs_csv()
// (admin-post), so WordPress is already bootstrapped.

/**
 * Convert an array to a CSV file and trigger a download.
 *
 * @param array  $array     The array to be converted to CSV.
 * @param string $filename  Optional. The filename for the downloaded CSV. Defaults to 'export.csv'.
 * @param string $delimiter Optional. The CSV field delimiter. Defaults to ';'.
 *
 * @return void
 */
function array_to_csv_download(
	$array,
	$filename = 'export.csv',
	$delimiter = ';'
) {
	header( 'Content-Type: application/csv;charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '";' );
	// fix ö ë etc character encoding issues:.
	echo "\xEF\xBB\xBF"; // UTF-8 BOM.
	// open the "output" stream.
	// see http://www.php.net/manual/en/wrappers.php.php#refsect2-wrappers.php-unknown-unknown-unknown-descriptioq.

	// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams to php://output, not the filesystem.
	$f = fopen( 'php://output', 'w' );

	foreach ( $array as $line ) {
		fputcsv( $f, $line, $delimiter );
	}
}
$date_format = 'j F Y';

// Get the current time in Unix timestamp
$unix_time = time();

// Generate the file title using date_i18n for localization
$file_title = 'consent-logs-export-' . date_i18n( $date_format, $unix_time, true );

array_to_csv_download( export_array(), $file_title . '.csv' );

/**
 * Get consent log requests based on provided arguments.
 *
 * @param array $args {
 *     Optional. Arguments for retrieving consent log requests.
 *
 *     @type int $number Number of consent log requests to retrieve. Default is 10.
 *     @type int $offset Offset for pagination. Default is 0.
 * }
 *
 * @global WP_Post $post WordPress post object.
 *
 * @return array An array containing consent log request data.
 */
function get_requests( $args ) {

	global $post;
	$number = isset( $args['number'] ) ? intval( $args['number'] ) : 10;
	$offset = isset( $args['offset'] ) ? intval( $args['offset'] ) : 0;

	$post_args = array(
		'post_type'      => 'wplconsentlogs',
		'posts_per_page' => -1,
		'offset'         => $offset,
		'post_status'    => 'publish', // Retrieve all posts.
		'orderby'        => 'ID',
		'order'          => 'DESC',
		'meta_query'     => array(),
	);

	$custom_posts     = get_posts( $post_args );
	$all_consent_data = array(); // Initialize the $data array.

	if ( ! is_multisite() ) {
		foreach ( $custom_posts as $custom_post ) {

			setup_postdata( $custom_post ); // Setup post data for each post.

			$post_id = $custom_post->ID;

			// Fetch specific values from post meta using keys.
			$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip', true );

			// date.
			$content_post = get_post( $post_id );

			$time_utc      = $content_post->post_date_gmt;
			$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
			$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );
			if ( $content_post ) {
				$wplconsentlogs_dates = $local_time;
			}

			// consent status.

			$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details', true );

			$wpl_viewed_cookie = isset($wplconsentlogs_details['wpl_viewed_cookie']) ? $wplconsentlogs_details['wpl_viewed_cookie'] : '';
			$wpl_user_preference = isset($wplconsentlogs_details['wpl_user_preference']) ? $wplconsentlogs_details['wpl_user_preference'] : '';

			// Safely concatenate values
			$wplconsentlogs_details = 'wpl_viewed_cookie: ' . $wpl_viewed_cookie . ' ' . $wpl_user_preference;
			
			// all data for table.
			$all_consent_data[] = array(
				'ID'                    => $post_id,
				'wplconsentlogsip'      => $wplconsentlogs_ip,
				'wplconsentlogsdates'   => $wplconsentlogs_dates,
				'wplconsentlogsdetails' => $wplconsentlogs_details,
			);
		}
	} else {
		foreach ( $custom_posts as $custom_post ) {

			setup_postdata( $custom_post ); // Setup post data for each post.

			$post_id = $custom_post->ID;

			// Fetch specific values from post meta using keys.
			$wplconsentlogs_ip = get_post_meta( $post_id, '_wplconsentlogs_ip_cf', true );

			// date.
			$content_post = get_post( $post_id );

			$time_utc      = $content_post->post_date_gmt;
			$utc_timestamp = get_date_from_gmt( $time_utc, 'U' );
			$local_time    = gmdate( 'd', $utc_timestamp ) . '/' . gmdate( 'm', $utc_timestamp ) . '/' . gmdate( 'Y', $utc_timestamp );

			if ( $content_post ) {
				$wplconsentlogs_dates = $local_time;
			}

			// consent status.

			$wplconsentlogs_details = get_post_meta( $post_id, '_wplconsentlogs_details_cf', true );

			$wpl_viewed_cookie = isset($wplconsentlogs_details['wpl_viewed_cookie']) ? $wplconsentlogs_details['wpl_viewed_cookie'] : '';
			$wpl_user_preference = isset($wplconsentlogs_details['wpl_user_preference']) ? $wplconsentlogs_details['wpl_user_preference'] : '';

			// Safely concatenate values
			$wplconsentlogs_details = 'wpl_viewed_cookie: ' . $wpl_viewed_cookie . ' ' . $wpl_user_preference;

			// all data for table.
			$all_consent_data[] = array(
				'ID'                    => $post_id,
				'wplconsentlogsip'      => $wplconsentlogs_ip,
				'wplconsentlogsdates'   => $wplconsentlogs_dates,
				'wplconsentlogsdetails' => $wplconsentlogs_details,
			);
		}
	}

	return $all_consent_data;
}

/**
 * Export consent log data as an array for further processing or display.
 *
 * @return array An array containing consent log data for export.
 */
function export_array() {

	$requests = get_requests(
		array(
			'orderby' => 'ID',
			'order'   => 'DESC',
		)
	);

	$output   = array();
	$output[] = array(
		__( 'IP Address', 'gdpr-cookie-consent' ),
		__( 'Visited Date', 'gdpr-cookie-consent' ),
		__( 'Consent Log Details', 'gdpr-cookie-consent' ),
	);

	foreach ( $requests as $request ) {
		$output[] = array( $request['wplconsentlogsip'], $request['wplconsentlogsdates'], $request['wplconsentlogsdetails'] );
	}

	return $output;
}

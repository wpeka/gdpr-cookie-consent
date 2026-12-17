<?php
/**
 * Cookie inventory: name patterns, schema migration and the list the cleaner uses.
 *
 * @link       https://club.wpeka.com
 * @since      4.5.0
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie inventory.
 *
 * The scanner reports the exact names it saw (_ga_K3J8Q2, _pk_id.1.a2f3), but
 * many trackers put an ID in the name, so a visitor's cookie rarely matches the
 * scanned name. Each scanned name is mapped to its family's pattern from a
 * maintained library (_ga_*, _pk_id.*); names with no match stay exact. An
 * admin can also enter a pattern directly, with * as the wildcard.
 *
 * Each inventory row has a pattern, a domain, a path and a storage type
 * (cookie, local, session).
 *
 * @since 4.5.0
 */
class Gdpr_Cookie_Consent_Cookie_Inventory {

	/**
	 * Schema version of the inventory tables.
	 *
	 * @var string
	 */
	const DB_VERSION = '2';

	/**
	 * The plugin's own cookies, never cleaned.
	 *
	 * @var string[]
	 */
	const PROTECTED_COOKIES = array( 'wpl_consent', 'wpl_viewed_cookie', 'wpl_user_preference', 'wpl_optout_cookie', 'consent_version', 'usprivacy', 'wpl_tc_string', 'IABTCF_AddtlConsent' );

	/**
	 * Name prefixes never cleaned: WordPress login and settings cookies.
	 *
	 * @var string[]
	 */
	const PROTECTED_PREFIXES = array( 'wordpress_', 'wp-settings', 'wp_lang', 'comment_author_' );

	/**
	 * Known cookie families whose names carry an ID.
	 *
	 * @return array List of array( 'pattern' => glob, 'regex' => regex ).
	 */
	public static function families() {
		$families = array(
			// Google Analytics 4 and Universal Analytics.
			array( '_ga_*', '/^_ga_[A-Za-z0-9]+$/' ),
			array( '_gat_*', '/^_gat_.+$/' ),
			array( '_gac_*', '/^_gac_.+$/' ),
			array( '_dc_gtm_*', '/^_dc_gtm_.+$/' ),
			array( '__utm*', '/^__utm[a-z]$/' ),
			// Hotjar.
			array( '_hjSession_*', '/^_hjSession_\d+$/' ),
			array( '_hjSessionUser_*', '/^_hjSessionUser_\d+$/' ),
			array( '_hjIncludedInSessionSample_*', '/^_hjIncludedInSessionSample_\d+$/' ),
			array( '_hjIncludedInPageviewSample_*', '/^_hjIncludedInPageviewSample_\d+$/' ),
			array( '_hjFirstSeen_*', '/^_hjFirstSeen_\d+$/' ),
			// Matomo / Piwik.
			array( '_pk_id.*', '/^_pk_id\..+$/' ),
			array( '_pk_ses.*', '/^_pk_ses\..+$/' ),
			array( '_pk_ref.*', '/^_pk_ref\..+$/' ),
			array( '_pk_cvar.*', '/^_pk_cvar\..+$/' ),
			array( '_pk_hsr.*', '/^_pk_hsr\..+$/' ),
			array( '_pk_testcookie.*', '/^_pk_testcookie\..+$/' ),
			// Intercom.
			array( 'intercom-id-*', '/^intercom-id-.+$/' ),
			array( 'intercom-session-*', '/^intercom-session-.+$/' ),
			array( 'intercom-device-id-*', '/^intercom-device-id-.+$/' ),
			// Mixpanel, Amplitude, Adobe.
			array( 'mp_*_mixpanel', '/^mp_[A-Za-z0-9]+_mixpanel$/' ),
			array( 'amp_*', '/^amp_[A-Za-z0-9]{6,}$/' ),
			array( 'AMCV_*', '/^AMCV_.+$/' ),
			array( 'AMCVS_*', '/^AMCVS_.+$/' ),
			// Optimizely, Segment-style per-project cookies.
			array( 'optimizelyBuckets*', '/^optimizelyBuckets.*$/' ),
		);
		$out = array();
		foreach ( $families as $family ) {
			$out[] = array(
				'pattern' => $family[0],
				'regex'   => $family[1],
			);
		}
		/**
		 * Filters the library of cookie name families.
		 *
		 * @since 4.5.0
		 * @param array $out List of array( 'pattern' => '_ga_*', 'regex' => '/^_ga_.+$/' ).
		 */
		return (array) apply_filters( 'gdprcookieconsent_cookie_families', $out );
	}

	/**
	 * The pattern for a scanned cookie name: its family's, or the name itself.
	 *
	 * @param string $name Cookie name as scanned.
	 * @return string
	 */
	public static function pattern_for( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name || false !== strpos( $name, '*' ) ) {
			return $name;
		}
		foreach ( self::families() as $family ) {
			if ( isset( $family['regex'], $family['pattern'] ) && 1 === @preg_match( $family['regex'], $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- filterable regex.
				return $family['pattern'];
			}
		}
		return $name;
	}

	/**
	 * A glob (* wildcard) as an anchored regex.
	 *
	 * @param string $glob Pattern.
	 * @return string
	 */
	public static function glob_to_regex( $glob ) {
		return '/^' . str_replace( '\*', '.*', preg_quote( (string) $glob, '/' ) ) . '$/';
	}

	/**
	 * Whether a cookie may never be cleaned.
	 *
	 * @param string $name Cookie name.
	 * @return bool
	 */
	public static function is_protected( $name ) {
		if ( in_array( $name, self::PROTECTED_COOKIES, true ) ) {
			return true;
		}
		foreach ( self::PROTECTED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Columns the inventory needs in both cookie tables, with their definitions.
	 *
	 * @return array Column name => SQL definition.
	 */
	public static function required_columns() {
		return array(
			'pattern' => "VARCHAR(255) NOT NULL DEFAULT ''",
			'path'    => "VARCHAR(255) NOT NULL DEFAULT '/'",
			'storage' => "VARCHAR(20) NOT NULL DEFAULT 'cookie'",
		);
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, must see the live table list.
	}

	/**
	 * Whether the cookie tables that exist have every inventory column. A table
	 * that does not exist yet counts as fine: it is created with the full schema.
	 *
	 * @return bool
	 */
	public static function schema_ok() {
		global $wpdb;
		foreach ( array( $wpdb->prefix . 'wpl_cookie_scan_cookies', $wpdb->prefix . 'gdpr_cookie_post_cookies' ) as $table ) {
			if ( ! self::table_exists( $table ) ) {
				continue;
			}
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `$table`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- internal table name.
			foreach ( array_keys( self::required_columns() ) as $column ) {
				if ( ! in_array( $column, (array) $columns, true ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Add the pattern, path and storage columns, widen the scanned name, and
	 * run existing rows through the pattern library.
	 *
	 * Also attaches every scanned row to the latest completed scan: earlier
	 * versions skipped cookies an older scan had already stored, so the latest
	 * scan alone did not hold the whole inventory.
	 *
	 * @param bool $force Check the columns even if the version is current.
	 * @return bool Whether the schema is complete afterwards.
	 */
	public static function maybe_migrate( $force = false ) {
		$upgrading = get_option( 'wpl_cookie_inventory_db_version' ) !== self::DB_VERSION;
		if ( ! $force && ! $upgrading ) {
			return true;
		}
		// The old scanner calls this once per cookie: run at most once per request.
		static $result = null;
		if ( null !== $result ) {
			return $result;
		}
		
		if ( ! $upgrading && self::schema_ok() ) {
			$result = true;
			return $result;
		}
		global $wpdb;
		$scan_cookies = $wpdb->prefix . 'wpl_cookie_scan_cookies';
		$post_cookies = $wpdb->prefix . 'gdpr_cookie_post_cookies';

		foreach ( array( $scan_cookies, $post_cookies ) as $table ) {
			if ( ! self::table_exists( $table ) ) {
				continue;
			}
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- internal table names.
			$columns = (array) $wpdb->get_col( "SHOW COLUMNS FROM `$table`" );
			foreach ( self::required_columns() as $column => $definition ) {
				if ( ! in_array( $column, $columns, true ) ) {
					$wpdb->query( "ALTER TABLE `$table` ADD `$column` $definition" );
				}
			}
			if ( $table === $scan_cookies ) {
				// Names were cut at 50 characters.
				$wpdb->query( "ALTER TABLE `$table` MODIFY `name` VARCHAR(255) NOT NULL" );
			}
			if ( ! $wpdb->get_results( "SHOW COLUMNS FROM `$table` LIKE 'pattern'" ) ) {
				continue;
			}
			$rows = $wpdb->get_results( "SELECT * FROM `$table` WHERE `pattern` = ''", ARRAY_A );
			// phpcs:enable
			$id_column = ( $table === $scan_cookies ) ? 'id_wpl_cookie_scan_cookies' : 'id_gdpr_cookie_post_cookies';
			foreach ( (array) $rows as $row ) {
				$wpdb->update( $table, array( 'pattern' => self::pattern_for( $row['name'] ) ), array( $id_column => $row[ $id_column ] ) ); // db call ok; no-cache ok.
			}
		}

		if ( ! self::schema_ok() ) {
			// Leave the version unset so the next admin load tries again.
			delete_option( 'wpl_cookie_inventory_db_version' );
			$result = false;
			return $result;
		}

		// One-time upgrade step, run once the schema is complete and never on a
		// plain column check, as it moves every row, a running scan's included.
		$scan_table = $wpdb->prefix . 'wpl_cookie_scan';
		if ( $upgrading && self::table_exists( $scan_table ) && self::table_exists( $scan_cookies ) ) {
			$latest = (int) $wpdb->get_var( "SELECT id_wpl_cookie_scan FROM `$scan_table` WHERE status = '2' ORDER BY created_at DESC, id_wpl_cookie_scan DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			if ( $latest ) {
				$wpdb->query( $wpdb->prepare( "UPDATE IGNORE `$scan_cookies` SET id_wpl_cookie_scan = %d", $latest ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			}
		}

		update_option( 'wpl_cookie_inventory_db_version', self::DB_VERSION );
		$result = true;
		return $result;
	}

	/**
	 * ID of a scan category on this site, by slug, falling back to Unclassified.
	 *
	 * @param string $slug Category slug reported by the scanner.
	 * @return int Category ID, 0 only if not even Unclassified could be stored.
	 */
	public static function category_id_for( $slug ) {
		static $ids    = array();
		static $seeded = false;

		$slug = strtolower( trim( (string) $slug ) );
		if ( '' === $slug ) {
			$slug = 'unclassified';
		}
		if ( isset( $ids[ $slug ] ) ) {
			return $ids[ $slug ];
		}

		$id = self::find_category_id( $slug );
		// Fill in missing categories before falling back, so a category the
		// table only lacked is found rather than saved as Unclassified.
		if ( ! $id && ! $seeded ) {
			$seeded = true;
			self::seed_categories();
			$id = self::find_category_id( $slug );
		}
		if ( ! $id && 'unclassified' !== $slug ) {
			$id = self::category_id_for( 'unclassified' );
		}
		if ( $id ) {
			$ids[ $slug ] = $id;
		}
		return $id;
	}

	/**
	 * Look up a category ID by slug.
	 *
	 * @param string $slug Category slug.
	 * @return int Category ID, 0 when not found.
	 */
	private static function find_category_id( $slug ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id_gdpr_cookie_category FROM %i WHERE gdpr_cookie_category_slug = %s LIMIT 1', $wpdb->prefix . 'gdpr_cookie_scan_categories', $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, read right after possible inserts.
	}

	/**
	 * Add the app's categories missing from this site, then Unclassified if the
	 * app could not be reached.
	 */
	private static function seed_categories() {
		global $wpdb;
		$table = $wpdb->prefix . 'gdpr_cookie_scan_categories';
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( ! class_exists( 'Gdpr_Cookie_Consent_Cookie_Serve_Api' ) ) {
			require_once plugin_dir_path( __DIR__ ) . 'admin/modules/cookie-custom/classes/class-gdpr-cookie-consent-cookie-serve-api.php';
		}
		$api        = new Gdpr_Cookie_Consent_Cookie_Serve_Api();
		$categories = $api->get_categories();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $category ) {
				$slug = isset( $category['slug'] ) ? (string) $category['slug'] : '';
				if ( '' === $slug || self::find_category_id( $slug ) ) {
					continue;
				}
				$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (`gdpr_cookie_category_name`,`gdpr_cookie_category_slug`,`gdpr_cookie_category_description`) VALUES (%s,%s,%s)', $table, isset( $category['name'] ) ? $category['name'] : ucfirst( $slug ), $slug, isset( $category['description'] ) ? $category['description'] : '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table.
			}
		}

		if ( ! self::find_category_id( 'unclassified' ) ) {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (`gdpr_cookie_category_name`,`gdpr_cookie_category_slug`,`gdpr_cookie_category_description`) VALUES (%s,%s,%s)', $table, 'Unclassified', 'unclassified', 'Unclassified cookies are cookies that we are in the process of classifying, together with the providers of individual cookies.' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table.
		}
	}

	/**
	 * The inventory the cleaner works from: every scanned or manually added
	 * cookie that is not necessary, with its pattern, category, domain, path
	 * and storage. No row limit.
	 *
	 * @return array List of array( 'p' => pattern, 'c' => slug, 'd' => domain, 'path' => path, 's' => storage ).
	 */
	public static function inventory() {
		static $inventory = null;
		if ( null !== $inventory ) {
			return $inventory;
		}
		$inventory = array();
		if ( ! class_exists( 'Gdpr_Cookie_Consent_Cookie_Custom' ) ) {
			return $inventory;
		}

		$slugs = array();
		foreach ( Gdpr_Cookie_Consent_Cookie_Custom::get_categories( true ) as $category ) {
			$slugs[ (int) $category['id_gdpr_cookie_category'] ] = $category['gdpr_cookie_category_slug'];
		}

		$custom  = new Gdpr_Cookie_Consent_Cookie_Custom();
		$cookies = apply_filters( 'gdprcookieconsent_cookies', $custom->get_cookies( 0 ) );
		$seen    = array();
		foreach ( (array) $cookies as $cookie ) {
			$name = isset( $cookie['name'] ) ? trim( (string) $cookie['name'] ) : '';
			if ( '' === $name || self::is_protected( $name ) ) {
				continue;
			}
			$category_id = isset( $cookie['category_id'] ) ? (int) $cookie['category_id'] : 0;
			$slug        = isset( $slugs[ $category_id ] ) ? $slugs[ $category_id ] : 'unclassified';
			if ( 'necessary' === $slug ) {
				continue;
			}
			$pattern = ( isset( $cookie['pattern'] ) && '' !== $cookie['pattern'] ) ? $cookie['pattern'] : self::pattern_for( $name );
			$storage = isset( $cookie['storage'] ) && in_array( $cookie['storage'], array( 'cookie', 'local', 'session' ), true ) ? $cookie['storage'] : 'cookie';
			$key     = $pattern . '|' . $storage;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$inventory[]  = array(
				'p'    => $pattern,
				'c'    => $slug,
				'd'    => isset( $cookie['domain'] ) ? strtolower( ltrim( trim( (string) $cookie['domain'] ), '.' ) ) : '',
				'path' => ( isset( $cookie['path'] ) && '' !== $cookie['path'] ) ? $cookie['path'] : '/',
				's'    => $storage,
			);
		}
		/**
		 * Filters the cookie inventory the cleaner uses.
		 *
		 * @since 4.5.0
		 * @param array $inventory Inventory rows.
		 */
		$inventory = (array) apply_filters( 'gdprcookieconsent_cookie_inventory', $inventory );
		return $inventory;
	}
}

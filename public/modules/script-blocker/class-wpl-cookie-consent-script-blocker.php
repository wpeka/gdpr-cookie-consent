<?php
/**
 * The cookie script blocker functionality of the plugin.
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
 * The frontend-specific functionality for cookie script blocker.
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/public/modules
 * @author     wpeka <https://club.wpeka.com>
 */
class Gdpr_Cookie_Consent_Script_Blocker {
	/**
	 * Main scripts table.
	 *
	 * @since 3.0.0
	 * @access public
	 * @var string $main_table Main scripts table.
	 */
	public $main_table = 'wpl_cookie_scripts';

	/**
	 * Gdpr_Cookie_Consent_Script_Blocker constructor.
	 */
	public function __construct() {
		require plugin_dir_path( __FILE__ ) . 'classes/class-wpl-cookie-consent-script-blocker-ajax.php';
		require plugin_dir_path( __FILE__ ) . 'classes/class-wpl-cookie-consent-script-blocker-frontend.php';
		// Creating necessary tables for script blocker.
		register_activation_hook( GDPR_COOKIE_CONSENT_PLUGIN_FILENAME, array( $this, 'wpl_activator' ) );
		add_action( 'admin_init', array( $this, 'wpl_maybe_install_tables' ) );
		add_action( 'admin_init', array( $this, 'wpl_maybe_seed_categories' ) );

		if ( Gdpr_Cookie_Consent::is_request( 'admin' ) ) {
			add_filter( 'gdprcookieconsent_script_blocker_sub_tabs', array( $this, 'wpl_script_blocker_sub_tabs' ) );
			add_action( 'gdpr_settings_script_blocker_tab', array( $this, 'wpl_script_blocker_advanced_form' ) );
			add_action( 'gdpr_settings_script_blocker_tab', array( $this, 'wpl_script_blocker_advanced_tab' ) );
			add_filter( 'gdpr_settings_script_blocker_values', array( $this, 'wpl_script_blocker_values' ) );
		}
		add_action( 'wp_ajax_wpl_script_add', array( $this, 'wpl_ajax_script_add' ), 10, 1 );
		add_action( 'wp_ajax_wpl_script_save', array( $this, 'wpl_ajax_script_save' ), 10, 1 );

	}

	/**
	 * Run during the plugin's activation to install required tables in database.
	 *
	 * @since 3.0.0
	 */
	public function wpl_activator() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		if ( is_multisite() ) {
			// Get all blogs in the network and activate plugin on each one.
			$blog_ids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" ); // db call ok; no-cache ok.
			foreach ( $blog_ids as $blog_id ) {
				switch_to_blog( $blog_id );
				$this->wpl_install_tables();
				restore_current_blog();
			}
		} else {
			$this->wpl_install_tables();
		}
	}

	/**
	 * Install tables for the current site only when the plugin version has changed.
	 *
	 * Runs on admin_init (which also fires on every admin-ajax.php request), so it must
	 * stay cheap: the version option is autoloaded and no queries run once it matches.
	 */
	public function wpl_maybe_install_tables() {
		if ( get_option( 'wpl_script_blocker_db_version' ) === GDPR_COOKIE_CONSENT_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$this->wpl_install_tables();
	}

	/**
	 * Move built-in rows that were never categorised to their pattern's category.
	 *
	 * Before 4.5 every built-in row was installed as Unclassified, and the
	 * pattern's own category was never used. If every row is still Unclassified
	 * the admin has not categorised anything yet, so each row takes its
	 * pattern's category. If any row differs, the admin's choices are kept.
	 * Runs once.
	 *
	 * @since 4.5.0
	 */
	public function wpl_maybe_seed_categories() {
		if ( get_option( 'wpl_script_blocker_categories_seeded' ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . $this->main_table;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // db call ok; no-cache ok.
			return;
		}
		$category_ids = $this->wpl_get_category_ids();
		$rows         = $wpdb->get_results( "SELECT id, script_key, script_category FROM `$table`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( isset( $category_ids['unclassified'] ) && ! empty( $rows ) ) {
			$untouched = true;
			foreach ( $rows as $row ) {
				if ( (int) $row['script_category'] !== (int) $category_ids['unclassified'] ) {
					$untouched = false;
					break;
				}
			}
			if ( $untouched ) {
				$patterns = $this->wpl_get_script_patterns();
				foreach ( $rows as $row ) {
					$cc = isset( $patterns[ $row['script_key'] ]['cc'] ) ? $patterns[ $row['script_key'] ]['cc'] : '';
					if ( '' !== $cc && isset( $category_ids[ $cc ] ) ) {
						$wpdb->update( $table, array( 'script_category' => $category_ids[ $cc ] ), array( 'id' => $row['id'] ), array( '%d' ), array( '%d' ) ); // db call ok; no-cache ok.
					}
				}
			}
		}
		update_option( 'wpl_script_blocker_categories_seeded', 1 );
	}

	/**
	 * Category IDs keyed by slug.
	 *
	 * @since 4.5.0
	 * @return array
	 */
	public function wpl_get_category_ids() {
		$ids = array();
		foreach ( (array) $this->get_categories() as $category ) {
			$ids[ $category->gdpr_cookie_category_slug ] = (int) $category->id_gdpr_cookie_category;
		}
		return $ids;
	}

	/**
	 * Whether a cookie scan has asked for unblocked pages.
	 *
	 * The scanner needs to see the cookies trackers set, so pages are not
	 * blocked while a scan runs. The flag expires on its own, so a scan that
	 * never finishes cannot leave blocking off for good.
	 *
	 * @since 4.5.0
	 * @return bool
	 */
	public static function wpl_is_scan_bypass_active() {
		return (bool) get_transient( 'wpl_scan_bypass_script_blocker' );
	}

	/**
	 * Build the blocking rules.
	 *
	 * Each rule: key, label, category (slug), category_name, urls (normalized
	 * URL fragments matched against src/href/data and inside inline loaders),
	 * needles (code fragments matched in inline scripts) and regex.
	 *
	 * A pattern's category comes from its row in the scripts table, then from
	 * the pattern's own default, then from the configurable default. Disabled
	 * rows and necessary categories are not blocked.
	 *
	 * @since 4.5.0
	 * @return array
	 */
	public function wpl_build_rules() {
		global $wpdb;
		$categories = array();
		foreach ( (array) $this->get_categories() as $category ) {
			$categories[ $category->gdpr_cookie_category_slug ] = $category->gdpr_cookie_category_name;
		}
		/**
		 * Category for a match whose own category is unknown.
		 *
		 * @since 4.5.0
		 * @param string $slug Category slug.
		 */
		$default = (string) apply_filters( 'gdprcookieconsent_default_block_category', 'unclassified' );
		if ( ! isset( $categories[ $default ] ) ) {
			$default = 'unclassified';
		}

		// One query for every row and its category.
		$rows  = array();
		$table = $wpdb->prefix . $this->main_table;
		$cats  = $wpdb->prefix . 'gdpr_cookie_scan_categories';
		$data  = $wpdb->get_results( "SELECT s.script_key, s.script_status, c.gdpr_cookie_category_slug AS slug FROM `$table` s LEFT JOIN `$cats` c ON c.id_gdpr_cookie_category = s.script_category", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $data as $row ) {
			$rows[ $row['script_key'] ] = $row;
		}

		$rules = array();
		foreach ( $this->wpl_get_script_patterns() as $key => $pattern ) {
			$cc = ( ! empty( $pattern['cc'] ) && isset( $categories[ $pattern['cc'] ] ) ) ? $pattern['cc'] : $default;
			if ( isset( $rows[ $key ] ) ) {
				if ( '1' !== (string) $rows[ $key ]['script_status'] ) {
					continue;
				}
				// A deleted category falls back to the pattern's own.
				$slug = ( ! empty( $rows[ $key ]['slug'] ) && isset( $categories[ $rows[ $key ]['slug'] ] ) ) ? $rows[ $key ]['slug'] : $cc;
			} else {
				$slug = $cc;
			}
			$rule = $this->wpl_make_rule( $key, isset( $pattern['label'] ) ? $pattern['label'] : $key, $slug, $categories, $pattern );
			if ( $rule ) {
				$rules[] = $rule;
			}
		}

		// Admin-defined rules: array( array( 'label', 'category', 'urls' => [], 'regex' => [] ) ).
		$custom = get_option( 'wpl_custom_block_rules', array() );
		foreach ( is_array( $custom ) ? $custom : array() as $i => $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['category'] ) ) {
				continue;
			}
			$slug = isset( $categories[ $entry['category'] ] ) ? $entry['category'] : $default;
			$rule = $this->wpl_make_rule( 'custom_' . $i, isset( $entry['label'] ) ? (string) $entry['label'] : 'Custom', $slug, $categories, array( 'url' => isset( $entry['urls'] ) ? $entry['urls'] : array(), 'regex' => isset( $entry['regex'] ) ? $entry['regex'] : array() ) );
			if ( $rule ) {
				$rules[] = $rule;
			}
		}

		/**
		 * Filters the script blocker rules.
		 *
		 * @since 4.5.0
		 * @param array $rules Rules.
		 */
		return (array) apply_filters( 'gdprcookieconsent_block_rules', $rules );
	}

	/**
	 * One rule from a pattern definition.
	 *
	 * @param string $key        Rule key.
	 * @param string $label      Label.
	 * @param string $slug       Category slug.
	 * @param array  $categories Category names keyed by slug.
	 * @param array  $pattern    Pattern: src, js, url, js_needle, html_elem, regex.
	 * @return array|null
	 */
	private function wpl_make_rule( $key, $label, $slug, $categories, $pattern ) {
		if ( 'necessary' === $slug ) {
			return null;
		}
		$urls = array();
		foreach ( array( 'src', 'js', 'url' ) as $field ) {
			if ( ! empty( $pattern[ $field ] ) ) {
				foreach ( (array) $pattern[ $field ] as $url ) {
					$urls[] = $url;
				}
			}
		}
		if ( ! empty( $pattern['html_elem'] ) && is_array( $pattern['html_elem'] ) ) {
			foreach ( $pattern['html_elem'] as $elem ) {
				if ( isset( $elem['attr'] ) && false !== strpos( $elem['attr'], ':' ) ) {
					$urls[] = substr( $elem['attr'], strpos( $elem['attr'], ':' ) + 1 );
				}
			}
		}
		$normalized = array();
		foreach ( $urls as $url ) {
			$url = Gdpr_Cookie_Consent_Script_Blocker_Frontend::wpl_normalize_url( $url );
			if ( strlen( $url ) >= 4 ) {
				$normalized[] = $url;
			}
		}
		$needles = array();
		if ( ! empty( $pattern['js_needle'] ) ) {
			foreach ( (array) $pattern['js_needle'] as $needle ) {
				if ( is_string( $needle ) && strlen( $needle ) >= 4 ) {
					$needles[] = $needle;
				}
			}
		}
		$regex = array();
		if ( ! empty( $pattern['regex'] ) ) {
			foreach ( (array) $pattern['regex'] as $re ) {
				// Only patterns that compile.
				if ( is_string( $re ) && '' !== $re && false !== @preg_match( $re, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$regex[] = $re;
				}
			}
		}
		if ( empty( $normalized ) && empty( $needles ) && empty( $regex ) ) {
			return null;
		}
		return array(
			'key'           => (string) $key,
			'label'         => (string) $label,
			'category'      => $slug,
			'category_name' => isset( $categories[ $slug ] ) ? $categories[ $slug ] : $slug,
			'urls'          => array_values( array_unique( $normalized ) ),
			'needles'       => array_values( array_unique( $needles ) ),
			'regex'         => $regex,
		);
	}

	/**
	 * Installs necessary tables.
	 *
	 * @since 3.0.0
	 */
	public function wpl_install_tables() {
		global $wpdb;

		$wild = '%';
		// Creating main table.
		$table_name = $wpdb->prefix . $this->main_table;
		$find       = $table_name;
		$like 		= $wpdb->esc_like( $find );

		$result = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLES LIKE %s', array( $like ) ), ARRAY_N ); // db call ok; no-cache ok.
		if ( ! $result ) {
			$create_table_sql = "CREATE TABLE `$table_name`(
			    `id` INT NOT NULL AUTO_INCREMENT,
                `script_title` TEXT NOT NULL,
                `script_category` INT NOT NULL,
                `script_status` BOOL NOT NULL,
                `script_description` LONGTEXT NOT NULL,
                `script_key` VARCHAR(100) NOT NULL,
                PRIMARY KEY(`id`)
			);";
			dbDelta( $create_table_sql );
		}
		// New rows start in their pattern's category (the `cc` key), not Unclassified.
		$category_ids = $this->wpl_get_category_ids();
		$patterns     = $this->wpl_get_script_patterns();
		$category     = isset( $category_ids['unclassified'] ) ? $category_ids['unclassified'] : 5;
		// Insert records into Script blocker table.
		$records = array(
			array(
				'script_key'         => 'googleanalytics',
				'script_title'       => 'GA4 Analytics',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'GA4 scripts',
			),
			array(
				'script_key'         => 'facebook_pixel',
				'script_title'       => 'Meta Pixel',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Meta pixel scripts',
			),
			array(
				'script_key'         => 'google_tag_manager',
				'script_title'       => 'Google Tag Manager',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Google tag manager Scripts',
			),
			array(
				'script_key'         => 'hotjar',
				'script_title'       => 'Hotjar Analytics',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Hotjar analytics scripts',
			),
			array(
				'script_key'         => 'google_publisher_tag',
				'script_title'       => 'Google Publisher Tag',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Google publisher tag (Google Ad manager)',
			),
			array(
				'script_key'         => 'youtube_embed',
				'script_title'       => 'Youtube Embed',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Youtube player embed',
			),
			array(
				'script_key'         => 'vimeo_embed',
				'script_title'       => 'Vimeo Embed',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Vimeo player embed',
			),
			array(
				'script_key'         => 'google_maps',
				'script_title'       => 'Google Maps',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Google maps embed',
			),
			array(
				'script_key'         => 'addthis_widget',
				'script_title'       => 'Addthis Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Addthis social widget',
			),
			array(
				'script_key'         => 'sharethis_widget',
				'script_title'       => 'Sharethis Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Sharethis social widget',
			),
			array(
				'script_key'         => 'twitter_widget',
				'script_title'       => 'X Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'X social widget',
			),
			array(
				'script_key'         => 'soundcloud_embed',
				'script_title'       => 'Soundcloud Embed',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Soundcloud player embed',
			),
			array(
				'script_key'         => 'slideshare_embed',
				'script_title'       => 'Slideshare Embed',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Slideshare embed',
			),
			array(
				'script_key'         => 'linkedin_widget',
				'script_title'       => 'Linkedin Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Linkedin social widget',
			),
			array(
				'script_key'         => 'instagram_embed',
				'script_title'       => 'Instagram Embed',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Instagram embed',
			),
			array(
				'script_key'         => 'pinterest',
				'script_title'       => 'Pinterest Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Pinterest widget',
			),
			array(
				'script_key'         => 'tawk',
				'script_title'       => 'Tawk Widget',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Chat widget',
			),
			array(
				'script_key'         => 'hubspot',
				'script_title'       => 'Hubspot Analytics',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Hubspot Analytics',
			),
			array(
				'script_key'         => 'recaptcha',
				'script_title'       => 'Google Recaptcha',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Google Recaptcha',
			),
			array(
				'script_key'         => 'adsense',
				'script_title'       => 'Google Adsense',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Google Adsense',
			),
			array(
				'script_key'         => 'matomo',
				'script_title'       => 'Matomo Analytics',
				'script_category'    => $category,
				'script_status'      => 1,
				'script_description' => 'Matomo Analytics',
			),
		);
		foreach ( $records as $key => $value ) {
			$data_exists = $wpdb->get_row( $wpdb->prepare( 'SELECT id, script_title, script_description FROM `' . $wpdb->prefix . 'wpl_cookie_scripts` WHERE `script_key`=%s', array( $value['script_key'] ) ), ARRAY_A ); // db call ok; no-cache ok.
			if ( $data_exists ) {
				// Update the script_title and script_description only if they have changed.
				if ( $data_exists['script_title'] === $value['script_title'] && $data_exists['script_description'] === $value['script_description'] ) {
					continue;
				}
				$wpdb->update(
					$table_name,
					array(
						'script_title'       => $value['script_title'], // Replace with the new title.
						'script_description' => $value['script_description'], // Replace with the new description.
					),
					array( 'id' => $data_exists['id'] ),
					array(
						'%s', // Format for script_title.
						'%s', // Format for script_description.
					),
					array( '%d' ) // Format for WHERE clause.
				);
			} else {
				// Insert a new entry if it doesn't exist.
				$cc = isset( $patterns[ $value['script_key'] ]['cc'] ) ? $patterns[ $value['script_key'] ]['cc'] : '';
				if ( '' !== $cc && isset( $category_ids[ $cc ] ) ) {
					$value['script_category'] = $category_ids[ $cc ];
				}
				$wpdb->insert( $table_name, $value ); // db call ok; no-cache ok.
			}
		}
		update_option( 'wpl_script_blocker_db_version', GDPR_COOKIE_CONSENT_VERSION );
	}

	/**
	 * Add script blocker advanced tab.
	 *
	 * @param array $tabs Tabs array.
	 * @return mixed
	 */
	public function wpl_script_blocker_sub_tabs( $tabs ) {
		$tabs['script-blocker-advanced'] = __( 'Advanced', 'gdpr-cookie-consent' );
		return $tabs;
	}

	/**
	 * Script blocker settings form.
	 *
	 * @since 3.0.0
	 */
	public function wpl_script_blocker_advanced_form() {
		$data_arr      = $this->get_categories();
		$category_list = array();
		foreach ( $data_arr as $category ) {
			$category_list[ $category->id_gdpr_cookie_category ] = $category->gdpr_cookie_category_name;
		}
		$scripts_list = $this->get_cookie_scripts();
		wp_enqueue_script( 'wplcookieconsent_script_blocker', plugin_dir_url( __FILE__ ) . 'assets/js/script-blocker' . GDPR_CC_SUFFIX . '.js', array(), GDPR_COOKIE_CONSENT_VERSION, true );
		$params = array(
			'nonces'        => array(
				'wpl_script_blocker' => wp_create_nonce( 'wpl_script_blocker' ),
			),
			'ajax_url'      => admin_url( 'admin-ajax.php' ),
			'scripts_list'  => $scripts_list,
			'category_list' => $category_list,
		);
		wp_localize_script( 'wplcookieconsent_script_blocker', 'wplcookieconsent_script_blocker', $params );

		$view_file     = 'scripts.php';
		$error_message = '';

		$view_file = plugin_dir_path( __FILE__ ) . 'views/' . $view_file;

		Gdpr_Cookie_Consent::gdpr_envelope_settings_tabcontent( 'gdpr_sub_tab_content', 'script-blocker-advanced', $view_file, '', $params, 2, $error_message );
	}

	/***
	 * Script blocker localization values filter callback.
	 *
	 * @since 3.0.0
	 */
	public function wpl_script_blocker_values() {
		$data_arr      = $this->get_categories();
		$category_list = array();
		$index         = 0;
		foreach ( $data_arr as $category ) {
			$category_list[ $index ] = array(
				'label' => $category->gdpr_cookie_category_name,
				'code'  => $category->id_gdpr_cookie_category,
			);
			++$index;
		}
		$scripts_list = $this->get_cookie_scripts();
		$params       = array(
			'nonces'        => array(
				'wpl_script_blocker' => wp_create_nonce( 'wpl_script_blocker' ),
			),
			'ajax_url'      => admin_url( 'admin-ajax.php' ),
			'scripts_list'  => $scripts_list,
			'category_list' => $category_list,
		);
		return $params;
	}

	/**
	 * Script blocker settings popup form.
	 *
	 * @since 3.0.0
	 */
	public function wpl_script_blocker_advanced_tab() {
		?>
		<c-tab v-show="show_revoke_card" title="<?php esc_attr_e( 'Script Blocker', 'gdpr-cookie-consent' ); ?>" href="#cookie_manager#script_blocker" id="gdpr-cookie-consent-script-blocker">
			<div id="gdpr-cookie-consent-save-settings-alert-scb">{{success_error_message}}</div>
			<div id="gdpr-cookie-consent-updating-settings-alert-scb">Updating Setting</div>
            <div class="gdpr-preview-publish-btn gdpr-preview-publish-btn-scb">
				<c-button :disabled="save_loading || enable_safe" class="gdpr-publish-btn" @click="saveCookieSettings">{{ save_loading ? '<?php esc_html_e( 'Saving...', 'gdpr-cookie-consent' ); ?>' : '<?php esc_html_e( 'Save Changes', 'gdpr-cookie-consent' ); ?>' }}</c-button>
			</div>
			
			<c-card class="script-blocker-card">
				<c-card-body style="position:relative;">
					<div :class="{ 'overlay-script-style': enable_safe}" v-show="enable_safe">
						<div :class="{ 'overlay-script-message': enable_safe}">
						<img id="safe-mode-activate-img"src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/safe-mode-lock.png'; ?>" alt="WP Cookie Consent Logo">
						<?php
						esc_attr_e(
							'Safe Mode enabled. Disable it in Advanced > Cookie & Privacy to configure Script Blocker settings.',
							'gdpr-cookie-consent'
						);
						?>
						</div>
					</div>
					<c-row>
						<c-col class="col-sm-32">
							<div id="gdpr-cookie-consent-settings-configure-cookie-bar-top"><?php esc_html_e( 'Script Blocker Settings', 'gdpr-cookie-consent' ); ?></div>
						</c-col>
					</c-row>
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Script Blocker', 'gdpr-cookie-consent' );?> <tooltip text="<?php esc_attr_e( 'Automatically block scripts until user consent is given. Useful for GDPR, CCPA, and GCM compliance.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<c-switch v-bind="labelIcon" v-model="is_script_blocker_on" id="gdpr-cookie-consent-script-blocker-on" variant="3d"  color="success" :checked="!enable_safe && is_script_blocker_on" v-on:update:checked="onSwitchingScriptBlocker" :disabled="enable_safe"></c-switch>
							<input type="hidden" name="gcc-script-blocker-on" v-model="is_script_blocker_on" :disabled="enable_safe">
						</c-col>
					</c-row>
					<!-- Added Header,Body,Footer ScriptSection -->
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Custom Scripts', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Enter non functional cookies javascript code here to be used after the consent is accepted.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<div role="group" class="form-group">
							<span class="gdpr-cookie-consent-description"><?php esc_html_e( 'Enter non functional cookies javascript code here (for e.g. Google Analytics) to be used after the consent is accepted.', 'gdpr-cookie-consent' ); ?></span>
							</div>
						</c-col>
					</c-row>
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Header Scripts', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Add scripts in the header location. Upon acceptance these scripts will run in the visitor\'s browser.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<c-textarea :rows="4" name="gcc-header-scripts" v-model="header_scripts" :disabled="enable_safe" aria-label="<?php esc_attr_e('GDPR Cookie input fields data', 'gdpr-cookie-consent'); ?>"></c-textarea>
						</c-col>
					</c-row>
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Body Scripts', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Add scripts in the body location. Upon acceptance these scripts will run in the visitor\'s browser.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<label for="gcc-body-scripts" class="screen-reader-text"><?php esc_html_e('gcc body scripts',  'gdpr-cookie-consent'); ?></label>
							<c-textarea id="gcc-body-scripts" :rows="4" name="gcc-body-scripts" v-model="body_scripts" :disabled="enable_safe"></c-textarea>
						</c-col>
					</c-row>
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Footer Scripts', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Add scripts in the footer location. Upon acceptance these scripts will run in the visitor\'s browser.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<c-textarea :rows="4" name="gcc-footer-scripts" v-model="footer_scripts" :disabled="enable_safe" aria-label="<?php esc_attr_e('GDPR Cookie input fields data', 'gdpr-cookie-consent'); ?>"></c-textarea>
						</c-col>
					</c-row>
					<c-row v-show="is_gdpr">
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Click here to manually select the cookie categories', 'gdpr-cookie-consent' ); ?></label></c-col>
						<c-col class="col-sm-8">
							<c-button id="script-blocker-advanced-settings-btn" @click="showScriptBlockerForm" :disabled="enable_safe"><span>Advanced Settings</span></c-button>
						</c-col>
					</c-row>
					<!-- Script Dependency -->
					<c-row>
						<c-col class="col-sm-4"><label><?php esc_html_e( 'Script Dependency', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Use this to load your script only after another script it depends on has been accepted and loaded. Ensures proper functionality and prevents errors.', 'gdpr-cookie-consent' ); ?>"></tooltip></label></c-col>
						<c-col class="col-sm-8">
							<c-switch v-bind="labelIcon" v-model="is_script_dependency_on" id="gdpr-cookie-consent-script-dependency-on" variant="3d"  color="success" :checked="!enable_safe && is_script_dependency_on" v-on:update:checked="onSwitchingScriptDependency" :disabled="enable_safe"></c-switch>
							<input type="hidden" name="gcc-script-dependency-on" v-model="is_script_dependency_on" :disabled="enable_safe">
						</c-col>
					</c-row>
					<c-row v-show="is_script_dependency_on"><c-col class="col-sm-4"></c-col><c-col class="col-sm-8"><p style="color:gray; font-weight:400;"><?php echo esc_html__( 'Follow the guide ', 'gdpr-cookie-consent' ); ?><a href="<?php echo esc_url( 'https://wplegalpages.com/docs/wp-cookie-consent/settings/gdpr-settings-script-blocker-pro/#h-script-dependency' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'here', 'gdpr-cookie-consent' ); ?></a><?php echo esc_html__( ' to learn more about Script Dependency.', 'gdpr-cookie-consent' ); ?></p></c-col></c-row>
					<c-row v-show="is_script_dependency_on">
						<c-col class="col-sm-4"></c-col>
						<c-col class="col-sm-5">
							<v-select id="gdpr-cookie-consent-set-dependency" placeholder="Select an option" :options="header_dependency_list" v-model="header_dependency" @input="onHeaderDependencySelect"></v-select>
							<input type="hidden" name="gcc-header-dependency" :value="header_dependency">
						</c-col>
						<c-col class="col-sm-3"><label><?php esc_html_e( 'waits for: Header Scripts', 'gdpr-cookie-consent' ); ?></label></c-col>
					</c-row>
					<c-row v-show="is_script_dependency_on">
						<c-col class="col-sm-4"></c-col>
						<c-col class="col-sm-5">
							<v-select id="gdpr-cookie-consent-set-dependency" placeholder="Select an option" :options="footer_dependency_list" v-model="footer_dependency" @input="onFooterDependencySelect"></v-select>
							<input type="hidden" name="gcc-footer-dependency" :value="footer_dependency">
						</c-col>
						<c-col class="col-sm-3"><label><?php esc_html_e( 'waits for: Footer Scripts', 'gdpr-cookie-consent' ); ?></label></c-col>
					</c-row>
					<v-modal v-model="show_script_blocker" @click="showScriptBlockerForm">
						<div class="advanced-settings-wrapper">
							<div class="advances-settings-tittle-bar">
								<div class="advances-setting-tittle" slot="header"><?php esc_html_e('Advanced Settings', 'gdpr-cookie-consent'); ?></div>
								<img  @click="showScriptBlockerForm" class="add-new-entry-img" src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/cancel.svg'; ?>" alt="Add new entry logo">
							</div>
							<c-card>
							<c-card-body class="gdpr-script-blocker-table" v-if="scripts_list_total > 0">
								<table class="advanced-settings-table-container">
								<thead>
									<tr scope="col" class="gdpr-script-blocker-header">
									<th class="gdpr-cookie-consent-script-left" style="text-align: center;"><?php esc_html_e('Enabled', 'gdpr-cookie-consent'); ?></th>
									<th class="gdpr-cookie-consent-script-left"><?php esc_html_e('Name', 'gdpr-cookie-consent'); ?></th>
									<th class="gdpr-cookie-consent-script-left"><?php esc_html_e('Description', 'gdpr-cookie-consent'); ?></th>
									<th class="gdpr-cookie-consent-script-left"><?php esc_html_e('Category', 'gdpr-cookie-consent'); ?></th>
									</tr>
								</thead>
								<tbody>
									<tr v-for="script in scripts_list_data" :key="script['id']" :class="{'gdpr-script-blocker-data': true, 'gdpr-script-blocker-data-even': script['id'] % 2 === 0, 'gdpr-cookie-consent-script-blocker-row': true}">
									<td class="col-sm-2" style="text-align: center;">
										<c-switch
										v-bind="labelIcon"
										v-model="script['script_status']"
										id="gdpr-cookie-consent-script-status"
										variant="3d"
										color="success"
										:checked="script['script_status']"
										@update:checked="onSwitchScriptBlocker(script['id'])"
										></c-switch>
										<input type="hidden" name="script_status" v-model="script['script_status']">
									</td>
									<td class="col-sm-3 gdpr-cookie-consent-script-left">{{ script['script_title'] }}</td>
									<td class="col-sm-4 gdpr-cookie-consent-script-left">{{ script['script_description'] }}</td>
									<td class="col-sm-3">
										<v-select
										class="form-group"
										id="gdpr-cookie-consent-script-category"
										:reduce="label => label.code + ',' + script['id']"
										:options="category_list_options"
										v-model="script['script_category_label']"
										@input="onScriptCategorySelect"
										></v-select>
										<input type="hidden" name="script_category" v-model="script['script_category']">
									</td>
									</tr>
								</tbody>
								</table>
							</c-card-body>
							</c-card>
						</div>
					</v-modal>
				</c-card-body>
					<c-row>
						<c-col class="col-sm-32"><div id="gdpr-cookie-consent-settings-cookie-notice"><?php esc_html_e( 'Whitelist Scripts', 'gdpr-cookie-consent' ); ?> <tooltip text="<?php esc_attr_e( 'Mark trusted scripts that don’t require blocking, even before consent is granted.', 'gdpr-cookie-consent' ); ?>"></tooltip></div></c-col>
					</c-row>
					<c-card-body  style="position:relative;">
						<!-- Whitelist Scripts Card -->
						<c-row :class="{ 'overlay-whitelistscript-style': enable_safe}"v-show="enable_safe">
						<img id="safe-mode-activate-img"src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/safe-mode-lock.png'; ?>" alt="WP Cookie Consent Logo">
							<?php
							esc_attr_e(
								'Safe Mode enabled. Disable it in Advanced > Cookie & Privacy to configure Whitelist Scripts settings.',
								'gdpr-cookie-consent'
							);
							?>
						</c-row>
						<?php $this->whitelist_script(); ?>
					</c-card-body>
			</c-card>
		</c-tab>
		<?php
	}

	/**
	 * Field for whitelisting scripts.
	 */
	public function whitelist_script() {
		// latest save.

		$fieldname = 'whitelist_script';
		$options   = get_option( 'wpl_options_custom-scripts' );
		$values    = isset( $options[ $fieldname ] ) ? $options[ $fieldname ] : false;

		if ( empty( $values ) ) {
			$values = array(
				array(
					'name'   => __( 'Example', 'gdpr-cookie-consent' ),
					'urls'   => array( 'https://www.example.com' ),
					'enable' => '0',
				),
			);
		}

		foreach ( $values as $key => $value ) {
			// All the value getting in the $value is already escaped so it not needed to do here.
			echo $this->get_whitelist_script_html( $value, $key ); // phpcs:ignore
		}

		?>
		<div class="wpl-whitelist-add-new-container">
			<button id="wpl-whitelist-add-new" type="button" class="button wpl_script_add" data-type="whitelist_script"><?php esc_html_e( 'Add New Entry', 'gdpr-cookie-consent' ); ?><img class="add-new-entry-img" src="<?php echo esc_url( GDPR_COOKIE_CONSENT_PLUGIN_URL ) . 'admin/images/add_new_entry.svg'; ?>" alt="Add new entry logo"></button>
		</div>
		<?php
	}

	/**
	 * Get HTML for whitelisting scripts.
	 *
	 * @param mixed $value The value for whitelisting.
	 * @param int   $i An integer parameter.
	 * @param bool  $open A boolean parameter indicating whether it should be open or not (default is false).
	 */
	public function get_whitelist_script_html( $value, $i, $open = false ) {
			$default_index = array(
				'name'   => __( 'New entry', 'gdpr-cookie-consent' ) . ' ' . $i,
				'urls'   => array( '' ),
				'enable' => '1',
			);

			$value   = wp_parse_args( $value, $default_index );
			$enabled = $value['enable'] ? 'checked="checked"' : '';
			$action  = $value['enable'] ? 'disable' : 'enable';
			$size    = 15;
			$color   = '';

			$html            = '
            <div class="multiple-field">
                <div>
                    <label>' . __( 'Name', 'gdpr-cookie-consent' ) . '</label>
                </div>
                <div>
				<label for="wpl_whitelist_script[' . $i . ']['.$value['name'].']" class="screen-reader-text">'.__('wpl whitelist script','gdpr-cookie-consent').'.</label>
                    <input type="text"
							id="wpl_whitelist_script[' . $i . ']['.$value['name'].']"
                    		data-name="name"
                           class="wpl_name wpl-whitelist-name-field"
                           name="wpl_whitelist_script[' . $i . '][name]"
                           value="' . esc_attr( $value['name'] ) . '">
                </div>
                <div>
                    <label>' . __( 'URLs that should be whitelisted.', 'gdpr-cookie-consent' ) . '' . '</label>
                </div>
                      <div>
                      <div class="wpl-hidden wpl-url-template">
                      	<div>
						<label for="wpl_whitelist_script[' . $i . ']" class="screen-reader-text">'.__('wpl whitelist script','gdpr-cookie-consent').'.</label>
						<input type="text"
							   data-name="urls"
							   id="wpl_whitelist_script[' . $i . ']"
							   name="wpl_whitelist_script[' . $i . '][urls][]"
							   value=""><button type="button" aria-label="remove url" class="wpl_remove_url">' . '<svg aria-hidden="true" focusable="false" role="img" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"
							   height="' . $size . '" >
							   <path fill="' . $color . '" d="M400 288h-352c-17.69 0-32-14.32-32-32.01s14.31-31.99 32-31.99h352c17.69 0 32 14.3 32 31.99S417.7 288 400 288z"/>
						   </svg>' . '</button></div></div>
                      ';
					$counter = 0;
			if ( empty( $value['urls'] ) ) {
				$value['urls'] = array( ' ' );
			}
			foreach ( $value['urls'] as $url ) {
				++$counter;
				
				$html .= '<div class="wpl-whitelist-plus-minus"><label class="screen-reader-text" for="whitelist_url_' . $i . '_' . $counter . '">Whitelist URL ' . $counter . '</label>
							<input type="text"
							data-name="urls"
							id="whitelist_url_' . $i . '_' . $counter . '"
							class="wpl-whitelist-plus-script-field"
							name="wpl_whitelist_script[' . $i . '][urls][]"
							value="' . esc_attr( $url ) . '">';
				if ( $counter == 1 ) {
					$html .= '<button type="button" class="wpl_add_url" aria-label="add url">' . '<svg aria-hidden="true" focusable="false" role="img" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"
							height="' . $size . '" >
							<path fill="' . $color . '" d="M432 256c0 17.69-14.33 32.01-32 32.01H256v144c0 17.69-14.33 31.99-32 31.99s-32-14.3-32-31.99v-144H48c-17.67 0-32-14.32-32-32.01s14.33-31.99 32-31.99H192v-144c0-17.69 14.33-32.01 32-32.01s32 14.32 32 32.01v144h144C417.7 224 432 238.3 432 256z"/>
						</svg>' . '</button>';
				} else {
					$html .= '<button type="button" class="wpl_remove_url" aria-label="remove url">' . '<svg aria-hidden="true" focusable="false" role="img" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"
							height="' . $size . '" >
							<path fill="' . $color . '" d="M400 288h-352c-17.69 0-32-14.32-32-32.01s14.31-31.99 32-31.99h352c17.69 0 32 14.3 32 31.99S417.7 288 400 288z"/>
						</svg>' . '</button>';
				}
				$html .= '</div>';
			}

			$html         .= '</div>
                <div class="wpl-multiple-field-button-footer">
                    <button id="wpl-whitelist-save-btn" class="button button-primary wpl_script_save" type="button" data-id="' . $i . '" data-type="whitelist_script" data-action="save">' . __( 'Save', 'gdpr-cookie-consent' ) . '</button>
					<button id="wpl-whitelist-remove-btn" class="button button-primary button-red wpl_script_save" type="button" data-id="' . $i . '" data-type="whitelist_script" data-action="remove">' . __( 'Remove', 'gdpr-cookie-consent' ) . '</button>
                </div>
            </div>';
			$title         = esc_html( $value['name'] ) !== '' ? esc_html( $value['name'] ) : __( 'New entry', 'gdpr-cookie-consent' );
			$custom_button = '<div class="wpl-checkbox wpl_script_save" data-action="' . $action . '" data-type="whitelist_script" data-id="' . $i . '">
								<input type="hidden"
									   value="0"
										name="wpl_whitelist_script[' . $i . '][enable]">
								<label for="wpl-checkbox-enable-' . $i . '" class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: whitelist entry name. */ __( 'Enable whitelist entry %s', 'gdpr-cookie-consent' ), $value['name'] ) ) . '</label>
								<input type="checkbox"
									   id="wpl-checkbox-enable-' . $i . '"
									   name="wpl_whitelist_script[' . $i . '][enable]"
									   class="wpl-checkbox wpl-enable"
									   size="40"
									   value="1"
									   data-name="enable"
									   ' . $enabled . '/>
								<label class="wpl-label" aria-hidden="true"></label>
							</div>';

			return $this->wpl_panel( $title, $html, $custom_button, '', false, $open );
	}

	/**
	 * Whitelist Script Panel.
	 *
	 * @param string $title       The title for the script panel.
	 * @param string $html        The HTML content for the script panel.
	 * @param string $custom_btn  Optional custom button for the panel.
	 * @param string $validate    Validation information for the panel.
	 * @param bool   $echo        Whether to echo the panel content (default is true).
	 * @param bool   $open        Whether the panel should be open or closed (default is false).
	 *
	 * @return string|void The panel content if $echo is false, otherwise void.
	 */
	public function wpl_panel( $title, $html, $custom_btn = '', $validate = '', $echo = true, $open = false ) {
		if ( $title == '' ) {
			return '';
		}
		$open_class = $open ? 'open' : '';

		$output = '
        <details class="wpl-panel wpl-slide-panel wpl-toggle-active" ' . $open_class . '>
        	<summary>
				<div class="wpl-panel-title">

					<span class="wpl-title">' . $title . '</span>

					<span>' . $validate . '</span>

					<span class="wpl-custom-btns">' . $custom_btn . '</span>

					<div class="wpl-icon wpl-open"></div>

				</div>
            </summary>
            <div class="wpl-panel-content">
                ' . $html . '
            </div>
        </details>';

		if ( $echo ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is safely escaped at source.
			echo $output;
		} else {
			return $output;
		}
	}

	/**
	 * Add a script.
	 */
	public function wpl_ajax_script_add() {

		if ( ! check_ajax_referer( 'wpl_save_script_nonce', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Security Check Failed, Unauthorized access' ), 403 );
		}
		// Capability check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized access' ) );
			exit;
		}

		$html  = '';
		$error = false;

		if ( ! isset( $_POST['type'] ) || ( $_POST['type'] !== 'whitelist_script' ) ) {
			$error = true;
		}

		if ( ! $error ) {
			// clear cache.
			delete_transient( 'wpl_blocked_scripts' );
			$scripts = get_option( 'wpl_options_custom-scripts' );

			if ( ! is_array( $scripts ) ) {
				$scripts = array(
					'whitelist_script' => array(),
				);
			}

			if ( $_POST['type'] === 'whitelist_script' ) {
				if ( ! is_array( $scripts['whitelist_script'] ) ) {
					$scripts['whitelist_script'] = array();
				}
				$new_id                                 = ! empty( $scripts['whitelist_script'] ) ? max( array_keys( $scripts['whitelist_script'] ) ) + 1 : 1;
				$scripts['whitelist_script'][ $new_id ] = array(
					'name'   => '',
					'urls'   => array(),
					'enable' => '1',
				);
				$html                                   = $this->get_whitelist_script_html( array(), $new_id, true );
			}
			update_option( 'wpl_options_custom-scripts', $scripts );
		}

		$data = array(
			'success' => ! $error,
			'html'    => $html,
		);

		$response = wp_json_encode( $data );
		header( 'Content-Type: application/json' );
		// The content of the response variable is already escaped.
		echo $response; //phpcs:ignore 
		exit;
	}

	/**
	 * Save script center data.
	 */
	public function wpl_ajax_script_save() {
		// Verify Nonce.
		if ( ! check_ajax_referer( 'wpl_save_script_nonce', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Security Check Failed, Unauthorized access' ), 403 );
		}
		 // Capability check
		 if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized access' ) );
			exit;
		}
		$error = false;

		if ( ! isset( $_POST['data'] ) ) {
			$error = true;
		}
		if ( ! isset( $_POST['id'] ) ) {
			$error = true;
		}
		if ( ! isset( $_POST['type'] ) ) {
			$error = true;
		}

		// clear transients when updating script.
		delete_transient( 'wpl_blocked_scripts' );
		if ( $_POST['type'] !== 'whitelist_script' ) {
			$error = true;
		}
		if ( ! isset( $_POST['button_action'] ) ) {
			$error = true;
		}
		if ( $_POST['button_action'] !== 'save' && $_POST['button_action'] !== 'enable' && $_POST['button_action'] !== 'disable' && $_POST['button_action'] !== 'remove' ) {
			$error = true;
		}
		if ( ! $error ) {
			$id      = intval( $_POST['id'] );
			$type    = sanitize_text_field( wp_unslash( $_POST['type'] ) );
			$action  = sanitize_title( wp_unslash( $_POST['button_action'] ) );
			$data = json_decode( isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '', true );
			$data = is_array( $data ) ? map_deep( $data, 'sanitize_text_field' ) : array();
			$scripts = get_option( 'wpl_options_custom-scripts', array() );
			if ( ! $error ) {
				if ( $action === 'remove' ) {
					unset( $scripts[ $type ][ $id ] );
				} else {
					$scripts[ $type ][ $id ] = $this->sanitize_custom_scripts( $data );
				}
				update_option( 'wpl_options_custom-scripts', $scripts );
			}
		}

		$data = array(
			'success' => ! $error,
		);

		$response = wp_json_encode( $data );
		header( 'Content-Type: application/json' );
		// The content of the response variable is already escaped.
		echo $response; //phpcs:ignore 
		exit;
	}

	/**
	 * Sanitize a custom script structure.
	 *
	 * @param array $arr The array to be sanitized.
	 *
	 * @return array|mixed The sanitized array.
	 */
	public function sanitize_custom_scripts( $arr ) {
		if ( isset( $arr['name'] ) ) {
			$arr['name'] = sanitize_text_field( $arr['name'] );
		}
		if ( isset( $arr['async'] ) ) {
			$arr['async'] = intval( $arr['async'] );
		}
		if ( isset( $arr['category'] ) ) {
			$arr['category'] = sanitize_title( $arr['category'] );
		}
		if ( isset( $arr['category'] ) ) {
			$arr['category'] = sanitize_title( $arr['category'] );
		}
		if ( isset( $arr['enable_placeholder'] ) ) {
			$arr['enable_placeholder'] = intval( $arr['enable_placeholder'] );
		}
		if ( isset( $arr['iframe'] ) ) {
			$arr['iframe'] = intval( $arr['iframe'] );
		}
		if ( isset( $arr['placeholder_class'] ) ) {
			$arr['placeholder_class'] = sanitize_text_field( $arr['placeholder_class'] );
		}
		if ( isset( $arr['placeholder'] ) ) {
			$arr['placeholder'] = sanitize_title( $arr['placeholder'] );
		}
		if ( isset( $arr['enable_dependency'] ) ) {
			$arr['enable_dependency'] = intval( $arr['enable_dependency'] );
		}
		if ( isset( $arr['dependency'] ) ) {
			// maybe split array from ajax save.
			if ( is_array( $arr['dependency'] ) ) {
				foreach ( $arr['dependency'] as $key => $value ) {
					if ( strpos( $value, '|:|' ) !== false ) {
						$result = explode( '|:|', $value );
						unset( $arr['dependency'][ $key ] );
						$arr['dependency'][ $result[0] ] = $result[1];
					}
				}
			}
			// don't have to be valid URLs, so don't sanitize as such.
			$arr['dependency'] = array_map( 'sanitize_text_field', $arr['dependency'] );
			$arr['dependency'] = array_filter( array_map( 'trim', $arr['dependency'] ) );
		}

		if ( isset( $arr['enable'] ) ) {
			$arr['enable'] = intval( $arr['enable'] );
		}

		if ( isset( $arr['urls'] ) ) {
			// don't have to be valid URLs, so don't sanitize as such.
			$arr['urls'] = array_map( 'sanitize_text_field', $arr['urls'] );
			$arr['urls'] = array_filter( array_map( 'trim', $arr['urls'] ) );
		}
		return $arr;
	}

	/**
	 * Return Scripts.
	 *
	 * @since 3.0.0
	 * @param int $offset Offset.
	 * @param int $limit Limit.
	 * @return array
	 */
	public function get_cookie_scripts( $offset = 0, $limit = 100 ) {
		global $wpdb;
		$out = array(
			'total' => 0,
			'data'  => array(),
		);

		$count_arr = $wpdb->get_row( 'SELECT COUNT(id) AS ttnum FROM `' . $wpdb->prefix . 'wpl_cookie_scripts`', ARRAY_A ); // db call ok; no-cache ok.
		if ( $count_arr ) {
			$out['total'] = $count_arr['ttnum'];
		}

		$data_arr = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . $wpdb->prefix . 'wpl_cookie_scripts` ORDER BY id ASC LIMIT %d, %d', array( $offset, $limit ) ), ARRAY_A ); // db call ok; no-cache ok.
		if ( $data_arr ) {
			$out['data'] = $data_arr;
		}
		return $out;
	}

	/**
	 * Returns script categories.
	 *
	 * @since 3.0.0
	 * @return array|null|object
	 */
	public function get_categories() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'gdpr_cookie_scan_categories';
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE '%s'", $wpdb->esc_like( $table_name ) ) ) == $table_name ) {
			$data_arr = $wpdb->get_results( 'SELECT `id_gdpr_cookie_category`, `gdpr_cookie_category_slug`, `gdpr_cookie_category_name` FROM `' . $wpdb->prefix . 'gdpr_cookie_scan_categories`' );
		} // db call ok; no-cache ok.
		return $data_arr;
	}

	/**
	 * Returns script category by ID.
	 *
	 * @since 3.0.0
	 * @param string $id ID.
	 * @return array|null|object
	 */
	public function get_category_by_id( $id = '' ) {
		global $wpdb;
		$data_arr   = array();
		$table_name = $wpdb->prefix . 'gdpr_cookie_scan_categories';
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE '%s'", $wpdb->esc_like( $table_name ) ) ) == $table_name ) {
			if ( isset( $id ) && ! empty( $id ) ) {
				$data_arr = $wpdb->get_results( $wpdb->prepare( 'SELECT `id_gdpr_cookie_category`, `gdpr_cookie_category_slug`, `gdpr_cookie_category_name` FROM `' . $wpdb->prefix . 'gdpr_cookie_scan_categories` WHERE id_gdpr_cookie_category = %d', array( $id ) ) );  // db call ok; no-cache ok.
			}
		}
		return $data_arr;
	}

	/**
	 * Returns script category by slug.
	 *
	 * @since 3.0.0
	 * @param string $slug Slug.
	 * @return array|null|object
	 */
	public function get_category_by_slug( $slug = '' ) {
		global $wpdb;
		$data_arr   = array();
		$table_name = $wpdb->prefix . 'gdpr_cookie_scan_categories';
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE '%s'", $wpdb->esc_like( $table_name ) ) ) == $table_name ) {
			if ( isset( $slug ) && ! empty( $slug ) ) {
				$data_arr = $wpdb->get_results( $wpdb->prepare( 'SELECT `id_gdpr_cookie_category`, `gdpr_cookie_category_slug`, `gdpr_cookie_category_name` FROM `' . $wpdb->prefix . 'gdpr_cookie_scan_categories` WHERE gdpr_cookie_category_slug = %s', array( $slug ) ) );  // db call ok; no-cache ok.
			}
		}
		return $data_arr;
	}

	/**
	 * Returns blocking script patterns.
	 *
	 * @since 3.0.0
	 * @return mixed|void
	 */
	public function wpl_get_script_patterns() {
		$script_patterns = apply_filters(
			'wpl_script_patterns',
			array(
				// `js`/`src`/`url` and html_elem values are URL fragments matched in src,
				// href and data attributes (and in inline loaders); `js_needle` values are
				// code fragments matched in inline scripts. Keep needles specific: a
				// generic one blocks first-party code.
				'googleanalytics'      => array(
					'label'     => __( 'GA4', 'gdpr-cookie-consent' ),
					'src'       => 'google-analytics.com',
					'js'        => array(
						'googletagmanager.com/gtag/js?id=G-',
						'googletagmanager.com/gtag/js?id=UA-',
						'google-analytics.com/analytics.js',
						'google-analytics.com/ga.js',
					),
					'js_needle' => array(
						'google-analytics.com/analytics.js',
						'google-analytics.com/ga.js',
						'stats.g.doubleclick.net/dc.js',
						'window.ga=window.ga',
						'_getTracker',
						'__gaTracker',
						'GoogleAnalyticsObject',
					),
					'cc'        => 'analytics',
				),
				'facebook_pixel'       => array(
					'label'     => __( 'Meta Pixel', 'gdpr-cookie-consent' ),
					// Any locale, not only en_US.
					'js'        => 'connect.facebook.net/',
					'js_needle' => array(
						'fbevents.js',
						'fbq(',
					),
					'cc'        => 'marketing',
					'html_elem' => array(
						array(
							'name' => 'img',
							'attr' => 'src:facebook.com/tr',
						),
					),
				),
				'google_tag_manager'   => array(
					'label'     => __( 'Google Tag Manager', 'gdpr-cookie-consent' ),
					'src'       => 'googletagmanager.com/ns.html',
					'js'        => array(
						'googletagmanager.com/gtm.js',
						'googletagmanager.com/gtag/js',
					),
					'js_needle' => array(
						'googletagmanager.com/gtm',
					),
					'cc'        => 'analytics',
				),
				'hotjar'               => array(
					'label'     => __( 'Hotjar', 'gdpr-cookie-consent' ),
					'js'        => array( 'static.hotjar.com/', 'script.hotjar.com/' ),
					'js_needle' => array(
						'static.hotjar.com/c/hotjar-',
						'_hjSettings',
					),
					'cc'        => 'analytics',
				),
				'google_publisher_tag' => array(
					'label'     => __( 'Google Publisher Tag', 'gdpr-cookie-consent' ),
					'js'        => array(
						'googletagservices.com/tag/js/gpt.js',
						'securepubads.g.doubleclick.net/tag/js/gpt.js',
						'googleadservices.com/pagead/conversion.js',
						'googletagmanager.com/gtag/js?id=AW-',
						'googletagmanager.com/gtag/js?id=DC-',
					),
					'js_needle' => array(
						'googletag.pubads',
						'googletag.enableServices',
						'googletag.display',
						'googletagservices.com/tag/js/gpt.js',
						'googleadservices.com/pagead/conversion.js',
					),
					'cc'        => 'marketing',
					'html_elem' => array(
						array(
							'name' => 'img',
							'attr' => 'src:pubads.g.doubleclick.net/gampad',
						),
						array(
							'name' => 'img',
							'attr' => 'src:googleads.g.doubleclick.net/pagead',
						),
					),
				),
				'youtube_embed'        => array(
					'label'     => __( 'Youtube embed', 'gdpr-cookie-consent' ),
					'js'        => array(
						'youtube.com/player_api',
						'youtube.com/iframe_api',
						'youtube.com/s/player/',
					),
					'js_needle' => array(
						'onYouTubePlayerAPIReady',
						'YT.Player',
						'onYouTubeIframeAPIReady',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:youtube.com/embed',
						),
						array(
							'name' => 'iframe',
							'attr' => 'src:youtube-nocookie.com/embed',
						),
						array(
							'name' => 'iframe',
							'attr' => 'src:youtu.be',
						),
					),
				),
				'vimeo_embed'          => array(
					'label'     => __( 'Vimeo embed', 'gdpr-cookie-consent' ),
					'js'        => 'player.vimeo.com/api/player.js',
					'js_needle' => array(
						'vimeo.com/api/oembed',
						'Vimeo.Player',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:player.vimeo.com/video',
						),
					),
				),
				'google_maps'          => array(
					'label'     => __( 'Google maps', 'gdpr-cookie-consent' ),
					'js'        => 'maps.googleapis.com/maps/api',
					'js_needle' => array(
						'maps.googleapis.com/maps/api',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:google.com/maps/embed',
						),
						array(
							'name' => 'iframe',
							'attr' => 'src:maps.google.com/maps',
						),
						array(
							'name' => 'iframe',
							'attr' => 'src:google.com/maps?',
						),
					),
				),
				'addthis_widget'       => array(
					'label'     => __( 'Addthis widget', 'gdpr-cookie-consent' ),
					'js'        => 's7.addthis.com/js',
					'js_needle' => array(
						'addthis_widget',
					),
					'cc'        => 'marketing',
				),
				'sharethis_widget'     => array(
					'label'     => __( 'Sharethis widget', 'gdpr-cookie-consent' ),
					'js'        => 'platform-api.sharethis.com/js/sharethis.js',
					'js_needle' => array(
						'sharethis.js',
					),
					'cc'        => 'marketing',
				),
				'twitter_widget'       => array(
					'label'     => __( 'Twitter widget', 'gdpr-cookie-consent' ),
					'js'        => 'platform.twitter.com/widgets.js',
					'js_needle' => array(
						'platform.twitter.com/widgets.js',
						'twttr.widgets',
						'twttr.events',
						'twttr.ready',
					),
					'cc'        => 'marketing',
				),
				'soundcloud_embed'     => array(
					'label'     => __( 'Soundcloud embed', 'gdpr-cookie-consent' ),
					'js'        => 'connect.soundcloud.com',
					'js_needle' => array(
						'SC.initialize',
						'SC.Widget',
						'connect.soundcloud.com',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:w.soundcloud.com/player',
						),
						array(
							'name' => 'iframe',
							'attr' => 'src:api.soundcloud.com',
						),
					),
				),
				'slideshare_embed'     => array(
					'label'     => __( 'Slideshare embed', 'gdpr-cookie-consent' ),
					'js'        => 'slideshare.net/api/oembed',
					'js_needle' => array(
						'slideshare.net/api/oembed',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:slideshare.net/slideshow',
						),
					),
				),
				'linkedin_widget'      => array(
					'label'     => __( 'Linkedin widget/Analytics', 'gdpr-cookie-consent' ),
					'js'        => array(
						'platform.linkedin.com/in.js',
						'snap.licdn.com/li.lms-analytics/',
					),
					'js_needle' => array(
						'platform.linkedin.com/in.js',
						'snap.licdn.com/li.lms-analytics/insight.min.js',
						'_linkedin_partner_id',
					),
					'cc'        => 'analytics',
					'html_elem' => array(
						array(
							'name' => 'img',
							'attr' => 'src:dc.ads.linkedin.com/collect/',
						),
						array(
							'name' => 'img',
							'attr' => 'src:px.ads.linkedin.com/collect',
						),
					),
				),
				'instagram_embed'      => array(
					'label'     => __( 'Instagram embed', 'gdpr-cookie-consent' ),
					'js'        => 'instagram.com/embed.js',
					'js_needle' => array(
						'instagram.com/embed.js',
						'api.instagram.com/oembed',
					),
					'cc'        => 'preferences',
					'html_elem' => array(
						array(
							'name' => 'iframe',
							'attr' => 'src:instagram.com/p/',
						),
					),
				),
				'pinterest'            => array(
					'label'     => __( 'Pinterest widget', 'gdpr-cookie-consent' ),
					'js'        => 'assets.pinterest.com/js/pinit.js',
					'js_needle' => array(
						'assets.pinterest.com/js/pinit.js',
					),
					'cc'        => 'marketing',
				),
				'tawk'                 => array(
					'label'     => __( 'Tawk widget', 'gdpr-cookie-consent' ),
					'js'        => 'embed.tawk.to',
					'js_needle' => array(
						'embed.tawk.to',
					),
					'cc'        => 'preferences',
				),
				'hubspot'              => array(
					'label'     => __( 'Hubspot Analytics', 'gdpr-cookie-consent' ),
					'js'        => array(
						'js.hs-scripts.com',
						'js.hs-analytics.net',
						'js.hsforms.net',
					),
					'js_needle' => array(
						'js.hsforms.net',
						'js.hs-scripts.com',
						'static.hsappstatic.net',
					),
					'cc'        => 'analytics',
				),
				'recaptcha'            => array(
					'label' => __( 'Google Recaptcha', 'gdpr-cookie-consent' ),
					'js'    => array(
						'google.com/recaptcha/',
						'recaptcha.net/recaptcha/',
						'gstatic.com/recaptcha/',
					),
					'cc'    => 'analytics',
				),
				'adsense'              => array(
					'label'     => __( 'Google Adsense', 'gdpr-cookie-consent' ),
					'js'        => 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js',
					'js_needle' => array( 'adsbygoogle.js', 'adsbygoogle = window.adsbygoogle' ),
					'cc'        => 'marketing',
				),
				'matomo'               => array(
					'label'     => __( 'Matomo Analytics', 'gdpr-cookie-consent' ),
					'js'        => array( 'matomo.js', 'piwik.js' ),
					'js_needle' => array(
						'_paq.push',
						'_mtm.push',
					),
					'cc'        => 'analytics',
				),
			)
		);
		foreach ( $script_patterns as $key => $value ) {
			$script_patterns[ $key ]['has_src']       = false;
			$script_patterns[ $key ]['has_js']        = false;
			$script_patterns[ $key ]['has_js_needle'] = false;
			$script_patterns[ $key ]['has_cc']        = false;
			$script_patterns[ $key ]['has_html_elem'] = false;
			$script_patterns[ $key ]['has_url']       = false;
			$script_patterns[ $key ]['internal_cb']   = false;

			if ( isset( $value['src'] ) ) {
				$script_patterns[ $key ]['has_src'] = true;
			} else {
				$script_patterns[ $key ]['src'] = '';
			}
			if ( isset( $value['js'] ) ) {
				$script_patterns[ $key ]['has_js'] = true;
			} else {
				$script_patterns[ $key ]['js'] = '';
			}
			if ( isset( $value['js_needle'] ) ) {
				$script_patterns[ $key ]['has_js_needle'] = true;
			} else {
				$script_patterns[ $key ]['js_needle'] = '';
			}
			if ( isset( $value['cc'] ) ) {
				$script_patterns[ $key ]['has_cc'] = true;
			} else {
				$script_patterns[ $key ]['cc'] = '';
			}
			if ( isset( $value['html_elem'] ) ) {
				$script_patterns[ $key ]['has_html_elem'] = true;
			} else {
				$script_patterns[ $key ]['html_elem'] = '';
			}
			if ( isset( $value['url'] ) ) {
				$script_patterns[ $key ]['has_url'] = true;
			} else {
				$script_patterns[ $key ]['url'] = '';
			}
			$cb = 'wpl_automate_default';
			if ( ! isset( $value['callback'] ) ) {
				$script_patterns[ $key ]['callback'] = $cb;
			} else {
				$cb = $script_patterns[ $key ]['callback'];
			}
			if ( method_exists( $this, $cb ) ) {
				$script_patterns[ $key ]['internal_cb'] = true;
			}
		}
		return $script_patterns;
	}

	/**
	 * Returns regex patterns.
	 *
	 * @since 3.0.0
	 * @return mixed|void
	 */
	public function wpl_get_regex_patterns() {
		$regex_patterns = apply_filters(
			'wpl_regex_patterns',
			array(
				'_regexParts'                 => array(
					'-lookbehindImg'       => '(?<!src=")',
					'-lookbehindLink'      => '(?<!href=")',
					'-lookbehindLinkImg'   => '(?<!href=")(?<!src=")',
					'-lookbehindShortcode' => '(?<!])',
					'-lookbehindAfterBody' => '(?<=\<body\>)',
					'-lookaheadBodyEnd'    => '(?=.*\</body\>)',
					'-lookaheadHeadEnd'    => '(?=.*\</head\>)',
					'randomChars'          => '[^\s\["\']+',
					'srcSchemeWww'         => '(?:https?://|//)?(?:[www\.]{4})?',
				),
				'_regexScriptBasic'           => '\<script.+?\</script\>',
				'_regexScriptTagOpen'         => '\<script[^\>]*?\>',
				'_regexScriptTagClose'        => '\</script\>',
				'_regexScriptAllAdvanced'     => '\<script[^>]*?\>((?!\</script\>).*?)?\</script\>',
				'_regexScriptHasNeedle'       => '\<script[^>]*?\>(?!\</script>)[^<]*%s[^<]*\</script\>',
				'_regexScriptSrc'             => '\<script[^>]+?src=("|\')((https?:)?//(?:[www\.]{4})?%s%s[^\s"\']*?)("|\')[^>]*\>[^<]*\</script\>',
				'_regexIframeBasic'           => '\<iframe.+?\</iframe\>',
				'_regexIframe'                => '\<iframe[^>]+?src=("|\')((https?://|//)?(?:[www\.]{4})?%s%s[^"\']*?)("|\')[^>]*\>(?:(?!\<iframe).*?)\</iframe\>',
				'_regexHtmlElemWithAttr'      => '\<%s[^>]+?%s=(?:"|\')(?:%s%s[^"\']*?)(?:"|\')[^>]*(?:\>((?!\<%s).*?)\</%s\>|/\>)',
				'_regexHtmlElemWithAttrTypeA' => '\<%s[^>]+?%s= (?:"|\')(?:%s%s[^"\']*?)(?:"|\')[^>]*(?:\>)',
			)
		);
		return $regex_patterns;
	}

	/**
	 * Parse url for subdomain.
	 *
	 * @since 3.0.0
	 * @param string $url URL.
	 * @param string $subdomain Sub Domain.
	 * @return null|string|string[]
	 */
	public function wpl_get_url_without_schema_subdomain( $url = '', $subdomain = 'www' ) {

		$url = preg_replace( "#(https?://|//|$subdomain\.)#", '', $url );
		return ( null === $url ) ? '' : $url;
	}

	/**
	 * Escapes string for regex chars.
	 *
	 * @since 3.0.0
	 * @param string $str String to be escaped.
	 * @return null|string|string[]
	 */
	public function wpl_escape_regex_chars( $str = '' ) {
		$chars = array( '^', '$', '(', ')', '<', '>', '.', '*', '+', '?', '[', '{', '\\', '|' );
		foreach ( $chars as $k => $char ) {
			$chars[ $k ] = '\\' . $char;
		}
		$replaced = preg_replace( '#(' . join( '|', $chars ) . ')#', '\\\${1}', $str );
		return ( null !== $replaced ) ? $replaced : $str;
	}

	/**
	 * Returns clean url.
	 *
	 * @since 3.0.0
	 * @param string $url url.
	 * @param bool   $strip_subdomain Sub domain strip.
	 * @param string $subdomain Sub domain.
	 * @return null|string|string[]
	 */
	public function wpl_get_clean_url( $url = '', $strip_subdomain = false, $subdomain = 'www' ) {
		if ( ! is_string( $url ) ) {
			return '';
		}

		$regex_subdomain = '';
		if ( $strip_subdomain && is_string( $subdomain ) ) {
			$subdomain = trim( $subdomain );
			if ( '' !== $subdomain ) {
				$regex_subdomain = $this->wpl_escape_regex_chars( "$subdomain." );
			}
		}

		$regex = '^' .
			'https?://' .
			$regex_subdomain .
			'([^/?]+)' .
			'(.*)' .
			'$';

		$url = preg_replace( "#$regex#", '${1}', $url );
		return ( null === $url ) ? '' : $url;
	}
}
new Gdpr_Cookie_Consent_Script_Blocker();

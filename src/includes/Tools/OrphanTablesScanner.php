<?php
/**
 * Safe scanner and cleaner for database tables left behind by deleted plugins.
 *
 * @package Speedex
 */

namespace Speedex\Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classifies WordPress-prefixed database tables while strictly protecting core tables
 * and all installed plugins (both active and inactive).
 */
final class OrphanTablesScanner {

	/**
	 * Core WordPress single-site and multisite table suffixes (never deletable).
	 */
	const CORE_TABLES = array(
		'commentmeta',
		'comments',
		'links',
		'options',
		'postmeta',
		'posts',
		'term_relationships',
		'term_taxonomy',
		'termmeta',
		'terms',
		'usermeta',
		'users',
		'blogs',
		'blogmeta',
		'registration_log',
		'signups',
		'site',
		'sitemeta',
	);

	/**
	 * Known plugin table suffix => plugin directory slug signatures.
	 * Only matches are marked 'known_deleted' when the plugin slug is absent from installed plugins.
	 */
	const KNOWN_PLUGIN_SIGNATURES = array(
		'yoast_indexable'             => 'wordpress-seo',
		'yoast_indexable_hierarchy'   => 'wordpress-seo',
		'yoast_migrations'            => 'wordpress-seo',
		'yoast_primary_term'          => 'wordpress-seo',
		'yoast_seo_links'             => 'wordpress-seo',
		'yoast_seo_meta'              => 'wordpress-seo',
		'rank_math_404_logs'          => 'seo-by-rank-math',
		'rank_math_internal_links'    => 'seo-by-rank-math',
		'rank_math_internal_meta'     => 'seo-by-rank-math',
		'rank_math_redirections'      => 'seo-by-rank-math',
		'rank_math_redirections_cache' => 'seo-by-rank-math',
		'redirection_items'           => 'redirection',
		'redirection_groups'          => 'redirection',
		'redirection_logs'            => 'redirection',
		'redirection_404'             => 'redirection',
		'e_events'                    => 'elementor',
		'e_submissions'               => 'elementor-pro',
		'e_submissions_actions_log'   => 'elementor-pro',
		'e_submissions_values'        => 'elementor-pro',
		'e_notes'                     => 'elementor-pro',
		'e_notes_users_relations'     => 'elementor-pro',
		'wfconfig'                    => 'wordfence',
		'wfhits'                      => 'wordfence',
		'wflogins'                    => 'wordfence',
		'wfissues'                    => 'wordfence',
		'wfbannedip'                  => 'wordfence',
		'duplicator_packages'         => 'duplicator',
		'wc_orders'                   => 'woocommerce',
		'wc_product_meta_lookup'      => 'woocommerce',
		'woocommerce_sessions'        => 'woocommerce',
		'litespeed_url'               => 'litespeed-cache',
		'litespeed_url_file'          => 'litespeed-cache',
		'litespeed_avatar'            => 'litespeed-cache',
		'actionscheduler_actions'     => 'action-scheduler',
		'actionscheduler_claims'      => 'action-scheduler',
		'actionscheduler_groups'      => 'action-scheduler',
		'actionscheduler_logs'        => 'action-scheduler',
	);

	/**
	 * Shared library table prefixes used internally by many active WordPress plugins.
	 * Never flagged as deleted/orphan tables.
	 */
	const PROTECTED_LIBRARY_PREFIXES = array(
		'actionscheduler_',
		'wc_',
		'woocommerce_',
		'e_',
		'rank_math_',
		'litespeed_',
		'wpforms_',
		'wpmailsmtp_',
		'easy_mcp_ai_',
	);

	/**
	 * WordPress database instance.
	 *
	 * @var object|null
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param object|null $wpdb Optional wpdb override for testing.
	 */
	public function __construct( $wpdb = null ) {
		if ( null === $wpdb && isset( $GLOBALS['wpdb'] ) ) {
			$wpdb = $GLOBALS['wpdb'];
		}
		$this->wpdb = $wpdb;
	}

	/**
	 * Classify a single database table safely.
	 *
	 * @param string             $table                  Full table name.
	 * @param string             $prefix                 WordPress table prefix.
	 * @param array<int, string> $installed_plugin_slugs Slugs of ALL installed plugins (active + inactive).
	 * @return array<string, string> [ 'status' => 'core'|'installed_plugin'|'known_deleted'|'unknown', 'plugin' => string ]
	 */
	public function classify_table( $table, $prefix, array $installed_plugin_slugs = array() ) {
		$table  = (string) $table;
		$prefix = (string) $prefix;

		if ( '' === $table || '' === $prefix || 0 !== strpos( $table, $prefix ) ) {
			return array(
				'status' => 'unknown',
				'plugin' => '',
			);
		}

		$suffix = strtolower( substr( $table, strlen( $prefix ) ) );

		if ( in_array( $suffix, self::CORE_TABLES, true ) ) {
			return array(
				'status' => 'core',
				'plugin' => 'wordpress',
			);
		}

		$normalized_slugs = array_map( 'strtolower', $installed_plugin_slugs );

		// Shared Action Scheduler tables are used by WooCommerce, Rank Math, Site Kit, Elementor, etc.
		if ( 0 === strpos( $suffix, 'actionscheduler_' ) ) {
			return array(
				'status' => 'installed_plugin',
				'plugin' => 'action-scheduler',
			);
		}

		if ( isset( self::KNOWN_PLUGIN_SIGNATURES[ $suffix ] ) ) {
			$slug = strtolower( self::KNOWN_PLUGIN_SIGNATURES[ $suffix ] );
			// Match exact slug or base plugin slug variants (e.g. elementor-pro / elementor-pro-updater).
			$base_slug = preg_replace( '/-updater$/', '', $slug );
			foreach ( $normalized_slugs as $installed ) {
				if ( $installed === $slug || $installed === $base_slug || 0 === strpos( $installed, $slug . '-' ) ) {
					return array(
						'status' => 'installed_plugin',
						'plugin' => $installed,
					);
				}
			}

			return array(
				'status' => 'known_deleted',
				'plugin' => $slug,
			);
		}

		// Protect any table whose prefix matches an installed plugin slug (active or inactive).
		// Example: plugin "easy-mcp-ai" protects all "easy_mcp_ai_*" tables.
		foreach ( $normalized_slugs as $installed ) {
			$slug_prefix = str_replace( '-', '_', $installed );
			if ( strlen( $slug_prefix ) >= 4 && ( $suffix === $slug_prefix || 0 === strpos( $suffix, $slug_prefix . '_' ) ) ) {
				return array(
					'status' => 'installed_plugin',
					'plugin' => $installed,
				);
			}
			$base_prefix = preg_replace( '/_updater$/', '', $slug_prefix );
			if ( is_string( $base_prefix ) && strlen( $base_prefix ) >= 4 && $base_prefix !== $slug_prefix && 0 === strpos( $suffix, $base_prefix . '_' ) ) {
				return array(
					'status' => 'installed_plugin',
					'plugin' => $installed,
				);
			}
		}

		// Protect known active plugin prefixes even when installed under custom folder names.
		foreach ( self::PROTECTED_LIBRARY_PREFIXES as $lib_prefix ) {
			if ( 0 === strpos( $suffix, $lib_prefix ) ) {
				return array(
					'status' => 'unknown',
					'plugin' => '',
				);
			}
		}

		return array(
			'status' => 'unknown',
			'plugin' => '',
		);
	}

	/**
	 * Collect directory slugs of ALL installed plugins (both active and inactive).
	 *
	 * @return array<int, string>
	 */
	public function get_installed_plugin_slugs() {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) ) {
			$plugin_php = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_php ) ) {
				require_once $plugin_php;
			}
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			return array();
		}

		$plugins = get_plugins();
		if ( ! is_array( $plugins ) ) {
			return array();
		}

		$slugs = array();
		foreach ( array_keys( $plugins ) as $plugin_file ) {
			$dir  = dirname( (string) $plugin_file );
			$slug = ( '.' === $dir || '' === $dir )
				? basename( (string) $plugin_file, '.php' )
				: $dir;
			$slug = strtolower( $slug );
			if ( '' !== $slug && ! in_array( $slug, $slugs, true ) ) {
				$slugs[] = $slug;
			}
		}

		return $slugs;
	}

	/**
	 * Collect source code from existing snippets (both active and inactive) across WPCode,
	 * Code Snippets, and the active theme's functions.php to avoid flagging in-use custom tables.
	 *
	 * @return string Combined lowercase snippet source blob.
	 */
	public function get_active_snippet_sources() {
		$sources = array();
		$wpdb    = $this->wpdb;

		if ( null !== $wpdb && is_object( $wpdb ) ) {
			// 1. WPCode Lite / Pro snippets (publish = active, draft/pending/private = inactive; trash excluded).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only snippet reference check inside admin orphan scanner.
			$wpcode_rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN (%s, %s, %s, %s)",
					'wpcode',
					'publish',
					'draft',
					'pending',
					'private'
				)
			);
			if ( is_array( $wpcode_rows ) ) {
				foreach ( $wpcode_rows as $code ) {
					$sources[] = (string) $code;
				}
			}

			// 2. Code Snippets plugin table (active = 1 or inactive = 0; only if table exists).
			$snippets_table = (string) $wpdb->prefix . 'snippets';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking optional snippets table existence.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $snippets_table ) );
			if ( $exists === $snippets_table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Validated table name derived from $wpdb->prefix.
				$snippet_rows = $wpdb->get_col( "SELECT code FROM `{$snippets_table}`" );
				if ( is_array( $snippet_rows ) ) {
					foreach ( $snippet_rows as $code ) {
						$sources[] = (string) $code;
					}
				}
			}
		}

		// 3. Active theme functions.php (capped at 256 KB).
		if ( function_exists( 'get_stylesheet_directory' ) ) {
			$fn_file = trailingslashit( get_stylesheet_directory() ) . 'functions.php';
			if ( is_file( $fn_file ) && is_readable( $fn_file ) ) {
				$size = filesize( $fn_file );
				if ( false !== $size && $size <= 262144 ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read-only local theme functions.php check.
					$sources[] = (string) file_get_contents( $fn_file );
				}
			}
		}

		return strtolower( implode( "\n", $sources ) );
	}

	/**
	 * Check whether a table name or suffix is referenced in existing snippet or theme code.
	 *
	 * @param string $table         Full table name.
	 * @param string $prefix        WordPress table prefix.
	 * @param string $snippet_blob  Lowercased combined snippet source blob.
	 * @return bool
	 */
	public function is_table_referenced_in_snippets( $table, $prefix, $snippet_blob ) {
		if ( '' === $snippet_blob || '' === $table || '' === $prefix || 0 !== strpos( $table, $prefix ) ) {
			return false;
		}

		$full_lower = strtolower( (string) $table );
		$suffix     = strtolower( substr( (string) $table, strlen( (string) $prefix ) ) );
		if ( '' === $suffix || strlen( $suffix ) < 3 ) {
			return false;
		}

		return false !== strpos( $snippet_blob, $full_lower ) || false !== strpos( $snippet_blob, $suffix );
	}

	/**
	 * Scan WordPress-prefixed tables and group candidates for manual admin review.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public function scan() {
		$groups = array(
			'known_deleted' => array(),
			'unknown'       => array(),
		);

		$wpdb = $this->wpdb;
		if ( null === $wpdb || ! defined( 'DB_NAME' ) ) {
			return $groups;
		}

		$prefix          = (string) $wpdb->prefix;
		$like            = $wpdb->esc_like( $prefix ) . '%';
		$installed_slugs = $this->get_installed_plugin_slugs();
		$snippet_blob    = $this->get_active_snippet_sources();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, (DATA_LENGTH + INDEX_LENGTH) AS size_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME ASC',
				DB_NAME,
				$like
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return $groups;
		}

		foreach ( $rows as $row ) {
			$name = isset( $row['name'] ) ? (string) $row['name'] : '';
			if ( ! $this->is_valid_table( $name, $prefix ) ) {
				continue;
			}

			$classification = $this->classify_table( $name, $prefix, $installed_slugs );
			if ( 'core' === $classification['status'] || 'installed_plugin' === $classification['status'] ) {
				continue;
			}

			// Exclude custom tables referenced in existing WPCode/Code Snippets snippets (active or inactive) or theme functions.php.
			if ( 'unknown' === $classification['status'] && $this->is_table_referenced_in_snippets( $name, $prefix, $snippet_blob ) ) {
				continue;
			}

			$groups[ $classification['status'] ][] = array(
				'name'       => $name,
				'plugin'     => $classification['plugin'],
				'rows'       => isset( $row['row_count'] ) ? (int) $row['row_count'] : 0,
				'size_bytes' => isset( $row['size_bytes'] ) ? (int) $row['size_bytes'] : 0,
			);
		}

		return $groups;
	}

	/**
	 * Safely drop explicitly selected non-core, non-installed-plugin tables.
	 * Requires explicit backup confirmation before executing any DROP TABLE.
	 *
	 * @param array<int, string> $tables           Selected table names.
	 * @param bool               $backup_confirmed Must be true before any table is dropped.
	 * @return array<string, array<int, string>> Summary with 'dropped', 'skipped', and 'errors'.
	 */
	public function drop_tables( array $tables, $backup_confirmed = false ) {
		$result = array(
			'dropped' => array(),
			'skipped' => array(),
			'errors'  => array(),
		);

		if ( ! $backup_confirmed || null === $this->wpdb ) {
			$result['skipped'] = array_values( array_map( 'strval', $tables ) );
			return $result;
		}

		$prefix          = (string) $this->wpdb->prefix;
		$installed_slugs = $this->get_installed_plugin_slugs();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_tables = $this->wpdb->get_col( 'SHOW TABLES' );
		$existing_map    = is_array( $existing_tables ) ? array_fill_keys( array_map( 'strval', $existing_tables ), true ) : array();

		foreach ( array_unique( $tables ) as $table ) {
			$table = (string) $table;
			if ( ! $this->is_valid_table( $table, $prefix ) || empty( $existing_map[ $table ] ) ) {
				$result['skipped'][] = $table;
				continue;
			}

			$classification = $this->classify_table( $table, $prefix, $installed_slugs );
			if ( 'core' === $classification['status'] || 'installed_plugin' === $classification['status'] ) {
				$result['skipped'][] = $table;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ok = $this->wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
			if ( false === $ok ) {
				$result['errors'][] = $table;
			} else {
				$result['dropped'][] = $table;
			}
		}

		return $result;
	}

	/**
	 * Validate a table identifier strictly against prefix and safe characters.
	 *
	 * @param string $table  Candidate table name.
	 * @param string $prefix WordPress table prefix.
	 * @return bool
	 */
	private function is_valid_table( $table, $prefix ) {
		return '' !== $table
			&& '' !== $prefix
			&& 0 === strpos( $table, $prefix )
			&& 1 === preg_match( '/^[A-Za-z0-9_]+$/', $table );
	}
}

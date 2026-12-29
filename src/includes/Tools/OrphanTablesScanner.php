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

		if ( isset( self::KNOWN_PLUGIN_SIGNATURES[ $suffix ] ) ) {
			$slug = strtolower( self::KNOWN_PLUGIN_SIGNATURES[ $suffix ] );
			if ( in_array( $slug, $normalized_slugs, true ) ) {
				return array(
					'status' => 'installed_plugin',
					'plugin' => $slug,
				);
			}

			return array(
				'status' => 'known_deleted',
				'plugin' => $slug,
			);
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
	 * Scan WordPress-prefixed tables and group candidates for manual admin review.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public function scan() {
		$groups = array(
			'known_deleted' => array(),
			'unknown'       => array(),
		);

		if ( null === $this->wpdb || ! defined( 'DB_NAME' ) ) {
			return $groups;
		}

		$prefix          = (string) $this->wpdb->prefix;
		$like            = $this->wpdb->esc_like( $prefix ) . '%';
		$installed_slugs = $this->get_installed_plugin_slugs();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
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

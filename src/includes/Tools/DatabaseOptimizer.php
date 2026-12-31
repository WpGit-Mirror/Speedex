<?php
/**
 * Database cleanup, optimization, and optional MyISAM-to-InnoDB converter.
 *
 * @package Speedex
 */

namespace Speedex\Tools;

use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Performs safe, opt-in database maintenance and MyISAM-to-InnoDB engine conversion.
 */
final class DatabaseOptimizer {

	/**
	 * WordPress database instance.
	 *
	 * @var object|null
	 */
	private $wpdb;

	/**
	 * Settings repository.
	 *
	 * @var Settings|null
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param object|null   $wpdb     Optional wpdb override for testing.
	 * @param Settings|null $settings Optional plugin settings.
	 */
	public function __construct( $wpdb = null, Settings $settings = null ) {
		if ( null === $wpdb && isset( $GLOBALS['wpdb'] ) ) {
			$wpdb = $GLOBALS['wpdb'];
		}
		$this->wpdb     = $wpdb;
		$this->settings = $settings;
	}

	/**
	 * Validate a table identifier strictly against prefix and safe characters.
	 *
	 * @param string $table  Candidate table name.
	 * @param string $prefix Expected WordPress table prefix.
	 * @return bool
	 */
	public function is_valid_table_identifier( $table, $prefix ) {
		$table  = (string) $table;
		$prefix = (string) $prefix;

		if ( '' === $table || '' === $prefix ) {
			return false;
		}

		if ( 0 !== strpos( $table, $prefix ) ) {
			return false;
		}

		return 1 === preg_match( '/^[A-Za-z0-9_]+$/', $table );
	}

	/**
	 * Collect a safe read-only summary of cleanable items and MyISAM tables.
	 *
	 * @param int $keep_revisions Number of recent revisions to keep.
	 * @return array<string, mixed>
	 */
	public function get_summary( $keep_revisions = 0 ) {
		$myisam = $this->get_myisam_tables();

		return array(
			'revisions'          => $this->count_revisions( $keep_revisions ),
			'auto_drafts'        => $this->count_auto_drafts(),
			'trashed_posts'      => $this->count_trashed_posts(),
			'orphan_postmeta'    => $this->count_orphan_postmeta(),
			'spam_comments'      => $this->count_spam_comments(),
			'trashed_comments'   => $this->count_trashed_comments(),
			'trackbacks'         => $this->count_trackbacks(),
			'expired_transients' => $this->count_expired_transients(),
			'all_transients'     => $this->count_all_transients(),
			'innodb_supported'   => $this->supports_innodb(),
			'myisam_count'       => count( $myisam ),
		);
	}

	/**
	 * Count post revisions eligible for cleanup.
	 *
	 * @param int $keep Number of most recent revisions to retain per post.
	 * @return int
	 */
	public function count_revisions( $keep = 0 ) {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$keep = max( 0, (int) $keep );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s",
				'revision'
			)
		);

		if ( 0 === $keep || 0 === $total ) {
			return $total;
		}

		return count( $this->get_revision_ids_to_delete( $keep ) );
	}

	/**
	 * Delete post revisions while retaining the newest $keep revisions per post.
	 *
	 * @param int $keep Number of revisions to keep per parent post.
	 * @return int Number of deleted revision rows.
	 */
	public function clean_revisions( $keep = 0 ) {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$keep = max( 0, (int) $keep );
		if ( 0 === $keep ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE post_type = %s",
					'revision'
				)
			);
		}

		$ids = $this->get_revision_ids_to_delete( $keep );
		if ( empty( $ids ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic placeholder list built exclusively from integer %d tokens.
			$deleted += (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_type = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
					array_merge( $chunk, array( 'revision' ) )
				)
			);
		}

		return $deleted;
	}

	/**
	 * Count auto-draft posts.
	 *
	 * @return int
	 */
	public function count_auto_drafts() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = %s",
				'auto-draft'
			)
		);
	}

	/**
	 * Delete auto-draft posts.
	 *
	 * @return int
	 */
	public function clean_auto_drafts() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_status = %s",
				'auto-draft'
			)
		);
	}

	/**
	 * Count trashed posts.
	 *
	 * @return int
	 */
	public function count_trashed_posts() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = %s",
				'trash'
			)
		);
	}

	/**
	 * Delete trashed posts.
	 *
	 * @return int
	 */
	public function clean_trashed_posts() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_status = %s",
				'trash'
			)
		);
	}

	/**
	 * Count spam comments.
	 *
	 * @return int
	 */
	public function count_spam_comments() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved = %s",
				'spam'
			)
		);
	}

	/**
	 * Delete spam comments.
	 *
	 * @return int
	 */
	public function clean_spam_comments() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->comments} WHERE comment_approved = %s",
				'spam'
			)
		);
	}

	/**
	 * Count trashed comments.
	 *
	 * @return int
	 */
	public function count_trashed_comments() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved = %s",
				'trash'
			)
		);
	}

	/**
	 * Delete trashed comments.
	 *
	 * @return int
	 */
	public function clean_trashed_comments() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->comments} WHERE comment_approved = %s",
				'trash'
			)
		);
	}

	/**
	 * Count orphan postmeta rows whose post_id no longer exists in wp_posts.
	 *
	 * @return int
	 */
	public function count_orphan_postmeta() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(pm.meta_id) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL"
		);
	}

	/**
	 * Delete orphan postmeta rows whose parent post no longer exists.
	 *
	 * @return int
	 */
	public function clean_orphan_postmeta() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			"DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL"
		);
	}

	/**
	 * Count trackback and pingback comments.
	 *
	 * @return int
	 */
	public function count_trackbacks() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_type IN (%s, %s)",
				'trackback',
				'pingback'
			)
		);
	}

	/**
	 * Delete trackback and pingback comments.
	 *
	 * @return int
	 */
	public function clean_trackbacks() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->comments} WHERE comment_type IN (%s, %s)",
				'trackback',
				'pingback'
			)
		);
	}

	/**
	 * Count all transient entries in wp_options.
	 *
	 * @return int
	 */
	public function count_all_transients() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$like = $wpdb->esc_like( '_transient_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(option_id) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);
	}

	/**
	 * Delete all transient entries in wp_options.
	 *
	 * @return int
	 */
	public function clean_all_transients() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$like = $wpdb->esc_like( '_transient_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);
	}

	/**
	 * Count expired transients in wp_options.
	 *
	 * @return int
	 */
	public function count_expired_transients() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$like = $wpdb->esc_like( '_transient_timeout_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(option_id) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$like,
				time()
			)
		);
	}

	/**
	 * Delete expired transients and their paired timeout entries.
	 *
	 * @return int Number of deleted option rows.
	 */
	public function clean_expired_transients() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$like = $wpdb->esc_like( '_transient_timeout_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$like,
				time()
			)
		);

		if ( empty( $expired_keys ) || ! is_array( $expired_keys ) ) {
			return 0;
		}

		$deleted = 0;
		$all_keys = array();
		foreach ( $expired_keys as $timeout_key ) {
			$timeout_key = (string) $timeout_key;
			$all_keys[]  = $timeout_key;
			$all_keys[]  = str_replace( '_transient_timeout_', '_transient_', $timeout_key );
		}
		foreach ( array_chunk( array_unique( $all_keys ), 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Placeholder list built strictly from %s tokens.
			$deleted += (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
					$chunk
				)
			);
		}

		return $deleted;
	}

	/**
	 * Run OPTIMIZE TABLE on WordPress-prefixed tables.
	 *
	 * @return int Number of optimized tables.
	 */
	public function optimize_tables() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return 0;
		}

		$prefix = (string) $wpdb->prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows      = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );
		$optimized = 0;
		$started   = time();

		if ( ! is_array( $rows ) ) {
			return 0;
		}

		foreach ( $rows as $row ) {
			// Guard against HTTP 504 timeouts on huge databases by capping runtime to 15 seconds.
			if ( $optimized > 0 && ( time() - $started ) >= 15 ) {
				break;
			}
			$table     = isset( $row['Name'] ) ? (string) $row['Name'] : '';
			$data_free = isset( $row['Data_free'] ) ? (int) $row['Data_free'] : 0;
			$engine    = isset( $row['Engine'] ) ? strtolower( (string) $row['Engine'] ) : '';

			if ( ! $this->is_valid_table_identifier( $table, $prefix ) ) {
				continue;
			}
			// Only optimize tables that actually have overhead/fragmentation (avoid slow InnoDB full rebuilds).
			if ( $data_free <= 0 || ! in_array( $engine, array( 'innodb', 'myisam', 'aria' ), true ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is strictly validated by is_valid_table_identifier() against $prefix and /^[A-Za-z0-9_]+$/.
			$wpdb->query( "OPTIMIZE TABLE `{$table}`" );
			++$optimized;
		}

		return $optimized;
	}

	/**
	 * Check whether the MySQL/MariaDB server supports the InnoDB engine.
	 *
	 * @return bool
	 */
	public function supports_innodb() {
		if ( null === $this->wpdb ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$engines = $this->wpdb->get_results( 'SHOW ENGINES', ARRAY_A );
		if ( ! is_array( $engines ) ) {
			return false;
		}

		foreach ( $engines as $row ) {
			$name    = isset( $row['Engine'] ) ? strtolower( (string) $row['Engine'] ) : '';
			$support = isset( $row['Support'] ) ? strtoupper( (string) $row['Support'] ) : '';
			if ( 'innodb' === $name && in_array( $support, array( 'YES', 'DEFAULT' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * List WordPress-prefixed tables currently using the MyISAM storage engine.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_myisam_tables() {
		$wpdb = $this->wpdb;
		if ( null === $wpdb || ! defined( 'DB_NAME' ) ) {
			return array();
		}

		$prefix = (string) $wpdb->prefix;
		$like   = $wpdb->esc_like( $prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, (DATA_LENGTH + INDEX_LENGTH) AS size_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s AND ENGINE = %s ORDER BY TABLE_NAME ASC',
				DB_NAME,
				$like,
				'MyISAM'
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$result = array();
		foreach ( $rows as $row ) {
			$name = isset( $row['name'] ) ? (string) $row['name'] : '';
			if ( ! $this->is_valid_table_identifier( $name, $prefix ) ) {
				continue;
			}
			$result[] = array(
				'name'       => $name,
				'rows'       => isset( $row['row_count'] ) ? (int) $row['row_count'] : 0,
				'size_bytes' => isset( $row['size_bytes'] ) ? (int) $row['size_bytes'] : 0,
			);
		}

		return $result;
	}

	/**
	 * Convert selected MyISAM tables to InnoDB only after explicit backup confirmation.
	 *
	 * @param array<int, string> $tables           Selected table names.
	 * @param bool               $backup_confirmed Must be true before any ALTER TABLE runs.
	 * @return array<string, array<int, string>> Summary with 'converted', 'skipped', and 'errors'.
	 */
	public function convert_tables_to_innodb( array $tables, $backup_confirmed = false ) {
		$result = array(
			'converted' => array(),
			'skipped'   => array(),
			'errors'    => array(),
		);

		$wpdb = $this->wpdb;
		if ( ! $backup_confirmed || null === $wpdb || ! $this->supports_innodb() ) {
			$result['skipped'] = array_values( array_map( 'strval', $tables ) );
			return $result;
		}

		$prefix  = (string) $wpdb->prefix;
		$allowed = array();
		foreach ( $this->get_myisam_tables() as $entry ) {
			$allowed[ $entry['name'] ] = true;
		}

		foreach ( array_unique( $tables ) as $table ) {
			$table = (string) $table;
			if ( ! $this->is_valid_table_identifier( $table, $prefix ) || empty( $allowed[ $table ] ) ) {
				$result['skipped'][] = $table;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Explicit admin opt-in MyISAM to InnoDB conversion requiring backup confirmation; $table is validated against information_schema MyISAM allow-list.
			$ok = $wpdb->query( "ALTER TABLE `{$table}` ENGINE=InnoDB" );
			if ( false === $ok ) {
				$result['errors'][] = $table;
			} else {
				$result['converted'][] = $table;
			}
		}

		return $result;
	}

	/**
	 * Execute enabled cleanup tasks for scheduled cron runs.
	 * Never performs InnoDB conversion automatically.
	 *
	 * @return array<string, int>
	 */
	public function run_scheduled_cleanup() {
		$stats = array();
		if ( null === $this->settings ) {
			return $stats;
		}

		if ( $this->settings->get( 'db_clean_revisions', false ) ) {
			$stats['revisions'] = $this->clean_revisions( (int) $this->settings->get( 'db_keep_revisions', 0 ) );
		}
		if ( $this->settings->get( 'db_clean_auto_drafts', false ) ) {
			$stats['auto_drafts'] = $this->clean_auto_drafts();
		}
		if ( $this->settings->get( 'db_clean_trashed_posts', false ) ) {
			$stats['trashed_posts'] = $this->clean_trashed_posts();
		}
		if ( $this->settings->get( 'db_clean_spam_comments', false ) ) {
			$stats['spam_comments'] = $this->clean_spam_comments();
		}
		if ( $this->settings->get( 'db_clean_trashed_comments', false ) ) {
			$stats['trashed_comments'] = $this->clean_trashed_comments();
		}
		if ( $this->settings->get( 'db_clean_expired_transients', false ) ) {
			$stats['expired_transients'] = $this->clean_expired_transients();
		}
		if ( $this->settings->get( 'db_optimize_tables', false ) ) {
			$stats['optimized_tables'] = $this->optimize_tables();
		}

		return $stats;
	}

	/**
	 * Find revision IDs older than the newest $keep revisions per parent post.
	 *
	 * @param int $keep Number of revisions to retain per post.
	 * @return array<int, int>
	 */
	private function get_revision_ids_to_delete( $keep ) {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = %s ORDER BY post_parent ASC, post_date_gmt DESC, ID DESC",
				'revision'
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$counts = array();
		$to_del = array();

		foreach ( $rows as $row ) {
			$parent = isset( $row['post_parent'] ) ? (int) $row['post_parent'] : 0;
			if ( ! isset( $counts[ $parent ] ) ) {
				$counts[ $parent ] = 0;
			}
			++$counts[ $parent ];
			if ( $counts[ $parent ] > $keep ) {
				$to_del[] = (int) $row['ID'];
			}
		}

		return $to_del;
	}
}

<?php
/**
 * Pure-PHP, phpMyAdmin-compatible SQL database backup and restore utility.
 *
 * @package Speedex
 */

namespace Speedex\Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates downloadable .sql dumps and safely restores uploaded .sql backups via wpdb.
 */
final class DatabaseBackup {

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
	 * Build a phpMyAdmin-compatible SQL dump header.
	 *
	 * @param string $db_name Optional database name for comment metadata.
	 * @return string
	 */
	public function build_header( $db_name = '' ) {
		$safe_db = preg_replace( '/[^A-Za-z0-9_\-.]/', '', (string) $db_name );
		$date    = gmdate( 'Y-m-d H:i:s' ) . ' UTC';

		return implode(
			"\n",
			array(
				'-- Speedex Database Backup',
				'-- Database: ' . $safe_db,
				'-- Generated: ' . $date,
				'',
				'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";',
				'SET NAMES utf8mb4;',
				'SET FOREIGN_KEY_CHECKS = 0;',
				'',
			)
		) . "\n";
	}

	/**
	 * Escape a PHP scalar or null into a safe SQL literal.
	 *
	 * @param mixed $value Column value.
	 * @return string SQL literal.
	 */
	public function escape_sql_value( $value ) {
		if ( null === $value ) {
			return 'NULL';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		$escaped = str_replace(
			array( '\\', "\0", "\n", "\r", "'", '"', "\x1a" ),
			array( '\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z' ),
			(string) $value
		);

		return "'" . $escaped . "'";
	}

	/**
	 * Generate a complete phpMyAdmin-compatible .sql dump for WordPress-prefixed tables.
	 *
	 * @param int $batch_size Number of rows exported per SELECT batch.
	 * @return string Complete SQL dump string.
	 */
	public function export_sql( $batch_size = 250 ) {
		$wpdb = $this->wpdb;
		if ( null === $wpdb ) {
			return '';
		}

		$batch_size = max( 10, min( 1000, (int) $batch_size ) );
		$prefix     = (string) $wpdb->prefix;
		$db_name    = defined( 'DB_NAME' ) ? (string) DB_NAME : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tables = $wpdb->get_col( 'SHOW TABLES' );
		if ( ! is_array( $tables ) ) {
			return '';
		}

		$chunks = array( $this->build_header( $db_name ) );

		foreach ( $tables as $table ) {
			$table = (string) $table;
			if ( 0 !== strpos( $table, $prefix ) || 1 !== preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only SHOW CREATE TABLE for backup export; $table is strictly validated against SHOW TABLES, $prefix, and /^[A-Za-z0-9_]+$/.
			$create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
			if ( ! is_array( $create_row ) || empty( $create_row[1] ) ) {
				continue;
			}

			$chunks[] = '-- Table: `' . $table . "`\n";
			$chunks[] = "DROP TABLE IF EXISTS `{$table}`;\n";
			$chunks[] = $create_row[1] . ";\n\n";

			$offset = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is strictly validated against SHOW TABLES, $prefix, and /^[A-Za-z0-9_]+$/.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM `{$table}` LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated table identifier (WP 5.8+ compatible).
						$batch_size,
						$offset
					),
					ARRAY_A
				);

				if ( ! is_array( $rows ) || empty( $rows ) ) {
					break;
				}

				$columns = array_map(
					static function ( $col ) {
						return '`' . str_replace( '`', '``', (string) $col ) . '`';
					},
					array_keys( $rows[0] )
				);
				$col_sql = implode( ', ', $columns );

				foreach ( $rows as $row ) {
					$values = array();
					foreach ( $row as $val ) {
						$values[] = $this->escape_sql_value( $val );
					}
					$chunks[] = "INSERT INTO `{$table}` ({$col_sql}) VALUES (" . implode( ', ', $values ) . ");\n";
				}

				$offset += $batch_size;
			} while ( count( $rows ) === $batch_size );

			$chunks[] = "\n";
		}

		$chunks[] = "SET FOREIGN_KEY_CHECKS = 1;\n";

		return implode( '', $chunks );
	}

	/**
	 * Safely split a SQL dump into individual executable statements.
	 * Respects single/double quoted strings, backslash escapes, and SQL comments.
	 *
	 * @param string $sql Raw SQL dump contents.
	 * @return array<int, string>
	 */
	public function split_sql_statements( $sql ) {
		$sql        = (string) $sql;
		$len        = strlen( $sql );
		$statements = array();
		$buffer     = '';
		$in_single  = false;
		$in_double  = false;
		$in_line_c  = false;
		$in_block_c = false;

		for ( $i = 0; $i < $len; $i++ ) {
			$ch   = $sql[ $i ];
			$next = ( $i + 1 < $len ) ? $sql[ $i + 1 ] : '';

			if ( $in_line_c ) {
				if ( "\n" === $ch ) {
					$in_line_c = false;
				}
				continue;
			}

			if ( $in_block_c ) {
				if ( '*' === $ch && '/' === $next ) {
					$in_block_c = false;
					++$i;
				}
				continue;
			}

			if ( ! $in_single && ! $in_double ) {
				if ( ( '-' === $ch && '-' === $next ) || '#' === $ch ) {
					$in_line_c = true;
					continue;
				}
				if ( '/' === $ch && '*' === $next ) {
					$in_block_c = true;
					++$i;
					continue;
				}
			}

			if ( "'" === $ch && ! $in_double ) {
				$escaped = $this->is_escaped_quote( $sql, $i );
				if ( ! $escaped ) {
					$in_single = ! $in_single;
				}
			} elseif ( '"' === $ch && ! $in_single ) {
				$escaped = $this->is_escaped_quote( $sql, $i );
				if ( ! $escaped ) {
					$in_double = ! $in_double;
				}
			}

			if ( ';' === $ch && ! $in_single && ! $in_double ) {
				$stmt = trim( $buffer );
				if ( '' !== $stmt ) {
					$statements[] = $stmt;
				}
				$buffer = '';
				continue;
			}

			$buffer .= $ch;
		}

		$trailing = trim( $buffer );
		if ( '' !== $trailing ) {
			$statements[] = $trailing;
		}

		return $statements;
	}

	/**
	 * Restore a .sql dump after explicit confirmation.
	 *
	 * @param string $sql              SQL dump contents.
	 * @param bool   $backup_confirmed Must be true before executing restore queries.
	 * @return array<string, int> Summary with 'executed' and 'errors'.
	 */
	public function restore_sql( $sql, $backup_confirmed = false ) {
		$summary = array(
			'executed' => 0,
			'errors'   => 0,
		);

		$wpdb = $this->wpdb;
		if ( ! $backup_confirmed || null === $wpdb || '' === trim( (string) $sql ) ) {
			return $summary;
		}

		$statements = $this->split_sql_statements( $sql );
		foreach ( $statements as $statement ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Executes admin-uploaded .sql restore statements only after explicit backup confirmation.
			$res = $wpdb->query( $statement );
			if ( false === $res ) {
				++$summary['errors'];
			} else {
				++$summary['executed'];
			}
		}

		return $summary;
	}

	/**
	 * Determine whether the quote character at $pos is escaped by an odd number of backslashes.
	 *
	 * @param string $sql SQL string.
	 * @param int    $pos Character offset.
	 * @return bool
	 */
	private function is_escaped_quote( $sql, $pos ) {
		$backslashes = 0;
		$idx         = $pos - 1;
		while ( $idx >= 0 && '\\' === $sql[ $idx ] ) {
			++$backslashes;
			--$idx;
		}

		return 1 === ( $backslashes % 2 );
	}
}

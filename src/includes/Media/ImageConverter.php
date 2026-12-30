<?php
/**
 * Local WebP/AVIF image converter and safe bulk cleanup using the WordPress Image Editor API.
 *
 * @package Speedex
 */

namespace Speedex\Media;

use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts JPG/JPEG/PNG uploads to WebP/AVIF siblings without touching originals,
 * and tracks every generated file so bulk deletion only removes Speedex-created files.
 */
final class ImageConverter {

	/**
	 * Post meta key recording relative paths created exclusively by Speedex.
	 */
	const META_KEY = '_speedex_converted_files';

	/**
	 * Source MIME types eligible for conversion.
	 */
	const ALLOWED_MIMES = array( 'image/jpeg', 'image/png' );

	/**
	 * Supported target formats mapped to MIME types.
	 */
	const FORMAT_MIMES = array(
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	/**
	 * Settings repository.
	 *
	 * @var Settings|null
	 */
	private $settings;

	/**
	 * Lightweight diagnostics recorded during the most recent convert_attachment() call.
	 *
	 * @var array<string, int>
	 */
	private $last_stats = array(
		'skipped_larger' => 0,
		'failed'         => 0,
	);

	/**
	 * Constructor.
	 *
	 * @param Settings|null $settings Optional plugin settings instance.
	 */
	public function __construct( Settings $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Register WordPress upload conversion hook.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_generate_metadata' ), 20, 2 );
	}

	/**
	 * Check whether the server's WordPress Image Editor supports the target format.
	 *
	 * @param string $format Target format: 'webp' or 'avif'.
	 * @return bool
	 */
	public function supports_format( $format ) {
		$mime = $this->format_mime( $format );
		if ( '' === $mime || ! function_exists( 'wp_image_editor_supports' ) ) {
			return false;
		}

		return (bool) wp_image_editor_supports( array( 'mime_type' => $mime ) );
	}

	/**
	 * Determine whether a local file path has an eligible source extension.
	 *
	 * @param string $file_path Local file path.
	 * @return bool
	 */
	public function is_convertible_file( $file_path ) {
		$ext = strtolower( pathinfo( (string) $file_path, PATHINFO_EXTENSION ) );

		return in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true );
	}

	/**
	 * Build the sibling target file path without overwriting the original image.
	 *
	 * @param string $source_path Original image path.
	 * @param string $format      Target format: 'webp' or 'avif'.
	 * @return string Target path, or empty string if unsupported.
	 */
	public function build_target_path( $source_path, $format ) {
		$format = strtolower( trim( (string) $format ) );
		if ( ! isset( self::FORMAT_MIMES[ $format ] ) || ! $this->is_convertible_file( $source_path ) ) {
			return '';
		}

		return (string) $source_path . '.' . $format;
	}

	/**
	 * Check whether a recorded relative path is strictly inside the uploads base directory.
	 *
	 * @param string $relative_path Stored relative file path.
	 * @param string $base_dir      Uploads base directory.
	 * @return string Normalized absolute path, or empty string if unsafe.
	 */
	public function resolve_safe_upload_path( $relative_path, $base_dir ) {
		$relative_path = ltrim( str_replace( array( '\\', "\0" ), array( '/', '' ), (string) $relative_path ), '/' );
		$base_dir      = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );

		if ( '' === $relative_path || '' === $base_dir || false !== strpos( $relative_path, '..' ) ) {
			return '';
		}

		return $base_dir . '/' . $relative_path;
	}

	/**
	 * Convert a single local JPG/JPEG/PNG file to a WebP/AVIF sibling via WordPress Image Editor API.
	 *
	 * @param string $source_path Absolute source image path.
	 * @param string $format      Target format: 'webp' or 'avif'.
	 * @param int    $quality     Output quality (60..100).
	 * @param bool   $skip_larger Remove converted file when it is not smaller than original.
	 * @return string|null Created target path, or null when skipped/failed.
	 */
	public function convert_file( $source_path, $format = 'webp', $quality = 88, $skip_larger = true ) {
		$source_path = (string) $source_path;
		$mime        = $this->format_mime( $format );
		$target_path = $this->build_target_path( $source_path, $format );

		if ( '' === $mime || '' === $target_path || ! is_file( $source_path ) || ! is_readable( $source_path ) ) {
			return null;
		}

		if ( ! function_exists( 'wp_get_image_editor' ) || ! $this->supports_format( $format ) ) {
			return null;
		}

		$quality = max( 60, min( 100, (int) $quality ) );
		$editor  = wp_get_image_editor( $source_path );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $editor ) ) {
			++$this->last_stats['failed'];
			return null;
		}

		if ( method_exists( $editor, 'set_quality' ) ) {
			$editor->set_quality( $quality );
		}

		$saved = $editor->save( $target_path, $mime );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $saved ) ) {
			++$this->last_stats['failed'];
			return null;
		}

		$created_path = ( is_array( $saved ) && ! empty( $saved['path'] ) ) ? (string) $saved['path'] : $target_path;
		if ( ! is_file( $created_path ) ) {
			++$this->last_stats['failed'];
			return null;
		}

		if ( $skip_larger ) {
			$orig_size = filesize( $source_path );
			$new_size  = filesize( $created_path );
			if ( false !== $orig_size && false !== $new_size && $new_size >= $orig_size ) {
				$this->delete_file_via_fs( $created_path );
				++$this->last_stats['skipped_larger'];
				return null;
			}
		}

		return $created_path;
	}

	/**
	 * Convert a WordPress attachment (main file + thumbnail sizes) and track created files.
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $format        Target format: 'webp' or 'avif'.
	 * @param int    $quality       Output quality (60..100).
	 * @param bool   $skip_larger   Skip outputs larger than original.
	 * @return array<int, string> Newly recorded relative paths.
	 */
	public function convert_attachment( $attachment_id, $format = 'webp', $quality = 88, $skip_larger = true ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! function_exists( 'get_attached_file' ) || ! function_exists( 'wp_get_upload_dir' ) ) {
			return array();
		}

		$mime = function_exists( 'get_post_mime_type' ) ? (string) get_post_mime_type( $attachment_id ) : '';
		if ( ! in_array( $mime, self::ALLOWED_MIMES, true ) ) {
			return array();
		}

		$main_file = (string) get_attached_file( $attachment_id );
		if ( '' === $main_file ) {
			return array();
		}

		$uploads  = wp_get_upload_dir();
		$base_dir = isset( $uploads['basedir'] ) ? rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) : '';
		if ( '' === $base_dir ) {
			return array();
		}

		$candidates = array( $main_file );
		$metadata   = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $attachment_id ) : array();
		$dir        = dirname( $main_file );

		if ( is_array( $metadata ) && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$candidates[] = $dir . '/' . basename( (string) $size_data['file'] );
				}
			}
		}

		$existing = function_exists( 'get_post_meta' ) ? get_post_meta( $attachment_id, self::META_KEY, true ) : array();
		$tracked  = is_array( $existing ) ? $existing : array();
		$added    = array();

		foreach ( array_unique( $candidates ) as $source ) {
			$created = $this->convert_file( $source, $format, $quality, $skip_larger );
			if ( null === $created ) {
				continue;
			}
			$norm = str_replace( '\\', '/', $created );
			if ( 0 === strpos( $norm, $base_dir . '/' ) ) {
				$rel = substr( $norm, strlen( $base_dir ) + 1 );
				if ( ! in_array( $rel, $tracked, true ) ) {
					$tracked[] = $rel;
					$added[]   = $rel;
				}
			}
		}

		if ( ! empty( $added ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_KEY, array_values( $tracked ) );
		}

		return $added;
	}

	/**
	 * Safely delete ONLY files created by Speedex for a specific attachment.
	 * Never deletes any manually uploaded file (even WebP/AVIF).
	 *
	 * @param int    $attachment_id    Attachment post ID.
	 * @param string $uploads_base_dir Optional uploads base directory override.
	 * @return int Number of deleted Speedex-converted files.
	 */
	public function delete_converted_for_attachment( $attachment_id, $uploads_base_dir = '' ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return 0;
		}

		$tracked = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $tracked ) || empty( $tracked ) ) {
			return 0;
		}

		if ( '' === $uploads_base_dir && function_exists( 'wp_get_upload_dir' ) ) {
			$uploads          = wp_get_upload_dir();
			$uploads_base_dir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		}

		$main_file = function_exists( 'get_attached_file' )
			? str_replace( '\\', '/', (string) get_attached_file( $attachment_id ) )
			: '';

		$deleted = 0;

		foreach ( $tracked as $rel_path ) {
			$target = $this->resolve_safe_upload_path( (string) $rel_path, $uploads_base_dir );
			if ( '' === $target || ( '' !== $main_file && $target === $main_file ) ) {
				continue;
			}
			if ( $this->delete_file_via_fs( $target ) ) {
				++$deleted;
			}
		}

		if ( function_exists( 'delete_post_meta' ) ) {
			delete_post_meta( $attachment_id, self::META_KEY );
		}

		return $deleted;
	}

	/**
	 * Bulk-convert a bounded batch of existing JPG/JPEG/PNG Media Library attachments.
	 *
	 * @param int    $limit       Maximum attachments per batch.
	 * @param int    $offset      Query offset.
	 * @param string $format      Target format: 'webp' or 'avif'.
	 * @param int    $quality     Output quality (60..100).
	 * @param bool   $skip_larger Skip outputs larger than original.
	 * @return array<string, mixed> Summary with counts and format support status.
	 */
	public function bulk_convert_batch( $limit = 10, $offset = 0, $format = 'webp', $quality = 88, $skip_larger = true ) {
		$format = strtolower( trim( (string) $format ) );
		if ( ! isset( self::FORMAT_MIMES[ $format ] ) ) {
			$format = 'webp';
		}

		$summary = array(
			'processed'          => 0,
			'converted_files'    => 0,
			'skipped_larger'     => 0,
			'failed'             => 0,
			'unsupported_format' => false,
			'format'             => $format,
		);

		if ( ! $this->supports_format( $format ) ) {
			$summary['unsupported_format'] = true;
			return $summary;
		}

		if ( ! class_exists( '\\WP_Query' ) ) {
			return $summary;
		}

		$limit  = max( 1, min( 50, (int) $limit ) );
		$offset = max( 0, (int) $offset );

		$query = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => self::ALLOWED_MIMES,
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded batch lookup (max 50 IDs, no_found_rows) targeting only unconverted JPG/JPEG/PNG attachments.
					array(
						'key'     => self::META_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $attachment_id ) {
			++$summary['processed'];
			$this->last_stats = array(
				'skipped_larger' => 0,
				'failed'         => 0,
			);
			$added                      = $this->convert_attachment( (int) $attachment_id, $format, $quality, $skip_larger );
			$summary['converted_files'] += count( $added );
			$summary['skipped_larger']  += $this->last_stats['skipped_larger'];
			$summary['failed']          += $this->last_stats['failed'];
		}

		return $summary;
	}

	/**
	 * Bulk-delete a bounded batch of ONLY Speedex-converted files tracked by meta key.
	 *
	 * @param int $limit Maximum attachments to process per batch.
	 * @return array<string, int> Summary with 'attachments' and 'deleted_files'.
	 */
	public function bulk_delete_converted_batch( $limit = 20 ) {
		if ( ! class_exists( '\\WP_Query' ) ) {
			return array(
				'attachments'   => 0,
				'deleted_files' => 0,
			);
		}

		$limit = max( 1, min( 100, (int) $limit ) );

		$query = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'meta_key'               => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded batch lookup (max 100 IDs, no_found_rows) targeting only Speedex-converted attachments.
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$attachments = 0;
		$deleted     = 0;

		foreach ( $query->posts as $attachment_id ) {
			++$attachments;
			$deleted += $this->delete_converted_for_attachment( (int) $attachment_id );
		}

		return array(
			'attachments'   => $attachments,
			'deleted_files' => $deleted,
		);
	}

	/**
	 * Auto-convert newly uploaded JPG/JPEG/PNG attachments when enabled in settings.
	 *
	 * @param array<string, mixed> $metadata      Generated attachment metadata.
	 * @param int                  $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	public function on_generate_metadata( $metadata, $attachment_id ) {
		if ( null === $this->settings || ! $this->settings->get( 'image_convert_auto', false ) ) {
			return $metadata;
		}

		$format      = (string) $this->settings->get( 'image_convert_format', 'webp' );
		$quality     = (int) $this->settings->get( 'image_convert_quality', 88 );
		$skip_larger = (bool) $this->settings->get( 'image_convert_skip_larger', true );

		$this->convert_attachment( (int) $attachment_id, $format, $quality, $skip_larger );

		return $metadata;
	}

	/**
	 * Map a format identifier to its MIME type.
	 *
	 * @param string $format Format string ('webp' or 'avif').
	 * @return string
	 */
	private function format_mime( $format ) {
		$key = strtolower( trim( (string) $format ) );

		return isset( self::FORMAT_MIMES[ $key ] ) ? self::FORMAT_MIMES[ $key ] : '';
	}

	/**
	 * Delete a single file safely using WP_Filesystem.
	 *
	 * @param string $file_path Absolute path to delete.
	 * @return bool
	 */
	private function delete_file_via_fs( $file_path ) {
		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			$file_php = ABSPATH . 'wp-admin/includes/file.php';
			if ( is_readable( $file_php ) ) {
				require_once $file_php;
			}
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			return false;
		}

		global $wp_filesystem;
		if ( ! WP_Filesystem() || ! $wp_filesystem || ! $wp_filesystem->exists( $file_path ) ) {
			return false;
		}

		return (bool) $wp_filesystem->delete( $file_path );
	}
}

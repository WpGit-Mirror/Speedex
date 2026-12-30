<?php
/**
 * Queue-based cache preloader using the WordPress HTTP API.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warms public pages in bounded batches from a persistent preload queue.
 */
final class Preload {

	/**
	 * WordPress option key storing queued URLs awaiting preload.
	 */
	const QUEUE_OPTION = 'speedex_preload_queue';

	/**
	 * Maximum URLs warmed in a single batch by default.
	 */
	const DEFAULT_BATCH_SIZE = 10;

	/**
	 * Maximum URLs queued from a single crawl discovery pass.
	 */
	const MAX_QUEUE_SIZE = 200;

	/**
	 * Collect a bounded list of public URLs (home, pages, posts, products) to preload.
	 *
	 * @param int $limit Maximum number of URLs to return.
	 * @return array<int, string>
	 */
	public function get_urls_to_preload( $limit = self::MAX_QUEUE_SIZE ) {
		$limit = max( 1, min( self::MAX_QUEUE_SIZE, (int) $limit ) );
		$urls  = array();

		if ( function_exists( 'home_url' ) ) {
			$urls[] = home_url( '/' );
		}

		if ( count( $urls ) < $limit && class_exists( '\\WP_Query' ) ) {
			$remaining  = $limit - count( $urls );
			$post_types = array( 'page', 'post' );
			if ( function_exists( 'get_post_types' ) ) {
				$public_types = get_post_types( array( 'public' => true ), 'names' );
				if ( is_array( $public_types ) && ! empty( $public_types ) ) {
					$post_types = array_values( array_diff( $public_types, array( 'attachment' ) ) );
				}
			} elseif ( function_exists( 'post_type_exists' ) && post_type_exists( 'product' ) ) {
				$post_types[] = 'product';
			}

			$query = new \WP_Query(
				array(
					'post_type'              => $post_types,
					'post_status'            => 'publish',
					'posts_per_page'         => $remaining,
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			if ( ! empty( $query->posts ) && function_exists( 'get_permalink' ) ) {
				foreach ( $query->posts as $post_id ) {
					$permalink = get_permalink( (int) $post_id );
					if ( is_string( $permalink ) && '' !== $permalink && ! in_array( $permalink, $urls, true ) ) {
						$urls[] = $permalink;
					}
				}
			}
		}

		if ( count( $urls ) < $limit && function_exists( 'get_terms' ) && function_exists( 'get_term_link' ) ) {
			$taxonomies = array( 'category', 'post_tag' );
			if ( function_exists( 'get_taxonomies' ) ) {
				$public_tax = get_taxonomies( array( 'public' => true ), 'names' );
				if ( is_array( $public_tax ) && ! empty( $public_tax ) ) {
					$taxonomies = array_values( array_diff( $public_tax, array( 'post_format' ) ) );
				}
			} elseif ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( 'product_cat' ) ) {
				$taxonomies[] = 'product_cat';
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomies,
					'hide_empty' => true,
					'number'     => $limit - count( $urls ),
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$link = get_term_link( $term );
					if ( is_string( $link ) && '' !== $link && ! in_array( $link, $urls, true ) ) {
						$urls[] = $link;
					}
				}
			}
		}

		return array_slice( $urls, 0, $limit );
	}

	/**
	 * Populate the persistent preload queue with all eligible public URLs.
	 *
	 * @param int $limit Maximum number of URLs to queue.
	 * @return int Number of queued URLs.
	 */
	public function queue_all( $limit = self::MAX_QUEUE_SIZE ) {
		$urls = $this->get_urls_to_preload( $limit );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::QUEUE_OPTION, $urls, false );
		}

		return count( $urls );
	}

	/**
	 * Return the number of URLs currently waiting in the preload queue.
	 *
	 * @return int
	 */
	public function queue_count() {
		if ( ! function_exists( 'get_option' ) ) {
			return 0;
		}

		$queue = get_option( self::QUEUE_OPTION, array() );

		return is_array( $queue ) ? count( $queue ) : 0;
	}

	/**
	 * Clear the persistent preload queue.
	 *
	 * @return void
	 */
	public function clear_queue() {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::QUEUE_OPTION );
		} elseif ( function_exists( 'update_option' ) ) {
			update_option( self::QUEUE_OPTION, array(), false );
		}
	}

	/**
	 * Warm a single public URL using wp_remote_get().
	 *
	 * @param string $url Target URL to warm.
	 * @return bool True on HTTP 2xx response, false otherwise.
	 */
	public function warm_url( $url ) {
		$url = function_exists( 'esc_url_raw' ) ? esc_url_raw( (string) $url ) : trim( (string) $url );
		if ( '' === $url || ! function_exists( 'wp_remote_get' ) ) {
			return false;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'sslverify'   => true,
				'user-agent'  => 'Speedex-Preload/' . ( defined( 'SPEEDEX_VERSION' ) ? SPEEDEX_VERSION : '1.0' ),
				'headers'     => array(
					'Accept-Encoding' => 'gzip, deflate',
				),
			)
		);

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return false;
		}

		$code = function_exists( 'wp_remote_retrieve_response_code' )
			? (int) wp_remote_retrieve_response_code( $response )
			: 0;

		return $code >= 200 && $code < 300;
	}

	/**
	 * Process the next bounded batch of URLs from the persistent queue.
	 *
	 * @param int $batch_size Maximum URLs to process in this run.
	 * @return array<string, int> Summary with 'attempted', 'succeeded', and 'remaining'.
	 */
	public function run_next_batch( $batch_size = self::DEFAULT_BATCH_SIZE ) {
		$batch_size = max( 1, min( 25, (int) $batch_size ) );
		$queue      = function_exists( 'get_option' ) ? get_option( self::QUEUE_OPTION, array() ) : array();
		if ( ! is_array( $queue ) || empty( $queue ) ) {
			return array(
				'attempted' => 0,
				'succeeded' => 0,
				'remaining' => 0,
			);
		}

		$batch     = array_slice( $queue, 0, $batch_size );
		$remaining = array_slice( $queue, $batch_size );
		$attempted = 0;
		$succeeded = 0;

		foreach ( $batch as $url ) {
			++$attempted;
			if ( $this->warm_url( $url ) ) {
				++$succeeded;
			}
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::QUEUE_OPTION, array_values( $remaining ), false );
		}

		return array(
			'attempted' => $attempted,
			'succeeded' => $succeeded,
			'remaining' => count( $remaining ),
		);
	}

	/**
	 * Execute a bounded preload batch directly.
	 *
	 * @param int $limit Maximum URLs to process in this batch.
	 * @return array<string, int> Summary with 'attempted' and 'succeeded' counts.
	 */
	public function run_batch( $limit = self::DEFAULT_BATCH_SIZE ) {
		$urls      = $this->get_urls_to_preload( $limit );
		$attempted = 0;
		$succeeded = 0;

		foreach ( $urls as $url ) {
			++$attempted;
			if ( $this->warm_url( $url ) ) {
				++$succeeded;
			}
		}

		return array(
			'attempted' => $attempted,
			'succeeded' => $succeeded,
		);
	}
}

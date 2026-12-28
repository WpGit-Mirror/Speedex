<?php
/**
 * Scheduled cache preloader using the WordPress HTTP API.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warms public pages in bounded batches to keep TTFB low for first visitors.
 */
final class Preload {

	/**
	 * Maximum URLs warmed in a single batch by default.
	 */
	const DEFAULT_BATCH_SIZE = 10;

	/**
	 * Collect a bounded list of public URLs to preload.
	 *
	 * @param int $limit Maximum number of URLs to return.
	 * @return array<int, string>
	 */
	public function get_urls_to_preload( $limit = self::DEFAULT_BATCH_SIZE ) {
		$limit = max( 1, min( 50, (int) $limit ) );
		$urls  = array();

		if ( function_exists( 'home_url' ) ) {
			$urls[] = home_url( '/' );
		}

		if ( count( $urls ) < $limit && class_exists( '\\WP_Query' ) ) {
			$remaining = $limit - count( $urls );
			$query     = new \WP_Query(
				array(
					'post_type'              => array( 'page', 'post' ),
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

		return array_slice( $urls, 0, $limit );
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
	 * Execute a bounded preload batch.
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

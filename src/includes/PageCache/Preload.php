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
	 * Transient key preventing overlapping preload cron ticks.
	 */
	const LOCK_TRANSIENT = 'speedex_preload_lock';

	/**
	 * Maximum URLs warmed in a single batch by default.
	 */
	const DEFAULT_BATCH_SIZE = 6;

	/**
	 * Maximum URLs queued from a single crawl discovery pass.
	 */
	const MAX_QUEUE_SIZE = 5000;

	/**
	 * Maximum XML sitemap files fetched per discovery pass.
	 */
	const MAX_SITEMAPS = 20;

	/**
	 * Realistic desktop browser User-Agent for cache warming.
	 */
	const UA_DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36 SpeedexPreload';

	/**
	 * Realistic mobile browser User-Agent for cache warming.
	 */
	const UA_MOBILE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Mobile Safari/537.36 SpeedexPreload';

	/**
	 * Collect a bounded list of public URLs (home, XML sitemaps, pages, posts, CPTs, taxonomies) to preload.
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

		// Discover URLs from XML sitemaps first (handles large sites and SEO plugins cleanly).
		if ( count( $urls ) < $limit ) {
			foreach ( $this->discover_sitemap_urls( $limit - count( $urls ) ) as $sitemap_url ) {
				if ( ! in_array( $sitemap_url, $urls, true ) ) {
					$urls[] = $sitemap_url;
				}
			}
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
	 * Discover same-host public URLs from standard WordPress and SEO plugin XML sitemaps.
	 *
	 * @param int $limit Maximum URLs to collect.
	 * @return array<int, string>
	 */
	public function discover_sitemap_urls( $limit = self::MAX_QUEUE_SIZE ) {
		if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_remote_get' ) ) {
			return array();
		}

		$home_url  = home_url( '/' );
		$site_host = strtolower( (string) wp_parse_url( $home_url, PHP_URL_HOST ) );
		if ( '' === $site_host ) {
			return array();
		}

		$candidates = array(
			home_url( '/sitemap_index.xml' ),
			home_url( '/wp-sitemap.xml' ),
		);
		$visited    = array();
		$found      = array();
		$fetches    = 0;

		while ( ! empty( $candidates ) && $fetches < self::MAX_SITEMAPS && count( $found ) < $limit ) {
			$sitemap_url = array_shift( $candidates );
			if ( isset( $visited[ $sitemap_url ] ) ) {
				continue;
			}
			$visited[ $sitemap_url ] = true;
			++$fetches;

			$response = wp_remote_get(
				$sitemap_url,
				array(
					'timeout'     => 6,
					'redirection' => 3,
					'sslverify'   => true,
					'user-agent'  => self::UA_DESKTOP,
				)
			);
			if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );
			if ( '' === $body ) {
				continue;
			}

			$extracted = $this->parse_sitemap_xml( $body, $site_host );
			foreach ( $extracted['sitemaps'] as $child ) {
				if ( ! isset( $visited[ $child ] ) && count( $candidates ) < self::MAX_SITEMAPS ) {
					$candidates[] = $child;
				}
			}
			foreach ( $extracted['urls'] as $page_url ) {
				if ( ! isset( $found[ $page_url ] ) ) {
					$found[ $page_url ] = true;
					if ( count( $found ) >= $limit ) {
						break;
					}
				}
			}
		}

		return array_keys( $found );
	}

	/**
	 * Pure XML sitemap parser returning child sitemap URLs and eligible same-host page URLs.
	 *
	 * @param string $xml       Raw sitemap XML string.
	 * @param string $site_host Expected lowercase hostname.
	 * @return array<string, array<int, string>>
	 */
	public function parse_sitemap_xml( $xml, $site_host ) {
		$xml       = (string) $xml;
		$site_host = strtolower( trim( (string) $site_host ) );
		$sitemaps  = array();
		$urls      = array();

		if ( '' === trim( $xml ) || '' === $site_host ) {
			return array(
				'sitemaps' => array(),
				'urls'     => array(),
			);
		}

		if ( preg_match_all( '/<sitemap\b[^>]*>[\s\S]*?<loc>\s*([^<\s]+)\s*<\/loc>[\s\S]*?<\/sitemap>/i', $xml, $sm_matches ) ) {
			foreach ( $sm_matches[1] as $loc ) {
				$loc  = trim( html_entity_decode( (string) $loc, ENT_QUOTES, 'UTF-8' ) );
				$host = strtolower( (string) parse_url( $loc, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Works identically inside and outside WP bootstrap.
				if ( $host === $site_host ) {
					$sitemaps[] = $loc;
				}
			}
		}

		if ( preg_match_all( '/<url\b[^>]*>[\s\S]*?<loc>\s*([^<\s]+)\s*<\/loc>[\s\S]*?<\/url>/i', $xml, $url_matches ) ) {
			foreach ( $url_matches[1] as $loc ) {
				$loc   = trim( html_entity_decode( (string) $loc, ENT_QUOTES, 'UTF-8' ) );
				$parts = parse_url( $loc ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Works identically inside and outside WP bootstrap.
				$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
				if ( $host === $site_host && empty( $parts['query'] ) ) {
					$urls[] = $loc;
				}
			}
		}

		return array(
			'sitemaps' => array_values( array_unique( $sitemaps ) ),
			'urls'     => array_values( array_unique( $urls ) ),
		);
	}

	/**
	 * Warm a single public URL using wp_remote_get().
	 *
	 * @param string $url       Target URL to warm.
	 * @param bool   $is_mobile Whether to send a mobile User-Agent variant.
	 * @return bool True on HTTP 2xx response, false otherwise.
	 */
	public function warm_url( $url, $is_mobile = false ) {
		$url = function_exists( 'esc_url_raw' ) ? esc_url_raw( (string) $url ) : trim( (string) $url );
		if ( '' === $url || ! function_exists( 'wp_remote_get' ) ) {
			return false;
		}

		$ua = $is_mobile ? self::UA_MOBILE : self::UA_DESKTOP;

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'sslverify'   => true,
				'user-agent'  => $ua,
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
	 * @param int  $batch_size  Maximum URLs to process in this run.
	 * @param bool $warm_mobile Also warm the mobile cache variant for each URL.
	 * @return array<string, int> Summary with 'attempted', 'succeeded', and 'remaining'.
	 */
	public function run_next_batch( $batch_size = self::DEFAULT_BATCH_SIZE, $warm_mobile = false ) {
		// Prevent overlapping cron ticks from hammering CPU.
		if ( function_exists( 'get_transient' ) && get_transient( self::LOCK_TRANSIENT ) ) {
			return array(
				'attempted' => 0,
				'succeeded' => 0,
				'remaining' => $this->queue_count(),
			);
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::LOCK_TRANSIENT, 1, 55 );
		}

		try {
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
				if ( $this->warm_url( $url, false ) ) {
					++$succeeded;
				}
				if ( $warm_mobile ) {
					$this->warm_url( $url, true );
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
		} finally {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( self::LOCK_TRANSIENT );
			}
		}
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

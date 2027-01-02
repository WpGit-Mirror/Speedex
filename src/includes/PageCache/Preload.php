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
	 * WordPress option key storing the Unix timestamp of the last Preload run.
	 */
	const LAST_RUN_OPTION = 'speedex_preload_last_run';

	/**
	 * WordPress option key storing queued URLs awaiting preload.
	 */
	const QUEUE_OPTION = 'speedex_preload_queue';

	/**
	 * WordPress option key storing URLs scheduled for a one-time 5-minute retry.
	 */
	const RETRY_OPTION = 'speedex_preload_retry';

	/**
	 * WordPress option key storing incremental sitemap discovery cursor state.
	 */
	const SITEMAP_STATE_OPTION = 'speedex_preload_sitemap_state';

	/**
	 * Delay (seconds) before retrying a temporarily failed URL.
	 */
	const RETRY_DELAY = 300;

	/**
	 * Maximum sitemap requests performed in a single cron tick.
	 */
	const SITEMAP_REQUESTS_PER_TICK = 4;

	/**
	 * Maximum wall-clock seconds spent discovering sitemaps in a single cron tick.
	 */
	const SITEMAP_SECONDS_PER_TICK = 10;

	/**
	 * WordPress option key marking that sitemap URL discovery should run on the next cron tick.
	 */
	const DISCOVERY_OPTION = 'speedex_preload_needs_discovery';

	/**
	 * Transient key preventing overlapping preload cron ticks.
	 */
	const LOCK_TRANSIENT = 'speedex_preload_lock';

	/**
	 * Maximum wall-clock seconds allowed per preload batch tick.
	 */
	const TICK_SECONDS = 20;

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
		$limit   = max( 1, min( self::MAX_QUEUE_SIZE, (int) $limit ) );
		$url_set = array();

		if ( function_exists( 'home_url' ) ) {
			$url_set[ home_url( '/' ) ] = true;
		}

		// Discover URLs from XML sitemaps first (O(1) deduplication).
		if ( count( $url_set ) < $limit ) {
			foreach ( $this->discover_sitemap_urls( $limit - count( $url_set ) ) as $sitemap_url ) {
				$url_set[ $sitemap_url ] = true;
				if ( count( $url_set ) >= $limit ) {
					break;
				}
			}
		}

		if ( count( $url_set ) < $limit ) {
			foreach ( $this->collect_wp_content_urls( $limit - count( $url_set ) ) as $wp_url ) {
				$url_set[ $wp_url ] = true;
				if ( count( $url_set ) >= $limit ) {
					break;
				}
			}
		}

		return array_slice( array_keys( $url_set ), 0, $limit );
	}

	/**
	 * Collect published public WordPress posts, pages, CPTs, and taxonomy term archives.
	 *
	 * @param int $limit Maximum number of URLs to return.
	 * @return array<int, string>
	 */
	private function collect_wp_content_urls( $limit ) {
		$limit   = max( 1, min( self::MAX_QUEUE_SIZE, (int) $limit ) );
		$url_set = array();

		if ( class_exists( '\\WP_Query' ) ) {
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
					'posts_per_page'         => $limit,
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
					if ( is_string( $permalink ) && '' !== $permalink ) {
						$url_set[ $permalink ] = true;
					}
				}
			}
		}

		if ( count( $url_set ) < $limit && function_exists( 'get_terms' ) && function_exists( 'get_term_link' ) ) {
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
					'number'     => $limit - count( $url_set ),
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$link = get_term_link( $term );
					if ( is_string( $link ) && '' !== $link ) {
						$url_set[ $link ] = true;
					}
				}
			}
		}

		return array_slice( array_keys( $url_set ), 0, $limit );
	}

	/**
	 * Prepend specific URLs to the preload queue without wiping existing entries.
	 * Zero HTTP requests — safe inside save_post, comment_post, and wp-admin.
	 *
	 * @param array<int, string> $urls Absolute public URLs to warm soon.
	 * @return int Number of newly added URLs.
	 */
	public function enqueue_urls( array $urls ) {
		$clean = array();
		foreach ( $urls as $url ) {
			$url = function_exists( 'esc_url_raw' ) ? esc_url_raw( trim( (string) $url ) ) : trim( (string) $url );
			if ( '' !== $url ) {
				$clean[ $url ] = true;
			}
		}
		if ( empty( $clean ) || ! function_exists( 'update_option' ) ) {
			return 0;
		}

		$existing = function_exists( 'get_option' ) ? get_option( self::QUEUE_OPTION, array() ) : array();
		$existing = is_array( $existing ) ? $existing : array();
		$merged   = array_keys( $clean );

		foreach ( $existing as $item ) {
			$item = (string) $item;
			if ( '' !== $item && ! isset( $clean[ $item ] ) ) {
				$merged[] = $item;
				if ( count( $merged ) >= self::MAX_QUEUE_SIZE ) {
					break;
				}
			}
		}

		update_option( self::QUEUE_OPTION, $merged, false );

		return count( $clean );
	}

	/**
	 * Queue homepage instantly and defer XML sitemap discovery to background cron.
	 * Prevents blocking wp-admin requests during purge, save_post, or plugin updates.
	 *
	 * @return void
	 */
	public function schedule_discovery() {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::DISCOVERY_OPTION, 1, false );
			if ( function_exists( 'home_url' ) ) {
				$queue = function_exists( 'get_option' ) ? get_option( self::QUEUE_OPTION, array() ) : array();
				$queue = is_array( $queue ) ? $queue : array();
				$home  = home_url( '/' );
				if ( ! in_array( $home, $queue, true ) ) {
					array_unshift( $queue, $home );
					update_option( self::QUEUE_OPTION, array_values( $queue ), false );
				}
			}
		}
	}

	/**
	 * Return true when background sitemap discovery is pending.
	 *
	 * @return bool
	 */
	public function needs_discovery() {
		return function_exists( 'get_option' ) && (bool) get_option( self::DISCOVERY_OPTION, 0 );
	}

	/**
	 * Clear the pending discovery flag.
	 *
	 * @return void
	 */
	public function clear_discovery() {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::DISCOVERY_OPTION );
		}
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
	 * Clear the persistent preload queue, retry queue, and sitemap discovery state.
	 *
	 * @return void
	 */
	public function clear_queue() {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::QUEUE_OPTION );
			delete_option( self::RETRY_OPTION );
			delete_option( self::SITEMAP_STATE_OPTION );
			delete_option( self::DISCOVERY_OPTION );
		} elseif ( function_exists( 'update_option' ) ) {
			update_option( self::QUEUE_OPTION, array(), false );
		}
	}

	/**
	 * Perform one bounded incremental step of XML sitemap discovery (max 4 requests / 10 seconds).
	 * Discovered URLs are appended into speedex_preload_queue without blocking wp-admin.
	 *
	 * @param int $max_requests Maximum sitemap HTTP requests in this tick.
	 * @param int $max_seconds  Maximum seconds allowed in this tick.
	 * @return array<string, mixed> Status with 'added', 'done', and 'pending_sitemaps'.
	 */
	public function discover_sitemap_step( $max_requests = self::SITEMAP_REQUESTS_PER_TICK, $max_seconds = self::SITEMAP_SECONDS_PER_TICK ) {
		if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_remote_get' ) || ! function_exists( 'get_option' ) ) {
			$this->clear_discovery();
			return array(
				'added'            => 0,
				'done'             => true,
				'pending_sitemaps' => 0,
			);
		}

		$site_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' === $site_host ) {
			$this->clear_discovery();
			return array(
				'added'            => 0,
				'done'             => true,
				'pending_sitemaps' => 0,
			);
		}

		$state = get_option( self::SITEMAP_STATE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state ) ) {
			$state = array(
				'candidates' => array(
					home_url( '/sitemap_index.xml' ),
					home_url( '/wp-sitemap.xml' ),
				),
				'visited'    => array(),
				'fetches'    => 0,
			);
		}

		$candidates = isset( $state['candidates'] ) && is_array( $state['candidates'] ) ? $state['candidates'] : array();
		$visited    = isset( $state['visited'] ) && is_array( $state['visited'] ) ? $state['visited'] : array();
		$fetches    = isset( $state['fetches'] ) ? (int) $state['fetches'] : 0;
		$found      = array();
		$started    = time();
		$did        = 0;

		while ( ! empty( $candidates ) && $fetches < self::MAX_SITEMAPS && $did < $max_requests && ( time() - $started ) < $max_seconds ) {
			$sitemap_url = array_shift( $candidates );
			if ( isset( $visited[ $sitemap_url ] ) ) {
				continue;
			}
			$visited[ $sitemap_url ] = true;
			++$fetches;
			++$did;

			$sslverify = function_exists( 'apply_filters' ) ? (bool) apply_filters( 'speedex_local_ssl_verify', false ) : false;
			$response  = wp_remote_get(
				$sitemap_url,
				array(
					'timeout'     => 6,
					'redirection' => 3,
					'sslverify'   => $sslverify,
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
				$found[ $page_url ] = true;
			}
		}

		$added = 0;
		if ( ! empty( $found ) && function_exists( 'update_option' ) ) {
			$existing = get_option( self::QUEUE_OPTION, array() );
			$existing = is_array( $existing ) ? $existing : array();
			$set      = array_fill_keys( $existing, true );
			foreach ( array_keys( $found ) as $url ) {
				if ( ! isset( $set[ $url ] ) && count( $set ) < self::MAX_QUEUE_SIZE ) {
					$set[ $url ] = true;
					++$added;
				}
			}
			update_option( self::QUEUE_OPTION, array_keys( $set ), false );
		}

		$done = empty( $candidates ) || $fetches >= self::MAX_SITEMAPS;
		if ( $done ) {
			// Fallback sweep: append any public WordPress posts/pages/CPTs/taxonomies missing from XML sitemaps.
			$wp_urls = $this->collect_wp_content_urls( self::MAX_QUEUE_SIZE );
			if ( ! empty( $wp_urls ) && function_exists( 'update_option' ) ) {
				$existing = get_option( self::QUEUE_OPTION, array() );
				$existing = is_array( $existing ) ? $existing : array();
				$set      = array_fill_keys( $existing, true );
				foreach ( $wp_urls as $wp_url ) {
					if ( ! isset( $set[ $wp_url ] ) && count( $set ) < self::MAX_QUEUE_SIZE ) {
						$set[ $wp_url ] = true;
						++$added;
					}
				}
				update_option( self::QUEUE_OPTION, array_keys( $set ), false );
			}
			if ( function_exists( 'delete_option' ) ) {
				delete_option( self::SITEMAP_STATE_OPTION );
			}
			$this->clear_discovery();
		} elseif ( function_exists( 'update_option' ) ) {
			update_option(
				self::SITEMAP_STATE_OPTION,
				array(
					'candidates' => array_values( $candidates ),
					'visited'    => $visited,
					'fetches'    => $fetches,
				),
				false
			);
		}

		return array(
			'added'            => $added,
			'done'             => $done,
			'pending_sitemaps' => count( $candidates ),
		);
	}

	/**
	 * Promote any URLs whose 5-minute retry delay has elapsed back into the preload queue.
	 *
	 * @return int Number of URLs promoted for retry.
	 */
	public function promote_due_retries() {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return 0;
		}

		$retries = get_option( self::RETRY_OPTION, array() );
		if ( ! is_array( $retries ) || empty( $retries ) ) {
			return 0;
		}

		$now     = time();
		$due     = array();
		$waiting = array();

		foreach ( $retries as $url => $retry_at ) {
			if ( (int) $retry_at <= $now ) {
				$due[] = (string) $url;
			} else {
				$waiting[ (string) $url ] = (int) $retry_at;
			}
		}

		if ( empty( $due ) ) {
			return 0;
		}

		if ( empty( $waiting ) && function_exists( 'delete_option' ) ) {
			delete_option( self::RETRY_OPTION );
		} else {
			update_option( self::RETRY_OPTION, $waiting, false );
		}

		return $this->enqueue_urls( $due );
	}

	/**
	 * Return the number of URLs currently waiting in the 5-minute retry queue.
	 *
	 * @return int
	 */
	public function retry_count() {
		if ( ! function_exists( 'get_option' ) ) {
			return 0;
		}
		$retries = get_option( self::RETRY_OPTION, array() );
		return is_array( $retries ) ? count( $retries ) : 0;
	}

	/**
	 * Persist the Unix timestamp of the latest Preload cycle (manual or automatic sweep).
	 *
	 * @param int|null $timestamp Optional Unix timestamp; defaults to current time.
	 * @return void
	 */
	public function record_last_run( $timestamp = null ) {
		if ( function_exists( 'update_option' ) ) {
			$ts = null === $timestamp ? time() : (int) $timestamp;
			update_option( self::LAST_RUN_OPTION, $ts, false );
		}
	}

	/**
	 * Return the Unix timestamp of the latest Preload cycle, or 0 if never run.
	 *
	 * @return int
	 */
	public function get_last_run() {
		if ( ! function_exists( 'get_option' ) ) {
			return 0;
		}
		return (int) get_option( self::LAST_RUN_OPTION, 0 );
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

		$ua        = $is_mobile ? self::UA_MOBILE : self::UA_DESKTOP;
		$sslverify = function_exists( 'apply_filters' ) ? (bool) apply_filters( 'speedex_local_ssl_verify', false ) : false;

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'sslverify'   => $sslverify,
				'user-agent'  => $ua,
				'headers'     => array(
					'Accept-Encoding'   => 'gzip, deflate',
					'X-Speedex-Preload' => '1',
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
			$this->promote_due_retries();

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
			$retries   = function_exists( 'get_option' ) ? get_option( self::RETRY_OPTION, array() ) : array();
			$retries   = is_array( $retries ) ? $retries : array();
			$attempted = 0;
			$succeeded = 0;
			$started   = time();

			foreach ( $batch as $idx => $url ) {
				if ( $attempted > 0 && ( time() - $started ) >= self::TICK_SECONDS ) {
					$remaining = array_merge( array_slice( $batch, $idx ), $remaining );
					break;
				}
				++$attempted;
				if ( $this->warm_url( $url, false ) ) {
					++$succeeded;
				} elseif ( ! isset( $retries[ $url ] ) ) {
					// Schedule a single retry after 5 minutes without hammering the server.
					$retries[ (string) $url ] = time() + self::RETRY_DELAY;
				}
				if ( $warm_mobile && ( time() - $started ) < self::TICK_SECONDS ) {
					$this->warm_url( $url, true );
				}
			}

			if ( function_exists( 'update_option' ) ) {
				update_option( self::QUEUE_OPTION, array_values( $remaining ), false );
				if ( ! empty( $retries ) ) {
					update_option( self::RETRY_OPTION, $retries, false );
				}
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

<?php
/**
 * Persistent object cache backend detector and status reporter.
 *
 * @package Speedex
 */

namespace Speedex\Tools;

use Speedex\Server\ServerDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects available Redis, Memcached, and APCu extensions and WordPress object-cache.php drop-in.
 */
final class ObjectCacheStatus {

	/**
	 * Server detector instance.
	 *
	 * @var ServerDetector
	 */
	private $detector;

	/**
	 * Constructor.
	 *
	 * @param ServerDetector|null $detector Optional ServerDetector instance.
	 */
	public function __construct( ServerDetector $detector = null ) {
		$this->detector = null === $detector ? new ServerDetector() : $detector;
	}

	/**
	 * Build a structured status report for persistent object caching.
	 *
	 * @param array<string, bool>|null $override Optional raw extension map for unit testing.
	 * @return array<string, mixed>
	 */
	public function get_report( array $override = null ) {
		$raw = null === $override ? $this->detector->detect_object_cache() : $override;

		$redis     = ! empty( $raw['redis_ext'] );
		$memcached = ! empty( $raw['memcached_ext'] );
		$apcu      = ! empty( $raw['apcu_ext'] );
		$dropin    = ! empty( $raw['dropin_active'] );

		$available = array();
		if ( $redis ) {
			$available[] = 'redis';
		}
		if ( $memcached ) {
			$available[] = 'memcached';
		}
		if ( $apcu ) {
			$available[] = 'apcu';
		}

		$recommended = ! empty( $available ) ? $available[0] : 'none';

		if ( $dropin ) {
			$label = __( 'Active (drop-in detected)', 'speedex' );
		} elseif ( ! empty( $available ) ) {
			$label = __( 'Available (drop-in not active)', 'speedex' );
		} else {
			$label = __( 'Not available on this server', 'speedex' );
		}

		return array(
			'dropin_active'      => $dropin,
			'redis_ext'          => $redis,
			'memcached_ext'      => $memcached,
			'apcu_ext'           => $apcu,
			'available_backends' => $available,
			'recommended'        => $recommended,
			'status_label'       => $label,
		);
	}
}

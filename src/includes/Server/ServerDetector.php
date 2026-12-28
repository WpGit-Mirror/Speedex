<?php
/**
 * Web server and environment detection.
 *
 * @package Speedex
 */

namespace Speedex\Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects the active web server software and caching environment.
 */
final class ServerDetector {

	/**
	 * Detect the current web server family.
	 *
	 * @param string|null $server_software Optional override for testing.
	 * @return string One of: 'litespeed', 'apache', 'nginx', 'iis', 'other'.
	 */
	public function detect( $server_software = null ) {
		if ( null === $server_software ) {
			$server_software = isset( $_SERVER['SERVER_SOFTWARE'] )
				? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) )
				: '';
		}

		$software = strtolower( (string) $server_software );

		if ( false !== strpos( $software, 'litespeed' ) || false !== strpos( $software, 'openlitespeed' ) ) {
			return 'litespeed';
		}

		if ( false !== strpos( $software, 'apache' ) ) {
			return 'apache';
		}

		if ( false !== strpos( $software, 'nginx' ) ) {
			return 'nginx';
		}

		if ( false !== strpos( $software, 'iis' ) || false !== strpos( $software, 'microsoft-iis' ) ) {
			return 'iis';
		}

		return 'other';
	}

	/**
	 * Resolve the effective cache mode based on settings and server detection.
	 *
	 * @param string      $configured_mode One of: 'auto', 'litespeed', 'apache', 'nginx', 'php'.
	 * @param string|null $server_software Optional override for testing.
	 * @return string Effective mode: 'litespeed', 'apache', 'nginx', or 'php'.
	 */
	public function resolve_mode( $configured_mode, $server_software = null ) {
		$allowed_explicit = array( 'litespeed', 'apache', 'nginx', 'php' );
		if ( in_array( $configured_mode, $allowed_explicit, true ) ) {
			return $configured_mode;
		}

		$detected = $this->detect( $server_software );
		if ( in_array( $detected, array( 'litespeed', 'apache', 'nginx' ), true ) ) {
			return $detected;
		}

		return 'php';
	}

	/**
	 * Return a human-readable label for a server identifier.
	 *
	 * @param string $server_key Server key returned by detect().
	 * @return string
	 */
	public function get_label( $server_key ) {
		switch ( $server_key ) {
			case 'litespeed':
				return __( 'LiteSpeed / OpenLiteSpeed', 'speedex' );
			case 'apache':
				return __( 'Apache', 'speedex' );
			case 'nginx':
				return __( 'Nginx', 'speedex' );
			case 'iis':
				return __( 'Microsoft IIS', 'speedex' );
			default:
				return __( 'Other / Unknown', 'speedex' );
		}
	}

	/**
	 * Detect active persistent object cache backend when available.
	 *
	 * @return array<string, mixed>
	 */
	public function detect_object_cache() {
		$dropin = defined( 'WP_CONTENT_DIR' ) && file_exists( WP_CONTENT_DIR . '/object-cache.php' );

		return array(
			'redis_ext'     => extension_loaded( 'redis' ),
			'memcached_ext' => extension_loaded( 'memcached' ),
			'apcu_ext'      => extension_loaded( 'apcu' ),
			'dropin_active' => $dropin,
		);
	}

	/**
	 * Collect a safe diagnostic summary of the current environment.
	 *
	 * @return array<string, mixed>
	 */
	public function get_environment_info() {
		$server_key = $this->detect();

		return array(
			'server'       => $server_key,
			'server_label' => $this->get_label( $server_key ),
			'php_version'  => PHP_VERSION,
			'wp_version'   => isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '',
			'is_ssl'       => function_exists( 'is_ssl' ) ? is_ssl() : false,
			'wp_cache'     => defined( 'WP_CACHE' ) && WP_CACHE,
			'object_cache' => $this->detect_object_cache(),
		);
	}
}

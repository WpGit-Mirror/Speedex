<?php
/**
 * Detects conflicting active caching plugins and displays a dismissible admin warning.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

use Speedex\PageCache\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warns site administrators when another caching plugin or foreign drop-in is active alongside Speedex.
 */
final class ConflictNotice {

	/**
	 * User meta key storing the dismissed conflict signature hash.
	 */
	const DISMISS_META_KEY = 'speedex_dismissed_cache_conflict';

	/**
	 * Nonce action used when dismissing the conflict notice.
	 */
	const DISMISS_NONCE_ACTION = 'speedex_dismiss_cache_conflict';

	/**
	 * Known WordPress page-caching and optimization plugin basenames mapped to display names.
	 *
	 * @var array<string, string>
	 */
	const KNOWN_PLUGINS = array(
		'wp-rocket/wp-rocket.php'                          => 'WP Rocket',
		'w3-total-cache/w3-total-cache.php'                => 'W3 Total Cache',
		'wp-super-cache/wp-cache.php'                      => 'WP Super Cache',
		'wp-fastest-cache/wpFastestCache.php'              => 'WP Fastest Cache',
		'litespeed-cache/litespeed-cache.php'              => 'LiteSpeed Cache',
		'speedino/speedino.php'                            => 'Speedino',
		'sg-cachepress/sg-cachepress.php'                  => 'SiteGround Optimizer',
		'cache-enabler/cache-enabler.php'                  => 'Cache Enabler',
		'breeze/breeze.php'                                => 'Breeze',
		'hummingbird-performance/wp-hummingbird.php'       => 'Hummingbird',
		'wp-optimize/wp-optimize.php'                      => 'WP-Optimize',
		'flying-press/flying-press.php'                    => 'FlyingPress',
		'comet-cache/comet-cache.php'                      => 'Comet Cache',
		'swift-performance/performance.php'                => 'Swift Performance',
		'swift-performance-lite/performance.php'           => 'Swift Performance Lite',
		'nitropack/main.php'                               => 'NitroPack',
		'jetpack-boost/jetpack-boost.php'                  => 'Jetpack Boost',
		'autoptimize/autoptimize.php'                      => 'Autoptimize',
		'perfmatters/perfmatters.php'                      => 'Perfmatters',
		'hyper-cache/plugin.php'                           => 'Hyper Cache',
		'powered-cache/powered-cache.php'                  => 'Powered Cache',
		'simple-cache/simple-cache.php'                    => 'Simple Cache',
		'cachify/cachify.php'                              => 'Cachify',
		'seraphinite-accelerator/plugin_root.php'          => 'Seraphinite Accelerator',
		'airlift/airlift.php'                              => 'AirLift',
		'rabbit-loader/rabbit-loader.php'                  => 'RabbitLoader',
		'10web-page-speed-booster/tenweb_speed_optimizer.php' => '10Web Booster',
		'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache',
		'nginx-helper/nginx-helper.php'                    => 'Nginx Helper',
		'pantheon-advanced-page-cache/pantheon-advanced-page-cache.php' => 'Pantheon Page Cache',
	);

	/**
	 * Nonce action used when replacing a leftover foreign advanced-cache.php drop-in.
	 */
	const REPLACE_DROPIN_NONCE_ACTION = 'speedex_replace_foreign_dropin';

	/**
	 * Nonce action used when deactivating/importing a conflicting caching plugin.
	 */
	const CONFLICT_ACTION_NONCE = 'speedex_conflict_plugin_action';

	/**
	 * Map of supported caching/optimization plugin basenames to PresetsAndTransfer migration keys.
	 *
	 * @var array<string, array<string, string>>
	 */
	const MIGRATABLE_PLUGINS = array(
		'wp-rocket/wp-rocket.php'             => array(
			'key'    => 'wp_rocket',
			'label'  => 'WP Rocket',
			'option' => 'wp_rocket_settings',
		),
		'perfmatters/perfmatters.php'         => array(
			'key'    => 'perfmatters',
			'label'  => 'Perfmatters',
			'option' => 'perfmatters_options',
		),
		'litespeed-cache/litespeed-cache.php' => array(
			'key'    => 'litespeed',
			'label'  => 'LiteSpeed Cache',
			'option' => 'litespeed.conf.cache',
		),
		'speedino/speedino.php'               => array(
			'key'    => 'speedino',
			'label'  => 'Speedino',
			'option' => 'speedino_settings',
		),
	);

	/**
	 * Register admin notice and dismiss hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_' . self::DISMISS_NONCE_ACTION, array( $this, 'handle_dismiss' ) );
		add_action( 'admin_post_' . self::REPLACE_DROPIN_NONCE_ACTION, array( $this, 'handle_replace_dropin' ) );
		add_action( 'admin_post_' . self::CONFLICT_ACTION_NONCE, array( $this, 'handle_conflict_action' ) );
	}

	/**
	 * Detect active conflicting caching plugins and/or a foreign advanced-cache.php drop-in.
	 *
	 * @param array<int, string>|null $active_plugins     Optional list of active plugin basenames (for testing).
	 * @param bool|null               $has_foreign_dropin Optional foreign drop-in flag (for testing).
	 * @return array<int, string> List of human-readable conflict labels.
	 */
	public function detect_conflicts( $active_plugins = null, $has_foreign_dropin = null ) {
		if ( null === $active_plugins ) {
			$active_plugins = $this->get_active_plugin_basenames();
		}

		$conflicts = array();
		foreach ( $active_plugins as $basename ) {
			$basename = (string) $basename;
			if ( isset( self::KNOWN_PLUGINS[ $basename ] ) ) {
				$conflicts[] = self::KNOWN_PLUGINS[ $basename ];
			}
		}

		if ( null === $has_foreign_dropin ) {
			$has_foreign_dropin = $this->has_foreign_advanced_cache();
		}

		if ( $has_foreign_dropin ) {
			$conflicts[] = function_exists( '__' )
				? __( 'External advanced-cache.php drop-in', 'speedex' )
				: 'External advanced-cache.php drop-in';
		}

		return array_values( array_unique( $conflicts ) );
	}

	/**
	 * Compute a stable signature hash for the detected conflict list.
	 *
	 * @param array<int, string> $conflicts Detected conflict labels.
	 * @return string
	 */
	public function build_signature( array $conflicts ) {
		$normalized = array_values( $conflicts );
		sort( $normalized );

		return md5( implode( '|', $normalized ) );
	}

	/**
	 * Detect active and inactive-but-installed migratable caching plugins.
	 *
	 * @return array<string, array<int, array<string, string>>> Keys: 'active' and 'inactive'.
	 */
	public function detect_migratable_plugins() {
		$result = array(
			'active'   => array(),
			'inactive' => array(),
		);

		$active_basenames = $this->get_active_plugin_basenames();
		$installed_files  = array();
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) ) {
			$plugin_php = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_php ) ) {
				require_once $plugin_php;
			}
		}
		if ( function_exists( 'get_plugins' ) ) {
			$installed_files = array_keys( (array) get_plugins() );
		}

		foreach ( self::MIGRATABLE_PLUGINS as $basename => $meta ) {
			$is_active    = in_array( $basename, $active_basenames, true );
			$is_installed = $is_active || in_array( $basename, $installed_files, true );
			if ( ! $is_installed ) {
				continue;
			}

			$item = array(
				'basename' => $basename,
				'key'      => $meta['key'],
				'label'    => $meta['label'],
			);

			if ( $is_active ) {
				$result['active'][] = $item;
			} elseif ( function_exists( 'get_option' ) && null !== get_option( $meta['option'], null ) ) {
				$result['inactive'][] = $item;
			}
		}

		return $result;
	}

	/**
	 * Render a dismissible warning notice when conflicts are active for administrators.
	 *
	 * @return void
	 */
	public function render_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$conflicts  = $this->detect_conflicts();
		$migratable = $this->detect_migratable_plugins();
		$dismissed  = $this->get_dismissed_signatures();

		if ( ! empty( $conflicts ) ) {
			$signature = $this->build_signature( $conflicts );
			if ( ! in_array( $signature, $dismissed, true ) ) {
				$dismiss_url      = wp_nonce_url(
					add_query_arg(
						array(
							'action' => self::DISMISS_NONCE_ACTION,
							'sig'    => $signature,
						),
						admin_url( 'admin-post.php' )
					),
					self::DISMISS_NONCE_ACTION
				);
				$plugins_url      = admin_url( 'plugins.php' );
				$has_foreign_only = $this->has_foreign_advanced_cache() && 1 === count( $conflicts );
				$replace_url      = wp_nonce_url(
					admin_url( 'admin-post.php?action=' . self::REPLACE_DROPIN_NONCE_ACTION ),
					self::REPLACE_DROPIN_NONCE_ACTION
				);
				?>
				<div class="notice notice-warning is-dismissible speedex-conflict-notice">
					<p>
						<strong><?php echo esc_html__( 'Speedex:', 'speedex' ); ?></strong>
						<?php echo esc_html__( 'Another caching plugin is active alongside Speedex. For better performance and to prevent conflicts, please deactivate your other caching plugins.', 'speedex' ); ?>
					</p>
					<p style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
						<span>
							<strong><?php echo esc_html__( 'Detected:', 'speedex' ); ?></strong>
							<?php echo esc_html( implode( ', ', $conflicts ) ); ?>
						</span>
						<?php foreach ( $migratable['active'] as $mig ) : ?>
							<?php
							$act_url = wp_nonce_url(
								add_query_arg(
									array(
										'action' => self::CONFLICT_ACTION_NONCE,
										'mode'   => 'deactivate_and_import',
										'plugin' => $mig['basename'],
										'source' => $mig['key'],
									),
									admin_url( 'admin-post.php' )
								),
								self::CONFLICT_ACTION_NONCE
							);
							?>
							<a class="button button-primary button-small" href="<?php echo esc_url( $act_url ); ?>">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: plugin name. */
										__( 'Deactivate & Import %s Settings', 'speedex' ),
										$mig['label']
									)
								);
								?>
							</a>
						<?php endforeach; ?>
						<?php if ( $has_foreign_only ) : ?>
							<a class="button button-primary button-small" href="<?php echo esc_url( $replace_url ); ?>"><?php echo esc_html__( 'Replace leftover advanced-cache.php', 'speedex' ); ?></a>
						<?php endif; ?>
						<a class="button button-small" href="<?php echo esc_url( $plugins_url ); ?>"><?php echo esc_html__( 'Manage Plugins', 'speedex' ); ?></a>
						<a class="button button-link" href="<?php echo esc_url( $dismiss_url ); ?>"><?php echo esc_html__( 'Dismiss', 'speedex' ); ?></a>
					</p>
				</div>
				<?php
			}
		}

		// Suggest importing settings for installed-but-inactive migratable plugins.
		foreach ( $migratable['inactive'] as $mig ) {
			$in_sig = 'inactive_' . md5( $mig['basename'] );
			if ( in_array( $in_sig, $dismissed, true ) ) {
				continue;
			}
			$import_url  = wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::CONFLICT_ACTION_NONCE,
						'mode'   => 'import_only',
						'plugin' => $mig['basename'],
						'source' => $mig['key'],
					),
					admin_url( 'admin-post.php' )
				),
				self::CONFLICT_ACTION_NONCE
			);
			$dismiss_url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::DISMISS_NONCE_ACTION,
						'sig'    => $in_sig,
					),
					admin_url( 'admin-post.php' )
				),
				self::DISMISS_NONCE_ACTION
			);
			?>
			<div class="notice notice-info is-dismissible speedex-conflict-notice">
				<p style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
					<span>
						<strong><?php echo esc_html__( 'Speedex:', 'speedex' ); ?></strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: inactive plugin name. */
								__( '%s is installed (inactive) with saved settings. You can import its compatible settings into Speedex.', 'speedex' ),
								$mig['label']
							)
						);
						?>
					</span>
					<a class="button button-primary button-small" href="<?php echo esc_url( $import_url ); ?>"><?php echo esc_html__( 'Import Settings', 'speedex' ); ?></a>
					<a class="button button-link" href="<?php echo esc_url( $dismiss_url ); ?>"><?php echo esc_html__( 'Dismiss', 'speedex' ); ?></a>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Read dismissed notice signatures as a clean array (never suppresses unrelated notices).
	 *
	 * @return array<int, string>
	 */
	public function get_dismissed_signatures() {
		$raw = get_user_meta( get_current_user_id(), self::DISMISS_META_KEY, true );
		if ( is_array( $raw ) ) {
			return array_values( array_filter( array_map( 'strval', $raw ) ) );
		}
		if ( is_string( $raw ) && '' !== $raw ) {
			return array( $raw );
		}

		return array();
	}

	/**
	 * Persist dismissal of a single notice signature for the logged-in admin.
	 *
	 * @return void
	 */
	public function handle_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		check_admin_referer( self::DISMISS_NONCE_ACTION );

		$signature = '';
		if ( isset( $_GET['sig'] ) ) {
			$signature = sanitize_key( wp_unslash( $_GET['sig'] ) );
		}

		if ( '' !== $signature ) {
			$existing = $this->get_dismissed_signatures();
			if ( ! in_array( $signature, $existing, true ) ) {
				$existing[] = $signature;
				update_user_meta( get_current_user_id(), self::DISMISS_META_KEY, array_values( array_slice( $existing, -25 ) ) );
			}
		}

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Handle 1-click deactivate & import (active plugin) or import-only (inactive plugin).
	 *
	 * @return void
	 */
	public function handle_conflict_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		check_admin_referer( self::CONFLICT_ACTION_NONCE );

		$mode   = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'import_only';
		$plugin = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';

		if ( 'deactivate_and_import' === $mode && '' !== $plugin && isset( self::MIGRATABLE_PLUGINS[ $plugin ] ) ) {
			if ( ! function_exists( 'deactivate_plugins' ) && defined( 'ABSPATH' ) ) {
				$plugin_php = ABSPATH . 'wp-admin/includes/plugin.php';
				if ( is_readable( $plugin_php ) ) {
					require_once $plugin_php;
				}
			}
			if ( function_exists( 'deactivate_plugins' ) ) {
				deactivate_plugins( $plugin );
			}
		}

		$flag = '0';
		if ( '' !== $source ) {
			$result = ( new PresetsAndTransfer() )->import_from_plugin( $source, new \Speedex\Settings() );
			$flag   = null !== $result ? '1' : '0';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'speedex',
					'speedex_migrated' => $flag,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Explicitly replace a leftover foreign advanced-cache.php drop-in with Speedex's own drop-in.
	 * Only runs when requested by an administrator with valid nonce.
	 *
	 * @return void
	 */
	public function handle_replace_dropin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		check_admin_referer( self::REPLACE_DROPIN_NONCE_ACTION );

		if ( defined( 'WP_CONTENT_DIR' ) && defined( 'SPEEDEX_CACHE_DIR' ) ) {
			$installer = new Installer();
			$dropin    = WP_CONTENT_DIR . '/advanced-cache.php';
			$settings  = new \Speedex\Settings();
			if ( ! empty( $settings->get( 'page_cache', false ) ) ) {
				$ttl = max( 60, (int) $settings->get( 'cache_lifespan', 10 ) * 3600 );
				$installer->install( $dropin, SPEEDEX_CACHE_DIR, $ttl, true );
				$installer->enable_wp_cache();
			} elseif ( function_exists( 'WP_Filesystem' ) ) {
				global $wp_filesystem;
				if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->exists( $dropin ) ) {
					$wp_filesystem->delete( $dropin );
				}
			}
		}

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'admin.php?page=speedex' ) );
		exit;
	}

	/**
	 * Collect active plugin basenames across single-site and multisite installations.
	 *
	 * @return array<int, string>
	 */
	private function get_active_plugin_basenames() {
		$active = array();
		if ( function_exists( 'get_option' ) ) {
			$site_plugins = get_option( 'active_plugins', array() );
			if ( is_array( $site_plugins ) ) {
				$active = array_merge( $active, $site_plugins );
			}
		}

		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network_plugins = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network_plugins ) ) {
				$active = array_merge( $active, array_keys( $network_plugins ) );
			}
		}

		return array_values( array_unique( array_map( 'strval', $active ) ) );
	}

	/**
	 * Check whether wp-content/advanced-cache.php exists and does not belong to Speedex.
	 *
	 * @return bool
	 */
	private function has_foreign_advanced_cache() {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			return false;
		}

		$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
		if ( ! is_file( $dropin ) || ! is_readable( $dropin ) ) {
			return false;
		}

		$content   = (string) file_get_contents( $dropin ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local drop-in ownership marker check.
		$installer = new Installer();

		return ! $installer->is_speedex_dropin( $content );
	}
}

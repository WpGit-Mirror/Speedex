<?php
/**
 * WordPress admin bar quick menu for Speedex.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a top-level Speedex node to the WordPress admin bar with Purge Cache and Settings sub-items.
 */
final class AdminBar {

	/**
	 * Register the admin bar hook.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_bar_menu', array( $this, 'add_menu' ), 100 );
	}

	/**
	 * Populate the Speedex admin bar menu for authorized administrators.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar instance.
	 * @return void
	 */
	public function add_menu( $admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_object( $admin_bar ) ) {
			return;
		}

		$settings_url = admin_url( 'admin.php?page=' . AdminPage::MENU_SLUG );
		$purge_url    = wp_nonce_url(
			admin_url( 'admin-post.php?action=speedex_purge_cache' ),
			AdminPage::PURGE_NONCE_ACTION
		);

		$icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true" style="display:inline-block;vertical-align:middle;margin-inline-end:6px;margin-top:-2px;">'
			. '<path d="M13.5 2L4 13.5h6.5L9.5 22 20 9.5h-6.5L13.5 2z" fill="#10b981"/>'
			. '<path d="M2 7h4M1 11h3" stroke="#10b981" stroke-width="1.8" stroke-linecap="round"/>'
			. '</svg>';

		$admin_bar->add_node(
			array(
				'id'    => 'speedex',
				'title' => '<span class="ab-label" style="display:inline-flex;align-items:center;">' . $icon . esc_html__( 'Speedex', 'speedex' ) . '</span>',
				'href'  => $settings_url,
			)
		);

		$admin_bar->add_node(
			array(
				'id'     => 'speedex-purge-cache',
				'parent' => 'speedex',
				'title'  => esc_html__( 'Purge Cache', 'speedex' ),
				'href'   => $purge_url,
			)
		);

		$admin_bar->add_node(
			array(
				'id'     => 'speedex-settings',
				'parent' => 'speedex',
				'title'  => esc_html__( 'Settings', 'speedex' ),
				'href'   => $settings_url,
			)
		);
	}
}

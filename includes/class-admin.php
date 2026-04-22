<?php
/**
 * Admin Class
 *
 * Handles admin UI and menu registration
 *
 * @package WP_Source_Finder
 * @license GPL-2.0-or-later
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPSF_Admin
 */
class WPSF_Admin {

	/**
	 * Instance of this class
	 *
	 * @var WPSF_Admin
	 */
	private static $instance = null;

	/**
	 * Get instance
	 *
	 * @return WPSF_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_export' ) );
	}

	/**
	 * Add admin menu page
	 */
	public function add_admin_menu() {
		add_management_page(
			__( 'Source Finder', 'wpsf' ),
			__( 'Source Finder', 'wpsf' ),
			'wpsf_access',
			'wpsf-source-finder',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'tools_page_wpsf-source-finder' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wpsf-admin-css',
			WPSF_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			WPSF_VERSION
		);

		wp_enqueue_script(
			'wpsf-admin-js',
			WPSF_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			WPSF_VERSION,
			true
		);

		wp_localize_script(
			'wpsf-admin-js',
			'wpsf_admin',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wpsf_search_nonce' ),
				'strings'   => array(
					'searching'     => __( 'Searching...', 'wpsf' ),
					'no_results'    => __( 'No results found.', 'wpsf' ),
					'error'         => __( 'An error occurred. Please try again.', 'wpsf' ),
					'copy_success'  => __( 'Copied to clipboard!', 'wpsf' ),
					'copy_error'    => __( 'Failed to copy.', 'wpsf' ),
				),
			)
		);
	}

	/**
	 * Handle export request
	 */
	public function handle_export() {
		if ( ! isset( $_GET['wpsf_export'] ) || ! isset( $_GET['wpsf_export_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['wpsf_export_nonce'] ) ), 'wpsf_export_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'wpsf' ) );
		}

		if ( ! current_user_can( 'wpsf_access' ) ) {
			wp_die( esc_html__( 'You do not have permission to export results.', 'wpsf' ) );
		}

		// Get cached results from transient.
		$results = get_transient( 'wpsf_last_results' );

		if ( false === $results ) {
			wp_die( esc_html__( 'No results available to export.', 'wpsf' ) );
		}

		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="wpsf-results-' . date( 'Y-m-d-H-i-s' ) . '.json"' );

		echo wp_json_encode( $results, JSON_PRETTY_PRINT );
		exit;
	}

	/**
	 * Render admin page
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'wpsf_access' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'wpsf' ) );
		}

		require_once WPSF_PLUGIN_DIR . 'templates/admin-page.php';
	}
}

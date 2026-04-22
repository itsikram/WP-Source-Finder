<?php
/**
 * AJAX Handler Class
 *
 * Handles all AJAX requests for the plugin
 *
 * @package WP_Source_Finder
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPSF_Ajax_Handler
 */
class WPSF_Ajax_Handler {

	/**
	 * Instance of this class
	 *
	 * @var WPSF_Ajax_Handler
	 */
	private static $instance = null;

	/**
	 * Get instance
	 *
	 * @return WPSF_Ajax_Handler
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
		add_action( 'wp_ajax_wpsf_search_files', array( $this, 'ajax_search_files' ) );
		add_action( 'wp_ajax_wpsf_search_database', array( $this, 'ajax_search_database' ) );
	}

	/**
	 * Verify AJAX request
	 */
	private function verify_request() {
		if ( ! check_ajax_referer( 'wpsf_search_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wpsf' ) ) );
		}

		if ( ! current_user_can( 'wpsf_access' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission.', 'wpsf' ) ) );
		}
	}

	/**
	 * AJAX handler for file search
	 */
	public function ajax_search_files() {
		$this->verify_request();

		$search_term = isset( $_POST['search_term'] ) ? sanitize_textarea_field( wp_unslash( $_POST['search_term'] ) ) : '';
		$options     = isset( $_POST['options'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['options'] ) ) : array();

		if ( empty( $search_term ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a search term.', 'wpsf' ) ) );
		}

		$search_engine = new WPSF_Search_Engine();
		$results       = $search_engine->search_files( $search_term, $options );

		// Cache results for export.
		$this->cache_results( 'files', $results );

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for database search
	 */
	public function ajax_search_database() {
		$this->verify_request();

		$search_term = isset( $_POST['search_term'] ) ? sanitize_textarea_field( wp_unslash( $_POST['search_term'] ) ) : '';
		$options     = isset( $_POST['options'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['options'] ) ) : array();

		if ( empty( $search_term ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a search term.', 'wpsf' ) ) );
		}

		$search_engine = new WPSF_Search_Engine();
		$results       = $search_engine->search_database( $search_term, $options );

		// Cache results for export.
		$this->cache_results( 'database', $results );

		wp_send_json_success( $results );
	}

	/**
	 * Cache results for export functionality
	 *
	 * @param string $type    Search type.
	 * @param array  $results Search results.
	 */
	private function cache_results( $type, $results ) {
		$cached = get_transient( 'wpsf_last_results' );

		if ( false === $cached ) {
			$cached = array();
		}

		$cached[ $type ] = $results;
		$cached['timestamp'] = time();

		set_transient( 'wpsf_last_results', $cached, HOUR_IN_SECONDS );
	}
}

<?php
/**
 * AJAX Handler Class
 *
 * Handles all AJAX requests for the plugin
 *
 * @package WP_Source_Finder
 * @license GPL-2.0-or-later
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
		add_action( 'wp_ajax_wpsf_get_progress', array( $this, 'ajax_get_progress' ) );
		add_action( 'wp_ajax_wpsf_get_results', array( $this, 'ajax_get_results' ) );
		add_action( 'wp_ajax_wpsf_get_search_history', array( $this, 'ajax_get_search_history' ) );
		add_action( 'wp_ajax_wpsf_load_saved_search', array( $this, 'ajax_load_saved_search' ) );
		add_action( 'wp_ajax_wpsf_clear_history', array( $this, 'ajax_clear_history' ) );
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
		$search_id     = $search_engine->get_search_id();

		// Cache results for export.
		$this->cache_results( 'files', $results );

		wp_send_json_success(
			array(
				'results'    => $results,
				'search_id'  => $search_id,
				'saved'      => true,
			)
		);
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

		// Debug logging.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: Database search term: ' . $search_term );
			error_log( 'WPSF: Options: ' . wp_json_encode( $options ) );
		}

		$search_engine = new WPSF_Search_Engine();
		$results       = $search_engine->search_database( $search_term, $options );
		$search_id     = $search_engine->get_search_id();

		// Debug logging.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: Database results total: ' . $results['total'] );
		}

		// Save results.
		$search_engine->save_search_results( $search_term, $results, 'database' );

		// Cache results for export.
		$this->cache_results( 'database', $results );

		wp_send_json_success(
			array(
				'results'    => $results,
				'search_id'  => $search_id,
				'saved'      => true,
			)
		);
	}

	/**
	 * AJAX handler to get search progress
	 */
	public function ajax_get_progress() {
		$this->verify_request();

		$search_id = isset( $_POST['search_id'] ) ? sanitize_text_field( wp_unslash( $_POST['search_id'] ) ) : '';

		if ( empty( $search_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search ID.', 'wpsf' ) ) );
		}

		// Get progress from transient using search_id.
		$progress = get_transient( $search_id . '_progress' );

		if ( false === $progress ) {
			$progress = array(
				'total_files'     => 0,
				'processed_files' => 0,
				'percentage'      => 0,
				'status'          => 'idle',
			);
		}

		wp_send_json_success( $progress );
	}

	/**
	 * AJAX handler to get incremental results during scanning
	 */
	public function ajax_get_results() {
		$this->verify_request();

		$search_id = isset( $_POST['search_id'] ) ? sanitize_text_field( wp_unslash( $_POST['search_id'] ) ) : '';

		if ( empty( $search_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search ID.', 'wpsf' ) ) );
		}

		$search_engine = new WPSF_Search_Engine();
		$search_engine->set_search_id( $search_id );

		// Get incremental results for each type.
		$results = array(
			'theme_files'  => $search_engine->get_incremental_results( 'theme_files' ),
			'plugin_files' => $search_engine->get_incremental_results( 'plugin_files' ),
			'core_files'   => $search_engine->get_incremental_results( 'core_files' ),
			'all_files'    => $search_engine->get_incremental_results( 'files' ),
		);

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler to get search history
	 */
	public function ajax_get_search_history() {
		$this->verify_request();

		$search_engine = new WPSF_Search_Engine();
		$history       = $search_engine->get_search_history( 50 );

		// Decode results for display.
		foreach ( $history as &$item ) {
			$item['results'] = json_decode( $item['results'], true );
		}

		wp_send_json_success( $history );
	}

	/**
	 * AJAX handler to load saved search
	 */
	public function ajax_load_saved_search() {
		$this->verify_request();

		$search_id = isset( $_POST['search_id'] ) ? sanitize_text_field( wp_unslash( $_POST['search_id'] ) ) : '';

		if ( empty( $search_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search ID.', 'wpsf' ) ) );
		}

		$search_engine = new WPSF_Search_Engine();
		$search        = $search_engine->get_search_by_id( $search_id );

		if ( ! $search ) {
			wp_send_json_error( array( 'message' => __( 'Search not found.', 'wpsf' ) ) );
		}

		$search['results'] = json_decode( $search['results'], true );

		wp_send_json_success( $search );
	}

	/**
	 * AJAX handler to clear search history
	 */
	public function ajax_clear_history() {
		$this->verify_request();

		$days = isset( $_POST['days'] ) ? intval( $_POST['days'] ) : 0;

		$search_engine = new WPSF_Search_Engine();

		if ( $days > 0 ) {
			$deleted = $search_engine->clear_old_history( $days );
		} else {
			// Clear all history.
			global $wpdb;
			$table_name = $wpdb->prefix . 'wpsf_search_history';
			$deleted    = $wpdb->query( "DELETE FROM {$table_name}" );
		}

		wp_send_json_success(
			array(
				'deleted' => $deleted,
				'message' => sprintf( __( '%d searches cleared.', 'wpsf' ), $deleted ),
			)
		);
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

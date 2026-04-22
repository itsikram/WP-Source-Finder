<?php
/**
 * Search Engine Class
 *
 * Handles file and database searching
 *
 * @package WP_Source_Finder
 * @license GPL-2.0-or-later
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPSF_Search_Engine
 */
class WPSF_Search_Engine {

	/**
	 * Search options
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Maximum results per category
	 *
	 * @var int
	 */
	private $max_results = 50;

	/**
	 * Progress tracking
	 *
	 * @var array
	 */
	private $progress = array();

	/**
	 * Current search ID
	 *
	 * @var string
	 */
	private $search_id = '';

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->max_results = WPSF_RESULTS_PER_PAGE;
		$this->search_id   = 'wpsf_' . uniqid();
	}

	/**
	 * Get search ID
	 *
	 * @return string
	 */
	public function get_search_id() {
		return $this->search_id;
	}

	/**
	 * Set search ID
	 *
	 * @param string $search_id Search ID.
	 */
	public function set_search_id( $search_id ) {
		$this->search_id = $search_id;
	}

	/**
	 * Initialize progress tracking
	 *
	 * @param int $total_files Total files to scan.
	 */
	private function init_progress( $total_files ) {
		$this->progress = array(
			'total_files'     => $total_files,
			'processed_files' => 0,
			'percentage'      => 0,
			'status'          => 'scanning',
			'current_file'    => '',
		);
		$this->save_progress();

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: init_progress - total_files=' . $total_files . ', search_id=' . $this->search_id );
		}
	}

	/**
	 * Update progress
	 *
	 * @param string $current_file Current file being processed.
	 */
	private function update_progress( $current_file = '' ) {
		$this->progress['processed_files']++;
		$this->progress['current_file'] = $current_file;

		if ( $this->progress['total_files'] > 0 ) {
			$this->progress['percentage'] = round( ( $this->progress['processed_files'] / $this->progress['total_files'] ) * 100 );
		}

		$this->save_progress();

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			if ( $this->progress['processed_files'] % 100 === 0 ) { // Log every 100 files to avoid spam.
				error_log( 'WPSF: update_progress - processed=' . $this->progress['processed_files'] . ', total=' . $this->progress['total_files'] . ', pct=' . $this->progress['percentage'] );
			}
		}
	}

	/**
	 * Save progress to transient
	 */
	private function save_progress() {
		set_transient( $this->search_id . '_progress', $this->progress, HOUR_IN_SECONDS );
	}

	/**
	 * Add incremental result during scanning
	 *
	 * @param array $result Result to add.
	 * @param string $type   Result type (theme_files, plugin_files, all_files, etc.).
	 */
	private function add_incremental_result( $result, $type = 'files' ) {
		$key = $this->search_id . '_results_' . $type;
		$existing = get_transient( $key );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		$existing[] = $result;
		set_transient( $key, $existing, HOUR_IN_SECONDS );
	}

	/**
	 * Get and clear incremental results
	 *
	 * @param string $type Result type.
	 * @return array
	 */
	public function get_incremental_results( $type = 'files' ) {
		$key = $this->search_id . '_results_' . $type;
		$results = get_transient( $key );
		if ( ! is_array( $results ) ) {
			$results = array();
		}
		// Clear after retrieving so we don't get duplicates.
		delete_transient( $key );
		return $results;
	}

	/**
	 * Get progress
	 *
	 * @return array
	 */
	public function get_progress() {
		$progress = get_transient( $this->search_id . '_progress' );
		return $progress ? $progress : array(
			'total_files'     => 0,
			'processed_files' => 0,
			'percentage'      => 0,
			'status'          => 'idle',
		);
	}

	/**
	 * Save search results to database
	 *
	 * @param string $search_term Search term.
	 * @param array  $results     Search results.
	 * @param string $type        Search type (files/database).
	 */
	public function save_search_results( $search_term, $results, $type = 'all' ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wpsf_search_history';

		// Create table if not exists.
		$this->maybe_create_history_table();

		$wpdb->insert(
			$table_name,
			array(
				'search_id'    => $this->search_id,
				'search_term'  => $search_term,
				'search_type'  => $type,
				'results'      => wp_json_encode( $results ),
				'created_at'   => current_time( 'mysql' ),
				'user_id'      => get_current_user_id(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d' )
		);
	}

	/**
	 * Create search history table if not exists
	 */
	private function maybe_create_history_table() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'wpsf_search_history';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			search_id varchar(50) NOT NULL,
			search_term text NOT NULL,
			search_type varchar(20) NOT NULL DEFAULT 'all',
			results longtext NOT NULL,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			KEY search_id (search_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Get search history
	 *
	 * @param int $limit Number of results to return.
	 * @return array
	 */
	public function get_search_history( $limit = 50 ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wpsf_search_history';

		// Check if table exists.
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) !== $table_name ) {
			return array();
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} ORDER BY created_at DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Get specific search by ID
	 *
	 * @param string $search_id Search ID.
	 * @return array|null
	 */
	public function get_search_by_id( $search_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wpsf_search_history';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) !== $table_name ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE search_id = %s",
				$search_id
			),
			ARRAY_A
		);
	}

	/**
	 * Clear old search history
	 *
	 * @param int $days Number of days to keep.
	 * @return int Number of deleted rows.
	 */
	public function clear_old_history( $days = 30 ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wpsf_search_history';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) !== $table_name ) {
			return 0;
		}

		return $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table_name} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
				$days
			)
		);
	}

	/**
	 * Set options from request
	 *
	 * @param array $options Search options.
	 */
	private function set_options( $options ) {
		$defaults = array(
			'case_sensitive'    => false,
			'regex_search'      => false,
			'exact_match'       => false,
			'exclude_dirs'      => '',
			'include_dirs'      => '',
			'search_theme'      => true,
			'search_plugins'    => true,
			'search_core'       => false,
			'search_database'   => true,
			'search_all_files'  => false,
		);

		$options = wp_parse_args( $options, $defaults );

		// Convert string booleans to actual booleans (from JavaScript).
		foreach ( $options as $key => $value ) {
			if ( 'true' === $value ) {
				$options[ $key ] = true;
			} elseif ( 'false' === $value ) {
				$options[ $key ] = false;
			}
		}

		$this->options = $options;
	}

	/**
	 * Search files across themes and plugins
	 *
	 * @param string $search_term Search term.
	 * @param array  $options     Search options.
	 * @return array
	 */
	public function search_files( $search_term, $options = array() ) {
		$this->set_options( $options );

		$results = array(
			'theme_files'   => array(),
			'plugin_files'  => array(),
			'core_files'    => array(),
			'all_files'     => array(),
			'total_theme'   => 0,
			'total_plugins' => 0,
			'total_core'    => 0,
			'total_all'     => 0,
		);

		// Count total files for progress.
		$total_files = $this->count_total_files();
		$this->init_progress( $total_files );

		// Search ALL files in WordPress root (A-Z complete search).
		if ( $this->options['search_all_files'] ) {
			$all_results = $this->search_all_files( $search_term );
			$results['all_files'] = $all_results['files'];
			$results['total_all'] = $all_results['total'];
		} else {
			// Search active theme.
			if ( $this->options['search_theme'] ) {
				$theme_results = $this->search_theme_files( $search_term );
				$results['theme_files'] = $theme_results['files'];
				$results['total_theme'] = $theme_results['total'];
			}

			// Search plugins.
			if ( $this->options['search_plugins'] ) {
				$plugin_results = $this->search_plugin_files( $search_term );
				$results['plugin_files'] = $plugin_results['files'];
				$results['total_plugins'] = $plugin_results['total'];
			}

			// Search WordPress core.
			if ( $this->options['search_core'] ) {
				$core_results = $this->search_core_files( $search_term );
				$results['core_files'] = $core_results['files'];
				$results['total_core'] = $core_results['total'];
			}
		}

		// Mark progress as complete.
		$this->progress['status'] = 'complete';
		$this->save_progress();

		// Save results.
		$this->save_search_results( $search_term, $results, 'files' );

		return $results;
	}

	/**
	 * Count total files to scan
	 *
	 * @return int
	 */
	private function count_total_files() {
		$count = 0;
		$file_types = array( 'php', 'js', 'css', 'html', 'scss', 'less', 'sass' );

		// If searching ALL files, count everything in WordPress root.
		if ( $this->options['search_all_files'] ) {
			$exclude_dirs = array(
				'node_modules',
				'vendor',
				'.git',
				'cache',
			);
			if ( ! empty( $this->options['exclude_dirs'] ) ) {
				$user_excludes = array_map( 'trim', explode( ',', $this->options['exclude_dirs'] ) );
				$exclude_dirs = array_merge( $exclude_dirs, $user_excludes );
			}
			return $this->count_files_in_dir( ABSPATH, array(), $exclude_dirs ); // Empty file_types = all files.
		}

		if ( $this->options['search_theme'] ) {
			$theme = wp_get_theme();
			$count += $this->count_files_in_dir( $theme->get_stylesheet_directory(), $file_types );
			if ( $theme->parent() ) {
				$count += $this->count_files_in_dir( $theme->get_template_directory(), $file_types );
			}
		}

		if ( $this->options['search_plugins'] ) {
			$count += $this->count_files_in_dir( WP_PLUGIN_DIR, $file_types );
		}

		if ( $this->options['search_core'] ) {
			$count += $this->count_files_in_dir( ABSPATH, $file_types, array( 'wp-content', 'wp-includes' ) );
		}

		return $count;
	}

	/**
	 * Count files in directory
	 *
	 * @param string $directory   Directory path.
	 * @param array  $file_types  File extensions.
	 * @param array  $exclude_dirs Directories to exclude.
	 * @return int
	 */
	private function count_files_in_dir( $directory, $file_types, $exclude_dirs = array() ) {
		if ( ! is_dir( $directory ) ) {
			return 0;
		}

		$count = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				// Check excluded directories.
				$path = $file->getPathname();
				$skip = false;
				foreach ( $exclude_dirs as $exclude ) {
					if ( false !== strpos( $path, $exclude ) ) {
						$skip = true;
						break;
					}
				}
				if ( $skip ) {
					continue;
				}

				// If file_types is empty, count ALL files.
				if ( empty( $file_types ) ) {
					$count++;
				} else {
					$extension = strtolower( $file->getExtension() );
					if ( in_array( $extension, $file_types, true ) ) {
						$count++;
					}
				}
			}
		} catch ( Exception $e ) {
			return 0;
		}

		return $count;
	}

	/**
	 * Search theme files
	 *
	 * @param string $search_term Search term.
	 * @return array
	 */
	private function search_theme_files( $search_term ) {
		$results = array(
			'files' => array(),
			'total' => 0,
		);

		// Get active theme.
		$theme = wp_get_theme();
		$theme_dirs = array( $theme->get_stylesheet_directory() );

		// Include parent theme if child theme is active.
		if ( $theme->parent() ) {
			$theme_dirs[] = $theme->get_template_directory();
		}

		$file_types = array( 'php', 'js', 'css', 'html', 'scss', 'less', 'sass' );

		foreach ( $theme_dirs as $theme_dir ) {
			if ( ! is_dir( $theme_dir ) ) {
				continue;
			}

			$dir_results = $this->scan_directory( $theme_dir, $search_term, $file_types, 'theme' );
			$results['files'] = array_merge( $results['files'], $dir_results['files'] );
			$results['total'] += $dir_results['total'];

			// Limit results.
			if ( count( $results['files'] ) >= $this->max_results ) {
				$results['files'] = array_slice( $results['files'], 0, $this->max_results );
				$results['limited'] = true;
				break;
			}
		}

		return $results;
	}

	/**
	 * Search plugin files
	 *
	 * @param string $search_term Search term.
	 * @return array
	 */
	private function search_plugin_files( $search_term ) {
		$results = array(
			'files' => array(),
			'total' => 0,
		);

		$plugins_dir = WP_PLUGIN_DIR;

		if ( ! is_dir( $plugins_dir ) ) {
			return $results;
		}

		$file_types = array( 'php', 'js', 'css', 'html', 'scss', 'less', 'sass' );

		$dir_results = $this->scan_directory( $plugins_dir, $search_term, $file_types, 'plugin' );
		$results['files']   = $dir_results['files'];
		$results['total']   = $dir_results['total'];
		$results['limited'] = isset( $dir_results['limited'] ) ? $dir_results['limited'] : false;

		return $results;
	}

	/**
	 * Search WordPress core files
	 *
	 * @param string $search_term Search term.
	 * @return array
	 */
	private function search_core_files( $search_term ) {
		$results = array(
			'files' => array(),
			'total' => 0,
		);

		$core_dirs = array(
			ABSPATH . 'wp-admin',
			ABSPATH . 'wp-includes',
		);

		$file_types = array( 'php', 'js', 'css' );

		// Exclude wp-content to avoid duplicate searches.
		$core_exclude = array( 'wp-content' );

		foreach ( $core_dirs as $core_dir ) {
			if ( ! is_dir( $core_dir ) ) {
				continue;
			}

			$dir_results = $this->scan_directory( $core_dir, $search_term, $file_types, 'core', $core_exclude );
			$results['files'] = array_merge( $results['files'], $dir_results['files'] );
			$results['total'] += $dir_results['total'];

			// Limit results.
			if ( count( $results['files'] ) >= $this->max_results ) {
				$results['files'] = array_slice( $results['files'], 0, $this->max_results );
				$results['limited'] = true;
				break;
			}
		}

		return $results;
	}

	/**
	 * Search ALL files in WordPress root directory (A-Z complete search)
	 *
	 * @param string $search_term Search term.
	 * @return array
	 */
	private function search_all_files( $search_term ) {
		$results = array(
			'files' => array(),
			'total' => 0,
		);

		// All file types - comprehensive search.
		$file_types = array(
			'php', 'js', 'css', 'html', 'htm', 'scss', 'less', 'sass',
			'txt', 'md', 'json', 'xml', 'yaml', 'yml',
			'sql', 'log', 'ini', 'conf', 'htaccess',
			'jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico',
			'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
			'zip', 'tar', 'gz', 'rar', '7z',
			'woff', 'woff2', 'ttf', 'otf', 'eot',
			'mp3', 'mp4', 'avi', 'mov', 'webm',
			// Add any other extensions.
		);

		// Default exclude directories.
		$exclude_dirs = array(
			'node_modules',
			'vendor',
			'.git',
			'.svn',
			'.hg',
			'.bzr',
			'cache',
			'wp-content/cache',
			'wp-content/uploads/wpcf7_captcha',
			'wp-content/uploads/wc-logs',
		);

		// Add user-specified exclude dirs.
		if ( ! empty( $this->options['exclude_dirs'] ) ) {
			$user_excludes = array_map( 'trim', explode( ',', $this->options['exclude_dirs'] ) );
			$exclude_dirs = array_merge( $exclude_dirs, $user_excludes );
		}

		$dir_results = $this->scan_directory_full( ABSPATH, $search_term, $file_types, 'all', $exclude_dirs );
		$results['files'] = $dir_results['files'];
		$results['total'] = $dir_results['total'];
		$results['limited'] = $dir_results['limited'];

		return $results;
	}

	/**
	 * Scan directory recursively (full search version)
	 *
	 * @param string $directory    Base directory.
	 * @param string $search_term  Search term.
	 * @param array  $file_types   Allowed file types.
	 * @param string $source_type  Source type.
	 * @param array  $exclude_dirs Directories to exclude.
	 * @return array
	 */
	private function scan_directory_full( $directory, $search_term, $file_types, $source_type, $exclude_dirs = array() ) {
		$results = array(
			'files'   => array(),
			'total'   => 0,
			'limited' => false,
		);

		// Use RecursiveDirectoryIterator for memory efficiency.
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);

			$chunk_counter = 0;

			foreach ( $iterator as $file ) {
				// Update progress.
				$this->update_progress( $file->getFilename() );

				// Check memory usage and pause if needed.
				if ( ++$chunk_counter > WPSF_FILE_CHUNK_SIZE ) {
					$chunk_counter = 0;
					if ( memory_get_usage( true ) > 62914560 ) { // 60MB.
						gc_collect_cycles();
					}
				}

				if ( ! $file->isFile() ) {
					continue;
				}

				$path = $file->getPathname();

				// Check excluded directories.
				$skip = false;
				foreach ( $exclude_dirs as $exclude ) {
					if ( ! empty( $exclude ) && strpos( $path, DIRECTORY_SEPARATOR . $exclude . DIRECTORY_SEPARATOR ) !== false ||
						 strpos( $path, DIRECTORY_SEPARATOR . $exclude ) === strlen( $path ) - strlen( DIRECTORY_SEPARATOR . $exclude ) ) {
						$skip = true;
						break;
					}
				}

				if ( $skip ) {
					continue;
				}

				// Get file extension.
				$ext = strtolower( $file->getExtension() );

				// Search in ALL files - binary files are searched too, but content is treated as text.
				$file_results = $this->search_in_file( $path, $search_term, $source_type );

				if ( ! empty( $file_results ) ) {
					$results['files'][] = $file_results;
					++$results['total'];

					// Save incremental result for instant display.
					$this->add_incremental_result( $file_results, 'files' );

					// Limit results.
					if ( count( $results['files'] ) >= $this->max_results ) {
						$results['files'] = array_slice( $results['files'], 0, $this->max_results );
						$results['limited'] = true;
						break;
					}
				}
			}
		} catch ( Exception $e ) {
			// Log error but continue.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'WPSF: Error scanning directory ' . $directory . ': ' . $e->getMessage() );
			}
		}

		return $results;
	}

	/**
	 * Scan directory recursively
	 *
	 * @param string $directory Base directory.
	 * @param string $search_term Search term.
	 * @param array  $file_types  Allowed file types.
	 * @param string $source_type Source type (theme/plugin).
	 * @return array
	 */
	private function scan_directory( $directory, $search_term, $file_types, $source_type, $core_exclude_dirs = array() ) {
		$results = array(
			'files'   => array(),
			'total'   => 0,
			'limited' => false,
		);

		// Process exclude directories.
		$exclude_dirs = array();
		if ( ! empty( $this->options['exclude_dirs'] ) ) {
			$exclude_dirs = array_map( 'trim', explode( ',', $this->options['exclude_dirs'] ) );
		}
		$exclude_dirs = array_merge( $exclude_dirs, $core_exclude_dirs );

		// Use RecursiveDirectoryIterator for memory efficiency.
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);

			$chunk_counter = 0;

			foreach ( $iterator as $file ) {
				// Update progress.
				$this->update_progress( $file->getFilename() );

				// Check memory usage and pause if needed.
				if ( ++$chunk_counter > WPSF_FILE_CHUNK_SIZE ) {
					$chunk_counter = 0;
					if ( memory_get_usage( true ) > 62914560 ) { // 60MB.
						gc_collect_cycles();
					}
				}

				// Skip if not a file.
				if ( ! $file->isFile() ) {
					continue;
				}

				$file_path = $file->getPathname();

				// Check excluded directories.
				$relative_path = str_replace( $directory, '', $file_path );
				$skip = false;
				foreach ( $exclude_dirs as $exclude ) {
					if ( false !== strpos( $relative_path, $exclude ) ) {
						$skip = true;
						break;
					}
				}
				if ( $skip ) {
					continue;
				}

				// Check file extension.
				$extension = strtolower( $file->getExtension() );
				if ( ! in_array( $extension, $file_types, true ) ) {
					continue;
				}

				// Search in file.
				$file_results = $this->search_in_file( $file_path, $search_term, $source_type );

				if ( ! empty( $file_results ) ) {
					$results['files'][] = $file_results;
					$results['total']++;

					// Save incremental result for instant display.
					$this->add_incremental_result( $file_results, $source_type . '_files' );

					// Limit results to prevent memory exhaustion.
					if ( $results['total'] >= $this->max_results ) {
						$results['limited'] = true;
						break;
					}
				}
			}
		} catch ( Exception $e ) {
			// Log error if WP_DEBUG is enabled.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'WP Source Finder Error: ' . $e->getMessage() );
			}
		}

		return $results;
	}

	/**
	 * Search within a single file
	 *
	 * @param string $file_path   File path.
	 * @param string $search_term Search term.
	 * @param string $source_type Source type.
	 * @return array|null
	 */
	private function search_in_file( $file_path, $search_term, $source_type ) {
		if ( ! is_readable( $file_path ) ) {
			return null;
		}

		// Skip large files (>5MB).
		$file_size = filesize( $file_path );
		if ( $file_size > 5242880 ) {
			return null;
		}

		$content = file_get_contents( $file_path );
		if ( false === $content ) {
			return null;
		}

		$matches = array();
		$lines   = explode( "\n", $content );

		$is_regex      = $this->options['regex_search'];
		$case_sensitive = $this->options['case_sensitive'];
		$exact_match   = $this->options['exact_match'];

		$search_pattern = $search_term;

		if ( ! $is_regex && $exact_match ) {
			$search_pattern = preg_quote( $search_term, '/' );
			$is_regex = true;
		}

		$flags = $case_sensitive ? '' : 'i';

		foreach ( $lines as $line_num => $line ) {
			$found = false;

			if ( $is_regex ) {
				$pattern = '/' . $search_pattern . '/' . $flags;
				if ( preg_match( $pattern, $line ) ) {
					$found = true;
				}
			} else {
				if ( $case_sensitive ) {
					if ( false !== strpos( $line, $search_term ) ) {
						$found = true;
					}
				} else {
					if ( false !== stripos( $line, $search_term ) ) {
						$found = true;
					}
				}
			}

			if ( $found ) {
				$matches[] = array(
					'line'    => $line_num + 1,
					'content' => $this->prepare_snippet( $line, $search_term ),
				);
			}
		}

		if ( empty( $matches ) ) {
			return null;
		}

		// Get plugin/theme name.
		$source_name = $this->get_source_name( $file_path, $source_type );

		return array(
			'path'        => $this->get_relative_path( $file_path ),
			'full_path'   => $file_path,
			'source_type' => $source_type,
			'source_name' => $source_name,
			'matches'     => $matches,
		);
	}

	/**
	 * Get relative path for display
	 *
	 * @param string $file_path Full file path.
	 * @return string
	 */
	private function get_relative_path( $file_path ) {
		$wp_content_dir = WP_CONTENT_DIR;
		$abspath        = ABSPATH;

		if ( 0 === strpos( $file_path, $wp_content_dir ) ) {
			return str_replace( $wp_content_dir, '/wp-content', $file_path );
		}

		if ( 0 === strpos( $file_path, $abspath ) ) {
			return str_replace( $abspath, '/', $file_path );
		}

		return $file_path;
	}

	/**
	 * Get source name (theme/plugin)
	 *
	 * @param string $file_path   File path.
	 * @param string $source_type Source type.
	 * @return string
	 */
	private function get_source_name( $file_path, $source_type ) {
		if ( 'theme' === $source_type ) {
			$theme = wp_get_theme();
			if ( 0 === strpos( $file_path, $theme->get_stylesheet_directory() ) ) {
				return $theme->get( 'Name' );
			}
			if ( $theme->parent() && 0 === strpos( $file_path, $theme->get_template_directory() ) ) {
				return $theme->parent()->get( 'Name' ) . ' (Parent)';
			}
		}

		if ( 'core' === $source_type ) {
			if ( false !== strpos( $file_path, 'wp-admin' ) ) {
				return 'WordPress Core (Admin)';
			}
			if ( false !== strpos( $file_path, 'wp-includes' ) ) {
				return 'WordPress Core (Includes)';
			}
			return 'WordPress Core';
		}

		if ( 'plugin' === $source_type ) {
			// Try to extract plugin name from path.
			if ( preg_match( '#/plugins/([^/]+)/#', $file_path, $matches ) ) {
				$plugin_slug = $matches[1];
				$plugin_file = WP_PLUGIN_DIR . '/' . $plugin_slug . '/' . $plugin_slug . '.php';

				if ( ! file_exists( $plugin_file ) ) {
					// Try to find main plugin file.
					$plugin_files = glob( WP_PLUGIN_DIR . '/' . $plugin_slug . '/*.php' );
					if ( ! empty( $plugin_files ) ) {
						$plugin_file = $plugin_files[0];
					}
				}

				if ( file_exists( $plugin_file ) ) {
					$plugin_data = get_file_data(
						$plugin_file,
						array( 'Name' => 'Plugin Name' )
					);
					if ( ! empty( $plugin_data['Name'] ) ) {
						return $plugin_data['Name'];
					}
				}

				return $plugin_slug;
			}
		}

		return 'Unknown';
	}

	/**
	 * Prepare snippet with highlighting
	 *
	 * @param string $line        Line content.
	 * @param string $search_term Search term.
	 * @return string
	 */
	private function prepare_snippet( $line, $search_term ) {
		// Trim and limit length.
		$line = trim( $line );
		if ( strlen( $line ) > 200 ) {
			$line = substr( $line, 0, 200 ) . '...';
		}

		// Escape HTML.
		$line = esc_html( $line );

		return $line;
	}

	/**
	 * Search database
	 *
	 * @param string $search_term Search term.
	 * @param array  $options     Search options.
	 * @return array
	 */
	public function search_database( $search_term, $options = array() ) {
		global $wpdb;

		$this->set_options( $options );

		// Debug logging.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: search_database options: ' . wp_json_encode( $this->options ) );
			error_log( 'WPSF: search_database search_database option: ' . ( $this->options['search_database'] ? 'true' : 'false' ) );
		}

		$results = array(
			'all_tables' => array(),
			'total'      => 0,
			'limited'    => false,
		);

		if ( ! $this->options['search_database'] ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'WPSF: search_database - SKIPPED because search_database is false' );
			}
			return $results;
		}

		$case_sensitive = $this->options['case_sensitive'];
		$is_regex       = $this->options['regex_search'];
		$exact_match    = $this->options['exact_match'];

		// Determine LIKE operator.
		$like = $case_sensitive ? 'LIKE BINARY' : 'LIKE';
		$search_pattern = $exact_match ? $search_term : '%' . $wpdb->esc_like( $search_term ) . '%';

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: search_database - like=' . $like . ', pattern=' . $search_pattern );
		}

		// Get all database tables.
		$tables = $wpdb->get_col( 'SHOW TABLES' );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: Found ' . count( $tables ) . ' tables to search' );
		}

		// Search each table.
		foreach ( $tables as $table ) {
			if ( $results['total'] >= $this->max_results ) {
				$results['limited'] = true;
				break;
			}

			$table_results = $this->search_table( $table, $search_term, $search_pattern, $like, $is_regex );

			if ( ! empty( $table_results ) ) {
				$results['all_tables'][ $table ] = $table_results;
				$results['total'] += count( $table_results );
			}
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WPSF: Total results from all tables: ' . $results['total'] );
		}

		return $results;
	}

	/**
	 * Search a specific database table
	 *
	 * @param string $table         Table name.
	 * @param string $search_term   Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like          LIKE operator.
	 * @param bool   $is_regex      Whether regex search.
	 * @return array
	 */
	private function search_table( $table, $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();

		// Get table columns.
		$columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" );

		if ( empty( $columns ) ) {
			return $results;
		}

		// Find text-based columns.
		$text_columns = array();
		foreach ( $columns as $column ) {
			$type = strtolower( $column->Type );
			// Search in text, varchar, char, blob, and longtext columns.
			if ( strpos( $type, 'char' ) !== false ||
				 strpos( $type, 'text' ) !== false ||
				 strpos( $type, 'blob' ) !== false ) {
				$text_columns[] = $column->Field;
			}
		}

		if ( empty( $text_columns ) ) {
			return $results;
		}

		// Build WHERE clause for all text columns with backticks for reserved keywords.
		$where_clauses = array();
		foreach ( $text_columns as $column ) {
			$where_clauses[] = "`{$column}` {$like} %s";
		}

		// Build and execute query with backticks around table name.
		$query = "SELECT * FROM `{$table}` WHERE " . implode( ' OR ', $where_clauses ) . ' LIMIT 50';

		// Prepare with search pattern for each column.
		$prepare_args = array_fill( 0, count( $text_columns ), $search_pattern );
		array_unshift( $prepare_args, $query );

		$rows = $wpdb->get_results( call_user_func_array( array( $wpdb, 'prepare' ), $prepare_args ) );

		// Process results.
		foreach ( $rows as $row ) {
			$row_data = (array) $row;

			// Find which columns matched.
			$matches = array();
			foreach ( $text_columns as $column ) {
				if ( isset( $row_data[ $column ] ) ) {
					$match_content = $this->find_matches_in_content( $row_data[ $column ], $search_term, $is_regex );
					if ( ! empty( $match_content ) ) {
						$matches[ $column ] = $match_content;
					}
				}
			}

			if ( ! empty( $matches ) ) {
				$results[] = array(
					'table'   => $table,
					'row'     => $row_data,
					'matches' => $matches,
				);
			}
		}

		return $results;
	}

	/**
	 * Search posts table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_posts_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results;

		// Search post_content.
		$query = $wpdb->prepare(
			"SELECT ID, post_title, post_content, post_type, post_status 
			FROM {$wpdb->posts} 
			WHERE post_content {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining
		);

		$posts = $wpdb->get_results( $query );

		foreach ( $posts as $post ) {
			$match = $this->find_matches_in_content( $post->post_content, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'       => 'posts',
					'id'          => $post->ID,
					'title'       => $post->post_title,
					'field'       => 'post_content',
					'post_type'   => $post->post_type,
					'post_status' => $post->post_status,
					'match'       => $match,
					'edit_link'   => get_edit_post_link( $post->ID, 'raw' ),
					'view_link'   => get_permalink( $post->ID ),
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		// Search post_title if we have room.
		if ( count( $results ) < $remaining ) {
			$query = $wpdb->prepare(
				"SELECT ID, post_title, post_content, post_type, post_status 
				FROM {$wpdb->posts} 
				WHERE post_title {$like} %s 
				AND ID NOT IN (" . implode( ',', wp_list_pluck( $results, 'id' ) ) . '0) 
				LIMIT %d',
				$search_pattern,
				$remaining - count( $results )
			);

			$posts = $wpdb->get_results( $query );

			foreach ( $posts as $post ) {
				$match = $this->find_matches_in_content( $post->post_title, $search_term, $is_regex );
				if ( ! empty( $match ) ) {
					$results[] = array(
						'table'       => 'posts',
						'id'          => $post->ID,
						'title'       => $post->post_title,
						'field'       => 'post_title',
						'post_type'   => $post->post_type,
						'post_status' => $post->post_status,
						'match'       => $match,
						'edit_link'   => get_edit_post_link( $post->ID, 'raw' ),
						'view_link'   => get_permalink( $post->ID ),
					);

					if ( count( $results ) >= $remaining ) {
						break;
					}
				}
			}
		}

		return $results;
	}

	/**
	 * Search postmeta table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_postmeta_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results - $this->get_total_results_so_far();

		if ( $remaining <= 0 ) {
			return $results;
		}

		$query = $wpdb->prepare(
			"SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value, p.post_title 
			FROM {$wpdb->postmeta} pm 
			LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID 
			WHERE pm.meta_value {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining
		);

		$meta_rows = $wpdb->get_results( $query );

		foreach ( $meta_rows as $row ) {
			$match = $this->find_matches_in_content( $row->meta_value, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'     => 'postmeta',
					'meta_id'   => $row->meta_id,
					'post_id'   => $row->post_id,
					'post_title'=> $row->post_title,
					'meta_key'  => $row->meta_key,
					'match'     => $match,
					'edit_link' => $row->post_id ? get_edit_post_link( $row->post_id, 'raw' ) : '',
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		return $results;
	}

	/**
	 * Search options table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_options_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results - $this->get_total_results_so_far();

		if ( $remaining <= 0 ) {
			return $results;
		}

		// Skip large serialized options for performance.
		$excluded_options = array(
			$wpdb->prefix . 'user_roles',
			'cron',
			'_site_transient_',
			'_transient_',
		);

		$query = $wpdb->prepare(
			"SELECT option_id, option_name, option_value 
			FROM {$wpdb->options} 
			WHERE option_value {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining * 2
		);

		$options = $wpdb->get_results( $query );

		foreach ( $options as $option ) {
			// Skip excluded options.
			$skip = false;
			foreach ( $excluded_options as $excluded ) {
				if ( false !== strpos( $option->option_name, $excluded ) ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}

			$match = $this->find_matches_in_content( $option->option_value, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'         => 'options',
					'option_id'     => $option->option_id,
					'option_name'   => $option->option_name,
					'match'         => $match,
					'autoload'      => $this->get_option_autoload_status( $option->option_name ),
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		return $results;
	}

	/**
	 * Get option autoload status
	 *
	 * @param string $option_name Option name.
	 * @return string
	 */
	private function get_option_autoload_status( $option_name ) {
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option_name ) );
		return $autoload ? $autoload : 'unknown';
	}

	/**
	 * Search terms table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_terms_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results - $this->get_total_results_so_far();

		if ( $remaining <= 0 ) {
			return $results;
		}

		$query = $wpdb->prepare(
			"SELECT t.term_id, t.name, t.slug, tt.taxonomy 
			FROM {$wpdb->terms} t 
			LEFT JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id 
			WHERE t.name {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining
		);

		$terms = $wpdb->get_results( $query );

		foreach ( $terms as $term ) {
			$match = $this->find_matches_in_content( $term->name, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'     => 'terms',
					'term_id'   => $term->term_id,
					'name'      => $term->name,
					'slug'      => $term->slug,
					'taxonomy'  => $term->taxonomy,
					'match'     => $match,
					'edit_link' => get_edit_term_link( $term->term_id, $term->taxonomy ),
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		return $results;
	}

	/**
	 * Search termmeta table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_termmeta_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results - $this->get_total_results_so_far();

		if ( $remaining <= 0 ) {
			return $results;
		}

		$query = $wpdb->prepare(
			"SELECT tm.meta_id, tm.term_id, tm.meta_key, tm.meta_value, t.name 
			FROM {$wpdb->termmeta} tm 
			LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id 
			WHERE tm.meta_value {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining
		);

		$meta_rows = $wpdb->get_results( $query );

		foreach ( $meta_rows as $row ) {
			$match = $this->find_matches_in_content( $row->meta_value, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'     => 'termmeta',
					'meta_id'   => $row->meta_id,
					'term_id'   => $row->term_id,
					'term_name' => $row->name,
					'meta_key'  => $row->meta_key,
					'match'     => $match,
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		return $results;
	}

	/**
	 * Search usermeta table
	 *
	 * @param string $search_term    Original search term.
	 * @param string $search_pattern Search pattern.
	 * @param string $like           LIKE operator.
	 * @param bool   $is_regex       Whether regex search.
	 * @return array
	 */
	private function search_usermeta_table( $search_term, $search_pattern, $like, $is_regex ) {
		global $wpdb;

		$results = array();
		$remaining = $this->max_results - $this->get_total_results_so_far();

		if ( $remaining <= 0 ) {
			return $results;
		}

		$query = $wpdb->prepare(
			"SELECT um.umeta_id, um.user_id, um.meta_key, um.meta_value, u.user_login, u.user_email 
			FROM {$wpdb->usermeta} um 
			LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID 
			WHERE um.meta_value {$like} %s 
			LIMIT %d",
			$search_pattern,
			$remaining
		);

		$meta_rows = $wpdb->get_results( $query );

		foreach ( $meta_rows as $row ) {
			$match = $this->find_matches_in_content( $row->meta_value, $search_term, $is_regex );
			if ( ! empty( $match ) ) {
				$results[] = array(
					'table'      => 'usermeta',
					'umeta_id'   => $row->umeta_id,
					'user_id'    => $row->user_id,
					'user_login' => $row->user_login,
					'user_email' => $row->user_email,
					'meta_key'   => $row->meta_key,
					'match'      => $match,
				);

				if ( count( $results ) >= $remaining ) {
					break;
				}
			}
		}

		return $results;
	}

	/**
	 * Find matches in content
	 *
	 * @param string $content    Content to search.
	 * @param string $search_term Search term.
	 * @param bool   $is_regex    Whether regex search.
	 * @return string
	 */
	private function find_matches_in_content( $content, $search_term, $is_regex ) {
		// Unserialize if needed.
		if ( is_serialized( $content ) ) {
			$content = maybe_unserialize( $content );
		}

		// Convert arrays/objects to string.
		if ( is_array( $content ) || is_object( $content ) ) {
			$content = wp_json_encode( $content );
		}

		if ( ! is_string( $content ) ) {
			return '';
		}

		// Prepare snippet.
		$snippet = $this->extract_snippet( $content, $search_term, $is_regex );

		return $snippet;
	}

	/**
	 * Extract snippet around match
	 *
	 * @param string $content     Full content.
	 * @param string $search_term Search term.
	 * @param bool   $is_regex    Whether regex search.
	 * @return string
	 */
	private function extract_snippet( $content, $search_term, $is_regex ) {
		$case_sensitive = $this->options['case_sensitive'];
		$exact_match    = $this->options['exact_match'];

		$content = wp_strip_all_tags( $content );

		// First check if content actually contains the search term.
		$has_match = false;
		if ( $is_regex ) {
			$pattern = '/' . $search_term . '/' . ( $case_sensitive ? '' : 'i' );
			$has_match = preg_match( $pattern, $content );
		} else {
			if ( $case_sensitive ) {
				$has_match = ( false !== strpos( $content, $search_term ) );
			} else {
				$has_match = ( false !== stripos( $content, $search_term ) );
			}
		}

		// If no match found, return empty string.
		if ( ! $has_match ) {
			return '';
		}

		if ( strlen( $content ) > 300 ) {
			// Find position of match.
			$position = false;

			if ( $is_regex ) {
				$pattern = '/' . $search_term . '/' . ( $case_sensitive ? '' : 'i' );
				if ( preg_match( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
					$position = $matches[0][1];
				}
			} else {
				if ( $case_sensitive ) {
					$position = strpos( $content, $search_term );
				} else {
					$position = stripos( $content, $search_term );
				}
			}

			if ( false !== $position ) {
				$start = max( 0, $position - 100 );
				$length = min( 300, strlen( $content ) - $start );
				$snippet = substr( $content, $start, $length );

				if ( $start > 0 ) {
					$snippet = '...' . $snippet;
				}
				if ( $start + $length < strlen( $content ) ) {
					$snippet .= '...';
				}
			} else {
				$snippet = substr( $content, 0, 300 ) . '...';
			}
		} else {
			$snippet = $content;
		}

		return $snippet;
	}

	/**
	 * Get total results so far (helper for limiting)
	 *
	 * @return int
	 */
	private function get_total_results_so_far() {
		// This is a placeholder - in practice, we'd track this more carefully.
		return 0;
	}
}

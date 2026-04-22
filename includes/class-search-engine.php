<?php
/**
 * Search Engine Class
 *
 * Handles file and database searching
 *
 * @package WP_Source_Finder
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
	 * Constructor
	 */
	public function __construct() {
		$this->max_results = WPSF_RESULTS_PER_PAGE;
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
			'search_database'   => true,
		);

		$this->options = wp_parse_args( $options, $defaults );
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
			'total_theme'   => 0,
			'total_plugins' => 0,
		);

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

		return $results;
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
	 * Scan directory recursively
	 *
	 * @param string $directory Base directory.
	 * @param string $search_term Search term.
	 * @param array  $file_types  Allowed file types.
	 * @param string $source_type Source type (theme/plugin).
	 * @return array
	 */
	private function scan_directory( $directory, $search_term, $file_types, $source_type ) {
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

		// Use RecursiveDirectoryIterator for memory efficiency.
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);

			$chunk_counter = 0;

			foreach ( $iterator as $file ) {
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

		$results = array(
			'posts'      => array(),
			'postmeta'   => array(),
			'options'    => array(),
			'terms'      => array(),
			'termmeta'   => array(),
			'usermeta'   => array(),
			'total'      => 0,
			'limited'    => false,
		);

		if ( ! $this->options['search_database'] ) {
			return $results;
		}

		$case_sensitive = $this->options['case_sensitive'];
		$is_regex       = $this->options['regex_search'];
		$exact_match    = $this->options['exact_match'];

		// Determine LIKE operator.
		$like = $case_sensitive ? 'LIKE BINARY' : 'LIKE';
		$search_pattern = $exact_match ? $search_term : '%' . $wpdb->esc_like( $search_term ) . '%';

		// 1. Search posts.
		$results['posts'] = $this->search_posts_table( $search_term, $search_pattern, $like, $is_regex );
		$results['total'] += count( $results['posts'] );

		// 2. Search postmeta.
		if ( $results['total'] < $this->max_results ) {
			$results['postmeta'] = $this->search_postmeta_table( $search_term, $search_pattern, $like, $is_regex );
			$results['total'] += count( $results['postmeta'] );
		}

		// 3. Search options.
		if ( $results['total'] < $this->max_results ) {
			$results['options'] = $this->search_options_table( $search_term, $search_pattern, $like, $is_regex );
			$results['total'] += count( $results['options'] );
		}

		// 4. Search terms.
		if ( $results['total'] < $this->max_results ) {
			$results['terms'] = $this->search_terms_table( $search_term, $search_pattern, $like, $is_regex );
			$results['total'] += count( $results['terms'] );
		}

		// 5. Search termmeta.
		if ( $results['total'] < $this->max_results ) {
			$results['termmeta'] = $this->search_termmeta_table( $search_term, $search_pattern, $like, $is_regex );
			$results['total'] += count( $results['termmeta'] );
		}

		// 6. Search usermeta.
		if ( $results['total'] < $this->max_results ) {
			$results['usermeta'] = $this->search_usermeta_table( $search_term, $search_pattern, $like, $is_regex );
			$results['total'] += count( $results['usermeta'] );
		}

		if ( $results['total'] >= $this->max_results ) {
			$results['limited'] = true;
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
				$results[] = array(
					'table'       => 'posts',
					'id'          => $post->ID,
					'title'       => $post->post_title,
					'field'       => 'post_title',
					'post_type'   => $post->post_type,
					'post_status' => $post->post_status,
					'match'       => $this->find_matches_in_content( $post->post_title, $search_term, $is_regex ),
					'edit_link'   => get_edit_post_link( $post->ID, 'raw' ),
					'view_link'   => get_permalink( $post->ID ),
				);

				if ( count( $results ) >= $remaining ) {
					break;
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

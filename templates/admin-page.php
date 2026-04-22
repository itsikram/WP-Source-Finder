<?php
/**
 * Admin Page Template
 *
 * @package WP_Source_Finder
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap wpsf-wrap">
	<div class="wpsf-header">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<p><?php esc_html_e( 'Find the source of any text, HTML, CSS class, or ID within your WordPress installation.', 'wpsf' ); ?></p>
	</div>

	<div class="wpsf-search-section">
		<h2><?php esc_html_e( 'Search', 'wpsf' ); ?></h2>
		
		<div class="wpsf-search-box">
			<label for="wpsf-search-term">
				<?php esc_html_e( 'Enter text, HTML snippet, CSS class, or ID:', 'wpsf' ); ?>
			</label>
			<textarea 
				id="wpsf-search-term" 
				name="wpsf_search_term" 
				placeholder="<?php esc_attr_e( 'Paste the content you want to find... e.g., class=\"my-custom-class\" or <div class=\"example\">', 'wpsf' ); ?>"
			></textarea>
		</div>

		<div class="wpsf-search-options">
			<div class="wpsf-options-grid">
				<div class="wpsf-option-group">
					<h4><?php esc_html_e( 'Advanced Options', 'wpsf' ); ?></h4>
					<label>
						<input type="checkbox" id="wpsf-case-sensitive" name="wpsf_case_sensitive" value="1">
						<?php esc_html_e( 'Case sensitive search', 'wpsf' ); ?>
					</label>
					<label>
						<input type="checkbox" id="wpsf-regex" name="wpsf_regex" value="1">
						<?php esc_html_e( 'Regex search', 'wpsf' ); ?>
					</label>
					<label>
						<input type="checkbox" id="wpsf-exact-match" name="wpsf_exact_match" value="1">
						<?php esc_html_e( 'Exact match only', 'wpsf' ); ?>
					</label>
				</div>

				<div class="wpsf-option-group">
					<h4><?php esc_html_e( 'Search Scope', 'wpsf' ); ?></h4>
					<label>
						<input type="radio" name="wpsf_search_filter" value="all" checked>
						<?php esc_html_e( 'Files & Database', 'wpsf' ); ?>
					</label>
					<label>
						<input type="radio" name="wpsf_search_filter" value="files">
						<?php esc_html_e( 'Files only', 'wpsf' ); ?>
					</label>
					<label>
						<input type="radio" name="wpsf_search_filter" value="database">
						<?php esc_html_e( 'Database only', 'wpsf' ); ?>
					</label>
				</div>

				<div class="wpsf-option-group">
					<h4><?php esc_html_e( 'File Search', 'wpsf' ); ?></h4>
					<label>
						<input type="checkbox" id="wpsf-search-theme" name="wpsf_search_theme" value="1" checked>
						<?php esc_html_e( 'Search theme files', 'wpsf' ); ?>
					</label>
					<label>
						<input type="checkbox" id="wpsf-search-plugins" name="wpsf_search_plugins" value="1" checked>
						<?php esc_html_e( 'Search plugin files', 'wpsf' ); ?>
					</label>
				</div>

				<div class="wpsf-option-group">
					<h4><?php esc_html_e( 'Exclude Directories', 'wpsf' ); ?></h4>
					<label>
						<?php esc_html_e( 'Comma-separated folder names to skip:', 'wpsf' ); ?>
						<input type="text" id="wpsf-exclude-dirs" name="wpsf_exclude_dirs" placeholder="e.g., node_modules, vendor, dist">
					</label>
				</div>
			</div>
		</div>

		<div class="wpsf-search-actions">
			<button type="button" id="wpsf-search-btn" class="wpsf-button-primary button button-primary">
				<?php esc_html_e( 'Search', 'wpsf' ); ?>
			</button>
			<button type="button" id="wpsf-clear-btn" class="wpsf-button-secondary button">
				<?php esc_html_e( 'Clear', 'wpsf' ); ?>
			</button>
		</div>
	</div>

	<!-- Loading Indicator -->
	<div id="wpsf-loading" class="wpsf-loading">
		<div class="wpsf-spinner"></div>
		<p><?php esc_html_e( 'Searching... This may take a moment on large sites.', 'wpsf' ); ?></p>
	</div>

	<!-- Results Section -->
	<div id="wpsf-results-section" class="wpsf-results-section">
		<div class="wpsf-results-header">
			<h2><?php esc_html_e( 'Search Results', 'wpsf' ); ?></h2>
			<div class="wpsf-results-actions">
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'wpsf_export', '1' ), 'wpsf_export_nonce', 'wpsf_export_nonce' ) ); ?>" 
				   id="wpsf-export-btn" 
				   class="wpsf-button-secondary button">
					<?php esc_html_e( 'Export JSON', 'wpsf' ); ?>
				</a>
			</div>
		</div>

		<!-- Tabs -->
		<div class="wpsf-results-tabs">
			<button type="button" id="wpsf-tab-theme" class="wpsf-tab active" data-tab="theme">
				<?php esc_html_e( 'Theme Files', 'wpsf' ); ?>
				<span class="wpsf-tab-count zero">0</span>
			</button>
			<button type="button" id="wpsf-tab-plugins" class="wpsf-tab" data-tab="plugins">
				<?php esc_html_e( 'Plugin Files', 'wpsf' ); ?>
				<span class="wpsf-tab-count zero">0</span>
			</button>
			<button type="button" id="wpsf-tab-database" class="wpsf-tab" data-tab="database">
				<?php esc_html_e( 'Database', 'wpsf' ); ?>
				<span class="wpsf-tab-count zero">0</span>
			</button>
		</div>

		<!-- Tab Content -->
		<div id="wpsf-content-theme" class="wpsf-tab-content active">
			<div id="wpsf-theme-results">
				<div class="wpsf-no-results">
					<h3><?php esc_html_e( 'No theme file results yet. Start a search to find matches.', 'wpsf' ); ?></h3>
				</div>
			</div>
		</div>

		<div id="wpsf-content-plugins" class="wpsf-tab-content">
			<div id="wpsf-plugin-results">
				<div class="wpsf-no-results">
					<h3><?php esc_html_e( 'No plugin file results yet. Start a search to find matches.', 'wpsf' ); ?></h3>
				</div>
			</div>
		</div>

		<div id="wpsf-content-database" class="wpsf-tab-content">
			<div id="wpsf-database-results">
				<div class="wpsf-no-results">
					<h3><?php esc_html_e( 'No database results yet. Start a search to find matches.', 'wpsf' ); ?></h3>
				</div>
			</div>
		</div>
	</div>
</div>

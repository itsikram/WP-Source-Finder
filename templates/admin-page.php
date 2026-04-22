<?php
/**
 * Admin Page Template
 *
 * @package WP_Source_Finder
 * @license GPL-2.0-or-later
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
						<input type="checkbox" id="wpsf-search-all-files" name="wpsf_search_all_files" value="1">
						<?php esc_html_e( 'Search ALL files in WordPress root', 'wpsf' ); ?>
						<small style="color:#646970;display:block;"><?php esc_html_e( '(includes themes, plugins, core, uploads, and all other directories)', 'wpsf' ); ?></small>
					</label>
					<div id="wpsf-specific-search-options" style="margin-left:20px;margin-top:10px;">
						<label>
							<input type="checkbox" id="wpsf-search-theme" name="wpsf_search_theme" value="1" checked>
							<?php esc_html_e( 'Search theme files', 'wpsf' ); ?>
						</label>
						<label>
							<input type="checkbox" id="wpsf-search-plugins" name="wpsf_search_plugins" value="1" checked>
							<?php esc_html_e( 'Search plugin files', 'wpsf' ); ?>
						</label>
						<label>
							<input type="checkbox" id="wpsf-search-core" name="wpsf_search_core" value="1">
							<?php esc_html_e( 'Search WordPress core files', 'wpsf' ); ?>
							<small style="color:#646970;display:block;"><?php esc_html_e( '(wp-admin, wp-includes)', 'wpsf' ); ?></small>
						</label>
					</div>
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
			<button type="button" id="wpsf-view-history-btn" class="wpsf-button-secondary button">
				<?php esc_html_e( 'View History', 'wpsf' ); ?>
			</button>
		</div>

		<!-- Progress Bar -->
		<div id="wpsf-progress-container" class="wpsf-progress-container">
			<div class="wpsf-progress-bar">
				<div id="wpsf-progress-bar" class="wpsf-progress-fill"></div>
			</div>
			<div id="wpsf-progress-text" class="wpsf-progress-text">0% - scanning</div>
			<div id="wpsf-progress-current" class="wpsf-progress-text" style="font-size:11px;color:#999;"></div>
		</div>
	</div>

	<!-- Loading Indicator -->
	<div id="wpsf-loading" class="wpsf-loading">
		<div class="wpsf-spinner"></div>
		<p><?php esc_html_e( 'Searching... This may take a moment on large sites.', 'wpsf' ); ?></p>
		<p style="font-size:12px;color:#646970;"><?php esc_html_e( 'Results are being saved automatically.', 'wpsf' ); ?></p>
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
			<button type="button" id="wpsf-tab-core" class="wpsf-tab" data-tab="core">
				<?php esc_html_e( 'Core Files', 'wpsf' ); ?>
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

		<div id="wpsf-content-core" class="wpsf-tab-content">
			<div id="wpsf-core-results">
				<div class="wpsf-no-results">
					<h3><?php esc_html_e( 'No core file results yet. Start a search to find matches.', 'wpsf' ); ?></h3>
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

	<!-- Search History Modal -->
	<div id="wpsf-history-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:100000;">
		<div style="background:#fff;max-width:900px;margin:50px auto;padding:20px;border-radius:4px;max-height:80vh;overflow:auto;position:relative;">
			<h2><?php esc_html_e( 'Search History', 'wpsf' ); ?></h2>
			<button type="button" id="wpsf-close-history" style="position:absolute;top:20px;right:20px;background:none;border:none;font-size:20px;cursor:pointer;">&times;</button>
			<p style="color:#646970;"><?php esc_html_e( 'Your recent searches are automatically saved. Click "Load" to restore results.', 'wpsf' ); ?></p>
			<div id="wpsf-history-list" style="margin:20px 0;">
				<p><?php esc_html_e( 'Loading...', 'wpsf' ); ?></p>
			</div>
			<div class="wpsf-history-actions">
				<button type="button" id="wpsf-clear-history-btn" class="button" style="color:#d63638;">
					<?php esc_html_e( 'Clear All History', 'wpsf' ); ?>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
// Close history modal when clicking close button or outside
document.addEventListener('DOMContentLoaded', function() {
	var modal = document.getElementById('wpsf-history-modal');
	var closeBtn = document.getElementById('wpsf-close-history');

	if (closeBtn) {
		closeBtn.addEventListener('click', function() {
			modal.style.display = 'none';
		});
	}

	if (modal) {
		modal.addEventListener('click', function(e) {
			if (e.target === modal) {
				modal.style.display = 'none';
			}
		});
	}
});
</script>

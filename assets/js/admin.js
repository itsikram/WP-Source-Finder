/**
 * WP Source Finder - Admin JavaScript
 */
(function($) {
    'use strict';

    // Namespace
    var WPSF = {
        isSearching: false,
        searchResults: {},
        currentSearchId: null,
        progressInterval: null,
        searchHistory: []
    };

    /**
     * Initialize
     */
    $(document).ready(function() {
        WPSF.init();
    });

    /**
     * Initialize functionality
     */
    WPSF.init = function() {
        this.bindEvents();
        this.initTabs();
        this.initCollapsible();
    };

    /**
     * Bind events
     */
    WPSF.bindEvents = function() {
        // Search button click
        $('#wpsf-search-btn').on('click', this.handleSearch.bind(this));

        // Enter key in search box
        $('#wpsf-search-term').on('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                $('#wpsf-search-btn').trigger('click');
            }
        });

        // Clear results button
        $('#wpsf-clear-btn').on('click', this.clearResults.bind(this));

        // Export button
        $('#wpsf-export-btn').on('click', this.handleExport.bind(this));

        // Tab clicks
        $('.wpsf-tab').on('click', this.handleTabClick.bind(this));

        // Copy buttons (delegated)
        $(document).on('click', '.wpsf-copy-btn', this.handleCopy.bind(this));

        // Filter checkboxes
        $('input[name="wpsf_search_filter"]').on('change', this.handleFilterChange.bind(this));

        // Search all files toggle
        $('#wpsf-search-all-files').on('change', this.handleAllFilesToggle.bind(this));

        // Collapsible headers
        $(document).on('click', '.wpsf-collapsible-header', this.toggleCollapsible.bind(this));

        // History button
        $('#wpsf-view-history-btn').on('click', this.showSearchHistory.bind(this));

        // Clear history button
        $('#wpsf-clear-history-btn').on('click', this.clearSearchHistory.bind(this));

        // Load saved search (delegated)
        $(document).on('click', '.wpsf-load-search', this.loadSavedSearch.bind(this));
    };

    /**
     * Handle search
     */
    WPSF.handleSearch = function(e) {
        if (e) {
            e.preventDefault();
        }

        var searchTerm = $('#wpsf-search-term').val().trim();

        if (!searchTerm) {
            alert(wpsf_admin.strings.no_results);
            return;
        }

        if (this.isSearching) {
            return;
        }

        this.isSearching = true;
        this.currentSearchId = null;

        // Reset and show loading
        this.resetResults();
        this.showLoading(true);
        this.showProgress(true);
        this.setSearchButtonState(false);

        // Get search options
        var options = this.getSearchOptions();

        // Perform searches
        var searchPromises = [];

        if (options.search_files !== 'false') {
            searchPromises.push(this.searchFiles(searchTerm, options));
        }

        if (options.search_database !== 'false') {
            searchPromises.push(this.searchDatabase(searchTerm, options));
        }

        // Wait for all searches to complete
        $.when.apply($, searchPromises).always(function() {
            WPSF.isSearching = false;
            WPSF.showLoading(false);
            WPSF.setSearchButtonState(true);
            WPSF.showResults();
            // Progress bar stays visible during polling, will be hidden by stopProgressPolling
        });
    };

    /**
     * Start progress polling
     */
    WPSF.startProgressPolling = function() {
        this.stopProgressPolling();
        this.progressInterval = setInterval(this.checkProgress.bind(this), 500);
        this.resultsInterval = setInterval(this.checkIncrementalResults.bind(this), 1000);
    };

    /**
     * Stop progress polling
     */
    WPSF.stopProgressPolling = function() {
        if (this.progressInterval) {
            clearInterval(this.progressInterval);
            this.progressInterval = null;
        }
        if (this.resultsInterval) {
            clearInterval(this.resultsInterval);
            this.resultsInterval = null;
        }
        this.showProgress(false);
    };

    /**
     * Check search progress
     */
    WPSF.checkProgress = function() {
        if (!this.currentSearchId) {
            console.log('WPSF: checkProgress - no search ID');
            return;
        }

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_get_progress',
                nonce: wpsf_admin.nonce,
                search_id: this.currentSearchId
            },
            success: function(response) {
                if (response.success) {
                    WPSF.updateProgressUI(response.data);
                }
            }
        });
    };

    /**
     * Update progress UI
     */
    WPSF.updateProgressUI = function(progress) {
        var percentage = progress.percentage || 0;
        var status = progress.status || 'scanning';
        var currentFile = progress.current_file || '';

        console.log('WPSF: updateProgressUI - pct=' + percentage + ', status=' + status);

        $('#wpsf-progress-bar').css('width', percentage + '%');
        $('#wpsf-progress-text').text(percentage + '% - ' + status);
        $('#wpsf-progress-current').text(currentFile);

        // Ensure progress bar is visible while scanning
        if (status !== 'complete') {
            WPSF.showProgress(true);
        }

        // If status is complete, stop polling and show results
        if (status === 'complete') {
            this.stopProgressPolling();
            this.showResults();
        }
    };

    /**
     * Check for incremental results during scanning
     */
    WPSF.checkIncrementalResults = function() {
        if (!this.currentSearchId) {
            return;
        }

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_get_results',
                nonce: wpsf_admin.nonce,
                search_id: this.currentSearchId
            },
            success: function(response) {
                if (response.success) {
                    WPSF.updateIncrementalResults(response.data);
                }
            }
        });
    };

    /**
     * Update results with incremental data
     */
    WPSF.updateIncrementalResults = function(data) {
        console.log('WPSF: updateIncrementalResults called', data);

        // Merge new results with existing
        var hasNew = false;

        if (data.theme_files && data.theme_files.length > 0) {
            console.log('WPSF: Found ' + data.theme_files.length + ' new theme files');
            this.searchResults.files.theme_files = this.searchResults.files.theme_files.concat(data.theme_files);
            hasNew = true;
        }
        if (data.plugin_files && data.plugin_files.length > 0) {
            console.log('WPSF: Found ' + data.plugin_files.length + ' new plugin files');
            this.searchResults.files.plugin_files = this.searchResults.files.plugin_files.concat(data.plugin_files);
            hasNew = true;
        }
        if (data.core_files && data.core_files.length > 0) {
            console.log('WPSF: Found ' + data.core_files.length + ' new core files');
            this.searchResults.files.core_files = this.searchResults.files.core_files.concat(data.core_files);
            hasNew = true;
        }
        if (data.all_files && data.all_files.length > 0) {
            console.log('WPSF: Found ' + data.all_files.length + ' new all files');
            if (!this.searchResults.files.all_files) {
                this.searchResults.files.all_files = [];
            }
            this.searchResults.files.all_files = this.searchResults.files.all_files.concat(data.all_files);
            hasNew = true;
        }

        // If we have new results, update the display
        if (hasNew) {
            console.log('WPSF: Calling showResults()');
            this.showResults();
        }
    };

    /**
     * Show/hide progress bar
     */
    WPSF.showProgress = function(show) {
        if (show) {
            $('#wpsf-progress-container').addClass('active');
        } else {
            $('#wpsf-progress-container').removeClass('active');
        }
    };

    /**
     * Get search options from form
     */
    WPSF.getSearchOptions = function() {
        var options = {};

        // Checkboxes
        options.case_sensitive = $('#wpsf-case-sensitive').is(':checked') ? 'true' : 'false';
        options.regex_search = $('#wpsf-regex').is(':checked') ? 'true' : 'false';
        options.exact_match = $('#wpsf-exact-match').is(':checked') ? 'true' : 'false';

        // Search scope
        var filter = $('input[name="wpsf_search_filter"]:checked').val();
        options.search_files = (filter === 'all' || filter === 'files') ? 'true' : 'false';
        options.search_database = (filter === 'all' || filter === 'database') ? 'true' : 'false';

        // Theme, plugin, and core search
        options.search_all_files = $('#wpsf-search-all-files').is(':checked') ? 'true' : 'false';
        options.search_theme = $('#wpsf-search-theme').is(':checked') ? 'true' : 'false';
        options.search_plugins = $('#wpsf-search-plugins').is(':checked') ? 'true' : 'false';
        options.search_core = $('#wpsf-search-core').is(':checked') ? 'true' : 'false';

        // Exclude directories
        options.exclude_dirs = $('#wpsf-exclude-dirs').val();

        return options;
    };

    /**
     * Search files
     */
    WPSF.searchFiles = function(searchTerm, options) {
        var deferred = $.Deferred();

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_search_files',
                nonce: wpsf_admin.nonce,
                search_term: searchTerm,
                options: options
            },
            success: function(response) {
                if (response.success) {
                    WPSF.searchResults.files = response.data.results;
                    WPSF.currentSearchId = response.data.search_id;
                    WPSF.startProgressPolling();
                } else {
                    WPSF.searchResults.files = {
                        theme_files: [],
                        plugin_files: [],
                        core_files: [],
                        total_theme: 0,
                        total_plugins: 0,
                        total_core: 0,
                        error: response.data ? response.data.message : wpsf_admin.strings.error
                    };
                }
                deferred.resolve();
            },
            error: function() {
                WPSF.searchResults.files = {
                    theme_files: [],
                    plugin_files: [],
                    core_files: [],
                    total_theme: 0,
                    total_plugins: 0,
                    total_core: 0,
                    error: wpsf_admin.strings.error
                };
                deferred.resolve();
            }
        });

        return deferred.promise();
    };

    /**
     * Search database
     */
    WPSF.searchDatabase = function(searchTerm, options) {
        var deferred = $.Deferred();

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_search_database',
                nonce: wpsf_admin.nonce,
                search_term: searchTerm,
                options: options
            },
            success: function(response) {
                if (response.success) {
                    WPSF.searchResults.database = response.data.results;
                    if (!WPSF.currentSearchId) {
                        WPSF.currentSearchId = response.data.search_id;
                        WPSF.startProgressPolling();
                    }
                } else {
                    WPSF.searchResults.database = {
                        posts: [],
                        postmeta: [],
                        options: [],
                        terms: [],
                        termmeta: [],
                        usermeta: [],
                        total: 0,
                        error: response.data ? response.data.message : wpsf_admin.strings.error
                    };
                }
                deferred.resolve();
            },
            error: function() {
                WPSF.searchResults.database = {
                    posts: [],
                    postmeta: [],
                    options: [],
                    terms: [],
                    termmeta: [],
                    usermeta: [],
                    total: 0,
                    error: wpsf_admin.strings.error
                };
                deferred.resolve();
            }
        });

        return deferred.promise();
    };

    /**
     * Show search history modal/section
     */
    WPSF.showSearchHistory = function(e) {
        if (e) {
            e.preventDefault();
        }

        var $modal = $('#wpsf-history-modal');

        if ($modal.length === 0) {
            return;
        }

        // Load history
        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_get_search_history',
                nonce: wpsf_admin.nonce
            },
            success: function(response) {
                if (response.success) {
                    WPSF.searchHistory = response.data;
                    WPSF.renderSearchHistory();
                    $modal.show();
                }
            }
        });
    };

    /**
     * Render search history
     */
    WPSF.renderSearchHistory = function() {
        var $list = $('#wpsf-history-list');

        if (this.searchHistory.length === 0) {
            $list.html('<p>No search history found.</p>');
            return;
        }

        var html = '<table class="widefat"><thead><tr>' +
            '<th>Date</th>' +
            '<th>Search Term</th>' +
            '<th>Type</th>' +
            '<th>Results</th>' +
            '<th>Actions</th>' +
            '</tr></thead><tbody>';

        for (var i = 0; i < this.searchHistory.length; i++) {
            var item = this.searchHistory[i];
            var results = item.results || {};
            var totalResults = 0;

            if (typeof results === 'object') {
                totalResults = (results.theme_files || []).length +
                               (results.plugin_files || []).length +
                               (results.core_files || []).length +
                               (results.total || 0);
            }

            html += '<tr>';
            html += '<td>' + item.created_at + '</td>';
            html += '<td>' + this.escapeHtml(item.search_term.substring(0, 50)) + (item.search_term.length > 50 ? '...' : '') + '</td>';
            html += '<td>' + item.search_type + '</td>';
            html += '<td>' + totalResults + '</td>';
            html += '<td><button class="button wpsf-load-search" data-id="' + item.search_id + '">Load</button></td>';
            html += '</tr>';
        }

        html += '</tbody></table>';
        $list.html(html);
    };

    /**
     * Load saved search
     */
    WPSF.loadSavedSearch = function(e) {
        var searchId = $(e.currentTarget).data('id');

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_load_saved_search',
                nonce: wpsf_admin.nonce,
                search_id: searchId
            },
            success: function(response) {
                if (response.success) {
                    var data = response.data;

                    // Set search term
                    $('#wpsf-search-term').val(data.search_term);

                    // Load results
                    if (data.search_type === 'files' || data.search_type === 'all') {
                        WPSF.searchResults.files = data.results;
                    }
                    if (data.search_type === 'database' || data.search_type === 'all') {
                        WPSF.searchResults.database = data.results;
                    }

                    // Show results
                    WPSF.showResults();

                    // Close modal
                    $('#wpsf-history-modal').hide();
                }
            }
        });
    };

    /**
     * Clear search history
     */
    WPSF.clearSearchHistory = function(e) {
        if (e) {
            e.preventDefault();
        }

        if (!confirm('Are you sure you want to clear all search history?')) {
            return;
        }

        $.ajax({
            url: wpsf_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'wpsf_clear_history',
                nonce: wpsf_admin.nonce
            },
            success: function(response) {
                if (response.success) {
                    WPSF.searchHistory = [];
                    WPSF.renderSearchHistory();
                }
            }
        });
    };

    /**
     * Show/hide loading indicator
     */
    WPSF.showLoading = function(show) {
        if (show) {
            $('#wpsf-loading').addClass('active');
            $('#wpsf-results-section').removeClass('active');
        } else {
            $('#wpsf-loading').removeClass('active');
        }
    };

    /**
     * Set search button state
     */
    WPSF.setSearchButtonState = function(enabled) {
        var $btn = $('#wpsf-search-btn');
        if (enabled) {
            $btn.prop('disabled', false).text('Search');
        } else {
            $btn.prop('disabled', true).text(wpsf_admin.strings.searching);
        }
    };

    /**
     * Show results
     */
    WPSF.showResults = function() {
        console.log('WPSF: showResults() called');

        this.updateTabCounts();

        // If all_files search was performed, show in theme tab
        var hasAllFiles = this.searchResults.files && this.searchResults.files.all_files && this.searchResults.files.all_files.length > 0;
        if (hasAllFiles) {
            console.log('WPSF: Rendering all files results');
            this.renderAllFilesResults();
        } else {
            console.log('WPSF: Rendering theme and plugin results');
            this.renderThemeResults();
            this.renderPluginResults();
        }
        this.renderDatabaseResults();

        $('#wpsf-results-section').addClass('active');

        // Show first tab with results
        this.activateFirstNonEmptyTab();

        // Ensure progress bar stays visible during scanning
        if (this.isSearching) {
            this.showProgress(true);
        }
    };

    /**
     * Activate first non-empty tab including core
     */
    WPSF.activateFirstNonEmptyTab = function() {
        var fileResults = this.searchResults.files || {};
        var dbResults = this.searchResults.database || {};

        var themeCount = (fileResults.theme_files || []).length;
        var pluginCount = (fileResults.plugin_files || []).length;
        var coreCount = (fileResults.core_files || []).length;
        var dbCount = (dbResults.total || 0);

        if (themeCount > 0) {
            this.activateTab('theme');
        } else if (pluginCount > 0) {
            this.activateTab('plugins');
        } else if (coreCount > 0) {
            this.activateTab('core');
        } else if (dbCount > 0) {
            this.activateTab('database');
        } else {
            this.activateTab('theme');
        }
    };

    /**
     * Update tab counts
     */
    WPSF.updateTabCounts = function() {
        var fileResults = this.searchResults.files || {};
        var dbResults = this.searchResults.database || {};

        var themeCount = (fileResults.theme_files || []).length;
        var pluginCount = (fileResults.plugin_files || []).length;
        var coreCount = (fileResults.core_files || []).length;
        var dbCount = (dbResults.total || 0);

        // Update counts
        $('#wpsf-tab-theme .wpsf-tab-count').text(themeCount).toggleClass('zero', themeCount === 0);
        $('#wpsf-tab-plugins .wpsf-tab-count').text(pluginCount).toggleClass('zero', pluginCount === 0);
        $('#wpsf-tab-core .wpsf-tab-count').text(coreCount).toggleClass('zero', coreCount === 0);
        $('#wpsf-tab-database .wpsf-tab-count').text(dbCount).toggleClass('zero', dbCount === 0);
    };

    /**
     * Render theme file results
     */
    WPSF.renderThemeResults = function() {
        var files = (this.searchResults.files && this.searchResults.files.theme_files) || [];
        var html = this.renderFileResults(files, 'theme');
        $('#wpsf-theme-results').html(html);
    };

    /**
     * Render plugin file results
     */
    WPSF.renderPluginResults = function() {
        var files = (this.searchResults.files && this.searchResults.files.plugin_files) || [];
        var html = this.renderFileResults(files, 'plugin');
        $('#wpsf-plugin-results').html(html);
    };

    /**
     * Render core file results
     */
    WPSF.renderCoreResults = function() {
        var files = (this.searchResults.files && this.searchResults.files.core_files) || [];
        var html = this.renderFileResults(files, 'core');
        $('#wpsf-core-results').html(html);
    };

    /**
     * Render all files results (A-Z complete search)
     */
    WPSF.renderAllFilesResults = function() {
        var files = (this.searchResults.files && this.searchResults.files.all_files) || [];
        var html = this.renderFileResults(files, 'all');
        // Display in theme tab since we're showing all files
        $('#wpsf-theme-results').html(html);
        // Clear other tabs
        $('#wpsf-plugin-results').html('<div class="wpsf-no-results"><h3>' + wpsf_admin.strings.no_results + '</h3></div>');
    };

    /**
     * Render file results HTML
     */
    WPSF.renderFileResults = function(files, type) {
        if (!files || files.length === 0) {
            return '<div class="wpsf-no-results"><h3>' + wpsf_admin.strings.no_results + '</h3></div>';
        }

        var searchTerm = $('#wpsf-search-term').val().trim();
        var isRegex = $('#wpsf-regex').is(':checked');

        // Determine header based on type
        var headerLabel = 'Plugin';
        if (type === 'theme') {
            headerLabel = 'Theme';
        } else if (type === 'core') {
            headerLabel = 'Core';
        } else if (type === 'all') {
            headerLabel = 'File Location';
        }

        var html = '<table class="wpsf-results-table"><thead><tr>' +
            '<th>' + headerLabel + '</th>' +
            '<th>Matches</th>' +
            '<th>Action</th>' +
            '</tr></thead><tbody>';

        for (var i = 0; i < files.length; i++) {
            var file = files[i];
            var sourceName = file.source_name || 'Unknown';
            var path = file.path || file.full_path || '';

            // For all_files type, show the relative path
            if (type === 'all' && file.full_path) {
                // Extract directory from full path for display
                var parts = file.full_path.split('/');
                if (parts.length > 2) {
                    sourceName = parts.slice(-2, -1)[0] || parts[parts.length - 1];
                } else {
                    sourceName = file.full_path.substring(file.full_path.lastIndexOf('/') + 1);
                }
            }

            html += '<tr>';
            html += '<td><span class="wpsf-source-badge ' + type + '">' + this.escapeHtml(sourceName) + '</span></td>';

            // Matches
            html += '<td>';
            if (file.matches && file.matches.length > 0) {
                html += '<div class="wpsf-file-matches">';
                var showMatches = file.matches.slice(0, 3);
                for (var j = 0; j < showMatches.length; j++) {
                    var match = showMatches[j];
                    var snippet = this.highlightMatch(match.content, searchTerm, isRegex);
                    html += '<div class="wpsf-file-match">';
                    html += '<span class="wpsf-line-num">Line ' + match.line + ':</span>';
                    html += '<span class="wpsf-snippet">' + snippet + '</span>';
                    html += '</div>';
                }
                if (file.matches.length > 3) {
                    html += '<div class="wpsf-file-match" style="font-style:italic;color:#646970;">+' + (file.matches.length - 3) + ' more matches</div>';
                }
                html += '</div>';
            }
            html += '</td>';

            // Action
            html += '<td>';
            html += '<button class="wpsf-copy-btn button button-small" data-path="' + this.escapeHtml(path) + '">Copy Path</button>';
            if (file.full_path) {
                html += '<br><small style="color:#646970;">' + this.escapeHtml(file.full_path) + '</small>';
            }
            html += '</td>';
            html += '</tr>';
        }

        html += '</tbody></table>';

        // Add limit notice if applicable
        if ((this.searchResults.files && this.searchResults.files.limited) || files.length >= 50) {
            html = '<div class="wpsf-limit-notice"><p>Results limited to 50 files. Try using more specific search terms or regex pattern.</p></div>' + html;
        }

        return html;
    };

    /**
     * Render database results
     */
    WPSF.renderDatabaseResults = function() {
        var db = this.searchResults.database || {};
        var searchTerm = $('#wpsf-search-term').val().trim();
        var isRegex = $('#wpsf-regex').is(':checked');
        var $container = $('#wpsf-database-results');

        var allTables = db.all_tables || {};
        var totalResults = db.total || 0;

        if (totalResults === 0) {
            $container.html('<div class="wpsf-no-results"><h3>' + wpsf_admin.strings.no_results + '</h3></div>');
            return;
        }

        var html = '';

        // Limit notice
        if (db.limited) {
            html = '<div class="wpsf-limit-notice"><p>Results limited. Try using more specific search terms.</p></div>';
        }

        // Render each table
        for (var tableName in allTables) {
            if (allTables.hasOwnProperty(tableName)) {
                var tableResults = allTables[tableName];
                html += this.renderDbTableSection(tableName, tableResults, searchTerm, isRegex);
            }
        }

        $container.html(html);
        this.initCollapsible();
    };

    /**
     * Render database table section
     */
    WPSF.renderDbTableSection = function(tableName, items, searchTerm, isRegex) {
        var html = '<div class="wpsf-collapsible open">';
        html += '<div class="wpsf-collapsible-header">';
        html += '<h3>Table: ' + tableName + ' <span class="wpsf-tab-count">' + items.length + '</span></h3>';
        html += '<span class="wpsf-toggle-icon dashicons dashicons-arrow-down-alt2"></span>';
        html += '</div>';
        html += '<div class="wpsf-collapsible-content">';

        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            html += this.renderDbTableItem(item, tableName, searchTerm, isRegex);
        }

        html += '</div></div>';
        return html;
    };

    /**
     * Render single database table item
     */
    WPSF.renderDbTableItem = function(item, tableName, searchTerm, isRegex) {
        var html = '<div class="wpsf-db-result">';

        // Header
        html += '<div class="wpsf-db-result-header">';
        html += '<span class="wpsf-db-result-title">Row from ' + this.escapeHtml(tableName) + '</span>';
        html += '</div>';

        // Show all columns that matched
        if (item.matches && typeof item.matches === 'object') {
            html += '<div class="wpsf-db-result-snippet">';
            for (var column in item.matches) {
                if (item.matches.hasOwnProperty(column)) {
                    html += '<div style="margin-bottom:10px;">';
                    html += '<strong>Column: ' + this.escapeHtml(column) + '</strong><br>';
                    html += '<code style="background:#f0f0f1;padding:5px;display:block;word-break:break-all;">';
                    html += this.escapeHtml(item.matches[column]);
                    html += '</code>';
                    html += '</div>';
                }
            }
            html += '</div>';
        }

        html += '</div>';
        return html;
    };

    // Keep old methods for backward compatibility with saved searches
    /**
     * Render database section (legacy format)
     */
    WPSF.renderDbSection = function(title, items, type, searchTerm, isRegex) {
        var html = '<div class="wpsf-collapsible open">';
        html += '<div class="wpsf-collapsible-header">';
        html += '<h3>' + title + ' <span class="wpsf-tab-count">' + items.length + '</span></h3>';
        html += '<span class="wpsf-toggle-icon dashicons dashicons-arrow-down-alt2"></span>';
        html += '</div>';
        html += '<div class="wpsf-collapsible-content">';

        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            html += this.renderDbItem(item, type, searchTerm, isRegex);
        }

        html += '</div></div>';
        return html;
    };

    /**
     * Render single database item (legacy format)
     */
    WPSF.renderDbItem = function(item, type, searchTerm, isRegex) {
        var html = '<div class="wpsf-db-result">';

        // Header
        html += '<div class="wpsf-db-result-header">';

        var title = '';
        if (type === 'post') {
            title = item.title || 'Post #' + item.id;
        } else if (type === 'postmeta') {
            title = 'Post: ' + (item.post_title || '#' + item.post_id);
        } else if (type === 'options') {
            title = item.option_name;
        } else if (type === 'terms') {
            title = item.name;
        } else if (type === 'termmeta') {
            title = 'Term: ' + (item.term_name || '#' + item.term_id);
        } else if (type === 'usermeta') {
            title = 'User: ' + (item.user_login || '#' + item.user_id);
        }

        html += '<span class="wpsf-db-result-title">' + this.escapeHtml(title) + '</span>';

        // Meta
        html += '<div class="wpsf-db-result-meta">';
        html += '<span class="wpsf-table-name">' + item.table + '</span>';
        html += '<span class="wpsf-field-name">' + (item.field || item.meta_key || '') + '</span>';
        if (item.post_type) {
            html += '<span>Type: ' + item.post_type + '</span>';
        }
        if (item.taxonomy) {
            html += '<span>Taxonomy: ' + item.taxonomy + '</span>';
        }
        html += '</div>';

        html += '</div>';

        // Snippet
        if (item.match) {
            var snippet = this.highlightMatch(item.match, searchTerm, isRegex);
            html += '<div class="wpsf-db-result-snippet">' + snippet + '</div>';
        }

        // Actions
        html += '<div class="wpsf-db-result-actions">';
        if (item.edit_link) {
            html += '<a href="' + item.edit_link + '" target="_blank" class="button button-small">Edit</a>';
        }
        if (item.view_link) {
            html += '<a href="' + item.view_link + '" target="_blank" class="button button-small">View</a>';
        }
        html += '<button class="wpsf-copy-btn button button-small" data-text="' + this.escapeHtml(item.match || '') + '">Copy Match</button>';
        html += '</div>';

        html += '</div>';
        return html;
    };

    /**
     * Highlight match in text
     */
    WPSF.highlightMatch = function(text, searchTerm, isRegex) {
        if (!text || !searchTerm) {
            return this.escapeHtml(text);
        }

        var escapedText = this.escapeHtml(text);

        if (isRegex) {
            try {
                var pattern = new RegExp('(' + searchTerm + ')', 'gi');
                return escapedText.replace(pattern, '<span class="wpsf-highlight">$1</span>');
            } catch (e) {
                return escapedText;
            }
        } else {
            var pattern = new RegExp('(' + this.escapeRegex(searchTerm) + ')', 'gi');
            return escapedText.replace(pattern, '<span class="wpsf-highlight">$1</span>');
        }
    };

    /**
     * Escape regex special characters
     */
    WPSF.escapeRegex = function(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    };

    /**
     * Escape HTML
     */
    WPSF.escapeHtml = function(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    };

    /**
     * Handle tab click
     */
    WPSF.handleTabClick = function(e) {
        var tabId = $(e.currentTarget).data('tab');
        this.activateTab(tabId);
    };

    /**
     * Activate tab
     */
    WPSF.activateTab = function(tabId) {
        $('.wpsf-tab').removeClass('active');
        $('.wpsf-tab-content').removeClass('active');

        $('#wpsf-tab-' + tabId).addClass('active');
        $('#wpsf-content-' + tabId).addClass('active');
    };

    /**
     * Activate first non-empty tab
     */
    WPSF.activateFirstNonEmptyTab = function() {
        var fileResults = this.searchResults.files || {};
        var dbResults = this.searchResults.database || {};

        var themeCount = (fileResults.theme_files || []).length;
        var pluginCount = (fileResults.plugin_files || []).length;
        var dbCount = (dbResults.total || 0);

        if (themeCount > 0) {
            this.activateTab('theme');
        } else if (pluginCount > 0) {
            this.activateTab('plugins');
        } else if (dbCount > 0) {
            this.activateTab('database');
        } else {
            this.activateTab('theme');
        }
    };

    /**
     * Initialize tabs
     */
    WPSF.initTabs = function() {
        // Default to theme tab
        this.activateTab('theme');
    };

    /**
     * Activate tab
     */
    WPSF.activateTab = function(tabId) {
        $('.wpsf-tab').removeClass('active');
        $('.wpsf-tab-content').removeClass('active');

        $('#wpsf-tab-' + tabId).addClass('active');
        $('#wpsf-content-' + tabId).addClass('active');
    };

    /**
     * Handle filter change
     */
    WPSF.handleFilterChange = function() {
        var filter = $('input[name="wpsf_search_filter"]:checked').val();

        if (filter === 'files') {
            $('#wpsf-search-theme, #wpsf-search-plugins').closest('label').show();
        } else if (filter === 'database') {
            $('#wpsf-search-theme, #wpsf-search-plugins').closest('label').hide();
        } else {
            $('#wpsf-search-theme, #wpsf-search-plugins').closest('label').show();
        }
    };

    /**
     * Handle all files toggle
     */
    WPSF.handleAllFilesToggle = function() {
        var isChecked = $('#wpsf-search-all-files').is(':checked');
        if (isChecked) {
            $('#wpsf-specific-search-options').slideUp();
        } else {
            $('#wpsf-specific-search-options').slideDown();
        }
    };

    /**
     * Clear results
     */
    WPSF.clearResults = function() {
        this.searchResults = {};
        $('#wpsf-results-section').removeClass('active');
        $('#wpsf-theme-results, #wpsf-plugin-results, #wpsf-database-results').empty();
        $('#wpsf-search-term').val('').focus();
        $('.wpsf-tab-count').text('0').addClass('zero');
    };

    /**
     * Reset results
     */
    WPSF.resetResults = function() {
        this.searchResults = {};
        $('#wpsf-theme-results, #wpsf-plugin-results, #wpsf-database-results').empty();
    };

    /**
     * Handle copy
     */
    WPSF.handleCopy = function(e) {
        var $btn = $(e.currentTarget);
        var text = $btn.data('path') || $btn.data('text') || '';

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function() {
                WPSF.showCopySuccess($btn);
            }, function() {
                WPSF.fallbackCopy(text, $btn);
            });
        } else {
            this.fallbackCopy(text, $btn);
        }
    };

    /**
     * Fallback copy method
     */
    WPSF.fallbackCopy = function(text, $btn) {
        var textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.style.top = '0';
        textArea.style.left = '0';
        textArea.style.position = 'fixed';
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();

        try {
            document.execCommand('copy');
            this.showCopySuccess($btn);
        } catch (err) {
            alert(wpsf_admin.strings.copy_error);
        }

        document.body.removeChild(textArea);
    };

    /**
     * Show copy success
     */
    WPSF.showCopySuccess = function($btn) {
        var originalText = $btn.text();
        $btn.text(wpsf_admin.strings.copy_success).addClass('copied');

        setTimeout(function() {
            $btn.text(originalText).removeClass('copied');
        }, 2000);
    };

    /**
     * Toggle collapsible
     */
    WPSF.toggleCollapsible = function(e) {
        var $header = $(e.currentTarget);
        var $collapsible = $header.closest('.wpsf-collapsible');
        $collapsible.toggleClass('open');
    };

    /**
     * Initialize collapsible sections
     */
    WPSF.initCollapsible = function() {
        // Default state is handled by CSS
    };

    /**
     * Handle export
     */
    WPSF.handleExport = function(e) {
        if (e) {
            e.preventDefault();
        }

        var totalResults = 0;
        if (this.searchResults.files) {
            totalResults += (this.searchResults.files.theme_files || []).length;
            totalResults += (this.searchResults.files.plugin_files || []).length;
        }
        if (this.searchResults.database) {
            totalResults += (this.searchResults.database.total || 0);
        }

        if (totalResults === 0) {
            alert('No results to export.');
            return;
        }

        // Trigger export via form submission or direct link
        window.location.href = $(e.currentTarget).attr('href');
    };

})(jQuery);

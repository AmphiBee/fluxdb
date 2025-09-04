<?php

/**
 * Plugin Name:       FluxDB (Database)
 * Description:       An advanced database interface for WordPress that supports replication, fail-over, load balancing, and partitioning.
 * Author:            Triple J Software, Inc.
 * License:           GPL v2 or later
 * Plugin URI:        https://github.com/stuttter/fluxdb
 * Author URI:        https://github.com/stuttter/fluxdb/graphs/contributors
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fluxdb
 * Requires PHP:      7.4
 * Requires at least: 5.0
 * Version:           5.2.0
 */

/**
 * FluxDB database replacement file
 *
 * This file should be copied to WP_CONTENT_DIR/db.php
 *
 * See README.md for documentation.
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

// Custom directory name
$ldb_dirname = defined( 'LDB_DIRNAME' ) ? LDB_DIRNAME : 'fluxdb';

// Supported plugin directories
$wp_plugin_dir   = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins';
$wpmu_plugin_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
$wpdb_plugin_dir = defined( 'WPDB_PLUGIN_DIR' ) ? WPDB_PLUGIN_DIR : WP_CONTENT_DIR . '/db-plugins';

// Check /plugins/
if ( file_exists( "{$wp_plugin_dir}/{$ldb_dirname}/fluxdb.php" ) ) {
	require_once "{$wp_plugin_dir}/{$ldb_dirname}/fluxdb.php";

	// Check /mu-plugins/
} elseif ( file_exists( "{$wpmu_plugin_dir}/{$ldb_dirname}/fluxdb.php" ) ) {
	require_once "{$wpmu_plugin_dir}/{$ldb_dirname}/fluxdb.php";

	// Check /db-plugins/
} elseif ( file_exists( "{$wpdb_plugin_dir}/{$ldb_dirname}/fluxdb.php" ) ) {
	require_once "{$wpdb_plugin_dir}/{$ldb_dirname}/fluxdb.php";
}

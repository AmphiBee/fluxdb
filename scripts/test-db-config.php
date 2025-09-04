<?php
/**
 * Test database configuration for LudicrousDB Docker environment
 *
 * This file demonstrates how to configure LudicrousDB with the Docker setup
 * Copy this to your WordPress installation as db-config.php
 */

// Ensure this is only loaded in the right context
if ( ! defined( 'ABSPATH' ) && ! defined( 'LUDICROUSDB_TEST' ) ) {
	exit;
}

// Primary database server
$wpdb->add_database( array(
	'host'     => 'mysql-primary:3306',
	'user'     => 'testuser',
	'password' => 'testpass',
	'name'     => 'ludicrousdb_test',
	'dataset'  => 'global',
	'write'    => 1,
	'read'     => 1,
) );

// Replica database server
$wpdb->add_database( array(
	'host'          => 'mysql-replica:3306',
	'user'          => 'testuser',
	'password'      => 'testpass',
	'name'          => 'ludicrousdb_test',
	'dataset'       => 'global',
	'write'         => 0,
	'read'          => 1,
	'lag_threshold' => 5, // 5 seconds
) );

// Enable TCP responsiveness checking
$wpdb->check_tcp_responsiveness = true;

// Enable database heartbeat monitoring
$wpdb->check_dbh_heartbeats = true;

// Set default lag threshold
$wpdb->default_lag_threshold = 10; // 10 seconds

// Debug settings (enable for development)
$wpdb->save_queries = true;

// Add lag detection callbacks
$wpdb->add_callback( 'get_lag_cache', 'get_lag_cache' );
$wpdb->add_callback( 'get_lag', 'get_lag' );

/**
 * Simple in-memory lag cache implementation for testing
 *
 * @param LudicrousDB $wpdb The LudicrousDB instance.
 * @return float|false The cached lag value or false if not cached.
 */
function get_lag_cache( $wpdb ) {
	static $lag_cache = array();

	if ( isset( $lag_cache[ $wpdb->lag_cache_key ] ) ) {
		$cache_data = $lag_cache[ $wpdb->lag_cache_key ];

		// Cache for 30 seconds
		if ( time() - $cache_data['timestamp'] < 30 ) {
			return $cache_data['lag'];
		}
	}

	return false;
}

/**
 * Simple lag detection using heartbeat table
 *
 * @param LudicrousDB $wpdb The LudicrousDB instance.
 * @return float|false The lag in seconds or false if unable to detect.
 */
function get_lag( $wpdb ) {
	$dbh = $wpdb->dbhs[ $wpdb->dbhname ];

	if ( ! $dbh ) {
		return false;
	}

	// Query heartbeat table for lag
	$result = mysqli_query( $dbh, 'SELECT UNIX_TIMESTAMP() - UNIX_TIMESTAMP(ts) AS lag FROM heartbeat ORDER BY id DESC LIMIT 1' );

	// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found
	if ( ! $result || ! ( $row = mysqli_fetch_assoc( $result ) ) ) {
		return false;
	}

	$lag = (float) $row['lag'];

	// Cache the result
	static $lag_cache                  = array();
	$lag_cache[ $wpdb->lag_cache_key ] = array(
		'timestamp' => time(),
		'lag'       => $lag,
	);

	return $lag;
}

// Optional: Add custom callback for dataset determination
$wpdb->add_callback( 'determine_dataset' );

/**
 * Example callback to route certain tables to different datasets
 *
 * @param string      $table The table name.
 * @param LudicrousDB $wpdb  The LudicrousDB instance (unused in this example).
 * @return string The dataset name.
 */
function determine_dataset( $table, &$wpdb ) {
	// Suppress unused parameter warning - $wpdb is required by callback signature.
	unset( $wpdb );

	// Example: Route user-specific tables to a separate dataset
	if ( preg_match( '/^wp_\d+_/', $table ) ) {
		return 'blog';
	}

	// Default to global dataset
	return 'global';
}

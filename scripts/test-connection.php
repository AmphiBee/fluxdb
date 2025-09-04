<?php
/**
 * Test script for LudicrousDB Docker environment
 *
 * Usage: php scripts/test-connection.php
 */

// Define test environment
define( 'LUDICROUSDB_TEST', true );
define( 'ABSPATH', __DIR__ . '/../' );

// Include LudicrousDB
require_once __DIR__ . '/../ludicrousdb.php';

// Include test database configuration
require_once __DIR__ . '/test-db-config.php';

// Test basic connection
echo "=== LudicrousDB Connection Test ===\n";
echo 'PHP Version: ' . PHP_VERSION . "\n";
echo 'LudicrousDB Class: ' . ( class_exists( 'LudicrousDB' ) ? 'Loaded' : 'Not Found' ) . "\n\n";

// Test database connections
echo "=== Testing Database Connections ===\n";

try {
	// Test primary connection
	echo "Testing primary database connection...\n";
	$result = $wpdb->query( 'SELECT 1 as test' );
	echo 'Primary connection: ' . ( $result !== false ? '✓ Success' : '✗ Failed' ) . "\n";

	// Get current connection info
	$current_host = $wpdb->get_var( 'SELECT @@hostname' );
	echo "Connected to host: {$current_host}\n";

	// Test table access
	echo "\nTesting table access...\n";
	$users_count = $wpdb->get_var( 'SELECT COUNT(*) FROM wp_users' );
	echo "Users table: {$users_count} records\n";

	$posts_count = $wpdb->get_var( 'SELECT COUNT(*) FROM wp_posts' );
	echo "Posts table: {$posts_count} records\n";

	// Test heartbeat
	echo "\nTesting heartbeat table...\n";
	$heartbeat = $wpdb->get_row( 'SELECT * FROM heartbeat ORDER BY id DESC LIMIT 1' );
	if ( $heartbeat ) {
		echo "Last heartbeat: {$heartbeat->ts} (Server: {$heartbeat->server_id})\n";
	}

	// Test replication lag
	echo "\nTesting replication lag detection...\n";
	if ( function_exists( 'get_lag' ) ) {
		$lag = get_lag( $wpdb );
		echo 'Current lag: ' . ( $lag !== false ? "{$lag} seconds" : 'Unknown' ) . "\n";
	}

	// Show server configuration
	echo "\n=== Server Configuration ===\n";
	if ( ! empty( $wpdb->ludicrous_servers ) ) {
		foreach ( $wpdb->ludicrous_servers as $dataset => $servers ) {
			echo "Dataset '{$dataset}':\n";
			foreach ( $servers as $server ) {
				$server_status = ( $server['write'] ? 'W' : '' ) . ( $server['read'] ? 'R' : '' );
				echo "  - {$server['host']} [{$server_status}]\n";
			}
		}
	}

	// Show active connections
	echo "\n=== Active Connections ===\n";
	if ( ! empty( $wpdb->dbhs ) ) {
		foreach ( $wpdb->dbhs as $name => $dbh ) {
			$connection_status = is_resource( $dbh ) || is_object( $dbh ) ? 'Active' : 'Inactive';
			echo "  - {$name}: {$connection_status}\n";
		}
	}

	// Test query distribution
	echo "\n=== Testing Query Distribution ===\n";

	// Force some read queries
	for ( $i = 0; $i < 3; $i++ ) {
		$result = $wpdb->get_var( "SELECT COUNT(*) FROM wp_posts WHERE post_status = 'publish'" );
		echo "Read query {$i}: {$result} published posts\n";
	}

	// Show query log if enabled
	if ( $wpdb->save_queries && ! empty( $wpdb->queries ) ) {
		echo "\n=== Query Log (last 5) ===\n";
		$recent_queries = array_slice( $wpdb->queries, -5 );
		foreach ( $recent_queries as $i => $query_data ) {
			echo 'Query ' . ( count( $wpdb->queries ) - 4 + $i ) . ': ' . substr( $query_data[0], 0, 50 ) . "...\n";
			echo "  Time: {$query_data[1]}s\n";
		}
	}
} catch ( Exception $e ) {
	echo 'Error: ' . $e->getMessage() . "\n";
}

echo "\n=== Test Complete ===\n";

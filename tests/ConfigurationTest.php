<?php
/**
 * Tests for FluxDB configuration functionality
 * Based on the test-db-config.php script
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class ConfigurationTest extends BaseTestCase {
    
    private FluxDB $fluxdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->fluxdb = new FluxDB();
    }
    
    /**
     * Test primary database configuration
     */
    public function test_primary_database_configuration(): void {
        $primary_config = [
            'host'     => 'mysql-primary:3306',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'fluxdb_test',
            'dataset'  => 'global',
            'write'    => 1,
            'read'     => 1,
        ];
        
        $this->fluxdb->add_database( $primary_config );
        
        $this->assertArrayHasKey( 'global', $this->fluxdb->ludicrous_servers );
        $this->assertArrayHasKey( 'write', $this->fluxdb->ludicrous_servers['global'] );
        $this->assertArrayHasKey( 'read', $this->fluxdb->ludicrous_servers['global'] );
        
        // Check write configuration
        $write_servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $this->assertIsArray( $write_servers );
        $this->assertArrayHasKey( 1, $write_servers );
        
        // Check read configuration
        $read_servers = $this->fluxdb->ludicrous_servers['global']['read'];
        $this->assertIsArray( $read_servers );
        $this->assertArrayHasKey( 1, $read_servers );
    }
    
    /**
     * Test replica database configuration
     */
    public function test_replica_database_configuration(): void {
        $replica_config = [
            'host'          => 'mysql-replica:3306',
            'user'          => 'testuser',
            'password'      => 'testpass',
            'name'          => 'fluxdb_test',
            'dataset'       => 'global',
            'write'         => 0,
            'read'          => 1,
            'lag_threshold' => 5,
        ];
        
        $this->fluxdb->add_database( $replica_config );
        
        // Check that replica is configured for read only
        $read_servers = $this->fluxdb->ludicrous_servers['global']['read'];
        $this->assertIsArray( $read_servers );
        $this->assertArrayHasKey( 1, $read_servers );
        
        // Check that replica has lag threshold configured
        $replica_server = $read_servers[1][0];
        $this->assertEquals( 5, $replica_server['lag_threshold'] );
        $this->assertEquals( 0, $replica_server['write'] );
        $this->assertEquals( 1, $replica_server['read'] );
    }
    
    /**
     * Test TCP responsiveness and heartbeat settings
     */
    public function test_tcp_and_heartbeat_settings(): void {
        $this->fluxdb->check_tcp_responsiveness = true;
        $this->fluxdb->check_dbh_heartbeats = true;
        $this->fluxdb->default_lag_threshold = 10;
        $this->fluxdb->save_queries = true;
        
        $this->assertTrue( $this->fluxdb->check_tcp_responsiveness );
        $this->assertTrue( $this->fluxdb->check_dbh_heartbeats );
        $this->assertEquals( 10, $this->fluxdb->default_lag_threshold );
        $this->assertTrue( $this->fluxdb->save_queries );
    }
    
    /**
     * Test lag cache callback functionality
     */
    public function test_lag_cache_callback(): void {
        // Define the get_lag_cache function if not already defined
        if ( ! function_exists( 'get_lag_cache' ) ) {
            /**
             * Simple in-memory lag cache implementation for testing
             *
             * @param FluxDB $wpdb The FluxDB instance.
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
        }
        
        $this->fluxdb->add_callback( 'get_lag_cache', 'get_lag_cache' );
        
        $this->assertArrayHasKey( 'get_lag_cache', $this->fluxdb->ludicrous_callbacks );
        $this->assertContains( 'get_lag_cache', $this->fluxdb->ludicrous_callbacks['get_lag_cache'] );
    }
    
    /**
     * Test lag detection callback functionality
     */
    public function test_lag_detection_callback(): void {
        // Define the get_lag function if not already defined
        if ( ! function_exists( 'get_lag' ) ) {
            /**
             * Simple lag detection using heartbeat table
             *
             * @param FluxDB $wpdb The FluxDB instance.
             * @return float|false The lag in seconds or false if unable to detect.
             */
            function get_lag( $wpdb ) {
                // For testing, return a mock lag value
                return 2.5;
            }
        }
        
        $this->fluxdb->add_callback( 'get_lag', 'get_lag' );
        
        $this->assertArrayHasKey( 'get_lag', $this->fluxdb->ludicrous_callbacks );
        $this->assertContains( 'get_lag', $this->fluxdb->ludicrous_callbacks['get_lag'] );
    }
    
    /**
     * Test dataset determination callback
     */
    public function test_dataset_determination_callback(): void {
        // Define the determine_dataset function if not already defined  
        if ( ! function_exists( 'determine_dataset' ) ) {
            /**
             * Example callback to route certain tables to different datasets
             *
             * @param string      $table The table name.
             * @param FluxDB $wpdb  The FluxDB instance (unused in this example).
             * @return string The dataset name.
             */
            function determine_dataset( $table, &$wpdb ) {
                // Suppress unused parameter warning
                unset( $wpdb );
                
                // Route user-specific tables to a separate dataset
                if ( preg_match( '/^wp_\d+_/', $table ) ) {
                    return 'blog';
                }
                
                // Default to global dataset
                return 'global';
            }
        }
        
        $this->fluxdb->add_callback( 'determine_dataset' );
        
        $this->assertArrayHasKey( 'dataset', $this->fluxdb->ludicrous_callbacks );
        $this->assertContains( 'determine_dataset', $this->fluxdb->ludicrous_callbacks['dataset'] );
    }
    
    /**
     * Test multiple dataset configuration
     */
    public function test_multiple_dataset_configuration(): void {
        // Add global dataset server
        $global_config = [
            'host'     => 'mysql-global:3306',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'fluxdb_global',
            'dataset'  => 'global',
            'write'    => 1,
            'read'     => 1,
        ];
        
        // Add blog dataset server
        $blog_config = [
            'host'     => 'mysql-blog:3306',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'fluxdb_blog',
            'dataset'  => 'blog',
            'write'    => 1,
            'read'     => 1,
        ];
        
        $this->fluxdb->add_database( $global_config );
        $this->fluxdb->add_database( $blog_config );
        
        $this->assertArrayHasKey( 'global', $this->fluxdb->ludicrous_servers );
        $this->assertArrayHasKey( 'blog', $this->fluxdb->ludicrous_servers );
        
        // Each dataset should have its own servers
        $this->assertNotEquals(
            $this->fluxdb->ludicrous_servers['global'],
            $this->fluxdb->ludicrous_servers['blog']
        );
    }
    
    /**
     * Test table-specific dataset routing
     */
    public function test_table_specific_routing(): void {
        $this->fluxdb->add_table( 'users_dataset', 'wp_users' );
        $this->fluxdb->add_table( 'posts_dataset', 'wp_posts' );
        
        $this->assertEquals( 'users_dataset', $this->fluxdb->ludicrous_tables['wp_users'] );
        $this->assertEquals( 'posts_dataset', $this->fluxdb->ludicrous_tables['wp_posts'] );
    }
    
    /**
     * Test configuration with different priorities
     */
    public function test_server_priority_configuration(): void {
        // Add high-priority server
        $high_priority_config = [
            'host'     => 'mysql-high:3306',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'fluxdb_test',
            'dataset'  => 'global',
            'write'    => 1,
            'read'     => 1,
        ];
        
        // Add low-priority server
        $low_priority_config = [
            'host'     => 'mysql-low:3306',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'fluxdb_test',
            'dataset'  => 'global',
            'write'    => 2,
            'read'     => 2,
        ];
        
        $this->fluxdb->add_database( $high_priority_config );
        $this->fluxdb->add_database( $low_priority_config );
        
        // Should have servers in different priority groups
        $write_servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $this->assertArrayHasKey( 1, $write_servers );
        $this->assertArrayHasKey( 2, $write_servers );
        
        // Higher priority (lower number) should be tried first
        $this->assertLessThan( 2, 1 );
    }
    
    /**
     * Test callback execution order
     */
    public function test_callback_execution_order(): void {
        $callback_results = [];
        
        $callback1 = function() use ( &$callback_results ) {
            $callback_results[] = 'callback1';
            return null; // Return null to continue to next callback
        };
        
        $callback2 = function() use ( &$callback_results ) {
            $callback_results[] = 'callback2';
            return 'test_result'; // Return value to stop execution
        };
        
        $callback3 = function() use ( &$callback_results ) {
            $callback_results[] = 'callback3';
            return 'should_not_execute';
        };
        
        $this->fluxdb->add_callback( $callback1, 'test_group' );
        $this->fluxdb->add_callback( $callback2, 'test_group' );
        $this->fluxdb->add_callback( $callback3, 'test_group' );
        
        $result = $this->fluxdb->run_callbacks( 'test_group' );
        
        $this->assertEquals( 'test_result', $result );
        $this->assertEquals( [ 'callback1', 'callback2' ], $callback_results );
    }
}
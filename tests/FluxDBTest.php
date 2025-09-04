<?php
/**
 * Tests for FluxDB core functionality
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class FluxDBTest extends BaseTestCase {
    
    /**
     * Test FluxDB class instantiation
     */
    public function test_fluxdb_instantiation(): void {
        $fluxdb = new FluxDB();
        
        $this->assertInstanceOf( FluxDB::class, $fluxdb );
        $this->assertInstanceOf( wpdb::class, $fluxdb );
    }
    
    /**
     * Test database defaults
     */
    public function test_database_defaults(): void {
        $fluxdb = new FluxDB();
        
        $expected_defaults = [
            'dataset'       => 'global',
            'write'         => 1,
            'read'          => 1,
            'timeout'       => 0.2,
            'port'          => 3306,
            'lag_threshold' => null,
        ];
        
        $this->assertEquals( $expected_defaults, $fluxdb->database_defaults );
    }
    
    /**
     * Test adding a database configuration
     */
    public function test_add_database(): void {
        $fluxdb = new FluxDB();
        
        $db_config = [
            'host'     => 'localhost',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'testdb',
            'dataset'  => 'global',
            'write'    => 1,
            'read'     => 1,
        ];
        
        $fluxdb->add_database( $db_config );
        
        // Check if the database was added to ludicrous_servers
        $this->assertNotEmpty( $fluxdb->ludicrous_servers );
        $this->assertArrayHasKey( 'global', $fluxdb->ludicrous_servers );
        $this->assertArrayHasKey( 'write', $fluxdb->ludicrous_servers['global'] );
        $this->assertArrayHasKey( 'read', $fluxdb->ludicrous_servers['global'] );
    }
    
    /**
     * Test adding a table mapping
     */
    public function test_add_table(): void {
        $fluxdb = new FluxDB();
        
        $fluxdb->add_table( 'users_dataset', 'wp_users' );
        
        $this->assertArrayHasKey( 'wp_users', $fluxdb->ludicrous_tables );
        $this->assertEquals( 'users_dataset', $fluxdb->ludicrous_tables['wp_users'] );
    }
    
    /**
     * Test adding a callback
     */
    public function test_add_callback(): void {
        $fluxdb = new FluxDB();
        
        $callback = function( $query ) {
            return 'test_dataset';
        };
        
        $fluxdb->add_callback( $callback, 'dataset' );
        
        $this->assertArrayHasKey( 'dataset', $fluxdb->ludicrous_callbacks );
        $this->assertIsArray( $fluxdb->ludicrous_callbacks['dataset'] );
        $this->assertContains( $callback, $fluxdb->ludicrous_callbacks['dataset'] );
    }
    
    /**
     * Test write query detection
     */
    public function test_is_write_query(): void {
        $fluxdb = new FluxDB();
        
        // Test write queries
        $this->assertTrue( $fluxdb->is_write_query( 'INSERT INTO wp_posts (post_title) VALUES ("Test")' ) );
        $this->assertTrue( $fluxdb->is_write_query( 'UPDATE wp_posts SET post_title = "Updated" WHERE ID = 1' ) );
        $this->assertTrue( $fluxdb->is_write_query( 'DELETE FROM wp_posts WHERE ID = 1' ) );
        $this->assertTrue( $fluxdb->is_write_query( 'CREATE TABLE test_table (id INT)' ) );
        $this->assertTrue( $fluxdb->is_write_query( 'ALTER TABLE wp_posts ADD COLUMN test_col VARCHAR(255)' ) );
        
        // Test read queries
        $this->assertFalse( $fluxdb->is_write_query( 'SELECT * FROM wp_posts' ) );
        $this->assertFalse( $fluxdb->is_write_query( 'SHOW TABLES' ) );
        $this->assertFalse( $fluxdb->is_write_query( 'DESCRIBE wp_posts' ) );
        $this->assertFalse( $fluxdb->is_write_query( 'EXPLAIN SELECT * FROM wp_posts' ) );
    }
    
    /**
     * Test TCP cache key generation
     */
    public function test_tcp_cache_key_generation(): void {
        $fluxdb = new FluxDB();
        
        // Use reflection to access protected method
        $reflection = new ReflectionClass( $fluxdb );
        $method = $reflection->getMethod( 'tcp_get_cache_key' );
        $method->setAccessible( true );
        
        $cache_key = $method->invoke( $fluxdb, 'localhost', 3306 );
        
        $this->assertEquals( 'localhost:3306', $cache_key );
    }
    
    /**
     * Test debug mode detection
     */
    public function test_debug_mode_detection(): void {
        $fluxdb = new FluxDB();
        
        // Test with WP_DEBUG constant (already defined in bootstrap)
        $this->assertTrue( $fluxdb->is_debug() );
        
        // Test debug display mode requires both WP_DEBUG and WP_DEBUG_DISPLAY
        if ( ! defined( 'WP_DEBUG_DISPLAY' ) ) {
            define( 'WP_DEBUG_DISPLAY', true );
        }
        
        $this->assertTrue( $fluxdb->is_debug_display() );
    }
    
    /**
     * Test primary database dead detection
     */
    public function test_primary_database_dead_detection(): void {
        $fluxdb = new FluxDB();
        
        // PRIMARY_DB_DEAD is already defined from another test
        // Just test that is_primary_dead() works correctly
        $result = $fluxdb->is_primary_dead();
        $this->assertIsBool($result);
        
        // Test that the method returns the correct value based on constant
        if (defined('PRIMARY_DB_DEAD') && PRIMARY_DB_DEAD) {
            $this->assertTrue($fluxdb->is_primary_dead());
        } else {
            // If constant not defined or false
            $this->assertFalse($fluxdb->is_primary_dead());
        }
    }
    
    /**
     * Test renamed variables backward compatibility
     */
    public function test_renamed_variables_compatibility(): void {
        $fluxdb = new FluxDB();
        
        // Test that the renaming mechanism is working by checking the mapping exists
        $reflection = new ReflectionClass( $fluxdb );
        $property = $reflection->getStaticPropertyValue( 'renamed_vars' );
        $this->assertArrayHasKey( 'ignore_slave_lag', $property );
        $this->assertEquals( 'ignore_replica_lag', $property['ignore_slave_lag'] );
        
        // Test other renamed variables
        $this->assertArrayHasKey( 'srtm', $property );
        $this->assertEquals( 'send_reads_to_primaries', $property['srtm'] );
        
        $this->assertArrayHasKey( 'allow_bail', $property );
        $this->assertEquals( 'die_on_disconnect', $property['allow_bail'] );
    }
    
    /**
     * Test charset and collation handling
     */
    public function test_charset_handling(): void {
        $fluxdb = new FluxDB();
        
        // Test initialization sets default charset/collation
        $fluxdb->init_charset();
        
        $this->assertNotEmpty( $fluxdb->charset );
        $this->assertNotEmpty( $fluxdb->collate );
        
        // Should use utf8mb4 by default
        $this->assertEquals( 'utf8mb4', $fluxdb->charset );
    }
    
    /**
     * Test database capability checking
     */
    public function test_database_capability_checking(): void {
        $fluxdb = new FluxDB();
        
        // Mock database version
        $reflection = new ReflectionClass( $fluxdb );
        $method = $reflection->getMethod( 'has_cap' );
        $method->setAccessible( true );
        
        // These tests will use the default values from the parent wpdb class
        // In a real environment, this would check actual database capabilities
        $this->assertIsBool( $method->invoke( $fluxdb, 'collation' ) );
        $this->assertIsBool( $method->invoke( $fluxdb, 'utf8mb4' ) );
        $this->assertIsBool( $method->invoke( $fluxdb, 'set_charset' ) );
    }
}
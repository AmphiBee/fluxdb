<?php
/**
 * Tests for LudicrousDB core functionality
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class LudicrousDBTest extends BaseTestCase {
    
    /**
     * Test LudicrousDB class instantiation
     */
    public function test_ludicrousdb_instantiation(): void {
        $ludicrousdb = new LudicrousDB();
        
        $this->assertInstanceOf( LudicrousDB::class, $ludicrousdb );
        $this->assertInstanceOf( wpdb::class, $ludicrousdb );
    }
    
    /**
     * Test database defaults
     */
    public function test_database_defaults(): void {
        $ludicrousdb = new LudicrousDB();
        
        $expected_defaults = [
            'dataset'       => 'global',
            'write'         => 1,
            'read'          => 1,
            'timeout'       => 0.2,
            'port'          => 3306,
            'lag_threshold' => null,
        ];
        
        $this->assertEquals( $expected_defaults, $ludicrousdb->database_defaults );
    }
    
    /**
     * Test adding a database configuration
     */
    public function test_add_database(): void {
        $ludicrousdb = new LudicrousDB();
        
        $db_config = [
            'host'     => 'localhost',
            'user'     => 'testuser',
            'password' => 'testpass',
            'name'     => 'testdb',
            'dataset'  => 'global',
            'write'    => 1,
            'read'     => 1,
        ];
        
        $ludicrousdb->add_database( $db_config );
        
        // Check if the database was added to ludicrous_servers
        $this->assertNotEmpty( $ludicrousdb->ludicrous_servers );
        $this->assertArrayHasKey( 'global', $ludicrousdb->ludicrous_servers );
        $this->assertArrayHasKey( 'write', $ludicrousdb->ludicrous_servers['global'] );
        $this->assertArrayHasKey( 'read', $ludicrousdb->ludicrous_servers['global'] );
    }
    
    /**
     * Test adding a table mapping
     */
    public function test_add_table(): void {
        $ludicrousdb = new LudicrousDB();
        
        $ludicrousdb->add_table( 'users_dataset', 'wp_users' );
        
        $this->assertArrayHasKey( 'wp_users', $ludicrousdb->ludicrous_tables );
        $this->assertEquals( 'users_dataset', $ludicrousdb->ludicrous_tables['wp_users'] );
    }
    
    /**
     * Test adding a callback
     */
    public function test_add_callback(): void {
        $ludicrousdb = new LudicrousDB();
        
        $callback = function( $query ) {
            return 'test_dataset';
        };
        
        $ludicrousdb->add_callback( $callback, 'dataset' );
        
        $this->assertArrayHasKey( 'dataset', $ludicrousdb->ludicrous_callbacks );
        $this->assertIsArray( $ludicrousdb->ludicrous_callbacks['dataset'] );
        $this->assertContains( $callback, $ludicrousdb->ludicrous_callbacks['dataset'] );
    }
    
    /**
     * Test write query detection
     */
    public function test_is_write_query(): void {
        $ludicrousdb = new LudicrousDB();
        
        // Test write queries
        $this->assertTrue( $ludicrousdb->is_write_query( 'INSERT INTO wp_posts (post_title) VALUES ("Test")' ) );
        $this->assertTrue( $ludicrousdb->is_write_query( 'UPDATE wp_posts SET post_title = "Updated" WHERE ID = 1' ) );
        $this->assertTrue( $ludicrousdb->is_write_query( 'DELETE FROM wp_posts WHERE ID = 1' ) );
        $this->assertTrue( $ludicrousdb->is_write_query( 'CREATE TABLE test_table (id INT)' ) );
        $this->assertTrue( $ludicrousdb->is_write_query( 'ALTER TABLE wp_posts ADD COLUMN test_col VARCHAR(255)' ) );
        
        // Test read queries
        $this->assertFalse( $ludicrousdb->is_write_query( 'SELECT * FROM wp_posts' ) );
        $this->assertFalse( $ludicrousdb->is_write_query( 'SHOW TABLES' ) );
        $this->assertFalse( $ludicrousdb->is_write_query( 'DESCRIBE wp_posts' ) );
        $this->assertFalse( $ludicrousdb->is_write_query( 'EXPLAIN SELECT * FROM wp_posts' ) );
    }
    
    /**
     * Test TCP cache key generation
     */
    public function test_tcp_cache_key_generation(): void {
        $ludicrousdb = new LudicrousDB();
        
        // Use reflection to access protected method
        $reflection = new ReflectionClass( $ludicrousdb );
        $method = $reflection->getMethod( 'tcp_get_cache_key' );
        $method->setAccessible( true );
        
        $cache_key = $method->invoke( $ludicrousdb, 'localhost', 3306 );
        
        $this->assertEquals( 'localhost:3306', $cache_key );
    }
    
    /**
     * Test debug mode detection
     */
    public function test_debug_mode_detection(): void {
        $ludicrousdb = new LudicrousDB();
        
        // Test with WP_DEBUG constant (already defined in bootstrap)
        $this->assertTrue( $ludicrousdb->is_debug() );
        
        // Test debug display mode requires both WP_DEBUG and WP_DEBUG_DISPLAY
        if ( ! defined( 'WP_DEBUG_DISPLAY' ) ) {
            define( 'WP_DEBUG_DISPLAY', true );
        }
        
        $this->assertTrue( $ludicrousdb->is_debug_display() );
    }
    
    /**
     * Test primary database dead detection
     */
    public function test_primary_database_dead_detection(): void {
        $ludicrousdb = new LudicrousDB();
        
        // PRIMARY_DB_DEAD is already defined from another test
        // Just test that is_primary_dead() works correctly
        $result = $ludicrousdb->is_primary_dead();
        $this->assertIsBool($result);
        
        // Test that the method returns the correct value based on constant
        if (defined('PRIMARY_DB_DEAD') && PRIMARY_DB_DEAD) {
            $this->assertTrue($ludicrousdb->is_primary_dead());
        } else {
            // If constant not defined or false
            $this->assertFalse($ludicrousdb->is_primary_dead());
        }
    }
    
    /**
     * Test renamed variables backward compatibility
     */
    public function test_renamed_variables_compatibility(): void {
        $ludicrousdb = new LudicrousDB();
        
        // Test that the renaming mechanism is working by checking the mapping exists
        $reflection = new ReflectionClass( $ludicrousdb );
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
        $ludicrousdb = new LudicrousDB();
        
        // Test initialization sets default charset/collation
        $ludicrousdb->init_charset();
        
        $this->assertNotEmpty( $ludicrousdb->charset );
        $this->assertNotEmpty( $ludicrousdb->collate );
        
        // Should use utf8mb4 by default
        $this->assertEquals( 'utf8mb4', $ludicrousdb->charset );
    }
    
    /**
     * Test database capability checking
     */
    public function test_database_capability_checking(): void {
        $ludicrousdb = new LudicrousDB();
        
        // Mock database version
        $reflection = new ReflectionClass( $ludicrousdb );
        $method = $reflection->getMethod( 'has_cap' );
        $method->setAccessible( true );
        
        // These tests will use the default values from the parent wpdb class
        // In a real environment, this would check actual database capabilities
        $this->assertIsBool( $method->invoke( $ludicrousdb, 'collation' ) );
        $this->assertIsBool( $method->invoke( $ludicrousdb, 'utf8mb4' ) );
        $this->assertIsBool( $method->invoke( $ludicrousdb, 'set_charset' ) );
    }
}
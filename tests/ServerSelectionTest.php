<?php
/**
 * Tests for LudicrousDB server selection and routing functionality
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class ServerSelectionTest extends BaseTestCase {
    
    private LudicrousDB $ludicrousdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->ludicrousdb = new LudicrousDB();
    }
    
    /**
     * Test basic server selection for read operations
     */
    public function test_read_server_selection(): void {
        // Add primary and replica servers
        $this->ludicrousdb->add_database([
            'host' => 'primary-host',
            'user' => 'user',
            'password' => 'pass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'replica-host',
            'user' => 'user',
            'password' => 'pass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
        ]);
        
        // Test table extraction from query
        $reflection = new ReflectionClass($this->ludicrousdb);
        $method = $reflection->getMethod('get_table_from_query');
        $method->setAccessible(true);
        
        $table = $method->invoke($this->ludicrousdb, 'SELECT * FROM wp_posts WHERE ID = 1');
        $this->assertEquals('wp_posts', $table);
        
        // Test different query formats
        $table = $method->invoke($this->ludicrousdb, 'SELECT count(*) FROM `wp_users`');
        $this->assertEquals('wp_users', $table);
        
        $table = $method->invoke($this->ludicrousdb, 'select id from wp_options limit 1');
        $this->assertEquals('wp_options', $table);
    }
    
    /**
     * Test write server selection
     */
    public function test_write_server_selection(): void {
        $this->ludicrousdb->add_database([
            'host' => 'primary-host',
            'user' => 'user',
            'password' => 'pass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'replica-host',
            'user' => 'user',
            'password' => 'pass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
        ]);
        
        // Test write query detection
        $this->assertTrue($this->ludicrousdb->is_write_query('INSERT INTO wp_posts VALUES (1, "test")'));
        $this->assertTrue($this->ludicrousdb->is_write_query('UPDATE wp_posts SET title = "new" WHERE id = 1'));
        $this->assertTrue($this->ludicrousdb->is_write_query('DELETE FROM wp_posts WHERE id = 1'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SELECT * FROM wp_posts'));
    }
    
    /**
     * Test dataset determination with callbacks
     */
    public function test_dataset_determination_with_callbacks(): void {
        // Add dataset-specific servers
        $this->ludicrousdb->add_database([
            'host' => 'global-host',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'blog-host',
            'dataset' => 'blog',
            'write' => 1,
            'read' => 1,
        ]);
        
        // Add callback to route blog tables to blog dataset
        $this->ludicrousdb->add_callback(function($table) {
            if (preg_match('/^wp_\d+_/', $table)) {
                return 'blog';
            }
            return null; // Continue to next callback or default
        }, 'dataset');
        
        // Test callback execution
        $result = $this->ludicrousdb->run_callbacks('dataset', 'wp_123_posts');
        $this->assertEquals('blog', $result);
        
        $result = $this->ludicrousdb->run_callbacks('dataset', 'wp_posts');
        $this->assertNull($result); // Should return null for global tables
    }
    
    /**
     * Test table-specific dataset mapping
     */
    public function test_table_specific_dataset_mapping(): void {
        $this->ludicrousdb->add_table('users_dataset', 'wp_users');
        $this->ludicrousdb->add_table('users_dataset', 'wp_usermeta');
        
        // Test direct table mapping
        $this->assertEquals('users_dataset', $this->ludicrousdb->ludicrous_tables['wp_users']);
        $this->assertEquals('users_dataset', $this->ludicrousdb->ludicrous_tables['wp_usermeta']);
        
        // Test table not mapped
        $this->assertArrayNotHasKey('wp_posts', $this->ludicrousdb->ludicrous_tables);
    }
    
    /**
     * Test server priority selection
     */
    public function test_server_priority_selection(): void {
        // Add servers with different priorities
        $this->ludicrousdb->add_database([
            'host' => 'high-priority',
            'dataset' => 'global',
            'write' => 1, // Priority 1 (high)
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'medium-priority',
            'dataset' => 'global',
            'write' => 2, // Priority 2 (medium)
            'read' => 2,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'low-priority',
            'dataset' => 'global',
            'write' => 3, // Priority 3 (low)
            'read' => 3,
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['write'];
        
        // Should have servers organized by priority
        $this->assertArrayHasKey(1, $servers);
        $this->assertArrayHasKey(2, $servers);
        $this->assertArrayHasKey(3, $servers);
        
        // Higher priority groups should be tried first (lower number = higher priority)
        $priority_keys = array_keys($servers);
        sort($priority_keys);
        $this->assertEquals([1, 2, 3], $priority_keys);
    }
    
    /**
     * Test callback chain execution and stopping
     */
    public function test_callback_chain_execution(): void {
        $execution_order = [];
        
        // First callback returns null (continue)
        $this->ludicrousdb->add_callback(function() use (&$execution_order) {
            $execution_order[] = 'first';
            return null;
        }, 'test');
        
        // Second callback returns a value (stop)
        $this->ludicrousdb->add_callback(function() use (&$execution_order) {
            $execution_order[] = 'second';
            return 'result';
        }, 'test');
        
        // Third callback should not be executed
        $this->ludicrousdb->add_callback(function() use (&$execution_order) {
            $execution_order[] = 'third';
            return 'should_not_execute';
        }, 'test');
        
        $result = $this->ludicrousdb->run_callbacks('test');
        
        $this->assertEquals('result', $result);
        $this->assertEquals(['first', 'second'], $execution_order);
    }
    
    /**
     * Test fallback to wpdb behavior when no servers configured
     */
    public function test_fallback_to_wpdb(): void {
        // Don't add any LudicrousDB servers
        // The class should fall back to normal wpdb behavior
        
        // Test that ludicrous_servers is empty
        $this->assertEmpty($this->ludicrousdb->ludicrous_servers);
        
        // Test basic functionality still works (inherited from wpdb)
        $this->assertInstanceOf('wpdb', $this->ludicrousdb);
        $this->assertTrue(method_exists($this->ludicrousdb, 'prepare'));
        $this->assertTrue(method_exists($this->ludicrousdb, 'query'));
    }
    
    /**
     * Test multiple dataset configuration and routing
     */
    public function test_multiple_dataset_routing(): void {
        // Configure multiple datasets
        $datasets = ['global', 'users', 'logs', 'analytics'];
        
        foreach ($datasets as $dataset) {
            $this->ludicrousdb->add_database([
                'host' => "$dataset-host",
                'dataset' => $dataset,
                'write' => 1,
                'read' => 1,
            ]);
        }
        
        // Test that all datasets are configured
        foreach ($datasets as $dataset) {
            $this->assertArrayHasKey($dataset, $this->ludicrousdb->ludicrous_servers);
        }
        
        // Add table mappings
        $this->ludicrousdb->add_table('users', 'wp_users');
        $this->ludicrousdb->add_table('users', 'wp_usermeta');
        $this->ludicrousdb->add_table('logs', 'wp_logs');
        $this->ludicrousdb->add_table('analytics', 'wp_analytics');
        
        // Test mappings
        $this->assertEquals('users', $this->ludicrousdb->ludicrous_tables['wp_users']);
        $this->assertEquals('logs', $this->ludicrousdb->ludicrous_tables['wp_logs']);
        $this->assertEquals('analytics', $this->ludicrousdb->ludicrous_tables['wp_analytics']);
    }
    
    /**
     * Test lag threshold configuration
     */
    public function test_lag_threshold_configuration(): void {
        $this->ludicrousdb->add_database([
            'host' => 'replica-with-lag-threshold',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
            'lag_threshold' => 10.0, // 10 seconds
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['read'];
        $replica_server = $servers[1][0]; // Priority 1, first server
        
        $this->assertEquals(10.0, $replica_server['lag_threshold']);
        $this->assertEquals(0, $replica_server['write']);
        $this->assertEquals(1, $replica_server['read']);
    }
    
    /**
     * Test Unix socket connection configuration
     */
    public function test_unix_socket_configuration(): void {
        $this->ludicrousdb->add_database([
            'host' => 'localhost',
            'socket' => '/var/run/mysqld/mysqld.sock',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertEquals('/var/run/mysqld/mysqld.sock', $server['socket']);
    }
}
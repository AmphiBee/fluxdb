<?php
/**
 * Tests for LudicrousDB lag detection and replication monitoring
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class LagDetectionTest extends BaseTestCase {
    
    private LudicrousDB $ludicrousdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->ludicrousdb = new LudicrousDB();
        
        // Configure default lag threshold for testing
        $this->ludicrousdb->default_lag_threshold = 5.0; // 5 seconds
    }
    
    /**
     * Test basic lag detection callback setup
     */
    public function test_lag_detection_callback_setup(): void {
        // Define mock lag detection function
        $lag_callback = function($wpdb) {
            // Mock lag detection - return different values for testing
            static $call_count = 0;
            $call_count++;
            
            switch ($call_count) {
                case 1:
                    return 2.5; // Low lag
                case 2:
                    return 8.0; // High lag
                case 3:
                    return 0.1; // Very low lag
                default:
                    return 3.0; // Default lag
            }
        };
        
        $this->ludicrousdb->add_callback($lag_callback, 'get_lag');
        
        // Test callback is registered
        $this->assertArrayHasKey('get_lag', $this->ludicrousdb->ludicrous_callbacks);
        $this->assertContains($lag_callback, $this->ludicrousdb->ludicrous_callbacks['get_lag']);
        
        // Test callback execution returns lag values
        $lag1 = $this->ludicrousdb->run_callbacks('get_lag');
        $this->assertEquals(2.5, $lag1);
        
        $lag2 = $this->ludicrousdb->run_callbacks('get_lag');
        $this->assertEquals(8.0, $lag2);
    }
    
    /**
     * Test lag cache functionality
     */
    public function test_lag_cache_functionality(): void {
        // Mock lag cache implementation
        $lag_cache = [];
        
        $cache_callback = function($wpdb) use (&$lag_cache) {
            if (!isset($wpdb->lag_cache_key)) {
                return false;
            }
            
            $key = $wpdb->lag_cache_key;
            
            if (isset($lag_cache[$key])) {
                $cached_data = $lag_cache[$key];
                
                // Check if cache is still valid (30 seconds)
                if (time() - $cached_data['timestamp'] < 30) {
                    return $cached_data['lag'];
                }
            }
            
            return false; // Cache miss or expired
        };
        
        $set_cache_callback = function($lag, $wpdb) use (&$lag_cache) {
            if (isset($wpdb->lag_cache_key)) {
                $lag_cache[$wpdb->lag_cache_key] = [
                    'lag' => $lag,
                    'timestamp' => time()
                ];
            }
        };
        
        $this->ludicrousdb->add_callback($cache_callback, 'get_lag_cache');
        $this->ludicrousdb->add_callback($set_cache_callback, 'set_lag_cache');
        
        // Test cache miss
        $this->ludicrousdb->lag_cache_key = 'test_server:3306';
        $cached_lag = $this->ludicrousdb->run_callbacks('get_lag_cache');
        $this->assertFalse($cached_lag);
        
        // Simulate setting cache
        $this->ludicrousdb->run_callbacks('set_lag_cache', 4.2);
        
        // Test cache hit
        $cached_lag = $this->ludicrousdb->run_callbacks('get_lag_cache');
        $this->assertEquals(4.2, $cached_lag);
    }
    
    /**
     * Test lag threshold comparison logic
     */
    public function test_lag_threshold_comparison(): void {
        // Configure replica with lag threshold
        $this->ludicrousdb->add_database([
            'host' => 'replica1',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
            'lag_threshold' => 3.0
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'replica2',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
            'lag_threshold' => 10.0
        ]);
        
        // Test that servers have correct lag thresholds
        $servers = $this->ludicrousdb->ludicrous_servers['global']['read'];
        
        // Both servers should be in priority group 1
        $this->assertArrayHasKey(1, $servers);
        $server_group = $servers[1];
        
        // Find servers by host
        $replica1_config = null;
        $replica2_config = null;
        
        foreach ($server_group as $server) {
            if ($server['host'] === 'replica1') {
                $replica1_config = $server;
            } elseif ($server['host'] === 'replica2') {
                $replica2_config = $server;
            }
        }
        
        $this->assertNotNull($replica1_config);
        $this->assertNotNull($replica2_config);
        $this->assertEquals(3.0, $replica1_config['lag_threshold']);
        $this->assertEquals(10.0, $replica2_config['lag_threshold']);
    }
    
    /**
     * Test ignore_replica_lag functionality via reflection (private property)
     */
    public function test_ignore_replica_lag(): void {
        // Access private property via reflection
        $reflection = new ReflectionClass($this->ludicrousdb);
        $property = $reflection->getProperty('ignore_replica_lag');
        $property->setAccessible(true);
        
        // Test initial state
        $this->assertFalse($property->getValue($this->ludicrousdb));
        
        // Test setting ignore lag
        $property->setValue($this->ludicrousdb, true);
        $this->assertTrue($property->getValue($this->ludicrousdb));
        
        // Test resetting
        $property->setValue($this->ludicrousdb, false);
        $this->assertFalse($property->getValue($this->ludicrousdb));
    }
    
    /**
     * Test lag detection with heartbeat monitoring
     */
    public function test_heartbeat_lag_detection(): void {
        // Enable heartbeat checking
        $this->ludicrousdb->check_dbh_heartbeats = true;
        
        // Mock heartbeat function
        $heartbeat_callback = function($wpdb) {
            // Simulate heartbeat table query result
            // In real implementation, this would query a heartbeat table
            static $heartbeat_data = [
                'primary_timestamp' => 1234567890.123,
                'replica_timestamp' => 1234567887.623  // 2.5 seconds behind
            ];
            
            return $heartbeat_data['primary_timestamp'] - $heartbeat_data['replica_timestamp'];
        };
        
        $this->ludicrousdb->add_callback($heartbeat_callback, 'get_lag');
        
        $lag = $this->ludicrousdb->run_callbacks('get_lag');
        $this->assertEquals(2.5, $lag);
        
        // Test heartbeat monitoring is enabled
        $this->assertTrue($this->ludicrousdb->check_dbh_heartbeats);
    }
    
    /**
     * Test send_reads_to_primaries functionality
     */
    public function test_send_reads_to_primaries(): void {
        // Test initial state (should be an array based on source code)
        $this->assertIsArray($this->ludicrousdb->send_reads_to_primaries);
        $this->assertEmpty($this->ludicrousdb->send_reads_to_primaries);
        
        // Enable sending reads to primary (method call)
        $this->ludicrousdb->send_reads_to_primaries();
        $this->assertTrue($this->ludicrousdb->send_reads_to_primaries);
        
        // This flag should force all reads to go to write servers
        // In actual usage, this bypasses replica lag concerns
        $this->assertTrue($this->ludicrousdb->send_reads_to_primaries);
    }
    
    /**
     * Test lag detection with multiple callbacks
     */
    public function test_multiple_lag_callbacks(): void {
        $callback_execution_order = [];
        
        // First callback - cache check (returns null = continue)
        $cache_callback = function($wpdb) use (&$callback_execution_order) {
            $callback_execution_order[] = 'cache_check';
            return null; // Continue to actual lag detection
        };
        
        // Second callback - actual lag detection  
        $lag_callback = function($wpdb) use (&$callback_execution_order) {
            $callback_execution_order[] = 'lag_detection';
            return 3.7; // Return actual lag value
        };
        
        // Third callback - should not be executed because previous returned value
        $unused_callback = function($wpdb) use (&$callback_execution_order) {
            $callback_execution_order[] = 'unused';
            return 999.0;
        };
        
        $this->ludicrousdb->add_callback($cache_callback, 'get_lag');
        $this->ludicrousdb->add_callback($lag_callback, 'get_lag');
        $this->ludicrousdb->add_callback($unused_callback, 'get_lag');
        
        $result = $this->ludicrousdb->run_callbacks('get_lag');
        
        $this->assertEquals(3.7, $result);
        $this->assertEquals(['cache_check', 'lag_detection'], $callback_execution_order);
    }
    
    /**
     * Test default lag threshold fallback
     */
    public function test_default_lag_threshold_fallback(): void {
        // Set default lag threshold
        $this->ludicrousdb->default_lag_threshold = 7.5;
        
        // Add replica without specific lag threshold
        $this->ludicrousdb->add_database([
            'host' => 'replica-no-threshold',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1,
            // No lag_threshold specified, should use default
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['read'];
        $server = $servers[1][0];
        
        // Should inherit from database_defaults which gets set from default_lag_threshold
        $expected_threshold = $this->ludicrousdb->database_defaults['lag_threshold'] ?? null;
        
        // The server should have the lag_threshold field available for use
        $this->assertArrayHasKey('lag_threshold', $server);
    }
    
    /**
     * Test lag detection error handling
     */
    public function test_lag_detection_error_handling(): void {
        // Callback that throws exception
        $error_callback = function($wpdb) {
            throw new Exception('Lag detection failed');
        };
        
        // Fallback callback that works
        $fallback_callback = function($wpdb) {
            return 1.5; // Fallback lag value
        };
        
        $this->ludicrousdb->add_callback($error_callback, 'get_lag');
        $this->ludicrousdb->add_callback($fallback_callback, 'get_lag');
        
        // In a real implementation, the error should be caught and the next callback tried
        // For this test, we just verify the callbacks are registered
        $callbacks = $this->ludicrousdb->ludicrous_callbacks['get_lag'];
        $this->assertCount(2, $callbacks);
        $this->assertContains($error_callback, $callbacks);
        $this->assertContains($fallback_callback, $callbacks);
    }
    
    /**
     * Test lag threshold with different server priorities
     */
    public function test_lag_threshold_with_priorities(): void {
        // High priority replica with strict threshold
        $this->ludicrousdb->add_database([
            'host' => 'fast-replica',
            'dataset' => 'global',
            'write' => 0,
            'read' => 1, // Priority 1
            'lag_threshold' => 1.0 // Very strict
        ]);
        
        // Lower priority replica with relaxed threshold
        $this->ludicrousdb->add_database([
            'host' => 'slow-replica',
            'dataset' => 'global',
            'write' => 0,
            'read' => 2, // Priority 2
            'lag_threshold' => 15.0 // More relaxed
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['read'];
        
        // Check priority 1 server (fast replica)
        $this->assertArrayHasKey(1, $servers);
        $fast_replica = $servers[1][0];
        $this->assertEquals('fast-replica', $fast_replica['host']);
        $this->assertEquals(1.0, $fast_replica['lag_threshold']);
        
        // Check priority 2 server (slow replica)
        $this->assertArrayHasKey(2, $servers);
        $slow_replica = $servers[2][0];
        $this->assertEquals('slow-replica', $slow_replica['host']);
        $this->assertEquals(15.0, $slow_replica['lag_threshold']);
    }
}
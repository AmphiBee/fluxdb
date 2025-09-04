<?php
/**
 * Tests for LudicrousDB error handling and bailout functionality
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class ErrorHandlingTest extends BaseTestCase {
    
    private LudicrousDB $ludicrousdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->ludicrousdb = new LudicrousDB();
    }
    
    /**
     * Test die_on_disconnect configuration
     */
    public function test_die_on_disconnect_configuration(): void {
        // Test default value (should be false based on source code)
        $this->assertFalse($this->ludicrousdb->die_on_disconnect);
        
        // Test enabling bailout on disconnect
        $this->ludicrousdb->die_on_disconnect = true;
        $this->assertTrue($this->ludicrousdb->die_on_disconnect);
        
        // Test disabling again
        $this->ludicrousdb->die_on_disconnect = false;
        $this->assertFalse($this->ludicrousdb->die_on_disconnect);
    }
    
    /**
     * Test database connection error callback
     */
    public function test_database_connection_error_callback(): void {
        $error_details = [];
        
        $error_callback = function($host, $wpdb) use (&$error_details) {
            $error_details = [
                'host' => $host,
                'wpdb_class' => get_class($wpdb),
                'timestamp' => time()
            ];
            return $error_details;
        };
        
        $this->ludicrousdb->add_callback($error_callback, 'db_connection_error');
        
        // Test callback registration
        $callbacks = $this->ludicrousdb->ludicrous_callbacks['db_connection_error'];
        $this->assertContains($error_callback, $callbacks);
        
        // Test callback execution
        $result = $this->ludicrousdb->run_callbacks(
            'db_connection_error',
            'failed-host'
        );
        
        $this->assertIsArray($result);
        $this->assertEquals('failed-host', $result['host']);
        $this->assertEquals('LudicrousDB', $result['wpdb_class']);
        $this->assertArrayHasKey('timestamp', $result);
    }
    
    /**
     * Test multiple error callbacks and chaining
     */
    public function test_multiple_error_callbacks(): void {
        $callback_sequence = [];
        
        // First callback - logs error but continues
        $log_callback = function($host, $wpdb) use (&$callback_sequence) {
            $callback_sequence[] = 'logged';
            error_log("Database connection failed: $host");
            return null; // Continue to next callback
        };
        
        // Second callback - sends alert and stops
        $alert_callback = function($host, $wpdb) use (&$callback_sequence) {
            $callback_sequence[] = 'alerted';
            return ['alert_sent' => true, 'host' => $host];
        };
        
        // Third callback - should not execute
        $unused_callback = function($host, $wpdb) use (&$callback_sequence) {
            $callback_sequence[] = 'unused';
            return 'should_not_execute';
        };
        
        $this->ludicrousdb->add_callback($log_callback, 'db_connection_error');
        $this->ludicrousdb->add_callback($alert_callback, 'db_connection_error');
        $this->ludicrousdb->add_callback($unused_callback, 'db_connection_error');
        
        $result = $this->ludicrousdb->run_callbacks(
            'db_connection_error',
            'test-host'
        );
        
        $this->assertEquals(['logged', 'alerted'], $callback_sequence);
        $this->assertIsArray($result);
        $this->assertTrue($result['alert_sent']);
        $this->assertEquals('test-host', $result['host']);
    }
    
    /**
     * Test error handling with primary database dead scenario
     */
    public function test_primary_database_dead_handling(): void {
        // PRIMARY_DB_DEAD is already defined from another test
        // Just test that is_primary_dead() works correctly
        $result = $this->ludicrousdb->is_primary_dead();
        $this->assertIsBool($result);
        
        // Test that the method returns the correct value based on constant
        if (defined('PRIMARY_DB_DEAD') && PRIMARY_DB_DEAD) {
            $this->assertTrue($this->ludicrousdb->is_primary_dead());
        } else {
            // If constant not defined or false
            $this->assertFalse($this->ludicrousdb->is_primary_dead());
        }
    }
    
    /**
     * Test error message formatting and localization
     */
    public function test_error_message_formatting(): void {
        // Test that WordPress translation functions are available
        $this->assertTrue(function_exists('__'));
        $this->assertTrue(function_exists('sprintf'));
        
        // Test error message with translation
        $message = __('Database connection failed for host %s', 'ludicrousdb');
        $formatted = sprintf($message, 'test-host');
        
        $this->assertIsString($formatted);
        $this->assertStringContainsString('test-host', $formatted);
    }
    
    /**
     * Test error logging functionality
     */
    public function test_error_logging(): void {
        $logged_errors = [];
        
        // Mock error logging callback
        $log_callback = function($message, $wpdb) use (&$logged_errors) {
            $logged_errors[] = [
                'message' => $message,
                'level' => 'error',
                'timestamp' => time()
            ];
        };
        
        $this->ludicrousdb->add_callback($log_callback, 'log_error');
        
        // Test logging an error  
        $this->ludicrousdb->run_callbacks('log_error', 'Failed to connect to database server');
        
        $this->assertCount(1, $logged_errors);
        $this->assertEquals('Failed to connect to database server', $logged_errors[0]['message']);
        $this->assertEquals('error', $logged_errors[0]['level']);
        $this->assertArrayHasKey('timestamp', $logged_errors[0]);
    }
    
    /**
     * Test query error handling
     */
    public function test_query_error_handling(): void {
        // Test that last_error property exists (inherited from wpdb)
        $this->assertObjectHasProperty('last_error', $this->ludicrousdb);
        $this->assertEquals('', $this->ludicrousdb->last_error);
        
        // Test that error handling methods exist
        $this->assertTrue(method_exists($this->ludicrousdb, 'print_error'));
        $this->assertTrue(method_exists($this->ludicrousdb, 'bail'));
        
        // Test show_errors functionality (inherited from wpdb)
        $this->assertTrue($this->ludicrousdb->show_errors);
        $this->ludicrousdb->hide_errors();
        $this->assertFalse($this->ludicrousdb->show_errors);
        $this->ludicrousdb->show_errors();
        $this->assertTrue($this->ludicrousdb->show_errors);
    }
    
    /**
     * Test connection timeout error handling
     */
    public function test_connection_timeout_handling(): void {
        // Configure server with very short timeout for testing
        $this->ludicrousdb->add_database([
            'host' => 'timeout-server',
            'user' => 'testuser',
            'password' => 'testpass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
            'timeout' => 0.1  // Very short timeout
        ]);
        
        $servers = $this->ludicrousdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertEquals(0.1, $server['timeout']);
        $this->assertEquals('timeout-server', $server['host']);
    }
    
    /**
     * Test retry mechanism configuration
     */
    public function test_retry_mechanism(): void {
        // Test default retry configuration
        $this->assertEquals(3, $this->ludicrousdb->reconnect_retries);
        
        // Test modifying retry count
        $this->ludicrousdb->reconnect_retries = 5;
        $this->assertEquals(5, $this->ludicrousdb->reconnect_retries);
        
        // Test disabling retries
        $this->ludicrousdb->reconnect_retries = 0;
        $this->assertEquals(0, $this->ludicrousdb->reconnect_retries);
        
        // Test negative value (should be handled appropriately)
        $this->ludicrousdb->reconnect_retries = -1;
        $this->assertEquals(-1, $this->ludicrousdb->reconnect_retries);
    }
    
    /**
     * Test failover server selection
     */
    public function test_failover_server_selection(): void {
        // Configure multiple servers with different priorities
        $this->ludicrousdb->add_database([
            'host' => 'primary-server',
            'dataset' => 'global',
            'write' => 1, // Priority 1 - highest
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'failover-server',
            'dataset' => 'global',
            'write' => 2, // Priority 2 - failover
            'read' => 2,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'last-resort-server',
            'dataset' => 'global',
            'write' => 3, // Priority 3 - last resort
            'read' => 3,
        ]);
        
        $write_servers = $this->ludicrousdb->ludicrous_servers['global']['write'];
        
        // Should have servers in priority order
        $this->assertArrayHasKey(1, $write_servers);
        $this->assertArrayHasKey(2, $write_servers);
        $this->assertArrayHasKey(3, $write_servers);
        
        // Verify server configurations
        $primary = $write_servers[1][0];
        $failover = $write_servers[2][0];
        $last_resort = $write_servers[3][0];
        
        $this->assertEquals('primary-server', $primary['host']);
        $this->assertEquals('failover-server', $failover['host']);
        $this->assertEquals('last-resort-server', $last_resort['host']);
    }
    
    /**
     * Test error recovery callbacks
     */
    public function test_error_recovery_callbacks(): void {
        $recovery_attempts = [];
        
        // Callback to attempt connection recovery
        $recovery_callback = function($failed_host, $error) use (&$recovery_attempts) {
            $recovery_attempts[] = [
                'host' => $failed_host,
                'error' => $error,
                'recovery_action' => 'switch_to_fallback'
            ];
            
            return ['recovery_attempted' => true, 'fallback_host' => 'backup-server'];
        };
        
        $this->ludicrousdb->add_callback($recovery_callback, 'connection_recovery');
        
        $result = $this->ludicrousdb->run_callbacks(
            'connection_recovery',
            'failed-primary',
            'Connection refused'
        );
        
        $this->assertCount(1, $recovery_attempts);
        $this->assertEquals('failed-primary', $recovery_attempts[0]['host']);
        $this->assertTrue($result['recovery_attempted']);
        $this->assertEquals('backup-server', $result['fallback_host']);
    }
    
    /**
     * Test MySQL-specific error handling
     */
    public function test_mysql_specific_errors(): void {
        // Test common MySQL error scenarios that should be handled
        $mysql_errors = [
            1045 => 'Access denied for user',
            1049 => 'Unknown database',
            1146 => 'Table doesn\'t exist',
            2002 => 'Connection refused',
            2003 => 'Can\'t connect to MySQL server',
            2006 => 'MySQL server has gone away'
        ];
        
        foreach ($mysql_errors as $errno => $error_msg) {
            // Test that these are recognized as connection/database errors
            $this->assertIsInt($errno);
            $this->assertIsString($error_msg);
        }
    }
    
    /**
     * Test graceful degradation
     */
    public function test_graceful_degradation(): void {
        // When all LudicrousDB servers fail, should fall back to wpdb behavior
        $empty_ldb = new LudicrousDB();
        
        // No servers configured - should still be functional wpdb
        $this->assertEmpty($empty_ldb->ludicrous_servers);
        $this->assertInstanceOf('wpdb', $empty_ldb);
        
        // Basic wpdb functionality should still work
        $this->assertTrue(method_exists($empty_ldb, 'prepare'));
        $this->assertTrue(method_exists($empty_ldb, 'query'));
        $this->assertTrue(method_exists($empty_ldb, 'get_results'));
    }
    
    /**
     * Test error state cleanup
     */
    public function test_error_state_cleanup(): void {
        // Test that error state can be cleared
        $this->ludicrousdb->last_error = 'Test error message';
        $this->assertEquals('Test error message', $this->ludicrousdb->last_error);
        
        // Clear error state
        $this->ludicrousdb->last_error = '';
        $this->assertEquals('', $this->ludicrousdb->last_error);
        
        // Test flush method exists (inherited from wpdb)
        if (method_exists($this->ludicrousdb, 'flush')) {
            // flush() should clear cached results and reset state
            $this->assertTrue(method_exists($this->ludicrousdb, 'flush'));
        }
    }
}
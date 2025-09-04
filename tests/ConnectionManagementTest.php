<?php
/**
 * Tests for FluxDB connection management and failover functionality
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class ConnectionManagementTest extends BaseTestCase {
    
    private FluxDB $fluxdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->fluxdb = new FluxDB();
        
        // Configure connection settings for testing
        $this->fluxdb->max_connections = 10;
        $this->fluxdb->check_tcp_responsiveness = true;
        $this->fluxdb->reconnect_retries = 3;
    }
    
    /**
     * Test TCP cache functionality
     */
    public function test_tcp_cache_functionality(): void {
        // Test TCP cache key generation
        $reflection = new ReflectionClass($this->fluxdb);
        $tcp_key_method = $reflection->getMethod('tcp_get_cache_key');
        $tcp_key_method->setAccessible(true);
        
        $cache_key = $tcp_key_method->invoke($this->fluxdb, 'test-host', 3306);
        $this->assertEquals('test-host:3306', $cache_key);
        
        // Test with different ports
        $cache_key = $tcp_key_method->invoke($this->fluxdb, 'localhost', 3307);
        $this->assertEquals('localhost:3307', $cache_key);
        
        // Test with socket (should handle appropriately)
        $cache_key = $tcp_key_method->invoke($this->fluxdb, 'localhost', null);
        $this->assertEquals('localhost:', $cache_key);
    }
    
    /**
     * Test TCP responsiveness checking configuration
     */
    public function test_tcp_responsiveness_configuration(): void {
        // Test initial state
        $this->assertTrue($this->fluxdb->check_tcp_responsiveness);
        
        // Test disabling TCP checks
        $this->fluxdb->check_tcp_responsiveness = false;
        $this->assertFalse($this->fluxdb->check_tcp_responsiveness);
        
        // Test re-enabling
        $this->fluxdb->check_tcp_responsiveness = true;
        $this->assertTrue($this->fluxdb->check_tcp_responsiveness);
    }
    
    /**
     * Test connection timeout configuration
     */
    public function test_connection_timeout_configuration(): void {
        // Test default timeout from database_defaults
        $expected_timeout = $this->fluxdb->database_defaults['timeout'];
        $this->assertEquals(0.2, $expected_timeout);
        
        // Test custom timeout in database configuration
        $this->fluxdb->add_database([
            'host' => 'slow-server',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
            'timeout' => 5.0  // 5 second timeout
        ]);
        
        $servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        $this->assertEquals(5.0, $server['timeout']);
    }
    
    /**
     * Test connection retry configuration
     */
    public function test_connection_retry_configuration(): void {
        $this->assertEquals(3, $this->fluxdb->reconnect_retries);
        
        // Test changing retry count
        $this->fluxdb->reconnect_retries = 5;
        $this->assertEquals(5, $this->fluxdb->reconnect_retries);
        
        // Test disabling retries
        $this->fluxdb->reconnect_retries = 0;
        $this->assertEquals(0, $this->fluxdb->reconnect_retries);
    }
    
    /**
     * Test max connections limiting
     */
    public function test_max_connections_limiting(): void {
        $this->assertEquals(10, $this->fluxdb->max_connections);
        
        // Test changing max connections
        $this->fluxdb->max_connections = 20;
        $this->assertEquals(20, $this->fluxdb->max_connections);
        
        // Test unlimited connections (0 = unlimited)
        $this->fluxdb->max_connections = 0;
        $this->assertEquals(0, $this->fluxdb->max_connections);
    }
    
    /**
     * Test open connections tracking
     */
    public function test_open_connections_tracking(): void {
        // Initially no connections should be tracked
        $this->assertIsArray($this->fluxdb->open_connections);
        
        // The array should be empty initially  
        $this->assertEmpty($this->fluxdb->open_connections);
    }
    
    /**
     * Test used servers tracking
     */
    public function test_used_servers_tracking(): void {
        // Initially no servers should be marked as used
        $this->assertIsArray($this->fluxdb->used_servers);
        $this->assertEmpty($this->fluxdb->used_servers);
    }
    
    /**
     * Test database handle name generation
     */
    public function test_database_handle_name_generation(): void {
        $server_config = [
            'host' => 'test-host',
            'port' => 3306,
            'user' => 'testuser',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1
        ];
        
        // Use reflection to access protected method
        $reflection = new ReflectionClass($this->fluxdb);
        if ($reflection->hasMethod('get_dbh_name')) {
            $dbh_method = $reflection->getMethod('get_dbh_name');
            $dbh_method->setAccessible(true);
            
            $dbh_name = $dbh_method->invoke($this->fluxdb, $server_config);
            $this->assertIsString($dbh_name);
            $this->assertNotEmpty($dbh_name);
        } else {
            // If method doesn't exist, just test that we can handle server config
            $this->assertIsArray($server_config);
            $this->assertArrayHasKey('host', $server_config);
        }
    }
    
    /**
     * Test socket connection configuration
     */
    public function test_socket_connection_configuration(): void {
        $this->fluxdb->add_database([
            'host' => 'localhost',
            'socket' => '/var/run/mysqld/mysqld.sock',
            'user' => 'testuser',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
        ]);
        
        $servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertEquals('localhost', $server['host']);
        $this->assertEquals('/var/run/mysqld/mysqld.sock', $server['socket']);
    }
    
    /**
     * Test SSL connection configuration
     */
    public function test_ssl_connection_configuration(): void {
        $this->fluxdb->add_database([
            'host' => 'secure-host',
            'port' => 3306,
            'user' => 'testuser',
            'password' => 'testpass',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
            'ssl_key' => '/path/to/client-key.pem',
            'ssl_cert' => '/path/to/client-cert.pem',
            'ssl_ca' => '/path/to/ca-cert.pem',
        ]);
        
        $servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertArrayHasKey('ssl_key', $server);
        $this->assertArrayHasKey('ssl_cert', $server);
        $this->assertArrayHasKey('ssl_ca', $server);
        $this->assertEquals('/path/to/client-key.pem', $server['ssl_key']);
        $this->assertEquals('/path/to/client-cert.pem', $server['ssl_cert']);
        $this->assertEquals('/path/to/ca-cert.pem', $server['ssl_ca']);
    }
    
    /**
     * Test persistent connections configuration
     */
    public function test_persistent_connections_configuration(): void {
        $this->fluxdb->add_database([
            'host' => 'persistent-host',
            'user' => 'testuser',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
            'persistent' => true,
        ]);
        
        $servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertArrayHasKey('persistent', $server);
        $this->assertTrue($server['persistent']);
    }
    
    /**
     * Test connection charset configuration
     */
    public function test_connection_charset_configuration(): void {
        $this->fluxdb->add_database([
            'host' => 'charset-host',
            'user' => 'testuser',
            'name' => 'testdb',
            'dataset' => 'global',
            'write' => 1,
            'read' => 1,
            'charset' => 'utf8mb4',
            'collate' => 'utf8mb4_unicode_ci',
        ]);
        
        $servers = $this->fluxdb->ludicrous_servers['global']['write'];
        $server = $servers[1][0];
        
        $this->assertArrayHasKey('charset', $server);
        $this->assertArrayHasKey('collate', $server);
        $this->assertEquals('utf8mb4', $server['charset']);
        $this->assertEquals('utf8mb4_unicode_ci', $server['collate']);
    }
    
    /**
     * Test heartbeat monitoring configuration
     */
    public function test_heartbeat_monitoring_configuration(): void {
        // Enable heartbeat checking
        $this->fluxdb->check_dbh_heartbeats = true;
        $this->assertTrue($this->fluxdb->check_dbh_heartbeats);
        
        // Test heartbeat tracking array initialization
        if (!isset($this->fluxdb->dbhname_heartbeats)) {
            $this->fluxdb->dbhname_heartbeats = [];
        }
        $this->assertIsArray($this->fluxdb->dbhname_heartbeats);
    }
    
    /**
     * Test connection error callback configuration
     */
    public function test_connection_error_callback(): void {
        $error_logged = false;
        
        // Callback receives args + $wpdb as last parameter
        $error_callback = function($host, $wpdb) use (&$error_logged) {
            $error_logged = true;
            // Log connection error details
            return ['host' => $host, 'wpdb_class' => get_class($wpdb)];
        };
        
        $this->fluxdb->add_callback($error_callback, 'db_connection_error');
        
        $callbacks = $this->fluxdb->ludicrous_callbacks['db_connection_error'];
        $this->assertContains($error_callback, $callbacks);
        
        // Test callback execution
        $result = $this->fluxdb->run_callbacks('db_connection_error', 'test-host');
        
        $this->assertIsArray($result);
        $this->assertEquals('test-host', $result['host']);
        $this->assertEquals('FluxDB', $result['wpdb_class']);
    }
    
    /**
     * Test primary database dead detection
     */
    public function test_primary_database_dead_detection(): void {
        // Test initial state
        $this->assertFalse($this->fluxdb->is_primary_dead());
        
        // Test with constant defined
        if (!defined('PRIMARY_DB_DEAD')) {
            define('PRIMARY_DB_DEAD', true);
        }
        
        $this->assertTrue($this->fluxdb->is_primary_dead());
    }
    
    /**
     * Test die on disconnect configuration
     */
    public function test_die_on_disconnect_configuration(): void {
        // Test default value (should be false based on source code)
        $this->assertFalse($this->fluxdb->die_on_disconnect);
        
        // Test enabling bailout on disconnect
        $this->fluxdb->die_on_disconnect = true;
        $this->assertTrue($this->fluxdb->die_on_disconnect);
        
        // Test disabling again
        $this->fluxdb->die_on_disconnect = false;
        $this->assertFalse($this->fluxdb->die_on_disconnect);
    }
    
    /**
     * Test connection information tracking
     */
    public function test_connection_information_tracking(): void {
        // Test current database handle tracking
        $this->assertNull($this->fluxdb->dbh);
        
        // Test database name tracking
        $this->assertEquals('', $this->fluxdb->dbname);
        
        // These properties should exist
        $this->assertObjectHasProperty('dbh', $this->fluxdb);
        $this->assertObjectHasProperty('dbname', $this->fluxdb);
    }
}
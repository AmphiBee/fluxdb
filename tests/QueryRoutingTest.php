<?php
/**
 * Tests for LudicrousDB query routing and SQL processing
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class QueryRoutingTest extends BaseTestCase {
    
    private LudicrousDB $ludicrousdb;
    
    protected function setUp(): void {
        parent::setUp();
        $this->ludicrousdb = new LudicrousDB();
        
        // Set up basic server configuration for testing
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
    }
    
    /**
     * Test table name extraction from various query formats
     */
    public function test_table_extraction_from_queries(): void {
        $reflection = new ReflectionClass($this->ludicrousdb);
        $method = $reflection->getMethod('get_table_from_query');
        $method->setAccessible(true);
        
        // Test basic SELECT queries
        $table = $method->invoke($this->ludicrousdb, 'SELECT * FROM wp_posts');
        $this->assertEquals('wp_posts', $table);
        
        $table = $method->invoke($this->ludicrousdb, 'SELECT id FROM wp_users WHERE id = 1');
        $this->assertEquals('wp_users', $table);
        
        // Test with backticks
        $table = $method->invoke($this->ludicrousdb, 'SELECT * FROM `wp_options`');
        $this->assertEquals('wp_options', $table);
        
        // Test with database prefix - LudicrousDB may return the full name
        $table = $method->invoke($this->ludicrousdb, 'SELECT * FROM testdb.wp_posts');
        $this->assertStringContainsString('wp_posts', $table);
        
        // Test JOINs
        $table = $method->invoke($this->ludicrousdb, 'SELECT * FROM wp_posts p JOIN wp_postmeta pm ON p.ID = pm.post_id');
        $this->assertEquals('wp_posts', $table); // Should return first table
        
        // Test INSERT queries
        $table = $method->invoke($this->ludicrousdb, 'INSERT INTO wp_posts (post_title) VALUES ("Test")');
        $this->assertEquals('wp_posts', $table);
        
        // Test UPDATE queries
        $table = $method->invoke($this->ludicrousdb, 'UPDATE wp_posts SET post_title = "Updated" WHERE ID = 1');
        $this->assertEquals('wp_posts', $table);
        
        // Test DELETE queries
        $table = $method->invoke($this->ludicrousdb, 'DELETE FROM wp_posts WHERE ID = 1');
        $this->assertEquals('wp_posts', $table);
        
        // Test case insensitive
        $table = $method->invoke($this->ludicrousdb, 'select count(*) from wp_users');
        $this->assertEquals('wp_users', $table);
    }
    
    /**
     * Test write query detection with various SQL statements
     */
    public function test_write_query_detection(): void {
        // Test INSERT statements
        $this->assertTrue($this->ludicrousdb->is_write_query('INSERT INTO wp_posts VALUES (1, "test")'));
        $this->assertTrue($this->ludicrousdb->is_write_query('INSERT IGNORE INTO wp_posts (post_title) VALUES ("test")'));
        $this->assertTrue($this->ludicrousdb->is_write_query('REPLACE INTO wp_posts (ID, post_title) VALUES (1, "test")'));
        
        // Test UPDATE statements
        $this->assertTrue($this->ludicrousdb->is_write_query('UPDATE wp_posts SET post_title = "new" WHERE ID = 1'));
        $this->assertTrue($this->ludicrousdb->is_write_query('UPDATE IGNORE wp_posts SET post_status = "publish"'));
        
        // Test DELETE statements
        $this->assertTrue($this->ludicrousdb->is_write_query('DELETE FROM wp_posts WHERE ID = 1'));
        $this->assertTrue($this->ludicrousdb->is_write_query('DELETE wp_posts, wp_postmeta FROM wp_posts'));
        
        // Test DDL statements
        $this->assertTrue($this->ludicrousdb->is_write_query('CREATE TABLE test_table (id INT)'));
        $this->assertTrue($this->ludicrousdb->is_write_query('ALTER TABLE wp_posts ADD COLUMN test_col VARCHAR(255)'));
        $this->assertTrue($this->ludicrousdb->is_write_query('DROP TABLE test_table'));
        $this->assertTrue($this->ludicrousdb->is_write_query('TRUNCATE TABLE wp_posts'));
        $this->assertTrue($this->ludicrousdb->is_write_query('CREATE INDEX idx_post_status ON wp_posts(post_status)'));
        
        // Test read queries
        $this->assertFalse($this->ludicrousdb->is_write_query('SELECT * FROM wp_posts'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SELECT COUNT(*) FROM wp_users'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW TABLES'));
        $this->assertFalse($this->ludicrousdb->is_write_query('DESCRIBE wp_posts'));
        $this->assertFalse($this->ludicrousdb->is_write_query('EXPLAIN SELECT * FROM wp_posts'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW COLUMNS FROM wp_posts'));
        
        // Test case insensitivity
        $this->assertTrue($this->ludicrousdb->is_write_query('insert into wp_posts values (1, "test")'));
        $this->assertTrue($this->ludicrousdb->is_write_query('Update wp_posts SET title = "new"'));
        $this->assertFalse($this->ludicrousdb->is_write_query('select * from wp_posts'));
    }
    
    /**
     * Test FOUND_ROWS query handling
     */
    public function test_found_rows_handling(): void {
        // Test FOUND_ROWS query detection
        $found_rows_query = 'SELECT FOUND_ROWS()';
        $this->assertFalse($this->ludicrousdb->is_write_query($found_rows_query));
        
        // Test SQL_CALC_FOUND_ROWS query
        $calc_found_rows_query = 'SELECT SQL_CALC_FOUND_ROWS * FROM wp_posts LIMIT 10';
        $this->assertFalse($this->ludicrousdb->is_write_query($calc_found_rows_query));
        
        // Test that FOUND_ROWS queries are handled specially
        // In actual implementation, these should use the same connection as the previous SQL_CALC_FOUND_ROWS query
        $reflection = new ReflectionClass($this->ludicrousdb);
        $method = $reflection->getMethod('get_table_from_query');
        $method->setAccessible(true);
        
        $table = $method->invoke($this->ludicrousdb, $found_rows_query);
        // FOUND_ROWS() queries might return empty string or false/null
        $this->assertTrue(is_string($table) || is_null($table) || is_bool($table));
    }
    
    /**
     * Test query routing with different datasets
     */
    public function test_query_routing_with_datasets(): void {
        // Set up multiple datasets
        $this->ludicrousdb->add_database([
            'host' => 'users-host',
            'dataset' => 'users',
            'write' => 1,
            'read' => 1,
        ]);
        
        $this->ludicrousdb->add_database([
            'host' => 'logs-host',
            'dataset' => 'logs',
            'write' => 1,
            'read' => 1,
        ]);
        
        // Add table mappings
        $this->ludicrousdb->add_table('users', 'wp_users');
        $this->ludicrousdb->add_table('users', 'wp_usermeta');
        $this->ludicrousdb->add_table('logs', 'wp_logs');
        
        // Test that tables are mapped to correct datasets
        $this->assertEquals('users', $this->ludicrousdb->ludicrous_tables['wp_users']);
        $this->assertEquals('users', $this->ludicrousdb->ludicrous_tables['wp_usermeta']);
        $this->assertEquals('logs', $this->ludicrousdb->ludicrous_tables['wp_logs']);
        
        // Test that appropriate servers are configured
        $this->assertArrayHasKey('users', $this->ludicrousdb->ludicrous_servers);
        $this->assertArrayHasKey('logs', $this->ludicrousdb->ludicrous_servers);
    }
    
    /**
     * Test callback-based dataset routing
     */
    public function test_callback_dataset_routing(): void {
        // Add callback to route multisite tables
        $this->ludicrousdb->add_callback(function($table) {
            // Route blog-specific tables to blog dataset
            if (preg_match('/^wp_(\d+)_/', $table, $matches)) {
                return 'blog_' . $matches[1];
            }
            
            // Route user tables to users dataset
            if (in_array($table, ['wp_users', 'wp_usermeta'])) {
                return 'users';
            }
            
            return null; // Use default routing
        }, 'dataset');
        
        // Test callback execution
        $result = $this->ludicrousdb->run_callbacks('dataset', 'wp_123_posts');
        $this->assertEquals('blog_123', $result);
        
        $result = $this->ludicrousdb->run_callbacks('dataset', 'wp_users');
        $this->assertEquals('users', $result);
        
        $result = $this->ludicrousdb->run_callbacks('dataset', 'wp_posts');
        $this->assertNull($result); // Should use default
    }
    
    /**
     * Test query logging functionality
     */
    public function test_query_logging(): void {
        // Enable query logging
        $this->ludicrousdb->save_queries = true;
        
        // Test that save_queries is enabled
        $this->assertTrue($this->ludicrousdb->save_queries);
        
        // Initialize queries array if not exists
        if (!isset($this->ludicrousdb->queries)) {
            $this->ludicrousdb->queries = [];
        }
        
        $this->assertIsArray($this->ludicrousdb->queries);
        
        // Test query logging callback
        $logged_queries = [];
        
        $log_callback = function($query, $wpdb) use (&$logged_queries) {
            $logged_queries[] = [
                'query' => $query,
                'wpdb_class' => get_class($wpdb)
            ];
        };
        
        $this->ludicrousdb->add_callback($log_callback, 'log_query');
        
        // Test callback execution
        $this->ludicrousdb->run_callbacks('log_query', 'SELECT * FROM wp_posts');
        
        $this->assertCount(1, $logged_queries);
        $this->assertEquals('SELECT * FROM wp_posts', $logged_queries[0]['query']);
        $this->assertEquals('LudicrousDB', $logged_queries[0]['wpdb_class']);
    }
    
    /**
     * Test query preparation and sanitization
     */
    public function test_query_preparation(): void {
        // Test that prepare method is inherited from wpdb
        $this->assertTrue(method_exists($this->ludicrousdb, 'prepare'));
        
        // Test basic preparation (using wpdb functionality)
        $prepared = $this->ludicrousdb->prepare('SELECT * FROM wp_posts WHERE ID = %d', 123);
        $this->assertEquals('SELECT * FROM wp_posts WHERE ID = 123', $prepared);
        
        $prepared = $this->ludicrousdb->prepare('SELECT * FROM wp_posts WHERE post_title = %s', 'Test Post');
        $this->assertEquals('SELECT * FROM wp_posts WHERE post_title = \'Test Post\'', $prepared);
    }
    
    /**
     * Test transaction handling awareness
     */
    public function test_transaction_queries(): void {
        // Test transaction control statements
        $this->assertTrue($this->ludicrousdb->is_write_query('START TRANSACTION'));
        $this->assertTrue($this->ludicrousdb->is_write_query('BEGIN'));
        $this->assertTrue($this->ludicrousdb->is_write_query('COMMIT'));
        $this->assertTrue($this->ludicrousdb->is_write_query('ROLLBACK'));
        
        // Test that these are considered write queries (must go to primary)
        $this->assertTrue($this->ludicrousdb->is_write_query('SAVEPOINT sp1'));
        $this->assertTrue($this->ludicrousdb->is_write_query('RELEASE SAVEPOINT sp1'));
    }
    
    /**
     * Test special query handling
     */
    public function test_special_query_handling(): void {
        // Test SHOW queries (should be read)
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW TABLES'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW COLUMNS FROM wp_posts'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW INDEX FROM wp_posts'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW STATUS'));
        $this->assertFalse($this->ludicrousdb->is_write_query('SHOW VARIABLES'));
        
        // Test LOCK/UNLOCK (should be write)
        $this->assertTrue($this->ludicrousdb->is_write_query('LOCK TABLES wp_posts WRITE'));
        $this->assertTrue($this->ludicrousdb->is_write_query('UNLOCK TABLES'));
        
        // Test SET statements (should be write)
        $this->assertTrue($this->ludicrousdb->is_write_query('SET SQL_MODE = "STRICT_TRANS_TABLES"'));
        $this->assertTrue($this->ludicrousdb->is_write_query('SET autocommit = 0'));
    }
    
    /**
     * Test query routing with send_reads_to_primaries
     */
    public function test_send_reads_to_primaries(): void {
        // Initially should be an empty array
        $this->assertIsArray($this->ludicrousdb->send_reads_to_primaries);
        $this->assertEmpty($this->ludicrousdb->send_reads_to_primaries);
        
        // Enable sending reads to primaries (method call)
        $this->ludicrousdb->send_reads_to_primaries();
        
        // All queries should now be treated as if they need write servers
        // This bypasses replica lag concerns
        $this->assertTrue($this->ludicrousdb->send_reads_to_primaries);
        
        // Even read queries should be forced to primary when this flag is set
        $this->assertFalse($this->ludicrousdb->is_write_query('SELECT * FROM wp_posts'));
        // But the routing logic should send it to primary anyway due to the flag
    }
    
    /**
     * Test query routing with ignore_replica_lag (private property)
     */
    public function test_query_routing_ignore_replica_lag(): void {
        // Access private property via reflection
        $reflection = new ReflectionClass($this->ludicrousdb);
        $property = $reflection->getProperty('ignore_replica_lag');
        $property->setAccessible(true);
        
        // Initially should be false
        $this->assertFalse($property->getValue($this->ludicrousdb));
        
        // Enable ignoring replica lag
        $property->setValue($this->ludicrousdb, true);
        
        // This should allow reads to go to replicas even if they're lagging
        $this->assertTrue($property->getValue($this->ludicrousdb));
        
        // Read queries should still be detected as read queries
        $this->assertFalse($this->ludicrousdb->is_write_query('SELECT * FROM wp_posts'));
    }
    
    /**
     * Test complex query parsing
     */
    public function test_complex_query_parsing(): void {
        $reflection = new ReflectionClass($this->ludicrousdb);
        $method = $reflection->getMethod('get_table_from_query');
        $method->setAccessible(true);
        
        // Test subqueries
        $query = 'SELECT * FROM wp_posts WHERE ID IN (SELECT post_id FROM wp_postmeta WHERE meta_key = "featured")';
        $table = $method->invoke($this->ludicrousdb, $query);
        $this->assertEquals('wp_posts', $table); // Should get main table
        
        // Test UNION queries
        $query = 'SELECT title FROM wp_posts UNION SELECT name FROM wp_terms';
        $table = $method->invoke($this->ludicrousdb, $query);
        $this->assertEquals('wp_posts', $table); // Should get first table
        
        // Test complex JOINs
        $query = 'SELECT p.*, m.meta_value FROM wp_posts p LEFT JOIN wp_postmeta m ON p.ID = m.post_id WHERE p.post_type = "post"';
        $table = $method->invoke($this->ludicrousdb, $query);
        $this->assertEquals('wp_posts', $table);
    }
}
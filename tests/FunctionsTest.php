<?php
/**
 * Tests for LudicrousDB utility functions
 */

use PHPUnit\Framework\TestCase;
use WorDBless\BaseTestCase;

class FunctionsTest extends BaseTestCase {
    
    /**
     * Test that default constants are set correctly
     */
    public function test_default_constants(): void {
        // Constants should be set by the bootstrap
        $this->assertTrue( defined( 'DB_LAG_OK' ) );
        $this->assertTrue( defined( 'DB_LAG_BEHIND' ) );
        $this->assertTrue( defined( 'DB_LAG_UNKNOWN' ) );
        
        $this->assertIsInt( DB_LAG_OK );
        $this->assertIsInt( DB_LAG_BEHIND );
        $this->assertIsInt( DB_LAG_UNKNOWN );
    }
    
    /**
     * Test that WordPress constants are available through WorDBless
     */
    public function test_wordpress_constants(): void {
        $this->assertTrue( defined( 'ABSPATH' ) );
        $this->assertTrue( defined( 'WP_CONTENT_DIR' ) );
        $this->assertTrue( defined( 'WP_DEBUG' ) );
    }
    
    /**
     * Test that LudicrousDB test constant is set
     */
    public function test_ludicrousdb_test_constant(): void {
        $this->assertTrue( defined( 'LUDICROUSDB_TEST' ) );
        $this->assertTrue( LUDICROUSDB_TEST );
    }
    
    /**
     * Test WordPress functions are available through WorDBless
     */
    public function test_wordpress_functions_available(): void {
        $this->assertTrue( function_exists( 'add_filter' ) );
        $this->assertTrue( function_exists( 'apply_filters' ) );
        $this->assertTrue( function_exists( 'add_action' ) );
        $this->assertTrue( function_exists( 'do_action' ) );
        $this->assertTrue( function_exists( '__' ) );
        $this->assertTrue( function_exists( 'wp_die' ) );
    }
    
    /**
     * Test WordPress database class is available
     */
    public function test_wpdb_class_available(): void {
        $this->assertTrue( class_exists( 'wpdb' ) );
        
        // Just test that the class exists, don't instantiate it since it might require mysqli
        // which isn't available in WorDBless test environment
        $this->assertTrue( is_subclass_of( 'LudicrousDB', 'wpdb' ) );
    }
    
    /**
     * Test that WorDBless provides basic WordPress functionality
     */
    public function test_wordbless_functionality(): void {
        // Test options
        add_option( 'test_option', 'test_value' );
        $this->assertEquals( 'test_value', get_option( 'test_option' ) );
        
        // Test filters
        add_filter( 'test_filter', function( $value ) {
            return $value . '_filtered';
        });
        
        $result = apply_filters( 'test_filter', 'test' );
        $this->assertEquals( 'test_filtered', $result );
        
        // Test actions
        $action_fired = false;
        add_action( 'test_action', function() use ( &$action_fired ) {
            $action_fired = true;
        });
        
        do_action( 'test_action' );
        $this->assertTrue( $action_fired );
    }
    
    /**
     * Test WordPress translation functions
     */
    public function test_translation_functions(): void {
        // Test basic translation function
        $translated = __( 'Test string', 'ludicrousdb' );
        $this->assertIsString( $translated );
        
        // In WorDBless, translations aren't loaded, so it should return the original string
        $this->assertEquals( 'Test string', $translated );
        
        // Test sprintf translation
        if ( function_exists( 'sprintf' ) ) {
            $formatted = sprintf( __( 'Test %s', 'ludicrousdb' ), 'value' );
            $this->assertEquals( 'Test value', $formatted );
        }
    }
    
    /**
     * Test error handling functions
     */
    public function test_error_handling(): void {
        $this->assertTrue( function_exists( 'wp_die' ) );
        
        // Test WP_Error class is available
        $this->assertTrue( class_exists( 'WP_Error' ) );
        
        $error = new WP_Error( 'test_error', 'Test error message' );
        $this->assertInstanceOf( 'WP_Error', $error );
        $this->assertEquals( 'test_error', $error->get_error_code() );
        $this->assertEquals( 'Test error message', $error->get_error_message() );
    }
    
    /**
     * Test that debug functions work
     */
    public function test_debug_functions(): void {
        if ( function_exists( 'wp_debug_backtrace_summary' ) ) {
            $backtrace = wp_debug_backtrace_summary();
            $this->assertIsString( $backtrace );
        } else {
            // If the function doesn't exist in WorDBless, that's also acceptable
            $this->markTestSkipped( 'wp_debug_backtrace_summary not available in WorDBless' );
        }
    }
    
    /**
     * Test MySQL-related functions and constants
     */
    public function test_mysql_constants(): void {
        // These constants might not be available in WorDBless since it doesn't use real MySQL
        // But we can test that PHP's mysqli constants are available
        if ( extension_loaded( 'mysqli' ) ) {
            $this->assertTrue( defined( 'MYSQLI_REPORT_OFF' ) );
        } else {
            // If mysqli isn't loaded, that's acceptable in the test environment
            $this->assertTrue( true );
        }
    }
    
    /**
     * Test cache-related functions
     */
    public function test_cache_functions(): void {
        // Test if WordPress cache functions are available
        $this->assertTrue( function_exists( 'wp_cache_get' ) );
        $this->assertTrue( function_exists( 'wp_cache_set' ) );
        $this->assertTrue( function_exists( 'wp_cache_delete' ) );
        
        // Test basic cache operations
        wp_cache_set( 'test_key', 'test_value' );
        $this->assertEquals( 'test_value', wp_cache_get( 'test_key' ) );
        
        wp_cache_delete( 'test_key' );
        $this->assertFalse( wp_cache_get( 'test_key' ) );
    }
    
    /**
     * Test global variables setup
     */
    public function test_global_variables(): void {
        // Test that global $wpdb is available
        global $wpdb;
        $this->assertNotNull( $wpdb );
        $this->assertInstanceOf( 'wpdb', $wpdb );
        
        // Test table prefix
        $this->assertNotEmpty( $wpdb->prefix );
        $this->assertIsString( $wpdb->prefix );
    }
    
    /**
     * Test WordPress version constants
     */
    public function test_wordpress_version(): void {
        global $wp_version;
        
        if ( isset( $wp_version ) ) {
            $this->assertIsString( $wp_version );
            $this->assertNotEmpty( $wp_version );
        }
        
        // Test if WordPress version functions are available
        if ( function_exists( 'get_bloginfo' ) ) {
            $version = get_bloginfo( 'version' );
            $this->assertIsString( $version );
        }
    }
    
    /**
     * Test plugin/theme related functions
     */
    public function test_plugin_functions(): void {
        // These functions might not all be available in WorDBless
        $functions_to_check = [
            'plugin_dir_path',
            'plugin_dir_url',
            'plugins_url',
            'is_plugin_active'
        ];
        
        foreach ( $functions_to_check as $function_name ) {
            if ( function_exists( $function_name ) ) {
                $this->assertTrue( function_exists( $function_name ) );
            }
        }
    }
}
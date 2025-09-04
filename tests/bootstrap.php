<?php
/**
 * PHPUnit bootstrap file for LudicrousDB
 */

// Autoload vendor dependencies
use WorDBless\Load;

require_once __DIR__ . '/../vendor/autoload.php';

// Define constants
if ( ! defined( 'LUDICROUSDB_TEST' ) ) {
    define( 'LUDICROUSDB_TEST', true );
}

if ( ! defined( 'WP_USE_THEMES' ) ) {
	define('WP_USE_THEMES', false);
}

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../wordpress/' );
}
if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', 'development' );
}

// Set up custom error handler to suppress wp_is_block_theme notices during WorDBless loading
set_error_handler(function($severity, $message, $file, $line) {
    // Suppress wp_is_block_theme error notices that occur during test bootstrap
    if ( str_contains( $message, 'wp_is_block_theme was called' ) ) {
        return true; // Suppress this error
    }
    return false; // Let other errors through to default handler
});

// Load WorDBless
Load::load();

// Restore default error handler
restore_error_handler();

// Include LudicrousDB functions
require_once __DIR__ . '/../ludicrousdb/includes/functions.php';

// Set default constants
ldb_default_constants();

// Now we can include the LudicrousDB class since wpdb is available through WorDBless
require_once __DIR__ . '/../ludicrousdb/includes/class-ludicrousdb.php';
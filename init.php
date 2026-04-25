<?php
/**
 * CHED Compliance Repository - Central Initialization
 * 
 * This file should be included at the top of all main PHP files
 * to ensure consistent performance and security settings.
 */

if (!defined('CHED_APP')) {
    define('CHED_APP', true);
}

// Load performance and security module
require_once __DIR__ . '/performance.php';

// Start GZIP compression before any output
perf_gzip_start();

// Database constants are defined in config.php
// We can use perf_db() for cached queries after config is loaded
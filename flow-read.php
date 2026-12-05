<?php 
/**
 * Plugin Name: FlowRead – Smart Reading Experience for Websites
 * Description: Reading progress bar, article read time, word counter and free AI voice narration (text to speech) for your posts.
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: sydurrahman
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: flowread
 * Domain Path: /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

/**
 * Require Composer autoloader
 */
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Initialize the main plugin
 * 
 * @return \FlowRead\Plugin
 */
function flowread() {
    return \FlowRead\Plugin::instance();
}

// Kick-off the plugin
flowread();
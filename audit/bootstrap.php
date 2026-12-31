<?php

/**
 * Theatrum Audit — local-only `wp audit` and `wp patterns nesting` tooling.
 *
 * Loaded by the main plugin file when this folder exists; deploys strip the whole folder.
 *
 * @package theatrum-design
 */

// Exit if accessed directly
if ( ! defined('ABSPATH')) {
  exit;
}

// THEATRUM_AUDIT_DIR and THEATRUM_AUDIT_OUTPUT are read by theatrum-notion — keep the names.
define('THEATRUM_AUDIT_DIR', plugin_dir_path(__FILE__));

// Screenshots stay outside the plugin: PNG output is hundreds of MB of audit artifact.
define('THEATRUM_AUDIT_OUTPUT', ABSPATH . '.audit/breakpoints');
define('THEATRUM_AUDIT_NODE_MODULES', THEATRUM_AUDIT_DIR . 'node_modules');

// Renders one pattern in isolation at ?ctpattern=<id>; self-guards on *.local hosts.
require_once THEATRUM_AUDIT_DIR . 'inc/preview.php';

// Builds capture entries from the database + config.json.
require_once THEATRUM_AUDIT_DIR . 'inc/manifest.php';

// `wp audit doctor|manifest|capture|scan|report|run` (self-guards on WP_CLI)
require_once THEATRUM_AUDIT_DIR . 'inc/cli.php';

// Builds the wp_block reference graph for the nesting audit.
require_once THEATRUM_AUDIT_DIR . 'inc/nesting.php';

// `wp patterns nesting` (self-guards on WP_CLI)
require_once THEATRUM_AUDIT_DIR . 'inc/cli-nesting.php';

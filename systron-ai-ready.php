<?php
/**
 * Plugin Name: Systron AI Ready
 * Plugin URI: https://systron.net/plugins/systron-ai-ready/
 * Description: Local technical and editorial readiness audits, prioritized recommendations, crawler controls and optional AI discovery.
 * Version: 2.0.7
 * Author: Systron Micronix Pvt. Ltd.
 * Author URI: https://www.systron.net/
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: systron-ai-ready
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) exit;
define('SYSTAIRE_PLUGIN_FILE',__FILE__);
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/migration.php';
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/core.php';
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/content.php';
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/audit.php';
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/analytics.php';
require_once plugin_dir_path(SYSTAIRE_PLUGIN_FILE).'includes/admin.php';
SYSTAIRE_Core::init();
SYSTAIRE_Content::init();
SYSTAIRE_Admin::init();
SYSTAIRE_Analytics::init();
register_activation_hook(__FILE__, ['SYSTAIRE_Core','activate']);
register_deactivation_hook(__FILE__, ['SYSTAIRE_Core','deactivate']);

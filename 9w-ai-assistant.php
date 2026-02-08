<?php
/**
 * Plugin Name: 9W AI Writing Assistant
 * Plugin URI:  https://9wdigital.com
 * Description: AI-powered writing assistant and spell checker for WordPress Classic Editor.
 * Version:     1.0.0
 * Author:      David Brabyn - 9W
 * Author URI:  https://9wdigital.com
 * Text Domain: 9w-ai-assistant
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License:     Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'NWAI_VERSION', '1.0.0' );
define( 'NWAI_PLUGIN_FILE', __FILE__ );
define( 'NWAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NWAI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'NWAI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Minimum PHP version check.
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( '9W AI Writing Assistant requires PHP 8.0 or higher. Your server is running PHP ' . PHP_VERSION . '.', '9w-ai-assistant' );
		echo '</p></div>';
	} );
	return;
}

// Core plugin class (always loaded — handles textdomain + activation hooks).
require_once NWAI_PLUGIN_DIR . 'includes/class-plugin.php';

// Feature classes are needed in admin and during WP Cron (for scheduled + single-post spell checks).
if ( is_admin() || wp_doing_cron() ) {
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-provider-interface.php';
	require_once NWAI_PLUGIN_DIR . 'includes/class-ai-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-mock-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-gemini-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-groq-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-mistral-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-openai-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-anthropic-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-deepseek-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/providers/class-openrouter-provider.php';
	require_once NWAI_PLUGIN_DIR . 'includes/class-ai-router.php';
	require_once NWAI_PLUGIN_DIR . 'includes/site-profile/class-site-profile.php';
	require_once NWAI_PLUGIN_DIR . 'includes/site-profile/class-style-guide.php';
	require_once NWAI_PLUGIN_DIR . 'includes/site-profile/class-style-analyzer.php';
	require_once NWAI_PLUGIN_DIR . 'includes/writing-assistant/class-field-detector.php';
	require_once NWAI_PLUGIN_DIR . 'includes/writing-assistant/class-context-builder.php';
	require_once NWAI_PLUGIN_DIR . 'includes/writing-assistant/class-ajax-handler.php';
	require_once NWAI_PLUGIN_DIR . 'includes/writing-assistant/class-bulk-ajax-handler.php';
	require_once NWAI_PLUGIN_DIR . 'includes/spell-checker/class-crawler.php';
	require_once NWAI_PLUGIN_DIR . 'includes/spell-checker/class-spell-check.php';
	require_once NWAI_PLUGIN_DIR . 'includes/spell-checker/class-scheduler.php';
	require_once NWAI_PLUGIN_DIR . 'includes/spell-checker/class-dashboard-widget.php';
	require_once NWAI_PLUGIN_DIR . 'includes/spell-checker/class-post-save-handler.php';
	require_once NWAI_PLUGIN_DIR . 'includes/class-settings.php';
}

// Auto-updates via GitHub.
require_once NWAI_PLUGIN_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
$nwai_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
	'https://github.com/dbrabyn/9w-ai-assistant/',
	__FILE__,
	'9w-ai-assistant'
);
$nwai_update_checker->setBranch( 'main' );

// Boot the plugin.
NWAI\Plugin::get_instance();

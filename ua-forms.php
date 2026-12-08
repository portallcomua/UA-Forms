<?php
/**
 * Plugin Name: UA Forms
 * Plugin URI: https://uaserver.pp.ua/
 * Description: Visual form builder, reusable templates, secure submissions and Pro features.
 * Version: 2.0.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-forms
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'UAF_VERSION', '2.0.0' );
define( 'UAF_FILE', __FILE__ );
define( 'UAF_PATH', plugin_dir_path( __FILE__ ) );
define( 'UAF_URL', plugin_dir_url( __FILE__ ) );

require_once UAF_PATH . 'includes/class-uaf-i18n.php';
require_once UAF_PATH . 'includes/class-uaf-integrations.php';
require_once UAF_PATH . 'includes/class-uaf-schema.php';
require_once UAF_PATH . 'includes/class-uaf-templates.php';
require_once UAF_PATH . 'includes/class-uaf-mailer.php';
require_once UAF_PATH . 'includes/class-uaf-renderer.php';
require_once UAF_PATH . 'includes/class-uaf-subscriptions.php';
require_once UAF_PATH . 'includes/class-uaf-builder.php';
require_once UAF_PATH . 'includes/class-uaf-widget.php';

require_once UAF_PATH . 'includes/class-uaf-admin.php';
require_once UAF_PATH . 'includes/class-uaf-admin-promo.php';
if ( file_exists( UAF_PATH . 'includes/class-uaf-paybox.php' ) ) {
	require_once UAF_PATH . 'includes/class-uaf-paybox.php';
}

add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( 'UAF_PayBox' ) ) {
			UAF_PayBox::boot();
		}
		UAF_Subscriptions::boot();
		UA_Forms::instance();
	}
);

register_activation_hook( __FILE__, array( 'UAF_Subscriptions', 'install' ) );

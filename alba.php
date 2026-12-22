<?php
/**
 * Plugin Name: Alba Multilingual
 * Plugin URI: https://www.madsbott.com
 * Description: Lightweight multilingual plugin: language URLs, translation editor, XLIFF, translator role, per-language sitemaps and WPML import.
 * Version: 0.13.0
 * Author: Mads
 * Author URI: https://www.madsbott.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: alba-multilingual
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires at least: 5.9
 */

if (!defined('ABSPATH')) {
	exit;
}

// Only one copy may run: the old "Mads Multilang" (constant MML_VERSION) or another copy of Alba (e.g. folder "alba" from GitHub and
// "alba-multilingual" from wordpress.org) uses the same data. This copy then does not load; if it has just been activated,
// the other copy is deactivated (data is kept). Functions are declared in includes/functions.php so that this file can stop here.
if (defined('MML_VERSION') || defined('ALBA_VERSION')) {
	add_action('activated_plugin', function ($plugin) {
		if ($plugin !== plugin_basename(__FILE__)) {
			return;
		}
		$others = array_filter((array) get_option('active_plugins', []), function ($p) use ($plugin) {
			return $p !== $plugin && in_array(basename($p), ['mads-multilang.php', 'alba.php'], true);
		});
		if ($others) {
			deactivate_plugins($others, true);
		}
	});
	add_action('admin_notices', function () {
		echo '<div class="notice notice-warning"><p><strong>Alba:</strong> ' . esc_html__('Another copy of Alba (or the old "Mads Multilang") is active. Please deactivate it and then activate this one. Settings and translations are kept.', 'alba-multilingual') . '</p></div>';
	});
	return;
}

define('ALBA_VERSION', '0.13.0');
define('ALBA_FILE', __FILE__);
define('ALBA_DIR', plugin_dir_path(__FILE__));
define('ALBA_URL', plugin_dir_url(__FILE__));

require_once ALBA_DIR . 'includes/functions.php';
require_once ALBA_DIR . 'includes/class-alba-i18n.php';
require_once ALBA_DIR . 'includes/class-alba-migrate.php';
require_once ALBA_DIR . 'includes/class-alba-core.php';
require_once ALBA_DIR . 'includes/class-alba-frontend.php';
require_once ALBA_DIR . 'includes/class-alba-admin.php';
require_once ALBA_DIR . 'includes/class-alba-strings.php';
require_once ALBA_DIR . 'includes/class-alba-terms.php';
require_once ALBA_DIR . 'includes/class-alba-po.php';
require_once ALBA_DIR . 'includes/class-alba-blocks.php';
require_once ALBA_DIR . 'includes/class-alba-switcher-block.php';
require_once ALBA_DIR . 'includes/class-alba-editor.php';
require_once ALBA_DIR . 'includes/class-alba-cache.php';
require_once ALBA_DIR . 'includes/class-alba-dashboard.php';
require_once ALBA_DIR . 'includes/class-alba-detect.php';
require_once ALBA_DIR . 'includes/class-alba-glossary.php';
require_once ALBA_DIR . 'includes/class-alba-mt.php';
require_once ALBA_DIR . 'includes/class-alba-log.php';
require_once ALBA_DIR . 'includes/class-alba-xliff.php';
require_once ALBA_DIR . 'includes/class-alba-areas.php';
require_once ALBA_DIR . 'includes/class-alba-roles.php';
require_once ALBA_DIR . 'includes/class-alba-seo.php';
require_once ALBA_DIR . 'includes/class-alba-workflow.php';
require_once ALBA_DIR . 'includes/class-alba-bulk.php';
require_once ALBA_DIR . 'includes/class-alba-forms.php';
require_once ALBA_DIR . 'includes/class-alba-media.php';
require_once ALBA_DIR . 'includes/class-alba-wpml.php';
// Own updater (GitHub/JSON). The file is missing in the wordpress.org build; wordpress.org handles updates there.
if (file_exists(ALBA_DIR . 'includes/class-alba-updater.php')) {
	require_once ALBA_DIR . 'includes/class-alba-updater.php';
}

// Deleting another copy of Alba must not delete the data that this copy uses
add_filter('pre_option_alba_uninstall', function ($value) {
	return defined('WP_UNINSTALL_PLUGIN') && WP_UNINSTALL_PLUGIN !== plugin_basename(__FILE__) ? 'keep' : $value;
});

if (class_exists('ALBA_Updater')) {
	new ALBA_Updater();
}

new ALBA_I18n();

add_action('plugins_loaded', function () {
	ALBA_Migrate::maybe_run();
	alba()->boot();
	new ALBA_Roles(alba());
	new ALBA_Workflow(alba());
	new ALBA_Forms(alba());   // before the strings: sets the language from the referer for AJAX/REST submissions
	new ALBA_Editor(alba());
	new ALBA_Frontend(alba());
	new ALBA_Terms(alba());
	new ALBA_Strings(alba());
	new ALBA_Po(alba());
	new ALBA_Blocks(alba());
	new ALBA_Switcher_Block(alba());
	new ALBA_Dashboard(alba());
	new ALBA_Detect(alba());
	new ALBA_Areas(alba());
	new ALBA_Seo(alba());
	new ALBA_Media(alba());
	if (is_admin()) {
		new ALBA_Glossary(alba());
		new ALBA_MT(alba());
		new ALBA_Bulk(alba());
		new ALBA_Wpml(alba());
		new ALBA_Log(alba());
		new ALBA_Xliff(alba());
		new ALBA_Cache(alba());
		new ALBA_Admin(alba());
	}
}, 1);

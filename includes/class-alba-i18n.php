<?php
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Translations: loads the text domain "alba-multilingual" (folder languages/) and provides the JavaScript files with their texts.
 * Source texts are English; the German translation is included as alba-multilingual-de_DE.mo.
 */
class ALBA_I18n {
	public function __construct() {
		add_action('init', [$this, 'load'], 0);
		add_action('init', [$this, 'register'], 1);
	}

	public function load() {
		load_plugin_textdomain('alba-multilingual', false, dirname(plugin_basename(ALBA_FILE)) . '/languages');
	}

	/** Script handle "alba-i18n": sets window.albaI18n (English text => translated text) for assets/*.js */
	public function register() {
		wp_register_script('alba-i18n', false, [], ALBA_VERSION, false);
		wp_add_inline_script('alba-i18n', 'window.albaI18n = ' . wp_json_encode($this->js()) . ';', 'after');
	}

	/** Inline JavaScript for admin pages, printed in the footer */
	public static function script($js) {
		if (!wp_script_is('alba-inline', 'registered')) {
			wp_register_script('alba-inline', false, [], ALBA_VERSION, true);
		}
		wp_enqueue_script('alba-inline');
		wp_add_inline_script('alba-inline', trim($js));
	}

	private function js() {
		return [
			__('Choose image', 'alba-multilingual') => __('Choose image', 'alba-multilingual'),
			__('Nothing to translate.', 'alba-multilingual') => __('Nothing to translate.', 'alba-multilingual'),
			__('Suggestions inserted, please check and save.', 'alba-multilingual') => __('Suggestions inserted, please check and save.', 'alba-multilingual'),
			__('Error.', 'alba-multilingual') => __('Error.', 'alba-multilingual'),
			__('Network error.', 'alba-multilingual') => __('Network error.', 'alba-multilingual'),
			__('Language switcher', 'alba-multilingual') => __('Language switcher', 'alba-multilingual'),
			__('Appearance', 'alba-multilingual') => __('Appearance', 'alba-multilingual'),
			__('List of links', 'alba-multilingual') => __('List of links', 'alba-multilingual'),
			__('Dropdown (select field)', 'alba-multilingual') => __('Dropdown (select field)', 'alba-multilingual'),
			__('Dropdown menu (submenu)', 'alba-multilingual') => __('Dropdown menu (submenu)', 'alba-multilingual'),
			__('Label', 'alba-multilingual') => __('Label', 'alba-multilingual'),
			__('Language name (full)', 'alba-multilingual') => __('Language name (full)', 'alba-multilingual'),
			__('Abbreviation (DE)', 'alba-multilingual') => __('Abbreviation (DE)', 'alba-multilingual'),
			__('Hide current language', 'alba-multilingual') => __('Hide current language', 'alba-multilingual'),
			__('Hide languages without translation', 'alba-multilingual') => __('Hide languages without translation', 'alba-multilingual'),
			__('Only affects the frontend, not this preview.', 'alba-multilingual') => __('Only affects the frontend, not this preview.', 'alba-multilingual'),
			__('Links or a dropdown for switching the language.', 'alba-multilingual') => __('Links or a dropdown for switching the language.', 'alba-multilingual'),
			__('Language', 'alba-multilingual') => __('Language', 'alba-multilingual'),
			__('Fetching suggestion …', 'alba-multilingual') => __('Fetching suggestion …', 'alba-multilingual'),
			__('No suggestion:', 'alba-multilingual') => __('No suggestion:', 'alba-multilingual'),
			__('Apply', 'alba-multilingual') => __('Apply', 'alba-multilingual'),
			__('Discard', 'alba-multilingual') => __('Discard', 'alba-multilingual'),
			__('Unknown error.', 'alba-multilingual') => __('Unknown error.', 'alba-multilingual'),
			__('The service is not reachable.', 'alba-multilingual') => __('The service is not reachable.', 'alba-multilingual'),
			/* translators: 1: translated count, 2: total count */ __('%1$s of %2$s translated', 'alba-multilingual') => /* translators: 1: translated count, 2: total count */ __('%1$s of %2$s translated', 'alba-multilingual'),
			/* translators: %s: name of the translation service */ __('Automatic suggestion (%s) – please check:', 'alba-multilingual') => /* translators: %s: name of the translation service */ __('Automatic suggestion (%s) – please check:', 'alba-multilingual'),
			__('Languages', 'alba-multilingual') => __('Languages', 'alba-multilingual'),
			__('Show block only in these languages. Nothing selected: in all languages.', 'alba-multilingual') => __('Show block only in these languages. Nothing selected: in all languages.', 'alba-multilingual'),
		];
	}
}

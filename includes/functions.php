<?php
if (!defined('ABSPATH')) {
	exit;
}

function alba() {
	return ALBA_Core::instance();
}

// Template functions for themes
function alba_current_lang() {
	return alba()->lang;
}

function alba_get_translation($post_id, $lang) {
	return alba()->translation((int) $post_id, $lang);
}

function alba_get_term_translation($term_id, $lang) {
	return alba()->terms ? alba()->terms->translation((int) $term_id, $lang) : 0;
}

function alba_switcher($args = []) {
	return alba()->frontend ? alba()->frontend->render($args) : '';
}

<?php
if (!defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Table names come from $wpdb or a fixed helper; every value goes through $wpdb->prepare().

/**
 * WPML importer: takes over existing WPML data from the icl_* tables (also when the WPML plugin is deactivated or deleted,
 * as long as the tables are still in the database).
 *
 *  Settings   languages (name, locale), default language, translatable content types and taxonomies
 *  Posts      language and translation group per post (_alba_lang, _alba_group); "translation needs update" from WPML is kept as outdated
 *  Terms      language and group per category/tag/taxonomy term
 *  Menus      assignment of menus per language (Settings > Search, Comments & Menus)
 *  Media      alt text, title, caption, description and different image file of translated media (on the original media item)
 *  Strings    string translations (strings; effective for theme/plugin texts, page titles, tagline and widget titles)
 * No posts are created or deleted; the import steps are repeatable. A dry run only counts.
 */
class ALBA_Wpml {
	const PAGE = 'alba-wpml';
	const BATCH = 200;

	private $core;
	private $dry = false;

	public function __construct(ALBA_Core $core) {
		$this->core = $core;
		$core->wpml = $this;
		if (is_admin()) {
			add_action('admin_menu', [$this, 'menu'], 30);
			add_action('wp_ajax_alba_wpml_step', [$this, 'ajax']);
		}
	}

	/* ---------------------------------------------------------------
	 * Tabellen
	 * ------------------------------------------------------------- */

	private function tn($n) {
		global $wpdb;
		return $wpdb->prefix . $n;
	}

	private function has($n) {
		global $wpdb;
		$t = $this->tn($n);
		return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t;
	}

	public function available() {
		return $this->has('icl_translations');
	}

	public function menu() {
		if ($this->available()) {
			add_submenu_page(ALBA_Dashboard::SLUG, __('WPML import', 'alba-multilingual'), __('WPML import', 'alba-multilingual'), 'manage_options', self::PAGE, [$this, 'page']);
		}
	}

	private function settings() {
		$s = get_option('icl_sitepress_settings');
		return is_array($s) ? $s : [];
	}

	/* ---------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------- */

	public function analyse() {
		global $wpdb;
		$t = $this->tn('icl_translations');
		$out = ['types' => [], 'langs' => [], 'strings' => 0, 'string_tr' => 0, 'warn' => []];
		foreach ((array) $wpdb->get_results("SELECT element_type, COUNT(*) n FROM {$t} GROUP BY element_type", ARRAY_A) as $r) {
			$out['types'][$r['element_type']] = (int) $r['n'];
		}
		foreach ((array) $wpdb->get_results("SELECT language_code, COUNT(*) n FROM {$t} GROUP BY language_code", ARRAY_A) as $r) {
			$out['langs'][$r['language_code']] = (int) $r['n'];
		}
		if ($this->has('icl_strings') && $this->has('icl_string_translations')) {
			$out['strings'] = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $this->tn('icl_strings'));
			$out['string_tr'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . $this->tn('icl_string_translations') . " WHERE value <> ''");
		}
		$s = $this->settings();
		$neg = isset($s['language_negotiation_type']) ? (int) $s['language_negotiation_type'] : 1;
		if ($neg === 2) {
			$out['warn'][] = __('WPML uses a separate domain per language. Alba uses language directories (/en/). The data can be imported, but the URLs change.', 'alba-multilingual');
		} elseif ($neg === 3) {
			$out['warn'][] = __('WPML uses the ?lang= parameter. Alba uses language directories (/en/); the URLs change.', 'alba-multilingual');
		}
		if (!empty($s['urls']['directory_for_default_language'])) {
			$out['warn'][] = __('WPML also puts a directory in front of the default language. In Alba the default language has no prefix; the URLs of the default language change.', 'alba-multilingual');
		}
		return $out;
	}

	public function page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Not allowed.', 'alba-multilingual'));
		}
		$a = $this->analyse();
		$s = $this->settings();
		$def = isset($s['default_language']) ? $s['default_language'] : '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html__('WPML import', 'alba-multilingual'); ?></h1>
			<div class="notice notice-warning inline"><p><strong><?php echo esc_html__('Create a database backup before importing.', 'alba-multilingual'); ?></strong> <?php echo esc_html__('The "Dry run" only counts; nothing is written.', 'alba-multilingual'); ?></p></div>
			<p><?php echo esc_html__('Found: default language in WPML', 'alba-multilingual'); ?> <strong><?php echo esc_html($def ?: '?'); ?></strong><?php echo esc_html__(', languages:', 'alba-multilingual'); ?> <?php echo esc_html(implode(', ', array_map(function ($k, $v) { return $k . ' (' . $v . ')'; }, array_keys($a['langs']), $a['langs']))); ?>.</p>
			<table class="widefat striped" style="max-width:520px"><thead><tr><th><?php echo esc_html__('Content type', 'alba-multilingual'); ?></th><th><?php echo esc_html__('Entries', 'alba-multilingual'); ?></th></tr></thead><tbody>
				<?php foreach ($a['types'] as $k => $n) : ?><tr><td><?php echo esc_html($k); ?></td><td><?php echo (int) $n; ?></td></tr><?php endforeach; ?>
				<tr><td><?php echo esc_html__('String translations (strings)', 'alba-multilingual'); ?></td><td><?php echo (int) $a['string_tr']; ?> (<?php echo esc_html__('of', 'alba-multilingual'); ?> <?php echo (int) $a['strings']; ?> <?php echo esc_html__('strings', 'alba-multilingual'); ?>)</td></tr>
			</tbody></table>
			<?php foreach ($a['warn'] as $w) : ?><div class="notice notice-info inline"><p><?php echo esc_html($w); ?></p></div><?php endforeach; ?>
			<p style="margin-top:14px">
				<label><input type="checkbox" id="alba-w-dry" checked> <?php echo esc_html__('Dry run (write nothing)', 'alba-multilingual'); ?></label><br>
				<label><input type="checkbox" id="alba-w-over"> <?php echo esc_html__('overwrite content that is already assigned', 'alba-multilingual'); ?></label><br>
				<label><input type="checkbox" id="alba-w-lang" checked> <?php echo esc_html__('Import languages, default language, content types and taxonomies', 'alba-multilingual'); ?></label>
			</p>
			<p><button class="button button-primary" id="alba-w-go"><?php echo esc_html__('Start import', 'alba-multilingual'); ?></button></p>
			<table class="widefat striped" id="alba-w-tab" style="max-width:760px;display:none"><thead><tr><th><?php echo esc_html__('Step', 'alba-multilingual'); ?></th><th><?php echo esc_html__('Result', 'alba-multilingual'); ?></th></tr></thead><tbody></tbody></table>
			<?php ob_start(); ?>
			(function () {
				var steps = [['settings', <?php echo wp_json_encode(__('Settings', 'alba-multilingual')); ?>], ['posts', <?php echo wp_json_encode(__('Posts and pages', 'alba-multilingual')); ?>], ['terms', <?php echo wp_json_encode(__('Terms (categories, tags …)', 'alba-multilingual')); ?>], ['menus', <?php echo wp_json_encode(__('Menus', 'alba-multilingual')); ?>], ['media', <?php echo wp_json_encode(__('Media', 'alba-multilingual')); ?>], ['strings', <?php echo wp_json_encode(__('Strings', 'alba-multilingual')); ?>]];
				var go = document.getElementById('alba-w-go'), tab = document.getElementById('alba-w-tab'), body = tab.querySelector('tbody');
				var ajax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, nonce = <?php echo wp_json_encode(wp_create_nonce('alba_wpml')); ?>;
				function call(step, cursor, opts) {
					var fd = new FormData();
					fd.append('action', 'alba_wpml_step'); fd.append('nonce', nonce); fd.append('step', step); fd.append('cursor', cursor);
					Object.keys(opts).forEach(function (k) { fd.append(k, opts[k] ? '1' : '0'); });
					return fetch(ajax, {method: 'POST', credentials: 'same-origin', body: fd}).then(function (r) { return r.json(); });
				}
				go.addEventListener('click', function () {
					var opts = {dry: document.getElementById('alba-w-dry').checked, over: document.getElementById('alba-w-over').checked, lang: document.getElementById('alba-w-lang').checked};
					if (!opts.dry && !confirm(<?php echo wp_json_encode(__('Really import? Please create a database backup first.', 'alba-multilingual')); ?>)) { return; }
					go.disabled = true; tab.style.display = ''; body.innerHTML = '';
					var i = 0;
					(function next() {
						if (i >= steps.length) { var tr = document.createElement('tr'); tr.innerHTML = '<td colspan="2"><strong>' + (opts.dry ? <?php echo wp_json_encode(__('Dry run finished. To import, untick "Dry run".', 'alba-multilingual')); ?> : <?php echo wp_json_encode(__('Import finished. Please check pages and translations and re-save the permalinks (Settings > Permalinks).', 'alba-multilingual')); ?>) + '</strong></td>'; body.appendChild(tr); go.disabled = false; return; }
						var st = steps[i], tr = document.createElement('tr'), td = document.createElement('td'), res = document.createElement('td');
						td.textContent = st[1]; res.textContent = <?php echo wp_json_encode(__('running …', 'alba-multilingual')); ?>; tr.appendChild(td); tr.appendChild(res); body.appendChild(tr);
						var sum = {}, lines = [];
						(function loop(cursor) {
							call(st[0], cursor, opts).then(function (j) {
								if (!j || !j.success) { res.textContent = '✗ ' + (j && j.data ? j.data : <?php echo wp_json_encode(__('Error', 'alba-multilingual')); ?>); res.style.color = '#b32d2e'; go.disabled = false; return; }
								var d = j.data;
								Object.keys(d.n || {}).forEach(function (k) { sum[k] = (sum[k] || 0) + d.n[k]; });
								(d.notes || []).forEach(function (n) { if (lines.indexOf(n) < 0) { lines.push(n); } });
								res.textContent = Object.keys(sum).map(function (k) { return k + ': ' + sum[k]; }).join(' · ') || '…';
								if (d.done) { if (lines.length) { res.textContent += ' — ' + lines.join(' ') ; } res.textContent = '✓ ' + res.textContent; i++; next(); } else { loop(d.cursor); }
							}).catch(function () { res.textContent = '✗ ' + <?php echo wp_json_encode(__('Network error', 'alba-multilingual')); ?>; res.style.color = '#b32d2e'; go.disabled = false; });
						})(0);
					})();
				});
			})();
			<?php ALBA_I18n::script(ob_get_clean()); ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------- */

	public function ajax() {
		check_ajax_referer('alba_wpml', 'nonce');
		if (!current_user_can('manage_options') || !$this->available()) {
			wp_send_json_error(__('Not allowed or no WPML data found.', 'alba-multilingual'));
		}
		@set_time_limit(120);
		$step = isset($_POST['step']) ? sanitize_key(wp_unslash($_POST['step'])) : '';
		$cursor = isset($_POST['cursor']) ? (int) $_POST['cursor'] : 0;
		$opts = [
			'dry'  => !empty($_POST['dry']) && $_POST['dry'] === '1',
			'over' => !empty($_POST['over']) && $_POST['over'] === '1',
			'lang' => !empty($_POST['lang']) && $_POST['lang'] === '1',
		];
		$r = $this->run($step, $cursor, $opts);
		if (is_string($r)) {
			wp_send_json_error($r);
		}
		wp_send_json_success($r);
	}

	/** One step/batch. Returns: error text or ['done'=>bool, 'cursor'=>int, 'n'=>[…], 'notes'=>[…]] */
	public function run($step, $cursor, array $o) {
		$this->dry = !empty($o['dry']);
		if ($this->dry && $step !== 'settings' && !empty($o['lang'])) {
			// Nothing was saved in the settings step: apply languages and types in memory so that the dry run counts correctly
			$this->step_settings($o);
		}
		switch ($step) {
			case 'settings':
				return $this->step_settings($o);
			case 'posts':
				return $this->step_posts($cursor, $o);
			case 'terms':
				return $this->step_terms($cursor, $o);
			case 'menus':
				return $this->step_menus($o);
			case 'media':
				return $this->step_media($cursor, $o);
			case 'strings':
				return $this->step_strings($cursor, $o);
		}
		return __('Unknown step.', 'alba-multilingual');
	}

	private function res($done, $cursor, array $n, array $notes = []) {
		return ['done' => $done, 'cursor' => $cursor, 'n' => $n, 'notes' => $notes];
	}

	/* ---------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------- */

	private function step_settings(array $o) {
		global $wpdb;
		$c = $this->core;
		$n = [__('New languages', 'alba-multilingual') => 0, __('Content types', 'alba-multilingual') => 0, __('Taxonomies', 'alba-multilingual') => 0];
		$notes = [];
		if (empty($o['lang'])) {
			return $this->res(true, 0, [__('skipped', 'alba-multilingual') => 1], [__('Not selected: languages and types are not adjusted.', 'alba-multilingual')]);
		}
		$langs = get_option('alba_languages');
		$langs = is_array($langs) ? $langs : [];
		if ($this->has('icl_languages')) {
			$rows = (array) $wpdb->get_results('SELECT code, english_name, default_locale FROM ' . $this->tn('icl_languages') . ' WHERE active = 1', ARRAY_A);
			$loc = [];
			if ($this->has('icl_locale_map')) {
				foreach ((array) $wpdb->get_results('SELECT code, locale FROM ' . $this->tn('icl_locale_map'), ARRAY_A) as $r) {
					$loc[$r['code']] = $r['locale'];
				}
			}
			$names = [];
			if ($this->has('icl_languages_translations')) {
				foreach ((array) $wpdb->get_results('SELECT language_code, name FROM ' . $this->tn('icl_languages_translations') . ' WHERE language_code = display_language_code', ARRAY_A) as $r) {
					$names[$r['language_code']] = $r['name'];
				}
			}
			foreach ($rows as $r) {
				$code = sanitize_key($r['code']);
				if ($code === '' || isset($langs[$code])) {
					continue;
				}
				$locale = isset($loc[$r['code']]) && $loc[$r['code']] !== '' ? $loc[$r['code']] : (string) $r['default_locale'];
				$langs[$code] = ['name' => isset($names[$r['code']]) && $names[$r['code']] !== '' ? $names[$r['code']] : (string) $r['english_name'], 'locale' => $locale];
				$n[__('New languages', 'alba-multilingual')]++;
			}
		}
		$s = $this->settings();
		$def = isset($s['default_language']) ? sanitize_key($s['default_language']) : '';
		if (!$this->dry) {
			if ($langs) {
				update_option('alba_languages', $langs);
			}
			if ($def !== '' && isset($langs[$def])) {
				update_option('alba_default', $def);
			}
		}
		if ($def !== '') {
			$notes[] = __('Default language: ', 'alba-multilingual') . $def . '.';
		}

		$pt = get_option('alba_post_types');
		$pt = is_array($pt) && $pt ? array_values($pt) : ['post', 'page'];
		$tx = get_option('alba_taxonomies');
		$tx = is_array($tx) ? array_values($tx) : [];
		foreach ((array) $wpdb->get_col('SELECT DISTINCT element_type FROM ' . $this->tn('icl_translations')) as $et) {
			if (strpos($et, 'post_') === 0) {
				$name = substr($et, 5);
				$po = get_post_type_object($name);
				if ($po && $po->public && !in_array($name, ['attachment'], true) && !in_array($name, $pt, true)) {
					$pt[] = $name;
					$n[__('Content types', 'alba-multilingual')]++;
				}
			} elseif (strpos($et, 'tax_') === 0) {
				$name = substr($et, 4);
				$to = get_taxonomy($name);
				if ($to && $to->public && $name !== 'nav_menu' && !in_array($name, $tx, true)) {
					$tx[] = $name;
					$n[__('Taxonomies', 'alba-multilingual')]++;
				}
			}
		}
		if (!$this->dry) {
			update_option('alba_post_types', $pt);
			if ($tx) {
				update_option('alba_taxonomies', $tx);
			}
		}
		$c->post_types = $pt;
		$c->taxonomies = $tx ?: $c->taxonomies;
		$c->langs = $langs ?: $c->langs;
		if ($def !== '' && isset($c->langs[$def])) {
			$c->default = $def;
		}
		return $this->res(true, 0, $n, $notes);
	}

	/* ---------------------------------------------------------------
	 * Posts
	 * ------------------------------------------------------------- */

	private function needs_update_ids(array $tids) {
		global $wpdb;
		if (!$tids || !$this->has('icl_translation_status')) {
			return [];
		}
		$in = implode(',', array_map('intval', $tids));
		return array_map('intval', (array) $wpdb->get_col('SELECT translation_id FROM ' . $this->tn('icl_translation_status') . " WHERE needs_update = 1 AND translation_id IN ({$in})"));
	}

	private function step_posts($cursor, array $o) {
		global $wpdb;
		$c = $this->core;
		$t = $this->tn('icl_translations');
		$rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE element_type LIKE %s AND element_type <> 'post_attachment' AND translation_id > %d ORDER BY translation_id ASC LIMIT %d", $wpdb->esc_like('post_') . '%', $cursor, self::BATCH), ARRAY_A);
		$n = [__('assigned', 'alba-multilingual') => 0, __('skipped', 'alba-multilingual') => 0, __('Language missing', 'alba-multilingual') => 0, __('Post missing', 'alba-multilingual') => 0, __('outdated', 'alba-multilingual') => 0];
		$upd = $this->needs_update_ids(wp_list_pluck($rows, 'translation_id'));
		$last = $cursor;
		$done = [];
		foreach ($rows as $r) {
			$last = (int) $r['translation_id'];
			$id = (int) $r['element_id'];
			$lang = sanitize_key((string) $r['language_code']);
			if (!$lang || !isset($c->langs[$lang])) {
				$n[__('Language missing', 'alba-multilingual')]++;
				continue;
			}
			if (!get_post($id)) {
				$n[__('Post missing', 'alba-multilingual')]++;
				continue;
			}
			if (!$o['over'] && metadata_exists('post', $id, '_alba_group')) {
				$n[__('skipped', 'alba-multilingual')]++;
				continue;
			}
			$n[__('assigned', 'alba-multilingual')]++;
			if (!$this->dry) {
				update_post_meta($id, '_alba_lang', $lang);
				update_post_meta($id, '_alba_group', 'wpml-' . (int) $r['trid']);
				$done[$id] = true;
			}
			if (in_array((int) $r['translation_id'], $upd, true)) {
				$n[__('outdated', 'alba-multilingual')]++;
			}
		}
		if (!$this->dry) {
			// Mark translations assigned in this run as "up to date", unless WPML considered them in need of an update.
			// Skipped posts are left alone: a repeated import must not hide changes made since.
			$c->flush();
			foreach ($rows as $r) {
				$id = (int) $r['element_id'];
				$lang = sanitize_key((string) $r['language_code']);
				if (empty($done[$id]) || $lang === $c->default) {
					continue;
				}
				if (in_array((int) $r['translation_id'], $upd, true)) {
					// Never equals a real comparison value, so the translation counts as outdated until it is saved again
					update_post_meta($id, '_alba_src_sig', 'wpml-needs-update');
				} elseif ($c->editor) {
					$c->editor->mark_synced($id);
				}
			}
			$c->flush();
		}
		return $this->res(count($rows) < self::BATCH, $last, $n);
	}

	/* ---------------------------------------------------------------
	 * Begriffe
	 * ------------------------------------------------------------- */

	private function term_id($ttid, $taxonomy) {
		global $wpdb;
		return (int) $wpdb->get_var($wpdb->prepare("SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d AND taxonomy = %s", $ttid, $taxonomy));
	}

	private function step_terms($cursor, array $o) {
		global $wpdb;
		$c = $this->core;
		$t = $this->tn('icl_translations');
		$rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE element_type LIKE %s AND element_type <> 'tax_nav_menu' AND translation_id > %d ORDER BY translation_id ASC LIMIT %d", $wpdb->esc_like('tax_') . '%', $cursor, self::BATCH), ARRAY_A);
		$n = [__('assigned', 'alba-multilingual') => 0, __('skipped', 'alba-multilingual') => 0, __('Language missing', 'alba-multilingual') => 0, __('Term missing', 'alba-multilingual') => 0];
		$last = $cursor;
		foreach ($rows as $r) {
			$last = (int) $r['translation_id'];
			$lang = sanitize_key((string) $r['language_code']);
			if (!$lang || !isset($c->langs[$lang])) {
				$n[__('Language missing', 'alba-multilingual')]++;
				continue;
			}
			$tid = $this->term_id((int) $r['element_id'], substr($r['element_type'], 4));
			if (!$tid) {
				$n[__('Term missing', 'alba-multilingual')]++;
				continue;
			}
			if (!$o['over'] && metadata_exists('term', $tid, '_alba_group')) {
				$n[__('skipped', 'alba-multilingual')]++;
				continue;
			}
			$n[__('assigned', 'alba-multilingual')]++;
			if (!$this->dry) {
				update_term_meta($tid, '_alba_lang', $lang);
				update_term_meta($tid, '_alba_group', 'wpml-' . (int) $r['trid']);
			}
		}
		if (!$this->dry && $c->terms) {
			$c->terms->flush();
		}
		return $this->res(count($rows) < self::BATCH, $last, $n);
	}

	/* ---------------------------------------------------------------
	 * Menus
	 * ------------------------------------------------------------- */

	private function step_menus(array $o) {
		global $wpdb;
		$c = $this->core;
		$t = $this->tn('icl_translations');
		$rows = (array) $wpdb->get_results("SELECT * FROM {$t} WHERE element_type = 'tax_nav_menu'", ARRAY_A);
		$groups = [];
		foreach ($rows as $r) {
			$tid = $this->term_id((int) $r['element_id'], 'nav_menu');
			if ($tid) {
				$groups[(int) $r['trid']][sanitize_key((string) $r['language_code'])] = $tid;
			}
		}
		$map = get_option('alba_menu_map', []);
		$map = is_array($map) ? $map : [];
		$map += ['menu' => [], 'nav' => []];
		$n = [__('Menus assigned', 'alba-multilingual') => 0, __('skipped', 'alba-multilingual') => 0];
		foreach ($groups as $g) {
			if (empty($g[$c->default])) {
				$n[__('skipped', 'alba-multilingual')]++;
				continue;
			}
			$src = $g[$c->default];
			foreach ($g as $lang => $tid) {
				if ($lang === $c->default || !isset($c->langs[$lang])) {
					continue;
				}
				if (!$o['over'] && !empty($map['menu'][$src][$lang])) {
					$n[__('skipped', 'alba-multilingual')]++;
					continue;
				}
				$map['menu'][$src][$lang] = $tid;
				$n[__('Menus assigned', 'alba-multilingual')]++;
			}
		}
		if (!$this->dry && $n[__('Menus assigned', 'alba-multilingual')]) {
			update_option('alba_menu_map', $map);
		}
		return $this->res(true, 0, $n);
	}

	/* ---------------------------------------------------------------
	 * Medien
	 * ------------------------------------------------------------- */

	private function step_media($cursor, array $o) {
		global $wpdb;
		$c = $this->core;
		$t = $this->tn('icl_translations');
		$trids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT trid FROM {$t} WHERE element_type = 'post_attachment' AND trid > %d ORDER BY trid ASC LIMIT %d", $cursor, 100)));
		$n = [__('Media imported', 'alba-multilingual') => 0, __('skipped', 'alba-multilingual') => 0, __('Without original', 'alba-multilingual') => 0];
		$last = $cursor;
		foreach ($trids as $trid) {
			$last = $trid;
			$rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE element_type = 'post_attachment' AND trid = %d", $trid), ARRAY_A);
			$src = 0;
			foreach ($rows as $r) {
				if (sanitize_key((string) $r['language_code']) === $c->default) {
					$src = (int) $r['element_id'];
				}
			}
			if (!$src || get_post_type($src) !== 'attachment') {
				$n[__('Without original', 'alba-multilingual')]++;
				continue;
			}
			foreach ($rows as $r) {
				$lang = sanitize_key((string) $r['language_code']);
				$id = (int) $r['element_id'];
				if ($id === $src || $lang === $c->default || !isset($c->langs[$lang]) || get_post_type($id) !== 'attachment') {
					continue;
				}
				if (!$o['over'] && metadata_exists('post', $src, ALBA_Media::META . $lang)) {
					$n[__('skipped', 'alba-multilingual')]++;
					continue;
				}
				$p = get_post($id);
				$same_file = get_post_meta($id, '_wp_attached_file', true) === get_post_meta($src, '_wp_attached_file', true);
				$alt = (string) get_post_meta($id, '_wp_attachment_image_alt', true);
				$sp = get_post($src);
				$in = [
					'alt'     => $alt !== (string) get_post_meta($src, '_wp_attachment_image_alt', true) ? $alt : '',
					'title'   => $p->post_title !== $sp->post_title ? $p->post_title : '',
					'caption' => $p->post_excerpt !== $sp->post_excerpt ? $p->post_excerpt : '',
					'desc'    => $p->post_content !== $sp->post_content ? $p->post_content : '',
					'file'    => $same_file ? 0 : $id,
				];
				if (!array_filter($in)) {
					continue;
				}
				$n[__('Media imported', 'alba-multilingual')]++;
				if (!$this->dry && $c->media) {
					$c->media->store($src, $lang, wp_slash($in));
				}
			}
		}
		return $this->res(count($trids) < 100, $last, $n);
	}

	/* ---------------------------------------------------------------
	 * Strings
	 * ------------------------------------------------------------- */

	private function step_strings($cursor, array $o) {
		global $wpdb;
		$c = $this->core;
		if (!$this->has('icl_strings') || !$this->has('icl_string_translations')) {
			return $this->res(true, 0, [__('skipped', 'alba-multilingual') => 1], [__('No string tables found.', 'alba-multilingual')]);
		}
		$st = $this->tn('icl_strings');
		$tt = $this->tn('icl_string_translations');
		$rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, context, name, value, gettext_context FROM {$st} WHERE id > %d ORDER BY id ASC LIMIT %d", $cursor, 300), ARRAY_A);
		$n = [__('Translations', 'alba-multilingual') => 0, __('Without translation', 'alba-multilingual') => 0, __('Limit reached', 'alba-multilingual') => 0];
		$notes = [];
		$last = $cursor;
		$all = get_option(ALBA_Strings::OPT, []);
		$all = is_array($all) ? $all : [];
		$dirty = false;
		$ids = wp_list_pluck($rows, 'id');
		$trs = [];
		if ($ids) {
			$in = implode(',', array_map('intval', $ids));
			foreach ((array) $wpdb->get_results("SELECT string_id, language, value FROM {$tt} WHERE value <> '' AND string_id IN ({$in})", ARRAY_A) as $r) {
				$trs[(int) $r['string_id']][sanitize_key((string) $r['language'])] = (string) $r['value'];
			}
		}
		foreach ($rows as $r) {
			$last = (int) $r['id'];
			if (empty($trs[(int) $r['id']])) {
				$n[__('Without translation', 'alba-multilingual')]++;
				continue;
			}
			$ctx = (string) $r['context'];
			$name = (string) $r['name'];
			$value = (string) $r['value'];
			$gctx = (string) $r['gettext_context'];
			if ($ctx === 'WP' && $name === 'Blog Title') {
				$domain = 'Site';
				$key = 'blogname';
				$nm = 'blogname';
			} elseif ($ctx === 'WP' && $name === 'Tagline') {
				$domain = 'Site';
				$key = 'blogdescription';
				$nm = 'blogdescription';
			} else {
				$domain = $ctx !== '' ? $ctx : 'Strings';
				$gctx = $domain === 'Widgets' ? '' : $gctx;
				$key = $value;
				$nm = '';
			}
			$id = md5($domain . "\0" . ($nm !== '' ? '' : $gctx) . "\0" . $key);
			$count = 0;
			foreach ($trs[(int) $r['id']] as $lang => $val) {
				if (!isset($c->langs[$lang]) || $lang === $c->default) {
					continue;
				}
				if (!isset($all[$id])) {
					if (count($all) >= ALBA_Strings::MAX) {
						$n[__('Limit reached', 'alba-multilingual')]++;
						continue;
					}
					$all[$id] = ['domain' => $domain, 'ctx' => $nm !== '' ? '' : $gctx, 'name' => $nm, 'text' => $value, 'tr' => []];
				}
				if (!$o['over'] && !empty($all[$id]['tr'][$lang])) {
					continue;
				}
				$all[$id]['tr'][$lang] = $val;
				$count++;
				$dirty = true;
			}
			$n[__('Translations', 'alba-multilingual')] += $count;
		}
		if ($dirty && !$this->dry) {
			update_option(ALBA_Strings::OPT, $all, false);
		}
		if ($n[__('Limit reached', 'alba-multilingual')]) {
			$notes[] = __('The limit of ', 'alba-multilingual') . ALBA_Strings::MAX . __(' strings has been reached, the rest was not imported.', 'alba-multilingual');
		}
		return $this->res(count($rows) < 300, $last, $n, $notes);
	}
}

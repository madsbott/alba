<?php
if (!defined('ABSPATH')) {
	exit;
}

class ALBA_Admin {
	private $core;

	public function __construct(ALBA_Core $core) {
		$this->core = $core;

		add_action('admin_menu', [$this, 'menu']);
		add_action('admin_init', [$this, 'register']);
		add_action('admin_init', [$this, 'list_hooks']);
		add_action('add_meta_boxes', [$this, 'add_box']);
		add_action('save_post', [$this, 'save'], 10, 2);
		add_action('admin_post_alba_new_translation', [$this, 'create_translation']);
		add_action('restrict_manage_posts', [$this, 'filter_dropdown']);
		add_action('admin_enqueue_scripts', [$this, 'css']);
		add_action('admin_print_footer_scripts-plugins.php', [$this, 'delete_confirm'], 5);
	}

	/* ---------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------- */

	public function menu() {
		add_submenu_page('alba', __('Languages – Settings', 'alba-multilingual'), __('Settings', 'alba-multilingual'), 'manage_options', 'alba-settings', [$this, 'page']);
	}

	public function register() {
		register_setting('alba', 'alba_languages', ['sanitize_callback' => [$this, 'sanitize_langs']]);
		register_setting('alba', 'alba_default', ['sanitize_callback' => [$this, 'sanitize_default']]);
		register_setting('alba', 'alba_post_types', ['sanitize_callback' => [$this, 'sanitize_types']]);
		register_setting('alba', 'alba_taxonomies', ['sanitize_callback' => [$this, 'sanitize_types']]);
		register_setting('alba', 'alba_update_url', ['sanitize_callback' => function ($v) {
			$v = esc_url_raw(trim((string) $v));
			return strpos($v, 'https://') === 0 ? $v : '';
		}]);
		register_setting('alba', 'alba_menu_location', ['sanitize_callback' => 'sanitize_key']);
		register_setting('alba', 'alba_display', ['sanitize_callback' => function ($v) {
			return $v === 'code' ? 'code' : 'name';
		}]);
		register_setting('alba', 'alba_hide_missing', ['sanitize_callback' => 'absint']);
		register_setting('alba', 'alba_dd_arrow', ['sanitize_callback' => function ($v) {
			return in_array($v, ['on', 'off'], true) ? $v : 'auto';
		}]);
		register_setting('alba', 'alba_autodetect', ['sanitize_callback' => function ($v) {
			return in_array($v, ['home', 'all'], true) ? $v : 'off';
		}]);
		register_setting('alba', 'alba_autodetect_method', ['sanitize_callback' => function ($v) {
			return $v === 'js' ? 'js' : 'server';
		}]);
		foreach (['alba_t_attrs', 'alba_t_blocks', 'alba_t_acf'] as $o) {
			register_setting('alba', $o, ['sanitize_callback' => function ($v) {
				return (int) !empty($v);
			}]);
		}
		foreach (['alba_meta_keys', 'alba_extra_attrs'] as $o) {
			register_setting('alba', $o, ['sanitize_callback' => function ($v) {
				$out = [];
				foreach (preg_split('/[\s,;]+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY) as $x) {
					$x = preg_replace('/[^A-Za-z0-9_\-*.:]/', '', $x);
					if ($x !== '') {
						$out[] = $x;
					}
				}
				return implode("\n", array_unique($out));
			}]);
		}
		register_setting('alba', 'alba_mt_provider', ['sanitize_callback' => function ($v) {
			return in_array($v, ['mymemory', 'libre'], true) ? $v : 'off';
		}]);
		register_setting('alba', 'alba_mt_email', ['sanitize_callback' => function ($v) {
			$v = sanitize_email((string) $v);
			return is_email($v) ? $v : '';
		}]);
		register_setting('alba', 'alba_mt_url', ['sanitize_callback' => function ($v) {
			return esc_url_raw(trim((string) $v));
		}]);
		register_setting('alba', 'alba_mt_key', ['sanitize_callback' => function ($v) {
			return sanitize_text_field((string) $v);
		}]);
		register_setting('alba', 'alba_log_days', ['sanitize_callback' => function ($v) {
			$v = (int) $v;
			return in_array($v, [0, 30, 90, 180, 365], true) ? $v : 365;
		}]);
		register_setting('alba', 'alba_cache_purge', ['sanitize_callback' => function ($v) {
			return in_array($v, ['all', 'off'], true) ? $v : 'smart';
		}]);
		register_setting('alba', 'alba_uninstall', ['sanitize_callback' => function ($v) {
			return in_array($v, ['delete', 'keep'], true) ? $v : 'ask';
		}]);
		register_setting('alba', 'alba_menu_style', ['sanitize_callback' => function ($v) {
			return $v === 'dropdown' ? 'dropdown' : 'list';
		}]);
		register_setting('alba', 'alba_nav_switcher', ['sanitize_callback' => function ($v) {
			return in_array($v, ['first', 'all'], true) ? $v : '';
		}]);
	}

	private function clean_code($code) {
		$code = strtolower(preg_replace('/[^a-z0-9\-]/i', '', (string) $code));
		$code = substr($code, 0, 10);
		if (in_array($code, ['wp-admin', 'wp-content', 'wp-includes', 'wp-json'], true)) {
			return '';
		}
		return $code;
	}

	public function sanitize_langs($in) {
		$out = [];
		if (!is_array($in)) {
			return $out;
		}
		foreach ($in as $key => $row) {
			if (!is_array($row)) {
				continue;
			}
			// WordPress calls the sanitizer twice when a new option is saved for the first time:
			// the second time the array key is the code (already sanitized form)
			$raw = isset($row['code']) ? $row['code'] : (is_string($key) ? $key : '');
			$code = $this->clean_code($raw);
			if ($code === '' || isset($out[$code])) {
				continue;
			}
			$name = isset($row['name']) ? sanitize_text_field($row['name']) : '';
			$out[$code] = [
				'name'   => $name !== '' ? $name : $code,
				'locale' => preg_replace('/[^A-Za-z0-9_\-]/', '', isset($row['locale']) ? $row['locale'] : ''),
			];
		}
		$this->core->flush();
		return $out;
	}

	/** The radio field contains the row index, from which the code is taken */
	public function sanitize_default($v) {
		if (isset($_POST['alba_languages']) && is_array($_POST['alba_languages'])) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Language rows are cleaned field by field in clean_code() and below.
			$rows = wp_unslash($_POST['alba_languages']);
			if (isset($rows[$v]['code'])) {
				return $this->clean_code($rows[$v]['code']);
			}
			// already a code (second call on first save)
			$code = $this->clean_code($v);
			foreach ($rows as $row) {
				if (is_array($row) && isset($row['code']) && $this->clean_code($row['code']) === $code && $code !== '') {
					return $code;
				}
			}
			return '';
		}
		return sanitize_key($v);
	}

	public function sanitize_types($v) {
		return array_values(array_map('sanitize_key', (array) $v));
	}

	public function page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$c = $this->core;
		$presets = ALBA_Core::presets();
		$types = get_post_types(['public' => true], 'objects');
		unset($types['attachment']);
		$menus = get_registered_nav_menus();
		$loc = get_option('alba_menu_location', '');
		?>
		<div class="wrap alba-wrap">
			<h1><?php echo esc_html__('Languages – Settings', 'alba-multilingual'); ?></h1>
			<?php settings_errors(); ?>
			<nav class="alba-tabs" id="alba-tabs">
				<a href="#lang" data-tab="lang"><span class="dashicons dashicons-translation"></span><?php echo esc_html__('Languages & Content', 'alba-multilingual'); ?></a>
				<a href="#switch" data-tab="switch"><span class="dashicons dashicons-randomize"></span><?php echo esc_html__('Language switcher', 'alba-multilingual'); ?></a>
				<a href="#detect" data-tab="detect"><span class="dashicons dashicons-visibility"></span><?php echo esc_html__('Language detection', 'alba-multilingual'); ?></a>
				<a href="#areas" data-tab="areas"><span class="dashicons dashicons-search"></span><?php echo esc_html__('Search, Comments & Menus', 'alba-multilingual'); ?></a>
				<a href="#seo" data-tab="seo"><span class="dashicons dashicons-chart-area"></span><?php echo esc_html__('Sitemap & SEO', 'alba-multilingual'); ?></a>
				<a href="#mt" data-tab="mt"><span class="dashicons dashicons-admin-site-alt3"></span><?php echo esc_html__('Translation tools', 'alba-multilingual'); ?></a>
				<a href="#cache" data-tab="cache"><span class="dashicons dashicons-performance"></span><?php echo esc_html__('Cache', 'alba-multilingual'); ?></a>
				<a href="#system" data-tab="system"><span class="dashicons dashicons-admin-tools"></span><?php echo esc_html__('Updates & System', 'alba-multilingual'); ?></a>
			</nav>

			<?php if (!empty($_GET['alba_purged'])) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__('The page cache has been cleared.', 'alba-multilingual'); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields('alba'); ?>

								<section class="alba-card" data-tab="lang">
				<header class="alba-card-h"><span class="dashicons dashicons-translation"></span><div><h2><?php echo esc_html__('Languages', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Choose the languages your website appears in.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<p><?php echo wp_kses(sprintf(/* translators: 1: example URL of the default language, 2: example URL of another language */ __('The <strong>default language</strong> has no URL prefix (%1$s), all others get one (%2$s). The locale controls the theme/plugin translation on the frontend (the language pack must be installed).', 'alba-multilingual'), '<code>/page/</code>', '<code>/en/page/</code>'), ['strong' => [], 'code' => []]); ?></p>
				<table class="widefat striped alba-langs">
					<thead><tr><th><?php echo esc_html__('Default', 'alba-multilingual'); ?></th><th><?php echo esc_html__('Code (URL)', 'alba-multilingual'); ?></th><th><?php echo esc_html__('Name', 'alba-multilingual'); ?></th><th><?php echo esc_html__('Locale', 'alba-multilingual'); ?></th><th></th></tr></thead>
					<tbody id="alba-rows">
					<?php $i = 0; foreach ($c->langs as $code => $l) : ?>
						<tr>
							<td><input type="radio" name="alba_default" value="<?php echo (int) $i; ?>" <?php checked($code, $c->default); ?>></td>
							<td><input type="text" size="8" name="alba_languages[<?php echo (int) $i; ?>][code]" value="<?php echo esc_attr($code); ?>"></td>
							<td><input type="text" name="alba_languages[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr($l['name']); ?>"></td>
							<td><input type="text" size="10" name="alba_languages[<?php echo (int) $i; ?>][locale]" value="<?php echo esc_attr($l['locale']); ?>"></td>
							<td><button type="button" class="button-link-delete alba-del"><?php echo esc_html__('Remove', 'alba-multilingual'); ?></button></td>
						</tr>
					<?php $i++; endforeach; ?>
					</tbody>
				</table>
				<p>
					<select id="alba-preset">
						<option value=""><?php echo esc_html__('Custom language …', 'alba-multilingual'); ?></option>
						<?php foreach ($presets as $code => $p) : ?>
							<option value="<?php echo esc_attr($code); ?>" data-name="<?php echo esc_attr($p[0]); ?>" data-locale="<?php echo esc_attr($p[1]); ?>"><?php echo esc_html($p[0] . ' (' . $code . ')'); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button" id="alba-add"><?php echo esc_html__('Add language', 'alba-multilingual'); ?></button>
				</p>

								</div></section>
				<section class="alba-card" data-tab="lang">
				<header class="alba-card-h"><span class="dashicons dashicons-admin-page"></span><div><h2><?php echo esc_html__('Translatable content types', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('You can create translations for these content types.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<p class="alba-checks">
					<?php foreach ($types as $slug => $obj) : ?>
						<label class="alba-check">
							<input type="checkbox" name="alba_post_types[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, $c->post_types, true)); ?>>
							<?php echo esc_html($obj->labels->name); ?>
						</label>
					<?php endforeach; ?>
				</p>

								</div></section>
				<section class="alba-card" data-tab="lang">
				<header class="alba-card-h"><span class="dashicons dashicons-category"></span><div><h2><?php echo esc_html__('Translatable taxonomies', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Categories, tags and other terms that can be translated.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<p class="alba-checks">
					<?php foreach (get_taxonomies(['public' => true], 'objects') as $slug => $obj) : if ($slug === 'post_format') { continue; } ?>
						<label class="alba-check">
							<input type="checkbox" name="alba_taxonomies[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, $c->taxonomies, true)); ?>>
							<?php echo esc_html($obj->labels->name); ?>
						</label>
					<?php endforeach; ?>
				</p>

								</div></section>
				<section class="alba-card" data-tab="lang">
				<header class="alba-card-h"><span class="dashicons dashicons-text-page"></span><div><h2><?php echo esc_html__('Additional translatable texts', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Besides the page text, these texts appear as separate rows in the translation editor.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Images & attributes', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="hidden" name="alba_t_attrs" value="0">
						<label><input type="checkbox" name="alba_t_attrs" value="1" <?php checked(1, (int) get_option('alba_t_attrs', 1)); ?>> <?php echo esc_html__('Alt texts, title attributes, ARIA labels and placeholders', 'alba-multilingual'); ?></label>
						<p class="alba-hint"><?php echo esc_html__('Image captions are normal text and already appear in the editor. This adds the hidden texts that search engines and screen readers read.', 'alba-multilingual'); ?></p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Block attributes', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="hidden" name="alba_t_blocks" value="0">
						<label><input type="checkbox" name="alba_t_blocks" value="1" <?php checked(1, (int) get_option('alba_t_blocks', 1)); ?>> <?php echo esc_html__('Texts in block settings (including ACF blocks)', 'alba-multilingual'); ?></label>
						<p class="alba-hint"><?php echo esc_html__('Known text fields such as label, title, text and alt text are translated. For ACF blocks, every value with several words is included as well. URLs, colors and field keys are left untouched.', 'alba-multilingual'); ?></p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Custom fields', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="hidden" name="alba_t_acf" value="0">
						<label><input type="checkbox" name="alba_t_acf" value="1" <?php checked(1, (int) get_option('alba_t_acf', 1)); ?>> <?php echo esc_html__('Detect ACF text fields automatically (text, text area, WYSIWYG)', 'alba-multilingual'); ?></label>
						<?php if (!function_exists('acf_get_field')) : ?><p class="alba-hint"><?php echo esc_html__('ACF is not active on this website; the option takes effect as soon as it is.', 'alba-multilingual'); ?></p><?php endif; ?>
						<p style="margin:12px 0 4px"><strong><?php echo esc_html__('More field names', 'alba-multilingual'); ?></strong> <?php echo esc_html__('(meta keys, one per line;', 'alba-multilingual'); ?> <code>*</code> <?php echo esc_html__('as a wildcard):', 'alba-multilingual'); ?></p>
						<textarea name="alba_meta_keys" rows="4" class="large-text code" placeholder="untertitel&#10;hero_*"><?php echo esc_textarea((string) get_option('alba_meta_keys', '')); ?></textarea>
						<p class="alba-hint"><?php echo esc_html__('For custom fields and fields from other plugins. On the frontend the text is replaced by the translation when it is read (', 'alba-multilingual'); ?><code>get_post_meta</code>, <code>get_field</code>).</p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('More attribute names', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<textarea name="alba_extra_attrs" rows="3" class="large-text code" placeholder="headline&#10;cta_label"><?php echo esc_textarea((string) get_option('alba_extra_attrs', '')); ?></textarea>
						<p class="alba-hint"><?php echo esc_html__('Names of attributes that contain text in WPBakery elements (e.g.', 'alba-multilingual'); ?> <code>[nectar_btn text="…"]</code><?php echo esc_html__(') and in block settings that should be translated in addition to the default names (title, text, heading, label, caption, header, btn_text …). One per line.', 'alba-multilingual'); ?></p>
					</div></div>
				</div>
				</div></section>

				<?php if ($c->roles) { $c->roles->card(); } ?>
				<?php if ($c->workflow) { $c->workflow->card(); } ?>
				<?php if ($c->seo) { $c->seo->card(); } ?>
				<section class="alba-card" data-tab="switch">
				<header class="alba-card-h"><span class="dashicons dashicons-randomize"></span><div><h2><?php echo esc_html__('Language switcher', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Where and how visitors switch the language.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Append to menu automatically', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_menu_location">
								<option value=""><?php echo esc_html__('– not automatic –', 'alba-multilingual'); ?></option>
								<?php foreach ($menus as $slug => $label) : ?>
									<option value="<?php echo esc_attr($slug); ?>" <?php selected($loc, $slug); ?>><?php echo esc_html($label); ?></option>
								<?php endforeach; ?>
							</select>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Display', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_display">
								<option value="name" <?php selected(get_option('alba_display', 'name'), 'name'); ?>><?php echo esc_html__('Language name', 'alba-multilingual'); ?></option>
								<option value="code" <?php selected(get_option('alba_display', 'name'), 'code'); ?>><?php echo esc_html__('Abbreviation (DE, EN)', 'alba-multilingual'); ?></option>
							</select>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Menu layout', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_menu_style">
								<option value="list" <?php selected(get_option('alba_menu_style', 'list'), 'list'); ?>><?php echo esc_html__('Languages side by side as menu items', 'alba-multilingual'); ?></option>
								<option value="dropdown" <?php selected(get_option('alba_menu_style', 'list'), 'dropdown'); ?>><?php echo esc_html__('Dropdown menu (current language with submenu)', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('The dropdown menu uses the menu classes of your theme or navigation blocks and therefore appears in your theme\'s design. Applies to "Append to menu" and "Block navigation".', 'alba-multilingual'); ?></p>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Dropdown arrow', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_dd_arrow">
								<option value="auto" <?php selected(get_option('alba_dd_arrow', 'auto'), 'auto'); ?>><?php echo esc_html__('Automatic (as set in the theme)', 'alba-multilingual'); ?></option>
								<option value="on" <?php selected(get_option('alba_dd_arrow', 'auto'), 'on'); ?>><?php echo esc_html__('Always show', 'alba-multilingual'); ?></option>
								<option value="off" <?php selected(get_option('alba_dd_arrow', 'auto'), 'off'); ?>><?php echo esc_html__('Never show', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('"Automatic" shows the arrow if your theme (e.g. Salient: option for dropdown arrows in the header navigation) marks menu items that have a submenu with an arrow. If it does not appear even though the theme option is enabled, choose "Always show". Applies to the dropdown in the menu, not to block navigation (WordPress draws the arrow itself there).', 'alba-multilingual'); ?></p>
													<?php $arr = $this->core->frontend ? $this->core->frontend->arrow_report() : null; if ($arr) : ?>
								<p class="alba-hint"><strong><?php echo esc_html__('Automatic currently means:', 'alba-multilingual'); ?></strong> <?php echo $arr[0] ? esc_html__('arrow shown', 'alba-multilingual') : esc_html__('no arrow', 'alba-multilingual'); ?> – <?php echo esc_html($arr[1]); ?></p>
							<?php endif; ?>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Block navigation (block themes)', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_nav_switcher">
								<option value="" <?php selected(get_option('alba_nav_switcher', ''), ''); ?>><?php echo esc_html__('– not automatic –', 'alba-multilingual'); ?></option>
								<option value="first" <?php selected(get_option('alba_nav_switcher', ''), 'first'); ?>><?php echo esc_html__('Append to the first navigation', 'alba-multilingual'); ?></option>
								<option value="all" <?php selected(get_option('alba_nav_switcher', ''), 'all'); ?>><?php echo esc_html__('Append to all navigations', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('Appends the language links to the navigation blocks. The links of the navigation itself are translated automatically regardless of this setting.', 'alba-multilingual'); ?></p>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Languages without translation', 'alba-multilingual'); ?></div><div class="alba-ctl"><label><input type="checkbox" name="alba_hide_missing" value="1" <?php checked(1, (int) get_option('alba_hide_missing', 0)); ?>> <?php echo esc_html__('hide in the menu switcher', 'alba-multilingual'); ?></label></div></div>
				</div>
				<p><?php echo esc_html__('Everywhere else: shortcode', 'alba-multilingual'); ?> <code>[alba_switcher style="menu" display="code" hide_missing="1"]</code> (<code>style</code>: <code>list</code>, <code>dropdown</code> <?php echo esc_html__('= select field,', 'alba-multilingual'); ?> <code>menu</code> <?php echo esc_html__('= dropdown menu) or in the theme', 'alba-multilingual'); ?> <code>&lt;?php echo alba_switcher(); ?&gt;</code>.</p>

								</div></section>
				<section class="alba-card" data-tab="detect">
				<header class="alba-card-h"><span class="dashicons dashicons-visibility"></span><div><h2><?php echo esc_html__('Language detection', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Automatically redirect visitors to their browser language on their first visit.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Redirect', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_autodetect">
								<option value="off" <?php selected(ALBA_Detect::mode(), 'off'); ?>><?php echo esc_html__('Off', 'alba-multilingual'); ?></option>
								<option value="home" <?php selected(ALBA_Detect::mode(), 'home'); ?>><?php echo esc_html__('Home page only (recommended)', 'alba-multilingual'); ?></option>
								<option value="all" <?php selected(ALBA_Detect::mode(), 'all'); ?>><?php echo esc_html__('Every page, if a translation exists', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('On the first visit, visitors are redirected to the matching language based on their browser language. If there is no matching language, the page stays unchanged.', 'alba-multilingual'); ?></p>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Method', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_autodetect_method">
								<option value="server" <?php selected(ALBA_Detect::method(), 'server'); ?>><?php echo esc_html__('via server (HTTP redirect)', 'alba-multilingual'); ?></option>
								<option value="js" <?php selected(ALBA_Detect::method(), 'js'); ?>><?php echo esc_html__('via JavaScript (cache-friendly)', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('With a page cache (e.g. LiteSpeed on Hostinger) the home page is often served without PHP: in that case choose "via JavaScript".', 'alba-multilingual'); ?></p>
						</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Memory & exceptions', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<p class="alba-hint" style="margin-top:4px"><?php echo esc_html__('A cookie (', 'alba-multilingual'); ?><code>alba_lang</code><?php echo esc_html__(') remembers the language; after that there is never another redirect, and visitors can switch freely using the switcher. Search engines and other bots are never redirected; neither are requests with', 'alba-multilingual'); ?> <code>?alba_noredirect=1</code> <?php echo esc_html__('in the address.', 'alba-multilingual'); ?></p>
						</div></div>
				</div>

								</div></section>
				<?php if ($c->areas) { $c->areas->cards(); } ?>
				<?php if ($c->forms) { $c->forms->card(); } ?>

				<section class="alba-card" data-tab="mt">
				<header class="alba-card-h"><span class="dashicons dashicons-admin-site-alt3"></span><div><h2><?php echo esc_html__('Automatic translation', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Suggestions in the translation editor, without a DeepL key. You confirm every text yourself.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Provider', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<select name="alba_mt_provider" id="alba-mt-provider">
							<option value="off" <?php selected(ALBA_MT::provider(), 'off'); ?>><?php echo esc_html__('Off', 'alba-multilingual'); ?></option>
							<option value="mymemory" <?php selected(ALBA_MT::provider(), 'mymemory'); ?>><?php echo esc_html__('MyMemory (free, no key)', 'alba-multilingual'); ?></option>
							<option value="libre" <?php selected(ALBA_MT::provider(), 'libre'); ?>><?php echo esc_html__('LibreTranslate (own server or service)', 'alba-multilingual'); ?></option>
						</select>
						<p class="alba-hint"><?php echo esc_html__('In the editor, every field has a "Suggest automatically" button. The suggestion is only displayed; it is put into the field only when you click "Apply", and it is saved as usual with "Save". Glossary terms are protected and inserted correctly afterwards.', 'alba-multilingual'); ?></p>
						<p class="alba-hint"><strong><?php echo esc_html__('Privacy:', 'alba-multilingual'); ?></strong> <?php echo esc_html__('For suggestions, the original texts are sent to the selected service. This only happens when you click in the editor, never automatically in the background.', 'alba-multilingual'); ?></p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('MyMemory: email', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="email" class="regular-text" name="alba_mt_email" value="<?php echo esc_attr(get_option('alba_mt_email', '')); ?>" placeholder="<?php echo esc_attr__('name@example.com', 'alba-multilingual'); ?>">
						<p class="alba-hint"><?php echo esc_html__('Optional. With an email address MyMemory allows considerably more characters per day (about 50,000 instead of 5,000). The address is only sent to MyMemory.', 'alba-multilingual'); ?></p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('LibreTranslate: URL', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="url" class="regular-text" name="alba_mt_url" value="<?php echo esc_attr(get_option('alba_mt_url', '')); ?>" placeholder="https://libretranslate.example.com">
						<p class="alba-hint"><?php echo esc_html__('URL of your LibreTranslate server (without', 'alba-multilingual'); ?> <code>/translate</code><?php echo esc_html__('). The public service libretranslate.com requires an API key; your own servers often do not.', 'alba-multilingual'); ?></p>
					</div></div>
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('LibreTranslate: API key', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<input type="text" class="regular-text" name="alba_mt_key" value="<?php echo esc_attr(get_option('alba_mt_key', '')); ?>" autocomplete="off">
						<p class="alba-hint"><?php echo esc_html__('Optional, depending on the server. It is saved in the settings and only used for requests to your server.', 'alba-multilingual'); ?></p>
					</div></div>
				</div>
				</div></section>

				<section class="alba-card" data-tab="cache">
				<header class="alba-card-h"><span class="dashicons dashicons-performance"></span><div><h2><?php echo esc_html__('Page cache', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('So visitors see changes immediately.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Clear page cache', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_cache_purge">
								<option value="smart" <?php selected(ALBA_Cache::mode(), 'smart'); ?>><?php echo esc_html__('When saving a translation: affected pages and home pages', 'alba-multilingual'); ?></option>
								<option value="all" <?php selected(ALBA_Cache::mode(), 'all'); ?>><?php echo esc_html__('When saving a translation: the entire cache', 'alba-multilingual'); ?></option>
								<option value="off" <?php selected(ALBA_Cache::mode(), 'off'); ?>><?php echo esc_html__('Never automatically', 'alba-multilingual'); ?></option>
							</select>
							<a class="button" href="<?php echo esc_url(ALBA_Cache::purge_url()); ?>" style="margin-left:8px"><?php echo esc_html__('Clear cache now', 'alba-multilingual'); ?></a>
							<p class="alba-hint"><?php echo esc_html__('Supported: WP Rocket, LiteSpeed Cache (including the LiteSpeed server cache, e.g. on Hostinger), W3 Total Cache, WP Super Cache, WP Fastest Cache, Breeze, SG Optimizer and Nginx Helper. The entire cache is also cleared when you change language settings or strings. Caches that cannot clear individual pages (and the LiteSpeed server cache without the plugin) are always cleared completely.', 'alba-multilingual'); ?></p>
						</div></div>
				</div>

								</div></section>
				<section class="alba-card" data-tab="system">
				<header class="alba-card-h"><span class="dashicons dashicons-backup"></span><div><h2><?php echo esc_html__('Change log', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Who saved which translation, and when.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b"><div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('Retention', 'alba-multilingual'); ?></div><div class="alba-ctl">
						<select name="alba_log_days">
							<?php foreach ([30 => __('30 days', 'alba-multilingual'), 90 => __('90 days', 'alba-multilingual'), 180 => __('180 days', 'alba-multilingual'), 365 => __('1 year', 'alba-multilingual'), 0 => 'unbegrenzt'] as $dv => $dl) : ?><option value="<?php echo (int) $dv; ?>" <?php selected(ALBA_Log::days(), $dv); ?>><?php echo esc_html($dl); ?></option><?php endforeach; ?>
						</select>
						<p class="alba-hint"><?php echo esc_html__('Older entries are deleted automatically. You can find the log under', 'alba-multilingual'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=alba-log')); ?>"><?php echo esc_html__('Languages > Log', 'alba-multilingual'); ?></a>.</p>
					</div></div>
				</div></div></section>

				<section class="alba-card" data-tab="system">
				<header class="alba-card-h"><span class="dashicons dashicons-trash"></span><div><h2><?php echo esc_html__('Uninstall', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('What happens to your data when the plugin is deleted.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><?php echo esc_html__('When deleting the plugin', 'alba-multilingual'); ?></div><div class="alba-ctl">
							<select name="alba_uninstall">
								<option value="ask" <?php selected(get_option('alba_uninstall', 'ask'), 'ask'); ?>><?php echo esc_html__('Remove data, ask first', 'alba-multilingual'); ?></option>
								<option value="delete" <?php selected(get_option('alba_uninstall', 'ask'), 'delete'); ?>><?php echo esc_html__('Remove data, without asking', 'alba-multilingual'); ?></option>
								<option value="keep" <?php selected(get_option('alba_uninstall', 'ask'), 'keep'); ?>><?php echo esc_html__('Keep data', 'alba-multilingual'); ?></option>
							</select>
							<p class="alba-hint"><?php echo esc_html__('Applies only to "Delete" in the plugin list, not to "Deactivate" and not to replacing the plugin with an uploaded new version. Removed are settings, strings, and language and translation data on posts and terms (including translations from the side-by-side editor). Separate translation posts (copies) remain as normal content but lose their language assignment.', 'alba-multilingual'); ?></p>
						</div></div>
				</div>

								</div></section>
				<?php if (class_exists('ALBA_Updater')) : ?>
				<section class="alba-card" data-tab="system">
				<header class="alba-card-h"><span class="dashicons dashicons-update"></span><div><h2><?php echo esc_html__('Updates', 'alba-multilingual'); ?></h2><p><?php echo esc_html__('Where updates for this plugin come from.', 'alba-multilingual'); ?></p></div></header>
				<div class="alba-card-b">
				<div class="alba-fields">
					<div class="alba-field"><div class="alba-label"><label for="alba_update_url"><?php echo esc_html__('Update source', 'alba-multilingual'); ?></label></div><div class="alba-ctl">
							<?php if (defined('ALBA_UPDATE_URL') && ALBA_UPDATE_URL !== '') : ?>
								<p><?php echo esc_html__('The source comes from the constant', 'alba-multilingual'); ?> <code>ALBA_UPDATE_URL</code> (wp-config.php): <code><?php echo esc_html(ALBA_UPDATE_URL); ?></code></p>
							<?php else : ?>
								<input type="url" class="regular-text" id="alba_update_url" name="alba_update_url" value="<?php echo esc_attr(get_option('alba_update_url', '')); ?>" placeholder="https://github.com/username/alba">
							<?php endif; ?>
							<p class="alba-hint"><?php echo esc_html__('GitHub repository (latest release) or URL of a JSON file. If a version higher than', 'alba-multilingual'); ?> <?php echo esc_html(ALBA_VERSION); ?><?php echo esc_html__('is available there, the update appears like for any other plugin under Dashboard > Updates and in the plugin list.', 'alba-multilingual'); ?> <a href="<?php echo esc_url(ALBA_Updater::check_url()); ?>"><?php echo esc_html__('Check for updates now', 'alba-multilingual'); ?></a></p>
						</div></div>
				</div>

				</div></section>
				<?php endif; ?>

				<div class="alba-save"><?php submit_button(__('Save changes', 'alba-multilingual'), 'primary', 'submit', false); ?><span><?php echo esc_html__('Saves the settings of all sections.', 'alba-multilingual'); ?></span></div>
			</form>
		</div>
		<?php ob_start(); ?>
		(function () {
			var tabs = [].slice.call(document.querySelectorAll('#alba-tabs a'));
			var cards = [].slice.call(document.querySelectorAll('.alba-card'));
			function show(t) {
				if (!tabs.some(function (a) { return a.getAttribute('data-tab') === t; })) { t = 'lang'; }
				tabs.forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('data-tab') === t); });
				cards.forEach(function (c) { c.classList.toggle('is-active', c.getAttribute('data-tab') === t); });
			}
			tabs.forEach(function (a) {
				a.addEventListener('click', function (e) {
					e.preventDefault();
					var t = a.getAttribute('data-tab');
					show(t);
					try { history.replaceState(null, '', '#' + t); } catch (x) {}
				});
			});
			show((location.hash || '').replace('#', ''));
		})();
		<?php ALBA_I18n::script(ob_get_clean()); ?>
		<?php ob_start(); ?>
		(function () {
			var body = document.getElementById('alba-rows');
			var idx = body.children.length + 100;
			function addRow(code, name, locale) {
				idx++;
				var tr = document.createElement('tr');
				tr.innerHTML = '<td><input type="radio" name="alba_default" value="' + idx + '"></td>' +
					'<td><input type="text" size="8" name="alba_languages[' + idx + '][code]"></td>' +
					'<td><input type="text" name="alba_languages[' + idx + '][name]"></td>' +
					'<td><input type="text" size="10" name="alba_languages[' + idx + '][locale]"></td>' +
					'<td><button type="button" class="button-link-delete alba-del"></button></td>';
				tr.querySelector('.alba-del').textContent = <?php echo wp_json_encode(__('Remove', 'alba-multilingual')); ?>;
				tr.querySelector('[name$="[code]"]').value = code || '';
				tr.querySelector('[name$="[name]"]').value = name || '';
				tr.querySelector('[name$="[locale]"]').value = locale || '';
				body.appendChild(tr);
			}
			document.getElementById('alba-add').addEventListener('click', function () {
				var sel = document.getElementById('alba-preset');
				var o = sel.options[sel.selectedIndex];
				addRow(o.value, o.getAttribute('data-name'), o.getAttribute('data-locale'));
			});
			body.addEventListener('click', function (e) {
				if (e.target.classList.contains('alba-del')) {
					e.target.closest('tr').remove();
				}
			});
		})();
		<?php ALBA_I18n::script(ob_get_clean()); ?>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Beitragsliste: Spalte + Filter
	 * ------------------------------------------------------------- */

	public function list_hooks() {
		foreach ($this->core->post_types as $t) {
			add_filter("manage_edit-{$t}_columns", [$this, 'col_head']);
			add_action("manage_{$t}_posts_custom_column", [$this, 'col_body'], 10, 2);
		}
	}

	public function col_head($cols) {
		$cols['alba'] = __('Languages', 'alba-multilingual');
		return $cols;
	}

	public function col_body($col, $post_id) {
		if ($col !== 'alba') {
			return;
		}
		$c = $this->core;
		if (!$c->is_translatable(get_post_type($post_id))) {
			return;
		}
		$tr = $c->translations($post_id);
		foreach ($c->langs as $code => $l) {
			$label = strtoupper($code);
			if (isset($tr[$code])) {
				$old = ($c->editor && $code !== $c->default && $c->editor->outdated_real($tr[$code]));
								echo '<a class="alba-pill alba-has' . ($old ? ' alba-old' : '') . '" href="' . esc_url(get_edit_post_link($tr[$code])) . '" title="' . esc_attr($l['name'] . ': ' . get_the_title($tr[$code]) . ($old ? __(' – original changed, update translation', 'alba-multilingual') : '')) . '">' . esc_html($label) . ($old ? ' <span class="dashicons dashicons-update"></span>' : '') . '</a>';
			} else {
				$st = $c->editor ? $c->editor->state($post_id, $code) : '';
				$old = ($st !== '' && $c->editor->outdated($post_id, $code));
				$upd = $old ? ' <span class="dashicons dashicons-update"></span>' : '';
				$note = $old ? __(' – original changed, update translation', 'alba-multilingual') : '';
				if ($st === 'on') {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upd is fixed markup, everything else is escaped.
					echo '<a class="alba-pill alba-has' . ($old ? ' alba-old' : '') . '" href="' . esc_url($c->editor->url($post_id, $code)) . '" title="' . esc_attr($l['name'] . __(': translated (editor)', 'alba-multilingual') . $note) . '">' . esc_html($label) . $upd . '</a>';
				} elseif ($st === 'draft') {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upd is fixed markup, everything else is escaped.
					echo '<a class="alba-pill alba-draft' . ($old ? ' alba-old' : '') . '" href="' . esc_url($c->editor->url($post_id, $code)) . '" title="' . esc_attr($l['name'] . __(': translation not published yet', 'alba-multilingual') . $note) . '">' . esc_html($label) . $upd . '</a>';
				} else {
					echo '<a class="alba-pill alba-add" href="' . esc_url($c->editor ? $c->editor->url($post_id, $code) : $this->new_url($post_id, $code)) . '" title="' . esc_attr(__('Translate: ', 'alba-multilingual') . $l['name']) . '">+ ' . esc_html($label) . '</a>';
				}
			}
		}
	}

	public function filter_dropdown($post_type) {
		if (!$this->core->is_translatable($post_type)) {
			return;
		}
		$cur = isset($_GET['alba_lang']) ? sanitize_key(wp_unslash($_GET['alba_lang'])) : '';
		echo '<select name="alba_lang"><option value="">' . esc_html__('All languages', 'alba-multilingual') . '</option>';
		foreach ($this->core->langs as $code => $l) {
			echo '<option value="' . esc_attr($code) . '"' . selected($cur, $code, false) . '>' . esc_html($l['name']) . '</option>';
		}
		echo '</select>';
	}

	/** Confirmation when deleting in the plugin list (with the setting "ask first") */
	public function delete_confirm() {
		if (get_option('alba_uninstall', 'ask') !== 'ask') {
			return;
		}
		$msg = __('When deleting, all settings, strings, and language and translation data of Alba are removed (including the translations from the side-by-side editor). Separate translation posts remain as normal content. Delete the plugin anyway?', 'alba-multilingual');
		ALBA_I18n::script('document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("tr[data-plugin]");if(!a||a.getAttribute("data-plugin")!==' . wp_json_encode(plugin_basename(ALBA_FILE)) . '||!e.target.closest(".delete a"))return;if(!window.confirm(' . wp_json_encode($msg) . ')){e.preventDefault();e.stopImmediatePropagation();}},true);');
	}

	public function css() {
		wp_enqueue_style('alba-admin', ALBA_URL . 'assets/admin.css', [], ALBA_VERSION);
	}

	/* ---------------------------------------------------------------
	 * Meta box in the editor
	 * ------------------------------------------------------------- */

	public function add_box() {
		foreach ($this->core->post_types as $t) {
			add_meta_box('alba_box', __('Language & Translations', 'alba-multilingual'), [$this, 'box'], $t, 'side', 'high');
		}
	}

	private function new_url($post_id, $code) {
		return wp_nonce_url(
			admin_url('admin-post.php?action=alba_new_translation&post=' . (int) $post_id . '&lang=' . rawurlencode($code)),
			'alba_new_' . (int) $post_id . '_' . $code
		);
	}

	private function candidates($post, $code) {
		return get_posts([
			'post_type'        => $post->post_type,
			'post_status'      => ['publish', 'draft', 'pending', 'private', 'future'],
			'posts_per_page'   => 100,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'post__not_in'     => [$post->ID],
			'alba_skip'         => 1,
			'meta_query'       => [$this->core->lang_meta_query($code)],
		]);
	}

	public function box($post) {
		$c = $this->core;
		wp_nonce_field('alba_save_' . $post->ID, 'alba_nonce');

		$is_new = ($post->post_status === 'auto-draft');
		$req = isset($_GET['alba_lang']) ? sanitize_key(wp_unslash($_GET['alba_lang'])) : '';
		$cur = ($is_new && isset($c->langs[$req])) ? $req : $c->post_lang($post->ID);

		echo '<p><label for="alba_lang"><strong>' . esc_html__('Language of this content', 'alba-multilingual') . '</strong></label></p>';
		echo '<select name="alba_lang" id="alba_lang" style="width:100%">';
		foreach ($c->langs as $code => $l) {
			echo '<option value="' . esc_attr($code) . '"' . selected($cur, $code, false) . '>' . esc_html($l['name']) . '</option>';
		}
		echo '</select>';

		if ($is_new) {
			echo '<p class="description">' . esc_html__('Save first, then translations can be created.', 'alba-multilingual') . '</p>';
			return;
		}

		$tr = $c->translations($post->ID);
		echo '<p style="margin-top:14px"><strong>' . esc_html__('Translations', 'alba-multilingual') . '</strong></p><ul style="margin:0">';
		foreach ($c->langs as $code => $l) {
			if ($code === $cur) {
				continue;
			}
			echo '<li style="margin-bottom:10px"><strong>' . esc_html($l['name']) . '</strong><br>';
			if (isset($tr[$code])) {
				$tid = $tr[$code];
				echo '<a href="' . esc_url(get_edit_post_link($tid)) . '">' . esc_html(get_the_title($tid) ?: __('(no title)', 'alba-multilingual')) . '</a> <em>(' . esc_html(get_post_status($tid)) . ')</em>';
				if ($c->editor && $code !== $c->default && $c->editor->outdated_real($tid)) {
					echo '<br><span style="color:#d63638"><span class="dashicons dashicons-update" style="font-size:16px;width:16px;height:16px"></span> ' . esc_html__('Original changed – update the translation and save', 'alba-multilingual') . '</span>';
				}
			} else {
				$st = $c->editor ? $c->editor->state($post->ID, $code) : '';
				if ($c->editor) {
					$lbl = ($st !== '' && $c->editor->outdated($post->ID, $code)) ? __('Update translation (original changed)', 'alba-multilingual') : ($st === 'on' ? __('Edit translation', 'alba-multilingual') : ($st === 'draft' ? __('Edit translation (not published)', 'alba-multilingual') : __('Translate (side by side)', 'alba-multilingual')));
					echo '<a class="button button-small' . ($st === '' ? ' button-primary' : '') . '" href="' . esc_url($c->editor->url($post->ID, $code)) . '">' . esc_html($lbl) . '</a><br>';
				}
				if ($this->core->allow_separate() || !$c->editor) {
					echo '<a href="' . esc_url($this->new_url($post->ID, $code)) . '" onclick="return confirm(\'' . esc_js(__('Create a separate post as a copy instead? An existing editor translation will be replaced.', 'alba-multilingual')) . '\');" style="font-size:12px">' . esc_html__('Create as separate post', 'alba-multilingual') . '</a>';
				}
				$cands = $this->candidates($post, $code);
				if ($cands) {
					echo '<br><select name="alba_link[' . esc_attr($code) . ']" style="width:100%;margin-top:4px"><option value="">' . esc_html__('… or link to an existing one', 'alba-multilingual') . '</option>';
					foreach ($cands as $p) {
						echo '<option value="' . (int) $p->ID . '">' . esc_html($p->post_title ?: __('(no title)', 'alba-multilingual')) . '</option>';
					}
					echo '</select>';
				}
			}
			echo '</li>';
		}
		echo '</ul>';
		if ($c->allow_separate() || !$c->editor) {
			echo '<p class="description">' . esc_html__('When creating, content, featured image and meta fields are copied; the new content starts as a draft.', 'alba-multilingual') . '</p>';
		}
	}

	public function save($post_id, $post) {
		$c = $this->core;
		if (!$c->is_translatable($post->post_type)) {
			return;
		}
		if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
			return;
		}
		if (!isset($_POST['alba_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['alba_nonce'])), 'alba_save_' . $post_id)) {
			return;
		}
		if (!current_user_can('edit_post', $post_id)) {
			return;
		}

		$lang = isset($_POST['alba_lang']) ? sanitize_key(wp_unslash($_POST['alba_lang'])) : '';
		if (!isset($c->langs[$lang])) {
			$lang = $c->default;
		}
		$changed = ($c->post_lang($post_id) !== $lang) || !empty($_POST['alba_link']);
		update_post_meta($post_id, '_alba_lang', $lang);
		$group = $c->group($post_id, true);

		if (!empty($_POST['alba_link']) && is_array($_POST['alba_link'])) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys and ids are cleaned inside the loop.
			foreach (wp_unslash($_POST['alba_link']) as $l => $tid) {
				$l = sanitize_key($l);
				$tid = (int) $tid;
				if (!$tid || !isset($c->langs[$l]) || $l === $lang || !current_user_can('edit_post', $tid)) {
					continue;
				}
				update_post_meta($tid, '_alba_lang', $l);
				update_post_meta($tid, '_alba_group', $group);
				delete_post_meta($post_id, '_alba_on_' . $l);
			}
		}
		$c->flush();
		if ($c->editor) {
			$c->editor->mark_synced($post_id);   // Translation saved = counts as up to date
		}
		if ($changed) {
			do_action('alba_post_links_saved', $post_id);   // Language/link changed -> clear cache
		}
	}

	/* ---------------------------------------------------------------
	 * Create translation (copy as draft)
	 * ------------------------------------------------------------- */

	public function create_translation() {
		$c = $this->core;
		$id = isset($_GET['post']) ? (int) $_GET['post'] : 0;
		$lang = isset($_GET['lang']) ? sanitize_key(wp_unslash($_GET['lang'])) : '';
		check_admin_referer('alba_new_' . $id . '_' . $lang);

		$src = $id ? get_post($id) : null;
		if (!$src || !isset($c->langs[$lang]) || !$c->is_translatable($src->post_type) || !current_user_can('edit_post', $id)) {
			wp_die(esc_html__('Not allowed.', 'alba-multilingual'));
		}

		$existing = $c->translation($id, $lang, false);
		if ($existing) {
			wp_safe_redirect(get_edit_post_link($existing, 'raw'));
			exit;
		}

		if (!$c->allow_separate() && $c->editor) {
			// Separate posts are switched off: go to the side-by-side editor instead
			wp_safe_redirect($c->editor->url($id, $lang));
			exit;
		}

		$new = $c->duplicate_post($id, $lang, false);
		if (is_wp_error($new)) {
			wp_die(esc_html($new->get_error_message()));
		}
		wp_safe_redirect(get_edit_post_link($new, 'raw'));
		exit;
	}
}

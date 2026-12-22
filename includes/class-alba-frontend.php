<?php
if (!defined('ABSPATH')) {
	exit;
}

class ALBA_Frontend {
	private $core;

	public function __construct(ALBA_Core $core) {
		$this->core = $core;
		$core->frontend = $this;

		if (is_admin()) {
			return;
		}

		add_shortcode('alba_switcher', [$this, 'shortcode']);
		add_shortcode('mml_switcher', [$this, 'shortcode']); // alias: shortcode name used before 0.12.0
		add_action('wp_head', [$this, 'hreflang'], 1);
		add_action('wp_head', [$this, 'css'], 99);
		add_filter('wp_get_nav_menu_items', [$this, 'translate_menu']);
		add_filter('wp_nav_menu_items', [$this, 'menu_switcher'], 10, 2);
		add_filter('body_class', [$this, 'body_class']);
	}

	public function body_class($classes) {
		$classes[] = 'alba-lang-' . $this->core->lang;
		return $classes;
	}

	/* ---------------------------------------------------------------
	 * Sprachumschalter
	 * ------------------------------------------------------------- */

	public function links() {
		$c = $this->core;
		$id = 0;
		if (is_singular()) {
			$id = (int) get_queried_object_id();
		} elseif (is_home() && !is_front_page()) {
			$id = (int) get_option('page_for_posts');
		}
		if ($id && !$c->is_translatable(get_post_type($id))) {
			$id = 0;
		}

		$term = 0;
		if (!$id && $c->terms && (is_category() || is_tag() || is_tax())) {
			$qo = get_queried_object();
			if ($qo instanceof WP_Term && in_array($qo->taxonomy, $c->taxonomies, true)) {
				$term = (int) $qo->term_id;
			}
		}

		$out = [];
		foreach ($c->langs as $code => $l) {
			$missing = false;
			if ($term) {
				$tid = $c->terms->translation($term, $code);
				$url = $tid ? $c->terms->link($tid, $code) : '';
				if ($url === '') {
					$missing = true;
					$url = $c->home_in($code);
				}
			} elseif ($id) {
				$tid = $c->translation($id, $code);
				if ($tid) {
					$url = $c->with_lang($code, function () use ($tid) {
						return get_permalink($tid);
					});
				} else {
					$missing = true;
					$url = $c->home_in($code);
				}
			} else {
				$url = $c->home_in($code);
			}
			$out[] = [
				'code'    => $code,
				'name'    => $l['name'],
				'url'     => $url,
				'current' => ($code === $c->lang),
				'missing' => $missing,
			];
		}
		return $out;
	}

	private function defaults($args) {
		return wp_parse_args($args, [
			'style'        => 'list',   // list | dropdown (select field) | menu (dropdown menu in the theme design)
			'display'      => 'name',   // name | code
			'hide_missing' => 0,
			'hide_current' => 0,
		]);
	}

	private function label($l, $a) {
		return $a['display'] === 'code' ? strtoupper($l['code']) : $l['name'];
	}

	public function items($args = []) {
		$a = $this->defaults($args);
		$html = '';
		foreach ($this->links() as $l) {
			if (($a['hide_missing'] && $l['missing']) || ($a['hide_current'] && $l['current'])) {
				continue;
			}
			$cls = 'alba-lang alba-lang-' . $l['code'] . ($l['current'] ? ' alba-current' : '') . ($l['missing'] ? ' alba-missing' : '');
			$html .= '<li class="' . esc_attr($cls) . '"><a href="' . esc_url($l['url']) . '" hreflang="' . esc_attr($l['code']) . '" lang="' . esc_attr($l['code']) . '"'
				. ($l['current'] ? ' aria-current="true"' : '') . '>' . esc_html($this->label($l, $a)) . '</a></li>';
		}
		return $html;
	}

	/**
	 * Dropdown menu: current language as a menu item, the others as a submenu.
	 * Uses the menu classes of the theme or block navigation so that the theme's design applies.
	 * $ctx: 'classic' (wp_nav_menu, shortcode) or 'block' (navigation block)
	 */
	public function dropdown_item($args = [], $ctx = 'classic', $items_html = '') {
		$a = $this->defaults($args);
		$block = ($ctx === 'block');
		$salient = !$block && $this->is_salient();
		$arrow = $block ? '' : $this->arrow($items_html);
		$cur = null;
		$others = [];
		foreach ($this->links() as $l) {
			if ($l['current']) {
				$cur = $l;
				continue;
			}
			if ($a['hide_missing'] && $l['missing']) {
				continue;
			}
			$others[] = $l;
		}
		if (!$cur || !$others) {
			return '';
		}

		$link = function ($l, $parent) use ($a, $block, $salient, $arrow) {
			$lab = esc_html($this->label($l, $a));
			if ($salient) {
				$lab = '<span class="menu-title-text">' . $lab . '</span>';
			}
			if ($parent && $arrow !== '') {
				$lab .= $arrow;
			}
			$attrs = ' href="' . esc_url($l['url']) . '" hreflang="' . esc_attr($l['code']) . '" lang="' . esc_attr($l['code']) . '"' . ($parent ? ' aria-haspopup="true"' : '');
			if ($block) {
				return '<a class="wp-block-navigation-item__content"' . $attrs . '><span class="wp-block-navigation-item__label">' . $lab . '</span></a>';
			}
			return '<a' . $attrs . '>' . $lab . '</a>';
		};

		$sub = '';
		foreach ($others as $l) {
			$cls = ($block ? 'wp-block-navigation-item wp-block-navigation-link' : 'menu-item menu-item-type-custom menu-item-object-custom')
				. ' alba-lang alba-lang-' . $l['code'] . ($l['missing'] ? ' alba-missing' : '');
			$sub .= '<li class="' . esc_attr($cls) . '">' . $link($l, false) . '</li>';
		}

		$pcls = ($block ? 'wp-block-navigation-item has-child wp-block-navigation-submenu' : 'menu-item menu-item-type-custom menu-item-object-custom menu-item-has-children')
			. ' alba-dd alba-lang alba-lang-' . $cur['code'] . ' alba-current';
		$icon = $block
			? '<span class="wp-block-navigation__submenu-icon"><svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M1.50002 4L6.00002 8L10.5 4" stroke="currentColor" stroke-width="1.5"></path></svg></span>'
			: '';
		return '<li class="' . esc_attr($pcls) . '">' . $link($cur, true) . $icon
			. '<ul class="' . ($block ? 'wp-block-navigation__submenu-container wp-block-navigation-submenu' : 'sub-menu') . '">' . $sub . '</ul></li>';
	}

	private function is_salient() {
		$t = wp_get_theme();
		return in_array('salient', [strtolower((string) $t->get_stylesheet()), strtolower((string) $t->get_template())], true);
	}

	/**
	 * Does the theme (Salient: "Header Dropdown Arrows") show an arrow on menu items with a submenu?
	 * Returns [bool, reason] (the reason appears in the settings).
	 */
	public function arrow_report($items_html = '') {
		$items_html = (string) $items_html;
		if (strpos($items_html, 'sf-sub-indicator') !== false) {
			return [true, __('Other menu items with a submenu already show an arrow.', 'alba-multilingual')];
		}
		if ($items_html !== '' && !$this->is_salient() && preg_match('/menu-item-has-children/', $items_html)) {
			return [false, __('Other menu items with a submenu show no arrow.', 'alba-multilingual')];
		}
		if ($this->is_salient()) {
			$o = function_exists('get_nectar_theme_options') ? get_nectar_theme_options() : get_option('salient_redux', []);
			if (is_array($o) && isset($o['header-dropdown-arrows']) && is_scalar($o['header-dropdown-arrows'])) {
				$val = strtolower((string) $o['header-dropdown-arrows']);
				if (in_array($val, ['', '0', 'off', 'hide', 'none', 'false', 'no', 'disabled'], true)) {
					return [false, __('The Salient option "header-dropdown-arrows" is switched off.', 'alba-multilingual')];
				}
				/* translators: %s: value of a Salient option */
				return [true, sprintf(__('The Salient option "header-dropdown-arrows" is not switched off (value: %s).', 'alba-multilingual'), $val)];
			}
			if (is_array($o)) {
				foreach ($o as $k => $v) {
					if (!is_string($k) || !preg_match('/arrow/i', $k) || preg_match('/slider|carousel|lightbox|back-?to|woo|portfolio|blog|related|next|prev|scroll/i', $k)) {
						continue;
					}
					if (in_array(strtolower(is_scalar($v) ? (string) $v : ''), ['1', 'on', 'true', 'yes'], true)) {
						/* translators: %s: name of a theme option */
						return [true, sprintf(__('Salient option "%s" is on.', 'alba-multilingual'), $k)];
					}
				}
			}
			$seen = [];
			if (is_array($o)) {
				foreach ($o as $k => $v) {
					if (is_string($k) && preg_match('/arrow|dropdown|indicator/i', $k) && is_scalar($v) && count($seen) < 8) {
						$seen[] = $k . '=' . substr((string) $v, 0, 20);
					}
				}
			}
			/* translators: %s: list of Salient option names and values */
			$msg = __('No active arrow option found in the Salient settings. Choose "Always show" if the arrow is wanted anyway. Related options found: %s', 'alba-multilingual');
			return [false, sprintf($msg, $seen ? implode(', ', $seen) : '–')];
		}
		if (apply_filters('alba_theme_dropdown_arrow', false)) {
			return [true, __('Enabled by the filter alba_theme_dropdown_arrow.', 'alba-multilingual')];
		}
		return [false, __('The theme could not be asked about arrows. Choose "Always show" if the arrow is wanted.', 'alba-multilingual')];
	}

	private function theme_shows_arrows($items_html) {
		$r = $this->arrow_report($items_html);
		return $r[0];
	}

	/** Arrow markup for the dropdown menu item (setting: automatic / always / never) */
	private function arrow($items_html = '') {
		$mode = get_option('alba_dd_arrow', 'auto');
		if ($mode === 'off' || ($mode === 'auto' && !$this->theme_shows_arrows($items_html))) {
			return '';
		}
		if ($this->is_salient()) {
			return '<span class="sf-sub-indicator"><i class="icon-angle-down" aria-hidden="true"></i></span>';
		}
		return '<span class="alba-arrow" aria-hidden="true"><svg viewBox="0 0 12 12" width="10" height="10" fill="none"><path d="M1.5 4L6 8l4.5-4" stroke="currentColor" stroke-width="1.5"/></svg></span>';
	}

	public function render($args = []) {
		$a = $this->defaults($args);
		if ($a['style'] === 'menu') {
			$item = $this->dropdown_item($a, 'classic');
			return $item === '' ? '' : '<ul class="alba-switcher alba-menu menu">' . $item . '</ul>';
		}
		if ($a['style'] === 'dropdown') {
			$html = '<select class="alba-switcher alba-dropdown" aria-label="' . esc_attr__('Language', 'alba-multilingual') . '" onchange="if(this.value)location.href=this.value">';
			foreach ($this->links() as $l) {
				if (($a['hide_missing'] && $l['missing']) || ($a['hide_current'] && $l['current'])) {
					continue;
				}
				$html .= '<option value="' . esc_url($l['url']) . '"' . selected($l['current'], true, false) . '>' . esc_html($this->label($l, $a)) . '</option>';
			}
			return $html . '</select>';
		}
		return '<ul class="alba-switcher">' . $this->items($a) . '</ul>';
	}

	public function shortcode($atts) {
		$atts = shortcode_atts([
			'style'        => 'list',
			'display'      => 'name',
			'hide_missing' => 0,
			'hide_current' => 0,
		], $atts, 'alba_switcher');
		$atts['hide_missing'] = (int) $atts['hide_missing'];
		$atts['hide_current'] = (int) $atts['hide_current'];
		return $this->render($atts);
	}

	/** Automatically append the switcher to a menu (setting) */
	public function menu_switcher($items, $args) {
		$loc = get_option('alba_menu_location', '');
		if ($loc && isset($args->theme_location) && $args->theme_location === $loc) {
			$args = [
				'display'      => get_option('alba_display', 'name'),
				'hide_missing' => (int) get_option('alba_hide_missing', 0),
			];
			$dd = get_option('alba_menu_style', 'list') === 'dropdown' ? $this->dropdown_item($args, 'classic', $items) : '';
			$items .= $dd !== '' ? $dd : $this->items($args);
		}
		return $items;
	}

	public function css() {
		// Printed late in the head on purpose, so that it comes after the theme's styles
		wp_register_style('alba', false, [], ALBA_VERSION);
		wp_add_inline_style('alba', '.alba-switcher:not(select){list-style:none;margin:0;padding:0;display:flex;gap:.75rem;flex-wrap:wrap}.alba-current a{font-weight:700}.alba-missing a{opacity:.6}select.alba-switcher{font:inherit;color:inherit;background:transparent;border:1px solid currentColor;border:1px solid color-mix(in srgb,currentColor 35%,transparent);border-radius:4px;padding:.25em .5em;cursor:pointer}.alba-menu{align-items:flex-start}.alba-menu li{position:relative;list-style:none}.alba-menu .sub-menu{display:none;position:absolute;left:0;top:100%;min-width:100%;z-index:9999;list-style:none;margin:0;padding:.25rem 0;background:var(--alba-sub-bg,#fff);color:var(--alba-sub-color,#1d2327);box-shadow:0 4px 16px rgba(0,0,0,.12);border-radius:4px}.alba-menu li:hover>.sub-menu,.alba-menu li:focus-within>.sub-menu{display:block}.alba-menu .sub-menu a{display:block;padding:.4rem .9rem;white-space:nowrap;color:inherit;text-decoration:none}.alba-menu .sub-menu a:hover{background:rgba(0,0,0,.06)}.alba-menu>li>a{color:inherit;text-decoration:none}.alba-arrow{display:inline-block;margin-left:.35em;vertical-align:middle;line-height:0}.alba-dd>a .sf-sub-indicator~.sf-sub-indicator{display:none}');
		wp_print_styles('alba');
	}

	/* ---------------------------------------------------------------
	 * hreflang
	 * ------------------------------------------------------------- */

	/** Alternative language versions of the current page: language => URL (empty if there are none) */
	public function alternate_links() {
		$c = $this->core;
		$links = [];

		if (is_singular()) {
			$id = (int) get_queried_object_id();
			if (!$id || !$c->is_translatable(get_post_type($id))) {
				return [];
			}
			foreach ($c->translations($id) as $code => $tid) {
				if (get_post_status($tid) !== 'publish') {
					continue;
				}
				$links[$code] = $c->with_lang($code, function () use ($tid) {
					return get_permalink($tid);
				});
			}
			foreach ($c->langs as $code => $l) {
				if (!isset($links[$code]) && $c->translation($id, $code) === $id) {
					$links[$code] = $c->with_lang($code, function () use ($id) {
						return get_permalink($id);
					});
				}
			}
			if (count($links) < 2) {
				return [];
			}
		} elseif ($c->terms && (is_category() || is_tag() || is_tax()) && ($qo = get_queried_object()) instanceof WP_Term && in_array($qo->taxonomy, $c->taxonomies, true)) {
			foreach ($c->terms->translations($qo->term_id) as $code => $tid) {
				$u = $c->terms->link($tid, $code);
				if ($u !== '') {
					$links[$code] = $u;
				}
			}
			if (count($links) < 2) {
				return [];
			}
		} elseif (is_front_page() || is_home()) {
			foreach ($c->home_languages() as $code) {
				$links[$code] = $c->home_in($code);
			}
			if (count($links) < 2) {
				return [];
			}
		} else {
			return [];
		}
		return $links;
	}

	public function hreflang() {
		$links = $this->alternate_links();
		if (!$links) {
			return;
		}
		foreach ($links as $code => $url) {
			echo '<link rel="alternate" hreflang="' . esc_attr($code) . '" href="' . esc_url($url) . '" />' . "\n";
		}
		$c = $this->core;
		$x = isset($links[$c->default]) ? $links[$c->default] : reset($links);
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($x) . '" />' . "\n";
	}

	/* ---------------------------------------------------------------
	 * Menus: redirect entries to translations
	 * ------------------------------------------------------------- */

	public function translate_menu($items) {
		if (is_admin() || !is_array($items)) {
			return $items;
		}
		$c = $this->core;
		$lang = $c->lang;
		$home = untrailingslashit(set_url_scheme(get_option('home')));

		foreach ($items as $k => $it) {
			if ($it->type === 'post_type' && $c->is_translatable($it->object)) {
				$oid = (int) $it->object_id;
				if ($c->post_lang($oid) === $lang) {
					continue;
				}
				$tid = $c->translation($oid, $lang);
				if (!$tid) {
					unset($items[$k]);   // no translation -> hide entry
					continue;
				}
				if ($it->title === get_the_title($oid)) {
					$it->title = get_the_title($tid);
				}
				$it->object_id = (string) $tid;
				$it->url = get_permalink($tid);
			} elseif ($it->type === 'taxonomy' && $c->terms && in_array($it->object, $c->taxonomies, true)) {
				$oid = (int) $it->object_id;
				if ($c->terms->lang($oid) === $lang) {
					continue;
				}
				$tid = $c->terms->translation($oid, $lang);
				$link = $tid ? $c->terms->link($tid, $lang) : '';
				if ($link === '') {
					unset($items[$k]);
					continue;
				}
				$orig = get_term($oid);
				$trm = get_term($tid);
				if ($orig && $trm && !is_wp_error($orig) && !is_wp_error($trm) && $it->title === $orig->name) {
					$it->title = $trm->name;
				}
				$it->object_id = (string) $tid;
				$it->url = $link;
			} elseif ($it->type === 'custom' && untrailingslashit($it->url) === $home) {
				$it->url = $c->home_in($lang);
			}
		}
		return array_values($items);
	}
}

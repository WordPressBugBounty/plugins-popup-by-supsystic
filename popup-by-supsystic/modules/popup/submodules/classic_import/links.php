<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The places that open or show a Classic popup, switched to its CES copy with "Use the CES copy on the site" and put
 * back exactly with "Back to the Classic popup":
 * - links and menu items "#ppsShowPopUp_5" (href, menu URL, menu title attribute) → "#supsystic-ces-popup-12";
 * - onclick calls ppsShowPopup(5) / ppsShowPopUpOnClick(5, this) / ppsCheckShowPopup(5) → supsysticCesShowPopup(12…);
 * - shortcodes [supsystic-show-popup id=5] (a link target, or with load=1 the popup itself), [supsystic-popup id=5],
 *   [supsystic-popup-content id=5] (shown in the page) → the CES shortcode or link;
 * in posts and pages of any type, Elementor data, text / HTML / block widgets and menu items. The text of each place
 * before the change is kept (option OPTION); a place edited since gets only the switched parts put back.
 * What is not found (a theme template, another plugin) is covered by the alias (ClassicImportAliasPpsgen) while the
 * CES copy is in use.
 */
class ClassicImportLinksPpsgen
{
  const OPTION = 'ppsgen_classic_popup_links';
  const ALIAS_OPTION = 'ppsgen_classic_popup_alias';

  /** Every place that may name a Classic popup */
  protected function locations(): array
  {
    global $wpdb;
    $likes = ['%ppsShowPopUp%', '%supsystic-show-popup%', '%[supsystic-popup%', '%ppsCheckShowPopup%'];
    $where = function (string $col) use ($wpdb, $likes): string {
      return '(' . implode(' OR ', array_map(function ($l) use ($wpdb, $col) {
        return $wpdb->prepare("{$col} LIKE %s", $l);
      }, $likes)) . ')';
    };
    $out = [];
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the LIKE clauses are prepared above
    $posts = (array) $wpdb->get_results("SELECT ID, post_title, post_type, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type NOT IN ('revision') AND post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (" . $where('post_content') . ' OR ' . $where('post_excerpt') . ') LIMIT 2000', ARRAY_A);
    foreach ($posts as $p) {
      $title = $p['post_title'] !== '' ? (string) $p['post_title'] : '#' . $p['ID'];
      if ($p['post_type'] !== 'nav_menu_item') {
        $out['post:' . $p['ID']] = ['kind' => 'post', 'id' => (int) $p['ID'], 'title' => $title, 'type' => (string) $p['post_type'], 'content' => (string) $p['post_content']];
      } else {
        // A menu item's title attribute
        $out['excerpt:' . $p['ID']] = ['kind' => 'excerpt', 'id' => (int) $p['ID'], 'title' => $this->menuItemTitle((int) $p['ID']), 'type' => 'nav_menu_item', 'content' => (string) $p['post_excerpt']];
      }
    }
    $metas = (array) $wpdb->get_results("SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_elementor_data', '_menu_item_url') AND " . $where('meta_value') . ' LIMIT 2000', ARRAY_A);
    // phpcs:enable
    foreach ($metas as $m) {
      $post = get_post((int) $m['post_id']);
      if (!$post || $post->post_status === 'trash' || $post->post_type === 'revision') {
        continue;
      }
      $menu = $m['meta_key'] === '_menu_item_url';
      $out['meta:' . $m['meta_id']] = ['kind' => 'meta', 'id' => (int) $m['meta_id'], 'post' => (int) $m['post_id'],
        'title' => $menu ? $this->menuItemTitle((int) $m['post_id']) : $post->post_title . ' (Elementor)', 'type' => $menu ? 'nav_menu_item' : (string) $post->post_type, 'content' => (string) $m['meta_value']];
    }
    foreach (['widget_text', 'widget_block', 'widget_custom_html'] as $option) {
      $value = get_option($option);
      if (!is_array($value)) {
        continue;
      }
      foreach ($value as $num => $widget) {
        if (!is_array($widget)) {
          continue;
        }
        foreach (['text', 'content'] as $prop) {
          if (isset($widget[$prop]) && is_string($widget[$prop]) && preg_match('/ppsShowPopUp|supsystic-show-popup|\[supsystic-popup|ppsCheckShowPopup/i', $widget[$prop])) {
            $out['option:' . $option . ':' . $num . ':' . $prop] = ['kind' => 'option', 'id' => (int) $num, 'key' => $option . ':' . $prop,
              'title' => sprintf(__('Widget "%s"', 'popup-by-supsystic'), !empty($widget['title']) ? $widget['title'] : $option . ' #' . $num), 'type' => 'widget', 'content' => $widget[$prop]];
          }
        }
      }
    }
    return $out;
  }

  protected function menuItemTitle(int $itemId): string
  {
    $item = get_post($itemId);
    $title = $item && $item->post_title !== '' ? $item->post_title : '#' . $itemId;
    return sprintf(__('Menu item "%s"', 'popup-by-supsystic'), $title);
  }

  /**
   * The text with Classic popup $classicId switched to CES popup $cesId.
   * @return array [new text, pairs [from, to]]
   */
  public function switchText(string $text, int $classicId, int $cesId): array
  {
    $pairs = [];
    $id = (string) $classicId;
    $rules = [
      // "#ppsShowPopUp_5" in links, menu URLs and titles
      '/#ppsShowPopUp_' . $id . '(?!\d)/' => function () use ($cesId) {
        return '#supsystic-ces-popup-' . $cesId;
      },
      // onclick calls
      '/\bppsShowPopUpOnClick\s*\(\s*' . $id . '\s*,/' => function () use ($cesId) {
        return 'supsysticCesShowPopup(' . $cesId . ',';
      },
      '/\b(?:ppsShowPopup|ppsCheckShowPopup)\s*\(\s*' . $id . '\s*\)/' => function () use ($cesId) {
        return 'supsysticCesShowPopup(' . $cesId . ')';
      },
      // Shortcodes (id=5, id="5", id=\"5\" in page builder JSON); the CES ones are written without quotes so they fit JSON too
      '/\[supsystic-show-popup(?=[\s\]])([^\]]*?)\bid(?:=|%3D)\\\\?["\']?' . $id . '\\\\?["\']?(?!\d)([^\]]*)\]/' => function ($m) use ($cesId) {
        return preg_match('/\bload\s*=\s*\\\\?["\']?(?:1|true|yes)/i', $m[1] . $m[2]) ? '[supsystic-ces-popup id=' . $cesId . ']' : '#supsystic-ces-popup-' . $cesId;
      },
      '/\[supsystic-popup-content(?=[\s\]])[^\]]*?\bid(?:=|%3D)\\\\?["\']?' . $id . '\\\\?["\']?(?!\d)[^\]]*\]/' => function () use ($cesId) {
        return '[supsystic-ces-popup id=' . $cesId . ' embed=1 forceshow=1]';
      },
      '/\[supsystic-popup(?=[\s\]])[^\]]*?\bid(?:=|%3D)\\\\?["\']?' . $id . '\\\\?["\']?(?!\d)[^\]]*\]/' => function () use ($cesId) {
        return '[supsystic-ces-popup id=' . $cesId . ']';
      },
    ];
    foreach ($rules as $re => $to) {
      $text = (string) preg_replace_callback($re, function ($m) use ($to, &$pairs) {
        $new = $to($m);
        $pairs[] = [$m[0], $new];
        return $new;
      }, $text);
    }
    return [$text, $pairs];
  }

  /**
   * "Use the CES copy on the site": every place that names Classic popup $classicId now names CES popup $cesId.
   * @return array ['links' => count, 'places' => [['title', 'type', 'url', 'count']]]
   */
  public function switchToCes(int $classicId, int $cesId): array
  {
    $all = get_option(self::OPTION, []);
    $all = is_array($all) ? $all : [];
    $done = isset($all[$classicId]) && is_array($all[$classicId]) ? $all[$classicId] : [];
    $links = 0;
    foreach ($this->locations() as $key => $loc) {
      [$new, $pairs] = $this->switchText($loc['content'], $classicId, $cesId);
      if (!$pairs || $new === $loc['content'] || !$this->write($loc, $new)) {
        continue;
      }
      $entry = $done[$key] ?? ['original' => $loc['content'], 'pairs' => []];
      $entry['pairs'] = array_merge((array) $entry['pairs'], $pairs);
      $entry['replaced'] = $new;
      $entry['title'] = $loc['title'];
      $entry['type'] = $loc['type'];
      $entry['at'] = current_time('mysql');
      $done[$key] = $entry;
      $links += count($pairs);
    }
    $all[$classicId] = $done;
    update_option(self::OPTION, $all, false);
    $this->setAlias($classicId, $cesId);
    return ['links' => $links, 'places' => $this->places($classicId)];
  }

  /** "Back to the Classic popup": every place switched for this popup gets its text back */
  public function backToClassic(int $classicId): array
  {
    $all = get_option(self::OPTION, []);
    $all = is_array($all) ? $all : [];
    $restored = 0;
    foreach ((array) ($all[$classicId] ?? []) as $key => $entry) {
      $loc = $this->read((string) $key);
      if ($loc === null) {
        unset($all[$classicId][$key]);
        continue;
      }
      if ($loc['content'] === (string) ($entry['replaced'] ?? '')) {
        $content = (string) $entry['original'];
      } else {
        // Edited since: only the switched parts go back
        $content = $loc['content'];
        foreach (array_reverse((array) $entry['pairs']) as $pair) {
          $pos = strpos($content, (string) $pair[1]);
          if ($pos !== false) {
            $content = substr_replace($content, (string) $pair[0], $pos, strlen((string) $pair[1]));
          }
        }
      }
      if ($content === $loc['content'] || $this->write($loc, $content)) {
        unset($all[$classicId][$key]);
        $restored++;
      }
    }
    if (empty($all[$classicId])) {
      unset($all[$classicId]);
    }
    update_option(self::OPTION, $all, false);
    $this->setAlias($classicId, 0);
    return ['places' => $restored];
  }

  /** The places switched for a popup, for the report */
  public function places(int $classicId): array
  {
    $all = get_option(self::OPTION, []);
    $out = [];
    foreach ((array) ($all[$classicId] ?? []) as $key => $entry) {
      $out[] = ['title' => (string) ($entry['title'] ?? $key), 'type' => (string) ($entry['type'] ?? ''), 'url' => $this->editUrl((string) $key), 'count' => count((array) ($entry['pairs'] ?? []))];
    }
    return $out;
  }

  protected function editUrl(string $key): string
  {
    global $wpdb;
    $parts = explode(':', $key);
    if ($parts[0] === 'post') {
      return (string) get_edit_post_link((int) $parts[1], 'raw');
    }
    if ($parts[0] === 'excerpt') {
      return admin_url('nav-menus.php');
    }
    if ($parts[0] === 'meta') {
      $row = $wpdb->get_row($wpdb->prepare("SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_id = %d", (int) $parts[1]), ARRAY_A);
      if ($row && $row['meta_key'] === '_menu_item_url') {
        return admin_url('nav-menus.php');
      }
      return $row ? (string) get_edit_post_link((int) $row['post_id'], 'raw') : '';
    }
    return admin_url('widgets.php');
  }

  /** Classic id => CES id of the popups switched to their CES copy (small, read on the site by the alias) */
  public function setAlias(int $classicId, int $cesId): void
  {
    $alias = get_option(self::ALIAS_OPTION, []);
    $alias = is_array($alias) ? $alias : [];
    if ($cesId > 0) {
      $alias[$classicId] = $cesId;
    } else {
      unset($alias[$classicId]);
    }
    if ($alias) {
      update_option(self::ALIAS_OPTION, $alias, true);
    } else {
      delete_option(self::ALIAS_OPTION);
    }
  }

  protected function read(string $key): ?array
  {
    global $wpdb;
    $parts = explode(':', $key);
    if ($parts[0] === 'post') {
      $content = $wpdb->get_var($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", (int) $parts[1]));
      return $content === null ? null : ['kind' => 'post', 'id' => (int) $parts[1], 'content' => (string) $content];
    }
    if ($parts[0] === 'excerpt') {
      $content = $wpdb->get_var($wpdb->prepare("SELECT post_excerpt FROM {$wpdb->posts} WHERE ID = %d", (int) $parts[1]));
      return $content === null ? null : ['kind' => 'excerpt', 'id' => (int) $parts[1], 'content' => (string) $content];
    }
    if ($parts[0] === 'meta') {
      $row = $wpdb->get_row($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", (int) $parts[1]), ARRAY_A);
      return $row ? ['kind' => 'meta', 'id' => (int) $parts[1], 'post' => (int) $row['post_id'], 'content' => (string) $row['meta_value']] : null;
    }
    if ($parts[0] === 'option' && count($parts) === 4) {
      $value = get_option($parts[1]);
      if (!is_array($value) || !isset($value[$parts[2]][$parts[3]])) {
        return null;
      }
      return ['kind' => 'option', 'id' => (int) $parts[2], 'key' => $parts[1] . ':' . $parts[3], 'content' => (string) $value[$parts[2]][$parts[3]]];
    }
    return null;
  }

  /** Written straight to the database (no revision, no content filters), then the caches are cleared */
  protected function write(array $loc, string $content): bool
  {
    global $wpdb;
    if ($loc['kind'] === 'post' || $loc['kind'] === 'excerpt') {
      $ok = $wpdb->update($wpdb->posts, [$loc['kind'] === 'post' ? 'post_content' : 'post_excerpt' => $content], ['ID' => $loc['id']]);
      clean_post_cache($loc['id']);
      return $ok !== false;
    }
    if ($loc['kind'] === 'meta') {
      $ok = $wpdb->update($wpdb->postmeta, ['meta_value' => $content], ['meta_id' => $loc['id']]);
      wp_cache_delete((int) $loc['post'], 'post_meta');
      delete_post_meta((int) $loc['post'], '_elementor_element_cache');
      if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
        \Elementor\Plugin::$instance->files_manager->clear_cache();
      }
      return $ok !== false;
    }
    if ($loc['kind'] === 'option') {
      [$option, $prop] = explode(':', $loc['key']);
      $value = get_option($option);
      if (!is_array($value) || !isset($value[$loc['id']])) {
        return false;
      }
      $value[$loc['id']][$prop] = $content;
      return update_option($option, $value);
    }
    return false;
  }
}

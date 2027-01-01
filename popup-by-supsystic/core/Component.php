<?php

if (!defined('ABSPATH')) {
  exit();
}

class ComponentPpsgen
{
  public $namePrefix = '';
  public $css = '';
  protected $_frame;
  protected $requestedGoogleFonts = [];

  public function __construct(FramePpsgen $frame, string $token)
  {
    if ($token !== $frame->getInternalToken()) {
      throw new \Exception('Direct instantiation not allowed');
    }
    $this->_frame = $frame;
  }

  public function getFrame(): FramePpsgen
  {
    return $this->_frame;
  }

  public function getCss()
  {
    return $this->css;
  }

  public function setCss($css)
  {
    $this->css .= $css . PHP_EOL;
  }

  public function cleanCss()
  {
    $this->css = '';
    $this->requestedGoogleFonts = [];
  }

  public function setNamePrefix($prefix = '')
  {
    $this->namePrefix = esc_attr($prefix);
  }

  public function nameToClassId($name, $params = [])
  {
    if (!empty($params['attrs']) && strpos($params['attrs'], 'id="') !== false) {
      preg_match('/id="(.+)"/ui', $params['attrs'], $idMatches);
      if (!empty($idMatches[1])) {
        return $idMatches[1];
      }
    }
    return str_replace(['[', ']'], '', $name);
  }

  public function echoEscapedHtml($html)
  {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo $this->getFrame()->core('helper')->wpKses($html);
  }

  public function skipHtmlEscape($safe_text, $text)
  {
    return $text;
  }

  public function input($name, $params = ['attrs' => '', 'type' => 'text', 'value' => ''])
  {
    $defaults = ['attrs' => '', 'type' => 'text', 'value' => ''];
    $params = wp_parse_args($params, $defaults);
    $params['attrs'] .= $this->_dataToAttrs($params);

    if (!empty($params['required'])) {
      $params['attrs'] .= ' required ';
    }
    if (!empty($params['placeholder'])) {
      $params['attrs'] .= ' placeholder="' . esc_attr($params['placeholder']) . '"';
    }
    if (!empty($params['disabled'])) {
      $params['attrs'] .= ' disabled ';
    }
    if (!empty($params['readonly'])) {
      $params['attrs'] .= ' readonly ';
    }

    echo '<input type="' . esc_attr($params['type']) . '" name="' . (!empty(esc_attr($name)) ? esc_attr($this->namePrefix) . esc_attr($name) : '') . '" value="' . esc_attr($params['value']) . '" ';
    if (!empty($params['attrs'])) {
      $this->echoEscapedHtml($params['attrs']);
    }
    echo ' />';
  }

  private function _dataToAttrs($params)
  {
    $res = '';
    foreach ($params as $k => $v) {
      if (strpos($k, 'data-') === 0) {
        $res .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
      }
    }
    return $res;
  }

  public function text($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'text';
    $this->input($name, $params);
  }

  public function number($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'number';
    $this->input($name, $params);
  }

  public function email($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'email';
    $this->input($name, $params);
  }

  public function phone($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'tel';
    $this->input($name, $params);
  }

  public function date($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'date';
    $this->input($name, $params);
  }

  public function password($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'password';
    $this->input($name, $params);
  }

  public function datetime($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'datetime-local';
    $this->input($name, $params);
  }

  public function month($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'month';
    $this->input($name, $params);
  }

  public function week($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'week';
    $this->input($name, $params);
  }

  public function time($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'time';
    $this->input($name, $params);
  }

  public function url($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'url';
    $this->input($name, $params);
  }

  public function range($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'range';
    $this->input($name, $params);
  }

  public function color($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'color';
    $this->input($name, $params);
  }

  public function hidden($name, $params = ['attrs' => '', 'value' => ''])
  {
    $params['type'] = 'hidden';
    $this->input($name, $params);
  }

  public function checkbox($name, $params = ['attrs' => '', 'value' => '', 'checked' => false])
  {
    $params['type'] = 'checkbox';
    $params['checked'] = !empty($params['checked']) ? 'checked' : '';
    if (empty($params['value'])) {
      $params['value'] = 1;
    }
    $this->input($name, ['type' => 'hidden', 'value' => 0]);
    $this->input($name, $params);
  }

  public function checkboxToggle($name, $params = ['attrs' => '', 'class' => '', 'label' => '', 'value' => '', 'checked' => ''])
  {
    $params['class'] = !empty($params['class']) ? $params['class'] : '';
    $params['type'] = 'checkbox';
    $params['checked'] = isset($params['checked']) && $params['checked'] ? 'checked' : '';
    if (empty($params['value'])) {
      $params['value'] = 1;
    }
    $id = empty($params['id']) ? $this->nameToClassId($name) . wp_rand(9, 9999) : $params['id'];
    $params['attrs'] = 'id="' . esc_attr($id) . '" class="' . esc_attr($params['class']) . '" ' . $params['checked'];
    echo '<div class="ppsgenSwitchWrapper">';
    echo '<div class="ppsgenSwitch">';
    $this->input($name, ['type' => 'hidden', 'value' => 0]);
    $this->input($name, $params);
    echo '<label for="' . esc_attr($id) . '" class=""></label>';
    echo '</div>';
    echo '<label for="' . esc_attr($id) . '" class="">';
    echo esc_html($params['label'] ?? '');
    echo '</label>';
    echo '</div>';
  }

  public function select($name, $params = ['options' => [], 'attrs' => '', 'class' => '', 'selected' => ''])
  {
    $attrs = isset($params['attrs']) ? esc_attr($params['attrs']) : '';
    $class = isset($params['class']) ? esc_attr($params['class']) : '';
    $selected = isset($params['selected']) ? $params['selected'] : '';
    echo '<select name="' . esc_attr($this->namePrefix) . esc_attr($name) . '" ' . ' class="' . esc_attr($class) . '" ' . esc_attr($attrs) . '>';

    foreach ($params['options'] as $value => $label) {
      // CES 2.3.0: an array is a group of options (<optgroup label="key">)
      if (is_array($label)) {
        echo '<optgroup label="' . esc_attr((string) $value) . '">';
        foreach ($label as $groupValue => $groupLabel) {
          echo '<option value="' . esc_attr($groupValue) . '"' . esc_attr(selected($selected, $groupValue, false)) . '>' . esc_html($groupLabel) . '</option>';
        }
        echo '</optgroup>';
        continue;
      }
      $isSelected = selected($selected, $value, false);
      echo '<option value="' . esc_attr($value) . '"' . esc_attr($isSelected) . '>' . esc_html($label) . '</option>';
    }

    echo '</select>';
  }

  public function selectmultiple($name, $params = ['options' => [], 'attrs' => '', 'class' => '', 'selected' => ''])
  {
    $attrs = isset($params['attrs']) ? esc_attr($params['attrs']) : '';
    $class = isset($params['class']) ? esc_attr($params['class']) : '';
    $selectedList = isset($params['selected']) ? $params['selected'] : [];
    echo '<select multiple="multiple"  name="' . esc_attr($this->namePrefix) . esc_attr($name) . '" ' . ' class="' . esc_attr($class) . '" ' . esc_attr($attrs) . '>';
    if (!empty($params['options'])) {
      foreach ($params['options'] as $value => $label) {
        $selected = in_array($value, (array) $selectedList) ? ' selected="true"' : '';
        echo '<option value="' . esc_attr($value) . '"' . esc_attr($selected) . '>' . esc_html($label) . '</option>';
      }
    }
    echo '</select>';
  }

  /**
   * Searchable multi-select of pages, posts, products (any public post type), terms of public taxonomies and special
   * pages. Values: 'post:<ID>', 'term:<taxonomy>:<term_id>', 'special:<key>' (PopupTargetingPpsgen). Only the chosen
   * items are printed (as chips with their titles); the rest comes from the admin AJAX search (popup › searchTargets).
   *
   * @param string $name   field name without "[]", e.g. '[show_targets]' (the name prefix is added)
   * @param array  $params selected: chosen targets; scope: 'all' or 'products' (products only); placeholder; id
   */
  public function targetPicker($name, $params = [])
  {
    $params = wp_parse_args($params, ['selected' => [], 'scope' => 'all', 'placeholder' => '', 'id' => '', 'label' => '']);
    $this->loadTargetPicker();
    $scope = in_array($params['scope'], ['products', 'shop'], true) ? $params['scope'] : 'all';
    $selected = $scope === 'shop' ? PopupTargetingPpsgen::sanitizeShopTargets($params['selected']) : PopupTargetingPpsgen::sanitizeTargets($params['selected'], $scope === 'products');
    $labels = PopupTargetingPpsgen::describeTargets($selected);
    $fieldName = $this->namePrefix . $name . '[]';
    $id = $params['id'] !== '' ? (string) $params['id'] : 'ppsgenTargetPicker' . $this->nameToClassId($name) . wp_rand(10, 99999);
    $placeholder = $params['placeholder'] !== '' ? (string) $params['placeholder'] : ($scope === 'products' ? __('Search products…', 'popup-by-supsystic') : ($scope === 'shop' ? __('Search products, categories…', 'popup-by-supsystic') : __('Search pages, posts, products, categories, tags…', 'popup-by-supsystic')));
    $label = $params['label'] !== '' ? (string) $params['label'] : $placeholder;
    echo '<div class="ppsgenTargetPicker" id="' . esc_attr($id) . '" data-name="' . esc_attr($fieldName) . '" data-scope="' . esc_attr($scope) . '">';
    // Always sent, so the saved settings keep the key (= this format) even with nothing chosen
    echo '<input type="hidden" name="' . esc_attr($fieldName) . '" value="" />';
    echo '<ul class="ppsgenTargetPickerChips">';
    foreach ($selected as $target) {
      $chipLabel = $labels[$target]['label'] ?? $target;
      echo '<li class="ppsgenTargetPickerChip" data-value="' . esc_attr($target) . '">';
      echo '<span class="ppsgenTargetPickerChipType">' . esc_html($labels[$target]['type'] ?? '') . '</span>';
      echo '<span class="ppsgenTargetPickerChipLabel">' . esc_html($chipLabel) . '</span>';
      /* translators: %s: name of a page, post, product, category... chosen in the picker */
      echo '<button type="button" class="ppsgenTargetPickerChipRemove" aria-label="' . esc_attr(sprintf(__('Remove %s', 'popup-by-supsystic'), $chipLabel)) . '">&times;</button>';
      echo '<input type="hidden" name="' . esc_attr($fieldName) . '" value="' . esc_attr($target) . '" />';
      echo '</li>';
    }
    echo '</ul>';
    echo '<div class="ppsgenTargetPickerField">';
    echo '<span class="dashicons dashicons-search" aria-hidden="true"></span>';
    echo '<input type="text" class="ppsgenTargetPickerSearch" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr($id . '-list') . '" aria-label="' . esc_attr($label) . '" placeholder="' . esc_attr($placeholder) . '" autocomplete="off" spellcheck="false" data-ppsgen-no-dirty="1" />';
    echo '</div>';
    echo '<div class="ppsgenTargetPickerDrop" id="' . esc_attr($id . '-list') . '" role="listbox" aria-multiselectable="true" aria-label="' . esc_attr($label) . '" hidden></div>';
    echo '</div>';
  }

  /** Script and styles of targetPicker() (admin), once */
  public function loadTargetPicker()
  {
    if (wp_script_is('ppsgen-backend-targetpicker', 'enqueued')) {
      return;
    }
    $css = 'public/assets/css/ppsgen.backend.targetpicker.css';
    $js = 'public/assets/js/ppsgen.backend.targetpicker.js';
    wp_register_style('ppsgen-backend-targetpicker', PPSGEN_PLUGIN_URL . $css, [], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . $css));
    wp_enqueue_style('ppsgen-backend-targetpicker');
    wp_register_script('ppsgen-backend-targetpicker', PPSGEN_PLUGIN_URL . $js, ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . $js), ['in_footer' => true]);
    wp_enqueue_script('ppsgen-backend-targetpicker');
    wp_localize_script('ppsgen-backend-targetpicker', 'ppsgenTargetPickerL10n', [
      'url' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
      'i18n' => [
        'searching' => __('Searching…', 'popup-by-supsystic'),
        'nothing' => __('Nothing found', 'popup-by-supsystic'),
        'error' => __('The list could not be loaded. Reload the page and try again.', 'popup-by-supsystic'),
        /* translators: %s: name of a page, post, product, category... chosen in the picker */
        'remove' => __('Remove %s', 'popup-by-supsystic'),
      ],
    ]);
  }

  public function fontFamilySelect($name, $params = ['attrs' => '', 'class' => '', 'selected' => ''])
  {
    $attrs = isset($params['attrs']) ? $params['attrs'] : '';
    $class = trim((isset($params['class']) ? $params['class'] : '') . ' ppsgenFontFamilySelect');
    $selected = isset($params['selected']) ? (string) $params['selected'] : '';
    $selectName = esc_attr($this->namePrefix) . esc_attr($name);
    $systemFonts = $this->getEmailFonts(true);
    $googleFonts = $this->getGoogleFontsList();

    echo '<span class="ppsgenFontFamilyPicker">';
    echo '<select name="' . esc_attr($selectName) . '" class="' . esc_attr($class) . '" ' . esc_attr($attrs) . '>';
    echo '<optgroup label="' . esc_attr__('Default Fonts', 'popup-by-supsystic') . '">';
    foreach ($systemFonts as $value => $label) {
      $style = $this->getSystemFontInlineCss((string) $value);
      $isSelected = selected($selected, (string) $value, false);
      echo '<option value="' . esc_attr($value) . '"' . esc_attr($isSelected) . ' style="' . esc_attr($style) . '">' . esc_html($label) . '</option>';
    }
    echo '</optgroup>';
    echo '<optgroup label="' . esc_attr__('Google Fonts', 'popup-by-supsystic') . '">';
    foreach ($googleFonts as $font) {
      $font = (string) $font;
      $value = 'google:' . $font;
      $isSelected = selected($selected, $value, false);
      echo '<option value="' . esc_attr($value) . '"' . esc_attr($isSelected) . ' style="' . esc_attr('font-family: "' . $font . '", sans-serif;') . '">' . esc_html($font) . '</option>';
    }
    echo '</optgroup>';
    echo '</select>';
    echo '<span class="ppsgenFontFamilyPreview" aria-hidden="true">' . esc_html__('Font Preview:', 'popup-by-supsystic') . ' <span class="ppsgenFontFamilyPreviewText">Aa</span></span>';
    echo '</span>';
  }

  public function getGoogleFontsList(): array
  {
    static $fonts = null;
    if ($fonts !== null) {
      return $fonts;
    }

    $fonts = [
      'Abel',
      'Abril Fatface',
      'Aclonica',
      'Acme',
      'Actor',
      'Adamina',
      'Advent Pro',
      'Aguafina Script',
      'Aladin',
      'Aldrich',
      'Alegreya',
      'Alegreya SC',
      'Alex Brush',
      'Alfa Slab One',
      'Alice',
      'Alike',
      'Alike Angular',
      'Allan',
      'Allerta',
      'Allerta Stencil',
      'Allura',
      'Almendra',
      'Almendra SC',
      'Amaranth',
      'Amatic SC',
      'Amethysta',
      'Andada',
      'Andika',
      'Angkor',
      'Annie Use Your Telescope',
      'Anonymous Pro',
      'Antic',
      'Antic Didone',
      'Antic Slab',
      'Anton',
      'Arapey',
      'Arbutus',
      'Architects Daughter',
      'Arimo',
      'Arizonia',
      'Armata',
      'Artifika',
      'Arvo',
      'Asap',
      'Asset',
      'Astloch',
      'Asul',
      'Atomic Age',
      'Aubrey',
      'Audiowide',
      'Average',
      'Averia Gruesa Libre',
      'Averia Libre',
      'Averia Sans Libre',
      'Averia Serif Libre',
      'Bad Script',
      'Balthazar',
      'Bangers',
      'Basic',
      'Battambang',
      'Baumans',
      'Bayon',
      'Belgrano',
      'Belleza',
      'Bentham',
      'Berkshire Swash',
      'Bevan',
      'Bigshot One',
      'Bilbo',
      'Bilbo Swash Caps',
      'Bitter',
      'Black Ops One',
      'Bokor',
      'Bonbon',
      'Boogaloo',
      'Bowlby One',
      'Bowlby One SC',
      'Brawler',
      'Bree Serif',
      'Bubblegum Sans',
      'Buda',
      'Buenard',
      'Butcherman',
      'Butterfly Kids',
      'Cabin',
      'Cabin Condensed',
      'Cabin Sketch',
      'Caesar Dressing',
      'Cagliostro',
      'Calligraffitti',
      'Cambo',
      'Candal',
      'Cantarell',
      'Cantata One',
      'Cardo',
      'Carme',
      'Carter One',
      'Caudex',
      'Cedarville Cursive',
      'Ceviche One',
      'Changa One',
      'Chango',
      'Chau Philomene One',
      'Chelsea Market',
      'Chenla',
      'Cherry Cream Soda',
      'Chewy',
      'Chicle',
      'Chivo',
      'Coda',
      'Coda Caption',
      'Codystar',
      'Comfortaa',
      'Coming Soon',
      'Concert One',
      'Condiment',
      'Content',
      'Contrail One',
      'Convergence',
      'Cookie',
      'Copse',
      'Corben',
      'Cousine',
      'Coustard',
      'Covered By Your Grace',
      'Crafty Girls',
      'Creepster',
      'Crete Round',
      'Crimson Text',
      'Crushed',
      'Cuprum',
      'Cutive',
      'Damion',
      'Dancing Script',
      'Dangrek',
      'Dawning of a New Day',
      'Days One',
      'Delius',
      'Delius Swash Caps',
      'Delius Unicase',
      'Della Respira',
      'Devonshire',
      'Didact Gothic',
      'Diplomata',
      'Diplomata SC',
      'Doppio One',
      'Dorsa',
      'Dosis',
      'Dr Sugiyama',
      'Droid Sans',
      'Droid Sans Mono',
      'Droid Serif',
      'Duru Sans',
      'Dynalight',
      'EB Garamond',
      'Eater',
      'Economica',
      'Electrolize',
      'Emblema One',
      'Emilys Candy',
      'Engagement',
      'Enriqueta',
      'Erica One',
      'Esteban',
      'Euphoria Script',
      'Ewert',
      'Exo',
      'Expletus Sans',
      'Fanwood Text',
      'Fascinate',
      'Fascinate Inline',
      'Federant',
      'Federo',
      'Felipa',
      'Fjord One',
      'Flamenco',
      'Flavors',
      'Fondamento',
      'Fontdiner Swanky',
      'Forum',
      'Francois One',
      'Fredericka the Great',
      'Fredoka One',
      'Freehand',
      'Fresca',
      'Frijole',
      'Fugaz One',
      'GFS Didot',
      'GFS Neohellenic',
      'Galdeano',
      'Gentium Basic',
      'Gentium Book Basic',
      'Geo',
      'Geostar',
      'Geostar Fill',
      'Germania One',
      'Give You Glory',
      'Glass Antiqua',
      'Glegoo',
      'Gloria Hallelujah',
      'Goblin One',
      'Gochi Hand',
      'Gorditas',
      'Goudy Bookletter 1911',
      'Graduate',
      'Gravitas One',
      'Great Vibes',
      'Gruppo',
      'Gudea',
      'Habibi',
      'Hammersmith One',
      'Handlee',
      'Hanuman',
      'Happy Monkey',
      'Henny Penny',
      'Herr Von Muellerhoff',
      'Holtwood One SC',
      'Homemade Apple',
      'Homenaje',
      'IM Fell DW Pica',
      'IM Fell DW Pica SC',
      'IM Fell Double Pica',
      'IM Fell Double Pica SC',
      'IM Fell English',
      'IM Fell English SC',
      'IM Fell French Canon',
      'IM Fell French Canon SC',
      'IM Fell Great Primer',
      'IM Fell Great Primer SC',
      'Iceberg',
      'Iceland',
      'Imprima',
      'Inconsolata',
      'Inder',
      'Indie Flower',
      'Inika',
      'Irish Grover',
      'Istok Web',
      'Italiana',
      'Italianno',
      'Jim Nightshade',
      'Jockey One',
      'Jolly Lodger',
      'Josefin Sans',
      'Josefin Slab',
      'Judson',
      'Julee',
      'Junge',
      'Jura',
      'Just Another Hand',
      'Just Me Again Down Here',
      'Kameron',
      'Karla',
      'Kaushan Script',
      'Kelly Slab',
      'Kenia',
      'Khmer',
      'Knewave',
      'Kotta One',
      'Koulen',
      'Kranky',
      'Kreon',
      'Kristi',
      'Krona One',
      'La Belle Aurore',
      'Lancelot',
      'Lato',
      'League Script',
      'Leckerli One',
      'Ledger',
      'Lekton',
      'Lemon',
      'Lilita One',
      'Limelight',
      'Linden Hill',
      'Lobster',
      'Lobster Two',
      'Londrina Outline',
      'Londrina Shadow',
      'Londrina Sketch',
      'Londrina Solid',
      'Lora',
      'Love Ya Like A Sister',
      'Loved by the King',
      'Lovers Quarrel',
      'Luckiest Guy',
      'Lusitana',
      'Lustria',
      'Macondo',
      'Macondo Swash Caps',
      'Magra',
      'Maiden Orange',
      'Mako',
      'Marck Script',
      'Marko One',
      'Marmelad',
      'Marvel',
      'Mate',
      'Mate SC',
      'Maven Pro',
      'Meddon',
      'MedievalSharp',
      'Medula One',
      'Merriweather',
      'Metal',
      'Metamorphous',
      'Michroma',
      'Miltonian',
      'Miltonian Tattoo',
      'Miniver',
      'Miss Fajardose',
      'Modern Antiqua',
      'Molengo',
      'Monofett',
      'Monoton',
      'Monsieur La Doulaise',
      'Montaga',
      'Montez',
      'Montserrat',
      'Moul',
      'Moulpali',
      'Mountains of Christmas',
      'Mr Bedfort',
      'Mr Dafoe',
      'Mr De Haviland',
      'Mrs Saint Delafield',
      'Mrs Sheppards',
      'Muli',
      'Mystery Quest',
      'Neucha',
      'Neuton',
      'News Cycle',
      'Niconne',
      'Nixie One',
      'Nobile',
      'Nokora',
      'Norican',
      'Nosifer',
      'Nothing You Could Do',
      'Noticia Text',
      'Nova Cut',
      'Nova Flat',
      'Nova Mono',
      'Nova Oval',
      'Nova Round',
      'Nova Script',
      'Nova Slim',
      'Nova Square',
      'Numans',
      'Nunito',
      'Odor Mean Chey',
      'Old Standard TT',
      'Oldenburg',
      'Oleo Script',
      'Open Sans',
      'Open Sans Condensed',
      'Orbitron',
      'Original Surfer',
      'Oswald',
      'Over the Rainbow',
      'Overlock',
      'Overlock SC',
      'Ovo',
      'Oxygen',
      'PT Mono',
      'PT Sans',
      'PT Sans Caption',
      'PT Sans Narrow',
      'PT Serif',
      'PT Serif Caption',
      'Pacifico',
      'Parisienne',
      'Passero One',
      'Passion One',
      'Patrick Hand',
      'Patua One',
      'Paytone One',
      'Permanent Marker',
      'Petrona',
      'Philosopher',
      'Piedra',
      'Pinyon Script',
      'Plaster',
      'Play',
      'Playball',
      'Playfair Display',
      'Podkova',
      'Poiret One',
      'Poller One',
      'Poly',
      'Pompiere',
      'Pontano Sans',
      'Port Lligat Sans',
      'Port Lligat Slab',
      'Prata',
      'Preahvihear',
      'Press Start 2P',
      'Princess Sofia',
      'Prociono',
      'Prosto One',
      'Puritan',
      'Quantico',
      'Quattrocento',
      'Quattrocento Sans',
      'Questrial',
      'Quicksand',
      'Qwigley',
      'Radley',
      'Raleway',
      'Rammetto One',
      'Rancho',
      'Rationale',
      'Redressed',
      'Reenie Beanie',
      'Revalia',
      'Ribeye',
      'Ribeye Marrow',
      'Righteous',
      'Rochester',
      'Rock Salt',
      'Rokkitt',
      'Ropa Sans',
      'Rosario',
      'Rosarivo',
      'Rouge Script',
      'Ruda',
      'Ruge Boogie',
      'Ruluko',
      'Ruslan Display',
      'Russo One',
      'Ruthie',
      'Sail',
      'Salsa',
      'Sancreek',
      'Sansita One',
      'Sarina',
      'Satisfy',
      'Schoolbell',
      'Seaweed Script',
      'Sevillana',
      'Shadows Into Light',
      'Shadows Into Light Two',
      'Shanti',
      'Share',
      'Shojumaru',
      'Short Stack',
      'Siemreap',
      'Sigmar One',
      'Signika',
      'Signika Negative',
      'Simonetta',
      'Sirin Stencil',
      'Six Caps',
      'Slackey',
      'Smokum',
      'Smythe',
      'Sniglet',
      'Snippet',
      'Sofia',
      'Sonsie One',
      'Sorts Mill Goudy',
      'Special Elite',
      'Spicy Rice',
      'Spinnaker',
      'Spirax',
      'Squada One',
      'Stardos Stencil',
      'Stint Ultra Condensed',
      'Stint Ultra Expanded',
      'Stoke',
      'Sue Ellen Francisco',
      'Sunshiney',
      'Supermercado One',
      'Suwannaphum',
      'Swanky and Moo Moo',
      'Syncopate',
      'Tangerine',
      'Taprom',
      'Telex',
      'Tenor Sans',
      'The Girl Next Door',
      'Tienne',
      'Tinos',
      'Titan One',
      'Trade Winds',
      'Trocchi',
      'Trochut',
      'Trykker',
      'Tulpen One',
      'Ubuntu',
      'Ubuntu Condensed',
      'Ubuntu Mono',
      'Ultra',
      'Uncial Antiqua',
      'UnifrakturCook',
      'UnifrakturMaguntia',
      'Unkempt',
      'Unlock',
      'Unna',
      'VT323',
      'Varela',
      'Varela Round',
      'Vast Shadow',
      'Vibur',
      'Vidaloka',
      'Viga',
      'Voces',
      'Volkhov',
      'Vollkorn',
      'Voltaire',
      'Waiting for the Sunrise',
      'Wallpoet',
      'Walter Turncoat',
      'Wellfleet',
      'Wire One',
      'Yanone Kaffeesatz',
      'Yellowtail',
      'Yeseva One',
      'Yesteryear',
      'Zeyada',
];

    $fonts = array_values(array_unique(array_filter(array_map('strval', $fonts))));
    natcasesort($fonts);
    return array_values($fonts);
  }
  public function getSystemFontInlineCss(string $font): string
  {
    $font = trim($font);
    if ($font === '' || strtolower($font) === 'default') {
      return '';
    }

    $fonts = $this->getEmailFonts(false);
    return isset($fonts[$font]) ? (string) $fonts[$font] : '';
  }

  public function getFontFamilyCss($font): string
  {
    $font = trim((string) $font);
    if ($font === '' || strtolower($font) === 'default') {
      return '';
    }

    if (substr($font, 0, 7) === 'google:') {
      $fontName = trim(substr($font, 7));
      if ($fontName === '') {
        return '';
      }
      $this->requestGoogleFont($fontName);
      return 'font-family: "' . esc_attr($fontName) . '", sans-serif;';
    }

    return $this->getSystemFontInlineCss($font);
  }

  public function requestGoogleFont(string $font): void
  {
    $font = trim($font);
    if ($font === '') {
      return;
    }
    $this->requestedGoogleFonts[$font] = $font;
  }

  /** A Google font as the URL asks for it: the regular, medium, semi-bold, bold, extra-bold and black faces (and italics) */
  private function googleFontFamily(string $font): string
  {
    // without them the browser drew every bold title and button by thickening the regular face. Google sends only the
    // faces a font has, and the browser downloads only the ones the page uses. A name that already lists its faces
    // ("Name:400,700") is kept.
    return strpos($font, ':') === false ? urlencode($font) . ':400,400i,500,600,700,700i,800,900' : urlencode($font);
  }

  /** The requested fonts as @import rules: the previews of the editors, which are pages of their own */
  public function getGoogleFontImportCss(bool $flush = false): string
  {
    if (empty($this->requestedGoogleFonts)) {
      return '';
    }

    $css = '';
    foreach ($this->requestedGoogleFonts as $font) {
      $css .= "@import url('https://fonts.googleapis.com/css?family=" . esc_attr($this->googleFontFamily($font)) . "&display=swap');";
    }

    if ($flush) {
      $this->requestedGoogleFonts = [];
    }

    return $css;
  }

  /** Google fonts the page asks for already (family => true), and the families of its stylesheet not printed yet */
  private static $pageFonts = [];
  private static $pageFontsPending = [];
  private static $pageFontsHandle = '';
  private static $pageFontsCount = 0;

  /**
   * The requested fonts on the site: one stylesheet for the page instead of an @import in the style of every popup
   * field. An @import held up the drawing of the whole page, once per field. Each font is asked for once, and the
   * stylesheet does not hold the page up (fontsTag()). The text of a popup or form keeps display=swap, as before.
   * A stylesheet printed already (in the head) gets a second one for the fonts of later popups and forms.
   */
  public function enqueueGoogleFonts(): void
  {
    $new = [];
    foreach ($this->requestedGoogleFonts as $font) {
      $family = $this->googleFontFamily($font);
      if (!isset(self::$pageFonts[$family])) {
        self::$pageFonts[$family] = true;
        $new[] = $family;
      }
    }
    $this->requestedGoogleFonts = [];
    if (!$new || !function_exists('wp_styles')) {
      return;
    }
    $styles = wp_styles();
    if (self::$pageFontsHandle === '' || in_array(self::$pageFontsHandle, (array) $styles->done, true)) {
      self::$pageFontsCount++;
      self::$pageFontsHandle = 'ppsgen-google-fonts' . (self::$pageFontsCount > 1 ? '-' . self::$pageFontsCount : '');
      self::$pageFontsPending = [];
      if (self::$pageFontsCount === 1) {
        add_filter('style_loader_tag', [self::class, 'fontsTag'], 10, 2);
      }
    }
    self::$pageFontsPending = array_merge(self::$pageFontsPending, $new);
    $src = 'https://fonts.googleapis.com/css?family=' . implode('|', self::$pageFontsPending) . '&display=swap';
    if (isset($styles->registered[self::$pageFontsHandle])) {
      $styles->registered[self::$pageFontsHandle]->src = $src;
    } else {
      wp_register_style(self::$pageFontsHandle, $src, [], null);
    }
    wp_enqueue_style(self::$pageFontsHandle);
  }

  /**
   * The page's font stylesheet loads without holding up the page: media="print" until it has loaded. Where the site
   * allows no inline handlers (a strict Content Security Policy), ppsgen.frontend.js switches it on (data-ppsgen-fonts).
   */
  public static function fontsTag($tag, $handle)
  {
    if (!is_string($tag) || strpos((string) $handle, 'ppsgen-google-fonts') !== 0) {
      return $tag;
    }
    $async = preg_replace('/\smedia=([\'"])[^\'"]*\1/', ' media="print" data-ppsgen-fonts="1" onload="this.media=\'all\'"', $tag, 1, $count);
    return $count && is_string($async) ? $async . '<noscript>' . trim($tag) . "</noscript>\n" : $tag;
  }

  public function textarea($name, $params = ['attrs' => '', 'value' => ''])
  {
    $attrs = isset($params['attrs']) ? $params['attrs'] : '';
    $value = isset($params['value']) ? esc_textarea($params['value']) : '';
    // Attribute fragments are built internally by the component callers.
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '<textarea name="' . esc_attr($this->namePrefix) . esc_attr($name) . '" ' . $attrs . '>' . $value . '</textarea>';
  }

  public function radio($name, $params = ['options' => [], 'attrs' => '', 'checked' => ''])
  {
    foreach ($params['options'] as $value => $label) {
      $checked = checked($params['checked'], $value, false);
      echo '<input type="radio" name="' . esc_attr($this->namePrefix) . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . esc_attr($checked) . ' ' . esc_attr($params['attrs']) . '>';
      echo esc_html($label) . '<br>';
    }
  }

  public function file($name, $params = ['attrs' => '', 'multiple' => false])
  {
    $attrs = isset($params['attrs']) ? esc_attr($params['attrs']) : '';
    $multiple = isset($params['multiple']) && $params['multiple'] ? 'multiple' : '';
    $name = $params['multiple'] ? $name . '[]' : $name;
    echo '<input type="file" name="' . esc_attr($this->namePrefix) . esc_attr($name) . '" ' . esc_attr($attrs) . ' ' . esc_attr($multiple) . ' />';
  }

  public function pageDropdown($name, $params = ['attrs' => '', 'selected' => '', 'show_option_none' => 'Select a page'])
  {
    $args = [
      'name' => esc_attr($name),
      'selected' => esc_attr($params['selected']),
      'echo' => 0,
      'show_option_none' => esc_attr($params['show_option_none']),
      'option_none_value' => '',
      'class' => esc_attr($params['attrs']),
    ];
    echo esc_html(wp_dropdown_pages($args));
  }

  public function colorpicker($name, $params = ['value' => ''])
  {
    $this->loadColorPicker();
    $value = isset($params['value']) ? $params['value'] : '';
    echo '<div class="ppsgen-color-picker">';
    $this->text('', [
      'value' => $value,
      'attrs' => 'data-alpha-enabled="true" data-alpha="true" class="ppsgen-color-result wp-color-picker color-picker"',
    ]);
    $this->text($name, [
      'value' => $value,
      'attrs' => 'class="ppsgen-color-result-text ppsgenColorInputText"',
    ]);
    echo '</div>';
  }

  public function value($val, $else = '')
  {
    $val = isset($val) ? esc_attr($val) : esc_attr($else);
    return $val;
  }

  public function cvalue($val, $else = '')
  {
    $val = !empty($val) ? str_replace('percent', '%', $val) : '';
    $val = !empty($val) ? esc_attr($val) : esc_attr($else);
    return $val;
  }

  public function nvalue($value)
  {
    return $value === null || $value === 'null' ? '' : $value;
  }

  /**
   * CES 2.3.0: the one pager of every admin list (theme.css "list pager"): "Showing 1–100 of 4,182",
   * ‹ Prev 1 … 4 [5] 6 … 42 Next ›, "Show per page". Only the look changed: each page is still a submit button of the
   * list's own form (name="page" value="N", the current page disabled), the per-page field is the same select
   * (name="per_page": 10 / 20 / 50 / 100 / 500; a new value applies at once, ppsgen.backend.lists.js).
   * $a: page, total, per_page (rows on a page), pages (only when there is no total), page_name ('page'),
   *     per_name (the per-page select's name; '' = no select), per_values.
   */
  public function getAdminPager(array $a): string
  {
    $per = max(1, (int) ($a['per_page'] ?? 100));
    $total = isset($a['total']) ? max(0, (int) $a['total']) : null;
    $pages = $total !== null ? (int) ceil($total / $per) : max(0, (int) ($a['pages'] ?? 0));
    $page = max(1, (int) ($a['page'] ?? 1));
    $pageName = (string) ($a['page_name'] ?? 'page');
    $perName = (string) ($a['per_name'] ?? '');
    $hasInfo = $total !== null && $total > 0;
    if (!$hasInfo && $pages <= 1 && $perName === '') {
      return '';
    }
    $num = static function ($n): string {
      return number_format_i18n((int) $n);
    };
    // pages next to the current one; the first and the last always; "…" never hides a single page
    $range = 2;
    $lo = max(2, $page - $range);
    $hi = min($pages - 1, $page + $range);
    if ($lo === 3) {
      $lo = 2;
    }
    if ($hi === $pages - 2) {
      $hi = $pages - 1;
    }
    $btn = static function (int $n, string $cls, string $label, string $aria = '') use ($pageName, $page): string {
      $on = $n === $page;
      return '<button type="submit" class="cesPagerBtn ' . esc_attr($cls) . ($on && $cls === 'cesPagerNum' ? ' cesOn' : '') . '" name="' . esc_attr($pageName) . '" value="' . esc_attr((string) $n) . '"'
        . ($aria !== '' ? ' aria-label="' . esc_attr($aria) . '"' : '')
        . ($on && $cls === 'cesPagerNum' ? ' aria-current="page"' : '')
        . ($on ? ' disabled="disabled"' : '') . '>' . $label . '</button>';
    };
    ob_start();
    ?>
<div class="cesPager">
  <div class="cesPagerInfo">
    <?php if ($hasInfo) {
      $to = min($page * $per, $total);
      $from = min(($page - 1) * $per + 1, $to); ?>
    <span class="cesPagerLong"><?php
      /* translators: 1: the first row shown, 2: the last row shown, 3: all rows (e.g. "Showing 1–100 of 4,182") */
      echo esc_html(sprintf(__('Showing %1$s–%2$s of %3$s', 'popup-by-supsystic'), $num($from), $num($to), $num($total))); ?></span>
    <span class="cesPagerShort"><?php
      /* translators: short form on phones: 1: the first row shown, 2: the last row shown, 3: all rows (e.g. "1–100 of 4,182") */
      echo esc_html(sprintf(__('%1$s–%2$s of %3$s', 'popup-by-supsystic'), $num($from), $num($to), $num($total))); ?></span>
    <?php } ?>
  </div>
  <?php if ($pages > 1) { ?>
  <nav class="cesPagerNav" aria-label="<?php esc_attr_e('Pages', 'popup-by-supsystic'); ?>">
    <?php
    $prev = min($page - 1, $pages);
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $btn escapes its parts
    echo $page > 1
      ? $btn($prev, 'cesPagerStep cesPagerPrev', '<span class="cesPagerArrow" aria-hidden="true">‹</span><span class="cesPagerWord">' . esc_html__('Prev', 'popup-by-supsystic') . '</span>', __('Previous page', 'popup-by-supsystic'))
      : '<button type="submit" class="cesPagerBtn cesPagerStep cesPagerPrev" name="' . esc_attr($pageName) . '" value="1" aria-label="' . esc_attr__('Previous page', 'popup-by-supsystic') . '" disabled="disabled"><span class="cesPagerArrow" aria-hidden="true">‹</span><span class="cesPagerWord">' . esc_html__('Prev', 'popup-by-supsystic') . '</span></button>';
    echo $btn(1, 'cesPagerNum', esc_html($num(1)));
    if ($lo > 2) {
      echo '<span class="cesPagerGap" aria-hidden="true">…</span>';
    }
    for ($i = $lo; $i <= $hi; $i++) {
      echo $btn($i, 'cesPagerNum', esc_html($num($i)));
    }
    if ($hi < $pages - 1) {
      echo '<span class="cesPagerGap" aria-hidden="true">…</span>';
    }
    echo $btn($pages, 'cesPagerNum', esc_html($num($pages)));
    ?>
    <span class="cesPagerOf"><?php echo esc_html(($page <= $pages ? $num($page) : '–') . ' / ' . $num($pages)); ?></span>
    <?php
    echo $page < $pages
      ? $btn($page + 1, 'cesPagerStep cesPagerNext', '<span class="cesPagerWord">' . esc_html__('Next', 'popup-by-supsystic') . '</span><span class="cesPagerArrow" aria-hidden="true">›</span>', __('Next page', 'popup-by-supsystic'))
      : '<button type="submit" class="cesPagerBtn cesPagerStep cesPagerNext" name="' . esc_attr($pageName) . '" value="' . esc_attr((string) $pages) . '" aria-label="' . esc_attr__('Next page', 'popup-by-supsystic') . '" disabled="disabled"><span class="cesPagerWord">' . esc_html__('Next', 'popup-by-supsystic') . '</span><span class="cesPagerArrow" aria-hidden="true">›</span></button>';
    // phpcs:enable
    ?>
  </nav>
  <?php } ?>
  <div class="cesPagerEnd">
    <?php if ($perName !== '') {
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in adminPerPageSelect()
      echo $this->adminPerPageSelect($perName, $per, $a['per_values'] ?? null);
    } ?>
  </div>
</div>
<?php return ob_get_clean();
  }

  /** "Show per page" of the list pager (the same field as before: name, values, the selected one) */
  private function adminPerPageSelect(string $name, $perPage, $values = null): string
  {
    $values = is_array($values) && $values ? $values : [10, 20, 50, 100, 500];
    $out = '<label class="cesPagerPer"><span class="cesPagerPerWord">' . esc_html__('Show per page:', 'popup-by-supsystic') . '</span>'
      . '<select name="' . esc_attr($name) . '" class="cesPagerSel" aria-label="' . esc_attr__('Show per page:', 'popup-by-supsystic') . '">';
    foreach ($values as $n) {
      $out .= '<option value="' . esc_attr((string) $n) . '"' . selected((int) $n, (int) $perPage, false) . '>' . esc_html(number_format_i18n((int) $n)) . '</option>';
    }
    return $out . '</select></label>';
  }

  /** Page buttons only (lists that print the total and the per-page field elsewhere): the list pager */
  public function getAdminPaginator(int $page, int $totalPages): string
  {
    return $this->getAdminPager(['page' => $page, 'pages' => $totalPages]);
  }

  /** "Showing … of …" alone (older templates; "tablenav" lets ppsgen.backend.tables.js keep one of two such lines) */
  public function getAdminTableTotal(int $start, int $end, int $total): string
  {
    if ($total <= 0) {
      return '';
    }
    ob_start(); ?>
<div class="tablenav cesPager cesPagerSolo">
  <div class="cesPagerInfo">
    <span class="cesPagerLong"><?php
      /* translators: 1: the first row shown, 2: the last row shown, 3: all rows (e.g. "Showing 1–100 of 4,182") */
      echo esc_html(sprintf(__('Showing %1$s–%2$s of %3$s', 'popup-by-supsystic'), number_format_i18n(min($start, $end)), number_format_i18n($end), number_format_i18n($total))); ?></span>
    <span class="cesPagerShort"><?php
      /* translators: short form on phones: 1: the first row shown, 2: the last row shown, 3: all rows (e.g. "1–100 of 4,182") */
      echo esc_html(sprintf(__('%1$s–%2$s of %3$s', 'popup-by-supsystic'), number_format_i18n(min($start, $end)), number_format_i18n($end), number_format_i18n($total))); ?></span>
  </div>
</div>
<?php return ob_get_clean();
  }

  /**
   * The list's sort fields and its Apply button, with "Show per page" ($withPerPage = false: the per-page select is in
   * the list pager under the list instead, getAdminPager(['per_name' => 'per_page']))
   */
  public function getAdminTableLimitFilter($order_by, $order_dir, $per_page, bool $withPerPage = true): string
  {
    ob_start(); ?>
<input type="hidden" name="order_by" id="order_by" value="<?php ppsgen_esc_attr($order_by); ?>">
<input type="hidden" name="order_dir" id="order_dir" value="<?php ppsgen_esc_attr($order_dir); ?>">
<?php if ($withPerPage) {
  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in adminPerPageSelect()
  echo $this->adminPerPageSelect('per_page', $per_page);
} ?>
<button class="ppsgenTableListBtn ppsgenTableListSearch" type="submit"><span class="dashicons dashicons-search"></span> <?php esc_html_e('Apply Filters', 'popup-by-supsystic'); ?></button>
<?php return ob_get_clean();
  }

  public function initFrontendScripts()
  {
    wp_register_style('ppsgen-frontend', PPSGEN_PLUGIN_URL . 'public/assets/css/ppsgen.frontend.css', [], PPSGEN_VERSION);
    wp_enqueue_style('ppsgen-frontend');
    wp_register_script('ppsgen-frontend', PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.frontend.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-frontend');
    wp_localize_script('ppsgen-frontend', 'ppsgenFrontendAjax', [
      'url' => admin_url('admin-ajax.php'),
      //'admin_url' => admin_url('admin.php'),
      'prefix' => 'ppsgen',
      'cookiePath' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
      // B247: when this page was made; a page cache may keep it longer than its nonces live (ppsgenStats.fresh)
      'made' => time(),
      // CES 2.3.2 "Count sales": a click in a popup is kept for 7 days
      'countSales' => CesSalesPpsgen::on() ? 1 : 0,
      // CES 2.3.0 smart tags: the line of {{cart.left_for_free_shipping}} once free shipping is reached
      'fsReached' => __("You've got free shipping!", 'popup-by-supsystic'),
      // CES 2.3.0 unique coupon
      'couponCopy' => __('Copy', 'popup-by-supsystic'),
      'couponCopied' => __('Copied ✓', 'popup-by-supsystic'),
      /* translators: %s: a date */
      'couponUntil' => __('Valid until %s', 'popup-by-supsystic'),
      'cfvNotices' => [
        'captchaRequired' => esc_html__('Captcha is required.', 'popup-by-supsystic'),
        'required' => esc_html__('This field is required.', 'popup-by-supsystic'),
      ],
      'cfvInputMaskDef' => $this->getInputMaskDef(),
    ]);
  }

  /** Bot protection on the site (CES 2.3.0): one script for every provider, it loads the provider's own script once */
  public function loadCaptcha(array $s)
  {
    if (wp_script_is('ppsgen-frontend-captcha', 'enqueued')) {
      return;
    }
    $file = PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.frontend.captcha.js';
    wp_enqueue_script('ppsgen-frontend-captcha', PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.frontend.captcha.js', [], PPSGEN_VERSION . (is_file($file) ? '.' . filemtime($file) : ''), ['in_footer' => true]);
    wp_localize_script('ppsgen-frontend-captcha', 'ppsgenCaptchaCfg', [
      'type' => $s['type'],
      'site' => $s['site'],
      'action' => CesCaptchaPpsgen::V3_ACTION,
      // asked with POST (a GET to admin-ajax is not routed to CES, and page caches leave POST alone)
      'challenge' => $s['type'] === 'altcha' ? admin_url('admin-ajax.php') : '',
      'msg' => [
        'blocked' => __('The anti-spam check could not load. Check your connection or allow it in your content blocker, then try again.', 'popup-by-supsystic'),
        'failed' => __('The anti-spam check could not start. Please reload the page.', 'popup-by-supsystic'),
        'confirm' => __('Please confirm that you are not a robot.', 'popup-by-supsystic'),
        'working' => __('Checking that you are not a robot…', 'popup-by-supsystic'),
        'altchaFail' => __('The anti-spam check could not run in this browser. Please try again.', 'popup-by-supsystic'),
        'network' => __('The form could not be sent. Check your connection and try again.', 'popup-by-supsystic'),
      ],
    ]);
  }

  public function loadRecaptchaV2()
  {
    wp_enqueue_script('ppsgen-recaptcha-v2', 'https://www.google.com/recaptcha/api.js?onload=ppsgenOnloadCallback&render=explicit', [], PPSGEN_VERSION, true);
  }

  public function loadSortable()
  {
    wp_register_script('ppsgen-backend-sortable', PPSGEN_PLUGIN_URL . 'public/assets/libs/sortable/sortable.min.js', [], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-backend-sortable');
    wp_register_script('ppsgen-backend-sortable-jquery', PPSGEN_PLUGIN_URL . 'public/assets/libs/sortable/jquery-sortable.js', ['jquery', 'ppsgen-backend-sortable'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-backend-sortable-jquery');
  }

  public function loadPpsgenselect()
  {
    wp_register_style('ppsgen-ppsgenselect', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenselect/ppsgenselect.css', [], PPSGEN_VERSION);
    wp_enqueue_style('ppsgen-ppsgenselect');
    wp_register_script('ppsgen-ppsgenselect', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenselect/ppsgenselect.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-ppsgenselect');
  }

  public function loadInputmask()
  {
    wp_register_script('ppsgen-inputmask-core', PPSGEN_PLUGIN_URL . 'public/assets/libs/inputmask/inputmask.min.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-inputmask-core');
    wp_register_script('ppsgen-inputmask-jquery', PPSGEN_PLUGIN_URL . 'public/assets/libs/inputmask/jquery.inputmask.min.js', ['ppsgen-inputmask-core'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-inputmask-jquery');
    // CES 2.3.0: the masks start right after the library (once), for every masked field on the page and for fields
    // added later (forms inside popups, lazy or late content). It ran on 'ppsgen-frontend' before, which a popup page
    // had already printed in the head, so phone fields in popups had no mask and the server refused the number.
    // ppsgenAjax exists only on CES pages; a form rendered elsewhere (the Elementor editor) has ppsgenFrontendAjax.
    static $maskInit = false;
    if ($maskInit) {
      return;
    }
    $maskInit = true;
    wp_add_inline_script(
      'ppsgen-inputmask-jquery',
      "(function () {
        if (window.ppsgenMasksOn) return;
        window.ppsgenMasksOn = true;
        var defsOn = false;
        function mask(root) {
          if (!window.Inputmask || !root || !root.querySelectorAll) return;
          if (!defsOn) {
            var d = (typeof ppsgenAjax !== 'undefined' && ppsgenAjax.cfvInputMaskDef) || (typeof ppsgenFrontendAjax !== 'undefined' && ppsgenFrontendAjax.cfvInputMaskDef);
            if (d) Inputmask.extendDefinitions(d);
            defsOn = true;
          }
          root.querySelectorAll('input[data-mask]').forEach(function (el) {
            var m = el.getAttribute('data-mask');
            if (m && !el.inputmask) new Inputmask({ mask: m, regex: true }).mask(el);
          });
        }
        window.ppsgenInitMasks = mask;
        function start() {
          mask(document);
          if (!window.MutationObserver) return;
          new MutationObserver(function (records) {
            records.forEach(function (r) {
              r.addedNodes.forEach(function (n) {
                if (n.nodeType !== 1) return;
                if (n.matches && n.matches('input[data-mask]')) mask(n.parentNode || document);
                else if (n.querySelector && n.querySelector('input[data-mask]')) mask(n);
              });
            });
          }).observe(document.body || document.documentElement, { childList: true, subtree: true });
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
        else start();
      })();"
    );
  }

  public function loadAnimate()
  {
    wp_register_style('ppsgen-animate', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenanimate/ppsgenanimate.min.css', [], PPSGEN_VERSION);
    wp_enqueue_style('ppsgen-animate');
  }

  public function loadFA()
  {
    if (is_admin()) {
      wp_register_script('ppsgen-fa-icons-list', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenfa/ppsgen-fa-icons-shortlist.js', [], PPSGEN_VERSION, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-fa-icons-list');
      wp_register_style('ppsgen-fa', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenfa/ppsgen-fa-all.min.css', [], PPSGEN_VERSION);
      wp_enqueue_style('ppsgen-fa');
    } else {
      wp_register_style('ppsgen-fa', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenfa/ppsgen-fa-all.min.css', [], PPSGEN_VERSION);
      wp_enqueue_style('ppsgen-fa');
    }
  }

  public function loadUndr()
  {
    if (is_admin()) {
      wp_register_script('ppsgen-svg-undraw-icons-list', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgensvg/undraw/list.js', [], PPSGEN_VERSION, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-svg-undraw-icons-list');
    }
  }

  public function loadColorPicker()
  {
    wp_enqueue_script('wp-color-picker');
    wp_enqueue_style('wp-color-picker');
    wp_add_inline_script('wp-color-picker', 'var wpColorPickerL10n = [];');
    wp_register_script('ppsgen-wp-color-picker-alpha', PPSGEN_PLUGIN_URL . 'public/assets/libs/colorpicker/colorpicker.js', ['wp-color-picker'], PPSGEN_VERSION, false);
    wp_enqueue_script('ppsgen-wp-color-picker-alpha');
  }

  public function getTableFontUnits($onlyPx = false)
  {
    if ($onlyPx) {
      return [
        'px' => esc_attr__('px', 'popup-by-supsystic'),
      ];
    }
    return [
      'px' => esc_attr__('px', 'popup-by-supsystic'),
      'em' => esc_attr__('em', 'popup-by-supsystic'),
    ];
  }

  public function getTableUnits()
  {
    return $units = [
      'px' => esc_attr__('px', 'popup-by-supsystic'),
      'percent' => esc_attr__('%', 'popup-by-supsystic'),
    ];
  }

  public function backdropFilterUnits()
  {
    return $units = [
      'blur' => esc_attr__('blur', 'popup-by-supsystic'),
      'brightness' => esc_attr__('brightness', 'popup-by-supsystic'),
      'contrast' => esc_attr__('contrast', 'popup-by-supsystic'),
      'grayscale' => esc_attr__('grayscale', 'popup-by-supsystic'),
      'invert' => esc_attr__('invert', 'popup-by-supsystic'),
      'opacity' => esc_attr__('opacity', 'popup-by-supsystic'),
      'sepia' => esc_attr__('sepia', 'popup-by-supsystic'),
      'saturate' => esc_attr__('saturate', 'popup-by-supsystic'),
    ];
  }

  public function getUnits()
  {
    return $units = [
      'px' => esc_attr__('px', 'popup-by-supsystic'),
      'percent' => esc_attr__('%', 'popup-by-supsystic'),
      'em' => esc_attr__('em', 'popup-by-supsystic'),
      'rem' => esc_attr__('rem', 'popup-by-supsystic'),
      'vw' => esc_attr__('vw', 'popup-by-supsystic'),
      'vh' => esc_attr__('vh', 'popup-by-supsystic'),
      'vmin' => esc_attr__('vmin', 'popup-by-supsystic'),
      'vmax' => esc_attr__('vmax', 'popup-by-supsystic'),
      'pt' => esc_attr__('pt', 'popup-by-supsystic'),
      'pc' => esc_attr__('pc', 'popup-by-supsystic'),
      'cm' => esc_attr__('cm', 'popup-by-supsystic'),
      'mm' => esc_attr__('mm', 'popup-by-supsystic'),
      'in' => esc_attr__('in', 'popup-by-supsystic'),
    ];
  }

  public function getTextAlign()
  {
    return $units = [
      '' => esc_attr__('Align', 'popup-by-supsystic'),
      'left' => esc_attr__('left', 'popup-by-supsystic'),
      'right' => esc_attr__('right', 'popup-by-supsystic'),
      'center' => esc_attr__('center', 'popup-by-supsystic'),
      'justify' => esc_attr__('justify', 'popup-by-supsystic'),
    ];
  }

  public function getFontStyles()
  {
    return $units = [
      '' => esc_attr__('Font Style', 'popup-by-supsystic'),
      'normal' => esc_attr__('normal', 'popup-by-supsystic'),
      'italic' => esc_attr__('italic', 'popup-by-supsystic'),
      'inherit' => esc_attr__('inherit', 'popup-by-supsystic'),
      'initial' => esc_attr__('initial', 'popup-by-supsystic'),
    ];
  }

  public function getRadiusStyles()
  {
    return $units = [
      '' => '',
      'square' => esc_attr__('square', 'popup-by-supsystic'),
      'rounded' => esc_attr__('rounded', 'popup-by-supsystic'),
      'circle' => esc_attr__('circle', 'popup-by-supsystic'),
    ];
  }

  public function getFontWeight()
  {
    return $units = [
      '' => esc_attr__('Font Weight', 'popup-by-supsystic'),
      'normal' => esc_attr__('normal', 'popup-by-supsystic'),
      'bold' => esc_attr__('bold', 'popup-by-supsystic'),
      'lighter' => esc_attr__('lighter', 'popup-by-supsystic'),
      'bolder' => esc_attr__('bolder', 'popup-by-supsystic'),
      '100' => esc_attr__('100', 'popup-by-supsystic'),
      '200' => esc_attr__('200', 'popup-by-supsystic'),
      '300' => esc_attr__('300', 'popup-by-supsystic'),
      '400' => esc_attr__('400', 'popup-by-supsystic'),
      '500' => esc_attr__('500', 'popup-by-supsystic'),
      '600' => esc_attr__('600', 'popup-by-supsystic'),
      '700' => esc_attr__('700', 'popup-by-supsystic'),
      '800' => esc_attr__('800', 'popup-by-supsystic'),
      '900' => esc_attr__('900', 'popup-by-supsystic'),
    ];
  }

  public function getColumns()
  {
    return $units = [
      '1' => '1',
      '2' => '2',
      '3' => '3',
      '4' => '4',
      '5' => '5',
      '6' => '6',
      '7' => '7',
      '8' => '8',
      '9' => '9',
      '10' => '10',
      '11' => '11',
      '12' => '12',
    ];
  }

  public function getLanguages()
  {
    return [
      'af' => esc_html__('Afrikaans', 'popup-by-supsystic'),
      'am' => esc_html__('Amharic', 'popup-by-supsystic'),
      'an' => esc_html__('Aragonese', 'popup-by-supsystic'),
      'ar' => esc_html__('Arabic', 'popup-by-supsystic'),
      'ary' => esc_html__('Moroccan Arabic', 'popup-by-supsystic'),
      'as' => esc_html__('Assamese', 'popup-by-supsystic'),
      'az' => esc_html__('South Azerbaijani', 'popup-by-supsystic'),
      'aze' => esc_html__('Azerbaijani', 'popup-by-supsystic'),
      'be' => esc_html__('Belarusian', 'popup-by-supsystic'),
      'bg' => esc_html__('Bulgarian', 'popup-by-supsystic'),
      'bn' => esc_html__('Bengali', 'popup-by-supsystic'),
      'bo' => esc_html__('Tibetan', 'popup-by-supsystic'),
      'bs' => esc_html__('Bosnian', 'popup-by-supsystic'),
      'ca' => esc_html__('Catalan', 'popup-by-supsystic'),
      'ceb' => esc_html__('Cebuano', 'popup-by-supsystic'),
      'cs' => esc_html__('Czech', 'popup-by-supsystic'),
      'cy' => esc_html__('Welsh', 'popup-by-supsystic'),
      'da' => esc_html__('Danish', 'popup-by-supsystic'),
      'de' => esc_html__('German (Switzerland)', 'popup-by-supsystic'),
      'de_DE' => esc_html__('German', 'popup-by-supsystic'),
      'de_DE_formal' => esc_html__('German (Formal)', 'popup-by-supsystic'),
      'de_CH_informal' => esc_html__('German (Switzerland, Informal)', 'popup-by-supsystic'),
      'de_AT' => esc_html__('German (Austria)', 'popup-by-supsystic'),
      'dsb' => esc_html__('Lower Sorbian', 'popup-by-supsystic'),
      'dz' => esc_html__('Dzongkha', 'popup-by-supsystic'),
      'el' => esc_html__('Greek', 'popup-by-supsystic'),
      'en' => esc_html__('English (South Africa)', 'popup-by-supsystic'),
      'eng' => esc_html__('English (UK)', 'popup-by-supsystic'),
      'en_AU' => esc_html__('English (Australia)', 'popup-by-supsystic'),
      'en_CA' => esc_html__('English (Canada)', 'popup-by-supsystic'),
      'en_NZ' => esc_html__('English (New Zealand)', 'popup-by-supsystic'),
      'eo' => esc_html__('Esperanto', 'popup-by-supsystic'),
      'es' => esc_html__('Spanish (Costa Rica)', 'popup-by-supsystic'),
      'spa' => esc_html__('Spanish (Peru)', 'popup-by-supsystic'),
      'es_CL' => esc_html__('Spanish (Chile)', 'popup-by-supsystic'),
      'es_AR' => esc_html__('Spanish (Argentina)', 'popup-by-supsystic'),
      'es_CO' => esc_html__('Spanish (Colombia)', 'popup-by-supsystic'),
      'es_ES' => esc_html__('Spanish', 'popup-by-supsystic'),
      'es_VE' => esc_html__('Spanish (Venezuela)', 'popup-by-supsystic'),
      'es_EC' => esc_html__('Spanish (Ecuador)', 'popup-by-supsystic'),
      'es_DO' => esc_html__('Spanish (Dominican Republic)', 'popup-by-supsystic'),
      'es_UY' => esc_html__('Spanish (Uruguay)', 'popup-by-supsystic'),
      'es_PR' => esc_html__('Spanish (Puerto Rico)', 'popup-by-supsystic'),
      'es_MX' => esc_html__('Spanish (Mexico)', 'popup-by-supsystic'),
      'es_GT' => esc_html__('Spanish (Guatemala)', 'popup-by-supsystic'),
      'et' => esc_html__('Estonian', 'popup-by-supsystic'),
      'eu' => esc_html__('Basque', 'popup-by-supsystic'),
      'fa' => esc_html__('Persian (Afghanistan)', 'popup-by-supsystic'),
      'fas' => esc_html__('Persian', 'popup-by-supsystic'),
      'fi' => esc_html__('Finnish', 'popup-by-supsystic'),
      'fr' => esc_html__('French (Canada)', 'popup-by-supsystic'),
      'fr_FR' => esc_html__('French', 'popup-by-supsystic'),
      'fra' => esc_html__('French (Belgium)', 'popup-by-supsystic'),
      'fur' => esc_html__('Friulian', 'popup-by-supsystic'),
      'fy' => esc_html__('Frisian', 'popup-by-supsystic'),
      'gd' => esc_html__('Scottish Gaelic', 'popup-by-supsystic'),
      'gl' => esc_html__('Galician', 'popup-by-supsystic'),
      'gu' => esc_html__('Gujarati', 'popup-by-supsystic'),
      'haz' => esc_html__('Hazaragi', 'popup-by-supsystic'),
      'he' => esc_html__('Hebrew', 'popup-by-supsystic'),
      'hi' => esc_html__('Hindi', 'popup-by-supsystic'),
      'hr' => esc_html__('Croatian', 'popup-by-supsystic'),
      'hsb' => esc_html__('Upper Sorbian', 'popup-by-supsystic'),
      'hu' => esc_html__('Hungarian', 'popup-by-supsystic'),
      'hy' => esc_html__('Armenian', 'popup-by-supsystic'),
      'id' => esc_html__('Indonesian', 'popup-by-supsystic'),
      'is' => esc_html__('Icelandic', 'popup-by-supsystic'),
      'it' => esc_html__('Italian', 'popup-by-supsystic'),
      'ja' => esc_html__('Japanese', 'popup-by-supsystic'),
      'jv' => esc_html__('Javanese', 'popup-by-supsystic'),
      'ka' => esc_html__('Georgian', 'popup-by-supsystic'),
      'kab' => esc_html__('Kabyle', 'popup-by-supsystic'),
      'kk' => esc_html__('Kazakh', 'popup-by-supsystic'),
      'km' => esc_html__('Khmer', 'popup-by-supsystic'),
      'kn' => esc_html__('Kannada', 'popup-by-supsystic'),
      'ko' => esc_html__('Korean', 'popup-by-supsystic'),
      'ku' => esc_html__('Kurdish', 'popup-by-supsystic'),
      'ky' => esc_html__('Kyrgyz', 'popup-by-supsystic'),
      'lo' => esc_html__('Lao', 'popup-by-supsystic'),
      'lt' => esc_html__('Lithuanian', 'popup-by-supsystic'),
      'lv' => esc_html__('Latvian', 'popup-by-supsystic'),
      'mk' => esc_html__('Macedonian', 'popup-by-supsystic'),
      'ml' => esc_html__('Malayalam', 'popup-by-supsystic'),
      'mn' => esc_html__('Mongolian', 'popup-by-supsystic'),
      'mr' => esc_html__('Marathi', 'popup-by-supsystic'),
      'ms' => esc_html__('Malay', 'popup-by-supsystic'),
      'my' => esc_html__('Burmese', 'popup-by-supsystic'),
      'nb' => esc_html__('Norwegian BokmГҐl', 'popup-by-supsystic'),
      'ne' => esc_html__('Nepali', 'popup-by-supsystic'),
      'nl' => esc_html__('Dutch (Belgium)', 'popup-by-supsystic'),
      'nld' => esc_html__('Dutch', 'popup-by-supsystic'),
      'nl_NL_formal' => esc_html__('Dutch (Formal)', 'popup-by-supsystic'),
      'nn' => esc_html__('Norwegian Nynorsk', 'popup-by-supsystic'),
      'oc' => esc_html__('Occitan', 'popup-by-supsystic'),
      'pa' => esc_html__('Punjabi', 'popup-by-supsystic'),
      'pl' => esc_html__('Polish', 'popup-by-supsystic'),
      'ps' => esc_html__('Pashto', 'popup-by-supsystic'),
      'pt' => esc_html__('Portuguese (Brazil)', 'popup-by-supsystic'),
      'pt_PT' => esc_html__('Portuguese', 'popup-by-supsystic'),
      'pt_PT_ao90' => esc_html__('Portuguese (AO90)', 'popup-by-supsystic'),
      'pt_AO' => esc_html__('Portuguese (Angola)', 'popup-by-supsystic'),
      'rhg' => esc_html__('Rohingya', 'popup-by-supsystic'),
      'ro' => esc_html__('Romanian', 'popup-by-supsystic'),
      'ru' => esc_html__('Russian', 'popup-by-supsystic'),
      'sah' => esc_html__('Sakha', 'popup-by-supsystic'),
      'sd' => esc_html__('Sindhi', 'popup-by-supsystic'),
      'si' => esc_html__('Sinhala', 'popup-by-supsystic'),
      'sk' => esc_html__('Slovak', 'popup-by-supsystic'),
      'skr' => esc_html__('Saraiki', 'popup-by-supsystic'),
      'sl' => esc_html__('Slovenian', 'popup-by-supsystic'),
      'sq' => esc_html__('Albanian', 'popup-by-supsystic'),
      'sr' => esc_html__('Serbian', 'popup-by-supsystic'),
      'sv' => esc_html__('Swedish', 'popup-by-supsystic'),
      'sw' => esc_html__('Swahili', 'popup-by-supsystic'),
      'szl' => esc_html__('Silesian', 'popup-by-supsystic'),
      'ta' => esc_html__('Tamil', 'popup-by-supsystic'),
      'tam' => esc_html__('Tamil', 'popup-by-supsystic'),
      'te' => esc_html__('Telugu', 'popup-by-supsystic'),
      'th' => esc_html__('Thai', 'popup-by-supsystic'),
      'tl' => esc_html__('Tagalog', 'popup-by-supsystic'),
      'tr' => esc_html__('Turkish', 'popup-by-supsystic'),
      'tt' => esc_html__('Tatar', 'popup-by-supsystic'),
      'ty' => esc_html__('Tahitian', 'popup-by-supsystic'),
      'ug' => esc_html__('Uyghur', 'popup-by-supsystic'),
      'uk' => esc_html__('Ukrainian', 'popup-by-supsystic'),
      'ur' => esc_html__('Urdu', 'popup-by-supsystic'),
      'uz' => esc_html__('Uzbek', 'popup-by-supsystic'),
      'vi' => esc_html__('Vietnamese', 'popup-by-supsystic'),
      'zh' => esc_html__('Chinese (Simplified)', 'popup-by-supsystic'),
      'zho' => esc_html__('Chinese (Traditional)', 'popup-by-supsystic'),
      'zh_HK' => esc_html__('Chinese (Hong Kong)', 'popup-by-supsystic'),
    ];
  }

  public function getCountries()
  {
    if (function_exists('WC')) {
      $countries = WC()->countries->get_countries();
      foreach ($countries as $code => $name) {
        $countries[$code] = $name;
      }
      return $countries;
    }
    return [
      'AF' => esc_html__('Afghanistan', 'popup-by-supsystic'),
      'AL' => esc_html__('Albania', 'popup-by-supsystic'),
      'DZ' => esc_html__('Algeria', 'popup-by-supsystic'),
      'AS' => esc_html__('American Samoa', 'popup-by-supsystic'),
      'AD' => esc_html__('Andorra', 'popup-by-supsystic'),
      'AO' => esc_html__('Angola', 'popup-by-supsystic'),
      'AI' => esc_html__('Anguilla', 'popup-by-supsystic'),
      'AQ' => esc_html__('Antarctica', 'popup-by-supsystic'),
      'AG' => esc_html__('Antigua and Barbuda', 'popup-by-supsystic'),
      'AR' => esc_html__('Argentina', 'popup-by-supsystic'),
      'AM' => esc_html__('Armenia', 'popup-by-supsystic'),
      'AW' => esc_html__('Aruba', 'popup-by-supsystic'),
      'AU' => esc_html__('Australia', 'popup-by-supsystic'),
      'AT' => esc_html__('Austria', 'popup-by-supsystic'),
      'AZ' => esc_html__('Azerbaijan', 'popup-by-supsystic'),
      'BS' => esc_html__('Bahamas', 'popup-by-supsystic'),
      'BH' => esc_html__('Bahrain', 'popup-by-supsystic'),
      'BD' => esc_html__('Bangladesh', 'popup-by-supsystic'),
      'BB' => esc_html__('Barbados', 'popup-by-supsystic'),
      'BY' => esc_html__('Belarus', 'popup-by-supsystic'),
      'BE' => esc_html__('Belgium', 'popup-by-supsystic'),
      'BZ' => esc_html__('Belize', 'popup-by-supsystic'),
      'BJ' => esc_html__('Benin', 'popup-by-supsystic'),
      'BM' => esc_html__('Bermuda', 'popup-by-supsystic'),
      'BT' => esc_html__('Bhutan', 'popup-by-supsystic'),
      'BO' => esc_html__('Bolivia', 'popup-by-supsystic'),
      'BA' => esc_html__('Bosnia and Herzegowina', 'popup-by-supsystic'),
      'BW' => esc_html__('Botswana', 'popup-by-supsystic'),
      'BV' => esc_html__('Bouvet Island', 'popup-by-supsystic'),
      'BR' => esc_html__('Brazil', 'popup-by-supsystic'),
      'IO' => esc_html__('British Indian Ocean Territory', 'popup-by-supsystic'),
      'BN' => esc_html__('Brunei Darussalam', 'popup-by-supsystic'),
      'BG' => esc_html__('Bulgaria', 'popup-by-supsystic'),
      'BF' => esc_html__('Burkina Faso', 'popup-by-supsystic'),
      'BI' => esc_html__('Burundi', 'popup-by-supsystic'),
      'KH' => esc_html__('Cambodia', 'popup-by-supsystic'),
      'CM' => esc_html__('Cameroon', 'popup-by-supsystic'),
      'CA' => esc_html__('Canada', 'popup-by-supsystic'),
      'CV' => esc_html__('Cape Verde', 'popup-by-supsystic'),
      'KY' => esc_html__('Cayman Islands', 'popup-by-supsystic'),
      'CF' => esc_html__('Central African Republic', 'popup-by-supsystic'),
      'TD' => esc_html__('Chad', 'popup-by-supsystic'),
      'CL' => esc_html__('Chile', 'popup-by-supsystic'),
      'CN' => esc_html__('China', 'popup-by-supsystic'),
      'CX' => esc_html__('Christmas Island', 'popup-by-supsystic'),
      'CC' => esc_html__('Cocos (Keeling) Islands', 'popup-by-supsystic'),
      'CO' => esc_html__('Colombia', 'popup-by-supsystic'),
      'KM' => esc_html__('Comoros', 'popup-by-supsystic'),
      'CG' => esc_html__('Congo', 'popup-by-supsystic'),
      'CK' => esc_html__('Cook Islands', 'popup-by-supsystic'),
      'CR' => esc_html__('Costa Rica', 'popup-by-supsystic'),
      'CI' => esc_html__('Cote D\'Ivoire', 'popup-by-supsystic'),
      'HR' => esc_html__('Croatia', 'popup-by-supsystic'),
      'CU' => esc_html__('Cuba', 'popup-by-supsystic'),
      'CY' => esc_html__('Cyprus', 'popup-by-supsystic'),
      'CZ' => esc_html__('Czech Republic', 'popup-by-supsystic'),
      'DK' => esc_html__('Denmark', 'popup-by-supsystic'),
      'DJ' => esc_html__('Djibouti', 'popup-by-supsystic'),
      'DM' => esc_html__('Dominica', 'popup-by-supsystic'),
      'DO' => esc_html__('Dominican Republic', 'popup-by-supsystic'),
      'TP' => esc_html__('East Timor', 'popup-by-supsystic'),
      'EC' => esc_html__('Ecuador', 'popup-by-supsystic'),
      'EG' => esc_html__('Egypt', 'popup-by-supsystic'),
      'SV' => esc_html__('El Salvador', 'popup-by-supsystic'),
      'GQ' => esc_html__('Equatorial Guinea', 'popup-by-supsystic'),
      'ER' => esc_html__('Eritrea', 'popup-by-supsystic'),
      'EE' => esc_html__('Estonia', 'popup-by-supsystic'),
      'ET' => esc_html__('Ethiopia', 'popup-by-supsystic'),
      'FK' => esc_html__('Falkland Islands (Malvinas)', 'popup-by-supsystic'),
      'FO' => esc_html__('Faroe Islands', 'popup-by-supsystic'),
      'FJ' => esc_html__('Fiji', 'popup-by-supsystic'),
      'FI' => esc_html__('Finland', 'popup-by-supsystic'),
      'FR' => esc_html__('France', 'popup-by-supsystic'),
      'FX' => esc_html__('France, Metropolitan', 'popup-by-supsystic'),
      'GF' => esc_html__('French Guiana', 'popup-by-supsystic'),
      'PF' => esc_html__('French Polynesia', 'popup-by-supsystic'),
      'TF' => esc_html__('French Southern Territories', 'popup-by-supsystic'),
      'GA' => esc_html__('Gabon', 'popup-by-supsystic'),
      'GM' => esc_html__('Gambia', 'popup-by-supsystic'),
      'GE' => esc_html__('Georgia', 'popup-by-supsystic'),
      'DE' => esc_html__('Germany', 'popup-by-supsystic'),
      'GH' => esc_html__('Ghana', 'popup-by-supsystic'),
      'GI' => esc_html__('Gibraltar', 'popup-by-supsystic'),
      'GR' => esc_html__('Greece', 'popup-by-supsystic'),
      'GL' => esc_html__('Greenland', 'popup-by-supsystic'),
      'GD' => esc_html__('Grenada', 'popup-by-supsystic'),
      'GP' => esc_html__('Guadeloupe', 'popup-by-supsystic'),
      'GU' => esc_html__('Guam', 'popup-by-supsystic'),
      'GT' => esc_html__('Guatemala', 'popup-by-supsystic'),
      'GN' => esc_html__('Guinea', 'popup-by-supsystic'),
      'GW' => esc_html__('Guinea-bissau', 'popup-by-supsystic'),
      'GY' => esc_html__('Guyana', 'popup-by-supsystic'),
      'HT' => esc_html__('Haiti', 'popup-by-supsystic'),
      'HM' => esc_html__('Heard and Mc Donald Islands', 'popup-by-supsystic'),
      'HN' => esc_html__('Honduras', 'popup-by-supsystic'),
      'HK' => esc_html__('Hong Kong', 'popup-by-supsystic'),
      'HU' => esc_html__('Hungary', 'popup-by-supsystic'),
      'IS' => esc_html__('Iceland', 'popup-by-supsystic'),
      'IN' => esc_html__('India', 'popup-by-supsystic'),
      'ID' => esc_html__('Indonesia', 'popup-by-supsystic'),
      'IR' => esc_html__('Iran (Islamic Republic of)', 'popup-by-supsystic'),
      'IQ' => esc_html__('Iraq', 'popup-by-supsystic'),
      'IE' => esc_html__('Ireland', 'popup-by-supsystic'),
      'IL' => esc_html__('Israel', 'popup-by-supsystic'),
      'IT' => esc_html__('Italy', 'popup-by-supsystic'),
      'JM' => esc_html__('Jamaica', 'popup-by-supsystic'),
      'JP' => esc_html__('Japan', 'popup-by-supsystic'),
      'JO' => esc_html__('Jordan', 'popup-by-supsystic'),
      'KZ' => esc_html__('Kazakhstan', 'popup-by-supsystic'),
      'KE' => esc_html__('Kenya', 'popup-by-supsystic'),
      'KI' => esc_html__('Kiribati', 'popup-by-supsystic'),
      'KP' => esc_html__('Korea, Democratic People\'s Republic of', 'popup-by-supsystic'),
      'KR' => esc_html__('Korea, Republic of', 'popup-by-supsystic'),
      'KW' => esc_html__('Kuwait', 'popup-by-supsystic'),
      'KG' => esc_html__('Kyrgyzstan', 'popup-by-supsystic'),
      'LA' => esc_html__('Lao People\'s Democratic Republic', 'popup-by-supsystic'),
      'LV' => esc_html__('Latvia', 'popup-by-supsystic'),
      'LB' => esc_html__('Lebanon', 'popup-by-supsystic'),
      'LS' => esc_html__('Lesotho', 'popup-by-supsystic'),
      'LR' => esc_html__('Liberia', 'popup-by-supsystic'),
      'LY' => esc_html__('Libyan Arab Jamahiriya', 'popup-by-supsystic'),
      'LI' => esc_html__('Liechtenstein', 'popup-by-supsystic'),
      'LT' => esc_html__('Lithuania', 'popup-by-supsystic'),
      'LU' => esc_html__('Luxembourg', 'popup-by-supsystic'),
      'MO' => esc_html__('Macau', 'popup-by-supsystic'),
      'MK' => esc_html__('Macedonia, The Former Yugoslav Republic of', 'popup-by-supsystic'),
      'MG' => esc_html__('Madagascar', 'popup-by-supsystic'),
      'MW' => esc_html__('Malawi', 'popup-by-supsystic'),
      'MY' => esc_html__('Malaysia', 'popup-by-supsystic'),
      'MV' => esc_html__('Maldives', 'popup-by-supsystic'),
      'ML' => esc_html__('Mali', 'popup-by-supsystic'),
      'MT' => esc_html__('Malta', 'popup-by-supsystic'),
      'MH' => esc_html__('Marshall Islands', 'popup-by-supsystic'),
      'MQ' => esc_html__('Martinique', 'popup-by-supsystic'),
      'MR' => esc_html__('Mauritania', 'popup-by-supsystic'),
      'MU' => esc_html__('Mauritius', 'popup-by-supsystic'),
      'YT' => esc_html__('Mayotte', 'popup-by-supsystic'),
      'MX' => esc_html__('Mexico', 'popup-by-supsystic'),
      'FM' => esc_html__('Micronesia, Federated States of', 'popup-by-supsystic'),
      'MD' => esc_html__('Moldova, Republic of', 'popup-by-supsystic'),
      'MC' => esc_html__('Monaco', 'popup-by-supsystic'),
      'MN' => esc_html__('Mongolia', 'popup-by-supsystic'),
      'ME' => esc_html__('Montenegro', 'popup-by-supsystic'),
      'MS' => esc_html__('Montserrat', 'popup-by-supsystic'),
      'MA' => esc_html__('Morocco', 'popup-by-supsystic'),
      'MZ' => esc_html__('Mozambique', 'popup-by-supsystic'),
      'MM' => esc_html__('Myanmar', 'popup-by-supsystic'),
      'NA' => esc_html__('Namibia', 'popup-by-supsystic'),
      'NR' => esc_html__('Nauru', 'popup-by-supsystic'),
      'NP' => esc_html__('Nepal', 'popup-by-supsystic'),
      'NL' => esc_html__('Netherlands', 'popup-by-supsystic'),
      'AN' => esc_html__('Netherlands Antilles', 'popup-by-supsystic'),
      'NC' => esc_html__('New Caledonia', 'popup-by-supsystic'),
      'NZ' => esc_html__('New Zealand', 'popup-by-supsystic'),
      'NI' => esc_html__('Nicaragua', 'popup-by-supsystic'),
      'NE' => esc_html__('Niger', 'popup-by-supsystic'),
      'NG' => esc_html__('Nigeria', 'popup-by-supsystic'),
      'NU' => esc_html__('Niue', 'popup-by-supsystic'),
      'NF' => esc_html__('Norfolk Island', 'popup-by-supsystic'),
      'MP' => esc_html__('Northern Mariana Islands', 'popup-by-supsystic'),
      'NO' => esc_html__('Norway', 'popup-by-supsystic'),
      'OM' => esc_html__('Oman', 'popup-by-supsystic'),
      'PK' => esc_html__('Pakistan', 'popup-by-supsystic'),
      'PW' => esc_html__('Palau', 'popup-by-supsystic'),
      'PA' => esc_html__('Panama', 'popup-by-supsystic'),
      'PG' => esc_html__('Papua New Guinea', 'popup-by-supsystic'),
      'PY' => esc_html__('Paraguay', 'popup-by-supsystic'),
      'PE' => esc_html__('Peru', 'popup-by-supsystic'),
      'PH' => esc_html__('Philippines', 'popup-by-supsystic'),
      'PN' => esc_html__('Pitcairn', 'popup-by-supsystic'),
      'PL' => esc_html__('Poland', 'popup-by-supsystic'),
      'PT' => esc_html__('Portugal', 'popup-by-supsystic'),
      'PR' => esc_html__('Puerto Rico', 'popup-by-supsystic'),
      'QA' => esc_html__('Qatar', 'popup-by-supsystic'),
      'RE' => esc_html__('Reunion', 'popup-by-supsystic'),
      'RO' => esc_html__('Romania', 'popup-by-supsystic'),
      'RU' => esc_html__('Russian Federation', 'popup-by-supsystic'),
      'RW' => esc_html__('Rwanda', 'popup-by-supsystic'),
      'KN' => esc_html__('Saint Kitts and Nevis', 'popup-by-supsystic'),
      'LC' => esc_html__('Saint Lucia', 'popup-by-supsystic'),
      'VC' => esc_html__('Saint Vincent and the Grenadines', 'popup-by-supsystic'),
      'WS' => esc_html__('Samoa', 'popup-by-supsystic'),
      'SM' => esc_html__('San Marino', 'popup-by-supsystic'),
      'ST' => esc_html__('Sao Tome and Principe', 'popup-by-supsystic'),
      'SA' => esc_html__('Saudi Arabia', 'popup-by-supsystic'),
      'SN' => esc_html__('Senegal', 'popup-by-supsystic'),
      'RS' => esc_html__('Serbia', 'popup-by-supsystic'),
      'SC' => esc_html__('Seychelles', 'popup-by-supsystic'),
      'SL' => esc_html__('Sierra Leone', 'popup-by-supsystic'),
      'SG' => esc_html__('Singapore', 'popup-by-supsystic'),
      'SK' => esc_html__('Slovakia (Slovak Republic)', 'popup-by-supsystic'),
      'SI' => esc_html__('Slovenia', 'popup-by-supsystic'),
      'SB' => esc_html__('Solomon Islands', 'popup-by-supsystic'),
      'SO' => esc_html__('Somalia', 'popup-by-supsystic'),
      'ZA' => esc_html__('South Africa', 'popup-by-supsystic'),
      'GS' => esc_html__('South Georgia and the South Sandwich Islands', 'popup-by-supsystic'),
      'ES' => esc_html__('Spain', 'popup-by-supsystic'),
      'LK' => esc_html__('Sri Lanka', 'popup-by-supsystic'),
      'SH' => esc_html__('St. Helena', 'popup-by-supsystic'),
      'PM' => esc_html__('St. Pierre and Miquelon', 'popup-by-supsystic'),
      'SD' => esc_html__('Sudan', 'popup-by-supsystic'),
      'SR' => esc_html__('Suriname', 'popup-by-supsystic'),
      'SJ' => esc_html__('Svalbard and Jan Mayen Islands', 'popup-by-supsystic'),
      'SZ' => esc_html__('Swaziland', 'popup-by-supsystic'),
      'SE' => esc_html__('Sweden', 'popup-by-supsystic'),
      'CH' => esc_html__('Switzerland', 'popup-by-supsystic'),
      'SY' => esc_html__('Syrian Arab Republic', 'popup-by-supsystic'),
      'TW' => esc_html__('Taiwan', 'popup-by-supsystic'),
      'TJ' => esc_html__('Tajikistan', 'popup-by-supsystic'),
      'TZ' => esc_html__('Tanzania, United Republic of', 'popup-by-supsystic'),
      'TH' => esc_html__('Thailand', 'popup-by-supsystic'),
      'TG' => esc_html__('Togo', 'popup-by-supsystic'),
      'TK' => esc_html__('Tokelau', 'popup-by-supsystic'),
      'TO' => esc_html__('Tonga', 'popup-by-supsystic'),
      'TT' => esc_html__('Trinidad and Tobago', 'popup-by-supsystic'),
      'TN' => esc_html__('Tunisia', 'popup-by-supsystic'),
      'TR' => esc_html__('Turkey', 'popup-by-supsystic'),
      'TM' => esc_html__('Turkmenistan', 'popup-by-supsystic'),
      'TC' => esc_html__('Turks and Caicos Islands', 'popup-by-supsystic'),
      'TV' => esc_html__('Tuvalu', 'popup-by-supsystic'),
      'UG' => esc_html__('Uganda', 'popup-by-supsystic'),
      'UA' => esc_html__('Ukraine', 'popup-by-supsystic'),
      'AE' => esc_html__('United Arab Emirates', 'popup-by-supsystic'),
      'GB' => esc_html__('United Kingdom', 'popup-by-supsystic'),
      'US' => esc_html__('United States', 'popup-by-supsystic'),
      'UM' => esc_html__('United States Minor Outlying Islands', 'popup-by-supsystic'),
      'UY' => esc_html__('Uruguay', 'popup-by-supsystic'),
      'UZ' => esc_html__('Uzbekistan', 'popup-by-supsystic'),
      'VU' => esc_html__('Vanuatu', 'popup-by-supsystic'),
      'VA' => esc_html__('Vatican City State (Holy See)', 'popup-by-supsystic'),
      'VE' => esc_html__('Venezuela', 'popup-by-supsystic'),
      'VN' => esc_html__('Viet Nam', 'popup-by-supsystic'),
      'VG' => esc_html__('Virgin Islands (British)', 'popup-by-supsystic'),
      'VI' => esc_html__('Virgin Islands (U.S.)', 'popup-by-supsystic'),
      'WF' => esc_html__('Wallis and Futuna Islands', 'popup-by-supsystic'),
      'EH' => esc_html__('Western Sahara', 'popup-by-supsystic'),
      'YE' => esc_html__('Yemen', 'popup-by-supsystic'),
      'ZR' => esc_html__('Zaire', 'popup-by-supsystic'),
      'ZM' => esc_html__('Zambia', 'popup-by-supsystic'),
      'ZW' => esc_html__('Zimbabwe', 'popup-by-supsystic'),
    ];
  }

  public function getEmailFonts($onlyName = false, $key = false)
  {
    $emailFonts = [
      'Default' => ' ',
      'Arial' => 'font-family: Arial, Helvetica, sans-serif;',
      'Arial Black' => 'font-family: Arial Black, Arial, Helvetica, sans-serif;',
      'Helvetica' => 'font-family: Helvetica, Arial, sans-serif;',
      'Tahoma' => 'font-family: Tahoma, Verdana, Segoe, sans-serif;',
      'Trebuchet MS' => 'font-family: Trebuchet MS, Helvetica, Arial, sans-serif;',
      'Verdana' => 'font-family: Verdana, Geneva, Tahoma, sans-serif;',
      'Lucida Sans Unicode' => 'font-family: Lucida Sans Unicode, Lucida Grande, Tahoma, sans-serif;',
      'Impact' => 'font-family: Impact, Charcoal, Arial Narrow Bold, sans-serif;',
      'Charcoal' => 'font-family: Charcoal, Lucida Grande, sans-serif;',
      'Times New Roman' => 'font-family: Times New Roman, Times, Georgia, serif;',
      'Georgia' => 'font-family: Georgia, Times New Roman, Times, serif;',
      'Palatino Linotype' => 'font-family: Palatino Linotype, Book Antiqua, Palatino, serif;',
      'Book Antiqua' => 'font-family: Book Antiqua, Palatino, Palatino Linotype, serif;',
      'Garamond' => 'font-family: Garamond, Times New Roman, serif;',
      'Bookman Old Style' => 'font-family: Bookman Old Style, Book Antiqua, serif;',
      'Courier New' => 'font-family: Courier New, Courier, Lucida Console, monospace;',
      'Courier' => 'font-family: Courier, Courier New, monospace;',
      'Lucida Console' => 'font-family: Lucida Console, Monaco, monospace;',
      'Monaco' => 'font-family: Monaco, Lucida Console, monospace;',
      'Comic Sans MS' => 'font-family: Comic Sans MS, Comic Sans, cursive, sans-serif;',
      'Webdings' => 'font-family: Webdings, Zapf Dingbats, sans-serif;',
      'Wingdings' => 'font-family: Wingdings, Webdings, sans-serif;',
      'Symbol' => 'font-family: Symbol, Zapf Dingbats, sans-serif;',
      'Zapf Dingbats' => 'font-family: Zapf Dingbats, Symbol, sans-serif;',
      'System UI' => 'font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;',
      'Serif fallback' => 'font-family: Georgia, Times New Roman, Times, serif;',
      'Sans-serif fallback' => 'font-family: Arial, Helvetica, sans-serif;',
      'Monospace fallback' => 'font-family: Courier New, Courier, monospace;',
    ];
    if ($key) {
      return $emailFonts[$key];
    }
    if ($onlyName) {
      foreach ($emailFonts as $key => $value) {
        $emailFonts[$key] = $key;
      }
    }
    return $emailFonts;
  }

  public function getTextDecoration()
  {
    return $res = [
      'Default' => 'Default',
      'none' => 'None',
      'underline' => 'Underline',
      'line-through' => 'Line Through',
      'overline' => 'Overline',
      'underline overline' => 'Underline Overline',
    ];
  }

  public function getChainFieldOperators()
  {
    return $res = [
      'equals' => esc_attr__('Equals', 'popup-by-supsystic'),
      'not_equals' => esc_attr__('Not Equals', 'popup-by-supsystic'),
      'contains' => esc_attr__('Contains', 'popup-by-supsystic'),
      'not_contains' => esc_attr__('Does Not Contain', 'popup-by-supsystic'),
      'starts_with' => esc_attr__('Starts With', 'popup-by-supsystic'),
      'ends_with' => esc_attr__('Ends With', 'popup-by-supsystic'),
      'empty' => esc_attr__('Is Empty', 'popup-by-supsystic'),
      'not_empty' => esc_attr__('Is Not Empty', 'popup-by-supsystic'),
      'greater' => esc_attr__('Greater Than', 'popup-by-supsystic'),
      'greater_equal' => esc_attr__('Greater or Equal', 'popup-by-supsystic'),
      'less' => esc_attr__('Less Than', 'popup-by-supsystic'),
      'less_equal' => esc_attr__('Less or Equal', 'popup-by-supsystic'),
    ];
  }

  public function getInputMaskDef()
  {
    return $inputmaskDefinitions = [
      '9' => ['validator' => '[0-9]', 'cardinality' => 1],
      'a' => ['validator' => '[a-zA-Z]', 'cardinality' => 1],
      'A' => ['validator' => '[A-Z]', 'cardinality' => 1],
      'l' => ['validator' => '[a-z]', 'cardinality' => 1],
      'c' => ['validator' => '[Р°-СЏС‘]', 'cardinality' => 1, 'casing' => 'lower'],
      'C' => ['validator' => '[Рђ-РЇРЃ]', 'cardinality' => 1, 'casing' => 'upper'],
      'k' => ['validator' => '[Рђ-РЇР°-СЏРЃС‘]', 'cardinality' => 1],
      'u' => ['validator' => '\\p{L}', 'cardinality' => 1, 'regex' => true],
      '*' => ['validator' => '[a-zA-ZРђ-РЇР°-СЏРЃС‘0-9]', 'cardinality' => 1],
      '&' => ['validator' => '[A-ZРђ-РЇРЃ0-9]', 'cardinality' => 1],
      '#' => ['validator' => '[\\p{L}\\d!@#$%^&*()\\-_=+,.<>?]', 'cardinality' => 1, 'regex' => true],
    ];
  }
}


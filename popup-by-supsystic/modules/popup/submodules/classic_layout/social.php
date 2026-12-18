<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Social share icons of a popup moved from Classic Popup ([sm_html] and its CSS), built exactly the way Classic did
 * (legacy/modules/sm/mod.php generateHtml(), _getEnabledIcons(), getAvailableLinks(), generateCss() and
 * legacy/modules/sm/sm.css). Only the LiveJournal picture moved: legacy/modules/sm/img/ -> public/assets/classic/img/sm/.
 */
class ClassicLayoutSocialPpsgen
{
  /**
   * Classic sm.css. Its line breaks follow this file's, as Classic's followed sm.css's (both go through the same
   * checkout). [PPS_MOD_PATH]img/ is the picture folder.
   */
  const CSS = <<<'PPSSMCSS'
/* Social share icons - ported 1:1 from gallery-by-supsystic's working implementation
   (GridGallery_Galleries views/shortcode/gallery.twig + assets/css/grid-gallery.galleries.frontend.css),
   just prefixed pps* to stay isolated from gallery/gallery-pro if both plugins run on the same site. */
.ppsSmLinksShell {
  display: flex;
  position: relative;
  text-align: center;
  flex-direction: row;
  flex-wrap: wrap;
  align-content: center;
  justify-content: center;
  align-items: center;
  margin: 10px 0;
}
.ppsSmLink {
  display: flex;
  position: relative;
  margin: 4px;
  width: 30px;
  height: 30px;
  flex-direction: row;
  flex-wrap: nowrap;
  align-content: center;
  justify-content: center;
  align-items: center;
  text-decoration: none;
  font-family: 'Font Awesome 6 Brands';
}
a.ppsSmLink:hover {
  opacity: 1 !important;
}
.ppsSmLinkWhite {
  background: white;
  color: black;
}
.ppsSmLinkBlack {
  background: black;
  color: white;
}
.ppsSmLinkSquare {
  border-radius: 0;
}
.ppsSmLinkRound {
  border-radius: 50%;
}
.ppsSmLinkRounded {
  border-radius: 10%;
}
.ppsSmLinkfacebook::before {
  content: '\f39e';
}
.ppsSmLinktwitter::before {
  content: '\e61b';
}
.ppsSmLinkvkontakte::before {
  content: '\f189';
}
.ppsSmLinkreddit::before {
  content: '\f281';
}
.ppsSmLinkpinterest::before {
  content: '\f231';
}
.ppsSmLinktelegram::before {
  content: '\f3fe';
}
.ppsSmLinkviber::before {
  content: '\f409';
}
.ppsSmLinklivejournal::before {
  content: ' ';
  background: url('[PPS_MOD_PATH]img/livejournal.png');
  background-size: contain;
  display: inline-block;
  position: relative;
  width: 80%;
  height: 80%;
}
.ppsSmLinkBlack.ppsSmLinklivejournal::before {
  filter: invert(1);
}
.ppsSmLinkWhite.ppsSmLinklivejournal::before {
  filter: invert(0);
}
.ppsSmLinkBrand.ppsSmLinklivejournal::before {
  filter: invert(1);
}
.ppsSmLinklinkedin::before {
  content: '\f0e1';
}
.ppsSmLinktumblr::before {
  content: '\f173';
}
.ppsSmLinkwhatsapp::before {
  content: '\f232';
}

PPSSMCSS;

  /** @var string URL of public/assets/classic/ with a trailing slash */
  protected $assetsUrl;
  protected $availableLinks = [];

  /**
   * Classic Popup up to 1.13.0 (legacy modules/sm/sm.css): the social buttons as pictures, design "boxy" or "simple"
   * (sm_design), Facebook and Twitter (Google+ closed in 2019, not shown). Used only for a popup saved before 1.13.1's
   * new social options on a site whose Classic was older than 1.13.1 when it moved: what its visitors saw.
   */
  const LEGACY_CSS = <<<'PPSSMLEGACYCSS'
.ppsSmLinksShell.ppsSmLinksShell_boxy,
.ppsSmLinksShell.ppsSmLinksShell_simple {
  display: block;
  margin: 0;
  text-align: center;
}
.ppsSmLink.boxy,
.ppsSmLink.simple {
  display: inline-block;
  width: 48px;
  height: 48px;
  margin: 0;
  background-repeat: no-repeat;
  float: none;
}
.ppsSmLink.boxy {
  margin: 0 6px 6px 0;
}
.ppsSmLink.boxy.facebook {
  background-image: url("[PPS_MOD_PATH]img/Facebook-boxy.png");
}
.ppsSmLink.boxy.twitter {
  background-image: url("[PPS_MOD_PATH]img/Twitter-boxy.png");
}
.ppsSmLink.simple.facebook {
  background-image: url("[PPS_MOD_PATH]img/facebook-simple.png");
}
.ppsSmLink.simple.twitter {
  background-image: url("[PPS_MOD_PATH]img/twitter-simple.png");
}
PPSSMLEGACYCSS;

  /** @var bool|null the site's Classic was older than 1.13.1 when it moved */
  private static $classicBefore1131;

  public function __construct(string $assetsUrl)
  {
    $this->assetsUrl = $assetsUrl;
  }

  /** Classic smPps::generateHtml() */
  public function html(array $popup): string
  {
    $socialSharingHtml = apply_filters('supsystic_popup_sm_html', '', $popup);
    if (!empty($socialSharingHtml)) {
      return (string) $socialSharingHtml;
    }
    $this->getAvailableLinks();
    $enabledIcons = $this->enabledIcons($popup);
    if (empty($enabledIcons)) {
      return '';
    }
    $tpl = isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
    $currFullUrl = self::fullUrl();
    $currTitle = wp_title('', false);

    $legacy = self::legacyDesign($tpl);
    if ($legacy !== '') {
      // Classic up to 1.13.0 generateHtml(): pictures, the design as a class
      $res = '<div class="ppsSmLinksShell ppsSmLinksShell_' . $legacy . '">';
      foreach ($enabledIcons as $lKey) {
        if (!in_array($lKey, ['facebook', 'twitter'], true) || !isset($this->availableLinks[$lKey])) {
          continue;
        }
        $shareUrl = str_replace(['{url}', '{title}', '{description}'], [urlencode($currFullUrl), urlencode($currTitle), urlencode($currTitle)], (string) ($this->availableLinks[$lKey]['share_link'] ?? ''));
        $res .= '<a target="_blank" class="ppsSmLink ' . esc_attr($lKey . ' ' . $legacy) . '" data-type="' . esc_attr($lKey) . '" href="' . esc_url($shareUrl) . '" onclick="window.open(this.href, \'ppsSmShare\', \'left=20,top=20,width=500,height=500,toolbar=1,resizable=0\'); return false;"></a>';
      }
      return $res . '<div style="clear: both;"></div></div>';
    }

    $styleColor = !empty($tpl['sm_style_color']) ? $tpl['sm_style_color'] : 'brand';
    $styleRadius = !empty($tpl['sm_style_radius']) ? $tpl['sm_style_radius'] : 'rounded';
    $boxSize = isset($tpl['sm_boxsize']) && $tpl['sm_boxsize'] !== '' ? (int) $tpl['sm_boxsize'] : 30;
    $fontSize = isset($tpl['sm_fontsize']) && $tpl['sm_fontsize'] !== '' ? (int) $tpl['sm_fontsize'] : 18;
    $transparency = isset($tpl['sm_transparency']) && $tpl['sm_transparency'] !== '' ? $tpl['sm_transparency'] : 1;
    $backgroundColor = !empty($tpl['sm_background_color']) ? $tpl['sm_background_color'] : '#ffffff';
    $iconColor = !empty($tpl['sm_icon_color']) ? $tpl['sm_icon_color'] : '#000000';
    $borderType = !empty($tpl['sm_border_type']) ? $tpl['sm_border_type'] : 'none';
    $borderColor = !empty($tpl['sm_border_color']) ? $tpl['sm_border_color'] : '#ffffff';
    $borderWidth = isset($tpl['sm_border_width']) && $tpl['sm_border_width'] !== '' ? (int) $tpl['sm_border_width'] : 0;

    $res = '<div class="ppsSmLinksShell">';
    foreach ($enabledIcons as $lKey) {
      if ((!is_int($lKey) && !is_string($lKey)) || !isset($this->availableLinks[$lKey])) {
        continue;
      }
      $lData = $this->availableLinks[$lKey];
      $classes = ['ppsSmLink', 'ppsSmLink' . $lKey];
      if ($styleColor == 'black') {
        $classes[] = 'ppsSmLinkBlack';
      } elseif ($styleColor == 'white') {
        $classes[] = 'ppsSmLinkWhite';
      } elseif ($styleColor == 'brand') {
        $classes[] = 'ppsSmLinkBrand';
      }
      if ($styleRadius == 'square') {
        $classes[] = 'ppsSmLinkSquare';
      } elseif ($styleRadius == 'circle') {
        $classes[] = 'ppsSmLinkRound';
      } elseif ($styleRadius == 'rounded') {
        $classes[] = 'ppsSmLinkRounded';
      }
      $style = 'opacity:' . $transparency . ';font-size:' . $fontSize . 'px;width:' . $boxSize . 'px;height:' . $boxSize . 'px;';
      if ($styleColor == 'custom') {
        $style .= 'background:' . $backgroundColor . ';color:' . $iconColor . ';';
        $style .= 'border:' . $borderWidth . 'px ' . $borderType . ' ' . $borderColor . ';';
      } elseif ($styleColor == 'brand') {
        $style .= 'background:' . ($lData['brand_primary'] ?? '') . ';color:' . ($lData['brand_secondary'] ?? '') . ';';
      }
      $shareUrl = str_replace(['{url}', '{title}', '{description}'], [urlencode($currFullUrl), urlencode($currTitle), urlencode($currTitle)], (string) ($lData['share_link'] ?? ''));
      $res .=
        '<a target="_blank" href="' .
        esc_url($shareUrl, ['http', 'https', 'viber']) .
        '" class="' .
        esc_attr(implode(' ', $classes)) .
        '" style="' .
        esc_attr($style) .
        '" data-type="' .
        esc_attr($lKey) .
        '" onclick="window.open(this.href, \'ppsSmShare\', \'left=20,top=20,width=500,height=500,toolbar=1,resizable=0\'); return false;"></a>';
    }
    $res .= '<div style="clear: both;"></div>';
    $res .= '</div>';

    return $res;
  }

  /** Classic smPps::generateCss() */
  public function css(array $popup): string
  {
    $tpl = isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
    $css = self::CSS . (self::legacyDesign($tpl) !== '' ? self::LEGACY_CSS : '');
    return str_replace('[PPS_MOD_PATH]img/', $this->assetsUrl . 'img/sm/', $css);
  }

  /**
   * 'boxy' / 'simple' for a popup that still has only Classic's old social setting (sm_design, saved before 1.13.1) on a
   * site whose Classic was older than 1.13.1 (Classic's own pps_db_version: the last Classic version that ran there;
   * CES 2.0–2.2 ran Classic 1.13 code, so their sites keep the 1.13 look), else ''
   */
  public static function legacyDesign(array $tpl): string
  {
    if (!isset($tpl['sm_design']) || isset($tpl['sm_style_color'])) {
      return '';
    }
    if (self::$classicBefore1131 === null) {
      global $wpdb;
      $version = (string) get_option($wpdb->prefix . 'pps_db_version', '');
      self::$classicBefore1131 = $version !== '' && version_compare($version, '1.13.1', '<');
    }
    if (!self::$classicBefore1131) {
      return '';
    }
    return $tpl['sm_design'] === 'simple' ? 'simple' : 'boxy';
  }

  /** Classic smPps::getAvailableLinks() */
  public function getAvailableLinks(): array
  {
    if (empty($this->availableLinks)) {
      $this->availableLinks = [
        'facebook' => ['label' => __('Facebook', 'popup-by-supsystic'), 'share_link' => 'https://www.facebook.com/sharer.php?u={url}', 'id' => 1, 'brand_primary' => '#3b5998', 'brand_secondary' => '#ffffff'],
        // id 2 was "Google+", discontinued by Google in 2019 - retired for good, never reuse this id.
        'twitter' => ['label' => __('X', 'popup-by-supsystic'), 'share_link' => 'https://twitter.com/share?url={url}&text={title}', 'id' => 3, 'brand_primary' => '#55acee', 'brand_secondary' => '#ffffff'],
        'pinterest' => ['label' => __('Pinterest', 'popup-by-supsystic'), 'share_link' => 'https://pinterest.com/pin/create/link/?url={url}&description={title}', 'id' => 4, 'brand_primary' => '#cc2127', 'brand_secondary' => '#ffffff'],
        'linkedin' => ['label' => __('LinkedIn', 'popup-by-supsystic'), 'share_link' => 'https://www.linkedin.com/shareArticle?mini=true&title={title}&url={url}', 'id' => 5, 'brand_primary' => '#3399ff', 'brand_secondary' => '#ffffff'],
        'reddit' => ['label' => __('Reddit', 'popup-by-supsystic'), 'share_link' => 'https://reddit.com/submit?url={url}&title={title}', 'id' => 6, 'brand_primary' => '#cee3f8', 'brand_secondary' => '#ffffff'],
        'whatsapp' => ['label' => __('WhatsApp', 'popup-by-supsystic'), 'share_link' => 'https://web.whatsapp.com/send?text={title}%20{url}', 'id' => 7, 'brand_primary' => '#43c353', 'brand_secondary' => '#ffffff'],
        'telegram' => ['label' => __('Telegram', 'popup-by-supsystic'), 'share_link' => 'https://t.me/share/url?url={url}&text={title}', 'id' => 8, 'brand_primary' => '#229ed9', 'brand_secondary' => '#ffffff'],
        'tumblr' => ['label' => __('Tumblr', 'popup-by-supsystic'), 'share_link' => 'https://www.tumblr.com/share/link?url={url}&name={title}', 'id' => 9, 'brand_primary' => '#36465d', 'brand_secondary' => '#ffffff'],
        'vkontakte' => ['label' => __('VK', 'popup-by-supsystic'), 'share_link' => 'https://vk.com/share.php?url={url}', 'id' => 10, 'brand_primary' => '#45668e', 'brand_secondary' => '#ffffff'],
        'viber' => ['label' => __('Viber', 'popup-by-supsystic'), 'share_link' => 'viber://forward?text={title}%20{url}', 'id' => 12, 'brand_primary' => '#7360f2', 'brand_secondary' => '#ffffff'],
        'livejournal' => ['label' => __('LiveJournal', 'popup-by-supsystic'), 'share_link' => 'https://www.livejournal.com/update.bml?subject={title}&event={url}', 'id' => 13, 'brand_primary' => '#3399ff', 'brand_secondary' => '#ffffff'],
      ];
      $links = apply_filters('supsystic_popup_sm_available_links', $this->availableLinks);
      $this->availableLinks = is_array($links) ? $links : [];
    }
    return $this->availableLinks;
  }

  /**
   * Classic _getEnabledIcons(): the multi-select (sm_icons) is the current format; popups saved before it only have
   * enb_sm_<key> checkboxes
   */
  protected function enabledIcons(array $popup): array
  {
    if (isset($popup['params']['tpl']['sm_icons']) && is_array($popup['params']['tpl']['sm_icons'])) {
      return $popup['params']['tpl']['sm_icons'];
    }
    $legacyEnabled = [];
    foreach (array_keys($this->availableLinks) as $lKey) {
      if (!empty($popup['params']['tpl']['enb_sm_' . $lKey])) {
        $legacyEnabled[] = $lKey;
      }
    }
    return $legacyEnabled;
  }

  /** Classic uriPps::getFullUrl(); server values through sanitize_text_field() without wp_unslash(), as Classic read them */
  protected static function fullUrl(): string
  {
    $url = isset($_SERVER['HTTPS']) && !empty($_SERVER['HTTPS']) ? 'https://' : 'http://';
    return $url . self::serverVar('HTTP_HOST') . self::serverVar('REQUEST_URI');
  }

  protected static function serverVar(string $name): string
  {
    return isset($_SERVER[$name]) && is_scalar($_SERVER[$name]) ? sanitize_text_field($_SERVER[$name]) : '';
  }
}

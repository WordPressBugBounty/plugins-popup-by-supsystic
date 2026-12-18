<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Visitor country and device for popup rules.
 * Country (Free since 2.3.0, user 2026-12-03): the separate GeoLite add-on when it is installed, then CES PRO's own
 * MaxMind GeoLite2 database (ppsgen_geo_country_code filter), otherwise the Sypex Geo database shipped here (the one
 * Classic Popup used, BSD licence). Device: Mobile_Detect by the user agent (as
 * Classic did on the server; MIT licence).
 */
class PopupGeoPpsgen
{
  protected static $country = [];
  protected static $device;

  /** Visitor IP. $classicChain: the proxy headers Classic Popup trusted first (CLIENT_IP, X_REAL_IP, Sucuri, X_FORWARDED_FOR) */
  public static function ip(bool $classicChain = false): string
  {
    $keys = $classicChain ? ['HTTP_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_SUCURI_CLIENTIP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] : ['REMOTE_ADDR'];
    foreach ($keys as $key) {
      if (!empty($_SERVER[$key])) {
        return sanitize_text_field(wp_unslash($_SERVER[$key]));
      }
    }
    return '';
  }

  /** ISO 3166 two-letter code, '' when unknown */
  public static function countryCode(string $ip): string
  {
    if ($ip === '') {
      return '';
    }
    if (isset(self::$country[$ip])) {
      return self::$country[$ip];
    }
    $code = '';
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $geolite = $frame ? $frame->getModule('geolite') : null;
    if ($geolite && method_exists($geolite, 'getCountryIso')) {
      $code = (string) $geolite->getCountryIso($ip);
    }
    if ($code === '') {
      $code = (string) apply_filters('ppsgen_geo_country_code', '', $ip);
    }
    if ($code === '') {
      $dat = __DIR__ . '/SxGeo.dat';
      if (is_file($dat)) {
        if (!class_exists('SxGeo')) {
          require_once __DIR__ . '/SxGeo.php';
        }
        try {
          $sx = new SxGeo($dat);
          // Only the first address of a proxy list (X-Forwarded-For) can be looked up
          $first = trim(explode(',', $ip)[0]);
          $code = (string) $sx->getCountry($first);
        } catch (\Throwable $e) {
          $code = '';
        }
      }
    }
    return self::$country[$ip] = strtoupper($code);
  }

  /** mobile | tablet | desktop */
  public static function device(): string
  {
    if (self::$device === null) {
      if (!class_exists('Mobile_Detect')) {
        require_once __DIR__ . '/mobileDetect.php';
      }
      $detect = new Mobile_Detect();
      $isTablet = $detect->isTablet();
      $isMobile = !$isTablet && $detect->isMobile();
      self::$device = $isTablet ? 'tablet' : ($isMobile ? 'mobile' : 'desktop');
    }
    return self::$device;
  }

  /** "show" / "hide" list rule: true when the popup may show */
  public static function listRule(string $action, array $list, string $value): bool
  {
    if ($action === '' || !$list) {
      return true;
    }
    $match = in_array($value, array_map('strval', $list), true);
    return $action === 'show' ? $match : !$match;
  }
}

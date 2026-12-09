<?php

#[\AllowDynamicProperties]
class reqPps
{
  protected static $_requestData;
  protected static $_requestMethod;
  /** @var bool|null wp_kses() of this WordPress keeps \" inside tags (7.2+), see ksesUnslashTags() */
  protected static $_ksesKeepsSlashes = null;

  public static function init()
  {
    // Empty for now
  }
  public static function startSession()
  {
    if (!utilsPps::isSessionStarted()) {
      session_start();
    }
  }
  /**
   * @param string $name key in variables array
   * @param string $from from where get result = "all", "input", "get"
   * @param mixed $default default value - will be returned if $name wasn't found
   * @return mixed value of a variable, if didn't found - $default (NULL by default)
   */

  public static function clearTwig($str)
  {
    $str = str_replace(['{{', '&#123;&#123;', '\u007B\u007B', '{%', '&#37;', '}}', '&#125;&#125;', '\u007D\u007D', '%}'], '', $str);
    return $str;
  }

  /**
   * Request data reaches here slashed (WordPress adds slashes to $_POST). Up to WordPress 7.1 wp_kses() removed the
   * backslash before a quote inside every tag and comment (wp_kses_stripslashes()); WordPress 7.2 parses with the HTML
   * API and keeps it, so links, pictures and classes got broken attributes. Where wp_kses() keeps it, the same is done
   * here, on the same parts of the text; where wp_kses() still does it, the text is left as it is (same result as before).
   */
  public static function ksesUnslashTags($str)
  {
    if (!is_string($str) || strpos($str, '\\"') === false) {
      return $str;
    }
    if (self::$_ksesKeepsSlashes === null) {
      self::$_ksesKeepsSlashes = strpos(wp_kses('<a title=\"x\">', ['a' => ['title' => true]]), '\\') !== false;
    }
    if (!self::$_ksesKeepsSlashes) {
      return $str;
    }
    // the tokens wp_kses_split() of WordPress 7.1 passed through wp_kses_stripslashes(): comments and tag-like spans
    $res = preg_replace_callback('%(<!--.*?(-->|$))|(<[^>]*(>|$)|>)%', function ($m) {
      return str_replace('\\"', '"', $m[0]);
    }, $str);
    return is_string($res) ? $res : $str;
  }

  public static function sanitize_array(&$array, $parentKey = '')
  {
    $keys = ['description'];
    foreach ($array as $key => &$value) {
      if (in_array($key, $keys)) {
        if (!is_array($value)) {
          if ($key == 'description') {
            if (!empty($value)) {
              $value = self::clearTwig($value);
              $value = wp_kses_post(self::ksesUnslashTags($value));
            }
          } else {
            $value = self::clearTwig($value);
            $value = wp_kses_post(self::ksesUnslashTags($value));
          }
        }
      } else {
        if (!is_array($value)) {
          $value = self::clearTwig($value);
          $value = wp_kses_post(self::ksesUnslashTags($value));
        } else {
          self::sanitize_array($value);
        }
      }
    }
    return $array;
  }

  public static function getVar($name, $from = 'all', $default = null)
  {
    $from = strtolower($from);
    if ($from == 'all') {
      if (isset($_GET[$name])) {
        $from = 'get';
      } elseif (isset($_POST[$name])) {
        $from = 'post';
      }
    }

    switch ($from) {
      case 'get':
        if (isset($_GET[$name])) {
          if (is_array($_GET[$name])) {
            return self::sanitize_array($_GET[$name]);
          } else {
            return sanitize_text_field($_GET[$name]);
          }
        }
        break;
      case 'post':
        if (isset($_POST[$name])) {
          if (is_array($_POST[$name])) {
            return self::sanitize_array($_POST[$name]);
          } else {
            return sanitize_text_field($_POST[$name]);
          }
        }
        break;
      case 'session':
        if (isset($_SESSION[$name])) {
          if (is_array($_SESSION[$name])) {
            return self::sanitize_array($_SESSION[$name]);
          } else {
            return sanitize_text_field($_SESSION[$name]);
          }
        }
        break;
      case 'file':
        if (!empty($_FILES['csv_import_file_maps']) || !empty($_FILES['csv_import_file_markers'])) {
          $files = !empty($_FILES['csv_import_file_maps']) ? $_FILES['csv_import_file_maps'] : $_FILES['csv_import_file_markers'];
          $fileInfo = wp_check_filetype(basename($files['name']));
          if (!empty($fileInfo['ext'])) {
            return $files;
          }
        }
        break;
      case 'server':
        if (isset($_SERVER[$name])) {
          if (is_array($_SERVER[$name])) {
            return self::sanitize_array($_SERVER[$name]);
          } else {
            return sanitize_text_field($_SERVER[$name]);
          }
        }
        break;
      case 'cookie':
        if (isset($_COOKIE[$name])) {
          $value = sanitize_text_field($_COOKIE[$name]);
          if (strpos($value, '_JSON:') === 0) {
            $value = explode('_JSON:', $value);
            $value = utilsPps::jsonDecode(array_pop($value));
          }
          return sanitize_text_field($value);
        }
        break;
    }
    return $default;
  }
  public static function isEmpty($name, $from = 'all')
  {
    $val = self::getVar($name, $from);
    return empty($val);
  }
  public static function setVar($name, $val, $in = 'input')
  {
    $in = strtolower($in);
    if (is_array($val)) {
      $val = self::sanitize_array($val);
    } else {
      $val = sanitize_text_field($val);
    }
    switch ($in) {
      case 'get':
        $_GET[$name] = $val;
        break;
      case 'post':
        $_POST[$name] = $val;
        break;
      case 'session':
        $_SESSION[$name] = $val;
        break;
    }
  }
  public static function clearVar($name, $in = 'input')
  {
    $in = strtolower($in);
    switch ($in) {
      case 'get':
        if (isset($_GET[$name])) {
          unset($_GET[$name]);
        }
        break;
      case 'post':
        if (isset($_POST[$name])) {
          unset($_POST[$name]);
        }
        break;
      case 'session':
        if (isset($_SESSION[$name])) {
          unset($_SESSION[$name]);
        }
        break;
    }
  }
  public static function get($what)
  {
    $what = strtolower($what);
    switch ($what) {
      case 'get':
        if (is_array($_GET)) {
          return self::sanitize_array($_GET);
        } else {
          return sanitize_text_field($_GET);
        }
        break;
      case 'post':
        if (is_array($_POST)) {
          return self::sanitize_array($_POST);
        } else {
          return sanitize_text_field($_POST);
        }
        break;
      case 'session':
        if (is_array($_SESSION)) {
          return self::sanitize_array($_SESSION);
        } else {
          return sanitize_text_field($_SESSION);
        }
        break;
      case 'files':
        if (!empty($_FILES['kml_file']) && !empty($_FILES['kml_file']['name'])) {
          $fileInfo = wp_check_filetype(basename($_FILES['kml_file']['name']));
          if (!empty($fileInfo['ext']) && !empty($files['kml_file'])) {
            $files = $_FILES['kml_file'];
          }
          return $files;
        }
        break;
    }
    return null;
  }
  public static function getAdminPage()
  {
    $pagePath = self::getVar('page');
    if (!empty($pagePath) && strpos($pagePath, '/') !== false) {
      $pagePath = explode('/', $pagePath);
      return str_replace('.php', '', $pagePath[count($pagePath) - 1]);
    }
    return false;
  }
  public static function getRequestUri()
  {
    return reqPps::getVar('REQUEST_URI', 'server');
  }
  public static function getMode()
  {
    $mod = '';
    if (!($mod = self::getVar('mod'))) {
      //Frontend usage
      $mod = self::getVar('page');
    } //Admin usage
    return $mod;
  }
}

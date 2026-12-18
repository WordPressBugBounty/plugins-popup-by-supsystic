<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic's licence for the PRO plugins that still look for Classic (CES 2.3.0+, Classic's code is gone).
 *
 * Classic PopUp PRO 1.x sends its licence with the update check only through framePps::_()->getModule('license'), and
 * CES PRO 2.x reads the Classic licence the same way: without this, a site that still runs one of them would never be
 * offered the PRO update (user, 2026-12-03: PRO always keeps its licence and update). This stand-in answers that one
 * question, read-only, from Classic's own options (pps_opts_data, the "save name/value" option, expiry options).
 * Contact Form by Supsystic (classic, up to 1.13.3) builds its "Select your Form in any PopUp" link with
 * framePps::_()->getModule('options')->getTabUrl('popup') whenever framePps exists: "options" answers that with the CES
 * popups list (null crashed its form editor). Every other module is "not there" (null), as with Classic switched off.
 * Loaded only when Classic's code is not shipped.
 */
if (!class_exists('framePps')) {
  final class framePps
  {
    private static $instance;
    private $license;
    private $options;

    public static function _()
    {
      if (!self::$instance) {
        self::$instance = new self();
      }
      return self::$instance;
    }

    public function getModule($code)
    {
      if ($code === 'options') {
        if (!$this->options) {
          $this->options = new ClassicOptionsCompatModulePpsgen();
        }
        return $this->options;
      }
      if ($code !== 'license') {
        return null;
      }
      if (!$this->license) {
        $this->license = new ClassicLicenseCompatModulePpsgen();
      }
      return $this->license;
    }

    public function licenseDeactivated()
    {
      return false;
    }
  }
}

if (!class_exists('modInstallerPps')) {
  /** Classic PopUp PRO 1.x calls this on activation when it sees framePps: nothing to install without Classic */
  final class modInstallerPps
  {
    public static function check(...$args)
    {
      return true;
    }
  }
}

if (!class_exists('ClassicOptionsCompatModulePpsgen')) {
  /** Classic's admin links for other Supsystic plugins: every Classic page is now a CES page (popups for "popup") */
  final class ClassicOptionsCompatModulePpsgen
  {
    public function getTabUrl($tab = '', $params = [])
    {
      $args = ['page' => 'ppsgen'];
      if ($tab === 'popup' || $tab === '') {
        $args['tab'] = 'popup_list';
      }
      return add_query_arg($args, admin_url('admin.php'));
    }

    public function getCode()
    {
      return 'options';
    }

    /** anything else Classic's options module had: not there, as with Classic switched off (never a fatal error) */
    public function __call($name, $args)
    {
      return null;
    }
  }
}

if (!class_exists('ClassicLicenseCompatModulePpsgen')) {
  final class ClassicLicenseCompatModulePpsgen
  {
    private $model;

    public function getModel()
    {
      if (!$this->model) {
        $this->model = new ClassicLicenseCompatModelPpsgen();
      }
      return $this->model;
    }

    public function getCode()
    {
      return 'license';
    }
  }
}

if (!class_exists('ClassicLicenseCompatModelPpsgen')) {
  /** Read-only copy of Classic PRO's licence model (legacy/license/models/license.php): never changes anything */
  final class ClassicLicenseCompatModelPpsgen
  {
    const EXPIRED_ON_OPTION = 'pps_pro_license_expired_on';

    private function option(string $key)
    {
      $values = get_option('pps_opts_data');
      return is_array($values) && isset($values[$key]['value']) ? $values[$key]['value'] : false;
    }

    public function getEmail()
    {
      return (string) base64_decode((string) $this->option('license_email'));
    }

    public function getLicenseKey()
    {
      return (string) base64_decode((string) $this->option('license_key'));
    }

    public function getCredentials()
    {
      return ['email' => $this->getEmail(), 'key' => $this->getLicenseKey()];
    }

    public function isExpired()
    {
      return (int) get_option('_last_expire_pps') == 1;
    }

    public function getExpiredOn()
    {
      $date = (string) get_option(self::EXPIRED_ON_OPTION, '');
      return strtotime($date) ? $date : '';
    }

    public function getGraceDays()
    {
      return defined('PPSGEN_PRO_LICENSE_GRACE_DAYS') ? (int) PPSGEN_PRO_LICENSE_GRACE_DAYS : 14;
    }

    private function hasActiveOption(): bool
    {
      $name = (string) $this->option('license_save_name');
      if ($name === '') {
        return false;
      }
      $option = get_option($name . 'pps');
      // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Classic compared loosely
      return $option && $option == $this->option('license_save_val');
    }

    private function graceEnd(string $expiredOn): int
    {
      return (int) strtotime($expiredOn) + $this->getGraceDays() * DAY_IN_SECONDS;
    }

    public function isActive()
    {
      if (!$this->hasActiveOption()) {
        return false;
      }
      $expiredOn = $this->getExpiredOn();
      return $expiredOn === '' || strtotime(gmdate('Y-m-d')) <= $this->graceEnd($expiredOn);
    }

    /** none | active | grace | expired (the same states as Classic and CES PRO) */
    public function getLicenseInfo()
    {
      $info = ['state' => 'none', 'date_end' => '', 'grace_end' => '', 'grace_days_left' => 0];
      $expiredOn = $this->getExpiredOn();
      if ($this->hasActiveOption()) {
        if ($expiredOn === '') {
          $info['state'] = 'active';
          return $info;
        }
        $today = strtotime(gmdate('Y-m-d'));
        $end = $this->graceEnd($expiredOn);
        $info['date_end'] = $expiredOn;
        $info['grace_end'] = gmdate('Y-m-d', $end);
        if ($today <= $end) {
          $info['state'] = 'grace';
          $info['grace_days_left'] = (int) round(($end - $today) / DAY_IN_SECONDS);
        } else {
          $info['state'] = 'expired';
        }
        return $info;
      }
      if ($expiredOn !== '' || $this->option('license_save_name')) {
        $info['state'] = 'expired';
        $info['date_end'] = $expiredOn;
      }
      return $info;
    }
  }
}

<?php
/**
 * CES AI (2.4.0): one tool layer for the whole plugin, used by three entries — the admin assistant (WP 7.0+ AI
 * Client), the plugin's own MCP server (OAuth, off by default) and, on WP 6.9+, the WordPress Abilities API (ces/*).
 * Every call goes through CesAiPpsgen::execute(): rights, AI permissions, PRO, confirmations, limits, secrets, the
 * personal-data mask and the Activity log are checked there, once, whatever the entry.
 */
if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/guard.php';
require_once __DIR__ . '/log.php';
require_once __DIR__ . '/ces.php';
require_once __DIR__ . '/registry.php';
require_once __DIR__ . '/oauth.php';
require_once __DIR__ . '/mcp.php';
require_once __DIR__ . '/design.php';
require_once __DIR__ . '/models.php';
require_once __DIR__ . '/assistant.php';
if (is_admin()) {
  require_once __DIR__ . '/admin.php';
  require_once __DIR__ . '/tab.php';
}

CesAiPpsgen::boot();

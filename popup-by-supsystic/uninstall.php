<?php

/**
 * Deleting the plugin. Popups, forms, contacts and statistics stay in the database, so installing CES again brings them
 * back: nothing is removed here.
 *
 * The file itself is needed. Classic Popup (1.x, and CES before 2.3.0) registered utilsPps::deletePlugin() for this
 * moment, WordPress keeps that for ever, and the class is gone since 2.3.0: "Delete" ended with a fatal error. With this
 * file WordPress does not call the old one and forgets it.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
  exit();
}

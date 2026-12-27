<?php
/**
 * Uninstall Royal Publisher: remove the API key, settings and log.
 * Drafts and uploaded images created through the API are kept.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'rpub_settings' );
delete_option( 'rpub_log' );

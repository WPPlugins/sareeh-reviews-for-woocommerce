<?php
/**
 * Removes the plugin's settings. Order notes and the "sent" marks on orders stay with the orders.
 *
 * @package Sareeh_Reviews
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sareeh_reviews_settings' );
delete_option( 'sareeh_reviews_store' );
delete_transient( 'sareeh_reviews_notice' );

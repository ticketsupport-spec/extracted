<?php
if (!defined('ABSPATH')) exit;

function mmgr_set_database_timezone() {
    global $wpdb;

    $timezone = wp_timezone();
    $offset = $timezone->getOffset(new DateTimeImmutable('now', $timezone));
    $absolute_offset = abs($offset);
    $mysql_offset = sprintf(
        '%s%02d:%02d',
        $offset < 0 ? '-' : '+',
        intdiv($absolute_offset, 3600),
        intdiv($absolute_offset % 3600, 60)
    );

    if ($wpdb->query($wpdb->prepare('SET SESSION time_zone = %s', $mysql_offset)) === false) {
        error_log('Membership Manager could not set the database session timezone: ' . ($wpdb->last_error ?? 'unknown database error'));
        return false;
    }

    return true;
}

add_action('init', 'mmgr_set_database_timezone', 0);

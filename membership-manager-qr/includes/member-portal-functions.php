<?php
if (!defined('ABSPATH')) exit;

// How long a member session lives (in seconds).
// Using a very long value means sessions persist until the member explicitly
// signs out, matching the "stay logged in on trusted devices" requirement.
if (!defined('MMGR_SESSION_LIFETIME')) {
    define('MMGR_SESSION_LIFETIME', 10 * 365 * 24 * 60 * 60); // 10 years
}

/**
 * Create database tables for member portal
 */
function mmgr_create_portal_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    
    // Add columns to memberships table
    $memberships_tbl = $wpdb->prefix . 'memberships';
    
    // Check if password_hash column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'password_hash'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL");
    }
    
    // Check if profile_photo_url column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'profile_photo_url'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN profile_photo_url VARCHAR(500) DEFAULT NULL");
    }

    // Check if community_alias column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'community_alias'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN community_alias VARCHAR(100) DEFAULT NULL");
    }

    // Check if community_photo_url column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'community_photo_url'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN community_photo_url VARCHAR(500) DEFAULT NULL");
    }

    // Check if community_bio column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'community_bio'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN community_bio TEXT DEFAULT NULL");
    }

    // Check if active column exists
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = 'active'");
    if(empty($row)) {
        $wpdb->query("ALTER TABLE $memberships_tbl ADD COLUMN active TINYINT(1) DEFAULT 1");
    }

    // Add moderator_id to forum topics table
    $forum_topics_tbl = $wpdb->prefix . 'membership_forum_topics';
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($forum_topics_tbl) . "' AND column_name = 'moderator_id'");
    if (empty($row)) {
        $wpdb->query("ALTER TABLE `$forum_topics_tbl` ADD COLUMN `moderator_id` INT NULL DEFAULT NULL");
    }

    // Add edited_at to forum posts table
    $forum_posts_tbl = $wpdb->prefix . 'membership_forum_posts';
    $row = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($forum_posts_tbl) . "' AND column_name = 'edited_at'");
    if (empty($row)) {
        $wpdb->query("ALTER TABLE `$forum_posts_tbl` ADD COLUMN `edited_at` DATETIME NULL DEFAULT NULL");
    }

    // Track whether any administrator has viewed a forum post.
    $row = $wpdb->get_results("SHOW COLUMNS FROM `$forum_posts_tbl` LIKE 'admin_read_at'");
    if (empty($row)) {
        $wpdb->query("ALTER TABLE `$forum_posts_tbl` ADD COLUMN `admin_read_at` DATETIME NULL DEFAULT NULL, ADD INDEX idx_admin_read (admin_read_at)");
    }

    // Add forum suspension/ban columns to memberships
    $memberships_tbl = $wpdb->prefix . 'memberships';
    $forum_cols = array(
        'forum_suspended'        => "ADD COLUMN `forum_suspended` TINYINT(1) DEFAULT 0",
        'forum_suspended_until'  => "ADD COLUMN `forum_suspended_until` DATETIME NULL DEFAULT NULL",
        'forum_suspended_reason' => "ADD COLUMN `forum_suspended_reason` TEXT NULL DEFAULT NULL",
        'forum_banned'           => "ADD COLUMN `forum_banned` TINYINT(1) DEFAULT 0",
        'forum_banned_reason'    => "ADD COLUMN `forum_banned_reason` TEXT NULL DEFAULT NULL",
    );
    foreach ($forum_cols as $col => $alter) {
        $exists = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($memberships_tbl) . "' AND column_name = '" . esc_sql($col) . "'");
        if (empty($exists)) {
            $wpdb->query("ALTER TABLE `$memberships_tbl` $alter");
        }
    }

    // Forum topic moderators table (multiple moderators per topic)
    $topic_mods_tbl = $wpdb->prefix . 'membership_forum_topic_mods';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$topic_mods_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        topic_id INT NOT NULL,
        member_id INT NOT NULL,
        added_at DATETIME NOT NULL,
        UNIQUE KEY unique_mod (topic_id, member_id),
        INDEX idx_topic_id (topic_id),
        INDEX idx_member_id (member_id)
    ) $charset_collate");

    // Forum post edit history table (previous versions, visible to moderators only)
    $post_history_tbl = $wpdb->prefix . 'membership_forum_post_history';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$post_history_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        old_message TEXT NOT NULL,
        saved_at DATETIME NOT NULL,
        INDEX idx_post_id (post_id)
    ) $charset_collate");

    // Migration: add 'hidden' column to forum posts table if missing
    $forum_posts_tbl = $wpdb->prefix . 'membership_forum_posts';
    $hidden_col = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($forum_posts_tbl) . "' AND column_name = 'hidden'");
    if (empty($hidden_col)) {
        $wpdb->query("ALTER TABLE `$forum_posts_tbl` ADD COLUMN `hidden` TINYINT(1) NOT NULL DEFAULT 0");
    }

    // Forum post comments table
    $post_comments_tbl = $wpdb->prefix . 'membership_forum_post_comments';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$post_comments_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        member_id INT NOT NULL,
        comment TEXT NOT NULL,
        posted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_post_id (post_id),
        INDEX idx_member_id (member_id),
        INDEX idx_posted_at (posted_at)
    ) $charset_collate");

    // Member likes table
    $likes_tbl = $wpdb->prefix . 'membership_likes';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$likes_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        liked_member_id INT NOT NULL,
        liked_at DATETIME NOT NULL,
        UNIQUE KEY unique_like (member_id, liked_member_id),
        INDEX idx_member_id (member_id),
        INDEX idx_liked_member_id (liked_member_id)
    ) $charset_collate");

    // Forum post likes table
    $post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$post_likes_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        post_id INT NOT NULL,
        liked_at DATETIME NOT NULL,
        UNIQUE KEY unique_post_like (member_id, post_id),
        INDEX idx_member_id (member_id),
        INDEX idx_post_id (post_id)
    ) $charset_collate");

    // Forum comment likes table
    $comment_likes_tbl = $wpdb->prefix . 'membership_forum_comment_likes';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$comment_likes_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        comment_id INT NOT NULL,
        liked_at DATETIME NOT NULL,
        UNIQUE KEY unique_comment_like (member_id, comment_id),
        INDEX idx_member_id (member_id),
        INDEX idx_comment_id (comment_id)
    ) $charset_collate");

    // Private member notes table (notes a viewer leaves on another member's profile, only visible to them)
    // Move any legacy admin notes before creating the private profile notes schema.
    mmgr_ensure_member_notes_table();
    $member_notes_tbl = $wpdb->prefix . 'membership_member_notes';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$member_notes_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        viewer_member_id INT NOT NULL,
        profile_member_id INT NOT NULL,
        note TEXT NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY unique_note (viewer_member_id, profile_member_id),
        INDEX idx_viewer_member_id (viewer_member_id)
    ) $charset_collate");

    // Member bio photos table (up to 50 photos per member)
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$bio_photos_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        photo_url VARCHAR(500) NOT NULL,
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_member_id (member_id),
        INDEX idx_sort (member_id, sort_order)
    ) $charset_collate");

    // Bio photo likes table (members liking individual bio photos)
    $bio_photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$bio_photo_likes_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        photo_id INT NOT NULL,
        liked_at DATETIME NOT NULL,
        UNIQUE KEY unique_photo_like (member_id, photo_id),
        INDEX idx_member_id (member_id),
        INDEX idx_photo_id (photo_id)
    ) $charset_collate");

    // Forum post photos table (up to 10 photos per post)
    $forum_post_photos_tbl = $wpdb->prefix . 'membership_forum_post_photos';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$forum_post_photos_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        photo_url VARCHAR(500) NOT NULL,
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_post_id (post_id),
        INDEX idx_sort (post_id, sort_order)
    ) $charset_collate");

    // Card requests table
    $card_requests_tbl = $wpdb->prefix . 'mmgr_card_requests';
    $sql_card = "CREATE TABLE IF NOT EXISTS $card_requests_tbl (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        request_date DATETIME NOT NULL,
        status VARCHAR(20) DEFAULT 'pending',
        completed_date DATETIME DEFAULT NULL,
        notes TEXT,
        INDEX idx_member_id (member_id),
        INDEX idx_status (status)
    ) $charset_collate;";
    
    // Forum posts table
    $forum_tbl = $wpdb->prefix . 'mmgr_forum_posts';
    $sql_forum = "CREATE TABLE IF NOT EXISTS $forum_tbl (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        message TEXT NOT NULL,
        posted_at DATETIME NOT NULL,
        edited_at DATETIME DEFAULT NULL,
        INDEX idx_member_id (member_id),
        INDEX idx_posted_at (posted_at)
    ) $charset_collate;";
    
    // Member sessions table
    $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
    $sql_sessions = "CREATE TABLE IF NOT EXISTS $sessions_tbl (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        session_token VARCHAR(64) NOT NULL,
        login_email VARCHAR(255) DEFAULT NULL,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        ip_address VARCHAR(45),
        user_agent VARCHAR(255),
        INDEX idx_member_id (member_id),
        INDEX idx_session_token (session_token),
        INDEX idx_expires_at (expires_at)
    ) $charset_collate;";
    
    // Forum post reports table
    $forum_post_reports_tbl = $wpdb->prefix . 'membership_forum_post_reports';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$forum_post_reports_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        reported_by INT NOT NULL,
        reason TEXT NOT NULL,
        reported_at DATETIME NOT NULL,
        status VARCHAR(20) DEFAULT 'pending',
        INDEX idx_post_id (post_id),
        INDEX idx_reported_by (reported_by),
        INDEX idx_status (status)
    ) $charset_collate");

    // Login audit log table
    $login_logs_tbl = $wpdb->prefix . 'mmgr_login_logs';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$login_logs_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        login_email VARCHAR(255) NOT NULL,
        member_id INT DEFAULT NULL,
        member_email VARCHAR(255) DEFAULT NULL,
        email_match TINYINT(1) DEFAULT NULL,
        success TINYINT(1) NOT NULL DEFAULT 0,
        failure_reason VARCHAR(100) DEFAULT NULL,
        ip_address VARCHAR(45) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        logged_at DATETIME NOT NULL,
        INDEX idx_login_email (login_email),
        INDEX idx_member_id (member_id),
        INDEX idx_logged_at (logged_at),
        INDEX idx_success (success)
    ) $charset_collate");

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_card);
    dbDelta($sql_forum);
    dbDelta($sql_sessions);

    // Migration: add login_email column to existing sessions table if missing
    $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
    if ($wpdb->get_var("SHOW TABLES LIKE '$sessions_tbl'") === $sessions_tbl) {
        $col = $wpdb->get_results("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($sessions_tbl) . "' AND column_name = 'login_email'");
        if (empty($col)) {
            $wpdb->query("ALTER TABLE `$sessions_tbl` ADD COLUMN `login_email` VARCHAR(255) DEFAULT NULL");
        }
    }

    // Friends table
    $friends_tbl = $wpdb->prefix . 'membership_friends';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$friends_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requester_id INT NOT NULL,
        requestee_id INT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY unique_friendship (requester_id, requestee_id),
        INDEX idx_requester_id (requester_id),
        INDEX idx_requestee_id (requestee_id),
        INDEX idx_status (status)
    ) $charset_collate");

    // Event RSVPs table ("Mark as Going")
    $event_rsvps_tbl = $wpdb->prefix . 'membership_event_rsvps';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$event_rsvps_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        member_id INT NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY unique_rsvp (event_id, member_id),
        INDEX idx_event_id (event_id),
        INDEX idx_member_id (member_id)
    ) ENGINE=InnoDB $charset_collate");

    // Paid event tickets are separate from membership payments and event RSVPs.
    $event_tickets_tbl = $wpdb->prefix . 'membership_member_event_tickets';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$event_tickets_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        event_id INT NOT NULL,
        created_at DATETIME NOT NULL,
        created_by INT NOT NULL,
        vip_grant TINYINT(1) NOT NULL DEFAULT 0,
        reserved_amount DECIMAL(10,2) NULL DEFAULT NULL,
        UNIQUE KEY unique_member_event (member_id, event_id),
        INDEX idx_event_id (event_id)
    ) ENGINE=InnoDB $charset_collate");

    foreach (array($memberships_tbl => 'vip', $event_tickets_tbl => 'vip_grant') as $table => $column) {
        if (!$wpdb->get_var("SHOW COLUMNS FROM `$table` LIKE '$column'")) {
            $wpdb->query("ALTER TABLE `$table` ADD COLUMN `$column` TINYINT(1) NOT NULL DEFAULT 0");
        }
    }
    if (!$wpdb->get_var("SHOW COLUMNS FROM `$event_tickets_tbl` LIKE 'reserved_amount'")) {
        $wpdb->query("ALTER TABLE `$event_tickets_tbl` ADD COLUMN `reserved_amount` DECIMAL(10,2) NULL DEFAULT NULL");
    }

    // Ticket sale columns for upcoming events
    $events_tbl = $wpdb->prefix . 'membership_events';
    if ($wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($events_tbl) . "'") === $events_tbl) {
        $ticket_cols = array(
            'tickets_enabled'        => "ADD COLUMN `tickets_enabled` TINYINT(1) NOT NULL DEFAULT 0",
            'ticket_limit'           => "ADD COLUMN `ticket_limit` INT UNSIGNED NOT NULL DEFAULT 0",
            'ticket_limit_single_men' => "ADD COLUMN `ticket_limit_single_men` INT UNSIGNED NOT NULL DEFAULT 0",
            'ticket_limit_single_ladies' => "ADD COLUMN `ticket_limit_single_ladies` INT UNSIGNED NOT NULL DEFAULT 0",
            'ticket_limit_couples'   => "ADD COLUMN `ticket_limit_couples` INT UNSIGNED NOT NULL DEFAULT 0",
            'ticket_prices'          => "ADD COLUMN `ticket_prices` TEXT NULL DEFAULT NULL",
            'ticket_price_increase_at' => "ADD COLUMN `ticket_price_increase_at` DATETIME NULL DEFAULT NULL",
            'ticket_price_increase'  => "ADD COLUMN `ticket_price_increase` DECIMAL(10,2) NOT NULL DEFAULT 0",
            'ticket_pay_cash'        => "ADD COLUMN `ticket_pay_cash` TINYINT(1) NOT NULL DEFAULT 0",
            'ticket_pay_etransfer'   => "ADD COLUMN `ticket_pay_etransfer` TINYINT(1) NOT NULL DEFAULT 0",
            'ticket_etransfer_email' => "ADD COLUMN `ticket_etransfer_email` VARCHAR(255) NULL DEFAULT NULL",
            'ticket_instructions'    => "ADD COLUMN `ticket_instructions` TEXT NULL DEFAULT NULL",
            'ticket_paid_holder_note' => "ADD COLUMN `ticket_paid_holder_note` TEXT NULL DEFAULT NULL",
            'ticket_reserved_holder_note' => "ADD COLUMN `ticket_reserved_holder_note` TEXT NULL DEFAULT NULL",
        );
        $existing_cols = (array) $wpdb->get_col("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND table_name = '" . esc_sql($events_tbl) . "' AND column_name LIKE 'ticket%'");
        foreach ($ticket_cols as $col => $alter) {
            if (!in_array($col, $existing_cols, true)) {
                $wpdb->query("ALTER TABLE `$events_tbl` $alter");
            }
        }
    }

    // Custom BIO fields definition table
    $bio_fields_tbl = $wpdb->prefix . 'membership_bio_fields';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$bio_fields_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        field_name VARCHAR(100) NOT NULL,
        field_type VARCHAR(20) NOT NULL DEFAULT 'text',
        placeholder VARCHAR(255) DEFAULT NULL,
        sort_order INT DEFAULT 0,
        active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_active (active),
        INDEX idx_sort (sort_order)
    ) $charset_collate");

    // Custom BIO field values table (member-entered data)
    $bio_field_values_tbl = $wpdb->prefix . 'membership_bio_field_values';
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$bio_field_values_tbl` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        field_id INT NOT NULL,
        field_value TEXT DEFAULT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_member_field (member_id, field_id),
        INDEX idx_member_id (member_id),
        INDEX idx_field_id (field_id)
    ) $charset_collate");
}

// Run on plugin activation
add_action('init', 'mmgr_create_portal_tables');

/**
 * Add existing paid ticket holders to Going once when upgrading.
 */
function mmgr_backfill_paid_ticket_rsvps() {
    if (get_option('mmgr_paid_ticket_rsvps_backfilled')) {
        return;
    }
    global $wpdb;
    $rsvps_table = $wpdb->prefix . 'membership_event_rsvps';
    $result = $wpdb->query($wpdb->prepare(
        "INSERT INTO $rsvps_table (event_id, member_id, created_at)
         SELECT t.event_id, t.member_id, t.created_at
         FROM {$wpdb->prefix}membership_member_event_tickets t
         INNER JOIN {$wpdb->prefix}membership_events e ON e.id = t.event_id
         LEFT JOIN $rsvps_table r ON r.event_id = t.event_id AND r.member_id = t.member_id
         WHERE e.active = 1 AND e.event_date >= %s AND r.id IS NULL
         ON DUPLICATE KEY UPDATE created_at = $rsvps_table.created_at",
        substr(current_time('mysql'), 0, 10)
    ));
    if ($result !== false) {
        update_option('mmgr_paid_ticket_rsvps_backfilled', 1);
    }
}
add_action('init', 'mmgr_backfill_paid_ticket_rsvps', 11);

/**
 * Keep events visible for 24 hours after their start, using the site-local time.
 * Events without a start time are treated as starting at the end of their date.
 */
function mmgr_event_visibility_sql($alias = '') {
    global $wpdb;
    $prefix = $alias ? $alias . '.' : '';
    return $wpdb->prepare(
        "TIMESTAMP({$prefix}event_date, COALESCE({$prefix}start_time, '23:59:59')) > DATE_SUB(%s, INTERVAL 1 DAY)",
        current_time('mysql')
    );
}

/**
 * Check event payment independently of membership payment or ticket sales.
 */
function mmgr_member_has_paid_event_ticket($member_id, $event_id) {
    if ($member_id <= 0 || $event_id <= 0) {
        return false;
    }
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_member_event_tickets
         WHERE member_id = %d AND event_id = %d AND reserved_amount IS NULL",
        $member_id, $event_id
    ));
}

function mmgr_member_has_event_ticket($member_id, $event_id) {
    if ($member_id <= 0 || $event_id <= 0) {
        return false;
    }
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_member_event_tickets WHERE member_id = %d AND event_id = %d",
        $member_id, $event_id
    ));
}

/**
 * Paid ticket sales by event, counting each couple as two admissions.
 */
function mmgr_get_ticket_availability_notice() {
    $default = 'Availability is not reserved until staff confirms your ticket. Please check with staff before sending payment.';
    $notice = trim((string) get_option('mmgr_ticket_availability_notice', ''));
    return $notice !== '' ? $notice : $default;
}

function mmgr_get_ticket_price_notice() {
    $default = 'The price shown is current and is not reserved until staff confirms your ticket.';
    $notice = trim((string) get_option('mmgr_ticket_price_notice', ''));
    return $notice !== '' ? $notice : $default;
}

function mmgr_default_reserved_ticket_note() {
    return 'A ticket has been reserved for you, payment due at the door in cash, please note that if you fail to show up and pay for the ticket you will still owe for this ticket as a spot has been reserved for you';
}

function mmgr_ticket_member_category($member) {
    $level = strtolower(trim($member['level'] ?? ''));
    $sex = strtolower(trim($member['sex'] ?? ''));
    if (strpos($level, 'couple') !== false) {
        return 'couples';
    }
    if ($sex === 'male' || ($sex === '' && in_array($level, array('male', 'single male'), true))) {
        return 'single_men';
    }
    if (in_array($sex, array('female', 'tg / cd', 'tg/cd', 'tg / nb', 'tg/nb'), true) ||
        ($sex === '' && in_array($level, array('female', 'single female'), true))) {
        return 'single_ladies';
    }
    return 'other';
}

function mmgr_get_event_ticket_sales_summaries() {
    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT t.event_id, m.level, m.sex, COUNT(*) AS ticket_count
         FROM {$wpdb->prefix}membership_member_event_tickets t
         LEFT JOIN {$wpdb->prefix}memberships m ON m.id = t.member_id
         GROUP BY t.event_id, m.level, m.sex",
        ARRAY_A
    );
    $summaries = array();
    foreach ($rows as $row) {
        $event_id = (int) $row['event_id'];
        if (!isset($summaries[$event_id])) {
            $summaries[$event_id] = array('total' => 0, 'single_men' => 0, 'single_ladies' => 0, 'couples' => 0, 'other' => 0);
        }
        $category = mmgr_ticket_member_category($row);
        $count = (int) $row['ticket_count'];
        $summaries[$event_id][$category] += $count;
        $summaries[$event_id]['total'] += ($category === 'couples' ? 2 : 1) * $count;
    }
    return $summaries;
}

/**
 * Ticket rows, not RSVPs, consume places. Couples use two admissions.
 */
function mmgr_event_ticket_capacity_reason($event, $member = null, $for_update = false) {
    if (!empty($member['vip'])) {
        return '';
    }
    global $wpdb;
    $category = $member ? mmgr_ticket_member_category($member) : 'other';
    $category_limit = (int) ($event['ticket_limit_' . $category] ?? 0);
    if ($category !== 'other' && $category_limit > 0) {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.level, m.sex FROM {$wpdb->prefix}membership_member_event_tickets t
             LEFT JOIN {$wpdb->prefix}memberships m ON m.id = t.member_id
             WHERE t.event_id = %d" . ($for_update ? ' FOR UPDATE' : ''),
            (int) $event['id']
        ), ARRAY_A);
        if ($rows === null || !empty($wpdb->last_error)) {
            throw new RuntimeException('Unable to load event ticket availability. Please try again.');
        }
        $used = 0;
        foreach ($rows as $row) {
            if (mmgr_ticket_member_category($row) === $category) {
                $used++;
            }
        }
        if ($used >= $category_limit) {
            return $category;
        }
    }
    $limit = (int) ($event['ticket_limit'] ?? 0);
    if ($limit === 0) {
        return '';
    }
    $used = $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(CASE WHEN LOWER(TRIM(m.level)) LIKE '%%couple%%' THEN 2 ELSE 1 END), 0)
         FROM {$wpdb->prefix}membership_member_event_tickets t
         LEFT JOIN {$wpdb->prefix}memberships m ON m.id = t.member_id
         WHERE t.event_id = %d" . ($for_update ? ' FOR UPDATE' : ''),
        (int) $event['id']
    ));
    if ($used === null) {
        throw new RuntimeException('Unable to load event ticket availability. Please try again.');
    }
    $required = $member && strpos(strtolower(trim($member['level'] ?? '')), 'couple') !== false ? 2 : 1;
    return (int) $used + $required <= $limit ? '' : 'total';
}

function mmgr_event_has_ticket_capacity($event, $member = null, $for_update = false) {
    return mmgr_event_ticket_capacity_reason($event, $member, $for_update) === '';
}

function mmgr_event_ticket_sold_out_message($reason) {
    $messages = array(
        'single_men' => 'Max single men tickets sold at this time.',
        'single_ladies' => 'Max single ladies tickets sold at this time.',
        'couples' => 'Max couples tickets sold at this time.',
        'total' => 'SOLD OUT — There are not enough places available for your ticket.',
    );
    return $messages[$reason];
}

/**
 * Today's active events and whether a member has a paid ticket for each.
 */
function mmgr_get_member_today_event_ticket_statuses($member_id) {
    if ($member_id <= 0) {
        return array();
    }
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        "SELECT e.id, e.event_name, t.id AS paid_ticket_id, t.reserved_amount
         FROM {$wpdb->prefix}membership_events e
         LEFT JOIN {$wpdb->prefix}membership_member_event_tickets t
           ON t.event_id = e.id AND t.member_id = %d
         WHERE e.active = 1 AND e.event_date = %s
         ORDER BY e.start_time ASC, e.id ASC",
        $member_id, substr(current_time('mysql'), 0, 10)
    ), ARRAY_A);
}

/**
 * Upcoming events that an administrator can mark as paid for a member.
 */
function mmgr_get_member_ticket_options($member_id) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        "SELECT e.id, e.event_name, e.event_date, e.ticket_prices, e.ticket_limit, e.ticket_price_increase_at, e.ticket_price_increase,
                t.id AS paid_ticket_id, t.vip_grant, t.reserved_amount
         FROM {$wpdb->prefix}membership_events e
         LEFT JOIN {$wpdb->prefix}membership_member_event_tickets t
           ON t.event_id = e.id AND t.member_id = %d
         WHERE (e.active = 1 AND e.event_date >= %s
           AND (e.tickets_enabled = 1 OR t.id IS NOT NULL))
           OR (t.member_id = %d AND t.reserved_amount IS NOT NULL)
         ORDER BY e.event_date ASC, e.start_time ASC, e.id ASC",
        $member_id, substr(current_time('mysql'), 0, 10), $member_id
    ), ARRAY_A);
}

/**
 * Save only the editable upcoming tickets; retain past and inactive records.
 */
function mmgr_save_member_paid_tickets($member_id, $event_ids) {
    if (!current_user_can('manage_options') || $member_id <= 0 || !is_array($event_ids)) {
        return false;
    }
    global $wpdb;
    $options = mmgr_get_member_ticket_options($member_id);
    if ($options === null || !empty($wpdb->last_error)) {
        return false;
    }
    $selected = array();
    foreach ($event_ids as $event_id) {
        if (!is_scalar($event_id) || !ctype_digit((string) $event_id) || (int) $event_id <= 0) {
            return false;
        }
        $selected[] = (int) $event_id;
    }
    $selected = array_unique($selected);
    $allowed = array_map('intval', array_column($options, 'id'));
    if (array_diff($selected, $allowed)) {
        return false;
    }
    $table = $wpdb->prefix . 'membership_member_event_tickets';
    foreach ($options as $event) {
        $event_id = (int) $event['id'];
        if (!empty($event['vip_grant'])) {
            continue;
        }
        if (in_array($event_id, $selected, true) && empty($event['paid_ticket_id'])) {
            // The caller's account transaction holds this lock until commit.
            $locked_event = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}membership_events WHERE id = %d FOR UPDATE", $event_id
            ), ARRAY_A);
            $member = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}memberships WHERE id = %d", $member_id
            ), ARRAY_A);
            if (!$locked_event || !$member || !mmgr_event_has_ticket_capacity($locked_event, $member, true)) {
                return false;
            }
            if ($wpdb->insert($table, array(
                'member_id' => $member_id,
                'event_id' => $event_id,
                'created_at' => current_time('mysql'),
                'created_by' => get_current_user_id(),
            ), array('%d', '%d', '%s', '%d')) === false) {
                return false;
            }
        } elseif (!in_array($event_id, $selected, true) && !empty($event['paid_ticket_id'])) {
            if ($wpdb->delete($table, array('member_id' => $member_id, 'event_id' => $event_id), array('%d', '%d')) === false) {
                return false;
            }
        }
        if (in_array($event_id, $selected, true)) {
            $rsvps_table = $wpdb->prefix . 'membership_event_rsvps';
            $existing_rsvp = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $rsvps_table WHERE event_id = %d AND member_id = %d",
                $event_id, $member_id
            ));
            if (!$existing_rsvp && $wpdb->insert($rsvps_table, array(
                'event_id' => $event_id,
                'member_id' => $member_id,
                'created_at' => current_time('mysql'),
            ), array('%d', '%d', '%s')) === false) {
                return false;
            }
        }
    }
    return true;
}

/**
 * Paid tickets belonging only to the supplied authenticated member.
 */
function mmgr_get_member_paid_events($member_id) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        "SELECT e.id, e.event_name, e.event_date, e.start_time, e.ticket_paid_holder_note, e.ticket_reserved_holder_note, t.vip_grant, t.reserved_amount
         FROM {$wpdb->prefix}membership_events e
         INNER JOIN {$wpdb->prefix}membership_member_event_tickets t ON t.event_id = e.id
         WHERE t.member_id = %d AND e.active = 1 AND " . mmgr_event_visibility_sql('e') . "
         ORDER BY e.event_date ASC, e.start_time ASC, e.id ASC",
        $member_id
    ), ARRAY_A);
}

/**
 * Decode an event's per-membership-level ticket prices.
 *
 * @param array $event  Event row (uses the ticket_prices JSON column).
 * @return array        level_name => price (float). Levels without a price are omitted.
 */
function mmgr_get_event_ticket_prices($event) {
    $raw = isset($event['ticket_prices']) ? $event['ticket_prices'] : '';
    $decoded = $raw !== '' && $raw !== null ? json_decode($raw, true) : null;
    $prices = array();
    if (is_array($decoded)) {
        foreach ($decoded as $level => $price) {
            if ($price === '' || $price === null || !is_numeric($price)) {
                continue;
            }
            $prices[(string) $level] = round(max(0, (float) $price), 2);
        }
    }
    return $prices;
}

/**
 * Convert a site-local cutoff to UTC, rejecting nonexistent or repeated DST times.
 */
function mmgr_ticket_cutoff_to_utc($input) {
    if (!is_string($input) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $input)) {
        return false;
    }
    $zone = wp_timezone();
    $local = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input, $zone);
    if (!$local || $local->format('Y-m-d\TH:i') !== $input || (int) $local->format('Y') < 1000) {
        return false;
    }
    $timestamp = $local->getTimestamp();
    $transitions = $zone->getTransitions($timestamp - 86400, $timestamp + 86400);
    if ($transitions !== false) {
        $wall_time = $timestamp + $local->getOffset();
        $previous_offset = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $offset = $transition['offset'];
            if ($offset < $previous_offset && $wall_time >= $transition['ts'] + $offset &&
                $wall_time < $transition['ts'] + $previous_offset) {
                return false;
            }
            $previous_offset = $offset;
        }
    }
    return $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function mmgr_ticket_cutoff_local($utc) {
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(wp_timezone())->format('Y-m-d\TH:i');
}

function mmgr_get_current_event_ticket_prices($event, $now = null) {
    $prices = mmgr_get_event_ticket_prices($event);
    if (!empty($event['ticket_price_increase_at'])) {
        $cutoff = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $event['ticket_price_increase_at'], new DateTimeZone('UTC'));
        if (!$cutoff || $cutoff->format('Y-m-d H:i:s') !== $event['ticket_price_increase_at'] ||
            !isset($event['ticket_price_increase']) || !is_numeric($event['ticket_price_increase']) ||
            (float) $event['ticket_price_increase'] <= 0) {
            throw new RuntimeException('Invalid event ticket price increase configuration.');
        }
        if (($now ?? time()) >= $cutoff->getTimestamp()) {
            foreach ($prices as &$price) {
                $price = round($price + (float) $event['ticket_price_increase'], 2);
            }
            unset($price);
        }
    }
    return $prices;
}

function mmgr_can_upgrade_to_couple($member) {
    return in_array(strtolower(trim($member['level'] ?? '')), array('single', 'male', 'female', 'single male', 'single female'), true);
}

function mmgr_get_couple_upgrade_level() {
    global $wpdb;
    $levels = $wpdb->get_col("SELECT level_name FROM {$wpdb->prefix}membership_levels ORDER BY id");
    foreach ($levels as $level) {
        if (in_array(strtolower(trim($level)), array('couple', 'couples'), true)) {
            return $level;
        }
    }
    return '';
}

/**
 * Whether a member currently holds a paid, non-expired membership.
 */
function mmgr_member_has_paid_membership($member) {
    if (empty($member['paid']) || intval($member['paid']) !== 1) {
        return false;
    }
    if (!empty($member['expire_date']) && $member['expire_date'] < date('Y-m-d')) {
        return false;
    }
    return true;
}

/**
 * Calculate the ticket total for a member for a given event.
 *
 * Members without a paid (current) membership are charged their membership
 * level fee in addition to the event ticket price.
 *
 * @param array $event   Event row.
 * @param array $member  Member row.
 * @return array {
 *     @type bool   $available       Whether a ticket price is set for the member's level.
 *     @type string $level           Member's membership level.
 *     @type float  $ticket_price    Event ticket price for the member's level.
 *     @type bool   $membership_due  Whether the membership fee is added.
 *     @type float  $membership_fee  Membership fee added to the total (0 when not due).
 *     @type float  $total           Ticket price + membership fee.
 * }
 */
function mmgr_calculate_event_ticket_total($event, $member) {
    global $wpdb;

    $level  = isset($member['level']) ? (string) $member['level'] : '';
    $prices = mmgr_get_current_event_ticket_prices($event);
    $available    = array_key_exists($level, $prices);
    $ticket_price = $available ? $prices[$level] : 0.0;

    $membership_due = !mmgr_member_has_paid_membership($member);
    $membership_fee = 0.0;
    if ($membership_due) {
        $level_price = $wpdb->get_var($wpdb->prepare(
            "SELECT price FROM {$wpdb->prefix}membership_levels WHERE level_name = %s",
            $level
        ));
        $membership_fee = $level_price !== null ? round((float) $level_price, 2) : 0.0;
    }

    return array(
        'available'      => $available,
        'level'          => $level,
        'ticket_price'   => $ticket_price,
        'membership_due' => $membership_due,
        'membership_fee' => $membership_fee,
        'total'          => round($ticket_price + $membership_fee, 2),
    );
}

/**
 * URL of the Buy Tickets page for an event.
 */
function mmgr_event_tickets_url($event_id, $member = null) {
    $args = array('tickets' => (int) $event_id);
    if ($member && !empty($member['member_code'])) {
        $args = array('usercod' => (string) $member['member_code']) + $args;
    }
    return home_url('/member-events/?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986));
}

/**
 * Return the display name for an event attendee row.
 *
 * Returns the member's community alias when set, otherwise falls back to an
 * anonymous label based on their membership level and sex.
 *
 * @param array $row  Row with keys: community_alias, level, sex.
 * @return string     Plain (unescaped) display name.
 */
if (!function_exists('mmgr_event_attendee_display_name')) {
    function mmgr_event_attendee_display_name($row) {
        if (!empty($row['community_alias'])) {
            return mmgr_unescape_alias($row['community_alias']);
        }
        if (stripos($row['level'], 'couple') !== false) {
            return 'Anonymous Couple';
        }
        if (strtolower($row['sex']) === 'male') {
            return 'Anonymous Male';
        }
        if (strtolower($row['sex']) === 'female') {
            return 'Anonymous Female';
        }
        return 'Anonymous';
    }
}

/**
 * Log a portal visit to the audit log (once per day per member).
 */
if (!function_exists('mmgr_log_portal_visit')) {
    function mmgr_log_portal_visit($member) {
        global $wpdb;
        $tbl = $wpdb->prefix . 'mmgr_login_logs';

        // Guard: table may not exist on very first request before init runs.
        if ($wpdb->get_var("SHOW TABLES LIKE '$tbl'") !== $tbl) {
            return;
        }

        // Only log once per day per member to avoid flooding the logs.
        $today       = current_time('Y-m-d');
        $day_start   = $today . ' 00:00:00';
        $day_end     = $today . ' 23:59:59';
        $already_logged = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM `$tbl` WHERE member_id = %d AND failure_reason = 'portal_visit' AND logged_at >= %s AND logged_at <= %s LIMIT 1",
            $member['id'],
            $day_start,
            $day_end
        ));

        if ($already_logged) {
            return;
        }

        $wpdb->insert($tbl, array(
            'login_email'    => $member['email'],
            'member_id'      => $member['id'],
            'member_email'   => $member['email'],
            'email_match'    => 1,
            'success'        => 1,
            'failure_reason' => 'portal_visit',
            'ip_address'     => isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : '',
            'user_agent'     => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(substr($_SERVER['HTTP_USER_AGENT'], 0, 255)) : '',
            'logged_at'      => current_time('mysql'),
        ));
    }
}

/**
 * Log a login attempt to the audit log.
 */
if (!function_exists('mmgr_log_login_attempt')) {
    function mmgr_log_login_attempt($login_email, $member_id, $member_email, $success, $failure_reason = null) {
        global $wpdb;
        $tbl = $wpdb->prefix . 'mmgr_login_logs';

        // Guard: table may not exist on very first request before init runs.
        if ($wpdb->get_var("SHOW TABLES LIKE '$tbl'") !== $tbl) {
            return;
        }

        $email_match = null;
        if ($member_email !== null) {
            $email_match = (strtolower(trim($login_email)) === strtolower(trim($member_email))) ? 1 : 0;
        }

        $wpdb->insert($tbl, array(
            'login_email'    => sanitize_email($login_email),
            'member_id'      => $member_id,
            'member_email'   => $member_email,
            'email_match'    => $email_match,
            'success'        => $success ? 1 : 0,
            'failure_reason' => $failure_reason,
            'ip_address'     => isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : '',
            'user_agent'     => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(substr($_SERVER['HTTP_USER_AGENT'], 0, 255)) : '',
            'logged_at'      => current_time('mysql'),
        ));
    }
}

/**
 * Verify member login

 */
if (!function_exists('mmgr_verify_member_login')) {
    function mmgr_verify_member_login($email, $password) {
        global $wpdb;
        $tbl = $wpdb->prefix . 'memberships';
        
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $tbl WHERE email = %s",
            $email
        ), ARRAY_A);
        
        if (!$member) {
            return false;
        }
        
        if (empty($member['password_hash'])) {
            return array('error' => 'no_password', 'member_id' => $member['id']);
        }
        
        if (password_verify($password, $member['password_hash'])) {
            return $member;
        }
        
        return false;
    }
}

/**
 * Create member session

 */
if (!function_exists('mmgr_create_member_session')) {
    function mmgr_create_member_session($member_id, $login_email = '') {
        global $wpdb;
        $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
        
        // Invalidate any existing session in the current browser before creating a new one.
        // This prevents a stale session belonging to a different member from remaining
        // active in the database when a new user logs in on the same device/browser.
        if (!empty($_COOKIE['mmgr_session'])) {
            $old_token = sanitize_text_field($_COOKIE['mmgr_session']);
            $wpdb->delete($sessions_tbl, array('session_token' => $old_token));
        }
        
        // Generate secure token
        $token = bin2hex(random_bytes(32));
        
        // Clean old sessions for this member
        $wpdb->delete($sessions_tbl, array('member_id' => $member_id));
        
        // Create new session, storing the email used to authenticate so we can
        // verify it matches the member profile email on every subsequent request.
        // Sessions are intentionally long-lived so that members on their own
        // trusted devices stay logged in until they explicitly sign out.
        $wpdb->insert($sessions_tbl, array(
            'member_id'    => $member_id,
            'session_token'=> $token,
            'login_email'  => sanitize_email($login_email),
            'created_at'   => current_time('mysql'),
            'expires_at'   => date('Y-m-d H:i:s', time() + MMGR_SESSION_LIFETIME),
            'ip_address'   => isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : '',
            'user_agent'   => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(substr($_SERVER['HTTP_USER_AGENT'], 0, 255)) : '',
        ));
        
        // Set cookie with Secure, HttpOnly, and SameSite=Strict to prevent CSRF and
        // to ensure the cookie is only sent over HTTPS and not accessible via JavaScript.
        if (PHP_VERSION_ID >= 70300) {
            setcookie('mmgr_session', $token, array(
                'expires'  => time() + MMGR_SESSION_LIFETIME,
                'path'     => '/',
                'secure'   => true,
                'httponly' => true,
                'samesite' => 'Strict',
            ));
        } else {
            // PHP < 7.3: use header() directly to set SameSite reliably.
            header('Set-Cookie: mmgr_session=' . rawurlencode($token) . '; Max-Age=' . MMGR_SESSION_LIFETIME . '; Path=/; Secure; HttpOnly; SameSite=Strict', false);
        }
        
        return $token;
    }
}

/**
 * Get current logged-in member

 */
if (!function_exists('mmgr_get_current_member')) {
    function mmgr_get_current_member() {
        if (empty($_COOKIE['mmgr_session'])) {
            return null;
        }
        
        global $wpdb;
        $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
        $members_tbl = $wpdb->prefix . 'memberships';
        
        $token = sanitize_text_field($_COOKIE['mmgr_session']);
        
        $session = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $sessions_tbl WHERE session_token = %s AND expires_at > NOW()",
            $token
        ), ARRAY_A);
        
        if (!$session) {
            return null;
        }
        
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $members_tbl WHERE id = %d",
            $session['member_id']
        ), ARRAY_A);

        if (!$member) {
            return null;
        }

        // Security check: the email used to authenticate must match the email on the
        // member profile.  A mismatch means the session is cross-contaminated (e.g.,
        // a stale cookie from a different account), so we invalidate it immediately.
        if (!empty($session['login_email']) &&
            strtolower(trim($session['login_email'])) !== strtolower(trim($member['email']))) {
            // Destroy the compromised session.
            $wpdb->delete($sessions_tbl, array('session_token' => $token));
            return null;
        }

        // Rolling session renewal: push the expiry forward when the session is
        // getting stale (less than half its lifetime remaining).  This avoids a
        // database write on every page load while still ensuring active users are
        // never unexpectedly logged out.
        $renew_threshold = time() + (MMGR_SESSION_LIFETIME / 2);
        $current_expires = strtotime($session['expires_at']);
        if ($current_expires < $renew_threshold) {
            $new_expires = date('Y-m-d H:i:s', time() + MMGR_SESSION_LIFETIME);
            $wpdb->update(
                $sessions_tbl,
                array('expires_at' => $new_expires),
                array('session_token' => $token)
            );
            if (PHP_VERSION_ID >= 70300) {
                setcookie('mmgr_session', $token, array(
                    'expires'  => time() + MMGR_SESSION_LIFETIME,
                    'path'     => '/',
                    'secure'   => true,
                    'httponly' => true,
                    'samesite' => 'Strict',
                ));
            } else {
                header('Set-Cookie: mmgr_session=' . rawurlencode($token) . '; Max-Age=' . MMGR_SESSION_LIFETIME . '; Path=/; Secure; HttpOnly; SameSite=Strict', false);
            }
        }

        return $member;
    }
}

/**
 * Logout member

 */
if (!function_exists('mmgr_logout_member')) {
    function mmgr_logout_member() {
        if (!empty($_COOKIE['mmgr_session'])) {
            global $wpdb;
            $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
            $token = sanitize_text_field($_COOKIE['mmgr_session']);
            
            $wpdb->delete($sessions_tbl, array('session_token' => $token));
            // Clear the cookie using the same flags (Secure, HttpOnly, SameSite=Strict)
            // that were used when setting it, so browsers properly remove it.
            if (PHP_VERSION_ID >= 70300) {
                setcookie('mmgr_session', '', array(
                    'expires'  => time() - 3600,
                    'path'     => '/',
                    'secure'   => true,
                    'httponly' => true,
                    'samesite' => 'Strict',
                ));
            } else {
                // PHP < 7.3: use header() directly to set SameSite reliably.
                header('Set-Cookie: mmgr_session=deleted; Expires=' . gmdate('D, d M Y H:i:s T', time() - 3600) . '; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=Strict', false);
            }
            // Unset from the current request's superglobal so that subsequent calls
            // to mmgr_get_current_member() within this same PHP execution do not
            // mistakenly read the now-invalidated token.
            unset($_COOKIE['mmgr_session']);
        }
    }
}

/**
 * Check if member is logged in (for use in templates)

 */
if (!function_exists('mmgr_is_member_logged_in')) {
    function mmgr_is_member_logged_in() {
        return mmgr_get_current_member() !== null;
    }
}

/**
 * Enforce the ?usercod= URL parameter for NGINX cache isolation.
 *
 * NGINX may cache pages by URL. Adding a member-specific ?usercod=<member_code>
 * makes every member's portal URLs unique, preventing NGINX from serving a
 * cached page belonging to one member to a different member.
 *
 * If the parameter is missing or incorrect, do not render private content.
 * Offer a link with the correct parameter rather than redirecting automatically.
 */
if (!function_exists('mmgr_enforce_usercod')) {
    function mmgr_enforce_usercod($member) {
        if (empty($member['member_code'])) {
            return '';
        }

        $expected = $member['member_code'];
        $provided = isset($_GET['usercod']) ? wp_unslash($_GET['usercod']) : '';

        if ($provided !== $expected) {
            // Preserve all current query args (e.g. ?chat=, ?topic=, ?profile_updated=)
            // and replace/add the correct usercod value.
            $redirect_url = esc_url_raw(add_query_arg('usercod', $expected));
            return '<div class="mmgr-portal-card"><p>Please continue using your member-specific link.</p>'
                . '<p><a href="' . esc_url($redirect_url) . '">Continue to this page</a></p></div>';
        }

        // Send X-Accel-Expires: 0 so that NGINX proxy/FastCGI caches also treat
        // this response as non-cacheable, complementing WordPress's nocache_headers().
        if (!headers_sent()) {
            header('X-Accel-Expires: 0');
        }
        return '';
    }
}

/**
 * Get member's visit history
 */
function mmgr_get_member_visits($member_id, $limit = 20) {
    global $wpdb;
    $visits_tbl = $wpdb->prefix . 'membership_visits';
    
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $visits_tbl WHERE member_id = %d ORDER BY visit_time DESC LIMIT %d",
        $member_id,
        $limit
    ), ARRAY_A);
}

/**
 * Get member's special events attended
 */
function mmgr_get_member_special_events($member_id) {
    global $wpdb;
    $visits_tbl = $wpdb->prefix . 'membership_visits';
    $fees_tbl = $wpdb->prefix . 'membership_special_fees';
    
    return $wpdb->get_results($wpdb->prepare(
        "SELECT v.visit_time, v.daily_fee, f.event_name, f.description, f.event_date
         FROM $visits_tbl v
         INNER JOIN $fees_tbl f ON DATE(v.visit_time) = f.event_date
         WHERE v.member_id = %d
         ORDER BY v.visit_time DESC",
        $member_id
    ), ARRAY_A);
}

/**
 * Get upcoming special events
 */
function mmgr_get_upcoming_special_events() {
    global $wpdb;
    $fees_tbl = $wpdb->prefix . 'membership_special_fees';
    
    return $wpdb->get_results(
        "SELECT * FROM $fees_tbl WHERE event_date >= CURDATE() AND active = 1 ORDER BY event_date ASC",
        ARRAY_A
    );
}

/**
 * Request physical card
 */
function mmgr_request_card($member_id) {
    global $wpdb;
    $card_tbl = $wpdb->prefix . 'mmgr_card_requests';
    
    // Check if already has pending request
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $card_tbl WHERE member_id = %d AND status = 'pending'",
        $member_id
    ));
    
    if ($existing) {
        return array('success' => false, 'message' => 'You already have a pending card request.');
    }
    
    $result = $wpdb->insert($card_tbl, array(
        'member_id' => $member_id,
        'request_date' => current_time('mysql'),
        'status' => 'pending'
    ));
    
    if ($result) {
        // TODO: Send notification to admin
        return array('success' => true, 'message' => 'Card request submitted successfully!');
    }
    
    return array('success' => false, 'message' => 'Failed to submit request. Please try again.');
}

/**
 * Get member's card request status
 */
function mmgr_get_card_request_status($member_id) {
    global $wpdb;
    $card_tbl = $wpdb->prefix . 'mmgr_card_requests';
    
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $card_tbl WHERE member_id = %d ORDER BY request_date DESC LIMIT 1",
        $member_id
    ), ARRAY_A);
}

/**
 * Set member password
 */
if (!function_exists('mmgr_set_member_password')) {
    function mmgr_set_member_password($member_id, $password) {
        global $wpdb;
        $table = $wpdb->prefix . 'memberships';
        
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        $wpdb->update(
            $table,
            array('password_hash' => $hash),
            array('id' => $member_id)
        );
    }
}

/**
 * Generate portal token for password setup
 */
if (!function_exists('mmgr_generate_portal_token')) {
    function mmgr_generate_portal_token($member_id) {
        $token = bin2hex(random_bytes(32));
        set_transient('mmgr_portal_token_' . $member_id, $token, 7 * DAY_IN_SECONDS);
        return $token;
    }
}

/**
 * Verify portal token
 */
if (!function_exists('mmgr_verify_portal_token')) {
    function mmgr_verify_portal_token($token) {
        global $wpdb;
        $table = $wpdb->prefix . 'memberships';
        
        $members = $wpdb->get_results("SELECT id FROM $table", ARRAY_A);
        
        foreach ($members as $member) {
            $stored_token = get_transient('mmgr_portal_token_' . $member['id']);
            if ($stored_token === $token) {
                return $member['id'];
            }
        }
        
        return false;
    }
}

/**
 * Fetch a page of likes received by a member from all sources.
 *
 * Each row contains: liked_at, like_type ('profile'|'photo'|'post'),
 * from_id, from_alias, context_id (topic_id for posts, photo_id for photos),
 * context_label (topic_name for posts).
 *
 * @param int $member_id  The member whose received likes to query.
 * @param int $offset     OFFSET for pagination.
 * @param int $per_page   LIMIT for pagination.
 * @return array
 */
function mmgr_get_received_likes( $member_id, $offset = 0, $per_page = 10 ) {
    global $wpdb;

    $likes_tbl      = $wpdb->prefix . 'membership_likes';
    $photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
    $post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    $posts_tbl      = $wpdb->prefix . 'membership_forum_posts';
    $topics_tbl     = $wpdb->prefix . 'membership_forum_topics';
    $members_tbl    = $wpdb->prefix . 'memberships';

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT lr.liked_at, lr.from_member_id, lr.like_type, lr.context_id, lr.context_label,
                    m.community_alias AS from_alias, m.id AS from_id
             FROM (
                 SELECT liked_at, member_id AS from_member_id,
                        'profile' AS like_type, NULL AS context_id, NULL AS context_label
                 FROM $likes_tbl
                 WHERE liked_member_id = %d

                 UNION ALL

                 SELECT bpl.liked_at, bpl.member_id AS from_member_id,
                        'photo' AS like_type, bpl.photo_id AS context_id, NULL AS context_label
                 FROM $photo_likes_tbl bpl
                 JOIN $bio_photos_tbl bp ON bpl.photo_id = bp.id
                 WHERE bp.member_id = %d

                 UNION ALL

                 SELECT fpl.liked_at, fpl.member_id AS from_member_id,
                        'post' AS like_type, fp.topic_id AS context_id, t.topic_name AS context_label
                 FROM $post_likes_tbl fpl
                 JOIN $posts_tbl fp ON fpl.post_id = fp.id
                 LEFT JOIN $topics_tbl t ON fp.topic_id = t.id
                 WHERE fp.member_id = %d
             ) lr
             LEFT JOIN $members_tbl m ON lr.from_member_id = m.id
             ORDER BY lr.liked_at DESC
             LIMIT %d OFFSET %d",
            $member_id,
            $member_id,
            $member_id,
            $per_page,
            $offset
        ),
        ARRAY_A
    );

    return $rows ?: array();
}

/**
 * Count total likes received by a member from all sources.
 *
 * @param int $member_id
 * @return int
 */
function mmgr_count_received_likes( $member_id ) {
    global $wpdb;

    $likes_tbl      = $wpdb->prefix . 'membership_likes';
    $photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
    $post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    $posts_tbl      = $wpdb->prefix . 'membership_forum_posts';

    return
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $likes_tbl WHERE liked_member_id = %d",
            $member_id
        ) ) +
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $photo_likes_tbl bpl
             JOIN $bio_photos_tbl bp ON bpl.photo_id = bp.id
             WHERE bp.member_id = %d",
            $member_id
        ) ) +
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $post_likes_tbl fpl
             JOIN $posts_tbl fp ON fpl.post_id = fp.id
             WHERE fp.member_id = %d",
            $member_id
        ) );
}

/**
 * Strip unnecessary backslash escapes from a community alias before display.
 *
 * Aliases stored in the database may contain backslash-escaped characters
 * (e.g. "we\'re"). This function removes them so the alias renders cleanly
 * for users (e.g. "we're").
 *
 * @param string $alias Raw alias string from the database.
 * @return string Unescaped alias string.
 */
function mmgr_unescape_alias( $alias ) {
    return stripslashes( (string) $alias );
}

/**
 * Return the same top chemistry matches shown on community profiles.
 */
function mmgr_get_chemistry_matches( $member_id ) {
    global $wpdb;
    $traits = $wpdb->prefix . 'membership_chemistry_traits';
    $questions = $wpdb->prefix . 'membership_chemistry_questions';
    $answers = $wpdb->prefix . 'membership_chemistry_answers';
    $dismissed = $wpdb->prefix . 'membership_dismissed_matches';
    if ( $wpdb->get_var("SHOW TABLES LIKE '$traits'") !== $traits ||
         $wpdb->get_var("SHOW TABLES LIKE '$dismissed'") !== $dismissed ) {
        return array();
    }

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT a.member_id, t.id AS trait_id, ROUND(AVG(a.answer_value)) AS score
         FROM `$traits` t
         JOIN `$questions` q ON q.trait_id = t.id AND q.active = 1
         JOIN `$answers` a ON a.question_id = q.id
         JOIN `{$wpdb->prefix}memberships` m ON m.id = a.member_id
         WHERE t.active = 1 AND (a.member_id = %d OR
             (m.active = 1 AND (m.chemistry_privacy IS NULL OR m.chemistry_privacy != 'nobody')
              AND NOT EXISTS (SELECT 1 FROM `$dismissed` d
                              WHERE d.member_id = %d AND d.dismissed_member_id = a.member_id)))
         GROUP BY a.member_id, t.id",
        $member_id, $member_id
    ), ARRAY_A );
    $scores = array();
    foreach ( $rows as $row ) {
        $scores[(int) $row['member_id']][(int) $row['trait_id']] = (int) $row['score'];
    }
    if ( empty( $scores[(int) $member_id] ) ) {
        return array();
    }
    $mine = $scores[(int) $member_id];
    unset( $scores[(int) $member_id] );
    $matches = array();
    foreach ( $scores as $id => $their_scores ) {
        $shared = array_intersect_key( $mine, $their_scores );
        if ( ! $shared ) {
            continue;
        }
        $total = 0;
        foreach ( $shared as $trait_id => $score ) {
            $total += 100 - abs( $score - $their_scores[$trait_id] );
        }
        $matches[$id] = (int) round( $total / count( $shared ) );
    }
    arsort( $matches );
    return array_slice( $matches, 0, 10, true );
}

/**
 * Render a single "like received" list item as an HTML string.
 *
 * @param array $like  Row from mmgr_get_received_likes().
 * @return string
 */
function mmgr_render_received_like_item( $like ) {
    $alias      = esc_html( mmgr_unescape_alias( $like['from_alias'] ?: 'Member' ) );
    $from_id    = (int) $like['from_id'];
    $time_ago   = human_time_diff( strtotime( $like['liked_at'] ), current_time( 'timestamp' ) ) . ' ago';
    $profile_url = esc_url( home_url( '/member-community-profile/' ) . '?id=' . $from_id );

    switch ( $like['like_type'] ) {
        case 'photo':
            $icon  = '📸';
            $label = $alias . ' liked your photo';
            $link  = $profile_url;
            break;
        case 'post':
            $icon       = '💬';
            $topic_name = $like['context_label'] ? esc_html( mb_substr( $like['context_label'], 0, 30 ) ) : 'your post';
            $label      = $alias . ' liked your post in ' . $topic_name;
            $link       = esc_url( home_url( '/member-community/' ) . '?topic=' . (int) $like['context_id'] );
            break;
        default: // 'profile'
            $icon  = '❤️';
            $label = $alias . ' liked your profile';
            $link  = $profile_url;
            break;
    }

    return '<a href="' . $link . '" style="padding:10px;background:#f9f9f9;border-radius:6px;border-left:3px solid #FF2197;cursor:pointer;transition:all 0.3s;display:block;text-decoration:none;">'
        . '<div style="font-weight:bold;color:#9b51e0;font-size:14px;">' . $icon . ' ' . $label . '</div>'
        . '<div style="font-size:12px;color:#666;">' . esc_html( $time_ago ) . '</div>'
        . '</a>';
}

/**
 * AJAX: Load more received likes (pagination for the activity page).
 */
add_action( 'wp_ajax_nopriv_mmgr_load_received_likes', function() { do_action( 'wp_ajax_mmgr_load_received_likes' ); } );
add_action( 'wp_ajax_mmgr_load_received_likes', function() {
    check_ajax_referer( 'mmgr_load_received_likes', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $per_page = 10;
    $offset   = absint( $_POST['offset'] );

    $likes = mmgr_get_received_likes( $member['id'], $offset, $per_page + 1 );
    $has_more = count( $likes ) > $per_page;
    if ( $has_more ) {
        array_pop( $likes );
    }

    ob_start();
    foreach ( $likes as $like ) {
        echo mmgr_render_received_like_item( $like );
    }
    $html = ob_get_clean();

    wp_send_json_success( array(
        'html'        => $html,
        'has_more'    => $has_more,
        'next_offset' => $offset + $per_page,
    ) );
} );

/**
 * Get a paginated list of items that a member has liked (sent likes).
 *
 * Returns rows with: liked_at, like_type, context_id, context_label, target_member_id, target_alias, photo_url
 *
 * @param int $member_id  The member whose likes we are fetching.
 * @param int $offset     Pagination offset.
 * @param int $per_page   LIMIT for pagination.
 * @return array
 */
function mmgr_get_sent_likes( $member_id, $offset = 0, $per_page = 10 ) {
    global $wpdb;

    $likes_tbl           = $wpdb->prefix . 'membership_likes';
    $photo_likes_tbl     = $wpdb->prefix . 'membership_bio_photo_likes';
    $bio_photos_tbl      = $wpdb->prefix . 'membership_bio_photos';
    $post_likes_tbl      = $wpdb->prefix . 'membership_forum_post_likes';
    $posts_tbl           = $wpdb->prefix . 'membership_forum_posts';
    $topics_tbl          = $wpdb->prefix . 'membership_forum_topics';
    $members_tbl         = $wpdb->prefix . 'memberships';

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT sl.liked_at, sl.like_type, sl.context_id, sl.context_label,
                    sl.target_member_id, m.community_alias AS target_alias, m.community_photo_url AS photo_url
             FROM (
                 SELECT l.liked_at,
                        'profile' AS like_type,
                        l.liked_member_id AS context_id,
                        NULL AS context_label,
                        l.liked_member_id AS target_member_id
                 FROM $likes_tbl l
                 WHERE l.member_id = %d

                 UNION ALL

                 SELECT bpl.liked_at,
                        'photo' AS like_type,
                        bpl.photo_id AS context_id,
                        NULL AS context_label,
                        bp.member_id AS target_member_id
                 FROM $photo_likes_tbl bpl
                 JOIN $bio_photos_tbl bp ON bpl.photo_id = bp.id
                 WHERE bpl.member_id = %d

                 UNION ALL

                 SELECT fpl.liked_at,
                        'post' AS like_type,
                        fp.topic_id AS context_id,
                        t.topic_name AS context_label,
                        fp.member_id AS target_member_id
                 FROM $post_likes_tbl fpl
                 JOIN $posts_tbl fp ON fpl.post_id = fp.id
                 LEFT JOIN $topics_tbl t ON fp.topic_id = t.id
                 WHERE fpl.member_id = %d
             ) sl
             LEFT JOIN $members_tbl m ON sl.target_member_id = m.id
             ORDER BY sl.liked_at DESC
             LIMIT %d OFFSET %d",
            $member_id,
            $member_id,
            $member_id,
            $per_page,
            $offset
        ),
        ARRAY_A
    );

    return $rows ?: array();
}

/**
 * Count total items a member has liked across all sources.
 *
 * @param int $member_id
 * @return int
 */
function mmgr_count_sent_likes( $member_id ) {
    global $wpdb;

    $likes_tbl       = $wpdb->prefix . 'membership_likes';
    $photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $post_likes_tbl  = $wpdb->prefix . 'membership_forum_post_likes';

    return
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $likes_tbl WHERE member_id = %d",
            $member_id
        ) ) +
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $photo_likes_tbl WHERE member_id = %d",
            $member_id
        ) ) +
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $post_likes_tbl WHERE member_id = %d",
            $member_id
        ) );
}

/**
 * Render a single "things I liked" list item as an HTML string.
 *
 * @param array $like  Row from mmgr_get_sent_likes().
 * @return string
 */
function mmgr_render_sent_like_item( $like ) {
    $alias    = esc_html( $like['target_alias'] ?: 'Member' );
    $time_ago = human_time_diff( strtotime( $like['liked_at'] ), current_time( 'timestamp' ) ) . ' ago';

    switch ( $like['like_type'] ) {
        case 'photo':
            $icon    = '📸';
            $label   = $alias . "'s photo";
            $link    = esc_url( home_url( '/member-community-profile/' ) . '?id=' . (int) $like['target_member_id'] );
            $border  = '#FF2197';
            break;
        case 'post':
            $icon       = '💬';
            $topic_name = $like['context_label'] ? esc_html( mb_substr( $like['context_label'], 0, 30 ) ) : 'a post';
            $label      = 'Post in ' . $topic_name . ' by ' . $alias;
            $link       = esc_url( home_url( '/member-community/' ) . '?topic=' . (int) $like['context_id'] );
            $border     = '#9b51e0';
            break;
        default: // 'profile'
            $icon   = '❤️';
            $label  = $alias . "'s profile";
            $link   = esc_url( home_url( '/member-community-profile/' ) . '?id=' . (int) $like['context_id'] );
            $border = '#0073aa';
            break;
    }

    return '<a href="' . $link . '" style="padding:10px;background:#f9f9f9;border-radius:6px;border-left:3px solid ' . $border . ';cursor:pointer;transition:all 0.3s;display:block;text-decoration:none;">'
        . '<div style="font-weight:bold;color:#333;font-size:14px;">' . $icon . ' ' . esc_html( $label ) . '</div>'
        . '<div style="font-size:12px;color:#666;">' . esc_html( $time_ago ) . '</div>'
        . '</a>';
}

/**
 * AJAX: Load more sent likes (pagination for the activity page "Things I Liked" section).
 */
add_action( 'wp_ajax_nopriv_mmgr_load_sent_likes', function() { do_action( 'wp_ajax_mmgr_load_sent_likes' ); } );
add_action( 'wp_ajax_mmgr_load_sent_likes', function() {
    check_ajax_referer( 'mmgr_load_sent_likes', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $per_page = 10;
    $offset   = absint( $_POST['offset'] );

    $likes    = mmgr_get_sent_likes( $member['id'], $offset, $per_page + 1 );
    $has_more = count( $likes ) > $per_page;
    if ( $has_more ) {
        array_pop( $likes );
    }

    ob_start();
    foreach ( $likes as $like ) {
        echo mmgr_render_sent_like_item( $like );
    }
    $html = ob_get_clean();

    wp_send_json_success( array(
        'html'        => $html,
        'has_more'    => $has_more,
        'next_offset' => $offset + $per_page,
    ) );
} );
// =============================================================================
// FRIENDS SYSTEM HELPERS
// =============================================================================

/**
 * Get the friendship status between two members.
 *
 * Returns one of:
 *   'none'             – no relationship
 *   'pending_sent'     – $viewer_id sent a request, awaiting response
 *   'pending_received' – $profile_id sent a request to $viewer_id, awaiting response
 *   'accepted'         – confirmed friends
 */
function mmgr_get_friendship_status( $viewer_id, $profile_id ) {
    if ( $viewer_id === $profile_id ) {
        return 'self';
    }
    global $wpdb;
    $tbl = $wpdb->prefix . 'membership_friends';

    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT requester_id, status FROM $tbl
         WHERE (requester_id = %d AND requestee_id = %d)
            OR (requester_id = %d AND requestee_id = %d)
         LIMIT 1",
        $viewer_id, $profile_id,
        $profile_id, $viewer_id
    ), ARRAY_A );

    if ( ! $row ) {
        return 'none';
    }

    if ( $row['status'] === 'accepted' ) {
        return 'accepted';
    }

    if ( $row['status'] === 'pending' ) {
        return ( (int) $row['requester_id'] === (int) $viewer_id )
            ? 'pending_sent'
            : 'pending_received';
    }

    return 'none';
}

/**
 * Return all confirmed friends of a member as an array of member rows
 * (id, community_alias, name, community_photo_url).
 */
function mmgr_get_friends( $member_id ) {
    global $wpdb;
    $friends_tbl  = $wpdb->prefix . 'membership_friends';
    $members_tbl  = $wpdb->prefix . 'memberships';

    return $wpdb->get_results( $wpdb->prepare(
        "SELECT m.id, m.name, m.community_alias, m.community_photo_url
         FROM $friends_tbl f
         JOIN $members_tbl m
           ON m.id = CASE WHEN f.requester_id = %d THEN f.requestee_id ELSE f.requester_id END
         WHERE (f.requester_id = %d OR f.requestee_id = %d)
           AND f.status = 'accepted'
           AND m.active = 1
         ORDER BY m.community_alias, m.name",
        $member_id, $member_id, $member_id
    ), ARRAY_A );
}

/**
 * Return confirmed friends that are shared between two members.
 */
function mmgr_get_mutual_friends( $member_id_a, $member_id_b ) {
    global $wpdb;
    $friends_tbl = $wpdb->prefix . 'membership_friends';
    $members_tbl = $wpdb->prefix . 'memberships';

    // friends of A
    $a_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT CASE WHEN requester_id = %d THEN requestee_id ELSE requester_id END AS friend_id
         FROM $friends_tbl
         WHERE (requester_id = %d OR requestee_id = %d) AND status = 'accepted'",
        $member_id_a, $member_id_a, $member_id_a
    ) );

    // friends of B
    $b_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT CASE WHEN requester_id = %d THEN requestee_id ELSE requester_id END AS friend_id
         FROM $friends_tbl
         WHERE (requester_id = %d OR requestee_id = %d) AND status = 'accepted'",
        $member_id_b, $member_id_b, $member_id_b
    ) );

    $mutual_ids = array_intersect( $a_ids, $b_ids );
    if ( empty( $mutual_ids ) ) {
        return array();
    }

    $placeholders = implode( ',', array_fill( 0, count( $mutual_ids ), '%d' ) );
    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, name, community_alias, community_photo_url
             FROM $members_tbl
             WHERE id IN ($placeholders) AND active = 1
             ORDER BY community_alias, name",
            ...$mutual_ids
        ),
        ARRAY_A
    );
}

/**
 * Count pending friend requests addressed TO $member_id.
 */
function mmgr_get_pending_friend_request_count( $member_id ) {
    global $wpdb;
    $tbl = $wpdb->prefix . 'membership_friends';
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $tbl WHERE requestee_id = %d AND status = 'pending'",
        $member_id
    ) );
}

// =============================================================================
// FRIENDS SYSTEM AJAX HANDLERS
// =============================================================================

/**
 * AJAX: Send a friend request.
 * POST params: profile_id, nonce
 */
add_action( 'wp_ajax_nopriv_mmgr_friend_request', function() { do_action( 'wp_ajax_mmgr_friend_request' ); } );
add_action( 'wp_ajax_mmgr_friend_request', function() {
    check_ajax_referer( 'mmgr_friend_request', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $profile_id = absint( $_POST['profile_id'] );
    if ( ! $profile_id || $profile_id === (int) $member['id'] ) {
        wp_send_json_error( 'Invalid member' );
    }

    global $wpdb;
    $tbl = $wpdb->prefix . 'membership_friends';

    // Ensure target member exists and is active
    $exists = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}memberships WHERE id = %d AND active = 1",
        $profile_id
    ) );
    if ( ! $exists ) {
        wp_send_json_error( 'Member not found' );
    }

    $current_status = mmgr_get_friendship_status( (int) $member['id'], $profile_id );
    if ( $current_status !== 'none' ) {
        wp_send_json_error( 'Request already exists or already friends' );
    }

    $wpdb->insert( $tbl, array(
        'requester_id' => (int) $member['id'],
        'requestee_id' => $profile_id,
        'status'       => 'pending',
        'created_at'   => current_time( 'mysql' ),
        'updated_at'   => current_time( 'mysql' ),
    ) );

    // Send push notification to the recipient
    if ( function_exists( 'mmgr_pwa_send_push_to_member' ) ) {
        $sender_alias = mmgr_unescape_alias( $member['community_alias'] ?: $member['name'] );
        mmgr_pwa_send_push_to_member(
            $profile_id,
            '🤝 New Friend Request',
            $sender_alias . ' sent you a friend request!',
            home_url( '/member-activity/' )
        );
    }

    wp_send_json_success( array( 'status' => 'pending_sent', 'message' => 'Friend request sent!' ) );
} );

/**
 * AJAX: Accept or decline an incoming friend request.
 * POST params: profile_id, action_type (accept|decline), nonce
 */
add_action( 'wp_ajax_nopriv_mmgr_friend_respond', function() { do_action( 'wp_ajax_mmgr_friend_respond' ); } );
add_action( 'wp_ajax_mmgr_friend_respond', function() {
    check_ajax_referer( 'mmgr_friend_respond', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $profile_id  = absint( $_POST['profile_id'] );
    $action_type = isset( $_POST['action_type'] ) ? sanitize_key( $_POST['action_type'] ) : '';

    if ( ! $profile_id || ! in_array( $action_type, array( 'accept', 'decline' ), true ) ) {
        wp_send_json_error( 'Invalid request' );
    }

    global $wpdb;
    $tbl = $wpdb->prefix . 'membership_friends';

    // Make sure there is a pending request FROM $profile_id TO current member
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT id FROM $tbl WHERE requester_id = %d AND requestee_id = %d AND status = 'pending'",
        $profile_id,
        (int) $member['id']
    ) );

    if ( ! $row ) {
        wp_send_json_error( 'No pending request found' );
    }

    if ( $action_type === 'accept' ) {
        $wpdb->update(
            $tbl,
            array( 'status' => 'accepted', 'updated_at' => current_time( 'mysql' ) ),
            array( 'id' => $row->id )
        );
        wp_send_json_success( array( 'status' => 'accepted', 'message' => 'Friend request accepted!' ) );
    } else {
        $wpdb->delete( $tbl, array( 'id' => $row->id ) );
        wp_send_json_success( array( 'status' => 'none', 'message' => 'Friend request declined.' ) );
    }
} );

/**
 * AJAX: Unfriend (remove an accepted friendship) or cancel a pending sent request.
 * POST params: profile_id, nonce
 */
add_action( 'wp_ajax_nopriv_mmgr_unfriend', function() { do_action( 'wp_ajax_mmgr_unfriend' ); } );
add_action( 'wp_ajax_mmgr_unfriend', function() {
    check_ajax_referer( 'mmgr_unfriend', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $profile_id = absint( $_POST['profile_id'] );
    if ( ! $profile_id ) {
        wp_send_json_error( 'Invalid member' );
    }

    global $wpdb;
    $tbl = $wpdb->prefix . 'membership_friends';

    $wpdb->query( $wpdb->prepare(
        "DELETE FROM $tbl
         WHERE (requester_id = %d AND requestee_id = %d)
            OR (requester_id = %d AND requestee_id = %d)",
        (int) $member['id'], $profile_id,
        $profile_id, (int) $member['id']
    ) );

    wp_send_json_success( array( 'status' => 'none', 'message' => 'Removed.' ) );
} );

/**
 * AJAX: Return the friend activity feed (recent posts, likes, etc.) of a member's friends.
 * POST params: nonce
 */
add_action( 'wp_ajax_nopriv_mmgr_friend_activity', function() { do_action( 'wp_ajax_mmgr_friend_activity' ); } );
add_action( 'wp_ajax_mmgr_friend_activity', function() {
    check_ajax_referer( 'mmgr_friend_activity', 'nonce' );

    $member = mmgr_get_current_member();
    if ( ! $member ) {
        wp_send_json_error( 'Not logged in' );
    }

    $items = mmgr_get_friend_activity_feed( (int) $member['id'], 0, 20 );

    ob_start();
    foreach ( $items as $item ) {
        echo mmgr_render_friend_activity_item( $item );
    }
    $html = ob_get_clean();

    wp_send_json_success( array( 'html' => $html, 'count' => count( $items ) ) );
} );

/**
 * Return a merged activity feed of all confirmed friends' recent actions.
 * Each item has: type, friend_id, friend_alias, friend_photo, time, link, description.
 *
 * @param int $member_id  The viewing member's ID.
 * @param int $offset
 * @param int $limit
 * @return array
 */
function mmgr_get_friend_activity_feed( $member_id, $offset = 0, $limit = 20 ) {
    global $wpdb;

    $friends_tbl = $wpdb->prefix . 'membership_friends';
    $members_tbl = $wpdb->prefix . 'memberships';

    // Get all confirmed friend IDs
    $friend_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT CASE WHEN requester_id = %d THEN requestee_id ELSE requester_id END AS fid
         FROM $friends_tbl
         WHERE (requester_id = %d OR requestee_id = %d) AND status = 'accepted'",
        $member_id, $member_id, $member_id
    ) );

    if ( empty( $friend_ids ) ) {
        return [];
    }

    $id_list = implode( ',', array_map( 'intval', $friend_ids ) );

    $items = [];

    // Forum posts by friends
    $posts_tbl  = $wpdb->prefix . 'membership_forum_posts';
    $topics_tbl = $wpdb->prefix . 'membership_forum_topics';
    $posts = $wpdb->get_results(
        "SELECT p.id, p.member_id, p.posted_at, p.topic_id, t.topic_name,
                m.community_alias, m.community_photo_url
         FROM $posts_tbl p
         LEFT JOIN $topics_tbl t ON t.id = p.topic_id
         JOIN $members_tbl m ON m.id = p.member_id
         WHERE p.member_id IN ($id_list) AND p.hidden = 0
         ORDER BY p.posted_at DESC
         LIMIT 30",
        ARRAY_A
    );
    foreach ( $posts as $p ) {
        $items[] = array(
            'type'         => 'post',
            'friend_id'    => (int) $p['member_id'],
            'friend_alias' => $p['community_alias'],
            'friend_photo' => $p['community_photo_url'],
            'time'         => $p['posted_at'],
            'link'         => home_url( '/member-community/?topic=' . (int) $p['topic_id'] ),
            'description'  => 'posted in ' . ( $p['topic_name'] ?: 'Forum' ),
        );
    }

    // Profile likes sent by friends
    $likes_tbl = $wpdb->prefix . 'membership_likes';
    $likes = $wpdb->get_results(
        "SELECT l.member_id, l.liked_member_id, l.liked_at,
                m.community_alias, m.community_photo_url,
                lm.community_alias AS liked_alias
         FROM $likes_tbl l
         JOIN $members_tbl m ON m.id = l.member_id
         JOIN $members_tbl lm ON lm.id = l.liked_member_id
         WHERE l.member_id IN ($id_list)
         ORDER BY l.liked_at DESC
         LIMIT 30",
        ARRAY_A
    );
    foreach ( $likes as $l ) {
        $items[] = array(
            'type'         => 'like',
            'friend_id'    => (int) $l['member_id'],
            'friend_alias' => $l['community_alias'],
            'friend_photo' => $l['community_photo_url'],
            'time'         => $l['liked_at'],
            'link'         => home_url( '/member-community-profile/?id=' . (int) $l['liked_member_id'] ),
            'description'  => 'liked ' . ( $l['liked_alias'] ?: 'a member' ) . '\'s profile',
        );
    }

    // Sort all items by time descending
    usort( $items, function( $a, $b ) {
        return strtotime( $b['time'] ) - strtotime( $a['time'] );
    } );

    return array_slice( $items, $offset, $limit );
}

/**
 * Render a single friend activity item as HTML.
 *
 * @param array $item
 * @return string
 */
function mmgr_render_friend_activity_item( $item ) {
    $alias     = esc_html( mmgr_unescape_alias( $item['friend_alias'] ?: 'Member' ) );
    $photo     = esc_url( $item['friend_photo'] );
    $time_ago  = human_time_diff( strtotime( $item['time'] ), current_time( 'timestamp' ) ) . ' ago';
    $link      = esc_url( $item['link'] );
    $desc      = esc_html( $item['description'] );
    $icon      = $item['type'] === 'post' ? '💬' : '❤️';
    $profile_url = esc_url( home_url( '/member-community-profile/?id=' . $item['friend_id'] ) );

    $avatar = $photo
        ? '<img src="' . $photo . '" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #FF2197;" alt="">'
        : '<div style="width:36px;height:36px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:18px;border:2px solid #ccc;">👤</div>';

    return '<div style="display:flex;align-items:center;gap:12px;padding:10px;background:#f9f9f9;border-radius:8px;">'
        . '<a href="' . $profile_url . '" style="flex-shrink:0;">' . $avatar . '</a>'
        . '<div style="flex:1;min-width:0;">'
        . '<span style="font-weight:bold;"><a href="' . $profile_url . '" style="color:#FF2197;text-decoration:none;">' . $alias . '</a></span> '
        . $icon . ' <a href="' . $link . '" style="color:#0073aa;">' . $desc . '</a>'
        . '<div style="font-size:12px;color:#888;margin-top:2px;">' . $time_ago . '</div>'
        . '</div>'
        . '</div>';
}

// =============================================================================
// COMMUNITY AWARDS HELPERS
// =============================================================================

/**
 * Returns true when $url is a safe absolute http(s) URL suitable for use
 * as an award icon src attribute.  Rejects javascript:, data:, and other
 * potentially-dangerous schemes.
 *
 * @param string $url
 * @return bool
 */
function mmgr_award_icon_is_safe_url( $url ) {
    if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
        return false;
    }
    $scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
    return in_array( $scheme, array( 'http', 'https' ), true );
}

/**
 * Return all active community awards that a member has earned.
 *
 * @param int $member_id
 * @return array[] Array of award rows (id, award_name, award_icon, criteria_type, …)
 */
function mmgr_get_member_awards( $member_id ) {
    global $wpdb;

    $awards_tbl = $wpdb->prefix . 'membership_community_awards';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$awards_tbl'" ) !== $awards_tbl ) {
        return array();
    }

    $awards = $wpdb->get_results(
        "SELECT * FROM $awards_tbl WHERE active = 1 ORDER BY sort_order, criteria_type, min_threshold",
        ARRAY_A
    );
    if ( empty( $awards ) ) {
        return array();
    }

    // --- Count visits ---
    $visit_count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}membership_visits WHERE member_id = %d",
        $member_id
    ) );

    // --- Count total likes received (profile + bio photo + forum post) ---
    $like_count =
        (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}membership_likes WHERE liked_member_id = %d",
            $member_id
        ) );

    $bio_photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $bio_photos_tbl      = $wpdb->prefix . 'membership_bio_photos';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$bio_photo_likes_tbl'" ) === $bio_photo_likes_tbl ) {
        $like_count += (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $bio_photo_likes_tbl bpl
             JOIN $bio_photos_tbl bp ON bpl.photo_id = bp.id
             WHERE bp.member_id = %d",
            $member_id
        ) );
    }

    $forum_post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    $forum_posts_tbl      = $wpdb->prefix . 'membership_forum_posts';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$forum_post_likes_tbl'" ) === $forum_post_likes_tbl ) {
        $like_count += (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $forum_post_likes_tbl fpl
             JOIN $forum_posts_tbl fp ON fpl.post_id = fp.id
             WHERE fp.member_id = %d",
            $member_id
        ) );
    }

    // --- Count forum posts + comments ---
    $post_count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}membership_forum_posts WHERE member_id = %d",
        $member_id
    ) );

    $comments_tbl = $wpdb->prefix . 'membership_forum_post_comments';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$comments_tbl'" ) === $comments_tbl ) {
        $post_count += (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $comments_tbl WHERE member_id = %d",
            $member_id
        ) );
    }

    // --- Count messages sent ---
    $messages_tbl  = $wpdb->prefix . 'membership_messages';
    $message_count = 0;
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$messages_tbl'" ) === $messages_tbl ) {
        $message_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $messages_tbl WHERE from_member_id = %d",
            $member_id
        ) );
    }

    // --- Count bio photos uploaded ---
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
    $photo_count    = 0;
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$bio_photos_tbl'" ) === $bio_photos_tbl ) {
        $photo_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $bio_photos_tbl WHERE member_id = %d",
            $member_id
        ) );
    }

    // --- Count accepted friends ---
    $friends_tbl  = $wpdb->prefix . 'membership_friends';
    $friend_count = 0;
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$friends_tbl'" ) === $friends_tbl ) {
        $friend_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $friends_tbl
             WHERE status = 'accepted'
               AND (requester_id = %d OR requestee_id = %d)",
            $member_id,
            $member_id
        ) );
    }

    $counts = array(
        'visits'   => $visit_count,
        'likes'    => $like_count,
        'posts'    => $post_count,
        'messages' => $message_count,
        'photos'   => $photo_count,
        'friends'  => $friend_count,
    );

    $earned = array();
    foreach ( $awards as $award ) {
        $type  = $award['criteria_type'];
        $count = isset( $counts[ $type ] ) ? $counts[ $type ] : 0;
        $min   = (int) $award['min_threshold'];
        $max   = ( $award['max_threshold'] !== null ) ? (int) $award['max_threshold'] : null;

        if ( $count >= $min && ( $max === null || $count <= $max ) ) {
            $earned[] = $award;
        }
    }

    return $earned;
}

/**
 * Render award badge HTML for a member.
 *
 * @param int  $member_id
 * @param bool $show_name  Whether to include the award name text next to the icon.
 * @return string HTML string (empty string if no awards)
 */
function mmgr_render_member_award_badges( $member_id, $show_name = false ) {
    $awards = mmgr_get_member_awards( $member_id );
    if ( empty( $awards ) ) {
        return '';
    }

    $html = '<span class="mmgr-award-badges">';
    foreach ( $awards as $award ) {
        $icon = $award['award_icon'];
        $name = $award['award_name'];
        $title = esc_attr( $name );

        if ( mmgr_award_icon_is_safe_url( $icon ) ) {
            $icon_html = '<img src="' . esc_url( $icon ) . '" alt="' . $title . '" class="mmgr-award-icon-img" style="width:20px;height:20px;object-fit:contain;vertical-align:middle;">';
        } else {
            $icon_html = '<span class="mmgr-award-icon-emoji" style="font-size:18px;line-height:1;">' . esc_html( $icon ) . '</span>';
        }

        $html .= '<span class="mmgr-award-badge" title="' . $title . '" style="display:inline-flex;align-items:center;gap:3px;background:rgba(255,33,151,0.08);border:1px solid rgba(255,33,151,0.3);border-radius:12px;padding:2px 7px;margin:1px 2px;font-size:12px;white-space:nowrap;">';
        $html .= $icon_html;
        if ( $show_name ) {
            $html .= ' <span style="font-weight:600;color:#d4006e;">' . esc_html( $name ) . '</span>';
        }
        $html .= '</span>';
    }
    $html .= '</span>';

    return $html;
}

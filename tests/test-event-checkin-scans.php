<?php
// Run with: php tests/test-event-checkin-scans.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('DAY_IN_SECONDS', 86400);

function add_action($hook, $callback) {}
function current_time($format) { global $local_time; return $local_time; }
function sanitize_text_field($value) { return $value; }
function wp_unslash($value) { return $value; }
function current_user_can($capability) { return false; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_textarea($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function admin_url($path) { return $path; }
function wp_nonce_url($url, $action) { return $url; }
function wp_nonce_field($action, $name) {}
function wp_editor($content, $id, $settings) {}
function checked($value, $expected) {}
function wp_timezone_string() { return 'America/Los_Angeles'; }
function mmgr_get_daily_fee($level) { return 5; }
function mmgr_get_member_today_event_ticket_statuses($id) { return array(); }
function mmgr_get_event_ticket_sales_summaries() { return array(); }
function mmgr_ticket_member_category($member) { return 'other'; }
function wp_send_json_success($data) { throw new CheckinResponse(true, $data); }
function wp_send_json_error($data, $status = null) { throw new CheckinResponse(false, $data); }

class CheckinResponse extends RuntimeException {
    public $success;
    public $data;
    public function __construct($success, $data) {
        $this->success = $success;
        $this->data = $data;
    }
}

class ScanDatabase {
    public $prefix = 'wp_';
    public $last_error = '';
    public $fail_insert = false;
    public $fail_create = false;
    public $db;

    public function __construct() {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec("CREATE TABLE wp_memberships (id INTEGER, member_code TEXT, name TEXT, first_name TEXT, last_name TEXT, partner_name TEXT, partner_first_name TEXT, partner_last_name TEXT, sex TEXT, partner_sex TEXT, level TEXT, vip INTEGER, banned INTEGER, paid INTEGER, expire_date TEXT)");
        $this->db->exec("CREATE TABLE wp_membership_visits (member_id INTEGER, visit_time TEXT)");
        $this->db->exec("CREATE TABLE wp_membership_levels (level_name TEXT, price NUMERIC)");
        $this->db->exec("CREATE TABLE wp_membership_events (id INTEGER, event_name TEXT, event_date TEXT, active INTEGER, tickets_enabled INTEGER, sort_order INTEGER)");
        $this->db->exec("CREATE TABLE wp_membership_event_rsvps (event_id INTEGER, member_id INTEGER)");
        $this->db->exec("CREATE TABLE wp_membership_member_event_tickets (id INTEGER, event_id INTEGER, member_id INTEGER, vip_grant INTEGER, created_at TEXT)");
        $this->db->exec("CREATE TABLE wp_membership_bio_field_values (member_id INTEGER, field_id INTEGER, field_value TEXT)");
        $this->db->exec("CREATE TABLE wp_membership_bio_fields (id INTEGER, active INTEGER, field_name TEXT, sort_order INTEGER)");
        $this->db->exec("INSERT INTO wp_memberships (id, member_code, name, first_name, last_name, level, vip, banned, paid) VALUES
            (1, 'alice', 'Alice', 'Alice', '', 'Single', 0, 0, 1),
            (2, 'bob', 'Bob', 'Bob', '', 'Single', 0, 0, 1),
            (3, 'carol', 'Carol', 'Carol', '', 'Single', 0, 0, 1),
            (4, 'denied', 'Denied', 'Denied', '', 'Single', 0, 1, 1),
            (5, 'eve', 'Eve', 'Eve', '', 'Single', 0, 0, 1)");
        $this->db->exec("INSERT INTO wp_membership_events VALUES
            (1, 'Event', '2026-03-08', 1, 0, 0),
            (2, 'Next day', '2026-03-09', 1, 0, 0)");
        $this->db->exec("INSERT INTO wp_membership_event_rsvps VALUES (1,1),(1,2),(1,3),(1,4),(1,5),(2,1)");
        $this->db->exec("INSERT INTO wp_membership_visits VALUES (2,'2026-03-08 23:59:59'), (3,'2026-03-09 00:00:00')");
    }
    public function get_charset_collate() { return ''; }
    public function esc_like($value) { return $value; }
    public function prepare($sql, ...$args) {
        foreach ($args as $arg) {
            $pos = strpos($sql, '%');
            $sql = substr_replace($sql, is_int($arg) ? (string) $arg : $this->db->quote($arg), $pos, 2);
        }
        return $sql;
    }
    public function query($sql) {
        $this->last_error = '';
        if ($this->fail_create && str_starts_with($sql, 'CREATE TABLE')) {
            $this->last_error = 'create failed';
            return false;
        }
        if ($this->fail_insert && str_starts_with($sql, 'INSERT INTO wp_membership_checkin_scans')) {
            $this->last_error = 'insert failed';
            return false;
        }
        $sql = str_replace(' ENGINE=InnoDB ', '', $sql);
        $sql = str_replace('ON DUPLICATE KEY UPDATE scan_time = VALUES(scan_time)', 'ON CONFLICT(member_id, scan_date) DO UPDATE SET scan_time = excluded.scan_time', $sql);
        return $this->db->exec($sql);
    }
    public function get_var($sql) {
        $this->last_error = '';
        if (str_contains($sql, 'SHOW TABLES LIKE')) {
            if (str_contains($sql, 'membership_checkin_scans')) {
                if ($this->fail_create) return null;
                return $this->db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'wp_membership_checkin_scans'")->fetchColumn() ?: null;
            }
            return str_contains($sql, 'membership_events') ? 'wp_membership_events' : null;
        }
        if (str_contains($sql, 'membership_special_fees')) return null;
        return $this->db->query($sql)->fetchColumn();
    }
    public function get_row($sql, $format = null) {
        if (str_contains($sql, 'membership_levels')) return null;
        $row = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    public function get_results($sql, $format = null) {
        $this->last_error = '';
        $sql = str_replace('DATE_ADD(e.event_date, INTERVAL 1 DAY)', "DATE(e.event_date, '+1 day')", $sql);
        $sql = str_replace('DATE_ADD(e.event_date, INTERVAL 2 DAY)', "DATE(e.event_date, '+2 day')", $sql);
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}

function expect($condition, $description) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $passed++;
    echo "PASS: $description\n";
}
function scan($code) {
    $_POST = array('code' => $code);
    try { mmgr_handle_checkin(); } catch (CheckinResponse $response) { return $response; }
    throw new RuntimeException('No scan response');
}
function event_html() {
    $_POST = array();
    ob_start();
    require __DIR__ . '/../membership-manager-qr/includes/admin/events-page.php';
    return ob_get_clean();
}

require __DIR__ . '/../membership-manager-qr/includes/database.php';
require __DIR__ . '/../membership-manager-qr/includes/ajax-handlers.php';
$wpdb = new ScanDatabase();
$passed = 0;

// The site is in Los Angeles; this instant is already March 9 in UTC.
$instant = new DateTimeImmutable('2026-03-09 06:30:00', new DateTimeZone('UTC'));
$local_time = $instant->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-m-d H:i:s');
expect(scan('alice')->success, 'A valid scan succeeds before payment confirmation');
expect(scan('alice')->success, 'Repeating an unconfirmed scan still allows the payment flow');
expect((int) $wpdb->get_var("SELECT COUNT(*) FROM wp_membership_checkin_scans WHERE member_id = 1 AND scan_date = '2026-03-08'") === 1, 'Repeated scans store one record on the site-local date');
expect((int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_visits WHERE member_id = 1') === 0, 'Scanning does not create a payment or visit record');
expect(!scan('bob')->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_checkin_scans WHERE member_id = 2') === 1, 'A scan is recorded even if a visit was already confirmed');
expect(!scan('denied')->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_checkin_scans WHERE member_id = 4') === 0, 'Denied scans do not count as check-ins');
expect(!scan('unknown')->success, 'Unknown codes do not count as check-ins');
$wpdb->fail_insert = true;
expect(!scan('eve')->success, 'A failed scan write is reported instead of succeeding');
$wpdb->fail_insert = false;

$wpdb->db->exec("INSERT INTO wp_memberships (id, member_code, name, first_name, level, vip, banned, paid) VALUES
    (6, 'frank', 'Frank', 'Frank', 'Single', 0, 0, 1),
    (7, 'grace', 'Grace', 'Grace', 'Single', 0, 0, 1),
    (8, 'heidi', 'Heidi', 'Heidi', 'Single', 0, 0, 1),
    (9, 'ivan', 'Ivan', 'Ivan', 'Single', 0, 0, 1),
    (10, 'judy', 'Judy', 'Judy', 'Single', 0, 0, 1)");
$wpdb->db->exec("INSERT INTO wp_membership_member_event_tickets VALUES
    (1,1,6,0,'2026-03-01 10:00:00'), (2,1,7,0,'2026-03-01 10:00:00'),
    (3,1,8,0,'2026-03-01 10:00:00'), (4,1,9,0,'2026-03-01 10:00:00'),
    (5,1,10,0,'2026-03-01 10:00:00')");
$wpdb->db->exec("DELETE FROM wp_membership_checkin_scans WHERE member_id = 2");
$wpdb->db->exec("INSERT INTO wp_membership_visits VALUES
    (6,'2026-03-09 00:00:00'), (7,'2026-03-09 23:59:59'),
    (8,'2026-03-10 00:00:00'), (9,'2026-03-07 23:59:59')");
$wpdb->db->exec("INSERT INTO wp_membership_checkin_scans (member_id, scan_date, scan_time)
    VALUES (10,'2026-03-09','2026-03-09 01:00:00')");

$html = event_html();
preg_match('/<dialog id="mmgr-attendees-1".*?<\/dialog>/s', $html, $first_event);
preg_match('/<dialog id="mmgr-attendees-2".*?<\/dialog>/s', $html, $next_event);
expect(str_contains($first_event[0], 'Alice — Not specified</td><td>RSVP only — no ticket</td><td>Scanned'), 'The event roster shows an event-date QR scan without a confirmed visit');
expect(str_contains($first_event[0], 'Bob — Not specified</td><td>RSVP only — no ticket</td><td>Not scanned'), 'A website visit without a QR scan does not count');
expect(str_contains($first_event[0], 'Carol — Not specified</td><td>RSVP only — no ticket</td><td>Not scanned'), 'A visit at midnight on the following day does not count');
expect(str_contains($next_event[0], 'Alice — Not specified</td><td>RSVP only — no ticket</td><td>Not scanned'), 'A scan does not match an event on another local date');
expect(str_contains($first_event[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>Not scanned'), 'A ticket holder visit at midnight the next day does not count');
expect(str_contains($first_event[0], 'Grace — Not specified</td><td>Ticket — payment status unknown</td><td>Not scanned'), 'A ticket holder visit at the end of the following day does not count');
expect(str_contains($first_event[0], 'Heidi — Not specified</td><td>Ticket — payment status unknown</td><td>Not scanned'), 'A visit after the following day does not count');
expect(str_contains($first_event[0], 'Ivan — Not specified</td><td>Ticket — payment status unknown</td><td>Not scanned'), 'A visit before the event date does not count');
expect(str_contains($first_event[0], 'Judy — Not specified</td><td>Ticket — payment status unknown</td><td>Not scanned'), 'A ticket holder scan on the following day does not count');
$wpdb->fail_create = true;
expect(str_contains(event_html(), 'Unable to load attendees.'), 'The roster reports scan storage failures');
echo "\nResults: $passed passed, 0 failed\n";

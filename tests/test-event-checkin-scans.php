<?php
// Run with: php tests/test-event-checkin-scans.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('DAY_IN_SECONDS', 86400);

function add_action($hook, $callback) {}
function current_time($format) { global $local_time; return $local_time; }
function absint($value) { return abs((int) $value); }
function sanitize_text_field($value) { return $value; }
function wp_unslash($value) { return $value; }
function current_user_can($capability) { global $can_manage_options; return !empty($can_manage_options); }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid-event-ticket-nonce'; }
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
function mmgr_default_reserved_ticket_note() { return 'Reserved ticket note'; }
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
    public $fail_ticket_insert = false;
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
        $this->db->exec("CREATE TABLE wp_membership_member_event_tickets (id INTEGER, event_id INTEGER, member_id INTEGER, vip_grant INTEGER, created_at TEXT, reserved_amount NUMERIC DEFAULT NULL)");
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
            (2, 'Next day', '2026-03-09', 1, 0, 0),
            (3, 'Same-day event', '2026-03-08', 1, 0, 0)");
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
        if ($this->fail_ticket_insert && str_starts_with($sql, 'INSERT INTO wp_membership_event_ticket_checkins')) {
            $this->last_error = 'ticket insert failed';
            return false;
        }
        $sql = str_replace(' ENGINE=InnoDB ', '', $sql);
        $sql = str_replace("PRIMARY KEY (ticket_id),\n        KEY event_member (event_id, member_id)", 'PRIMARY KEY (ticket_id)', $sql);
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
            if (str_contains($sql, 'membership_event_ticket_checkins')) {
                if ($this->fail_create) return null;
                return $this->db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'wp_membership_event_ticket_checkins'")->fetchColumn() ?: null;
            }
            if (str_contains($sql, 'membership_account_transactions')) {
                return $this->db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'wp_membership_account_transactions'")->fetchColumn() ?: null;
            }
            return str_contains($sql, 'membership_events') ? 'wp_membership_events' : null;
        }
        if (str_contains($sql, 'membership_special_fees')) return null;
        return $this->db->query($sql)->fetchColumn();
    }
    public function get_row($sql, $format = null) {
        $this->last_error = '';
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
function event_ticket_scan($code, $event_id, $nonce = 'valid-event-ticket-nonce', $scan_method = 'qr') {
    $_POST = array('code' => $code, 'event_id' => $event_id, 'nonce' => $nonce, 'scan_method' => $scan_method);
    try { mmgr_handle_event_ticket_checkin(); } catch (CheckinResponse $response) { return $response; }
    throw new RuntimeException('No event ticket response');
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
$wpdb->db->exec("INSERT INTO wp_membership_member_event_tickets (id,event_id,member_id,vip_grant,created_at) VALUES
    (1,1,6,0,'2026-03-01 10:00:00'), (2,1,7,0,'2026-03-01 10:00:00'),
    (3,1,8,0,'2026-03-01 10:00:00'), (4,1,9,0,'2026-03-01 10:00:00'),
    (5,1,10,0,'2026-03-01 10:00:00'), (6,3,6,0,'2026-03-01 10:00:00'),
    (7,2,6,0,'2026-03-01 10:00:00')");
$wpdb->db->exec("INSERT INTO wp_membership_visits VALUES
    (6,'2026-03-09 00:00:00'), (7,'2026-03-09 23:59:59'),
    (8,'2026-03-10 00:00:00'), (9,'2026-03-07 23:59:59')");
$wpdb->db->exec("INSERT INTO wp_membership_checkin_scans (member_id, scan_date, scan_time)
    VALUES (10,'2026-03-08','2026-03-08 01:00:00')");

expect(mmgr_ensure_event_ticket_checkins_table(), 'Event ticket check-in storage is available');
$can_manage_options = false;
expect(!event_ticket_scan('frank', 1)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins') === 0,
    'Unauthenticated requests cannot admit event tickets');
$can_manage_options = true;
$wpdb->db->exec("INSERT INTO wp_membership_member_event_tickets (id,event_id,member_id,vip_grant,created_at,reserved_amount)
    VALUES (20,2,2,0,'2026-03-01 10:00:00',35.00)");
$repeat_scan = scan('bob');
expect(!$repeat_scan->success && (float) $repeat_scan->data['unpaid_reservations'][0]['reserved_amount'] === 35.0,
    'An already-checked-in member still shows an outstanding reservation');
expect(!event_ticket_scan('frank', 1, 'invalid')->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins') === 0,
    'Invalid request nonces cannot admit event tickets');
$wpdb->db->exec("UPDATE wp_membership_member_event_tickets SET reserved_amount = 25.50 WHERE id = 1");
$unpaid_scan = event_ticket_scan('frank', 1);
expect(!$unpaid_scan->success && (float) $unpaid_scan->data['unpaid_reservations'][0]['reserved_amount'] === 25.5 &&
    (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins') === 0,
    'An unpaid reservation reports the amount and cannot be admitted as a paid ticket');
$wpdb->db->exec("UPDATE wp_membership_member_event_tickets SET reserved_amount = NULL WHERE id = 1");
$first_admission = event_ticket_scan('frank', 1);
expect($first_admission->success, 'A valid ticket is admitted and recorded for its event');
expect((int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE ticket_id = 1 AND event_id = 1 AND member_id = 6') === 1,
    'Successful admission records the ticket, event, and member');
$first_scan_html = event_html();
preg_match('/<dialog id="mmgr-attendees-1".*?<\/dialog>/s', $first_scan_html, $first_event_after_first_scan);
preg_match('/<dialog id="mmgr-attendees-3".*?<\/dialog>/s', $first_scan_html, $same_day_event_before_scan);
expect(str_contains($first_event_after_first_scan[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>Checked in — QR scanned'),
    'The admitted ticket shows as scanned in its event roster');
expect(str_contains($same_day_event_before_scan[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>Not checked in yet'),
    'A ticket scan does not mark a different same-day event ticket as used');
expect(!event_ticket_scan('frank', 1)->success, 'A previously used ticket is not admitted a second time');
expect(!event_ticket_scan('bob', 1)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE member_id = 2') === 0,
    'An RSVP-only member is rejected without a ticket-use record');
expect(!event_ticket_scan('alice', 1)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE member_id = 1') === 0,
    'A member without an event ticket is rejected without recording a scan');
expect(!event_ticket_scan('frank', 2)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE ticket_id = 7') === 0,
    'A ticket for a different date is not admitted');
expect(!event_ticket_scan('denied', 1)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE member_id = 4') === 0,
    'A banned member scan does not result in admission or a record');
$wpdb->fail_ticket_insert = true;
expect(!event_ticket_scan('grace', 1)->success && (int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE ticket_id = 2') === 0,
    'A failed check-in write rejects admission and leaves no ticket-use record');
$wpdb->fail_ticket_insert = false;
expect(event_ticket_scan('grace', 1, 'valid-event-ticket-nonce', 'manual')->success,
    'Manual entry can admit a valid event ticket');
expect($wpdb->get_var('SELECT scan_method FROM wp_membership_event_ticket_checkins WHERE ticket_id = 2') === 'manual',
    'Manual ticket admission is recorded as manual');
expect(event_ticket_scan('frank', 3)->success, 'A separate ticket for another event on the same day can be admitted');
$same_day_html = event_html();
preg_match('/<dialog id="mmgr-attendees-1".*?<\/dialog>/s', $same_day_html, $first_event);
preg_match('/<dialog id="mmgr-attendees-3".*?<\/dialog>/s', $same_day_html, $same_day_event);
expect(str_contains($first_event[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>Checked in — QR scanned'),
    'The first event roster keeps its ticket use');
expect(str_contains($same_day_event[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>Checked in — QR scanned'),
    'A different same-day event has an independent ticket-use record');
expect(str_contains($first_event[0], 'Grace — Not specified</td><td>Ticket — payment status unknown</td><td>Checked in — manual entry'),
    'Manual ticket admission is distinguished from a QR scan');
expect(str_contains($first_event[0], 'Bob — Not specified</td><td>RSVP only — no ticket</td><td>No event check-in'),
    'An RSVP-only member is not shown as having a ticket');
expect(str_contains($first_event[0], 'Judy — Not specified</td><td>Ticket — payment status unknown</td><td>Not checked in yet'),
    'A member QR scan that was not admitted as an event ticket does not count as ticket use');

$wpdb->db->exec("INSERT INTO wp_membership_events VALUES
    (4, 'Old event', '2020-05-04', 0, 0, 0),
    (5, 'Old same-day event', '2020-05-04', 0, 0, 0),
    (6, 'Old next-day event', '2020-05-05', 0, 0, 0)");
$wpdb->db->exec("INSERT INTO wp_membership_member_event_tickets (id,event_id,member_id,vip_grant,created_at) VALUES
    (8,4,6,0,'2020-05-01 10:00:00'), (9,5,6,0,'2020-05-01 10:00:00'),
    (10,6,6,0,'2020-05-01 10:00:00'), (11,4,7,0,'2020-05-01 10:00:00'),
    (12,4,8,0,'2020-05-01 10:00:00')");
$wpdb->db->exec("INSERT INTO wp_membership_event_rsvps VALUES (4,9)");
$wpdb->db->exec("INSERT INTO wp_membership_visits VALUES
    (6,'2020-05-04 23:59:59'), (8,'2020-05-05 00:00:00'), (9,'2020-05-04 00:00:00')");
$wpdb->db->exec("INSERT INTO wp_membership_checkin_scans VALUES (7,'2020-05-04','2020-05-04 12:00:00')");
$historical_html = event_html();
preg_match('/<dialog id="mmgr-attendees-4".*?<\/dialog>/s', $historical_html, $old_event);
preg_match('/<dialog id="mmgr-attendees-5".*?<\/dialog>/s', $historical_html, $old_same_day);
preg_match('/<dialog id="mmgr-attendees-6".*?<\/dialog>/s', $historical_html, $old_next_day);
expect(str_contains($old_event[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>No show — no event check-in recorded</td><td>Checked in'),
    'A historical visit appears without claiming an event ticket was used');
expect(str_contains($old_event[0], 'Grace — Not specified</td><td>Ticket — payment status unknown</td><td>No show — no event check-in recorded</td><td>Checked in'),
    'A historical membership scan appears separately from ticket use');
expect(str_contains($old_event[0], 'Ivan — Not specified</td><td>RSVP only — no ticket</td><td>No event check-in</td><td>Checked in'),
    'A historical visit is visible for an RSVP without a ticket');
expect(str_contains($old_event[0], 'Heidi — Not specified</td><td>Ticket — payment status unknown</td><td>No show — no event check-in recorded</td><td>No record'),
    'A visit at midnight on the following day does not count for the event');
expect(str_contains($old_same_day[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>No show — no event check-in recorded</td><td>Checked in') &&
    str_contains($old_next_day[0], 'Frank — Not specified</td><td>Ticket — payment status unknown</td><td>No show — no event check-in recorded</td><td>No record'),
    'Membership visits are matched by date and may appear for multiple same-day events');
expect((int) $wpdb->get_var('SELECT COUNT(*) FROM wp_membership_event_ticket_checkins WHERE ticket_id IN (8,9,10,11,12)') === 0,
    'Viewing historical check-ins does not create event-specific ticket admissions');
$wpdb->db->exec("CREATE TABLE wp_membership_account_transactions
    (id INTEGER, member_id INTEGER, event_id INTEGER, activity TEXT, payment_method TEXT, created_at TEXT)");
$wpdb->db->exec("INSERT INTO wp_membership_account_transactions VALUES
    (1, 6, 4, 'ticket_comp', 'COMP', '2020-04-30 10:00:00'),
    (2, 6, 4, 'ticket_reservation', 'Cash due', '2020-05-01 10:00:00'),
    (3, 6, 4, 'ticket_sale', 'Cash', '2020-05-04 10:00:00'),
    (4, 7, 4, 'ticket_comp', 'COMP', '2020-05-01 10:00:00'),
    (5, 8, 4, 'ticket_sale', 'Admin', '2020-05-01 10:00:00')");
$wpdb->db->exec('UPDATE wp_membership_member_event_tickets SET reserved_amount = 10 WHERE id = 12');
$ledger_html = event_html();
preg_match('/<dialog id="mmgr-attendees-4".*?<\/dialog>/s', $ledger_html, $ledger_event);
expect(str_contains($ledger_event[0], 'Frank — Not specified</td><td>Paid cash</td><td style="color:#ad1457;font-weight:bold;">No show'),
    'The current ticket cash settlement is shown and a missing event admission is marked pink');
expect(str_contains($ledger_event[0], 'Grace — Not specified</td><td>COMP&#039;D</td><td>No show'),
    'A current comp with no event admission is not treated as a paid no-show');
expect(str_contains($ledger_event[0], 'Heidi — Not specified</td><td>RESERVED — $10.00 DUE</td><td style="color:#b00020;font-weight:bold;">No show'),
    'An outstanding reservation is marked red even if an earlier sale is recorded');
$wpdb->fail_create = true;
$wpdb->db->exec('DROP TABLE wp_membership_checkin_scans');
expect(str_contains(event_html(), 'Unable to load attendees.'), 'The roster reports membership scan storage failures');
$wpdb->fail_create = false;
expect(mmgr_ensure_checkin_scans_table(), 'Membership scan storage can be restored');
$wpdb->fail_create = true;
$wpdb->db->exec('DROP TABLE wp_membership_event_ticket_checkins');
expect(str_contains(event_html(), 'Unable to load attendees.'), 'The roster reports scan storage failures');
echo "\nResults: $passed passed, 0 failed\n";

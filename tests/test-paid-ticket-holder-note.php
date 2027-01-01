<?php
// Run with: php tests/test-paid-ticket-holder-note.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
$passed = 0;

function wp_verify_nonce($nonce, $action) { return $nonce === 'valid'; }
function wp_unslash($value) { return stripslashes($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_textarea_field($value) { return trim(strip_tags($value)); }
function sanitize_email($value) { return $value; }
function wp_kses_post($value) { return $value; }
function wp_json_encode($value) { return json_encode($value); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_textarea($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function admin_url($path) { return '/wp-admin/' . $path; }
function wp_nonce_field($action, $name) {}
function wp_editor($value, $id, $settings) {}
function checked($value, $expected) {}
function add_action($hook, $callback) {}
function wp_timezone() { return new DateTimeZone($GLOBALS['test_timezone'] ?? 'America/Toronto'); }
function wp_timezone_string() { return $GLOBALS['test_timezone'] ?? 'America/Toronto'; }
require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
function mmgr_save_admin_event($id, $data) {
    global $wpdb;
    return $id ? $wpdb->update('wp_membership_events', $data, array('id' => $id)) :
        $wpdb->insert('wp_membership_events', $data);
}

class NoteDatabase {
    public $prefix = 'wp_';
    public $events = array();
    public $writes = 0;
    public function get_var($query) { return 'wp_membership_events'; }
    public function prepare($query, $id) { return str_replace('%d', (int) $id, $query); }
    public function get_row($query, $format) {
        preg_match('/id = (\d+)/', $query, $match);
        return $this->events[(int) $match[1]] ?? null;
    }
    public function get_results($query, $format) { return array(); }
    public function insert($table, $data) {
        $this->events[1] = $data + array('id' => 1);
        $this->writes++;
        return 1;
    }
    public function update($table, $data, $where) {
        $this->events[$where['id']] = $data + array('id' => $where['id']);
        $this->writes++;
        return 1;
    }
}

function expect($condition, $description) {
    global $passed;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
    $passed++;
    echo "PASS: $description\n";
}
function render_admin_event() {
    ob_start();
    include __DIR__ . '/../membership-manager-qr/includes/admin/events-page.php';
    return ob_get_clean();
}

$wpdb = new NoteDatabase();
$_GET = array();
$_POST = array(
    'save_event' => 1, 'event_nonce' => 'valid',
    'event_name' => 'Private party', 'event_date' => '2099-10-31',
    'description' => '', 'active' => 1,
    'ticket_paid_holder_note' => addslashes("Host's address\n<b>123 Secret Street</b>"),
);
render_admin_event();
expect($wpdb->events[1]['ticket_paid_holder_note'] === "Host's address\n123 Secret Street", 'New event saves an unslashed, plain-text multiline note');
expect($wpdb->events[1]['ticket_reserved_holder_note'] === mmgr_default_reserved_ticket_note(), 'New events use the default reservation note');
expect($wpdb->events[1]['start_time'] === null, 'An omitted start time is stored as NULL');
$wpdb->events[2] = array('id' => 2, 'ticket_paid_holder_note' => 'Different party');
$_POST['event_id'] = 1;
$_POST['ticket_paid_holder_note'] = 'Updated address';
$_POST['ticket_reserved_holder_note'] = "Cash only\n<b>please</b>";
render_admin_event();
expect($wpdb->events[1]['ticket_paid_holder_note'] === 'Updated address', 'Event edit persists an updated note');
expect($wpdb->events[1]['ticket_reserved_holder_note'] === "Cash only\nplease", 'Event edit saves a plain-text reservation note');
expect($wpdb->events[2]['ticket_paid_holder_note'] === 'Different party', 'Editing one event does not alter another note');
$_POST['ticket_paid_holder_note'] = '';
render_admin_event();
expect($wpdb->events[1]['ticket_paid_holder_note'] === '', 'Event edit can clear the note');
$_POST['ticket_limit'] = '125';
render_admin_event();
expect($wpdb->events[1]['ticket_limit'] === 125, 'Event edit persists an integer admission limit');
$_GET['edit'] = 1;
expect(str_contains(render_admin_event(), 'id="ticket_limit" min="0" max="2147483647" step="1" value="125"'),
    'Event edit displays the saved admission limit');
$writes = $wpdb->writes;
foreach (array('-1', '1.5', 'many', '2147483648', array('10')) as $invalid_limit) {
    $_POST['ticket_limit'] = $invalid_limit;
    expect(str_contains(render_admin_event(), 'Ticket limit must be a whole number') &&
        $wpdb->writes === $writes, 'Invalid admission limit is rejected without saving');
}
$_POST['ticket_limit'] = '0';
render_admin_event();
expect($wpdb->events[1]['ticket_limit'] === 0, 'Admin can clear the limit for unlimited availability');
$_POST['ticket_limit_single_men'] = '20';
$_POST['ticket_limit_single_ladies'] = '';
$_POST['ticket_limit_couples'] = '5';
render_admin_event();
expect($wpdb->events[1]['ticket_limit_single_men'] === 20 && $wpdb->events[1]['ticket_limit_single_ladies'] === 0 &&
    $wpdb->events[1]['ticket_limit_couples'] === 5, 'Category limits save independently and blank means unlimited');
$_POST = array();
$html = render_admin_event();
expect(str_contains($html, 'id="ticket_limit_single_men" min="0" max="2147483647" step="1" value="20"') &&
    str_contains($html, 'id="ticket_limit_single_ladies" min="0" max="2147483647" step="1" value=""'), 'Editor displays saved category limits and blank unlimited');
$_POST = array('save_event' => 1, 'event_nonce' => 'valid', 'ticket_limit_single_men' => '-1');
$writes = $wpdb->writes;
expect(str_contains(render_admin_event(), 'Category ticket limits must be blank') && $wpdb->writes === $writes,
    'Invalid category limit is rejected without saving');
$_POST = array(
    'save_event' => 1, 'event_nonce' => 'valid', 'event_id' => 1,
    'event_name' => 'Private party', 'event_date' => '2099-10-31', 'description' => '',
    'ticket_price_increase_at' => '2027-07-01T12:30', 'ticket_price_increase' => '12.50',
);
render_admin_event();
expect($wpdb->events[1]['ticket_price_increase_at'] === '2027-07-01 16:30:00' &&
    $wpdb->events[1]['ticket_price_increase'] === '12.50', 'Event saves local cutoff as UTC with an increase');
$_POST = array();
$html = render_admin_event();
expect(str_contains($html, 'value="2027-07-01T12:30"') && str_contains($html, 'value="12.50"') &&
    str_contains($html, 'America/Toronto'), 'Editor displays saved cutoff in website time zone');
$GLOBALS['test_timezone'] = 'Europe/London';
expect(str_contains(render_admin_event(), 'value="2027-07-01T17:30"'), 'Changing website time zone displays the same instant in the new zone');
$_POST = array(
    'save_event' => 1, 'event_nonce' => 'valid', 'event_id' => 1,
    'event_name' => 'Private party', 'event_date' => '2099-10-31', 'description' => '',
    'ticket_price_increase_at' => '2027-07-01T17:30', 'ticket_price_increase' => '12.50',
);
render_admin_event();
expect($wpdb->events[1]['ticket_price_increase_at'] === '2027-07-01 16:30:00',
    'Resaving after a time zone change keeps the original instant');
$GLOBALS['test_timezone'] = 'America/Toronto';
$_POST = array(
    'save_event' => 1, 'event_nonce' => 'valid', 'event_id' => 1,
    'event_name' => 'Private party', 'event_date' => '2099-10-31', 'description' => '',
    'ticket_price_increase_at' => '2027-07-01T12:30', 'ticket_price_increase' => '12.50',
);
$writes = $wpdb->writes;
foreach (array(
    array('ticket_price_increase_at' => '2027-03-14T02:30'),
    array('ticket_price_increase_at' => '2027-11-07T01:30'),
    array('ticket_price_increase_at' => '2027-02-30T12:30'),
    array('ticket_price_increase_at' => '0001-01-01T12:30'),
    array('ticket_price_increase_at' => ''),
    array('ticket_price_increase' => ''),
    array('ticket_price_increase' => '-1'),
    array('ticket_price_increase' => '1.999'),
    array('ticket_price_increase' => array('10')),
) as $invalid) {
    $valid = $_POST;
    $_POST = array_merge($_POST, $invalid);
    expect(str_contains(render_admin_event(), 'Enter a valid increase amount') && $wpdb->writes === $writes,
        'Invalid, incomplete, nonexistent or ambiguous cutoff is rejected');
    $_POST = $valid;
}
$_POST['ticket_price_increase_at'] = '';
$_POST['ticket_price_increase'] = '';
render_admin_event();
expect($wpdb->events[1]['ticket_price_increase_at'] === null && $wpdb->events[1]['ticket_price_increase'] === '0.00',
    'Clearing both cutoff fields disables the increase');
$writes = $wpdb->writes;
$_POST['event_nonce'] = 'invalid';
render_admin_event();
expect($wpdb->writes === $writes, 'Invalid nonce cannot save a note');

$_POST = array();
$_GET['edit'] = 1;
$wpdb->events[1]['ticket_paid_holder_note'] = '</textarea><script>alert(1)</script>';
$html = render_admin_event();
expect(str_contains($html, 'PAID TICKET HOLDER NOTE'), 'Event editor shows the requested field label');
expect(str_contains($html, '&lt;/textarea&gt;&lt;script&gt;'), 'Stored note is escaped in the editing textarea');
expect(!str_contains($html, '<script>alert(1)</script>'), 'Stored note cannot inject editor markup');

foreach (array('database.php', 'admin/events-page.php') as $file) {
    $source = file_get_contents(__DIR__ . '/../membership-manager-qr/includes/' . $file);
    expect(str_contains($source, 'ticket_paid_holder_note TEXT NULL DEFAULT NULL'), 'New events schema includes note: ' . $file);
}
$source = file_get_contents(__DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php');
expect(str_contains($source, 'ADD COLUMN `ticket_paid_holder_note` TEXT NULL DEFAULT NULL'), 'Existing events have a note column migration');

echo "\nResults: $passed passed, 0 failed\n";

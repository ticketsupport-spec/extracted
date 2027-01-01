<?php
// Run with: php tests/test-account-transactions.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
$can_manage = true;
$nonce_valid = true;
$now = '2028-01-31 23:45:00';
$passed = 0;
function add_action($hook, $callback) {}
function current_user_can($capability) { global $can_manage; return $can_manage; }
function wp_verify_nonce($nonce, $action) { global $nonce_valid; return $nonce_valid && $nonce === 'valid'; }
function current_time($format) { global $now; return $now; }
function get_current_user_id() { return 42; }
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_textarea_field($value) { return sanitize_text_field($value); }
function sanitize_email($value) { return $value; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_textarea($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function wp_nonce_url($url, $action) { return $url . '&_wpnonce=valid'; }
function wp_nonce_field($action, $name) {}
function wp_create_nonce($action) { return 'valid'; }
function checked($value, $expected = true) {}
function selected($value, $expected) {}
function date_i18n($format, $timestamp) { return date($format, $timestamp); }
function get_userdata($id) { return false; }
function mmgr_generate_member_code($name) { return 'NEWCODE'; }
function mmgr_generate_qr_file($code) {}
function mmgr_send_welcome_email($id) {}
function mmgr_send_welcome_pm($id) {}

class AccountDatabase {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $members = array();
    public $tickets = array();
    public $rsvps = array();
    public $ledger = array();
    public $events = array();
    public $visits = array();
    public $queries = array();
    public $fail = '';
    public $last_error = '';
    public $engines = array();
    public $levels = array('Single', 'Couple', 'Male', 'Female');
    private $snapshot;
    public function __construct($level = 'Single') {
        $this->members[7] = array('id' => 7, 'name' => 'Test Account', 'member_code' => 'CODE7',
            'first_name' => 'Test', 'last_name' => 'Account', 'email' => 'test@example.test',
            'level' => $level, 'start_date' => '2027-01-31', 'expire_date' => '2028-01-31',
            'paid' => 0, 'payment_amount' => 0, 'payment_method' => null);
        $base = array('event_name' => 'Dance <Night>', 'event_date' => '2028-02-15',
            'active' => 1, 'tickets_enabled' => 1, 'ticket_prices' => '{"Single":20,"Couple":35}');
        $this->events[5] = array_merge($base, array('id' => 5));
        $this->events[6] = array_merge($base, array('id' => 6, 'event_name' => 'Second party'));
        $this->events[8] = array_merge($base, array('id' => 8, 'event_date' => '2027-01-01'));
        $this->events[9] = array_merge($base, array('id' => 9, 'active' => 0));
    }
    public function prepare($query, ...$args) {
        if (count($args) === 1 && is_array($args[0])) { $args = $args[0]; }
        foreach ($args as $value) {
            $query = preg_replace_callback('/%[ds]/', function() use ($value) {
                return is_int($value) ? (string) $value : "'" . addslashes($value) . "'";
            }, $query, 1);
        }
        return $query;
    }
    public function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }
    public function esc_like($value) { return $value; }
    public function query($query) {
        $this->queries[] = $query;
        if (str_starts_with($query, 'CREATE TABLE')) {
            if ($this->snapshot !== null) { throw new RuntimeException('DDL inside transaction'); }
            return $this->fail === 'schema' ? false : 1;
        }
        if (preg_match('/^ALTER TABLE `([^`]+)` ENGINE=InnoDB$/', $query, $matches)) {
            if ($this->snapshot !== null) { throw new RuntimeException('Engine migration inside transaction'); }
            if ($this->fail === 'engine') { return false; }
            $this->engines[$matches[1]] = 'InnoDB';
            return 1;
        }
        if ($query === 'START TRANSACTION') {
            $this->snapshot = array($this->members, $this->tickets, $this->rsvps, $this->ledger, $this->events);
        } elseif ($query === 'ROLLBACK') {
            if ($this->snapshot !== null) {
                list($this->members, $this->tickets, $this->rsvps, $this->ledger, $this->events) = $this->snapshot;
            }
            $this->snapshot = null;
        } elseif ($query === 'COMMIT') {
            if ($this->fail === 'commit') { return false; }
            $this->snapshot = null;
        } else {
            throw new RuntimeException('Unexpected query: ' . $query);
        }
        return 1;
    }
    public function get_row($query, $format) {
        $this->queries[] = $query;
        if (preg_match("/^SHOW TABLE STATUS WHERE Name = '([^']+)'/", $query, $matches)) {
            return array('Engine' => $this->engines[$matches[1]] ?? 'InnoDB');
        }
        preg_match('/id = (\d+)/', $query, $matches);
        if (str_contains($query, 'FROM wp_membership_events ')) {
            return $this->events[(int) ($matches[1] ?? 0)] ?? null;
        }
        return $this->members[(int) ($matches[1] ?? 0)] ?? null;
    }
    public function get_var($query) {
        $this->queries[] = $query;
        if (str_contains($query, 'COALESCE(SUM(')) {
            preg_match('/t.event_id = (\d+)/', $query, $matches);
            $total = 0;
            foreach ($this->tickets as $id => $tickets) {
                if (isset($tickets[$matches[1]])) {
                    $total += stripos($this->members[$id]['level'] ?? '', 'couple') !== false ? 2 : 1;
                }
            }
            return $total;
        }
        if (str_contains($query, 'FROM wp_membership_levels')) {
            preg_match("/level_name = '([^']+)'/", $query, $matches);
            return in_array($matches[1] ?? '', $this->levels, true) ? $matches[1] : null;
        } elseif (str_contains($query, 'operation_key =')) {
            preg_match("/operation_key = '([^']+)'/", $query, $matches);
            foreach ($this->ledger as $row) {
                if ($row['operation_key'] === $matches[1]) { return $row['id']; }
            }
        } elseif (str_contains($query, 'SUM(amount)')) {
            preg_match("/created_at >= '([^']+)' AND created_at < '([^']+)'/", $query, $dates);
            return array_sum(array_map(function($row) use ($dates) {
                return $row['created_at'] >= $dates[1] && $row['created_at'] < $dates[2] &&
                    in_array($row['activity'], array('membership_sale', 'ticket_sale'), true) ? $row['amount'] : 0;
            }, $this->ledger));
        } elseif (str_contains($query, 'COUNT(*)') && str_contains($query, 'membership_account_transactions')) {
            return count(array_filter($this->ledger, function($row) use ($query) {
                return !str_contains($query, 'amount > 0') || ($row['amount'] > 0 &&
                    in_array($row['activity'], array('membership_sale', 'ticket_sale'), true));
            }));
        } elseif (str_contains($query, 'COUNT(*)') && str_contains($query, 'membership_visits')) {
            return count(array_filter($this->visits, function($row) use ($query) {
                return !str_contains($query, 'daily_fee > 0') ||
                    ($row['daily_fee'] > 0 && str_starts_with($row['notes'], 'PAID'));
            }));
        } elseif (str_contains($query, 'membership_event_rsvps')) {
            preg_match('/event_id = (\d+) AND member_id = (\d+)/', $query, $matches);
            return isset($this->rsvps[$matches[2]][$matches[1]]) ? 1 : null;
        } elseif (str_contains($query, 'membership_member_event_tickets')) {
            preg_match('/member_id = (\d+) AND event_id = (\d+)/', $query, $matches);
            return isset($this->tickets[$matches[1]][$matches[2]]) ? 1 : null;
        }
        return null;
    }
    public function get_results($query, $format) {
        $this->queries[] = $query;
        $this->last_error = '';
        if (($this->fail === 'vip_members_read' && str_contains($query, 'SELECT id, vip, level')) ||
            ($this->fail === 'vip_events_read' && str_contains($query, 'SELECT e.*'))) {
            $this->last_error = 'Read failed';
            return array();
        }
        if (str_contains($query, 'SELECT id, vip, level FROM wp_memberships')) {
            preg_match('/WHERE id = (\d+)/', $query, $matches);
            return array_values(array_filter($this->members, function($member) use ($matches) {
                return isset($matches[1]) ? $member['id'] == $matches[1] : !empty($member['vip']);
            }));
        }
        if (str_contains($query, 'FROM wp_membership_levels')) {
            return array_map(function($level) { return array('level_name' => $level, 'price' => 150); }, $this->levels);
        }
        if (str_contains($query, 'FROM wp_membership_events e')) {
            preg_match('/t.member_id = (\d+)/', $query, $matches);
            $id = (int) $matches[1];
            $rows = array();
            foreach ($this->events as $event) {
                $sync = str_contains($query, 'SELECT e.*');
                preg_match('/AND e.id = (\d+)/', $query, $event_match);
                if ((!$sync || !isset($event_match[1]) || $event['id'] == $event_match[1]) &&
                    (($event['event_date'] >= substr(current_time('mysql'), 0, 10) &&
                    ($sync || $event['active']) &&
                    ($sync || $event['tickets_enabled'] || isset($this->tickets[$id][$event['id']]))) ||
                    (!$sync && isset($this->tickets[$id][$event['id']]['reserved_amount'])))) {
                    $rows[] = array_merge($event, array(
                        'paid_ticket_id' => $this->tickets[$id][$event['id']]['id'] ?? null,
                        'vip_grant' => $this->tickets[$id][$event['id']]['vip_grant'] ?? 0,
                        'reserved_amount' => $this->tickets[$id][$event['id']]['reserved_amount'] ?? null,
                    ));
                }
            }
            return $rows;
        }
        if (str_contains($query, 'membership_account_transactions')) {
            $rows = array_reverse($this->ledger);
            if (preg_match('/(?:a\.)?member_id = (\d+)/', $query, $matches)) {
                $rows = array_values(array_filter($rows, function($row) use ($matches) { return $row['member_id'] == $matches[1]; }));
            }
            if (str_contains($query, 'a.amount > 0')) {
                $rows = array_values(array_filter($rows, function($row) {
                    return $row['amount'] > 0 && in_array($row['activity'], array('membership_sale', 'ticket_sale'), true);
                }));
            }
            foreach ($rows as &$row) {
                $row['name'] = $this->members[$row['member_id']]['name'] ?? '';
                $row['member_code'] = $this->members[$row['member_id']]['member_code'] ?? '';
            }
            unset($row);
            if (preg_match('/LIMIT (\d+) OFFSET (\d+)/', $query, $matches)) {
                $rows = array_slice($rows, (int) $matches[2], (int) $matches[1]);
            }
            return $rows;
        }
        if (str_contains($query, 'FROM wp_membership_visits v')) {
            $rows = $this->visits;
            if (str_contains($query, "v.daily_fee > 0 AND v.notes LIKE 'PAID")) {
                $rows = array_values(array_filter($rows, function($row) {
                    return $row['daily_fee'] > 0 && str_starts_with($row['notes'], 'PAID');
                }));
            }
            if (preg_match('/LIMIT (\d+) OFFSET (\d+)/', $query, $matches)) {
                $rows = array_slice($rows, (int) $matches[2], (int) $matches[1]);
            }
            return $rows;
        }
        return array();
    }
    public function update($table, $data, $where) {
        if ($this->fail === 'member') { return false; }
        if ($table === 'wp_membership_member_event_tickets') {
            if ($this->fail === 'ticket_update') { return false; }
            foreach ($this->tickets as &$tickets) {
                foreach ($tickets as &$ticket) {
                    if ((isset($where['id']) && $ticket['id'] == $where['id']) ||
                        (isset($where['member_id'], $where['event_id']) &&
                         $ticket['member_id'] == $where['member_id'] && $ticket['event_id'] == $where['event_id'])) {
                        $ticket = array_merge($ticket, $data);
                        return 1;
                    }
                }
            }
            return 0;
        }
        if ($table === 'wp_membership_events') {
            $this->events[$where['id']] = array_merge($this->events[$where['id']], $data);
            return 1;
        }
        $this->members[$where['id']] = array_merge($this->members[$where['id']], $data);
        return 1;
    }
    public function insert($table, $data, $formats = null) {
        if ($table === 'wp_memberships') {
            if ($this->fail === 'member') { return false; }
            $this->insert_id = 10;
            $this->members[10] = array_merge($data, array('id' => 10));
        } elseif ($table === 'wp_membership_account_transactions') {
            if ($this->fail === 'ledger' || ($this->fail === 'second_log' && count($this->ledger) === 1)) { return false; }
            foreach ($this->ledger as $row) {
                if ($row['operation_key'] === $data['operation_key']) { return false; }
            }
            $this->insert_id = count($this->ledger) + 1;
            $this->ledger[] = array_merge($data, array('id' => $this->insert_id));
        } elseif ($table === 'wp_membership_member_event_tickets') {
            if ($this->fail === 'ticket') { return false; }
            $this->insert_id = 100 + count($this->ledger);
            $this->tickets[$data['member_id']][$data['event_id']] = array_merge($data, array('id' => $this->insert_id));
        } elseif ($table === 'wp_membership_events') {
            $this->insert_id = max(array_keys($this->events)) + 1;
            $this->events[$this->insert_id] = array_merge($data, array('id' => $this->insert_id));
        } elseif ($table === 'wp_membership_event_rsvps') {
            if ($this->fail === 'rsvp') { return false; }
            $this->rsvps[$data['member_id']][$data['event_id']] = $data;
        } else {
            throw new RuntimeException('Unexpected insert: ' . $table);
        }
        return 1;
    }
    public function delete($table, $where, $formats = null) {
        if (isset($where['id'])) {
            foreach ($this->tickets as $member_id => $tickets) {
                foreach ($tickets as $event_id => $ticket) {
                    if ($ticket['id'] === $where['id']) { unset($this->tickets[$member_id][$event_id]); }
                }
            }
            return 1;
        }
        unset($this->tickets[$where['member_id']][$where['event_id']]);
        return 1;
    }
}

require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
require __DIR__ . '/../membership-manager-qr/includes/account-transactions.php';

function account_form($overrides = array(), $editing = true) {
    global $wpdb;
    $_GET = $editing ? array('id' => 7) : array();
    $member = $wpdb->members[7];
    $_POST = array_merge(array_fill_keys(array('partner_first_name', 'partner_last_name', 'phone',
        'sex', 'partner_sex', 'age', 'partner_age'), ''), array(
        'first_name' => 'Test', 'last_name' => 'Account', 'email' => 'test@example.test',
        'level' => $member['level'], 'start_date' => $member['start_date'], 'expire_date' => $member['expire_date'],
        'amount_paid' => $member['payment_amount'], 'member_nonce' => 'valid',
        'mmgr_save_member' => 1, 'account_operation_key' => bin2hex(random_bytes(16)),
    ), !empty($member['paid']) ? array('paid' => 1) : array(),
        !empty($member['vip']) ? array('vip' => 1) : array(), $overrides);
    if (isset($_POST['paid']) && $_POST['paid'] === null) { unset($_POST['paid']); }
    if (isset($_POST['vip']) && $_POST['vip'] === null) { unset($_POST['vip']); }
    ob_start();
    include __DIR__ . '/../membership-manager-qr/includes/admin/add-edit-member.php';
    return ob_get_clean();
}
function account_logs($args = array()) {
    $_POST = array();
    $_GET = $args;
    ob_start();
    include __DIR__ . '/../membership-manager-qr/includes/admin/visit-logs.php';
    return ob_get_clean();
}
function expect($condition, $description) {
    global $passed;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
    $passed++;
    echo "PASS: $description\n";
}

// A subprocess exercises the real CSV endpoint, which intentionally exits.
if (isset($argv[1]) && $argv[1] === '--export') {
    $wpdb = new AccountDatabase();
    $fields = array();
    if (($argv[2] ?? '') === 'malicious') {
        $wpdb->members[7]['member_code'] = '@SUM(1,2)';
        $wpdb->events[5]['event_name'] = '=HYPERLINK("https://example.test","title")';
        $fields = array('first_name' => '=SUM(1,2)', 'last_name' => '');
    }
    account_form(array('membership_operation' => 'comp_1'));
    account_form(array_merge(array('membership_operation' => 'paid', 'amount_paid' => 150,
        'mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5', '6'),
        'ticket_methods' => array(5 => 'paid', 6 => 'comp')), $fields));
    $_GET = array('export_account_csv' => 1, '_wpnonce' => $argv[2] ?? 'valid');
    if (($argv[2] ?? '') === 'malicious') { $_GET['_wpnonce'] = 'valid'; }
    if (($argv[2] ?? '') === 'denied') { $can_manage = false; }
    include __DIR__ . '/../membership-manager-qr/includes/admin/visit-logs.php';
    exit;
}

function couple_conversion_form($overrides = array()) {
    return account_form(array_merge(array(
        'single_account_holder' => 'primary', 'single_account_level' => 'Single',
        'first_name' => 'Alex', 'last_name' => 'Primary', 'sex' => 'Male', 'age' => '1980-01-02',
        'partner_first_name' => 'Sam', 'partner_last_name' => 'Partner',
        'partner_sex' => 'Female', 'partner_age' => '1982-03-04',
    ), $overrides));
}

foreach (array('primary', 'partner') as $holder) {
    foreach (array('Couple', 'Couples') as $level) {
        $wpdb = new AccountDatabase($level);
        $wpdb->members[7] = array_merge($wpdb->members[7], array(
            'paid' => 1, 'payment_amount' => 250.0, 'payment_method' => 'Card',
            'payment_date' => '2027-01-31 10:00:00', 'password_hash' => 'existing-hash',
            'partner_age' => '1982-03-04', 'photo_url' => 'existing-photo',
        ));
        $wpdb->tickets[7][5] = array('id' => 99);
        $wpdb->rsvps[7][5] = array('status' => 'going');
        $before = $wpdb->members[7];
        $html = couple_conversion_form(array('single_account_holder' => $holder,
            'mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
        $after = $wpdb->members[7];
        expect(str_contains($html, 'Member updated successfully!') && $after['level'] === 'Single',
            "$level conversion retaining $holder saves through actual form");
        expect($after['first_name'] === ($holder === 'partner' ? 'Sam' : 'Alex') &&
            $after['last_name'] === ($holder === 'partner' ? 'Partner' : 'Primary') &&
            $after['name'] === ($holder === 'partner' ? 'Sam Partner' : 'Alex Primary') &&
            $after['sex'] === ($holder === 'partner' ? 'Female' : 'Male') &&
            $after['age'] === ($holder === 'partner' ? '1982-03-04' : '1980-01-02'),
            'Retained person supplies all primary identity fields');
        expect($after['partner_first_name'] === '' && $after['partner_last_name'] === '' &&
            $after['partner_name'] === '' && $after['partner_sex'] === '' && $after['partner_age'] === null,
            'All partner fields including the stored date of birth are cleared');
        foreach (array('id', 'member_code', 'email', 'paid', 'payment_amount', 'payment_method',
            'payment_date', 'start_date', 'expire_date', 'password_hash', 'photo_url') as $field) {
            expect($after[$field] === $before[$field], "Conversion preserves $field");
        }
        expect(count($wpdb->members) === 1 && !$wpdb->ledger && isset($wpdb->tickets[7][5]) &&
            $wpdb->rsvps[7][5]['status'] === 'going', 'No second account, sale or refund; tickets and RSVP remain');
        expect(!str_contains($html, 'id="single_account_holder"'), 'Conversion controls disappear on a single account');
    }
}

$wpdb = new AccountDatabase('Couple');
$html = account_form();
expect(str_contains($html, 'id="single_account_holder"') && str_contains($html, '>Male</option>') &&
    str_contains($html, '>Female</option>') && str_contains($html, '<option value="TG / CD"') &&
    substr_count($html, '<option value="TG / CD"') === 2 && !str_contains($html, '>Couple</option>'),
    'Couples editor offers conversion and TG / CD for primary and partner sex');
expect($wpdb->members[7]['level'] === 'Couple', 'Normal save does not convert couples');

$wpdb = new AccountDatabase('Couple');
couple_conversion_form(array('single_account_holder' => 'partner', 'single_account_level' => 'Female'));
expect($wpdb->members[7]['level'] === 'Female', 'Configured gender-specific single level is supported');

foreach (array(
    array('single_account_holder' => 'invalid'),
    array('single_account_holder' => array('partner')),
    array('single_account_level' => ''),
    array('single_account_level' => 'Couple'),
    array('single_account_level' => 'Single Male'),
    array('single_account_level' => array('Single')),
    array('single_account_holder' => 'partner', 'partner_first_name' => ''),
    array('single_account_holder' => 'partner', 'partner_last_name' => ''),
    array('single_account_holder' => 'partner', 'partner_age' => ''),
    array('single_account_holder' => 'partner', 'partner_age' => '1982-02-31'),
    array('first_name' => ''),
    array('age' => 'not-a-date'),
    array('member_nonce' => 'invalid'),
) as $invalid) {
    $wpdb = new AccountDatabase('Couple');
    $before = $wpdb->members;
    $html = couple_conversion_form($invalid);
    expect($wpdb->members === $before && !$wpdb->ledger && !str_contains($html, 'Member updated successfully!'),
        'Invalid conversion or nonce leaves the account unchanged: ' . json_encode($invalid));
}

$wpdb = new AccountDatabase('Single');
$before = $wpdb->members;
couple_conversion_form();
expect($wpdb->members === $before, 'Non-couples cannot submit a conversion');
$wpdb = new AccountDatabase('Couple');
$before = $wpdb->members;
$can_manage = false;
couple_conversion_form();
$can_manage = true;
expect($wpdb->members === $before, 'Conversion requires administrator permission');
foreach (array('member', 'commit') as $failure) {
    $wpdb = new AccountDatabase('Couple');
    $before = $wpdb->members;
    $wpdb->fail = $failure;
    $html = couple_conversion_form();
    expect($wpdb->members === $before && str_contains($html, 'Member could not be saved'),
        "Conversion rolls back and reports $failure failure");
}

$wpdb = new AccountDatabase('Couple');
$before = $wpdb->members;
$wpdb->fail = 'ticket';
$html = couple_conversion_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect($wpdb->members === $before && !$wpdb->tickets && !$wpdb->ledger &&
    str_contains($html, 'Member could not be saved'), 'Failed ticket assignment also rolls back conversion');

$wpdb = new AccountDatabase('Couple');
couple_conversion_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect(count($wpdb->ledger) === 1 && $wpdb->ledger[0]['activity'] === 'ticket_sale' &&
    $wpdb->ledger[0]['amount'] == 20, 'New ticket assigned during conversion uses the single price');

$wpdb = new AccountDatabase('Couple');
couple_conversion_form();
expect($wpdb->members[7]['paid'] === 0 && !$wpdb->ledger, 'Unpaid conversion does not grant paid access');

$wpdb = new AccountDatabase('Couple');
$wpdb->members[7]['paid'] = 1;
$wpdb->members[7]['payment_method'] = 'COMP';
$wpdb->members[7]['payment_amount'] = 0.0;
couple_conversion_form();
expect($wpdb->members[7]['payment_method'] === 'COMP' && !$wpdb->ledger,
    'Conversion retains complimentary membership without recording a sale');

foreach (array('Single' => 20, 'Couple' => 35) as $level => $price) {
    foreach (array('paid', 'comp') as $method) {
        $wpdb = new AccountDatabase($level);
        $html = account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
            'ticket_methods' => array(5 => $method)));
        expect(str_contains($html, 'Member updated successfully!'), "$level $method ticket saves through actual form");
        expect(count($wpdb->ledger) === 1 && $wpdb->ledger[0]['amount'] == ($method === 'comp' ? 0 : $price),
            "$level $method logs correct price once per account");
        expect(mmgr_member_has_paid_event_ticket(7, 5) && isset($wpdb->rsvps[7][5]), "$level $method grants ticket admission and Going RSVP");
        expect($wpdb->ledger[0]['created_by'] === 42 && $wpdb->ledger[0]['created_at'] === $now,
            'Ledger records administrator and WordPress local time');
        if ($method === 'comp') { expect(str_contains($html, 'COMP&#039;D TICKET'), 'Account shows persisted complimentary ticket status'); }
        $html = account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
        expect(count($wpdb->ledger) === 1 && count($wpdb->rsvps[7]) === 1, 'Ordinary ticket resave does not duplicate sale or RSVP');
        expect(str_contains(implode("\n", $wpdb->queries), 'FOR UPDATE'), 'Financial changes lock account row before reading grants');
    }
}

foreach (array(true, false) as $editing) {
    $wpdb = new AccountDatabase();
    account_form(array('paid' => 1, 'amount_paid' => '150.50'), $editing);
    $id = $editing ? 7 : 10;
    expect(count($wpdb->ledger) === 1 && $wpdb->ledger[0]['member_id'] === $id &&
        $wpdb->ledger[0]['amount'] === 150.5, 'Marking membership paid records sale for ' . ($editing ? 'existing' : 'new') . ' account');
    if ($editing) {
        account_form();
        expect(count($wpdb->ledger) === 1, 'Paid membership ordinary resave does not duplicate revenue');
        account_form(array('amount_paid' => 160));
        expect(count($wpdb->ledger) === 1, 'Amount correction does not invent historical payment');
        $wpdb->members[7]['payment_method'] = 'Cash';
        $payment_date = $wpdb->members[7]['payment_date'];
        account_form(array('start_date' => '2028-01-01', 'expire_date' => '2029-01-31'));
        expect(count($wpdb->ledger) === 1 && $wpdb->members[7]['payment_method'] === 'Cash' &&
            $wpdb->members[7]['payment_date'] === $payment_date, 'Paid date corrections preserve payment method and date without duplicate revenue');
        expect($wpdb->members[7]['start_date'] === '2028-01-01' && $wpdb->members[7]['expire_date'] === '2029-01-31',
            'Normal form saves still persist corrected membership dates');
        account_form(array('membership_operation' => 'paid'));
        expect(count($wpdb->ledger) === 2 && $wpdb->ledger[1]['amount'] === 160.0, 'Explicit paid renewal records current payment exactly once');
        account_form();
        expect(count($wpdb->ledger) === 2, 'Renewal normal resave is idempotent');
    }
}

foreach (array('comp_1' => '2028-02-29', 'comp_12' => '2029-01-31') as $operation => $expiry) {
    $wpdb = new AccountDatabase('Couple');
    $key = str_repeat('c', 32);
    $html = account_form(array('membership_operation' => $operation, 'account_operation_key' => $key, 'amount_paid' => 250));
    expect($wpdb->members[7]['paid'] === 1 && $wpdb->members[7]['payment_amount'] === 0 &&
        $wpdb->members[7]['payment_method'] === 'COMP', "$operation grants free membership access");
    expect($wpdb->members[7]['start_date'] === '2028-01-31' && $wpdb->members[7]['expire_date'] === $expiry, "$operation uses local date and calendar expiry");
    expect(count($wpdb->ledger) === 1 && str_contains($wpdb->ledger[0]['description'], "COMP'D MEMBERSHIP"), 'Membership COMP audit is explicit');
    account_form(array('membership_operation' => $operation, 'account_operation_key' => $key));
    expect(count($wpdb->ledger) === 1, 'Replaying explicit COMP request does not extend term or duplicate log');
    account_form(array('amount_paid' => 999));
    expect(count($wpdb->ledger) === 1 && $wpdb->members[7]['payment_amount'] === 0 &&
        $wpdb->members[7]['expire_date'] === $expiry, 'Normal edit retains COMP status, zero amount and dates');
    $key = str_repeat('d', 32);
    account_form(array('membership_operation' => 'paid', 'amount_paid' => 250, 'account_operation_key' => $key));
    account_form(array('membership_operation' => 'paid', 'amount_paid' => 250, 'account_operation_key' => $key));
    expect(count($wpdb->ledger) === 2 && $wpdb->ledger[1]['amount'] === 250.0 &&
        $wpdb->members[7]['payment_method'] === 'Admin', 'Explicit paid conversion records one sale even on replay');
}
expect(mmgr_comp_expiry('2028-02-29', 12) === '2029-02-28', 'Leap-year annual COMP clamps to February end');
expect(mmgr_comp_expiry('2027-01-31', 1) === '2027-02-28', 'Non-leap monthly COMP clamps to February end');
expect(mmgr_comp_expiry('2028-12-31', 1) === '2029-01-31', 'Monthly COMP crosses calendar year correctly');

foreach (array(false, true) as $failure) {
    $wpdb = new AccountDatabase();
    $wpdb->engines['wp_membership_member_event_tickets'] = 'MyISAM';
    $wpdb->engines['wp_membership_event_rsvps'] = 'MyISAM';
    $wpdb->fail = $failure ? 'engine' : '';
    $html = account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
    if ($failure) {
        expect(!$wpdb->tickets && !$wpdb->ledger && str_contains($html, 'InnoDB storage support'),
            'Failed legacy engine conversion prevents unlogged grants');
    } else {
        expect($wpdb->engines['wp_membership_member_event_tickets'] === 'InnoDB' &&
            $wpdb->engines['wp_membership_event_rsvps'] === 'InnoDB' && count($wpdb->ledger) === 1,
            'Legacy nontransactional ticket and RSVP tables convert before grant');
    }
}
$wpdb = new AccountDatabase();
$wpdb->engines['wp_memberships'] = 'MyISAM';
account_form(array('membership_operation' => 'comp_1'));
expect(!$wpdb->ledger && !$wpdb->members[7]['paid'], 'Unexpected nontransactional account storage fails closed');

foreach (array('schema', 'member', 'ticket', 'rsvp', 'ledger', 'second_log', 'commit') as $failure) {
    $wpdb = new AccountDatabase();
    $before = $wpdb->members;
    $wpdb->fail = $failure;
    $html = account_form(array('membership_operation' => 'comp_12', 'mmgr_paid_tickets_present' => 1,
        'paid_event_ids' => array('5'), 'ticket_methods' => array(5 => 'comp')));
    expect($wpdb->members === $before && !$wpdb->ledger && !$wpdb->tickets && !$wpdb->rsvps,
        "$failure failure rolls back account, grants, RSVPs and audit records");
    expect(str_contains($html, 'No membership or ticket changes were committed') &&
        !str_contains($html, 'Member updated successfully!'), "$failure failure reports clear form error");
}

$wpdb = new AccountDatabase();
$can_manage = false;
account_form(array('membership_operation' => 'comp_1'));
expect(!$wpdb->ledger && !$wpdb->queries, 'Non-admin form denied before database access');
expect(str_contains(account_logs(), 'not allowed') && !$wpdb->queries, 'Non-admin logs denied');
$can_manage = true;
$nonce_valid = false;
account_form(array('membership_operation' => 'comp_1'));
expect(!$wpdb->ledger && !$wpdb->members[7]['paid'], 'Invalid nonce denies complimentary grants');
$nonce_valid = true;
foreach (array(
    array('account_operation_key' => 'bad'),
    array('membership_operation' => 'comp_6'),
    array('amount_paid' => -1),
    array('amount_paid' => 'INF'),
    array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('999')),
    array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array(array('5'))),
    array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'), 'ticket_methods' => array(5 => 'invalid')),
) as $invalid) {
    $wpdb = new AccountDatabase();
    $html = account_form($invalid);
    expect(!$wpdb->tickets && !$wpdb->ledger && str_contains($html, 'Member could not be saved'), 'Malformed financial request fails closed');
}

$wpdb = new AccountDatabase();
$wpdb->events[5]['ticket_prices'] = '{}';
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect(!$wpdb->tickets && !$wpdb->ledger, 'Missing paid ticket price rolls back grant instead of guessing');
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('05')));
expect(!$wpdb->tickets && !$wpdb->ledger, 'Leading-zero ID cannot bypass ticket price validation or audit');
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'), 'ticket_methods' => array(5 => 'comp')));
expect(isset($wpdb->tickets[7][5]) && $wpdb->ledger[0]['amount'] === 0, 'Explicit COMP works without configured paid price');
foreach (array('paid' => 27.5, 'comp' => 0) as $method => $expected) {
    $wpdb = new AccountDatabase();
    $wpdb->events[5]['ticket_price_increase_at'] = gmdate('Y-m-d H:i:s', time() - 60);
    $wpdb->events[5]['ticket_price_increase'] = '7.50';
    account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
        'ticket_methods' => array(5 => $method)));
    expect(isset($wpdb->tickets[7][5]) && $wpdb->ledger[0]['amount'] == $expected,
        "Scheduled increase records the correct $method ticket ledger amount");
}
$wpdb = new AccountDatabase();
$wpdb->events[5]['ticket_price_increase_at'] = gmdate('Y-m-d H:i:s', time() + 3600);
$wpdb->events[5]['ticket_price_increase'] = '7.50';
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect($wpdb->ledger[0]['amount'] == 20, 'Ticket sale before cutoff records early-bird price');
$wpdb->events[5]['ticket_price_increase_at'] = gmdate('Y-m-d H:i:s', time() - 60);
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect(count($wpdb->ledger) === 1 && $wpdb->ledger[0]['amount'] == 20,
    'Resaving an existing ticket after cutoff does not change its recorded price');
foreach (array('paid', 'comp') as $method) {
    $wpdb = new AccountDatabase();
    account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('05', '005', '5'),
        'ticket_methods' => array(5 => $method)));
    expect(isset($wpdb->tickets[7][5]) && count($wpdb->ledger) === 1 &&
        $wpdb->ledger[0]['event_id'] === 5 && $wpdb->ledger[0]['amount'] == ($method === 'paid' ? 20 : 0),
        "Leading-zero and duplicate IDs produce exactly one $method ticket and ledger record");
}

$wpdb = new AccountDatabase();
$wpdb->tickets[7] = array(8 => array('id' => 8), 9 => array('id' => 9));
$wpdb->rsvps[7] = array(5 => array('created_at' => '2020-01-01'), 8 => array(), 9 => array());
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
expect(isset($wpdb->tickets[7][8], $wpdb->tickets[7][9]) &&
    $wpdb->rsvps[7][5]['created_at'] === '2020-01-01', 'Historical tickets and existing RSVPs are preserved');
$wpdb->events[5]['tickets_enabled'] = 0;
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array()));
expect(!isset($wpdb->tickets[7][5]) && isset($wpdb->rsvps[7][5]) && $wpdb->ledger[1]['activity'] === 'ticket_removed',
    'Closed-sale ticket can be removed without erasing RSVP or audit');
expect(mmgr_account_revenue('2028-01-31') === 20.0, 'Revocation is not falsely treated as a refund');

$wpdb = new AccountDatabase();
account_form(array('paid' => 1, 'amount_paid' => 150, 'mmgr_paid_tickets_present' => 1,
    'paid_event_ids' => array('5', '6'), 'ticket_methods' => array(5 => 'paid', 6 => 'comp')));
expect(mmgr_account_revenue('2028-01-31') === 170.0 && mmgr_account_revenue('2028-01', true) === 170.0,
    'Daily and monthly revenue include paid membership/ticket once, exclude COMPs');
expect(mmgr_account_revenue('2028-02', true) === 0.0, 'Revenue is restricted to WordPress-local date interval');
$html = account_logs();
expect(str_contains($html, '$170.00') && !str_contains($html, 'COMP&#039;D TICKET') &&
    str_contains($html, 'PAID MEMBERSHIP') && str_contains($html, '2 account transactions'),
    'Existing logs route displays only positive payments and their count with combined revenue');
expect(str_contains($html, '>Accounting</h1>'), 'Logs heading matches Accounting admin menu');
expect(strpos($html, "This Month's Revenue") < strpos($html, 'Account transactions — membership'),
    'Account ledger follows all four dashboard cards');
expect(preg_match('/This Month\'s Revenue<\/p>\s*<\/div>\s*<\/div>\s*<h2>Account transactions/', $html) === 1,
    'Account ledger starts outside the stats dashboard grid');
expect(str_contains($html, "Today's Visits") && str_contains($html, 'No paid visit logs yet.'),
    'Financial activity does not create fake visits');
expect(!str_contains(implode("\n", $wpdb->queries), 'INSERT INTO wp_membership_visits'), 'No attendance records written by grants');
$row = mmgr_account_csv_row($wpdb->ledger[2]);
expect($row[5] === 'ticket_comp' && $row[6] === '0.00' && $row[7] === 'COMP' &&
    str_contains($row[10], "COMP'D TICKET"), 'CSV preserves explicit COMP type and zero charge');
expect(count(mmgr_get_account_transactions(7, 1, 1)) === 1, 'Account history supports pagination');
expect(count(mmgr_get_account_transactions(7)) === 3, 'Member history retains zero-dollar audit entries');
expect(count(mmgr_get_account_transactions(7, 50, 0, true)) === 2 &&
    count(mmgr_get_account_transactions(0, 1, 2, true)) === 0,
    'Paid filtering applies with member filters and before pagination');
account_form(array('membership_operation' => 'paid', 'amount_paid' => 0));
expect(count(mmgr_get_account_transactions(0, 50, 0, true)) === 2 &&
    str_contains(account_logs(), '2 account transactions'), 'Zero-dollar paid operations are excluded from accounting');
foreach (array('=SUM(1,2)', '+SUM(1,2)', '-SUM(1,2)', '@SUM(1,2)', "\tformula", "\rformula", "\nformula", '  =SUM(1,2)') as $payload) {
    $unsafe = array_merge($wpdb->ledger[2], array('name' => $payload, 'member_code' => $payload, 'description' => $payload));
    $safe = mmgr_account_csv_row($unsafe);
    expect($safe[3] === "'" . $payload && $safe[4] === "'" . $payload && $safe[10] === "'" . $payload,
        'CSV neutralizes formula/control-leading names, codes and descriptions: ' . json_encode($payload));
}

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --export ';
$csv = shell_exec($command . 'valid');
$lines = array_map('str_getcsv', explode("\n", trim($csv)));
expect(count($lines) === 3 && $lines[0][5] === 'Activity' &&
    str_contains($csv, 'PAID MEMBERSHIP') && str_contains($csv, 'PAID TICKET') &&
    !str_contains($csv, "COMP'D") && $lines[1][6] === '20.00' && $lines[2][6] === '150.00',
    'Real logs CSV endpoint exports only positive membership and ticket payments');
expect(str_contains(shell_exec($command . 'invalid'), 'security check failed'), 'CSV endpoint requires valid export nonce');
expect(str_contains(shell_exec($command . 'denied'), 'not allowed'), 'CSV endpoint requires administrator capability');
$malicious = shell_exec($command . 'malicious');
$malicious_rows = array_map('str_getcsv', explode("\n", trim($malicious)));
expect(str_starts_with($malicious_rows[1][3], "'=") && str_starts_with($malicious_rows[1][4], "'@"),
    'Real CSV endpoint safely exports malicious account names and codes');
expect(str_starts_with($malicious_rows[1][10], 'PAID TICKET') &&
    str_contains($malicious_rows[1][10], '=HYPERLINK('),
    'Malicious event title remains literal inside safe audit description');

$wpdb = new AccountDatabase();
$visit = array('id' => 1, 'visit_time' => $now, 'daily_fee' => 12, 'notes' => 'PAID - Paid visit',
    'name' => 'Paid visitor', 'member_code' => 'PAID1', 'level' => 'Single', 'photo_url' => '',
    'is_first_visit' => 0, 'orientation_done' => 0, 'id_verified' => 0);
$wpdb->visits = array(
    $visit,
    array_merge($visit, array('id' => 2, 'daily_fee' => 0, 'name' => 'Zero fee visitor')),
    array_merge($visit, array('id' => 3, 'notes' => 'UNPAID', 'name' => 'Unpaid visitor')),
);
$html = account_logs();
expect(str_contains($html, 'Paid visitor') && !str_contains($html, 'Zero fee visitor') &&
    !str_contains($html, 'Unpaid visitor') && str_contains($html, '<strong>Total Logs:</strong> 1'),
    'Visit accounting lists and counts exclude zero fees and unpaid visits');
expect(str_contains($html, '<h3 style="margin:0;font-size:32px;">3</h3>') && count($wpdb->visits) === 3,
    'Attendance totals and stored visit history still include every check-in');
$visit_source = file_get_contents(__DIR__ . '/../membership-manager-qr/includes/admin/visit-logs.php');
expect(str_contains($visit_source, "WHERE v.daily_fee > 0 AND v.notes LIKE 'PAID%'\n"),
    'Visit CSV export uses the same positive paid visit filter');

// VIP tickets are durable, audited COMPs, including future events and sold-out events.
$wpdb = new AccountDatabase('Couple');
$wpdb->events[5]['ticket_limit'] = 1;
$wpdb->events[6]['tickets_enabled'] = 0;
$wpdb->events[6]['ticket_prices'] = '{}';
$html = account_form(array('vip' => 1));
expect(!str_contains($html, 'Member could not be saved') && $wpdb->members[7]['vip'] === 1,
    'Admin can enable VIP on a member account');
expect(count($wpdb->tickets[7]) === 2 && !empty($wpdb->tickets[7][5]['vip_grant']) &&
    !empty($wpdb->tickets[7][6]['vip_grant']), 'VIP automatically gets comp tickets even above capacity and without ticket sales');
expect(isset($wpdb->rsvps[7][5], $wpdb->rsvps[7][6]) && !isset($wpdb->tickets[7][8], $wpdb->tickets[7][9]),
    'VIP grants create Going RSVPs only for active upcoming events');
expect(count($wpdb->ledger) === 2 && $wpdb->ledger[0]['activity'] === 'ticket_comp' &&
    $wpdb->ledger[0]['amount'] === 0 && $wpdb->ledger[0]['payment_method'] === 'COMP' &&
    str_contains($wpdb->ledger[0]['description'], "VIP COMP'D TICKET"), 'VIP grants have explicit zero-dollar audit records');
expect(!$wpdb->members[7]['paid'] && mmgr_account_revenue('2028-01-31') === 0.0, 'VIP does not pay membership or inflate revenue');
$tickets = $wpdb->tickets;
account_form(array('mmgr_paid_tickets_present' => 1));
expect($wpdb->tickets === $tickets && count($wpdb->ledger) === 2, 'VIP form resaves retain automatic tickets without duplicate grants or logs');
$new_event = array_merge($wpdb->events[6], array('event_name' => 'New VIP party', 'ticket_limit' => 1));
unset($new_event['id']);
$new_event_id = mmgr_save_admin_event(0, $new_event);
expect($new_event_id && isset($wpdb->tickets[7][$new_event_id]) &&
    count($wpdb->ledger) === 3, 'Creating a new event immediately grants tickets to existing VIPs');
expect(mmgr_save_admin_event($new_event_id, array('event_name' => 'Renamed VIP party')) === $new_event_id &&
    count($wpdb->ledger) === 3, 'Editing an event does not duplicate VIP grants');
$wpdb->tickets[7][8] = array('id' => 8, 'vip_grant' => 1);
$wpdb->events[6]['active'] = 0;
account_form(array('vip' => null));
expect(empty($wpdb->members[7]['vip']) && count($wpdb->tickets[7]) === 1 &&
    isset($wpdb->tickets[7][8]), 'Removing VIP revokes only automatic upcoming tickets, including inactive events');
expect(count($wpdb->ledger) === 6 && isset($wpdb->rsvps[7][5], $wpdb->rsvps[7][6]),
    'VIP removal logs revocations and preserves Going history');
account_form(array('vip' => 1));
expect(isset($wpdb->tickets[7][5], $wpdb->tickets[7][$new_event_id]) &&
    count($wpdb->ledger) === 8, 'Re-enabling VIP creates fresh grants without audit-key collisions');

$wpdb = new AccountDatabase();
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5')));
$original = $wpdb->tickets[7][5];
account_form(array('vip' => 1));
account_form(array('vip' => null));
expect($wpdb->tickets[7][5] === $original && count($wpdb->tickets[7]) === 1,
    'VIP enable and removal preserve separately purchased tickets');

foreach (array('ticket', 'rsvp', 'ledger', 'second_log', 'commit', 'vip_members_read', 'vip_events_read') as $failure) {
    $wpdb = new AccountDatabase();
    $before = $wpdb->members;
    $wpdb->fail = $failure;
    $html = account_form(array('vip' => 1));
    expect($wpdb->members === $before && !$wpdb->tickets && !$wpdb->rsvps && !$wpdb->ledger &&
        str_contains($html, 'Member could not be saved'), "$failure failure rolls back VIP status and every automatic grant");
}
$wpdb = new AccountDatabase();
account_form(array('vip' => 1));
$before = array($wpdb->events, $wpdb->tickets, $wpdb->rsvps, $wpdb->ledger);
$wpdb->fail = 'ledger';
expect(mmgr_save_admin_event(0, $new_event) === false &&
    array($wpdb->events, $wpdb->tickets, $wpdb->rsvps, $wpdb->ledger) === $before,
    'Failed VIP grant rolls back new event and related records');

// Capacity enforcement is part of the same transaction as the account and ledger.
foreach (array('paid', 'comp') as $method) {
    $wpdb = new AccountDatabase('Couple');
    $wpdb->events[5]['ticket_limit'] = 1;
    $before = $wpdb->members;
    $html = account_form(array('first_name' => 'Changed', 'mmgr_paid_tickets_present' => 1,
        'paid_event_ids' => array('5'), 'ticket_methods' => array(5 => $method)));
    expect($wpdb->members === $before && !$wpdb->ledger && !$wpdb->tickets && !$wpdb->rsvps &&
        str_contains($html, 'Check event capacity'), "Over-capacity $method assignment rolls back member, ticket and ledger changes");
    expect((bool) array_filter($wpdb->queries, function($query) {
        return str_contains($query, 'SUM(CASE') && str_ends_with($query, 'FOR UPDATE');
    }), 'Capacity assignments use a current locking read, not a stale transaction snapshot');
}
$wpdb = new AccountDatabase();
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
    'ticket_methods' => array(5 => 'reserved')));
expect((float) $wpdb->tickets[7][5]['reserved_amount'] === 20.0 &&
    $wpdb->ledger[0]['activity'] === 'ticket_reservation' && mmgr_account_revenue('2028-01-31') === 0.0,
    'Reservation holds the current price without recording revenue');
expect(isset($wpdb->rsvps[7][5]), 'Reservation also records Going');
$wpdb->events[5]['event_date'] = '2027-01-01';
$html = account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array()));
expect(isset($wpdb->tickets[7][5]['reserved_amount']) && count($wpdb->ledger) === 1,
    'An overdue reservation cannot be removed without payment');
$wpdb->events[5]['ticket_prices'] = '{"Single":99}';
$wpdb->fail = 'ledger';
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
    'ticket_settle' => array(5 => '1')));
expect((float) $wpdb->tickets[7][5]['reserved_amount'] === 20.0 && count($wpdb->ledger) === 1,
    'Failed settlement logging leaves the reservation unpaid');
$wpdb->fail = '';
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
    'ticket_settle' => array(5 => '1')));
expect($wpdb->tickets[7][5]['reserved_amount'] === null && count($wpdb->ledger) === 2 &&
    $wpdb->ledger[1]['activity'] === 'ticket_sale' && (float) $wpdb->ledger[1]['amount'] === 20.0 &&
    $wpdb->ledger[1]['payment_method'] === 'Cash',
    'Cash settlement after the event uses the reserved price and records one sale');
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
    'ticket_settle' => array(5 => '1')));
expect(count($wpdb->ledger) === 2, 'Repeating settlement does not duplicate revenue');
$wpdb = new AccountDatabase();
$wpdb->fail = 'ticket_update';
account_form(array('mmgr_paid_tickets_present' => 1, 'paid_event_ids' => array('5'),
    'ticket_methods' => array(5 => 'reserved')));
expect(!$wpdb->tickets && !$wpdb->ledger && !$wpdb->rsvps, 'Failed reservation update rolls back the entire assignment');
echo "\nResults: $passed passed, 0 failed\n";

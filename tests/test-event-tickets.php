<?php
// Run with: php tests/test-event-tickets.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$passed = 0;
$current_member = null;
$can_manage = true;
$options = array();
$local_time = '2026-10-11 12:00:00';

function add_action($hook, $callback) {}
function add_shortcode($tag, $callback) {
    global $shortcodes;
    $shortcodes[$tag] = $callback;
}
function mmgr_get_current_member() {
    global $current_member;
    $_GET['usercod'] = $current_member['member_code'] ?? '';
    return $current_member;
}
function nocache_headers() {}
function wp_unslash($value) { return $value; }
function home_url($path) { return 'https://example.com' . $path; }
function admin_url($path) { return home_url('/wp-admin/' . $path); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_js($value) { return addslashes($value); }
function esc_sql($value) { return addslashes($value); }
function wp_kses_post($value) { return $value; }
function wpautop($value) { return '<p>' . $value . '</p>'; }
function shortcode_unautop($value) { return preg_replace('/<p>(\[gallery[^\]]*\])<\/p>/', '$1', $value); }
function get_shortcode_regex($tags) {
    expect($tags === array('gallery'), 'Only gallery shortcodes are selected for event descriptions');
    return '\[(\[?)(gallery)(?![\w-])([^\]]*?)(\/?)\](\]?)';
}
function do_shortcode_tag($match) {
    return '<div class="gallery">Gallery ' . esc_attr($match[3]) . '</div>';
}
function get_option($key, $default = false) { global $options; return $options[$key] ?? $default; }
function update_option($key, $value) { global $options; $options[$key] = $value; }
function wp_get_attachment_image_url($id, $size) {
    return $id === 99 ? false : 'https://example.com/ticket-' . $id . '.png?label="art"&size=' . $size;
}
function wp_create_nonce($action) { return 'test-nonce'; }
function current_time($format) { global $local_time; return $local_time; }
function wp_timezone() { return new DateTimeZone('America/Toronto'); }
function wp_timezone_string() { return 'America/Toronto'; }
function date_i18n($format, $timestamp) { return date($format, $timestamp); }
function current_user_can($capability) { global $can_manage; return $can_manage; }
function get_current_user_id() { return 3; }
function wp_send_json_success($data) { $GLOBALS['json_response'] = $data; }

class TestDatabase {
    public $prefix = 'wp_';
    public $events = array();
    public $level_prices = array('Single' => 150.00, 'Couple' => 250.00);
    public $tickets = array();
    public $rsvps = array();
    public $rsvp_write_fails = false;
    public $backfill_runs = 0;
    public $write_fails = false;
    public $writes = 0;
    public $members = array();
    public $event_table_exists = false;
    public $category_query_fails = false;
    public $category_query = '';

    private function event_is_visible($event, $query) {
        if (strpos($query, 'TIMESTAMP(') === false) {
            return $event['event_date'] >= '2026-10-11';
        }
        expect((bool) preg_match(
            "/TIMESTAMP\\((?:e\\.)?event_date, COALESCE\\((?:e\\.)?start_time, '23:59:59'\\)\\) > DATE_SUB\\('([^']+)', INTERVAL 1 DAY\\)/",
            $query, $match
        ), 'Visibility query uses the site-local time and shared 24-hour rule');
        $start = $event['event_date'] . ' ' . ($event['start_time'] ?? '23:59:59');
        return strtotime($start) > strtotime($match[1] . ' -1 day');
    }

    public function prepare($query, ...$args) {
        if (count($args) === 1 && is_array($args[0])) {
            $args = $args[0];
        }
        foreach ($args as $arg) {
            $query = preg_replace('/%[ds]/', is_numeric($arg) ? (string) $arg : "'" . $arg . "'", $query, 1);
        }
        return $query;
    }
    public function get_var($query) {
        if (str_starts_with($query, "SHOW TABLES LIKE 'wp_membership_events'")) {
            return $this->event_table_exists ? 'wp_membership_events' : null;
        }
        if (str_contains($query, 'SELECT COUNT(*) FROM `wp_membership_events`')) {
            return count(array_filter($this->events, function($event) use ($query) {
                return $event['active'] && $this->event_is_visible($event, $query);
            }));
        }
        if (str_contains($query, 'COALESCE(SUM(')) {
            preg_match('/t.event_id = (\d+)/', $query, $m);
            $total = 0;
            foreach ($this->tickets as $member_id => $tickets) {
                if (isset($tickets[$m[1]])) {
                    $total += stripos($this->members[$member_id]['level'] ?? '', 'couple') !== false ? 2 : 1;
                }
            }
            return $total;
        }
        if (str_contains($query, 'FROM wp_membership_member_event_tickets')) {
            preg_match('/member_id = (\d+) AND event_id = (\d+)/', $query, $m);
            return isset($this->tickets[$m[1]][$m[2]]) ? 1 : null;
        }
        if (str_contains($query, 'FROM wp_membership_event_rsvps')) {
            preg_match('/event_id = (\d+) AND member_id = (\d+)/', $query, $m);
            return isset($this->rsvps[$m[2]][$m[1]]) ? 1 : null;
        }
        if (str_contains($query, 'FROM wp_membership_levels')) {
            preg_match("/level_name = '([^']*)'/", $query, $m);
            return $this->level_prices[$m[1]] ?? null;
        }
        return 0;
    }
    public function get_row($query, $format) {
        preg_match('/id = (\d+)/', $query, $m);
        if (str_contains($query, 'FROM wp_memberships ')) {
            return $this->members[(int) $m[1]] ?? null;
        }
        foreach ($this->events as $event) {
            if ((int) $event['id'] === (int) $m[1] && $event['active'] && $this->event_is_visible($event, $query)) {
                return $event;
            }
        }
        return null;
    }
    public function get_results($query, $format = null) {
        if (str_contains($query, 'SELECT m.level, m.sex FROM wp_membership_member_event_tickets')) {
            $this->category_query = $query;
            if ($this->category_query_fails) {
                return null;
            }
            preg_match('/t.event_id = (\d+)/', $query, $match);
            $rows = array();
            foreach ($this->tickets as $member_id => $tickets) {
                if (isset($tickets[$match[1]])) {
                    $rows[] = $this->members[$member_id] ?? array('level' => null, 'sex' => null);
                }
            }
            return $rows;
        }
        if (str_contains($query, 'FROM wp_membership_events e') && str_contains($query, 'e.event_date =')) {
            preg_match('/t.member_id = (\d+)/', $query, $member_match);
            preg_match("/e.event_date = '([^']+)'/", $query, $date_match);
            expect($date_match[1] === '2026-10-11', 'Check-in event status uses the WordPress local date');
            $results = array();
            foreach ($this->events as $event) {
                if (!$event['active'] || $event['event_date'] !== $date_match[1]) {
                    continue;
                }
                $ticket = $this->tickets[(int) $member_match[1]][$event['id']] ?? null;
                $results[] = array_merge($event, array('paid_ticket_id' => $ticket ? 1 : null,
                    'reserved_amount' => $ticket['reserved_amount'] ?? null));
            }
            usort($results, function($a, $b) {
                return strcmp($a['start_time'], $b['start_time']) ?: ($a['id'] <=> $b['id']);
            });
            return $results;
        }
        if (str_contains($query, 'FROM wp_membership_event_rsvps')) {
            $rows = array();
            foreach ($this->rsvps as $member_id => $events) {
                foreach ($events as $event_id => $rsvp) {
                    $rows[] = array(
                        'event_id' => $event_id, 'member_id' => $member_id,
                        'community_alias' => 'Member ' . $member_id,
                        'level' => 'Couple', 'sex' => '', 'community_photo_url' => '',
                    );
                }
            }
            return $rows;
        }
        if (str_contains($query, 'JOIN wp_membership_member_event_tickets')) {
            if (str_contains($query, 'INNER JOIN')) {
                expect(str_contains($query, 'e.ticket_paid_holder_note'), 'Paid events query selects the event-specific private note');
            }
            preg_match('/t.member_id = (\d+)/', $query, $match);
            $member_id = (int) $match[1];
            if (str_contains($query, 'LEFT JOIN')) {
                expect(str_contains($query, "e.event_date >= '2026-10-11'"), 'Editable tickets use the WordPress local date');
            }
            $results = array();
            foreach ($this->events as $event) {
                $ticket = $this->tickets[$member_id][$event['id']] ?? null;
                if (!$event['active'] || !$this->event_is_visible($event, $query)) {
                    continue;
                }
                if (str_contains($query, 'LEFT JOIN') ? ($event['tickets_enabled'] || $ticket) : (bool) $ticket) {
                    $results[] = array_merge($event, array('paid_ticket_id' => $ticket ? 1 : null,
                        'reserved_amount' => $ticket['reserved_amount'] ?? null));
                }
            }
            usort($results, function($a, $b) { return strcmp($a['event_date'], $b['event_date']); });
            return $results;
        }
        if (str_contains($query, 'SELECT * FROM wp_membership_events')) {
            $past = str_contains($query, 'AND NOT (TIMESTAMP(');
            $events = array_filter($this->events, function($event) use ($query, $past) {
                return $event['active'] && ($this->event_is_visible($event, $query) !== $past);
            });
            if ($past) {
                usort($events, function($a, $b) {
                    return strcmp($b['event_date'] . ' ' . ($b['start_time'] ?? ''), $a['event_date'] . ' ' . ($a['start_time'] ?? ''));
                });
            }
            return $events;
        }
        return array();
    }
    public function get_col($query) {
        if (str_contains($query, 'FROM wp_membership_event_rsvps')) {
            preg_match('/member_id = (\d+)/', $query, $m);
            return array_keys($this->rsvps[$m[1]] ?? array());
        }
        return array();
    }
    public function query($query) {
        $this->backfill_runs++;
        if ($this->write_fails) { return false; }
        expect(str_contains($query, 'ON DUPLICATE KEY UPDATE'), 'Backfill tolerates concurrent RSVP creation');
        foreach ($this->events as $event) {
            if (!$event['active'] || $event['event_date'] < '2026-10-11') {
                continue;
            }
            foreach ($this->tickets as $member_id => $tickets) {
                if (isset($tickets[$event['id']]) && !isset($this->rsvps[$member_id][$event['id']])) {
                    $this->rsvps[$member_id][$event['id']] = array('created_at' => $tickets[$event['id']]['created_at']);
                }
            }
        }
        return 1;
    }
    public function insert($table, $data, $formats = null) {
        if ($table === 'wp_membership_event_rsvps') {
            if ($this->rsvp_write_fails) { return false; }
            expect(!isset($this->rsvps[$data['member_id']][$data['event_id']]), 'RSVP insertion never duplicates an attendee');
            $this->writes++;
            $this->rsvps[$data['member_id']][$data['event_id']] = $data;
            return 1;
        }
        expect($table === 'wp_membership_member_event_tickets', 'Ticket saves do not change membership payments');
        if ($this->write_fails) { return false; }
        $this->writes++;
        $this->tickets[$data['member_id']][$data['event_id']] = $data;
        return 1;
    }
    public function delete($table, $where, $formats = null) {
        if ($this->write_fails) { return false; }
        $this->writes++;
        unset($this->tickets[$where['member_id']][$where['event_id']]);
        return 1;
    }
}

function expect($condition, $description) {
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    $passed++;
    echo "PASS: $description\n";
}

require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
require __DIR__ . '/../membership-manager-qr/includes/member-portal-shortcodes.php';
require __DIR__ . '/../membership-manager-qr/includes/ajax-handlers.php';

$wpdb = new TestDatabase();
$event = array(
    'id' => 5, 'event_name' => 'Halloween Party', 'event_date' => '2099-10-31',
    'start_time' => '20:00:00', 'end_time' => '', 'location' => 'Main Hall',
    'description' => 'Costumes!', 'image_url' => '', 'active' => 1,
    'tickets_enabled' => 1,
    'ticket_prices' => json_encode(array('Single' => '20', 'Couple' => 35.5, 'Youth' => '')),
    'ticket_pay_cash' => 1, 'ticket_pay_etransfer' => 1,
    'ticket_etransfer_email' => 'pay@example.com', 'ticket_instructions' => "Tickets are limited\n<b>No refunds</b>",
    'ticket_paid_holder_note' => "Private party address: 123 Secret Street\n<script>alert(\"note\")</script>",
);
$plain_event = array_merge($event, array('id' => 6, 'event_name' => 'Regular Night', 'tickets_enabled' => 0));
$wpdb->events = array($event, $plain_event);

$unpaid  = array('id' => 7, 'member_code' => 'CODE7', 'level' => 'Single', 'paid' => 0, 'expire_date' => null);
$paid    = array('id' => 8, 'member_code' => 'CODE8', 'level' => 'Couple', 'paid' => 1, 'expire_date' => '2099-01-01');
$expired = array('id' => 9, 'member_code' => 'CODE9', 'level' => 'Single', 'paid' => 1, 'expire_date' => '2000-01-01');
$youth   = array('id' => 10, 'member_code' => 'CODE10', 'level' => 'Youth', 'paid' => 1, 'expire_date' => null);
$wpdb->members = array(7 => $unpaid, 8 => $paid, 9 => $expired, 10 => $youth);

// Price decoding
$prices = mmgr_get_event_ticket_prices($event);
expect($prices === array('Single' => 20.0, 'Couple' => 35.5), 'Blank level prices are omitted');
expect(mmgr_get_event_ticket_prices(array('ticket_prices' => null)) === array(), 'Missing prices decode to empty list');
$increasing = array_merge($event, array('ticket_price_increase_at' => '2027-07-01 16:30:00', 'ticket_price_increase' => '12.50'));
$cutoff = strtotime('2027-07-01 16:30:00 UTC');
expect(mmgr_get_current_event_ticket_prices($increasing, $cutoff - 1)['Single'] === 20.0, 'Early-bird price applies before the cutoff');
expect(mmgr_get_current_event_ticket_prices($increasing, $cutoff)['Single'] === 32.5 &&
    mmgr_get_current_event_ticket_prices($increasing, $cutoff)['Couple'] === 48.0, 'Increase applies once per ticket at the cutoff');
expect(!isset(mmgr_get_current_event_ticket_prices($increasing, $cutoff)['Youth']), 'Unpriced levels remain unavailable after the increase');
expect(mmgr_ticket_cutoff_to_utc('2027-01-01T12:00') === '2027-01-01 17:00:00' &&
    mmgr_ticket_cutoff_local('2027-07-01 16:30:00') === '2027-07-01T12:30', 'Cutoff conversion respects seasonal time zone offsets');
expect(mmgr_ticket_cutoff_to_utc('2027-03-14T02:30') === false &&
    mmgr_ticket_cutoff_to_utc('2027-11-07T01:30') === false, 'Nonexistent and repeated daylight-saving times are rejected');
$raised = array_merge($event, array('ticket_price_increase_at' => gmdate('Y-m-d H:i:s', time() - 60), 'ticket_price_increase' => '12.50'));
expect(mmgr_calculate_event_ticket_total($raised, $unpaid)['total'] === 182.5,
    'Member total includes increased ticket price without increasing membership fee');
$wpdb->events = array($raised);
$raised_html = mmgr_render_event_tickets_page($unpaid, 5);
expect(str_contains($raised_html, '$182.50') && str_contains($raised_html, 'America/Toronto') &&
    str_contains($raised_html, 'not reserved until staff confirms'), 'Ticket page shows the current price, cutoff time zone and reservation notice');
$options['mmgr_ticket_price_notice'] = "Custom price notice\n<script>unsafe</script>";
$raised_html = mmgr_render_event_tickets_page($unpaid, 5);
expect(str_contains($raised_html, 'Ticket prices increase by $12.50') &&
    str_contains($raised_html, 'Custom price notice<br') && str_contains($raised_html, '&lt;script&gt;unsafe&lt;/script&gt;') &&
    !str_contains($raised_html, 'The price shown is current'), 'Custom price notice is escaped and preserves the price increase details');
expect(!str_contains(mmgr_render_event_tickets_page($unpaid, 6), 'Custom price notice'),
    'Price notice is not shown when tickets are unavailable');
$options['mmgr_ticket_price_notice'] = '  ';
expect(str_contains(mmgr_render_event_tickets_page($unpaid, 5), 'The price shown is current and is not reserved'),
    'Blank price notice restores the default wording');
unset($options['mmgr_ticket_price_notice']);
$wpdb->events = array($event, $plain_event);
expect(!str_contains(mmgr_render_event_tickets_page($unpaid, 5), 'The price shown is current'),
    'Price notice is not shown without a scheduled price increase');

// Paid membership detection
expect(!mmgr_member_has_paid_membership($unpaid), 'Unpaid member has no paid membership');
expect(mmgr_member_has_paid_membership($paid), 'Paid current member has paid membership');
expect(!mmgr_member_has_paid_membership($expired), 'Expired member has no paid membership');
expect(mmgr_member_has_paid_membership($youth), 'Paid member with no expiry has paid membership');

// Totals
$calc = mmgr_calculate_event_ticket_total($event, $unpaid);
expect($calc['membership_due'] && $calc['membership_fee'] === 150.0, 'Unpaid member is charged membership fee');
expect($calc['total'] === 170.0, 'Unpaid total = membership fee + ticket price');
$calc = mmgr_calculate_event_ticket_total($event, $paid);
expect(!$calc['membership_due'] && $calc['membership_fee'] === 0.0, 'Paid member is not charged membership fee');
expect($calc['total'] === 35.5, 'Paid total = ticket price for member level');
$calc = mmgr_calculate_event_ticket_total($event, $expired);
expect($calc['total'] === 170.0, 'Expired member pays membership fee + ticket price');
expect(!mmgr_calculate_event_ticket_total($event, $youth)['available'], 'Level without price is unavailable');

// URL
expect(mmgr_event_tickets_url(5, $paid) === 'https://example.com/member-events/?usercod=CODE8&tickets=5', 'Tickets URL is member specific');

// Buy Tickets button on Upcoming Events
$current_member = $paid;
$html = $shortcodes['mmgr_upcoming_events'](array());
expect(substr_count($html, 'BUY TICKETS') === 2, 'Widget shows BUY TICKETS at the top and bottom of ticketed events');
expect(substr_count($html, 'data-rsvp-event="5"') === 2, 'Widget shows RSVP controls at the top and bottom of each event');
expect(!str_contains($html, '123 Secret Street'), 'Private note is not exposed in Upcoming Events advertisements');
expect(str_contains($html, '/member-events/?usercod=CODE8&amp;tickets=5'), 'Widget button links to ticket page');
$current_member = null;
$html = $shortcodes['mmgr_upcoming_events'](array());
expect($html === '', 'Visitors do not see upcoming events or attendee details');

$current_member = $paid;
unset($_GET['tickets']);
$html = $shortcodes['mmgr_member_events']();
expect(substr_count($html, 'BUY TICKETS') === 2, 'Events page shows BUY TICKETS at the top and bottom of ticketed events');
expect(substr_count($html, 'data-rsvp-event="5"') === 2, 'Events page shows RSVP controls at the top and bottom of each event');
expect(!str_contains($html, '123 Secret Street'), 'Private note is not exposed on the Events listing');

// Past events share the upcoming visibility boundary but never show RSVP or ticket controls.
$wpdb->events = array(
    array_merge($event, array('id' => 20, 'event_name' => 'Older past event', 'event_date' => '2026-10-09', 'description' => '<img src="photo.jpg">')),
    array_merge($event, array('id' => 21, 'event_name' => 'Recent past event', 'event_date' => '2026-10-10', 'start_time' => '12:00:00', 'description' => '[gallery ids="1,2"] [other]')),
    array_merge($event, array('id' => 22, 'event_name' => 'Still upcoming', 'event_date' => '2026-10-10', 'start_time' => '12:00:01')),
    array_merge($event, array('id' => 23, 'event_name' => 'Hidden past event', 'event_date' => '2026-10-01', 'active' => 0)),
);
$html = $shortcodes['mmgr_member_events']();
$past_html = substr($html, strpos($html, '<section class="mmgr-past-events"'));
expect(str_contains($html, 'Still upcoming') && !str_contains($past_html, 'Still upcoming'), 'Event remains upcoming until 24 hours after its start');
expect(strpos($past_html, 'Recent past event') < strpos($past_html, 'Older past event'), 'Past events are shown newest first, including the 24-hour boundary');
expect(!str_contains($html, 'Hidden past event'), 'Inactive past events are not shown');
expect(str_contains($past_html, 'photo.jpg') && str_contains($past_html, 'class="gallery"'), 'Past descriptions render images and galleries');
expect(str_contains($past_html, '[other]'), 'Other shortcodes are not executed in descriptions');
expect(!str_contains($past_html, 'BUY TICKETS') && !str_contains($past_html, 'rsvp-btn-') && !str_contains($past_html, '123 Secret Street'), 'Past events do not expose ticket controls, RSVP controls or private notes');
$wpdb->events = array($wpdb->events[0]);
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'No upcoming events scheduled.') && str_contains($html, 'Older past event'), 'Past events remain visible when there are no upcoming events');
$wpdb->events = array(array_merge($event, array('description' => '[gallery ids="1,2"]')));
expect(str_contains($shortcodes['mmgr_upcoming_events'](array()), 'class="gallery"'), 'Upcoming widget renders galleries');
expect(str_contains(mmgr_render_event_tickets_page($paid, 5), 'class="gallery"'), 'Ticket page renders galleries');
$wpdb->events = array($event, $plain_event);

// Buy Tickets page
$_GET['tickets'] = '5';
$current_member = $unpaid;
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'Halloween Party') && str_contains($html, 'Main Hall'), 'Ticket page shows event info');
expect(str_contains($html, 'Membership fee (Single)') && str_contains($html, '$170.00'), 'Ticket page shows membership + ticket total for unpaid member');
expect(str_contains($html, 'Cash in Person') && str_contains($html, 'pay@example.com'), 'Enabled payment options shown');
expect(str_contains($html, '&lt;b&gt;No refunds&lt;/b&gt;'), 'Ticket instructions are escaped');
expect(!str_contains($html, '123 Secret Street'), 'Private note is not exposed on the payment page');

$current_member = $paid;
$html = $shortcodes['mmgr_member_events']();
expect(!str_contains($html, 'Membership fee (') && str_contains($html, '$35.50'), 'Paid member sees ticket price only');

$wpdb->events[0]['ticket_pay_cash'] = 0;
$html = $shortcodes['mmgr_member_events']();
expect(!str_contains($html, 'Cash in Person') && str_contains($html, 'Email Money Transfer'), 'Disabled payment option hidden');
$wpdb->events[0]['ticket_pay_etransfer'] = 0;
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'contact us to arrange payment'), 'Fallback shown when no payment option enabled');

$current_member = $youth;
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'not available for your membership level'), 'Unpriced level cannot buy');

$_GET['tickets'] = '6';
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'Tickets are not available for this event'), 'Non-ticketed event has no ticket page');

// Admin-assigned paid tickets and digital card display.
$wpdb->events = array(
    $event,
    array_merge($event, array('id' => 11, 'event_name' => '<script>alert(1)</script>', 'event_date' => '2026-10-11', 'ticket_paid_holder_note' => 'Bring your costume')),
    array_merge($event, array('id' => 12, 'event_date' => '2000-01-01')),
    array_merge($event, array('id' => 13, 'active' => 0)),
    array_merge($event, array('id' => 14, 'event_name' => 'Same-day event without ticket', 'event_date' => '2026-10-11', 'tickets_enabled' => 0)),
    $plain_event,
);
expect(mmgr_save_member_paid_tickets(8, array('5', '11', '5')), 'Admin can assign multiple paid tickets');
expect(count($wpdb->tickets[8]) === 2, 'Duplicate IDs create one ticket per event');
expect(count($wpdb->rsvps[8]) === 2, 'Paid ticket assignments automatically add members to Going');
expect($wpdb->tickets[8][5]['created_by'] === 3, 'Ticket assignment records the administrator');
$today_tickets = mmgr_get_member_today_event_ticket_statuses(8);
expect(count($today_tickets) === 2, 'Check-in statuses include only active events on the current date');
expect((int) $today_tickets[0]['id'] === 11 && $today_tickets[0]['paid_ticket_id'] === 1, 'Paid ticket for today is reported');
expect((int) $today_tickets[1]['id'] === 14 && $today_tickets[1]['paid_ticket_id'] === null, 'Today event without a paid ticket is reported');
expect(mmgr_get_member_today_event_ticket_statuses(7)[0]['paid_ticket_id'] === null, 'Another member has no paid ticket for today');
$current_member = $paid;
unset($_GET['tickets']);
$html = $shortcodes['mmgr_upcoming_events'](array());
expect(substr_count($html, 'YOU ARE GOING') === 4 && !str_contains($html, 'BUY TICKETS'), 'Widget shows paid ticket status at the top and bottom');
$html = $shortcodes['mmgr_member_events']();
expect(substr_count($html, 'YOU ARE GOING') === 4 && !str_contains($html, 'BUY TICKETS'), 'Events page shows paid ticket status at the top and bottom');
expect(preg_match_all('/>\s*✅ Going – Remove Me\s*<\/button>/', $html) === 4, 'Paid ticket holders also have Going RSVP state');
expect(substr_count($html, '👥 Going (1)') === 2 && str_contains($html, 'Member 8'), 'Paid ticket holders appear in event Going lists');
expect(str_contains(mmgr_render_buy_tickets_button($event, $unpaid), 'BUY TICKETS'), 'Another member still sees BUY TICKETS');
expect(!mmgr_member_has_paid_event_ticket(0, 5), 'Missing member cannot have a paid ticket');
$writes = $wpdb->writes;
expect(mmgr_save_member_paid_tickets(8, array('5', '11')), 'Resaving existing tickets succeeds');
expect($wpdb->writes === $writes, 'Resaving paid selections does not create duplicates');
foreach (array(array('12'), array('13'), array('6'), array('999'), array('5 OR 1=1'), array(array('5')), '5') as $invalid) {
    expect(!mmgr_save_member_paid_tickets(8, $invalid), 'Invalid or unavailable selection is rejected');
}
expect($wpdb->writes === $writes, 'Rejected selections do not modify paid tickets');
$can_manage = false;
expect(!mmgr_save_member_paid_tickets(8, array('5')), 'Members cannot grant themselves paid tickets');
$can_manage = true;
$html = mmgr_render_member_paid_events($paid);
expect(substr_count($html, 'ADMIT TWO') === 2 && str_contains($html, 'mmgr-event-ticket'), 'Couple account gets ticket-style ADMIT TWO cards');
$wpdb->tickets[8][5]['reserved_amount'] = '25.50';
$wpdb->events[0]['ticket_reserved_holder_note'] = 'Cash at door <script>unsafe</script>';
$reserved_html = mmgr_render_member_paid_events($paid);
expect(str_contains($reserved_html, 'RESERVED — $25.50 DUE') &&
    str_contains($reserved_html, 'Cash at door &lt;script&gt;unsafe&lt;/script&gt;') &&
    !str_contains($reserved_html, '123 Secret Street'), 'Reserved ticket displays the due amount and escaped reservation note, not the paid-holder note');
$wpdb->events[0]['ticket_reserved_holder_note'] = null;
expect(str_contains(mmgr_render_member_paid_events($paid), mmgr_default_reserved_ticket_note()),
    'Reserved tickets use the default note when no event-specific note exists');
unset($wpdb->tickets[8][5]['reserved_amount']);
expect(!str_contains($html, 'border:1px solid #b7dfca'), 'Paid tickets no longer use the green rounded border');
foreach (array('Single', 'Single Female', '', '  COUPLES  ') as $level) {
    $ticket_member = $paid;
    $ticket_member['level'] = $level;
    expect(str_contains(mmgr_render_member_paid_events($ticket_member), $level === '  COUPLES  ' ? 'ADMIT TWO' : 'ADMIT ONE'),
        'Admission label follows the account type: ' . $level);
}
$options['mmgr_ticket_top_image_id'] = 21;
$options['mmgr_ticket_bottom_image_id'] = 22;
$artwork_html = mmgr_render_member_paid_events($paid);
expect(substr_count($artwork_html, 'mmgr-ticket-top-image') === 2 && substr_count($artwork_html, 'mmgr-ticket-bottom-image') === 2,
    'Each paid ticket displays both configured artwork images');
expect(str_contains($artwork_html, 'ticket-21.png?label=&quot;art&quot;&amp;size=full'),
    'Ticket artwork URL is escaped');
expect(preg_match('/ticket-21.*ADMIT TWO.*Bring your costume.*ticket-22/s', $artwork_html) === 1,
    'Top and bottom artwork surround admission and private event details');
$options['mmgr_ticket_bottom_image_id'] = 0;
expect(!str_contains(mmgr_render_member_paid_events($paid), 'mmgr-ticket-bottom-image') &&
    str_contains(mmgr_render_member_paid_events($paid), 'mmgr-ticket-top-image'), 'Artwork can be removed independently');
$options['mmgr_ticket_top_image_id'] = 99;
expect(!str_contains(mmgr_render_member_paid_events($paid), 'mmgr-ticket-top-image'),
    'Unavailable attachment falls back to the default ticket edge');
unset($options['mmgr_ticket_top_image_id'], $options['mmgr_ticket_bottom_image_id']);
expect(str_contains($html, 'Your upcoming events') && substr_count($html, '>PAID</span>') === 2, 'Paid ticket cards have heading and PAID badges');
expect(str_contains($html, 'October 11, 2026') && str_contains($html, '8:00 PM'), 'Cards include event date and start time');
expect(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'Paid event titles are escaped');
expect(strpos($html, 'October 11, 2026') < strpos($html, 'October 31, 2099'), 'Paid tickets appear in chronological order');
expect(substr_count($html, 'mmgr-paid-ticket-holder-note') === 2, 'Each paid ticket displays its own note');
expect(preg_match('/Bring your costume.*Halloween Party.*123 Secret Street/s', $html) === 1, 'Notes are attached to the matching event cards');
expect(str_contains($html, "123 Secret Street<br />\n&lt;script&gt;"), 'Private note preserves line breaks and escapes markup');
expect(!str_contains(mmgr_render_member_paid_events($unpaid), '123 Secret Street'), 'Non-holder cannot see a private note');
expect(!str_contains(mmgr_render_member_paid_events($youth), '123 Secret Street'), 'Paid membership alone does not reveal a private note');
foreach (array('', '   ', null) as $blank_note) {
    $wpdb->events[0]['ticket_paid_holder_note'] = $blank_note;
    expect(substr_count(mmgr_render_member_paid_events($paid), 'mmgr-paid-ticket-holder-note') === 1, 'Blank private notes have no note container');
}
$wpdb->events[0]['ticket_paid_holder_note'] = 'Updated private address';
expect(str_contains(mmgr_render_member_paid_events($paid), 'Updated private address'), 'Existing paid ticket holders see event note edits');
$wpdb->events[0]['ticket_paid_holder_note'] = $event['ticket_paid_holder_note'];
expect(str_contains(mmgr_render_member_paid_events($unpaid), 'No prepaid event tickets yet.'), 'Another member cannot see assigned tickets');
expect(mmgr_render_member_paid_events(null) === '', 'Visitors cannot see paid ticket cards');
$wpdb->events[0]['tickets_enabled'] = 0;
expect(str_contains(mmgr_render_member_paid_events($paid), 'Halloween Party'), 'Paid tickets remain visible when sales close');
expect(str_contains(mmgr_render_buy_tickets_button($wpdb->events[0], $paid), 'YOU ARE GOING'), 'Paid ticket status remains visible after sales close');
$wpdb->tickets[8][12] = array('event_id' => 12);
$wpdb->tickets[8][13] = array('event_id' => 13);
expect(count(mmgr_get_member_paid_events(8)) === 2, 'Past and inactive paid events are hidden');
expect(mmgr_save_member_paid_tickets(8, array('11')), 'Admin can remove a paid ticket after sales close');
expect(!isset($wpdb->tickets[8][5]) && isset($wpdb->tickets[8][12], $wpdb->tickets[8][13]), 'Removing upcoming tickets retains historical and inactive assignments');
expect(isset($wpdb->rsvps[8][5]), 'Removing payment does not remove Going RSVP');
expect(!str_contains(mmgr_render_member_paid_events($paid), '123 Secret Street'), 'Revocation hides the note despite paid membership and remaining RSVP');
$wpdb->write_fails = true;
expect(!mmgr_save_member_paid_tickets(8, array()), 'Failed ticket removal reports failure');
$wpdb->write_fails = false;
expect(mmgr_save_member_paid_tickets(8, array()), 'Empty selection removes remaining editable tickets');
$wpdb->write_fails = true;
expect(!mmgr_save_member_paid_tickets(8, array('11')), 'Failed ticket insertion reports failure');
$wpdb->write_fails = false;
$wpdb->rsvp_write_fails = true;
unset($wpdb->rsvps[8][11]);
expect(!mmgr_save_member_paid_tickets(8, array('11')), 'Failed automatic RSVP reports failure');
$wpdb->rsvp_write_fails = false;
expect(mmgr_save_member_paid_tickets(8, array('11')), 'Resaving repairs a missing RSVP for an existing paid ticket');
expect(isset($wpdb->rsvps[8][11]), 'Repaired paid ticket holder is Going');

// Upgrade existing paid tickets, preserving manual RSVPs and historical records.
$wpdb->events[0]['tickets_enabled'] = 1;
$wpdb->tickets[8][5] = array('created_at' => '2026-10-01 12:00:00');
$wpdb->rsvps[8][11] = array('created_at' => '2026-09-01 12:00:00');
unset($wpdb->rsvps[8][5]);
$wpdb->write_fails = true;
mmgr_backfill_paid_ticket_rsvps();
expect(empty($options['mmgr_paid_ticket_rsvps_backfilled']), 'Failed backfill can retry');
$wpdb->write_fails = false;
mmgr_backfill_paid_ticket_rsvps();
expect($wpdb->rsvps[8][5]['created_at'] === '2026-10-01 12:00:00', 'Existing paid tickets are added to Going on upgrade');
expect($wpdb->rsvps[8][11]['created_at'] === '2026-09-01 12:00:00', 'Backfill preserves existing RSVP timestamps');
expect(!isset($wpdb->rsvps[8][12]) && !isset($wpdb->rsvps[8][13]), 'Backfill does not add past or inactive events');
$runs = $wpdb->backfill_runs;
mmgr_backfill_paid_ticket_rsvps();
expect($wpdb->backfill_runs === $runs, 'Successful backfill runs only once');

// Capacity uses admissions, not purchases or RSVPs.
$wpdb->tickets = array(8 => array(5 => array('created_at' => current_time('mysql'))));
$wpdb->rsvps[9][5] = array('created_at' => current_time('mysql'));
$wpdb->events = array(array_merge($event, array('ticket_limit' => 3)));
$limited = $wpdb->events[0];
expect(mmgr_event_has_ticket_capacity($limited, $unpaid), 'A single can use the final place after a couple');
expect(!mmgr_event_has_ticket_capacity($limited, $paid), 'A couple needs two remaining places');
expect(mmgr_event_has_ticket_capacity(array_merge($limited, array('ticket_limit' => 0)), $paid), 'Zero capacity setting means unlimited');
expect(mmgr_event_has_ticket_capacity($limited, array_merge($paid, array('vip' => 1))), 'VIP capacity exemption applies even without two remaining places');
expect(mmgr_save_member_paid_tickets(7, array('5')), 'Admin can assign the final available single ticket');
expect(!mmgr_save_member_paid_tickets(9, array('5')), 'Admin cannot assign above the capacity');
expect(!isset($wpdb->tickets[9][5]), 'Rejected over-capacity assignment does not create a ticket');
$current_member = $expired;
unset($_GET['tickets']);
$html = $shortcodes['mmgr_upcoming_events'](array());
expect(str_contains($html, 'SOLD OUT') && !str_contains($html, 'BUY TICKETS'), 'Dashboard replaces buy link at exactly the limit');
$html = $shortcodes['mmgr_member_events']();
expect(str_contains($html, 'SOLD OUT') && !str_contains($html, 'BUY TICKETS'), 'Events page replaces buy link at exactly the limit');
$html = mmgr_render_event_tickets_page($expired, 5);
expect(str_contains($html, 'SOLD OUT') && !str_contains($html, 'pay@example.com') && !str_contains($html, 'Cash in Person'), 'Direct sold-out ticket links hide payment instructions');
expect(str_contains(mmgr_render_buy_tickets_button($limited, $paid), 'YOU ARE GOING'), 'Existing ticket remains valid at capacity');
$wpdb->tickets[7][5]['vip_grant'] = 1;
$wpdb->events[0]['vip_grant'] = 1;
expect(str_contains(mmgr_render_member_paid_events($unpaid), "VIP COMP'D"), 'Automatic complimentary ticket cards identify VIP access');
$wpdb->events[0]['vip_grant'] = 0;
expect(mmgr_save_member_paid_tickets(7, array()), 'Admin can free a manually assigned place');
expect(mmgr_event_has_ticket_capacity($limited, $expired), 'Removing a ticket reopens availability');
expect(mmgr_save_member_paid_tickets(9, array('5')), 'A reopened place can be assigned');
$wpdb->events[0]['ticket_limit'] = 1;
expect(!mmgr_event_has_ticket_capacity($wpdb->events[0], $youth), 'Lowering limit below existing admissions leaves event sold out');

// Category limits count tickets, independently of other categories and RSVPs.
$man = array_merge($unpaid, array('sex' => 'Male'));
$other_man = array_merge($expired, array('sex' => 'Male'));
$lady = array_merge($youth, array('level' => 'Single', 'sex' => 'Female'));
$tg_nb = array_merge($youth, array('level' => 'Single', 'sex' => 'TG / CD'));
$couple = $paid;
$wpdb->members = array(7 => $man, 8 => $couple, 9 => $other_man, 10 => $lady);
$wpdb->tickets = array(7 => array(5 => array()), 8 => array(5 => array()));
$wpdb->events = array(array_merge($event, array(
    'ticket_limit_single_men' => 1, 'ticket_limit_single_ladies' => 1, 'ticket_limit_couples' => 1,
)));
$limited = $wpdb->events[0];
expect(!mmgr_event_has_ticket_capacity($limited, $other_man), 'A single-man ticket cap counts existing paid tickets');
expect(mmgr_event_has_ticket_capacity($limited, $lady), 'A full single-men category does not close single-ladies sales');
expect(mmgr_ticket_member_category($tg_nb) === 'single_ladies' && mmgr_event_has_ticket_capacity($limited, $tg_nb),
    'TG / CD members share single-ladies ticket capacity');
expect(str_contains(mmgr_render_event_tickets_page($lady, 5), 'not reserved until staff confirms your ticket'), 'Limited event warns that payment instructions do not reserve a place');
expect(!mmgr_event_has_ticket_capacity($limited, $couple), 'One couple ticket reaches a limit of one couple');
expect(mmgr_event_has_ticket_capacity($limited, array_merge($other_man, array('vip' => 1))), 'VIP exemption also applies to category limits');
expect(!mmgr_save_member_paid_tickets(9, array('5')), 'Admin cannot assign a ticket above its category limit');
expect(str_contains($wpdb->category_query, 'FOR UPDATE'), 'Category counts use a locking read during assignment');
$html = mmgr_render_buy_tickets_button($limited, $other_man);
expect(str_contains($html, 'Max single men tickets sold at this time') && !str_contains($html, 'BUY TICKETS'), 'Full category replaces the buy button');
$html = mmgr_render_event_tickets_page($other_man, 5);
expect(str_contains($html, 'Max single men tickets sold at this time') && !str_contains($html, 'pay@example.com') && !str_contains($html, 'Cash in Person'), 'Direct links hide payment instructions for a full category');
expect(mmgr_save_member_paid_tickets(10, array('5')), 'A different category can still receive a ticket');
expect(str_contains(mmgr_render_buy_tickets_button($limited, $lady), 'YOU ARE GOING'), 'Existing ticket remains visible when its category fills');
expect(!mmgr_event_has_ticket_capacity($limited, array_merge($lady, array('id' => 11))), 'Single-ladies limit is enforced');
expect(!mmgr_event_has_ticket_capacity($limited, $tg_nb), 'TG / CD members count toward the single-ladies ticket limit');
unset($wpdb->tickets[7][5]);
expect(mmgr_event_has_ticket_capacity($limited, $other_man), 'Removing a ticket reopens its category');
expect(mmgr_event_has_ticket_capacity(array_merge($limited, array('ticket_limit_couples' => 0)), $couple), 'Zero category limit is unlimited');
$wpdb->category_query_fails = true;
try {
    mmgr_event_has_ticket_capacity($limited, $other_man);
    expect(false, 'Category query errors must not allow sales');
} catch (RuntimeException $e) {
    expect(str_contains($e->getMessage(), 'availability'), 'Category query errors are surfaced');
}
$wpdb->category_query_fails = false;

// Ten couples consume the couples category and two admissions each, never split
// into five single men and five single ladies.
$couple_tickets = array();
for ($id = 20; $id < 30; $id++) {
    $wpdb->members[$id] = array_merge($couple, array('id' => $id));
    $couple_tickets[$id] = array(5 => array());
}
$wpdb->tickets = $couple_tickets;
$couple_category_limited = array_merge($event, array(
    'ticket_limit' => 100,
    'ticket_limit_single_men' => 5,
    'ticket_limit_single_ladies' => 5,
    'ticket_limit_couples' => 10,
));
expect(mmgr_event_has_ticket_capacity($couple_category_limited, $man), 'Couples do not consume single-men category capacity');
expect(mmgr_event_has_ticket_capacity($couple_category_limited, $lady), 'Couples do not consume single-ladies category capacity');
expect(!mmgr_event_has_ticket_capacity($couple_category_limited, array_merge($couple, array('id' => 30))), 'Ten couples reach the couples category limit');

// Blank or zero category limits are unlimited only within that category.
// The separate total people limit remains enforced.
$total_limited = array_merge($event, array(
    'ticket_limit' => 20,
    'ticket_limit_single_men' => 0,
    'ticket_limit_single_ladies' => 0,
    'ticket_limit_couples' => 0,
));
expect(!mmgr_event_has_ticket_capacity($total_limited, array_merge($couple, array('id' => 30))), 'Unlimited categories still stop at the total people limit');

// Event advertisements and paid-holder details remain visible for 24 hours after start.
$wpdb->events = array(
    array_merge($event, array('id' => 20, 'event_name' => 'Evening event', 'event_date' => '2026-10-10', 'start_time' => '20:00:00')),
    array_merge($event, array('id' => 21, 'event_name' => 'No time event', 'event_date' => '2026-10-10', 'start_time' => null)),
    array_merge($event, array('id' => 22, 'event_name' => 'Inactive event', 'event_date' => '2026-10-10', 'active' => 0)),
);
$wpdb->tickets[8] = array_fill_keys(array(20, 21, 22), array('created_at' => '2026-10-01 12:00:00'));
$current_member = $paid;
$wpdb->event_table_exists = true;
$local_time = '2026-10-10 23:59:59';
unset($_GET['tickets']);
expect(str_contains($shortcodes['mmgr_member_events'](), 'Evening event'), 'Event remains listed late on its event day');
$local_time = '2026-10-11 19:59:59';
expect(str_contains($shortcodes['mmgr_upcoming_events'](array()), 'Evening event'), 'Footer event remains visible just before 24 hours');
expect(str_contains($shortcodes['mmgr_member_events'](), 'Evening event'), 'Events page remains visible just before 24 hours');
expect(str_contains(mmgr_get_portal_navigation('events', $paid), 'id="mmgr-stat-events-mobile" class="mmgr-nav-stat-count">2</span>'), 'Initial navigation count includes recently started events');
mmgr_ajax_get_nav_stats();
expect($GLOBALS['json_response']['events'] === 2, 'Refreshed navigation count includes recently started events');
expect(str_contains(mmgr_render_event_tickets_page($paid, 20), 'YOU ARE GOING'), 'Ticket page remains accessible just before 24 hours');
$html = mmgr_render_member_paid_events($paid);
expect(str_contains($html, 'Evening event') && str_contains($html, '123 Secret Street'), 'Paid holder retains the private venue details just before 24 hours');
expect(!str_contains($html, 'Inactive event'), 'Inactive events remain hidden');
expect(!str_contains(mmgr_render_member_paid_events($unpaid), '123 Secret Street'), 'Venue details remain private during the extended window');
$local_time = '2026-10-11 20:00:00';
expect(!str_contains($shortcodes['mmgr_upcoming_events'](array()), 'Evening event'), 'Footer event expires exactly 24 hours after start');
$html = $shortcodes['mmgr_member_events']();
expect(!str_contains(strstr($html, '<section class="mmgr-past-events"', true), 'Evening event') && str_contains(strstr($html, '<section class="mmgr-past-events"'), 'Evening event'), 'Events page moves the event to Past Events exactly 24 hours after start');
expect(str_contains(mmgr_get_portal_navigation('events', $paid), 'id="mmgr-stat-events-mobile" class="mmgr-nav-stat-count">1</span>'), 'Initial navigation count excludes expired events');
mmgr_ajax_get_nav_stats();
expect($GLOBALS['json_response']['events'] === 1, 'Refreshed navigation count excludes expired events');
expect(str_contains(mmgr_render_event_tickets_page($paid, 20), 'Tickets are not available for this event'), 'Ticket page expires exactly 24 hours after start');
expect(!str_contains(mmgr_render_member_paid_events($paid), 'Evening event'), 'Paid-holder notice expires exactly 24 hours after start');
expect(str_contains(mmgr_render_member_paid_events($paid), 'No time event'), 'Event without a start time remains visible the following evening');
$local_time = '2026-10-12 00:00:00';
expect(!str_contains(mmgr_render_member_paid_events($paid), 'No time event'), 'Event without a start time expires after the following day');

echo "\nResults: $passed passed, 0 failed\n";

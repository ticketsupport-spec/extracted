<?php
// Run with: php tests/test-event-ticket-summary.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$passed = 0;
function expect($condition, $description) {
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    $passed++;
    echo "PASS: $description\n";
}
function add_action($hook, $callback) {}
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_textarea($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function admin_url($path) { return 'https://example.com/wp-admin/' . $path; }
function wp_nonce_url($url, $action) { return $url; }
function wp_nonce_field($action, $name) {}
function wp_editor($content, $id, $settings) {}
function checked($value, $expected) {}
function wp_timezone_string() { return 'UTC'; }
function current_time($format) { return '2026-03-08 12:00:00'; }
function mmgr_ensure_event_ticket_checkins_table() { return true; }
function mmgr_ensure_checkin_scans_table() { return true; }

class SummaryDatabase {
    public $prefix = 'wp_';
    public $groups = array();
    public $summary_queries = 0;
    public $roster_queries = 0;
    public $attendees = array();
    public $events = array();
    public $last_error = '';
    public $roster_error = false;
    public function get_var($query) {
        return str_contains($query, 'membership_account_transactions') ? 'wp_membership_account_transactions' : 'wp_membership_events';
    }
    public function get_results($query, $format = null) {
        if (str_contains($query, 'AS ticket_activity')) {
            $this->roster_queries++;
            $this->last_error = $this->roster_error ? 'Database error' : '';
            expect(str_contains($query, 'membership_event_rsvps') && str_contains($query, 'UNION'), 'Roster combines RSVPs and ticket holders without duplicates');
            expect(str_contains($query, "a.activity IN ('ticket_sale', 'ticket_comp', 'ticket_removed')") && str_contains($query, 'a.created_at >= t.created_at'), 'Ticket status comes from current ticket activity');
            expect(str_contains($query, 'a.payment_method') && str_contains($query, 'AS ticket_payment_method'), 'Roster loads the payment method for the current ticket');
            expect(str_contains($query, 'membership_event_ticket_checkins') &&
                str_contains($query, 'c.ticket_id = t.id') && str_contains($query, 'c.event_id = p.event_id') &&
                str_contains($query, 'AS ticket_used') && str_contains($query, 'AS ticket_scan_method'),
                'Ticket use is recorded against the specific ticket and event');
            return $this->attendees;
        }
        if (str_contains($query, 'membership_member_event_tickets')) {
            $this->summary_queries++;
            expect(str_contains($query, 'COUNT(*) AS ticket_count'), 'Counts paid ticket records');
            expect(str_contains($query, 'LEFT JOIN wp_memberships m ON m.id = t.member_id'), 'Preserves tickets with missing member details');
            expect(str_contains($query, 'GROUP BY t.event_id, m.level, m.sex'), 'Groups all event summaries in one query');
            expect(!str_contains($query, 'membership_event_rsvps') && !str_contains($query, 'm.paid'), 'Does not count RSVPs or filter by membership payment');
            return $this->groups;
        }
        if (str_contains($query, 'FROM wp_membership_events')) {
            return $this->events;
        }
        return array();
    }
}

require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
$wpdb = new SummaryDatabase();
expect(mmgr_get_event_ticket_sales_summaries() === array(), 'No paid tickets gives an empty summary');
$wpdb->groups = array(
    array('event_id' => 5, 'level' => 'Single', 'sex' => 'Male', 'ticket_count' => '3'),
    array('event_id' => 5, 'level' => 'Single', 'sex' => 'Female', 'ticket_count' => '2'),
    array('event_id' => 5, 'level' => 'Single', 'sex' => 'TG / CD', 'ticket_count' => '2'),
    array('event_id' => 5, 'level' => 'Couple', 'sex' => 'Male', 'ticket_count' => '4'),
    array('event_id' => 5, 'level' => ' COUPLES ', 'sex' => 'Female', 'ticket_count' => '1'),
    array('event_id' => 5, 'level' => 'Single Male', 'sex' => '', 'ticket_count' => '1'),
    array('event_id' => 5, 'level' => 'Female', 'sex' => null, 'ticket_count' => '1'),
    array('event_id' => 5, 'level' => null, 'sex' => null, 'ticket_count' => '1'),
    array('event_id' => 5, 'level' => 'Single', 'sex' => 'Other', 'ticket_count' => '1'),
    array('event_id' => 6, 'level' => 'Couple', 'sex' => '', 'ticket_count' => '1'),
);
$summaries = mmgr_get_event_ticket_sales_summaries();
expect($summaries[5] === array('total' => 21, 'single_men' => 4, 'single_ladies' => 5, 'couples' => 5, 'other' => 2), 'TG / CD tickets share the single-ladies category and couples count twice in the total');
expect($summaries[6]['total'] === 2 && $summaries[6]['couples'] === 1, 'Events have independent summaries');
expect(!isset($summaries[7]), 'Events without paid tickets have no sales');

$wpdb->events = array(
    array('id' => 5, 'event_name' => 'Party <test>', 'event_date' => '2099-10-31', 'active' => 1, 'tickets_enabled' => 1),
    array('id' => 7, 'event_name' => 'No sales', 'event_date' => '2099-11-01', 'active' => 0, 'tickets_enabled' => 0),
    array('id' => 8, 'event_name' => 'Past event', 'event_date' => '2026-03-07', 'active' => 0, 'tickets_enabled' => 0),
    array('id' => 9, 'event_name' => 'Today', 'event_date' => '2026-03-08', 'active' => 1, 'tickets_enabled' => 1),
);
$wpdb->attendees = array(
    array('event_id' => 5, 'member_id' => 1, 'name' => '', 'first_name' => 'Alice', 'last_name' => '<Smith>',
        'partner_name' => '', 'partner_first_name' => 'Bob', 'partner_last_name' => 'Smith', 'sex' => 'Female',
        'partner_sex' => 'Male', 'level' => 'Couple', 'vip' => 1, 'ticket_id' => 10, 'vip_grant' => 0,
        'ticket_activity' => 'ticket_sale', 'fetlife_name' => '<alias>', 'ticket_used' => 1, 'ticket_scan_method' => 'qr'),
    array('event_id' => 5, 'member_id' => 2, 'name' => 'Comp Person', 'first_name' => '', 'last_name' => '',
        'partner_name' => '', 'partner_first_name' => '', 'partner_last_name' => '', 'sex' => '', 'partner_sex' => '',
        'level' => 'Single', 'vip' => 0, 'ticket_id' => 11, 'vip_grant' => 0, 'ticket_activity' => 'ticket_comp', 'fetlife_name' => '', 'ticket_used' => 0),
    array('event_id' => 5, 'member_id' => 3, 'name' => 'RSVP Person', 'first_name' => '', 'last_name' => '',
        'partner_name' => '', 'partner_first_name' => '', 'partner_last_name' => '', 'sex' => 'Non-binary', 'partner_sex' => '',
        'level' => 'Single', 'vip' => 0, 'ticket_id' => null, 'vip_grant' => null, 'ticket_activity' => null, 'fetlife_name' => '', 'ticket_used' => 0),
    array('event_id' => 5, 'member_id' => 4, 'name' => 'Legacy Person', 'first_name' => '', 'last_name' => '',
        'partner_name' => '', 'partner_first_name' => '', 'partner_last_name' => '', 'sex' => '', 'partner_sex' => '',
        'level' => 'Single', 'vip' => 0, 'ticket_id' => 12, 'vip_grant' => 0, 'ticket_activity' => null, 'fetlife_name' => ''),
    array('event_id' => 5, 'member_id' => 5, 'name' => 'Automatic VIP', 'first_name' => '', 'last_name' => '',
        'partner_name' => '', 'partner_first_name' => '', 'partner_last_name' => '', 'sex' => '', 'partner_sex' => '',
        'level' => 'Single', 'vip' => 1, 'ticket_id' => 13, 'vip_grant' => 1, 'ticket_activity' => null, 'fetlife_name' => ''),
);
foreach (array(
    array(8, 6, 'Reserved no-show', 14, '25.00', null, null, 0, 0),
    array(8, 7, 'Paid no-show', 15, null, 'ticket_sale', 'Admin', 0, 0),
    array(8, 8, 'Cash attendee', 16, null, 'ticket_sale', 'Cash', 0, 1),
    array(8, 9, 'Comp no-show', 17, null, 'ticket_comp', 'COMP', 0, 0),
    array(8, 10, 'Comp attendee', 18, null, 'ticket_comp', 'COMP', 0, 1),
    array(8, 11, 'Legacy no-show', 19, null, null, null, 0, 0),
    array(8, 12, 'VIP comp no-show', 20, null, 'ticket_sale', 'Cash', 1, 0),
    array(9, 13, 'Today reservation', 21, '0.00', null, null, 0, 0),
) as $row) {
    $wpdb->attendees[] = array(
        'event_id' => $row[0], 'member_id' => $row[1], 'name' => $row[2],
        'level' => 'Single', 'ticket_id' => $row[3], 'reserved_amount' => $row[4],
        'ticket_activity' => $row[5], 'ticket_payment_method' => $row[6], 'vip_grant' => $row[7],
        'ticket_used' => $row[8], 'ticket_scan_method' => 'manual',
    );
}
foreach (array(array(14, 'Paid member check-in', null), array(15, 'Reserved member check-in', '25.00')) as $row) {
    $wpdb->attendees[] = array(
        'event_id' => 8, 'member_id' => $row[0], 'name' => $row[1], 'level' => 'Single', 'ticket_id' => $row[0] + 10,
        'reserved_amount' => $row[2], 'ticket_activity' => 'ticket_sale', 'ticket_payment_method' => 'Admin',
        'vip_grant' => 0, 'ticket_used' => 0, 'membership_checkin' => 1,
    );
}
$queries_before = $wpdb->summary_queries;
ob_start();
require __DIR__ . '/../membership-manager-qr/includes/admin/events-page.php';
$html = ob_get_clean();
expect($wpdb->summary_queries === $queries_before + 1, 'Admin listing loads summaries once, not once per event');
expect(str_contains($html, '<th>Tickets Assigned (including reservations)</th>'), 'Admin events list identifies reservations in ticket totals');
expect(str_contains($html, 'name="ticket_limit"') && str_contains($html, 'Couples use two places'),
    'Admin event editor exposes a people-based capacity setting');
expect(str_contains($html, 'Total: 21') && str_contains($html, 'Single men: 4') && str_contains($html, 'Single ladies: 5') && str_contains($html, 'Couples: 5'), 'Admin shows total and all requested categories');
expect(str_contains($html, 'Other / unspecified: 2'), 'Unclassified tickets remain visible in the breakdown');
expect(str_contains($html, 'Total: 0') && str_contains($html, 'Single men: 0') && str_contains($html, 'Single ladies: 0') && str_contains($html, 'Couples: 0'), 'Events without sales show zeros even when ticket sales are disabled');
expect(str_contains($html, 'A total of 21 people are coming.'), 'Shows the total number of attendees with couples counted twice');
expect(str_contains($html, 'Party &lt;test&gt;') && !str_contains($html, 'Party <test>'), 'Event names remain escaped');
expect($wpdb->roster_queries === 1, 'Admin loads all attendee lists in one query');
expect(str_contains($html, 'data-dialog="mmgr-attendees-5"') && str_contains($html, '<dialog id="mmgr-attendees-5"'), 'Event button opens its own attendee dialog');
expect(str_contains($html, 'Alice &lt;Smith&gt; (&lt;alias&gt;) — Female<br>Bob Smith — Male<br><strong>VIP</strong></td><td>Paid</td><td>TICKET USED'), 'Couple names, alias, sexes, VIP, paid and event check-in are displayed and escaped');
expect(str_contains($html, 'Comp Person — Not specified</td><td>COMP&#039;D</td><td>Not checked in yet') && str_contains($html, 'Automatic VIP — Not specified<br><strong>VIP</strong></td><td>COMP&#039;D'), 'Manual and automatic VIP comps are displayed');
expect(str_contains($html, 'RSVP Person — Non-binary</td><td>RSVP only — no ticket</td><td>No event check-in'), 'An RSVP without a ticket cannot be marked as checked in to the event');
expect(str_contains($html, '<th>Event check-in</th>') && str_contains($html, 'may include unrecorded admissions') && !str_contains($html, '<th>Ticket use</th>'), 'Dialog explains event check-in and its limitations');
expect(str_contains($html, 'Legacy Person — Not specified</td><td>Ticket — payment status unknown'), 'Legacy ticket status is not guessed');
expect(str_contains($html, 'Reserved no-show — Not specified</td><td>RESERVED — $25.00 DUE</td><td style="color:#b00020;font-weight:bold;">No show'), 'Past unpaid reservations without event check-in are bold red');
expect(str_contains($html, 'Paid no-show — Not specified</td><td>Paid</td><td style="color:#ad1457;font-weight:bold;">No show'), 'Past purchased tickets without event check-in are bold pink');
expect(str_contains($html, 'Cash attendee — Not specified</td><td>Paid cash</td><td>TICKET USED'), 'Cash settlement and event check-in are displayed separately');
expect(str_contains($html, 'Comp no-show — Not specified</td><td>COMP&#039;D</td><td>No show') && str_contains($html, 'Comp attendee — Not specified</td><td>COMP&#039;D</td><td>TICKET USED'), 'Comp arrivals and no-shows are distinguishable');
expect(str_contains($html, 'Paid member check-in — Not specified</td><td>Paid</td><td>TICKET USED</td><td>Checked in'), 'A paid ticket holder checked in by staff that day has used the ticket');
expect(str_contains($html, 'Reserved member check-in — Not specified</td><td>RESERVED — $25.00 DUE</td><td style="color:#b00020;font-weight:bold;">No show'), 'A membership check-in does not use an unpaid reservation');
expect(str_contains($html, 'VIP comp no-show — Not specified</td><td>COMP&#039;D</td><td>No show') && str_contains($html, 'Legacy no-show — Not specified</td><td>Ticket — payment status unknown</td><td>No show'), 'VIP comps and unknown payment statuses are not marked as purchased');
expect(str_contains($html, 'Today reservation — Not specified</td><td>RESERVED — $0.00 DUE</td><td>Not checked in yet'), 'Today is not prematurely marked as a no-show');
expect(str_contains($html, 'No attendees yet.'), 'Empty events have an empty-state message');

$wpdb->roster_error = true;
ob_start();
require __DIR__ . '/../membership-manager-qr/includes/admin/events-page.php';
$error_html = ob_get_clean();
expect(str_contains($error_html, 'Unable to load attendees.') && !str_contains($error_html, 'No attendees yet.'), 'Database failures are not presented as empty attendee lists');

echo "\nResults: $passed passed, 0 failed\n";

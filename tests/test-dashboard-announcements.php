<?php
// Run with: php tests/test-dashboard-announcements.php
define('ABSPATH', __DIR__ . '/');

$options = array();
$passed = 0;
$can_manage = true;
$save_fails = false;

function add_action($hook, $callback, $priority = 10) {}
function add_shortcode($tag, $callback) {}
function current_user_can($capability) { global $can_manage; return $can_manage; }
function wp_die($message) { throw new RuntimeException($message); }
function get_option($key, $default = false) { global $options; return $options[$key] ?? $default; }
function update_option($key, $value) {
    global $options, $save_fails;
    if (!$save_fails) $options[$key] = $value;
}
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid'; }
function wp_unslash($value) { return stripslashes($value); }
function sanitize_textarea_field($value) { return trim(strip_tags($value)); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_textarea($value) { return esc_html($value); }
function wp_nonce_field($action, $name) {}
function selected($value, $expected) { if ($value === $expected) echo 'selected="selected"'; }
function submit_button($text, $type, $name) {}

require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
require __DIR__ . '/../membership-manager-qr/includes/member-portal-shortcodes.php';

function expect($condition, $description) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $passed++;
    echo "PASS: $description\n";
}
function render_admin() {
    ob_start();
    try {
        include __DIR__ . '/../membership-manager-qr/includes/admin/announcements.php';
        return ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
}

$paid = array('paid' => 1, 'expire_date' => '2099-12-31');
$unpaid = array('paid' => 0, 'expire_date' => '2099-12-31');
$expired = array('paid' => 1, 'expire_date' => '2000-01-01');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
    'save_announcement' => '1',
    'announcement_nonce' => 'valid',
    'announcement_text' => addslashes("Member's update\n<b>Important</b>"),
    'announcement_audience' => 'all',
);
expect(str_contains(render_admin(), 'Announcement saved.'), 'Admin can save an announcement');
expect($options['mmgr_dashboard_announcement']['text'] === "Member's update\nImportant", 'Text is unslashed and sanitized');
expect(str_contains(mmgr_render_dashboard_announcement($unpaid), "Member&#039;s update<br />\nImportant"), 'All members see multiline text');
expect(str_contains(mmgr_render_dashboard_announcement($paid), 'color:#b00020'), 'Announcement is rendered in red');

$_POST['announcement_audience'] = 'paid';
render_admin();
expect(mmgr_render_dashboard_announcement($paid) !== '', 'Current paid members see paid-only announcements');
expect(mmgr_render_dashboard_announcement($unpaid) === '', 'Unpaid members cannot see paid-only announcements');
expect(mmgr_render_dashboard_announcement($expired) === '', 'Expired members cannot see paid-only announcements');
expect(str_contains(render_admin(), 'value="paid" selected="selected"'), 'Saved audience remains selected');

$saved = $options;
$_POST['announcement_nonce'] = 'invalid';
$_POST['announcement_text'] = 'Changed';
expect(str_contains(render_admin(), 'Security check failed.') && $options === $saved, 'Invalid nonce cannot change the announcement');
$_POST['announcement_nonce'] = 'valid';
$_POST['announcement_audience'] = 'everyone';
expect(str_contains(render_admin(), 'valid announcement and audience') && $options === $saved, 'Invalid audience is rejected');
$_POST['announcement_audience'] = 'all';
$save_fails = true;
expect(str_contains(render_admin(), 'Could not save') && $options === $saved, 'Storage failure is reported');
$save_fails = false;
$can_manage = false;
try {
    render_admin();
    throw new RuntimeException('FAIL: Unauthorized admin can save');
} catch (RuntimeException $error) {
    expect($error->getMessage() === 'Unauthorized' && $options === $saved, 'Only authorized admins can save');
}
$can_manage = true;
$_POST['announcement_text'] = " \n ";
render_admin();
expect(mmgr_render_dashboard_announcement($paid) === '', 'Clearing the note removes its markup');
$options['mmgr_dashboard_announcement'] = array('text' => '<script>alert(1)</script>', 'audience' => 'all');
expect(!str_contains(mmgr_render_dashboard_announcement($paid), '<script>'), 'Stored text is escaped on output');

$source = file_get_contents(__DIR__ . '/../membership-manager-qr/includes/member-portal-shortcodes.php');
$call = strpos($source, '<?php echo mmgr_render_dashboard_announcement($member); ?>');
$card = strpos($source, 'Your Digital Membership Card', $call);
expect($call !== false && $card !== false && $call < $card, 'Dashboard places the announcement above the digital card');

echo "\nResults: $passed passed, 0 failed\n";

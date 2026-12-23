<?php
// Run with: php tests/test-ticket-artwork-settings.php
define('ABSPATH', __DIR__ . '/');
$options = array('mmgr_registration_title' => 'Keep this title');
$can_manage = true;
$passed = 0;

function wp_enqueue_media() {}
function current_user_can($capability) { global $can_manage; return $can_manage; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid'; }
function absint($value) { return abs((int) $value); }
function wp_attachment_is_image($id) { return in_array($id, array(21, 22), true); }
function get_option($key, $default = false) { global $options; return $options[$key] ?? $default; }
function wp_timezone_string() { return get_option('timezone_string', 'UTC'); }
function update_option($key, $value) { global $options; $options[$key] = $value; }
function wp_get_attachment_image_url($id, $size) { return 'https://example.com/' . $id . '.png'; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_textarea($value) { return esc_html($value); }
function wp_nonce_field($action, $name) {}
function selected($value, $expected) {}
function checked($value, $expected) {}
function get_bloginfo($key) { return 'Test Site'; }
function admin_url($path) { return '/wp-admin/' . $path; }
function home_url($path) { return 'https://example.com' . $path; }
function mmgr_get_default_email_template() { return ''; }
function mmgr_get_default_email_footer() { return ''; }
function mmgr_get_default_welcome_pm() { return ''; }
function mmgr_set_database_timezone() { return true; }
function wp_unslash($value) { return $value; }
function sanitize_textarea_field($value) { return trim(strip_tags($value)); }
function mmgr_get_ticket_availability_notice() { return get_option('mmgr_ticket_availability_notice', 'Default availability'); }
function mmgr_get_ticket_price_notice() { return get_option('mmgr_ticket_price_notice', 'Default price notice'); }

require __DIR__ . '/../membership-manager-qr/includes/admin/settings-page.php';

function render_settings() {
    ob_start();
    mmgr_settings_admin();
    return ob_get_clean();
}
function expect($condition, $description) {
    global $passed;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
    $passed++;
    echo "PASS: $description\n";
}

$_POST = array(
    'mmgr_save_ticket_images' => 1,
    'mmgr_ticket_images_nonce' => 'valid',
    'mmgr_ticket_top_image_id' => '21',
    'mmgr_ticket_bottom_image_id' => '22',
);
$html = render_settings();
expect($options['mmgr_ticket_top_image_id'] === 21 && $options['mmgr_ticket_bottom_image_id'] === 22,
    'Admin saves separate top and bottom image IDs');
expect(str_contains($html, 'Ticket artwork saved successfully!') && str_contains($html, 'https://example.com/21.png') &&
    str_contains($html, 'https://example.com/22.png'), 'Saved artwork appears in both previews');
expect($options['mmgr_registration_title'] === 'Keep this title', 'Artwork form leaves other settings untouched');
$_POST['mmgr_ticket_top_image_id'] = '0';
render_settings();
expect($options['mmgr_ticket_top_image_id'] === 0 && $options['mmgr_ticket_bottom_image_id'] === 22,
    'Removing top image preserves bottom image');
$saved = $options;
$_POST['mmgr_ticket_top_image_id'] = '21';
$_POST['mmgr_ticket_bottom_image_id'] = '99';
expect(str_contains(render_settings(), 'Select images from the media library.') && $options === $saved,
    'Non-image attachment rejects both changes with an error');
$_POST['mmgr_ticket_bottom_image_id'] = '0';
$_POST['mmgr_ticket_images_nonce'] = 'invalid';
expect(str_contains(render_settings(), 'Please reload and try again.') && $options === $saved,
    'Invalid nonce cannot change artwork');
unset($_POST['mmgr_ticket_images_nonce']);
expect(str_contains(render_settings(), 'Please reload and try again.') && $options === $saved,
    'Missing nonce cannot change artwork');
$_POST['mmgr_ticket_images_nonce'] = 'valid';
$can_manage = false;
expect(str_contains(render_settings(), 'Please reload and try again.') && $options === $saved,
    'Non-admin cannot change artwork');
$can_manage = true;
$_POST = array('mmgr_save_timezone' => 1, 'mmgr_timezone_nonce' => 'valid', 'mmgr_site_timezone' => 'America/Toronto');
expect(str_contains(render_settings(), 'Website time zone saved successfully') &&
    $options['timezone_string'] === 'America/Toronto', 'Admin changes the WordPress site-wide time zone');
$saved = $options;
$_POST['mmgr_site_timezone'] = 'Invalid/Timezone';
expect(str_contains(render_settings(), 'time zone was not saved') && $options === $saved, 'Invalid time zones are rejected');
$_POST['mmgr_site_timezone'] = 'Europe/London';
$_POST['mmgr_timezone_nonce'] = 'invalid';
expect(str_contains(render_settings(), 'time zone was not saved') && $options === $saved, 'Invalid nonce cannot change site time zone');
$_POST['mmgr_timezone_nonce'] = 'valid';
$can_manage = false;
expect(str_contains(render_settings(), 'time zone was not saved') && $options === $saved, 'Non-admin cannot change site time zone');

$can_manage = true;
$_POST = array(
    'mmgr_save_ticket_notice' => 1,
    'mmgr_ticket_notice_nonce' => 'valid',
    'mmgr_ticket_availability_notice' => 'Availability notice',
    'mmgr_ticket_price_notice' => "Custom <b>price</b> notice",
);
$html = render_settings();
expect($options['mmgr_ticket_price_notice'] === 'Custom price notice' &&
    $options['mmgr_ticket_availability_notice'] === 'Availability notice' &&
    str_contains($html, '>Custom price notice</textarea>'), 'Admin saves and sees the sanitized price notice independently');
$saved = $options;
$_POST['mmgr_ticket_price_notice'] = 'Unauthorized change';
$_POST['mmgr_ticket_notice_nonce'] = 'invalid';
expect(str_contains(render_settings(), 'Ticket notice was not saved') && $options === $saved,
    'Invalid nonce cannot change ticket notices');
$_POST['mmgr_ticket_notice_nonce'] = 'valid';
$can_manage = false;
expect(str_contains(render_settings(), 'Ticket notice was not saved') && $options === $saved,
    'Non-admin cannot change ticket notices');

echo "\nResults: $passed passed, 0 failed\n";

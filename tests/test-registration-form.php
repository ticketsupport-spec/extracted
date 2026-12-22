<?php
// Run with: php tests/test-registration-form.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$passed = 0;
$shortcodes = array();
function expect($condition, $description) {
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    $passed++;
    echo "PASS: $description\n";
}
function add_shortcode($tag, $callback) {
    global $shortcodes;
    $shortcodes[$tag] = $callback;
}
function add_action($hook, $callback) {}
function get_option($key, $default = false) { return $default; }
function wp_nonce_field($action, $name) {}
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function wp_kses_post($value) { return $value; }
function wp_verify_nonce($nonce, $action) { return true; }
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return $value; }
function sanitize_email($value) { return $value; }
function mmgr_validate_age($dob) { return true; }
function mmgr_generate_member_code($name) { return 'TEST'; }
function mmgr_log_login_attempt(...$args) {}
function mmgr_generate_qr_file($code) {}
function mmgr_send_welcome_email($id) {}
function mmgr_send_welcome_pm($id) {}
function home_url($path) { return $path; }

class RegistrationFormDatabase {
    public $prefix = 'wp_';
    public $insert_id = 1;
    public $inserted = array();
    public $levels = array('Single Male', 'Single Female', 'Couple');
    public function get_results($query, $format = null) {
        return array_map(function($level) { return array('level_name' => $level); }, $this->levels);
    }
    public function prepare($query, ...$args) { return $query; }
    public function get_row($query, $format = null) { return null; }
    public function insert($table, $data) { $this->inserted[] = $data; return 1; }
}

$wpdb = new RegistrationFormDatabase();
$_SERVER['REQUEST_METHOD'] = 'GET';
require __DIR__ . '/../membership-manager-qr/includes/shortcodes.php';

$html = $shortcodes['membership_registration'](array());
expect(str_contains($html, '<option value="Couple" selected>Couple</option>'), 'Couple is selected by default');
expect(str_contains($html, 'id="partner_fields" style="display:block;'), 'Partner fields are initially visible for the default Couple selection');
expect(substr_count($html, '<option value="TG / NB">TG / NB</option>') === 2, 'TG / NB is available for the registrant and partner');
expect(str_contains($html, '<option value="__mmgr_tg_nb__" data-tg-nb="1">TG / NB</option>'), 'Membership type includes TG / NB');
expect(str_contains($html, 'TG / NB uses Single Female membership and event pricing.'), 'The pricing level is disclosed');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
    'mmgr_register' => '1', 'reg_nonce' => 'nonce', 'first_name' => 'Test',
    'last_name' => 'Member', 'email' => 'test@example.com', 'phone' => '123',
    'sex' => 'Male', 'dob' => '1990-01-01', 'level' => '__mmgr_tg_nb__',
);
$html = $shortcodes['membership_registration'](array());
expect(str_contains($html, 'Registration successful!'), 'TG / NB registration succeeds');
expect($wpdb->inserted[0]['level'] === 'Single Female' && $wpdb->inserted[0]['sex'] === 'TG / NB', 'TG / NB registration stores the pricing level and category regardless of submitted sex');

$wpdb->levels = array('Single', 'Couple');
$shortcodes['membership_registration'](array());
expect($wpdb->inserted[1]['level'] === 'Single' && $wpdb->inserted[1]['sex'] === 'TG / NB', 'A generic Single level is supported');

$wpdb->levels = array('Single Male', 'Couple');
$html = $shortcodes['membership_registration'](array());
expect(str_contains($html, 'TG / NB registration is unavailable') && count($wpdb->inserted) === 2, 'No registration is saved without a compatible pricing level');

$_SERVER['REQUEST_METHOD'] = 'GET';
$html = $shortcodes['membership_registration'](array());
expect(!str_contains($html, '<option value="__mmgr_tg_nb__"'), 'The pricing alias is not offered without a compatible level');
$wpdb->levels = array('Single Female', 'Couple', 'TG / NB');
$html = $shortcodes['membership_registration'](array());
expect(!str_contains($html, '<option value="__mmgr_tg_nb__"') && str_contains($html, '<option value="TG / NB" data-tg-nb="1">TG / NB</option>'), 'A configured TG / NB level is not duplicated');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['level'] = 'TG / NB';
$shortcodes['membership_registration'](array());
expect($wpdb->inserted[2]['level'] === 'TG / NB' && $wpdb->inserted[2]['sex'] === 'TG / NB', 'A configured TG / NB level retains its own pricing and category');

echo "\nResults: $passed passed, 0 failed\n";

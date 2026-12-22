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

class RegistrationFormDatabase {
    public $prefix = 'wp_';
    public function get_results($query, $format = null) {
        return array(
            array('level_name' => 'Single'),
            array('level_name' => 'Couple'),
        );
    }
}

$wpdb = new RegistrationFormDatabase();
$_SERVER['REQUEST_METHOD'] = 'GET';
require __DIR__ . '/../membership-manager-qr/includes/shortcodes.php';

$html = $shortcodes['membership_registration'](array());
expect(str_contains($html, '<option value="Couple" selected>Couple</option>'), 'Couple is selected by default');
expect(str_contains($html, 'id="partner_fields" style="display:block;'), 'Partner fields are initially visible for the default Couple selection');
expect(substr_count($html, '<option value="TG / NB">TG / NB</option>') === 2, 'TG / NB is available for the registrant and partner');

echo "\nResults: $passed passed, 0 failed\n";

<?php
// Run with: php tests/test-checkin-people-count.php
define('ABSPATH', __DIR__ . '/');
define('HOUR_IN_SECONDS', 3600);

function add_action($hook, $callback) {}
function wp_date($format, $timestamp) { return gmdate($format, $timestamp); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_send_json_success($data) { throw new JsonResponse($data, true); }
function wp_send_json_error($data, $status = null) { throw new JsonResponse($data); }

class WP_Error {
    private $message;
    public function __construct($code, $message) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}

class JsonResponse extends RuntimeException {
    public $data;
    public $success;
    public function __construct($data, $success = false) {
        $this->data = $data;
        $this->success = $success;
    }
}

class CheckinCountDatabase {
    public $prefix = 'wp_';
    public $last_error = '';
    public $result = 7;
    public $query = '';

    public function prepare($query, $value) {
        return str_replace('%%', '%', str_replace('%s', "'" . addslashes($value) . "'", $query));
    }

    public function get_var($query) {
        $this->query = $query;
        return $this->result;
    }
}

function expect($condition, $description) {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    echo "PASS: $description\n";
}

global $wpdb;
$wpdb = new CheckinCountDatabase();
require __DIR__ . '/../membership-manager-qr/includes/ajax-handlers.php';

$count = mmgr_get_recent_checkin_people_count();
$expected_cutoff = gmdate('Y-m-d H:i:s', time() - 10 * HOUR_IN_SECONDS);
expect($count === 7, 'Returns the weighted database count as an integer');
expect(str_contains($wpdb->query, "v.visit_time >= '$expected_cutoff'"), 'Limits the count to visits in the previous 10 hours');
expect(str_contains($wpdb->query, "LIKE '%couple%' THEN 2 ELSE 1"), 'Weights couples as two and all other memberships as one');

try {
    mmgr_ajax_checkin_people_count();
} catch (JsonResponse $response) {
    expect($response->success && $response->data['count'] === 7, 'AJAX endpoint returns the current check-in count');
}

$wpdb->last_error = 'database unavailable';
expect(is_wp_error(mmgr_get_recent_checkin_people_count()), 'Reports database failures instead of returning a zero count');

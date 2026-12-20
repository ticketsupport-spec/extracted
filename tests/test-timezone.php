<?php
// Run with: php tests/test-timezone.php
define('ABSPATH', __DIR__ . '/');

$actions = array();
$timezone = new DateTimeZone('America/Los_Angeles');
function add_action($hook, $callback, $priority = 10) {
    global $actions;
    $actions[$hook] = array($callback, $priority);
}
function wp_timezone() {
    global $timezone;
    return $timezone;
}
function expect($condition, $description) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $passed++;
    echo "PASS: $description\n";
}

class TimezoneDatabase {
    public $last_error = '';
    public $last_query = '';

    public function prepare($sql, $value) {
        return str_replace('%s', "'" . addslashes($value) . "'", $sql);
    }

    public function query($sql) {
        $this->last_query = $sql;
        return 0;
    }
}

$wpdb = new TimezoneDatabase();
$passed = 0;
require __DIR__ . '/../membership-manager-qr/includes/timezone.php';

expect($actions['init'] === array('mmgr_set_database_timezone', 0), 'Database timezone is set before other init callbacks');
expect(mmgr_set_database_timezone(), 'Database session timezone is applied');
$expected_offset = (new DateTimeImmutable('now', $timezone))->format('P');
expect($wpdb->last_query === "SET SESSION time_zone = '$expected_offset'", 'MySQL session uses the configured WordPress timezone offset');

echo "\nResults: $passed passed\n";

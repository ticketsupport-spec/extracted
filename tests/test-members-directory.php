<?php
// Run with: php tests/test-members-directory.php
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$shortcodes = array();
function add_action($hook, $callback) {}
function add_shortcode($tag, $callback) { global $shortcodes; $shortcodes[$tag] = $callback; }
function mmgr_get_current_member() {
    return array('id' => 1, 'member_code' => 'TEST', 'last_visited' => '2026-12-12 12:00:00',
        'community_alias' => 'Me', 'community_bio' => 'Bio', 'community_photo_url' => 'me.jpg');
}
function mmgr_enforce_usercod($member) { return ''; }
function nocache_headers() {}
function current_time($format) { return '2026-12-12 12:00:00'; }
function home_url($path) { return 'https://example.test' . $path; }
function admin_url($path) { return home_url('/wp-admin/' . $path); }
function get_option($key, $default) { return $default; }
function wp_unslash($value) { return stripslashes($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_sql($value) { return str_replace("'", "''", $value); }
function wp_kses_post($value) { return $value; }
function wp_create_nonce($action) { return 'nonce'; }
function checked($value) { if ($value) echo 'checked="checked"'; }
function selected($value) { if ($value) echo 'selected="selected"'; }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . rawurlencode($value); }

class DirectoryDatabase {
    public $prefix = 'wp_';
    public $db;
    public $directory_query = '';
    public function __construct() {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec("
            CREATE TABLE wp_memberships (id INTEGER, name TEXT, community_alias TEXT, community_photo_url TEXT, banned INTEGER, active INTEGER, chemistry_privacy TEXT, last_visited TEXT);
            CREATE TABLE wp_membership_bio_fields (id INTEGER, field_name TEXT, active INTEGER);
            CREATE TABLE wp_membership_bio_field_values (member_id INTEGER, field_id INTEGER, field_value TEXT);
            CREATE TABLE wp_membership_sexual_orientations (id INTEGER, label TEXT, category TEXT, sort_order INTEGER, active INTEGER);
            CREATE TABLE wp_membership_member_orientations (member_id INTEGER, orientation_id INTEGER);
            CREATE TABLE wp_membership_bio_photos (member_id INTEGER, photo_url TEXT);
            CREATE TABLE wp_membership_friends (requester_id INTEGER, requestee_id INTEGER, status TEXT);
            CREATE TABLE wp_membership_likes (id INTEGER, member_id INTEGER, liked_member_id INTEGER);
            CREATE TABLE wp_membership_chemistry_traits (id INTEGER, active INTEGER);
            CREATE TABLE wp_membership_chemistry_questions (id INTEGER, trait_id INTEGER, active INTEGER);
            CREATE TABLE wp_membership_chemistry_answers (member_id INTEGER, question_id INTEGER, answer_value INTEGER);
            CREATE TABLE wp_membership_dismissed_matches (member_id INTEGER, dismissed_member_id INTEGER);
            INSERT INTO wp_memberships VALUES
                (1, 'Private name', 'Me', 'me.jpg', 0, 1, 'nobody', NULL),
                (2, 'Secret Name', 'Alice', 'alice.jpg', 0, 1, 'everyone', NULL),
                (3, 'Other', 'Bob', '', 0, 1, 'everyone', NULL),
                (4, 'Hidden', 'Banned', 'ban.jpg', 1, 1, 'everyone', NULL),
                (5, 'Private', 'PrivateChem', 'private.jpg', 0, 1, 'nobody', NULL),
                (6, 'Dismissed', 'Dismissed', 'dismissed.jpg', 0, 1, 'everyone', NULL),
                (7, 'Inactive', 'Inactive', 'inactive.jpg', 0, 0, 'everyone', NULL);
            INSERT INTO wp_membership_bio_fields VALUES
                (1, 'FetLife Name', 1), (2, 'FetLife Name', 0), (3, 'Other', 1),
                (4, 'Roles', 1), (5, 'Orientation', 1), (6, 'Keywords in looking for', 1), (7, 'Fetishes', 1);
            INSERT INTO wp_membership_bio_field_values VALUES
                (2, 1, 'FetAlice'), (3, 2, 'HiddenFet'), (3, 3, 'NotFet'),
                (2, 4, 'Switch and versatile'), (2, 5, 'Non-binary'), (2, 6, 'Looking for dance partners'), (2, 7, 'Leather and rope'),
                (3, 4, 'Top'), (3, 5, 'Man'), (3, 6, 'Looking for friends'), (3, 7, 'Latex');
            INSERT INTO wp_membership_sexual_orientations VALUES
                (1, 'Bisexual', 'sexual', 10, 1), (2, 'Asexual', 'sexual', 20, 1),
                (3, 'Biromantic', 'romantic', 30, 1), (4, 'Aromantic', 'romantic', 40, 1),
                (5, 'Open', 'relationship', 50, 1), (6, 'Archived', 'sexual', 60, 0);
            INSERT INTO wp_membership_member_orientations VALUES
                (2, 1), (2, 3), (2, 5), (3, 2), (3, 4);
            INSERT INTO wp_membership_bio_photos VALUES (2, 'photo.jpg');
            INSERT INTO wp_membership_friends VALUES (2, 1, 'accepted'), (1, 3, 'pending');
            INSERT INTO wp_membership_likes VALUES (1, 1, 2), (2, 3, 1);
            INSERT INTO wp_membership_chemistry_traits VALUES (1, 1), (2, 1);
            INSERT INTO wp_membership_chemistry_questions VALUES (1, 1, 1), (2, 2, 1);
            INSERT INTO wp_membership_chemistry_answers VALUES
                (1, 1, 80), (1, 2, 40), (2, 1, 60), (2, 2, 40),
                (3, 1, 10), (4, 1, 80), (5, 1, 80), (6, 1, 80), (7, 1, 80);
            INSERT INTO wp_membership_dismissed_matches VALUES (1, 6);
        ");
    }
    public function esc_like($value) { return addcslashes($value, '_%\\'); }
    public function prepare($sql, ...$args) {
        if (count($args) === 1 && is_array($args[0])) $args = $args[0];
        foreach ($args as $arg) {
            $sql = preg_replace_callback('/%[ds]/', function($match) use ($arg) {
                return $match[0] === '%d' ? (string) (int) $arg : $this->db->quote($arg);
            }, $sql, 1);
        }
        return $sql;
    }
    public function get_var($sql) {
        if (preg_match("/^SHOW TABLES LIKE '([^']+)'/", $sql, $m)) {
            $stmt = $this->db->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
            $stmt->execute(array($m[1]));
            return $stmt->fetchColumn() ?: null;
        }
        if (strpos($sql, 'COUNT(*)') !== false) return 0;
        return $this->db->query($sql)->fetchColumn();
    }
    public function get_results($sql, $format = null) {
        if (strpos($sql, 'FROM wp_memberships m WHERE') !== false) $this->directory_query = $sql;
        if (strpos($sql, 'membership_award') !== false) return array();
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    public function get_row($sql, $format = null) {
        return $this->db->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function update($table, $data, $where) {}
}

$wpdb = new DirectoryDatabase();
require __DIR__ . '/../membership-manager-qr/includes/member-portal-functions.php';
require __DIR__ . '/../membership-manager-qr/includes/member-portal-shortcodes.php';

$passed = 0;
function expect($condition, $message) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $passed++;
}
function directory($params) {
    global $shortcodes;
    $_GET = $params;
    return $shortcodes['mmgr_members_directory']();
}
function shown($html, $alias) {
    return (bool) preg_match('/class="mmgr-directory-alias"[^>]*>\s*' . preg_quote(esc_html($alias), '/') . '\s*<\/div>/', $html);
}

$html = directory(array());
expect(shown($html, 'Alice') && shown($html, 'Bob') && !shown($html, 'Banned'), 'Default directory retains non-banned aliases');
expect(strpos($html, '<details class="mmgr-directory-filter-panel">') !== false && strpos($html, '<span>FILTERS') !== false, 'Filters are in a collapsed, labeled disclosure');
expect(strpos($html, 'mmgr-directory-filter-active') === false, 'Inactive filters are not marked active');
$html = directory(array('directory_search' => 'FetAlice'));
expect(shown($html, 'Alice') && !shown($html, 'Bob'), 'FetLife search finds the correct member');
expect(strpos($html, 'mmgr-directory-filter-active') !== false, 'Collapsed filters indicate an active search');
expect(!shown(directory(array('directory_search' => 'Secret Name')), 'Alice'), 'Real names are not searched');
expect(!shown(directory(array('directory_search' => 'HiddenFet')), 'Bob'), 'Inactive FetLife fields are not searched');
expect(shown(directory(array('directory_search' => 'ali')), 'Alice'), 'Alias search matches partial names');
$wpdb->db->exec("UPDATE wp_memberships SET community_alias = " . $wpdb->db->quote("O\\'Brien") . " WHERE id = 3");
expect(shown(directory(array('directory_search' => "O'Brien")), "O'Brien"), 'Search matches aliases as displayed without stored slashes');
$wpdb->db->exec("UPDATE wp_memberships SET community_alias = 'Bob' WHERE id = 3");
directory(array('directory_search' => '100%_'));
expect(strpos($wpdb->directory_query, '100\\%\\_') !== false, 'Search binds literal SQL wildcard characters');
$html = directory(array('friends' => '1', 'photo' => '1', 'gallery' => '1', 'loved' => '1', 'chemistry' => '1'));
expect(shown($html, 'Alice') && !shown($html, 'Bob') && !shown($html, 'Banned'), 'Combined filters require all criteria');
expect(strpos($html, 'name="friends" value="1" checked="checked"') !== false, 'Selected filters remain checked');
expect(shown(directory(array('sexual_orientation' => array('1'))), 'Alice') && !shown(directory(array('sexual_orientation' => array('1'))), 'Bob'), 'Sexual orientation filters match selected active options');
expect(shown(directory(array('sexual_orientation' => array('1', '2'))), 'Alice') && shown(directory(array('sexual_orientation' => array('1', '2'))), 'Bob'), 'Multiple sexual orientations use any-match behavior');
expect(shown(directory(array('romantic_orientation' => array('3'))), 'Alice') && !shown(directory(array('romantic_orientation' => array('3'))), 'Bob'), 'Romantic orientation filters use the romantic category');
expect(shown(directory(array('relationship_style' => array('5'))), 'Alice') && !shown(directory(array('relationship_style' => array('5'))), 'Bob'), 'Relationship style filters use the relationship category');
expect(shown(directory(array('romantic_orientation' => array('1'))), 'Bob'), 'Orientation selections from another category are ignored');
$html = directory(array('sexual_orientation' => array('1')));
expect(strpos($html, '<option value="1" selected="selected">') !== false, 'Selected orientation options remain selected');
expect(shown(directory(array('directory_roles' => 'versatile')), 'Alice') && !shown(directory(array('directory_roles' => 'versatile')), 'Bob'), 'Roles keyword filters match custom BIO field values');
expect(shown(directory(array('directory_orientation' => 'non-binary')), 'Alice') && !shown(directory(array('directory_orientation' => 'non-binary')), 'Bob'), 'Custom orientation keyword filters match case-insensitively');
expect(shown(directory(array('directory_looking_for' => 'dance')), 'Alice') && !shown(directory(array('directory_looking_for' => 'dance')), 'Bob'), 'Looking-for keyword filters match custom BIO field values');
expect(shown(directory(array('directory_fetishes' => 'LATEX')), 'Bob') && !shown(directory(array('directory_fetishes' => 'LATEX')), 'Alice'), 'Fetish keyword filters match case-insensitively');
expect(!shown(directory(array('friends' => '1')), 'Bob'), 'Pending requests are not friends');
expect(!shown(directory(array('loved' => '1')), 'Bob'), 'Received likes do not count as sent loves');
expect(!shown(directory(array('gallery' => '1')), 'Bob'), 'Only members with gallery photos match');
expect(!shown(directory(array('photo' => '1')), 'Bob'), 'Members without a profile image do not match');
$matches = mmgr_get_chemistry_matches(1);
expect(isset($matches[2]) && $matches[2] === 90 && isset($matches[3]) && $matches[3] === 30, 'Chemistry uses shared trait averages');
expect(!isset($matches[5]) && !isset($matches[6]) && !isset($matches[7]), 'Private, dismissed, and inactive chemistry profiles are excluded');
expect(mmgr_get_chemistry_matches(999) === array(), 'Members without chemistry answers have no matches');
for ($id = 10; $id < 22; $id++) {
    $wpdb->db->exec("INSERT INTO wp_memberships VALUES ($id, 'Name', 'Member$id', '', 0, 1, 'everyone', NULL)");
    $wpdb->db->exec("INSERT INTO wp_membership_chemistry_answers VALUES ($id, 1, $id)");
}
expect(count(mmgr_get_chemistry_matches(1)) === 10, 'Chemistry matches are limited to the ten highest scores');
$html = directory(array('directory_search' => 'no-such-member', 'friends' => '1'));
expect(strpos($html, 'No members match your search and filters.') !== false, 'Combined search has an appropriate empty state');
expect(strpos($html, 'name="usercod" value="TEST"') !== false, 'Search preserves the member-specific route');
echo "Results: $passed passed\n";

<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) {
    wp_die('Unauthorized');
}

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_announcement'])) {
    if (!isset($_POST['announcement_nonce']) || !wp_verify_nonce($_POST['announcement_nonce'], 'mmgr_save_announcement')) {
        $notice = '<div class="notice notice-error"><p>Security check failed.</p></div>';
    } elseif (!isset($_POST['announcement_text'], $_POST['announcement_audience'])
        || !is_string($_POST['announcement_text']) || !is_string($_POST['announcement_audience'])
        || !in_array($_POST['announcement_audience'], array('all', 'paid'), true)) {
        $notice = '<div class="notice notice-error"><p>Please enter a valid announcement and audience.</p></div>';
    } else {
        $announcement = array(
            'text' => sanitize_textarea_field(wp_unslash($_POST['announcement_text'])),
            'audience' => $_POST['announcement_audience'],
        );
        update_option('mmgr_dashboard_announcement', $announcement);
        if (get_option('mmgr_dashboard_announcement') === $announcement) {
            $notice = '<div class="notice notice-success"><p>Announcement saved.</p></div>';
        } else {
            $notice = '<div class="notice notice-error"><p>Could not save the announcement.</p></div>';
        }
    }
}

$announcement = get_option('mmgr_dashboard_announcement', array());
$text = isset($announcement['text']) && is_string($announcement['text']) ? $announcement['text'] : '';
$audience = isset($announcement['audience']) && $announcement['audience'] === 'paid' ? 'paid' : 'all';
?>
<div class="wrap">
    <h1>Announcements</h1>
    <?php echo $notice; ?>
    <p>Display an important note above the digital membership card on the member dashboard. Leave the note blank to hide it.</p>
    <form method="post">
        <?php wp_nonce_field('mmgr_save_announcement', 'announcement_nonce'); ?>
        <table class="form-table">
            <tr>
                <th scope="row"><label for="announcement_text">Important note</label></th>
                <td><textarea id="announcement_text" name="announcement_text" rows="5" class="large-text"><?php echo esc_textarea($text); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="announcement_audience">Show to</label></th>
                <td>
                    <select id="announcement_audience" name="announcement_audience">
                        <option value="all" <?php selected($audience, 'all'); ?>>All members</option>
                        <option value="paid" <?php selected($audience, 'paid'); ?>>Paid members only</option>
                    </select>
                    <p class="description">Paid members must have a current, non-expired membership.</p>
                </td>
            </tr>
        </table>
        <?php submit_button('Save Announcement', 'primary', 'save_announcement'); ?>
    </form>
</div>

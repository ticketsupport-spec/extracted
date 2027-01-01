<?php

if (!defined('ABSPATH')) exit;

global $wpdb;
$events_table = $wpdb->prefix . 'membership_events';

// DEBUG: Check if table exists
$table_exists = $wpdb->get_var("SHOW TABLES LIKE '$events_table'");
if (!$table_exists) {
    echo '<div class="notice notice-error"><p>❌ Events table does not exist! Creating it now...</p></div>';
    
    // Create the table
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS `$events_table` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_name VARCHAR(255) NOT NULL,
        event_date DATE NOT NULL,
        description TEXT,
        image_url VARCHAR(500),
        start_time TIME,
        end_time TIME,
        location VARCHAR(255),
        active TINYINT(1) DEFAULT 1,
        sort_order INT DEFAULT 0,
        tickets_enabled TINYINT(1) NOT NULL DEFAULT 0,
        ticket_limit INT UNSIGNED NOT NULL DEFAULT 0,
        ticket_limit_single_men INT UNSIGNED NOT NULL DEFAULT 0,
        ticket_limit_single_ladies INT UNSIGNED NOT NULL DEFAULT 0,
        ticket_limit_couples INT UNSIGNED NOT NULL DEFAULT 0,
        ticket_prices TEXT NULL DEFAULT NULL,
        ticket_price_increase_at DATETIME NULL DEFAULT NULL,
        ticket_price_increase DECIMAL(10,2) NOT NULL DEFAULT 0,
        ticket_pay_cash TINYINT(1) NOT NULL DEFAULT 0,
        ticket_pay_etransfer TINYINT(1) NOT NULL DEFAULT 0,
        ticket_etransfer_email VARCHAR(255) NULL DEFAULT NULL,
        ticket_instructions TEXT NULL DEFAULT NULL,
        ticket_paid_holder_note TEXT NULL DEFAULT NULL,
        ticket_reserved_holder_note TEXT NULL DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_event_date (event_date),
        INDEX idx_active (active),
        INDEX idx_sort (sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    echo '<div class="notice notice-success"><p>✓ Events table created successfully!</p></div>';
}
if (!defined('ABSPATH')) exit;

global $wpdb;
$events_table = $wpdb->prefix . 'membership_events';

// Handle delete
if (isset($_GET['delete']) && isset($_GET['_wpnonce'])) {
    if (wp_verify_nonce($_GET['_wpnonce'], 'delete_event_' . $_GET['delete'])) {
        $event_id = intval($_GET['delete']);
        $ready = mmgr_ensure_account_transactions_table() && mmgr_ensure_account_grant_storage(true) &&
            $wpdb->query('START TRANSACTION') !== false;
        $event = $ready ? $wpdb->get_row($wpdb->prepare(
            "SELECT image_url FROM $events_table WHERE id = %d FOR UPDATE", $event_id
        ), ARRAY_A) : null;
        $unpaid = $event ? $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}membership_member_event_tickets WHERE event_id = %d AND reserved_amount IS NOT NULL",
            $event_id
        )) : null;
        if (!$ready || !$event || $unpaid === null || !empty($wpdb->last_error) || (int) $unpaid > 0 ||
            $wpdb->delete($events_table, array('id' => $event_id)) !== 1 || $wpdb->query('COMMIT') === false) {
            if ($ready) {
                $wpdb->query('ROLLBACK');
            }
            echo '<div class="notice notice-error"><p>Event was not deleted. Settle outstanding reserved tickets first, or check database access.</p></div>';
        } else {
        // Delete image after the database commit.
        if (!empty($event['image_url'])) {
            $upload_dir = wp_upload_dir();
            $file_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $event['image_url']);
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
        
        echo '<div class="notice notice-success"><p>✓ Event deleted successfully!</p></div>';
        }
    }
}

// Handle form submission
$category_limits_valid = true;
foreach (array('ticket_limit_single_men', 'ticket_limit_single_ladies', 'ticket_limit_couples') as $limit_field) {
    $value = $_POST[$limit_field] ?? '';
    if ($value !== '' && filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 2147483647))) === false) {
        $category_limits_valid = false;
    }
}
if (isset($_POST['save_event']) && isset($_POST['event_nonce'])) {
    $increase_input = $_POST['ticket_price_increase'] ?? '';
    $cutoff_input = $_POST['ticket_price_increase_at'] ?? '';
    $increase_valid = is_string($increase_input) && ($increase_input === '' ||
        preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D', $increase_input));
    $cutoff_utc = null;
    if (is_string($cutoff_input) && $cutoff_input !== '') {
        $existing = !empty($_POST['event_id']) ? $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $events_table WHERE id = %d", (int) $_POST['event_id']
        ), ARRAY_A) : null;
        if (!empty($existing['ticket_price_increase_at']) &&
            mmgr_ticket_cutoff_local($existing['ticket_price_increase_at']) === $cutoff_input) {
            $cutoff_utc = $existing['ticket_price_increase_at'];
        } else {
            $cutoff_utc = mmgr_ticket_cutoff_to_utc($cutoff_input);
        }
    }
    if (!wp_verify_nonce($_POST['event_nonce'], 'save_event')) {
        echo '<div class="notice notice-error"><p>Security check failed.</p></div>';
    } elseif (filter_var($_POST['ticket_limit'] ?? '0', FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 2147483647))) === false) {
        echo '<div class="notice notice-error"><p>Ticket limit must be a whole number of people, zero or greater.</p></div>';
    } elseif (!$category_limits_valid) {
        echo '<div class="notice notice-error"><p>Category ticket limits must be blank or a whole number, zero or greater.</p></div>';
    } elseif (!$increase_valid || !is_string($cutoff_input) ||
        (($cutoff_input === '') !== ($increase_input === '' || (float) $increase_input == 0)) ||
        ($cutoff_input !== '' && !$cutoff_utc)) {
        echo '<div class="notice notice-error"><p>Enter a valid increase amount and date and time together. The time must exist and be unambiguous in the website time zone.</p></div>';
    } else {
        $event_id = isset($_POST['event_id']) ? intval($_POST['event_id']) : null;
        $event_name = sanitize_text_field(wp_unslash($_POST['event_name']));
        $event_date = sanitize_text_field(wp_unslash($_POST['event_date']));
        $start_time = sanitize_text_field(wp_unslash($_POST['start_time'] ?? ''));
        $start_time = $start_time === '' ? null : $start_time;
        $end_time = sanitize_text_field(wp_unslash($_POST['end_time'] ?? ''));
        $location = sanitize_text_field(wp_unslash($_POST['location'] ?? ''));
        $description = wp_kses_post(wp_unslash($_POST['description']));
        $active = isset($_POST['active']) ? 1 : 0;
        $sort_order = intval($_POST['sort_order'] ?? 0);

        // Ticket sales settings
        $tickets_enabled      = isset($_POST['tickets_enabled']) ? 1 : 0;
        $ticket_pay_cash      = isset($_POST['ticket_pay_cash']) ? 1 : 0;
        $ticket_pay_etransfer = isset($_POST['ticket_pay_etransfer']) ? 1 : 0;
        $ticket_etransfer_email = sanitize_email(wp_unslash($_POST['ticket_etransfer_email'] ?? ''));
        $ticket_instructions  = sanitize_textarea_field(wp_unslash($_POST['ticket_instructions'] ?? ''));
        $ticket_paid_holder_note = sanitize_textarea_field(wp_unslash($_POST['ticket_paid_holder_note'] ?? ''));
        $ticket_reserved_holder_note = sanitize_textarea_field(wp_unslash($_POST['ticket_reserved_holder_note'] ?? mmgr_default_reserved_ticket_note()));
        $ticket_prices = array();
        if (!empty($_POST['ticket_prices']) && is_array($_POST['ticket_prices'])) {
            foreach (wp_unslash($_POST['ticket_prices']) as $level_name => $price) {
                $level_name = sanitize_text_field($level_name);
                $price = trim((string) $price);
                if ($level_name === '' || $price === '' || !is_numeric($price)) {
                    continue;
                }
                $ticket_prices[$level_name] = round(max(0, (float) $price), 2);
            }
        }
        $ticket_data = array(
            'tickets_enabled'        => $tickets_enabled,
            'ticket_limit'           => (int) ($_POST['ticket_limit'] ?? 0),
            'ticket_limit_single_men' => (int) ($_POST['ticket_limit_single_men'] ?? 0),
            'ticket_limit_single_ladies' => (int) ($_POST['ticket_limit_single_ladies'] ?? 0),
            'ticket_limit_couples'   => (int) ($_POST['ticket_limit_couples'] ?? 0),
            'ticket_prices'          => wp_json_encode($ticket_prices),
            'ticket_price_increase_at' => $cutoff_utc,
            'ticket_price_increase'  => $cutoff_utc ? $increase_input : '0.00',
            'ticket_pay_cash'        => $ticket_pay_cash,
            'ticket_pay_etransfer'   => $ticket_pay_etransfer,
            'ticket_etransfer_email' => $ticket_etransfer_email,
            'ticket_instructions'    => $ticket_instructions,
            'ticket_paid_holder_note' => $ticket_paid_holder_note,
            'ticket_reserved_holder_note' => $ticket_reserved_holder_note,
        );
        
        // Handle image upload
        $image_url = null;
        if (!empty($_FILES['event_image']['name'])) {
            $upload = wp_upload_bits(
                'event-' . time() . '.jpg',
                null,
                file_get_contents($_FILES['event_image']['tmp_name'])
            );
            
            if (!$upload['error']) {
                $image_url = $upload['url'];
            } else {
                echo '<div class="notice notice-error"><p>Image upload failed: ' . $upload['error'] . '</p></div>';
            }
        }
        
        if ($event_id) {
            // Update event
            $update_data = array(
                'event_name' => $event_name,
                'event_date' => $event_date,
                'start_time' => $start_time,
                'end_time' => $end_time,
                'location' => $location,
                'description' => $description,
                'active' => $active,
                'sort_order' => $sort_order
            ) + $ticket_data;
            
            if ($image_url) {
                $update_data['image_url'] = $image_url;
            }
            
            $event_saved = mmgr_save_admin_event($event_id, $update_data);
        } else {
            // Create new event
            $event_saved = mmgr_save_admin_event(0, array(
                'event_name' => $event_name,
                'event_date' => $event_date,
                'start_time' => $start_time,
                'end_time' => $end_time,
                'location' => $location,
                'description' => $description,
                'image_url' => $image_url,
                'active' => $active,
                'sort_order' => $sort_order
            ) + $ticket_data);
        }
        echo $event_saved
            ? '<div class="notice notice-success"><p>Event saved successfully, including automatic VIP tickets.</p></div>'
            : '<div class="notice notice-error"><p>Event and VIP tickets could not be saved. No database changes were committed. Please try again and verify database access and InnoDB storage support.</p></div>';
    }
}

$editing_event = null;
if (isset($_GET['edit'])) {
    $editing_event = $wpdb->get_row($wpdb->prepare("SELECT * FROM $events_table WHERE id = %d", intval($_GET['edit'])), ARRAY_A);
}

$membership_levels = $wpdb->get_results("SELECT level_name, price FROM {$wpdb->prefix}membership_levels ORDER BY level_name", ARRAY_A);
$editing_ticket_prices = $editing_event ? mmgr_get_event_ticket_prices($editing_event) : array();

?>
<div class="wrap">
    <h1>📅 Events & Advertising</h1>
    
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
        <!-- Event Form -->
        <div style="background:white;padding:20px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.1);">
            <h2><?php echo $editing_event ? 'Edit Event' : 'Add New Event'; ?></h2>
            
            <form method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('save_event', 'event_nonce'); ?>
                <?php if ($editing_event): ?>
                    <input type="hidden" name="event_id" value="<?php echo $editing_event['id']; ?>">
                <?php endif; ?>
                
                <table class="form-table" style="width:100%;">
                    <tr>
                        <th><label for="event_name">Event Name *</label></th>
                        <td><input type="text" name="event_name" id="event_name" class="regular-text" value="<?php echo esc_attr($editing_event['event_name'] ?? ''); ?>" required></td>
                    </tr>
                    
                    <tr>
                        <th><label for="event_date">Event Date *</label></th>
                        <td><input type="date" name="event_date" id="event_date" value="<?php echo esc_attr($editing_event['event_date'] ?? ''); ?>" required><p class="description">Use a past date to add a past event. Active past events appear on the member Events page.</p></td>
                    </tr>
                    
                    <tr>
                        <th><label for="start_time">Start Time</label></th>
                        <td><input type="time" name="start_time" id="start_time" value="<?php echo esc_attr($editing_event['start_time'] ?? ''); ?>"><p class="description">Events remain visible for 24 hours after their start time. Without a start time, they remain visible through the following day.</p></td>
                    </tr>
                    
                    <tr>
                        <th><label for="end_time">End Time</label></th>
                        <td><input type="time" name="end_time" id="end_time" value="<?php echo esc_attr($editing_event['end_time'] ?? ''); ?>"></td>
                    </tr>
                    
                    <tr>
                        <th><label for="location">Location</label></th>
                        <td><input type="text" name="location" id="location" class="regular-text" value="<?php echo esc_attr($editing_event['location'] ?? ''); ?>"></td>
                    </tr>
                    
                    <tr>
                        <th><label for="description">Description</label></th>
                        <td>
                            <?php
                            wp_editor(
                                $editing_event['description'] ?? '',
                                'description',
                                array(
                                    'textarea_name' => 'description',
                                    'textarea_rows' => 8,
                                    'media_buttons' => true,
                                    'teeny'         => false,
                                    'quicktags'     => true,
                                )
                            );
                            ?>
                            <p class="description">Use Add Media to insert images or create a gallery in the description.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th><label for="event_image">Advertising Image</label></th>
                        <td>
                            <input type="file" name="event_image" id="event_image" accept="image/*">
                            <p class="description">JPG, PNG (recommended 800x400px)</p>
                            <?php if ($editing_event && !empty($editing_event['image_url'])): ?>
                                <p><img src="<?php echo esc_url($editing_event['image_url']); ?>" style="max-width:200px;margin-top:10px;border-radius:4px;"></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    
                    <tr>
                        <th><label for="sort_order">Display Order</label></th>
                        <td><input type="number" name="sort_order" id="sort_order" value="<?php echo esc_attr($editing_event['sort_order'] ?? 0); ?>"></td>
                    </tr>
                    
                    <tr>
                        <th><label for="active">Status</label></th>
                        <td>
                            <label>
                                <input type="checkbox" name="active" id="active" value="1" <?php checked($editing_event['active'] ?? 1, 1); ?>>
                                Active (visible to members)
                            </label>
                        </td>
                    </tr>
                </table>

                <h3 style="margin-top:20px;border-top:1px solid #ddd;padding-top:15px;">🎟️ Ticket Sales</h3>
                <table class="form-table" style="width:100%;">
                    <tr>
                        <th><label for="tickets_enabled">Sell Tickets</label></th>
                        <td>
                            <label>
                                <input type="checkbox" name="tickets_enabled" id="tickets_enabled" value="1" <?php checked($editing_event['tickets_enabled'] ?? 0, 1); ?>>
                                Show a "Buy Tickets" button for this event
                            </label>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="ticket_limit">Ticket Limit (People)</label></th>
                        <td>
                            <input type="number" name="ticket_limit" id="ticket_limit" min="0" max="2147483647" step="1" value="<?php echo esc_attr($editing_event['ticket_limit'] ?? 0); ?>">
                            <p class="description">0 means unlimited. Couples use two places. Paid and complimentary tickets count; RSVPs alone do not. At capacity, members see SOLD OUT on their dashboard and Events page. VIPs are admitted even above the limit.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Ticket Limits by Category</th>
                        <td>
                            <?php foreach (array('single_men' => 'Single men', 'single_ladies' => 'Single ladies', 'couples' => 'Couples') as $category => $label):
                                $field = 'ticket_limit_' . $category;
                                $value = (int) ($editing_event[$field] ?? 0);
                            ?>
                                <p><label for="<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?></label>
                                    <input type="number" name="<?php echo esc_attr($field); ?>" id="<?php echo esc_attr($field); ?>" min="0" max="2147483647" step="1" value="<?php echo esc_attr($value ?: ''); ?>"></p>
                            <?php endforeach; ?>
                            <p class="description">Leave blank or enter 0 for unlimited. Each couple counts as one couple ticket. Categories follow the member's current level and sex; unclassified members do not count toward a category limit. Paid and complimentary tickets count; RSVPs do not. VIPs may exceed these limits. The overall people limit still applies.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Ticket Price per Level</th>
                        <td>
                            <?php if (empty($membership_levels)): ?>
                                <p class="description">No membership levels defined yet.</p>
                            <?php else: ?>
                                <?php foreach ($membership_levels as $lvl):
                                    $lvl_name = $lvl['level_name'];
                                    $lvl_value = array_key_exists($lvl_name, $editing_ticket_prices) ? number_format($editing_ticket_prices[$lvl_name], 2, '.', '') : '';
                                ?>
                                    <p style="margin:0 0 8px 0;">
                                        <label style="display:inline-block;min-width:110px;"><?php echo esc_html($lvl_name); ?></label>
                                        $ <input type="number" name="ticket_prices[<?php echo esc_attr($lvl_name); ?>]" step="0.01" min="0" style="width:100px;" value="<?php echo esc_attr($lvl_value); ?>">
                                        <span class="description">(membership fee: $<?php echo esc_html(number_format((float) $lvl['price'], 2)); ?>)</span>
                                    </p>
                                <?php endforeach; ?>
                                <p class="description">Leave blank to make tickets unavailable for that level. Members without a paid membership are charged the membership fee plus the ticket price.</p>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="ticket_price_increase_at">Early-bird price ends</label></th>
                        <td>
                            <input type="datetime-local" name="ticket_price_increase_at" id="ticket_price_increase_at" value="<?php echo esc_attr(!empty($editing_event['ticket_price_increase_at']) ? mmgr_ticket_cutoff_local($editing_event['ticket_price_increase_at']) : ''); ?>">
                            <p><label for="ticket_price_increase">Increase per ticket: $</label>
                                <input type="number" name="ticket_price_increase" id="ticket_price_increase" min="0.01" max="99999999.99" step="0.01" value="<?php echo esc_attr(!empty($editing_event['ticket_price_increase_at']) ? $editing_event['ticket_price_increase'] : ''); ?>"></p>
                            <p class="description">Optional: enter both fields or leave both blank. The prices above apply until this time; the increase applies at and after it. Time zone: <?php echo esc_html(wp_timezone_string()); ?> (change in Membership Settings). Existing tickets are unchanged.</p>
                        </td>
                    </tr>

                    <tr>
                        <th>Payment Options</th>
                        <td>
                            <label style="display:block;margin-bottom:6px;">
                                <input type="checkbox" name="ticket_pay_cash" value="1" <?php checked($editing_event['ticket_pay_cash'] ?? 0, 1); ?>>
                                💵 Cash in person
                            </label>
                            <label style="display:block;">
                                <input type="checkbox" name="ticket_pay_etransfer" value="1" <?php checked($editing_event['ticket_pay_etransfer'] ?? 0, 1); ?>>
                                📧 Email money transfer
                            </label>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="ticket_etransfer_email">E-Transfer Email</label></th>
                        <td>
                            <input type="email" name="ticket_etransfer_email" id="ticket_etransfer_email" class="regular-text" value="<?php echo esc_attr($editing_event['ticket_etransfer_email'] ?? ''); ?>">
                            <p class="description">Where members should send email money transfers.</p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="ticket_instructions">Ticket Instructions</label></th>
                        <td>
                            <textarea name="ticket_instructions" id="ticket_instructions" class="large-text" rows="3"><?php echo esc_textarea($editing_event['ticket_instructions'] ?? ''); ?></textarea>
                            <p class="description">Optional extra information shown on the Buy Tickets page.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ticket_paid_holder_note">PAID TICKET HOLDER NOTE</label></th>
                        <td>
                            <textarea name="ticket_paid_holder_note" id="ticket_paid_holder_note" class="large-text" rows="4"><?php echo esc_textarea($editing_event['ticket_paid_holder_note'] ?? ''); ?></textarea>
                            <p class="description">Shown only to this event's paid ticket holders under Your upcoming events on their digital membership card. Use this for a private party address or note; it is not shown in advertisements or payment instructions.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ticket_reserved_holder_note">RESERVED TICKET HOLDER NOTE</label></th>
                        <td>
                            <textarea name="ticket_reserved_holder_note" id="ticket_reserved_holder_note" class="large-text" rows="4"><?php echo esc_textarea($editing_event['ticket_reserved_holder_note'] ?? mmgr_default_reserved_ticket_note()); ?></textarea>
                            <p class="description">Shown on reserved tickets while payment is due.</p>
                        </td>
                    </tr>
                </table>
                
                <p>
                    <button type="submit" name="save_event" class="button button-primary">💾 Save Event</button>
                    <?php if ($editing_event): ?>
                        <a href="<?php echo admin_url('admin.php?page=membership_events'); ?>" class="button">Cancel</a>
                    <?php endif; ?>
                </p>
            </form>
        </div>
        
        <!-- Events List -->
        <div style="background:white;padding:20px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.1);">
            <h2>All Events</h2>
            
            <?php
            $events = $wpdb->get_results("SELECT * FROM $events_table ORDER BY event_date DESC, sort_order ASC", ARRAY_A);
            
            if (empty($events)):
                echo '<p style="color:#666;">No events created yet.</p>';
            else:
                $ticket_summaries = mmgr_get_event_ticket_sales_summaries();
                $ledger_table = $wpdb->prefix . 'membership_account_transactions';
                $has_ledger = $wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") === $ledger_table;
                $ledger_check_failed = !empty($wpdb->last_error);
                $ticket_activity = $has_ledger
                    ? "(SELECT a.activity FROM $ledger_table a
                        WHERE a.member_id = p.member_id AND a.event_id = p.event_id
                          AND a.activity IN ('ticket_sale', 'ticket_comp', 'ticket_removed')
                          AND a.created_at >= t.created_at
                        ORDER BY a.id DESC LIMIT 1)"
                    : 'NULL';
                $ticket_payment_method = $has_ledger
                    ? "(SELECT a.payment_method FROM $ledger_table a
                        WHERE a.member_id = p.member_id AND a.event_id = p.event_id
                          AND a.activity IN ('ticket_sale', 'ticket_comp', 'ticket_removed')
                          AND a.created_at >= t.created_at
                        ORDER BY a.id DESC LIMIT 1)"
                    : 'NULL';
                $checkins_ready = mmgr_ensure_event_ticket_checkins_table() && mmgr_ensure_checkin_scans_table();
                $attendee_rows = $checkins_ready ? $wpdb->get_results(
                    "SELECT p.event_id, p.member_id, m.name, m.first_name, m.last_name,
                            m.partner_name, m.partner_first_name, m.partner_last_name,
                            m.sex, m.partner_sex, m.level, m.vip, t.id AS ticket_id, t.vip_grant, t.reserved_amount,
                            $ticket_activity AS ticket_activity, $ticket_payment_method AS ticket_payment_method,
                            EXISTS (
                                SELECT 1 FROM {$wpdb->prefix}membership_event_ticket_checkins c
                                WHERE c.ticket_id = t.id
                                  AND c.event_id = p.event_id
                                  AND c.member_id = p.member_id
                            ) AS ticket_used,
                            (SELECT c.scan_method FROM {$wpdb->prefix}membership_event_ticket_checkins c
                             WHERE c.ticket_id = t.id
                               AND c.event_id = p.event_id
                               AND c.member_id = p.member_id
                             LIMIT 1) AS ticket_scan_method,
                            (EXISTS (
                                SELECT 1 FROM {$wpdb->prefix}membership_checkin_scans s
                                WHERE s.member_id = p.member_id AND s.scan_date = e.event_date
                            ) OR EXISTS (
                                SELECT 1 FROM {$wpdb->prefix}membership_visits v
                                WHERE v.member_id = p.member_id
                                  AND v.visit_time >= e.event_date
                                  AND v.visit_time < DATE_ADD(e.event_date, INTERVAL 1 DAY)
                            )) AS membership_checkin,
                            (SELECT v.field_value FROM {$wpdb->prefix}membership_bio_field_values v
                             INNER JOIN {$wpdb->prefix}membership_bio_fields f ON f.id = v.field_id
                             WHERE v.member_id = p.member_id AND f.active = 1
                               AND LOWER(TRIM(f.field_name)) = 'fetlife name'
                               AND TRIM(v.field_value) <> ''
                             ORDER BY f.sort_order, f.id LIMIT 1) AS fetlife_name
                     FROM (
                         SELECT event_id, member_id FROM {$wpdb->prefix}membership_event_rsvps
                         UNION
                         SELECT event_id, member_id FROM {$wpdb->prefix}membership_member_event_tickets
                     ) p
                     LEFT JOIN {$wpdb->prefix}membership_events e ON e.id = p.event_id
                     LEFT JOIN {$wpdb->prefix}memberships m ON m.id = p.member_id
                     LEFT JOIN {$wpdb->prefix}membership_member_event_tickets t
                       ON t.event_id = p.event_id AND t.member_id = p.member_id
                     ORDER BY m.last_name, m.first_name, p.member_id",
                    ARRAY_A
                ) : null;
                if ($ledger_check_failed || !empty($wpdb->last_error)) {
                    $attendee_rows = null;
                }
                $attendees_by_event = array();
                if ($attendee_rows !== null) {
                    foreach ($attendee_rows as $attendee) {
                        $attendees_by_event[(int) $attendee['event_id']][] = $attendee;
                    }
                }
                echo '<table class="widefat" style="margin-top:10px;">';
                echo '<thead><tr><th>Event Name</th><th>Date</th><th>Status</th><th>Tickets Assigned (including reservations)</th><th>Actions</th></tr></thead><tbody>';
                
                foreach ($events as $event):
                    $status = $event['active'] ? '✓ Active' : '⊘ Inactive';
                    if (!empty($event['tickets_enabled'])) {
                        $status .= '<br>🎟️ Tickets on sale';
                    }
                    $is_past = strtotime($event['event_date']) < strtotime('today') ? ' (Past)' : '';
                    echo '<tr>';
                    $event_id = (int) $event['id'];
                    echo '<td><strong>' . esc_html($event['event_name']) . '</strong>' . $is_past;
                    echo '<br><button type="button" class="button button-small mmgr-show-attendees" data-dialog="mmgr-attendees-' . $event_id . '">View attendees</button></td>';
                    echo '<td>' . esc_html(date('M d, Y', strtotime($event['event_date']))) . '</td>';
                    echo '<td>' . $status . '</td>';
                    $summary = $ticket_summaries[(int) $event['id']] ?? array('total' => 0, 'single_men' => 0, 'single_ladies' => 0, 'couples' => 0, 'other' => 0);
                    echo '<td><strong>Total: ' . (int) $summary['total'] . '</strong>';
                    echo '<br>Single men: ' . (int) $summary['single_men'];
                    echo '<br>Single ladies: ' . (int) $summary['single_ladies'];
                    echo '<br>Couples: ' . (int) $summary['couples'];
                    if ($summary['other'] > 0) {
                        echo '<br>Other / unspecified: ' . (int) $summary['other'];
                    }
                    echo '<br><small>A total of ' . (int) $summary['total'] . ' people are coming.</small></td>';
                    echo '<td>';
                    echo '<a href="' . admin_url('admin.php?page=membership_events&edit=' . $event['id']) . '" class="button button-small">✏️ Edit</a> ';
                    echo '<a href="' . wp_nonce_url(admin_url('admin.php?page=membership_events&delete=' . $event['id']), 'delete_event_' . $event['id']) . '" class="button button-small" style="color:#d63638;" onclick="return confirm(\'Delete this event?\');">🗑️ Delete</a>';
                    echo '</td>';
                    echo '</tr>';
                endforeach;
                
                echo '</tbody></table>';
                foreach ($events as $event):
                    $event_id = (int) $event['id'];
                    $event_is_past = $event['event_date'] < substr(current_time('mysql'), 0, 10);
                    echo '<dialog id="mmgr-attendees-' . $event_id . '" aria-labelledby="mmgr-attendees-title-' . $event_id . '" style="width:min(700px,90vw);max-height:80vh;overflow:auto;padding:20px;border:1px solid #888;border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,.3);">';
                    echo '<h2 id="mmgr-attendees-title-' . $event_id . '">Attendees: ' . esc_html($event['event_name']) . '</h2>';
                    echo '<p>Includes ticket holders and members who marked themselves as going. A paid or COMP ticket is used once the member is checked in by staff on the event date; no-shows have no recorded check-in and may include unrecorded admissions. Same-day membership check-ins are not linked to an event, so they count for every event that day. Cash payments show the recorded payment method, not where payment occurred.</p>';
                    if ($attendee_rows === null) {
                        echo '<p>Unable to load attendees. Please try again or check database access.</p>';
                    } elseif (empty($attendees_by_event[$event_id])) {
                        echo '<p>No attendees yet.</p>';
                    } else {
                        echo '<table class="widefat striped"><thead><tr><th>Attendee</th><th>Ticket</th><th>Event check-in</th><th>Same-day membership check-in</th></tr></thead><tbody>';
                        foreach ($attendees_by_event[$event_id] as $attendee) {
                            $name = trim(($attendee['first_name'] ?? '') . ' ' . ($attendee['last_name'] ?? ''));
                            $name = $name !== '' ? $name : ($attendee['name'] ?: 'Member #' . (int) $attendee['member_id']);
                            $partner = trim(($attendee['partner_first_name'] ?? '') . ' ' . ($attendee['partner_last_name'] ?? ''));
                            $partner = $partner !== '' ? $partner : ($attendee['partner_name'] ?? '');
                            $sex = trim((string) ($attendee['sex'] ?? '')) ?: 'Not specified';
                            $partner_sex = trim((string) ($attendee['partner_sex'] ?? '')) ?: 'Not specified';
                            echo '<tr><td>' . esc_html($name);
                            if (trim((string) ($attendee['fetlife_name'] ?? '')) !== '') {
                                echo ' (' . esc_html($attendee['fetlife_name']) . ')';
                            }
                            echo ' — ' . esc_html($sex);
                            if (mmgr_ticket_member_category($attendee) === 'couples') {
                                echo '<br>' . esc_html($partner !== '' ? $partner : 'Partner name not specified') . ' — ' . esc_html($partner_sex);
                            }
                            if (!empty($attendee['vip'])) {
                                echo '<br><strong>VIP</strong>';
                            }
                            if (empty($attendee['ticket_id'])) {
                                $ticket_status = 'RSVP only — no ticket';
                            } elseif (isset($attendee['reserved_amount'])) {
                                $ticket_status = 'RESERVED — $' . number_format((float) $attendee['reserved_amount'], 2) . ' DUE';
                            } elseif (!empty($attendee['vip_grant']) || $attendee['ticket_activity'] === 'ticket_comp') {
                                $ticket_status = "COMP'D";
                            } elseif ($attendee['ticket_activity'] === 'ticket_sale') {
                                $ticket_status = strcasecmp($attendee['ticket_payment_method'] ?? '', 'Cash') === 0 ? 'Paid cash' : 'Paid';
                            } else {
                                $ticket_status = 'Ticket — payment status unknown';
                            }
                            $checkin_style = '';
                            // A NULL reservation means paid or COMP; any same-day staff check-in uses that ticket.
                            $paid_ticket = !empty($attendee['ticket_id']) && !isset($attendee['reserved_amount']);
                            if (!empty($attendee['ticket_used']) || ($paid_ticket && !empty($attendee['membership_checkin']))) {
                                $checkin_status = 'TICKET USED';
                            } elseif (empty($attendee['ticket_id'])) {
                                $checkin_status = 'No event check-in';
                            } elseif (!$event_is_past) {
                                $checkin_status = 'Not checked in yet';
                            } else {
                                $checkin_status = 'No show — no event check-in recorded';
                                if (isset($attendee['reserved_amount'])) {
                                    $checkin_style = ' style="color:#b00020;font-weight:bold;"';
                                } elseif (empty($attendee['vip_grant']) && $attendee['ticket_activity'] === 'ticket_sale') {
                                    $checkin_style = ' style="color:#ad1457;font-weight:bold;"';
                                }
                            }
                            echo '</td><td>' . esc_html($ticket_status) . '</td><td' . $checkin_style . '>' . esc_html($checkin_status) . '</td><td>' . (!empty($attendee['membership_checkin']) ? 'Checked in' : 'No record') . '</td></tr>';
                        }
                        echo '</tbody></table>';
                    }
                    echo '<form method="dialog" style="margin-top:15px;"><button type="submit" class="button">Close</button></form></dialog>';
                endforeach;
                ?>
                <script>
                document.querySelectorAll('.mmgr-show-attendees').forEach(function (button) {
                    button.addEventListener('click', function () {
                        document.getElementById(button.dataset.dialog).showModal();
                    });
                });
                </script>
                <?php
            endif;
            ?>
        </div>
    </div>
</div>
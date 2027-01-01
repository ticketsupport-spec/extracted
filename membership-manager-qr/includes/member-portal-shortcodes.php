<?php
if (!defined('ABSPATH')) exit;

function mmgr_portal_login_notice() {
    return '<div class="mmgr-portal-card"><p>Please log in to access this page.</p><p><a href="'
        . esc_url(home_url('/member-login/')) . '">Member login</a></p></div>';
}

add_action('template_redirect', function() {
    if (!isset($_GET['action']) || $_GET['action'] !== 'logout') {
        return;
    }

    $page = get_queried_object();
    if (is_page(array('member-dashboard')) ||
        (!empty($page->post_content) && has_shortcode($page->post_content, 'mmgr_member_dashboard'))) {
        mmgr_logout_member();
    }
});

add_action('template_redirect', function() {
    $page = get_queried_object();
    if (!is_page(array('member-login')) &&
        (empty($page->post_content) || !has_shortcode($page->post_content, 'mmgr_member_login'))) {
        return;
    }

    $member = mmgr_get_current_member();
    if ($member) {
        $dashboard_url = add_query_arg('usercod', $member['member_code'], home_url('/member-dashboard/'));
        wp_safe_redirect($dashboard_url);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['member_login'])) {
        return;
    }

    if (!isset($_POST['login_nonce']) || !wp_verify_nonce($_POST['login_nonce'], 'mmgr_member_login')) {
        $GLOBALS['mmgr_member_login_error'] = 'Security check failed.';
        return;
    }

    $email = sanitize_email($_POST['email']);
    $password = $_POST['password'];

    global $wpdb;
    $member_for_log = $wpdb->get_row($wpdb->prepare(
        "SELECT id, email FROM {$wpdb->prefix}memberships WHERE email = %s",
        $email
    ), ARRAY_A);

    $result = mmgr_verify_member_login($email, $password);

    if (is_array($result) && isset($result['error']) && $result['error'] === 'no_password') {
        mmgr_log_login_attempt($email, $member_for_log ? $member_for_log['id'] : null, $member_for_log ? $member_for_log['email'] : null, false, 'no_password');
        $GLOBALS['mmgr_member_login_error'] = 'You haven\'t set up your password yet. Please check your email for the setup link.';
    } elseif ($result) {
        mmgr_log_login_attempt($email, $result['id'], $result['email'], true);
        mmgr_create_member_session($result['id'], $email);
        $dashboard_url = add_query_arg('usercod', $result['member_code'], home_url('/member-dashboard/'));
        wp_safe_redirect($dashboard_url);
        exit;
    } else {
        mmgr_log_login_attempt($email, $member_for_log ? $member_for_log['id'] : null, $member_for_log ? $member_for_log['email'] : null, false, 'invalid_credentials');
        $GLOBALS['mmgr_member_login_error'] = 'Invalid email or password.';
    }
});

function mmgr_get_portal_navigation($active_page = '', $member = null) {
    // Build a member-specific query suffix so that each member's URLs are unique.
    // This prevents NGINX from serving a page cached for one member to another.
    $uc = ($member && !empty($member['member_code'])) ? rawurlencode($member['member_code']) : '';

    $dashboard_url  = $uc ? home_url('/member-dashboard/?usercod=' . $uc)  : home_url('/member-dashboard/');
    $activity_url   = $uc ? home_url('/member-activity/?usercod=' . $uc)   : home_url('/member-activity/');
    $messages_url   = $uc ? home_url('/member-messages/?usercod=' . $uc)   : home_url('/member-messages/');
    $profile_url    = $uc ? home_url('/member-profile/?usercod=' . $uc)    : home_url('/member-profile/');
    $community_url  = $uc ? home_url('/member-community/?usercod=' . $uc)  : home_url('/member-community/');
    $directory_url  = $uc ? home_url('/members-directory/?usercod=' . $uc) : home_url('/members-directory/');
    $events_url     = $uc ? home_url('/member-events/?usercod=' . $uc)     : home_url('/member-events/');
    $coc_url        = $uc ? home_url('/member-code-of-conduct/?usercod=' . $uc) : home_url('/member-code-of-conduct/');
    $help_url       = $uc ? home_url('/member-help/?usercod=' . $uc)       : home_url('/member-help/');
    $logout_url     = $uc ? home_url('/member-dashboard/?usercod=' . $uc . '&action=logout') : home_url('/member-dashboard/?action=logout');

    // Pending friend request count for nav badge
    $pending_fr_count = 0;
    if ( $member && ! empty( $member['id'] ) ) {
        $pending_fr_count = mmgr_get_pending_friend_request_count( (int) $member['id'] );
    }

    // Initial counts for the stats bar (hydrated server-side; JS will keep them fresh)
    $initial_messages = 0;
    $initial_likes    = 0;
    $initial_events   = 0;
    $initial_awards   = '';
    if ( $member && ! empty( $member['id'] ) ) {
        global $wpdb;
        $mid = (int) $member['id'];

        $messages_table = $wpdb->prefix . 'membership_messages';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $messages_table ) . "'" ) === $messages_table ) {
            $initial_messages = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `" . esc_sql( $messages_table ) . "`
                 WHERE to_member_id = %d AND read_at IS NULL AND deleted_by_receiver = 0",
                $mid
            ) );
        }

        if ( function_exists( 'mmgr_count_received_likes' ) ) {
            $initial_likes = mmgr_count_received_likes( $mid );
        }

        $events_table = $wpdb->prefix . 'membership_events';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $events_table ) . "'" ) === $events_table ) {
            $initial_events = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM `" . esc_sql( $events_table ) . "` WHERE active = 1 AND " . mmgr_event_visibility_sql()
            );
        }

        if ( function_exists( 'mmgr_render_member_award_badges' ) ) {
            $initial_awards = mmgr_render_member_award_badges( $mid );
        }
    }

    ob_start();
    ?>

    
    <div class="mmgr-portal-nav-wrapper">

        <!-- Stats bar: shown above the menu on desktop; hidden on mobile (shown in toggle button instead) -->
        <div id="mmgr-nav-stats-bar" class="mmgr-nav-stats-bar">
            <span class="mmgr-nav-stat-item" title="Unread messages">
                <span class="mmgr-nav-stat-icon">💬</span>
                <span id="mmgr-stat-messages" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_messages ); ?></span>
            </span>
            <span class="mmgr-nav-stat-item" title="Likes received">
                <span class="mmgr-nav-stat-icon">❤️</span>
                <span id="mmgr-stat-likes" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_likes ); ?></span>
            </span>
            <span class="mmgr-nav-stat-item" title="Upcoming events">
                <span class="mmgr-nav-stat-icon">📅</span>
                <span id="mmgr-stat-events" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_events ); ?></span>
            </span>
            <span id="mmgr-stat-awards" class="mmgr-nav-stat-awards"><?php echo wp_kses_post( $initial_awards ); ?></span>
        </div>

        <button class="mmgr-nav-toggle-btn" onclick="document.getElementById('mmgr-nav-items').classList.toggle('active');">
            <span class="mmgr-nav-toggle-label">☰ MENU</span>
            <span class="mmgr-nav-toggle-stats">
                <span class="mmgr-nav-stat-item" title="Unread messages">
                    <span class="mmgr-nav-stat-icon">💬</span>
                    <span id="mmgr-stat-messages-mobile" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_messages ); ?></span>
                </span>
                <span class="mmgr-nav-stat-item" title="Likes received">
                    <span class="mmgr-nav-stat-icon">❤️</span>
                    <span id="mmgr-stat-likes-mobile" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_likes ); ?></span>
                </span>
                <span class="mmgr-nav-stat-item" title="Upcoming events">
                    <span class="mmgr-nav-stat-icon">📅</span>
                    <span id="mmgr-stat-events-mobile" class="mmgr-nav-stat-count"><?php echo esc_html( $initial_events ); ?></span>
                </span>
                <span id="mmgr-stat-awards-mobile" class="mmgr-nav-stat-awards"><?php echo wp_kses_post( $initial_awards ); ?></span>
                <span id="mmgr-nav-unread-badge" class="mmgr-nav-unread-badge" style="display:none;"></span>
            </span>
        </button>
        
        <div id="mmgr-nav-items" class="mmgr-nav-items-container">
            <a href="<?php echo esc_url($dashboard_url); ?>" class="<?php echo $active_page === 'dashboard' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_dashboard', '🏠 Dashboard')); ?></a>
            <a href="<?php echo esc_url($activity_url); ?>" class="<?php echo $active_page === 'activity' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_activity', '📊 Activity')); ?><?php if ($pending_fr_count > 0): ?> <span class="mmgr-nav-unread-badge" style="display:inline-block;"><?php echo $pending_fr_count; ?></span><?php endif; ?></a>
            <a href="<?php echo esc_url($messages_url); ?>" class="<?php echo $active_page === 'messages' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_messages', '💬 Messages')); ?> <span id="mmgr-messages-unread-badge" class="mmgr-nav-unread-badge" style="display:none;"></span></a>
            <a href="<?php echo esc_url($profile_url); ?>" class="<?php echo $active_page === 'profile' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_profile', '👤 Profile')); ?></a>
            <a href="<?php echo esc_url($community_url); ?>" class="<?php echo $active_page === 'community' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_community', '👥 Community')); ?></a>
			<a href="<?php echo esc_url($directory_url); ?>" class="<?php echo $active_page === 'directory' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_directory', '📋 Directory')); ?></a>
			<a href="<?php echo esc_url($events_url); ?>" class="<?php echo $active_page === 'events' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_events', '📅 Events')); ?></a>
			<a href="<?php echo esc_url($coc_url); ?>" class="<?php echo $active_page === 'coc' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_coc', '📜 Code of Conduct')); ?></a>
			<a href="<?php echo esc_url($help_url); ?>" class="<?php echo $active_page === 'help' ? 'active' : ''; ?>"><?php echo esc_html(get_option('mmgr_portal_nav_help', '❓ Help')); ?></a>
			<a href="<?php echo esc_url($logout_url); ?>" class="logout"><?php echo esc_html(get_option('mmgr_portal_nav_logout', '🚪 Logout')); ?></a>
        </div>
    </div>
    <?php if ($member && $active_page !== 'profile' &&
        (empty($member['community_alias']) || empty($member['community_bio']) || empty($member['community_photo_url']))): ?>
        <div class="mmgr-profile-reminder" role="status" style="background:#fff3cd;border-left:4px solid #ff9800;padding:15px;margin-bottom:20px;border-radius:6px;">
            Please fill in your <a href="<?php echo esc_url($profile_url); ?>"><strong>PROFILE</strong></a>. Add a community alias, bio and photo.
        </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}


/**
 * Render event descriptions, expanding only WordPress galleries.
 */
function mmgr_render_event_description($description) {
    $html = wp_kses_post(wpautop($description));
    if (strpos($html, '[gallery') !== false) {
        $html = shortcode_unautop($html);
        $html = preg_replace_callback('/' . get_shortcode_regex(array('gallery')) . '/', 'do_shortcode_tag', $html);
    }
    return '<style>.mmgr-event-description img { max-width:100%; height:auto; }</style>'
        . '<div class="mmgr-event-description" style="overflow-wrap:anywhere;">' . $html . '</div>';
}

/**
 * Render an RSVP button for an event card.
 */
function mmgr_render_event_rsvp_button($event_id, $is_going, $handler, $position = 'bottom') {
    $event_id = (int) $event_id;
    $button_id = 'rsvp-btn-' . ($position === 'top' ? 'top-' : '') . $event_id;
    $label = $is_going ? '✅ Going – Remove Me' : '📌 Mark as Going';
    $background = $is_going ? '#28a745' : '#9b51e0';

    return '<button id="' . esc_attr($button_id) . '" data-rsvp-event="' . $event_id . '"'
        . ' onclick="' . esc_attr($handler) . '(' . $event_id . ', this)"'
        . ' style="margin-bottom:12px;padding:8px 16px;border:none;border-radius:6px;cursor:pointer;font-size:13px;font-weight:bold;background:'
        . $background . ';color:white;">' . $label . '</button>';
}

/**
 * Upcoming Events Widget for Portal Footer
 */
add_shortcode('mmgr_upcoming_events', function($atts) {
    $current_member = mmgr_get_current_member();
    if (!$current_member) {
        return '';
    }

    global $wpdb;
    $events_table = $wpdb->prefix . 'membership_events';
    $rsvps_table  = $wpdb->prefix . 'membership_event_rsvps';

    // Include events until 24 hours after they start.
    $events = $wpdb->get_results(
        "SELECT * FROM $events_table 
         WHERE active = 1 AND " . mmgr_event_visibility_sql() . "
         ORDER BY event_date ASC, sort_order ASC
         LIMIT 6",
        ARRAY_A
    );
    
    if (empty($events)) {
        return '<div class="mmgr-events-widget"><p style="text-align:center;color:#666;">No upcoming events scheduled.</p></div>';
    }

    // Build a map of event_id => array of display names for attendees
    $event_ids      = array_column($events, 'id');
    $placeholders   = implode(',', array_fill(0, count($event_ids), '%d'));
    $rsvp_rows      = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT r.event_id, r.member_id, m.community_alias, m.level, m.sex, m.community_photo_url
             FROM $rsvps_table r
             INNER JOIN {$wpdb->prefix}memberships m ON m.id = r.member_id
             WHERE r.event_id IN ($placeholders)
             ORDER BY r.created_at ASC",
            ...$event_ids
        ),
        ARRAY_A
    );

    // Group attendees by event_id
    $attendees_by_event = array();
    foreach ($rsvp_rows as $row) {
        $attendees_by_event[ $row['event_id'] ][] = $row;
    }

    // Determine which events the current member has RSVP'd to (single query)
    $my_rsvps = array();
    if ($current_member) {
        $member_rsvps = $wpdb->get_col($wpdb->prepare(
            "SELECT event_id FROM $rsvps_table WHERE member_id = %d AND event_id IN ($placeholders)",
            array_merge(array($current_member['id']), $event_ids)
        ));
        $my_rsvps = array_map('intval', $member_rsvps);
    }

    $ajax_url  = admin_url('admin-ajax.php');
    $rsvp_nonce = $current_member ? wp_create_nonce('mmgr_toggle_event_rsvp') : '';

    ob_start();
    ?>
    <div class="mmgr-events-widget" style="margin-top:20px;">
        <h3 style="color:#ce00ff;border-bottom:2px solid #ce00ff;padding-bottom:10px;margin-bottom:15px;">📅 Upcoming Events</h3>
        
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(250px, 1fr));gap:15px;">
            <?php foreach ($events as $event):
                $event_id    = (int) $event['id'];
                $is_going    = in_array($event_id, $my_rsvps, true);
                $attendees   = $attendees_by_event[$event_id] ?? array();
            ?>
                <div style="background:#f9f9f9;border:2px solid #9b51e0;border-radius:8px;overflow:hidden;transition:transform 0.2s;">
                    <?php if (!empty($event['image_url'])): ?>
                        <img src="<?php echo esc_url($event['image_url']); ?>" style="width:100%;height:180px;object-fit:cover;">
                    <?php else: ?>
                        <div style="width:100%;height:180px;background:linear-gradient(135deg, #9b51e0, #ce00ff);display:flex;align-items:center;justify-content:center;color:white;font-size:48px;">
                            📅
                        </div>
                    <?php endif; ?>

                    <?php if ($current_member): ?>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;padding:10px 15px 0;">
                            <?php echo mmgr_render_event_rsvp_button($event_id, $is_going, 'mmgrToggleRsvp', 'top'); ?>
                            <?php echo mmgr_render_buy_tickets_button($event, $current_member); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div style="padding:15px;">
                        <h4 style="margin:0 0 8px 0;color:#0073aa;">
                            <?php echo esc_html($event['event_name']); ?>
                        </h4>
                        
                        <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                            📆 <?php echo esc_html(date('M d, Y', strtotime($event['event_date']))); ?>
                        </p>
                        
                        <?php if (!empty($event['start_time'])): ?>
                            <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                                🕐 <?php echo esc_html(date('g:i A', strtotime($event['start_time']))); 
                                if (!empty($event['end_time'])) {
                                    echo ' - ' . esc_html(date('g:i A', strtotime($event['end_time'])));
                                }
                                ?>
                            </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($event['location'])): ?>
                            <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                                📍 <?php echo esc_html($event['location']); ?>
                            </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($event['description'])): ?>
                            <div style="margin:0 0 12px 0;color:#333;font-size:13px;line-height:1.5;">
                                <?php echo mmgr_render_event_description($event['description']); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($current_member): ?>
                            <?php echo mmgr_render_event_rsvp_button($event_id, $is_going, 'mmgrToggleRsvp'); ?>
                            <?php echo mmgr_render_buy_tickets_button($event, $current_member); ?>
                        <?php endif; ?>

                        <?php if (!empty($attendees)): ?>
                            <div id="rsvp-list-<?php echo $event_id; ?>" style="border-top:1px solid #ddd;padding-top:10px;margin-top:4px;">
                                <p style="margin:0 0 6px 0;font-size:12px;font-weight:bold;color:#555;">
                                    👥 Going (<?php echo count($attendees); ?>):
                                </p>
                                <div style="margin:0;font-size:12px;color:#666;line-height:1.6;display:flex;flex-wrap:wrap;gap:4px 8px;align-items:center;">
                                    <?php foreach ($attendees as $att):
                                        $att_name = esc_html(mmgr_event_attendee_display_name($att));
                                        $att_photo = !empty($att['community_photo_url']) ? esc_url($att['community_photo_url']) : '';
                                    ?>
                                        <span style="display:inline-flex;align-items:center;gap:3px;">
                                            <?php if ($att_photo): ?>
                                                <img src="<?php echo $att_photo; ?>" style="width:20px;height:20px;border-radius:50%;object-fit:cover;flex-shrink:0;" alt="">
                                            <?php else: ?>
                                                <span style="width:20px;height:20px;border-radius:50%;background:#ddd;display:inline-flex;align-items:center;justify-content:center;font-size:10px;flex-shrink:0;">👤</span>
                                            <?php endif; ?>
                                            <?php echo $att_name; ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div id="rsvp-list-<?php echo $event_id; ?>" style="border-top:1px solid #ddd;padding-top:10px;margin-top:4px;display:none;">
                                <p style="margin:0 0 6px 0;font-size:12px;font-weight:bold;color:#555;">👥 Going (0):</p>
                                <div style="margin:0;font-size:12px;color:#666;line-height:1.6;display:flex;flex-wrap:wrap;gap:4px 8px;align-items:center;"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($current_member): ?>
    <script>
    function mmgrToggleRsvp(eventId, btn) {
        btn.disabled = true;
        fetch('<?php echo esc_url($ajax_url); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_toggle_event_rsvp&event_id=' + eventId + '&nonce=<?php echo esc_js($rsvp_nonce); ?>'
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (!data.success) { alert(data.data || 'Error'); return; }
            var going = data.data.going;
            document.querySelectorAll('[data-rsvp-event="' + eventId + '"]').forEach(function(rsvpBtn) {
                rsvpBtn.textContent = going ? '✅ Going – Remove Me' : '📌 Mark as Going';
                rsvpBtn.style.background = going ? '#28a745' : '#9b51e0';
            });
            var listDiv = document.getElementById('rsvp-list-' + eventId);
            if (listDiv) {
                var countEl  = listDiv.querySelector('p:first-child');
                var namesEl  = listDiv.querySelector('div:last-child');
                if (countEl)  countEl.textContent = '👥 Going (' + data.data.count + '):';
                if (namesEl)  namesEl.innerHTML = data.data.attendees_html;
                listDiv.style.display = data.data.count > 0 ? '' : 'none';
            }
        })
        .catch(() => { btn.disabled = false; alert('Network error.'); });
    }
    </script>
    <?php endif;

    return ob_get_clean();
});

/**
 * AJAX: Toggle event RSVP ("Mark as Going")
 */
add_action('wp_ajax_nopriv_mmgr_toggle_event_rsvp', function() { do_action('wp_ajax_mmgr_toggle_event_rsvp'); });
add_action('wp_ajax_mmgr_toggle_event_rsvp', function() {
    check_ajax_referer('mmgr_toggle_event_rsvp', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error('Not logged in');
    }

    $event_id = intval($_POST['event_id']);
    if ($event_id <= 0) {
        wp_send_json_error('Invalid event');
    }

    global $wpdb;
    $events_table = $wpdb->prefix . 'membership_events';
    $rsvps_table  = $wpdb->prefix . 'membership_event_rsvps';

    // Verify the event exists and is active
    $event_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $events_table WHERE id = %d AND active = 1",
        $event_id
    ));
    if (!$event_exists) {
        wp_send_json_error('Event not found');
    }

    // Toggle RSVP
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $rsvps_table WHERE event_id = %d AND member_id = %d",
        $event_id,
        $member['id']
    ));

    if ($existing) {
        $wpdb->delete($rsvps_table, array('event_id' => $event_id, 'member_id' => $member['id']));
        $going = false;
    } else {
        $wpdb->insert($rsvps_table, array(
            'event_id'   => $event_id,
            'member_id'  => $member['id'],
            'created_at' => current_time('mysql'),
        ));
        $going = true;
    }

    // Get updated attendee list for this event
    $rsvp_rows = $wpdb->get_results($wpdb->prepare(
        "SELECT r.member_id, m.community_alias, m.level, m.sex, m.community_photo_url
         FROM $rsvps_table r
         INNER JOIN {$wpdb->prefix}memberships m ON m.id = r.member_id
         WHERE r.event_id = %d
         ORDER BY r.created_at ASC",
        $event_id
    ), ARRAY_A);

    $attendees_html = '';
    foreach ($rsvp_rows as $row) {
        $name  = esc_html(mmgr_event_attendee_display_name($row));
        $photo = !empty($row['community_photo_url']) ? esc_url($row['community_photo_url']) : '';
        $avatar = $photo
            ? '<img src="' . $photo . '" style="width:20px;height:20px;border-radius:50%;object-fit:cover;flex-shrink:0;" alt="">'
            : '<span style="width:20px;height:20px;border-radius:50%;background:#ddd;display:inline-flex;align-items:center;justify-content:center;font-size:10px;flex-shrink:0;">👤</span>';
        $attendees_html .= '<span style="display:inline-flex;align-items:center;gap:3px;">' . $avatar . ' ' . $name . '</span>';
    }

    wp_send_json_success(array(
        'going'          => $going,
        'count'          => count($rsvp_rows),
        'attendees_html' => $attendees_html,
    ));
});

/**
 * Display the member's prepaid upcoming events below their digital card.
 */
function mmgr_render_member_paid_events($member) {
    if (!$member || empty($member['id'])) {
        return '';
    }
    $events = mmgr_get_member_paid_events((int) $member['id']);
    $admission = strpos(strtolower(trim($member['level'] ?? '')), 'couple') !== false ? 'ADMIT TWO' : 'ADMIT ONE';
    $ticket_images = array();
    foreach (array('top', 'bottom') as $position) {
        $image_id = (int) get_option('mmgr_ticket_' . $position . '_image_id', 0);
        $ticket_images[$position] = $image_id ? wp_get_attachment_image_url($image_id, 'full') : '';
    }
    ob_start();
    ?>
    <section class="mmgr-paid-events" style="margin-top:24px;text-align:left;">
        <h4 style="margin:0 0 12px;">Your upcoming events</h4>
        <?php if (empty($events)): ?>
            <p style="color:#666;font-size:14px;">No prepaid event tickets yet.</p>
        <?php else: ?>
            <?php foreach ($events as $event): ?>
                <div class="mmgr-paid-event mmgr-event-ticket" style="background:#fff4d6;color:#493712;margin-bottom:20px;overflow-wrap:anywhere;box-shadow:0 3px 10px rgba(0,0,0,.12);">
                    <?php if ($ticket_images['top']): ?>
                        <img class="mmgr-ticket-top-image" src="<?php echo esc_url($ticket_images['top']); ?>" alt="" style="display:block;width:100%;height:auto;">
                    <?php else: ?>
                        <div aria-hidden="true" style="height:12px;background:radial-gradient(circle at 10px 0,transparent 6px,#d9a441 7px) 0 0/20px 12px repeat-x;"></div>
                    <?php endif; ?>
                    <div style="padding:16px;">
                    <div class="mmgr-ticket-admission" style="border-bottom:2px dashed #b48836;padding-bottom:12px;margin-bottom:12px;text-align:center;font-size:24px;font-weight:800;letter-spacing:2px;"><span aria-hidden="true">🎟️</span> <?php echo esc_html($admission); ?></div>
                    <span style="display:inline-block;background:<?php echo isset($event['reserved_amount']) ? '#b00000' : '#167443'; ?>;color:#fff;border-radius:20px;padding:4px 12px;font-size:12px;font-weight:bold;margin-bottom:8px;"><?php echo isset($event['reserved_amount']) ? 'RESERVED — $' . esc_html(number_format((float) $event['reserved_amount'], 2)) . ' DUE' : (!empty($event['vip_grant']) ? "VIP COMP'D" : 'PAID'); ?></span>
                    <h5 style="margin:0 0 6px;font-size:17px;"><?php echo esc_html($event['event_name']); ?></h5>
                    <time datetime="<?php echo esc_attr($event['event_date']); ?>" style="color:#43564b;font-size:14px;"><?php echo esc_html(date_i18n('F j, Y', strtotime($event['event_date']))); ?></time>
                    <?php if (!empty($event['start_time'])): ?>
                        <span style="color:#43564b;font-size:14px;"> · <?php echo esc_html(date_i18n('g:i A', strtotime($event['start_time']))); ?></span>
                    <?php endif; ?>
                    <?php if (isset($event['reserved_amount'])): ?>
                        <div class="mmgr-reserved-ticket-holder-note" style="margin-top:12px;color:#b00000;font-size:14px;">
                            <strong>Reserved ticket</strong>
                            <p style="margin:6px 0 0;"><?php echo nl2br(esc_html($event['ticket_reserved_holder_note'] ?? mmgr_default_reserved_ticket_note())); ?></p>
                        </div>
                    <?php elseif (isset($event['ticket_paid_holder_note']) && trim($event['ticket_paid_holder_note']) !== ''): ?>
                        <div class="mmgr-paid-ticket-holder-note" style="margin-top:12px;color:#43564b;font-size:14px;">
                            <strong>Ticket Holder Info</strong>
                            <p style="margin:6px 0 0;"><?php echo nl2br(esc_html($event['ticket_paid_holder_note'])); ?></p>
                        </div>
                    <?php endif; ?>
                    </div>
                    <?php if ($ticket_images['bottom']): ?>
                        <img class="mmgr-ticket-bottom-image" src="<?php echo esc_url($ticket_images['bottom']); ?>" alt="" style="display:block;width:100%;height:auto;">
                    <?php else: ?>
                        <div aria-hidden="true" style="height:12px;background:radial-gradient(circle at 10px 12px,transparent 6px,#d9a441 7px) 0 0/20px 12px repeat-x;"></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Ticket status for paid attendees, or "BUY TICKETS" when tickets are on sale.
 */
function mmgr_render_buy_tickets_button($event, $member) {
    if ($member && mmgr_member_has_event_ticket((int) $member['id'], (int) $event['id'])) {
        return '<span class="mmgr-paid-ticket-status"'
            . ' style="display:inline-block;margin-bottom:12px;padding:8px 16px;border-radius:6px;font-size:13px;font-weight:bold;background:#28a745;color:white;">'
            . '✅ YOU ARE GOING</span>';
    }
    if (empty($event['tickets_enabled'])) {
        return '';
    }
    $capacity_reason = mmgr_event_ticket_capacity_reason($event, $member);
    if ($capacity_reason !== '') {
        return '<span class="mmgr-sold-out-status" aria-disabled="true"'
            . ' style="display:inline-block;margin-bottom:12px;padding:8px 16px;border-radius:6px;font-size:13px;font-weight:bold;background:#666;color:white;">'
            . esc_html($capacity_reason === 'total' ? 'SOLD OUT' : mmgr_event_ticket_sold_out_message($capacity_reason)) . '</span>';
    }
    return '<a href="' . esc_url(mmgr_event_tickets_url((int) $event['id'], $member)) . '" class="mmgr-buy-tickets-btn"'
        . ' style="display:inline-block;margin-bottom:12px;padding:8px 16px;border:none;border-radius:6px;font-size:13px;font-weight:bold;background:#ff9800;color:white;text-decoration:none;">'
        . '🎟️ BUY TICKETS</a>';
}

/**
 * Render the "Buy Tickets" view for a single event.
 *
 * @param array $member    Logged-in member.
 * @param int   $event_id  Event ID.
 * @return string HTML.
 */
function mmgr_render_event_tickets_page($member, $event_id) {
    global $wpdb;
    $events_table = $wpdb->prefix . 'membership_events';

    $event = $event_id > 0 ? $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $events_table WHERE id = %d AND active = 1 AND " . mmgr_event_visibility_sql(),
        $event_id
    ), ARRAY_A) : null;

    $uc = !empty($member['member_code']) ? rawurlencode($member['member_code']) : '';
    $events_url = $uc ? home_url('/member-events/?usercod=' . $uc) : home_url('/member-events/');
    $money = function($amount) {
        return '$' . number_format((float) $amount, 2);
    };
    $capacity_reason = $event && !empty($event['tickets_enabled']) &&
        !mmgr_member_has_event_ticket((int) $member['id'], (int) $event['id'])
        ? mmgr_event_ticket_capacity_reason($event, $member) : '';

    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <?php echo mmgr_get_portal_navigation('events', $member); ?>

        <div class="mmgr-portal-titlecc">
            <h1>🎟️ Buy Tickets</h1>
        </div>

        <p><a href="<?php echo esc_url($events_url); ?>">← Back to Upcoming Events</a></p>

        <?php if (!$event || empty($event['tickets_enabled'])): ?>
            <div class="mmgr-portal-card">
                <p style="text-align:center;color:#666;">Tickets are not available for this event.</p>
            </div>
        <?php elseif (mmgr_member_has_event_ticket((int) $member['id'], (int) $event['id'])): ?>
            <div class="mmgr-portal-card"><p><?php echo !empty($member['vip']) ? "VIP COMP'D TICKET — " : ''; ?>YOU ARE GOING. You already have a ticket to this event.</p></div>
        <?php elseif ($capacity_reason !== ''): ?>
            <div class="mmgr-portal-card"><p><?php echo esc_html(mmgr_event_ticket_sold_out_message($capacity_reason)); ?></p></div>
        <?php else:
            $calc = mmgr_calculate_event_ticket_total($event, $member);
            ob_start();
        ?>
            <div class="mmgr-portal-card mmgr-event-tickets" style="background:#fff;border:2px solid #9b51e0;border-radius:8px;overflow:hidden;">
                <?php if (!empty($event['image_url'])): ?>
                    <img src="<?php echo esc_url($event['image_url']); ?>" style="width:100%;max-height:300px;object-fit:cover;" alt="">
                <?php endif; ?>

                <div style="padding:15px;">
                    <h2 style="margin:0 0 8px 0;color:#0073aa;"><?php echo esc_html($event['event_name']); ?></h2>
                    <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                        📆 <?php echo esc_html(date('M d, Y', strtotime($event['event_date']))); ?>
                    </p>
                    <?php if (!empty($event['start_time'])): ?>
                        <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                            🕐 <?php echo esc_html(date('g:i A', strtotime($event['start_time'])));
                            if (!empty($event['end_time'])) {
                                echo ' - ' . esc_html(date('g:i A', strtotime($event['end_time'])));
                            }
                            ?>
                        </p>
                    <?php endif; ?>
                    <?php if (!empty($event['location'])): ?>
                        <p style="margin:0 0 8px 0;color:#666;font-size:14px;">📍 <?php echo esc_html($event['location']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($event['description'])): ?>
                        <div style="margin:0 0 12px 0;color:#333;font-size:14px;line-height:1.5;">
                            <?php echo mmgr_render_event_description($event['description']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php $event_info_html = ob_get_clean(); ?>

            <div class="mmgr-portal-card" style="margin-top:20px;">
                <h3 style="margin-top:0;">🧾 Your Ticket Total</h3>
                <?php if (!$calc['available']): ?>
                    <p style="color:#d63638;">Tickets for this event are not available for your membership level (<?php echo esc_html($calc['level']); ?>). Please contact us for details.</p>
                <?php else: ?>
                    <table class="mmgr-ticket-breakdown" style="width:100%;max-width:450px;border-collapse:collapse;">
                        <tr>
                            <td style="padding:6px 0;">Event ticket (<?php echo esc_html($calc['level']); ?>)</td>
                            <td style="padding:6px 0;text-align:right;"><?php echo esc_html($money($calc['ticket_price'])); ?></td>
                        </tr>
                        <?php if ($calc['membership_due']): ?>
                            <tr>
                                <td style="padding:6px 0;">Membership fee (<?php echo esc_html($calc['level']); ?>)</td>
                                <td style="padding:6px 0;text-align:right;"><?php echo esc_html($money($calc['membership_fee'])); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr style="border-top:2px solid #333;font-weight:bold;font-size:16px;">
                            <td style="padding:8px 0;">Total</td>
                            <td style="padding:8px 0;text-align:right;" class="mmgr-ticket-total"><?php echo esc_html($money($calc['total'])); ?></td>
                        </tr>
                    </table>
                    <?php if ($calc['membership_due']): ?>
                        <p style="margin-top:10px;padding:10px;background:#fff3cd;border-left:4px solid #ff9800;border-radius:4px;font-size:13px;">
                            Your account does not have a paid membership, so the membership fee is included in your total.
                        </p>
                    <?php else: ?>
                        <p style="margin-top:10px;color:#28a745;font-size:13px;">✅ Your membership is paid – you only pay the event ticket price.</p>
                    <?php endif; ?>
                    <?php if (!empty($event['ticket_price_increase_at'])): ?>
                        <p>Ticket prices increase by <?php echo esc_html($money($event['ticket_price_increase'])); ?> at
                            <?php echo esc_html(str_replace('T', ' ', mmgr_ticket_cutoff_local($event['ticket_price_increase_at'])) . ' ' . wp_timezone_string()); ?>.
                            <?php echo nl2br(esc_html(mmgr_get_ticket_price_notice())); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($calc['available']): ?>
                <div class="mmgr-portal-card" style="margin-top:20px;">
                    <h3 style="margin-top:0;">💳 How to Buy</h3>
                    <?php if (!empty($event['ticket_limit']) || !empty($event['ticket_limit_single_men']) ||
                        !empty($event['ticket_limit_single_ladies']) || !empty($event['ticket_limit_couples'])): ?>
                        <p><?php echo esc_html(mmgr_get_ticket_availability_notice()); ?></p>
                    <?php endif; ?>
                    <?php if (empty($event['ticket_pay_cash']) && empty($event['ticket_pay_etransfer'])): ?>
                        <p>Please contact us to arrange payment for your ticket.</p>
                    <?php endif; ?>

                    <?php if (!empty($event['ticket_pay_cash'])): ?>
                        <div class="mmgr-ticket-pay-cash" style="margin-bottom:15px;">
                            <h4 style="margin:0 0 5px 0;">💵 Cash in Person</h4>
                            <p style="margin:0;">Pay <strong><?php echo esc_html($money($calc['total'])); ?></strong> in cash to a staff member in person.</p>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($event['ticket_pay_etransfer'])): ?>
                        <div class="mmgr-ticket-pay-etransfer" style="margin-bottom:15px;">
                            <h4 style="margin:0 0 5px 0;">📧 Email Money Transfer</h4>
                            <p style="margin:0;">
                                Send an email money transfer of <strong><?php echo esc_html($money($calc['total'])); ?></strong>
                                <?php if (!empty($event['ticket_etransfer_email'])): ?>
                                    to <strong><?php echo esc_html($event['ticket_etransfer_email']); ?></strong><?php endif; ?>.
                                Please include your name and "<?php echo esc_html($event['event_name']); ?>" in the message.
                            </p>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($event['ticket_instructions'])): ?>
                        <div style="margin-top:10px;font-size:14px;line-height:1.5;">
                            <?php echo nl2br(esc_html($event['ticket_instructions'])); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div style="margin-top:20px;"><?php echo $event_info_html; ?></div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Member Events Portal Page
 */
add_shortcode('mmgr_member_events', function() {
    nocache_headers();

    $member = mmgr_get_current_member();
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;

    if (isset($_GET['tickets'])) {
        return mmgr_render_event_tickets_page($member, intval($_GET['tickets']));
    }

    global $wpdb;
    $events_table = $wpdb->prefix . 'membership_events';
    $rsvps_table  = $wpdb->prefix . 'membership_event_rsvps';

    // Include events until 24 hours after they start.
    $events = $wpdb->get_results(
        "SELECT * FROM $events_table
         WHERE active = 1 AND " . mmgr_event_visibility_sql() . "
         ORDER BY event_date ASC, sort_order ASC",
        ARRAY_A
    );
    $past_events = $wpdb->get_results(
        "SELECT * FROM $events_table
         WHERE active = 1 AND NOT (" . mmgr_event_visibility_sql() . ")
         ORDER BY event_date DESC, start_time DESC, sort_order ASC",
        ARRAY_A
    );

    // Build attendee map
    $attendees_by_event = array();
    $my_rsvps = array();
    if (!empty($events)) {
        $event_ids    = array_column($events, 'id');
        $placeholders = implode(',', array_fill(0, count($event_ids), '%d'));

        $rsvp_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT r.event_id, r.member_id, m.community_alias, m.level, m.sex, m.community_photo_url
                 FROM $rsvps_table r
                 INNER JOIN {$wpdb->prefix}memberships m ON m.id = r.member_id
                 WHERE r.event_id IN ($placeholders)
                 ORDER BY r.created_at ASC",
                ...$event_ids
            ),
            ARRAY_A
        );

        foreach ($rsvp_rows as $row) {
            $attendees_by_event[ $row['event_id'] ][] = $row;
        }

        $member_rsvps = $wpdb->get_col($wpdb->prepare(
            "SELECT event_id FROM $rsvps_table WHERE member_id = %d AND event_id IN ($placeholders)",
            array_merge(array($member['id']), $event_ids)
        ));
        $my_rsvps = array_map('intval', $member_rsvps);
    }

    $ajax_url  = admin_url('admin-ajax.php');
    $rsvp_nonce = wp_create_nonce('mmgr_toggle_event_rsvp');

    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <?php echo mmgr_get_portal_navigation('events', $member); ?>

        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_events', '📅 Upcoming Events')); ?></h1>
        </div>

        <?php if (empty($events)): ?>
            <div class="mmgr-portal-card">
                <p style="text-align:center;color:#666;">No upcoming events scheduled.</p>
            </div>
        <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:20px;margin-top:20px;">
                <?php foreach ($events as $event):
                    $event_id  = (int) $event['id'];
                    $is_going  = in_array($event_id, $my_rsvps, true);
                    $attendees = $attendees_by_event[$event_id] ?? array();
                ?>
                    <div style="background:#fff;border:2px solid #9b51e0;border-radius:8px;overflow:hidden;">
                        <?php if (!empty($event['image_url'])): ?>
                            <img src="<?php echo esc_url($event['image_url']); ?>" style="width:100%;height:180px;object-fit:cover;" alt="">
                        <?php else: ?>
                            <div style="width:100%;height:180px;background:linear-gradient(135deg,#9b51e0,#ce00ff);display:flex;align-items:center;justify-content:center;color:white;font-size:48px;">
                                📅
                            </div>
                        <?php endif; ?>

                        <div style="display:flex;flex-wrap:wrap;gap:8px;padding:10px 15px 0;">
                            <?php echo mmgr_render_event_rsvp_button($event_id, $is_going, 'mmgrToggleRsvpPage', 'top'); ?>
                            <?php echo mmgr_render_buy_tickets_button($event, $member); ?>
                        </div>

                        <div style="padding:15px;">
                            <h4 style="margin:0 0 8px 0;color:#0073aa;">
                                <?php echo esc_html($event['event_name']); ?>
                            </h4>

                            <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                                📆 <?php echo esc_html(date('M d, Y', strtotime($event['event_date']))); ?>
                            </p>

                            <?php if (!empty($event['start_time'])): ?>
                                <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                                    🕐 <?php echo esc_html(date('g:i A', strtotime($event['start_time'])));
                                    if (!empty($event['end_time'])) {
                                        echo ' - ' . esc_html(date('g:i A', strtotime($event['end_time'])));
                                    }
                                    ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($event['location'])): ?>
                                <p style="margin:0 0 8px 0;color:#666;font-size:14px;">
                                    📍 <?php echo esc_html($event['location']); ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($event['description'])): ?>
                                <div style="margin:0 0 12px 0;color:#333;font-size:13px;line-height:1.5;">
                                    <?php echo mmgr_render_event_description($event['description']); ?>
                                </div>
                            <?php endif; ?>

                            <?php echo mmgr_render_event_rsvp_button($event_id, $is_going, 'mmgrToggleRsvpPage'); ?>
                            <?php echo mmgr_render_buy_tickets_button($event, $member); ?>

                            <?php if (!empty($attendees)): ?>
                                <div id="rsvp-list-<?php echo $event_id; ?>" style="border-top:1px solid #ddd;padding-top:10px;margin-top:4px;">
                                    <p style="margin:0 0 6px 0;font-size:12px;font-weight:bold;color:#555;">
                                        👥 Going (<?php echo count($attendees); ?>):
                                    </p>
                                    <div style="margin:0;font-size:12px;color:#666;line-height:1.6;display:flex;flex-wrap:wrap;gap:4px 8px;align-items:center;">
                                        <?php foreach ($attendees as $att):
                                            $att_name  = esc_html(mmgr_event_attendee_display_name($att));
                                            $att_photo = !empty($att['community_photo_url']) ? esc_url($att['community_photo_url']) : '';
                                        ?>
                                            <span style="display:inline-flex;align-items:center;gap:3px;">
                                                <?php if ($att_photo): ?>
                                                    <img src="<?php echo $att_photo; ?>" style="width:20px;height:20px;border-radius:50%;object-fit:cover;flex-shrink:0;" alt="">
                                                <?php else: ?>
                                                    <span style="width:20px;height:20px;border-radius:50%;background:#ddd;display:inline-flex;align-items:center;justify-content:center;font-size:10px;flex-shrink:0;">👤</span>
                                                <?php endif; ?>
                                                <?php echo $att_name; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div id="rsvp-list-<?php echo $event_id; ?>" style="border-top:1px solid #ddd;padding-top:10px;margin-top:4px;display:none;">
                                    <p style="margin:0 0 6px 0;font-size:12px;font-weight:bold;color:#555;">👥 Going (0):</p>
                                    <div style="margin:0;font-size:12px;color:#666;line-height:1.6;display:flex;flex-wrap:wrap;gap:4px 8px;align-items:center;"></div>
                                </div>
                            <?php endif; ?>

                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="mmgr-past-events" style="margin-top:30px;">
            <h2>Past Events</h2>
            <?php if (empty($past_events)): ?>
                <p>No past events to show.</p>
            <?php else: ?>
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:20px;">
                    <?php foreach ($past_events as $event): ?>
                        <article style="background:#fff;border:2px solid #9b51e0;border-radius:8px;overflow:hidden;">
                            <?php if (!empty($event['image_url'])): ?>
                                <img src="<?php echo esc_url($event['image_url']); ?>" style="width:100%;height:180px;object-fit:cover;" alt="">
                            <?php endif; ?>
                            <div style="padding:15px;">
                                <h3 style="margin:0 0 8px;color:#0073aa;"><?php echo esc_html($event['event_name']); ?></h3>
                                <p style="margin:0 0 8px;color:#666;font-size:14px;">📆 <?php echo esc_html(date('M d, Y', strtotime($event['event_date']))); ?></p>
                                <?php if (!empty($event['start_time'])): ?>
                                    <p style="margin:0 0 8px;color:#666;font-size:14px;">🕐 <?php echo esc_html(date('g:i A', strtotime($event['start_time']))); ?><?php if (!empty($event['end_time'])) echo ' - ' . esc_html(date('g:i A', strtotime($event['end_time']))); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($event['location'])): ?>
                                    <p style="margin:0 0 8px;color:#666;font-size:14px;">📍 <?php echo esc_html($event['location']); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($event['description'])): ?>
                                    <div style="color:#333;font-size:13px;line-height:1.5;"><?php echo mmgr_render_event_description($event['description']); ?></div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <script>
    function mmgrToggleRsvpPage(eventId, btn) {
        btn.disabled = true;
        fetch('<?php echo esc_url($ajax_url); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_toggle_event_rsvp&event_id=' + eventId + '&nonce=<?php echo esc_js($rsvp_nonce); ?>'
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (!data.success) { alert(data.data || 'Error'); return; }
            var going = data.data.going;
            document.querySelectorAll('[data-rsvp-event="' + eventId + '"]').forEach(function(rsvpBtn) {
                rsvpBtn.textContent = going ? '✅ Going – Remove Me' : '📌 Mark as Going';
                rsvpBtn.style.background = going ? '#28a745' : '#9b51e0';
            });
            var listDiv = document.getElementById('rsvp-list-' + eventId);
            if (listDiv) {
                var countEl = listDiv.querySelector('p:first-child');
                var namesEl = listDiv.querySelector('div:last-child');
                if (countEl) countEl.textContent = '👥 Going (' + data.data.count + '):';
                if (namesEl) namesEl.innerHTML = data.data.attendees_html;
                listDiv.style.display = data.data.count > 0 ? '' : 'none';
            }
        })
        .catch(() => { btn.disabled = false; alert('Network error.'); });
    }
    </script>
    <?php
    return ob_get_clean();
});

/**
 * Member Portal Footer
 */
add_shortcode('mmgr_portal_footer', function($atts) {
    ob_start();
    ?>
    <div class="mmgr-portal-footer" style="background:#f9f9f9;padding:30px;margin-top:40px;border-top:3px solid #ce00ff;">
        <?php echo do_shortcode('[mmgr_upcoming_events]'); ?>
        
        <hr style="margin-top:30px;border:none;border-top:1px solid #ddd;">
        
        <footer style="text-align:center;padding:20px;color:#666;">
            <p>&copy; <?php echo date('Y'); ?> <?php bloginfo('name'); ?> - Member Portal</p>
        </footer>
    </div>
    <?php
    return ob_get_clean();
});


/**
 * Password Setup Page
 */
add_shortcode('mmgr_password_setup', function() {
    nocache_headers();
    $success = $error = '';
    
    // Get token from URL
    $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
    
    if (!$token) {
        return '<div class="mmgr-portal-card"><p style="color:#d00;">Invalid access. Please use the link from your email.</p></div>';
    }
    
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup_password'])) {
        if (!isset($_POST['setup_nonce']) || !wp_verify_nonce($_POST['setup_nonce'], 'mmgr_setup_password')) {
            $error = 'Security check failed.';
        } else {
            $password = $_POST['password'];
            $confirm = $_POST['confirm_password'];
            
            if (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters.';
            } elseif ($password !== $confirm) {
                $error = 'Passwords do not match.';
            } else {
                // Verify token NOW (when actually setting password)
                $member_id = mmgr_verify_portal_token($token);
                
                if ($member_id) {
                    mmgr_set_member_password($member_id, $password);
                    
                    // Delete token ONLY after successful password setup
                    delete_transient('mmgr_portal_token_' . $member_id);
                    
                    // Auto-login
                    mmgr_create_member_session($member_id);
                    
                    $success = true;
                } else {
                    $error = 'Invalid or expired link. Please contact support.';
                }
            }
        }
    }
    
    // Only verify token is valid when SHOWING the form (not submitting)
    if (!$success && empty($error)) {
        $member_id = mmgr_verify_portal_token($token);
        if (!$member_id) {
            return '<div class="mmgr-portal-card">
                <h3 style="color:#d00;">⚠️ Link Expired or Invalid</h3>
                <p>This setup link has expired or is invalid.</p>
                <p>Please contact support to request a new setup link.</p>
            </div>';
        }
    }
    
    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <?php if ($success): ?>
            <div class="mmgr-portal-card">
                <div style="text-align:center;padding:40px 20px;">
                    <div style="font-size:64px;margin-bottom:20px;">✓</div>
                    <h2 style="color:#159742;margin-bottom:10px;">Password Set Successfully!</h2>
                    <p>Your account is now ready.</p>
                    <p><a href="<?php echo esc_url(home_url('/member-dashboard/')); ?>">Continue to your dashboard</a></p>
                </div>
            </div>
        <?php else: ?>
            <div class="mmgr-portal-card">
                <h2>🔐 Set Your Password</h2>
                <p>Create a secure password for your member account.</p>
                
                <?php if ($error): ?>
                    <div class="mmgr-error" style="background:#ffe2e2;border-left:4px solid #d00;padding:15px;border-radius:6px;margin:20px 0;color:#d00;">
                        ⚠️ <?php echo esc_html($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <?php wp_nonce_field('mmgr_setup_password', 'setup_nonce'); ?>
                    
                    <div class="mmgr-field">
                        <label>Password *</label>
                        <input type="password" name="password" required minlength="8" placeholder="At least 8 characters" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                    </div>
                    
                    <div class="mmgr-field">
                        <label>Confirm Password *</label>
                        <input type="password" name="confirm_password" required minlength="8" placeholder="Re-enter password" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                    </div>
                    
                    <button type="submit" name="setup_password" class="mmgr-btn-primary" style="width:100%;padding:14px;background:#FF2197;color:white;border:none;border-radius:6px;font-size:18px;font-weight:bold;cursor:pointer;margin-top:10px;">
                        Set Password & Continue
                    </button>
                </form>
                
                <div style="margin-top:30px;padding:20px;background:#f0f8ff;border-radius:6px;">
                    <h4 style="margin:0 0 10px 0;">What's Next?</h4>
                    <ul style="margin:10px 0;padding-left:20px;">
                        <li>Access your member dashboard</li>
                        <li>View your digital QR code</li>
                        <li>Check your visit history</li>
                        <li>Update your profile</li>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
});

/**
 * Member Login Page
 */
add_shortcode('mmgr_member_login', function() {
    nocache_headers();
    $existing_member = mmgr_get_current_member();
    if ($existing_member) {
        return '<div class="mmgr-portal-card"><p>You are already logged in.</p><p><a href="'
            . esc_url(add_query_arg('usercod', $existing_member['member_code'], home_url('/member-dashboard/')))
            . '">Continue to your dashboard</a></p></div>';
    }

    $error = isset($GLOBALS['mmgr_member_login_error']) ? $GLOBALS['mmgr_member_login_error'] : '';
    $recovery_error = '';
    $recovery_notice = '';
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_password_reset'])) {
        if (!isset($_POST['reset_nonce']) || !wp_verify_nonce($_POST['reset_nonce'], 'mmgr_request_password_reset')) {
            $recovery_error = 'Security check failed.';
        } else {
            $email = isset($_POST['reset_email']) ? sanitize_email(wp_unslash($_POST['reset_email'])) : '';

            if (is_email($email)) {
                $ip_address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
                $throttle_key = 'mmgr_password_reset_' . hash('sha256', strtolower($email) . '|' . $ip_address);

                if (!get_transient($throttle_key)) {
                    set_transient($throttle_key, 1, 60);

                    global $wpdb;
                    $member = $wpdb->get_row($wpdb->prepare(
                        "SELECT id, email, first_name FROM {$wpdb->prefix}memberships WHERE email = %s",
                        $email
                    ), ARRAY_A);

                    if ($member) {
                        $token = mmgr_generate_portal_token($member['id']);
                        $setup_url = add_query_arg('token', $token, home_url('/member-setup/'));
                        $site_name = get_bloginfo('name');
                        $subject = 'Reset your ' . $site_name . ' member portal password';
                        $message = 'Hi ' . esc_html($member['first_name']) . ',<br><br>'
                            . 'Use the link below to set a new password for your member portal account:<br><br>'
                            . '<a href="' . esc_url($setup_url) . '">' . esc_url($setup_url) . '</a><br><br>'
                            . 'This link will expire in 7 days. If you did not request this, you can ignore this email.<br><br>'
                            . '— ' . esc_html($site_name);
                        $headers = array('Content-Type: text/html; charset=UTF-8');
                        $sent = wp_mail($member['email'], $subject, $message, $headers);

                        if (function_exists('mmgr_log_email')) {
                            mmgr_log_email($member['id'], $member['email'], $subject, $sent);
                        }
                    }
                }
            }

            $recovery_notice = 'If an account exists with that email address, a password reset link will be sent shortly.';
        }
    }
    
    // Get registration page URL
    $registration_url = get_permalink(get_option('mmgr_page_registration'));
    if (!$registration_url) {
        $registration_url = mmgr_get_absolute_url(get_option('mmgr_registration_page_url', '/member-registration'));
    }
    
    ob_start();
    ?>

 
    
    <div class="mmgr-login-wrapper">
        <div class="mmgr-login-container">
            <!-- Header -->
            <div class="mmgr-login-header">
                <h1>🔐 Member Portal</h1>
                <p>Welcome back! Sign in to access your account</p>
            </div>
            
            <!-- Login Form -->
            <div class="mmgr-login-body">
                <?php if ($error): ?>
                    <div class="mmgr-login-error">
                        ⚠️ <?php echo esc_html($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="mmgr-login-form" autocomplete="on">
                    <?php wp_nonce_field('mmgr_member_login', 'login_nonce'); ?>
                    
                    <div class="mmgr-login-field">
                        <label for="mmgr-email">Email Address</label>
                        <input type="email" id="mmgr-email" name="email" required placeholder="your-email@example.com" autocomplete="username email">
                    </div>
                    
                    <div class="mmgr-login-field">
                        <label for="mmgr-password">Password</label>
                        <input type="password" id="mmgr-password" name="password" required placeholder="Enter your password" autocomplete="current-password">
                    </div>
                    
                    <button type="submit" name="member_login" class="mmgr-login-btn">
                        Sign In
                    </button>
                </form>
                
                <div class="mmgr-login-help">
                    Don't have a password? Check your welcome email for the setup link.
                </div>

                <div class="mmgr-login-help">
                    <p>Forgot your password? Enter your email address and we’ll send you a reset link.</p>
                    <?php if ($recovery_error): ?>
                        <div class="mmgr-login-error"><?php echo esc_html($recovery_error); ?></div>
                    <?php endif; ?>
                    <?php if ($recovery_notice): ?>
                        <p role="status"><?php echo esc_html($recovery_notice); ?></p>
                    <?php endif; ?>
                    <form method="POST" id="mmgr-password-reset-form">
                        <?php wp_nonce_field('mmgr_request_password_reset', 'reset_nonce'); ?>
                        <div class="mmgr-login-field">
                            <label for="mmgr-reset-email">Email Address</label>
                            <input type="email" id="mmgr-reset-email" name="reset_email" required placeholder="your-email@example.com" autocomplete="email">
                        </div>
                        <button type="submit" name="request_password_reset" class="mmgr-login-btn">
                            Send Reset Link
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Sign Up Section -->
            <div class="mmgr-login-signup">
                <p>Not a member yet?</p>
                <a href="<?php echo esc_url($registration_url); ?>" class="mmgr-signup-btn">
                    ✨ Create New Account
                </a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
});

/**
 * Member Dashboard
 */
function mmgr_render_dashboard_announcement($member) {
    $announcement = get_option('mmgr_dashboard_announcement', array());
    if (!is_array($announcement) || !isset($announcement['text']) || !is_string($announcement['text'])
        || trim($announcement['text']) === '') {
        return '';
    }
    if (!isset($announcement['audience']) || !in_array($announcement['audience'], array('all', 'paid'), true)
        || ($announcement['audience'] === 'paid' && !mmgr_member_has_paid_membership($member))) {
        return '';
    }
    return '<div class="mmgr-dashboard-announcement" style="color:#b00020;border:1px solid #b00020;border-radius:8px;padding:15px;margin-bottom:20px;font-weight:bold;overflow-wrap:anywhere;">'
        . nl2br(esc_html($announcement['text'])) . '</div>';
}

add_shortcode('mmgr_member_dashboard', function() {
    // Prevent this page from being cached by page-caching plugins or CDNs.
    // Caching a member's personalised dashboard and then serving it to a
    // different visitor would expose private account information.
    nocache_headers();

    if (isset($_GET['action']) && $_GET['action'] === 'logout') {
        mmgr_logout_member();
        return '<div class="mmgr-portal-card"><p>You have logged out.</p><p><a href="'
            . esc_url(home_url('/member-login/')) . '">Member login</a></p></div>';
    }
    
    // ADMIN BYPASS: Allow admins to view as any member
    if (current_user_can('manage_options') && isset($_GET['view_member'])) {
        global $wpdb;
        $member_id = intval($_GET['view_member']);
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}memberships WHERE id = %d",
            $member_id
        ), ARRAY_A);
        
        if (!$member) {
            return '<div class="mmgr-portal-card"><p style="color:#d00;">Member not found.</p></div>';
        }
        
        $admin_mode = true;
    } else {
        // Normal member login check
        $member = mmgr_get_current_member();
        
        if (!$member) {
            return mmgr_portal_login_notice();
        }
        
        $admin_mode = false;
    }

    // Enforce ?usercod= parameter for NGINX cache isolation (skip for admin view-as-member).
    if (!($admin_mode ?? false)) {
        if ($notice = mmgr_enforce_usercod($member)) return $notice;
    }
    
    $qr_url = admin_url('admin-ajax.php?action=mmgr_qrcode&code=' . urlencode($member['member_code']));
    $card_request = mmgr_get_card_request_status($member['id']);

    // Get unread messages count
    global $wpdb;
    $messages_table = $wpdb->prefix . 'membership_messages';
    $unread_messages = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $messages_table WHERE to_member_id = %d AND read_at IS NULL AND deleted_by_receiver = 0",
        $member['id']
    ));

    // Get total likes received count (profile likes + post likes)
    $likes_table = $wpdb->prefix . 'membership_likes';
    $profile_likes = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $likes_table WHERE liked_member_id = %d",
        $member['id']
    ));
    $post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    $forum_tbl = $wpdb->prefix . 'mmgr_forum_posts';
    $post_likes_count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $post_likes_tbl WHERE post_id IN (SELECT id FROM $forum_tbl WHERE member_id = %d)",
        $member['id']
    ));
    $total_likes = $profile_likes + $post_likes_count;

    // Get pending friend request count
    $pending_friend_request_count = mmgr_get_pending_friend_request_count( $member['id'] );

    // Get count of upcoming events the member has marked as going
    $events_table = $wpdb->prefix . 'membership_events';
    $rsvps_table  = $wpdb->prefix . 'membership_event_rsvps';
    $upcoming_rsvp_count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $rsvps_table r
         INNER JOIN $events_table e ON e.id = r.event_id
         WHERE r.member_id = %d AND e.active = 1 AND " . mmgr_event_visibility_sql('e'),
        $member['id']
    ));

    // Calculate days until expiration (only if paid and has expiry date)
    $is_expired = false;
    $days_left = 0;

    if (!empty($member['paid']) && $member['paid'] == 1 && !empty($member['expire_date'])) {
        $expire_date = new DateTime($member['expire_date']);
        $today = new DateTime();
        $days_left = $today->diff($expire_date)->days;
        $is_expired = $today > $expire_date;
    }
    
    // Log portal visit (once per day for authenticated members, not admin view-as-member).
    if (!($admin_mode ?? false)) {
        mmgr_log_portal_visit($member);
    }

    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <?php if ($admin_mode ?? false): ?>
            <div style="background:#ff9800;color:white;padding:15px;text-align:center;font-weight:bold;margin-bottom:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.2);">
                🔐 ADMIN MODE: Viewing as <?php echo esc_html($member['name']); ?> 
                <a href="<?php echo admin_url('admin.php?page=membership_add&id=' . $member['id']); ?>" style="color:white;text-decoration:underline;margin-left:15px;">Edit Member</a>
                <a href="<?php echo admin_url('admin.php?page=membership_manager'); ?>" style="color:white;text-decoration:underline;margin-left:15px;">← Back to Admin</a>
            </div>
        <?php endif; ?>
        
<!-- Navigation -->
<?php echo mmgr_get_portal_navigation('dashboard', $member); ?>
        
        <!-- Welcome -->
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(str_replace('{first_name}', $member['first_name'], get_option('mmgr_portal_title_dashboard', 'Welcome back, {first_name}! 👋'))); ?></h1>
            <?php
            $msgs_url     = esc_url(add_query_arg('usercod', $member['member_code'], home_url('/member-messages/')));
            $dir_url      = esc_url(add_query_arg('usercod', $member['member_code'], home_url('/members-directory/')));
            $activity_url = esc_url(add_query_arg('usercod', $member['member_code'], home_url('/member-activity/')));
            $events_pg_url = esc_url(add_query_arg('usercod', $member['member_code'], home_url('/member-events/')));
            $msg_label    = $unread_messages === 1 ? 'message' : 'messages';
            $like_label   = $total_likes === 1 ? 'like' : 'likes';
            echo '<p>You have <a href="' . $msgs_url . '" aria-label="View your unread messages">'
                . esc_html($unread_messages) . ' unread ' . $msg_label . '</a>'
                . ' and <a href="' . $dir_url . '" aria-label="View members who liked your content">'
                . esc_html($total_likes) . ' ' . $like_label . '</a>';
            if ($pending_friend_request_count > 0) {
                $req_label = $pending_friend_request_count === 1 ? 'request' : 'requests';
                echo ' and <a href="' . $activity_url . '" aria-label="View your pending friend requests">'
                    . esc_html($pending_friend_request_count) . ' pending friend ' . $req_label . '</a>';
            }
            if ($upcoming_rsvp_count > 0) {
                $event_label = $upcoming_rsvp_count === 1 ? 'upcoming event' : 'upcoming events';
                echo ' and <a href="' . $events_pg_url . '" aria-label="View your upcoming events">'
                    . esc_html($upcoming_rsvp_count) . ' ' . $event_label . ' you\'re going to</a>';
            }
            echo '</p>';
            ?>
        </div>
        
        <?php echo mmgr_render_dashboard_announcement($member); ?>
        <div class="mmgr-portal-grid">
            <!-- QR Code Card -->
            <div class="mmgr-portal-card">
                <h3>📱 Your Digital Membership Card</h3>
                <div style="text-align:center;padding:20px;">
                    <img src="<?php echo esc_url($qr_url); ?>" style="max-width:200px;border:2px solid #0073aa;padding:10px;border-radius:8px;background:white;" alt="QR Code">
                    <p style="font-family:monospace;font-size:18px;font-weight:bold;color:#d00;margin:15px 0;">
                        <?php echo esc_html($member['member_code']); ?>
                    </p>
                    <p style="font-size:14px;color:#666;">Show this QR code when checking in</p>
                    <div style="margin-top:15px;">
                        <a href="<?php echo esc_url($qr_url); ?>" download="my-membership-card.png" class="mmgr-btn-secondary">💾 Download</a>
                    </div>
                    <?php echo mmgr_render_member_paid_events($member); ?>
                </div>
            </div>
            
            <!-- Membership Info -->
            <div class="mmgr-portal-card">
                <h3>📋 Membership Details</h3>
                
                <?php if (isset($member['paid']) && !$member['paid']): ?>
                    <div style="background:#fff3cd;border-left:4px solid #ff9800;padding:15px;margin-bottom:20px;border-radius:6px;">
                        <h4 style="margin:0 0 5px 0;color:#ff9800;"><?php echo esc_html(get_option('mmgr_fees_due_heading', '⚠️ Membership Fees Due')); ?></h4>
                        <p style="margin:0;font-size:14px;"><?php echo esc_html(get_option('mmgr_fees_due_message', 'Please contact us to complete your payment and activate your membership.')); ?></p>
                    </div>
                <?php endif; ?>
                
                <table class="mmgr-info-table">
                    <tr>
                        <td><strong>Type:</strong></td>
                        <td><?php echo esc_html($member['level']); ?><?php if (!empty($member['vip'])): ?> <span style="color:#d00;font-weight:bold;">(VIP)</span><?php endif; ?></td>
                    </tr>
                    <tr>
                        <td><strong>Member Since:</strong></td>
                        <td><?php echo date('F j, Y', strtotime($member['start_date'])); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Status:</strong></td>
                        <td>
                            <?php if (isset($member['paid']) && !$member['paid']): ?>
                                <span style="color:#ff9800;font-weight:bold;">⚠️ PAYMENT PENDING</span>
                            <?php elseif ($is_expired): ?>
                                <span style="color:#d00;font-weight:bold;">❌ EXPIRED</span>
                            <?php else: ?>
                                <span style="color:#159742;font-weight:bold;">✓ ACTIVE</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Expires:</strong></td>
                        <td>
                            <?php if (isset($member['paid']) && !$member['paid']): ?>
                                <em style="color:#999;">Pending payment</em>
                            <?php elseif (!empty($member['expire_date'])): ?>
                                <?php echo date('F j, Y', strtotime($member['expire_date'])); ?>
                                <?php if ($is_expired): ?>
                                    <span style="color:#d00;font-weight:bold;"> (EXPIRED)</span>
                                <?php else: ?>
                                    <span style="color:#159742;"> (<?php echo $days_left; ?> days left)</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <em style="color:#999;">Not set</em>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Last Visit:</strong></td>
                        <td><?php echo $member['last_visited'] ? date('F j, Y', strtotime($member['last_visited'])) : 'Never'; ?></td>
                    </tr>
                </table>
            </div>
            
            <!-- Physical Card Request -->
            <div class="mmgr-portal-card">
                <h3>🎫 Physical Membership Card</h3>
                <?php if ($card_request): ?>
                    <?php if ($card_request['status'] === 'pending'): ?>
                        <div class="mmgr-status-badge status-pending">
                            ⏳ Request Pending
                        </div>
                        <p>Your card request was submitted on <?php echo date('F j, Y', strtotime($card_request['request_date'])); ?>.</p>
                        <p style="font-size:14px;color:#666;">We'll notify you when it's ready for pickup!</p>
                    <?php elseif ($card_request['status'] === 'ready'): ?>
                        <div class="mmgr-status-badge status-ready">
                            ✓ Card Ready!
                        </div>
                        <p style="color:#159742;font-weight:bold;">Your card is ready for pickup!</p>
                    <?php else: ?>
                        <div class="mmgr-status-badge status-completed">
                            ✓ Card Picked Up
                        </div>
                        <p>Picked up on <?php echo date('F j, Y', strtotime($card_request['completed_date'])); ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p>Don't have a physical card yet? Request one to be printed!</p>
                    <p style="font-size:14px;color:#666;margin-bottom:15px;">Your card will include your name, photo, and QR code.</p>
                    <button onclick="requestCard()" class="mmgr-btn-primary">🎫 Request Physical Card</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    function requestCard() {
        if (!confirm('Request a physical membership card? You\'ll be notified when it\'s ready.')) {
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'mmgr_request_card');
        formData.append('nonce', '<?php echo wp_create_nonce('mmgr_request_card'); ?>');
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✓ ' + d.data.message);
                location.reload();
            } else {
                alert('✕ ' + d.data.message);
            }
        })
        .catch(err => alert('Error submitting request'));
    }
    </script>
    <?php
    return ob_get_clean();
});

// AJAX handler for card request
add_action('wp_ajax_mmgr_request_card', function() {
    check_ajax_referer('mmgr_request_card', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $result = mmgr_request_card($member['id']);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

add_action('wp_ajax_nopriv_mmgr_request_card', function() {
    wp_send_json_error(array('message' => 'Not logged in'));
});


/**
 * Member Activity Page - Visit History
 */
add_shortcode('mmgr_member_activity', function() {
    nocache_headers();
    // Check if member is logged in
    $member = mmgr_get_current_member();
    
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;
    
    // Get visit history
    global $wpdb;
    $visits_tbl = $wpdb->prefix . 'membership_visits';
    
    $visits = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $visits_tbl WHERE member_id = %d ORDER BY visit_time DESC LIMIT 50",
        $member['id']
    ), ARRAY_A);
    
    $total_visits = count($visits);
    
    // Get recent forum posts (last 30 days)
    $posts_tbl = $wpdb->prefix . 'membership_forum_posts';
    $topics_tbl = $wpdb->prefix . 'membership_forum_topics';
    $posts = $wpdb->get_results($wpdb->prepare(
        "SELECT p.id, p.posted_at, t.id as topic_id, t.topic_name 
         FROM $posts_tbl p 
         LEFT JOIN $topics_tbl t ON p.topic_id = t.id 
         WHERE p.member_id = %d AND p.posted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         ORDER BY p.posted_at DESC 
         LIMIT 20",
        $member['id']
    ), ARRAY_A);

    // Get ALL likes this member has RECEIVED (profile likes + photo likes + post likes),
    // sorted newest first, first 10 for the initial render.
    $received_likes_per_page = 10;
    $received_likes = mmgr_get_received_likes($member['id'], 0, $received_likes_per_page);

    // Total received-like count (for Load More logic)
    $total_received_likes = mmgr_count_received_likes($member['id']);

    // Get items this member has LIKED (sent likes), first 10 for the initial render.
    $sent_likes_per_page = 10;
    $sent_likes = mmgr_get_sent_likes($member['id'], 0, $sent_likes_per_page);

    // Total sent-like count (for Load More logic)
    $total_sent_likes = mmgr_count_sent_likes($member['id']);

    // Friends data
    $pending_requests = $wpdb->get_results($wpdb->prepare(
        "SELECT f.id as request_id, f.requester_id, m.community_alias, m.community_photo_url, f.created_at
         FROM {$wpdb->prefix}membership_friends f
         JOIN {$wpdb->prefix}memberships m ON m.id = f.requester_id
         WHERE f.requestee_id = %d AND f.status = 'pending'
         ORDER BY f.created_at DESC",
        $member['id']
    ), ARRAY_A);

    $pending_sent_requests = $wpdb->get_results($wpdb->prepare(
        "SELECT f.id as request_id, f.requestee_id, m.community_alias, m.community_photo_url, f.created_at
         FROM {$wpdb->prefix}membership_friends f
         JOIN {$wpdb->prefix}memberships m ON m.id = f.requestee_id
         WHERE f.requester_id = %d AND f.status = 'pending'
         ORDER BY f.created_at DESC",
        $member['id']
    ), ARRAY_A);

    $my_friends   = mmgr_get_friends((int) $member['id']);
    $friend_feed  = mmgr_get_friend_activity_feed((int) $member['id'], 0, 15);
    
    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <!-- Navigation -->
        <?php echo mmgr_get_portal_navigation('activity', $member); ?>
        
        <!-- Welcome -->
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_activity', 'Activity 📊')); ?></h1>
        </div>
        
        <!-- Main Grid - Responsive -->
        <div class="mmgr-activity-grid">
            <!-- Total Visits Card -->
            <div class="mmgr-portal-card">
                <h3>📈 Total live events attended with club!</h3>
                <p style="font-size:64px;font-weight:bold;color:#0073aa;margin:40px 0;text-align:center;">
                    <?php echo $total_visits; ?>
                </p>
            </div>
            
            <!-- Likes Received -->
            <div class="mmgr-portal-card">
                <h3>❤️ Likes Received</h3>
                <div id="mmgr-received-likes-list" style="max-height:300px;overflow-y:auto;border:1px solid #e0e0e0;border-radius:6px;padding:15px;display:flex;flex-direction:column;gap:12px;">
                    <?php if (empty($received_likes)): ?>
                        <p style="text-align:center;color:#999;font-size:13px;margin:40px 0;">
                            No likes received yet
                        </p>
                    <?php else: ?>
                        <?php foreach ($received_likes as $like): ?>
                            <?php echo mmgr_render_received_like_item($like); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if ($total_received_likes > $received_likes_per_page): ?>
                <div style="text-align:center;margin-top:12px;">
                    <button id="mmgr-likes-load-more"
                            onclick="mmgrLoadMoreLikes(this)"
                            data-offset="<?php echo $received_likes_per_page; ?>"
                            data-nonce="<?php echo wp_create_nonce('mmgr_load_received_likes'); ?>"
                            style="background:white;color:#FF2197;border:1.5px solid #FF2197;padding:7px 22px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:bold;">
                        Load More
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Things I Liked -->
            <div class="mmgr-portal-card">
                <h3>👍 Things I Liked</h3>
                <div id="mmgr-sent-likes-list" style="max-height:300px;overflow-y:auto;border:1px solid #e0e0e0;border-radius:6px;padding:15px;display:flex;flex-direction:column;gap:12px;">
                    <?php if (empty($sent_likes)): ?>
                        <p style="text-align:center;color:#999;font-size:13px;margin:40px 0;">
                            You haven't liked anything yet
                        </p>
                    <?php else: ?>
                        <?php foreach ($sent_likes as $like): ?>
                            <?php echo mmgr_render_sent_like_item($like); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if ($total_sent_likes > $sent_likes_per_page): ?>
                <div style="text-align:center;margin-top:12px;">
                    <button id="mmgr-sent-likes-load-more"
                            onclick="mmgrLoadMoreSentLikes(this)"
                            data-offset="<?php echo $sent_likes_per_page; ?>"
                            data-nonce="<?php echo wp_create_nonce('mmgr_load_sent_likes'); ?>"
                            style="background:white;color:#9b51e0;border:1.5px solid #9b51e0;padding:7px 22px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:bold;">
                        Load More
                    </button>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Recent Forum Posts -->
            <div class="mmgr-portal-card">
                <h3>💬 Recent Posts</h3>
                <div style="height: 250px; overflow-y: auto; border: 1px solid #e0e0e0; border-radius: 6px; padding: 15px;">
                    <?php if (empty($posts)): ?>
                        <p style="text-align: center; color: #999; font-size: 13px; margin: 40px 0;">
                            No posts yet
                        </p>
                    <?php else: ?>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <?php foreach ($posts as $post): ?>
                                <a href="<?php echo esc_url(home_url('/member-community/') . '?topic=' . intval($post['topic_id']) . '&usercod=' . rawurlencode($member['member_code'])); ?>" style="padding:10px;background:#f9f9f9;border-radius:6px;border-left:3px solid #9b51e0;transition:all 0.3s;display:block;text-decoration:none;">
                                    <div style="font-weight: bold; color: #0073aa; font-size: 14px;">
                                        📝 <?php echo esc_html($post['topic_name'] ?: 'Forum Post'); ?>
                                    </div>
                                    <div style="font-size: 12px; color: #666;">
                                        <?php echo human_time_diff(strtotime($post['posted_at']), current_time('timestamp')) . ' ago'; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- ============================================================ -->
        <!-- FRIENDS SECTION                                              -->
        <!-- ============================================================ -->

        <!-- My Friends List (includes pending requests) -->
        <div class="mmgr-portal-card" style="margin-bottom:20px;">
            <h3>👥 My Friends (<?php echo count($my_friends); ?>)</h3>

            <?php if (!empty($pending_requests)): ?>
            <!-- Incoming pending friend requests -->
            <div style="margin-bottom:20px;">
                <h4 style="color:#0073aa;margin:0 0 10px 0;font-size:15px;">🔔 Pending Friend Requests (<?php echo count($pending_requests); ?>)</h4>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <?php foreach ($pending_requests as $req):
                        $req_alias   = esc_html(mmgr_unescape_alias($req['community_alias'] ?: 'Member'));
                        $req_id      = (int) $req['requester_id'];
                        $req_photo   = $req['community_photo_url'];
                        $profile_url = esc_url(home_url('/member-community-profile/?id=' . $req_id . '&usercod=' . rawurlencode($member['member_code'])));
                        $nonce_res   = wp_create_nonce('mmgr_friend_respond');
                        $nonce_unf   = wp_create_nonce('mmgr_unfriend');
                    ?>
                    <div id="req-row-<?php echo $req_id; ?>" style="display:flex;align-items:center;gap:12px;padding:10px;background:#f0f8ff;border-radius:8px;border-left:4px solid #0073aa;">
                        <a href="<?php echo $profile_url; ?>">
                            <?php if ($req_photo): ?>
                                <img src="<?php echo esc_url($req_photo); ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid #0073aa;" alt="">
                            <?php else: ?>
                                <div style="width:44px;height:44px;border-radius:50%;background:#e0e0e0;display:flex;align-items:center;justify-content:center;font-size:22px;">👤</div>
                            <?php endif; ?>
                        </a>
                        <div style="flex:1;">
                            <strong><a href="<?php echo $profile_url; ?>" style="color:#0073aa;text-decoration:none;"><?php echo $req_alias; ?></a></strong>
                            <div style="font-size:12px;color:#888;"><?php echo human_time_diff(strtotime($req['created_at']), current_time('timestamp')); ?> ago</div>
                        </div>
                        <div style="display:flex;gap:8px;">
                            <button onclick="activityFriendRespond(<?php echo $req_id; ?>,this,'accept','<?php echo esc_attr($nonce_res); ?>')"
                                    style="background:#00a32a;color:white;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:bold;font-size:13px;">
                                ✅ Accept
                            </button>
                            <button onclick="activityFriendRespond(<?php echo $req_id; ?>,this,'decline','<?php echo esc_attr($nonce_unf); ?>')"
                                    style="background:#aaa;color:white;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:13px;">
                                ✕ Decline
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($pending_sent_requests)): ?>
            <!-- Outgoing pending friend requests -->
            <div style="margin-bottom:20px;">
                <h4 style="color:#888;margin:0 0 10px 0;font-size:15px;">⏳ Sent Requests (<?php echo count($pending_sent_requests); ?>)</h4>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <?php foreach ($pending_sent_requests as $sreq):
                        $sreq_alias   = esc_html(mmgr_unescape_alias($sreq['community_alias'] ?: 'Member'));
                        $sreq_id      = (int) $sreq['requestee_id'];
                        $sreq_photo   = $sreq['community_photo_url'];
                        $sreq_url     = esc_url(home_url('/member-community-profile/?id=' . $sreq_id . '&usercod=' . rawurlencode($member['member_code'])));
                        $nonce_unf    = wp_create_nonce('mmgr_unfriend');
                    ?>
                    <div id="sreq-row-<?php echo $sreq_id; ?>" style="display:flex;align-items:center;gap:12px;padding:10px;background:#f9f9f9;border-radius:8px;border-left:4px solid #aaa;">
                        <a href="<?php echo $sreq_url; ?>">
                            <?php if ($sreq_photo): ?>
                                <img src="<?php echo esc_url($sreq_photo); ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid #aaa;" alt="">
                            <?php else: ?>
                                <div style="width:44px;height:44px;border-radius:50%;background:#e0e0e0;display:flex;align-items:center;justify-content:center;font-size:22px;">👤</div>
                            <?php endif; ?>
                        </a>
                        <div style="flex:1;">
                            <strong><a href="<?php echo $sreq_url; ?>" style="color:#555;text-decoration:none;"><?php echo $sreq_alias; ?></a></strong>
                            <div style="font-size:12px;color:#888;">Request sent <?php echo human_time_diff(strtotime($sreq['created_at']), current_time('timestamp')); ?> ago</div>
                        </div>
                        <button onclick="activityFriendCancel(<?php echo $sreq_id; ?>,this,'<?php echo esc_attr($nonce_unf); ?>')"
                                style="background:#e74c3c;color:white;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:13px;">
                            ✕ Cancel
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (empty($my_friends) && empty($pending_requests) && empty($pending_sent_requests)): ?>
                <p style="color:#999;font-size:14px;">You haven't connected with any friends yet. Visit the <a href="<?php echo esc_url(home_url('/members-directory/?usercod=' . rawurlencode($member['member_code']))); ?>" style="color:#FF2197;">Members Directory</a> to find people to friend!</p>
            <?php elseif (!empty($my_friends)): ?>
                <?php if (!empty($pending_requests) || !empty($pending_sent_requests)): ?>
                <h4 style="color:#333;margin:0 0 10px 0;font-size:15px;">✅ Friends</h4>
                <?php endif; ?>
                <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:4px;">
                    <?php foreach ($my_friends as $f):
                        $f_alias       = esc_html(mmgr_unescape_alias($f['community_alias'] ?: $f['name']));
                        $f_profile_url = esc_url(home_url('/member-community-profile/?id=' . $f['id'] . '&usercod=' . rawurlencode($member['member_code'])));
                    ?>
                    <a href="<?php echo $f_profile_url; ?>" style="display:flex;flex-direction:column;align-items:center;gap:6px;text-decoration:none;color:#333;max-width:72px;">
                        <?php if (!empty($f['community_photo_url'])): ?>
                            <img src="<?php echo esc_url($f['community_photo_url']); ?>"
                                 style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:3px solid #28a745;" alt="">
                        <?php else: ?>
                            <div style="width:52px;height:52px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:24px;border:3px solid #28a745;">👤</div>
                        <?php endif; ?>
                        <span style="font-size:12px;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;width:100%;"><?php echo $f_alias; ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Friends Activity Feed -->
        <?php if (!empty($friend_feed)): ?>
        <div class="mmgr-portal-card" style="margin-bottom:20px;">
            <h3>📡 Friends Activity</h3>
            <p style="font-size:13px;color:#888;margin-top:0;">Recent things your friends have been doing in the community.</p>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:12px;">
                <?php foreach ($friend_feed as $fitem): ?>
                    <?php echo mmgr_render_friend_activity_item($fitem); ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Visits Table -->
        <div class="mmgr-portal-card">
            <h3>📅 Recent Visits</h3>
            
            <?php if (empty($visits)): ?>
                <p style="text-align:center;padding:40px;color:#666;">
                    No visits recorded yet. Come visit us soon! 🎾
                </p>
            <?php else: ?>
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f0f0f0;border-bottom:2px solid #ddd;">
                            <th style="padding:12px;text-align:left;">Date & Time</th>
                            <th style="padding:12px;text-align:left;">Daily Fee</th>
                            <th style="padding:12px;text-align:left;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($visits as $visit): 
                            // Parse payment status from notes
                            $is_paid = strpos($visit['notes'], 'PAID') !== false;
                            $is_unpaid = strpos($visit['notes'], 'UNPAID') !== false;
                        ?>
                            <tr style="border-bottom:1px solid #e0e0e0;">
                                <td style="padding:12px;">
                                    <strong><?php echo date('F j, Y', strtotime($visit['visit_time'])); ?></strong>
                                    <?php if (!empty($visit['is_first_visit'])): ?>
                                        <span style="background:#c00;color:white;padding:2px 7px;border-radius:10px;font-size:11px;font-weight:bold;margin-left:5px;">🎉 First Visit</span>
                                    <?php endif; ?>
                                    <br>
                                    <span style="color:#666;font-size:13px;"><?php echo date('g:i A', strtotime($visit['visit_time'])); ?></span>
                                    <?php if (!empty($visit['orientation_done'])): ?>
                                        <span style="background:#6a0dad;color:white;padding:2px 6px;border-radius:10px;font-size:11px;margin-left:3px;">🎓 Orientation ✓</span>
                                    <?php endif; ?>
                                    <?php if (!empty($visit['id_verified'])): ?>
                                        <span style="background:#d4600a;color:white;padding:2px 6px;border-radius:10px;font-size:11px;margin-left:3px;">🪪 ID ✓</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px;">
                                    <strong style="color:#00a32a;">$<?php echo number_format($visit['daily_fee'], 2); ?></strong>
                                    <?php if ($is_paid): ?>
                                        <span style="background:#00a32a;color:white;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:5px;">✓ PAID</span>
                                    <?php elseif ($is_unpaid): ?>
                                        <span style="background:#f0c33c;color:#1d2327;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:5px;">⚠️ UNPAID</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px;color:#666;font-size:13px;">
                                    <?php 
                                    // Remove PAID/UNPAID prefix from notes for display
                                    $display_notes = preg_replace('/^(PAID|UNPAID)\s*-\s*/', '', $visit['notes']);
                                    echo !empty($display_notes) ? esc_html($display_notes) : '—';
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if ($total_visits >= 50): ?>
                    <p style="margin-top:20px;text-align:center;color:#666;font-size:13px;">
                        Showing your 50 most recent visits
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <script>
    function mmgrLoadMoreLikes(button) {
        var offset = parseInt(button.dataset.offset, 10);
        var nonce  = button.dataset.nonce;
        button.disabled = true;
        button.textContent = 'Loading…';

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_load_received_likes&offset=' + offset + '&nonce=' + encodeURIComponent(nonce)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                var list = document.getElementById('mmgr-received-likes-list');
                list.insertAdjacentHTML('beforeend', data.data.html);
                if (data.data.has_more) {
                    button.dataset.offset = data.data.next_offset;
                    button.disabled = false;
                    button.textContent = 'Load More';
                } else {
                    button.parentNode.removeChild(button);
                }
            } else {
                button.disabled = false;
                button.textContent = 'Load More';
            }
        })
        .catch(function() {
            button.disabled = false;
            button.textContent = 'Load More';
        });
    }

    function mmgrLoadMoreSentLikes(button) {
        var offset = parseInt(button.dataset.offset, 10);
        var nonce  = button.dataset.nonce;
        button.disabled = true;
        button.textContent = 'Loading…';

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_load_sent_likes&offset=' + offset + '&nonce=' + encodeURIComponent(nonce)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                var list = document.getElementById('mmgr-sent-likes-list');
                list.insertAdjacentHTML('beforeend', data.data.html);
                if (data.data.has_more) {
                    button.dataset.offset = data.data.next_offset;
                    button.disabled = false;
                    button.textContent = 'Load More';
                } else {
                    button.parentNode.removeChild(button);
                }
            } else {
                button.disabled = false;
                button.textContent = 'Load More';
            }
        })
        .catch(function() {
            button.disabled = false;
            button.textContent = 'Load More';
        });
    }

    /**
     * Accept or decline a friend request from the activity page.
     * For 'decline' we call mmgr_unfriend (which also deletes pending rows).
     */
    function activityFriendRespond(requesterId, btn, actionType, nonce) {
        btn.disabled = true;
        var row = document.getElementById('req-row-' + requesterId);

        var ajaxAction = (actionType === 'accept') ? 'mmgr_friend_respond' : 'mmgr_unfriend';
        var body;
        if (actionType === 'accept') {
            body = 'action=' + ajaxAction + '&profile_id=' + requesterId + '&action_type=accept&nonce=' + encodeURIComponent(nonce);
        } else {
            body = 'action=' + ajaxAction + '&profile_id=' + requesterId + '&nonce=' + encodeURIComponent(nonce);
        }

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: body
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                if (row) {
                    row.innerHTML = '<div style="padding:8px;color:#888;font-style:italic;">'
                        + (actionType === 'accept' ? '✅ Friend request accepted!' : '✕ Request declined.')
                        + '</div>';
                    setTimeout(function() { if (row) row.remove(); }, 2000);
                }
            } else {
                btn.disabled = false;
                alert('❌ ' + (data.data.message || data.data));
            }
        })
        .catch(function() {
            btn.disabled = false;
            alert('❌ Connection error');
        });
    }

    function activityFriendCancel(requesteeId, btn, nonce) {
        btn.disabled = true;
        var row = document.getElementById('sreq-row-' + requesteeId);
        var body = 'action=mmgr_unfriend&profile_id=' + requesteeId + '&nonce=' + encodeURIComponent(nonce);

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: body
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                if (row) {
                    row.innerHTML = '<div style="padding:8px;color:#888;font-style:italic;">✕ Request cancelled.</div>';
                    setTimeout(function() { if (row) row.remove(); }, 2000);
                }
            } else {
                btn.disabled = false;
                alert('❌ ' + (data.data.message || data.data));
            }
        })
        .catch(function() {
            btn.disabled = false;
            alert('❌ Connection error');
        });
    }
    </script>
    <?php
    return ob_get_clean();
});

/**
 * Member Profile Page - Update Info
 */
add_shortcode('mmgr_member_profile', function() {
    global $wpdb;
    nocache_headers();
    // Check if member is logged in
    $member = mmgr_get_current_member();
    
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;
    
    $success = $error = '';

    // Show success message after PRG redirect
    if (isset($_GET['profile_updated']) && sanitize_key($_GET['profile_updated']) === '1') {
        $success = 'Profile updated successfully!';
    }

    // Handle profile update
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
        if (!isset($_POST['profile_nonce']) || !wp_verify_nonce($_POST['profile_nonce'], 'mmgr_update_profile')) {
            $error = 'Security check failed.';
        } else {
            $tbl = $wpdb->prefix . 'memberships';
            
            $phone = sanitize_text_field(wp_unslash($_POST['phone']));
            $email = sanitize_email($_POST['email']);
            $community_alias = sanitize_text_field($_POST['community_alias']);
            $community_bio = sanitize_textarea_field(wp_unslash($_POST['community_bio'] ?? ''));
            $community_photo_url = $member['community_photo_url']; // Keep existing unless replaced
            
            // Handle community photo removal
            if (isset($_POST['remove_community_photo']) && $_POST['remove_community_photo'] === '1') {
                $community_photo_url = '';
            }
            
            // Handle community photo upload
            if (!empty($_FILES['community_photo']['name'])) {
                $upload = wp_handle_upload($_FILES['community_photo'], array('test_form' => false));
                
                if (isset($upload['url'])) {
                    $community_photo_url = $upload['url'];
                } else {
                    $error = 'Photo upload failed.';
                }
            }
            
            // Validate email
            if (empty($error) && !is_email($email)) {
                $error = 'Invalid email address.';
            }

            if (empty($error)) {
                $bio_before = mmgr_begin_bio_update($member['id']);
                if (is_wp_error($bio_before)) {
                    $error = $bio_before->get_error_message();
                }
            }

            if (empty($error)) {
                $bio_saved = true;
                // Update member
                $updated = $wpdb->update(
                    $tbl,
                    array(
                        'phone' => $phone,
                        'email' => $email,
                        'community_alias' => $community_alias,
                        'community_bio' => $community_bio,
                        'community_photo_url' => $community_photo_url
                    ),
                    array('id' => $member['id'])
                );

                // Save custom BIO field values
                $bio_fields_tbl       = $wpdb->prefix . 'membership_bio_fields';
                $bio_field_values_tbl = $wpdb->prefix . 'membership_bio_field_values';
                if (
                    $wpdb->get_var("SHOW TABLES LIKE '$bio_fields_tbl'") === $bio_fields_tbl &&
                    $wpdb->get_var("SHOW TABLES LIKE '$bio_field_values_tbl'") === $bio_field_values_tbl
                ) {
                    $active_fields = $wpdb->get_results(
                        "SELECT id, field_type FROM $bio_fields_tbl WHERE active = 1",
                        ARRAY_A
                    );
                    $bio_saved = !$wpdb->last_error && $bio_saved;
                    foreach ($active_fields ?: array() as $bf) {
                        $post_key = 'bio_field_' . intval($bf['id']);
                        if ($bf['field_type'] === 'image') {
                            $file_key = 'bio_field_img_' . intval($bf['id']);
                            if (!empty($_FILES[$file_key]['name'])) {
                                $allowed_mimes = array(
                                    'jpg|jpeg|jpe' => 'image/jpeg',
                                    'png' => 'image/png',
                                    'gif' => 'image/gif',
                                    'webp' => 'image/webp',
                                );
                                $file_type = wp_check_filetype_and_ext(
                                    $_FILES[$file_key]['tmp_name'],
                                    $_FILES[$file_key]['name'],
                                    $allowed_mimes
                                );
                                if (empty($file_type['type']) || !in_array($file_type['type'], $allowed_mimes, true)) {
                                    $error = 'Only image files (JPEG, PNG, GIF, WebP) are allowed for bio images.';
                                } else {
                                    $img_upload = wp_handle_upload($_FILES[$file_key], array('test_form' => false, 'mimes' => $allowed_mimes));
                                    if (isset($img_upload['url'])) {
                                        $saved = $wpdb->replace(
                                            $bio_field_values_tbl,
                                            array(
                                                'member_id'   => $member['id'],
                                                'field_id'    => $bf['id'],
                                                'field_value' => $img_upload['url'],
                                            )
                                        );
                                        $bio_saved = $saved !== false && $bio_saved;
                                    } else {
                                        $error = 'Bio image upload failed.';
                                    }
                                }
                            }
                        } elseif ($bf['field_type'] === 'html') {
                            $val = isset($_POST[$post_key]) ? wp_kses_post(wp_unslash($_POST[$post_key])) : '';
                            $saved = $wpdb->replace(
                                $bio_field_values_tbl,
                                array(
                                    'member_id'   => $member['id'],
                                    'field_id'    => $bf['id'],
                                    'field_value' => $val,
                                )
                            );
                            $bio_saved = $saved !== false && $bio_saved;
                        } elseif ($bf['field_type'] === 'textarea') {
                            $val = isset($_POST[$post_key]) ? sanitize_textarea_field(wp_unslash($_POST[$post_key])) : '';
                            $saved = $wpdb->replace(
                                $bio_field_values_tbl,
                                array(
                                    'member_id'   => $member['id'],
                                    'field_id'    => $bf['id'],
                                    'field_value' => $val,
                                )
                            );
                            $bio_saved = $saved !== false && $bio_saved;
                        } else {
                            // text or link
                            $val = isset($_POST[$post_key]) ? sanitize_text_field(wp_unslash($_POST[$post_key])) : '';
                            $saved = $wpdb->replace(
                                $bio_field_values_tbl,
                                array(
                                    'member_id'   => $member['id'],
                                    'field_id'    => $bf['id'],
                                    'field_value' => $val,
                                )
                            );
                            $bio_saved = $saved !== false && $bio_saved;
                        }
                    }
                }

                // Save sexual orientation selections
                $orient_opts_tbl = $wpdb->prefix . 'membership_sexual_orientations';
                $orient_sel_tbl  = $wpdb->prefix . 'membership_member_orientations';
                if (
                    $wpdb->get_var("SHOW TABLES LIKE '$orient_opts_tbl'") === $orient_opts_tbl &&
                    $wpdb->get_var("SHOW TABLES LIKE '$orient_sel_tbl'") === $orient_sel_tbl
                ) {
                    $raw_orient_ids = isset($_POST['sexual_orientation']) ? (array) $_POST['sexual_orientation'] : array();
                    $selected_orient_ids = array_map('intval', $raw_orient_ids);
                    $active_orient_ids   = $wpdb->get_col("SELECT id FROM `$orient_opts_tbl` WHERE active = 1");
                    $bio_saved = !$wpdb->last_error && $bio_saved;
                    $active_orient_ids   = array_map('intval', $active_orient_ids);
                    $valid_orient_ids    = array_intersect($selected_orient_ids, $active_orient_ids);

                    $bio_saved = $wpdb->delete($orient_sel_tbl, array('member_id' => (int) $member['id'])) !== false && $bio_saved;
                    foreach ($valid_orient_ids as $oid) {
                        $saved = $wpdb->replace($orient_sel_tbl, array(
                            'member_id'      => (int) $member['id'],
                            'orientation_id' => $oid,
                        ));
                        $bio_saved = $saved !== false && $bio_saved;
                    }
                }

                if ($updated !== false && $bio_saved && empty($error)) {
                    $tracked = mmgr_finish_bio_update($member['id'], $bio_before);
                    if (is_wp_error($tracked)) {
                        $error = $tracked->get_error_message();
                    }
                } else {
                    $tracking_error = mmgr_cancel_bio_update();
                    if (empty($error)) $error = $tracking_error->get_error_message();
                }

                if (empty($error)) {
                    // PRG: redirect to avoid re-submission on refresh and to load fresh data
                    wp_redirect(esc_url_raw(add_query_arg('profile_updated', '1')));
                    exit;
                }
            }
        }
    }
    
    // Handle password change
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
        if (!isset($_POST['password_nonce']) || !wp_verify_nonce($_POST['password_nonce'], 'mmgr_change_password')) {
            $error = 'Security check failed.';
        } else {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            // Verify current password
            $verify = mmgr_verify_member_login($member['email'], $current_password);
            
            if (!$verify) {
                $error = 'Current password is incorrect.';
            } elseif (strlen($new_password) < 8) {
                $error = 'New password must be at least 8 characters.';
            } elseif ($new_password !== $confirm_password) {
                $error = 'New passwords do not match.';
            } else {
                mmgr_set_member_password($member['id'], $new_password);
                $success = 'Password changed successfully!';
            }
        }
    }
    
    ob_start();
    ?>
    <div class="mmgr-portal-container">
<!-- Navigation -->
<?php echo mmgr_get_portal_navigation('profile', $member); ?>
        
        <!-- Welcome -->
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_profile', 'Your Profile 👤')); ?></h1>
        </div>
        
        <?php if ($success): ?>
            <div style="background:#d4edda;border-left:4px solid #00a32a;padding:15px;border-radius:6px;margin-bottom:20px;color:#155724;">
                ✓ <?php echo esc_html($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div style="background:#ffe2e2;border-left:4px solid #d00;padding:15px;border-radius:6px;margin-bottom:20px;color:#d00;">
                ⚠️ <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if (mmgr_can_upgrade_to_couple($member) && mmgr_get_couple_upgrade_level() !== ''): ?>
        <div class="mmgr-portal-card" style="margin-bottom:30px;">
            <h3>Upgrade to a Couples Account</h3>
            <p><?php echo (int) $member['paid'] === 1
                ? 'A $20.00 upgrade payment will be due at your next visit. Staff will see a reminder when scanning your QR code.'
                : 'No upgrade payment is due for an unpaid account.'; ?></p>
            <form id="mmgr-couple-upgrade">
                <p><label for="mmgr-partner-first">Partner First Name *</label><br>
                    <input id="mmgr-partner-first" name="partner_first_name" type="text" maxlength="100" required></p>
                <p><label for="mmgr-partner-last">Partner Last Name *</label><br>
                    <input id="mmgr-partner-last" name="partner_last_name" type="text" maxlength="100" required></p>
                <p><label for="mmgr-partner-dob">Partner Date of Birth *</label><br>
                    <input id="mmgr-partner-dob" name="partner_dob" type="date" required></p>
                <button type="submit" class="mmgr-btn-primary">Upgrade to Couples</button>
                <p id="mmgr-upgrade-result" role="status"></p>
            </form>
        </div>
        <script>
        document.getElementById('mmgr-couple-upgrade').addEventListener('submit', function(event) {
            event.preventDefault();
            const form = this;
            const button = form.querySelector('button');
            const result = document.getElementById('mmgr-upgrade-result');
            const data = new FormData(form);
            data.append('action', 'mmgr_upgrade_to_couple');
            data.append('nonce', <?php echo wp_json_encode(wp_create_nonce('mmgr_upgrade_to_couple')); ?>);
            button.disabled = true;
            fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {method: 'POST', body: data})
                .then(response => response.json())
                .then(response => {
                    result.textContent = response.data.message || 'Unable to upgrade your account.';
                    if (response.success) {
                        form.querySelectorAll('input').forEach(input => input.disabled = true);
                        window.location.reload();
                    } else {
                        button.disabled = false;
                    }
                })
                .catch(() => {
                    result.textContent = 'Unable to upgrade your account. Please try again.';
                    button.disabled = false;
                });
        });
        </script>
        <?php endif; ?>

        <!-- Profile Info -->
        <form method="POST" enctype="multipart/form-data">
        <?php wp_nonce_field('mmgr_update_profile', 'profile_nonce'); ?>
        <div class="mmgr-portal-card">
            <h3>📋 Personal Information</h3>
				
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Name</label>
                    <input type="text" value="<?php echo esc_attr($member['name']); ?>" disabled style="width:100%;padding:12px;border:2px solid #e0e0e0;border-radius:6px;background:#f5f5f5;color:#666;">
                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">Contact support to change your name</p>
                </div>
                
                <?php if (!empty($member['partner_name'])): ?>
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Partner Name</label>
                    <input type="text" value="<?php echo esc_attr($member['partner_name']); ?>" disabled style="width:100%;padding:12px;border:2px solid #e0e0e0;border-radius:6px;background:#f5f5f5;color:#666;">
                </div>
                <?php endif; ?>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Email *</label>
                    <input type="email" name="email" value="<?php echo esc_attr($member['email']); ?>" required style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                </div>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Phone *</label>
                    <input type="tel" name="phone" value="<?php echo esc_attr($member['phone']); ?>" required style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                </div>
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Membership Type</label>
                    <input type="text" value="<?php echo esc_attr($member['level']); ?>" disabled style="width:100%;padding:12px;border:2px solid #e0e0e0;border-radius:6px;background:#f5f5f5;color:#666;">
                </div>
            </div>

        <!-- Your Online Profile -->
        <div class="mmgr-portal-card" style="margin-top:30px;">
            <h3>🌐 Your Online Profile</h3>

                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Community Alias</label>
                    <input type="text" name="community_alias" value="<?php echo esc_attr($member['community_alias'] ?? ''); ?>" placeholder="Name for community posts (optional)" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">This name will be used in community forums instead of your real name</p>
                </div>

                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Community Bio</label>
                    <textarea name="community_bio" rows="4" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;resize:vertical;" placeholder="Tell other members about yourself (optional)"><?php echo esc_textarea($member['community_bio'] ?? ''); ?></textarea>
                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">A short bio shown on your community profile page</p>
                </div>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Community Photo</label>
                    <input type="hidden" name="remove_community_photo" id="remove-community-photo" value="0">
                    <div id="community-photo-preview" style="margin-bottom:10px;">
                        <?php if (!empty($member['community_photo_url'])): ?>
                            <img src="<?php
                                $photo_url = $member['community_photo_url'];
                                $photo_path = str_replace(
                                    array(site_url('/'), home_url('/')),
                                    array(ABSPATH, ABSPATH),
                                    $photo_url
                                );
                                $v = file_exists($photo_path) ? filemtime($photo_path) : substr(md5($photo_url), 0, 8);
                                echo esc_url(add_query_arg('v', $v, $photo_url));
                            ?>" style="max-width:150px;border-radius:8px;border:2px solid #ddd;">
                            <button type="button" onclick="removeCommunityPhoto()" style="margin-left:10px;background:#d00;color:white;border:none;padding:5px 10px;border-radius:4px;cursor:pointer;">
                                🗑️ Remove Photo
                            </button>
                        <?php endif; ?>
                    </div>
                    <input type="file" name="community_photo" accept="image/*" id="community-photo-input" style="width:100%;padding:10px;border:2px solid #ddd;border-radius:6px;box-sizing:border-box;" onchange="previewCommunityPhoto(this)">
                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">Profile picture for community posts (optional)</p>
                </div>

                <?php
                // Sexual Orientation section
                $orient_opts_tbl = $wpdb->prefix . 'membership_sexual_orientations';
                $orient_sel_tbl  = $wpdb->prefix . 'membership_member_orientations';
                if (
                    $wpdb->get_var("SHOW TABLES LIKE '$orient_opts_tbl'") === $orient_opts_tbl &&
                    $wpdb->get_var("SHOW TABLES LIKE '$orient_sel_tbl'") === $orient_sel_tbl
                ) {
                    $orient_options = $wpdb->get_results(
                        "SELECT id, label, category FROM `$orient_opts_tbl` WHERE active = 1 ORDER BY sort_order, id",
                        ARRAY_A
                    );
                    $my_orient_ids = $wpdb->get_col($wpdb->prepare(
                        "SELECT orientation_id FROM `$orient_sel_tbl` WHERE member_id = %d",
                        $member['id']
                    ));
                    $my_orient_ids = array_map('intval', $my_orient_ids);
                    if (!empty($orient_options)) {
                        $orient_by_cat = array();
                        foreach ($orient_options as $opt) {
                            $orient_by_cat[$opt['category']][] = $opt;
                        }
                        $cat_labels = array(
                            'sexual'       => 'Sexual Orientation',
                            'romantic'     => 'Romantic Orientation',
                            'relationship' => 'Relationship Style',
                        );
                        ?>
                        <div class="mmgr-field" style="margin-bottom:20px;">
                            <label style="display:block;font-weight:bold;margin-bottom:8px;">Orientation <span style="font-weight:normal;font-size:13px;color:#999;">(select all that apply)</span></label>
                            <?php foreach ($orient_by_cat as $cat => $opts): ?>
                            <div style="margin-bottom:12px;">
                                <p style="font-size:13px;font-weight:600;color:#666;margin:0 0 6px 0;"><?php echo esc_html($cat_labels[$cat] ?? ucfirst($cat)); ?></p>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                    <?php foreach ($opts as $opt): ?>
                                    <label style="display:inline-flex;align-items:center;gap:5px;background:#f5f5f5;padding:6px 12px;border-radius:20px;cursor:pointer;font-size:14px;border:2px solid <?php echo in_array((int)$opt['id'], $my_orient_ids) ? '#FF2197' : '#ddd'; ?>;">
                                        <input type="checkbox" name="sexual_orientation[]" value="<?php echo intval($opt['id']); ?>"
                                               <?php checked(in_array((int)$opt['id'], $my_orient_ids)); ?>
                                               onchange="this.closest('label').style.borderColor=this.checked?'#FF2197':'#ddd';"
                                               style="accent-color:#FF2197;">
                                        <?php echo esc_html($opt['label']); ?>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php
                    }
                }
                ?>

                <?php
                // Custom BIO Fields
                global $wpdb;
                $bio_fields_tbl       = $wpdb->prefix . 'membership_bio_fields';
                $bio_field_values_tbl = $wpdb->prefix . 'membership_bio_field_values';
                if (
                    $wpdb->get_var("SHOW TABLES LIKE '$bio_fields_tbl'") === $bio_fields_tbl
                ) {
                    $custom_fields = $wpdb->get_results(
                        "SELECT * FROM $bio_fields_tbl WHERE active = 1 ORDER BY sort_order, id",
                        ARRAY_A
                    );
                    if (!empty($custom_fields)) {
                        // Load existing values for this member
                        $existing_values = array();
                        if ($wpdb->get_var("SHOW TABLES LIKE '$bio_field_values_tbl'") === $bio_field_values_tbl) {
                            $rows = $wpdb->get_results($wpdb->prepare(
                                "SELECT field_id, field_value FROM $bio_field_values_tbl WHERE member_id = %d",
                                $member['id']
                            ), ARRAY_A);
                            foreach ($rows as $row) {
                                $existing_values[$row['field_id']] = $row['field_value'];
                            }
                        }
                        foreach ($custom_fields as $cf) {
                            $cf_id    = intval($cf['id']);
                            $cf_name  = esc_html($cf['field_name']);
                            $cf_ph    = esc_attr($cf['placeholder'] ?? '');
                            $cf_val   = $existing_values[$cf_id] ?? '';
                            ?>
                            <div class="mmgr-field" style="margin-bottom:20px;">
                                <label style="display:block;font-weight:bold;margin-bottom:5px;"><?php echo $cf_name; ?></label>
                                <?php if ($cf['field_type'] === 'text'): ?>
                                    <input type="text" name="bio_field_<?php echo $cf_id; ?>"
                                           value="<?php echo esc_attr($cf_val); ?>"
                                           placeholder="<?php echo $cf_ph; ?>"
                                           style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                                <?php elseif ($cf['field_type'] === 'link'): ?>
                                    <input type="url" name="bio_field_<?php echo $cf_id; ?>"
                                           value="<?php echo esc_attr($cf_val); ?>"
                                           placeholder="<?php echo $cf_ph ?: 'https://'; ?>"
                                           style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;box-sizing:border-box;">
                                <?php elseif ($cf['field_type'] === 'textarea'): ?>
                                    <textarea name="bio_field_<?php echo $cf_id; ?>" rows="4"
                                              placeholder="<?php echo $cf_ph; ?>"
                                              style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;resize:vertical;"><?php echo esc_textarea($cf_val); ?></textarea>
                                <?php elseif ($cf['field_type'] === 'html'): ?>
                                    <textarea name="bio_field_<?php echo $cf_id; ?>" rows="6"
                                              placeholder="<?php echo $cf_ph ?: 'Enter HTML content'; ?>"
                                              style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:14px;font-family:monospace;resize:vertical;"><?php echo esc_textarea($cf_val); ?></textarea>
                                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">HTML is allowed in this field.</p>
                                <?php elseif ($cf['field_type'] === 'image'): ?>
                                    <?php if (!empty($cf_val)): ?>
                                        <div style="margin-bottom:10px;">
                                            <img src="<?php echo esc_url($cf_val); ?>" style="max-width:200px;border-radius:6px;border:2px solid #ddd;">
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" name="bio_field_img_<?php echo $cf_id; ?>" accept="image/*"
                                           style="width:100%;padding:10px;border:2px solid #ddd;border-radius:6px;box-sizing:border-box;">
                                    <p style="margin:5px 0 0 0;font-size:13px;color:#999;">Upload a new image to replace the current one.</p>
                                <?php endif; ?>
                            </div>
                            <?php
                        }
                    }
                }
                ?>

                <button type="submit" name="update_profile" class="mmgr-btn-primary" style="background:#0073aa;color:white;padding:12px 30px;border:none;border-radius:6px;font-size:16px;font-weight:bold;cursor:pointer;">
                    💾 Save Changes
                </button>
            </div>
        </form>
        
        <!-- Bio Photos Gallery (up to 50) -->
        <?php
        global $wpdb;
        $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
        $bio_photos = $wpdb->get_results($wpdb->prepare(
            "SELECT id, photo_url FROM $bio_photos_tbl WHERE member_id = %d ORDER BY sort_order ASC, id ASC",
            $member['id']
        ), ARRAY_A);
        $photo_count = count($bio_photos);
        ?>
        <div class="mmgr-portal-card" style="margin-top:30px;">
            <h3>📸 My Bio Photos <span style="font-size:13px;font-weight:normal;color:#888;">(<?php echo $photo_count; ?>/50)</span></h3>
            <p style="color:#666;font-size:14px;margin-top:0;">These photos are shown on your community profile page. You can add up to 50 photos.</p>

            <?php if (!empty($bio_photos)): ?>
            <div id="bio-photos-grid" style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
                <?php foreach ($bio_photos as $bp): ?>
                <div id="bio-photo-<?php echo intval($bp['id']); ?>" style="position:relative;display:inline-block;">
                    <img src="<?php echo esc_url($bp['photo_url']); ?>"
                         style="width:120px;height:120px;object-fit:cover;border-radius:8px;border:2px solid #ddd;display:block;">
                    <button type="button"
                            onclick="deleteBioPhoto(<?php echo intval($bp['id']); ?>)"
                            style="position:absolute;top:4px;right:4px;background:rgba(200,0,0,0.85);color:white;border:none;border-radius:50%;width:24px;height:24px;font-size:14px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;"
                            title="Delete photo">✕</button>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div id="bio-photos-grid" style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;"></div>
            <?php endif; ?>

            <?php if ($photo_count < 50): ?>
            <div id="bio-photo-upload-area">
                <label style="display:block;font-weight:bold;margin-bottom:8px;">Add Photo</label>
                <input type="file" id="bio-photo-input" accept="image/*" style="margin-bottom:8px;">
                <br>
                <button type="button" onclick="uploadBioPhoto()" style="background:#0073aa;color:white;padding:10px 20px;border:none;border-radius:6px;cursor:pointer;font-size:15px;font-weight:bold;">
                    📷 Upload Photo
                </button>
                <span id="bio-photo-status" style="margin-left:12px;font-size:14px;"></span>
            </div>
            <?php else: ?>
            <div id="bio-photo-upload-area">
                <p style="color:#d63638;font-weight:bold;">Maximum of 50 photos reached. Delete a photo to add a new one.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Chemistry Profile Section -->
        <?php
        $chem_traits_tbl     = $wpdb->prefix . 'membership_chemistry_traits';
        $chem_questions_tbl  = $wpdb->prefix . 'membership_chemistry_questions';
        $chem_answers_tbl    = $wpdb->prefix . 'membership_chemistry_answers';
        $has_chem = $wpdb->get_var("SHOW TABLES LIKE '$chem_traits_tbl'") === $chem_traits_tbl;
        if ($has_chem):
            $chem_traits = $wpdb->get_results(
                "SELECT * FROM `$chem_traits_tbl` WHERE active = 1 ORDER BY sort_order ASC, id ASC",
                ARRAY_A
            );
            if (!empty($chem_traits)):
                $trait_ids      = array_map('intval', array_column($chem_traits, 'id'));
                $placeholders   = implode(',', array_fill(0, count($trait_ids), '%d'));
                $all_questions  = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM `$chem_questions_tbl` WHERE active = 1 AND trait_id IN ($placeholders) ORDER BY trait_id ASC, sort_order ASC",
                        ...$trait_ids
                    ),
                    ARRAY_A
                );
                $questions_by_trait = array();
                foreach ($all_questions as $q) {
                    $questions_by_trait[$q['trait_id']][] = $q;
                }
                $q_ids = array_map('intval', array_column($all_questions, 'id'));
                $existing_answers = array();
                if (!empty($q_ids)) {
                    $q_placeholders = implode(',', array_fill(0, count($q_ids), '%d'));
                    $answer_rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT question_id, answer_value FROM `$chem_answers_tbl` WHERE member_id = %d AND question_id IN ($q_placeholders)",
                            array_merge(array($member['id']), $q_ids)
                        ),
                        ARRAY_A
                    );
                    foreach ($answer_rows as $ar) {
                        $existing_answers[$ar['question_id']] = (int) $ar['answer_value'];
                    }
                }
                $chemistry_privacy = isset($member['chemistry_privacy']) ? $member['chemistry_privacy'] : 'everyone';
        ?>
        <div class="mmgr-portal-card" style="margin-top:30px;" id="chemistry-profile-card">
            <h3>🧪 Chemistry Profile</h3>
            <p style="color:#666;font-size:14px;margin-top:0;">
                Use the sliders to express your preferences (0% = not at all, 100% = absolutely). Your results appear as a bar chart on your community profile so others can see how you identify.
            </p>

            <div style="margin-bottom:24px;">
                <label style="display:block;font-weight:bold;margin-bottom:6px;">Privacy Setting</label>
                <select id="chemistry-privacy" style="padding:10px 14px;border:2px solid #ddd;border-radius:6px;font-size:15px;max-width:320px;">
                    <option value="everyone" <?php echo $chemistry_privacy === 'everyone' ? 'selected' : ''; ?>>Visible to all members</option>
                    <option value="nobody"   <?php echo $chemistry_privacy === 'nobody'   ? 'selected' : ''; ?>>Keep private (only you can see)</option>
                </select>
            </div>

            <?php foreach ($chem_traits as $trait):
                $tid             = intval($trait['id']);
                $trait_questions = isset($questions_by_trait[$tid]) ? $questions_by_trait[$tid] : array();
                if (empty($trait_questions)) continue;
            ?>
            <div style="margin-bottom:28px;padding:16px;background:#f9f9f9;border-radius:8px;border-left:3px solid #FF2197;">
                <h4 style="margin:0 0 6px 0;font-size:15px;color:#333;">
                    <?php echo esc_html($trait['trait_name']); ?>
                    <?php if (!empty($trait['description'])): ?>
                        <span style="font-size:12px;font-weight:normal;color:#888;"> — <?php echo esc_html($trait['description']); ?></span>
                    <?php endif; ?>
                </h4>
                <?php foreach ($trait_questions as $q):
                    $qid = intval($q['id']);
                    $val = isset($existing_answers[$qid]) ? $existing_answers[$qid] : 50;
                ?>
                <div style="margin-top:12px;">
                    <label style="display:block;font-size:14px;color:#444;margin-bottom:5px;"><?php echo esc_html($q['question_text']); ?></label>
                    <div style="display:flex;align-items:center;gap:12px;">
                        <span style="font-size:12px;color:#888;min-width:20px;">0%</span>
                        <input type="range" min="0" max="100" value="<?php echo esc_attr($val); ?>"
                               id="chem-q-<?php echo $qid; ?>"
                               oninput="document.getElementById('chem-v-<?php echo $qid; ?>').textContent = this.value + '%'"
                               style="flex:1;accent-color:#FF2197;cursor:pointer;">
                        <span style="font-size:12px;color:#888;min-width:28px;">100%</span>
                        <span id="chem-v-<?php echo $qid; ?>" style="min-width:44px;font-weight:bold;color:#FF2197;text-align:right;"><?php echo esc_html($val); ?>%</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>

            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <button type="button" onclick="saveChemistryProfile()"
                        style="background:#FF2197;color:white;padding:12px 30px;border:none;border-radius:6px;font-size:16px;font-weight:bold;cursor:pointer;">
                    💾 Save Chemistry Profile
                </button>
                <span id="chemistry-save-status" style="font-size:14px;display:none;"></span>
            </div>
        </div>
        <script>
        function saveChemistryProfile() {
            var status = document.getElementById('chemistry-save-status');
            status.style.display = 'none';
            var answers = {};
            document.querySelectorAll('[id^="chem-q-"]').forEach(function(el) {
                var qid = el.id.replace('chem-q-', '');
                answers[qid] = el.value;
            });
            var privacy = document.getElementById('chemistry-privacy').value;
            var params = new URLSearchParams();
            params.append('action',  'mmgr_save_chemistry_answers');
            params.append('nonce',   '<?php echo esc_js(wp_create_nonce('mmgr_chemistry')); ?>');
            params.append('answers', JSON.stringify(answers));
            params.append('privacy', privacy);
            fetch('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                status.style.display = 'inline';
                if (data.success) {
                    status.style.color = '#00a32a';
                    status.textContent = '✅ Saved!';
                } else {
                    status.style.color = '#d63638';
                    status.textContent = '⚠️ ' + (data.data && data.data.message ? data.data.message : 'Failed to save');
                }
                setTimeout(function() { status.style.display = 'none'; }, 3000);
            })
            .catch(function(err) {
                status.style.display = 'inline';
                status.style.color = '#d63638';
                status.textContent = '⚠️ Error: ' + err.message;
            });
        }
        </script>
        <?php
            endif; // !empty($chem_traits)
        endif; // $has_chem
        ?>

        <!-- Change Password -->
        <div class="mmgr-portal-card" style="margin-top:30px;">
            <h3>🔒 Change Password</h3>
            
            <form method="POST">
                <?php wp_nonce_field('mmgr_change_password', 'password_nonce'); ?>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Current Password *</label>
                    <input type="password" name="current_password" required placeholder="Enter current password" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                </div>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">New Password *</label>
                    <input type="password" name="new_password" required minlength="8" placeholder="At least 8 characters" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                </div>
                
                <div class="mmgr-field" style="margin-bottom:20px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Confirm New Password *</label>
                    <input type="password" name="confirm_password" required minlength="8" placeholder="Re-enter new password" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;">
                </div>
                
                <button type="submit" name="change_password" class="mmgr-btn-primary" style="background:#d63638;color:white;padding:12px 30px;border:none;border-radius:6px;font-size:16px;font-weight:bold;cursor:pointer;">
                    🔑 Change Password
                </button>
            </form>
        </div>
        
        <!-- Account Info -->
        <div class="mmgr-portal-card" style="margin-top:30px;">
            <h3>ℹ️ Account Information</h3>
            
            <table style="width:100%;">
                <tr style="border-bottom:1px solid #e0e0e0;">
                    <td style="padding:12px;font-weight:bold;">Member Code:</td>
                    <td style="padding:12px;"><code><?php echo esc_html($member['member_code']); ?></code></td>
                </tr>
                <tr style="border-bottom:1px solid #e0e0e0;">
                    <td style="padding:12px;font-weight:bold;">Member Since:</td>
                    <td style="padding:12px;"><?php echo date('F j, Y', strtotime($member['start_date'])); ?></td>
                </tr>
                <tr style="border-bottom:1px solid #e0e0e0;">
                    <td style="padding:12px;font-weight:bold;">Account Created:</td>
                    <td style="padding:12px;"><?php echo date('F j, Y', strtotime($member['start_date'])); ?></td>
                </tr>
            </table>
        </div>

    </div>
    <script>
    function uploadBioPhoto() {
        const input = document.getElementById('bio-photo-input');
        const status = document.getElementById('bio-photo-status');
        if (!input.files || !input.files[0]) {
            status.style.color = '#d63638';
            status.textContent = '⚠️ Please select a photo first.';
            return;
        }
        const formData = new FormData();
        formData.append('action', 'mmgr_upload_bio_photo');
        formData.append('nonce', '<?php echo wp_create_nonce('mmgr_bio_photo'); ?>');
        formData.append('photo', input.files[0]);
        status.style.color = '#0073aa';
        status.textContent = '⏳ Uploading…';
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    status.style.color = '#00a32a';
                    status.textContent = '✅ Photo added!';
                    input.value = '';
                    // Insert new photo tile using DOM methods (avoids XSS via string concatenation)
                    const grid = document.getElementById('bio-photos-grid');
                    const wrap = document.createElement('div');
                    wrap.id = 'bio-photo-' + parseInt(data.data.id, 10);
                    wrap.style.cssText = 'position:relative;display:inline-block;';
                    const img = document.createElement('img');
                    img.src = data.data.url;
                    img.style.cssText = 'width:120px;height:120px;object-fit:cover;border-radius:8px;border:2px solid #ddd;display:block;';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.title = 'Delete photo';
                    btn.textContent = '✕';
                    btn.style.cssText = 'position:absolute;top:4px;right:4px;background:rgba(200,0,0,0.85);color:white;border:none;border-radius:50%;width:24px;height:24px;font-size:14px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;';
                    const photoId = parseInt(data.data.id, 10);
                    btn.addEventListener('click', function() { deleteBioPhoto(photoId); });
                    wrap.appendChild(img);
                    wrap.appendChild(btn);
                    grid.appendChild(wrap);
                    // If limit reached, hide the upload area without a full reload
                    if (data.data.count >= 50) {
                        const uploadArea = document.getElementById('bio-photo-upload-area');
                        if (uploadArea) {
                            uploadArea.innerHTML = '<p style="color:#d63638;font-weight:bold;">Maximum of 50 photos reached. Delete a photo to add a new one.</p>';
                        }
                    }
                } else {
                    status.style.color = '#d63638';
                    status.textContent = '❌ ' + (data.data && data.data.message ? data.data.message : 'Upload failed.');
                }
            });
    }
    function deleteBioPhoto(photoId) {
        if (!confirm('Delete this photo?')) return;
        const formData = new FormData();
        formData.append('action', 'mmgr_delete_bio_photo');
        formData.append('nonce', '<?php echo wp_create_nonce('mmgr_bio_photo'); ?>');
        formData.append('photo_id', photoId);
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const el = document.getElementById('bio-photo-' + photoId);
                    if (el) el.remove();
                } else {
                    alert('❌ ' + (data.data && data.data.message ? data.data.message : 'Delete failed.'));
                }
            });
    }
    
    function previewCommunityPhoto(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const preview = document.getElementById('community-photo-preview');
                preview.innerHTML = '';
                const img = document.createElement('img');
                img.src = e.target.result;
                img.style.cssText = 'max-width:150px;border-radius:8px;border:2px solid #ddd;';
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = '🗑️ Remove Photo';
                btn.style.cssText = 'margin-left:10px;background:#d00;color:white;border:none;padding:5px 10px;border-radius:4px;cursor:pointer;';
                btn.addEventListener('click', removeCommunityPhoto);
                preview.appendChild(img);
                preview.appendChild(btn);
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    function removeCommunityPhoto() {
        document.getElementById('community-photo-input').value = '';
        document.getElementById('community-photo-preview').innerHTML = '';
        document.getElementById('remove-community-photo').value = '1';
    }
    </script>
    <?php
    return ob_get_clean();
});

/**
 * Member Community Page - Forum/Discussion Board
 */

/**
 * AJAX: Upload a bio photo (up to 50 per member)
 */
add_action('wp_ajax_nopriv_mmgr_upload_bio_photo', function() { do_action('wp_ajax_mmgr_upload_bio_photo'); });
add_action('wp_ajax_mmgr_upload_bio_photo', function() {
    check_ajax_referer('mmgr_bio_photo', 'nonce');
    $member = mmgr_get_current_member();
    if (!$member) wp_send_json_error(array('message' => 'Not logged in.'));

    global $wpdb;
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';

    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $bio_photos_tbl WHERE member_id = %d",
        $member['id']
    ));
    if ($count >= 50) {
        wp_send_json_error(array('message' => 'Maximum of 50 photos reached.'));
    }

    if (empty($_FILES['photo']['name'])) {
        wp_send_json_error(array('message' => 'No file provided.'));
    }

    // Validate MIME type is an image
    $allowed_mime_types = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
    $file_type = wp_check_filetype($_FILES['photo']['name']);
    $detected_type = mime_content_type($_FILES['photo']['tmp_name']);
    if (!in_array($detected_type, $allowed_mime_types, true) || !in_array($file_type['type'], $allowed_mime_types, true)) {
        wp_send_json_error(array('message' => 'Only image files (JPEG, PNG, GIF, WebP) are allowed.'));
    }

    $upload = wp_handle_upload($_FILES['photo'], array('test_form' => false, 'mimes' => array(
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'gif'          => 'image/gif',
        'webp'         => 'image/webp',
    )));
    if (isset($upload['error'])) {
        wp_send_json_error(array('message' => 'Upload failed: ' . $upload['error']));
    }

    $bio_before = mmgr_begin_bio_update($member['id']);
    if (is_wp_error($bio_before)) {
        wp_send_json_error(array('message' => $bio_before->get_error_message()));
    }
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $bio_photos_tbl WHERE member_id = %d", $member['id']
    ));
    if ($wpdb->last_error) {
        $tracking_error = mmgr_cancel_bio_update();
        wp_send_json_error(array('message' => $tracking_error->get_error_message()));
    }
    if ($count >= 50) {
        mmgr_cancel_bio_update();
        wp_send_json_error(array('message' => 'Maximum of 50 photos reached.'));
    }
    $saved = $wpdb->insert($bio_photos_tbl, array(
        'member_id'  => $member['id'],
        'photo_url'  => $upload['url'],
        'sort_order' => $count,
        'created_at' => current_time('mysql'),
    ));
    $new_id = (int) $wpdb->insert_id;
    $tracked = $saved === false ? mmgr_cancel_bio_update() : mmgr_finish_bio_update($member['id'], $bio_before);
    if (is_wp_error($tracked)) {
        wp_send_json_error(array('message' => $tracked->get_error_message()));
    }

    wp_send_json_success(array(
        'id'    => $new_id,
        'url'   => esc_url_raw($upload['url']),
        'count' => $count + 1,
    ));
});

/**
 * AJAX: Delete a bio photo (owner only)
 */
add_action('wp_ajax_nopriv_mmgr_delete_bio_photo', function() { do_action('wp_ajax_mmgr_delete_bio_photo'); });
add_action('wp_ajax_mmgr_delete_bio_photo', function() {
    check_ajax_referer('mmgr_bio_photo', 'nonce');
    $member = mmgr_get_current_member();
    if (!$member) wp_send_json_error(array('message' => 'Not logged in.'));

    global $wpdb;
    $bio_photos_tbl = $wpdb->prefix . 'membership_bio_photos';
    $photo_id = intval($_POST['photo_id']);

    $bio_before = mmgr_begin_bio_update($member['id']);
    if (is_wp_error($bio_before)) {
        wp_send_json_error(array('message' => $bio_before->get_error_message()));
    }

    // Verify the photo belongs to this member
    $photo = $wpdb->get_row($wpdb->prepare(
        "SELECT id, photo_url FROM $bio_photos_tbl WHERE id = %d AND member_id = %d",
        $photo_id, $member['id']
    ), ARRAY_A);

    if (!$photo) {
        mmgr_cancel_bio_update();
        wp_send_json_error(array('message' => 'Photo not found.'));
    }

    // Keep the uploaded file available for the moderation history.
    $saved = $wpdb->delete($bio_photos_tbl, array('id' => $photo_id, 'member_id' => $member['id']));
    $tracked = $saved === false ? mmgr_cancel_bio_update() : mmgr_finish_bio_update($member['id'], $bio_before);
    if (is_wp_error($tracked)) {
        wp_send_json_error(array('message' => $tracked->get_error_message()));
    }
    wp_send_json_success();
});

add_shortcode('mmgr_member_community', function() {
    nocache_headers();
    // Check if member is logged in
    $member = mmgr_get_current_member();
    
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;
    
    global $wpdb;
    $posts_tbl       = $wpdb->prefix . 'membership_forum_posts';
    $topics_tbl      = $wpdb->prefix . 'membership_forum_topics';
    $post_likes_tbl     = $wpdb->prefix . 'membership_forum_post_likes';
    $topic_mods_tbl     = $wpdb->prefix . 'membership_forum_topic_mods';
    $post_hist_tbl      = $wpdb->prefix . 'membership_forum_post_history';
    $comments_tbl       = $wpdb->prefix . 'membership_forum_post_comments';
    $comment_likes_tbl  = $wpdb->prefix . 'membership_forum_comment_likes';
    
    $success = $error = '';
    
    // Get selected topic (default to first topic) - needed before post submission
    $selected_topic_id = isset($_GET['topic']) ? intval($_GET['topic']) : 0;

    // Check if current member is a moderator of the selected topic
    $is_moderator = false;
    if ($selected_topic_id > 0) {
        $is_moderator = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $topic_mods_tbl WHERE topic_id = %d AND member_id = %d",
            $selected_topic_id, $member['id']
        ));
    }

    // Handle new post submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_post'])) {
        if (!isset($_POST['post_nonce']) || !wp_verify_nonce($_POST['post_nonce'], 'mmgr_submit_post')) {
            $error = 'Security check failed.';
        } else {
            // Check forum ban/suspension
            $member_status = $wpdb->get_row($wpdb->prepare(
                "SELECT forum_banned, forum_suspended, forum_suspended_until FROM {$wpdb->prefix}memberships WHERE id = %d",
                $member['id']
            ), ARRAY_A);
            if (!empty($member_status['forum_banned'])) {
                $error = '⛔ You have been banned from posting in the forum. Please contact a moderator if you believe this is in error.';
            } elseif (!empty($member_status['forum_suspended']) && !empty($member_status['forum_suspended_until']) && strtotime($member_status['forum_suspended_until']) > time()) {
                $until = date_i18n('F j, Y', strtotime($member_status['forum_suspended_until']));
                $error = '⏸️ Your forum posting is suspended until ' . $until . '. Please contact a moderator if you have questions.';
            } else {
                $topic_id  = intval($_POST['topic_id']);
                $message   = sanitize_textarea_field(wp_unslash($_POST['message']));

                // Handle multiple photo uploads (up to 10)
                $uploaded_photo_urls = array();
                $forum_post_photos_tbl = $wpdb->prefix . 'membership_forum_post_photos';
                if (!empty($_FILES['photos']['name'][0])) {
                    $files = $_FILES['photos'];
                    $file_count = min(count($files['name']), 10);
                    for ($i = 0; $i < $file_count; $i++) {
                        if (empty($files['name'][$i])) continue;
                        $single_file = array(
                            'name'     => $files['name'][$i],
                            'type'     => $files['type'][$i],
                            'tmp_name' => $files['tmp_name'][$i],
                            'error'    => $files['error'][$i],
                            'size'     => $files['size'][$i],
                        );
                        $upload = wp_handle_upload($single_file, array('test_form' => false));
                        if (!isset($upload['error'])) {
                            $uploaded_photo_urls[] = $upload['url'];
                        } else {
                            $error = 'Photo upload failed: ' . $upload['error'];
                            break;
                        }
                    }
                }

                if (empty($error) && !empty($message)) {
                    $wpdb->insert($posts_tbl, array(
                        'member_id' => $member['id'],
                        'topic_id'  => $topic_id,
                        'message'   => $message,
                        'photo_url' => '',
                        'posted_at' => current_time('mysql')
                    ));
                    $new_post_id = $wpdb->insert_id;
                    foreach ($uploaded_photo_urls as $sort => $photo_url) {
                        $wpdb->insert($forum_post_photos_tbl, array(
                            'post_id'    => $new_post_id,
                            'photo_url'  => $photo_url,
                            'sort_order' => $sort,
                        ));
                    }
                    $success = 'Post submitted successfully!';
                } elseif (empty($message)) {
                    $error = 'Please enter a message.';
                }
            }
        }
    }
    
    // Get all topics with moderator names
    $topics = $wpdb->get_results("SELECT t.* FROM $topics_tbl t WHERE t.active = 1 ORDER BY t.sort_order, t.id", ARRAY_A);
    
    if (empty($topics)) {
        $topics = array(array('id' => 0, 'topic_name' => 'General Discussion', 'description' => 'General community discussion'));
    }
    
    if ($selected_topic_id === 0 && !empty($topics)) {
        $selected_topic_id = $topics[0]['id'];
    }

    // Get selected topic info
    $selected_topic = null;
    foreach ($topics as $t) {
        if ($t['id'] == $selected_topic_id) {
            $selected_topic = $t;
            break;
        }
    }

    // Get moderators for selected topic
    $topic_moderators = array();
    if ($selected_topic_id > 0) {
        $topic_moderators = $wpdb->get_results($wpdb->prepare(
            "SELECT tm.member_id, m.name, m.community_alias FROM $topic_mods_tbl tm JOIN {$wpdb->prefix}memberships m ON tm.member_id = m.id WHERE tm.topic_id = %d",
            $selected_topic_id
        ), ARRAY_A);
        // Re-check is_moderator (for first topic auto-select case)
        foreach ($topic_moderators as $tm) {
            if ($tm['member_id'] == $member['id']) { $is_moderator = true; break; }
        }
    }

    // Get posts for selected topic with like counts
    $hidden_filter = $is_moderator ? '' : 'AND p.hidden = 0';
    $posts = $wpdb->get_results($wpdb->prepare(
        "SELECT p.*, m.name as member_name, m.community_alias, m.community_photo_url as member_photo,
                m.forum_suspended, m.forum_suspended_until, m.forum_banned,
                COUNT(DISTINCT pl.id) as like_count,
                (SELECT COUNT(*) FROM $post_likes_tbl WHERE post_id = p.id AND member_id = %d) as user_liked,
                (SELECT COUNT(*) FROM $comments_tbl WHERE post_id = p.id) as comment_count
         FROM $posts_tbl p 
         LEFT JOIN {$wpdb->prefix}memberships m ON p.member_id = m.id 
         LEFT JOIN $post_likes_tbl pl ON p.id = pl.post_id
         WHERE p.topic_id = %d $hidden_filter
         GROUP BY p.id
         ORDER BY p.posted_at ASC 
         LIMIT 50",
        $member['id'],
        $selected_topic_id
    ), ARRAY_A);

    // Fetch all comments for currently visible posts (one query for all posts)
    $comments_by_post = array();
    $photos_by_post   = array();
    if (!empty($posts)) {
        $post_ids     = array_map('intval', array_column($posts, 'id'));
        $placeholders = implode(',', array_fill(0, count($post_ids), '%d'));
        $all_comments = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.*, m.name as member_name, m.community_alias,
                        COUNT(DISTINCT cl.id) as like_count,
                        SUM(CASE WHEN cl.member_id = %d THEN 1 ELSE 0 END) as user_liked
                 FROM $comments_tbl c
                 JOIN {$wpdb->prefix}memberships m ON c.member_id = m.id
                 LEFT JOIN $comment_likes_tbl cl ON c.id = cl.comment_id
                 WHERE c.post_id IN ($placeholders)
                 GROUP BY c.id
                 ORDER BY c.posted_at ASC",
                $member['id'],
                ...$post_ids
            ),
            ARRAY_A
        );
        foreach ($all_comments as $c) {
            $comments_by_post[$c['post_id']][] = $c;
        }

        // Fetch photos from the new post photos table
        $forum_post_photos_tbl = $wpdb->prefix . 'membership_forum_post_photos';
        $all_post_photos = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, post_id, photo_url FROM `$forum_post_photos_tbl` WHERE post_id IN ($placeholders) ORDER BY sort_order ASC, id ASC",
                ...$post_ids
            ),
            ARRAY_A
        );
        if ($all_post_photos) {
            foreach ($all_post_photos as $pp) {
                $photos_by_post[intval($pp['post_id'])][] = $pp;
            }
        }
    }

    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <!-- Navigation -->
        <?php echo mmgr_get_portal_navigation('community', $member); ?>
        
        <!-- Welcome -->
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_community', 'Community Forum 💬')); ?></h1>
        </div>
        
        <?php if ($success): ?>
            <div style="background:#d4edda;border-left:4px solid #00a32a;padding:15px;border-radius:6px;margin-bottom:20px;color:#155724;">
                ✓ <?php echo esc_html($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div style="background:#ffe2e2;border-left:4px solid #d00;padding:15px;border-radius:6px;margin-bottom:20px;color:#d00;">
                ⚠️ <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>
        
        <!-- Topic Selector -->
        <div class="mmgr-portal-card" style="margin-bottom:20px;">
            <h3>📋 Discussion Topics</h3>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                <?php foreach ($topics as $topic): ?>
                    <a href="?topic=<?php echo intval($topic['id']); ?>&amp;usercod=<?php echo esc_attr(rawurlencode($member['member_code'])); ?>"
                       style="padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:bold;transition:all 0.3s;<?php echo $topic['id'] == $selected_topic_id ? 'background:#FF2197;color:white;' : 'background:#eec2ff;color:#333;'; ?>">
                        <?php echo esc_html($topic['topic_name']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($topic_moderators)): ?>
                <div style="margin-top:12px;font-size:13px;color:#666;">
                    🛡️ <strong>Moderator<?php echo count($topic_moderators) > 1 ? 's' : ''; ?>:</strong>
                    <?php foreach ($topic_moderators as $i => $tm): ?>
                        <?php 
                        $mod_display = !empty($tm['community_alias']) ? mmgr_unescape_alias($tm['community_alias']) : $tm['name'];
                        $mod_url = esc_url(home_url('/member-community-profile/?id=' . intval($tm['member_id']) . '&usercod=' . rawurlencode($member['member_code'])));
                        ?>
                        <a href="<?php echo $mod_url; ?>" style="color:#0073aa;text-decoration:none;"><?php echo esc_html($mod_display); ?></a><?php echo $i < count($topic_moderators) - 1 ? ', ' : ''; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- New Post Form -->
        <div class="mmgr-portal-card" style="margin-bottom:30px;">
            <h3>✍️ Create New Post</h3>
            
            <form method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('mmgr_submit_post', 'post_nonce'); ?>
                <input type="hidden" name="topic_id" value="<?php echo $selected_topic_id; ?>">
                
                <div class="mmgr-field" style="margin-bottom:15px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">Your Message *</label>
                    <textarea name="message" rows="4" required placeholder="Share your thoughts..." style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:16px;font-family:inherit;"></textarea>
                </div>
                
                <div class="mmgr-field" style="margin-bottom:15px;">
                    <label style="display:block;font-weight:bold;margin-bottom:5px;">📷 Add Photos (Optional, up to 10)</label>
                    <input type="file" name="photos[]" accept="image/*" multiple style="width:100%;padding:10px;border:2px solid #ddd;border-radius:6px;" onchange="mmgrPreviewPostPhotos(this)">
                    <div id="mmgr-post-photo-previews" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;"></div>
                    <p style="font-size:12px;color:#888;margin:4px 0 0 0;">Select up to 10 images. Only the first 10 will be uploaded.</p>
                </div>
                
                <button type="submit" name="submit_post" style="background:#FF2197;color:white;padding:12px 30px;border:none;border-radius:6px;font-size:16px;font-weight:bold;cursor:pointer;">
                    📤 Post Message
                </button>
            </form>
        </div>
        
        <!-- Posts Feed -->
        <div class="mmgr-portal-card">
            <h3>💬 Recent Posts</h3>
            
            <?php if (empty($posts)): ?>
                <p style="text-align:center;padding:40px;color:#666;">
                    No posts yet. Be the first to start the conversation! 🎉
                </p>
            <?php else: ?>
                <!-- Scrollable Posts Container -->
                <div style="height:600px;overflow-y:auto;border:2px solid #f0f0f0;border-radius:8px;padding:20px;background:#fff;">
                    <div style="display:flex;flex-direction:column;gap:20px;">
                        <?php foreach ($posts as $post): ?>
                            <?php
                            $display_name = !empty($post['community_alias']) ? mmgr_unescape_alias($post['community_alias']) : $post['member_name'];
                            $is_own_post  = ($post['member_id'] == $member['id']);
                            $is_mod_target = $is_moderator && !$is_own_post; // can act on other members' posts
                            $is_hidden    = !empty($post['hidden']);
                            // Determine suspend/ban status for moderator display
                            $target_is_suspended = !empty($post['forum_suspended']) && !empty($post['forum_suspended_until']) && strtotime($post['forum_suspended_until']) > time();
                            $target_is_banned    = !empty($post['forum_banned']);
                            ?>
                            <div style="border:2px solid <?php echo ($is_moderator && $is_hidden) ? '#dc3232' : '#f0f0f0'; ?>;border-radius:8px;padding:20px;background:<?php echo ($is_moderator && $is_hidden) ? '#ffeaea' : '#fafafa'; ?>;flex-shrink:0;">
                                <!-- Post Header -->
                                <div style="display:flex;align-items:center;gap:15px;margin-bottom:15px;padding-bottom:15px;border-bottom:1px solid #e0e0e0;">
                                    <?php if (!empty($post['member_photo'])): ?>
                                        <img src="<?php echo esc_url($post['member_photo']); ?>" style="width:50px;height:50px;border-radius:50%;object-fit:cover;border:2px solid #FF2197;" alt="Photo">
                                    <?php else: ?>
                                        <div style="width:50px;height:50px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:24px;border:2px solid #ccc;flex-shrink:0;">👤</div>
                                    <?php endif; ?>
                                    
                                    <div style="flex:1;min-width:0;">
                                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                            <strong style="font-size:16px;color:#000;">
                                                <?php echo esc_html($display_name); ?>
                                            </strong>
                                            <?php if ($is_own_post): ?>
                                                <span style="background:#FF2197;color:white;padding:2px 8px;border-radius:10px;font-size:11px;">You</span>
                                            <?php else: ?>
                                                <!-- PM Button -->
                                                <button onclick="openPMModal(<?php echo $post['member_id']; ?>, '<?php echo esc_attr($display_name); ?>')" style="background:none;border:none;font-size:18px;cursor:pointer;padding:0;margin:0;" title="Send Private Message">
                                                    ✉️
                                                </button>
                                                
                                                <!-- Block/Unblock Button -->
                                                <?php
                                                $is_blocked = $wpdb->get_var($wpdb->prepare(
                                                    "SELECT id FROM {$wpdb->prefix}membership_blocks WHERE member_id = %d AND blocked_member_id = %d",
                                                    $member['id'],
                                                    $post['member_id']
                                                ));
                                                ?>
                                                <button onclick="toggleBlock(<?php echo $post['member_id']; ?>, this)" style="background:none;border:none;font-size:16px;cursor:pointer;padding:0;margin:0;" title="<?php echo $is_blocked ? 'Unblock' : 'Block'; ?>">
                                                    <?php echo $is_blocked ? '🚫' : '⊘'; ?>
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($is_mod_target && $target_is_banned): ?>
                                                <span style="background:#d00;color:white;padding:2px 8px;border-radius:10px;font-size:11px;" title="Forum banned">⛔ Forum Banned</span>
                                            <?php elseif ($is_mod_target && $target_is_suspended): ?>
                                                <?php $sus_until = date_i18n('M j, Y', strtotime($post['forum_suspended_until'])); ?>
                                                <span style="background:#ff9800;color:white;padding:2px 8px;border-radius:10px;font-size:11px;" title="Suspended until <?php echo esc_attr($sus_until); ?>">⏸️ Suspended</span>
                                            <?php endif; ?>
                                            <?php if ($is_moderator && $is_hidden): ?>
                                                <span style="background:#dc3232;color:white;padding:2px 8px;border-radius:10px;font-size:11px;">🙈 Hidden</span>
                                            <?php endif; ?>
                                        </div>                                 
                                        <br>
                                        <span style="font-size:13px;color:#666;"><?php echo date('F j, Y @ g:i A', strtotime($post['posted_at'])); ?></span>
                                    </div>
                                </div>
                                
                                <!-- Post Message -->
                                <div id="post-message-<?php echo $post['id']; ?>" style="margin-bottom:15px;font-size:15px;line-height:1.6;color:#333;">
                                    <?php echo nl2br(esc_html($post['message'])); ?>
                                    <?php if (!empty($post['edited_at'])): ?>
                                        <span style="font-size:12px;color:#999;display:block;margin-top:4px;">✏️ Edited <?php echo date_i18n('F j, Y @ g:i A', strtotime($post['edited_at'])); ?></span>
                                    <?php endif; ?>
                                </div>

                                <!-- Inline Edit Form (hidden by default, shown for post author) -->
                                <?php if ($is_own_post): ?>
                                <div id="post-edit-form-<?php echo $post['id']; ?>" style="display:none;margin-bottom:15px;">
                                    <textarea id="post-edit-text-<?php echo $post['id']; ?>" rows="4" style="width:100%;padding:10px;border:2px solid #FF2197;border-radius:6px;font-size:15px;font-family:inherit;"><?php echo esc_textarea($post['message']); ?></textarea>
                                    <div style="margin-top:8px;display:flex;gap:8px;">
                                        <button onclick="savePostEdit(<?php echo $post['id']; ?>)" style="background:#FF2197;color:white;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:bold;">💾 Save</button>
                                        <button onclick="cancelPostEdit(<?php echo $post['id']; ?>)" style="background:#e0e0e0;color:#333;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;">✕ Cancel</button>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Post Photos (thumbnail grid → lightbox) -->
                                <?php
                                $post_photos = isset($photos_by_post[$post['id']]) ? $photos_by_post[$post['id']] : array();
                                // Backward compat: old posts may have photo_url on the post row itself
                                if (empty($post_photos) && !empty($post['photo_url'])) {
                                    $post_photos = array(array('id' => 0, 'photo_url' => $post['photo_url']));
                                }
                                if (!empty($post_photos)): ?>
                                    <div id="post-photo-<?php echo $post['id']; ?>" style="margin-top:15px;">
                                        <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                            <?php foreach ($post_photos as $pp):
                                                $pp_url = esc_url($pp['photo_url']);
                                                $pp_id  = intval($pp['id']);
                                            ?>
                                            <div <?php if ($pp_id > 0) echo 'id="forum-photo-' . esc_attr($pp_id) . '"'; ?> style="position:relative;display:inline-block;">
                                                <img src="<?php echo $pp_url; ?>"
                                                     alt="Post photo"
                                                     onclick="openPhotoLightbox('<?php echo esc_js($pp['photo_url']); ?>')"
                                                     style="width:100px;height:100px;object-fit:cover;border-radius:8px;border:2px solid #e0e0e0;cursor:pointer;display:block;">
                                                <?php if ($is_moderator && $pp_id > 0): ?>
                                                <button onclick="removePostPhotoById(<?php echo $pp_id; ?>, <?php echo $post['id']; ?>)"
                                                        title="Remove this photo"
                                                        style="position:absolute;top:3px;right:3px;background:rgba(200,0,0,0.85);color:white;border:none;border-radius:50%;width:20px;height:20px;font-size:12px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;">✕</button>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Like Button (+ Edit button for own posts + Moderator actions) -->
                                <div style="margin-top:15px;padding-top:15px;border-top:1px solid #e0e0e0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                                    <button onclick="togglePostLike(<?php echo $post['id']; ?>, this)" 
                                            class="mmgr-post-like-btn <?php echo $post['user_liked'] ? 'liked' : ''; ?>"
                                            style="background:<?php echo $post['user_liked'] ? '#FF2197' : 'white'; ?>;color:<?php echo $post['user_liked'] ? 'white' : '#FF2197'; ?>;border:2px solid #FF2197;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:bold;font-size:14px;transition:all 0.3s;">
                                        ❤️ Like (<?php echo intval($post['like_count']); ?>)
                                    </button>
                                    <?php if ($is_own_post): ?>
                                    <button onclick="togglePostEditForm(<?php echo $post['id']; ?>)" style="background:white;color:#666;border:2px solid #ccc;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:14px;">
                                        ✏️ Edit
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($is_moderator && !empty($post['edited_at'])): ?>
                                    <button onclick="viewPostHistory(<?php echo $post['id']; ?>)" style="background:white;color:#0073aa;border:2px solid #0073aa;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:14px;">
                                        📋 Edit History
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($is_moderator): ?>
                                    <button onclick="toggleHidePost(<?php echo $post['id']; ?>, <?php echo $is_hidden ? 'true' : 'false'; ?>)"
                                            style="background:white;color:<?php echo $is_hidden ? '#00a32a' : '#555'; ?>;border:2px solid <?php echo $is_hidden ? '#00a32a' : '#ccc'; ?>;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:13px;">
                                        <?php echo $is_hidden ? '👁 Unhide Post' : '🙈 Hide Post'; ?>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($is_mod_target): ?>
                                    <button onclick="forumSuspendMember(<?php echo $post['member_id']; ?>, '<?php echo esc_attr($display_name); ?>', <?php echo $target_is_suspended ? 'true' : 'false'; ?>)" 
                                            style="background:white;color:#ff9800;border:2px solid #ff9800;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:13px;">
                                        <?php echo $target_is_suspended ? '▶ Unsuspend' : '⏸️ Suspend (30d)'; ?>
                                    </button>
                                    <button onclick="forumBanMember(<?php echo $post['member_id']; ?>, '<?php echo esc_attr($display_name); ?>', <?php echo $target_is_banned ? 'true' : 'false'; ?>)" 
                                            style="background:white;color:#d00;border:2px solid #d00;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:13px;">
                                        <?php echo $target_is_banned ? '✓ Unban' : '⛔ Forum Ban'; ?>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!$is_own_post): ?>
                                    <button onclick="reportForumPost(<?php echo $post['id']; ?>, '<?php echo esc_js($display_name); ?>')"
                                            style="background:white;color:#999;border:2px solid #ddd;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:13px;margin-left:auto;">
                                        🚩 Report
                                    </button>
                                    <?php endif; ?>
                                </div>

                                <!-- Comments Section -->
                                <?php
                                $post_comments = isset($comments_by_post[$post['id']]) ? $comments_by_post[$post['id']] : array();
                                $comment_count_val = intval($post['comment_count']);
                                ?>
                                <div style="margin-top:12px;padding-top:12px;border-top:1px solid #e0e0e0;">
                                    <button onclick="toggleComments(<?php echo $post['id']; ?>)" style="background:white;color:#0073aa;border:2px solid #0073aa;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:14px;">
                                        💬 Comments (<span id="comment-count-<?php echo $post['id']; ?>"><?php echo $comment_count_val; ?></span>)
                                    </button>

                                    <div id="comments-section-<?php echo $post['id']; ?>" style="display:block;margin-top:12px;">
                                        <div id="comments-list-<?php echo $post['id']; ?>" style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px;">
                                            <?php if (empty($post_comments)): ?>
                                                <p id="no-comments-<?php echo $post['id']; ?>" style="color:#999;font-size:13px;margin:0;">No comments yet. Be the first!</p>
                                            <?php else: ?>
                                                <?php foreach ($post_comments as $cmt): ?>
                                                    <?php $cmt_author = !empty($cmt['community_alias']) ? mmgr_unescape_alias($cmt['community_alias']) : $cmt['member_name']; ?>
                                                    <div style="background:#f0f0f0;border-left:3px solid #FF2197;padding:10px 12px;border-radius:0 6px 6px 0;font-size:14px;">
                                                        <strong><?php echo esc_html($cmt_author); ?></strong>
                                                        <span style="color:#999;font-size:12px;margin-left:8px;"><?php echo date_i18n('M j, Y @ g:i A', strtotime($cmt['posted_at'])); ?></span>
                                                        <div style="margin-top:4px;color:#333;white-space:pre-wrap;"><?php echo esc_html($cmt['comment']); ?></div>
                                                        <div style="margin-top:6px;">
                                                            <button onclick="toggleCommentLike(<?php echo intval($cmt['id']); ?>, this)"
                                                                    class="mmgr-comment-like-btn <?php echo !empty($cmt['user_liked']) ? 'liked' : ''; ?>"
                                                                    style="background:<?php echo !empty($cmt['user_liked']) ? '#FF2197' : 'white'; ?>;color:<?php echo !empty($cmt['user_liked']) ? 'white' : '#FF2197'; ?>;border:2px solid #FF2197;padding:4px 10px;border-radius:6px;cursor:pointer;font-size:12px;">
                                                                ❤️ Like (<?php echo intval($cmt['like_count']); ?>)
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                        <div style="display:flex;gap:8px;align-items:flex-start;">
                                            <textarea id="comment-input-<?php echo $post['id']; ?>" placeholder="Write a comment..." rows="2"
                                                      style="flex:1;padding:8px;border:2px solid #ddd;border-radius:6px;font-size:14px;font-family:inherit;resize:vertical;min-width:0;"></textarea>
                                            <button onclick="submitComment(<?php echo $post['id']; ?>)"
                                                    style="background:#FF2197;color:white;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:bold;font-size:14px;white-space:nowrap;flex-shrink:0;">
                                                Post
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <p style="margin-top:15px;text-align:center;color:#666;font-size:13px;">
                    📜 Scroll to see more posts | Showing <?php echo count($posts); ?> posts
                </p>
            <?php endif; ?>
        </div>

<script>
    // Auto-scroll to bottom of posts on page load
    document.addEventListener('DOMContentLoaded', function() {
        const postsContainer = document.querySelector('[style*="height:600px"]');
        if (postsContainer) {
            postsContainer.scrollTop = postsContainer.scrollHeight;
        }
    });
    
    // PM Modal
    function openPMModal(memberId, memberName) {
        const message = prompt('Send message to ' + memberName + ':', '');
        if (message !== null && message.trim() !== '') {
            sendPrivateMessage(memberId, message);
        }
    }
    
    function sendPrivateMessage(memberId, message) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=mmgr_send_pm&recipient_id=' + memberId + '&message=' + encodeURIComponent(message) + '&nonce=' + '<?php echo wp_create_nonce('mmgr_send_pm'); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('✅ Message sent!');
            } else {
                alert('❌ ' + data.data);
            }
        });
    }
    
    function toggleBlock(memberId, button) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=mmgr_toggle_block&member_id=' + memberId + '&nonce=' + '<?php echo wp_create_nonce('mmgr_toggle_block'); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                button.textContent = data.data.blocked ? '🚫' : '⊘';
                button.title = data.data.blocked ? 'Unblock' : 'Block';
                alert(data.data.message);
            } else {
                alert('❌ ' + data.data);
            }
        });
    }
    
    // Like Comment
    function toggleCommentLike(commentId, button) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=mmgr_toggle_comment_like&comment_id=' + commentId + '&nonce=<?php echo wp_create_nonce('mmgr_toggle_comment_like'); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.data.liked) {
                    button.classList.add('liked');
                    button.style.background = '#FF2197';
                    button.style.color = 'white';
                } else {
                    button.classList.remove('liked');
                    button.style.background = 'white';
                    button.style.color = '#FF2197';
                }
                button.textContent = '❤️ Like (' + data.data.like_count + ')';
            } else {
                alert('❌ ' + data.data.message);
            }
        });
    }

    // Like Post
    function togglePostLike(postId, button) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=mmgr_toggle_post_like&post_id=' + postId + '&nonce=' + '<?php echo wp_create_nonce('mmgr_toggle_post_like'); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.data.liked) {
                    button.classList.add('liked');
                    button.style.background = '#FF2197';
                    button.style.color = 'white';
                } else {
                    button.classList.remove('liked');
                    button.style.background = 'white';
                    button.style.color = '#FF2197';
                }
                button.textContent = '❤️ Like (' + data.data.like_count + ')';
            } else {
                alert('❌ ' + data.data.message);
            }
        });
    }

    // Edit Post
    function togglePostEditForm(postId) {
        const msgDiv  = document.getElementById('post-message-' + postId);
        const editDiv = document.getElementById('post-edit-form-' + postId);
        if (!editDiv) return;
        const isHidden = editDiv.style.display === 'none';
        editDiv.style.display = isHidden ? 'block' : 'none';
        msgDiv.style.display  = isHidden ? 'none'  : 'block';
    }

    function cancelPostEdit(postId) {
        togglePostEditForm(postId);
    }

    function savePostEdit(postId) {
        const textarea = document.getElementById('post-edit-text-' + postId);
        const message  = textarea ? textarea.value.trim() : '';
        if (!message) { alert('❌ Message cannot be empty.'); return; }

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_edit_forum_post&post_id=' + postId
                + '&message=' + encodeURIComponent(message)
                + '&nonce=<?php echo wp_create_nonce('mmgr_edit_forum_post'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const msgDiv = document.getElementById('post-message-' + postId);
                // Safely escape each line then join with <br> (mirrors PHP nl2br + esc_html)
                const lines = data.data.message.split('\n');
                let html = lines.map(l => {
                    const d = document.createElement('div');
                    d.textContent = l;
                    return d.innerHTML;
                }).join('<br>');
                // Append the edited timestamp returned from the server
                html += '<span style="font-size:12px;color:#999;display:block;margin-top:4px;">'
                     + data.data.edited_label + '</span>';
                msgDiv.innerHTML = html;
                // Also update the textarea so Cancel shows the saved text
                if (textarea) textarea.value = data.data.message;
                togglePostEditForm(postId);
            } else {
                alert('❌ ' + (data.data && data.data.message ? data.data.message : 'Error saving post.'));
            }
        });
    }

    // Moderator: Suspend member from forum (30 days) or unsuspend
    function forumSuspendMember(memberId, memberName, isSuspended) {
        if (isSuspended) {
            if (!confirm('Lift suspension for ' + memberName + '?')) return;
            doForumModAction('mmgr_forum_unsuspend_member', memberId, '');
        } else {
            const reason = prompt('Suspend ' + memberName + ' from the forum for 30 days.\nEnter reason (visible to moderators only):', '');
            if (reason === null) return;
            doForumModAction('mmgr_forum_suspend_member', memberId, reason);
        }
    }

    // Moderator: Ban member from forum or unban
    function forumBanMember(memberId, memberName, isBanned) {
        if (isBanned) {
            if (!confirm('Lift forum ban for ' + memberName + '?')) return;
            doForumModAction('mmgr_forum_unban_member', memberId, '');
        } else {
            const reason = prompt('Permanently ban ' + memberName + ' from posting in the forum.\nEnter reason (visible to moderators only):', '');
            if (reason === null) return;
            doForumModAction('mmgr_forum_ban_member', memberId, reason);
        }
    }

    function doForumModAction(action, memberId, reason) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=' + action + '&member_id=' + memberId
                + '&reason=' + encodeURIComponent(reason)
                + '&topic_id=<?php echo $selected_topic_id; ?>'
                + '&nonce=<?php echo wp_create_nonce('mmgr_forum_mod_action'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('✅ ' + data.data.message);
                location.reload();
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Action failed.'));
            }
        });
    }

    // Moderator: View edit history of a post
    function viewPostHistory(postId) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_forum_post_history&post_id=' + postId
                + '&nonce=<?php echo wp_create_nonce('mmgr_forum_mod_action'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                let historyText = '📋 Edit History for Post #' + postId + ':\n\n';
                if (data.data.history.length === 0) {
                    historyText += '(No previous versions found)';
                } else {
                    data.data.history.forEach((h, i) => {
                        historyText += 'Version ' + (i + 1) + ' (saved ' + h.saved_at + '):\n' + h.old_message + '\n\n';
                    });
                }
                alert(historyText);
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Failed to load history.'));
            }
        });
    }

    // Moderator: Toggle hide/unhide a post
    function toggleHidePost(postId, isHidden) {
        if (!confirm((isHidden ? 'Unhide' : 'Hide') + ' this post?')) return;
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_forum_hide_post&post_id=' + postId
                + '&hidden=' + (isHidden ? 0 : 1)
                + '&topic_id=<?php echo $selected_topic_id; ?>'
                + '&nonce=<?php echo wp_create_nonce('mmgr_forum_mod_action'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('✅ ' + data.data.message);
                location.reload();
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Action failed.'));
            }
        });
    }

    // Toggle comments section visibility
    function toggleComments(postId) {
        const section = document.getElementById('comments-section-' + postId);
        if (section) {
            section.style.display = section.style.display === 'none' ? 'block' : 'none';
        }
    }

    // Submit a comment on a post via AJAX
    function submitComment(postId) {
        const textarea = document.getElementById('comment-input-' + postId);
        const comment = textarea ? textarea.value.trim() : '';
        if (!comment) { alert('❌ Please enter a comment.'); return; }
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_add_post_comment&post_id=' + postId
                + '&comment=' + encodeURIComponent(comment)
                + '&nonce=<?php echo wp_create_nonce('mmgr_add_post_comment'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const list = document.getElementById('comments-list-' + postId);
                const noMsg = document.getElementById('no-comments-' + postId);
                if (noMsg) noMsg.remove();
                const div = document.createElement('div');
                div.style.cssText = 'background:#f0f0f0;border-left:3px solid #FF2197;padding:10px 12px;border-radius:0 6px 6px 0;font-size:14px;';
                const strong = document.createElement('strong');
                strong.textContent = data.data.author;
                const timeSpan = document.createElement('span');
                timeSpan.style.cssText = 'color:#999;font-size:12px;margin-left:8px;';
                timeSpan.textContent = data.data.posted_at;
                const bodyDiv = document.createElement('div');
                bodyDiv.style.cssText = 'margin-top:4px;color:#333;white-space:pre-wrap;';
                bodyDiv.textContent = data.data.comment;
                const likeDiv = document.createElement('div');
                likeDiv.style.cssText = 'margin-top:6px;';
                const likeBtn = document.createElement('button');
                likeBtn.className = 'mmgr-comment-like-btn';
                likeBtn.style.cssText = 'background:white;color:#FF2197;border:2px solid #FF2197;padding:4px 10px;border-radius:6px;cursor:pointer;font-size:12px;';
                likeBtn.textContent = '❤️ Like (0)';
                likeBtn.setAttribute('onclick', 'toggleCommentLike(' + data.data.comment_id + ', this)');
                likeDiv.appendChild(likeBtn);
                div.appendChild(strong);
                div.appendChild(timeSpan);
                div.appendChild(bodyDiv);
                div.appendChild(likeDiv);
                list.appendChild(div);
                const countSpan = document.getElementById('comment-count-' + postId);
                if (countSpan) countSpan.textContent = parseInt(countSpan.textContent || '0') + 1;
                if (textarea) textarea.value = '';
            } else {
                alert('❌ ' + (data.data && data.data.message ? data.data.message : 'Error posting comment.'));
            }
        });
    }

    // Preview selected photos before submitting
    function mmgrPreviewPostPhotos(input) {
        const container = document.getElementById('mmgr-post-photo-previews');
        container.innerHTML = '';
        const files = Array.from(input.files).slice(0, 10);
        files.forEach(function(file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.style.cssText = 'width:80px;height:80px;object-fit:cover;border-radius:6px;border:2px solid #e0e0e0;';
                container.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
    }

    // Moderator: Remove a single photo from a post (by photo ID)
    function removePostPhotoById(photoId, postId) {
        if (!confirm('Remove this photo from the post?')) return;
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_forum_remove_photo&photo_id=' + photoId
                + '&post_id=' + postId
                + '&topic_id=<?php echo $selected_topic_id; ?>'
                + '&nonce=<?php echo wp_create_nonce('mmgr_forum_mod_action'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const el = document.getElementById('forum-photo-' + photoId);
                if (el) el.remove();
                // If no photos remain, remove the whole container
                const container = document.getElementById('post-photo-' + postId);
                if (container && container.querySelectorAll('div[id^="forum-photo-"]').length === 0) {
                    container.remove();
                }
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Failed to remove photo.'));
            }
        });
    }

    // Moderator: Remove photo from a post (legacy – kept for backward compat)
    function removePostPhoto(postId) {
        if (!confirm('Remove this photo from the post?')) return;
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_forum_remove_photo&post_id=' + postId
                + '&topic_id=<?php echo $selected_topic_id; ?>'
                + '&nonce=<?php echo wp_create_nonce('mmgr_forum_mod_action'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const photoDiv = document.getElementById('post-photo-' + postId);
                if (photoDiv) photoDiv.remove();
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Failed to remove photo.'));
            }
        });
    }

    // Photo lightbox
    function openPhotoLightbox(url) {
        const lb = document.getElementById('mmgr-photo-lightbox');
        const img = document.getElementById('mmgr-lightbox-img');
        img.src = url;
        lb.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    function closePhotoLightbox() {
        const lb = document.getElementById('mmgr-photo-lightbox');
        lb.style.display = 'none';
        document.getElementById('mmgr-lightbox-img').src = '';
        document.body.style.overflow = '';
    }

    // Report a forum post
    function reportForumPost(postId, memberName) {
        const reason = prompt('Why are you reporting this post by ' + memberName + '?\n(Your report will be reviewed by an admin.)');
        if (!reason || reason.trim() === '') return;
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mmgr_report_forum_post&post_id=' + postId
                + '&reason=' + encodeURIComponent(reason.trim())
                + '&nonce=<?php echo wp_create_nonce('mmgr_report_forum_post'); ?>'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('✅ Report submitted. Thank you — an admin will review it.');
            } else {
                alert('❌ ' + (data.data ? data.data.message : 'Could not submit report.'));
            }
        });
    }
</script>

<!-- Photo Lightbox Overlay -->
<div id="mmgr-photo-lightbox"
     onclick="if(event.target===this)closePhotoLightbox();"
     style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.85);z-index:99999;align-items:center;justify-content:center;">
    <div style="position:relative;max-width:90vw;max-height:90vh;">
        <button onclick="closePhotoLightbox()"
                style="position:absolute;top:-14px;right:-14px;width:30px;height:30px;border-radius:50%;background:#FF2197;color:white;border:none;font-size:18px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;z-index:1;">✕</button>
        <img id="mmgr-lightbox-img" src="" alt="Full size photo"
             style="max-width:90vw;max-height:90vh;object-fit:contain;border-radius:8px;display:block;">
    </div>
</div>
    <?php
    return ob_get_clean();
});

/**
 * Member Messages Page
 */
add_shortcode('mmgr_member_messages', function() {
    nocache_headers();
    // Check if member is logged in
    $member = mmgr_get_current_member();
    
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;
    
    $success = $error = '';
    $active_conversation = isset($_GET['chat']) ? intval($_GET['chat']) : null;
    
    // Handle send message
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
        if (!isset($_POST['message_nonce']) || !wp_verify_nonce($_POST['message_nonce'], 'mmgr_send_message')) {
            $error = 'Security check failed.';
        } else {
            $to_member_id = intval($_POST['to_member_id']);
            $message = sanitize_textarea_field(wp_unslash($_POST['message']));
            $image_url = null;
            
            // Handle image upload
            if (!empty($_FILES['message_image']['name'])) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                require_once(ABSPATH . 'wp-admin/includes/file.php');
                require_once(ABSPATH . 'wp-admin/includes/media.php');
                
                $upload_overrides = array('test_form' => false);
                $movefile = wp_handle_upload($_FILES['message_image'], $upload_overrides);
                
                if (!isset($movefile['error'])) {
                    $image_url = $movefile['url'];
                } else {
                    $error = 'Image upload failed: ' . $movefile['error'];
                }
            }
            
            if (empty($error) && (!empty($message) || !empty($image_url))) {
                $result = mmgr_send_message($member['id'], $to_member_id, $message, $image_url);
                if ($result['success']) {
                    wp_redirect(esc_url_raw(add_query_arg(array('chat' => $to_member_id, 'usercod' => $member['member_code']), home_url('/member-messages/'))));
                    exit;
                } else {
                    $error = $result['message'];
                }
            }
        }
    }
    
    // Get conversations list (active only - not archived)
    $conversations = mmgr_get_conversations_list($member['id'], false);

    // Get archived conversations
    $archived_conversations = mmgr_get_conversations_list($member['id'], true);
    
    // Get contacts
    $contacts = mmgr_get_contacts($member['id']);
    
    // Add admin as default contact (member_id = 0 represents admin)
    $admin_contact = array(
        'id' => 0,
        'name' => 'Admin / Support',
        'photo_url' => null,
        'is_admin' => true
    );
    array_unshift($contacts, $admin_contact);
    
		// Get conversation messages if active
		$messages = array();
		$other_member = null;
		$total_messages = 0;
		$is_other_blocked = false;
		$is_conversation_archived = false;
		if ($active_conversation !== null) {
			// Get first 5 messages
			$messages = mmgr_get_conversation($member['id'], $active_conversation, 5, 0);
			$total_messages = mmgr_get_conversation_count($member['id'], $active_conversation);
	
		// Get other member info
		if ($active_conversation == 0) {
			$other_member = $admin_contact;
            $is_conversation_archived = mmgr_is_conversation_archived($member['id'], 0);
		} else {
			global $wpdb;
			$other_member = $wpdb->get_row($wpdb->prepare(
				"SELECT id, name, community_alias, community_photo_url FROM {$wpdb->prefix}memberships WHERE id = %d",
				$active_conversation
			), ARRAY_A);

            // Check if this member has blocked the other member
            if ($other_member) {
                $is_other_blocked = (bool) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}membership_blocks WHERE member_id = %d AND blocked_member_id = %d",
                    $member['id'],
                    $active_conversation
                ));
                $is_conversation_archived = mmgr_is_conversation_archived($member['id'], $active_conversation);
            }
		}
        
        // Mark messages as read
        mmgr_mark_messages_read($active_conversation, $member['id']);
    }
    
    ob_start();
    ?>
 
   
    
    <div class="mmgr-portal-container mmgr-messages-container">
        <!-- Navigation -->
<!-- Navigation -->
<?php echo mmgr_get_portal_navigation('messages', $member); ?>

         <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_messages', '💬 Messages')); ?></h1>
        </div>      
        
        <?php if ($success): ?>
            <div style="background:#d4edda;border-left:4px solid #00a32a;padding:15px;border-radius:6px;margin-bottom:20px;color:#155724;">
                ✓ <?php echo esc_html($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div style="background:#ffe2e2;border-left:4px solid #d00;padding:15px;border-radius:6px;margin-bottom:20px;color:#d00;">
                ⚠️ <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>
        
        <div class="mmgr-messages-grid">
            <!-- Sidebar -->
            <div class="mmgr-sidebar">
                <!-- Tabs -->
                <div class="mmgr-tabs">
                    <button class="mmgr-tab active" onclick="showTab('conversations')">💬 Chats</button>
                    <button class="mmgr-tab" onclick="showTab('contacts')">👥 Contacts</button>
                    <button class="mmgr-tab" onclick="showTab('archived')">📦 Archived<?php if (!empty($archived_conversations)): ?> <span class="mmgr-unread-badge" style="background:#999;"><?php echo count($archived_conversations); ?></span><?php endif; ?></button>
                </div>
                
                <!-- Conversations Tab -->
                <div id="conversations-tab" class="mmgr-tab-content">
                    <?php if (empty($conversations)): ?>
                        <div style="padding:40px 20px;text-align:center;color:#999;">
                            <p style="font-size:48px;margin:0;">💬</p>
                            <p>No conversations yet</p>
                            <p style="font-size:13px;">Start chatting with your contacts!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($conversations as $conv): ?>
                            <div class="mmgr-conversation-item <?php echo ($active_conversation == $conv['member']['id']) ? 'active' : ''; ?>" 
                                 onclick="window.location.href='?chat=<?php echo intval($conv['member']['id']); ?>&amp;usercod=<?php echo esc_attr(rawurlencode($member['member_code'])); ?>'">
                                
                                <?php if (!empty($conv['member']['photo_url'])): ?>
                                    <img src="<?php echo esc_url($conv['member']['photo_url']); ?>" class="mmgr-conversation-avatar" alt="Avatar">
                                <?php else: ?>
                                    <div class="mmgr-avatar-placeholder">
                                        <?php echo $conv['member']['id'] == 0 ? '🛡️' : '👤'; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div style="flex:1;min-width:0;">
                                    <div style="font-weight:bold;color:#000;margin-bottom:3px;">
                                        <?php echo esc_html(mmgr_get_display_name($conv['member'])); ?>
                                    </div>
                                    <div style="font-size:12px;color:#666;">
                                        <?php echo human_time_diff(strtotime($conv['last_message_time']), current_time('timestamp')) . ' ago'; ?>
                                    </div>
                                </div>
                                
                                <?php if ($conv['unread_count'] > 0): ?>
                                    <span class="mmgr-unread-badge"><?php echo $conv['unread_count']; ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Contacts Tab -->
                <div id="contacts-tab" class="mmgr-tab-content" style="display:none;">
                    <?php foreach ($contacts as $contact): ?>
                        <div class="mmgr-conversation-item" onclick="window.location.href='?chat=<?php echo intval($contact['id']); ?>&amp;usercod=<?php echo esc_attr(rawurlencode($member['member_code'])); ?>'">
                            <?php if (!empty($contact['photo_url'])): ?>
                                <img src="<?php echo esc_url($contact['photo_url']); ?>" class="mmgr-conversation-avatar" alt="Avatar">
                            <?php else: ?>
                                <div class="mmgr-avatar-placeholder">
                                    <?php echo isset($contact['is_admin']) ? '🛡️' : '👤'; ?>
                                </div>
                            <?php endif; ?>
                            
                            <div style="flex:1;">
                                <div style="font-weight:bold;color:#000;">
                                    <?php echo esc_html(mmgr_get_display_name($contact)); ?>
                                    <?php if (isset($contact['is_admin'])): ?>
                                        <span style="background:#ff9800;color:white;padding:2px 6px;border-radius:10px;font-size:10px;margin-left:5px;">ADMIN</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <div style="padding:15px;border-top:2px solid #e0e0e0;">
                        <button onclick="showAddContact()" style="width:100%;padding:10px;background:#9b51e0;color:white;border:none;border-radius:6px;cursor:pointer;font-weight:bold;">
                            ➕ Add Contact
                        </button>
                    </div>
                </div>

                <!-- Archived Conversations Tab -->
                <div id="archived-tab" class="mmgr-tab-content" style="display:none;">
                    <?php if (empty($archived_conversations)): ?>
                        <div style="padding:40px 20px;text-align:center;color:#999;">
                            <p style="font-size:48px;margin:0;">📦</p>
                            <p>No archived conversations</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($archived_conversations as $conv): ?>
                            <div class="mmgr-conversation-item <?php echo ($active_conversation == $conv['member']['id']) ? 'active' : ''; ?>"
                                 onclick="window.location.href='?chat=<?php echo intval($conv['member']['id']); ?>&amp;usercod=<?php echo esc_attr(rawurlencode($member['member_code'])); ?>'">
                                
                                <?php if (!empty($conv['member']['photo_url'])): ?>
                                    <img src="<?php echo esc_url($conv['member']['photo_url']); ?>" class="mmgr-conversation-avatar" alt="Avatar">
                                <?php else: ?>
                                    <div class="mmgr-avatar-placeholder">
                                        <?php echo $conv['member']['id'] == 0 ? '🛡️' : '👤'; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div style="flex:1;min-width:0;">
                                    <div style="font-weight:bold;color:#666;margin-bottom:3px;">
                                        <?php echo esc_html(mmgr_get_display_name($conv['member'])); ?>
                                    </div>
                                    <div style="font-size:12px;color:#999;">
                                        📦 <?php echo human_time_diff(strtotime($conv['last_message_time']), current_time('timestamp')) . ' ago'; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Chat Area -->
            <div class="mmgr-chat-area">
                <?php if ($active_conversation !== null && $other_member): ?>
                    <!-- Chat Header -->
                    <div class="mmgr-chat-header">
					<?php if (!empty($other_member['community_photo_url'])): ?>
						<img src="<?php echo esc_url($other_member['community_photo_url']); ?>" style="width:50px;height:50px;border-radius:50%;border:2px solid white;" alt="Avatar">
					<?php else: ?>
						<div style="width:50px;height:50px;border-radius:50%;background:rgba(255,255,255,0.3);display:flex;align-items:center;justify-content:center;font-size:24px;">
							<?php echo $other_member['id'] == 0 ? '🛡️' : '👤'; ?>
						</div>
					<?php endif; ?>
												
						<div style="flex:1;">
							<h3 style="margin:0;color:white;">
								<?php 
								$display_name = !empty($other_member['community_alias']) ? mmgr_unescape_alias($other_member['community_alias']) : $other_member['name'];
								echo esc_html($display_name); 
								?>
							</h3>
						</div>
                        
                        <div class="dropdown" style="position:relative;">
                            <button onclick="toggleDropdown()" style="background:rgba(255,255,255,0.2);border:none;color:white;padding:8px 12px;border-radius:6px;cursor:pointer;">
                                ⋮
                            </button>
                            <div id="chat-dropdown" style="display:none;position:absolute;right:0;top:100%;background:white;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.2);min-width:180px;margin-top:5px;z-index:100;">
                                <?php if ($other_member['id'] != 0): ?>
                                <?php
                                $chat_friend_status = mmgr_get_friendship_status((int)$member['id'], (int)$other_member['id']);
                                $chat_friend_nonce_req = wp_create_nonce('mmgr_friend_request');
                                $chat_friend_nonce_res = wp_create_nonce('mmgr_friend_respond');
                                $chat_friend_nonce_unf = wp_create_nonce('mmgr_unfriend');
                                switch ($chat_friend_status) {
                                    case 'none':
                                        $cff_label  = '🤝 Add Friend';
                                        $cff_action = 'request';
                                        break;
                                    case 'pending_sent':
                                        $cff_label  = '⏳ Cancel Request';
                                        $cff_action = 'cancel';
                                        break;
                                    case 'pending_received':
                                        $cff_label  = '✅ Accept Friend';
                                        $cff_action = 'accept';
                                        break;
                                    case 'accepted':
                                        $cff_label  = '👥 Unfriend';
                                        $cff_action = 'unfriend';
                                        break;
                                    default:
                                        $cff_label  = '';
                                        $cff_action = '';
                                }
                                if ($cff_label):
                                ?>
                                <button id="chat-friend-btn"
                                        onclick="chatFriendAction(<?php echo intval($other_member['id']); ?>,'<?php echo esc_attr($cff_action); ?>')"
                                        data-status="<?php echo esc_attr($chat_friend_status); ?>"
                                        data-nonce-request="<?php echo esc_attr($chat_friend_nonce_req); ?>"
                                        data-nonce-respond="<?php echo esc_attr($chat_friend_nonce_res); ?>"
                                        data-nonce-unfriend="<?php echo esc_attr($chat_friend_nonce_unf); ?>"
                                        style="width:100%;padding:12px;border:none;background:none;text-align:left;cursor:pointer;color:#0073aa;">
                                    <?php echo esc_html($cff_label); ?>
                                </button>
                                <?php endif; ?>
                                <button id="chat-block-btn"
                                        onclick="toggleBlockMember(<?php echo intval($other_member['id']); ?>, this)"
                                        data-blocked="<?php echo $is_other_blocked ? '1' : '0'; ?>"
                                        data-nonce="<?php echo esc_attr(wp_create_nonce('mmgr_toggle_block')); ?>"
                                        style="width:100%;padding:12px;border:none;background:none;text-align:left;cursor:pointer;color:#d00;">
                                    <?php echo $is_other_blocked ? '✅ Unblock Member' : '🚫 Block Member'; ?>
                                </button>
                                <?php endif; ?>
                                <button id="chat-archive-btn"
                                        onclick="toggleArchiveConversation(<?php echo intval($other_member['id']); ?>, this)"
                                        data-archived="<?php echo $is_conversation_archived ? '1' : '0'; ?>"
                                        data-nonce-archive="<?php echo esc_attr(wp_create_nonce('mmgr_archive_conversation')); ?>"
                                        data-nonce-unarchive="<?php echo esc_attr(wp_create_nonce('mmgr_unarchive_conversation')); ?>"
                                        style="width:100%;padding:12px;border:none;background:none;text-align:left;cursor:pointer;color:#555;">
                                    <?php echo $is_conversation_archived ? '📤 Unarchive Chat' : '📦 Archive Chat'; ?>
                                </button>
                                <button onclick="deleteConversation(<?php echo intval($other_member['id']); ?>)" style="width:100%;padding:12px;border:none;background:none;text-align:left;cursor:pointer;color:#666;">
                                    🗑️ Delete Chat
                                </button>
                            </div>
                        </div>
                    </div>
                    
					<!-- Load Earlier Messages (above scroll box so always visible) -->
					<div id="load-more-container" style="text-align:center;padding:15px;display:<?php echo (!empty($messages) && $total_messages > 5) ? 'block' : 'none'; ?>;">
						<button type="button" id="load-more-btn" class="mmgr-load-more-btn" onclick="loadMoreMessages()">
							⬆️ Load Earlier Messages
						</button>
					</div>

					<!-- Messages -->
					<div class="mmgr-chat-messages" id="messages-container">
						<?php if (empty($messages)): ?>
							<div style="text-align:center;padding:60px 20px;color:#999;">
								<p style="font-size:48px;margin:0;">👋</p>
								<p>No messages yet. Say hello!</p>
							</div>
						<?php else: ?>
							<!-- Messages List -->
							<div id="messages-list">
								<?php foreach ($messages as $msg): ?>
                                <div class="mmgr-message-bubble <?php echo $msg['from_member_id'] == $member['id'] ? 'sent' : 'received'; ?>">
                                    <div class="mmgr-message-content">
                                        <?php if (!empty($msg['message'])): ?>
                                            <div><?php echo nl2br(esc_html($msg['message'])); ?></div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($msg['image_url']) && !$msg['image_deleted']): ?>
                                            <img src="<?php echo esc_url($msg['image_url']); ?>" class="mmgr-message-image" onclick="window.open('<?php echo esc_url($msg['image_url']); ?>', '_blank')" alt="Image">
                                            <?php if ($msg['from_member_id'] == $member['id']): ?>
                                                <div style="margin-top:5px;">
                                                    <button onclick="deleteImage(<?php echo $msg['id']; ?>)" style="font-size:11px;background:rgba(0,0,0,0.2);border:none;color:white;padding:3px 8px;border-radius:10px;cursor:pointer;">
                                                        🗑️ Delete Image
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($msg['image_deleted']): ?>
                                            <div style="opacity:0.5;font-style:italic;font-size:13px;">
                                                🖼️ Image removed by sender
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="mmgr-message-time">
                                            <?php echo date('M j, g:i A', strtotime($msg['sent_at'])); ?>
                                        </div>
                                        
                                        <?php if ($msg['from_member_id'] != $member['id'] && $msg['from_member_id'] != 0): ?>
                                            <button onclick="reportMessage(<?php echo $msg['id']; ?>)" style="font-size:10px;background:none;border:none;color:#d00;cursor:pointer;margin-top:5px;padding:0;">
                                                🚩 Report
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
						</div>	
                        <?php endif; ?>
                    </div>
                    
                    <!-- Input Area -->
                    <div class="mmgr-chat-input">
                        <form method="POST" enctype="multipart/form-data" id="message-form">
                            <?php wp_nonce_field('mmgr_send_message', 'message_nonce'); ?>
                            <input type="hidden" name="to_member_id" value="<?php echo $active_conversation; ?>">
                            
                            <div id="image-preview" style="margin-bottom:10px;display:none;">
                                <img id="preview-img" style="max-width:200px;border-radius:8px;border:2px solid #ddd;">
                                <button type="button" onclick="removeImagePreview()" style="margin-left:10px;background:#d00;color:white;border:none;padding:5px 10px;border-radius:4px;cursor:pointer;">
                                    ✕ Remove
                                </button>
                            </div>
                            
                            <div class="mmgr-input-wrapper">
                                <label for="image-upload" style="cursor:pointer;padding:12px;background:#f0f0f0;border-radius:8px;display:flex;align-items:center;justify-content:center;">
                                    📎
                                </label>
                                <input type="file" id="image-upload" name="message_image" accept="image/*" style="display:none;" onchange="previewImage(this)">
                                
                                <textarea name="message" class="mmgr-message-textarea" rows="2" placeholder="Type a message..." id="message-input"></textarea>
                                
                                <button type="submit" name="send_message" class="mmgr-send-btn">
                                    ➤ Send
                                </button>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <!-- Empty State -->
                    <div class="mmgr-empty-state">
                        <div style="font-size:64px;margin-bottom:20px;">💬</div>
                        <h3>Select a conversation</h3>
                        <p>Choose a contact to start messaging - you can add contacts from the Community and Directory pages</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    function showTab(tab) {
        document.querySelectorAll('.mmgr-tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.mmgr-tab-content').forEach(c => c.style.display = 'none');
        
        if (tab === 'conversations') {
            document.querySelectorAll('.mmgr-tab')[0].classList.add('active');
            document.getElementById('conversations-tab').style.display = 'block';
        } else if (tab === 'archived') {
            document.querySelectorAll('.mmgr-tab')[2].classList.add('active');
            document.getElementById('archived-tab').style.display = 'block';
        } else {
            document.querySelectorAll('.mmgr-tab')[1].classList.add('active');
            document.getElementById('contacts-tab').style.display = 'block';
        }
    }
    
    function toggleDropdown() {
        const dropdown = document.getElementById('chat-dropdown');
        dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
    }
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.dropdown')) {
            const dropdown = document.getElementById('chat-dropdown');
            if (dropdown) dropdown.style.display = 'none';
        }
    });
    
    function previewImage(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('preview-img').src = e.target.result;
                document.getElementById('image-preview').style.display = 'block';
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    function removeImagePreview() {
        document.getElementById('image-upload').value = '';
        document.getElementById('image-preview').style.display = 'none';
    }
    
    let messageOffset = 5;
    const otherMemberId = <?php echo intval($active_conversation ?? 0); ?>;
    
    function loadMoreMessages() {
        const btn = document.getElementById('load-more-btn');
        btn.disabled = true;
        btn.textContent = '⏳ Loading...';
        
        const formData = new FormData();
        formData.append('action', 'mmgr_load_more_messages');
        formData.append('other_member_id', otherMemberId);
        formData.append('offset', messageOffset);
        formData.append('nonce', '<?php echo wp_create_nonce('mmgr_load_more_messages'); ?>');
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const messagesList = document.getElementById('messages-list');
                const fragment = document.createDocumentFragment();
                
                data.data.messages.forEach(msg => {
                    const div = document.createElement('div');
                    div.className = 'mmgr-message-bubble ' + (msg.from_member_id == <?php echo $member['id']; ?> ? 'sent' : 'received');
                    div.setAttribute('data-message-id', msg.id);
                    
                    let content = '';
                    if (msg.message) {
                        content += '<div>' + msg.message.replace(/\n/g, '<br>') + '</div>';
                    }
                    if (msg.image_url && !msg.image_deleted) {
                        content += '<img src="' + msg.image_url + '" class="mmgr-message-image" onclick="window.open(\'' + msg.image_url + '\', \'_blank\')" alt="Image">';
                    }
                    
                    div.innerHTML = '<div class="mmgr-message-content">' + content + '<div class="mmgr-message-time">' + msg.sent_at + '</div></div>';
                    fragment.appendChild(div);
                });
                
                messagesList.insertBefore(fragment, messagesList.firstChild);
                messageOffset += data.data.count;
                
                if (data.data.count < 10) {
                    document.getElementById('load-more-container').style.display = 'none';
                }
            }
            
            btn.disabled = false;
            btn.textContent = '⬆️ Load Earlier Messages';
        })
        .catch(err => {
            btn.disabled = false;
            btn.textContent = '⬆️ Load Earlier Messages';
            alert('Error loading messages');
        });
    }
    
    // Scroll to bottom of messages
    const messagesContainer = document.getElementById('messages-container');
    if (messagesContainer) {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }
    
    // AJAX polling for new messages and conversations (replaces full page reload)
    <?php if ($active_conversation !== null): ?>
    var mmgrLastMsgId = <?php
        $max_id = 0;
        if (!empty($messages)) {
            foreach ($messages as $_m) { if (intval($_m['id']) > $max_id) $max_id = intval($_m['id']); }
        }
        echo $max_id;
    ?>;
    var mmgrPollMsgNonce   = '<?php echo wp_create_nonce('mmgr_poll_messages'); ?>';
    var mmgrPollConvNonce  = '<?php echo wp_create_nonce('mmgr_poll_conversations'); ?>';
    var mmgrPollOtherId    = <?php echo intval($active_conversation); ?>;
    var mmgrPollAjax       = '<?php echo admin_url('admin-ajax.php'); ?>';

    function mmgrPollMessages() {
        fetch(mmgrPollAjax, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_poll_messages&other_member_id=' + mmgrPollOtherId +
                  '&last_id=' + mmgrLastMsgId + '&nonce=' + encodeURIComponent(mmgrPollMsgNonce)
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.success && d.data.count > 0) {
                var container = document.getElementById('messages-container');
                if (!container) return;
                var list = document.getElementById('messages-list');
                if (!list) {
                    container.innerHTML = '<div id="messages-list"></div>';
                    list = document.getElementById('messages-list');
                }
                list.insertAdjacentHTML('beforeend', d.data.html);
                // Auto-scroll to bottom only if already near bottom
                var nearBottom = (container.scrollHeight - container.scrollTop - container.clientHeight) < 120;
                if (nearBottom) container.scrollTop = container.scrollHeight;
                mmgrLastMsgId = d.data.last_id;
            }
        })
        .catch(function(e) { console.error('mmgr poll messages error', e); });
    }

    function mmgrPollConversations() {
        fetch(mmgrPollAjax, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_poll_conversations&active_id=' + mmgrPollOtherId +
                  '&nonce=' + encodeURIComponent(mmgrPollConvNonce)
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.success) {
                var tab = document.getElementById('conversations-tab');
                if (tab) tab.innerHTML = d.data.html;
            }
        })
        .catch(function(e) { console.error('mmgr poll conversations error', e); });
    }

    setInterval(mmgrPollMessages, 10000);
    setInterval(mmgrPollConversations, 30000);
    <?php endif; ?>
    
    function deleteImage(messageId) {
        if (!confirm('Delete this image? It will be hidden from both parties but retained on the server.')) return;
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_delete_image&message_id=' + messageId + '&nonce=<?php echo wp_create_nonce('mmgr_delete_image'); ?>'
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✓ ' + d.data.message);
                location.reload();
            } else {
                alert('✕ ' + d.data.message);
            }
        });
    }
    
    function reportMessage(messageId) {
        const reason = prompt('Why are you reporting this message?');
        if (!reason) return;
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_report_message&message_id=' + messageId + '&reason=' + encodeURIComponent(reason) + '&nonce=<?php echo wp_create_nonce('mmgr_report_message'); ?>'
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✓ ' + d.data.message);
            } else {
                alert('✕ ' + d.data.message);
            }
        });
    }
    
    function toggleBlockMember(memberId, button) {
        const isBlocked = button.getAttribute('data-blocked') === '1';
        const nonce = button.getAttribute('data-nonce');
        const confirmMsg = isBlocked
            ? 'Unblock this member? They will be able to message you again.'
            : 'Block this member? They will no longer be able to message you.';
        if (!confirm(confirmMsg)) return;
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_toggle_block&member_id=' + memberId + '&nonce=' + encodeURIComponent(nonce)
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                const nowBlocked = d.data.blocked;
                button.setAttribute('data-blocked', nowBlocked ? '1' : '0');
                button.textContent = nowBlocked ? '✅ Unblock Member' : '🚫 Block Member';
                alert('✓ ' + d.data.message);
            } else {
                alert('✕ ' + (d.data.message || d.data));
            }
        });
    }

    function toggleArchiveConversation(memberId, button) {
        const isArchived = button.getAttribute('data-archived') === '1';
        const nonceArchive = button.getAttribute('data-nonce-archive');
        const nonceUnarchive = button.getAttribute('data-nonce-unarchive');
        const action = isArchived ? 'mmgr_unarchive_conversation' : 'mmgr_archive_conversation';
        const nonce = isArchived ? nonceUnarchive : nonceArchive;

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=' + action + '&member_id=' + memberId + '&nonce=' + encodeURIComponent(nonce)
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                window.location.href = '<?php echo home_url('/member-messages/'); ?>?usercod=<?php echo rawurlencode($member['member_code']); ?>';
            } else {
                alert('✕ ' + (d.data.message || d.data));
            }
        });
    }
    
    function deleteConversation(memberId) {
        if (!confirm('Delete this conversation? Messages will be removed from your view only.')) return;
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=mmgr_delete_conversation&member_id=' + memberId + '&nonce=<?php echo wp_create_nonce('mmgr_delete_conversation'); ?>'
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✓ ' + d.data.message);
                window.location.href = '<?php echo home_url('/member-messages/'); ?>?usercod=<?php echo rawurlencode($member['member_code']); ?>';
            } else {
                alert('✕ ' + d.data.message);
            }
        });
    }
    
    function showAddContact() {
        alert('Contact management coming soon!');
    }

    /**
     * Friend action handler for the messages page.
     */
    function chatFriendAction(memberId, actionType) {
        const btn = document.getElementById('chat-friend-btn');
        if (!btn) return;
        const origText = btn.textContent;
        btn.disabled = true;
        btn.textContent = '…';

        let ajaxAction, nonce, body;

        if (actionType === 'request') {
            ajaxAction = 'mmgr_friend_request';
            nonce = btn.dataset.nonceRequest;
            body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&nonce=' + encodeURIComponent(nonce);
        } else if (actionType === 'cancel' || actionType === 'unfriend') {
            ajaxAction = 'mmgr_unfriend';
            nonce = btn.dataset.nonceUnfriend;
            body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&nonce=' + encodeURIComponent(nonce);
        } else if (actionType === 'accept') {
            ajaxAction = 'mmgr_friend_respond';
            nonce = btn.dataset.nonceRespond;
            body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&action_type=accept&nonce=' + encodeURIComponent(nonce);
        }

        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: body
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (data.success) {
                const newStatus = data.data.status;
                if (newStatus === 'pending_sent') {
                    btn.textContent = '⏳ Cancel Request';
                    btn.setAttribute('onclick', 'chatFriendAction(' + memberId + ",'cancel')");
                } else if (newStatus === 'accepted') {
                    btn.textContent = '👥 Unfriend';
                    btn.setAttribute('onclick', 'chatFriendAction(' + memberId + ",'unfriend')");
                } else {
                    btn.textContent = '🤝 Add Friend';
                    btn.setAttribute('onclick', 'chatFriendAction(' + memberId + ",'request')");
                }
            } else {
                btn.textContent = origText;
                alert('❌ ' + (data.data.message || data.data));
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.textContent = origText;
            alert('❌ Connection error');
        });
    }
    </script>
    <?php
    return ob_get_clean();
});

// AJAX: Delete message image
add_action('wp_ajax_mmgr_delete_image', function() {
    check_ajax_referer('mmgr_delete_image', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $message_id = intval($_POST['message_id']);
    $result = mmgr_delete_message_image($message_id, $member['id']);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Report message
add_action('wp_ajax_mmgr_report_message', function() {
    check_ajax_referer('mmgr_report_message', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $message_id = intval($_POST['message_id']);
    $reason = sanitize_textarea_field(wp_unslash($_POST['reason']));
    
    $result = mmgr_report_message($message_id, $reason);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Block member
add_action('wp_ajax_mmgr_block_member', function() {
    check_ajax_referer('mmgr_block_member', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $blocked_member_id = intval($_POST['member_id']);
    $result = mmgr_block_member($member['id'], $blocked_member_id);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Unblock member
add_action('wp_ajax_mmgr_unblock_member', function() {
    check_ajax_referer('mmgr_unblock_member', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $blocked_member_id = intval($_POST['member_id']);
    $result = mmgr_unblock_member($member['id'], $blocked_member_id);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Delete conversation
add_action('wp_ajax_mmgr_delete_conversation', function() {
    check_ajax_referer('mmgr_delete_conversation', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $other_member_id = intval($_POST['member_id']);
    $result = mmgr_delete_conversation($member['id'], $other_member_id);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Archive conversation
add_action('wp_ajax_mmgr_archive_conversation', function() {
    check_ajax_referer('mmgr_archive_conversation', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $other_member_id = intval($_POST['member_id']);
    $result = mmgr_archive_conversation($member['id'], $other_member_id);

    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Unarchive conversation
add_action('wp_ajax_mmgr_unarchive_conversation', function() {
    check_ajax_referer('mmgr_unarchive_conversation', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $other_member_id = intval($_POST['member_id']);
    $result = mmgr_unarchive_conversation($member['id'], $other_member_id);

    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Add contact
add_action('wp_ajax_mmgr_add_contact', function() {
    check_ajax_referer('mmgr_add_contact', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $contact_member_id = intval($_POST['member_id']);
    $result = mmgr_add_contact($member['id'], $contact_member_id);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
});

// AJAX: Remove contact
add_action('wp_ajax_mmgr_remove_contact', function() {
    check_ajax_referer('mmgr_remove_contact', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $contact_member_id = intval($_POST['member_id']);
    $result = mmgr_remove_contact($member['id'], $contact_member_id);
    
    if ($result['success']) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result);
    }
	
	
});


// AJAX: Poll for new messages (used by JS interval to avoid full page reload)
add_action('wp_ajax_mmgr_poll_messages', function() {
    check_ajax_referer('mmgr_poll_messages', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $other_member_id = intval($_POST['other_member_id']);
    $last_id         = intval($_POST['last_id']);

    global $wpdb;
    $messages_table = $wpdb->prefix . 'membership_messages';

    $messages = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $messages_table
          WHERE id > %d
            AND ((from_member_id = %d AND to_member_id = %d AND deleted_by_sender = 0)
              OR (from_member_id = %d AND to_member_id = %d AND deleted_by_receiver = 0))
          ORDER BY sent_at ASC",
        $last_id,
        $member['id'], $other_member_id,
        $other_member_id, $member['id']
    ), ARRAY_A);

    if (!empty($messages)) {
        mmgr_mark_messages_read($other_member_id, $member['id']);
    }

    $current_member_id = intval($member['id']);
    $html   = '';
    $max_id = $last_id;

    foreach ($messages as $msg) {
        $msg_id = intval($msg['id']);
        if ($msg_id > $max_id) $max_id = $msg_id;

        $is_sent      = (intval($msg['from_member_id']) === $current_member_id);
        $bubble_class = $is_sent ? 'sent' : 'received';
        $time         = date('M j, g:i A', strtotime($msg['sent_at']));

        $html .= '<div class="mmgr-message-bubble ' . $bubble_class . '">';
        $html .= '<div class="mmgr-message-content">';

        if (!empty($msg['message'])) {
            $html .= '<div>' . nl2br(esc_html($msg['message'])) . '</div>';
        }

        if (!empty($msg['image_url']) && !$msg['image_deleted']) {
            $html .= '<img src="' . esc_url($msg['image_url']) . '" class="mmgr-message-image"'
                   . ' onclick="window.open(\'' . esc_url($msg['image_url']) . '\',\'_blank\')" alt="Image">';
        } elseif ($msg['image_deleted']) {
            $html .= '<div style="opacity:0.5;font-style:italic;font-size:13px;">🖼️ Image removed by sender</div>';
        }

        $html .= '<div class="mmgr-message-time">' . esc_html($time) . '</div>';

        if (!$is_sent && intval($msg['from_member_id']) !== 0) {
            $html .= '<button onclick="reportMessage(' . $msg_id . ')" style="font-size:10px;background:none;border:none;color:#d00;cursor:pointer;margin-top:5px;padding:0;">🚩 Report</button>';
        }

        $html .= '</div></div>';
    }

    wp_send_json_success(array(
        'html'    => $html,
        'count'   => count($messages),
        'last_id' => $max_id,
    ));
});

// AJAX: Poll for updated conversations list (sidebar refresh without page reload)
add_action('wp_ajax_mmgr_poll_conversations', function() {
    check_ajax_referer('mmgr_poll_conversations', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $active_id    = intval($_POST['active_id']);
    $conversations = mmgr_get_conversations_list(intval($member['id']), false);

    if (empty($conversations)) {
        $html = '<div style="padding:40px 20px;text-align:center;color:#999;">'
              . '<p style="font-size:48px;margin:0;">💬</p>'
              . '<p>No conversations yet</p>'
              . '<p style="font-size:13px;">Start chatting with your contacts!</p>'
              . '</div>';
    } else {
        $html = '';
        foreach ($conversations as $conv) {
            $mid          = intval($conv['member']['id']);
            $active_class = ($active_id === $mid) ? 'active' : '';
            $display_name = esc_html(mmgr_get_display_name($conv['member']));
            $time_ago     = esc_html(human_time_diff(strtotime($conv['last_message_time']), current_time('timestamp')) . ' ago');

            $html .= '<div class="mmgr-conversation-item ' . $active_class . '" onclick="window.location.href=\'?chat=' . $mid . '&amp;usercod=' . esc_attr(rawurlencode($member['member_code'])) . '\'">';

            if (!empty($conv['member']['photo_url'])) {
                $html .= '<img src="' . esc_url($conv['member']['photo_url']) . '" class="mmgr-conversation-avatar" alt="Avatar">';
            } else {
                $icon  = ($mid === 0) ? '🛡️' : '👤';
                $html .= '<div class="mmgr-avatar-placeholder">' . $icon . '</div>';
            }

            $html .= '<div style="flex:1;min-width:0;">';
            $html .= '<div style="font-weight:bold;color:#000;margin-bottom:3px;">' . $display_name . '</div>';
            $html .= '<div style="font-size:12px;color:#666;">' . $time_ago . '</div>';
            $html .= '</div>';

            if (intval($conv['unread_count']) > 0) {
                $html .= '<span class="mmgr-unread-badge">' . intval($conv['unread_count']) . '</span>';
            }

            $html .= '</div>';
        }
    }

    wp_send_json_success(array('html' => $html));
});



add_action('wp_ajax_nopriv_mmgr_send_pm', function() { do_action('wp_ajax_mmgr_send_pm'); });
add_action('wp_ajax_mmgr_send_pm', function() {
    check_ajax_referer('mmgr_send_pm', 'nonce');
    
    $current_member = mmgr_get_current_member();
    if (!$current_member) {
        wp_send_json_error('You must be logged in to send messages.');
    }
    
    $recipient_id = intval($_POST['recipient_id']);
    $message = sanitize_textarea_field(wp_unslash($_POST['message']));
    
    if (empty($message)) {
        wp_send_json_error('Message cannot be empty.');
    }
    
    // Check if recipient is blocked by sender
    global $wpdb;
    $is_blocked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_blocks WHERE member_id = %d AND blocked_member_id = %d",
        $current_member['id'],
        $recipient_id
    ));
    
    if ($is_blocked) {
        wp_send_json_error('You have blocked this user.');
    }
    
    // Check if sender is blocked by recipient
    $sender_blocked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_blocks WHERE member_id = %d AND blocked_member_id = %d",
        $recipient_id,
        $current_member['id']
    ));
    
    if ($sender_blocked) {
        wp_send_json_error('This user has blocked you.');
    }
    
    // Add to contacts if not already there
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->prefix}membership_contacts (member_id, contact_id) VALUES (%d, %d)",
        $current_member['id'],
        $recipient_id
    ));
    
    // Add recipient to sender's contacts too
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->prefix}membership_contacts (member_id, contact_id) VALUES (%d, %d)",
        $recipient_id,
        $current_member['id']
    ));
    
	// Save message
	$wpdb->insert($wpdb->prefix . 'membership_messages', array(
		'from_member_id' => $current_member['id'],
		'to_member_id' => $recipient_id,
		'message' => $message,
		'sent_at' => current_time('mysql'),
		'read_at' => NULL
	));
		
    wp_send_json_success(array(
        'message' => 'Message sent successfully!'
    ));
});

/**
 * Toggle Block User via AJAX
 */
add_action('wp_ajax_mmgr_toggle_block', function() {
    check_ajax_referer('mmgr_toggle_block', 'nonce');
    
    $current_member = mmgr_get_current_member();
    if (!$current_member) {
        wp_send_json_error('You must be logged in.');
    }
    
    $block_member_id = intval($_POST['member_id']);
    
    if ($block_member_id == $current_member['id']) {
        wp_send_json_error('Do not try to block yourself dumb dumb!');
    }
    
    global $wpdb;
    $blocks_table = $wpdb->prefix . 'membership_blocks';
    
    // Check if already blocked
    $is_blocked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $blocks_table WHERE member_id = %d AND blocked_member_id = %d",
        $current_member['id'],
        $block_member_id
    ));
    
    if ($is_blocked) {
        // Unblock
        $wpdb->delete($blocks_table, array(
            'member_id' => $current_member['id'],
            'blocked_member_id' => $block_member_id
        ));
        
        wp_send_json_success(array(
            'blocked' => false,
            'message' => 'User unblocked.'
        ));
    } else {
        // Block
        $wpdb->insert($blocks_table, array(
            'member_id' => $current_member['id'],
            'blocked_member_id' => $block_member_id
        ));
        
        wp_send_json_success(array(
            'blocked' => true,
            'message' => 'User blocked.'
        ));
    }
});

/**
 * Members Directory - List all members with aliases in table format
 */
add_shortcode('mmgr_members_directory', function() {
    nocache_headers();
    // Check if member is logged in
    $member = mmgr_get_current_member();
    
    if (!$member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($member)) return $notice;
    
    global $wpdb;

    // Record that this member visited the website today (throttled: update at most once every 5 minutes)
    $last_visited = $member['last_visited'];
    if (empty($last_visited) || (strtotime(current_time('mysql')) - strtotime($last_visited)) > 300) {
        $wpdb->update(
            $wpdb->prefix . 'memberships',
            array('last_visited' => current_time('mysql')),
            array('id' => $member['id'])
        );
    }

    $search = isset($_GET['directory_search']) && is_string($_GET['directory_search'])
        ? sanitize_text_field(wp_unslash($_GET['directory_search'])) : '';
    $filter_names = array('chemistry', 'friends', 'photo', 'gallery', 'loved');
    $filters = array();
    foreach ($filter_names as $filter_name) {
        $filters[$filter_name] = isset($_GET[$filter_name]) && $_GET[$filter_name] === '1';
    }

    $orientation_filter_categories = array(
        'sexual_orientation'  => array('category' => 'sexual', 'label' => 'Sexual orientation'),
        'romantic_orientation' => array('category' => 'romantic', 'label' => 'Romantic orientation'),
        'relationship_style'  => array('category' => 'relationship', 'label' => 'Relationship style'),
    );
    $orientation_options = array('sexual' => array(), 'romantic' => array(), 'relationship' => array());
    $orientation_options_tbl = $wpdb->prefix . 'membership_sexual_orientations';
    $orientation_selections_tbl = $wpdb->prefix . 'membership_member_orientations';
    $has_orientation_tables = $wpdb->get_var("SHOW TABLES LIKE '$orientation_options_tbl'") === $orientation_options_tbl &&
        $wpdb->get_var("SHOW TABLES LIKE '$orientation_selections_tbl'") === $orientation_selections_tbl;
    if ($has_orientation_tables) {
        $orientation_rows = $wpdb->get_results(
            "SELECT id, label, category FROM `$orientation_options_tbl`
             WHERE active = 1 AND category IN ('sexual', 'romantic', 'relationship')
             ORDER BY sort_order, label",
            ARRAY_A
        );
        foreach ($orientation_rows as $orientation_row) {
            $category = $orientation_row['category'];
            if (isset($orientation_options[$category])) {
                $orientation_options[$category][] = array(
                    'id' => (int) $orientation_row['id'],
                    'label' => $orientation_row['label'],
                );
            }
        }
    }

    $orientation_filters = array();
    foreach ($orientation_filter_categories as $filter_name => $definition) {
        $category = $definition['category'];
        $valid_ids = array_map('intval', array_column($orientation_options[$category], 'id'));
        $requested_ids = isset($_GET[$filter_name]) && is_array($_GET[$filter_name]) ? $_GET[$filter_name] : array();
        $requested_ids = array_filter($requested_ids, function($id) {
            return is_scalar($id) && preg_match('/^\d+$/', (string) $id);
        });
        $requested_ids = array_values(array_unique(array_map('intval', $requested_ids)));
        $orientation_filters[$filter_name] = array_values(array_intersect($requested_ids, $valid_ids));
    }

    $bio_keyword_filter_definitions = array(
        'directory_roles' => array('field_name' => 'roles', 'label' => 'Roles', 'placeholder' => 'Search roles'),
        'directory_orientation' => array('field_name' => 'orientation', 'label' => 'Orientation', 'placeholder' => 'Search orientation'),
        'directory_looking_for' => array('field_name' => 'keywords in looking for', 'label' => 'Keywords in looking for', 'placeholder' => 'Search what members are looking for'),
        'directory_fetishes' => array('field_name' => 'fetishes', 'label' => 'Fetishes', 'placeholder' => 'Search fetishes'),
    );
    $bio_keyword_filters = array();
    foreach ($bio_keyword_filter_definitions as $filter_name => $definition) {
        $bio_keyword_filters[$filter_name] = isset($_GET[$filter_name]) && is_string($_GET[$filter_name])
            ? sanitize_text_field(wp_unslash($_GET[$filter_name])) : '';
    }

    $bio_fields_tbl = $wpdb->prefix . 'membership_bio_fields';
    $bio_values_tbl = $wpdb->prefix . 'membership_bio_field_values';
    $has_bio_tables = $wpdb->get_var("SHOW TABLES LIKE '$bio_fields_tbl'") === $bio_fields_tbl &&
        $wpdb->get_var("SHOW TABLES LIKE '$bio_values_tbl'") === $bio_values_tbl;
    $available_bio_keyword_filters = array();
    if ($has_bio_tables) {
        $active_bio_field_names = $wpdb->get_results(
            "SELECT LOWER(TRIM(field_name)) AS field_name FROM `$bio_fields_tbl` WHERE active = 1",
            ARRAY_A
        );
        $active_bio_field_names = array_column($active_bio_field_names, 'field_name');
        foreach ($bio_keyword_filter_definitions as $filter_name => $definition) {
            if (in_array($definition['field_name'], $active_bio_field_names, true)) {
                $available_bio_keyword_filters[] = $filter_name;
            }
        }
    }

    $where = array("m.community_alias IS NOT NULL", "m.community_alias != ''", 'm.banned = 0');
    $args = array();
    if ($search !== '') {
        $like = '%' . $wpdb->esc_like($search) . '%';
        $search_sql = "REPLACE(m.community_alias, CHAR(92), '') LIKE %s";
        $args[] = $like;
        if ($has_bio_tables) {
            $search_sql .= " OR EXISTS (SELECT 1 FROM $bio_values_tbl v JOIN $bio_fields_tbl f ON f.id = v.field_id
                WHERE v.member_id = m.id AND f.active = 1 AND LOWER(TRIM(f.field_name)) = %s AND v.field_value LIKE %s)";
            $args[] = 'fetlife name';
            $args[] = $like;
        }
        $where[] = '(' . $search_sql . ')';
    }
    if ($filters['friends']) {
        $where[] = "EXISTS (SELECT 1 FROM {$wpdb->prefix}membership_friends f WHERE f.status = 'accepted'
            AND ((f.requester_id = %d AND f.requestee_id = m.id) OR (f.requestee_id = %d AND f.requester_id = m.id)))";
        $args[] = (int) $member['id'];
        $args[] = (int) $member['id'];
    }
    if ($filters['photo']) {
        $where[] = "m.community_photo_url IS NOT NULL AND TRIM(m.community_photo_url) != ''";
    }
    if ($filters['gallery']) {
        $where[] = "EXISTS (SELECT 1 FROM {$wpdb->prefix}membership_bio_photos p WHERE p.member_id = m.id)";
    }
    if ($filters['loved']) {
        $where[] = "EXISTS (SELECT 1 FROM {$wpdb->prefix}membership_likes l WHERE l.member_id = %d AND l.liked_member_id = m.id)";
        $args[] = (int) $member['id'];
    }
    if ($filters['chemistry']) {
        $match_ids = array_keys(mmgr_get_chemistry_matches((int) $member['id']));
        if ($match_ids) {
            $where[] = 'm.id IN (' . implode(',', array_fill(0, count($match_ids), '%d')) . ')';
            $args = array_merge($args, $match_ids);
        } else {
            $where[] = '1 = 0';
        }
    }
    foreach ($orientation_filter_categories as $filter_name => $definition) {
        $selected_ids = $orientation_filters[$filter_name];
        if (!$has_orientation_tables || empty($selected_ids)) {
            continue;
        }
        $placeholders = implode(',', array_fill(0, count($selected_ids), '%d'));
        $where[] = "EXISTS (SELECT 1 FROM `$orientation_selections_tbl` s
            JOIN `$orientation_options_tbl` o ON o.id = s.orientation_id
            WHERE s.member_id = m.id AND o.active = 1 AND o.category = %s
            AND s.orientation_id IN ($placeholders))";
        $args[] = $definition['category'];
        $args = array_merge($args, $selected_ids);
    }
    if ($has_bio_tables) {
        foreach ($bio_keyword_filter_definitions as $filter_name => $definition) {
            $keyword = $bio_keyword_filters[$filter_name];
            if ($keyword === '' || !in_array($filter_name, $available_bio_keyword_filters, true)) {
                continue;
            }
            $where[] = "EXISTS (SELECT 1 FROM `$bio_values_tbl` v JOIN `$bio_fields_tbl` f ON f.id = v.field_id
                WHERE v.member_id = m.id AND f.active = 1 AND LOWER(TRIM(f.field_name)) = %s
                AND LOWER(v.field_value) LIKE %s)";
            $args[] = $definition['field_name'];
            $args[] = '%' . $wpdb->esc_like(strtolower($keyword)) . '%';
        }
    }
    $query = "SELECT m.id, m.name, m.community_alias, m.community_photo_url
        FROM {$wpdb->prefix}memberships m WHERE " . implode(' AND ', $where) . ' ORDER BY m.community_alias ASC';
    $members = $wpdb->get_results($args ? $wpdb->prepare($query, $args) : $query, ARRAY_A);
    $has_orientation_filters = false;
    foreach ($orientation_filters as $selected_ids) {
        if (!empty($selected_ids)) {
            $has_orientation_filters = true;
            break;
        }
    }
    $has_keyword_filters = false;
    foreach ($bio_keyword_filters as $keyword) {
        if ($keyword !== '') {
            $has_keyword_filters = true;
            break;
        }
    }
    $has_filters = $search !== '' || in_array(true, $filters, true) || $has_orientation_filters || $has_keyword_filters;

    // Get members who visited the website today and have a community alias
    $today_start = date('Y-m-d 00:00:00');
    $today_end   = date('Y-m-d 23:59:59');
    $online_members = $wpdb->get_results($wpdb->prepare(
        "SELECT DISTINCT id, community_alias, community_photo_url
         FROM {$wpdb->prefix}memberships
         WHERE last_visited BETWEEN %s AND %s
           AND community_alias IS NOT NULL AND community_alias != ''
           AND banned = 0
         ORDER BY community_alias ASC",
        $today_start, $today_end
    ), ARRAY_A);
    
    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <!-- Navigation -->
        <?php echo mmgr_get_portal_navigation('directory', $member); ?>
        
        <!-- Welcome -->
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_directory', 'Members Directory 👥')); ?></h1>
        </div>

        <!-- Who's Online Today -->
        <div class="mmgr-portal-card" id="mmgr-who-online-card">
            <h3 style="color:var(--portal-primary);margin-bottom:14px;">
                🟢 Who's Online Today
                <span id="mmgr-online-count" style="font-size:13px;font-weight:normal;color:#666;margin-left:8px;">(<?php echo count($online_members); ?>)</span>
            </h3>
            <div id="mmgr-online-list">
            <?php if (empty($online_members)): ?>
                <p style="color:#888;font-size:14px;">No members have checked in today yet.</p>
            <?php else: ?>
                <div style="display:flex;flex-wrap:wrap;gap:12px;">
                <?php foreach ($online_members as $om): ?>
                    <div style="display:flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer;" onclick="viewCommunityProfile(<?php echo intval($om['id']); ?>)">
                        <?php if (!empty($om['community_photo_url'])): ?>
                            <img src="<?php echo esc_url($om['community_photo_url']); ?>"
                                 alt="<?php echo esc_attr(mmgr_unescape_alias($om['community_alias'])); ?>"
                                 style="width:54px;height:54px;border-radius:50%;object-fit:cover;border:3px solid #28a745;">
                        <?php else: ?>
                            <div style="width:54px;height:54px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:26px;border:3px solid #28a745;">👤</div>
                        <?php endif; ?>
                        <span style="font-size:12px;color:#333;max-width:64px;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo esc_html(mmgr_unescape_alias($om['community_alias'])); ?></span>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
            </div>
        </div>

        <!-- Members Table -->
        <div class="mmgr-portal-card mmgr-directory-card">
            <details class="mmgr-directory-filter-panel">
                <summary>
                    <span>FILTERS<?php if ($has_filters): ?> <span class="mmgr-directory-filter-active">(active)</span><?php endif; ?></span>
                    <span class="mmgr-directory-filter-arrow" aria-hidden="true"></span>
                </summary>
            <form method="get" class="mmgr-directory-filters">
                <input type="hidden" name="usercod" value="<?php echo esc_attr($member['member_code']); ?>">
                <label for="mmgr-directory-search">Search username or FetLife name</label>
                <div class="mmgr-directory-search">
                    <input type="search" id="mmgr-directory-search" name="directory_search" value="<?php echo esc_attr($search); ?>" placeholder="Username or FetLife name">
                    <button type="submit">Search</button>
                    <a href="<?php echo esc_url(add_query_arg('usercod', $member['member_code'], home_url('/members-directory/'))); ?>">Clear</a>
                </div>
                <fieldset>
                    <legend>Show only</legend>
                    <?php foreach (array('chemistry' => 'My chemistry matches', 'friends' => 'Friends', 'photo' => 'Profile image', 'gallery' => 'Photo gallery', 'loved' => 'People I love') as $key => $label): ?>
                        <label><input type="checkbox" name="<?php echo esc_attr($key); ?>" value="1" <?php checked($filters[$key]); ?>> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <?php if ($has_orientation_tables && (!empty($orientation_options['sexual']) || !empty($orientation_options['romantic']) || !empty($orientation_options['relationship']))): ?>
                    <fieldset class="mmgr-directory-option-selects">
                        <legend>Orientation and relationship style</legend>
                        <div class="mmgr-directory-option-selects-grid">
                            <?php foreach ($orientation_filter_categories as $filter_name => $definition): ?>
                                <?php
                                $category = $definition['category'];
                                if (empty($orientation_options[$category])) {
                                    continue;
                                }
                                ?>
                                <label for="mmgr-directory-<?php echo esc_attr($filter_name); ?>">
                                    <span><?php echo esc_html($definition['label']); ?></span>
                                    <select id="mmgr-directory-<?php echo esc_attr($filter_name); ?>" name="<?php echo esc_attr($filter_name); ?>[]" multiple size="<?php echo min(5, max(2, count($orientation_options[$category]))); ?>">
                                        <?php foreach ($orientation_options[$category] as $option): ?>
                                            <option value="<?php echo intval($option['id']); ?>" <?php selected(in_array((int) $option['id'], $orientation_filters[$filter_name], true)); ?>>
                                                <?php echo esc_html($option['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="mmgr-directory-select-help">Select one or more options in each list. Filters from different lists are combined.</p>
                    </fieldset>
                <?php endif; ?>
                <?php if (!empty($available_bio_keyword_filters)): ?>
                    <div class="mmgr-directory-keyword-filters">
                        <?php foreach ($available_bio_keyword_filters as $filter_name): ?>
                            <?php $definition = $bio_keyword_filter_definitions[$filter_name]; ?>
                            <label for="mmgr-<?php echo esc_attr($filter_name); ?>">
                                <span><?php echo esc_html($definition['label']); ?></span>
                                <input type="search" id="mmgr-<?php echo esc_attr($filter_name); ?>" name="<?php echo esc_attr($filter_name); ?>" value="<?php echo esc_attr($bio_keyword_filters[$filter_name]); ?>" placeholder="<?php echo esc_attr($definition['placeholder']); ?>">
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <button type="submit">Apply filters</button>
                <p class="mmgr-directory-filter-help">Filters can be combined. Text filters match keywords; chemistry matches are your top 10 matches; love refers to profiles you have loved.</p>
            </form>
            </details>
            <?php if (empty($members)): ?>
                <p style="text-align:center;padding:40px;color:#666;">
                    <?php echo $has_filters ? 'No members match your search and filters.' : 'No members with community aliases yet. 🤷'; ?>
                </p>
            <?php else: ?>
                <table class="mmgr-directory-table">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Alias</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($members as $m): 
                            // Check if already liked
                            $is_liked = $wpdb->get_var($wpdb->prepare(
                                "SELECT id FROM {$wpdb->prefix}membership_likes WHERE member_id = %d AND liked_member_id = %d",
                                $member['id'],
                                $m['id']
                            ));
                            // Friendship status (skip self)
                            $dir_friend_status = ((int)$m['id'] === (int)$member['id']) ? 'self' : mmgr_get_friendship_status((int)$member['id'], (int)$m['id']);
                        ?>
                            <tr>
                                <!-- Photo -->
                                <td>
                                    <?php if (!empty($m['community_photo_url'])): ?>
                                        <img src="<?php echo esc_url($m['community_photo_url']); ?>" 
                                             class="mmgr-directory-photo"
                                             onclick="viewCommunityProfile(<?php echo $m['id']; ?>)"
                                             alt="<?php echo esc_attr(mmgr_unescape_alias($m['community_alias'])); ?>">
                                    <?php else: ?>
                                        <div class="mmgr-directory-placeholder" style="width:60px;height:60px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:30px;border:3px solid #ccc;cursor:pointer;"
                                             onclick="viewCommunityProfile(<?php echo $m['id']; ?>)">
                                            👤
                                        </div>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- Alias + Actions -->
                                <td>
                                    <div class="mmgr-directory-alias" onclick="viewCommunityProfile(<?php echo $m['id']; ?>)">
                                        <?php echo esc_html(mmgr_unescape_alias($m['community_alias'])); ?>
                                    </div>
                                    <?php $award_html = mmgr_render_member_award_badges($m['id']); if ($award_html): ?>
                                        <div class="mmgr-directory-awards" style="margin:4px 0;"><?php echo $award_html; ?></div>
                                    <?php endif; ?>
                                    <div class="mmgr-directory-actions">
                                        <!-- Message Button -->
                                        <button onclick="openPMModalDynamic(<?php echo $m['id']; ?>)" 
                                                class="mmgr-directory-btn mmgr-directory-btn-message"
                                                title="Send Message">
                                            ✉️
                                        </button>
                                        
                                        <!-- Like Button -->
                                        <button onclick="toggleLike(<?php echo $m['id']; ?>, this)" 
                                                class="mmgr-directory-btn mmgr-directory-btn-like <?php echo $is_liked ? 'liked' : ''; ?>"
                                                title="<?php echo $is_liked ? 'Click to UNLOVE' : 'Click if you Love this?'; ?>">
                                            <?php echo $is_liked ? '❤' : 'LOVE?'; ?>
                                        </button>

                                        <!-- Friend Button (hidden for self) -->
                                        <?php if ($dir_friend_status !== 'self'):
                                            $dir_fb_id   = 'dir-friend-' . $m['id'];
                                            $dir_fb_nonce_req = wp_create_nonce('mmgr_friend_request');
                                            $dir_fb_nonce_res = wp_create_nonce('mmgr_friend_respond');
                                            $dir_fb_nonce_unf = wp_create_nonce('mmgr_unfriend');
                                            switch ($dir_friend_status) {
                                                case 'accepted':
                                                    $dir_fb_label   = '👥';
                                                    $dir_fb_title   = 'Friends – click to unfriend';
                                                    $dir_fb_action  = 'unfriend';
                                                    $dir_fb_class   = 'mmgr-directory-btn-friend accepted';
                                                    break;
                                                case 'pending_sent':
                                                    $dir_fb_label   = '⏳';
                                                    $dir_fb_title   = 'Request sent – click to cancel';
                                                    $dir_fb_action  = 'cancel';
                                                    $dir_fb_class   = 'mmgr-directory-btn-friend pending';
                                                    break;
                                                case 'pending_received':
                                                    $dir_fb_label   = '✅';
                                                    $dir_fb_title   = 'Accept friend request';
                                                    $dir_fb_action  = 'accept';
                                                    $dir_fb_class   = 'mmgr-directory-btn-friend incoming';
                                                    break;
                                                default:
                                                    $dir_fb_label   = '🤝';
                                                    $dir_fb_title   = 'Add Friend';
                                                    $dir_fb_action  = 'request';
                                                    $dir_fb_class   = 'mmgr-directory-btn-friend';
                                                    break;
                                            }
                                        ?>
                                        <button id="<?php echo esc_attr($dir_fb_id); ?>"
                                                onclick="dirFriendAction(<?php echo $m['id']; ?>,'<?php echo esc_attr($dir_fb_id); ?>','<?php echo esc_attr($dir_fb_action); ?>')"
                                                class="mmgr-directory-btn <?php echo esc_attr($dir_fb_class); ?>"
                                                data-nonce-request="<?php echo esc_attr($dir_fb_nonce_req); ?>"
                                                data-nonce-respond="<?php echo esc_attr($dir_fb_nonce_res); ?>"
                                                data-nonce-unfriend="<?php echo esc_attr($dir_fb_nonce_unf); ?>"
                                                title="<?php echo esc_attr($dir_fb_title); ?>">
                                            <?php echo $dir_fb_label; ?>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <div class="mmgr-directory-count">
                    Showing <?php echo count($members); ?> member<?php echo count($members) !== 1 ? 's' : ''; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        /**
         * Remove backslash escape sequences from a community alias string.
         * Aliases stored in the database may contain unnecessary backslashes
         * (e.g. "we\'re"). This ensures they render cleanly (e.g. "we're").
         *
         * @param {string} str - The alias string to unescape.
         * @returns {string} The unescaped alias string.
         */
        function mmgrUnescapeAlias(str) {
            return String(str).replace(/\\([\\'"])/g, '$1');
        }

        function viewCommunityProfile(memberId) {
            window.location.href = '<?php echo home_url('/member-community-profile/'); ?>?id=' + encodeURIComponent(memberId) + '&usercod=<?php echo rawurlencode($member['member_code']); ?>';
        }

        function openPMModalDynamic(memberId) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=mmgr_get_member_alias&member_id=' + memberId + '&nonce=<?php echo wp_create_nonce('mmgr_get_member_alias'); ?>'
            })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    const memberName = mmgrUnescapeAlias(d.data.alias);
                    const message = prompt('Send message to ' + memberName + ':', '');
                    if (message !== null && message.trim() !== '') {
                        sendPrivateMessage(memberId, message);
                    }
                }
            });
        }

        function sendPrivateMessage(memberId, message) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=mmgr_send_pm&recipient_id=' + memberId + '&message=' + encodeURIComponent(message) + '&nonce=<?php echo wp_create_nonce('mmgr_send_pm'); ?>'
            })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    alert('✅ ' + d.data.message);
                } else {
                    alert('❌ ' + d.data);
                }
            });
        }
        
        function toggleLike(memberId, button) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=mmgr_toggle_like&member_id=' + memberId + '&nonce=<?php echo wp_create_nonce('mmgr_toggle_like'); ?>'
            })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    if (<?php echo $filters['loved'] ? 'true' : 'false'; ?> && !d.data.liked) {
                        window.location.reload();
                        return;
                    }
                    if (d.data.liked) {
                        button.classList.add('liked');
                        button.textContent = '❤';
                    } else {
                        button.classList.remove('liked');
                        button.textContent = 'LOVE?';
                    }
                } else {
                    alert('❌ ' + d.data.message);
                }
            });
        }

        // Who's Online auto-refresh (every 2 minutes)
        var MMGR_ONLINE_REFRESH_MS = 120000;

        function mmgrBuildOnlineCard(m) {
            var wrapper = document.createElement('div');
            wrapper.style.cssText = 'display:flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer;';
            wrapper.addEventListener('click', function() { viewCommunityProfile(m.id); });

            if (m.photo) {
                var img = document.createElement('img');
                img.src = m.photo;
                img.alt = mmgrUnescapeAlias(m.alias);
                img.style.cssText = 'width:54px;height:54px;border-radius:50%;object-fit:cover;border:3px solid #28a745;';
                wrapper.appendChild(img);
            } else {
                var avatar = document.createElement('div');
                avatar.style.cssText = 'width:54px;height:54px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:26px;border:3px solid #28a745;';
                avatar.textContent = '👤';
                wrapper.appendChild(avatar);
            }

            var label = document.createElement('span');
            label.style.cssText = 'font-size:12px;color:#333;max-width:64px;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
            label.textContent = mmgrUnescapeAlias(m.alias);
            wrapper.appendChild(label);

            return wrapper;
        }

        function mmgrRefreshOnline() {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=mmgr_who_is_online&nonce=<?php echo wp_create_nonce('mmgr_who_is_online'); ?>'
            })
            .then(r => r.json())
            .then(d => {
                if (!d.success) return;
                var list = document.getElementById('mmgr-online-list');
                var countEl = document.getElementById('mmgr-online-count');
                if (!list) return;
                countEl.textContent = '(' + d.data.count + ')';
                list.innerHTML = '';
                if (d.data.count === 0) {
                    var msg = document.createElement('p');
                    msg.style.cssText = 'color:#888;font-size:14px;';
                    msg.textContent = 'No members have checked in today yet.';
                    list.appendChild(msg);
                    return;
                }
                var grid = document.createElement('div');
                grid.style.cssText = 'display:flex;flex-wrap:wrap;gap:12px;';
                d.data.members.forEach(function(m) {
                    grid.appendChild(mmgrBuildOnlineCard(m));
                });
                list.appendChild(grid);
            });
        }
        setInterval(mmgrRefreshOnline, MMGR_ONLINE_REFRESH_MS);

        /**
         * Directory page friend action handler.
         */
        function dirFriendAction(memberId, btnId, actionType) {
            const btn = document.getElementById(btnId);
            if (!btn) return;
            const origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = '…';

            let ajaxAction, nonce, body;

            if (actionType === 'request') {
                ajaxAction = 'mmgr_friend_request';
                nonce = btn.dataset.nonceRequest;
                body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&nonce=' + encodeURIComponent(nonce);
            } else if (actionType === 'cancel' || actionType === 'unfriend') {
                ajaxAction = 'mmgr_unfriend';
                nonce = btn.dataset.nonceUnfriend;
                body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&nonce=' + encodeURIComponent(nonce);
            } else if (actionType === 'accept') {
                ajaxAction = 'mmgr_friend_respond';
                nonce = btn.dataset.nonceRespond;
                body = 'action=' + ajaxAction + '&profile_id=' + memberId + '&action_type=accept&nonce=' + encodeURIComponent(nonce);
            }

            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: body
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    const newStatus = data.data.status;
                    if (<?php echo $filters['friends'] ? 'true' : 'false'; ?> && newStatus !== 'accepted') {
                        window.location.reload();
                        return;
                    }
                    if (newStatus === 'pending_sent') {
                        btn.textContent = '⏳';
                        btn.title = 'Request sent – click to cancel';
                        btn.classList.remove('accepted', 'incoming');
                        btn.classList.add('pending');
                        btn.setAttribute('onclick', "dirFriendAction(" + memberId + ",'" + btnId + "','cancel')");
                    } else if (newStatus === 'accepted') {
                        btn.textContent = '👥';
                        btn.title = 'Friends – click to unfriend';
                        btn.classList.remove('pending', 'incoming');
                        btn.classList.add('accepted');
                        btn.setAttribute('onclick', "dirFriendAction(" + memberId + ",'" + btnId + "','unfriend')");
                    } else {
                        btn.textContent = '🤝';
                        btn.title = 'Add Friend';
                        btn.classList.remove('pending', 'accepted', 'incoming');
                        btn.setAttribute('onclick', "dirFriendAction(" + memberId + ",'" + btnId + "','request')");
                    }
                } else {
                    btn.textContent = origText;
                    alert('❌ ' + (data.data.message || data.data));
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = origText;
                alert('❌ Connection error');
            });
        }
    </script>
    <?php
    return ob_get_clean();
});

/**
 * Toggle Like via AJAX
 */
add_action('wp_ajax_nopriv_mmgr_toggle_like', function() { do_action('wp_ajax_mmgr_toggle_like'); });
add_action('wp_ajax_mmgr_toggle_like', function() {
    check_ajax_referer('mmgr_toggle_like', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $liked_member_id = intval($_POST['member_id']);
    
    if ($liked_member_id == $member['id']) {
        wp_send_json_error(array('message' => 'We know you love yourself already!'));
    }
    
    global $wpdb;
    $likes_table = $wpdb->prefix . 'membership_likes';
    
    // Check if already liked
    $is_liked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $likes_table WHERE member_id = %d AND liked_member_id = %d",
        $member['id'],
        $liked_member_id
    ));
    
    if ($is_liked) {
        // Unlike
        $wpdb->delete($likes_table, array(
            'member_id' => $member['id'],
            'liked_member_id' => $liked_member_id
        ));
        
        wp_send_json_success(array('liked' => false));
    } else {
        // Like
        $wpdb->insert($likes_table, array(
            'member_id' => $member['id'],
            'liked_member_id' => $liked_member_id,
            'liked_at' => current_time('mysql')
        ));
        
        wp_send_json_success(array('liked' => true));
    }
});

/**
 * AJAX: Who is Online Today
 */
add_action('wp_ajax_nopriv_mmgr_who_is_online', function() { do_action('wp_ajax_mmgr_who_is_online'); });
add_action('wp_ajax_mmgr_who_is_online', function() {
    check_ajax_referer('mmgr_who_is_online', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(['message' => 'Not logged in']);
        return;
    }

    global $wpdb;
    $today_start = date('Y-m-d 00:00:00');
    $today_end   = date('Y-m-d 23:59:59');

    $online = $wpdb->get_results($wpdb->prepare(
        "SELECT DISTINCT id, community_alias, community_photo_url
         FROM {$wpdb->prefix}memberships
         WHERE last_visited BETWEEN %s AND %s
           AND community_alias IS NOT NULL AND community_alias != ''
           AND banned = 0
         ORDER BY community_alias ASC",
        $today_start, $today_end
    ), ARRAY_A);

    $result = array_map(function($m) {
        return [
            'id'    => intval($m['id']),
            'alias' => esc_html(mmgr_unescape_alias($m['community_alias'])),
            'photo' => !empty($m['community_photo_url']) ? esc_url($m['community_photo_url']) : '',
        ];
    }, $online);

    wp_send_json_success(['members' => $result, 'count' => count($result)]);
});

/**
 * Community Profile Page - Shows member activity and stats
 */
add_shortcode('mmgr_member_community_profile', function() {
    nocache_headers();
    // Check if member is logged in
    $current_member = mmgr_get_current_member();
    
    if (!$current_member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($current_member)) return $notice;
    
    // Get profile member ID from URL
    $profile_member_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    
    if ($profile_member_id === 0) {
        return '<div class="mmgr-portal-container"><p style="color:#d00;">Invalid member profile.</p></div>';
    }
    
    global $wpdb;
    
    // Get member info (including bio)
    $profile_member = $wpdb->get_row($wpdb->prepare(
        "SELECT id, name, community_alias, community_photo_url, community_bio FROM {$wpdb->prefix}memberships WHERE id = %d AND active = 1",
        $profile_member_id
    ), ARRAY_A);
    
    if (!$profile_member) {
        return '<div class="mmgr-portal-container"><p style="color:#d00;">Member not found.</p></div>';
    }
    
    // Get activity stats (posts per forum)
    $posts_table = $wpdb->prefix . 'membership_forum_posts';
    $topics_table = $wpdb->prefix . 'membership_forum_topics';
    
    $activity = $wpdb->get_results($wpdb->prepare(
        "SELECT t.id as topic_id, t.topic_name, COUNT(p.id) as post_count 
         FROM $posts_table p 
         LEFT JOIN $topics_table t ON p.topic_id = t.id 
         WHERE p.member_id = %d 
         GROUP BY p.topic_id 
         ORDER BY post_count DESC",
        $profile_member_id
    ), ARRAY_A);
    
    $total_posts = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $posts_table WHERE member_id = %d",
        $profile_member_id
    ));

    // Check if current member has liked this profile
    $is_liked = false;
    $is_blocked = false;
    $private_note = '';
    $friendship_status = 'self';
    $mutual_friends = [];
    if ($profile_member_id !== (int) $current_member['id']) {
        $is_liked = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}membership_likes WHERE member_id = %d AND liked_member_id = %d",
            $current_member['id'],
            $profile_member_id
        ));

        $is_blocked = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}membership_blocks WHERE member_id = %d AND blocked_member_id = %d",
            $current_member['id'],
            $profile_member_id
        ));

        // Load existing private note
        $private_note = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT note FROM {$wpdb->prefix}membership_member_notes WHERE viewer_member_id = %d AND profile_member_id = %d",
            $current_member['id'],
            $profile_member_id
        ));

        // Friendship status
        $friendship_status = mmgr_get_friendship_status( (int) $current_member['id'], $profile_member_id );
        $mutual_friends    = mmgr_get_mutual_friends( (int) $current_member['id'], $profile_member_id );
    }

    // Get total likes this profile has received (all sources)
    $total_likes =
        (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}membership_likes WHERE liked_member_id = %d",
            $profile_member_id
        )) +
        (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}membership_bio_photo_likes bpl
             JOIN {$wpdb->prefix}membership_bio_photos bp ON bpl.photo_id = bp.id
             WHERE bp.member_id = %d",
            $profile_member_id
        )) +
        (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}membership_forum_post_likes fpl
             JOIN {$wpdb->prefix}membership_forum_posts fp ON fpl.post_id = fp.id
             WHERE fp.member_id = %d",
            $profile_member_id
        ));
    
    ob_start();

    // Load profile member's orientations for display
    $cp_orient_labels = array();
    $cp_orient_opts_tbl = $wpdb->prefix . 'membership_sexual_orientations';
    $cp_orient_sel_tbl  = $wpdb->prefix . 'membership_member_orientations';
    if (
        $wpdb->get_var("SHOW TABLES LIKE '$cp_orient_opts_tbl'") === $cp_orient_opts_tbl &&
        $wpdb->get_var("SHOW TABLES LIKE '$cp_orient_sel_tbl'") === $cp_orient_sel_tbl
    ) {
        $cp_orient_labels = $wpdb->get_col($wpdb->prepare(
            "SELECT o.label FROM `$cp_orient_opts_tbl` o
             JOIN `$cp_orient_sel_tbl` s ON s.orientation_id = o.id
             WHERE s.member_id = %d AND o.active = 1
             ORDER BY o.sort_order, o.id",
            $profile_member_id
        ));
    }
    ?>
    <div class="mmgr-portal-container">
        <!-- Navigation -->
        <?php echo mmgr_get_portal_navigation('directory', $current_member); ?>
        
        <!-- Profile Header -->
        <div class="mmgr-portal-card" style="text-align:center;margin-bottom:30px;">
            <?php if (!empty($profile_member['community_photo_url'])): ?>
                <img src="<?php echo esc_url($profile_member['community_photo_url']); ?>" 
                     style="width:150px;height:150px;border-radius:50%;object-fit:cover;border:4px solid #FF2197;margin-bottom:20px;">
            <?php else: ?>
                <div style="width:150px;height:150px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:80px;border:4px solid #ccc;margin:0 auto 20px;">
                    👤
                </div>
            <?php endif; ?>
            
            <h1 style="margin:0 0 10px 0;"><?php echo esc_html(mmgr_unescape_alias($profile_member['community_alias'])); ?></h1>

            <!-- Community Award Badges -->
            <?php $profile_awards = mmgr_render_member_award_badges($profile_member_id, true); if ($profile_awards): ?>
                <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:4px;margin-bottom:12px;">
                    <?php echo $profile_awards; ?>
                </div>
            <?php endif; ?>

            <!-- Like count display -->
            <p style="margin:0 0 15px 0;color:#888;font-size:15px;">❤️ <span id="profile-like-count"><?php echo $total_likes; ?></span> <?php echo $total_likes === 1 ? 'like' : 'likes'; ?></p>

            <?php if (!empty($profile_member['community_bio'])): ?>
                <!-- Member Bio -->
                <div style="background:#f9f9f9;padding:15px 20px;border-radius:8px;margin-bottom:20px;text-align:left;font-size:15px;color:#444;line-height:1.6;">
                    <?php echo nl2br(esc_html($profile_member['community_bio'])); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($cp_orient_labels)): ?>
                <!-- Orientation display -->
                <p style="margin:0 0 16px 0;font-size:15px;color:#555;">
                    <strong>Orientation:</strong> <?php echo esc_html(implode(', ', $cp_orient_labels)); ?>
                </p>
            <?php endif; ?>

            <?php
            // Custom BIO Fields display
            $bio_fields_tbl       = $wpdb->prefix . 'membership_bio_fields';
            $bio_field_values_tbl = $wpdb->prefix . 'membership_bio_field_values';
            if (
                $wpdb->get_var("SHOW TABLES LIKE '$bio_fields_tbl'") === $bio_fields_tbl &&
                $wpdb->get_var("SHOW TABLES LIKE '$bio_field_values_tbl'") === $bio_field_values_tbl
            ) {
                $custom_fields = $wpdb->get_results(
                    "SELECT * FROM $bio_fields_tbl WHERE active = 1 ORDER BY sort_order, id",
                    ARRAY_A
                );
                if (!empty($custom_fields)) {
                    $field_ids = array_map('intval', array_column($custom_fields, 'id'));
                    $placeholders = implode(',', array_fill(0, count($field_ids), '%d'));
                    $values_query = $wpdb->prepare(
                        "SELECT field_id, field_value FROM $bio_field_values_tbl WHERE member_id = %d AND field_id IN ($placeholders)",
                        array_merge(array($profile_member_id), $field_ids)
                    );
                    $value_rows = $wpdb->get_results($values_query, ARRAY_A);
                    $field_values = array();
                    foreach ($value_rows as $vr) {
                        $field_values[$vr['field_id']] = $vr['field_value'];
                    }
                    $has_custom = false;
                    foreach ($custom_fields as $cf) {
                        if (!empty($field_values[$cf['id']])) {
                            $has_custom = true;
                            break;
                        }
                    }
                    if ($has_custom):
                    ?>
                    <div style="text-align:left;margin-bottom:20px;">
                        <?php foreach ($custom_fields as $cf):
                            $cf_id  = intval($cf['id']);
                            $cf_val = $field_values[$cf_id] ?? '';
                            if (empty($cf_val)) continue;
                            ?>
                            <div style="margin-bottom:12px;padding:10px 15px;background:#f9f9f9;border-radius:6px;">
                                <strong style="display:block;margin-bottom:4px;color:#555;font-size:13px;"><?php echo esc_html($cf['field_name']); ?></strong>
                                <?php if ($cf['field_type'] === 'link'): ?>
                                    <a href="<?php echo esc_url($cf_val); ?>" target="_blank" rel="noopener noreferrer"
                                       style="color:#0073aa;word-break:break-all;"><?php echo esc_html($cf_val); ?></a>
                                <?php elseif ($cf['field_type'] === 'image'): ?>
                                    <img src="<?php echo esc_url($cf_val); ?>" style="max-width:100%;max-height:300px;border-radius:6px;border:1px solid #ddd;" alt="<?php echo esc_attr($cf['field_name']); ?>">
                                <?php elseif ($cf['field_type'] === 'html'): ?>
                                    <div style="font-size:15px;color:#444;line-height:1.6;"><?php echo wp_kses_post($cf_val); ?></div>
                                <?php elseif ($cf['field_type'] === 'textarea'): ?>
                                    <div style="font-size:15px;color:#444;line-height:1.6;"><?php echo nl2br(esc_html($cf_val)); ?></div>
                                <?php else: ?>
                                    <span style="font-size:15px;color:#444;"><?php echo esc_html($cf_val); ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php
                    endif;
                }
            }
            ?>

            <!-- Action Buttons -->
            <?php if ($profile_member_id != $current_member['id']): ?>
                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-bottom:20px;">
                    <button onclick="openPMModal(<?php echo $profile_member_id; ?>, '<?php echo esc_attr(mmgr_unescape_alias($profile_member['community_alias'])); ?>')" 
                            style="background:#FF2197;color:white;padding:12px 30px;border:none;border-radius:6px;cursor:pointer;font-weight:bold;font-size:16px;">
                        ✉️ Send Message
                    </button>

                    <button id="like-btn" onclick="toggleProfileLike(<?php echo $profile_member_id; ?>, this)"
                            style="background:<?php echo $is_liked ? '#FF2197' : 'white'; ?>;color:<?php echo $is_liked ? 'white' : '#FF2197'; ?>;border:2px solid #FF2197;padding:12px 30px;border-radius:6px;cursor:pointer;font-weight:bold;font-size:16px;">
                        ❤️ <?php echo $is_liked ? 'Unlike' : 'Like'; ?>
                    </button>

                    <!-- Friend Button -->
                    <?php
                    $friend_btn_id    = 'friend-btn-' . $profile_member_id;
                    $friend_nonce_req = wp_create_nonce('mmgr_friend_request');
                    $friend_nonce_res = wp_create_nonce('mmgr_friend_respond');
                    $friend_nonce_unf = wp_create_nonce('mmgr_unfriend');
                    switch ($friendship_status) {
                        case 'none':
                            $fb_label = '🤝 Add Friend';
                            $fb_bg    = '#0073aa'; $fb_color = 'white';
                            $fb_onclick = "friendAction({$profile_member_id},'{$friend_btn_id}','request')";
                            break;
                        case 'pending_sent':
                            $fb_label = '⏳ Request Sent';
                            $fb_bg    = '#aaa'; $fb_color = 'white';
                            $fb_onclick = "friendAction({$profile_member_id},'{$friend_btn_id}','cancel')";
                            break;
                        case 'pending_received':
                            $fb_label = '✅ Accept Friend';
                            $fb_bg    = '#00a32a'; $fb_color = 'white';
                            $fb_onclick = "friendAction({$profile_member_id},'{$friend_btn_id}','accept')";
                            break;
                        case 'accepted':
                            $fb_label = '👥 Friends';
                            $fb_bg    = '#28a745'; $fb_color = 'white';
                            $fb_onclick = "friendAction({$profile_member_id},'{$friend_btn_id}','unfriend')";
                            break;
                        default:
                            $fb_label = '';
                            $fb_onclick = '';
                            $fb_bg = ''; $fb_color = '';
                    }
                    if ($friendship_status !== 'self'):
                    ?>
                    <button id="<?php echo esc_attr($friend_btn_id); ?>"
                            onclick="<?php echo $fb_onclick; ?>"
                            data-status="<?php echo esc_attr($friendship_status); ?>"
                            data-nonce-request="<?php echo esc_attr($friend_nonce_req); ?>"
                            data-nonce-respond="<?php echo esc_attr($friend_nonce_res); ?>"
                            data-nonce-unfriend="<?php echo esc_attr($friend_nonce_unf); ?>"
                            style="background:<?php echo esc_attr($fb_bg); ?>;color:<?php echo esc_attr($fb_color); ?>;border:2px solid <?php echo esc_attr($fb_bg); ?>;padding:12px 30px;border-radius:6px;cursor:pointer;font-weight:bold;font-size:16px;">
                        <?php echo esc_html($fb_label); ?>
                    </button>
                    <?php endif; ?>
                    
                    <button onclick="toggleBlock(<?php echo $profile_member_id; ?>, this)" 
                            style="background:<?php echo $is_blocked ? '#d00' : '#999'; ?>;color:white;padding:12px 30px;border:none;border-radius:6px;cursor:pointer;font-weight:bold;font-size:16px;">
                        <?php echo $is_blocked ? '🚫 Unblock' : '⊘ Block'; ?>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Mutual Friends -->
            <?php if (!empty($mutual_friends) && $profile_member_id != $current_member['id']): ?>
                <div style="margin-bottom:16px;">
                    <p style="font-size:14px;color:#666;margin:0 0 8px 0;">
                        👥 <?php echo count($mutual_friends); ?> mutual friend<?php echo count($mutual_friends) !== 1 ? 's' : ''; ?>:
                        <?php $mf_links = array_map(function($mf) use ($current_member) {
                            $name = esc_html(mmgr_unescape_alias($mf['community_alias'] ?: $mf['name']));
                            $url  = esc_url(home_url('/member-community-profile/?id=' . intval($mf['id']) . '&usercod=' . rawurlencode($current_member['member_code'])));
                            return '<a href="' . $url . '" style="color:#0073aa;text-decoration:none;">' . $name . '</a>';
                        }, $mutual_friends); echo implode(', ', $mf_links); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Activity Stats -->
        <div class="mmgr-portal-card">
            <h2>📊 Community Activity</h2>
            
            <div style="background:#f9f9f9;padding:20px;border-radius:8px;margin-bottom:20px;">
                <h3 style="margin:0 0 20px 0;">Total Forum Posts: <strong><?php echo $total_posts; ?></strong></h3>
                
                <?php if (!empty($activity)): ?>
                    <div style="display:flex;flex-direction:column;gap:15px;">
                        <?php foreach ($activity as $act): ?>
                            <?php $topic_url = esc_url(home_url('/member-community/') . '?topic=' . intval($act['topic_id']) . '&usercod=' . rawurlencode($current_member['member_code'])); ?>
                            <a href="<?php echo $topic_url; ?>" style="text-decoration:none;display:block;">
                            <div style="background:white;padding:15px;border-radius:6px;border-left:4px solid #FF2197;">
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <strong style="color:#0073aa;"><?php echo esc_html($act['topic_name']); ?></strong>
                                    <span style="background:#FF2197;color:white;padding:5px 15px;border-radius:20px;font-weight:bold;">
                                        <?php echo intval($act['post_count']); ?> posts
                                    </span>
                                </div>
                            </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#666;">No forum activity yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($profile_member_id != $current_member['id']): ?>
        <!-- Private Notes (only visible to the viewer) -->
        <div class="mmgr-portal-card" style="margin-top:20px;">
            <h2>🔒 My Private Notes</h2>
            <p style="color:#888;font-size:14px;margin-top:0;">Only you can see these notes.</p>
            <textarea id="private-note-text" rows="4" style="width:100%;padding:12px;border:2px solid #ddd;border-radius:6px;font-size:15px;resize:vertical;"
                      placeholder="Add a private note about this member..."><?php echo esc_textarea($private_note); ?></textarea>
            <button onclick="savePrivateNote(<?php echo $profile_member_id; ?>)"
                    style="margin-top:10px;background:#0073aa;color:white;padding:10px 24px;border:none;border-radius:6px;cursor:pointer;font-weight:bold;font-size:15px;">
                💾 Save Note
            </button>
            <span id="note-save-status" style="margin-left:12px;color:#00a32a;font-size:14px;display:none;"></span>
        </div>
        <?php endif; ?>

        <!-- Bio Photos Gallery -->
        <?php
        $bio_photos_tbl2  = $wpdb->prefix . 'membership_bio_photos';
        $profile_bio_photos = $wpdb->get_results($wpdb->prepare(
            "SELECT id, photo_url FROM $bio_photos_tbl2 WHERE member_id = %d ORDER BY sort_order ASC, id ASC",
            $profile_member_id
        ), ARRAY_A);
        if (!empty($profile_bio_photos)):
            // Collect photo IDs for bulk like-count query
            $bio_photo_ids = array_map('intval', array_column($profile_bio_photos, 'id'));
            $bio_photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
            $id_placeholders = implode(',', array_fill(0, count($bio_photo_ids), '%d'));

            // Get like counts per photo
            $photo_like_counts_raw = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT photo_id, COUNT(*) AS like_count FROM $bio_photo_likes_tbl WHERE photo_id IN ($id_placeholders) GROUP BY photo_id",
                    ...$bio_photo_ids
                ), ARRAY_A
            );
            $photo_like_counts = array();
            foreach ($photo_like_counts_raw as $row) {
                $photo_like_counts[$row['photo_id']] = (int) $row['like_count'];
            }

            // Get which photos the current member has liked
            $my_photo_likes = array();
            if ($current_member) {
                $liked_rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT photo_id FROM $bio_photo_likes_tbl WHERE member_id = %d AND photo_id IN ($id_placeholders)",
                        array_merge(array($current_member['id']), $bio_photo_ids)
                    ), ARRAY_A
                );
                foreach ($liked_rows as $row) {
                    $my_photo_likes[$row['photo_id']] = true;
                }
            }
        ?>
        <div class="mmgr-portal-card" style="margin-top:20px;">
            <h2>📸 Photos</h2>
            <div style="display:flex;flex-wrap:wrap;gap:16px;margin-top:10px;">
                <?php foreach ($profile_bio_photos as $bp):
                    $pid        = (int) $bp['id'];
                    $plikes     = isset($photo_like_counts[$pid]) ? $photo_like_counts[$pid] : 0;
                    $p_is_liked = !empty($my_photo_likes[$pid]);
                ?>
                <div style="display:flex;flex-direction:column;align-items:center;gap:6px;">
                    <img src="<?php echo esc_url($bp['photo_url']); ?>"
                         onclick="openPhotoLightbox('<?php echo esc_js($bp['photo_url']); ?>')"
                         style="width:120px;height:120px;object-fit:cover;border-radius:8px;border:2px solid #e0e0e0;cursor:pointer;transition:transform 0.2s;"
                         onmouseover="this.style.transform='scale(1.05)'" onmouseout="this.style.transform='scale(1)'"
                         alt="Bio photo">
                    <div style="display:flex;align-items:center;gap:5px;">
                        <?php if ($profile_member_id != $current_member['id']): ?>
                        <button onclick="togglePhotoLike(<?php echo $pid; ?>, this)"
                                data-liked="<?php echo $p_is_liked ? '1' : '0'; ?>"
                                style="background:<?php echo $p_is_liked ? '#FF2197' : 'white'; ?>;color:<?php echo $p_is_liked ? 'white' : '#FF2197'; ?>;border:1.5px solid #FF2197;padding:3px 10px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:bold;">
                            ❤️ <?php echo $p_is_liked ? 'Unlike' : 'Like'; ?>
                        </button>
                        <?php endif; ?>
                        <span id="photo-like-count-<?php echo $pid; ?>" style="font-size:13px;color:#888;"><?php echo $plikes; ?> ❤️</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Chemistry Profile Display -->
        <?php
        $cp_traits_tbl    = $wpdb->prefix . 'membership_chemistry_traits';
        $cp_questions_tbl = $wpdb->prefix . 'membership_chemistry_questions';
        $cp_answers_tbl   = $wpdb->prefix . 'membership_chemistry_answers';
        if ($wpdb->get_var("SHOW TABLES LIKE '$cp_traits_tbl'") === $cp_traits_tbl):
            // Determine visibility
            $cp_privacy = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT chemistry_privacy FROM `{$wpdb->prefix}memberships` WHERE id = %d",
                $profile_member_id
            ));
            if ($cp_privacy === '') $cp_privacy = 'everyone';
            $is_own_profile = ($profile_member_id === (int) $current_member['id']);
            $show_chem = $is_own_profile || $cp_privacy === 'everyone';

            if ($show_chem):
                $cp_scores = $wpdb->get_results($wpdb->prepare(
                    "SELECT t.trait_name,
                            ROUND(AVG(a.answer_value)) AS score,
                            COUNT(a.id) AS answered_count
                     FROM `$cp_traits_tbl` t
                     JOIN `$cp_questions_tbl` q ON q.trait_id = t.id AND q.active = 1
                     LEFT JOIN `$cp_answers_tbl` a ON a.question_id = q.id AND a.member_id = %d
                     WHERE t.active = 1
                     GROUP BY t.id, t.trait_name
                     HAVING answered_count > 0
                     ORDER BY score DESC",
                    $profile_member_id
                ), ARRAY_A);

                if (!empty($cp_scores)):
        ?>
        <div class="mmgr-portal-card" style="margin-top:20px;">
            <h2>🧪 Chemistry Profile</h2>
            <?php if ($is_own_profile && $cp_privacy === 'nobody'): ?>
                <p style="font-size:13px;color:#888;margin-top:0;">
                    🔒 Your chemistry results are currently private. Change your privacy setting on the <a href="<?php echo esc_url(home_url('/member-profile/?usercod=' . rawurlencode($current_member['member_code']))); ?>#chemistry-profile-card">Profile page</a>.
                </p>
            <?php endif; ?>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:15px;">
                <?php foreach ($cp_scores as $ts):
                    $score = (int) $ts['score'];
                    if ($score >= 70)     { $bar_color = '#00a32a'; }
                    elseif ($score >= 40) { $bar_color = '#dba617'; }
                    else                  { $bar_color = '#d63638'; }
                ?>
                <div style="display:flex;align-items:center;gap:12px;">
                    <span style="min-width:42px;text-align:right;font-weight:bold;color:<?php echo $bar_color; ?>;font-size:14px;"><?php echo $score; ?>%</span>
                    <div style="flex:1;background:#f0f0f0;border-radius:4px;height:10px;overflow:hidden;">
                        <div style="width:<?php echo $score; ?>%;background:<?php echo $bar_color; ?>;height:100%;border-radius:4px;"></div>
                    </div>
                    <span style="min-width:130px;font-size:14px;color:#333;"><?php echo esc_html($ts['trait_name']); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
                endif; // !empty($cp_scores)
            endif; // $show_chem
        endif; // table exists
        ?>

        <!-- Chemistry Compatibility & Matches -->
        <?php
        $cc_traits_tbl    = $wpdb->prefix . 'membership_chemistry_traits';
        $cc_questions_tbl = $wpdb->prefix . 'membership_chemistry_questions';
        $cc_answers_tbl   = $wpdb->prefix . 'membership_chemistry_answers';
        $cc_dismiss_tbl   = $wpdb->prefix . 'membership_dismissed_matches';
        $cc_orient_opts   = $wpdb->prefix . 'membership_sexual_orientations';
        $cc_orient_sel    = $wpdb->prefix . 'membership_member_orientations';
        if ($wpdb->get_var("SHOW TABLES LIKE '$cc_traits_tbl'") === $cc_traits_tbl):
            // Fetch all active traits (ordered)
            $cc_traits = $wpdb->get_results(
                "SELECT id, trait_name FROM `$cc_traits_tbl` WHERE active = 1 ORDER BY sort_order ASC, id ASC",
                ARRAY_A
            );
            if (!empty($cc_traits)):
                $cc_trait_ids = array_map('intval', array_column($cc_traits, 'id'));
                $cc_ph = implode(',', array_fill(0, count($cc_trait_ids), '%d'));

                // Compute average score per trait for a given member ID (returns assoc array trait_id => score)
                $cc_get_scores = function($mid) use ($wpdb, $cc_traits_tbl, $cc_questions_tbl, $cc_answers_tbl, $cc_trait_ids, $cc_ph) {
                    $rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT t.id AS trait_id,
                                    ROUND(AVG(a.answer_value)) AS score,
                                    COUNT(a.id) AS answered
                             FROM `$cc_traits_tbl` t
                             JOIN `$cc_questions_tbl` q ON q.trait_id = t.id AND q.active = 1
                             LEFT JOIN `$cc_answers_tbl` a ON a.question_id = q.id AND a.member_id = %d
                             WHERE t.active = 1
                             GROUP BY t.id
                             HAVING answered > 0",
                            $mid
                        ),
                        ARRAY_A
                    );
                    $out = array();
                    foreach ($rows as $r) {
                        $out[(int)$r['trait_id']] = (int)$r['score'];
                    }
                    return $out;
                };

                // Current member's scores
                $my_scores = $cc_get_scores((int) $current_member['id']);

                // ── Head-to-head comparison (viewing another member) ──────────────
                if (!$is_own_profile && !empty($my_scores)):
                    $their_scores = $cc_get_scores($profile_member_id);
                    if (!empty($their_scores)):
                        $compared_traits = array();
                        $total_compat = 0;
                        $compared_count = 0;
                        foreach ($cc_traits as $trait) {
                            $tid = (int) $trait['id'];
                            if (!isset($my_scores[$tid]) || !isset($their_scores[$tid])) continue;
                            $my_s    = $my_scores[$tid];
                            $their_s = $their_scores[$tid];
                            $compat  = 100 - abs($my_s - $their_s);
                            $compared_traits[] = array(
                                'name'    => $trait['trait_name'],
                                'my'      => $my_s,
                                'their'   => $their_s,
                                'compat'  => $compat,
                            );
                            $total_compat += $compat;
                            $compared_count++;
                        }
                        if (!empty($compared_traits)):
                            $overall_compat = (int) round($total_compat / $compared_count);
                            if ($overall_compat >= 75)      { $oc_color = '#00a32a'; $oc_label = 'Great Match'; }
                            elseif ($overall_compat >= 50)  { $oc_color = '#dba617'; $oc_label = 'Good Match'; }
                            else                            { $oc_color = '#d63638'; $oc_label = 'Low Match'; }
        ?>
        <div class="mmgr-portal-card" style="margin-top:20px;">
            <h2>⚗️ Chemistry Compatibility</h2>
            <p style="color:#666;font-size:14px;margin-top:0;">
                Comparing your chemistry profile with <?php echo esc_html(mmgr_unescape_alias($profile_member['community_alias'])); ?>.
            </p>
            <!-- Overall score -->
            <div style="text-align:center;margin-bottom:24px;">
                <div style="display:inline-block;width:90px;height:90px;border-radius:50%;border:5px solid <?php echo $oc_color; ?>;line-height:80px;font-size:26px;font-weight:bold;color:<?php echo $oc_color; ?>;">
                    <?php echo $overall_compat; ?>%
                </div>
                <p style="margin:8px 0 0 0;font-weight:bold;color:<?php echo $oc_color; ?>;font-size:16px;"><?php echo $oc_label; ?></p>
            </div>

            <?php
            // Orientation compatibility note
            if ($wpdb->get_var("SHOW TABLES LIKE '$cc_orient_opts'") === $cc_orient_opts) {
                $my_orient    = $wpdb->get_col($wpdb->prepare("SELECT orientation_id FROM `$cc_orient_sel` WHERE member_id = %d", (int)$current_member['id']));
                $their_orient = $wpdb->get_col($wpdb->prepare("SELECT orientation_id FROM `$cc_orient_sel` WHERE member_id = %d", $profile_member_id));
                $shared_orient = array_intersect($my_orient, $their_orient);
                if (!empty($shared_orient)) {
                    $shared_orient_ids = array_map('intval', array_values($shared_orient));
                    $shared_labels = $wpdb->get_col($wpdb->prepare(
                        "SELECT label FROM `$cc_orient_opts` WHERE id IN (" . implode(',', array_fill(0, count($shared_orient_ids), '%d')) . ") ORDER BY sort_order",
                        ...$shared_orient_ids
                    ));
                    echo '<p style="text-align:center;font-size:14px;color:#555;margin-bottom:16px;">🏳️‍🌈 Shared orientation: <strong>' . esc_html(implode(', ', $shared_labels)) . '</strong></p>';
                }
            }
            ?>

            <!-- Trait breakdown -->
            <div style="display:flex;flex-direction:column;gap:14px;">
                <?php foreach ($compared_traits as $ct):
                    if ($ct['compat'] >= 75)     { $ct_color = '#00a32a'; }
                    elseif ($ct['compat'] >= 50) { $ct_color = '#dba617'; }
                    else                         { $ct_color = '#d63638'; }
                ?>
                <div style="background:#f9f9f9;padding:12px 14px;border-radius:8px;border-left:3px solid <?php echo $ct_color; ?>;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <strong style="font-size:14px;color:#333;"><?php echo esc_html($ct['name']); ?></strong>
                        <span style="font-weight:bold;font-size:14px;color:<?php echo $ct_color; ?>;"><?php echo $ct['compat']; ?>%</span>
                    </div>
                    <div style="display:flex;gap:10px;align-items:center;font-size:12px;color:#666;">
                        <span>You: <strong><?php echo $ct['my']; ?>%</strong></span>
                        <div style="flex:1;background:#e0e0e0;border-radius:4px;height:6px;overflow:hidden;">
                            <div style="width:<?php echo $ct['compat']; ?>%;background:<?php echo $ct_color; ?>;height:100%;border-radius:4px;"></div>
                        </div>
                        <span>Them: <strong><?php echo $ct['their']; ?>%</strong></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
                        endif; // !empty($compared_traits)
                    endif; // !empty($their_scores)
                endif; // !$is_own_profile

                // ── My Chemistry Matches ──────────────────────────────────────────
                if ($wpdb->get_var("SHOW TABLES LIKE '$cc_dismiss_tbl'") === $cc_dismiss_tbl):
                    $match_scores = mmgr_get_chemistry_matches((int) $current_member['id']);

                    if (!empty($match_scores)):
                        // Fetch member info for matched IDs
                        $match_ids = array_keys($match_scores);
                        $m_ph      = implode(',', array_fill(0, count($match_ids), '%d'));
                        $match_members = $wpdb->get_results(
                            $wpdb->prepare(
                                "SELECT id, community_alias, community_photo_url, level
                                 FROM `{$wpdb->prefix}memberships`
                                 WHERE id IN ($m_ph)",
                                ...$match_ids
                            ),
                            ARRAY_A
                        );
                        $match_by_id = array();
                        foreach ($match_members as $mm) {
                            $match_by_id[(int)$mm['id']] = $mm;
                        }

                        // Orientation labels for matched members (batch)
                        $match_orientations = array();
                        if ($wpdb->get_var("SHOW TABLES LIKE '$cc_orient_opts'") === $cc_orient_opts) {
                            foreach ($match_ids as $mid) {
                                $labels = $wpdb->get_col($wpdb->prepare(
                                    "SELECT o.label FROM `$cc_orient_opts` o
                                     JOIN `$cc_orient_sel` s ON s.orientation_id = o.id
                                     WHERE s.member_id = %d AND o.active = 1
                                     ORDER BY o.sort_order",
                                    $mid
                                ));
                                $match_orientations[$mid] = $labels;
                            }
                        }
        ?>
        <div class="mmgr-portal-card" style="margin-top:20px;" id="chemistry-matches-card">
            <h2>💞 My Chemistry Matches</h2>
            <p style="color:#666;font-size:14px;margin-top:0;">
                Members most compatible with you based on chemistry profile and orientation.
                Click ✕ next to a match to remove them from this list.
            </p>
            <div id="chemistry-matches-list" style="display:flex;flex-direction:column;gap:12px;margin-top:16px;">
                <?php foreach ($match_scores as $match_id => $score):
                    if (!isset($match_by_id[$match_id])) continue;
                    $mm     = $match_by_id[$match_id];
                    $m_alias = esc_html(mmgr_unescape_alias($mm['community_alias'] ?: 'Member'));
                    $m_photo = $mm['community_photo_url'];
                    $m_level = esc_html($mm['level']);
                    $m_url   = esc_url(home_url('/member-community-profile/?id=' . $match_id . '&usercod=' . rawurlencode($current_member['member_code'])));
                    $m_orients = $match_orientations[$match_id] ?? array();
                    if ($score >= 75)     { $sc_color = '#00a32a'; }
                    elseif ($score >= 50) { $sc_color = '#dba617'; }
                    else                  { $sc_color = '#d63638'; }
                ?>
                <div id="match-row-<?php echo $match_id; ?>" style="display:flex;align-items:center;gap:14px;padding:12px 14px;background:#f9f9f9;border-radius:10px;border-left:4px solid <?php echo $sc_color; ?>;">
                    <?php if (!empty($m_photo)): ?>
                        <img src="<?php echo esc_url($m_photo); ?>" style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:2px solid #ddd;flex-shrink:0;">
                    <?php else: ?>
                        <div style="width:52px;height:52px;border-radius:50%;background:#e8e8e8;display:flex;align-items:center;justify-content:center;font-size:26px;flex-shrink:0;">👤</div>
                    <?php endif; ?>
                    <div style="flex:1;min-width:0;">
                        <a href="<?php echo $m_url; ?>" style="font-weight:bold;color:#0073aa;text-decoration:none;font-size:15px;"><?php echo $m_alias; ?></a>
                        <div style="font-size:12px;color:#888;margin-top:2px;"><?php echo $m_level; ?></div>
                        <?php if (!empty($m_orients)): ?>
                        <div style="font-size:12px;color:#666;margin-top:2px;"><?php echo esc_html(implode(', ', $m_orients)); ?></div>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:center;flex-shrink:0;">
                        <div style="font-size:20px;font-weight:bold;color:<?php echo $sc_color; ?>;"><?php echo $score; ?>%</div>
                        <div style="font-size:11px;color:#999;">match</div>
                    </div>
                    <button onclick="dismissChemMatch(<?php echo $match_id; ?>)"
                            title="Remove this match"
                            aria-label="Remove this match"
                            style="background:none;border:none;cursor:pointer;color:#bbb;font-size:20px;padding:4px 6px;border-radius:50%;flex-shrink:0;"
                            onmouseover="this.style.color='#d63638';this.style.background='#fff0f0';"
                            onmouseout="this.style.color='#bbb';this.style.background='none';">✕</button>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <script>
        function dismissChemMatch(memberId) {
            var row = document.getElementById('match-row-' + memberId);
            if (row) { row.style.opacity = '0.4'; row.style.pointerEvents = 'none'; }
            var params = new URLSearchParams();
            params.append('action',             'mmgr_dismiss_chemistry_match');
            params.append('nonce',              '<?php echo esc_js(wp_create_nonce('mmgr_dismiss_match')); ?>');
            params.append('dismissed_member_id', memberId);
            fetch('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success && row) {
                    row.style.transition = 'all 0.3s';
                    row.style.opacity = '0';
                    row.style.maxHeight = '0';
                    row.style.overflow = 'hidden';
                    row.style.padding = '0';
                    setTimeout(function() { if (row.parentNode) row.parentNode.removeChild(row); }, 320);
                } else if (row) {
                    row.style.opacity = '1';
                    row.style.pointerEvents = 'auto';
                }
            })
            .catch(function() {
                if (row) { row.style.opacity = '1'; row.style.pointerEvents = 'auto'; }
            });
        }
        </script>
        <?php
                    endif; // !empty($match_scores)
                endif; // dismiss table exists
            endif; // !empty($cc_traits)
        endif; // cc_traits_tbl exists
        ?>

    </div>
    
    <script>
        function openPMModal(memberId, memberName) {
            const message = prompt('Send message to ' + memberName + ':', '');
            if (message !== null && message.trim() !== '') {
                sendPrivateMessage(memberId, message);
            }
        }
        
        function sendPrivateMessage(memberId, message) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mmgr_send_pm&recipient_id=' + memberId + '&message=' + encodeURIComponent(message) + '&nonce=' + '<?php echo wp_create_nonce('mmgr_send_pm'); ?>'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Message sent!');
                } else {
                    alert('❌ ' + data.data);
                }
            })
            .catch(error => {
                alert('❌ Error sending message: ' + error);
            });
        }

        function toggleProfileLike(memberId, button) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mmgr_toggle_like&member_id=' + memberId + '&nonce=<?php echo wp_create_nonce('mmgr_toggle_like'); ?>'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const liked = data.data.liked;
                    button.textContent = liked ? '❤️ Unlike' : '❤️ Like';
                    button.style.background = liked ? '#FF2197' : 'white';
                    button.style.color = liked ? 'white' : '#FF2197';
                    // Update like count
                    const countEl = document.getElementById('profile-like-count');
                    if (countEl) {
                        countEl.textContent = parseInt(countEl.textContent) + (liked ? 1 : -1);
                    }
                } else {
                    alert('❌ ' + data.data);
                }
            })
            .catch(error => {
                alert('❌ Error: ' + error);
            });
        }
        
        function toggleBlock(memberId, button) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mmgr_toggle_block&member_id=' + memberId + '&nonce=' + '<?php echo wp_create_nonce('mmgr_toggle_block'); ?>'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    button.textContent = data.data.blocked ? '🚫 Unblock' : '⊘ Block';
                    button.style.background = data.data.blocked ? '#d00' : '#999';
                    alert(data.data.message);
                } else {
                    alert('❌ ' + data.data);
                }
            })
            .catch(error => {
                alert('❌ Error: ' + error);
            });
        }

        function savePrivateNote(profileMemberId) {
            const note = document.getElementById('private-note-text').value;
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mmgr_save_member_note&profile_member_id=' + profileMemberId + '&note=' + encodeURIComponent(note) + '&nonce=<?php echo wp_create_nonce('mmgr_save_member_note'); ?>'
            })
            .then(response => response.json())
            .then(data => {
                const status = document.getElementById('note-save-status');
                if (data.success) {
                    status.textContent = '✅ Saved!';
                    status.style.color = '#00a32a';
                } else {
                    status.textContent = '❌ ' + data.data;
                    status.style.color = '#d00';
                }
                status.style.display = 'inline';
                setTimeout(() => { status.style.display = 'none'; }, 3000);
            })
            .catch(error => {
                alert('❌ Error saving note: ' + error);
            });
        }

        function openPhotoLightbox(url) {
            let lb = document.getElementById('mmgr-profile-lightbox');
            if (!lb) {
                lb = document.createElement('div');
                lb.id = 'mmgr-profile-lightbox';
                lb.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.85);display:flex;align-items:center;justify-content:center;z-index:99999;cursor:zoom-out;';
                lb.onclick = function(e) { if (e.target === lb) lb.style.display = 'none'; };
                lb.innerHTML = '<img id="mmgr-profile-lb-img" src="" style="max-width:90vw;max-height:90vh;border-radius:8px;border:3px solid white;" alt="Photo">'
                    + '<button onclick="document.getElementById(\'mmgr-profile-lightbox\').style.display=\'none\'" style="position:absolute;top:16px;right:20px;background:rgba(0,0,0,0.6);color:white;border:none;border-radius:50%;width:36px;height:36px;font-size:20px;cursor:pointer;line-height:1;">✕</button>';
                document.body.appendChild(lb);
            }
            document.getElementById('mmgr-profile-lb-img').src = url;
            lb.style.display = 'flex';
        }

        function togglePhotoLike(photoId, button) {
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mmgr_toggle_photo_like&photo_id=' + photoId + '&nonce=<?php echo wp_create_nonce('mmgr_toggle_photo_like'); ?>'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const liked = data.data.liked;
                    button.textContent = liked ? '❤️ Unlike' : '❤️ Like';
                    button.style.background = liked ? '#FF2197' : 'white';
                    button.style.color = liked ? 'white' : '#FF2197';
                    button.dataset.liked = liked ? '1' : '0';
                    const countEl = document.getElementById('photo-like-count-' + photoId);
                    if (countEl) {
                        countEl.textContent = data.data.like_count + ' ❤️';
                    }
                } else {
                    alert('❌ ' + data.data);
                }
            })
            .catch(error => {
                alert('❌ Error: ' + error);
            });
        }

        /**
         * Friend action handler for community profile page.
         * actionType: 'request' | 'cancel' | 'accept' | 'decline' | 'unfriend'
         */
        function friendAction(profileId, btnId, actionType) {
            const btn = document.getElementById(btnId);
            if (!btn) return;
            const origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = '…';

            let ajaxAction, nonce, body;

            if (actionType === 'request') {
                ajaxAction = 'mmgr_friend_request';
                nonce = btn.dataset.nonceRequest;
                body = 'action=' + ajaxAction + '&profile_id=' + profileId + '&nonce=' + encodeURIComponent(nonce);
            } else if (actionType === 'cancel' || actionType === 'unfriend') {
                ajaxAction = 'mmgr_unfriend';
                nonce = btn.dataset.nonceUnfriend;
                body = 'action=' + ajaxAction + '&profile_id=' + profileId + '&nonce=' + encodeURIComponent(nonce);
            } else if (actionType === 'accept' || actionType === 'decline') {
                ajaxAction = 'mmgr_friend_respond';
                nonce = btn.dataset.nonceRespond;
                body = 'action=' + ajaxAction + '&profile_id=' + profileId + '&action_type=' + actionType + '&nonce=' + encodeURIComponent(nonce);
            }

            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: body
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    const newStatus = data.data.status;
                    btn.dataset.status = newStatus;
                    if (newStatus === 'pending_sent') {
                        btn.textContent = '⏳ Request Sent';
                        btn.style.background = '#aaa';
                        btn.style.borderColor = '#aaa';
                        btn.setAttribute('onclick', "friendAction(" + profileId + ",'" + btnId + "','cancel')");
                    } else if (newStatus === 'accepted') {
                        btn.textContent = '👥 Friends';
                        btn.style.background = '#28a745';
                        btn.style.borderColor = '#28a745';
                        btn.setAttribute('onclick', "friendAction(" + profileId + ",'" + btnId + "','unfriend')");
                    } else {
                        btn.textContent = '🤝 Add Friend';
                        btn.style.background = '#0073aa';
                        btn.style.borderColor = '#0073aa';
                        btn.setAttribute('onclick', "friendAction(" + profileId + ",'" + btnId + "','request')");
                    }
                } else {
                    btn.textContent = origText;
                    alert('❌ ' + (data.data.message || data.data));
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = origText;
                alert('❌ Connection error');
            });
        }
    </script>
    <?php
    return ob_get_clean();
});

/**
 * AJAX: Save private member note
 */
add_action('wp_ajax_nopriv_mmgr_save_member_note', function() { do_action('wp_ajax_mmgr_save_member_note'); });
add_action('wp_ajax_mmgr_save_member_note', function() {
    check_ajax_referer('mmgr_save_member_note', 'nonce');

    $current_member = mmgr_get_current_member();
    if (!$current_member) {
        wp_send_json_error('Not logged in');
    }

    $profile_member_id = intval($_POST['profile_member_id']);
    if ($profile_member_id <= 0 || $profile_member_id === $current_member['id']) {
        wp_send_json_error('Invalid member');
    }

    global $wpdb;

    // Verify the profile member exists and is active
    $profile_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}memberships WHERE id = %d AND active = 1",
        $profile_member_id
    ));
    if (!$profile_exists) {
        wp_send_json_error('Member not found');
    }

    $note = sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));

    $notes_table = $wpdb->prefix . 'membership_member_notes';

    // Check if note exists
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $notes_table WHERE viewer_member_id = %d AND profile_member_id = %d",
        $current_member['id'],
        $profile_member_id
    ));

    if ($existing) {
        if ($note === '') {
            $wpdb->delete($notes_table, array(
                'viewer_member_id' => $current_member['id'],
                'profile_member_id' => $profile_member_id
            ));
        } else {
            $wpdb->update(
                $notes_table,
                array('note' => $note, 'updated_at' => current_time('mysql')),
                array('viewer_member_id' => $current_member['id'], 'profile_member_id' => $profile_member_id)
            );
        }
    } elseif ($note !== '') {
        $wpdb->insert($notes_table, array(
            'viewer_member_id' => $current_member['id'],
            'profile_member_id' => $profile_member_id,
            'note' => $note,
            'updated_at' => current_time('mysql')
        ));
    }

    wp_send_json_success();
});

/**
 * AJAX: Toggle bio photo like
 */
add_action('wp_ajax_nopriv_mmgr_toggle_photo_like', function() { do_action('wp_ajax_mmgr_toggle_photo_like'); });
add_action('wp_ajax_mmgr_toggle_photo_like', function() {
    check_ajax_referer('mmgr_toggle_photo_like', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error('Not logged in');
    }

    $photo_id = intval($_POST['photo_id']);
    if ($photo_id <= 0) {
        wp_send_json_error('Invalid photo');
    }

    global $wpdb;
    $bio_photo_likes_tbl = $wpdb->prefix . 'membership_bio_photo_likes';
    $bio_photos_tbl      = $wpdb->prefix . 'membership_bio_photos';

    // Verify photo exists and does not belong to the current member (can't like own photos)
    $photo = $wpdb->get_row($wpdb->prepare(
        "SELECT id, member_id FROM $bio_photos_tbl WHERE id = %d",
        $photo_id
    ), ARRAY_A);
    if (!$photo) {
        wp_send_json_error('Photo not found');
    }
    if ((int) $photo['member_id'] === (int) $member['id']) {
        wp_send_json_error('Cannot like your own photo');
    }

    // Toggle like
    $is_liked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $bio_photo_likes_tbl WHERE member_id = %d AND photo_id = %d",
        $member['id'],
        $photo_id
    ));

    if ($is_liked) {
        $wpdb->delete($bio_photo_likes_tbl, array(
            'member_id' => $member['id'],
            'photo_id'  => $photo_id,
        ));
    } else {
        $wpdb->insert($bio_photo_likes_tbl, array(
            'member_id' => $member['id'],
            'photo_id'  => $photo_id,
            'liked_at'  => current_time('mysql'),
        ));
    }

    $like_count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $bio_photo_likes_tbl WHERE photo_id = %d",
        $photo_id
    ));

    wp_send_json_success(array(
        'liked'      => !$is_liked,
        'like_count' => $like_count,
    ));
});

add_action('wp_ajax_nopriv_mmgr_get_member_alias', function() { do_action('wp_ajax_mmgr_get_member_alias'); });
add_action('wp_ajax_mmgr_get_member_alias', function() {
    check_ajax_referer('mmgr_get_member_alias', 'nonce');
    
    $member_id = intval($_POST['member_id']);
    global $wpdb;
    
    $alias = $wpdb->get_var($wpdb->prepare(
        "SELECT community_alias FROM {$wpdb->prefix}memberships WHERE id = %d",
        $member_id
    ));
    
    wp_send_json_success(array('alias' => mmgr_unescape_alias($alias ?: 'Member')));
});


/**
 * Toggle Post Like via AJAX
 */
add_action('wp_ajax_nopriv_mmgr_toggle_post_like', function() { do_action('wp_ajax_mmgr_toggle_post_like'); });
add_action('wp_ajax_mmgr_toggle_post_like', function() {
    check_ajax_referer('mmgr_toggle_post_like', 'nonce');
    
    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }
    
    $post_id = intval($_POST['post_id']);
    
    global $wpdb;
    $post_likes_tbl = $wpdb->prefix . 'membership_forum_post_likes';
    
    // Check if already liked
    $is_liked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $post_likes_tbl WHERE member_id = %d AND post_id = %d",
        $member['id'],
        $post_id
    ));
    
    if ($is_liked) {
        // Unlike
        $wpdb->delete($post_likes_tbl, array(
            'member_id' => $member['id'],
            'post_id' => $post_id
        ));
    } else {
        // Like
        $wpdb->insert($post_likes_tbl, array(
            'member_id' => $member['id'],
            'post_id' => $post_id,
            'liked_at' => current_time('mysql')
        ));
    }
    
    // Get updated like count
    $like_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $post_likes_tbl WHERE post_id = %d",
        $post_id
    ));
    
    wp_send_json_success(array(
        'liked' => !$is_liked,
        'like_count' => $like_count
    ));
});

/**
 * Toggle Comment Like via AJAX
 */
add_action('wp_ajax_nopriv_mmgr_toggle_comment_like', function() { do_action('wp_ajax_mmgr_toggle_comment_like'); });
add_action('wp_ajax_mmgr_toggle_comment_like', function() {
    check_ajax_referer('mmgr_toggle_comment_like', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $comment_id = intval($_POST['comment_id']);

    global $wpdb;
    $comment_likes_tbl = $wpdb->prefix . 'membership_forum_comment_likes';

    // Check if already liked
    $is_liked = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $comment_likes_tbl WHERE member_id = %d AND comment_id = %d",
        $member['id'],
        $comment_id
    ));

    if ($is_liked) {
        // Unlike
        $wpdb->delete($comment_likes_tbl, array(
            'member_id'  => $member['id'],
            'comment_id' => $comment_id
        ));
    } else {
        // Like
        $wpdb->insert($comment_likes_tbl, array(
            'member_id'  => $member['id'],
            'comment_id' => $comment_id,
            'liked_at'   => current_time('mysql')
        ));
    }

    // Get updated like count
    $like_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $comment_likes_tbl WHERE comment_id = %d",
        $comment_id
    ));

    wp_send_json_success(array(
        'liked'      => !$is_liked,
        'like_count' => $like_count
    ));
});

/**
 * Edit Forum Post via AJAX (author only)
 */
add_action('wp_ajax_nopriv_mmgr_edit_forum_post', function() { do_action('wp_ajax_mmgr_edit_forum_post'); });
add_action('wp_ajax_mmgr_edit_forum_post', function() {
    check_ajax_referer('mmgr_edit_forum_post', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in'));
    }

    $post_id = intval($_POST['post_id']);
    $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

    if (empty($message)) {
        wp_send_json_error(array('message' => 'Message cannot be empty.'));
    }

    global $wpdb;
    $posts_tbl    = $wpdb->prefix . 'membership_forum_posts';
    $history_tbl  = $wpdb->prefix . 'membership_forum_post_history';

    // Verify the post belongs to this member
    $post = $wpdb->get_row(
        $wpdb->prepare("SELECT id, member_id, message FROM $posts_tbl WHERE id = %d", $post_id),
        ARRAY_A
    );

    if (!$post) {
        wp_send_json_error(array('message' => 'Post not found.'));
    }

    if (intval($post['member_id']) !== intval($member['id'])) {
        wp_send_json_error(array('message' => 'You can only edit your own posts.'));
    }

    // Save previous version to history before updating
    $wpdb->insert($history_tbl, array(
        'post_id'     => $post_id,
        'old_message' => $post['message'],
        'saved_at'    => current_time('mysql'),
    ));

    $wpdb->update(
        $posts_tbl,
        array('message' => $message, 'edited_at' => current_time('mysql')),
        array('id' => $post_id),
        array('%s', '%s'),
        array('%d')
    );

    $edited_label = '✏️ Edited ' . date_i18n('F j, Y @ g:i A', current_time('timestamp'));

    wp_send_json_success(array('message' => $message, 'edited_label' => $edited_label));
});

/**
 * AJAX: Moderator – suspend a member from posting in the forum for 30 days
 */
add_action('wp_ajax_nopriv_mmgr_forum_suspend_member', function() { do_action('wp_ajax_mmgr_forum_suspend_member'); });
add_action('wp_ajax_mmgr_forum_suspend_member', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $topic_id  = intval($_POST['topic_id']);
    $target_id = intval($_POST['member_id']);
    $reason    = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));

    // Verify current member is a moderator of this topic
    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_forum_topic_mods WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    $until = date('Y-m-d H:i:s', strtotime('+30 days', current_time('timestamp')));
    $wpdb->update(
        $wpdb->prefix . 'memberships',
        array('forum_suspended' => 1, 'forum_suspended_until' => $until, 'forum_suspended_reason' => $reason),
        array('id' => $target_id)
    );

    wp_send_json_success(array('message' => 'Member suspended from the forum for 30 days.'));
});

/**
 * AJAX: Moderator – lift a forum suspension
 */
add_action('wp_ajax_nopriv_mmgr_forum_unsuspend_member', function() { do_action('wp_ajax_mmgr_forum_unsuspend_member'); });
add_action('wp_ajax_mmgr_forum_unsuspend_member', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $topic_id  = intval($_POST['topic_id']);
    $target_id = intval($_POST['member_id']);

    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_forum_topic_mods WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    $wpdb->update(
        $wpdb->prefix . 'memberships',
        array('forum_suspended' => 0, 'forum_suspended_until' => null, 'forum_suspended_reason' => null),
        array('id' => $target_id)
    );

    wp_send_json_success(array('message' => 'Forum suspension lifted.'));
});

/**
 * AJAX: Moderator – ban a member from posting in the forum
 */
add_action('wp_ajax_nopriv_mmgr_forum_ban_member', function() { do_action('wp_ajax_mmgr_forum_ban_member'); });
add_action('wp_ajax_mmgr_forum_ban_member', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $topic_id  = intval($_POST['topic_id']);
    $target_id = intval($_POST['member_id']);
    $reason    = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));

    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_forum_topic_mods WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    $wpdb->update(
        $wpdb->prefix . 'memberships',
        array('forum_banned' => 1, 'forum_banned_reason' => $reason),
        array('id' => $target_id)
    );

    wp_send_json_success(array('message' => 'Member banned from posting in the forum.'));
});

/**
 * AJAX: Moderator – lift a forum ban
 */
add_action('wp_ajax_nopriv_mmgr_forum_unban_member', function() { do_action('wp_ajax_mmgr_forum_unban_member'); });
add_action('wp_ajax_mmgr_forum_unban_member', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $topic_id  = intval($_POST['topic_id']);
    $target_id = intval($_POST['member_id']);

    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}membership_forum_topic_mods WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    $wpdb->update(
        $wpdb->prefix . 'memberships',
        array('forum_banned' => 0, 'forum_banned_reason' => null),
        array('id' => $target_id)
    );

    wp_send_json_success(array('message' => 'Forum ban lifted.'));
});

/**
 * AJAX: Moderator – view edit history of a post
 */
add_action('wp_ajax_mmgr_forum_post_history', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $post_id     = intval($_POST['post_id']);
    $posts_tbl   = $wpdb->prefix . 'membership_forum_posts';
    $history_tbl = $wpdb->prefix . 'membership_forum_post_history';
    $mods_tbl    = $wpdb->prefix . 'membership_forum_topic_mods';

    // Get post topic to verify moderator
    $topic_id = $wpdb->get_var($wpdb->prepare("SELECT topic_id FROM $posts_tbl WHERE id = %d", $post_id));
    if (!$topic_id) wp_send_json_error(array('message' => 'Post not found.'));

    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $mods_tbl WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    $history = $wpdb->get_results($wpdb->prepare(
        "SELECT old_message, saved_at FROM $history_tbl WHERE post_id = %d ORDER BY saved_at ASC",
        $post_id
    ), ARRAY_A);

    $formatted = array_map(function($h) {
        return array(
            'old_message' => $h['old_message'],
            'saved_at'    => date_i18n('F j, Y @ g:i A', strtotime($h['saved_at'])),
        );
    }, $history);

    wp_send_json_success(array('history' => $formatted));
});

/**
 * AJAX: Moderator – hide or unhide a forum post
 */
add_action('wp_ajax_nopriv_mmgr_forum_hide_post', function() { do_action('wp_ajax_mmgr_forum_hide_post'); });
add_action('wp_ajax_mmgr_forum_hide_post', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $post_id  = intval($_POST['post_id']);
    $hide     = intval($_POST['hidden']); // 1 = hide, 0 = unhide
    $topic_id = intval($_POST['topic_id']);
    $posts_tbl = $wpdb->prefix . 'membership_forum_posts';
    $mods_tbl  = $wpdb->prefix . 'membership_forum_topic_mods';

    // Verify moderator
    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $mods_tbl WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    // Verify post belongs to the topic
    $post_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $posts_tbl WHERE id = %d AND topic_id = %d",
        $post_id, $topic_id
    ));
    if (!$post_exists) wp_send_json_error(array('message' => 'Post not found.'));

    $wpdb->update($posts_tbl, array('hidden' => $hide ? 1 : 0), array('id' => $post_id));
    $msg = $hide ? 'Post hidden from public view.' : 'Post is now visible to all members.';
    wp_send_json_success(array('message' => $msg));
});

/**
 * AJAX: Moderator – remove photo from a forum post
 */
add_action('wp_ajax_nopriv_mmgr_forum_remove_photo', function() { do_action('wp_ajax_mmgr_forum_remove_photo'); });
add_action('wp_ajax_mmgr_forum_remove_photo', function() {
    check_ajax_referer('mmgr_forum_mod_action', 'nonce');

    $current = mmgr_get_current_member();
    if (!$current) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $post_id  = intval($_POST['post_id']);
    $photo_id = isset($_POST['photo_id']) ? intval($_POST['photo_id']) : 0;
    $topic_id = intval($_POST['topic_id']);
    $posts_tbl = $wpdb->prefix . 'membership_forum_posts';
    $mods_tbl  = $wpdb->prefix . 'membership_forum_topic_mods';
    $forum_post_photos_tbl = $wpdb->prefix . 'membership_forum_post_photos';

    // Verify moderator
    $is_mod = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $mods_tbl WHERE topic_id = %d AND member_id = %d",
        $topic_id, $current['id']
    ));
    if (!$is_mod) wp_send_json_error(array('message' => 'Permission denied.'));

    // Verify post belongs to the topic
    $post_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $posts_tbl WHERE id = %d AND topic_id = %d",
        $post_id, $topic_id
    ));
    if (!$post_exists) wp_send_json_error(array('message' => 'Post not found.'));

    if ($photo_id > 0) {
        // Remove a specific photo from the new photos table
        $wpdb->delete($forum_post_photos_tbl, array('id' => $photo_id, 'post_id' => $post_id), array('%d', '%d'));
    } else {
        // Legacy: clear the photo_url on the post row
        $wpdb->update($posts_tbl, array('photo_url' => ''), array('id' => $post_id));
    }
    wp_send_json_success(array('message' => 'Photo removed.'));
});

/**
 * AJAX: Any member – add a comment to a forum post
 */
add_action('wp_ajax_nopriv_mmgr_add_post_comment', function() { do_action('wp_ajax_mmgr_add_post_comment'); });
add_action('wp_ajax_mmgr_add_post_comment', function() {
    check_ajax_referer('mmgr_add_post_comment', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) wp_send_json_error(array('message' => 'Not logged in'));

    global $wpdb;
    $post_id = intval($_POST['post_id']);
    $comment = sanitize_textarea_field(wp_unslash($_POST['comment'] ?? ''));

    if (empty($comment)) {
        wp_send_json_error(array('message' => 'Comment cannot be empty.'));
    }

    // Check forum ban/suspension
    $status = $wpdb->get_row($wpdb->prepare(
        "SELECT forum_banned, forum_suspended, forum_suspended_until FROM {$wpdb->prefix}memberships WHERE id = %d",
        $member['id']
    ), ARRAY_A);
    if (!empty($status['forum_banned'])) {
        wp_send_json_error(array('message' => '⛔ You have been banned from the forum.'));
    }
    if (!empty($status['forum_suspended']) && !empty($status['forum_suspended_until']) && strtotime($status['forum_suspended_until']) > time()) {
        wp_send_json_error(array('message' => '⏸️ Your forum access is currently suspended.'));
    }

    $posts_tbl    = $wpdb->prefix . 'membership_forum_posts';
    $mods_tbl     = $wpdb->prefix . 'membership_forum_topic_mods';
    $comments_tbl = $wpdb->prefix . 'membership_forum_post_comments';

    // Verify post exists; hidden posts cannot be commented on by non-moderators
    $post = $wpdb->get_row($wpdb->prepare(
        "SELECT id, topic_id, hidden FROM $posts_tbl WHERE id = %d",
        $post_id
    ), ARRAY_A);
    if (!$post) wp_send_json_error(array('message' => 'Post not found.'));

    if (!empty($post['hidden'])) {
        $is_mod = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $mods_tbl WHERE topic_id = %d AND member_id = %d",
            $post['topic_id'], $member['id']
        ));
        if (!$is_mod) wp_send_json_error(array('message' => 'This post is not available.'));
    }

    $wpdb->insert($comments_tbl, array(
        'post_id'   => $post_id,
        'member_id' => $member['id'],
        'comment'   => $comment,
        'posted_at' => current_time('mysql'),
    ));

    $comment_id = $wpdb->insert_id;
    $display_name = !empty($member['community_alias']) ? mmgr_unescape_alias($member['community_alias']) : $member['name'];

    wp_send_json_success(array(
        'comment_id' => $comment_id,
        'author'    => $display_name,
        'comment'   => $comment,
        'posted_at' => date_i18n('M j, Y @ g:i A', current_time('timestamp')),
    ));
});

/**
 * AJAX: Any member – report a forum post
 */
add_action('wp_ajax_nopriv_mmgr_report_forum_post', function() { do_action('wp_ajax_mmgr_report_forum_post'); });
add_action('wp_ajax_mmgr_report_forum_post', function() {
    check_ajax_referer('mmgr_report_forum_post', 'nonce');

    $member = mmgr_get_current_member();
    if (!$member) {
        wp_send_json_error(array('message' => 'Not logged in.'));
    }

    global $wpdb;
    $post_id = intval($_POST['post_id']);
    $reason  = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));

    if (empty($reason)) {
        wp_send_json_error(array('message' => 'Please provide a reason for the report.'));
    }

    $posts_tbl   = $wpdb->prefix . 'membership_forum_posts';
    $reports_tbl = $wpdb->prefix . 'membership_forum_post_reports';

    // Verify post exists
    $post = $wpdb->get_row($wpdb->prepare("SELECT id, member_id FROM $posts_tbl WHERE id = %d", $post_id), ARRAY_A);
    if (!$post) {
        wp_send_json_error(array('message' => 'Post not found.'));
    }

    // Prevent reporting own posts
    if ($post['member_id'] == $member['id']) {
        wp_send_json_error(array('message' => 'You cannot report your own post.'));
    }

    $result = $wpdb->insert($reports_tbl, array(
        'post_id'     => $post_id,
        'reported_by' => $member['id'],
        'reason'      => $reason,
        'reported_at' => current_time('mysql'),
        'status'      => 'pending',
    ));

    if ($result) {
        wp_send_json_success(array('message' => 'Report submitted successfully.'));
    } else {
        wp_send_json_error(array('message' => 'Failed to submit report.'));
    }
});

/**
 * Load shared JavaScript functions globally
 */
add_action('wp_footer', function() {
    ?>
    <script>
    function sendPrivateMessage(memberId, message) {
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=mmgr_send_pm&recipient_id=' + memberId + '&message=' + encodeURIComponent(message) + '&nonce=' + '<?php echo wp_create_nonce('mmgr_send_pm'); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('✅ Message sent!');
            } else {
                alert('❌ ' + data.data);
            }
        })
        .catch(error => {
            alert('❌ Error: ' + error);
        });
    }
    </script>
    <?php
});

// ============================================================
// HELP CENTER PAGE
// ============================================================
add_shortcode('mmgr_member_help', function() {
    nocache_headers();

    $current_member = mmgr_get_current_member();
    if (!$current_member) {
        return mmgr_portal_login_notice();
    }

    if ($notice = mmgr_enforce_usercod($current_member)) return $notice;

    global $wpdb;

    $help_tbl = $wpdb->prefix . 'membership_help_topics';

    // Fetch all active topics
    $topics = array();
    if ($wpdb->get_var("SHOW TABLES LIKE '$help_tbl'") === $help_tbl) {
        $topics = $wpdb->get_results(
            "SELECT * FROM `$help_tbl` WHERE active = 1 ORDER BY sort_order ASC, category ASC, title ASC",
            ARRAY_A
        );
    }

    // Group by category
    $by_category = array();
    foreach ($topics as $t) {
        $by_category[$t['category']][] = $t;
    }

    ob_start();
    ?>
    <div class="mmgr-portal-container">
        <!-- Navigation -->
        <?php echo mmgr_get_portal_navigation('help', $current_member); ?>
        <div class="mmgr-portal-titlecc">
            <h1><?php echo esc_html(get_option('mmgr_portal_title_help', '❓ Help Center')); ?></h1>
            <p>Find answers to common questions. Use the search box below or browse by category.</p>
        </div>
        <div class="mmgr-portal-card">
            <div class="mmgr-help-wrap">

                <!-- Search -->
                <div class="mmgr-help-search-wrap">
                    <input type="search" id="mmgr-help-search"
                           class="mmgr-help-search"
                           placeholder="🔍  Search help topics…"
                           autocomplete="off">
                </div>

                <?php if (empty($topics)): ?>
                    <p style="text-align:center;color:#888;padding:40px 0;">No help topics available yet. Check back soon!</p>
                <?php else: ?>
                    <div id="mmgr-help-results-count" class="mmgr-help-results-count" style="display:none;"></div>

                    <?php foreach ($by_category as $category => $cat_topics): ?>
                        <div class="mmgr-help-category" data-category="<?php echo esc_attr($category); ?>">
                            <h2 class="mmgr-help-category-title"><?php echo esc_html($category); ?></h2>
                            <div class="mmgr-help-accordion">
                                <?php foreach ($cat_topics as $t): ?>
                                    <div class="mmgr-help-item"
                                         data-title="<?php echo esc_attr(strtolower($t['title'])); ?>"
                                         data-content="<?php echo esc_attr(strtolower(wp_strip_all_tags($t['content']))); ?>">
                                        <button class="mmgr-help-question" type="button" aria-expanded="false">
                                            <span class="mmgr-help-q-text"><?php echo esc_html($t['title']); ?></span>
                                            <span class="mmgr-help-chevron">▼</span>
                                        </button>
                                        <div class="mmgr-help-answer" style="max-height:0;overflow:hidden;">
                                            <div class="mmgr-help-answer-inner">
                                                <?php echo wp_kses_post(wp_unslash($t['content'])); ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <p id="mmgr-help-no-results" class="mmgr-help-no-results" style="display:none;">
                        😕 No topics matched your search. Try different keywords.
                    </p>
                <?php endif; ?>

            </div>
        </div>
    </div>
    <script>
    (function() {
        var searchInput   = document.getElementById('mmgr-help-search');
        var resultsCount  = document.getElementById('mmgr-help-results-count');
        var noResults     = document.getElementById('mmgr-help-no-results');
        var categories    = document.querySelectorAll('.mmgr-help-category');

        /* Bubble colours cycling */
        var bubbleColors = ['#9b51e0','#ce00ff','#ff2197','#ff6b6b','#ffd93d','#6bcb77','#4d96ff'];

        /* Spawn offset floating bubbles from an item */
        function spawnBubbles(item) {
            var rect = item.getBoundingClientRect();
            var parentRect = item.offsetParent ? item.offsetParent.getBoundingClientRect() : {left:0, top:0};
            var count = 6 + Math.floor(Math.random() * 4); /* 6–9 bubbles */
            for (var i = 0; i < count; i++) {
                (function(i) {
                    var bubble = document.createElement('span');
                    bubble.className = 'mmgr-help-bubble';
                    var size = 8 + Math.random() * 14; /* 8–22 px */
                    var startX = 10 + Math.random() * (item.offsetWidth - 20);
                    var startY = item.offsetHeight * 0.5 + (Math.random() - 0.5) * item.offsetHeight * 0.6;
                    var bx = (Math.random() - 0.5) * 80; /* –40 to +40 px horizontal drift */
                    var by = -(30 + Math.random() * 70); /* 30–100 px upward */
                    var color = bubbleColors[Math.floor(Math.random() * bubbleColors.length)];
                    var delay = i * 0.06;
                    bubble.style.cssText =
                        'width:' + size + 'px;' +
                        'height:' + size + 'px;' +
                        'left:' + startX + 'px;' +
                        'top:' + startY + 'px;' +
                        'background:' + color + ';' +
                        'opacity:0.85;' +
                        '--bx:' + bx + 'px;' +
                        '--by:' + by + 'px;' +
                        'animation-delay:' + delay + 's;';
                    item.appendChild(bubble);
                    bubble.addEventListener('animationend', function() { bubble.remove(); });
                })(i);
            }
        }

        /* Open an answer panel */
        function openAnswer(btn, answer) {
            btn.setAttribute('aria-expanded', 'true');
            // Remove inline-hidden style so CSS class can control max-height
            answer.style.removeProperty('max-height');
            answer.style.removeProperty('overflow');
            answer.classList.add('mmgr-open');
            var chevron = btn.querySelector('.mmgr-help-chevron');
            chevron.textContent = '▲';
            chevron.classList.remove('is-spinning-close');
            chevron.classList.add('is-spinning-open');
            chevron.addEventListener('animationend', function() {
                chevron.classList.remove('is-spinning-open');
            }, {once: true});
            spawnBubbles(btn.closest('.mmgr-help-item'));
        }

        /* Close an answer panel */
        function closeAnswer(btn, answer) {
            btn.setAttribute('aria-expanded', 'false');
            answer.classList.remove('mmgr-open');
            // Re-apply inline hidden style so the panel stays closed if CSS is overridden
            answer.style.maxHeight = '0';
            answer.style.overflow  = 'hidden';
            var chevron = btn.querySelector('.mmgr-help-chevron');
            chevron.textContent = '▼';
            chevron.classList.remove('is-spinning-open');
            chevron.classList.add('is-spinning-close');
            chevron.addEventListener('animationend', function() {
                chevron.classList.remove('is-spinning-close');
            }, {once: true});
        }

        // Accordion toggle
        document.querySelectorAll('.mmgr-help-question').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var answer   = this.nextElementSibling;
                var expanded = this.getAttribute('aria-expanded') === 'true';
                if (expanded) {
                    closeAnswer(this, answer);
                } else {
                    openAnswer(this, answer);
                }
            });
        });

        // Live search
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                var query   = this.value.trim().toLowerCase();
                var visible = 0;

                categories.forEach(function(cat) {
                    var items = cat.querySelectorAll('.mmgr-help-item');
                    var catVisible = 0;

                    items.forEach(function(item) {
                        var titleMatch   = item.getAttribute('data-title').indexOf(query) !== -1;
                        var contentMatch = item.getAttribute('data-content').indexOf(query) !== -1;
                        var match        = !query || titleMatch || contentMatch;

                        item.style.display = match ? '' : 'none';

                        if (match) {
                            catVisible++;
                            visible++;
                            // Auto-expand items when searching
                            if (query) {
                                var btn    = item.querySelector('.mmgr-help-question');
                                var answer = item.querySelector('.mmgr-help-answer');
                                if (btn.getAttribute('aria-expanded') !== 'true') {
                                    openAnswer(btn, answer);
                                }
                            }
                        }
                    });

                    cat.style.display = catVisible > 0 ? '' : 'none';
                });

                if (resultsCount) {
                    if (query) {
                        resultsCount.style.display = '';
                        resultsCount.textContent   = visible + ' result' + (visible !== 1 ? 's' : '') + ' for "' + this.value.trim() + '"';
                    } else {
                        resultsCount.style.display = 'none';
                        // Collapse all when search is cleared
                        document.querySelectorAll('.mmgr-help-question').forEach(function(btn) {
                            closeAnswer(btn, btn.nextElementSibling);
                        });
                    }
                }

                if (noResults) {
                    noResults.style.display = (query && visible === 0) ? '' : 'none';
                }
            });
        }
    }());
    </script>
    <?php
    return ob_get_clean();
});

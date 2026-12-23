<?php
if (!defined('ABSPATH')) exit;

/**
 * Create plugin pages with shortcodes
 */
function mmgr_create_plugin_pages() {
    $pages = array(
        array(
            'title' => 'Member Registration',
            'slug' => 'member-registration',
            'content' => '[membership_registration]',
            'option' => 'mmgr_page_registration'
        ),
        array(
            'title' => 'Member Check-In',
            'slug' => 'member-checkin',
            'content' => '[membership_checkin]',
            'option' => 'mmgr_page_checkin'
        ),
        array(
            'title' => 'Code of Conduct',
            'slug' => 'code-of-conduct',
            'content' => '[membership_code_of_conduct]',
            'option' => 'mmgr_page_coc'
        ),
        array(
            'title' => 'Member Code of Conduct',
            'slug' => 'member-code-of-conduct',
            'content' => '[membership_code_of_conduct]',
            'option' => 'mmgr_page_member_coc'
        ),
        array(
            'title' => 'Member Setup',
            'slug' => 'member-setup',
            'content' => '[mmgr_password_setup]',
            'option' => 'mmgr_page_setup'
        ),
        array(
            'title' => 'Member Login',
            'slug' => 'member-login',
            'content' => '[mmgr_member_login]',
            'option' => 'mmgr_page_login'
        ),
        array(
            'title' => 'Member Dashboard',
            'slug' => 'member-dashboard',
            'content' => '[mmgr_member_dashboard]',
            'option' => 'mmgr_page_dashboard'
        ),
        array(
            'title' => 'Member Activity',
            'slug' => 'member-activity',
            'content' => '[mmgr_member_activity]',
            'option' => 'mmgr_page_activity'
        ),
        array(
            'title' => 'Member Profile',
            'slug' => 'member-profile',
            'content' => '[mmgr_member_profile]',
            'option' => 'mmgr_page_profile'
        ),
        array(
            'title' => 'Member Community',
            'slug' => 'member-community',
            'content' => '[mmgr_member_community]',
            'option' => 'mmgr_page_community'
        ),
        array(
            'title' => 'Members Directory',
            'slug' => 'members-directory',
            'content' => '[mmgr_members_directory]',
            'option' => 'mmgr_page_directory'
        ),
        array(
            'title' => 'Community Profile',
            'slug' => 'member-community-profile',
            'content' => '[mmgr_member_community_profile]',
            'option' => 'mmgr_page_community_profile'
        ),
        array(
            'title' => 'Member Messages',
            'slug' => 'member-messages',
            'content' => '[mmgr_member_messages]',
            'option' => 'mmgr_page_messages'
        ),
        array(
            'title' => 'Member Events',
            'slug' => 'member-events',
            'content' => '[mmgr_member_events]',
            'option' => 'mmgr_page_events'
        ),
        array(
            'title' => 'Member Help',
            'slug' => 'member-help',
            'content' => '[mmgr_member_help]',
            'option' => 'mmgr_page_help'
        ),
        array(
            'title' => 'Staff Check-In',
            'slug' => 'staff-checkin',
            'content' => '[mmgr_staff_checkin]',
            'option' => 'mmgr_page_staff_checkin'
        )
    );
    
    $created = array();
    $skipped = array();
    $errors = array();
    
    foreach ($pages as $page_data) {
        $existing_id = get_option($page_data['option']);
        
        if ($existing_id && get_post($existing_id) && get_post_status($existing_id) !== 'trash') {
            $skipped[] = $page_data['title'];
            continue;
        }
        
        $page_id = wp_insert_post(array(
            'post_title' => $page_data['title'],
            'post_name' => $page_data['slug'],
            'post_content' => $page_data['content'],
            'post_status' => 'publish',
            'post_type' => 'page',
            'comment_status' => 'closed',
            'ping_status' => 'closed'
        ));
        
        if ($page_id && !is_wp_error($page_id)) {
            update_option($page_data['option'], $page_id);
            $created[] = $page_data['title'];
        } else {
            $error_msg = is_wp_error($page_id) ? $page_id->get_error_message() : 'Unknown error';
            $errors[] = $page_data['title'] . ': ' . $error_msg;
        }
    }
    
    update_option('mmgr_checkin_page_url', '/member-checkin');
    update_option('mmgr_registration_page_url', '/member-registration');
    update_option('mmgr_pages_created', '1');

    return array(
        'created' => $created,
        'skipped' => $skipped,
        'errors' => $errors
    );
}

function mmgr_settings_admin() {
    // Enqueue media uploader scripts before any HTML output
    wp_enqueue_media();

    if (isset($_POST['mmgr_save_timezone'])) {
        $timezone = $_POST['mmgr_site_timezone'] ?? '';
        if (!current_user_can('manage_options') || !isset($_POST['mmgr_timezone_nonce']) ||
            !wp_verify_nonce($_POST['mmgr_timezone_nonce'], 'mmgr_timezone') ||
            !is_string($timezone) || !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            echo '<div class="notice notice-error"><p>Website time zone was not saved. Select a valid time zone and try again.</p></div>';
        } else {
            update_option('timezone_string', $timezone);
            if (get_option('timezone_string') !== $timezone) {
                echo '<div class="notice notice-error"><p>Website time zone could not be saved. Please try again.</p></div>';
            } elseif (!mmgr_set_database_timezone()) {
                echo '<div class="notice notice-error"><p>Website time zone was saved, but the database time zone could not be applied for this request. Please reload and try again.</p></div>';
            } else {
                echo '<div class="notice notice-success"><p>Website time zone saved successfully.</p></div>';
            }
        }
    }

    if (isset($_POST['mmgr_save_ticket_notice'])) {
        if (!current_user_can('manage_options') || !isset($_POST['mmgr_ticket_notice_nonce']) || !wp_verify_nonce($_POST['mmgr_ticket_notice_nonce'], 'mmgr_ticket_notice')) {
            echo '<div class="notice notice-error"><p>Ticket notice was not saved. Please reload and try again.</p></div>';
        } else {
            update_option('mmgr_ticket_availability_notice', sanitize_textarea_field(wp_unslash($_POST['mmgr_ticket_availability_notice'] ?? '')));
            if (isset($_POST['mmgr_ticket_price_notice'])) {
                update_option('mmgr_ticket_price_notice', sanitize_textarea_field(wp_unslash($_POST['mmgr_ticket_price_notice'])));
            }
            echo '<div class="notice notice-success"><p>Ticket notice saved successfully!</p></div>';
        }
    }

    if (isset($_POST['mmgr_save_ticket_images'])) {
        if (!current_user_can('manage_options') || !isset($_POST['mmgr_ticket_images_nonce']) || !wp_verify_nonce($_POST['mmgr_ticket_images_nonce'], 'mmgr_ticket_images')) {
            echo '<div class="notice notice-error"><p>Ticket artwork was not saved. Please reload and try again.</p></div>';
        } else {
            $ticket_image_ids = array();
            foreach (array('top', 'bottom') as $position) {
                $key = 'mmgr_ticket_' . $position . '_image_id';
                $ticket_image_ids[$key] = isset($_POST[$key]) ? absint($_POST[$key]) : 0;
            }
            $valid_images = true;
            foreach ($ticket_image_ids as $image_id) {
                if ($image_id && !wp_attachment_is_image($image_id)) {
                    $valid_images = false;
                }
            }
            if ($valid_images) {
                foreach ($ticket_image_ids as $key => $image_id) {
                    update_option($key, $image_id);
                }
                echo '<div class="notice notice-success"><p>Ticket artwork saved successfully!</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Ticket artwork was not saved. Select images from the media library.</p></div>';
            }
        }
    }

    // Handle "Log Everyone Out" – clear all member session tokens
    if (isset($_POST['mmgr_logout_everyone']) && isset($_POST['mmgr_logout_everyone_nonce']) && wp_verify_nonce($_POST['mmgr_logout_everyone_nonce'], 'mmgr_logout_everyone') && current_user_can('manage_options')) {
        global $wpdb;
        $sessions_tbl = $wpdb->prefix . 'mmgr_member_sessions';
        $result = $wpdb->query("DELETE FROM $sessions_tbl");
        if ($result !== false) {
            echo '<div class="notice notice-success"><p>✓ All members have been logged out and their session cookies invalidated.</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>✕ Could not invalidate sessions. Please try again.</p></div>';
        }
    }

    // Handle PWA icon save (separate form, only saves the icon ID)
    if (isset($_POST['mmgr_save_pwa_icon']) && isset($_POST['mmgr_pwa_icon_nonce']) && wp_verify_nonce($_POST['mmgr_pwa_icon_nonce'], 'mmgr_pwa_icon') && current_user_can('manage_options')) {
        update_option('mmgr_pwa_icon_id', isset($_POST['mmgr_pwa_icon_id']) ? absint($_POST['mmgr_pwa_icon_id']) : 0);
        echo '<div class="notice notice-success"><p>✓ PWA icon saved successfully!</p></div>';
    }

    // Handle manual page creation
    if (isset($_POST['mmgr_create_pages']) && isset($_POST['mmgr_create_pages_nonce']) && wp_verify_nonce($_POST['mmgr_create_pages_nonce'], 'mmgr_create_pages')) {
        $result = mmgr_create_plugin_pages();
        
        if (!empty($result['created'])) {
            echo '<div class="notice notice-success"><p><strong>✓ Created:</strong> ' . implode(', ', $result['created']) . '</p></div>';
        }
        
        if (!empty($result['skipped'])) {
            echo '<div class="notice notice-info"><p><strong>⏭️ Already exist:</strong> ' . implode(', ', $result['skipped']) . '</p></div>';
        }
        
        if (!empty($result['errors'])) {
            echo '<div class="notice notice-error"><p><strong>❌ Errors:</strong><br>' . implode('<br>', $result['errors']) . '</p></div>';
        }
        
        if (empty($result['errors'])) {
            echo '<div class="notice notice-success"><p><strong>✓ Done!</strong> View pages in <a href="' . admin_url('edit.php?post_type=page') . '">Pages → All Pages</a></p></div>';
        }
    }
    
    // Handle test email
    if (isset($_POST['send_test_email']) && isset($_POST['mmgr_test_email_nonce']) && wp_verify_nonce($_POST['mmgr_test_email_nonce'], 'mmgr_test_email')) {
        $test_email = sanitize_email($_POST['test_email_address']);
        if ($test_email && is_email($test_email)) {
            $sent = mmgr_send_test_email($test_email);
            if ($sent) {
                echo '<div class="notice notice-success"><p>✓ Test email sent to ' . esc_html($test_email) . '!</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>✕ Failed to send test email.</p></div>';
            }
        } else {
            echo '<div class="notice notice-error"><p>✕ Invalid email address.</p></div>';
        }
    }
    
    // Portal page title/icon defaults – used in both the save handler and the UI below.
    $portal_page_defaults = [
        'dashboard' => ['nav' => '🏠 Dashboard',       'title' => 'Welcome back, {first_name}! 👋'],
        'activity'  => ['nav' => '📊 Activity',         'title' => 'Activity 📊'],
        'messages'  => ['nav' => '💬 Messages',         'title' => '💬 Messages'],
        'profile'   => ['nav' => '👤 Profile',          'title' => 'Your Profile 👤'],
        'community' => ['nav' => '👥 Community',        'title' => 'Community Forum 💬'],
        'directory' => ['nav' => '📋 Directory',        'title' => 'Members Directory 👥'],
        'events'    => ['nav' => '📅 Events',           'title' => '📅 Upcoming Events'],
        'coc'       => ['nav' => '📜 Code of Conduct',  'title' => 'Code of Conduct 📜'],
        'help'      => ['nav' => '❓ Help',             'title' => '❓ Help Center'],
        'logout'    => ['nav' => '🚪 Logout',           'title' => null],
    ];

    // Handle settings save
    if (isset($_POST['mmgr_save_settings']) && isset($_POST['mmgr_settings_nonce']) && wp_verify_nonce($_POST['mmgr_settings_nonce'], 'mmgr_settings')) {
        update_option('mmgr_code_of_conduct', wp_kses_post(wp_unslash($_POST['mmgr_code_of_conduct'])));
        update_option('mmgr_registration_title', sanitize_text_field(wp_unslash($_POST['mmgr_registration_title'])));
        update_option('mmgr_registration_success_url', sanitize_text_field(wp_unslash($_POST['mmgr_registration_success_url'])));
        update_option('mmgr_checkin_title', sanitize_text_field(wp_unslash($_POST['mmgr_checkin_title'])));
        update_option('mmgr_checkin_default_mode', sanitize_text_field(wp_unslash($_POST['mmgr_checkin_default_mode'])));
        update_option('mmgr_enable_welcome_email', isset($_POST['mmgr_enable_welcome_email']) ? 1 : 0);
        update_option('mmgr_attach_qr_code', isset($_POST['mmgr_attach_qr_code']) ? 1 : 0);
        update_option('mmgr_enable_member_portal', isset($_POST['mmgr_enable_member_portal']) ? 1 : 0);
        update_option('mmgr_email_from_name', sanitize_text_field(wp_unslash($_POST['mmgr_email_from_name'])));
        update_option('mmgr_email_from_email', sanitize_email($_POST['mmgr_email_from_email']));
        update_option('mmgr_email_subject', sanitize_text_field(wp_unslash($_POST['mmgr_email_subject'])));
        update_option('mmgr_email_template', wp_kses_post(wp_unslash($_POST['mmgr_email_template'])));
        update_option('mmgr_email_footer', wp_kses_post(wp_unslash($_POST['mmgr_email_footer'])));
        update_option('mmgr_welcome_pm_enabled', isset($_POST['mmgr_welcome_pm_enabled']) ? 1 : 0);
        update_option('mmgr_welcome_pm_message', wp_kses_post(wp_unslash($_POST['mmgr_welcome_pm_message'])));
        update_option('mmgr_registration_logo_id', isset($_POST['mmgr_registration_logo_id']) ? absint($_POST['mmgr_registration_logo_id']) : 0);
        update_option('mmgr_show_portal_titles', isset($_POST['mmgr_show_portal_titles']) ? 1 : 0);
        if (isset($_POST['mmgr_registration_blurb'])) {
            update_option('mmgr_registration_blurb', wp_kses_post(wp_unslash($_POST['mmgr_registration_blurb'])));
        }
        if (isset($_POST['mmgr_fees_due_heading'])) {
            update_option('mmgr_fees_due_heading', sanitize_text_field(wp_unslash($_POST['mmgr_fees_due_heading'])));
        }
        if (isset($_POST['mmgr_fees_due_message'])) {
            update_option('mmgr_fees_due_message', sanitize_textarea_field(wp_unslash($_POST['mmgr_fees_due_message'])));
        }
        foreach ($portal_page_defaults as $pg => $defaults) {
            if (isset($_POST['mmgr_portal_nav_' . $pg])) {
                update_option('mmgr_portal_nav_' . $pg, sanitize_text_field(wp_unslash($_POST['mmgr_portal_nav_' . $pg])));
            }
            if ($defaults['title'] !== null && isset($_POST['mmgr_portal_title_' . $pg])) {
                update_option('mmgr_portal_title_' . $pg, sanitize_text_field(wp_unslash($_POST['mmgr_portal_title_' . $pg])));
            }
        }
        
        echo '<div class="notice notice-success"><p>✓ Settings saved successfully!</p></div>';
    }
    
    $pages_to_check = array(
        'mmgr_page_registration' => 'Member Registration',
        'mmgr_page_checkin' => 'Member Check-In',
        'mmgr_page_coc' => 'Code of Conduct',
        'mmgr_page_setup' => 'Member Setup',
        'mmgr_page_login' => 'Member Login',
        'mmgr_page_dashboard' => 'Member Dashboard',
        'mmgr_page_activity' => 'Member Activity',
        'mmgr_page_profile' => 'Member Profile',
        'mmgr_page_community' => 'Member Community',
        'mmgr_page_messages' => 'Member Messages'
    );

    $missing_pages = array();
    foreach ($pages_to_check as $option => $name) {
        $page_id = get_option($option);
        if (!$page_id || !get_post($page_id)) {
            $missing_pages[] = $name;
        }
    }

    $coc = get_option('mmgr_code_of_conduct', 'Add your code of conduct here.');
    $reg_title = get_option('mmgr_registration_title', 'Membership Signup');
    $reg_logo_id = intval(get_option('mmgr_registration_logo_id', 0));
    $reg_logo_url = $reg_logo_id ? wp_get_attachment_url($reg_logo_id) : '';
    $reg_blurb = get_option('mmgr_registration_blurb', '');
    $checkin_title = get_option('mmgr_checkin_title', 'QR Code Scanner');
    $checkin_default_mode = get_option('mmgr_checkin_default_mode', 'hw');
    $enable_email = get_option('mmgr_enable_welcome_email', 1);
    $attach_qr = get_option('mmgr_attach_qr_code', 1);
    $enable_portal = get_option('mmgr_enable_member_portal', 1);
    $from_name = get_option('mmgr_email_from_name', get_bloginfo('name'));
    $from_email = get_option('mmgr_email_from_email', get_option('admin_email'));
    $email_subject = get_option('mmgr_email_subject', 'Welcome to {site_name} - Your Membership is Active! 🎾');
    $email_template = get_option('mmgr_email_template', mmgr_get_default_email_template());
    $email_footer = get_option('mmgr_email_footer', mmgr_get_default_email_footer());
    ?>
    
    <div class="wrap">
        <h1>Membership Settings</h1>

        <form method="post">
            <?php wp_nonce_field('mmgr_timezone', 'mmgr_timezone_nonce'); ?>
            <h2>Website Time Zone</h2>
            <p>Current time zone: <strong><?php echo esc_html(wp_timezone_string()); ?></strong></p>
            <label for="mmgr_site_timezone">Choose a time zone</label>
            <select name="mmgr_site_timezone" id="mmgr_site_timezone" required>
                <option value="">Select a city / time zone</option>
                <?php foreach (DateTimeZone::listIdentifiers() as $timezone): ?>
                    <option value="<?php echo esc_attr($timezone); ?>" <?php echo $timezone === wp_timezone_string() ? 'selected' : ''; ?>><?php echo esc_html($timezone); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="mmgr_save_timezone" class="button">Save Website Time Zone</button>
            <p class="description">This changes the WordPress time zone for the entire website. Scheduled ticket price increases keep the same exact moment and display in the new time zone.</p>
        </form>
        
        <?php if (!empty($missing_pages)): ?>
            <div class="notice notice-warning" style="padding:20px;border-left:4px solid #ff9800;margin-bottom:20px;">
                <h2 style="margin-top:0;">⚠️ Missing Portal Pages</h2>
                <p><strong>The following pages need to be created:</strong></p>
                <ul style="list-style:disc;margin-left:20px;line-height:1.8;">
                    <?php foreach ($missing_pages as $page): ?>
                        <li><strong><?php echo esc_html($page); ?></strong></li>
                    <?php endforeach; ?>
                </ul>
                <form method="POST" style="margin-top:15px;">
                    <?php wp_nonce_field('mmgr_create_pages', 'mmgr_create_pages_nonce'); ?>
                    <button type="submit" name="mmgr_create_pages" class="button button-primary button-large">🚀 Create Missing Pages Now</button>
                </form>
            </div>
        <?php else: ?>
            <div class="notice notice-success" style="padding:15px;border-left:4px solid #159742;margin-bottom:20px;">
                <p style="margin:0;"><strong>✓ All portal pages are created!</strong></p>
            </div>
        <?php endif; ?>
        
        <form method="post">
            <?php wp_nonce_field('mmgr_settings', 'mmgr_settings_nonce'); ?>
            
            <h2>General Settings</h2>
            <table class="form-table">
                <tr>
                    <th><label for="reg_title">Registration Form Title</label></th>
                    <td><input name="mmgr_registration_title" id="reg_title" class="regular-text" value="<?php echo esc_attr($reg_title); ?>"></td>
                </tr>
                <tr>
                    <th><label>Registration Page Logo</label></th>
                    <td>
                        <input type="hidden" name="mmgr_registration_logo_id" id="mmgr_registration_logo_id" value="<?php echo esc_attr($reg_logo_id); ?>">
                        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                            <div id="mmgr-reg-logo-preview" style="max-width:200px;max-height:100px;border:2px dashed #0073aa;border-radius:6px;display:flex;align-items:center;justify-content:center;background:#fff;overflow:hidden;flex-shrink:0;padding:4px;">
                                <?php if ($reg_logo_url): ?>
                                    <img src="<?php echo esc_url($reg_logo_url); ?>" style="max-width:100%;max-height:96px;object-fit:contain;" alt="Registration Logo">
                                <?php else: ?>
                                    <span style="font-size:28px;">🖼️</span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <button type="button" id="mmgr-reg-logo-upload" class="button button-secondary">📤 Upload / Change Logo</button>
                                <button type="button" id="mmgr-reg-logo-remove" class="button" style="margin-left:8px;color:#d63638;<?php echo $reg_logo_id ? '' : 'display:none;'; ?>">✕ Remove</button>
                                <p class="description" style="margin-top:6px;">Logo displayed at the top of the membership registration page.</p>
                            </div>
                        </div>
                        <script>
                        (function() {
                            var regLogoIdField  = document.getElementById('mmgr_registration_logo_id');
                            var regPreviewBox   = document.getElementById('mmgr-reg-logo-preview');
                            var regUploadBtn    = document.getElementById('mmgr-reg-logo-upload');
                            var regRemoveBtn    = document.getElementById('mmgr-reg-logo-remove');
                            var regFrame;

                            regUploadBtn.addEventListener('click', function(e) {
                                e.preventDefault();
                                if (regFrame) { regFrame.open(); return; }
                                regFrame = wp.media({
                                    title:    'Select Registration Logo',
                                    button:   { text: 'Use this image' },
                                    multiple: false,
                                    library:  { type: 'image' }
                                });
                                regFrame.on('select', function() {
                                    var attachment = regFrame.state().get('selection').first().toJSON();
                                    regLogoIdField.value = attachment.id;
                                    var img = document.createElement('img');
                                    img.src = attachment.url;
                                    img.alt = 'Registration Logo';
                                    img.style.cssText = 'max-width:100%;max-height:96px;object-fit:contain;';
                                    regPreviewBox.innerHTML = '';
                                    regPreviewBox.appendChild(img);
                                    regRemoveBtn.style.display = '';
                                });
                                regFrame.open();
                            });

                            regRemoveBtn.addEventListener('click', function(e) {
                                e.preventDefault();
                                regLogoIdField.value = '0';
                                regPreviewBox.innerHTML = '<span style="font-size:28px;">🖼️</span>';
                                regRemoveBtn.style.display = 'none';
                            });
                        }());
                        </script>
                    </td>
                </tr>
                <tr>
                    <th><label for="reg_blurb">Club Blurb (above registration form)</label></th>
                    <td>
                        <textarea name="mmgr_registration_blurb" id="reg_blurb" class="large-text" rows="5"><?php echo esc_textarea($reg_blurb); ?></textarea>
                        <p class="description">Short description about the club shown above the registration form. HTML is allowed.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="reg_success_url">Registration Success Redirect URL</label></th>
                    <td>
                        <input name="mmgr_registration_success_url" id="reg_success_url" class="regular-text" value="<?php echo esc_attr(get_option('mmgr_registration_success_url', '/member-login/')); ?>" placeholder="/member-login/">
                        <p class="description">Where to redirect after successful registration. Leave empty for login page.</p>
                    </td>
                </tr>				
                <tr>
                    <th><label for="checkin_title">Check-In Form Title</label></th>
                    <td><input name="mmgr_checkin_title" id="checkin_title" class="regular-text" value="<?php echo esc_attr($checkin_title); ?>"></td>
                </tr>
                <tr>
                    <th><label for="checkin_default_mode">Check-In Default Mode</label></th>
                    <td>
                        <select name="mmgr_checkin_default_mode" id="checkin_default_mode">
                            <option value="hw" <?php selected($checkin_default_mode, 'hw'); ?>>📲 Hardware Scanner</option>
                            <option value="camera" <?php selected($checkin_default_mode, 'camera'); ?>>📱 Camera</option>
                            <option value="manual" <?php selected($checkin_default_mode, 'manual'); ?>>⌨️ Manual Entry</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="coc">Code of Conduct</label></th>
                    <td>
                        <textarea name="mmgr_code_of_conduct" id="coc" class="large-text" rows="10"><?php echo esc_textarea($coc); ?></textarea>
                        <p class="description">
                            Display this content on its own page using the shortcode <code>[membership_code_of_conduct]</code>.<br>
                            It is also shown inline on the registration form so members can read and agree to it before signing up.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label for="fees_due_heading">Membership Fees Due Heading</label></th>
                    <td>
                        <input name="mmgr_fees_due_heading" id="fees_due_heading" class="regular-text" type="text" value="<?php echo esc_attr(get_option('mmgr_fees_due_heading', '⚠️ Membership Fees Due')); ?>" />
                        <p class="description">Heading shown on the member dashboard when membership fees are outstanding.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="fees_due_message">Membership Fees Due Message</label></th>
                    <td>
                        <textarea name="mmgr_fees_due_message" id="fees_due_message" class="large-text" rows="3"><?php echo esc_textarea(get_option('mmgr_fees_due_message', 'Please contact us to complete your payment and activate your membership.')); ?></textarea>
                        <p class="description">Message shown on the member dashboard when membership fees are outstanding.</p>
                    </td>
                </tr>
            </table>

            <h2>🏷️ Portal Page Titles &amp; Icons</h2>
            <p class="description" style="margin-bottom:12px;">Customise the icon/emoji and label shown in the navigation bar and the heading displayed at the top of each portal page. Use <code>{first_name}</code> in the Dashboard page title to insert the member's first name.</p>
            <table class="form-table">
                <tr>
                    <th style="width:140px;">Page</th>
                    <th>Nav Label <span style="font-weight:normal;color:#666;">(navigation bar)</span></th>
                    <th>Page Title <span style="font-weight:normal;color:#666;">(h1 heading)</span></th>
                </tr>
                <?php
                $portal_page_labels = [
                    'dashboard' => 'Dashboard',
                    'activity'  => 'Activity',
                    'messages'  => 'Messages',
                    'profile'   => 'Profile',
                    'community' => 'Community',
                    'directory' => 'Directory',
                    'events'    => 'Events',
                    'coc'       => 'Code of Conduct',
                    'help'      => 'Help',
                    'logout'    => 'Logout',
                ];
                foreach ($portal_page_defaults as $pg => $defaults):
                    $nav_val   = get_option('mmgr_portal_nav_' . $pg, $defaults['nav']);
                    $title_val = $defaults['title'] !== null ? get_option('mmgr_portal_title_' . $pg, $defaults['title']) : null;
                ?>
                <tr>
                    <th><?php echo esc_html($portal_page_labels[$pg]); ?></th>
                    <td>
                        <input name="mmgr_portal_nav_<?php echo esc_attr($pg); ?>" class="regular-text" value="<?php echo esc_attr($nav_val); ?>">
                    </td>
                    <td>
                        <?php if ($title_val !== null): ?>
                            <input name="mmgr_portal_title_<?php echo esc_attr($pg); ?>" class="regular-text" value="<?php echo esc_attr($title_val); ?>">
                            <?php if ($pg === 'dashboard'): ?>
                                <p class="description">Use <code>{first_name}</code> to include the member's first name.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <em style="color:#999;">— no page heading —</em>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            
            <h2>📧 Welcome Email Settings</h2>
            <table class="form-table">
                <tr>
                    <th>Enable Features</th>
                    <td>
                        <label><input type="checkbox" name="mmgr_enable_welcome_email" value="1" <?php checked($enable_email, 1); ?>> Send welcome email</label><br>
                        <label><input type="checkbox" name="mmgr_attach_qr_code" value="1" <?php checked($attach_qr, 1); ?>> Attach QR code</label><br>
                        <label><input type="checkbox" name="mmgr_enable_member_portal" value="1" <?php checked($enable_portal, 1); ?>> Enable member portal</label><br>
                        <label><input type="checkbox" name="mmgr_show_portal_titles" value="1" <?php checked(get_option('mmgr_show_portal_titles', 1), 1); ?>> Show portal page title banners</label>
                    </td>
                </tr>
                <tr>
                    <th><label for="from_name">From Name</label></th>
                    <td><input name="mmgr_email_from_name" id="from_name" class="regular-text" value="<?php echo esc_attr($from_name); ?>"></td>
                </tr>
                <tr>
                    <th><label for="from_email">From Email</label></th>
                    <td><input name="mmgr_email_from_email" id="from_email" type="email" class="regular-text" value="<?php echo esc_attr($from_email); ?>"></td>
                </tr>
                <tr>
                    <th><label for="email_subject">Subject</label></th>
                    <td>
                        <input name="mmgr_email_subject" id="email_subject" class="large-text" value="<?php echo esc_attr($email_subject); ?>">
                        <p class="description">Available placeholders: <code>{site_name}</code>, <code>{first_name}</code>, <code>{last_name}</code>, <code>{member_name}</code>, <code>{member_code}</code>, <code>{membership_type}</code>, <code>{expire_date}</code>, <code>{start_date}</code></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="email_template">Email Template</label></th>
                    <td>
                        <textarea name="mmgr_email_template" id="email_template" class="large-text" rows="15"><?php echo esc_textarea($email_template); ?></textarea>
                        <p class="description">
                            <strong>Available placeholders:</strong><br>
                            <code>{first_name}</code> – Member's first name<br>
                            <code>{last_name}</code> – Member's last name<br>
                            <code>{member_name}</code> – Member's full name<br>
                            <code>{member_code}</code> – Unique membership code (also used for the QR code)<br>
                            <code>{membership_type}</code> – Membership level (e.g. Single, Family)<br>
                            <code>{expire_date}</code> – Membership expiry date<br>
                            <code>{start_date}</code> – Membership start date<br>
                            <code>{site_name}</code> – Your site name<br>
                            <code>{site_url}</code> – Your site URL<br>
                            <code>{code_of_conduct}</code> – Link to the Code of Conduct page<br>
                            <code>{portal_link}</code> – Link for the member to set up their portal password<br>
                            <code>{qr_code}</code> – Inline QR code image (shows the member's QR code directly in the email body)
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label for="email_footer">Email Footer</label></th>
                    <td>
                        <textarea name="mmgr_email_footer" id="email_footer" class="large-text" rows="5"><?php echo esc_textarea($email_footer); ?></textarea>
                        <p class="description">Available placeholders: <code>{site_name}</code>, <code>{site_url}</code>, <code>{first_name}</code>, <code>{member_name}</code>, <code>{member_code}</code>, <code>{membership_type}</code>, <code>{expire_date}</code></p>
                    </td>
                </tr>
                <tr>
                    <th colspan="2"><h2 style="margin:20px 0;">💬 Welcome Message (Private Message)</h2></th>
                </tr>
                <tr>
                    <th><label for="welcome_pm_enabled">Send Welcome PM</label></th>
                    <td><label><input type="checkbox" name="mmgr_welcome_pm_enabled" id="welcome_pm_enabled" value="1" <?php checked(get_option('mmgr_welcome_pm_enabled', 1), 1); ?>> Send automatic welcome message</label></td>
                </tr>
                <tr>
                    <th><label for="welcome_pm_message">Welcome Message</label></th>
                    <td>
                        <textarea name="mmgr_welcome_pm_message" id="welcome_pm_message" class="large-text" rows="10"><?php echo esc_textarea(get_option('mmgr_welcome_pm_message', mmgr_get_default_welcome_pm())); ?></textarea>
                        <p class="description">Placeholders: <code>{member_name}</code>, <code>{first_name}</code>, <code>{last_name}</code>, <code>{membership_type}</code>, <code>{site_name}</code></p>
                    </td>
                </tr>
            </table>
            
            <p><button type="submit" name="mmgr_save_settings" class="button button-primary button-large">💾 Save Settings</button></p>
        </form>
        
        <hr>
        <h2>Ticket Sales Notice</h2>
        <form method="post">
            <?php wp_nonce_field('mmgr_ticket_notice', 'mmgr_ticket_notice_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th><label for="mmgr_ticket_availability_notice">Availability Notice</label></th>
                    <td>
                        <textarea name="mmgr_ticket_availability_notice" id="mmgr_ticket_availability_notice" class="large-text" rows="3"><?php echo esc_textarea(mmgr_get_ticket_availability_notice()); ?></textarea>
                        <p class="description">Shown under "How to Buy" on limited-ticket events. Clear the field to restore the default wording.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="mmgr_ticket_price_notice">Ticket Total Price Notice</label></th>
                    <td>
                        <textarea name="mmgr_ticket_price_notice" id="mmgr_ticket_price_notice" class="large-text" rows="3"><?php echo esc_textarea(mmgr_get_ticket_price_notice()); ?></textarea>
                        <p class="description">Shown under "Your Ticket Total" for events with a scheduled price increase. Clear the field to restore the default wording.</p>
                    </td>
                </tr>
            </table>
            <p><button type="submit" name="mmgr_save_ticket_notice" class="button button-primary">Save Ticket Notice</button></p>
        </form>

        <hr>
        <h2>Dashboard Ticket Artwork</h2>
        <p>Customize the top and bottom of paid upcoming-event tickets on the member dashboard. Couples show ADMIT TWO; other accounts show ADMIT ONE. Without artwork, a ticket-style edge is used. Use wide images; each scales to the ticket width without cropping.</p>
        <form method="post">
            <?php wp_nonce_field('mmgr_ticket_images', 'mmgr_ticket_images_nonce'); ?>
            <table class="form-table">
                <?php foreach (array('top' => 'Top', 'bottom' => 'Bottom') as $position => $label):
                    $image_id = (int) get_option('mmgr_ticket_' . $position . '_image_id', 0);
                    $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'full') : '';
                    $field_id = 'mmgr_ticket_' . $position . '_image_id';
                ?>
                    <tr class="mmgr-ticket-artwork">
                        <th><?php echo esc_html($label); ?> Ticket Image</th>
                        <td>
                            <input type="hidden" name="<?php echo esc_attr($field_id); ?>" id="<?php echo esc_attr($field_id); ?>" value="<?php echo esc_attr($image_id); ?>">
                            <div class="mmgr-ticket-artwork-preview" style="max-width:320px;margin-bottom:10px;">
                                <?php if ($image_url): ?>
                                    <img src="<?php echo esc_url($image_url); ?>" alt="" style="display:block;max-width:100%;height:auto;">
                                <?php endif; ?>
                            </div>
                            <button type="button" class="button mmgr-ticket-artwork-upload">Upload / Change <?php echo esc_html($label); ?> Image</button>
                            <button type="button" class="button mmgr-ticket-artwork-remove" style="<?php echo $image_id ? '' : 'display:none;'; ?>">Remove</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            <p><button type="submit" name="mmgr_save_ticket_images" class="button button-primary">Save Ticket Artwork</button></p>
        </form>
        <script>
        (function() {
            document.querySelectorAll('.mmgr-ticket-artwork').forEach(function(row) {
                var field = row.querySelector('input');
                var preview = row.querySelector('.mmgr-ticket-artwork-preview');
                var remove = row.querySelector('.mmgr-ticket-artwork-remove');
                var frame;
                row.querySelector('.mmgr-ticket-artwork-upload').addEventListener('click', function() {
                    if (!frame) {
                        frame = wp.media({
                            title: 'Select Ticket Artwork',
                            button: { text: 'Use this image' },
                            multiple: false,
                            library: { type: 'image' }
                        });
                        frame.on('select', function() {
                            var attachment = frame.state().get('selection').first().toJSON();
                            field.value = attachment.id;
                            var img = document.createElement('img');
                            img.src = attachment.url;
                            img.alt = '';
                            img.style.cssText = 'display:block;max-width:100%;height:auto;';
                            preview.replaceChildren(img);
                            remove.style.display = '';
                        });
                    }
                    frame.open();
                });
                remove.addEventListener('click', function() {
                    field.value = '0';
                    preview.replaceChildren();
                    remove.style.display = 'none';
                });
            });
        }());
        </script>

        <hr>
        <h2>📱 PWA App Icon</h2>
        <?php
        $pwa_icon_id  = intval(get_option('mmgr_pwa_icon_id', 0));
        $pwa_icon_url = $pwa_icon_id ? wp_get_attachment_url($pwa_icon_id) : '';
        ?>
        <div style="background:#f9f0ff;padding:20px;border-radius:6px;border-left:4px solid #9b51e0;margin-bottom:20px;">
            <p>Upload a custom icon that will appear on the <strong>PWA install banner</strong> and on members' home screens after installation. Recommended size: <strong>512×512 px PNG</strong>.</p>
            <form method="post">
                <?php wp_nonce_field('mmgr_pwa_icon', 'mmgr_pwa_icon_nonce'); ?>
                <input type="hidden" name="mmgr_pwa_icon_id" id="mmgr_pwa_icon_id" value="<?php echo esc_attr($pwa_icon_id); ?>">
                <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-top:10px;">
                    <div id="mmgr-pwa-icon-preview" style="width:80px;height:80px;border:2px dashed #9b51e0;border-radius:10px;display:flex;align-items:center;justify-content:center;background:#fff;overflow:hidden;flex-shrink:0;">
                        <?php if ($pwa_icon_url): ?>
                            <img src="<?php echo esc_url($pwa_icon_url); ?>" style="width:100%;height:100%;object-fit:cover;" alt="PWA Icon">
                        <?php else: ?>
                            <span style="font-size:32px;">🖼️</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button type="button" id="mmgr-pwa-icon-upload" class="button button-secondary">📤 Upload / Change Icon</button>
                        <?php if ($pwa_icon_id): ?>
                            <button type="button" id="mmgr-pwa-icon-remove" class="button" style="margin-left:8px;color:#d63638;">✕ Remove</button>
                        <?php else: ?>
                            <button type="button" id="mmgr-pwa-icon-remove" class="button" style="margin-left:8px;color:#d63638;display:none;">✕ Remove</button>
                        <?php endif; ?>
                        <p class="description" style="margin-top:6px;">If no custom icon is set, a default purple "M" icon will be generated automatically.</p>
                    </div>
                </div>
                <p style="margin-top:16px;">
                    <button type="submit" name="mmgr_save_pwa_icon" class="button button-primary">💾 Save Icon</button>
                </p>
            </form>
        </div>

        <script>
        (function() {
            var iconIdField  = document.getElementById('mmgr_pwa_icon_id');
            var previewBox   = document.getElementById('mmgr-pwa-icon-preview');
            var uploadBtn    = document.getElementById('mmgr-pwa-icon-upload');
            var removeBtn    = document.getElementById('mmgr-pwa-icon-remove');
            var frame;

            uploadBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (frame) { frame.open(); return; }
                frame = wp.media({
                    title:    'Select PWA App Icon',
                    button:   { text: 'Use this image' },
                    multiple: false,
                    library:  { type: 'image' }
                });
                frame.on('select', function() {
                    var attachment = frame.state().get('selection').first().toJSON();
                    iconIdField.value = attachment.id;
                    var img = document.createElement('img');
                    img.src = attachment.url;
                    img.alt = 'PWA Icon';
                    img.style.cssText = 'width:100%;height:100%;object-fit:cover;';
                    previewBox.innerHTML = '';
                    previewBox.appendChild(img);
                    removeBtn.style.display = '';
                });
                frame.open();
            });

            removeBtn.addEventListener('click', function(e) {
                e.preventDefault();
                iconIdField.value = '0';
                previewBox.innerHTML = '';
                var placeholder = document.createElement('span');
                placeholder.style.fontSize = '32px';
                placeholder.textContent = '🖼️';
                previewBox.appendChild(placeholder);
                removeBtn.style.display = 'none';
            });
        }());
        </script>

        <hr>
        <h2>📱 PWA & Push Notifications</h2>
        <div style="background:#f9f0ff;padding:20px;border-radius:6px;border-left:4px solid #9b51e0;margin-bottom:20px;">
            <p>The member portal is configured as a <strong>Progressive Web App (PWA)</strong>. Members can:</p>
            <ul style="list-style:disc;margin-left:20px;line-height:1.8;">
                <li>Tap <em>"Add to Home Screen"</em> in their mobile browser to install the portal as an app.</li>
                <li>Receive <strong>push notifications</strong> when they get a new message (permission is requested automatically on first visit).</li>
            </ul>
            <?php
            if (function_exists('mmgr_pwa_get_vapid_keys')) {
                $vapid = mmgr_pwa_get_vapid_keys();
                if (!empty($vapid['public'])):
            ?>
            <table class="widefat" style="margin-top:15px;">
                <tr>
                    <th style="width:200px;">VAPID Public Key</th>
                    <td><code style="word-break:break-all;"><?php echo esc_html($vapid['public']); ?></code></td>
                </tr>
                <tr>
                    <th>Service Worker URL</th>
                    <td><code><?php echo esc_html(home_url('/mmgr-sw.js')); ?></code></td>
                </tr>
                <tr>
                    <th>Manifest URL</th>
                    <td><code><?php echo esc_html(home_url('/mmgr-manifest.webmanifest')); ?></code></td>
                </tr>
                <tr>
                    <th>Active Subscriptions</th>
                    <td><?php
                        global $wpdb;
                        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mmgr_push_subscriptions");
                        echo intval($count);
                    ?> device(s) subscribed</td>
                </tr>
            </table>
            <?php else: ?>
            <p style="color:#c00;">⚠️ Could not generate VAPID keys – ensure PHP's OpenSSL extension is enabled.</p>
            <?php
                endif;
            }
            ?>

            <h3 style="margin-top:20px;">🔔 Push Notification — No Third Party Required</h3>
            <p>Push notifications are built directly into this plugin using the <strong>Web Push standard</strong> (VAPID). <strong>No third-party service or subscription is needed.</strong></p>
            <p>Notifications are delivered automatically when a member receives a private message. Here is how to ensure they work correctly:</p>
            <ol style="list-style:decimal;margin-left:20px;line-height:2;">
                <li><strong>HTTPS is required.</strong> Push notifications only work on sites served over <code>https://</code>. Plain <code>http://</code> will not work.</li>
                <li><strong>Member must grant permission.</strong> On their first visit to the member portal a browser prompt will ask for notification permission. If a member previously tapped <em>"Block"</em> they must manually re-enable it:
                    <ul style="list-style:disc;margin-left:20px;">
                        <li><em>Chrome / Android:</em> Site settings → Notifications → Allow</li>
                        <li><em>Safari / iPhone:</em> Settings app → Safari → (site) → Notifications → Allow. Requires iOS 16.4+ and the site must be added to the Home Screen first.</li>
                        <li><em>Firefox:</em> Address bar lock icon → Permissions → Notifications → Allow</li>
                    </ul>
                </li>
                <li><strong>Service worker must register.</strong> Visit <a href="<?php echo esc_url(home_url('/mmgr-sw.js')); ?>" target="_blank"><?php echo esc_html(home_url('/mmgr-sw.js')); ?></a> — it should show JavaScript, not a 404. If you see a 404, go to <em>Settings → Permalinks</em> and click <strong>Save Changes</strong> to flush rewrite rules.</li>
                <li><strong>Active subscriptions above should be &gt; 0</strong> once at least one member has granted permission and visited the portal.</li>
            </ol>
        </div>

        <hr>
        <h2>🧪 Test Email</h2>
        <form method="post" style="background:#f0f8ff;padding:20px;border-radius:6px;">
            <?php wp_nonce_field('mmgr_test_email', 'mmgr_test_email_nonce'); ?>
            <input type="email" name="test_email_address" class="regular-text" placeholder="your-email@example.com" required>
            <button type="submit" name="send_test_email" class="button">📤 Send Test Email</button>
        </form>

        <hr>
        <h2>🔒 Security</h2>
        <div style="background:#fff5f5;padding:20px;border-radius:6px;border-left:4px solid #d63638;margin-bottom:20px;">
            <h3 style="margin-top:0;color:#d63638;">Log Everyone Out</h3>
            <p>Immediately invalidate <strong>all active member sessions</strong>. Every logged-in member will be required to sign in again on their next visit.</p>
            <form method="post" onsubmit="return confirm('Are you sure you want to log out ALL members? This will invalidate every active session immediately.');">
                <?php wp_nonce_field('mmgr_logout_everyone', 'mmgr_logout_everyone_nonce'); ?>
                <button type="submit" name="mmgr_logout_everyone" class="button button-large" style="background:#d63638;border-color:#d63638;color:#fff;">🚪 Log Everyone Out</button>
            </form>
        </div>
    </div>
    <?php
}
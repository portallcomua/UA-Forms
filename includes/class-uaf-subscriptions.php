<?php
/**
 * Double opt-in subscriptions and queued content digests.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Subscriptions {
    const DB_VERSION = '2.1.0';

    /**
     * Register subscription lifecycle hooks and ensure the table exists.
     */
    public static function boot() {
        add_action('init', array(__CLASS__, 'maybe_install'), 15);
        add_action('init', array(__CLASS__, 'handle_actions'), 20);
        add_action('transition_post_status', array(__CLASS__, 'queue_new_content'), 10, 3);
        add_action('uaf_prepare_digest', array(__CLASS__, 'prepare_digest'), 10, 1);
        add_action('uaf_send_digest_batch', array(__CLASS__, 'send_digest_batch'), 10, 2);
        add_action('before_delete_post', array(__CLASS__, 'cleanup_post_queue'));
        add_action('uaf_cleanup_digest_queue', array(__CLASS__, 'cleanup_digest_queue'));
        if (!wp_next_scheduled('uaf_cleanup_digest_queue')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'uaf_cleanup_digest_queue');
        }
    }

    /**
     * Install or upgrade the subscriber table.
     */
    public static function maybe_install() {
        if (get_option('uaf_subscribers_db_version') !== self::DB_VERSION) {
            self::install();
        }
        self::migrate_legacy_subscribers();
    }

    /**
     * Create the subscriber table.
     */
    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $wpdb->prefix . 'uaf_subscribers';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            email varchar(190) NOT NULL,
            form_id bigint(20) unsigned NOT NULL,
            post_type varchar(32) NOT NULL DEFAULT 'post',
            taxonomy varchar(64) NOT NULL DEFAULT 'category',
            term_ids longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            confirm_hash char(64) NOT NULL DEFAULT '',
            unsubscribe_hash char(64) NOT NULL DEFAULT '',
            last_sent_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
            return_url text NULL,
            created_at datetime NOT NULL,
            confirmed_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email_form (email,form_id),
            KEY status_type (status,post_type),
            KEY last_sent_post_id (last_sent_post_id)
        ) {$charset};";
        dbDelta($sql);

        $queue_table = $wpdb->prefix . 'uaf_digest_queue';
        $queue_sql = "CREATE TABLE {$queue_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            subscriber_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            last_error text NULL,
            created_at datetime NOT NULL,
            sent_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY subscriber_post (subscriber_id,post_id),
            KEY post_status (post_id,status,id)
        ) {$charset};";
        dbDelta($queue_sql);

        update_option('uaf_subscribers_db_version', self::DB_VERSION, false);
    }

    /**
     * Import previously confirmed subscribers from the old private CPT.
     */
    private static function migrate_legacy_subscribers() {
        if (get_option('uaf_subscribers_legacy_migrated') === self::DB_VERSION) {
            return;
        }
        $legacy = get_posts(array(
            'post_type' => 'uaf_subscriber',
            'post_status' => 'private',
            'numberposts' => -1,
        ));
        foreach ($legacy as $old) {
            self::import_legacy_subscriber((int) $old->ID);
        }
        update_option('uaf_subscribers_legacy_migrated', self::DB_VERSION, false);
    }

    /**
     * Import one record from the legacy subscriber CPT.
     *
     * @param int $legacy_id Legacy subscriber post ID.
     * @return int
     */
    private static function import_legacy_subscriber($legacy_id) {
        global $wpdb;
        $legacy = get_post(absint($legacy_id));
        if (!$legacy || $legacy->post_type !== 'uaf_subscriber') {
            return 0;
        }

        $email = sanitize_email(get_post_meta($legacy->ID, '_uaf_sub_email', true));
        $status = sanitize_key(get_post_meta($legacy->ID, '_uaf_sub_status', true));
        if (!is_email($email) || !in_array($status, array('pending', 'active', 'unsubscribed'), true)) {
            return 0;
        }

        $table = $wpdb->prefix . 'uaf_subscribers';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM {$table} WHERE email = %s AND form_id = 0 LIMIT 1",
            $email
        ));
        $data = array(
            'email' => $email,
            'form_id' => 0,
            'post_type' => 'post',
            'taxonomy' => 'category',
            'term_ids' => '[]',
            'status' => $status,
            'confirm_hash' => $status === 'pending' ? (string) get_post_meta($legacy->ID, '_uaf_confirm_hash', true) : '',
            'last_sent_post_id' => absint(get_post_meta($legacy->ID, '_uaf_last_sent_post', true)),
            'return_url' => wp_validate_redirect((string) get_post_meta($legacy->ID, '_uaf_return_url', true), home_url('/')),
            'created_at' => $legacy->post_date ?: current_time('mysql'),
            'confirmed_at' => $status === 'active'
                ? (get_post_meta($legacy->ID, '_uaf_confirmed_at', true) ?: current_time('mysql'))
                : null,
        );

        if ($existing) {
            if ($existing->status === 'unsubscribed') {
                $data['status'] = 'unsubscribed';
                $data['confirm_hash'] = '';
            } elseif ($existing->status === 'active' && $status === 'pending') {
                $data['status'] = 'active';
                $data['confirm_hash'] = '';
            }
            $wpdb->update($table, $data, array('id' => (int) $existing->id));
            return (int) $existing->id;
        }

        $wpdb->insert($table, $data);
        $subscriber_id = (int) $wpdb->insert_id;
        if ($subscriber_id) {
            $token = hash_hmac('sha256', 'uaf_unsubscribe_' . $subscriber_id, wp_salt('auth'));
            $wpdb->update($table, array('unsubscribe_hash' => hash('sha256', $token)), array('id' => $subscriber_id));
        }
        return $subscriber_id;
    }

    /**
     * Synchronize a legacy confirmation or unsubscribe action to the new table.
     *
     * @param int    $legacy_id Legacy subscriber post ID.
     * @param string $status New status.
     */
    private static function sync_legacy_subscriber($legacy_id, $status) {
        global $wpdb;
        $legacy = get_post(absint($legacy_id));
        if (!$legacy || $legacy->post_type !== 'uaf_subscriber') {
            return;
        }
        $email = sanitize_email(get_post_meta($legacy->ID, '_uaf_sub_email', true));
        if (!is_email($email)) {
            return;
        }
        $table = $wpdb->prefix . 'uaf_subscribers';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$table} WHERE email = %s AND form_id = 0 LIMIT 1",
            $email
        ));
        if (!$row) {
            self::import_legacy_subscriber($legacy_id);
            return;
        }
        $wpdb->update(
            $table,
            array(
                'status' => $status,
                'confirm_hash' => '',
                'confirmed_at' => $status === 'active' ? current_time('mysql') : null,
            ),
            array('id' => (int) $row->id)
        );
    }

    /**
     * Add or refresh a pending subscription for one form.
     *
     * @param string $email Subscriber email.
     * @param int    $form_id Form ID.
     * @return true|string|WP_Error
     */
    public static function subscribe($email, $form_id) {
        global $wpdb;
        $email = sanitize_email($email);
        $form_id = absint($form_id);
        if (!is_email($email)) {
            return new WP_Error('uaf_invalid_email', uaf_t('Вкажіть коректну email-адресу.', 'Please enter a valid email address.'));
        }

        $settings = UAF_Mailer::get_form_settings($form_id);
        $subscription = $settings['subscription'];
        $post_type = sanitize_key($subscription['post_type']);
        $taxonomy = sanitize_key($subscription['taxonomy']);
        $valid_taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($valid_taxonomies[$post_type]) || $valid_taxonomies[$post_type] !== $taxonomy) {
            return new WP_Error('uaf_invalid_source', uaf_t('Налаштування джерела підписки некоректні.', 'The subscription source settings are invalid.'));
        }
        if (!post_type_exists($post_type) || !taxonomy_exists($taxonomy)) {
            return new WP_Error('uaf_missing_source', uaf_t('Потрібний тип записів або таксономія недоступні.', 'The selected content type or taxonomy is unavailable.'));
        }

        $table = $wpdb->prefix . 'uaf_subscribers';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE email = %s AND form_id = %d LIMIT 1",
            $email,
            $form_id
        ));
        $term_ids = array_values(array_filter(array_map('absint', (array) $subscription['term_ids'])));
        if ($existing && $existing->status === 'active') {
            $updated = $wpdb->update(
                $table,
                array(
                    'post_type' => $post_type,
                    'taxonomy' => $taxonomy,
                    'term_ids' => wp_json_encode($term_ids),
                ),
                array('id' => (int) $existing->id)
            );
            if ($updated === false) {
                return new WP_Error('uaf_subscriber_update', uaf_t('Не вдалося оновити налаштування підписки.', 'Could not update subscription preferences.'));
            }
            return true;
        }

        $confirm_token = wp_generate_password(48, false, false);
        $confirm_hash = hash('sha256', $confirm_token);
        $unsubscribe_hash = '';
        $return_url = wp_validate_redirect(wp_get_referer() ?: home_url('/'), home_url('/'));
        $now = current_time('mysql');

        $row = array(
            'email' => $email,
            'form_id' => $form_id,
            'post_type' => $post_type,
            'taxonomy' => $taxonomy,
            'term_ids' => wp_json_encode($term_ids),
            'status' => 'pending',
            'confirm_hash' => $confirm_hash,
            'unsubscribe_hash' => $unsubscribe_hash,
            'return_url' => $return_url,
            'created_at' => $now,
        );

        if ($existing) {
            $wpdb->update($table, $row, array('id' => (int) $existing->id));
            $subscriber_id = (int) $existing->id;
        } else {
            $wpdb->insert($table, $row);
            $subscriber_id = (int) $wpdb->insert_id;
        }
        if (!$subscriber_id) {
            return new WP_Error('uaf_subscriber_save', uaf_t('Не вдалося зберегти підписку.', 'Could not save the subscription.'));
        }
        $unsubscribe_token = hash_hmac('sha256', 'uaf_unsubscribe_' . $subscriber_id, wp_salt('auth'));
        $wpdb->update($table, array('unsubscribe_hash' => hash('sha256', $unsubscribe_token)), array('id' => $subscriber_id));

        $confirm_url = add_query_arg(array('uaf_confirm' => $confirm_token, 'uaf_sub' => $subscriber_id), home_url('/'));
        $body = '<p>' . esc_html(uaf_t('Підтвердіть підписку, натиснувши посилання:', 'Confirm your subscription by opening this link:')) . '</p>';
        $body .= '<p><a href="' . esc_url($confirm_url) . '">' . esc_html(uaf_t('Підтвердити підписку', 'Confirm subscription')) . '</a></p>';
        $body .= '<p>' . esc_html(uaf_t('Якщо ви не залишали запит, проігноруйте цей лист.', 'If you did not request this, ignore this email.')) . '</p>';
        if (!wp_mail($email, uaf_t('Підтвердіть підписку', 'Confirm your subscription'), $body, array('Content-Type: text/html; charset=UTF-8'))) {
            return new WP_Error('uaf_confirm_mail', uaf_t('Не вдалося надіслати лист підтвердження.', 'Could not send the confirmation email.'));
        }
        return 'pending';
    }

    /**
     * Confirm a subscriber from the double opt-in email.
     */
    public static function confirm_subscriber($subscriber_id, $token) {
        global $wpdb;
        $subscriber_id = absint($subscriber_id);
        $token = sanitize_text_field($token);
        if (!$subscriber_id || !$token) {
            return false;
        }
        $table = $wpdb->prefix . 'uaf_subscribers';
        $subscriber = $wpdb->get_row($wpdb->prepare("SELECT confirm_hash FROM {$table} WHERE id = %d", $subscriber_id));
        if (!$subscriber || empty($subscriber->confirm_hash) || !hash_equals((string) $subscriber->confirm_hash, hash('sha256', $token))) {
            return false;
        }
        return $wpdb->update($table, array(
            'status' => 'active',
            'confirm_hash' => '',
            'confirmed_at' => current_time('mysql'),
        ), array('id' => $subscriber_id)) !== false;
    }

    /**
     * Unsubscribe a subscriber using the signed one-click token.
     */
    public static function unsubscribe_subscriber($subscriber_id, $token) {
        global $wpdb;
        $subscriber_id = absint($subscriber_id);
        $token = sanitize_text_field($token);
        if (!$subscriber_id || !$token) {
            return false;
        }
        $table = $wpdb->prefix . 'uaf_subscribers';
        $subscriber = $wpdb->get_row($wpdb->prepare("SELECT unsubscribe_hash FROM {$table} WHERE id = %d", $subscriber_id));
        if (!$subscriber || empty($subscriber->unsubscribe_hash) || !hash_equals((string) $subscriber->unsubscribe_hash, hash('sha256', $token))) {
            return false;
        }
        return $wpdb->update($table, array('status' => 'unsubscribed'), array('id' => $subscriber_id)) !== false;
    }

    /**
     * Confirm a subscriber created by the legacy CPT-based subscription system.
     */
    public static function confirm_legacy_subscriber($subscriber_id, $token) {
        $subscriber_id = absint($subscriber_id);
        $token = sanitize_text_field($token);
        $legacy = get_post($subscriber_id);
        if (!$legacy || $legacy->post_type !== 'uaf_subscriber' || !$token) {
            return false;
        }
        $expected = (string) get_post_meta($subscriber_id, '_uaf_confirm_hash', true);
        if (!$expected || !hash_equals($expected, hash('sha256', $token))) {
            return false;
        }
        update_post_meta($subscriber_id, '_uaf_sub_status', 'active');
        delete_post_meta($subscriber_id, '_uaf_confirm_hash');
        update_post_meta($subscriber_id, '_uaf_confirmed_at', current_time('mysql'));
        self::sync_legacy_subscriber($subscriber_id, 'active');
        return true;
    }

    /**
     * Unsubscribe a subscriber created by the legacy CPT-based subscription system.
     */
    public static function unsubscribe_legacy_subscriber($subscriber_id, $token) {
        $subscriber_id = absint($subscriber_id);
        $token = sanitize_text_field($token);
        $legacy = get_post($subscriber_id);
        if (!$legacy || $legacy->post_type !== 'uaf_subscriber' || !$token) {
            return false;
        }
        $expected = hash_hmac('sha256', 'uaf_unsubscribe_' . $subscriber_id, wp_salt('auth'));
        if (!hash_equals($expected, $token)) {
            return false;
        }
        update_post_meta($subscriber_id, '_uaf_sub_status', 'unsubscribed');
        self::sync_legacy_subscriber($subscriber_id, 'unsubscribed');
        return true;
    }

    /**
     * Confirm subscriptions or process one-click unsubscribe links.
     */
    public static function handle_actions() {
        global $wpdb;
        $confirm = sanitize_text_field(wp_unslash($_GET['uaf_confirm'] ?? ''));
        $unsubscribe = sanitize_text_field(wp_unslash($_GET['uaf_unsubscribe'] ?? ''));
        $legacy_id = absint(wp_unslash($_GET['uaf_subscriber'] ?? 0));
        if ($legacy_id) {
            $legacy = get_post($legacy_id);
            if ($legacy && $legacy->post_type === 'uaf_subscriber') {
                $legacy_status = 'invalid';
                if ($confirm && self::confirm_legacy_subscriber($legacy_id, $confirm)) {
                    $legacy_status = 'confirmed';
                } elseif ($unsubscribe && self::unsubscribe_legacy_subscriber($legacy_id, $unsubscribe)) {
                    $legacy_status = 'unsubscribed';
                }
                $legacy_return = wp_validate_redirect((string) get_post_meta($legacy_id, '_uaf_return_url', true), home_url('/'));
                wp_safe_redirect(add_query_arg('uaf_subscription', $legacy_status, remove_query_arg(array('uaf_confirm','uaf_unsubscribe','uaf_subscriber','uaf_subscription'), $legacy_return)));
                exit;
            }
        }
        if (!$confirm && !$unsubscribe) {
            return;
        }

        $id = absint(wp_unslash($_GET['uaf_sub'] ?? 0));
        if (!$id) {
            return;
        }
        $table = $wpdb->prefix . 'uaf_subscribers';
        $subscriber = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        if (!$subscriber) {
            return;
        }

        $status = 'invalid';
        if ($confirm && self::confirm_subscriber($id, $confirm)) {
            $status = 'confirmed';
        } elseif ($unsubscribe && self::unsubscribe_subscriber($id, $unsubscribe)) {
            $status = 'unsubscribed';
        }

        $return_url = $subscriber->return_url ? wp_validate_redirect($subscriber->return_url, home_url('/')) : home_url('/');
        $return_url = remove_query_arg(array('uaf_confirm', 'uaf_unsubscribe', 'uaf_sub', 'uaf_subscription'), $return_url);
        wp_safe_redirect(add_query_arg('uaf_subscription', $status, $return_url));
        exit;
    }

    /**
     * Queue first publication after a delay so imports can finish assigning terms.
     *
     * @param string  $new_status New status.
     * @param string  $old_status Old status.
     * @param WP_Post $post Post.
     */
    public static function queue_new_content($new_status, $old_status, $post) {
        if (!($post instanceof WP_Post) || wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
            return;
        }

        global $wpdb;
        $post_id = (int) $post->ID;
        $queue_table = $wpdb->prefix . 'uaf_digest_queue';

        if ($new_status !== 'publish') {
            if ($old_status === 'publish') {
                $sent = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND status = 'sent'",
                    $post_id
                ));
                if ($sent > 0) {
                    $wpdb->update(
                        $queue_table,
                        array('status' => 'cancelled'),
                        array('post_id' => $post_id, 'status' => 'pending')
                    );
                } else {
                    $wpdb->delete($queue_table, array('post_id' => $post_id), array('%d'));
                    delete_post_meta($post_id, '_uaf_notified');
                }
            }
            return;
        }

        if ($old_status === 'publish') {
            return;
        }

        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($taxonomies[$post->post_type])) {
            return;
        }

        if (get_post_meta($post_id, '_uaf_notified', true)) {
            $cancelled = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND status = 'cancelled'",
                $post_id
            ));
            if ($cancelled > 0 && !wp_next_scheduled('uaf_prepare_digest', array($post_id))) {
                $wpdb->update(
                    $queue_table,
                    array('status' => 'pending', 'attempts' => 0, 'last_error' => ''),
                    array('post_id' => $post_id, 'status' => 'cancelled')
                );
                wp_schedule_single_event(time() + 60, 'uaf_prepare_digest', array($post_id));
            }
            return;
        }

        if (!wp_next_scheduled('uaf_prepare_digest', array($post_id))) {
            $scheduled = wp_schedule_single_event(time() + 60, 'uaf_prepare_digest', array($post_id));
            if ($scheduled) {
                update_post_meta($post_id, '_uaf_notified', 1);
            }
        }
    }

    /**
     * Start the batched digest after the content's categories have settled.
     *
     * @param int $post_id Published post ID.
     */
    public static function prepare_digest($post_id) {
        global $wpdb;
        $post_id = absint($post_id);
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }

        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($taxonomies[$post->post_type])) {
            return;
        }
        $taxonomy = $taxonomies[$post->post_type];
        if (!taxonomy_exists($taxonomy)) {
            return;
        }

        $post_terms = wp_get_post_terms($post_id, $taxonomy, array('fields' => 'ids'));
        if (is_wp_error($post_terms)) {
            return;
        }
        $post_terms = array_map('intval', $post_terms);

        $subscribers_table = $wpdb->prefix . 'uaf_subscribers';
        $queue_table = $wpdb->prefix . 'uaf_digest_queue';
        $last_subscriber_id = 0;
        do {
            $subscribers = $wpdb->get_results($wpdb->prepare(
                "SELECT id, term_ids FROM {$subscribers_table}
                 WHERE status = 'active' AND post_type = %s AND last_sent_post_id <> %d AND id > %d
                 ORDER BY id ASC LIMIT 200",
                $post->post_type,
                $post_id,
                $last_subscriber_id
            ));

            foreach ((array) $subscribers as $subscriber) {
                $selected_terms = json_decode((string) $subscriber->term_ids, true);
                $selected_terms = is_array($selected_terms) ? array_map('intval', $selected_terms) : array();
                if ($selected_terms && !array_intersect($selected_terms, $post_terms)) {
                    continue;
                }
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$queue_table} (post_id, subscriber_id, status, attempts, created_at) VALUES (%d, %d, 'pending', 0, %s)",
                    $post_id,
                    (int) $subscriber->id,
                    current_time('mysql')
                ));
            }

            if ($subscribers) {
                $last_subscriber = end($subscribers);
                $last_subscriber_id = (int) $last_subscriber->id;
            }
        } while (count((array) $subscribers) === 200);

        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND status = 'pending' AND attempts < 3",
            $post_id
        ));
        if ($pending && !wp_next_scheduled('uaf_send_digest_batch', array($post_id, 0))) {
            wp_schedule_single_event(time() + 5, 'uaf_send_digest_batch', array($post_id, 0));
        }
    }

    /**
     * Send at most 50 notifications and schedule the next batch.
     *
     * @param int $post_id Content ID.
     * @param int $last_id Last processed subscriber ID.
     */
    public static function send_digest_batch($post_id, $last_id = 0) {
        global $wpdb;
        $post_id = absint($post_id);
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }

        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($taxonomies[$post->post_type])) {
            return;
        }

        $queue_table = $wpdb->prefix . 'uaf_digest_queue';
        $subscribers_table = $wpdb->prefix . 'uaf_subscribers';
        $wpdb->query($wpdb->prepare(
            "UPDATE {$queue_table} q LEFT JOIN {$subscribers_table} s ON s.id = q.subscriber_id
             SET q.status = 'cancelled'
             WHERE q.post_id = %d AND q.status = 'pending' AND (s.id IS NULL OR s.status <> 'active')",
            $post_id
        ));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT q.id AS queue_id, q.subscriber_id, q.attempts, s.email
             FROM {$queue_table} q
             INNER JOIN {$subscribers_table} s ON s.id = q.subscriber_id
             WHERE q.post_id = %d AND q.status = 'pending' AND q.attempts < 3 AND s.status = 'active'
             ORDER BY q.attempts ASC, q.id ASC
             LIMIT 50",
            $post_id
        ));

        if ($rows) {
            $title = get_the_title($post_id);
            $excerpt = wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: $post->post_content)), 45, '…');
            $price = '';
            if ($post->post_type === 'product' && function_exists('wc_get_product')) {
                $product = wc_get_product($post_id);
                if ($product) {
                    $price = $product->get_price_html();
                }
            }
            $content_url = get_permalink($post_id);

            foreach ($rows as $row) {
                $token = hash_hmac('sha256', 'uaf_unsubscribe_' . (int) $row->subscriber_id, wp_salt('auth'));
                $unsubscribe_url = add_query_arg(array(
                    'uaf_unsubscribe' => $token,
                    'uaf_sub' => (int) $row->subscriber_id,
                ), home_url('/'));

                $body = '<h2>' . esc_html($title) . '</h2>';
                if ($price !== '') {
                    $body .= '<p>' . wp_kses_post($price) . '</p>';
                }
                $body .= '<p>' . esc_html($excerpt) . '</p>';
                $body .= '<p><a href="' . esc_url($content_url) . '">' . esc_html(uaf_t('Читати далі', 'Read more')) . '</a></p>';
                $body .= '<p><a href="' . esc_url($unsubscribe_url) . '">' . esc_html(uaf_t('Відписатися від розсилки', 'Unsubscribe')) . '</a></p>';

                $attempts = (int) $row->attempts + 1;
                $sent = wp_mail($row->email, $title, $body, array('Content-Type: text/html; charset=UTF-8'));
                $wpdb->update(
                    $queue_table,
                    array(
                        'status' => $sent ? 'sent' : ($attempts >= 3 ? 'failed' : 'pending'),
                        'attempts' => $attempts,
                        'last_error' => $sent ? '' : 'wp_mail returned false',
                        'sent_at' => $sent ? current_time('mysql') : null,
                    ),
                    array('id' => (int) $row->queue_id)
                );

                if ($sent) {
                    $wpdb->update(
                        $subscribers_table,
                        array('last_sent_post_id' => $post_id),
                        array('id' => (int) $row->subscriber_id)
                    );
                }
            }
        }

        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND status = 'pending' AND attempts < 3",
            $post_id
        ));
        if ($pending && !wp_next_scheduled('uaf_send_digest_batch', array($post_id, 0))) {
            wp_schedule_single_event(time() + 15, 'uaf_send_digest_batch', array($post_id, 0));
        }
    }

    /**
     * Remove completed queue records older than 90 days.
     */
    public static function cleanup_digest_queue() {
        global $wpdb;
        $table = $wpdb->prefix . 'uaf_digest_queue';
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp', true) - (90 * DAY_IN_SECONDS));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE status IN ('sent', 'failed', 'cancelled') AND created_at < %s",
            $cutoff
        ));
    }

    /**
     * Remove queued notifications when their content is permanently deleted.
     *
     * @param int $post_id Deleted post ID.
     */
    public static function cleanup_post_queue($post_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'uaf_digest_queue';
        $wpdb->delete($table, array('post_id' => absint($post_id)), array('%d'));
    }

    /**
     * Fetch subscriber rows for the admin screen.
     *
     * @param int $limit Number of rows.
     * @param int $offset Offset.
     * @return array
     */
    public static function get_subscribers($limit = 50, $offset = 0) {
        global $wpdb;
        $table = $wpdb->prefix . 'uaf_subscribers';
        $limit = min(200, max(1, absint($limit)));
        $offset = absint($offset);
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        ));
    }
}

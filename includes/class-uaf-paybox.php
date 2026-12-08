<?php
/**
 * UA Project Manager Pay Box bridge for the Pro distribution.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_PayBox {
    const SERVICE = 'ua-forms';
    const SERVICE_CACHE = 'uaf_paybox_service_cache';
    const STATUS_CACHE = 'uaf_paybox_status_cache';

    public static function boot() {
        add_action('init', array(__CLASS__, 'register_local_service'), 30);
        add_action('admin_post_uaf_paybox_save_email', array(__CLASS__, 'save_email'));
        add_action('admin_post_uaf_paybox_refresh', array(__CLASS__, 'refresh'));
    }

    public static function register_local_service() {
        if (!is_admin() || !function_exists('UAPM\\PayBox\upb_register_service')) {
            return;
        }
        if (get_transient('uaf_paybox_local_service_registered')) {
            return;
        }
        try {
            $service_id = function_exists('UAPM\\PayBox\upb_service_id')
                ? (int) \UAPM\PayBox\upb_service_id(self::SERVICE)
                : 0;
            if (!$service_id) {
                $service_id = (int) \UAPM\PayBox\upb_register_service(self::SERVICE, 'UA Forms', array(
                    'description' => 'UA Forms Pro — premium distribution and updates.',
                    'enabled' => 1,
                ));
            }
            if ($service_id) {
                set_transient('uaf_paybox_local_service_registered', 1, 12 * HOUR_IN_SECONDS);
            }
        } catch (Throwable $error) {
            // Retry on a later admin request if the central service is not ready.
        }
    }

    private static function service_cache_key() {
        return self::SERVICE_CACHE . '_' . md5(self::hub_url() . '|' . self::account_email() . '|' . get_locale());
    }

    private static function status_cache_key() {
        return self::STATUS_CACHE . '_' . md5(self::hub_url() . '|' . strtolower(self::account_email()) . '|' . self::site_domain());
    }

    private static function hub_url() {
        $settings = UAF_Integrations::settings();
        $hub = untrailingslashit(esc_url_raw($settings['uapm_hub_url'] ?? 'https://uaserver.pp.ua'));
        return $hub && wp_http_validate_url($hub) ? $hub : 'https://uaserver.pp.ua';
    }

    private static function account_email() {
        $email = sanitize_email(get_option('uaf_paybox_email', get_option('admin_email')));
        return is_email($email) ? $email : sanitize_email(get_option('admin_email'));
    }

    private static function site_domain() {
        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        return strtolower(trim((string) $host));
    }

    private static function request($endpoint, $args = array(), $method = 'GET') {
        $url = self::hub_url() . '/wp-json/upb/v1/' . trim($endpoint, '/');
        $url = add_query_arg($method === 'GET' ? $args : array(), $url);
        $response = wp_safe_remote_request($url, array(
            'method' => $method,
            'timeout' => 8,
            'redirection' => 2,
            'headers' => array('Accept' => 'application/json'),
            'body' => $method === 'GET' ? array() : $args,
        ));
        if (is_wp_error($response)) {
            return new WP_Error('uaf_paybox_connection', uaf_t(
                'Не вдалося з’єднатися з UA Project Manager Pay Box.',
                'Could not connect to UA Project Manager Pay Box.'
            ));
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $message = is_array($data) && !empty($data['message']) ? sanitize_text_field($data['message']) : uaf_t(
                'Pay Box повернув некоректну відповідь.',
                'Pay Box returned an invalid response.'
            );
            return new WP_Error('uaf_paybox_response', $message);
        }
        return $data;
    }

    public static function service($refresh = false) {
        $cache_key = self::service_cache_key();
        $cached = get_transient($cache_key);
        if (!$refresh && is_array($cached)) {
            return $cached;
        }
        $data = self::request('service', array(
            'service' => self::SERVICE,
            'email' => self::account_email(),
            'locale' => get_locale(),
        ));
        if (is_wp_error($data)) {
            return $data;
        }
        if (empty($data['id']) || empty($data['slug']) || $data['slug'] !== self::SERVICE) {
            return new WP_Error('uaf_paybox_service_missing', uaf_t(
                'Послугу UA Forms не знайдено в UA Project Manager → Pay Box.',
                'The UA Forms service was not found in UA Project Manager → Pay Box.'
            ));
        }
        set_transient($cache_key, $data, 15 * MINUTE_IN_SECONDS);
        return $data;
    }

    public static function status($refresh = false) {
        $email = self::account_email();
        $domain = self::site_domain();
        $cache_key = self::status_cache_key();
        $cached = get_transient($cache_key);
        if (!$refresh && is_array($cached)) {
            return $cached;
        }
        $data = self::request('status', array(
            'service' => self::SERVICE,
            'email' => $email,
            'domain' => $domain,
        ));
        if (is_wp_error($data)) {
            return $data;
        }
        if (!array_key_exists('premium', $data) || !array_key_exists('state', $data)) {
            return new WP_Error('uaf_paybox_status_invalid', uaf_t(
                'Pay Box повернув некоректний статус ліцензії.',
                'Pay Box returned an invalid license status.'
            ));
        }
        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    public static function save_email() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        check_admin_referer('uaf_paybox_save_email');
        $email = sanitize_email(wp_unslash($_POST['paybox_email'] ?? ''));
        if (!is_email($email)) {
            wp_safe_redirect(add_query_arg('uaf_paybox', 'invalid_email', admin_url('admin.php?page=uaf-settings')));
            exit;
        }
        update_option('uaf_paybox_email', $email, false);
        delete_transient(self::service_cache_key());
        delete_transient(self::status_cache_key());
        wp_safe_redirect(add_query_arg('uaf_paybox', 'email_saved', admin_url('admin.php?page=uaf-settings')));
        exit;
    }

    public static function refresh() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        check_admin_referer('uaf_paybox_refresh');
        delete_transient(self::service_cache_key());
        delete_transient(self::status_cache_key());
        $service = self::service(true);
        $status = self::status(true);
        $result = is_wp_error($service) || is_wp_error($status) ? 'error' : 'refreshed';
        wp_safe_redirect(add_query_arg('uaf_paybox', $result, admin_url('admin.php?page=uaf-settings')));
        exit;
    }

    public static function render_settings() {
        $service = self::service();
        $status = is_wp_error($service) ? $service : self::status();
        $is_premium = !is_wp_error($status) && !empty($status['premium']);
        $email = self::account_email();
        echo '<hr><h2>' . esc_html(uaf_t('UA Project Manager Pay Box — UA Forms Pro', 'UA Project Manager Pay Box — UA Forms Pro')) . '</h2>';
        echo '<p>' . esc_html(uaf_t(
            'Оплата та налаштування Freemius централізовані в UA Project Manager → Pay Box. Ключі SDK або ліцензії в UA Forms не вводяться.',
            'Freemius payments and configuration are managed centrally in UA Project Manager → Pay Box. No SDK or license key is entered in UA Forms.'
        )) . '</p>';
        $notice = sanitize_key(wp_unslash($_GET['uaf_paybox'] ?? ''));
        $notices = array(
            'email_saved' => array('success', uaf_t('Email покупця збережено.', 'Purchaser email saved.')),
            'refreshed' => array('success', uaf_t('Дані та статус Pay Box оновлено.', 'Pay Box data and status refreshed.')),
            'invalid_email' => array('error', uaf_t('Вкажіть коректний email.', 'Enter a valid email address.')),
            'error' => array('error', uaf_t('Не вдалося оновити дані Pay Box. Перевірте підключення.', 'Could not refresh Pay Box data. Check the connection.')),
        );
        if (isset($notices[$notice])) {
            echo '<div class="notice notice-' . esc_attr($notices[$notice][0]) . ' inline"><p>' . esc_html($notices[$notice][1]) . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('uaf_paybox_save_email');
        echo '<input type="hidden" name="action" value="uaf_paybox_save_email">';
        echo '<label for="uaf-paybox-email"><strong>' . esc_html(uaf_t('Email покупця / Freemius', 'Purchaser / Freemius email')) . '</strong></label> ';
        echo '<input id="uaf-paybox-email" type="email" name="paybox_email" class="regular-text" value="' . esc_attr($email) . '" required> ';
        submit_button(uaf_t('Зберегти email', 'Save email'), 'secondary', 'submit', false);
        echo '</form>';

        if (is_wp_error($service)) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html($service->get_error_message()) . '</p></div>';
        } elseif (empty($service['enabled'])) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(uaf_t(
                'Послуга UA Forms у Pay Box вимкнена. Перевірте її налаштування в центральному кабінеті.',
                'The UA Forms service is disabled in Pay Box. Check its settings in the central dashboard.'
            )) . '</p></div>';
        } else {
            if (is_wp_error($status)) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html($status->get_error_message()) . '</p></div>';
            } elseif (!empty($status['premium'])) {
                $label = !empty($status['lifetime'])
                    ? uaf_t('PRO активний безстроково.', 'Pro is active for lifetime.')
                    : sprintf(uaf_t('PRO активний. Залишилося днів: %d.', 'Pro is active. Days remaining: %d.'), absint($status['days_left'] ?? 0));
                echo '<div class="notice notice-success inline"><p><strong>' . esc_html($label) . '</strong></p></div>';
            } else {
                echo '<div class="notice notice-info inline"><p>' . esc_html(uaf_t(
                    'Для цього email або домену активної ліцензії PRO не знайдено.',
                    'No active Pro license was found for this email or domain.'
                )) . '</p></div>';
            }

            if (!empty($service['price'])) {
                echo '<p><strong>' . esc_html(uaf_t('Вартість:', 'Price:')) . '</strong> ' . esc_html($service['price']) . '</p>';
            }
            if (!is_wp_error($status) && !$is_premium && !empty($service['checkout_url'])) {
                echo '<p><a class="button button-primary" href="' . esc_url($service['checkout_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaf_t('Придбати UA Forms PRO через Freemius', 'Buy UA Forms Pro with Freemius')) . '</a></p>';
            }
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('uaf_paybox_refresh');
        echo '<input type="hidden" name="action" value="uaf_paybox_refresh">';
        submit_button(uaf_t('Оновити статус і ціну з Pay Box', 'Refresh status and price from Pay Box'), 'secondary', 'submit', false);
        echo '</form>';
    }
}

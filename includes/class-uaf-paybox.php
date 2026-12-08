<?php
/**
 * UA Project Manager Pay Box bridge for UA Forms Pro.
 *
 * Freemius credentials and payment configuration stay in UA Project Manager.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_PayBox {
    const SERVICE = 'ua-forms';
    const SERVICE_CACHE = 'uaf_paybox_service_cache';
    const STATUS_CACHE = 'uaf_paybox_status_cache';
    const PRIVAT_REQUEST = 'uaf_paybox_privat_request';

    public static function boot() {
        add_action('init', array(__CLASS__, 'register_local_service'), 30);
        add_action('admin_post_uaf_paybox_privat_start', array(__CLASS__, 'start_privat_payment'));
        add_action('admin_post_uaf_paybox_save_email', array(__CLASS__, 'save_account_email'));
        add_action('admin_post_uaf_paybox_refresh_status', array(__CLASS__, 'refresh_status'));
    }

    private static function settings() {
        return UAF_Integrations::settings();
    }

    private static function local_api_available() {
        return function_exists('UAPM\\PayBox\\upb_service_id')
            && class_exists('\\UAPM\\PayBox\\UPB_Rest');
    }

    private static function uses_local_api() {
        $settings = self::settings();
        $mode = sanitize_key($settings['uapm_mode'] ?? 'auto');

        if (!in_array($mode, array('auto', 'local'), true)) {
            return false;
        }

        return self::local_api_available();
    }

    private static function hub_url() {
        if (self::uses_local_api()) {
            return untrailingslashit(home_url('/'));
        }

        $settings = self::settings();
        $hub = untrailingslashit(esc_url_raw($settings['uapm_hub_url'] ?? 'https://uaserver.pp.ua'));
        return $hub && wp_http_validate_url($hub) ? $hub : 'https://uaserver.pp.ua';
    }

    private static function account_email() {
        $saved_email = sanitize_email(get_option('uaf_paybox_account_email', ''));
        if (is_email($saved_email)) {
            return $saved_email;
        }

        // Keep the entitlement identity stable across administrators and WP-Cron requests.
        $email = sanitize_email(get_option('admin_email'));
        return is_email($email) ? $email : '';
    }

    private static function site_domain() {
        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $host = strtolower(trim((string) $host));
        return preg_replace('/^www\\./', '', $host);
    }

    private static function service_cache_key() {
        return self::SERVICE_CACHE . '_' . md5(self::hub_url() . '|' . self::account_email() . '|' . get_locale());
    }

    private static function status_cache_key() {
        return self::STATUS_CACHE . '_' . md5(
            self::hub_url() . '|' . strtolower(self::account_email()) . '|' . self::site_domain()
        );
    }

    public static function register_local_service() {
        if (!is_admin() || !self::uses_local_api()) {
            return;
        }

        if (get_transient('uaf_paybox_local_service_registered')) {
            return;
        }

        try {
            $service_id = (int) \UAPM\PayBox\upb_service_id(self::SERVICE);
            if (!$service_id) {
                $service_id = (int) \UAPM\PayBox\upb_register_service(
                    self::SERVICE,
                    'UA Forms',
                    array(
                        'description' => 'UA Forms Pro — premium features and updates.',
                        'enabled' => 1,
                    )
                );
            }

            if ($service_id) {
                set_transient('uaf_paybox_local_service_registered', 1, 12 * HOUR_IN_SECONDS);
                delete_transient(self::service_cache_key());
            }
        } catch (Throwable $error) {
            // A later admin request retries registration when Pay Box becomes available.
        }
    }

    private static function local_request($endpoint, $args, $method) {
        if (!self::local_api_available()) {
            return new WP_Error(
                'uaf_paybox_local_unavailable',
                uaf_t('Локальний UA Project Manager Pay Box недоступний.', 'The local UA Project Manager Pay Box is unavailable.')
            );
        }

        $routes = array(
            'service' => 'service',
            'status' => 'status',
            'privat/request' => 'privat_request',
        );

        if (!isset($routes[$endpoint])) {
            return new WP_Error('uaf_paybox_route', 'Unsupported Pay Box route.');
        }

        $request = new WP_REST_Request($method, '/upb/v1/' . $endpoint);
        if ($method === 'GET') {
            $request->set_query_params($args);
        } else {
            $request->set_body_params($args);
        }

        $response = call_user_func(
            array('\\UAPM\\PayBox\\UPB_Rest', $routes[$endpoint]),
            $request
        );

        if (is_wp_error($response)) {
            return $response;
        }

        if ($response instanceof WP_REST_Response) {
            $data = $response->get_data();
            if ($response->get_status() < 200 || $response->get_status() >= 300) {
                $message = is_array($data) && !empty($data['message'])
                    ? sanitize_text_field($data['message'])
                    : uaf_t('Pay Box не зміг обробити запит.', 'Pay Box could not process the request.');
                return new WP_Error('uaf_paybox_response', $message);
            }
            return is_array($data) ? $data : array();
        }

        return is_array($response) ? $response : new WP_Error(
            'uaf_paybox_response',
            uaf_t('Pay Box повернув некоректну відповідь.', 'Pay Box returned an invalid response.')
        );
    }

    private static function request($endpoint, $args = array(), $method = 'GET') {
        $settings = self::settings();
        $mode = sanitize_key($settings['uapm_mode'] ?? 'auto');

        if ($mode === 'local' && !self::local_api_available()) {
            return new WP_Error(
                'uaf_paybox_local_unavailable',
                uaf_t('UA Project Manager не активований на цьому сайті.', 'UA Project Manager is not active on this site.')
            );
        }

        if (self::uses_local_api()) {
            return self::local_request($endpoint, $args, $method);
        }

        $url = self::hub_url() . '/wp-json/upb/v1/' . trim($endpoint, '/');
        if ($method === 'GET') {
            $url = add_query_arg($args, $url);
        }

        $response = wp_safe_remote_request($url, array(
            'method' => $method,
            'timeout' => 12,
            'redirection' => 2,
            'headers' => array('Accept' => 'application/json'),
            'body' => $method === 'GET' ? array() : $args,
        ));

        if (is_wp_error($response)) {
            return new WP_Error(
                'uaf_paybox_connection',
                uaf_t('Не вдалося з’єднатися з UA Project Manager Pay Box.', 'Could not connect to UA Project Manager Pay Box.')
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $message = is_array($data) && !empty($data['message'])
                ? sanitize_text_field($data['message'])
                : uaf_t('Pay Box повернув некоректну відповідь.', 'Pay Box returned an invalid response.');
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

        $args = array(
            'service' => self::SERVICE,
            'email' => self::account_email(),
            'locale' => get_locale(),
        );

        $data = self::request('service', $args, 'GET');
        if (is_wp_error($data)) {
            return $data;
        }

        if (empty($data['id']) || empty($data['slug']) || $data['slug'] !== self::SERVICE) {
            return new WP_Error(
                'uaf_paybox_service_missing',
                uaf_t('Послугу UA Forms не знайдено в UA Project Manager → Pay Box.', 'The UA Forms service was not found in UA Project Manager → Pay Box.')
            );
        }

        set_transient($cache_key, $data, 15 * MINUTE_IN_SECONDS);
        return $data;
    }

    public static function status($refresh = false) {
        $cache_key = self::status_cache_key();
        $cached = get_transient($cache_key);
        if (!$refresh && is_array($cached)) {
            return $cached;
        }

        $data = self::request('status', array(
            'service' => self::SERVICE,
            'email' => self::account_email(),
            'domain' => self::site_domain(),
        ), 'GET');

        if (is_wp_error($data)) {
            return $data;
        }

        if (!array_key_exists('premium', $data) || !array_key_exists('state', $data)) {
            return new WP_Error(
                'uaf_paybox_status_invalid',
                uaf_t('Pay Box повернув некоректний статус PRO.', 'Pay Box returned an invalid Pro status.')
            );
        }

        if (!empty($data['premium'])) {
            $account_email = self::account_email();
            if (is_email($account_email) && get_option('uaf_paybox_account_email') !== $account_email) {
                update_option('uaf_paybox_account_email', $account_email, false);
            }
        }

        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    /**
     * Check whether this site has an active UA Forms Pro entitlement.
     *
     * @param bool $refresh Force a fresh Pay Box status request.
     * @return bool
     */
    public static function is_premium($refresh = false) {
        $status = self::status($refresh);
        return !is_wp_error($status) && !empty($status['premium']);
    }

    /**
     * Save the Freemius purchaser email used by Pay Box entitlement checks.
     */
    public static function save_account_email() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        check_admin_referer('uaf_paybox_save_email');
        $email = sanitize_email(wp_unslash($_POST['account_email'] ?? ''));
        if (!is_email($email)) {
            self::redirect_payment_state('email_invalid');
        }
        $old_status_key = self::status_cache_key();
        $old_service_key = self::service_cache_key();
        update_option('uaf_paybox_account_email', $email, false);
        delete_transient($old_status_key);
        delete_transient($old_service_key);
        self::redirect_payment_state('email_saved');
    }

    /**
     * Force a fresh entitlement lookup after a Freemius checkout or account change.
     */
    public static function refresh_status() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        check_admin_referer('uaf_paybox_refresh_status');
        $status = self::status(true);
        self::redirect_payment_state(is_wp_error($status) ? 'refresh_failed' : 'refreshed');
    }

    public static function start_privat_payment() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }

        check_admin_referer('uaf_paybox_privat_start');

        $service = self::service(true);
        if (is_wp_error($service) || empty($service['privat_enabled'])) {
            self::redirect_payment_state('unavailable');
        }

        $identity_mode = ($service['privat_identity'] ?? 'email') === 'domain' ? 'domain' : 'email';
        $identity = $identity_mode === 'domain' ? self::site_domain() : self::account_email();

        $args = array(
            'service' => self::SERVICE,
            'identity' => $identity,
            'email' => self::account_email(),
        );

        if (!empty($service['privat_block_russian'])) {
            $args['crimea'] = sanitize_text_field(wp_unslash($_POST['crimea'] ?? ''));
        }

        $result = self::request('privat/request', $args, 'POST');
        if (is_wp_error($result) || empty($result['ok']) || empty($result['payment_url'])) {
            self::redirect_payment_state('unavailable');
        }

        $user_id = get_current_user_id();
        set_transient(
            self::PRIVAT_REQUEST . '_' . $user_id,
            array(
                'payment_url' => esc_url_raw($result['payment_url']),
                'payee' => sanitize_text_field($result['payee'] ?? ''),
                'details' => sanitize_textarea_field($result['details'] ?? ''),
                'comment' => sanitize_text_field($result['comment'] ?? ''),
                'notice' => sanitize_text_field($result['notice'] ?? ''),
                'term_label' => sanitize_text_field($result['term_label'] ?? ''),
                'created_at' => time(),
            ),
            30 * MINUTE_IN_SECONDS
        );

        // Pay Box activates the Pro entitlement when the Privat Envelope request is created.
        delete_transient(self::status_cache_key());
        self::status(true);

        self::redirect_payment_state('privat_ready');
    }

    private static function redirect_payment_state($state) {
        wp_safe_redirect(add_query_arg(
            'uaf_paybox',
            sanitize_key($state),
            admin_url('admin.php?page=uaf-settings')
        ));
        exit;
    }

    private static function render_privat_request() {
        $request = get_transient(self::PRIVAT_REQUEST . '_' . get_current_user_id());
        if (!is_array($request)) {
            return;
        }

        echo '<div class="notice notice-info inline"><p>' . esc_html($request['notice'] ?? uaf_t('Заявку на оплату створено.', 'Payment request created.')) . '</p>';
        if (!empty($request['payee'])) {
            echo '<p><strong>' . esc_html(uaf_t('Отримувач:', 'Payee:')) . '</strong> ' . esc_html($request['payee']) . '</p>';
        }
        if (!empty($request['details'])) {
            echo '<p><strong>' . esc_html(uaf_t('Реквізити:', 'Payment details:')) . '</strong> ' . esc_html($request['details']) . '</p>';
        }
        if (!empty($request['comment'])) {
            echo '<p><strong>' . esc_html(uaf_t('Коментар до переказу:', 'Payment comment:')) . '</strong> <code>' . esc_html($request['comment']) . '</code></p>';
        }
        if (!empty($request['term_label'])) {
            echo '<p>' . esc_html(sprintf(uaf_t('Термін PRO: %s', 'Pro term: %s'), $request['term_label'])) . '</p>';
        }
        if (!empty($request['payment_url'])) {
            echo '<p><a class="button button-primary" href="' . esc_url($request['payment_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaf_t('Відкрити Приват Конверт', 'Open Privat Envelope')) . '</a></p>';
        }
        echo '</div>';
    }

    public static function render_settings() {
        $account_email = self::account_email();
        $notice = sanitize_key(wp_unslash($_GET['uaf_paybox'] ?? ''));

        echo '<hr><h2>' . esc_html(uaf_t('UA Forms PRO', 'UA Forms Pro')) . '</h2>';
        if ($notice === 'email_saved') {
            echo '<div class="notice notice-success inline"><p>' . esc_html(uaf_t('Email облікового запису збережено.', 'Account email saved.')) . '</p></div>';
        } elseif ($notice === 'email_invalid') {
            echo '<div class="notice notice-error inline"><p>' . esc_html(uaf_t('Вкажіть коректний email облікового запису Freemius.', 'Enter a valid Freemius account email.')) . '</p></div>';
        } elseif ($notice === 'refreshed') {
            echo '<div class="notice notice-success inline"><p>' . esc_html(uaf_t('Статус PRO оновлено з Pay Box.', 'Pro status refreshed from Pay Box.')) . '</p></div>';
        } elseif ($notice === 'refresh_failed') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(uaf_t('Не вдалося оновити статус PRO. Перевірте підключення до Pay Box.', 'Could not refresh Pro status. Check the Pay Box connection.')) . '</p></div>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="uaf-paybox-account-form">';
        wp_nonce_field('uaf_paybox_save_email');
        echo '<input type="hidden" name="action" value="uaf_paybox_save_email">';
        echo '<p><label for="uaf-paybox-account-email"><strong>' . esc_html(uaf_t('Email облікового запису Freemius', 'Freemius account email')) . '</strong></label><br>';
        echo '<input id="uaf-paybox-account-email" class="regular-text" type="email" name="account_email" value="' . esc_attr($account_email) . '" required></p>';
        echo '<p class="description">' . esc_html(uaf_t('Використовується для перевірки покупки PRO. Має збігатися з email покупця у Freemius або з дозволеним email у Pay Box.', 'Used to verify the Pro purchase. It must match the purchaser email in Freemius or an email allowlisted in Pay Box.')) . '</p>';
        submit_button(uaf_t('Зберегти email', 'Save email'), 'secondary', 'submit', false);
        echo '</form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="uaf-paybox-refresh-form">';
        wp_nonce_field('uaf_paybox_refresh_status');
        echo '<input type="hidden" name="action" value="uaf_paybox_refresh_status">';
        submit_button(uaf_t('Оновити статус PRO', 'Refresh Pro status'), 'secondary', 'submit', false);
        echo '</form>';

        $service = self::service();
        if (is_wp_error($service)) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html($service->get_error_message()) . ' <a href="' . esc_url(UAF_URL_UAPM) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaf_t('Відкрити UA Project Manager', 'Open UA Project Manager')) . '</a></p></div>';
            return;
        }
        if (empty($service['enabled'])) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(uaf_t('Послугу UA Forms вимкнено в UA Project Manager → Pay Box.', 'The UA Forms service is disabled in UA Project Manager → Pay Box.')) . '</p></div>';
            return;
        }

        self::render_privat_request();
        $status = self::status();
        if (is_wp_error($status)) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html($status->get_error_message()) . '</p></div>';
            return;
        }
        $is_premium = !empty($status['premium']);

        if ($is_premium) {
            if (!empty($status['lifetime'])) {
                echo '<div class="notice notice-success inline"><p><strong>' . esc_html(uaf_t('UA Forms PRO активний безстроково.', 'UA Forms Pro is active for lifetime.')) . '</strong></p></div>';
            } else {
                echo '<div class="notice notice-success inline"><p><strong>' . esc_html(sprintf(
                    uaf_t('UA Forms PRO активний. Залишилося днів: %d.', 'UA Forms Pro is active. Days remaining: %d.'),
                    absint($status['days_left'] ?? 0)
                )) . '</strong></p></div>';
            }
            return;
        }

        if ($notice === 'unavailable') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(uaf_t('Не вдалося створити платіж. Перевірте доступність оплати в UA Project Manager → Pay Box.', 'Payment could not be created. Check payment availability in UA Project Manager → Pay Box.')) . '</p></div>';
        }
        if (!empty($service['price'])) {
            echo '<p><strong>' . esc_html(uaf_t('Вартість PRO:', 'Pro price:')) . '</strong> ' . esc_html($service['price']) . '</p>';
        }
        $payment_mode = sanitize_key($service['payment_mode'] ?? 'freemius');
        if (in_array($payment_mode, array('freemius', 'both'), true) && !empty($service['checkout_url'])) {
            echo '<p><a class="button button-primary" href="' . esc_url($service['checkout_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaf_t('Придбати PRO через Freemius', 'Buy Pro with Freemius')) . '</a></p>';
        }
        if (in_array($payment_mode, array('privat', 'both'), true) && !empty($service['privat_enabled'])) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('uaf_paybox_privat_start');
            echo '<input type="hidden" name="action" value="uaf_paybox_privat_start">';
            if (!empty($service['privat_block_russian'])) {
                echo '<p><label for="uaf-paybox-crimea"><strong>' . esc_html(uaf_t('Крим — це:', 'Crimea is:')) . '</strong></label> ';
                echo '<select id="uaf-paybox-crimea" name="crimea" required><option value="">' . esc_html(uaf_t('Оберіть відповідь', 'Choose an answer')) . '</option>';
                echo '<option value="український">' . esc_html(uaf_t('Український', 'Ukrainian')) . '</option>';
                echo '<option value="російський">' . esc_html(uaf_t('Російський', 'Russian')) . '</option></select></p>';
            }
            submit_button(uaf_t('Оплатити через Приват Конверт', 'Pay with Privat Envelope'), 'secondary', 'submit', false);
            echo '</form>';
        }
    }
}

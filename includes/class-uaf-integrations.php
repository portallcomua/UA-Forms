<?php
/**
 * Optional integrations and dependency checks.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('UAF_URL_WOOCOMMERCE')) {
    define('UAF_URL_WOOCOMMERCE', 'https://wordpress.org/plugins/woocommerce/');
}
if (!defined('UAF_URL_HIVEPRESS')) {
    define('UAF_URL_HIVEPRESS', 'https://wordpress.org/plugins/hivepress/');
}
if (!defined('UAF_URL_UAPM')) {
    define('UAF_URL_UAPM', 'https://uaserver.pp.ua/project-manager');
}
if (!defined('UAF_ZIP_UAPM')) {
    define('UAF_ZIP_UAPM', 'https://uaserver.pp.ua/project-manager');
}

final class UAF_Integrations {
    const PROJECTS_CACHE = 'uaf_uapm_projects_cache';

    /**
     * Get the current integration settings.
     *
     * @return array
     */
    public static function settings() {
        $settings = get_option('uaf_settings', array());
        $settings = is_array($settings) ? $settings : array();
        return wp_parse_args($settings, array(
            'uapm_mode' => 'auto',
            'uapm_hub_url' => 'https://uaserver.pp.ua',
        ));
    }

    /**
     * Get active projects from local UA Project Manager or its public REST API.
     *
     * @param bool $refresh Ignore the cached response.
     * @return array|WP_Error
     */
    public static function get_projects($refresh = false) {
        if (!$refresh) {
            $cached = get_transient(self::PROJECTS_CACHE);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $settings = self::settings();
        $mode = sanitize_key($settings['uapm_mode']);
        $local_available = class_exists('UAPM_Projects');

        if (($mode === 'auto' || $mode === 'local') && $local_available) {
            try {
                $projects = UAPM_Projects::get_all(array(
                    'status' => 'active',
                    'limit' => 200,
                    'orderby' => 'name',
                    'order' => 'ASC',
                ));
            } catch (Throwable $error) {
                return new WP_Error('uaf_uapm_local', uaf_t('Не вдалося отримати локальний список проєктів.', 'Could not retrieve the local project list.'));
            }
            if (is_wp_error($projects)) return $projects;
            $normalized = self::normalize_projects($projects);
            set_transient(self::PROJECTS_CACHE, $normalized, 30 * MINUTE_IN_SECONDS);
            return $normalized;
        }

        if ($mode === 'local') {
            return new WP_Error('uaf_uapm_missing', uaf_t(
                'UA Project Manager не активований на цьому сайті.',
                'UA Project Manager is not active on this site.'
            ));
        }

        $hub = untrailingslashit(esc_url_raw($settings['uapm_hub_url']));
        if (!$hub || !wp_http_validate_url($hub)) {
            return new WP_Error('uaf_uapm_url', uaf_t(
                'Вкажіть коректну адресу UA Project Manager.',
                'Enter a valid UA Project Manager hub URL.'
            ));
        }

        $response = wp_safe_remote_get($hub . '/wp-json/uapm/v1/projects', array(
            'timeout' => 12,
            'redirection' => 3,
            'headers' => array('Accept' => 'application/json'),
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        if ((int) wp_remote_retrieve_response_code($response) !== 200) {
            return new WP_Error('uaf_uapm_http', uaf_t(
                'Не вдалося отримати список проєктів із UA Project Manager.',
                'Could not retrieve projects from UA Project Manager.'
            ));
        }

        $payload = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($payload) || empty($payload['success']) || !isset($payload['projects']) || !is_array($payload['projects'])) {
            return new WP_Error('uaf_uapm_payload', uaf_t(
                'UA Project Manager повернув некоректну відповідь.',
                'UA Project Manager returned an invalid response.'
            ));
        }

        $projects = self::normalize_projects($payload['projects']);
        set_transient(self::PROJECTS_CACHE, $projects, 30 * MINUTE_IN_SECONDS);
        return $projects;
    }

    /**
     * Normalize local objects and REST arrays into a stable shape.
     *
     * @param mixed $projects Project records.
     * @return array
     */
    private static function normalize_projects($projects) {
        if ($projects instanceof WP_Query) $projects = $projects->posts;
        elseif (is_object($projects) && isset($projects->posts) && is_array($projects->posts)) $projects = $projects->posts;
        $normalized = array();
        foreach ((array) $projects as $project) {
            $id = is_object($project) ? absint($project->id ?? $project->ID ?? 0) : absint($project['id'] ?? $project['ID'] ?? 0);
            $name = is_object($project) ? (string) ($project->name ?? $project->title ?? $project->post_title ?? '') : (string) ($project['name'] ?? $project['title'] ?? $project['post_title'] ?? '');
            if ($id && $name !== '') {
                $normalized[] = array('id' => $id, 'name' => sanitize_text_field($name));
            }
        }
        usort($normalized, function($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        return $normalized;
    }

    /**
     * Check optional plugins required by a form schema or template.
     *
     * @param array $form_or_template Form schema, template data, or form settings.
     * @return array Missing dependency notices.
     */
    public static function check_dependencies($form_or_template) {
        $schema = is_array($form_or_template) && isset($form_or_template['schema'])
            ? $form_or_template['schema']
            : $form_or_template;
        $settings = is_array($form_or_template) && isset($form_or_template['settings'])
            ? $form_or_template['settings']
            : array();
        $schema = UAF_Schema::normalize($schema);
        $has_subscription = false;
        $has_project = false;
        foreach ($schema['blocks'] as $block) {
            foreach ($block['fields'] as $field) {
                if ($field['type'] === 'subscription') $has_subscription = true;
                if ($field['type'] === 'project_select') $has_project = true;
            }
        }

        $missing = array();
        $subscription = is_array($settings['subscription'] ?? null) ? $settings['subscription'] : array();
        $source = sanitize_key($subscription['post_type'] ?? 'post');

        if ($has_subscription && $source === 'product' && (!class_exists('WooCommerce') || !post_type_exists('product'))) {
            $missing[] = array(
                'key' => 'woocommerce',
                'message' => uaf_t('Для роботи підписки на товари необхідно встановити та активувати плагін WooCommerce.', 'WooCommerce must be installed and activated to subscribe to products.'),
                'url' => UAF_URL_WOOCOMMERCE,
                'install_url' => admin_url('plugin-install.php?s=woocommerce&tab=search&type=term'),
            );
        }

        if ($has_subscription && $source === 'hp_listing' && ((!defined('HP_FILE') && !class_exists('HivePress\\Core')) || !post_type_exists('hp_listing'))) {
            $missing[] = array(
                'key' => 'hivepress',
                'message' => uaf_t('Для роботи підписки на оголошення необхідно встановити та активувати плагін HivePress.', 'HivePress must be installed and activated to subscribe to listings.'),
                'url' => UAF_URL_HIVEPRESS,
                'install_url' => admin_url('plugin-install.php?s=hivepress&tab=search&type=term'),
            );
        }

        if ($has_project) {
            $projects = self::get_projects();
            if (is_wp_error($projects) || empty($projects)) {
                $missing[] = array(
                    'key' => 'uapm',
                    'message' => uaf_t(
                        is_wp_error($projects) ? 'Для роботи поля проєктів підключіть UA Project Manager у налаштуваннях UA Forms.' : 'У UA Project Manager поки немає активних проєктів.',
                        is_wp_error($projects) ? 'Connect UA Project Manager in UA Forms settings to use the project field.' : 'There are currently no active projects in UA Project Manager.'
                    ),
                    'url' => UAF_URL_UAPM,
                    'install_url' => admin_url('admin.php?page=uaf-settings'),
                );
            }
        }

        return $missing;
    }

    /**
     * Clear cached project data.
     */
    public static function refresh_projects() {
        delete_transient(self::PROJECTS_CACHE);
        return self::get_projects(true);
    }
}

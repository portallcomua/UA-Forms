<?php
/**
 * Builder AJAX endpoints and schema persistence.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Builder {
    /**
     * Detect the Pro-only calculator field in a normalized schema.
     *
     * @param array $schema Form schema.
     * @return bool
     */
    private static function has_calculator($schema) {
        $schema = UAF_Schema::normalize($schema);
        foreach ($schema['blocks'] as $block) {
            foreach ($block['fields'] as $field) {
                if ($field['type'] === 'calculator') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Check the current site's central Pro entitlement.
     *
     * @return bool
     */
    private static function can_use_calculator() {
        return class_exists('UAF_PayBox') && UAF_PayBox::is_premium();
    }
    /**
     * Save a form and its versioned schema.
     */
    public static function save_form() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }

        $id = absint($_POST['id'] ?? 0);
        if ($id) {
            $existing = get_post($id);
            if (!$existing || $existing->post_type !== 'uaf_form') {
                wp_send_json_error(array('message' => uaf_t('Форму не знайдено.', 'Form not found.')), 404);
            }
        }
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? uaf_t('Нова форма', 'New form')));
        $columns = min(4, max(1, absint($_POST['columns'] ?? 2)));
        $raw = json_decode(wp_unslash($_POST['schema'] ?? '[]'), true);
        $schema = UAF_Schema::normalize($raw, $columns);
        $old_schema = $id
            ? UAF_Schema::normalize(get_post_meta($id, '_uaf_schema', true), get_post_meta($id, '_uaf_columns', true) ?: 1)
            : array('version' => 2, 'blocks' => array());
        if (self::has_calculator($schema) && !self::has_calculator($old_schema) && !self::can_use_calculator()) {
            wp_send_json_error(array('message' => uaf_t('Поле «Калькулятор» доступне лише в UA Forms PRO.', 'The Calculator field is available only in UA Forms Pro.')), 403);
        }

        $post_data = array(
            'post_type' => 'uaf_form',
            'post_status' => 'publish',
            'post_title' => $title,
        );
        if ($id) {
            $post_data['ID'] = $id;
            $id = wp_update_post($post_data, true);
        } else {
            $id = wp_insert_post($post_data, true);
        }
        if (is_wp_error($id)) {
            wp_send_json_error(array('message' => $id->get_error_message()));
        }

        update_post_meta($id, '_uaf_schema', $schema);
        update_post_meta($id, '_uaf_columns', $columns);
        $settings = json_decode(wp_unslash($_POST['settings'] ?? '[]'), true);
        if (is_array($settings)) {
            $settings = UAF_Mailer::sanitize_settings($settings);
            update_post_meta($id, '_uaf_form_settings', $settings);
        } else {
            $settings = get_post_meta($id, '_uaf_form_settings', true);
        }
        $dependencies = UAF_Integrations::check_dependencies(array('schema' => $schema, 'settings' => $settings));

        wp_send_json_success(array(
            'id' => (int) $id,
            'shortcode' => '[ua_form id="' . (int) $id . '"]',
            'dependencies' => $dependencies,
        ));
    }

    /**
     * Save the current form as a reusable template.
     */
    public static function save_template() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? 'My template'));
        $schema = UAF_Schema::normalize(json_decode(wp_unslash($_POST['schema'] ?? '[]'), true));
        if (self::has_calculator($schema) && !self::can_use_calculator()) {
            wp_send_json_error(array('message' => uaf_t('Поле «Калькулятор» доступне лише в UA Forms PRO.', 'The Calculator field is available only in UA Forms Pro.')), 403);
        }
        $settings = json_decode(wp_unslash($_POST['settings'] ?? '[]'), true);
        $id = UAF_Templates::create($title, $schema, is_array($settings) ? $settings : array());
        if (is_wp_error($id)) {
            wp_send_json_error(array('message' => $id->get_error_message()));
        }
        wp_send_json_success(array('id' => (int) $id));
    }

    /**
     * Load a built-in or user template.
     */
    public static function load_template() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        $id = absint($_POST['id'] ?? 0);
        $template = get_post($id);
        if (!$template || $template->post_type !== 'uaf_template') {
            wp_send_json_error(array('message' => uaf_t('Шаблон не знайдено.', 'Template not found.')), 404);
        }
        $schema = UAF_Schema::normalize(get_post_meta($id, '_uaf_schema', true));
        wp_send_json_success(array(
            'schema' => $schema,
            'settings' => UAF_Mailer::sanitize_settings(get_post_meta($id, '_uaf_form_settings', true)),
        ));
    }

    /**
     * Update an existing user-created template.
     */
    public static function update_template() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        $id = absint($_POST['template_id'] ?? 0);
        $template = get_post($id);
        if (!$template || $template->post_type !== 'uaf_template' || get_post_meta($id, '_uaf_builtin_key', true)) {
            wp_send_json_error(array('message' => uaf_t('Вбудовані шаблони не можна редагувати.', 'Built-in templates cannot be edited.')), 403);
        }
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? $template->post_title));
        $schema = UAF_Schema::normalize(json_decode(wp_unslash($_POST['schema'] ?? '[]'), true));
        if (self::has_calculator($schema) && !self::can_use_calculator()) {
            wp_send_json_error(array('message' => uaf_t('Поле «Калькулятор» доступне лише в UA Forms PRO.', 'The Calculator field is available only in UA Forms Pro.')), 403);
        }
        $settings = json_decode(wp_unslash($_POST['settings'] ?? '[]'), true);
        $updated = wp_update_post(array('ID' => $id, 'post_title' => $title), true);
        if (is_wp_error($updated)) {
            wp_send_json_error(array('message' => $updated->get_error_message()));
        }
        update_post_meta($id, '_uaf_schema', $schema);
        update_post_meta($id, '_uaf_form_settings', UAF_Mailer::sanitize_settings(is_array($settings) ? $settings : array()));
        wp_send_json_success(array('id' => $id));
    }

    /**
     * Delete a user-created template.
     */
    public static function delete_template() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'Forbidden.')), '', array('response' => 403));
        }
        $id = absint($_GET['template_id'] ?? 0);
        check_admin_referer('uaf_delete_template_' . $id);
        $template = get_post($id);
        if ($template && $template->post_type === 'uaf_template' && !get_post_meta($id, '_uaf_builtin_key', true)) {
            wp_delete_post($id, true);
        }
        wp_safe_redirect(admin_url('admin.php?page=uaf-templates&deleted=1'));
        exit;
    }

    /**
     * Check optional plugin dependencies for the current unsaved builder state.
     */
    public static function check_dependencies() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        $schema = json_decode(wp_unslash($_POST['schema'] ?? '[]'), true);
        $settings = json_decode(wp_unslash($_POST['settings'] ?? '[]'), true);
        $missing = UAF_Integrations::check_dependencies(array(
            'schema' => is_array($schema) ? $schema : array(),
            'settings' => is_array($settings) ? $settings : array(),
        ));
        wp_send_json_success($missing);
    }

    /**
     * Return terms for the subscription source selector.
     */
    public static function subscription_terms() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => uaf_t('Недостатньо прав.', 'Forbidden.')), 403);
        }
        $post_type = sanitize_key(wp_unslash($_POST['post_type'] ?? 'post'));
        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($taxonomies[$post_type])) {
            wp_send_json_error(array('message' => uaf_t('Непідтримуване джерело категорій.', 'Invalid category source.')), 400);
        }
        $taxonomy = $taxonomies[$post_type];
        if (!taxonomy_exists($taxonomy)) {
            wp_send_json_success(array('taxonomy' => $taxonomy, 'terms' => array()));
        }
        $terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'number' => 200,
            'orderby' => 'name',
            'order' => 'ASC',
        ));
        if (is_wp_error($terms)) {
            wp_send_json_error(array('message' => $terms->get_error_message()), 500);
        }
        $items = array();
        foreach ($terms as $term) {
            $items[] = array('id' => (int) $term->term_id, 'name' => $term->name);
        }
        wp_send_json_success(array('taxonomy' => $taxonomy, 'terms' => $items));
    }
}

<?php
/**
 * Builder AJAX endpoints and schema persistence.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Builder {
    /**
     * Save a form and its versioned schema.
     */
    public static function save_form() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Forbidden'), 403);
        }

        $id = absint($_POST['id'] ?? 0);
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? 'New form'));
        $columns = min(4, max(1, absint($_POST['columns'] ?? 2)));
        $raw = json_decode(wp_unslash($_POST['schema'] ?? '[]'), true);
        $schema = UAF_Schema::normalize($raw, $columns);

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
            update_post_meta($id, '_uaf_form_settings', UAF_Mailer::sanitize_settings($settings));
        }

        wp_send_json_success(array(
            'id' => (int) $id,
            'shortcode' => '[ua_form id="' . (int) $id . '"]',
        ));
    }

    /**
     * Save the current form as a reusable template.
     */
    public static function save_template() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? 'My template'));
        $schema = UAF_Schema::normalize(json_decode(wp_unslash($_POST['schema'] ?? '[]'), true));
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
            wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        $id = absint($_POST['id'] ?? 0);
        $template = get_post($id);
        if (!$template || $template->post_type !== 'uaf_template') {
            wp_send_json_error(array('message' => 'Template not found'), 404);
        }
        $schema = UAF_Schema::normalize(get_post_meta($id, '_uaf_schema', true));
        wp_send_json_success(array(
            'schema' => UAF_Schema::flatten($schema),
            'settings' => UAF_Mailer::sanitize_settings(get_post_meta($id, '_uaf_form_settings', true)),
        ));
    }

    /**
     * Return terms for the subscription source selector.
     */
    public static function subscription_terms() {
        check_ajax_referer('uaf_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        $post_type = sanitize_key(wp_unslash($_POST['post_type'] ?? 'post'));
        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        if (!isset($taxonomies[$post_type])) {
            wp_send_json_error(array('message' => 'Invalid source'), 400);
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

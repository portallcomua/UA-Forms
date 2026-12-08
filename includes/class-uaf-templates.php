<?php
/**
 * Built-in and user-defined template storage.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Templates {
    const POST_TYPE = 'uaf_template';

    /**
     * Return built-in templates with locale-aware labels.
     *
     * @return array
     */
    public static function builtins() {
        $uk = strpos(strtolower((string) get_locale()), 'uk') === 0;
        $label = function($uk_text, $en_text) use ($uk) {
            return $uk ? $uk_text : $en_text;
        };

        $field = function($key, $type, $uk_label, $en_label, $cell = 0, $required = false, $extra = array()) use ($label) {
            return array_merge(array(
                'key' => $key,
                'type' => $type,
                'label' => $label($uk_label, $en_label),
                'required' => $required,
                'cell' => $cell,
            ), $extra);
        };

        return array(
            'subscribe-post' => array(
                'title' => $label('Підписка на нові записи WordPress', 'Subscribe to new WordPress posts'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('subscriber_email', 'subscription', 'Email', 'Email', 0, true, array('placeholder' => $label('Ваша електронна адреса', 'Your email address'))),
                    )),
                )),
                'settings' => array('submit_label' => $label('Підписатися', 'Subscribe'), 'subscription' => array('post_type' => 'post', 'taxonomy' => 'category', 'term_ids' => array())),
            ),
            'subscribe-product' => array(
                'title' => $label('Підписка на нові товари WooCommerce', 'Subscribe to new WooCommerce products'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('subscriber_email', 'subscription', 'Email', 'Email', 0, true),
                    )),
                )),
                'settings' => array('submit_label' => $label('Стежити за новинками', 'Follow new products'), 'subscription' => array('post_type' => 'product', 'taxonomy' => 'product_cat', 'term_ids' => array())),
            ),
            'subscribe-hivepress' => array(
                'title' => $label('Підписка на нові оголошення HivePress', 'Subscribe to new HivePress listings'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('subscriber_email', 'subscription', 'Email', 'Email', 0, true),
                    )),
                )),
                'settings' => array('submit_label' => $label('Підписатися на оголошення', 'Subscribe to listings'), 'subscription' => array('post_type' => 'hp_listing', 'taxonomy' => 'hp_listing_category', 'term_ids' => array())),
            ),
            'support' => array(
                'title' => $label('Форма звернення в техпідтримку', 'Technical support request'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('support_heading', 'heading', 'Звернення в техпідтримку', 'Contact technical support'),
                        $field('support_intro', 'paragraph', 'Опишіть проблему — ми зв’яжемося з вами.', 'Describe the issue and we will get back to you.'),
                    )),
                    array('id' => 'b_2', 'title' => $label('Дані звернення', 'Request details'), 'cells' => 2, 'fields' => array(
                        $field('project', 'project_select', 'Проєкт', 'Project', 0, true),
                        $field('name', 'text', 'Ваше ім’я', 'Your name', 1, true),
                    )),
                    array('id' => 'b_3', 'title' => '', 'cells' => 2, 'fields' => array(
                        $field('email', 'email', 'Email', 'Email', 0, true),
                        $field('phone', 'phone', 'Телефон', 'Phone', 1, false),
                    )),
                    array('id' => 'b_4', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('message', 'textarea', 'Опис проблеми / запитання', 'Describe the issue / question', 0, true),
                        $field('attachment', 'file', 'Скріншот або файл', 'Screenshot or file'),
                    )),
                )),
                'settings' => array('uapm_required' => true, 'submit_label' => $label('Надіслати звернення', 'Send support request')),
            ),
            'multi-step' => array(
                'title' => $label('Багатосторінкова форма — покрокова заявка', 'Multi-page form — step-by-step request'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => $label('Контактні дані', 'Contact details'), 'cells' => 2, 'new_page' => true, 'fields' => array(
                        $field('name', 'text', 'Ім’я', 'Name', 0, true),
                        $field('phone', 'phone', 'Телефон', 'Phone', 1, true),
                        $field('email', 'email', 'Email', 'Email', 0, true),
                    )),
                    array('id' => 'b_2', 'title' => $label('Деталі запиту', 'Request details'), 'cells' => 2, 'new_page' => false, 'fields' => array(
                        $field('subject', 'select', 'Тема', 'Subject', 0, true, array('options' => array($label('Консультація', 'Consultation'), $label('Підтримка', 'Support'), $label('Інше', 'Other')))),
                        $field('date', 'date', 'Дата', 'Date', 1),
                    )),
                    array('id' => 'b_3', 'title' => '', 'cells' => 1, 'new_page' => true, 'fields' => array(
                        $field('comment', 'textarea', 'Коментар', 'Comment', 0, false),
                    )),
                    array('id' => 'b_4', 'title' => $label('Файли та підтвердження', 'Files and confirmation'), 'cells' => 1, 'new_page' => false, 'fields' => array(
                        $field('file', 'file', 'Файл', 'File'),
                        $field('consent', 'checkbox', 'Погоджуюсь з умовами', 'I agree to the terms', 0, true, array('options' => array($label('Погоджуюсь', 'I agree')))),
                    )),
                )),
                'settings' => array('submit_label' => $label('Надіслати заявку', 'Submit request')),
            ),
            'contact' => array(
                'title' => $label('Базова контактна форма', 'Basic contact form'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 2, 'fields' => array(
                        $field('name', 'text', 'Ім’я', 'Name', 0, true),
                        $field('email', 'email', 'Email', 'Email', 1, true),
                    )),
                    array('id' => 'b_2', 'title' => '', 'cells' => 1, 'fields' => array(
                        $field('message', 'textarea', 'Повідомлення', 'Message', 0, true),
                    )),
                )),
                'settings' => array('submit_label' => $label('Надіслати', 'Send')),
            ),
            'callback' => array(
                'title' => $label('Зворотний дзвінок', 'Request a callback'),
                'schema' => array('version' => 2, 'blocks' => array(
                    array('id' => 'b_1', 'title' => '', 'cells' => 2, 'fields' => array(
                        $field('name', 'text', 'Ім’я', 'Name', 0, true),
                        $field('phone', 'phone', 'Телефон', 'Phone', 1, true),
                        $field('time', 'select', 'Зручний час', 'Preferred time', 0, false, array('options' => array($label('Вранці', 'Morning'), $label('Вдень', 'Afternoon'), $label('Увечері', 'Evening')))),
                    )),
                )),
                'settings' => array('submit_label' => $label('Замовити дзвінок', 'Request a callback')),
            ),
        );
    }

    /**
     * Seed or refresh built-in templates without replacing user templates.
     */
    public static function seed() {
        if (!post_type_exists(self::POST_TYPE)) {
            return;
        }
        $builtins = self::builtins();
        $valid_keys = array_keys($builtins);
        $old_builtins = get_posts(array(
            'post_type' => self::POST_TYPE,
            'post_status' => 'any',
            'numberposts' => -1,
            'meta_query' => array(array('key' => '_uaf_builtin_key', 'compare' => 'EXISTS')),
        ));
        foreach ($old_builtins as $old_template) {
            $old_key = get_post_meta($old_template->ID, '_uaf_builtin_key', true);
            if ($old_key && !in_array($old_key, $valid_keys, true)) {
                wp_delete_post($old_template->ID, true);
            }
        }
        foreach ($builtins as $key => $template) {
            $existing = get_posts(array(
                'post_type' => self::POST_TYPE,
                'post_status' => 'any',
                'numberposts' => 1,
                'meta_key' => '_uaf_builtin_key',
                'meta_value' => $key,
            ));
            $id = $existing ? (int) $existing[0]->ID : 0;
            if (!$id) {
                $id = wp_insert_post(array(
                    'post_type' => self::POST_TYPE,
                    'post_status' => 'publish',
                    'post_title' => $template['title'],
                ), true);
            }
            if (is_wp_error($id) || !$id) {
                continue;
            }
            if (get_the_title($id) !== $template['title']) {
                wp_update_post(array('ID' => $id, 'post_title' => $template['title']));
            }
            update_post_meta($id, '_uaf_builtin_key', $key);
            update_post_meta($id, '_uaf_schema', UAF_Schema::normalize($template['schema']));
            update_post_meta($id, '_uaf_form_settings', $template['settings']);
            if (!$existing) {
                update_post_meta($id, '_uaf_builtin_version', 2);
            }
        }
    }

    /**
     * Create a user template from a form schema and form settings.
     *
     * @param string $title Template title.
     * @param array  $schema Schema.
     * @param array  $settings Form settings.
     * @return int|WP_Error
     */
    public static function create($title, $schema, $settings = array()) {
        $id = wp_insert_post(array(
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => sanitize_text_field($title),
        ), true);
        if (is_wp_error($id)) {
            return $id;
        }
        update_post_meta($id, '_uaf_schema', UAF_Schema::normalize($schema));
        update_post_meta($id, '_uaf_form_settings', self::sanitize_settings($settings));
        return (int) $id;
    }

    /**
     * Sanitize form settings stored in templates.
     *
     * @param array $settings Settings.
     * @return array
     */
    public static function sanitize_settings($settings) {
        $settings = is_array($settings) ? $settings : array();
        $subscription = is_array($settings['subscription'] ?? null) ? $settings['subscription'] : array();
        $allowed_types = array('post', 'product', 'hp_listing');
        $post_type = sanitize_key($subscription['post_type'] ?? 'post');
        if (!in_array($post_type, $allowed_types, true)) {
            $post_type = 'post';
        }
        $subject = sanitize_text_field($settings['subject'] ?? '');
        if ($subject === '') $subject = uaf_t('Нове повідомлення з форми «{form_title}»', 'New message from "{form_title}"');
        $success_message = sanitize_text_field($settings['success_message'] ?? '');
        if ($success_message === '') $success_message = uaf_t('Дякуємо! Ваше повідомлення надіслано.', 'Thank you! Your message has been sent.');
        return array(
            'email' => sanitize_email($settings['email'] ?? ''),
            'subject' => $subject,
            'submit_label' => sanitize_text_field($settings['submit_label'] ?? ''),
            'success_message' => $success_message,
            'uapm_required' => !empty($settings['uapm_required']),
            'subscription' => array(
                'post_type' => $post_type,
                'taxonomy' => sanitize_key($subscription['taxonomy'] ?? 'category'),
                'term_ids' => array_values(array_filter(array_map('absint', (array) ($subscription['term_ids'] ?? array())))),
            ),
        );
    }
}

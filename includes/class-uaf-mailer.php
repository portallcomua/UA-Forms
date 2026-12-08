<?php
/**
 * Form-specific email settings and HTML notification delivery.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Mailer {
    /**
     * Sanitize form-level mail and submission settings.
     *
     * @param array $settings Raw settings.
     * @return array
     */
    public static function sanitize_settings($settings) {
        $settings = is_array($settings) ? $settings : array();
        $subscription = is_array($settings['subscription'] ?? null) ? $settings['subscription'] : array();
        $post_type = sanitize_key($subscription['post_type'] ?? 'post');
        if (!in_array($post_type, array('post', 'product', 'hp_listing'), true)) {
            $post_type = 'post';
        }

        return array(
            'email' => sanitize_email($settings['email'] ?? ''),
            'subject' => sanitize_text_field($settings['subject'] ?? 'New message from {form_title}'),
            'submit_label' => sanitize_text_field($settings['submit_label'] ?? ''),
            'success_message' => sanitize_text_field($settings['success_message'] ?? ''),
            'subscription' => array(
                'post_type' => $post_type,
                'taxonomy' => sanitize_key($subscription['taxonomy'] ?? 'category'),
                'term_ids' => array_values(array_filter(array_map('absint', (array) ($subscription['term_ids'] ?? array())))),
            ),
        );
    }

    /**
     * Resolve form settings with global defaults.
     *
     * @param int $form_id Form ID.
     * @return array
     */
    public static function get_form_settings($form_id) {
        $global = get_option('uaf_settings', array());
        $global = is_array($global) ? $global : array();
        $global_email = sanitize_email($global['email'] ?? get_option('admin_email'));
        if (!is_email($global_email)) {
            $global_email = sanitize_email(get_option('admin_email'));
        }

        $settings = self::sanitize_settings(get_post_meta($form_id, '_uaf_form_settings', true));
        if (!is_email($settings['email'])) {
            $settings['email'] = $global_email;
        }
        if ($settings['subject'] === '') {
            $settings['subject'] = 'New message from {form_title}';
        }
        if ($settings['success_message'] === '') {
            $settings['success_message'] = uaf_t(
                'Дякуємо! Ваше повідомлення надіслано.',
                'Thank you! Your message has been sent.'
            );
        }
        return $settings;
    }

    /**
     * Send a readable HTML notification with optional Reply-To and attachments.
     *
     * @param int    $form_id Form ID.
     * @param array  $rows Submission values.
     * @param array  $attachments Local file paths.
     * @param string $reply_to Visitor email.
     * @param array  $placeholders Values for supported subject placeholders.
     * @return bool
     */
    public static function send($form_id, $rows, $attachments = array(), $reply_to = '', $placeholders = array()) {
        $settings = self::get_form_settings($form_id);
        $form_title = get_the_title($form_id);
        $replacements = array_merge(array(
            '{form_title}' => $form_title,
            '{project}' => '',
            '{name}' => '',
            '{email}' => '',
        ), array_map('sanitize_text_field', (array) $placeholders));

        $subject = strtr($settings['subject'], $replacements);
        if ($subject === '') {
            $subject = 'New message from ' . $form_title;
        }

        $body = '<h2>' . esc_html($form_title) . '</h2>';
        $body .= '<p><strong>' . esc_html(home_url('/')) . '</strong></p>';
        $body .= '<table cellpadding="8" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#ddd;width:100%">';
        foreach ((array) $rows as $label => $value) {
            $body .= '<tr><th align="left" style="vertical-align:top">' . esc_html($label) . '</th><td>' . nl2br(esc_html((string) $value)) . '</td></tr>';
        }
        $body .= '</table>';

        $headers = array('Content-Type: text/html; charset=UTF-8');
        $reply_to = sanitize_email($reply_to);
        if (is_email($reply_to)) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }

        $attachments = array_values(array_filter(array_map('realpath', (array) $attachments), function($path) {
            return $path && is_file($path) && is_readable($path);
        }));

        return wp_mail($settings['email'], $subject, $body, $headers, $attachments);
    }
}

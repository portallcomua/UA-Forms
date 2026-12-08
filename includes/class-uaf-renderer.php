<?php
/**
 * Front-end renderer for v2 block and cell schemas.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Renderer {
    /**
     * Render the [ua_form] shortcode.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public static function shortcode($atts) {
        $atts = shortcode_atts(array('id' => 0), (array) $atts, 'ua_form');
        $form_id = absint($atts['id']);
        $form = get_post($form_id);
        if (!$form || $form->post_type !== 'uaf_form' || $form->post_status !== 'publish') {
            return '';
        }

        $raw_schema = get_post_meta($form_id, '_uaf_schema', true);
        $columns = absint(get_post_meta($form_id, '_uaf_columns', true)) ?: 2;
        $schema = UAF_Schema::normalize($raw_schema, $columns);
        if (empty($schema['blocks'])) {
            return '';
        }

        $dependencies = UAF_Integrations::check_dependencies(array(
            'schema' => $schema,
            'settings' => get_post_meta($form_id, '_uaf_form_settings', true),
        ));
        if ($dependencies) {
            if (!current_user_can('manage_options')) {
                return '';
            }
            $html = '<div class="uaf-dependency-notices">';
            foreach ($dependencies as $dependency) {
                $html .= '<div class="notice notice-warning"><p>' . esc_html($dependency['message']);
                $html .= ' <a href="' . esc_url($dependency['install_url']) . '">' . esc_html(uaf_t('Встановити / підключити', 'Install / connect')) . '</a>';
                $html .= ' · <a href="' . esc_url($dependency['url']) . '" target="_blank" rel="noopener">' . esc_html(uaf_t('Детальніше', 'Details')) . '</a></p></div>';
            }
            return $html . '</div>';
        }

        if (UAF_Schema::has_field_type($schema, 'calculator') && (!class_exists('UAF_PayBox') || !UAF_PayBox::is_premium())) {
            if (!current_user_can('manage_options')) {
                return '';
            }
            return '<div class="notice notice-warning"><p>' . esc_html(uaf_t('Поле калькулятора доступне у UA Forms PRO. Активуйте PRO через UA Project Manager → Pay Box.', 'The calculator field is available in UA Forms Pro. Activate Pro through UA Project Manager → Pay Box.')) . '</p></div>';
        }

        wp_enqueue_style('uaf-front');
        wp_enqueue_script('uaf-front');
        $settings = UAF_Mailer::get_form_settings($form_id);
        $captcha_a = wp_rand(1, 9);
        $captcha_b = wp_rand(1, 9);
        $started = time();
        $captcha_payload = $form_id . ':' . $captcha_a . ':' . $captcha_b . ':' . $started;
        $captcha_token = base64_encode($captcha_payload . '|' . hash_hmac('sha256', $captcha_payload, wp_salt('auth')));
        $has_subscription = self::has_field($schema, 'subscription');
        $submit_label = $settings['submit_label'] ?: ($has_subscription ? uaf_t('Підписатися', 'Subscribe') : uaf_t('Надіслати', 'Send'));

        ob_start();
        ?>
        <form class="uaf-form" data-form="<?php echo esc_attr($form_id); ?>" data-success-message="<?php echo esc_attr($settings['success_message']); ?>" enctype="multipart/form-data">
            <?php self::subscription_notice(); ?>
            <?php if ($has_subscription) self::subscription_info($settings); ?>
            <div class="uaf-form-grid">
                <?php foreach ($schema['blocks'] as $block) : ?>
                    <?php self::render_block($block); ?>
                    <?php if (!empty($block['new_page'])) : ?>
                        <div class="uaf-page-break" data-page-break="1"></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div class="uaf-honeypot" aria-hidden="true"><label>Company<input name="uaf_company" tabindex="-1" autocomplete="off"></label></div>
            <input type="hidden" name="form_id" value="<?php echo esc_attr($form_id); ?>">
            <input type="hidden" name="uaf_nonce" value="<?php echo esc_attr(wp_create_nonce('uaf_submit')); ?>">
            <input type="hidden" name="uaf_started" value="<?php echo esc_attr($started); ?>">
            <div class="uaf-captcha">
                <label><?php echo esc_html(uaf_t('Перевірка безпеки:', 'Security check:')); ?>
                    <?php echo (int) $captcha_a; ?> + <?php echo (int) $captcha_b; ?> =
                    <input type="number" name="uaf_captcha_answer" required inputmode="numeric" aria-label="<?php echo esc_attr(uaf_t('Відповідь', 'Answer')); ?>">
                </label>
                <input type="hidden" name="uaf_captcha_token" value="<?php echo esc_attr($captcha_token); ?>">
            </div>
            <button class="uaf-submit" type="submit"><?php echo esc_html($submit_label); ?></button>
            <div class="uaf-feedback" aria-live="polite"></div>
        </form>
        <?php
        return ob_get_clean();
    }

    /**
     * Render one block with its own cell grid.
     *
     * @param array $block Normalized block.
     */
    private static function render_block($block) {
        $legacy_layout = !empty($block['legacy_layout']);
        $cells = $legacy_layout ? 1 : min(4, max(1, absint($block['cells'] ?? 1)));
        $columns = 'repeat(' . $cells . ', minmax(0, 1fr))';
        if ($cells === 2 && ($block['ratio'] ?? '') === '33/67') {
            $columns = '33fr 67fr';
        } elseif ($cells === 2 && ($block['ratio'] ?? '') === '67/33') {
            $columns = '67fr 33fr';
        }
        echo '<section class="uaf-block" data-block="' . esc_attr($block['id']) . '" style="--uaf-block-columns:' . esc_attr($columns) . '">';
        if (!empty($block['title'])) {
            echo '<h3 class="uaf-block-title">' . esc_html($block['title']) . '</h3>';
        }
        for ($cell = 0; $cell < $cells; $cell++) {
            echo '<div class="uaf-cell' . ($legacy_layout ? ' uaf-cell-legacy' : '') . '" data-cell="' . (int) $cell . '">';
            foreach ((array) $block['fields'] as $field) {
                if ((int) ($field['cell'] ?? 0) === $cell) {
                    self::render_field($field, $legacy_layout);
                }
            }
            echo '</div>';
        }
        echo '</section>';
    }

    /**
     * Render a field or static element.
     *
     * @param array $field Normalized field.
     */
    private static function render_field($field, $legacy_layout = false) {
        $type = sanitize_key($field['type'] ?? 'text');
        $key = sanitize_key($field['key'] ?? '');
        $name = 'uaf_fields[' . $key . ']';
        $label = (string) ($field['label'] ?? '');
        $required = !empty($field['required']);
        $required_attr = $required ? ' required aria-required="true"' : '';
        $placeholder = (string) ($field['placeholder'] ?? '');
        $default = (string) ($field['default'] ?? '');
        $help = (string) ($field['help'] ?? '');

        if ($type === 'pagebreak') {
            echo '<div class="uaf-page-break" data-page-break="1"></div>';
            return;
        }
        if ($type === 'divider') {
            echo '<div class="uaf-item uaf-static"><hr></div>';
            return;
        }
        if ($type === 'heading') {
            echo '<div class="uaf-item uaf-static"><h3>' . esc_html($label) . '</h3></div>';
            return;
        }
        if ($type === 'paragraph') {
            echo '<div class="uaf-item uaf-static"><p>' . wp_kses_post($label) . '</p></div>';
            return;
        }
        if ($type === 'image_display') {
            $image = !empty($field['image_id']) ? wp_get_attachment_image_url(absint($field['image_id']), 'large') : '';
            if (!$image) $image = esc_url_raw($field['image_url'] ?? '');
            if ($image) echo '<div class="uaf-item uaf-image-block"><img src="' . esc_url($image) . '" alt="' . esc_attr($label) . '"></div>';
            return;
        }

        echo '<div class="uaf-item uaf-field uaf-field-' . esc_attr($type) . '"' . ($legacy_layout ? ' style="width:calc(' . min(100, max(10, absint($field['width'] ?? 100))) . '% - 12px)"' : '') . '>';
        echo '<label for="uaf-' . esc_attr($key) . '">' . esc_html($label);
        if ($required) echo ' <span class="uaf-required">*</span>';
        echo '</label>';

        $common = ' id="uaf-' . esc_attr($key) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($placeholder) . '"' . $required_attr;

        if ($type === 'textarea') {
            echo '<textarea' . $common . '>' . esc_textarea($default) . '</textarea>';
        } elseif ($type === 'editor') {
            echo '<div class="uaf-editor-wrap"' . ($required ? ' data-uaf-editor-required="1"' : '') . '>';
            wp_editor($default, 'uaf_editor_' . $key, array(
                'textarea_name' => $name,
                'media_buttons' => false,
                'teeny' => !empty($field['editor_teeny']),
                'textarea_rows' => 6,
                'quicktags' => true,
            ));
            echo '</div>';
        } elseif ($type === 'select') {
            $multiple = !empty($field['multiple']);
            $select_name = $multiple ? $name . '[]' : $name;
            $select_common = str_replace('name="' . esc_attr($name) . '"', 'name="' . esc_attr($select_name) . '"', $common);
            echo '<select' . $select_common . ($multiple ? ' multiple' : '') . '>';
            if (!$multiple) echo '<option value="">' . esc_html(uaf_t('Оберіть…', 'Choose…')) . '</option>';
            $default_values = array_map('trim', explode(',', $default));
            foreach ((array) ($field['options'] ?? array()) as $option) {
                $selected = in_array((string) $option, $default_values, true) ? ' selected' : '';
                echo '<option value="' . esc_attr($option) . '"' . $selected . '>' . esc_html($option) . '</option>';
            }
            echo '</select>';
        } elseif ($type === 'radio' || $type === 'checkbox') {
            echo '<div class="uaf-choice-group"' . ($type === 'checkbox' && $required ? ' data-uaf-required="1"' : '') . '>';
            $default_values = array_map('trim', explode(',', $default));
            foreach ((array) ($field['options'] ?? array()) as $option) {
                $choice_name = $type === 'checkbox' ? $name . '[]' : $name;
                $checked = in_array((string) $option, $default_values, true) ? ' checked' : '';
                echo '<label class="uaf-choice"><input type="' . esc_attr($type) . '" name="' . esc_attr($choice_name) . '" value="' . esc_attr($option) . '"' . $checked . ($type === 'radio' && $required ? ' required' : '') . '> ' . esc_html($option) . '</label>';
            }
            echo '</div>';
        } elseif ($type === 'file' || $type === 'image') {
            $extensions = $type === 'image' ? array('jpg','jpeg','png','webp') : (array) ($field['allowed_extensions'] ?? array('pdf','doc','docx','zip','txt','jpg','jpeg','png','webp'));
            $accept = $type === 'image' ? 'image/jpeg,image/png,image/webp' : implode(',', array_map(function($ext) { return '.' . sanitize_key($ext); }, $extensions));
            echo '<input type="file" name="' . esc_attr($name) . '" accept="' . esc_attr($accept) . '"' . ($type === 'image' ? ' data-uaf-image="1"' : '') . $required_attr . '>';
            if ($type === 'image') echo '<div class="uaf-image-preview"></div>';
        } elseif ($type === 'project_select') {
            $projects = UAF_Integrations::get_projects();
            echo '<select' . $common . '><option value="">' . esc_html(uaf_t('Оберіть проєкт…', 'Choose a project…')) . '</option>';
            if (!is_wp_error($projects)) {
                foreach ($projects as $project) echo '<option value="' . (int) $project['id'] . '">' . esc_html($project['name']) . '</option>';
            }
            echo '</select>';
        } elseif ($type === 'subscription') {
            echo '<input type="email" autocomplete="email"' . $common . ' value="' . esc_attr($default) . '">';
        } elseif ($type === 'calculator') {
            echo '<input type="number" readonly data-uaf-calculator="' . esc_attr($field['formula'] ?? '') . '" min="' . esc_attr($field['min'] ?? 0) . '" max="' . esc_attr($field['max'] ?? 100000) . '" step="' . esc_attr($field['step'] ?? 1) . '"' . $common . '>';
        } else {
            $input_type = in_array($type, array('email', 'number', 'url', 'date'), true) ? $type : ($type === 'telegram' ? 'text' : (in_array($type, array('phone', 'viber'), true) ? 'tel' : 'text'));
            echo '<input type="' . esc_attr($input_type) . '"' . $common . ' value="' . esc_attr($default) . '"';
            if (in_array($type, array('phone', 'viber'), true)) {
                echo ' data-uaf-phone="1" data-uaf-phone-mask="' . esc_attr($field['mask'] ?? '+38 (099) 999-99-99') . '" inputmode="tel"';
            }
            if ($type === 'telegram') echo ' data-uaf-telegram="1"';
            if ($type === 'number') {
                echo ' min="' . esc_attr($field['min'] ?? 0) . '" max="' . esc_attr($field['max'] ?? 100000) . '" step="' . esc_attr($field['step'] ?? 1) . '"';
            }
            if ($type === 'date') {
                if (!empty($field['min'])) echo ' min="' . esc_attr($field['min']) . '"';
                if (!empty($field['max'])) echo ' max="' . esc_attr($field['max']) . '"';
            }
            echo '>';
            if ($type === 'viber' || $type === 'telegram') {
                echo '<a class="uaf-messenger-link" data-uaf-messenger="' . esc_attr($type) . '" href="#" target="_blank" rel="noopener">' . esc_html($type === 'viber' ? uaf_t('Відкрити Viber', 'Open Viber') : uaf_t('Відкрити Telegram', 'Open Telegram')) . '</a>';
            }
        }

        if ($help !== '') echo '<small class="uaf-field-help">' . esc_html($help) . '</small>';
        echo '</div>';
    }

    /**
     * Detect whether a schema contains a given field type.
     *
     * @param array  $schema Schema.
     * @param string $type Field type.
     * @return bool
     */
    private static function has_field($schema, $type) {
        foreach ((array) ($schema['blocks'] ?? array()) as $block) {
            foreach ((array) ($block['fields'] ?? array()) as $field) {
                if (($field['type'] ?? '') === $type) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Explain which content categories a visitor is subscribing to.
     *
     * @param array $settings Form settings.
     */
    private static function subscription_info($settings) {
        $subscription = is_array($settings['subscription'] ?? null) ? $settings['subscription'] : array();
        $post_type = sanitize_key($subscription['post_type'] ?? 'post');
        $source_labels = array(
            'post' => uaf_t('нові записи', 'new posts'),
            'product' => uaf_t('нові товари', 'new products'),
            'hp_listing' => uaf_t('нові оголошення', 'new listings'),
        );
        $taxonomies = array('post' => 'category', 'product' => 'product_cat', 'hp_listing' => 'hp_listing_category');
        $source = $source_labels[$post_type] ?? $source_labels['post'];
        $term_ids = array_values(array_filter(array_map('absint', (array) ($subscription['term_ids'] ?? array()))));
        $category_text = uaf_t('усі категорії', 'all categories');
        if ($term_ids && isset($taxonomies[$post_type]) && taxonomy_exists($taxonomies[$post_type])) {
            $terms = get_terms(array(
                'taxonomy' => $taxonomies[$post_type],
                'include' => $term_ids,
                'hide_empty' => false,
            ));
            if (!is_wp_error($terms) && $terms) {
                $category_text = implode(', ', wp_list_pluck($terms, 'name'));
            }
        }
        echo '<p class="uaf-subscription-info">' . esc_html(sprintf(
            uaf_t('Підписка на %1$s: %2$s.', 'Subscription to %1$s: %2$s.'),
            $source,
            $category_text
        )) . '</p>';
    }

    /**
     * Display confirmation and unsubscribe notices.
     */
    private static function subscription_notice() {
        if (!isset($_GET['uaf_subscription'])) {
            return;
        }
        $notice = sanitize_key(wp_unslash($_GET['uaf_subscription']));
        if ($notice === 'confirmed') {
            echo '<p class="uaf-subscription-notice" role="status">' . esc_html(uaf_t('Підписку підтверджено.', 'Your subscription is confirmed.')) . '</p>';
        } elseif ($notice === 'unsubscribed') {
            echo '<p class="uaf-subscription-notice" role="status">' . esc_html(uaf_t('Ви відписалися від розсилки.', 'You have been unsubscribed.')) . '</p>';
        }
    }
}

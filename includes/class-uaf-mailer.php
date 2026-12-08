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
        $taxonomies = array(
            'post' => 'category',
            'product' => 'product_cat',
            'hp_listing' => 'hp_listing_category',
        );
        if (!isset($taxonomies[$post_type])) {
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
                'taxonomy' => $taxonomies[$post_type],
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
            $settings['subject'] = uaf_t('Нове повідомлення з форми «{form_title}»', 'New message from "{form_title}"');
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
     * Store an uploaded file in a non-public UA Forms directory.
     *
     * @param array $file Uploaded file data.
     * @param array $field Field definition.
     * @return array|WP_Error
     */
    public static function store_upload($file, $field) {
        if (!is_array($file) || empty($file['tmp_name']) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return new WP_Error('uaf_upload_error', uaf_t('Не вдалося завантажити файл.', 'The file could not be uploaded.'));
        }
        $type = sanitize_key($field['type'] ?? 'file');
        $max_mb = min(20, max(1, absint($field['file_max_mb'] ?? 5)));
        if ((int) $file['size'] > $max_mb * MB_IN_BYTES) {
            return new WP_Error('uaf_upload_size', sprintf(
                uaf_t('Файл перевищує дозволений розмір %d МБ.', 'The file exceeds the maximum size of %d MB.'),
                $max_mb
            ));
        }

        $allowed = array_values(array_intersect(
            array('pdf','doc','docx','zip','txt','jpg','jpeg','png','webp'),
            array_map('sanitize_key', (array) ($field['allowed_extensions'] ?? array('pdf','doc','docx','zip','txt','jpg','jpeg','png','webp')))
        ));
        if ($type === 'image') {
            $allowed = array('jpg','jpeg','png','webp');
        }
        $original_name = sanitize_file_name($file['name'] ?? 'upload');
        $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        if (!$extension || !in_array($extension, $allowed, true)) {
            return new WP_Error('uaf_upload_type', uaf_t('Тип цього файлу не дозволений.', 'This file type is not allowed.'));
        }

        $checked = wp_check_filetype_and_ext($file['tmp_name'], $original_name);
        if (empty($checked['ext']) || strtolower($checked['ext']) !== $extension || empty($checked['type'])) {
            return new WP_Error('uaf_upload_mime', uaf_t('Не вдалося перевірити тип файлу.', 'The file type could not be verified.'));
        }

        $uploads = wp_upload_dir();
        $directory = trailingslashit($uploads['basedir']) . 'ua-forms';
        if (!wp_mkdir_p($directory)) {
            return new WP_Error('uaf_upload_dir', uaf_t('Не вдалося створити захищену папку для файлів.', 'Could not create the protected upload directory.'));
        }
        $htaccess = trailingslashit($directory) . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }
        $index = trailingslashit($directory) . 'index.php';
        if (!file_exists($index)) {
            file_put_contents($index, "<?php\n// Silence is golden.\n");
        }

        $random_name = wp_generate_password(16, false, false) . '-' . $original_name;
        $destination = trailingslashit($directory) . wp_unique_filename($directory, $random_name);
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return new WP_Error('uaf_upload_move', uaf_t('Не вдалося зберегти завантажений файл.', 'Could not store the uploaded file.'));
        }
        @chmod($destination, 0640);
        return array(
            'path' => $destination,
            'name' => $original_name,
            'mime' => sanitize_mime_type($checked['type']),
            'size' => (int) $file['size'],
        );
    }

    /**
     * Delete stored files belonging to a submission.
     *
     * @param int $submission_id Submission ID.
     */
    public static function delete_submission_files($submission_id) {
        $files = get_post_meta(absint($submission_id), '_uaf_files', true);
        if (!is_array($files)) return;
        $uploads = wp_upload_dir();
        $base = realpath(trailingslashit($uploads['basedir']) . 'ua-forms');
        if (!$base) return;
        foreach ($files as $file) {
            $path = is_array($file) ? realpath($file['path'] ?? '') : false;
            if ($path && strpos($path, $base . DIRECTORY_SEPARATOR) === 0 && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Handle a secure download of a stored submission attachment.
     */
    public static function download_submission_file() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(uaf_t('Недостатньо прав.', 'You do not have permission to download this file.')), '', array('response' => 403));
        }
        $submission_id = absint($_GET['submission_id'] ?? 0);
        $index = absint($_GET['file_index'] ?? 0);
        check_admin_referer('uaf_download_file_' . $submission_id . '_' . $index);
        $submission = get_post($submission_id);
        if (!$submission || $submission->post_type !== 'uaf_submission') {
            wp_die(esc_html(uaf_t('Файл не знайдено.', 'File not found.')), '', array('response' => 404));
        }
        $files = get_post_meta($submission_id, '_uaf_files', true);
        $file = is_array($files) ? ($files[$index] ?? null) : null;
        $uploads = wp_upload_dir();
        $base = realpath(trailingslashit($uploads['basedir']) . 'ua-forms');
        $path = is_array($file) ? realpath($file['path'] ?? '') : false;
        if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path) || !is_readable($path)) {
            wp_die(esc_html(uaf_t('Файл не знайдено.', 'File not found.')), '', array('response' => 404));
        }
        $name = sanitize_file_name($file['name'] ?? basename($path));
        $mime = sanitize_mime_type($file['mime'] ?? 'application/octet-stream');
        nocache_headers();
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
        readfile($path);
        exit;
    }

    /**
     * Safely evaluate a numeric formula without eval().
     *
     * @param string $formula Formula with {field_key} references.
     * @param array  $input Submitted fields.
     * @return float|WP_Error
     */
    private static function calculate_formula($formula, $input) {
        $expression = preg_replace_callback('/\\{([a-zA-Z0-9_]+)\\}/', function($match) use ($input) {
            $value = $input[$match[1]] ?? 0;
            if (is_array($value)) $value = reset($value);
            return is_numeric($value) ? (string) (float) $value : '0';
        }, (string) $formula);
        preg_match_all('/\\d+(?:\\.\\d+)?|[()+\\-*\\/]/', $expression, $matches);
        $tokens = $matches[0];
        if (!$tokens || implode('', $tokens) !== preg_replace('/\\s+/', '', $expression)) {
            return new WP_Error('uaf_formula_invalid', uaf_t('Формула калькулятора некоректна.', 'The calculator formula is invalid.'));
        }
        $index = 0;
        $factor = null;
        $term = null;
        $expression_parser = null;
        $factor = function() use (&$factor, &$term, &$expression_parser, &$tokens, &$index) {
            $token = $tokens[$index] ?? null;
            if ($token === null) throw new RuntimeException('Unexpected end');
            if ($token === '+') { $index++; return $factor(); }
            if ($token === '-') { $index++; return -$factor(); }
            if ($token === '(') {
                $index++;
                $value = $expression_parser();
                if (($tokens[$index] ?? null) !== ')') throw new RuntimeException('Missing parenthesis');
                $index++;
                return $value;
            }
            if (!is_numeric($token)) throw new RuntimeException('Invalid value');
            $index++;
            return (float) $token;
        };
        $term = function() use (&$factor, &$tokens, &$index) {
            $value = $factor();
            while (in_array($tokens[$index] ?? '', array('*','/'), true)) {
                $operator = $tokens[$index++];
                $next = $factor();
                if ($operator === '/' && $next == 0.0) throw new RuntimeException('Division by zero');
                $value = $operator === '*' ? $value * $next : $value / $next;
            }
            return $value;
        };
        $expression_parser = function() use (&$term, &$tokens, &$index) {
            $value = $term();
            while (in_array($tokens[$index] ?? '', array('+','-'), true)) {
                $operator = $tokens[$index++];
                $next = $term();
                $value = $operator === '+' ? $value + $next : $value - $next;
            }
            return $value;
        };
        try {
            $result = $expression_parser();
            if ($index !== count($tokens) || !is_finite($result)) throw new RuntimeException('Invalid result');
            return $result;
        } catch (Throwable $error) {
            return new WP_Error('uaf_formula_invalid', uaf_t('Не вдалося обчислити значення калькулятора.', 'The calculator value could not be calculated.'));
        }
    }

    /**
     * Verify the signed arithmetic CAPTCHA for a form submission.
     *
     * @param int    $form_id Form ID.
     * @param int    $started Signed form start timestamp.
     * @param string $token Encoded CAPTCHA token.
     * @param mixed  $answer Submitted answer.
     * @return bool
     */
    public static function verify_captcha($form_id, $started, $token, $answer) {
        $decoded = base64_decode(sanitize_text_field($token), true);
        $parts = $decoded ? explode('|', $decoded, 2) : array();
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', $parts[0], wp_salt('auth')), $parts[1])) {
            return false;
        }

        $numbers = explode(':', $parts[0]);
        if (count($numbers) === 4) {
            if ((int) $numbers[0] !== (int) $form_id || (int) $numbers[3] !== (int) $started) {
                return false;
            }
            $captcha_a = (int) $numbers[1];
            $captcha_b = (int) $numbers[2];
        } elseif (count($numbers) === 2) {
            // Accept cached forms created before the signed form/time payload update.
            $captcha_a = (int) $numbers[0];
            $captcha_b = (int) $numbers[1];
        } else {
            return false;
        }

        $answer = is_scalar($answer) && preg_match('/^\\d+$/', (string) $answer) ? (int) $answer : -1;
        return $answer === ($captcha_a + $captcha_b);
    }

    /**
     * Validate a masked phone number against the configured digit placeholders.
     *
     * @param string $value Submitted phone number.
     * @param string $mask Configured phone mask; 9 represents a required digit.
     * @return bool
     */
    public static function phone_is_valid($value, $mask) {
        $mask = sanitize_text_field((string) $mask);
        $value_digits = preg_replace('/\\D/', '', (string) $value);
        $first_placeholder = strpos($mask, '9');
        $prefix = $first_placeholder === false
            ? ''
            : preg_replace('/\\D/', '', substr($mask, 0, $first_placeholder));
        $required_digits = substr_count($mask, '9');

        if ($prefix !== '' && strpos($value_digits, $prefix) === 0) {
            $value_digits = substr($value_digits, strlen($prefix));
        }

        if ($required_digits > 0) {
            return strlen($value_digits) === $required_digits;
        }

        return strlen($value_digits) >= 7;
    }

    /**
     * Validate and process one front-end form submission.
     */
    public static function handle_submission() {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['uaf_nonce'] ?? '')), 'uaf_submit')) {
            wp_send_json_error(array('message' => uaf_t('Сесія форми завершилася. Оновіть сторінку.', 'The form session expired. Please reload the page.')), 403);
        }
        $form_id = absint($_POST['form_id'] ?? 0);
        $form = get_post($form_id);
        if (!$form || $form->post_type !== 'uaf_form' || $form->post_status !== 'publish') {
            wp_send_json_error(array('message' => uaf_t('Форма недоступна.', 'This form is unavailable.')), 404);
        }

        if (!empty($_POST['uaf_company'])) {
            wp_send_json_error(array('message' => uaf_t('Не вдалося перевірити заявку.', 'The submission could not be verified.')), 400);
        }
        $started = absint($_POST['uaf_started'] ?? 0);
        if (!$started || time() - $started < 3 || time() - $started > DAY_IN_SECONDS) {
            wp_send_json_error(array('message' => uaf_t('Зачекайте кілька секунд і спробуйте ще раз.', 'Please wait a few seconds and try again.')), 400);
        }
        $captcha_token = sanitize_text_field(wp_unslash($_POST['uaf_captcha_token'] ?? ''));
        $answer = wp_unslash($_POST['uaf_captcha_answer'] ?? '');
        if (!self::verify_captcha($form_id, $started, $captcha_token, $answer)) {
            wp_send_json_error(array('message' => uaf_t('Перевірка безпеки не пройдена.', 'Security check failed.')), 400);
        }

        $ip = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
        $rate_key = 'uaf_rate_' . $form_id . '_' . substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 24);
        $rate = (int) get_transient($rate_key);
        if ($rate >= 5) {
            wp_send_json_error(array('message' => uaf_t('Забагато заявок. Спробуйте пізніше.', 'Too many submissions. Please try again later.')), 429);
        }
        set_transient($rate_key, $rate + 1, 10 * MINUTE_IN_SECONDS);

        $schema = UAF_Schema::normalize(get_post_meta($form_id, '_uaf_schema', true), get_post_meta($form_id, '_uaf_columns', true) ?: 1);
        if (UAF_Schema::has_field_type($schema, 'calculator') && (!class_exists('UAF_PayBox') || !UAF_PayBox::is_premium())) {
            wp_send_json_error(array('message' => uaf_t('Поле калькулятора доступне лише у PRO.', 'The calculator field is available in Pro only.')), 403);
        }
        $input = (array) wp_unslash($_POST['uaf_fields'] ?? array());
        $data = array();
        $files = array();
        $attachments = array();
        $reply_to = '';
        $visitor_name = '';
        $visitor_email = '';
        $project_name = '';
        $subscription_email = '';
        $subscription_status = '';

        foreach ($schema['blocks'] as $block) {
            foreach ($block['fields'] as $field) {
                $key = $field['key'];
                $type = $field['type'];
                if (in_array($type, array('heading','paragraph','divider','image_display','pagebreak'), true)) {
                    continue;
                }

                if (in_array($type, array('file','image'), true)) {
                    $upload = array();
                    if (isset($_FILES['uaf_fields']['name'][$key])) {
                        foreach (array('name','type','tmp_name','error','size') as $part) {
                            $upload[$part] = $_FILES['uaf_fields'][$part][$key] ?? '';
                        }
                    }
                    $has_upload = !empty($upload['name']) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                    if (!$has_upload) {
                        if (!empty($field['required'])) {
                            wp_send_json_error(array('message' => sprintf(uaf_t('Заповніть обов’язкове поле «%s».', 'Please complete the required field “%s”.'), $field['label'])));
                        }
                        continue;
                    }
                    $stored = self::store_upload($upload, $field);
                    if (is_wp_error($stored)) {
                        wp_send_json_error(array('message' => $stored->get_error_message()));
                    }
                    $files[] = $stored;
                    $attachments[] = $stored['path'];
                    $data[$field['label']] = $stored['name'];
                    continue;
                }

                $value = $input[$key] ?? '';
                if (is_array($value)) {
                    if ($type !== 'checkbox' && !($type === 'select' && !empty($field['multiple']))) {
                        wp_send_json_error(array('message' => uaf_t('Некоректне значення поля.', 'Invalid field value.')));
                    }
                    $value = array_values(array_filter(array_map(function($item) {
                        return is_scalar($item) ? sanitize_text_field((string) $item) : '';
                    }, $value), 'strlen'));
                } elseif ($type === 'editor') {
                    $value = wp_kses_post((string) $value);
                } elseif ($type === 'textarea') {
                    $value = sanitize_textarea_field((string) $value);
                } elseif ($type === 'email' || $type === 'subscription') {
                    $value = sanitize_email((string) $value);
                } elseif ($type === 'url') {
                    $value = esc_url_raw((string) $value);
                } elseif ($type === 'calculator') {
                    $calculated = self::calculate_formula($field['formula'] ?? '', $input);
                    if (is_wp_error($calculated)) wp_send_json_error(array('message' => $calculated->get_error_message()));
                    $value = (string) min((float) ($field['max'] ?? 100000), max((float) ($field['min'] ?? 0), $calculated));
                } elseif ($type === 'number') {
                    $value = is_numeric($value) ? (string) $value : '';
                } else {
                    $value = sanitize_text_field((string) $value);
                }

                $empty = is_array($value) ? !$value : trim((string) $value) === '';
                if (!empty($field['required']) && $empty) {
                    wp_send_json_error(array('message' => sprintf(uaf_t('Заповніть обов’язкове поле «%s».', 'Please complete the required field “%s”.'), $field['label'])));
                }
                if ($empty) {
                    continue;
                }

                if ($type === 'email' || $type === 'subscription') {
                    if (!is_email($value)) {
                        wp_send_json_error(array('message' => sprintf(uaf_t('Поле «%s» містить некоректний email.', 'The field “%s” contains an invalid email address.'), $field['label'])));
                    }
                    if ($type === 'email') {
                        $reply_to = $value;
                        $visitor_email = $value;
                    } else {
                        $subscription_email = $value;
                        $reply_to = $value;
                        $visitor_email = $value;
                    }
                } elseif (in_array($type, array('phone','viber'), true)) {
                    if (!self::phone_is_valid($value, $field['mask'] ?? '+38 (099) 999-99-99')) {
                        wp_send_json_error(array('message' => sprintf(uaf_t('Поле «%s» містить некоректний номер.', 'The field “%s” contains an invalid number.'), $field['label'])));
                    }
                } elseif ($type === 'telegram') {
                    $username = ltrim($value, '@');
                    if (!preg_match('/^[A-Za-z0-9_]{5,32}$/', $username)) wp_send_json_error(array('message' => uaf_t('Вкажіть коректний Telegram username.', 'Enter a valid Telegram username.')));
                    $value = '@' . $username;
                } elseif ($type === 'url') {
                    if (!wp_http_validate_url($value)) wp_send_json_error(array('message' => sprintf(uaf_t('Поле «%s» містить некоректне посилання.', 'The field “%s” contains an invalid URL.'), $field['label'])));
                } elseif ($type === 'date') {
                    $date = DateTime::createFromFormat('Y-m-d', $value);
                    if (!$date || $date->format('Y-m-d') !== $value) wp_send_json_error(array('message' => sprintf(uaf_t('Поле «%s» містить некоректну дату.', 'The field “%s” contains an invalid date.'), $field['label'])));
                    if ((!empty($field['min']) && $value < $field['min']) || (!empty($field['max']) && $value > $field['max'])) wp_send_json_error(array('message' => sprintf(uaf_t('Дата в полі «%s» поза дозволеним діапазоном.', 'The date in “%s” is outside the allowed range.'), $field['label'])));
                } elseif ($type === 'number' || $type === 'calculator') {
                    $number = (float) $value;
                    $step_invalid = $type === 'number' && abs((($number - (float) ($field['min'] ?? 0)) / max(0.001, (float) ($field['step'] ?? 1))) - round(($number - (float) ($field['min'] ?? 0)) / max(0.001, (float) ($field['step'] ?? 1)))) > 0.000001;
                    if ($number < (float) ($field['min'] ?? 0) || $number > (float) ($field['max'] ?? 100000) || $step_invalid) {
                        wp_send_json_error(array('message' => sprintf(uaf_t('Значення поля «%s» поза дозволеним діапазоном.', 'The value in “%s” is outside the allowed range.'), $field['label'])));
                    }
                } elseif ($type === 'project_select') {
                    $projects = UAF_Integrations::get_projects();
                    $selected = absint($value);
                    $match = null;
                    if (!is_wp_error($projects)) {
                        foreach ($projects as $project) {
                            if ((int) $project['id'] === $selected) {
                                $match = $project;
                                break;
                            }
                        }
                    }
                    if (!$match) {
                        wp_send_json_error(array('message' => uaf_t('Оберіть коректний проєкт.', 'Please choose a valid project.')));
                    }
                    $value = $match['name'];
                    $project_name = $value;
                } elseif (in_array($type, array('select','radio','checkbox'), true)) {
                    $allowed = array_map('strval', (array) ($field['options'] ?? array()));
                    $values = is_array($value) ? $value : array($value);
                    foreach ($values as $choice) {
                        if (!in_array((string) $choice, $allowed, true)) {
                            wp_send_json_error(array('message' => sprintf(uaf_t('Некоректний варіант у полі «%s».', 'Invalid choice in field “%s”.'), $field['label'])));
                        }
                    }
                    if ($type === 'select' && !empty($field['multiple'])) {
                        $value = $values;
                    } else {
                        $value = is_array($value) ? implode(', ', $value) : $value;
                    }
                }

                if ($key === 'name' || stripos((string) $field['label'], 'name') !== false || strpos((string) $field['label'], 'Ім') !== false || strpos((string) $field['label'], 'ім') !== false) {
                    $visitor_name = is_scalar($value) ? (string) $value : '';
                }
                $data[$field['label']] = is_array($value) ? implode(', ', $value) : (string) $value;
            }
        }

        if ($subscription_email !== '') {
            $subscribed = UAF_Subscriptions::subscribe($subscription_email, $form_id);
            if (is_wp_error($subscribed)) {
                wp_send_json_error(array('message' => $subscribed->get_error_message()));
            }
            $subscription_status = $subscribed === 'pending' ? 'pending' : 'active';
        }

        $submission_id = wp_insert_post(array(
            'post_type' => 'uaf_submission',
            'post_status' => 'private',
            'post_title' => 'Submission ' . current_time('mysql'),
        ), true);
        if (is_wp_error($submission_id) || !$submission_id) {
            foreach ($files as $uploaded_file) if (!empty($uploaded_file['path']) && is_file($uploaded_file['path'])) @unlink($uploaded_file['path']);
            wp_send_json_error(array('message' => uaf_t('Не вдалося зберегти заявку.', 'Could not save the submission.')), 500);
        }
        update_post_meta($submission_id, '_uaf_form_id', $form_id);
        update_post_meta($submission_id, '_uaf_form_title', get_the_title($form_id));
        update_post_meta($submission_id, '_uaf_data', $data);
        update_post_meta($submission_id, '_uaf_files', $files);

        $sent = self::send($form_id, $data, $attachments, $reply_to, array(
            'project' => $project_name,
            'name' => $visitor_name,
            'email' => $visitor_email,
        ));
        update_post_meta($submission_id, '_uaf_mail_status', $sent ? 'sent' : 'failed');
        if (!$sent) {
            wp_send_json_error(array('message' => uaf_t('Заявку збережено, але сервер не зміг надіслати листа.', 'The submission was saved, but the server could not send the email.')), 500);
        }

        $settings = self::get_form_settings($form_id);
        $message = $settings['success_message'];
        if ($subscription_status === 'pending') {
            $message .= ' ' . uaf_t('Перевірте пошту та підтвердіть підписку.', 'Check your inbox and confirm your subscription.');
        }
        wp_send_json_success(array('message' => $message));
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

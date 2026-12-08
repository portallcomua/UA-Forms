<?php
/**
 * Versioned form schema normalizer.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class UAF_Schema {
    const VERSION = 2;

    const FIELD_TYPES = array(
        'text', 'textarea', 'editor', 'email', 'phone', 'number', 'url', 'date',
        'select', 'radio', 'checkbox', 'project_select', 'file', 'image',
        'viber', 'telegram', 'heading', 'paragraph', 'divider',
        'image_display', 'pagebreak', 'subscription', 'calculator'
    );

    /**
     * Normalize v1 flat arrays and v2 block schemas into v2.
     *
     * @param mixed $schema Raw schema.
     * @param int   $legacy_columns Legacy global column count.
     * @return array
     */
    public static function normalize($schema, $legacy_columns = 2) {
        if (!is_array($schema)) {
            $schema = array();
        }

        if (isset($schema['version']) && (int) $schema['version'] >= 2 && isset($schema['blocks']) && is_array($schema['blocks'])) {
            return self::normalize_blocks($schema['blocks']);
        }

        $blocks = array();
        $fields = array();
        $seen_keys = array();
        $block_index = 1;
        foreach (array_slice($schema, 0, 100) as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (sanitize_key($field['type'] ?? '') === 'pagebreak') {
                $blocks[] = array(
                    'id' => 'b_' . $block_index++,
                    'title' => '',
                    'cells' => 1,
                    'ratio' => '',
                    'legacy_layout' => true,
                    'new_page' => true,
                    'fields' => $fields,
                );
                $fields = array();
                continue;
            }
            $field['cell'] = 0;
            $fields[] = self::normalize_field($field, 1, $seen_keys);
        }
        if ($fields || !$blocks) {
            $blocks[] = array(
                'id' => 'b_' . $block_index,
                'title' => '',
                'cells' => 1,
                'ratio' => '',
                'legacy_layout' => true,
                'new_page' => false,
                'fields' => $fields,
            );
        }

        return array('version' => self::VERSION, 'blocks' => $blocks);
    }

    /**
     * Normalize v2 block data.
     *
     * @param array $blocks Raw blocks.
     * @return array
     */
    private static function normalize_blocks($blocks) {
        $normalized = array();
        $seen_ids = array();
        $seen_keys = array();
        $field_count = 0;

        foreach (array_slice($blocks, 0, 50) as $block_index => $block) {
            if (!is_array($block)) {
                continue;
            }
            $cells = min(4, max(1, absint($block['cells'] ?? 1)));
            $id = sanitize_key($block['id'] ?? '');
            if (!$id || isset($seen_ids[$id])) {
                $id = 'b_' . ($block_index + 1);
            }
            $seen_ids[$id] = true;

            $ratio = sanitize_text_field($block['ratio'] ?? '');
            if (!in_array($ratio, array('', '50/50', '33/67', '67/33'), true) || $cells !== 2) {
                $ratio = '';
            }

            $fields = array();
            $has_page_break = false;
            foreach ((array) ($block['fields'] ?? array()) as $field) {
                if (!is_array($field)) {
                    continue;
                }
                if (sanitize_key($field['type'] ?? '') === 'pagebreak') {
                    $has_page_break = true;
                    continue;
                }
                if ($field_count >= 100) {
                    break;
                }
                $fields[] = self::normalize_field($field, $cells, $seen_keys);
                $field_count++;
            }

            $normalized[] = array(
                'id' => $id,
                'title' => sanitize_text_field($block['title'] ?? ''),
                'cells' => $cells,
                'ratio' => $ratio,
                'new_page' => !empty($block['new_page']) || $has_page_break,
                'legacy_layout' => !empty($block['legacy_layout']),
                'fields' => $fields,
            );
        }

        if (!$normalized) {
            $normalized[] = array(
                'id' => 'b_1',
                'title' => '',
                'cells' => 1,
                'ratio' => '',
                'new_page' => false,
                'fields' => array(),
            );
        }

        return array('version' => self::VERSION, 'blocks' => $normalized);
    }

    /**
     * Sanitize one field while preserving the supported field-specific settings.
     *
     * @param array $field Raw field.
     * @param int   $cells Number of cells in the containing block.
     * @return array
     */
    private static function normalize_field($field, $cells, &$seen_keys) {
        $type = sanitize_key($field['type'] ?? 'text');
        if (!in_array($type, self::FIELD_TYPES, true)) {
            $type = 'text';
        }

        $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($field['key'] ?? '')));
        if (!$key) {
            $key = 'field_' . strtolower(wp_generate_password(8, false, false));
        }
        $base_key = $key;
        $suffix = 2;
        while (isset($seen_keys[$key])) {
            $key = $base_key . '_' . $suffix++;
        }
        $seen_keys[$key] = true;

        $options = array();
        foreach (array_slice((array) ($field['options'] ?? array()), 0, 100) as $option) {
            if (is_scalar($option)) {
                $options[] = sanitize_text_field((string) $option);
            }
        }

        $allowed_extensions = array('pdf', 'doc', 'docx', 'zip', 'txt', 'jpg', 'jpeg', 'png', 'webp');
        $extensions = array_values(array_intersect(
            $allowed_extensions,
            array_map('strtolower', array_map('sanitize_key', (array) ($field['allowed_extensions'] ?? $allowed_extensions)))
        ));

        return array(
            'key' => $key,
            'type' => $type,
            'label' => $type === 'paragraph' ? wp_kses_post($field['label'] ?? '') : sanitize_text_field($field['label'] ?? ucfirst($type)),
            'placeholder' => sanitize_text_field($field['placeholder'] ?? ''),
            'help' => sanitize_text_field($field['help'] ?? ''),
            'required' => !empty($field['required']),
            'cell' => min(max(0, $cells - 1), absint($field['cell'] ?? 0)),
            'width' => min(100, max(10, absint($field['width'] ?? 100))),
            'height' => min(800, max(30, absint($field['height'] ?? 100))),
            'default' => $type === 'editor'
                ? wp_kses_post($field['default'] ?? '')
                : sanitize_text_field($field['default'] ?? ''),
            'options' => $options,
            'min' => $type === 'date' ? sanitize_text_field($field['min'] ?? '') : (isset($field['min']) ? (float) $field['min'] : 0),
            'max' => $type === 'date' ? sanitize_text_field($field['max'] ?? '') : (isset($field['max']) ? (float) $field['max'] : 100000),
            'step' => max(0.001, isset($field['step']) ? (float) $field['step'] : 1),
            'mask' => sanitize_text_field($field['mask'] ?? '+38 (099) 999-99-99'),
            'formula' => sanitize_text_field($field['formula'] ?? ''),
            'image_url' => esc_url_raw($field['image_url'] ?? ''),
            'image_id' => absint($field['image_id'] ?? 0),
            'file_max_mb' => min(20, max(1, absint($field['file_max_mb'] ?? 5))),
            'allowed_extensions' => $extensions,
            'multiple' => !empty($field['multiple']),
            'editor_teeny' => !empty($field['editor_teeny']),
            'subscription_label' => sanitize_text_field($field['subscription_label'] ?? ''),
        );
    }

    /**
     * Check whether a schema contains a field type.
     *
     * @param array  $schema Normalized schema.
     * @param string $type Field type.
     * @return bool
     */
    public static function has_field_type($schema, $type) {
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
     * Flatten a v2 schema for compatibility with the legacy renderer.
     *
     * @param array $schema Normalized schema.
     * @return array
     */
    public static function flatten($schema) {
        $schema = self::normalize($schema);
        $flat = array();
        foreach ($schema['blocks'] as $block) {
            foreach ($block['fields'] as $field) {
                $field['block_id'] = $block['id'];
                $field['block_cells'] = $block['cells'];
                $field['block_title'] = $block['title'];
                $field['cell'] = min($block['cells'] - 1, absint($field['cell']));
                $field['width'] = !empty($block['legacy_layout']) ? (int) $field['width'] : (int) floor(100 / max(1, $block['cells']));
                if (empty($block['legacy_layout']) && $block['cells'] === 2 && $block['ratio'] === '33/67') {
                    $field['width'] = $field['cell'] === 0 ? 33 : 67;
                } elseif (empty($block['legacy_layout']) && $block['cells'] === 2 && $block['ratio'] === '67/33') {
                    $field['width'] = $field['cell'] === 0 ? 67 : 33;
                }
                $flat[] = $field;
            }
            if (!empty($block['new_page'])) {
                $flat[] = array(
                    'key' => 'pagebreak_' . $block['id'],
                    'type' => 'pagebreak',
                    'label' => '',
                    'required' => false,
                    'width' => 100,
                );
            }
        }
        return $flat;
    }
}

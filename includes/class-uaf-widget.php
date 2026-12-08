<?php
/**
 * Classic widget and Gutenberg block integration.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the UA Forms widget and dynamic Gutenberg block.
 */
final class UAF_Widget extends WP_Widget {
	/**
	 * Set up the classic widget.
	 */
	public function __construct() {
		parent::__construct(
			'ua_forms_widget',
			'UA Forms',
			array(
				'description' => uaf_t( 'Відображає форму UA Forms.', 'Display a UA Forms form.' ),
			)
		);
	}

	/**
	 * Register the classic widget.
	 */
	public static function register_widget() {
		register_widget( __CLASS__ );
	}

	/**
	 * Register the Gutenberg block.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'uaf-block',
			UAF_URL . 'assets/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-i18n' ),
			UAF_VERSION,
			true
		);

		$forms = get_posts(
			array(
				'post_type'   => 'uaf_form',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		$items = array();
		foreach ( $forms as $form ) {
			$items[] = array(
				'value' => (int) $form->ID,
				'label' => $form->post_title,
			);
		}

		wp_localize_script(
			'uaf-block',
			'UAFBlock',
			array(
				'forms'    => $items,
				'language' => strpos( strtolower( get_locale() ), 'uk' ) === 0 ? 'uk' : 'en',
			)
		);

		register_block_type(
			'ua-forms/form',
			array(
				'editor_script'   => 'uaf-block',
				'attributes'      => array(
					'formId' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the dynamic block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$id = absint( $attributes['formId'] ?? 0 );
		return $id ? do_shortcode( '[ua_form id="' . $id . '"]' ) : '';
	}

	/**
	 * Display the selected form on the front end.
	 *
	 * @param array $args     Widget display arguments.
	 * @param array $instance Saved widget settings.
	 */
	public function widget( $args, $instance ) {
		$id = absint( $instance['form_id'] ?? 0 );
		if ( ! $id ) {
			return;
		}

		// These wrapper fragments are provided by the active WordPress theme.
		echo $args['before_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo do_shortcode( '[ua_form id="' . $id . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $args['after_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Display the widget form in the admin area.
	 *
	 * @param array $instance Saved widget settings.
	 */
	public function form( $instance ) {
		$selected = absint( $instance['form_id'] ?? 0 );
		$forms    = get_posts(
			array(
				'post_type'   => 'uaf_form',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		echo '<p><label for="' . esc_attr( $this->get_field_id( 'form_id' ) ) . '">' . esc_html( uaf_t( 'Форма', 'Form' ) ) . '</label>';
		echo '<select class="widefat" id="' . esc_attr( $this->get_field_id( 'form_id' ) ) . '" name="' . esc_attr( $this->get_field_name( 'form_id' ) ) . '">';
		echo '<option value="0">' . esc_html( uaf_t( 'Оберіть форму', 'Select form' ) ) . '</option>';
		foreach ( $forms as $form ) {
			echo '<option value="' . (int) $form->ID . '" ' . selected( $selected, (int) $form->ID, false ) . '>' . esc_html( $form->post_title ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Sanitize widget settings.
	 *
	 * @param array $new_instance Submitted widget settings.
	 * @param array $old_instance Previous widget settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array( 'form_id' => absint( $new_instance['form_id'] ?? 0 ) );
	}
}

// Preserve the former widget class name for existing integrations.
if ( ! class_exists( 'UA_Forms_Widget', false ) ) {
	class_alias( 'UAF_Widget', 'UA_Forms_Widget' );
}
